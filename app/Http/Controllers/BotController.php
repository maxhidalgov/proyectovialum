<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Endpoints máquina-a-máquina para el bot de WhatsApp.
 * Protegidos por un token estático (config services.bot.token), sin login JWT,
 * igual que el endpoint de cron. Devuelven texto listo para postear en el grupo.
 */
class BotController extends Controller
{
    // Verifica el token del bot; aborta con 403 si no calza.
    private function verificarToken(Request $r): void
    {
        $token = config('services.bot.token');
        if (empty($token) || !hash_equals($token, (string) $r->query('token'))) {
            abort(403, 'Token inválido');
        }
    }

    /**
     * GET /api/bot/ausentes-hoy?token=XXXX[&fecha=YYYY-MM-DD&tolerancia=5]
     * Devuelve quién no marcó asistencia hoy (y quién llegó atrasado),
     * reutilizando el reporte de AsistenciaController::diario (Workera).
     */
    public function ausentesHoy(Request $r)
    {
        $this->verificarToken($r);

        // La app corre en UTC: "hoy" debe ser el día en Chile, no el de UTC
        // (pasadas las 21:00 hora chilena UTC ya cambió de día).
        $fecha      = $r->query('fecha', now('America/Santiago')->toDateString());
        $tolerancia = (int) $r->query('tolerancia', 5);

        // Reutiliza el cálculo existente (horarios + marcaciones + permisos + feriados).
        $data = app(AsistenciaController::class)
            ->diario(new Request(['fecha' => $fecha, 'tolerancia' => $tolerancia]))
            ->getData(true);

        // Workera sin configurar u otro error → pasa el mensaje tal cual.
        if (isset($data['error'])) {
            return response()->json(['ok' => false, 'error' => $data['error']], 422);
        }

        $dias     = $data['dias'] ?? [];
        $ausentes = array_values(array_filter($dias, fn ($d) => ($d['estado'] ?? '') === 'Ausente'));
        $atrasos  = array_values(array_filter($dias, fn ($d) => ($d['estado'] ?? '') === 'Atraso'));

        return response()->json([
            'ok'       => true,
            'fecha'    => $fecha,
            'texto'    => $this->formatearTexto($fecha, $dias, $ausentes, $atrasos),
            'ausentes' => array_map(fn ($d) => ['nombre' => $d['nombre'], 'turno' => $d['turno'] ?? null], $ausentes),
            'atrasos'  => array_map(fn ($d) => [
                'nombre'     => $d['nombre'],
                'esperada'   => $d['esperada'] ?? null,
                'real'       => $d['real'] ?? null,
                'atraso_min' => $d['atraso_min'] ?? 0,
            ], $atrasos),
        ]);
    }

    /**
     * GET /api/bot/resumen-comercial?token=XXXX[&top=6]
     * Resumen comercial semanal para postear en el grupo: cotizaciones sin aprobar que hay que
     * llamar (3 / 7 / 15 días, por vendedor), presupuestos de Winperfil sin aceptar que aún no
     * están en la app, y cómo va la semana (nuevas / aprobadas / rechazadas).
     */
    public function resumenComercial(Request $r)
    {
        $this->verificarToken($r);

        $tz  = 'America/Santiago';
        $hoy = now($tz)->startOfDay();
        $top = max(3, min(15, (int) $r->query('top', 6)));

        $bruto = fn ($neto) => (int) round(((float) $neto) * 1.19);
        $clp   = fn ($n) => '$' . number_format((int) $n, 0, ',', '.');
        $mm    = fn ($n) => $n >= 1_000_000 ? '$' . number_format($n / 1_000_000, 1, ',', '.') . ' M' : '$' . number_format((int) $n, 0, ',', '.');
        $limpio = fn ($t) => trim(preg_replace('/[\s\x{00A0}]+/u', ' ', (string) $t));
        $diasDesde = fn ($fecha) => abs((int) \Carbon\Carbon::parse($fecha, $tz)->startOfDay()->diffInDays($hoy));

        // ── Cotizaciones de la app sin aprobar (Evaluación / Enviada) ───────────────
        $filas = DB::table('cotizaciones as c')
            ->leftJoin('clientes as cl', 'cl.id', '=', 'c.cliente_id')
            ->leftJoin('users as u', 'u.id', '=', 'c.vendedor_id')
            ->whereIn('c.estado_cotizacion_id', [1, 5])
            ->where(fn ($q) => $q->whereNull('c.es_manual')->orWhere('c.es_manual', 0))
            ->where('c.total', '>', 0)
            ->get(['c.id', 'c.total', 'c.fecha', 'c.enviado_at', 'cl.razon_social', 'cl.first_name', 'cl.last_name', 'u.name as vendedor']);

        $buckets = ['rojo' => [], 'naranja' => [], 'amarillo' => [], 'antiguas' => []];
        $porVendedor = [];
        foreach ($filas as $f) {
            $d = $diasDesde($f->enviado_at ?? $f->fecha);
            if ($d < 3) {
                continue;
            }
            $cliente = $limpio($f->razon_social) ?: $limpio(($f->first_name ?? '') . ' ' . ($f->last_name ?? '')) ?: 'Sin cliente';
            $it = ['id' => $f->id, 'cliente' => $cliente, 'vendedor' => $f->vendedor ?: 'Sin vendedor', 'total' => $bruto($f->total), 'dias' => $d];
            $clave = $d > 30 ? 'antiguas' : ($d >= 15 ? 'rojo' : ($d >= 7 ? 'naranja' : 'amarillo'));
            $buckets[$clave][] = $it;
            if ($clave !== 'antiguas') {
                $v = $it['vendedor'];
                $porVendedor[$v] ??= ['n' => 0, 'total' => 0];
                $porVendedor[$v]['n']++;
                $porVendedor[$v]['total'] += $it['total'];
            }
        }
        foreach ($buckets as &$b) {
            usort($b, fn ($x, $y) => $y['total'] <=> $x['total']);
        }
        unset($b);

        // ── Cómo va la semana ──────────────────────────────────────────────────────
        $desde7 = now($tz)->subDays(7)->startOfDay();
        $nuevas = DB::table('cotizaciones')
            ->where('created_at', '>=', $desde7)->where('total', '>', 0)
            ->where(fn ($q) => $q->whereNull('es_manual')->orWhere('es_manual', 0))
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(total), 0) as t')->first();
        $cambio = fn (string $estado) => DB::table('cotizacion_estado_historial as h')
            ->join('cotizaciones as c', 'c.id', '=', 'h.cotizacion_id')
            ->where('h.tipo', 'comercial')->where('h.estado', $estado)->where('h.fecha', '>=', $desde7)
            ->selectRaw('COUNT(DISTINCT c.id) as n, COALESCE(SUM(c.total), 0) as t')->first();
        $aprobadas  = $cambio('Aprobada');
        $rechazadas = $cambio('Rechazada');

