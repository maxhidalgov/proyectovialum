<?php

namespace App\Http\Controllers;

use App\Models\RecetaTermopanel;
use App\Models\RecetaTermopanelVersion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Recetas de termopanel guardadas y versionadas (etapa 3). Una sola lista compartida.
 *
 * - Guardar NO cambia precios, fichas ni cotizaciones: solo escribe en recetas_termopanel(_versiones).
 * - Cada guardado crea una versión nueva; las anteriores nunca se modifican ni se borran.
 * - El resultado se recalcula en el servidor (no se confía en el que mande el navegador) y se guarda como foto
 *   con los precios de ese día, para poder comparar versiones.
 * - Una receta guardada NO se conecta a ventanas ni al cotizador (etapa 4).
 */
class RecetaTermopanelController extends Controller
{
    public function index()
    {
        $recetas = RecetaTermopanel::where('activa', true)->orderBy('nombre')->get();
        $ultimas = RecetaTermopanelVersion::whereIn('receta_id', $recetas->pluck('id'))
            ->orderByDesc('numero')->get()->groupBy('receta_id');

        return response()->json(['data' => $recetas->map(function ($r) use ($ultimas) {
            $v = $ultimas->get($r->id)?->first();
            return [
                'id' => $r->id, 'nombre' => $r->nombre, 'nota' => $r->nota,
                'ultima_version' => $v ? $this->resumenVersion($v) : null,
                'versiones_lista' => ($ultimas->get($r->id) ?? collect())->map(fn($x) => $this->resumenVersion($x))->values(),
                'versiones' => $ultimas->get($r->id)?->count() ?? 0,
            ];
        })->values()]);
    }

    public function show($id)
    {
        $receta = RecetaTermopanel::findOrFail($id);
        return response()->json(['data' => [
            'id' => $receta->id, 'nombre' => $receta->nombre, 'nota' => $receta->nota, 'activa' => $receta->activa,
            'versiones' => $receta->versiones->map(fn($v) => $this->resumenVersion($v))->values(),
        ]]);
    }

    public function version($id, $numero)
    {
        $v = RecetaTermopanelVersion::where('receta_id', $id)->where('numero', $numero)->firstOrFail();
        return response()->json(['data' => $this->resumenVersion($v) + [
            'ancho_mm' => $v->ancho_mm, 'alto_mm' => $v->alto_mm, 'componentes' => $v->componentes, 'resultado' => $v->resultado,
        ]]);
    }

    public function store(Request $request)
    {
        $datos = $request->validate(CalculadoraTermopanelController::reglasCalculo() + [
            'nombre'     => ['required', 'string', 'max:120', 'unique:recetas_termopanel,nombre'],
            'nota'       => ['nullable', 'string', 'max:1000'],
            'comentario' => ['nullable', 'string', 'max:255'],
        ]);

        $receta = DB::transaction(function () use ($datos) {
            $receta = RecetaTermopanel::create(['nombre' => trim($datos['nombre']), 'nota' => $datos['nota'] ?? null, 'creado_por' => auth()->id()]);
            $this->crearVersion($receta, 1, $datos);
            return $receta;
        });

        return response()->json(['data' => $this->respuesta($receta)], 201);
    }

    public function nuevaVersion(Request $request, $id)
    {
        $receta = RecetaTermopanel::findOrFail($id);
        $datos = $request->validate(CalculadoraTermopanelController::reglasCalculo() + ['comentario' => ['nullable', 'string', 'max:255']]);

        $ultima = $receta->versiones()->first();
        if ($ultima && $this->huella($ultima->componentes, $ultima->ancho_mm, $ultima->alto_mm) === $this->huella($this->entradas($datos['componentes']), $datos['ancho_mm'], $datos['alto_mm'])) {
            throw ValidationException::withMessages(['componentes' => ['No hay cambios respecto de la última versión (v' . $ultima->numero . ').']]);
        }

        DB::transaction(function () use ($receta, $datos, $ultima) {
            $this->crearVersion($receta, ($ultima?->numero ?? 0) + 1, $datos);
        });

        return response()->json(['data' => $this->respuesta($receta->fresh())], 201);
    }

