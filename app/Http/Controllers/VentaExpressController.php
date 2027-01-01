<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\DocumentoFacturacion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class VentaExpressController extends Controller
{
    private string $baseUrl;
    private ?string $accessToken;

    // forma_pago (string) → paymentTypeId de Bsale
    private array $paymentTypes = [
        'efectivo'        => 1,
        'tarjeta_credito' => 2,
        'nota_credito'    => 3,
        'credito'         => 4,
        'cheque'          => 5,
        'tarjeta_debito'  => 6,
        'abono'           => 7,
        'transferencia'   => 8,
        'webpay'          => 10,
        'mercadopago'     => 13,
    ];

    public function __construct()
    {
        $this->baseUrl     = config('services.bsale.base_url', 'https://api.bsale.cl/v1/');
        $this->accessToken = config('services.bsale.access_token');
    }

    /**
     * GET /api/venta-express/productos?q=  — busca productos de la app con precio de venta.
     */
    public function buscarProductos(Request $request)
    {
        $q = trim((string) $request->get('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }

        // Búsqueda flexible: cada palabra debe aparecer en el nombre o el color,
        // en cualquier orden y parcial (ej: "tub 80 blanco" → "Tubular 80 mm" + color "Blanco").
        $palabras = array_filter(explode(' ', preg_replace('/\s+/', ' ', $q)));

        $rows = DB::table('lista_precios as lp')
            ->join('productos as p', 'p.id', '=', 'lp.producto_id')
            ->leftJoin('colores as c', 'c.id', '=', 'lp.color_id')
            // Color legacy: vía producto_color_proveedor cuando la lista no tiene color_id directo
            ->leftJoin('producto_color_proveedor as pcp', 'pcp.id', '=', 'lp.producto_color_proveedor_id')
            ->leftJoin('colores as c2', 'c2.id', '=', 'pcp.color_id')
            // Proveedor de la combinación enlazada (dato INTERNO para no equivocarse al elegir; no va en el documento)
            ->leftJoin('proveedors as prv', 'prv.id', '=', 'pcp.proveedor_id')
            ->where('lp.activo', 1)
            ->where('lp.precio_venta', '>', 0)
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
            ->get(['lp.id', 'p.id as producto_id', 'p.nombre as producto',
                   DB::raw('COALESCE(c.nombre, c2.nombre) as color'),
                   DB::raw('COALESCE(c.id, c2.id) as color_id'),
                   'p.controla_stock', 'prv.nombre as proveedor',
                   'lp.producto_color_proveedor_id as pcp_id', 'pcp.receta_termopanel_id',
                   'lp.precio_venta', 'lp.precio_costo', 'p.tipo_producto_id']);

        // tipos 1, 2 y 7 = cristales/vidrios → se venden por m²
        $tiposVidrio = [1, 2, 7];

        // Stock actual de los productos que controlan inventario (para mostrarlo al vender)
        $skusTrack = $rows->where('controla_stock', 1)
            ->map(fn ($r) => [(int) $r->producto_id, $r->color_id]);
        $stockMap = [];
        if ($skusTrack->isNotEmpty()) {
            $movs = DB::table('inventario_movimientos')
                ->whereIn('producto_id', $skusTrack->pluck(0)->unique()->values())
                ->select('producto_id', 'color_id', DB::raw('SUM(cantidad) as stock'))
                ->groupBy('producto_id', 'color_id')
                ->get();
            foreach ($movs as $m) {
                $stockMap[$m->producto_id . '-' . ($m->color_id ?? '0')] = (float) $m->stock;
            }
        }

        $items = $rows->map(function ($r) use ($tiposVidrio, $stockMap) {
            $controla = (int) $r->controla_stock === 1;
            $key = $r->producto_id . '-' . ($r->color_id ?? '0');
            return [
                'id'           => $r->id, // lista_precio id (key único)
                'producto_id'  => $r->producto_id ?? null,
                'color_id'     => $r->color_id ?? null,
                'nombre'       => trim($r->producto . ($r->color ? " - {$r->color}" : '')),
                'precio_venta' => (float) $r->precio_venta,
                'costo'        => (float) $r->precio_costo, // para controlar margen mínimo al vender
                'es_vidrio'    => in_array((int) $r->tipo_producto_id, $tiposVidrio, true),
                // Interno (solo pantalla): de qué proveedor es la fila y si es fabricación propia (Vialum)
                'proveedor'    => $r->proveedor ?: null,
                'es_propio'    => $r->proveedor ? stripos($r->proveedor, 'vialum') !== false : false,
                // Combinación vendida y si es un termopanel que fabricamos (Vialum con receta): pide el color del separador
                'pcp_id'       => $r->pcp_id ? (int) $r->pcp_id : null,
                'fabrica_termopanel' => ($r->receta_termopanel_id && $r->proveedor && stripos($r->proveedor, 'vialum') !== false),
                // null = no controla stock; número = unidades disponibles
                'stock'        => $controla ? ($stockMap[$key] ?? 0) : null,
            ];
        });

        return response()->json($items);
    }

    /**
     * Descuenta stock (movimiento tipo 'venta') de los items cuyo producto controla inventario.
     * No bloquea la venta: el stock puede quedar negativo (solo refleja la realidad).
     */
    private function descontarStock(array $items, int $docId, string $refTipo = 'documento_facturacion', string $nota = 'Venta Express'): void
    {
        $ids = collect($items)->pluck('producto_id')->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return;
        }

        $controlan = DB::table('productos')
            ->whereIn('id', $ids)
            ->where('controla_stock', 1)
            ->pluck('id')
            ->all();

        if (empty($controlan)) {
            return;
        }

        foreach ($items as $it) {
            $pid  = $it['producto_id'] ?? null;
            $cant = (float) ($it['cantidad'] ?? 0);
            if (!$pid || !in_array($pid, $controlan) || $cant <= 0) {
                continue;
            }

            \App\Models\InventarioMovimiento::create([
                'producto_id'     => $pid,
                'color_id'        => $it['color_id'] ?? null,
                'cantidad'        => -1 * $cant,
                'tipo'            => 'venta',
                'referencia_tipo' => $refTipo,
                'referencia_id'   => $docId,
                'nota'            => $nota,
            ]);
        }
    }

    /**
     * POST /api/venta-express/emitir — emite boleta/factura en Bsale y registra local.
     * Body: { tipo:'boleta'|'factura', cliente_id?, forma_pago, items:[{nombre,cantidad,precio,descuento?}] }
     * precio = neto unitario.
     */
    public function emitir(Request $request)
    {
        return $this->emitirDocumento($request, null);
    }

    /** Núcleo de la emisión. Con $nota (emitir desde una nota de venta) no repite stock ni órdenes, y traspasa sus pagos. */
    private function emitirDocumento(Request $request, ?\App\Models\Cotizacion $nota)
    {
        $data = $request->validate([
            'tipo'               => 'required|in:boleta,factura',
            'cliente_id'         => 'nullable|integer|exists:clientes,id',
            'observaciones'      => 'nullable|string',
            // Pagos (uno o varios, ej. efectivo + transbank)
            'pagos'              => 'required|array|min:1',
            'pagos.*.forma_pago' => 'required|string',
            'pagos.*.monto'      => 'required|numeric|min:1',
            'pagos.*.voucher'    => 'nullable|string',
            // Referencias electrónicas (ej. orden de compra)
            'referencias'            => 'nullable|array',
            'referencias.*.numero'   => 'required|string',
            'referencias.*.razon'    => 'nullable|string',
            'referencias.*.code_sii' => 'nullable|integer',
            'referencias.*.fecha'    => 'nullable|date',
            'items'              => 'required|array|min:1',
            'items.*.nombre'     => 'required|string',
            'items.*.cantidad'   => 'required|numeric|min:0.0001',
            'items.*.precio'     => 'required|numeric|min:0',
            'items.*.descuento'  => 'nullable|numeric|min:0|max:100',
            'items.*.producto_id'    => 'nullable|integer',
            'items.*.color_id'       => 'nullable|integer',
            'items.*.producto_nombre'=> 'nullable|string',
            'items.*.es_vidrio'  => 'nullable|boolean',
            'items.*.ancho'      => 'nullable|integer',
            'items.*.alto'       => 'nullable|integer',
            'items.*.piezas'     => 'nullable|integer',
            'items.*.pulido'     => 'nullable|boolean',
            'items.*.pcp_id'     => 'nullable|integer',
            'items.*.separador'  => 'nullable|string|in:' . implode(',', \App\Services\OrdenTermopanelService::SEPARADORES),
        ]);

        if (!$this->accessToken) {
            return response()->json(['success' => false, 'error' => 'Token de Bsale no configurado en el servidor.'], 500);
        }

        $esBoleta        = $data['tipo'] === 'boleta';
        $documentTypeId  = $esBoleta ? 1 : 5; // 1=Boleta, 5=Factura Electrónica
        $clienteBsaleId  = 1;                  // Consumidor Final por defecto
        $clienteNombre   = 'Consumidor Final';

        $cliente = !empty($data['cliente_id']) ? Cliente::find($data['cliente_id']) : null;

        if (!$esBoleta) {
            // Factura: cliente obligatorio y sincronizado con Bsale
            if (!$cliente || !$cliente->bsale_id) {
                return response()->json([
                    'success' => false,
                    'error'   => 'Para factura debes seleccionar un cliente con RUT sincronizado en Bsale.',
                ], 422);
            }
            $clienteBsaleId = (int) $cliente->bsale_id;
            $clienteNombre  = $this->nombreCliente($cliente);
        } elseif ($cliente && $cliente->bsale_id) {
            // Boleta con cliente conocido (opcional)
            $clienteBsaleId = (int) $cliente->bsale_id;
            $clienteNombre  = $this->nombreCliente($cliente);
        }

        // Construir detalles + total
        $details   = [];
        $totalNeto = 0;
        foreach ($data['items'] as $it) {
            $neto = (float) $it['precio'];
            $cant = (float) $it['cantidad'];
            $desc = (float) ($it['descuento'] ?? 0);

            $details[] = [
                'netUnitValue' => round($neto, 4),
                'quantity'     => $cant,
                'taxId'        => '[1]',
                'comment'      => mb_substr(trim($it['nombre']), 0, 250), // Bsale/SII admiten glosas largas
                'discount'     => $desc,
            ];

            $totalNeto += $neto * $cant * (1 - $desc / 100);
        }
        $totalBruto = (int) round($totalNeto * 1.19);

        // Observaciones (nota libre) → en boleta se antepone al primer ítem; en factura va como atributo "Nota"
        $obs = trim($data['observaciones'] ?? '');
        if ($obs !== '' && $esBoleta && !empty($details)) {
            $details[0]['comment'] = mb_substr('[' . $obs . '] ' . $details[0]['comment'], 0, 250);
        }

        // Pagos (uno o varios). La forma de pago "principal" (mayor monto) se guarda para el resumen.
        $payments = collect($data['pagos'])->map(fn ($p) => [
            'paymentTypeId' => $this->paymentTypes[$p['forma_pago']] ?? 1,
            'amount'        => (int) round($p['monto']),
            'recordDate'    => time(),
        ])->all();
        $formaPagoPrincipal = collect($data['pagos'])->sortByDesc('monto')->first()['forma_pago'];

        // Voucher Transbank (obligatorio en pagos con tarjeta) — para la conciliación Transbank
        $cardPago = collect($data['pagos'])->first(fn ($p) => in_array($p['forma_pago'], ['tarjeta_debito', 'tarjeta_credito', 'webpay']));
        if ($cardPago && empty($cardPago['voucher'])) {
            return response()->json(['success' => false, 'error' => 'Ingresa el N° de voucher para el pago con tarjeta.'], 422);
        }
        $voucherTbk    = $cardPago['voucher'] ?? null;
        $pagadoTarjeta = $cardPago ? 1 : 0;

        $payload = [
            'documentTypeId' => $documentTypeId,
            'officeId'       => 1,
            'emissionDate'   => time(),
            'expirationDate' => time(),
            'declareSii'     => 1,
            'clientId'       => $clienteBsaleId,
            'details'        => $details,
            'payments'       => $payments,
        ];

        // Nota en factura/nota de venta (Bsale dynamicAttribute "Nota": factura=6, nota de venta=7)
        if ($obs !== '' && !$esBoleta) {
            $notaAttrId = [5 => 6, 3 => 7][$documentTypeId] ?? null;
            if ($notaAttrId) {
                $payload['dynamicAttributes'] = [[
                    'description'        => $obs,
                    'dynamicAttributeId' => $notaAttrId,
                ]];
            }
        }

        // Referencias electrónicas (ej. Orden de Compra codeSii 801)
        $references = collect($data['referencias'] ?? [])->map(fn ($r) => array_filter([
            'number'        => (string) $r['numero'],
            'referenceDate' => !empty($r['fecha']) ? strtotime($r['fecha']) : time(),
            'reason'        => $r['razon'] ?? null,
            'codeSii'       => isset($r['code_sii']) ? (int) $r['code_sii'] : null,
        ], fn ($v) => $v !== null && $v !== ''))->values()->all();
        if ($references) {
            $payload['references'] = $references;
        }

        // Emitir en Bsale
        try {
            $res = Http::withHeaders([
                'access_token' => $this->accessToken,
                'Content-Type' => 'application/json',
                'Accept'       => 'application/json',
            ])->timeout(30)->post($this->baseUrl . 'documents.json', $payload);
        } catch (\Throwable $e) {
            Log::error('VentaExpress: excepción Bsale', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'error' => 'No se pudo conectar con Bsale: ' . $e->getMessage()], 500);
        }

        if (!$res->successful()) {
            Log::error('VentaExpress: Bsale rechazó', ['status' => $res->status(), 'body' => $res->body()]);
            $err = $res->json()['error'] ?? $res->body();
            return response()->json(['success' => false, 'error' => 'Bsale rechazó el documento: ' . $err], 502);
        }

        $bsale = $res->json();

        // Registrar local (aparece de inmediato en Registro de Ventas / Boletas / CxC)
        $doc = DocumentoFacturacion::create([
            'cotizacion_id'           => $nota?->id,
            'tipo'                    => 'total',
            'porcentaje'              => 100,
            'monto'                   => $totalBruto,
            'neto'                    => (int) round($totalNeto),
            'estado'                  => 'emitido',
            'tipo_documento_bsale_id' => $documentTypeId,
            'forma_pago'              => $formaPagoPrincipal,
            'nota'                    => $obs ?: null,
            'nro_comprobante_transbank' => $voucherTbk,
            'pagado_con_tarjeta'      => $pagadoTarjeta,
            'payment_type_id'         => $this->paymentTypes[$formaPagoPrincipal] ?? null,
            'cliente_id'              => $cliente?->id,
            'bsale_cliente_nombre'    => $clienteNombre,
            'id_documento_bsale'      => $bsale['id'] ?? null,
            'numero_documento_bsale'  => $bsale['number'] ?? null,
            'url_pdf_bsale'           => $bsale['urlPdfOriginal'] ?? $bsale['urlPdf'] ?? null, // Original = formato completo (no el térmico ?sfd=99)
            'fecha_emision'           => now()->toDateString(),
        ]);

        // Guardar líneas de venta (para reimprimir orden de corte y para top de productos)
        foreach ($data['items'] as $it) {
            $neto = (float) $it['precio'];
            $cant = (float) $it['cantidad'];
            $desc = (float) ($it['descuento'] ?? 0);
            \App\Models\DocumentoItem::create([
                'documento_facturacion_id' => $doc->id,
                'producto_id'    => $it['producto_id'] ?? null,
                'nombre'         => $it['producto_nombre'] ?? $it['nombre'],
                'cantidad'       => $cant,
                'precio_unitario'=> (int) round($neto),
                'descuento'      => $desc,
                'total_neto'     => (int) round($neto * $cant * (1 - $desc / 100)),
                'es_vidrio'      => (bool) ($it['es_vidrio'] ?? false),
                'ancho'          => $it['ancho'] ?? null,
                'alto'           => $it['alto'] ?? null,
                'piezas'         => $it['piezas'] ?? null,
                'pulido'         => (bool) ($it['pulido'] ?? false),
            ]);
        }

        // Desde una nota de venta: el stock y las órdenes ya se hicieron al crear la nota; solo se traspasan los pagos.
        $advertencia = null;
        if ($nota) {
            try {
                $this->absorberNota($nota, $doc);
            } catch (\Throwable $e) {
                Log::error('VentaExpress: falló el traspaso de la nota de venta al documento', ['nota' => $nota->id, 'doc' => $doc->id, 'error' => $e->getMessage()]);
                $advertencia = 'El documento se emitió, pero no se pudo traspasar el pago de la nota: revisa los abonos de la cotización #' . $nota->id . ' para que no se cuenten doble.';
            }
        }

        // Descontar stock de los productos que controlan inventario (Fase 3)
        try {
            if (!$nota) {
                $this->descontarStock($data['items'], $doc->id);
            }
        } catch (\Throwable $e) {
            Log::warning('VentaExpress: no se pudo descontar stock', ['error' => $e->getMessage()]);
        }

        // Termopaneles que fabricamos nosotros: entran a Órdenes de termopanel (nunca frena la emisión)
        try {
            if (!$nota) {
                app(\App\Services\OrdenTermopanelService::class)->desdeVenta(
                    $data['items'], null, $doc->id, $clienteNombre,
                    'Venta Express · ' . ($esBoleta ? 'Boleta' : 'Factura') . ' N° ' . ($bsale['number'] ?? '')
                );
            }
        } catch (\Throwable $e) {
            Log::warning('VentaExpress: no se pudieron crear las órdenes de termopanel', ['error' => $e->getMessage()]);
        }

        // Si es boleta, recalcular el resumen del mes para que aparezca al instante en el módulo Boletas
        if ($esBoleta) {
            try {
                Artisan::call('boletas:recalcular-resumenes', ['--periodo' => now()->format('Y-m')]);
            } catch (\Throwable $e) {
                Log::warning('VentaExpress: no se pudo recalcular resumen de boletas', ['error' => $e->getMessage()]);
            }
        }

        return response()->json([
            'success'   => true,
            'documento' => [
                'numero' => $bsale['number'] ?? null,
                'pdf'    => url("/boleta/{$doc->id}/pdf"), // PDF formato completo (original Bsale o propio)
                'total'  => $totalBruto,
                'tipo'   => $esBoleta ? 'Boleta' : 'Factura',
                'cliente'=> $clienteNombre,
            ],
            'doc_id' => $doc->id,
            'advertencia' => $advertencia,
        ]);
    }

    /**
     * GET /api/venta-express/notas-abiertas?cliente_id= — notas de venta que aún no tienen boleta/factura.
     * Devuelve total, pagado (abonos) y por cobrar de cada una.
     */
    public function notasAbiertas(Request $request)
    {
        $conDoc = DB::table('documentos_facturacion')
            ->whereNotNull('cotizacion_id')
            ->where('estado', 'emitido')
            ->whereIn('tipo_documento_bsale_id', [1, 5])
            ->pluck('cotizacion_id');

        $notas = \App\Models\Cotizacion::with('cliente')
            ->where('es_nota_venta', true)
            ->whereNotIn('id', $conDoc)
            ->when($request->filled('cliente_id'), fn ($q) => $q->where('cliente_id', $request->cliente_id))
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $pagado = DB::table('ingresos_manuales')
            ->whereIn('cotizacion_id', $notas->pluck('id'))
            ->groupBy('cotizacion_id')
            ->selectRaw('cotizacion_id, SUM(monto) as t')
            ->pluck('t', 'cotizacion_id');

        return response()->json($notas->map(function ($n) use ($pagado) {
            $bruto = (int) round(((float) $n->detalles()->sum('total')) * 1.19);
            $pag   = (float) ($pagado[$n->id] ?? 0);

            return [
                'id'         => $n->id,
                'folio'      => 'NV-' . $n->id,
                'fecha'      => substr((string) $n->fecha, 0, 10),
                'cliente'    => $n->cliente ? $this->nombreCliente($n->cliente) : null,
                'cliente_id' => $n->cliente_id,
                'total'      => $bruto,
                'pagado'     => $pag,
                'por_cobrar' => max(0, $bruto - $pag),
                'pdf'        => $n->public_token ? url('/p/cotizacion/' . $n->public_token) : null,
            ];
        })->values());
    }

    /**
     * POST /api/venta-express/nota-venta/{id}/emitir — emite la boleta/factura DESDE la nota.
     * Body: { tipo:'boleta'|'factura', pagos?:[{forma_pago,monto,voucher?}] (los del saldo), referencias?, observaciones? }
     * Los pagos que ya tenía la nota se reutilizan en el documento (traspaso): el ingreso de la nota y su
     * conciliación bancaria pasan al documento, y la nota deja de contar como abono (sin doble conteo).
     * No vuelve a descontar stock ni a crear órdenes de termopanel (ya lo hizo la nota).
     */
    public function emitirDesdeNota(Request $request, int $id)
    {
        $extra = $request->validate([
            'tipo'               => 'required|in:boleta,factura',
            'observaciones'      => 'nullable|string',
            'pagos'              => 'nullable|array',
            'pagos.*.forma_pago' => 'required|string',
            'pagos.*.monto'      => 'required|numeric|min:1',
            'pagos.*.voucher'    => 'nullable|string',
            'referencias'            => 'nullable|array',
            'referencias.*.numero'   => 'required|string',
            'referencias.*.razon'    => 'nullable|string',
            'referencias.*.code_sii' => 'nullable|integer',
            'referencias.*.fecha'    => 'nullable|date',
        ]);

        $nota = \App\Models\Cotizacion::with('detalles')->where('es_nota_venta', true)->findOrFail($id);

        $yaEmitido = DB::table('documentos_facturacion')
            ->where('cotizacion_id', $nota->id)->where('estado', 'emitido')
            ->whereIn('tipo_documento_bsale_id', [1, 5])->exists();
        if ($yaEmitido) {
            return response()->json(['success' => false, 'error' => 'Esta nota de venta ya tiene una boleta o factura emitida.'], 422);
        }

        $items = $nota->detalles->map(function ($d) {
            $cant  = (float) $d->cantidad;
            $piezas = null;
            if ($d->esVidrio && $d->ancho_mm > 0 && $d->alto_mm > 0 && $d->m2 > 0) {
                $piezas = max(1, (int) round((float) $d->m2 / (((float) $d->ancho_mm / 1000) * ((float) $d->alto_mm / 1000))));
            }

            return [
                'nombre'          => $d->descripcion,
                'producto_nombre' => $d->descripcion,
                'cantidad'        => $cant,
                'precio'          => $cant > 0 ? (float) $d->total / $cant : 0,
                'descuento'       => 0,
                'producto_id'     => $d->producto_id,
                'es_vidrio'       => (bool) $d->esVidrio,
                'ancho'           => $d->ancho_mm ? (int) $d->ancho_mm : null,
                'alto'            => $d->alto_mm ? (int) $d->alto_mm : null,
                'piezas'          => $piezas,
                'pulido'          => (bool) $d->pulido,
            ];
        })->values()->all();

        $neto  = array_sum(array_map(fn ($i) => $i['precio'] * $i['cantidad'], $items));
        $bruto = (int) round($neto * 1.19);

        // Pagos ya hechos en la nota (ingresos) + los que se paguen ahora por el saldo
        $formaPorIngreso = DB::table('cotizacion_pagos')->where('cotizacion_id', $nota->id)
            ->whereNotNull('ingreso_manual_id')->get()->keyBy('ingreso_manual_id');
        $pagos = DB::table('ingresos_manuales')->where('cotizacion_id', $nota->id)->get()
            ->map(function ($ing) use ($formaPorIngreso) {
                $p = $formaPorIngreso[$ing->id] ?? null;

                return [
                    'forma_pago' => $p->forma_pago ?? 'transferencia',
                    'monto'      => (int) round((float) $ing->monto),
                    'voucher'    => $p->nro_transaccion ?? null,
                ];
            })->values()->all();
        foreach ($extra['pagos'] ?? [] as $p) {
            $pagos[] = ['forma_pago' => $p['forma_pago'], 'monto' => (int) round($p['monto']), 'voucher' => $p['voucher'] ?? null];
        }

        $sumaPagos = array_sum(array_column($pagos, 'monto'));
        if (abs($sumaPagos - $bruto) > 1) {
            return response()->json(['success' => false, 'error' => 'Los pagos ($' . number_format($sumaPagos, 0, ',', '.') . ') deben sumar el total de la nota ($' . number_format($bruto, 0, ',', '.') . '). Ingresa el pago del saldo.'], 422);
        }

        $req = Request::create('/api/venta-express/emitir', 'POST', [
            'tipo'          => $extra['tipo'],
            'cliente_id'    => $nota->cliente_id,
            'observaciones' => $extra['observaciones'] ?? ($nota->observaciones ?: null),
            'pagos'         => $pagos,
            'referencias'   => $extra['referencias'] ?? [],
            'items'         => $items,
        ]);

        return $this->emitirDocumento($req, $nota);
    }

    /**
     * Traspaso: los ingresos («Nota de venta») de la cotización y su conciliación bancaria pasan al documento.
     * Se borra el ingreso (como ya se hacía a mano al emitir el documento real) y el abono de cotizacion_pagos
     * queda apuntando al documento. Así Operaciones, EERR y Dashboard cuentan la venta una sola vez.
     */
    private function absorberNota(\App\Models\Cotizacion $nota, DocumentoFacturacion $doc): void
    {
        DB::transaction(function () use ($nota, $doc) {
            $movimientos = [];
            foreach (DB::table('ingresos_manuales')->where('cotizacion_id', $nota->id)->get() as $ing) {
                foreach (DB::table('ingreso_movimiento')->where('ingreso_id', $ing->id)->get() as $pv) {
                    $existe = DB::table('venta_movimiento')->where('venta_id', $doc->id)->where('movimiento_id', $pv->movimiento_id)->first();
                    if ($existe) {
                        DB::table('venta_movimiento')->where('id', $existe->id)->update(['monto' => $existe->monto + $pv->monto, 'updated_at' => now()]);
                    } else {
                        DB::table('venta_movimiento')->insert([
                            'venta_id' => $doc->id, 'movimiento_id' => $pv->movimiento_id, 'monto' => $pv->monto,
                            'created_at' => now(), 'updated_at' => now(),
                        ]);
                    }
                    $movimientos[$pv->movimiento_id] = true;
                }
                DB::table('ingreso_movimiento')->where('ingreso_id', $ing->id)->delete();
                DB::table('cotizacion_pagos')->where('ingreso_manual_id', $ing->id)->update([
                    'documento_id' => $doc->id, 'ingreso_manual_id' => null, 'cuenta_como_abono' => false,
                    'nota' => 'Absorbido por documento N° ' . $doc->numero_documento_bsale, 'updated_at' => now(),
                ]);
                DB::table('ingresos_manuales')->where('id', $ing->id)->delete();
            }

            foreach (array_keys($movimientos) as $movId) {
                $monto    = (float) DB::table('movimientos_bancarios')->where('id', $movId)->value('monto');
                $asignado = (float) DB::table('venta_movimiento')->where('movimiento_id', $movId)->sum('monto')
                          + (float) DB::table('ingreso_movimiento')->where('movimiento_id', $movId)->sum('monto');
                DB::table('movimientos_bancarios')->where('id', $movId)->update(['conciliado' => $asignado >= $monto]);
            }
        });
    }

    /** Crea las líneas (CotizacionDetalle) de una cotización/nota a partir de los ítems de Venta Express. */
    private function crearDetalles(\App\Models\Cotizacion $cot, array $items): void
    {
        foreach ($items as $it) {
            $neto = (float) $it['precio'];
            $cant = (float) $it['cantidad'];
            $desc = (float) ($it['descuento'] ?? 0);
            $esVidrio = (bool) ($it['es_vidrio'] ?? false);

            \App\Models\CotizacionDetalle::create([
                'cotizacion_id'   => $cot->id,
                'producto_id'     => $it['producto_id'] ?? null,
                'tipo_item'       => !empty($it['producto_id']) ? 'producto' : 'item_libre',
                'descripcion'     => $it['nombre'],
                'cantidad'        => $cant,
                'precio_unitario' => round($neto),
                'total'           => round($neto * $cant * (1 - $desc / 100)),
                'esVidrio'        => $esVidrio,
                'ancho_mm'        => $it['ancho'] ?? null,
                'alto_mm'         => $it['alto'] ?? null,
                'm2'              => ($esVidrio && !empty($it['ancho']) && !empty($it['alto']))
                    ? round(($it['ancho'] / 1000) * ($it['alto'] / 1000) * ($it['piezas'] ?? 1), 4)
                    : null,
                'pulido'          => (bool) ($it['pulido'] ?? false),
            ]);
        }
    }

    /**
     * POST /api/venta-express/cotizacion — crea una cotización interna (no toca Bsale).
     * Cliente obligatorio. Queda en estado Evaluación para seguir el flujo normal.
     */
    public function guardarCotizacion(Request $request)
    {
        $data = $request->validate([
            'cliente_id'         => 'required|integer|exists:clientes,id',
            // Persona de contacto de la empresa (opcional); debe pertenecer al cliente elegido
            'contacto_id'        => 'nullable|integer|exists:cliente_contactos,id',
            'observaciones'      => 'nullable|string',
            'items'              => 'required|array|min:1',
            'items.*.nombre'     => 'required|string',
            'items.*.cantidad'   => 'required|numeric|min:0.0001',
            'items.*.precio'     => 'required|numeric|min:0',
            'items.*.descuento'  => 'nullable|numeric|min:0|max:100',
            'items.*.producto_id'=> 'nullable|integer',
            'items.*.es_vidrio'  => 'nullable|boolean',
            'items.*.ancho'      => 'nullable|integer',
            'items.*.alto'       => 'nullable|integer',
            'items.*.piezas'     => 'nullable|integer',
            'items.*.pulido'     => 'nullable|boolean',
        ]);

        $estadoEval = \App\Models\EstadoCotizacion::where('nombre', 'Evaluación')->value('id') ?? 1;

        $total = 0;
        foreach ($data['items'] as $it) {
            $total += (float) $it['precio'] * (float) $it['cantidad'] * (1 - (float) ($it['descuento'] ?? 0) / 100);
        }

        // Contacto: debe ser una persona de ESTE cliente (no de otra empresa)
        $contacto = null;
        if (!empty($data['contacto_id'])) {
            $contacto = \App\Models\ClienteContacto::where('id', $data['contacto_id'])
                ->where('cliente_id', $data['cliente_id'])->first();
            if (!$contacto) {
                return response()->json(['error' => 'El contacto elegido no pertenece a ese cliente.'], 422);
            }
        }

        $cot = \App\Models\Cotizacion::create([
            'cliente_id'           => $data['cliente_id'],
            'contacto_id'          => $contacto?->id,
            'contacto_nombre'      => $contacto?->nombre,
            'vendedor_id'          => auth()->id() ?? 1,
            'fecha'                => now()->toDateString(),
            'estado_cotizacion_id' => $estadoEval,
            'observaciones'        => $data['observaciones'] ?? null,
            'total'                => round($total),
        ]);

        $this->crearDetalles($cot, $data['items']);

        return response()->json(['success' => true, 'cotizacion_id' => $cot->id]);
    }

    /**
     * POST /api/venta-express/nota-venta — venta rápida de respaldo (no toca Bsale).
     * Crea una cotización APROBADA marcada como nota de venta (folio NV-<id>), con cliente obligatorio.
     * Pagos opcionales (abonos): cada uno crea un ingreso manual "Nota de venta" + cotizacion_pagos.
     * Lo no pagado queda por cobrar. Descuenta stock (referencia 'cotizacion', así la factura posterior
     * no lo descuenta de nuevo) y manda a Órdenes de termopanel los termopaneles propios.
     */
    public function guardarNotaVenta(Request $request)
    {
        $data = $request->validate([
            'cliente_id'          => 'required|integer|exists:clientes,id',
            'contacto_id'         => 'nullable|integer|exists:cliente_contactos,id',
            'observaciones'       => 'nullable|string',
            'items'               => 'required|array|min:1',
            'items.*.nombre'      => 'required|string',
            'items.*.cantidad'    => 'required|numeric|min:0.0001',
            'items.*.precio'      => 'required|numeric|min:0',
            'items.*.descuento'   => 'nullable|numeric|min:0|max:100',
            'items.*.producto_id' => 'nullable|integer',
            'items.*.color_id'    => 'nullable|integer',
            'items.*.es_vidrio'   => 'nullable|boolean',
            'items.*.ancho'       => 'nullable|integer',
            'items.*.alto'        => 'nullable|integer',
            'items.*.piezas'      => 'nullable|integer',
            'items.*.pulido'      => 'nullable|boolean',
            'items.*.pcp_id'      => 'nullable|integer',
            'items.*.separador'   => 'nullable|string|in:' . implode(',', \App\Services\OrdenTermopanelService::SEPARADORES),
            'pagos'               => 'nullable|array',
            'pagos.*.forma_pago'  => 'required|string|in:efectivo,transferencia,tarjeta_debito,tarjeta_credito,cheque,webpay',
            'pagos.*.monto'       => 'required|numeric|gt:0',
            'pagos.*.voucher'     => 'nullable|string|max:60',
        ]);

        $neto = 0;
        foreach ($data['items'] as $it) {
            $neto += (float) $it['precio'] * (float) $it['cantidad'] * (1 - (float) ($it['descuento'] ?? 0) / 100);
        }
        $neto  = round($neto);
        $bruto = round($neto * 1.19);

        $pagos  = $data['pagos'] ?? [];
        $pagado = round(array_sum(array_map(fn ($p) => (float) $p['monto'], $pagos)));
        if ($pagado > $bruto + 1) {
            return response()->json(['error' => 'Los pagos ($' . number_format($pagado, 0, ',', '.') . ') superan el total de la nota ($' . number_format($bruto, 0, ',', '.') . ').'], 422);
        }

        $contacto = null;
        if (!empty($data['contacto_id'])) {
            $contacto = \App\Models\ClienteContacto::where('id', $data['contacto_id'])
                ->where('cliente_id', $data['cliente_id'])->first();
            if (!$contacto) {
                return response()->json(['error' => 'El contacto elegido no pertenece a ese cliente.'], 422);
            }
        }

        $estadoAprobada = \App\Models\EstadoCotizacion::where('nombre', 'Aprobada')->value('id') ?? 2;
        $cliente = \App\Models\Cliente::find($data['cliente_id']);
        $clienteNombre = $cliente ? $this->nombreCliente($cliente) : null;

        $cot = DB::transaction(function () use ($data, $neto, $estadoAprobada, $contacto, $pagos) {
            $cot = \App\Models\Cotizacion::create([
                'cliente_id'           => $data['cliente_id'],
                'contacto_id'          => $contacto?->id,
                'contacto_nombre'      => $contacto?->nombre,
                'vendedor_id'          => auth()->id() ?? 1,
                'fecha'                => now()->toDateString(),
                'estado_cotizacion_id' => $estadoAprobada,
                'observaciones'        => $data['observaciones'] ?? null,
                'total'                => $neto,
                'es_nota_venta'        => true,
            ]);

            $this->crearDetalles($cot, $data['items']);

            foreach ($pagos as $p) {
                $nro = $p['voucher'] ?? null;
                $ingreso = \App\Models\IngresoManual::create([
                    'cotizacion_id' => $cot->id,
                    'fecha'         => now()->toDateString(),
                    'monto'         => $p['monto'],
                    'descripcion'   => 'Nota de venta NV-' . $cot->id . ' · ' . $p['forma_pago'] . ($nro ? ' · voucher ' . $nro : ''),
                    'categoria'     => 'Nota de venta',
                    'notas'         => 'Pago registrado en Venta Express',
                ]);
                DB::table('cotizacion_pagos')->insert([
                    'cotizacion_id'     => $cot->id,
                    'fecha'             => now()->toDateString(),
                    'monto'             => $p['monto'],
                    'forma_pago'        => $p['forma_pago'],
                    'nro_transaccion'   => $nro,
                    'documento_id'      => null,
                    'ingreso_manual_id' => $ingreso->id,
                    'cuenta_como_abono' => true,
                    'origen'            => 'venta_express',
                    'created_at'        => now(),
                    'updated_at'        => now(),
                ]);
            }

            $this->descontarStock($data['items'], $cot->id, 'cotizacion', 'Nota de venta NV-' . $cot->id);

            return $cot;
        });

        // Termopaneles propios → Órdenes de termopanel (nunca bloquea la nota)
        try {
            app(\App\Services\OrdenTermopanelService::class)->desdeVenta($data['items'], $cot->id, null, $clienteNombre, 'Venta Express · Nota de venta NV-' . $cot->id);
        } catch (\Throwable $e) {
            \Log::warning('Nota de venta: no se pudieron crear órdenes de termopanel: ' . $e->getMessage());
        }

        return response()->json([
            'success'       => true,
            'cotizacion_id' => $cot->id,
            'folio'         => 'NV-' . $cot->id,
            'total'         => $bruto,
            'pagado'        => $pagado,
            'por_cobrar'    => max(0, $bruto - $pagado),
        ]);
    }

    /**
     * GET /api/ordenes-corte — registro de órdenes de corte (ventas con vidrios), reimprimible.
     */
    public function ordenesCorte(Request $request)
    {
        $docs = DB::table('documentos_facturacion as df')
            ->join('documento_items as di', 'di.documento_facturacion_id', '=', 'df.id')
            ->where('di.es_vidrio', 1)
            ->when($request->filled('buscar'), function ($q) use ($request) {
                $t = '%' . $request->buscar . '%';
                $q->where('df.bsale_cliente_nombre', 'like', $t)
                  ->orWhere('df.numero_documento_bsale', 'like', $t);
            })
            ->select('df.id', 'df.numero_documento_bsale', 'df.tipo_documento_bsale_id', 'df.bsale_cliente_nombre', 'df.fecha_emision')
            ->distinct()
            ->orderByDesc('df.id')
            ->limit(300)
            ->get();

        $items = DB::table('documento_items')
            ->whereIn('documento_facturacion_id', $docs->pluck('id'))
            ->where('es_vidrio', 1)
            ->get()
            ->groupBy('documento_facturacion_id');

        return response()->json($docs->map(function ($d) use ($items) {
            $piezas = ($items->get($d->id) ?? collect())->map(fn ($i) => [
                'producto' => $i->nombre,
                'ancho'    => $i->ancho,
                'alto'     => $i->alto,
                'piezas'   => (int) $i->piezas,
                'pulido'   => (bool) $i->pulido,
            ])->values();

            return [
                'id'           => $d->id,
                'numero'       => 'OTC-' . str_pad($d->id, 5, '0', STR_PAD_LEFT),
                'doc_numero'   => $d->numero_documento_bsale,
                'tipo'         => $d->tipo_documento_bsale_id == 1 ? 'Boleta' : 'Factura',
                'cliente'      => $d->bsale_cliente_nombre,
                'fecha'        => $d->fecha_emision,
                'piezas'       => $piezas,
                'total_piezas' => $piezas->sum('piezas'),
            ];
        }));
    }

    private function nombreCliente(Cliente $c): string
    {
        return $c->razon_social
            ?: trim(($c->first_name ?? '') . ' ' . ($c->last_name ?? ''))
            ?: 'Cliente';
    }
}
