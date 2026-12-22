<?php

namespace App\Http\Controllers;

use App\Models\Cotizacion;
use App\Models\OrdenTermopanel;
use App\Services\OrdenTermopanelService;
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