    public function update(Request $request, $id)
    {
        $receta = RecetaTermopanel::findOrFail($id);
        $datos = $request->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:120', Rule::unique('recetas_termopanel', 'nombre')->ignore($receta->id)],
            'nota'   => ['nullable', 'string', 'max:1000'],
            'activa' => ['sometimes', 'boolean'],
        ]);
        $receta->update($datos);
        return response()->json(['data' => $this->respuesta($receta->fresh())]);
    }

    /** Qué cambió entre dos versiones de la misma receta (parámetros, fuentes de precio y costos de la foto). */
    public function comparar(Request $request, $id)
    {
        $d = $request->validate(['a' => ['required', 'integer', 'min:1'], 'b' => ['required', 'integer', 'min:1']]);
        $a = RecetaTermopanelVersion::where('receta_id', $id)->where('numero', $d['a'])->firstOrFail();
        $b = RecetaTermopanelVersion::where('receta_id', $id)->where('numero', $d['b'])->firstOrFail();

        $porClave = fn($v) => collect($v->componentes)->keyBy('clave');
        $costos = fn($v) => collect($v->resultado['componentes'] ?? [])->keyBy('clave');
        $ca = $porClave($a);
        $cb = $porClave($b);
        $ra = $costos($a);
        $rb = $costos($b);

        $filas = [];
        foreach ($ca->keys()->merge($cb->keys())->unique() as $clave) {
            $x = $ca->get($clave);
            $y = $cb->get($clave);
            $costoA = $ra->get($clave)['costo'] ?? null;
            $costoB = $rb->get($clave)['costo'] ?? null;
            $filas[] = [
                'clave'    => $clave,
                'etiqueta' => $y['etiqueta'] ?? $x['etiqueta'] ?? $clave,
                'cambios'  => $this->cambios($x, $y, $ra->get($clave), $rb->get($clave)),
                'costo_a'  => $costoA,
                'costo_b'  => $costoB,
                'delta'    => ($costoA !== null && $costoB !== null) ? round($costoB - $costoA, 2) : null,
            ];
        }

        return response()->json(['data' => [
            'a' => $this->resumenVersion($a) + ['ancho_mm' => $a->ancho_mm, 'alto_mm' => $a->alto_mm],
            'b' => $this->resumenVersion($b) + ['ancho_mm' => $b->ancho_mm, 'alto_mm' => $b->alto_mm],
            'delta_total' => ($a->total !== null && $b->total !== null) ? round($b->total - $a->total, 2) : null,
            'mismas_medidas' => $a->ancho_mm == $b->ancho_mm && $a->alto_mm == $b->alto_mm,
            'componentes' => $filas,
        ]]);
    }

    // ── helpers ────────────────────────────────────────────────────────────────

    private function crearVersion(RecetaTermopanel $receta, int $numero, array $datos): RecetaTermopanelVersion
    {
        $resultado = app(CalculadoraTermopanelController::class)->calcularDatos($datos);
        return RecetaTermopanelVersion::create([
            'receta_id'    => $receta->id,
            'numero'       => $numero,
            'ancho_mm'     => $datos['ancho_mm'],
            'alto_mm'      => $datos['alto_mm'],
            'componentes'  => $this->entradas($datos['componentes']),
            'resultado'    => $resultado,
            'total'        => $resultado['total'],
            'estado_total' => $resultado['estado_total'],
            'comentario'   => $datos['comentario'] ?? null,
            'creado_por'   => auth()->id(),
        ]);
    }

    /** Solo lo que el usuario decide (no el resultado ni textos de fuentes): así dos guardados iguales se reconocen. */
    private function entradas(array $componentes): array
    {
        return array_map(fn($c) => [
            'clave'    => $c['clave'],
            'etiqueta' => $c['etiqueta'] ?? $c['clave'],
            'forma'    => $c['forma'],
            'params'   => $c['params'] ?? [],
            'estados'  => $c['estados'] ?? [],
            'fuente'   => !empty($c['fuente']['tipo']) && !empty($c['fuente']['id']) ? ['tipo' => $c['fuente']['tipo'], 'id' => (int) $c['fuente']['id']] : null,
        ], $componentes);
    }

    private function huella(array $componentes, $ancho, $alto): string
    {
        $ordenar = function ($x) use (&$ordenar) {
            if (is_array($x)) {
                foreach ($x as $k => $v) {
                    $x[$k] = $ordenar($v);
                }
                if (array_keys($x) !== range(0, count($x) - 1)) {
                    ksort($x);
                }
            } elseif (is_numeric($x) && !is_string($x)) {
                return (float) $x;
            }
            return $x;
        };
        return json_encode($ordenar(['a' => (float) $ancho, 'h' => (float) $alto, 'c' => $componentes]));
    }

    private function cambios(?array $x, ?array $y, ?array $ra, ?array $rb): array
    {
        if (!$x || !$y) {
            return [['campo' => 'componente', 'antes' => $x ? 'estaba' : 'no estaba', 'despues' => $y ? 'está' : 'no está']];
        }
        $out = [];
        foreach (collect(array_keys($x['params'] ?? []))->merge(array_keys($y['params'] ?? []))->unique() as $k) {
            $va = $x['params'][$k] ?? null;
            $vb = $y['params'][$k] ?? null;
            $ea = $x['estados'][$k] ?? 'definido';
            $eb = $y['estados'][$k] ?? 'definido';
            if ((is_numeric($va) && is_numeric($vb)) ? (float) $va !== (float) $vb : $va !== $vb) {
                $out[] = ['campo' => $k, 'antes' => $va, 'despues' => $vb];
            }
            if ($ea !== $eb) {
                $out[] = ['campo' => "$k (estado)", 'antes' => $ea, 'despues' => $eb];
            }
        }
        $fa = $x['fuente']['tipo'] ?? null ? ($x['fuente']['tipo'] . '#' . $x['fuente']['id']) : null;
        $fb = $y['fuente']['tipo'] ?? null ? ($y['fuente']['tipo'] . '#' . $y['fuente']['id']) : null;
        if ($fa !== $fb) {
            $out[] = ['campo' => 'precio sale de', 'antes' => $ra['fuente']['nombre'] ?? $fa, 'despues' => $rb['fuente']['nombre'] ?? $fb];
        }
        // Mismo parámetro y misma fuente pero distinto costo unitario: el precio del proveedor cambió entre las dos fotos.
        if (!$out && isset($ra['costo_unitario'], $rb['costo_unitario']) && abs($ra['costo_unitario'] - $rb['costo_unitario']) > 1e-6) {
            $out[] = ['campo' => 'precio unitario de la fuente', 'antes' => $ra['costo_unitario'], 'despues' => $rb['costo_unitario']];
        }
        return $out;
    }

    private function resumenVersion(RecetaTermopanelVersion $v): array
    {
        return [
            'numero' => $v->numero, 'total' => $v->total, 'estado_total' => $v->estado_total,
            'comentario' => $v->comentario, 'fecha' => $v->created_at?->toDateTimeString(),
        ];
    }

    private function respuesta(RecetaTermopanel $receta): array
    {
        return ['id' => $receta->id, 'nombre' => $receta->nombre, 'nota' => $receta->nota, 'activa' => $receta->activa,
            'versiones' => $receta->versiones()->get()->map(fn($v) => $this->resumenVersion($v))->values()];
    }
}
