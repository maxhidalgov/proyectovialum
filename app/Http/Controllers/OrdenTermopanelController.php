<?php

namespace App\Http\Controllers;

use App\Models\Cotizacion;
use App\Models\OrdenTermopanel;
use App\Services\OrdenTermopanelService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** Órdenes de trabajo de termopanel (etapa 1: lectura y sincronización con Winperfil). */
class OrdenTermopanelController extends Controller
{
    /**
     * GET /api/ordenes-termopanel?estado=&cotizacion_id=&propio=1&desde=&hasta=
     * Cada fila trae M2 y ML (como el Excel) y los motivos por los que conviene revisarla.
     */
    public function index(Request $request): JsonResponse
    {
        $q = OrdenTermopanel::query()->orderByDesc('id');

        if ($request->filled('estado')) {
            $q->whereIn('estado', (array) $request->input('estado'));
        } else {
            $q->where('estado', '!=', 'descartada');
        }
        if ($request->filled('cotizacion_id')) {
            $q->where('cotizacion_id', $request->integer('cotizacion_id'));
        }
        if ($request->filled('propio')) {
            $q->where('es_propio', $request->boolean('propio'));
        }
        if ($request->filled('desde')) {
            $q->whereDate('created_at', '>=', $request->input('desde'));
        }
        if ($request->filled('hasta')) {
            $q->whereDate('created_at', '<=', $request->input('hasta'));
        }

        $filas = $q->limit(2000)->get()->map(fn (OrdenTermopanel $o) => $this->formato($o))->values();

        return response()->json([
            'data'    => $filas,
            'totales' => [
                'filas'    => $filas->count(),
                'termos'   => (int) $filas->sum('cantidad'),
                'm2'       => round($filas->sum('m2'), 3),
                'ml'       => round($filas->sum('ml'), 2),
            ],
        ]);
    }

    /** POST /api/cotizaciones/{id}/ordenes-termopanel/sincronizar — trae de nuevo los termopaneles (Winperfil o ventanas de la app). */
    public function sincronizar(OrdenTermopanelService $servicio, int $id): JsonResponse
    {
        $cotizacion = Cotizacion::with('cliente')->findOrFail($id);

        try {
            $resumen = $servicio->sincronizar($cotizacion);
        } catch (\RuntimeException $e) {
            Log::warning('Órdenes de termopanel: no se pudo sincronizar', ['cotizacion' => $id, 'error' => $e->getMessage()]);

            return response()->json(['message' => $e->getMessage()], 503);
        }

        return response()->json(['message' => 'Termopaneles sincronizados.', 'resumen' => $resumen]);
    }

    /**
     * PATCH /api/ordenes-termopanel/{id} — lo único que se edita a mano: observaciones y color del separador
     * (por si Winperfil trae un color que no está en la tabla). Las medidas siempre vienen de la cotización.
     */
    public function actualizar(Request $request, int $id): JsonResponse
    {
        $datos = $request->validate([
            'observaciones' => 'nullable|string|max:1000',
            'separador'     => 'nullable|string|max:30',
        ]);

        $fila = OrdenTermopanel::findOrFail($id);
        $fila->fill($datos)->save(); // validate() solo devuelve lo que vino en la petición

        return response()->json($this->formato($fila->fresh()));
    }

