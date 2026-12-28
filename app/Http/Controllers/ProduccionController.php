<?php

namespace App\Http\Controllers;

use App\Services\CortesService;
use App\Models\Cotizacion;
use App\Models\Color;
use App\Models\Empleado;
use App\Models\EtapaProduccion;
use App\Models\Producto;
use App\Services\CalculoVentanaService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProduccionController extends Controller
{
    public function hojaCortes(int $id)
    {
        $data = CortesService::generarHojaCortes($id);
        return response()->json($data);
    }

    public function resumenMateriales(int $id)
    {
        $cotizacion = Cotizacion::with([
            'ventanas.tipoVentana',
            'ventanas.color',
            'ventanas.productoVidrioProveedor.producto',
            'ventanas.productoVidrioProveedor.proveedor',
            'ventanas.productoVidrioProveedor.color',
            'cliente',
        ])->findOrFail($id);

        $agregado = []; // clave: producto_id + '_' + color_id

        foreach ($cotizacion->ventanas as $ventana) {
            $cpp    = $ventana->productoVidrioProveedor;
            $config = $ventana->config ?? [];

            // Reconstruir el array que espera calcularMateriales
            $ventanaArray = [
                'tipo'             => $ventana->tipo_ventana_id,
                'ancho'            => (float) $ventana->ancho,
                'alto'             => (float) $ventana->alto,
                'color'            => $ventana->color_id,
                'cantidad'         => max(1, (int) $ventana->cantidad),
                'productoVidrio'   => $cpp?->producto_id,
                'proveedorVidrio'  => $cpp?->proveedor_id ?? $config['proveedor_vidrio'] ?? null,
                'tipoVidrio'       => $config['tipo_vidrio'] ?? 2,
                'manillon'         => $config['manillon'] ?? false,
                'hojas_totales'    => $ventana->hojas_totales,
                'hojas_moviles'    => $ventana->hojas_moviles,
                'hojaMovilSeleccionada' => $ventana->hoja_movil_seleccionada,
                'hoja1AlFrente'    => (bool) $ventana->hoja1_al_frente,
                // Bay Window
                'ancho_izquierda'  => $ventana->ancho_izquierda,
                'ancho_centro'     => $ventana->ancho_centro,
                'ancho_derecha'    => $ventana->ancho_derecha,
                'tipoVentanaIzquierda' => $ventana->tipo_ventana_izquierda,
                'tipoVentanaCentro'    => $ventana->tipo_ventana_centro,
                'tipoVentanaDerecha'   => $ventana->tipo_ventana_derecha,
                // Compuestas / constructor / tirador (guardados en config)
                'orientacionComp'  => $config['orientacion_comp'] ?? null,
                'itemsComp'        => $config['items_comp'] ?? [],
                'filas'            => $config['filas'] ?? null,
                'columnas'         => $config['columnas'] ?? null,
                'altos_filas'      => $config['altos_filas'] ?? null,
                'anchos_columnas'  => $config['anchos_columnas'] ?? null,
                'secciones'        => $config['secciones'] ?? null,
                'perimetro_constructor' => $config['perimetro_constructor'] ?? null,
                'marco_constructor'     => $config['marco_constructor'] ?? null,
                'divisiones_h'     => $config['divisiones_h'] ?? [],
                'divisiones_v'     => $config['divisiones_v'] ?? [],
                'espacios_constructor'  => $config['espacios_constructor'] ?? null,
                'tirador_id'       => $config['tirador_id'] ?? null,
            ];

            try {
                $resultado = CalculoVentanaService::calcularMateriales($ventanaArray);
            } catch (\Throwable $e) {
                continue; // tipo no soportado o datos insuficientes
            }

            $ventanaColorId = $ventanaArray['color'];

            foreach ($resultado['materiales'] ?? [] as $mat) {
                if (empty($mat['producto_id'])) continue;

                // Inject the window's color into every material (service doesn't return it)
                $colorId = $mat['color_id'] ?? $ventanaColorId;
                $key     = $mat['producto_id'] . '_' . $colorId;

                if (!isset($agregado[$key])) {
                    $agregado[$key] = [
                        'producto_id'   => $mat['producto_id'],
                        'nombre'        => $mat['nombre'] ?? '',
                        'color_id'      => $colorId,
                        'color'         => '',          // filled after loop
                        'proveedor'     => $mat['proveedor'] ?? '',
                        'unidad'        => $mat['unidad'] ?? '',
                        'cantidad'      => 0,
                        'costo_total'   => 0,
                    ];
                }

                $agregado[$key]['cantidad']    += (float) ($mat['cantidad'] ?? 0);
                $agregado[$key]['costo_total'] += (float) ($mat['costo_total'] ?? 0);
            }
        }

        // Enriquecer con datos del modelo Producto (largo_total, tipo_producto, unidad) y Color
        $lista = array_values($agregado);
        $productoIds = array_column($lista, 'producto_id');
        $colorIds    = array_unique(array_filter(array_column($lista, 'color_id')));

        $productos = Producto::with(['tipoProducto', 'unidad', 'coloresPorProveedor'])
            ->whereIn('id', $productoIds)
            ->get()
            ->keyBy('id');

        $colores = Color::whereIn('id', $colorIds)->get()->keyBy('id');

        foreach ($lista as &$item) {
            $p = $productos[$item['producto_id']] ?? null;
            $item['tipo_producto'] = $p?->tipoProducto?->nombre ?? '';
            $item['largo_total_m'] = $p ? (float) $p->largo_total : null;
            $item['unidad_nombre'] = $p?->unidad?->abreviacion ?? $item['unidad'];
            $item['color']         = $colores[$item['color_id']]?->nombre ?? '';

            // Calcular barras para perfiles (unidad 'm')
            if ($item['unidad'] === 'm' && $item['largo_total_m'] > 0) {
                $item['barras'] = (int) ceil($item['cantidad'] / $item['largo_total_m']);
                // costo_total es solo por los metros usados; lo que se paga al proveedor son las barras completas
                $item['costo_barra']  = $p ? (float) CalculoVentanaService::buscarCostoPorColor($p, $item['color_id']) : 0.0;
                $item['costo_pedido'] = round($item['barras'] * $item['costo_barra']);
            } else {
                $item['barras']       = null;
                $item['costo_barra']  = null;
                $item['costo_pedido'] = null;
            }
        }
        unset($item);

        // Ordenar: primero perfiles/barras, luego herrajes, luego vidrios
        usort($lista, function ($a, $b) {
            $orden = ['Perfil' => 0, 'Barra' => 0, 'Tira' => 0, 'Herraje' => 1, 'Vidrio' => 2];
            $ta = $orden[$a['tipo_producto']] ?? 3;
            $tb = $orden[$b['tipo_producto']] ?? 3;
            return $ta !== $tb ? $ta - $tb : strcmp($a['nombre'], $b['nombre']);
        });

        return response()->json([
            'cotizacion' => [
                'id'      => $cotizacion->id,
                'cliente' => $cotizacion->cliente?->razon_social
                             ?? trim(($cotizacion->cliente?->first_name ?? '') . ' ' . ($cotizacion->cliente?->last_name ?? '')),
                'fecha'   => $cotizacion->fecha,
            ],
            'materiales' => $lista,
        ]);
    }

    // ── Vista de Taller ───────────────────────────────────────────────────────

    public function taller(): JsonResponse
    {
        $cotizaciones = Cotizacion::with(['cliente', 'ventanas', 'etapas.empleado'])
            ->whereIn('estado_produccion', ['Lista para Corte', 'En Fabricación', 'Fabricadas OK'])
            ->orderByRaw("FIELD(estado_produccion, 'En Fabricación', 'Lista para Corte', 'Fabricadas OK')")
            ->orderBy('fecha_entrega')
            ->get();

        $empleados = Empleado::where('activo', true)->select('id', 'nombre')->get();

        $data = $cotizaciones->map(function ($c) {
            $cliente = $c->cliente?->razon_social
                ?? trim(($c->cliente?->first_name ?? '') . ' ' . ($c->cliente?->last_name ?? ''));

            $m2 = \DB::table('ventanas')
                ->where('cotizacion_id', $c->id)
                ->selectRaw('COALESCE(SUM((ancho/1000.0)*(alto/1000.0)*cantidad),0) as total')
                ->value('total');

            $etapasIndexadas = $c->etapas->keyBy('etapa');

            $etapasDisponibles = $this->etapasParaCotizacion($c);

            $etapas = collect($etapasDisponibles)->map(function ($etapaKey) use ($etapasIndexadas) {
                $registro = $etapasIndexadas->get($etapaKey);
                return [
                    'etapa'        => $etapaKey,
                    'label'        => $this->etapaLabel($etapaKey),
                    'estado'       => $registro?->estado ?? 'pendiente',
                    'empleado_id'  => $registro?->empleado_id,
                    'empleado'     => $registro?->empleado?->nombre,
                    'fecha_inicio' => $registro?->fecha_inicio,
                    'fecha_fin_real' => $registro?->fecha_fin_real,
                    'notas'        => $registro?->notas,
                    'id'           => $registro?->id,
                ];
            })->values();

            $diasParaEntrega = null;
            $urgencia = 'normal';
            if ($c->fecha_entrega) {
                $diasParaEntrega = (int) Carbon::today()->diffInDays(Carbon::parse($c->fecha_entrega), false);
                if ($diasParaEntrega < 0)       $urgencia = 'vencida';
                elseif ($diasParaEntrega <= 2)  $urgencia = 'critica';
                elseif ($diasParaEntrega <= 5)  $urgencia = 'proxima';
            }

            $etapasCompletadas = $etapas->where('estado', 'completado')->count();
            $totalEtapas       = $etapas->count();
            $progreso          = $totalEtapas > 0 ? round($etapasCompletadas / $totalEtapas * 100) : 0;

            return [
                'id'               => $c->id,
                'cliente'          => $cliente,
                'estado_produccion' => $c->estado_produccion,
                'fecha_entrega'    => $c->fecha_entrega,
                'dias_para_entrega' => $diasParaEntrega,
                'urgencia'         => $urgencia,
                'm2'               => round((float) $m2, 2),
                'cant_ventanas'    => $c->ventanas->sum('cantidad'),
                'winperfil_numero' => $c->winperfil_numero,
                'winperfil_serie'  => $c->winperfil_serie,
                'fabricar_termopanel' => (bool) $c->fabricar_termopanel,
                'cortar_vidrio_cnc'   => (bool) $c->cortar_vidrio_cnc,
                'notas_operaciones' => $c->notas_operaciones,
                'etapas'           => $etapas,
                'progreso'         => $progreso,
            ];
        });

        return response()->json([
            'cotizaciones' => $data,
            'empleados'    => $empleados,
            'stats' => [
                'en_fabricacion' => $cotizaciones->where('estado_produccion', 'En Fabricación')->count(),
                'lista_corte'    => $cotizaciones->where('estado_produccion', 'Lista para Corte')->count(),
                'fabricadas_ok'  => $cotizaciones->where('estado_produccion', 'Fabricadas OK')->count(),
            ],
        ]);
    }

    // ── m² y tiempos de producción por mes ────────────────────────────────────

    /**
     * Un trabajo cuenta como "fabricado" en el mes en que entró por primera vez a "Fabricadas OK"
     * (o a "Instalada" si se saltó ese estado) según cotizacion_estado_historial, y como "instalado"
     * en el mes en que entró a "Instalada". m² = ancho × alto × cantidad de sus ventanas (mm → m).
     *
     * Tiempos (se asignan al mes en que termina el tramo, solo si el trabajo tiene las dos fechas):
     *   cola    = Lista para Corte → En Fabricación   (si crece, el taller va atrasado)
     *   fabrica = En Fabricación → Fabricadas OK      (trabajo del taller)
     *   espera  = Fabricadas OK → Instalada           (si crece, faltan instaladores o coordinación)
     * Además `pendientes` muestra cuánto llevan hoy los trabajos en cada uno de esos estados.
     */
    public function m2Mensual(Request $request): JsonResponse
    {
        $nMeses = max(1, min(36, (int) $request->get('meses', 12)));
        $inicio = Carbon::today()->startOfMonth()->subMonths($nMeses - 1);
        $hoy    = Carbon::now();

        $filas = \DB::table('cotizacion_estado_historial')
            ->where('tipo', 'produccion')
            ->whereIn('estado', ['Lista para Corte', 'En Fabricación', 'Fabricadas OK', 'Instalada'])
            ->select('cotizacion_id', 'estado', \DB::raw('MIN(fecha) as primera'), \DB::raw('MAX(fecha) as ultima'))
            ->groupBy('cotizacion_id', 'estado')
            ->get();

        $h = []; $ult = [];
        foreach ($filas as $f) {
            $h[$f->cotizacion_id][$f->estado]   = Carbon::parse($f->primera);
            $ult[$f->cotizacion_id][$f->estado] = Carbon::parse($f->ultima);
        }

        $fab = []; $inst = [];
        foreach ($h as $id => $e) {
            if (isset($e['Instalada'])) $inst[$id] = $e['Instalada'];
            $c = array_filter([$e['Fabricadas OK'] ?? null, $e['Instalada'] ?? null]);
            if ($c) $fab[$id] = min($c);
        }

        $pend = Cotizacion::whereIn('estado_produccion', ['Lista para Corte', 'En Fabricación', 'Fabricadas OK'])->get();
        $ids  = array_values(array_unique(array_merge(array_keys($h), $pend->pluck('id')->all())));
        $m2   = $this->m2PorCotizacion($ids);
        $cots = Cotizacion::with('cliente')->whereIn('id', $ids)->get()->keyBy('id');
        $nombre = function (int $id) use ($cots) {
            $c = $cots->get($id);
            return ($c?->cliente?->razon_social ?: null) ?? trim(($c?->cliente?->first_name ?? '') . ' ' . ($c?->cliente?->last_name ?? ''));
        };

        $meses = [];
        for ($i = 0; $i < $nMeses; $i++) {
            $k = $inicio->copy()->addMonths($i)->format('Y-m');
            $meses[$k] = ['mes' => $k, 'fabricado_m2' => 0.0, 'fabricado_obras' => 0, 'fabricado_ventanas' => 0,
                          'instalado_m2' => 0.0, 'instalado_obras' => 0, 'obras' => [],
                          't' => ['cola' => [0, 0.0, 0.0], 'fabrica' => [0, 0.0, 0.0], 'espera' => [0, 0.0, 0.0]]];
        }

        $fila = function (int $id, Carbon $d, string $cual) use ($m2, $nombre) {
            return [
                'id' => $id, 'tipo' => $cual, 'fecha' => $d->toDateString(), 'cliente' => $nombre($id),
                'm2' => round((float) ($m2[$id]['m2'] ?? 0), 2),
                'ventanas' => (int) ($m2[$id]['ventanas'] ?? 0),
            ];
        };

        foreach ($fab as $id => $d) {
            $k = $d->format('Y-m');
            if (!isset($meses[$k])) continue;
            $r = $fila($id, $d, 'fabricado');
            $meses[$k]['fabricado_m2'] += $r['m2'];
            $meses[$k]['fabricado_obras']++;
            $meses[$k]['fabricado_ventanas'] += $r['ventanas'];
            $meses[$k]['obras'][] = $r;
        }
        foreach ($inst as $id => $d) {
            $k = $d->format('Y-m');
            if (!isset($meses[$k])) continue;
            $r = $fila($id, $d, 'instalado');
            $meses[$k]['instalado_m2'] += $r['m2'];
            $meses[$k]['instalado_obras']++;
            $meses[$k]['obras'][] = $r;
        }

        // Tiempos entre estados, asignados al mes en que termina el tramo
        $tramos = ['cola' => ['Lista para Corte', 'En Fabricación'], 'fabrica' => ['En Fabricación', 'Fabricadas OK'], 'espera' => ['Fabricadas OK', 'Instalada']];
        $total = ['cola' => [0, 0.0], 'fabrica' => [0, 0.0], 'espera' => [0, 0.0]];
        $sinInicio = 0;
        foreach ($h as $id => $e) {
            foreach ($tramos as $t => [$de, $a]) {
                if (!isset($e[$de], $e[$a])) continue;
                $dias = ($e[$a]->getTimestamp() - $e[$de]->getTimestamp()) / 86400;
                if ($dias < 0) continue;
                $k = $e[$a]->format('Y-m');
                if (!isset($meses[$k])) continue;
                $meses[$k]['t'][$t][0]++;
                $meses[$k]['t'][$t][1] += $dias;
                $meses[$k]['t'][$t][2] += (float) ($m2[$id]['m2'] ?? 0);
                $total[$t][0]++;
                $total[$t][1] += $dias;
            }
            if (isset($fab[$id]) && isset($meses[$fab[$id]->format('Y-m')]) && !isset($e['En Fabricación'])) $sinInicio++;
        }

        foreach ($meses as &$m) {
            $m['fabricado_m2'] = round($m['fabricado_m2'], 2);
            $m['instalado_m2'] = round($m['instalado_m2'], 2);
            usort($m['obras'], fn($x, $y) => strcmp($x['fecha'], $y['fecha']));
            $tiempos = [];
            foreach ($m['t'] as $t => [$n, $dias, $metros]) {
                $tiempos[$t] = ['n' => $n, 'dias_prom' => $n ? round($dias / $n, 1) : null,
                                'm2_por_dia' => ($t === 'fabrica' && $dias > 0) ? round($metros / $dias, 1) : null];
            }
            $m['tiempos'] = $tiempos;
            unset($m['t']);
        }
        unset($m);
        $lista = array_values($meses);

        // Promedio de los últimos 3 meses completos (sin el mes en curso): línea base para metas
        $completos = array_slice(array_filter($lista, fn($m) => $m['mes'] < Carbon::today()->format('Y-m')), -3);
        $prom = fn($campo) => count($completos) ? round(array_sum(array_column($completos, $campo)) / count($completos), 1) : null;

        // Cuánto llevan hoy los trabajos en cada estado (desde la última vez que entraron a él)
        $pendientes = [];
        foreach (['Lista para Corte', 'En Fabricación', 'Fabricadas OK'] as $estado) {
            $items = [];
            foreach ($pend->where('estado_produccion', $estado) as $c) {
                $desde = $ult[$c->id][$estado] ?? null;
                $items[] = [
                    'id' => $c->id, 'cliente' => $nombre($c->id), 'm2' => round((float) ($m2[$c->id]['m2'] ?? 0), 2),
                    'desde' => $desde?->toDateString(),
                    'dias' => $desde ? (int) floor(($hoy->getTimestamp() - $desde->getTimestamp()) / 86400) : null,
                ];
            }
            usort($items, fn($x, $y) => ($y['dias'] ?? -1) <=> ($x['dias'] ?? -1));
            $conDias = array_values(array_filter(array_column($items, 'dias'), fn($d) => $d !== null));
            $pendientes[] = [
                'estado'    => $estado,
                'obras'     => count($items),
                'm2'        => round(array_sum(array_column($items, 'm2')), 2),
                'dias_prom' => $conDias ? round(array_sum($conDias) / count($conDias), 1) : null,
                'dias_max'  => $conDias ? max($conDias) : null,
                'items'     => $items,
            ];
        }

        // Trabajos ya en Fabricadas OK/Instalada sin ninguna fecha en el historial: no entran en ningún mes
        $sinFecha = Cotizacion::whereIn('estado_produccion', ['Fabricadas OK', 'Instalada'])
            ->whereNotIn('id', array_keys($fab))->pluck('id');
        $sinFechaM2 = array_sum(array_column($this->m2PorCotizacion($sinFecha->all()), 'm2'));

        $enProceso = collect($pendientes)->whereIn('estado', ['Lista para Corte', 'En Fabricación']);

        return response()->json([
            'meses'           => $lista,
            'prom_fabricado'  => $prom('fabricado_m2'),
            'prom_instalado'  => $prom('instalado_m2'),
            'prom_tiempos'    => array_map(fn($x) => ['n' => $x[0], 'dias_prom' => $x[0] ? round($x[1] / $x[0], 1) : null], $total),
            'pendientes'      => $pendientes,
            'en_proceso'      => ['obras' => $enProceso->sum('obras'), 'm2' => round($enProceso->sum('m2'), 2)],
            'sin_fecha'       => ['obras' => $sinFecha->count(), 'm2' => round($sinFechaM2, 2)],
            'sin_inicio'      => $sinInicio,
        ]);
    }

    /**
     * m² (ancho × alto × cantidad, mm → m) y n° de ventanas por cotización. Las cotizaciones del cotizador propio
     * guardan sus medidas en `ventanas`; las importadas de Winperfil en `cotizacion_detalles` (tipo_item winperfil).
     */
    private function m2PorCotizacion(array $ids): array
    {
        if (!$ids) return [];
        $out = [];
        $sumar = function ($rows) use (&$out) {
            foreach ($rows as $r) {
                $out[$r->cotizacion_id]['m2']       = ($out[$r->cotizacion_id]['m2'] ?? 0) + (float) $r->m2;
                $out[$r->cotizacion_id]['ventanas'] = ($out[$r->cotizacion_id]['ventanas'] ?? 0) + (float) $r->ventanas;
            }
        };
        $sumar(\DB::table('ventanas')->whereIn('cotizacion_id', $ids)->groupBy('cotizacion_id')
            ->selectRaw('cotizacion_id, SUM((ancho/1000.0)*(alto/1000.0)*cantidad) as m2, SUM(cantidad) as ventanas')->get());
        $sumar(\DB::table('cotizacion_detalles')->whereIn('cotizacion_id', $ids)->where('tipo_item', 'winperfil')
            ->whereNotNull('ancho_mm')->whereNotNull('alto_mm')->groupBy('cotizacion_id')
            ->selectRaw('cotizacion_id, SUM((ancho_mm/1000.0)*(alto_mm/1000.0)*cantidad) as m2, SUM(cantidad) as ventanas')->get());
        return $out;
    }

    public function guardarEtapa(Request $request, int $cotizacionId): JsonResponse
    {
        $request->validate([
            'etapa'       => 'required|string',
            'estado'      => 'required|in:pendiente,en_progreso,completado',
            'empleado_id' => 'nullable|integer|exists:empleados,id',
            'notas'       => 'nullable|string|max:500',
        ]);

        $datos = [
            'estado'      => $request->estado,
            'empleado_id' => $request->empleado_id,
            'notas'       => $request->notas,
        ];

        if ($request->estado === 'en_progreso') {
            $datos['fecha_inicio'] = now()->toDateString();
        } elseif ($request->estado === 'completado') {
            $datos['fecha_fin_real'] = now()->toDateString();
        }

        $etapa = EtapaProduccion::updateOrCreate(
            ['cotizacion_id' => $cotizacionId, 'etapa' => $request->etapa],
            $datos
        );

        // Actualizar estado_produccion de la cotización automáticamente
        $this->actualizarEstadoCotizacion($cotizacionId);

        return response()->json(['ok' => true, 'etapa' => $etapa]);
    }

    private function actualizarEstadoCotizacion(int $cotizacionId): void
    {
        $cotizacion = Cotizacion::find($cotizacionId);
        if (!$cotizacion) return;

        $etapas = EtapaProduccion::where('cotizacion_id', $cotizacionId)->get();
        if ($etapas->isEmpty()) return;

        $hayEnProgreso  = $etapas->contains('estado', 'en_progreso');
        $todasCompletas = $etapas->every(fn($e) => $e->estado === 'completado');

        if ($todasCompletas) {
            $cotizacion->update(['estado_produccion' => 'Fabricadas OK']);
        } elseif ($hayEnProgreso || $etapas->contains('estado', 'completado')) {
            $cotizacion->update(['estado_produccion' => 'En Fabricación']);
        }
    }

    private function etapasParaCotizacion(Cotizacion $c): array
    {
        $etapas = ['corte_perfiles', 'armado', 'vidriado', 'junquillos', 'control'];

        if ($c->cortar_vidrio_cnc) {
            array_splice($etapas, 1, 0, ['corte_vidrio']);
        }
        if ($c->fabricar_termopanel) {
            array_splice($etapas, array_search('armado', $etapas), 0, ['fabricacion_termopanel']);
        }

        $etapas[] = 'instalacion';
        $etapas[] = 'entrega';

        return $etapas;
    }

    private function etapaLabel(string $etapa): string
    {
        return match ($etapa) {
            'corte_perfiles'       => 'Corte Perfiles',
            'corte_vidrio'         => 'Corte Vidrio CNC',
            'fabricacion_termopanel' => 'Termopanel',
            'armado'               => 'Armado',
            'vidriado'             => 'Vidriado',
            'junquillos'           => 'Junquillos',
            'control'              => 'Control Calidad',
            'instalacion'          => 'Instalación',
            'entrega'              => 'Entrega',
            default                => ucfirst(str_replace('_', ' ', $etapa)),
        };
    }
}
