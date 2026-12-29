<?php

namespace App\Http\Controllers;

use App\Models\CncPieza;
use App\Models\Cotizacion;
use App\Services\CncPiezaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Lista de vidrios para la CNC de corte (etapa 3). */
class CncPiezaController extends Controller
{
    /** GET /api/cnc-piezas?estado[]=&cotizacion_id= */
    public function index(Request $request): JsonResponse
    {
        $q = CncPieza::query()->orderByDesc('id');
        if ($request->filled('estado')) {
            $q->whereIn('estado', (array) $request->input('estado'));
        } else {
            $q->where('estado', '!=', 'descartada');
        }
        if ($request->filled('cotizacion_id')) {
            $q->where('cotizacion_id', $request->integer('cotizacion_id'));
        }
        $codigos = CncPiezaService::codigosDeMaterial();

        $filas = $q->limit(3000)->get()->map(function (CncPieza $p) use ($codigos) {
            $codigo = CncPiezaService::codigoDe($codigos, $p);

            return $p->toArray() + [
                'codigo_material' => $codigo,
                'm2'              => round(($p->ancho_mm / 1000) * ($p->alto_mm / 1000) * $p->cantidad, 4),
                'revisar'         => $codigo === null ? [$p->tipo_vidrio && $p->tipo_vidrio !== 'claro'
                    ? "Sin código de material para vidrio {$p->tipo_vidrio} de {$p->espesor_mm} mm: no se exporta (defínelo en «Códigos de material»)"
                    : 'Sin código de material para este espesor: no se exporta'] : [],
            ];
        })->values();

        return response()->json([
            'data'      => $filas,
            'materiales' => $this->materiales($filas),
            'tipos'     => CncPieza::TIPOS,
            'totales'   => ['filas' => $filas->count(), 'vidrios' => (int) $filas->sum('cantidad'), 'm2' => round($filas->sum('m2'), 3)],
        ]);
    }

    /** Códigos definidos + las combinaciones espesor/tipo que hay en la lista y aún no tienen código (para completarlas). */
    private function materiales($filas): array
    {
        $r = [];
        foreach (DB::table('cnc_materiales')->orderBy('espesor_mm')->get() as $m) {
            $r[$m->espesor_mm . '|' . $m->tipo_vidrio] = ['espesor_mm' => (int) $m->espesor_mm, 'tipo_vidrio' => $m->tipo_vidrio, 'codigo' => (int) $m->codigo];
        }
        foreach ($filas as $f) {
            if ($f['espesor_mm'] && !isset($r[$f['espesor_mm'] . '|' . $f['tipo_vidrio']])) {
                $r[$f['espesor_mm'] . '|' . $f['tipo_vidrio']] = ['espesor_mm' => (int) $f['espesor_mm'], 'tipo_vidrio' => $f['tipo_vidrio'], 'codigo' => null];
            }
        }
        usort($r, fn ($a, $b) => [$a['espesor_mm'], $a['tipo_vidrio']] <=> [$b['espesor_mm'], $b['tipo_vidrio']]);

        return array_values($r);
    }

    /** POST /api/cnc-piezas — pieza manual. */
    public function crear(Request $request): JsonResponse
    {
        $d = $request->validate([
            'cliente'    => 'nullable|string|max:200',
            'ventana'    => 'nullable|string|max:80',
            'ancho_mm'   => 'required|integer|min:1|max:10000',
            'alto_mm'    => 'required|integer|min:1|max:10000',
            'cantidad'   => 'required|integer|min:1|max:1000',
            'espesor_mm' => 'required|integer|min:1|max:30',
            'tipo_vidrio' => 'nullable|in:' . implode(',', CncPieza::TIPOS),
            'nota'       => 'nullable|string|max:255',
        ]);
        $p = CncPieza::create($d + ['origen' => 'manual', 'estado' => 'pendiente']);

        return response()->json($p, 201);
    }

    /** PATCH /api/cnc-piezas/{id} — corregir medidas, cantidad, espesor o nota (las pendientes). */
    public function actualizar(Request $request, int $id): JsonResponse
    {
        $d = $request->validate([
            'cliente'    => 'nullable|string|max:200',
            'ventana'    => 'nullable|string|max:80',
            'ancho_mm'   => 'sometimes|integer|min:1|max:10000',
            'alto_mm'    => 'sometimes|integer|min:1|max:10000',
            'cantidad'   => 'sometimes|integer|min:1|max:1000',
            'espesor_mm' => 'sometimes|integer|min:1|max:30',
            'tipo_vidrio' => 'sometimes|in:' . implode(',', CncPieza::TIPOS),
            'nota'       => 'nullable|string|max:255',
        ]);
        $p = CncPieza::findOrFail($id);
        $p->fill($d)->save();

        return response()->json($p->fresh());
    }

