<?php

namespace App\Services;

use App\Http\Controllers\CalculadoraTermopanelController;
use App\Models\ProductoColorProveedor;
use App\Models\RecetaTermopanelVersion;
use Illuminate\Validation\ValidationException;

/**
 * Costo fijo del termopanel fabricado a partir de una receta (etapa 4).
 *
 * Una combinación del catálogo (producto + proveedor + color) apunta a una VERSIÓN FIJA de una receta. El costo por m² de esa combinación
 * (`producto_color_proveedor.costo`) se calcula con la receta a las medidas guardadas en esa versión y queda FIJO: el resto del sistema
 * (todas las ventanas, lista de precios, Venta Express) lo sigue leyendo como cualquier costo por m². Se vuelve a calcular solo cuando
 * alguien aprieta «Actualizar costo desde la receta» y confirma.
 *
 * calcular() es solo lectura; aplicar() escribe ÚNICAMENTE `costo` de esa combinación.
 */
class RecetaCostoProductoService
{
    public static function calcular(ProductoColorProveedor $pcp): array
    {
        if (!$pcp->receta_termopanel_id || !$pcp->receta_termopanel_numero) {
            throw ValidationException::withMessages(['receta' => ['Esta combinación no tiene una receta asignada: elige una receta y guarda el producto primero.']]);
        }

        $v = RecetaTermopanelVersion::with('receta')
            ->where('receta_id', $pcp->receta_termopanel_id)->where('numero', $pcp->receta_termopanel_numero)->first();
        if (!$v) {
            throw ValidationException::withMessages(['receta' => ['La receta o la versión asignada ya no existe.']]);
        }

        $res = app(CalculadoraTermopanelController::class)->calcularDatos([
            'ancho_mm'    => $v->ancho_mm,
            'alto_mm'     => $v->alto_mm,
            'componentes' => $v->componentes,
        ]);

        $nombre = ($v->receta?->nombre ?? 'Receta') . ' v' . $v->numero;
        if ($res['total'] === null) {
            $faltan = implode(', ', array_column($res['faltantes'], 'etiqueta'));
            throw ValidationException::withMessages(['receta' => ["La receta «{$nombre}» está incompleta" . ($faltan ? " (falta: {$faltan})" : '') . ': no tiene costo.']]);
        }

        $area = $v->ancho_mm * $v->alto_mm / 1e6;
        $costoM2 = (int) round($res['total'] / $area);
        if ($costoM2 <= 0) {
            throw ValidationException::withMessages(['receta' => ["La receta «{$nombre}» da un costo de $0 por m²: revisa sus precios."]]);
        }

        return [
            'receta'         => $nombre,
            'estado'         => $res['estado_total'],          // 'provisional' o 'definitivo'
            'ancho_mm'       => (float) $v->ancho_mm,
            'alto_mm'        => (float) $v->alto_mm,
            'area_m2'        => round($area, 4),
            'total'          => (float) $res['total'],         // costo del vidrio a esa medida, con los precios de hoy
            'costo_actual'   => (int) $pcp->costo,
            'costo_nuevo'    => $costoM2,                      // por m², entero (así guarda el sistema los costos)
        ];
    }

    /** Guarda el costo nuevo en la combinación. Es lo único que escribe. */
    public static function aplicar(ProductoColorProveedor $pcp): array
    {
        $r = self::calcular($pcp);
        $pcp->update(['costo' => $r['costo_nuevo']]);
        return $r;
    }
}
