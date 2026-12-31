<?php

namespace App\Services;

use App\Models\Cotizacion;
use App\Models\CotizacionDetalle;
use App\Models\Ventana;

/**
 * Historial del precio de venta de una cotización hecha en la app.
 *  - guardarOriginales(): guarda (una sola vez) el precio de cada línea ANTES del primer ajuste de precio.
 *  - registrar(): deja una fila en cotizacion_modificaciones (quién, cuándo, de cuánto a cuánto, neto/bruto).
 *  - restablecer(): devuelve las líneas al precio original guardado.
 * Los totales son NETO (convención: cotizaciones.total = neto).
 */
class PrecioOriginalService
{
    /**
     * @param array $orig  ['ventanas'=>[['id'=>?,'precio'=>n]], 'productos'=>[['id'=>?,'total'=>n]], 'items_libres'=>[['id'=>?,'total'=>n]]]
     *                     en el mismo orden en que se enviaron al servidor.
     * @param bool  $porIndice true al crear (las líneas no tenían id): se asocian por orden de creación.
     */
    public function guardarOriginales(Cotizacion $c, array $orig, bool $porIndice): void
    {
        $actual = $c->precios_originales;
        $snap = is_array($actual) && $actual ? $actual : [
            'total'      => null,
            'at'         => now()->toIso8601String(),
            'usuario_id' => auth()->id(),
            'ventanas'   => [],
            'detalles'   => [],
        ];
        $esNuevo = !(is_array($actual) && $actual);

        $ventanas = $c->ventanas()->orderBy('id')->get()->values();
        $productos = $c->detalles()->where('tipo_item', 'producto')->orderBy('id')->get()->values();
        $libres = $c->detalles()->where('tipo_item', 'item_libre')->orderBy('id')->get()->values();

        $total = 0.0;
        $mapear = function (array $lista, $filas, string $campo, string $destino) use (&$snap, &$total, $porIndice) {
            foreach (array_values($lista) as $i => $o) {
                $valor = (float) ($o[$campo] ?? 0);
                $total += $valor;
                // Al crear se asocia por orden; si cambió la cantidad de líneas desde que se ajustó, no se arriesga una asociación equivocada
                $fila = $porIndice
                    ? (count($lista) === count($filas) ? ($filas[$i] ?? null) : null)
                    : $filas->firstWhere('id', $o['id'] ?? null);
                if (!$fila) {
                    continue;
                }
                // Si ya había un original de esa línea (ajuste anterior sin restablecer) se conserva el primero.
                $snap[$destino][$fila->id] ??= [$campo => $valor];
            }
        };
        $mapear($orig['ventanas'] ?? [], $ventanas, 'precio', 'ventanas');
        $mapear($orig['productos'] ?? [], $productos, 'total', 'detalles');
        $mapear($orig['items_libres'] ?? [], $libres, 'total', 'detalles');

        if ($esNuevo) {
            $snap['total'] = round($total);
        }
        $c->precios_originales = $snap;
        $c->save();
    }

    public function registrar(Cotizacion $c, float $antes, float $despues, string $tipo, ?string $base = null, ?float $valorIngresado = null, ?string $motivo = null): void
    {
        if (abs(round($despues) - round($antes)) < 1) {
            return;
        }
        $c->modificaciones()->create([
            'tipo'            => $tipo,
            'total_anterior'  => round($antes),
            'total_nuevo'     => round($despues),
            'base'            => in_array($base, ['neto', 'bruto'], true) ? $base : null,
            'valor_ingresado' => $valorIngresado,
            'motivo'          => $motivo ? trim($motivo) : null,
            'usuario_id'      => auth()->id(),
        ]);
    }

    /** Devuelve las líneas guardadas a su precio original. Retorna [neto_antes, neto_despues]. */
    public function restablecer(Cotizacion $c, float $netoAntes, callable $totalDesdeLineas): array
    {
        $snap = $c->precios_originales;

        foreach (($snap['ventanas'] ?? []) as $id => $o) {
            $v = Ventana::where('cotizacion_id', $c->id)->find($id);
            if ($v) {
                $v->update(['precio' => $o['precio']]);   // el hook de Ventana recalcula precio_unitario
            }
        }
        foreach (($snap['detalles'] ?? []) as $id => $o) {
            $d = CotizacionDetalle::where('cotizacion_id', $c->id)->find($id);
            if ($d) {
                $d->update([
                    'total'           => $o['total'],
                    'precio_unitario' => round((float) $o['total'] / max((float) $d->cantidad, 1)),
                ]);
            }
        }

        $c->precios_originales = null;
        $c->total = $totalDesdeLineas($c);
        $c->save();

        return [$netoAntes, (float) $c->total];
    }
}