    /** POST /api/cnc-piezas/estado { ids, estado: pendiente|exportada|descartada, fecha? } */
    public function cambiarEstado(Request $request): JsonResponse
    {
        $d = $request->validate([
            'ids' => 'required|array|min:1|max:1000', 'ids.*' => 'integer',
            'estado' => 'required|in:pendiente,exportada,descartada', 'fecha' => 'nullable|date',
        ]);
        $cambio = ['estado' => $d['estado']];
        if ($d['estado'] === 'exportada') {
            $cambio += [
                'exportada_at'  => !empty($d['fecha']) ? Carbon::parse($d['fecha'])->setTimeFromTimeString(now()->format('H:i:s')) : now(),
                'exportada_por' => Auth::id(),
            ];
        } else {
            $cambio += ['exportada_at' => null, 'exportada_por' => null];
        }
        $n = CncPieza::whereIn('id', $d['ids'])->update($cambio);

        return response()->json(['message' => "$n pieza(s) actualizadas.", 'actualizadas' => $n]);
    }

    /** POST /api/cotizaciones/{id}/cnc-piezas/traer — vidrios sueltos de una cotización. */
    public function traerDeCotizacion(CncPiezaService $servicio, int $id): JsonResponse
    {
        $cot = Cotizacion::with('cliente')->findOrFail($id);
        try {
            $res = $servicio->traerVidriosDeCotizacion($cot);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }

        return response()->json(['message' => "{$res['creadas']} grupo(s) de vidrio agregados.", 'resumen' => $res]);
    }

    /**
     * GET /api/cnc-piezas/exportar?ids[]=&formato=xls|csv&marcar=1
     * Un solo archivo ordenado por espesor. Con marcar=1 las piezas pasan a «exportada» con la fecha de hoy.
     */
    public function exportar(Request $request, CncPiezaService $servicio)
    {
        $d = $request->validate([
            'ids' => 'required|array|min:1|max:1000', 'ids.*' => 'integer',
            'formato' => 'required|in:xls,csv',
        ]);

        $r = $servicio->filasParaArchivo($d['ids']);
        if ($r['piezas']->isEmpty()) {
            return response()->json(['message' => 'Ninguna de las piezas elegidas se puede exportar (revisa que el espesor tenga código de material).'], 422);
        }

        if ($request->boolean('marcar')) {
            CncPieza::whereIn('id', $r['piezas']->pluck('id'))
                ->update(['estado' => 'exportada', 'exportada_at' => now(), 'exportada_por' => Auth::id()]);
        }

        $nombre = 'CNC_' . now()->format('Ymd_His') . '.' . $d['formato'];
        $contenido = $d['formato'] === 'xls' ? $servicio->xls($r['filas']) : $servicio->csv($r['filas']);
        $tipo = $d['formato'] === 'xls' ? 'application/vnd.ms-excel' : 'text/csv; charset=ISO-8859-1';

        return response($contenido, 200, [
            'Content-Type'        => $tipo,
            'Content-Disposition' => 'attachment; filename="' . $nombre . '"',
            'X-Cnc-Omitidas'      => (string) count($r['omitidas']),
            'Access-Control-Expose-Headers' => 'X-Cnc-Omitidas, Content-Disposition',
        ]);
    }

    /** PUT /api/cnc-materiales/{espesor} { codigo, tipo_vidrio? } — define el código de la CNC para un espesor y tipo de vidrio. */
    public function guardarMaterial(Request $request, int $espesor): JsonResponse
    {
        $d = $request->validate(['codigo' => 'required|integer|min:0|max:999', 'tipo_vidrio' => 'nullable|in:' . implode(',', CncPieza::TIPOS)]);
        $tipo = $d['tipo_vidrio'] ?? 'claro';
        DB::table('cnc_materiales')->updateOrInsert(['espesor_mm' => $espesor, 'tipo_vidrio' => $tipo], ['codigo' => $d['codigo'], 'updated_at' => now(), 'created_at' => now()]);

        return response()->json(['espesor_mm' => $espesor, 'tipo_vidrio' => $tipo, 'codigo' => $d['codigo']]);
    }
}