    /**
     * POST /api/ordenes-termopanel/estado  { ids: [], estado: pendiente|entregada|descartada, fecha?: AAAA-MM-DD }
     * «entregada» = se pasó a fabricación (queda la fecha y quién lo marcó, para sacar m² por mes).
     */
    public function cambiarEstado(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'ids'     => 'required|array|min:1|max:500',
            'ids.*'   => 'integer',
            'estado'  => 'required|in:pendiente,entregada,descartada',
            'fecha'   => 'nullable|date',
        ]);

        $cambio = ['estado' => $datos['estado']];
        if ($datos['estado'] === 'entregada') {
            $cambio += [
                'entregada_at'  => !empty($datos['fecha']) ? \Illuminate\Support\Carbon::parse($datos['fecha'])->setTimeFromTimeString(now()->format('H:i:s')) : now(),
                'entregada_por' => Auth::id(),
                'aviso'         => null,
            ];
        } else {
            $cambio += ['entregada_at' => null, 'entregada_por' => null];
        }

        $n = OrdenTermopanel::whereIn('id', $datos['ids'])->update($cambio);

        if ($datos['estado'] === 'descartada') {
            try { // la lista de la CNC nunca debe impedir descartar
                foreach (OrdenTermopanel::whereIn('id', $datos['ids'])->pluck('cotizacion_id')->unique() as $cid) {
                    app(\App\Services\CncPiezaService::class)->sincronizarCotizacion((int) $cid);
                }
            } catch (\Throwable $e) {
                Log::warning('CNC: no se pudo actualizar la lista al descartar', ['error' => $e->getMessage()]);
            }
        }

        return response()->json(['message' => "$n fila(s) actualizadas.", 'actualizadas' => $n]);
    }

    /** GET /api/ordenes-termopanel/pdf?ids[]=…  — la orden de trabajo para el trabajador (las filas elegidas). */
    public function pdf(Request $request)
    {
        $request->validate(['ids' => 'required|array|min:1|max:500', 'ids.*' => 'integer']);

        $filas = OrdenTermopanel::whereIn('id', $request->input('ids'))
            ->orderBy('cliente')->orderBy('cotizacion_id')->orderBy('id')->get()
            ->map(fn (OrdenTermopanel $o) => $this->formato($o));

        $pdf = Pdf::loadView('ordenes-termopanel.pdf', [
            'filas'   => $filas,
            'fecha'   => now()->format('d-m-Y'),
            'totales' => ['termos' => (int) $filas->sum('cantidad'), 'm2' => round($filas->sum('m2'), 2), 'ml' => round($filas->sum('ml'), 2)],
        ])->setPaper('letter', 'landscape');

        return $pdf->download('Orden_termopaneles_' . now()->format('Ymd_His') . '.pdf');
    }

    /** GET /api/ordenes-termopanel/resumen-mensual?meses=12 — m² y ML de lo entregado a fabricación, por mes. */
    public function resumenMensual(Request $request): JsonResponse
    {
        $meses = max(1, min(36, $request->integer('meses', 12)));
        $desde = now()->startOfMonth()->subMonths($meses - 1);

        $porMes = [];
        for ($i = 0; $i < $meses; $i++) {
            $porMes[$desde->copy()->addMonths($i)->format('Y-m')] = ['mes' => $desde->copy()->addMonths($i)->format('Y-m'), 'termos' => 0, 'm2' => 0.0, 'ml' => 0.0, 'filas' => 0];
        }

        OrdenTermopanel::where('estado', 'entregada')->where('entregada_at', '>=', $desde)->get()
            ->each(function (OrdenTermopanel $o) use (&$porMes) {
                $k = $o->entregada_at->format('Y-m');
                if (!isset($porMes[$k])) {
                    return;
                }
                $f = $this->formato($o);
                $porMes[$k]['termos'] += (int) $o->cantidad;
                $porMes[$k]['m2']     += $f['m2'];
                $porMes[$k]['ml']     += $f['ml'];
                $porMes[$k]['filas']++;
            });

        foreach ($porMes as &$m) {
            $m['m2'] = round($m['m2'], 2);
            $m['ml'] = round($m['ml'], 2);
        }

        return response()->json(['meses' => array_values($porMes)]);
    }

    private function formato(OrdenTermopanel $o): array
    {
        $cant = (int) $o->cantidad;
        $revisar = [];
        if (!$o->es_propio) {
            $revisar[] = 'Termopanel comprado (TP): revisar si lo fabricamos nosotros';
        }
        if (!$o->separador) {
            $revisar[] = 'Color sin separador definido' . ($o->color_texto ? " ({$o->color_texto})" : '');
        }
        if (!$o->composicion) {
            $revisar[] = 'No se pudo leer la composición del vidrio';
        }

        return $o->toArray() + [
            'm2'      => round(($o->ancho_mm / 1000) * ($o->alto_mm / 1000) * $cant, 6),
            'ml'      => round(2 * ($o->ancho_mm + $o->alto_mm) / 1000 * $cant, 3),
            'revisar' => $revisar,
        ];
    }
}