        // ── Presupuestos de Winperfil sin aceptar que aún no están en la app ───────
        $wp = ['ok' => false, 'items' => [], 'error' => null];
        try {
            $resp  = app(WinperfilController::class)->getPresupuestos(new Request([
                'serie' => 'A',
                'desde' => now($tz)->subDays(60)->toDateString(),
                'hasta' => now($tz)->toDateString(),
            ]));
            $lista = json_decode($resp->getContent(), true);
            if (!is_array($lista) || isset($lista['error'])) {
                throw new \RuntimeException($lista['error'] ?? 'respuesta inválida');
            }
            $porPres = collect($lista)->groupBy(fn ($p) => (string) ($p['PRESUPUESTO_NUMERO'] ?? $p['NUMFACTURA'] ?? ''));
            foreach ($porPres as $ofertas) {
                // Si alguna oferta está aceptada/facturada o ya está en la app, no es un pendiente de llamar
                $resuelto = $ofertas->contains(fn ($p) => in_array(strtoupper((string) ($p['ACEPTADO'] ?? '')), ['T', 'C'], true) || !empty($p['_synced']));
                if ($resuelto) {
                    continue;
                }
                $ult  = $ofertas->sortByDesc(fn ($p) => (int) ($p['NUMFACTURA'] ?? 0))->first();
                $base = (float) ($ult['BASE'] ?? 0);
                $nom  = $limpio($ult['NOMBRECLIENTE'] ?? '');
                if ($base <= 0 || $nom === '') {
                    continue;
                }
                try {
                    $fecha = \Carbon\Carbon::createFromFormat('d-m-Y', (string) ($ult['FECHAFACTURA'] ?? ''), $tz)->startOfDay();
                } catch (\Throwable $e) {
                    continue;
                }
                $d = abs((int) $fecha->diffInDays($hoy));
                if ($d < 3) {
                    continue;
                }
                $wp['items'][] = ['cliente' => $nom, 'numero' => ($ult['PRESUPUESTO_SERIE'] ?? 'A') . '-' . ($ult['NUMFACTURA'] ?? ''), 'total' => $bruto($base), 'dias' => $d];
            }
            usort($wp['items'], fn ($x, $y) => $y['total'] <=> $x['total']);
            $wp['ok'] = true;
        } catch (\Throwable $e) {
            $wp['error'] = $e->getMessage();
        }

        // ── Texto para WhatsApp ────────────────────────────────────────────────────
        $suma  = fn (array $items) => array_sum(array_column($items, 'total'));
        $lineas = [];
        $lineas[] = '📊 *Resumen comercial* — semana del ' . $desde7->format('d/m') . ' al ' . now($tz)->format('d/m');
        $lineas[] = '';
        $lineas[] = '*Cómo va la semana*';
        $lineas[] = '• Cotizaciones nuevas: ' . $nuevas->n . ($nuevas->n ? ' (' . $mm($bruto($nuevas->t)) . ')' : '');
        $lineas[] = '• Aprobadas: ' . $aprobadas->n . ($aprobadas->n ? ' (' . $mm($bruto($aprobadas->t)) . ')' : '');
        $lineas[] = '• Rechazadas: ' . $rechazadas->n;

        $etq = [
            'rojo'     => ['🔴', '15 a 30 días'],
            'naranja'  => ['🟠', '7 a 14 días'],
            'amarillo' => ['🟡', '3 a 6 días'],
        ];
        $hayLlamar = false;
        $lineas[] = '';
        $lineas[] = '*Para llamar* — cotizaciones sin respuesta';
        foreach ($etq as $k => [$ico, $titulo]) {
            if (empty($buckets[$k])) {
                continue;
            }
            $hayLlamar = true;
            $lineas[] = "{$ico} *{$titulo}* (" . count($buckets[$k]) . ' · ' . $mm($suma($buckets[$k])) . ')';
            foreach (array_slice($buckets[$k], 0, $top) as $it) {
                $lineas[] = "  • {$it['cliente']} · " . $clp($it['total']) . " · hace {$it['dias']} d · {$it['vendedor']}";
            }
            if (count($buckets[$k]) > $top) {
                $lineas[] = '  _+' . (count($buckets[$k]) - $top) . ' más_';
            }
        }
        if (!$hayLlamar) {
            $lineas[] = '✅ No hay cotizaciones pendientes de llamar.';
        }
        if (!empty($buckets['antiguas'])) {
            $lineas[] = '⚪ ' . count($buckets['antiguas']) . ' cotizaciones de más de 30 días (' . $mm($suma($buckets['antiguas'])) . '): conviene revisarlas y cerrar las perdidas.';
        }

        if ($porVendedor) {
            uasort($porVendedor, fn ($x, $y) => $y['total'] <=> $x['total']);
            $lineas[] = '';
            $lineas[] = '*Por vendedor* (cotizaciones por llamar)';
            foreach ($porVendedor as $nombre => $v) {
                $lineas[] = "• {$nombre} — {$v['n']} · " . $mm($v['total']);
            }
        }

        $lineas[] = '';
        if ($wp['ok'] && $wp['items']) {
            $lineas[] = '*Presupuestos de Winperfil sin aceptar* (aún no están en la app) — ' . count($wp['items']) . ' · ' . $mm($suma($wp['items']));
            foreach (array_slice($wp['items'], 0, $top) as $it) {
                $lineas[] = "  • {$it['cliente']} · {$it['numero']} · " . $clp($it['total']) . " · hace {$it['dias']} d";
            }
            if (count($wp['items']) > $top) {
                $lineas[] = '  _+' . (count($wp['items']) - $top) . ' más_';
            }
        } elseif ($wp['ok']) {
            $lineas[] = '*Presupuestos de Winperfil sin aceptar*: ninguno pendiente fuera de la app ✅';
        } else {
            $lineas[] = '_No pude consultar Winperfil (' . ($wp['error'] ?: 'sin respuesta') . '); falta esa parte del resumen._';
        }
        $lineas[] = '';
        $lineas[] = '_Montos con IVA. "Hace N d" cuenta desde el envío o la fecha de la cotización._';

