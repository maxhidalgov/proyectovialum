<?php

namespace App\Http\Controllers;

use App\Models\Cotizacion;
use App\Models\Cliente;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class BsaleController extends Controller
{
    private $baseUrl;
    private $accessToken;

    public function __construct()
    {
        $this->baseUrl = config('services.bsale.base_url', 'https://api.bsale.cl/v1/');
        $this->accessToken = config('services.bsale.access_token');
    }

    /**
     * Obtener clientes sincronizados con Bsale
     */
    public function getClientesSincronizados()
    {
        try {
            $clientes = Cliente::whereNotNull('bsale_id')
                ->orderBy('razon_social')
                ->get(['id', 'razon_social', 'identification', 'bsale_id']);

            return response()->json([
                'success' => true,
                'clientes' => $clientes
            ]);
        } catch (\Exception $e) {
            Log::error("Error obteniendo clientes sincronizados:", [
                'message' => $e->getMessage()
            ]);
            
            return response()->json([
                'success' => false,
                'error' => 'Error al obtener clientes sincronizados'
            ], 500);
        }
    }

    /**
     * Obtener headers para autenticación con BSALE
     */
    private function getBsaleHeaders()
    {
        return [
            'access_token' => $this->accessToken,
            'Accept' => 'application/json'
        ];
    }

    /**
     * Crear documento electrónico en BSALE desde cotización
     */
    public function crearDocumentoDesdeCotzacion(Request $request)
    {
        try {
            Log::info("🎯 INICIO: Petición recibida en crearDocumentoDesdeCotzacion");
            Log::info("📦 Request data", $request->all());
            
            $cotizacionId         = $request->input('cotizacion_id');
            $tipoDocumento        = $request->input('tipo_documento');
            $clienteFacturacionId = $request->input('cliente_facturacion_id');
            $metodoPago           = $request->input('metodo_pago');
            $condicionesPago      = $request->input('condiciones_pago');
            $fechaVencimiento     = $request->input('fecha_vencimiento');
            $observaciones        = $request->input('observaciones', '');
            $pagos                = $request->input('pagos', []);
            $referencias          = $request->input('referencias', []);
            $notaAuto             = $request->boolean('nota_auto', false); // nota "Anticipo N% sobre cotización…" solo si se pide
            $glosa                = $request->input('glosa'); // glosa personalizada: 1 línea en vez de ventanas
            $porcentaje           = (float) $request->input('porcentaje', 100); // 100 = total completo
            $tipoEmision          = $porcentaje == 100 ? 'total' : ($porcentaje <= 50 ? 'anticipo' : 'saldo');

            // Forma de pago principal (mayor monto) para el registro / resumen de boletas
            $formaPagoPrincipal   = !empty($pagos)
                ? collect($pagos)->sortByDesc('monto')->first()['forma_pago']
                : $metodoPago;

            // Voucher Transbank (obligatorio en pagos con tarjeta) — para la conciliación
            $cardPago = collect($pagos)->first(fn ($p) => in_array($p['forma_pago'] ?? '', ['tarjeta_debito', 'tarjeta_credito', 'webpay']));
            if ($cardPago && empty($cardPago['voucher'])) {
                return response()->json(['success' => false, 'error' => 'Ingresa el N° de voucher para el pago con tarjeta.'], 400);
            }
            $voucherTbk    = $cardPago['voucher'] ?? null;
            $pagadoTarjeta = $cardPago ? 1 : 0;
            
            // Buscar cotización
            $cotizacion = Cotizacion::with([
                    'ventanas.tipoVentana',
                    'cliente',
                    'detalles.listaPrecio.producto',
                    'detalles.producto',
                ])->findOrFail($cotizacionId);

            // Determinar qué cliente usar para facturación
            $clienteFacturacion = null;
            $clienteBsaleId = null;
            
            // Si es BOLETA ELECTRÓNICA (tipo 1), puede no requerir cliente específico
            if ($tipoDocumento == 1) {
                // Para boletas, intentar usar cliente de facturación si existe
                if ($clienteFacturacionId) {
                    $clienteFacturacion = Cliente::find($clienteFacturacionId);
                    $clienteBsaleId = $clienteFacturacion->bsale_id ?? null;
                } elseif ($cotizacion->cliente_facturacion_id) {
                    $clienteFacturacion = Cliente::find($cotizacion->cliente_facturacion_id);
                    $clienteBsaleId = $clienteFacturacion->bsale_id ?? null;
                }
                
                // Si no hay cliente o no tiene bsale_id, usar cliente genérico "Consumidor Final"
                // ID 1 es típicamente el consumidor final en Bsale
                if (!$clienteBsaleId) {
                    $clienteBsaleId = 1; // ID de "Consumidor Final" en Bsale
                    Log::info("📝 Boleta sin cliente específico, usando Consumidor Final (ID: 1)");
                }
            } else {
                // Para FACTURAS y otros documentos, cliente ES OBLIGATORIO
                if ($clienteFacturacionId) {
                    $clienteFacturacion = Cliente::find($clienteFacturacionId);
                } elseif ($cotizacion->cliente_facturacion_id) {
                    $clienteFacturacion = Cliente::find($cotizacion->cliente_facturacion_id);
                } else {
                    $clienteFacturacion = $cotizacion->cliente;
                }

                // Verificar que el cliente de facturación tenga bsale_id
                if (!$clienteFacturacion || !$clienteFacturacion->bsale_id) {
                    return response()->json([
                        'success' => false,
                        'error' => 'Para facturas, el cliente debe estar sincronizado con Bsale. Por favor selecciona un cliente que tenga RUT registrado en Bsale.'
                    ], 400);
                }
                
                $clienteBsaleId = $clienteFacturacion->bsale_id;
            }

            // Actualizar cliente_facturacion_id en la cotización si se proporcionó uno nuevo
            if ($clienteFacturacionId && $cotizacion->cliente_facturacion_id != $clienteFacturacionId) {
                $cotizacion->update(['cliente_facturacion_id' => $clienteFacturacionId]);
            }
            
            Log::info("🧾 Creando documento BSALE", [
                'cotizacion_id' => $cotizacionId,
                'tipo_documento' => $tipoDocumento,
                'cliente_cotizacion' => $cotizacion->cliente?->razon_social ?? 'Sin cliente',
                'cliente_facturacion' => $clienteFacturacion?->razon_social ?? 'Consumidor Final',
                'cliente_bsale_id' => $clienteBsaleId,
                'metodo_pago' => $metodoPago,
            ]);

            if (!in_array((int) $cotizacion->estado_cotizacion_id, [2, 7, 8], true)) { // 2 Aprobada, 7 En Producción, 8 Entregada
                return response()->json([
                    'success' => false,
                    'error' => 'La cotización debe estar aprobada para generar documento'
                ], 400);
            }

            // Construir payload para BSALE
            try {
                $payload = $this->construirPayloadBsale(
                    $cotizacion,
                    $tipoDocumento,
                    $clienteBsaleId,
                    $metodoPago,
                    $condicionesPago,
                    $fechaVencimiento,
                    $observaciones,
                    $porcentaje,
                    $pagos,
                    $referencias,
                    $glosa,
                    $notaAuto
                );
                Log::info("✅ Payload construido exitosamente");
            } catch (\Exception $e) {
                Log::error("❌ Error construyendo payload:", [
                    'message' => $e->getMessage(),
                    'line' => $e->getLine()
                ]);
                throw $e;
            }

            Log::info("📤 Payload BSALE:", $payload);

            // Enviar a BSALE API
            $response = $this->enviarDocumentoBsale($payload);
            Log::info("📥 Respuesta de BSALE:", $response);

            if ($response['success']) {
                // total = NETO → monto guardado es BRUTO (con IVA)
                $monto = round($cotizacion->total * $porcentaje / 100 * 1.19);

                // Guardar documento de facturación
                $docFact = \App\Models\DocumentoFacturacion::create([
                    'cotizacion_id'          => $cotizacion->id,
                    'tipo'                   => $tipoEmision,
                    'porcentaje'             => $porcentaje,
                    'monto'                  => $monto,
                    'neto'                   => (int) round($monto / 1.19),
                    'estado'                 => 'emitido',
                    'id_documento_bsale'     => $response['data']['id'] ?? null,
                    'numero_documento_bsale' => $response['data']['number'] ?? null,
                    'url_pdf_bsale'          => $response['data']['urlPdfOriginal'] ?? $response['data']['urlPdf'] ?? null,
                    'fecha_emision'          => now()->toDateString(),
                    // Clasificación (igual que Venta Express) para que boletas caigan
                    // en el resumen mensual y CxC clasifique bien.
                    'tipo_documento_bsale_id'=> (int) $tipoDocumento,
                    'forma_pago'             => $formaPagoPrincipal ?: null,
                    'nota'                   => $observaciones ?: null,
                    'nro_comprobante_transbank' => $voucherTbk,
                    'pagado_con_tarjeta'     => $pagadoTarjeta,
                    'payment_type_id'        => $formaPagoPrincipal ? $this->getPaymentTypeId($formaPagoPrincipal) : null,
                    'cliente_id'             => $clienteFacturacion?->id,
                    'bsale_cliente_nombre'   => $clienteFacturacion
                        ? ($clienteFacturacion->razon_social ?: trim(($clienteFacturacion->first_name ?? '') . ' ' . ($clienteFacturacion->last_name ?? '')))
                        : 'Consumidor Final',
                ]);

                // Si es boleta, recalcular el resumen del mes para que aparezca en el módulo Boletas
                if ((int) $tipoDocumento === 1) {
                    try {
                        \Artisan::call('boletas:recalcular-resumenes', ['--periodo' => now()->format('Y-m')]);
                    } catch (\Throwable $e) {
                        Log::warning('crearDocumentoDesdeCotzacion: no se pudo recalcular resumen boletas', ['error' => $e->getMessage()]);
                    }
                }

                // Descontar stock de productos de lista que controlan inventario (Fase 3)
                try {
                    $this->descontarStockCotizacion($cotizacion, $porcentaje);
                } catch (\Throwable $e) {
                    Log::warning('crearDocumentoDesdeCotzacion: no se pudo descontar stock', ['error' => $e->getMessage()]);
                }

                // Calcular total emitido para decidir si cambiar estado
                $totalEmitido = \App\Models\DocumentoFacturacion::where('cotizacion_id', $cotizacion->id)
                    ->where('estado', 'emitido')
                    ->sum('monto');
                // total = NETO; los montos emitidos son BRUTO → comparar en bruto
                $estaCompleto = $totalEmitido >= round($cotizacion->total * 1.19);

                $cotizacion->update([
                    'numero_documento_bsale' => $response['data']['number'] ?? null,
                    'id_documento_bsale'     => $response['data']['id'] ?? null,
                    'fecha_documento_bsale'  => now(),
                    'url_pdf_bsale'          => $response['data']['urlPdfOriginal'] ?? $response['data']['urlPdf'] ?? null,
                    'token_bsale'            => $response['data']['token'] ?? null,
                    // Solo marcar como Facturada si se emitió el 100%
                    ...($estaCompleto ? ['estado_cotizacion_id' => 6] : []),
                ]);

                return response()->json([
                    'success'   => true,
                    'message'   => 'Documento creado exitosamente',
                    'documento' => $response['data'],
                    'doc_fact'  => $docFact,
                    'cotizacion' => $cotizacion->fresh(['documentosFacturacion']),
                ]);
            } else {
                Log::error("❌ Error BSALE:", $response);
                return response()->json([
                    'success' => false,
                    'error' => 'Error al crear documento en BSALE',
                    'details' => $response['error'] ?? 'Error desconocido'
                ], 500);
            }

        } catch (\Exception $e) {
            // DEBUGGING: Enviar el error completo al cliente
            $errorDetails = [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ];
            
            Log::error("💥 Excepción al crear documento BSALE:", $errorDetails);

            return response()->json([
                'success' => false,
                'error' => 'Error interno del servidor',
                'message' => $e->getMessage(),
                'debug' => $errorDetails // TEMPORAL para debugging
            ], 500);
        }
    }

    /**
     * Descuenta stock de las líneas de la cotización cuyo producto controla inventario.
     * Descuenta las cantidades ENTERAS en la PRIMERA factura (sea anticipo o total),
     * para "reservar" el material. Idempotente: una sola vez por cotización.
     * No descuenta vidrios (Fase 4) ni ventanas.
     */
    private function descontarStockCotizacion($cotizacion, float $porcentaje): void
    {
        $yaDescontado = \App\Models\InventarioMovimiento::where('referencia_tipo', 'cotizacion')
            ->where('referencia_id', $cotizacion->id)
            ->where('tipo', 'venta')
            ->exists();
        if ($yaDescontado) {
            return;
        }

        $detalles = collect($cotizacion->detalles)->filter(function ($d) {
            return !($d->esVidrio ?? false) && !empty($d->producto_id);
        });
        if ($detalles->isEmpty()) {
            return;
        }

        $controlan = \DB::table('productos')
            ->whereIn('id', $detalles->pluck('producto_id')->unique()->values())
            ->where('controla_stock', 1)
            ->pluck('id')
            ->all();
        if (empty($controlan)) {
            return;
        }

        // Mapa lista_precio_id → color_id resuelto (directo o legacy vía proveedor)
        $lpIds = $detalles->pluck('lista_precio_id')->filter()->unique()->values();
        $colorPorLp = [];
        if ($lpIds->isNotEmpty()) {
            $rows = \DB::table('lista_precios as lp')
                ->leftJoin('producto_color_proveedor as pcp', 'pcp.id', '=', 'lp.producto_color_proveedor_id')
                ->whereIn('lp.id', $lpIds)
                ->get(['lp.id', \DB::raw('COALESCE(lp.color_id, pcp.color_id) as color_id')]);
            foreach ($rows as $r) {
                $colorPorLp[$r->id] = $r->color_id;
            }
        }

        foreach ($detalles as $d) {
            if (!in_array($d->producto_id, $controlan)) {
                continue;
            }
            $cant = (float) ($d->cantidad ?? 0);
            if ($cant <= 0) {
                continue;
            }
            \App\Models\InventarioMovimiento::create([
                'producto_id'     => $d->producto_id,
                'color_id'        => $d->lista_precio_id ? ($colorPorLp[$d->lista_precio_id] ?? null) : null,
                'cantidad'        => -1 * $cant,
                'tipo'            => 'venta',
                'referencia_tipo' => 'cotizacion',
                'referencia_id'   => $cotizacion->id,
                'nota'            => 'Facturación cotización #' . $cotizacion->id,
            ]);
        }
    }

    /**
     * Construir payload según especificaciones BSALE
     */
    private function construirPayloadBsale(
        $cotizacion,
        $tipoDocumento,
        $clienteBsaleId,
        $metodoPago,
        $condicionesPago,
        $fechaVencimiento,
        $observaciones,
        $porcentaje = 100,
        array $pagos = [],
        array $referencias = [],
        $glosa = null,
        bool $notaAuto = false
    ) {
        $detalles = [];
        $totalNeto = 0;
        // Descuento inverso: si cobro 30%, aplico 70% de descuento en cada línea
        $descuentoLinea = $porcentaje < 100 ? round(100 - $porcentaje, 4) : 0;

        Log::info("🏗️ Construyendo payload", [
            'ventanas_count' => $cotizacion->ventanas->count(),
            'cliente_direccion' => $cotizacion->cliente->direccion ?? 'Sin dirección'
        ]);

        // Procesar ventanas
        foreach ($cotizacion->ventanas as $ventana) {
            // ventanas.precio es el TOTAL NETO de la línea (ya incluye la cantidad). Antes se enviaba ese total
            // como valor unitario y Bsale lo multiplicaba por la cantidad otra vez; el total solo cuadraba porque
            // más abajo se reescala al total de la cotización, pero con varias líneas de distinta cantidad cada
            // línea salía con un valor distorsionado.
            $cantidad     = max((int)($ventana->cantidad ?? 1), 1);
            $totalLinea   = (float)($ventana->precio ?? 0);
            $netoUnitario = $totalLinea / $cantidad;

            $detalles[] = [
                'netUnitValue' => round($netoUnitario, 4),
                'quantity'     => $cantidad,
                'taxId'        => '[1]',
                'comment'      => $this->generarDescripcionVentana($ventana),
                'discount'     => $descuentoLinea,
            ];

            $totalNeto += $totalLinea;
        }

        // Procesar productos/detalles
        // Vidrios: agrupar por nombre de producto sumando m2
        // No-vidrios: agrupar por nombre sumando cantidad
        $grupos = [];
        foreach ($cotizacion->detalles as $detalle) {
            $nombreProducto = $detalle->descripcion
                ?? $detalle->listaPrecio?->producto?->nombre
                ?? $detalle->producto?->nombre
                ?? 'Producto';

            $esVidrio = (bool)($detalle->es_vidrio ?? $detalle->esVidrio ?? false);

            if ($esVidrio && $detalle->m2 > 0) {
                // Clave de grupo: nombre del producto
                $clave = $nombreProducto;
                if (!isset($grupos[$clave])) {
                    $grupos[$clave] = [
                        'descripcion'   => $nombreProducto,
                        'es_vidrio'     => true,
                        'm2_total'      => 0,
                        'total_neto'    => 0,
                    ];
                }
                // `m2` es el área de UNA pieza: con cantidad N se facturan N × m2. Antes se sumaba solo `m2` y el valor de la
                // línea era la suma de precio_unitario (sin la cantidad), así que la línea quedaba por debajo de la cotización
                // y el reescalado de más abajo deformaba TODAS las otras líneas del documento (el total solo cuadraba por eso).
                $cantidadVidrio = max((float)($detalle->cantidad ?? 1), 1);
                $grupos[$clave]['m2_total'] += (float)$detalle->m2 * $cantidadVidrio;
                // El importe de la línea es el `total` de la fila: es lo que suma la cotización y lo que muestra el PDF.
                // Si faltara (0), se usa precio_unitario × cantidad.
                $totalFila = (float)($detalle->total ?? 0);
                $grupos[$clave]['total_neto'] += $totalFila > 0
                    ? $totalFila
                    : (float)$detalle->precio_unitario * $cantidadVidrio;
            } else {
                // La clave incluye el precio unitario: antes dos líneas con la misma descripción y distinto precio
                // se fusionaban usando el precio de la primera × la cantidad de ambas (p. ej. dos "Ventana corredera"
                // de Winperfil con medidas/precios distintos).
                $clave = $nombreProducto . '|' . round((float)$detalle->precio_unitario, 4);
                if (!isset($grupos[$clave])) {
                    $grupos[$clave] = [
                        'descripcion'       => $nombreProducto,
                        'es_vidrio'         => false,
                        'cantidad'          => 0,
                        'precio_unitario'   => (float)$detalle->precio_unitario,
                    ];
                }
                $grupos[$clave]['cantidad'] += (int)($detalle->cantidad ?? 1);
            }
        }

        foreach ($grupos as $grupo) {
            if ($grupo['es_vidrio']) {
                // Precio por m² ponderado = importe de las filas ÷ m² totales (la línea vale exactamente la suma de sus filas)
                $cantidad     = round($grupo['m2_total'], 4);
                $netoUnitario = $cantidad > 0 ? $grupo['total_neto'] / $cantidad : 0;
                $descripcion  = $grupo['descripcion'] . ' (m²)';
                $totalNeto   += $grupo['total_neto'];   // el importe exacto, sin el redondeo de unitario × m²
            } else {
                $netoUnitario = (float)$grupo['precio_unitario']; // precio ya es neto
                $cantidad     = $grupo['cantidad'];
                $descripcion  = $grupo['descripcion'];
                $totalNeto   += $netoUnitario * $cantidad;
            }

            $detalles[] = [
                'netUnitValue' => round($netoUnitario, 4),
                'quantity'     => $cantidad,
                'taxId'        => '[1]',
                'comment'      => $descripcion,
                'discount'     => $descuentoLinea,
            ];
        }

        // ── Cuadrar con el total de la cotización ──────────────────────────────
        // La suma de las líneas puede diferir del total de la cotización (Winperfil
        // calcula el BASE con ajustes/redondeos que no reparte en cada línea). Si no
        // corregimos, el documento sale por MENOS que el % pactado del total y no
        // coincide con lo que la app registra (documentos_facturacion.monto = total × %).
        // Escalamos las líneas proporcionalmente para que sumen exactamente el neto del total.
        $totalNetoCot = (float) $cotizacion->total; // total ya es NETO
        if ($totalNeto > 0 && abs($totalNetoCot - $totalNeto) >= 1) {
            $factor = $totalNetoCot / $totalNeto;
            foreach ($detalles as &$d) {
                $d['netUnitValue'] = round($d['netUnitValue'] * $factor, 4);
            }
            unset($d);
            $totalNeto = $totalNetoCot;
            Log::info('construirPayloadBsale: líneas escaladas para cuadrar total', [
                'cotizacion' => $cotizacion->id, 'factor' => $factor, 'total_neto_cot' => round($totalNetoCot),
            ]);
        }

        // Glosa personalizada: reemplaza el detalle de ventanas por UNA sola línea
        // con este texto. El monto no cambia (netUnitValue = neto ya cuadrado; el
        // descuento por % se aplica igual con 'discount').
        $glosaTxt = trim((string) $glosa);
        if ($glosaTxt !== '') {
            $detalles = [[
                'netUnitValue' => round($totalNeto, 4),
                'quantity'     => 1,
                'taxId'        => '[1]',
                'comment'      => mb_substr($glosaTxt, 0, 250),
                'discount'     => $descuentoLinea,
            ]];
        }

        // Anticipo = primer documento de la cotización; Saldo = los siguientes. (Antes se decidía
        // por el %: un segundo documento de 50% o menos salía rotulado "Anticipo".)
        $hayEmitidosPrevios = \App\Models\DocumentoFacturacion::where('cotizacion_id', $cotizacion->id)
            ->where('estado', 'emitido')->exists();
        $label = $hayEmitidosPrevios ? 'Saldo' : 'Anticipo';

        // Documento parcial (anticipo/saldo): UNA línea con el monto real del documento.
        // Antes se enviaba cada línea al 100% del precio de la obra con un descuento de
        // (100 − %), y la plantilla del documento no imprime el descuento: salía
        // "valor unitario $5.407.124 × 1" con subtotal $2.741.379, algo incoherente a la vista.
        // El monto final no cambia (neto × % del total; el IVA y el pago se calculan igual).
        if ($porcentaje < 100) {
            $pctTxt = rtrim(rtrim(number_format($porcentaje, 2, ',', ''), '0'), ',');
            $base   = $glosaTxt !== '' ? $glosaTxt : "Según cotización #{$cotizacion->id}";
            $detalles = [[
                'netUnitValue' => round($totalNeto * $porcentaje / 100, 4),
                'quantity'     => 1,
                'taxId'        => '[1]',
                'comment'      => mb_substr($base, 0, 250),
                'discount'     => 0,
            ]];
        }

        $nota  = ($notaAuto && $porcentaje < 100)
            ? "{$label} {$porcentaje}% sobre cotización #{$cotizacion->id}. Total cotización: $" . number_format($cotizacion->total, 0, ',', '.')
            : null;

        // Observaciones libres del usuario se agregan a la nota del documento
        $obs = trim((string) $observaciones);
        if ($obs !== '') {
            $nota = $nota ? ($nota . ' — ' . $obs) : $obs;
        }

        // Opción B: Boleta no tiene dynamicAttribute "Nota" → prefixar primer item
        if ($tipoDocumento == 1 && $nota !== null && !empty($detalles)) {
            $detalles[0]['comment'] = mb_substr("[{$nota}] " . $detalles[0]['comment'], 0, 100);
        }

        // Formato correcto según documentación BSALE
        $payload = [
            "documentTypeId" => (int)$tipoDocumento,
            "officeId"       => 1,
            "emissionDate"   => time(),
            "expirationDate" => time(),
            "declareSii"     => 1,
            "clientId"       => (int)$clienteBsaleId,
            "details"        => $detalles,
        ];

        if ($nota) {
            // El dynamicAttributeId de "Nota" varía por tipo de documento en esta cuenta:
            // Cotización (24) → 25 | Nota de Venta (3) → 7 | Factura Electrónica (5) → 6 | Boleta (1) → sin atributo
            $notaAttrMap = [24 => 25, 3 => 7, 5 => 6];
            $notaAttrId  = $notaAttrMap[$tipoDocumento] ?? null;

            if ($notaAttrId) {
                $payload['dynamicAttributes'] = [
                    [
                        'description'        => $nota,
                        'dynamicAttributeId' => $notaAttrId,
                    ]
                ];
            }
        }

        // Agregar fecha de vencimiento específica si aplica
        if ($condicionesPago !== 'contado' && $fechaVencimiento) {
            $payload['expirationDate'] = strtotime($fechaVencimiento);
        }

        // Pagos: varios (efectivo + transbank, etc.) o uno solo
        if (!empty($pagos)) {
            $payload['payments'] = collect($pagos)->map(fn ($p) => [
                'paymentTypeId' => $this->getPaymentTypeId($p['forma_pago']),
                'amount'        => (int) round($p['monto']),
                'recordDate'    => time(),
            ])->all();
        } elseif ($metodoPago) {
            // El monto del pago es el total del documento (ya con descuento aplicado).
            // $totalNeto quedó cuadrado al neto de la cotización; el descuento por % se
            // aplica por línea vía 'discount', así que el bruto pagado = neto × % × 1.19.
            $montoDocumento = (int) round($totalNeto * ($porcentaje / 100) * 1.19);
            $payload['payments'] = [
                [
                    "paymentTypeId" => $this->getPaymentTypeId($metodoPago),
                    "amount"        => $montoDocumento,
                    "recordDate"    => time(),
                ]
            ];
        }

        // Referencias electrónicas (ej. Orden de Compra codeSii 801)
        if (!empty($referencias)) {
            $refs = collect($referencias)->map(fn ($r) => array_filter([
                'number'        => (string) ($r['numero'] ?? ''),
                'referenceDate' => !empty($r['fecha']) ? strtotime($r['fecha']) : time(),
                'reason'        => $r['razon'] ?? null,
                'codeSii'       => isset($r['code_sii']) ? (int) $r['code_sii'] : null,
            ], fn ($v) => $v !== null && $v !== ''))->values()->all();
            if ($refs) {
                $payload['references'] = $refs;
            }
        }

        Log::info("🧾 PAYLOAD BSALE FINAL:", [
            'payload' => $payload,
            'details_count' => count($detalles),
            'total_neto' => $totalNeto,
            'total_con_iva' => $totalNeto * 1.19
        ]);

        return $payload;
    }

    /**
     * Generar descripción detallada de la ventana
     */
    private function generarDescripcionVentana($ventana)
    {
        $tipo = $ventana->tipoVentana->nombre ?? 'Ventana';
        $dimensiones = "{$ventana->ancho}mm x {$ventana->alto}mm";
        
        $descripcion = "{$tipo} {$dimensiones}";
        
        return $descripcion;
    }

    /**
     * Obtener ID de tipo de pago para BSALE
     */
    private function getPaymentTypeId($metodoPago)
    {
        // IDs reales de la cuenta BSALE (verificados via API payment_types.json)
        $paymentTypes = [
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

        return $paymentTypes[$metodoPago] ?? 1; // Por defecto efectivo
    }

    /**
     * Enviar documento a BSALE API
     */
    private function enviarDocumentoBsale($payload)
    {
        try {
            if (!$this->accessToken) {
                return [
                    'success' => false,
                    'error' => 'Token de acceso BSALE no configurado'
                ];
            }

            Log::info("📡 ENVIANDO PAYLOAD A BSALE:", [
                'url' => $this->baseUrl . 'documents.json',
                'payload' => $payload,
                'headers' => [
                    'access_token' => substr($this->accessToken, 0, 10) . '...',
                    'Content-Type' => 'application/json'
                ]
            ]);

            $response = Http::withHeaders([
                'access_token' => $this->accessToken,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json'
            ])
            ->timeout(30)
            ->post($this->baseUrl . 'documents.json', $payload);

            Log::info("📨 RESPUESTA BSALE:", [
                'status' => $response->status(),
                'headers' => $response->headers(),
                'body' => $response->body()
            ]);

            if ($response->successful()) {
                return [
                    'success' => true,
                    'data' => $response->json()
                ];
            } else {
                Log::error("❌ ERROR RESPUESTA BSALE:", [
                    'status' => $response->status(),
                    'body' => $response->body(),
                    'json' => $response->json()
                ]);

                return [
                    'success' => false,
                    'error' => 'Error en API BSALE',
                    'status' => $response->status(),
                    'details' => $response->json() ?? $response->body()
                ];
            }

        } catch (\Exception $e) {
            Log::error("💥 EXCEPCIÓN enviando a BSALE:", [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return [
                'success' => false,
                'error' => 'Error de conexión con BSALE',
                'message' => $e->getMessage()
            ];
        }
    }



    /**
     * Obtener oficinas disponibles en BSALE
     */
    public function getOficinas()
    {
        try {
            if (!$this->accessToken) {
                return response()->json([
                    'success' => true,
                    'oficinas' => [
                        'items' => [
                            ['id' => 1, 'name' => 'Oficina Principal']
                        ]
                    ]
                ]);
            }

            $response = Http::withHeaders([
                'access_token' => $this->accessToken,
                'Accept' => 'application/json'
            ])
            ->timeout(15)
            ->get($this->baseUrl . 'offices.json');

            if ($response->successful()) {
                return response()->json([
                    'success' => true,
                    'oficinas' => $response->json()
                ]);
            } else {
                return response()->json([
                    'success' => true,
                    'oficinas' => [
                        'items' => [
                            ['id' => 1, 'name' => 'Oficina Principal']
                        ]
                    ]
                ]);
            }

        } catch (\Exception $e) {
            Log::error("Error obteniendo oficinas BSALE:", [
                'message' => $e->getMessage()
            ]);

            return response()->json([
                'success' => true,
                'oficinas' => [
                    'items' => [
                        ['id' => 1, 'name' => 'Oficina Principal']
                    ]
                ]
            ]);
        }
    }

    /**
     * Obtener clientes de BSALE
     */
    public function getClientes(Request $request)
    {
        try {
            if (!$this->accessToken) {
                return response()->json([
                    'success' => false,
                    'error' => 'Token de acceso BSALE no configurado'
                ], 400);
            }

            $search = $request->input('search', '');
            $limit = $request->input('limit', 50);
            
            $url = $this->baseUrl . 'clients.json';
            $params = ['limit' => $limit];
            
            if ($search) {
                $params['search'] = $search;
            }

            $response = Http::withHeaders([
                'access_token' => $this->accessToken,
                'Accept' => 'application/json'
            ])
            ->timeout(15)
            ->get($url, $params);

            if ($response->successful()) {
                return response()->json([
                    'success' => true,
                    'clientes' => $response->json()
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'error' => 'Error al obtener clientes de BSALE',
                    'details' => $response->json()
                ], $response->status());
            }

        } catch (\Exception $e) {
            Log::error("Error obteniendo clientes BSALE:", [
                'message' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'error' => 'Error de conexión con BSALE',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Crear cliente en BSALE si no existe
     */
    public function crearCliente(Request $request)
    {
        try {
            if (!$this->accessToken) {
                return response()->json([
                    'success' => false,
                    'error' => 'Token de acceso BSALE no configurado'
                ], 400);
            }

            $payload = [
                "firstName" => $request->input('nombre'),
                "lastName" => $request->input('apellido', ''),
                "company" => $request->input('empresa', ''),
                "activity" => $request->input('giro', ''),
                "municipality" => $request->input('comuna_id', 1),
                "address" => $request->input('direccion', ''),
                "phone" => $request->input('telefono', ''),
                "email" => $request->input('email', ''),
                "code" => $request->input('rut', ''),
                "sendEmail" => $request->input('enviar_email', false)
            ];

            $response = Http::withHeaders([
                'access_token' => $this->accessToken,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json'
            ])
            ->timeout(15)
            ->post($this->baseUrl . 'clients.json', $payload);

            if ($response->successful()) {
                return response()->json([
                    'success' => true,
                    'cliente' => $response->json()
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'error' => 'Error al crear cliente en BSALE',
                    'details' => $response->json()
                ], $response->status());
            }

        } catch (\Exception $e) {
            Log::error("Error creando cliente BSALE:", [
                'message' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'error' => 'Error al crear cliente en BSALE',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Obtener documento específico de BSALE
     */
    public function getDocumento($documentoId)
    {
        try {
            if (!$this->accessToken) {
                return response()->json([
                    'success' => false,
                    'error' => 'Token de acceso BSALE no configurado'
                ], 400);
            }

            $response = Http::withHeaders([
                'access_token' => $this->accessToken,
                'Accept' => 'application/json'
            ])
            ->timeout(15)
            ->get($this->baseUrl . "documents/{$documentoId}.json");

            if ($response->successful()) {
                return response()->json([
                    'success' => true,
                    'documento' => $response->json()
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'error' => 'Documento no encontrado',
                    'details' => $response->json()
                ], $response->status());
            }

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Error obteniendo documento',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Descargar PDF del documento
     */
    public function descargarPdf($documentoId)
    {
        try {
            if (!$this->accessToken) {
                return response()->json([
                    'success' => false,
                    'error' => 'Token de acceso BSALE no configurado'
                ], 400);
            }

            $response = Http::withHeaders([
                'access_token' => $this->accessToken,
                'Accept' => 'application/json'
            ])
            ->timeout(30)
            ->get($this->baseUrl . "documents/{$documentoId}.json");

            if ($response->successful()) {
                $documento = $response->json();
                return response()->json([
                    'success' => true,
                    'pdf_url' => $documento['urlPdfOrigin'] ?? null
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'error' => 'Error al obtener PDF',
                    'details' => $response->json()
                ], $response->status());
            }

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Error obteniendo PDF',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Boleta/factura PDF generada por Vialum (formato carta, nombres completos).
     * La boleta térmica de Bsale (tuboleta) acorta los nombres largos; esta usa el
     * detalle local (documento_items) y los muestra completos. Si no hay detalle
     * local, redirige al PDF de Bsale.
     */
    public function boletaPdfLocal($id)
    {
        $doc = \App\Models\DocumentoFacturacion::findOrFail($id);

        // 1) Preferir el PDF ORIGINAL oficial de Bsale (formato completo A4). Se pide
        //    en vivo a la API porque las URLs guardadas pueden ser del formato térmico
        //    (?sfd=99 / show_pdf?...&sfd=0) que acorta los nombres largos.
        if ($doc->id_documento_bsale && $this->accessToken) {
            try {
                $resp = Http::withHeaders($this->getBsaleHeaders())->timeout(15)
                    ->get($this->baseUrl . "documents/{$doc->id_documento_bsale}.json");
                if ($resp->successful()) {
                    $d = $resp->json();
                    // La VISTA PÚBLICA (urlPublicView*) muestra el formato COMPLETO;
                    // los .pdf (incluso "original") renderizan el térmico que acorta.
                    $url = $d['urlPublicViewOriginal'] ?? $d['urlPublicView']
                        ?? $d['urlPdfOriginal'] ?? $d['urlPdf'] ?? null;
                    if ($url) {
                        return redirect($url);
                    }
                }
            } catch (\Throwable $e) {
                // sigue al PDF propio
            }
        }

        // 2) Fallback: PDF propio (formato carta) desde el detalle local
        $pdf = $this->pdfPropio($doc);
        if (!$pdf) {
            return $doc->url_pdf_bsale ? redirect($doc->url_pdf_bsale) : abort(404, 'Sin detalle local de la boleta');
        }

        return $pdf->stream('boleta-' . ($doc->numero_documento_bsale ?? $doc->id) . '.pdf');
    }

    /** PDF propio (formato carta) armado con el detalle local; null si el documento no tiene líneas. */
    private function pdfPropio(\App\Models\DocumentoFacturacion $doc)
    {
        $id = $doc->id;
        $items = \App\Models\DocumentoItem::where('documento_facturacion_id', $id)->get();

        if ($items->isEmpty()) {
            return null;
        }

        $neto  = (float) $items->sum('total_neto');
        $total = round($neto * 1.19);
        $iva   = $total - $neto;

        $tipoNombre = ((int) $doc->tipo_documento_bsale_id === 5) ? 'Factura Electrónica' : 'Boleta Electrónica';

        $cliente = $doc->cliente_id ? \App\Models\Cliente::find($doc->cliente_id) : null;
        $clienteNombre = $cliente
            ? ($cliente->razon_social ?: trim(($cliente->first_name ?? '') . ' ' . ($cliente->last_name ?? '')))
            : ($doc->bsale_cliente_nombre ?: 'Consumidor Final');
        $clienteRut = $cliente->identification ?? null;

        $formaPago = $doc->forma_pago ? ucfirst(str_replace('_', ' ', $doc->forma_pago)) : '—';
        $fecha     = $doc->fecha_emision ? \Carbon\Carbon::parse($doc->fecha_emision)->format('d/m/Y') : '';

        $logoBase64 = null;
        try {
            $logoUrl = env('LOGO_URL', 'https://pub-7467388c2656489e9222164e85545a03.r2.dev/assets/logovialum.png');
            $ctx = stream_context_create(['http' => ['timeout' => 5]]);
            $logoData = @file_get_contents($logoUrl, false, $ctx);
            if ($logoData !== false) {
                $logoBase64 = 'data:image/png;base64,' . base64_encode($logoData);
            }
        } catch (\Throwable $e) {
        }

        $emisor = [
            'nombre'    => 'HIDALGO E HIDALGO LIMITADA',
            'rut'       => '76.096.031-4',
            'giro'      => 'Vidriería, aluminios y artículos de ferretería',
            'direccion' => 'Balmaceda 454',
            'comuna'    => 'Los Ángeles',
            'fono'      => '43 2 311859',
            'mail'      => 'contacto@vialum.cl',
        ];

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('boletas.pdf', compact(
            'doc', 'items', 'neto', 'iva', 'total', 'tipoNombre',
            'clienteNombre', 'clienteRut', 'formaPago', 'fecha', 'logoBase64', 'emisor'
        ))->setPaper('letter');

        return $pdf;
    }

    /**
     * PDF del documento como bytes (para adjuntar a un correo o compartir): primero el OFICIAL de
     * Bsale (con timbre electrónico; la factura sale en hoja completa y la boleta en formato ticket);
     * si no se puede, el PDF propio con el detalle local. Null si no hay forma de armarlo.
     */
    public function pdfBytesDocumento(\App\Models\DocumentoFacturacion $doc): ?string
    {
        $urls = [];
        if ($doc->id_documento_bsale && $this->accessToken) {
            try {
                $resp = Http::withHeaders($this->getBsaleHeaders())->timeout(15)
                    ->get($this->baseUrl . "documents/{$doc->id_documento_bsale}.json");
                if ($resp->successful()) {
                    $d = $resp->json();
                    foreach (['urlPdfOriginal', 'urlPdf'] as $k) {
                        if (!empty($d[$k])) {
                            $urls[] = $d[$k];
                        }
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('PDF documento: no se pudo consultar Bsale', ['documento' => $doc->id, 'error' => $e->getMessage()]);
            }
        }
        if ($doc->url_pdf_bsale) {
            $urls[] = preg_replace('/\?.*$/', '', $doc->url_pdf_bsale);   // sin el ?sfd=… (variante de ticket)
            $urls[] = $doc->url_pdf_bsale;
        }
        foreach (array_unique($urls) as $url) {
            try {
                $bytes = Http::timeout(30)->get($url)->body();
                if (is_string($bytes) && str_starts_with($bytes, '%PDF')) {
                    return $bytes;
                }
            } catch (\Throwable $e) {
                // se prueba la siguiente
            }
        }

        $pdf = $this->pdfPropio($doc);

        return $pdf ? $pdf->output() : null;
    }

    /**
     * Enviar documento por email
     */
    public function enviarEmail(Request $request, $documentoId)
    {
        try {
            if (!$this->accessToken) {
                return response()->json([
                    'success' => false,
                    'error' => 'Token de acceso BSALE no configurado'
                ], 400);
            }

            $email = $request->input('email');
            $mensaje = $request->input('mensaje', '');

            $payload = [
                'email' => $email,
                'message' => $mensaje
            ];

            $response = Http::withHeaders([
                'access_token' => $this->accessToken,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json'
            ])
            ->timeout(30)
            ->post($this->baseUrl . "documents/{$documentoId}/send.json", $payload);

            if ($response->successful()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Documento enviado por email exitosamente'
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'error' => 'Error al enviar email',
                    'details' => $response->json()
                ], $response->status());
            }

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Error enviando email',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Obtener tipos de documento disponibles en BSALE
     */
    public function getTiposDocumento()
    {
        try {
            $response = Http::withHeaders($this->getBsaleHeaders())
                ->timeout(30)
                ->get($this->baseUrl . 'document_types.json');

            if ($response->successful()) {
                $data = $response->json();
                
                // Filtrar solo documentos de venta (use: 0) y no creditNote
                $tiposVenta = collect($data['items'])->filter(function ($tipo) {
                    return $tipo['use'] == 0 && !$tipo['isCreditNote'] && $tipo['state'] == 0;
                })->map(function ($tipo) {
                    return [
                        'id' => $tipo['id'],
                        'name' => $tipo['name'],
                        'codeSii' => $tipo['codeSii'] ?? '',
                        'isElectronic' => $tipo['isElectronicDocument'],
                        'description' => $this->getDescripcionTipoDocumento($tipo)
                    ];
                })->values();

                return response()->json([
                    'success' => true,
                    'tipos_documento' => $tiposVenta
                ]);
            } else {
                Log::error("Error obteniendo tipos documento BSALE:", [
                    'status' => $response->status(),
                    'body' => $response->body()
                ]);

                return response()->json([
                    'success' => false,
                    'error' => 'Error consultando BSALE'
                ], 500);
            }

        } catch (\Exception $e) {
            Log::error("Excepción obteniendo tipos documento:", [
                'message' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'error' => 'Error de conexión con BSALE'
            ], 500);
        }
    }

    /**
     * Obtener descripción amigable del tipo de documento
     */
    private function getDescripcionTipoDocumento($tipo)
    {
        if ($tipo['isElectronicDocument']) {
            return 'Documento tributario electrónico';
        } elseif ($tipo['isSalesNote']) {
            return 'Documento de preventa';
        } else {
            return 'Documento físico';
        }
    }

    /**
     * DEBUG TEMPORAL: Ver pagos de un documento Bsale (para encontrar campo Nº Comprobante)
     * GET /api/bsale/debug/payments/{id}
     */
    public function debugPayments($id)
    {
        $payments = Http::withHeaders($this->getBsaleHeaders())
            ->timeout(15)
            ->get($this->baseUrl . "documents/{$id}/payments.json");

        $references = Http::withHeaders($this->getBsaleHeaders())
            ->timeout(15)
            ->get($this->baseUrl . "documents/{$id}/references.json");

        return response()->json([
            'payments'   => $payments->json(),
            'references' => $references->json(),
        ]);
    }

    /**
     * Listar atributos dinámicos de la cuenta Bsale (para encontrar el ID de Observaciones)
     */
    public function getDynamicAttributes()
    {
        $response = Http::withHeaders($this->getBsaleHeaders())
            ->get($this->baseUrl . 'dynamic_attributes.json');
        return response()->json($response->json());
    }

    /**
     * Test de conexión con BSALE
     */
    public function testConexion()
    {
        try {
            if (!$this->accessToken) {
                return response()->json([
                    'success' => false,
                    'error' => 'Token de acceso BSALE no configurado',
                    'config' => [
                        'base_url' => $this->baseUrl,
                        'token_configured' => false
                    ]
                ]);
            }

            $response = Http::withHeaders([
                'access_token' => $this->accessToken,
                'Accept' => 'application/json'
            ])
            ->timeout(10)
            ->get($this->baseUrl . 'clients.json?limit=1');

            if ($response->successful()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Conexión exitosa con BSALE',
                    'config' => [
                        'base_url' => $this->baseUrl,
                        'token_configured' => true
                    ]
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'error' => 'Error de autenticación con BSALE',
                    'status' => $response->status(),
                    'config' => [
                        'base_url' => $this->baseUrl,
                        'token_configured' => true
                    ]
                ]);
            }

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Error de conexión con BSALE',
                'message' => $e->getMessage(),
                'config' => [
                    'base_url' => $this->baseUrl,
                    'token_configured' => !empty($this->accessToken)
                ]
            ]);
        }
    }
}