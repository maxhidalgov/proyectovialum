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

        $filas = $q->limit(6000)->get()->map(fn (OrdenTermopanel $o) => $this->formato($o))->values();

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
                $cnc = app(\App\Services\CncPiezaService::class);
                foreach (OrdenTermopanel::whereIn('id', $datos['ids'])->get() as $o) {
                    $o->cotizacion_id ? $cnc->sincronizarCotizacion((int) $o->cotizacion_id) : $cnc->sincronizarOrden($o);
                }
            } catch (\Throwable $e) {
                Log::warning('CNC: no se pudo actualizar la lista al descartar', ['error' => $e->getMessage()]);
            }
        }

        return response()->json(['message' => "$n fila(s) actualizadas.", 'actualizadas' => $n]);
    }

    /**
     * POST /api/ordenes-termopanel/enviar-a-corte  { ids: [] }
     * Manda los vidrios de las filas elegidas a la lista de la CNC (2 por termopanel). Sirve para las filas del Excel
     * o a mano, que no pasan solas. Repetirlo no duplica: ajusta las pendientes y no toca las ya exportadas.
     */
    public function enviarACorte(Request $request, \App\Services\CncPiezaService $cnc): JsonResponse
    {
        $d = $request->validate(['ids' => 'required|array|min:1|max:500', 'ids.*' => 'integer']);

        $res = ['creadas' => 0, 'actualizadas' => 0, 'eliminadas' => 0];
        $sinComposicion = 0;
        $descartadas = 0;
        $noPropias = 0;

        foreach (OrdenTermopanel::whereIn('id', $d['ids'])->get() as $o) {
            if ($o->estado === 'descartada') { $descartadas++; continue; }
            if (!$o->es_propio) { $noPropias++; continue; }
            if (!$o->esp_ext_mm || !$o->esp_int_mm) { $sinComposicion++; continue; } // sin espesor no hay código de material
            $r = $cnc->sincronizarOrden($o);
            foreach ($res as $k => $_) { $res[$k] += $r[$k]; }
        }

        $partes = ["{$res['creadas']} grupo(s) de vidrio agregados a la lista de corte"];
        if ($res['actualizadas']) { $partes[] = "{$res['actualizadas']} actualizados"; }
        $avisos = [];
        if ($sinComposicion) { $avisos[] = "$sinComposicion sin composición (complétala y vuelve a enviarlas)"; }
        if ($descartadas) { $avisos[] = "$descartadas descartadas"; }
        if ($noPropias) { $avisos[] = "$noPropias que no fabricamos nosotros"; }

        return response()->json([
            'message' => implode(', ', $partes) . '.' . ($avisos ? ' No se enviaron: ' . implode(', ', $avisos) . '.' : ''),
            'resumen' => $res + ['sin_composicion' => $sinComposicion, 'descartadas' => $descartadas, 'no_propias' => $noPropias],
        ]);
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

        $porAnio = [];
        OrdenTermopanel::where('estado', 'entregada')->whereNull('entregada_at')->whereNotNull('anio_historico')->get()
            ->each(function (OrdenTermopanel $o) use (&$porAnio) {
                $f = $this->formato($o);
                $a = (int) $o->anio_historico;
                $porAnio[$a] ??= ['anio' => $a, 'termos' => 0, 'm2' => 0.0, 'ml' => 0.0, 'filas' => 0];
                $porAnio[$a]['termos'] += (int) $o->cantidad;
                $porAnio[$a]['m2'] += $f['m2'];
                $porAnio[$a]['ml'] += $f['ml'];
                $porAnio[$a]['filas']++;
            });
        krsort($porAnio);
        foreach ($porAnio as &$pa) {
            $pa['m2'] = round($pa['m2'], 2);
            $pa['ml'] = round($pa['ml'], 2);
        }
        unset($pa);

        foreach ($porMes as &$m) {
            $m['m2'] = round($m['m2'], 2);
            $m['ml'] = round($m['ml'], 2);
        }

        return response()->json(['meses' => array_values($porMes), 'sin_mes' => array_values($porAnio)]);
    }

    /**
     * GET /api/ordenes-termopanel/productos — termopaneles del catálogo (productos tipo 2), para elegir la composición
     * al agregar a mano. Cada uno trae la composición y el tipo de vidrio deducidos del nombre.
     */
    public function productos(): JsonResponse
    {
        $lista = \App\Models\Producto::where('tipo_producto_id', 2)->orderBy('nombre')->get(['id', 'nombre'])
            ->map(function ($p) {
                $i = OrdenTermopanelService::interpretarVidrio('', (string) $p->nombre);

                return ['id' => $p->id, 'nombre' => $p->nombre, 'composicion' => $i['composicion'], 'tipo_vidrio' => $i['tipo_vidrio']];
            })->values();

        return response()->json(['data' => $lista]);
    }

    /** POST /api/ordenes-termopanel — termopanel agregado a mano (no viene de una cotización). */
    public function crear(Request $request): JsonResponse
    {
        $d = $request->validate([
            'cliente'       => 'required|string|max:200',
            'ventana'       => 'nullable|string|max:80',
            'ancho_mm'      => 'required|integer|min:1|max:10000',
            'alto_mm'       => 'required|integer|min:1|max:10000',
            'cantidad'      => 'required|integer|min:1|max:1000',
            'composicion'   => ['nullable', 'regex:/^\d{1,2}\s*\+\s*\d{1,2}\s*\+\s*\d{1,2}$/'],
            'tipo_vidrio'   => 'nullable|in:claro,empavonado,semilla,laminado,low-e,control solar',
            'separador'     => 'nullable|string|max:30',
            'observaciones' => 'nullable|string|max:1000',
        ]);

        $ext = $cam = $int = null;
        $comp = null;
        if (!empty($d['composicion'])) {
            preg_match_all('/\d+/', $d['composicion'], $m);
            [$ext, $cam, $int] = array_map('intval', $m[0]);
            $comp = "$ext+$cam+$int";
        }
        [$sepAncho, $sepAlto] = OrdenTermopanelService::medidaSeparador($d['ancho_mm'], $d['alto_mm']);

        $fila = OrdenTermopanel::create([
            'cotizacion_id' => null, 'origen' => 'manual', 'clave' => 'man|' . uniqid(), 'cliente' => $d['cliente'],
            'ventana' => $d['ventana'] ?? null, 'composicion' => $comp, 'esp_ext_mm' => $ext, 'camara_mm' => $cam, 'esp_int_mm' => $int,
            'tipo_vidrio' => $d['tipo_vidrio'] ?? 'claro', 'ancho_mm' => $d['ancho_mm'], 'alto_mm' => $d['alto_mm'], 'cantidad' => $d['cantidad'],
            'sep_ancho_mm' => $sepAncho, 'sep_alto_mm' => $sepAlto, 'separador' => $d['separador'] ?? null,
            'es_propio' => true, 'observaciones' => $d['observaciones'] ?? null, 'estado' => 'pendiente',
        ]);

        try { // la lista de la CNC nunca debe impedir crear la fila
            app(\App\Services\CncPiezaService::class)->sincronizarOrden($fila);
        } catch (\Throwable $e) {
            Log::warning('CNC: no se pudo actualizar la lista al crear a mano', ['error' => $e->getMessage()]);
        }

        return response()->json($this->formato($fila->fresh()), 201);
    }

    /**
     * POST /api/ordenes-termopanel/importar-excel  (archivo CSV de la hoja «ot», simular=1 para solo revisar)
     * Se puede repetir con un archivo más nuevo: lo ya importado no se duplica.
     */
    public function importarExcel(Request $request, \App\Services\OtExcelImportService $servicio): JsonResponse
    {
        $request->validate(['archivo' => 'required|file|max:20480', 'simular' => 'nullable', 'quitar_ausentes' => 'nullable']);

        try {
            $res = $servicio->importar(
                $request->file('archivo')->getRealPath(),
                $request->boolean('simular', true),
                $request->boolean('quitar_ausentes')
            );
        } catch (\Throwable $e) {
            Log::warning('Importar Excel de termopaneles falló', ['error' => $e->getMessage()]);

            return response()->json(['message' => 'No se pudo leer el archivo: ' . $e->getMessage()], 422);
        }

        return response()->json($res);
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