        return response()->json([
            'ok'          => true,
            'texto'       => implode("\n", $lineas),
            'por_llamar'  => $buckets,
            'por_vendedor' => $porVendedor,
            'semana'      => [
                'nuevas' => ['n' => $nuevas->n, 'total' => $bruto($nuevas->t)],
                'aprobadas' => ['n' => $aprobadas->n, 'total' => $bruto($aprobadas->t)],
                'rechazadas' => ['n' => $rechazadas->n, 'total' => $bruto($rechazadas->t)],
            ],
            'winperfil'   => $wp,
        ]);
    }

    /**
     * GET /api/bot/precio?token=XXXX&q=silicona negra
     * Busca en la lista de precios (cada palabra del texto debe estar en el nombre
     * del producto o su color) y por cada coincidencia devuelve precio de venta,
     * costo de compra y la última compra (fecha, proveedor, factura).
     */
    public function precio(Request $r)
    {
        $this->verificarToken($r);

        $q = trim((string) $r->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['ok' => false, 'error' => 'Texto de búsqueda muy corto'], 422);
        }

        $palabras = array_filter(explode(' ', preg_replace('/\s+/', ' ', $q)));

        $rows = DB::table('lista_precios as lp')
            ->join('productos as p', 'p.id', '=', 'lp.producto_id')
            ->leftJoin('colores as c', 'c.id', '=', 'lp.color_id')
            ->leftJoin('producto_color_proveedor as pcp', 'pcp.id', '=', 'lp.producto_color_proveedor_id')
            ->leftJoin('colores as c2', 'c2.id', '=', 'pcp.color_id')
            ->where('lp.activo', 1)
            ->where(function ($outer) use ($palabras) {
                foreach ($palabras as $pal) {
                    $outer->where(function ($w) use ($pal) {
                        $w->where('p.nombre', 'like', "%$pal%")
                          ->orWhere('c.nombre', 'like', "%$pal%")
                          ->orWhere('c2.nombre', 'like', "%$pal%");
                    });
                }
            })
            ->orderBy('p.nombre')
            ->limit(30)
            ->get(['lp.id as lista_precio_id', 'p.id as producto_id', 'p.nombre as producto',
                   DB::raw('COALESCE(c.id, c2.id) as color_id'),
                   DB::raw('COALESCE(c.nombre, c2.nombre) as color'),
                   'lp.precio_venta', 'lp.precio_costo']);

        $total   = $rows->count();
        $n       = max(1, min(8, (int) $r->query('n', 3)));
        $compacto = filter_var($r->query('compacto', false), FILTER_VALIDATE_BOOLEAN);
        $items   = [];
        foreach ($rows->take($n) as $row) {
            // Modo compacto (para el agente de cotizaciones): solo lo necesario, sin costo ni compras
            if ($compacto) {
                $items[] = [
                    'lista_precio_id' => (int) $row->lista_precio_id,
                    'producto'        => $row->producto,
                    'color'           => $row->color,
                    'precio_neto'     => (int) round($row->precio_venta),
                ];
                continue;
            }
            $items[] = [
                'lista_precio_id' => (int) $row->lista_precio_id,
                'producto'      => $row->producto,
                'color'         => $row->color,
                'precio_venta'  => (int) round($row->precio_venta),
                'precio_costo'  => (int) round($row->precio_costo),
                'ultima_compra' => $this->ultimaCompra((int) $row->producto_id, $row->color_id ? (int) $row->color_id : null),
            ];
        }

        // Compras que coinciden: si la lista no tiene el producto o si se pidió precio de compra.
        // Las facturas lo describen con el texto del proveedor ("ANGULO REVESTIMIENTO 50/50 mm - NOGAL"),
        // que suele diferir del nombre que tiene en la lista ("Angulo 50 x 50").
        $comprasItems = [];
        if (!$compacto && ($total === 0 || filter_var($r->query('compras', false), FILTER_VALIDATE_BOOLEAN))) {
            $comprasItems = $this->buscarEnCompras($palabras, 3);
        }

        return response()->json([
            'ok'      => true,
            'q'       => $q,
            'total'   => $total,
            'texto'   => $compacto ? null : $this->formatearPrecios($q, $items, $total, $comprasItems),
            'items'   => $items,
            'compras' => $comprasItems,
        ]);
    }

    // Algunas facturas repiten la descripción entre paréntesis: "ANGULO … NOGAL (ANGULO … NOGAL)".
    private function limpiarNombreLinea(string $nombre): string
    {
        if (preg_match('/^(.*\S)\s*\((.*)\)\s*$/u', $nombre, $m)
            && mb_strtolower(trim($m[1])) === mb_strtolower(trim($m[2]))) {
            return trim($m[1]);
        }
        return trim($nombre);
    }

    // Últimas compras de productos cuyo texto de factura (nombre o código del proveedor) contiene
    // todas las palabras. Agrupa por descripción y devuelve la compra más reciente de cada una.
    private function buscarEnCompras(array $palabras, int $n): array
    {
        $rows = DB::table('compra_items as ci')
            ->join('compras as co', 'co.id', '=', 'ci.compra_id')
            ->where('co.tipo_dte', '!=', 61) // sin notas de crédito
            ->where(function ($o) use ($palabras) {
                foreach ($palabras as $p) {
                    $o->where(fn ($w) => $w->where('ci.nombre', 'like', "%$p%")->orWhere('ci.codigo', 'like', "%$p%"));
                }
            })
            ->orderByDesc('co.fecha_emision')
            ->orderByDesc('co.id')
            ->limit(80)
            ->get(['ci.codigo', 'ci.nombre', 'ci.cantidad', 'ci.unidad', 'ci.precio_unitario', 'ci.descuento',
                   'co.folio', 'co.fecha_emision', 'co.nombre_emisor']);

        $vistos = [];
        foreach ($rows as $row) {
            $clave = mb_strtolower(trim($row->nombre));
            $vistos[$clave]['veces'] = ($vistos[$clave]['veces'] ?? 0) + 1;
            if (isset($vistos[$clave]['ultima'])) continue; // ya está la más reciente
            $vistos[$clave]['ultima'] = [
                'nombre'    => $this->limpiarNombreLinea($row->nombre),
                'codigo'    => $row->codigo,
                'fecha'     => \Carbon\Carbon::parse($row->fecha_emision)->format('d/m/Y'),
                'proveedor' => $row->nombre_emisor,
                'folio'     => $row->folio,
                'lista'     => (int) $row->precio_unitario,
                'descuento' => (float) $row->descuento,
                'neto'      => (int) ($row->descuento > 0 ? round($row->precio_unitario * (1 - $row->descuento / 100)) : $row->precio_unitario),
                'cantidad'  => (float) $row->cantidad,
                'unidad'    => $row->unidad,
            ];
        }

        return array_slice(array_values(array_map(fn ($v) => $v['ultima'] + ['veces' => $v['veces']], $vistos)), 0, $n);
    }

    /**
     * GET /api/bot/factura?token=XXXX&q=457307[&lado=compra|venta]
     * Info de un documento por número de folio. Busca en compras (facturas de
     * proveedores) y/o ventas (facturas, boletas y NC emitidas). Los folios se
     * repiten entre proveedores y tipos, así que puede devolver varias coincidencias.
     */
    public function factura(Request $r)
    {
        $this->verificarToken($r);

        $folio = (int) preg_replace('/\D/', '', (string) $r->query('q', ''));
        $lado  = $r->query('lado'); // 'compra' | 'venta' | null = ambos
        if ($folio <= 0) {
            return response()->json(['ok' => false, 'error' => 'Indica el número de folio'], 422);
        }

        $compras = $lado === 'venta' ? [] : $this->buscarCompras($folio);
        $ventas  = $lado === 'compra' ? [] : $this->buscarVentas($folio);

        return response()->json([
            'ok'      => true,
            'folio'   => $folio,
            'texto'   => $this->formatearFacturas($folio, $compras, $ventas),
            'compras' => $compras,
            'ventas'  => $ventas,
        ]);
    }

    /**
     * GET /api/bot/sumar-facturas?token=XXXX&folios=270123,270456,270789[&q=haustek][&lado=compra|venta]
     * Suma varias facturas por folio. Los folios se repiten entre proveedores/clientes: con `q` se queda con
     * el documento cuyo proveedor (compras) o cliente (ventas) contiene esas palabras; si un folio sigue
     * coincidiendo con más de un documento no se suma y se avisa. Las notas de crédito restan.
     */
    public function sumarFacturas(Request $r)
    {
        $this->verificarToken($r);

        $folios = collect(explode(',', (string) $r->query('folios', '')))
            ->map(fn ($f) => (int) preg_replace('/\D/', '', $f))
            ->filter(fn ($f) => $f > 0)->unique()->values()->take(30)->all();
        if (count($folios) < 1) {
            return response()->json(['ok' => false, 'error' => 'Indica los folios a sumar. Ej: 270123, 270456'], 422);
        }
        $q    = trim((string) $r->query('q', ''));
        $lado = $r->query('lado');

        $norm = function (string $s): string {
            $s = mb_strtolower($s);
            $s = strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
            return trim(preg_replace('/[^a-z0-9]+/', ' ', $s));
        };
        $palabras = array_values(array_filter(explode(' ', $norm($q))));
        $coincide = function (?string $nombre) use ($palabras, $norm): bool {
            if (!$palabras) {
                return true;
            }
            $n = $norm((string) $nombre);
            foreach ($palabras as $p) {
                if (!str_contains($n, $p)) {
                    return false;
                }
            }
            return true;
        };

        $docs = [];       // documentos que sí se suman
        $noEncontrados = [];
        $ambiguos = [];
        foreach ($folios as $folio) {
            $cand = [];
            if ($lado !== 'venta') {
                foreach ($this->buscarCompras($folio) as $c) {
                    if ($coincide($c['proveedor'] ?? null)) {
                        $cand[] = ['lado' => 'compra', 'folio' => $folio, 'quien' => $c['proveedor'], 'tipo' => $c['tipo'], 'nc' => (bool) $c['es_nc'],
                                   'fecha' => $c['fecha'], 'neto' => (int) $c['neto'], 'iva' => (int) $c['iva'], 'total' => (int) $c['total']];
                    }
                }
            }
            if ($lado !== 'compra') {
                foreach ($this->buscarVentas($folio) as $v) {
                    if (($v['tipo'] ?? '') === 'Boleta') {
                        continue;   // se suman facturas
                    }
                    if ($coincide($v['cliente'] ?? null)) {
                        $total = (int) $v['total'];
                        $neto  = (int) round($total / 1.19);
                        $cand[] = ['lado' => 'venta', 'folio' => $folio, 'quien' => $v['cliente'], 'tipo' => $v['tipo'], 'nc' => (bool) $v['es_nc'],
                                   'fecha' => $v['fecha'], 'neto' => $neto, 'iva' => $total - $neto, 'total' => $total];
                    }
                }
            }
            if (count($cand) === 0) {
                $noEncontrados[] = $folio;
            } elseif (count($cand) === 1) {
                $docs[] = $cand[0];
            } else {
                $ambiguos[] = ['folio' => $folio, 'opciones' => array_map(fn ($c) => ($c['lado'] === 'compra' ? 'compra' : 'venta') . ' · ' . $c['quien'], $cand)];
            }
        }

        // Sumas por lado (las notas de crédito restan)
        $sumas = [];
        foreach ($docs as $d) {
            $sg = $d['nc'] ? -1 : 1;
            $sumas[$d['lado']] ??= ['neto' => 0, 'iva' => 0, 'total' => 0, 'n' => 0];
            $sumas[$d['lado']]['neto']  += $sg * $d['neto'];
            $sumas[$d['lado']]['iva']   += $sg * $d['iva'];
            $sumas[$d['lado']]['total'] += $sg * $d['total'];
            $sumas[$d['lado']]['n']++;
        }

        $m = fn (int $n) => ($n < 0 ? '−' : '') . $this->clp(abs($n));
        $lineas = [];
        foreach (['compra' => 'compra', 'venta' => 'venta'] as $clave => $rotulo) {
            $grupo = array_values(array_filter($docs, fn ($d) => $d['lado'] === $clave));
            if (!$grupo) {
                continue;
            }
            // Un mismo proveedor puede venir con mayúsculas distintas ("HAUSTEK CHILE SPA" / "Haustek Chile SpA")
            $quienes = array_values(array_intersect_key(
                array_map(fn ($d) => trim((string) $d['quien']), $grupo),
                array_unique(array_map(fn ($d) => mb_strtolower(trim((string) $d['quien'])), $grupo))
            ));
            $lineas[] = "🧾 *Facturas de {$rotulo}*" . (count($quienes) === 1 ? " · {$quienes[0]}" : '');
            foreach ($grupo as $d) {
                $sg = $d['nc'] ? -1 : 1;
                $etq = $d['nc'] ? 'NC' : ($d['tipo'] === 'Factura' ? 'Factura' : $d['tipo']);
                $quien = count($quienes) > 1 ? ' · ' . $d['quien'] : '';
                $lineas[] = "• {$d['folio']} · {$etq} · {$d['fecha']}{$quien} · Neto {$m($sg * $d['neto'])} · Total {$m($sg * $d['total'])}";
            }
            $s = $sumas[$clave];
            $lineas[] = "*Suma ({$s['n']}):* neto {$m($s['neto'])} · IVA {$m($s['iva'])} · *total {$m($s['total'])}*";
            $lineas[] = '';
        }
        if (isset($sumas['compra'], $sumas['venta'])) {
            $lineas[] = '_Hay facturas de compra y de venta: están sumadas por separado._';
        }
        if (!$docs) {
            $lineas[] = '🔎 No encontré ninguna de esas facturas' . ($q !== '' ? " de «{$q}»" : '') . '.';
        }
        if ($noEncontrados) {
            $lineas[] = '⚠️ No encontré el folio ' . implode(', ', $noEncontrados) . ($q !== '' ? " de «{$q}»" : '') . '.';
        }
        foreach ($ambiguos as $a) {
            $lineas[] = "⚠️ El folio {$a['folio']} coincide con varios documentos (" . implode('; ', $a['opciones']) . '): no lo sumé. Indícame el proveedor o cliente.';
        }

        return response()->json([
            'ok'             => true,
            'texto'          => trim(implode("\n", $lineas)),
            'documentos'     => $docs,
            'sumas'          => $sumas,
            'no_encontrados' => $noEncontrados,
            'ambiguos'       => $ambiguos,
        ]);
    }

    /** Nombre comercial → palabra que aparece en la razón social de la factura. */
    private const ALIAS_PROVEEDOR = ['winhouse' => 'haustek'];

    /**
     * GET /api/bot/producto-compras?token=XXXX&proveedor=haustek&producto=manilla milano[&n=5][&modo=suma|ultima]
     *  - modo=suma (por defecto): toma las últimas N facturas de compra del proveedor y suma las UNIDADES de las
     *    líneas cuyo nombre contiene todas las palabras del producto (para chequear lo que llegó contra lo facturado).
     *    Lista cada factura (también las que no traen el producto) y el total por producto/unidad.
     *  - modo=ultima: cuándo fue la última vez que se compró ese producto (últimas 3 compras que lo traen).
     * El proveedor se busca por razón social o RUT; "winhouse" equivale a Haustek.
     */
    public function productoCompras(Request $r)
    {
        $this->verificarToken($r);

        $norm = function (string $s): string {
            $s = mb_strtolower($s);
            $s = strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
            return trim(preg_replace('/[^a-z0-9]+/', ' ', $s));
        };
        $palabras = fn (string $s) => array_values(array_filter(explode(' ', $norm($s))));

        $provP = array_map(fn ($p) => self::ALIAS_PROVEEDOR[$p] ?? $p, $palabras((string) $r->query('proveedor', '')));
        // Singular/plural: "manillas" encuentra "MANILLA ..." (se quita la s final de palabras largas)
        $prodP = array_map(fn ($p) => strlen($p) > 4 && str_ends_with($p, 's') ? substr($p, 0, -1) : $p, $palabras((string) $r->query('producto', '')));
        $modo  = $r->query('modo') === 'ultima' ? 'ultima' : 'suma';
        $n     = max(1, min(15, (int) $r->query('n', 5)));

        if (!$provP || !$prodP) {
            return response()->json(['ok' => false, 'error' => 'Indica el proveedor y el producto. Ej: manillas milano de haustek'], 422);
        }

        $q = DB::table('compras')
            ->whereIn('compras.tipo_dte', [33, 34])
            ->where(function ($o) use ($provP) {
                foreach ($provP as $p) {
                    $o->where(fn ($w) => $w->where('compras.nombre_emisor', 'like', "%$p%")
                                           ->orWhere('compras.rut_emisor', 'like', "%$p%"));
                }
            });

        $lineasDe = function (array $ids) use ($prodP) {
            return DB::table('compra_items')->whereIn('compra_id', $ids)
                ->where(function ($o) use ($prodP) {
                    foreach ($prodP as $p) {
                        $o->where('nombre', 'like', "%$p%");
                    }
                })
                ->orderBy('id')->get(['compra_id', 'nombre', 'unidad', 'cantidad', 'precio_unitario', 'descuento']);
        };
        $cant = fn ($x) => rtrim(rtrim(number_format((float) $x, 3, ',', ''), '0'), ',');
        $fecha = fn ($f) => $f ? \Carbon\Carbon::parse($f)->format('d/m/Y') : 's/f';
        $prodTxt = trim((string) $r->query('producto', ''));

        if ($modo === 'ultima') {
            $ids = (clone $q)->whereExists(function ($e) use ($prodP) {
                    $e->select(DB::raw(1))->from('compra_items')->whereColumn('compra_items.compra_id', 'compras.id');
                    foreach ($prodP as $p) {
                        $e->where('compra_items.nombre', 'like', "%$p%");
                    }
                })
                ->orderByDesc('compras.fecha_emision')->orderByDesc('compras.id')->limit(3)
                ->get(['compras.id', 'compras.folio', 'compras.nombre_emisor', 'compras.fecha_emision']);

            if ($ids->isEmpty()) {
                return response()->json(['ok' => true, 'texto' => "🔎 No encontré compras de «{$prodTxt}» a ese proveedor.", 'compras' => []]);
            }
            $lineas = $lineasDe($ids->pluck('id')->all())->groupBy('compra_id');
            $out = ["🛒 *Última compra de «{$prodTxt}»* — {$ids[0]->nombre_emisor}"];
            $datos = [];
            foreach ($ids as $c) {
                $out[] = "• Factura {$c->folio} · {$fecha($c->fecha_emision)}";
                foreach ($lineas[$c->id] ?? [] as $l) {
                    $neto = (int) ($l->descuento > 0 ? round($l->precio_unitario * (1 - $l->descuento / 100)) : $l->precio_unitario);
                    $out[] = "    {$cant($l->cantidad)} {$l->unidad} {$l->nombre} — {$this->clp($neto)} neto c/u";
                    $datos[] = ['folio' => $c->folio, 'fecha' => $c->fecha_emision, 'nombre' => $l->nombre, 'cantidad' => (float) $l->cantidad, 'unidad' => $l->unidad, 'neto_unitario' => $neto];
                }
            }
            return response()->json(['ok' => true, 'texto' => implode("\n", $out), 'compras' => $datos]);
        }

        // modo suma
        $facturas = (clone $q)->orderByDesc('compras.fecha_emision')->orderByDesc('compras.id')->limit($n)
            ->get(['compras.id', 'compras.folio', 'compras.nombre_emisor', 'compras.fecha_emision']);
        if ($facturas->isEmpty()) {
            return response()->json(['ok' => true, 'texto' => '🔎 No encontré facturas de compra de ese proveedor.', 'facturas' => []]);
        }
        $lineas = $lineasDe($facturas->pluck('id')->all())->groupBy('compra_id');

        $totales = [];   // "nombre|unidad" => cantidad
        $out = ["🧾 *«{$prodTxt}» en las últimas {$facturas->count()} facturas* — {$facturas[0]->nombre_emisor}"];
        $datos = [];
        foreach ($facturas as $f) {
            $ls = $lineas[$f->id] ?? collect();
            $out[] = "• Factura {$f->folio} · {$fecha($f->fecha_emision)}" . ($ls->isEmpty() ? ' — ⚠️ no trae este producto' : '');
            foreach ($ls as $l) {
                $out[] = "    {$cant($l->cantidad)} {$l->unidad} {$l->nombre}";
                $k = trim($l->nombre) . '|' . trim((string) $l->unidad);
                $totales[$k] = ($totales[$k] ?? 0) + (float) $l->cantidad;
            }
            $datos[] = ['folio' => $f->folio, 'fecha' => $f->fecha_emision, 'cantidad' => (float) $ls->sum('cantidad')];
        }
        $out[] = '';
        if (!$totales) {
            $out[] = "🔎 Ninguna de esas facturas trae «{$prodTxt}».";
        } else {
            $out[] = '*Total a recibir:*';
            foreach ($totales as $k => $t) {
                [$nombre, $un] = explode('|', $k);
                $out[] = "• *{$cant($t)}* {$un} — {$nombre}";
            }
            $unidades = array_unique(array_map(fn ($k) => explode('|', $k)[1], array_keys($totales)));
            if (count($unidades) > 1) {
                $out[] = '_Ojo: hay unidades distintas (ej. caja y unidad); no las mezclo._';
            }
        }

        return response()->json(['ok' => true, 'texto' => implode("\n", $out), 'facturas' => $datos, 'totales' => $totales]);
    }

    private const TIPOS_COMPRA = [33 => 'Factura', 34 => 'Factura exenta', 56 => 'Nota de débito', 61 => 'Nota de crédito'];

    private function buscarCompras(int $folio): array
    {
        $ef = app(CuentasPorPagarController::class)->efectivoPagadoSub();

        $rows = DB::table('compras')
            ->leftJoin($ef, 'ef.compra_id', '=', 'compras.id')
            ->where('compras.folio', $folio)
            ->orderByDesc('compras.fecha_emision')
            ->limit(3)
            ->get(['compras.id', 'compras.tipo_dte', 'compras.nombre_emisor', 'compras.rut_emisor',
                   'compras.fecha_emision', 'compras.neto', 'compras.iva', 'compras.total',
                   'compras.pagado_historico', 'compras.pdf_url',
                   DB::raw('COALESCE(ef.monto_pagado_efectivo, 0) as pagado')]);

        return $rows->map(function ($c) {
            $items = DB::table('compra_items')->where('compra_id', $c->id)->orderBy('id')->limit(6)
                ->get(['cantidad', 'unidad', 'nombre', 'precio_unitario', 'descuento']);
            $nItems = DB::table('compra_items')->where('compra_id', $c->id)->count();

            return [
                'tipo'      => self::TIPOS_COMPRA[(int) $c->tipo_dte] ?? "DTE {$c->tipo_dte}",
                'es_nc'     => (int) $c->tipo_dte === 61,
                'proveedor' => $c->nombre_emisor,
                'rut'       => $c->rut_emisor,
                'fecha'     => $c->fecha_emision ? \Carbon\Carbon::parse($c->fecha_emision)->format('d/m/Y') : null,
                'neto'      => (int) $c->neto,
                'iva'       => (int) $c->iva,
                'total'     => (int) $c->total,
                'pagado'    => (int) round($c->pagado),
                'historico' => (bool) $c->pagado_historico,
                'pdf_url'   => $c->pdf_url,
                'n_items'   => $nItems,
                'items'     => $items->map(fn ($i) => [
                    'cantidad' => (float) $i->cantidad,
                    'unidad'   => $i->unidad,
                    'nombre'   => $i->nombre,
                    'neto'     => (int) ($i->descuento > 0 ? round($i->precio_unitario * (1 - $i->descuento / 100)) : $i->precio_unitario),
                ])->all(),
            ];
        })->all();
    }

    private function buscarVentas(int $folio): array
    {
        // Facturas / NC: reutiliza el registro de ventas (trae cobrado y pendiente).
        $data = app(CuentasPorCobrarController::class)
            ->registroVentas(new Request(['buscar' => (string) $folio]))
            ->getData(true);

        $docs = collect($data['documentos'] ?? [])
            ->filter(fn ($d) => (string) ($d['numero_documento_bsale'] ?? '') === (string) $folio)
            ->take(3)
            ->map(fn ($d) => [
                'tipo'      => !empty($d['es_nc']) ? 'Nota de crédito' : 'Factura',
                'es_nc'     => (bool) ($d['es_nc'] ?? false),
                'cliente'   => $d['razon_social'] ?? null,
                'rut'       => $d['identification'] ?? null,
                'fecha'     => !empty($d['fecha_emision']) ? \Carbon\Carbon::parse($d['fecha_emision'])->format('d/m/Y') : null,
                'total'     => (int) round($d['monto'] ?? 0),
                'cobrado'   => (int) round($d['monto_cobrado'] ?? 0),
                'pendiente' => (int) round($d['pendiente'] ?? 0),
                'pdf_url'   => $d['url_pdf_bsale'] ?? null,
            ])->values()->all();

        // Boletas: no están en el registro de ventas (se concilian por resumen mensual).
        $boletas = DB::table('documentos_facturacion as df')
            ->leftJoin('clientes as cl', 'cl.id', '=', 'df.cliente_id')
            ->where('df.estado', 'emitido')
            ->where('df.tipo_documento_bsale_id', 1)
            ->where('df.numero_documento_bsale', $folio)
            ->limit(2)
            ->get(['df.fecha_emision', 'df.monto', 'df.forma_pago', 'df.url_pdf_bsale',
                   DB::raw('COALESCE(cl.razon_social, df.bsale_cliente_nombre) as cliente')])
            ->map(fn ($b) => [
                'tipo'       => 'Boleta',
                'es_nc'      => false,
                'cliente'    => $b->cliente,
                'rut'        => null,
                'fecha'      => $b->fecha_emision ? \Carbon\Carbon::parse($b->fecha_emision)->format('d/m/Y') : null,
                'total'      => (int) round($b->monto),
                'forma_pago' => $b->forma_pago,
                'pdf_url'    => $b->url_pdf_bsale,
            ])->all();

        return array_merge($docs, $boletas);
    }

    private function formatearFacturas(int $folio, array $compras, array $ventas): string
    {
        if (!$compras && !$ventas) {
            return "🔎 No encontré ningún documento con el folio {$folio}.";
        }

        $partes = [];

        foreach ($compras as $c) {
            $partes[] = ($partes ? '' : null);
            $partes[] = "🧾 *{$c['tipo']} de compra N° {$folio}*";
            $partes[] = "Proveedor: {$c['proveedor']}" . ($c['rut'] ? " ({$c['rut']})" : '');
            $partes[] = "Fecha: {$c['fecha']}";
            $partes[] = "Neto {$this->clp($c['neto'])} · IVA {$this->clp($c['iva'])} · *Total {$this->clp($c['total'])}*";

            if ($c['historico']) {
                $partes[] = 'Estado: ✅ pagada (histórica)';
            } elseif ($c['es_nc']) {
                $partes[] = 'Estado: nota de crédito';
            } else {
                $pend = $c['total'] - $c['pagado'];
                if ($pend <= 1)            $partes[] = 'Estado: ✅ pagada';
                elseif ($c['pagado'] > 0)  $partes[] = "Estado: ⚠️ pago parcial — pagado {$this->clp($c['pagado'])}, pendiente {$this->clp($pend)}";
                else                       $partes[] = "Estado: ⏳ pendiente de pago ({$this->clp($pend)})";
            }

            if ($c['items']) {
                $partes[] = "Detalle ({$c['n_items']} línea" . ($c['n_items'] === 1 ? '' : 's') . '):';
                foreach ($c['items'] as $i) {
                    $cant = rtrim(rtrim(number_format($i['cantidad'], 2, ',', ''), '0'), ',');
                    $partes[] = '• ' . trim("{$cant} {$i['unidad']}") . " {$i['nombre']} — {$this->clp($i['neto'])} neto c/u";
                }
                if ($c['n_items'] > count($c['items'])) {
                    $partes[] = '• … y ' . ($c['n_items'] - count($c['items'])) . ' más';
                }
            }
            if ($c['pdf_url']) $partes[] = "PDF: {$c['pdf_url']}";
        }

        foreach ($ventas as $v) {
            $partes[] = ($partes ? '' : null);
            $partes[] = "🧾 *{$v['tipo']} de venta N° {$folio}*";
            $partes[] = "Cliente: {$v['cliente']}" . (!empty($v['rut']) ? " ({$v['rut']})" : '');
            $partes[] = "Fecha: {$v['fecha']}";
            $partes[] = "*Total {$this->clp($v['total'])}*";

            if (isset($v['pendiente'])) {
                if ($v['es_nc'])                    $partes[] = 'Estado: nota de crédito';
                elseif (abs($v['pendiente']) <= 1)  $partes[] = '✅ Cobrada completa';
                else                                $partes[] = "Cobrado {$this->clp($v['cobrado'])} · ⏳ pendiente {$this->clp($v['pendiente'])}";
            } elseif (!empty($v['forma_pago'])) {
                $partes[] = "Forma de pago: {$v['forma_pago']}";
            }
            if (!empty($v['pdf_url'])) $partes[] = "PDF: {$v['pdf_url']}";
        }

        $partes = array_filter($partes, fn ($p) => $p !== null);
        if (count($compras) + count($ventas) > 1) {
            array_unshift($partes, "_Hay varios documentos con el folio {$folio}:_", '');
        }

        return implode("\n", $partes);
    }

    /**
     * GET /api/bot/facturas?token=XXXX&q=haustek[&n=5&lado=compra|venta]
     * Últimas N facturas de un proveedor (compras) y/o de un cliente (ventas),
     * buscando por nombre o RUT. Solo facturas (no notas de crédito ni boletas).
     */
    public function facturas(Request $r)
    {
        $this->verificarToken($r);

        $q    = trim((string) $r->query('q', ''));
        $n    = max(1, min(15, (int) $r->query('n', 5)));
        $lado = $r->query('lado');
        if (mb_strlen($q) < 2) {
            return response()->json(['ok' => false, 'error' => 'Indica el proveedor o cliente'], 422);
        }

        $palabras = array_filter(explode(' ', preg_replace('/\s+/', ' ', $q)));
        $compras  = $lado === 'venta'  ? [] : $this->listarCompras($palabras, $n);
        $ventas   = $lado === 'compra' ? [] : $this->listarVentas($q, $n);

        return response()->json([
            'ok'      => true,
            'q'       => $q,
            'texto'   => $this->formatearListado($q, $n, $compras, $ventas),
            'compras' => $compras,
            'ventas'  => $ventas,
        ]);
    }

    private function listarCompras(array $palabras, int $n): array
    {
        $ef = app(CuentasPorPagarController::class)->efectivoPagadoSub();

        return DB::table('compras')
            ->leftJoin($ef, 'ef.compra_id', '=', 'compras.id')
            ->whereIn('compras.tipo_dte', [33, 34])
            ->where(function ($o) use ($palabras) {
                foreach ($palabras as $p) {
                    $o->where(fn ($w) => $w->where('compras.nombre_emisor', 'like', "%$p%")
                                           ->orWhere('compras.rut_emisor', 'like', "%$p%"));
                }
            })
            ->orderByDesc('compras.fecha_emision')
            ->orderByDesc('compras.id')
            ->limit($n)
            ->get(['compras.folio', 'compras.nombre_emisor', 'compras.fecha_emision', 'compras.total',
                   'compras.pagado_historico', DB::raw('COALESCE(ef.monto_pagado_efectivo, 0) as pagado')])
            ->map(fn ($c) => [
                'folio'     => $c->folio,
                'quien'     => $c->nombre_emisor,
                'fecha'     => $c->fecha_emision ? \Carbon\Carbon::parse($c->fecha_emision)->format('d/m/Y') : null,
                'total'     => (int) $c->total,
                'pendiente' => $c->pagado_historico ? 0 : max(0, (int) $c->total - (int) round($c->pagado)),
                'pagado'    => (int) round($c->pagado),
            ])->all();
    }

    private function listarVentas(string $q, int $n): array
    {
        $data = app(CuentasPorCobrarController::class)
            ->registroVentas(new Request(['buscar' => $q]))
            ->getData(true);

        return collect($data['documentos'] ?? [])
            ->filter(fn ($d) => empty($d['es_nc']) && !empty($d['numero_documento_bsale']))
            ->take($n)
            ->map(fn ($d) => [
                'folio'     => $d['numero_documento_bsale'],
                'quien'     => $d['razon_social'] ?? null,
                'fecha'     => !empty($d['fecha_emision']) ? \Carbon\Carbon::parse($d['fecha_emision'])->format('d/m/Y') : null,
                'total'     => (int) round($d['monto'] ?? 0),
                'pendiente' => max(0, (int) round($d['pendiente'] ?? 0)),
                'pagado'    => (int) round($d['monto_cobrado'] ?? 0),
            ])->values()->all();
    }

    private function formatearListado(string $q, int $n, array $compras, array $ventas): string
    {
        if (!$compras && !$ventas) {
            return "🔎 No encontré facturas de \"{$q}\" (busco por nombre o RUT del proveedor o cliente).";
        }

        $bloque = function (string $titulo, array $filas, string $verbo) {
            $nombres = array_values(array_unique(array_filter(array_column($filas, 'quien'))));
            $unico   = count($nombres) === 1;
            $out     = ['', '🧾 *' . $titulo . ($unico ? " — {$nombres[0]}" : '') . '*'];
            $pend    = 0;
            foreach ($filas as $f) {
                $estado = $f['pendiente'] > 0
                    ? ($f['pagado'] > 0 ? "⚠️ parcial, {$verbo} {$this->clp($f['pendiente'])}" : "⏳ {$verbo} {$this->clp($f['pendiente'])}")
                    : '✅';
                $quien = $unico ? '' : " — {$f['quien']}";
                $out[] = "• N° {$f['folio']} — {$f['fecha']} — {$this->clp($f['total'])} — {$estado}{$quien}";
                $pend += $f['pendiente'];
            }
            if ($pend > 0) $out[] = "_Total {$verbo} en estas: {$this->clp($pend)}_";
            return $out;
        };

        $partes = [];
        if ($compras) $partes = array_merge($partes, $bloque('Últimas ' . count($compras) . ' facturas de compra', $compras, 'por pagar'));
        if ($ventas)  $partes = array_merge($partes, $bloque('Últimas ' . count($ventas) . ' facturas de venta', $ventas, 'por cobrar'));

        return ltrim(implode("\n", $partes), "\n");
    }

    /**
     * GET /api/bot/clientes?token=XXXX&q=juan perez
     * Busca clientes por nombre, razón social o RUT (hasta 5), con su % de descuento.
     */
    public function clientes(Request $r)
    {
        $this->verificarToken($r);

        $q = trim((string) $r->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['ok' => false, 'error' => 'Texto de búsqueda muy corto'], 422);
        }

        $encontrados = collect(app(ClienteController::class)->buscar(new Request(['q' => $q]))->getData(true))->take(5);
        $desc = DB::table('clientes')->whereIn('id', $encontrados->pluck('id'))->pluck('descuento_productos', 'id');

        return response()->json([
            'ok'       => true,
            'clientes' => $encontrados->map(fn ($c) => [
                'id'                  => $c['id'],
                'nombre'              => $c['razon_social'] ?: trim(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? '')),
                'rut'                 => $c['identification'] ?? null,
                'telefono'            => $c['phone'] ?? null,
                'descuento_productos' => (float) ($desc[$c['id']] ?? 0),
            ])->values(),
        ]);
    }

    /**
     * POST /api/bot/cotizacion?token=XXXX[&confirmar=1]
     * Body: { cliente_id, observaciones?, items: [
     *   { lista_precio_id?, nombre?, cantidad, precio?, incluye_iva?, descuento? } ] }
     *
     * - Ítem de lista: indica lista_precio_id (el precio sale de la lista, con el descuento
     *   del cliente). Si además trae `precio`, ese precio manual manda.
     * - Ítem libre: sin lista_precio_id; requiere nombre y precio manual.
     * - `precio` es NETO salvo que `incluye_iva` sea true (se convierte a neto).
     *
     * Sin `confirmar` solo devuelve la vista previa. Con `confirmar=1` crea la cotización
     * (misma que Cotización Rápida) y devuelve el link público del PDF.
     */
    public function cotizacion(Request $r)
    {
        $this->verificarToken($r);

        $cli = DB::table('clientes')->where('id', (int) $r->input('cliente_id'))->first();
        if (!$cli) {
            return response()->json(['ok' => false, 'error' => 'Cliente no encontrado. Búscalo primero con buscar_cliente.'], 422);
        }

        $items = $r->input('items');
        if (!is_array($items) || !$items) {
            return response()->json(['ok' => false, 'error' => 'La cotización no tiene ítems.'], 422);
        }
        if (count($items) > 30) {
            return response()->json(['ok' => false, 'error' => 'Máximo 30 ítems por cotización.'], 422);
        }

        [$norm, $errores] = $this->normalizarItemsCotizacion($items, (float) ($cli->descuento_productos ?? 0));
        if ($errores) {
            return response()->json(['ok' => false, 'error' => implode(' | ', $errores)], 422);
        }

        $neto    = (int) round(array_sum(array_column($norm, 'total')));
        $nombre  = $cli->razon_social ?: trim("{$cli->first_name} {$cli->last_name}");
        $texto   = $this->formatearCotizacion($nombre, $cli->identification ?? null, $norm, $neto, (float) ($cli->descuento_productos ?? 0));
        $out     = ['ok' => true, 'texto' => $texto, 'neto' => $neto, 'total_con_iva' => (int) round($neto * 1.19)];

        if (!filter_var($r->query('confirmar', false), FILTER_VALIDATE_BOOLEAN)) {
            return response()->json($out);
        }

        // Vendedor: configurable (BOT_VENDEDOR_ID); si no, el fallback habitual de guardarCotizacion.
        $vid = config('services.bot.vendedor_id');
        if ($vid && ($u = \App\Models\User::find((int) $vid))) {
            auth()->setUser($u);
        }

        $resp = app(VentaExpressController::class)->guardarCotizacion(new Request([
            'cliente_id'    => $cli->id,
            'observaciones' => $r->input('observaciones'),
            'items'         => array_map(fn ($i) => [
                'nombre'      => $i['nombre'],
                'cantidad'    => $i['cantidad'],
                'precio'      => $i['precio'],
                'descuento'   => $i['descuento'],
                'producto_id' => $i['producto_id'],
            ], $norm),
        ]))->getData(true);

        $cot = \App\Models\Cotizacion::find($resp['cotizacion_id'] ?? 0);
        if (!$cot) {
            return response()->json(['ok' => false, 'error' => 'No se pudo crear la cotización.'], 500);
        }

        return response()->json($out + [
            'cotizacion_id' => $cot->id,
            'url'           => url("/p/cotizacion/{$cot->publicToken()}"),
        ]);
    }

    // Deja cada ítem con nombre, cantidad, precio NETO, descuento y total de línea.
    private function normalizarItemsCotizacion(array $items, float $descCliente): array
    {
        $norm = [];
        $errores = [];

        foreach (array_values($items) as $idx => $it) {
            $n = $idx + 1;
            $cant = (float) ($it['cantidad'] ?? 0);
            if ($cant <= 0) { $errores[] = "Ítem {$n}: la cantidad debe ser mayor que 0"; continue; }

            $precioManual = isset($it['precio']) && $it['precio'] !== '' ? (float) $it['precio'] : null;
            if ($precioManual !== null && $precioManual < 0) { $errores[] = "Ítem {$n}: precio inválido"; continue; }
            if ($precioManual !== null && !empty($it['incluye_iva'])) {
                $precioManual = $precioManual / 1.19; // el usuario dio el precio con IVA
            }

            $productoId = null;
            $esLista    = !empty($it['lista_precio_id']);

            if ($esLista) {
                $lp = DB::table('lista_precios as lp')
                    ->join('productos as p', 'p.id', '=', 'lp.producto_id')
                    ->leftJoin('colores as c', 'c.id', '=', 'lp.color_id')
                    ->leftJoin('producto_color_proveedor as pcp', 'pcp.id', '=', 'lp.producto_color_proveedor_id')
                    ->leftJoin('colores as c2', 'c2.id', '=', 'pcp.color_id')
                    ->where('lp.id', (int) $it['lista_precio_id'])->where('lp.activo', 1)
                    ->first(['lp.producto_id', 'lp.precio_venta', 'p.nombre',
                             DB::raw('COALESCE(c.nombre, c2.nombre) as color')]);
                if (!$lp) { $errores[] = "Ítem {$n}: producto de lista no encontrado (búscalo de nuevo)"; continue; }

                $nombre     = $lp->nombre . ($lp->color ? " — {$lp->color}" : '');
                $precio     = $precioManual ?? (float) $lp->precio_venta;
                $productoId = (int) $lp->producto_id;
                // Descuento del cliente solo sobre productos de lista y si no se fijó precio manual
                $desc       = isset($it['descuento']) ? (float) $it['descuento'] : ($precioManual === null ? $descCliente : 0);
            } else {
                $nombre = trim((string) ($it['nombre'] ?? ''));
                if ($nombre === '')        { $errores[] = "Ítem {$n}: falta el nombre/descripción"; continue; }
                if ($precioManual === null) { $errores[] = "Ítem {$n} ({$nombre}): falta el precio"; continue; }
                $precio = $precioManual;
                $desc   = (float) ($it['descuento'] ?? 0);
            }

            $desc = max(0, min(100, $desc));
            $norm[] = [
                'nombre'      => $nombre,
                'cantidad'    => $cant,
                'precio'      => round($precio),
                'descuento'   => $desc,
                'producto_id' => $productoId,
                'es_libre'    => !$esLista,
                'total'       => round($precio) * $cant * (1 - $desc / 100),
            ];
        }

        return [$norm, $errores];
    }

    private function formatearCotizacion(string $cliente, ?string $rut, array $norm, int $neto, float $descCliente): string
    {
        $partes = ['📝 *Cotización para ' . $cliente . '*' . ($rut ? " ({$rut})" : '')];

        foreach ($norm as $i => $it) {
            $cant = rtrim(rtrim(number_format($it['cantidad'], 2, ',', ''), '0'), ',');
            $desc = $it['descuento'] > 0 ? " (-" . rtrim(rtrim(number_format($it['descuento'], 2, ',', ''), '0'), ',') . '%)' : '';
            $tag  = $it['es_libre'] ? ' _(libre)_' : '';
            $partes[] = ($i + 1) . ". {$cant} x {$it['nombre']}{$tag} — {$this->clp($it['precio'])} c/u{$desc} = {$this->clp($it['total'])}";
        }

        $iva = (int) round($neto * 0.19);
        $partes[] = '';
        $partes[] = "*Neto {$this->clp($neto)}* · IVA {$this->clp($iva)} · *Total {$this->clp($neto + $iva)}*";

        return implode("\n", $partes);
    }

    // Última línea de compra de un producto (+color), vía producto_color_proveedor.
    private function ultimaCompra(int $productoId, ?int $colorId): ?array
    {
        $buscar = fn (?int $color) => DB::table('compra_items as ci')
            ->join('compras as co', 'co.id', '=', 'ci.compra_id')
            ->join('producto_color_proveedor as pcp', 'pcp.id', '=', 'ci.pcp_id')
            ->leftJoin('colores as cc', 'cc.id', '=', 'pcp.color_id')
            ->where('pcp.producto_id', $productoId)
            ->when($color, fn ($q) => $q->where('pcp.color_id', $color))
            ->orderByDesc('co.fecha_emision')
            ->orderByDesc('co.id')
            ->first(['co.fecha_emision', 'co.nombre_emisor', 'co.folio', 'co.tipo_dte',
                     'ci.precio_unitario', 'ci.descuento', 'ci.cantidad', 'ci.unidad',
                     'cc.nombre as color_compra']);

        $fila = $buscar($colorId);
        $otroColor = null;
        // Los colores de la lista y de las compras no siempre coinciden: si no hay
        // compra del mismo color, se muestra la última del producto indicando el color.
        if (!$fila && $colorId) {
            $fila = $buscar(null);
            $otroColor = $fila?->color_compra;
        }

        if (!$fila) {
            return null;
        }

        $neto = $fila->descuento > 0
            ? round($fila->precio_unitario * (1 - $fila->descuento / 100))
            : $fila->precio_unitario;

        return [
            'fecha'     => \Carbon\Carbon::parse($fila->fecha_emision)->format('d/m/Y'),
            'proveedor' => $fila->nombre_emisor,
            'folio'     => $fila->folio,
            'precio'    => (int) $neto,
            'cantidad'  => (float) $fila->cantidad,
            'unidad'    => $fila->unidad,
            'color'     => $otroColor, // solo si no hubo compra del color de la lista
        ];
    }

    private function clp($n): string
    {
        return '$' . number_format((float) $n, 0, ',', '.');
    }

    private function formatearPrecios(string $q, array $items, int $total, array $compras = []): string
    {
        if (empty($items) && empty($compras)) {
            return "🔎 No encontré \"{$q}\" ni en la lista de precios ni en las facturas de compra.";
        }

        $partes = ["🔎 *{$q}*"];
        if (empty($items)) {
            $partes[] = '_No está en la lista de precios; esto encontré en facturas de compra:_';
        }
        foreach ($items as $it) {
            $nombre = $it['producto'] . ($it['color'] ? " — {$it['color']}" : '');
            $iva    = (int) round($it['precio_venta'] * 1.19);

            $partes[] = '';
            $partes[] = "*{$nombre}*";
            $partes[] = "• Venta: {$this->clp($it['precio_venta'])} neto ({$this->clp($iva)} c/IVA)";
            $partes[] = '• Costo lista: ' . ($it['precio_costo'] > 0 ? $this->clp($it['precio_costo']) . ' neto' : 's/d');

            $uc = $it['ultima_compra'];
            if ($uc) {
                $cant = rtrim(rtrim(number_format($uc['cantidad'], 2, ',', ''), '0'), ',');
                $aviso = $uc['color'] ? " _(color {$uc['color']})_" : '';
                $partes[] = "• Última compra: {$uc['fecha']} a {$uc['proveedor']} — {$this->clp($uc['precio'])} neto x " . trim("{$cant} {$uc['unidad']}") . " (factura {$uc['folio']}){$aviso}";
            } else {
                $partes[] = '• Última compra: sin registro';
            }
        }

        if ($total > count($items)) {
            $partes[] = '';
            $partes[] = "_Hay {$total} coincidencias, muestro " . count($items) . '. Sé más específico para acotar._';
        }

        if ($compras) {
            if ($items) {
                $partes[] = '';
                $partes[] = '🧾 *En facturas de compra:*';
            }
            foreach ($compras as $c) {
                $cant = rtrim(rtrim(number_format($c['cantidad'], 2, ',', ''), '0'), ',');
                $dto  = $c['descuento'] > 0 ? ", lista {$this->clp($c['lista'])} -" . rtrim(rtrim(number_format($c['descuento'], 2, ',', ''), '0'), ',') . '%' : '';
                $cod  = $c['codigo'] ? " ({$c['codigo']})" : '';
                $partes[] = '';
                $partes[] = "*{$c['nombre']}*{$cod}";
                $partes[] = "• Última compra: {$c['fecha']} a {$c['proveedor']} — *{$this->clp($c['neto'])} neto c/u*{$dto} x " . trim("{$cant} {$c['unidad']}") . " (factura {$c['folio']})";
                if ($c['veces'] > 1) $partes[] = "• Comprado {$c['veces']} veces en el historial";
            }
        }

        return implode("\n", $partes);
    }

    // Arma el mensaje para WhatsApp (formato *negrita* con asteriscos simples).
    private function formatearTexto(string $fecha, array $dias, array $ausentes, array $atrasos): string
    {
        $dia = \Carbon\Carbon::parse($fecha)->locale('es')->isoFormat('dddd D [de] MMMM');

        // Sin jornada asignada hoy (domingo, feriado, o sin horarios cargados).
        if (empty($dias)) {
            return "📋 *Asistencia — {$dia}*\nHoy no hay jornada con horario asignado.";
        }

        $partes = ["📋 *Asistencia — {$dia}*"];

        if (empty($ausentes)) {
            $partes[] = '✅ Todos marcaron asistencia.';
        } else {
            $n = count($ausentes);
            $partes[] = '';
            $partes[] = "⚠️ *No marcaron ({$n}):*";
            foreach ($ausentes as $d) {
                $partes[] = "• {$d['nombre']}";
            }
        }

        if (!empty($atrasos)) {
            $partes[] = '';
            $partes[] = '🕐 *Atrasos:*';
            foreach ($atrasos as $d) {
                $partes[] = "• {$d['nombre']} — marcó {$d['real']} (esperado {$d['esperada']}, +{$d['atraso_min']} min)";
            }
        }

        return implode("\n", $partes);
    }
}
