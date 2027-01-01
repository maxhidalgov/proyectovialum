<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ColorController;
use App\Http\Controllers\UnidadController;
use App\Http\Controllers\ClienteController;
use App\Http\Controllers\VentanaController;
use App\Http\Controllers\ProductoController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DashboardFinancieroController;
use App\Http\Controllers\BancochilePortalController;
use App\Http\Controllers\ProveedorController;
use App\Http\Controllers\CotizacionController;
use App\Http\Controllers\BsaleClientController;
use App\Http\Controllers\ImportacionController;
use App\Http\Controllers\TipoVentanaController;
use App\Http\Controllers\TipoProductoController;
use App\Http\Controllers\Api\CotizadorController;
use App\Http\Controllers\EstadoCotizacionController;
use App\Http\Controllers\ListaPrecioController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\ProduccionController;
use App\Http\Controllers\OperacionesController;
use App\Http\Controllers\DocumentoFacturacionController;
use App\Http\Controllers\Api\AgenteController;
use App\Http\Controllers\WinperfilController;
use App\Http\Controllers\IaProduccionController;


Route::post('/login', [AuthController::class, 'login']);
// Renovación de sesión: sin auth:api (acepta token vencido dentro del refresh_ttl)
Route::post('/refresh', [AuthController::class, 'refresh']);
// ⛔ REGISTRO PÚBLICO DESHABILITADO - Solo admin puede crear usuarios
// Route::post('/register', [AuthController::class, 'register']);
Route::middleware('auth:api')->get('/me', [AuthController::class, 'me']);

// 🔄 Actualización diaria vía cron externo (protegida por token, sin login).
//    GET /api/cron/sync-diario?token=XXXX  → corre bsale:sync + chipax:sync-cobranza
Route::get('/cron/sync-diario', function (\Illuminate\Http\Request $r) {
    $token = config('services.cron.token');
    if (empty($token) || !hash_equals($token, (string) $r->query('token'))) {
        abort(403, 'Token inválido');
    }
    // Lanzar el sync como proceso independiente → la respuesta sale al instante
    // (el sync puede tardar minutos; así el cron externo nunca hace timeout).
    $lanzado = false;
    if (function_exists('exec')) {
        $cmd = 'nohup php ' . escapeshellarg(base_path('artisan')) . ' sync:diario >> '
             . escapeshellarg(storage_path('logs/sync-diario.log')) . ' 2>&1 &';
        @exec($cmd);
        $lanzado = true;
    } else {
        // Fallback: correr tras enviar la respuesta.
        app()->terminating(function () {
            @set_time_limit(0);
            try {
                \Illuminate\Support\Facades\Artisan::call('sync:diario');
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('cron sync-diario', ['error' => $e->getMessage()]);
            }
        });
    }

    return response()->json([
        'ok'       => true,
        'mensaje'  => 'sync:diario iniciado en segundo plano',
        'detached' => $lanzado,
    ]);
});

// 🤖 Endpoints para el bot de WhatsApp (protegidos por token, sin login).
//    GET /api/bot/ausentes-hoy?token=XXXX  → quién no marcó asistencia hoy
Route::get('/bot/ausentes-hoy', [\App\Http\Controllers\BotController::class, 'ausentesHoy']);
//    GET /api/bot/precio?token=XXXX&q=silicona negra  → precio venta/costo + última compra
Route::get('/bot/precio', [\App\Http\Controllers\BotController::class, 'precio']);
//    GET /api/bot/resumen-comercial?token=XXXX  → resumen semanal: cotizaciones por llamar + Winperfil sin aceptar
Route::get('/bot/resumen-comercial', [\App\Http\Controllers\BotController::class, 'resumenComercial']);
//    GET /api/bot/factura?token=XXXX&q=457307&lado=compra|venta  → info de un documento por folio
Route::get('/bot/factura', [\App\Http\Controllers\BotController::class, 'factura']);
//    GET /api/bot/sumar-facturas?token=XXXX&folios=1,2,3&q=haustek  → suma varias facturas por folio
Route::get('/bot/sumar-facturas', [\App\Http\Controllers\BotController::class, 'sumarFacturas']);
//    Aprobar cotización desde el bot (solo dueño): buscar → importar (Winperfil) → ver → vista previa/confirmar
Route::get('/bot/aprobar/buscar', [\App\Http\Controllers\BotAprobacionController::class, 'buscar']);
Route::post('/bot/aprobar/importar', [\App\Http\Controllers\BotAprobacionController::class, 'importar']);
Route::get('/bot/aprobar/cotizacion/{id}', [\App\Http\Controllers\BotAprobacionController::class, 'cotizacion']);
Route::post('/bot/aprobar', [\App\Http\Controllers\BotAprobacionController::class, 'aprobar']);
Route::get('/bot/aprobar/graficos/{id}', [\App\Http\Controllers\BotAprobacionController::class, 'graficosPendientes']);
Route::post('/bot/aprobar/graficos/{id}', [\App\Http\Controllers\BotAprobacionController::class, 'guardarGraficos']);
//    POST /api/bot/material-pedido?token=XXXX  { q: "cliente" | "N° cotización" }  → marca el material como pedido al proveedor
Route::post('/bot/material-pedido', [\App\Http\Controllers\BotAprobacionController::class, 'materialPedido']);
//    POST /api/bot/material-fecha?token=XXXX  { q, fecha }  → día límite para pedir el material (recordatorios del bot)
Route::post('/bot/material-fecha', [\App\Http\Controllers\BotAprobacionController::class, 'materialFecha']);
//    GET  /api/bot/material-pendiente?token=XXXX&modo=manana|tarde  → obras con material sin pedir y fecha límite próxima/vencida
Route::get('/bot/material-pendiente', [\App\Http\Controllers\BotAprobacionController::class, 'materialPendiente']);
//    POST /api/bot/visita?token=XXXX  { q, tipo, fechas[], hora?, notas?, estado? }  → agenda/cierra visitas (medición, instalación…) en el calendario
Route::post('/bot/visita', [\App\Http\Controllers\BotAprobacionController::class, 'visita']);
//    GET  /api/bot/visitas-agenda?token=XXXX  → visitas de hoy/mañana y las que quedaron sin cerrar
Route::get('/bot/visitas-agenda', [\App\Http\Controllers\BotAprobacionController::class, 'visitasAgenda']);
//    GET /api/bot/facturas?token=XXXX&q=haustek&n=5  → últimas N facturas de un proveedor/cliente
Route::get('/bot/facturas', [\App\Http\Controllers\BotController::class, 'facturas']);
//    GET /api/bot/producto-compras?token=XXXX&proveedor=haustek&producto=manilla milano&n=5&modo=suma|ultima  → unidades de un producto en las últimas N facturas / cuándo fue la última compra
Route::get('/bot/producto-compras', [\App\Http\Controllers\BotController::class, 'productoCompras']);
//    GET  /api/bot/clientes?token=XXXX&q=juan  → buscar clientes (con % de descuento)
//    POST /api/bot/cotizacion?token=XXXX[&confirmar=1]  → vista previa / crear cotización rápida
Route::get('/bot/clientes', [\App\Http\Controllers\BotController::class, 'clientes']);
Route::post('/bot/cotizacion', [\App\Http\Controllers\BotController::class, 'cotizacion']);

// 🔐 RUTAS DE ADMINISTRACIÓN (Solo Admin)
Route::middleware(['auth:api', 'permission:area_admin'])->prefix('admin')->group(function () {
    Route::get('/users', [UserController::class, 'index']);
    Route::post('/users', [UserController::class, 'store']);
    Route::put('/users/{id}', [UserController::class, 'update']);
    Route::delete('/users/{id}', [UserController::class, 'destroy']);
    Route::get('/roles', [UserController::class, 'getRoles']);
    
    // Gestión de permisos por rol
    Route::get('/permissions', [UserController::class, 'getPermissions']);
    Route::get('/roles/{id}/permissions', [UserController::class, 'getRolePermissions']);
    Route::put('/roles/{id}/permissions', [UserController::class, 'updateRolePermissions']);
});

Route::middleware('auth:api')->group(function () {
    // IA Producción
    Route::prefix('ia')->group(function () {
        Route::post('/chat',            [IaProduccionController::class, 'chat']);
        Route::get('/historial',        [IaProduccionController::class, 'historial']);
        Route::get('/contexto',         [IaProduccionController::class, 'contexto']);
        Route::post('/workera/sync',    [IaProduccionController::class, 'syncWorkera']);
        Route::get('/workera/asistencia-hoy', [IaProduccionController::class, 'asistenciaHoy']);
    });

    // Agente cotizador IA
    Route::post('/agente/cotizar', [AgenteController::class, 'cotizar']);

    // Asistencia (reportes en vivo desde Workera)
    Route::get('/asistencia/diario',  [\App\Http\Controllers\AsistenciaController::class, 'diario']);
    Route::get('/asistencia/semanal', [\App\Http\Controllers\AsistenciaController::class, 'semanal']);

    // Estado de la última corrida del cron de actualización (para el Home)
    Route::get('/sync/ultimo', function () {
        $run = \Illuminate\Support\Facades\DB::table('sync_runs')->latest('id')->first();
        return response()->json($run);
    });

    // Inventario / control de stock
    Route::get('/inventario/stock',              [\App\Http\Controllers\InventarioController::class, 'stock']);
    Route::post('/inventario/set-stock',         [\App\Http\Controllers\InventarioController::class, 'setStock']);
    Route::get('/inventario/movimientos',        [\App\Http\Controllers\InventarioController::class, 'movimientos']);
    Route::get('/inventario/productos',          [\App\Http\Controllers\InventarioController::class, 'productos']);
    Route::patch('/inventario/productos/{id}',   [\App\Http\Controllers\InventarioController::class, 'toggleControla']);
    // Fase 2: recepción de compras
    Route::get('/inventario/recepciones',                   [\App\Http\Controllers\InventarioController::class, 'recepciones']);
    Route::get('/inventario/recepciones/{compra}',          [\App\Http\Controllers\InventarioController::class, 'recepcionDetalle']);
    Route::post('/inventario/recepciones/{compra}/recibir', [\App\Http\Controllers\InventarioController::class, 'recibir']);

    // Agente recepcionista de leads (WhatsApp / simulador)
    Route::post('/agente-leads/iniciar',       [\App\Http\Controllers\AgenteLeadsController::class, 'iniciar']);
    Route::post('/agente-leads/mensaje',        [\App\Http\Controllers\AgenteLeadsController::class, 'mensaje']);
    Route::get('/agente-leads/leads',           [\App\Http\Controllers\AgenteLeadsController::class, 'leads']);
    Route::patch('/agente-leads/leads/{id}',    [\App\Http\Controllers\AgenteLeadsController::class, 'actualizarLead']);

    // Rutas específicas ANTES del apiResource para evitar conflicto con {id}
    Route::get('/cotizaciones/aprobadas', [CotizacionController::class, 'getAprobadas']);
    Route::get('/cotizaciones/seguimiento', [CotizacionController::class, 'seguimiento']);
    Route::get('/cotizaciones/{id}/public-link', [CotizacionController::class, 'publicLink']);
    Route::post('/cotizaciones/{id}/cerrar-facturacion', [CotizacionController::class, 'cerrarFacturacion']);
    Route::post('/cotizaciones/{id}/enviar', [CotizacionController::class, 'enviar']);
    Route::post('/cotizaciones/parse-winperfil', [CotizacionController::class, 'parseWinperfil']);
    Route::post('/cotizaciones/importar-winperfil', [CotizacionController::class, 'importarWinperfil']);
    Route::post('/cotizaciones/{id}/actualizar-winperfil', [CotizacionController::class, 'actualizarWinperfil']);
    // Rutas resource
    Route::apiResource('cotizaciones', CotizacionController::class);

    Route::get('/cotizaciones/{id}/pdf',  [CotizacionController::class, 'generarPDF']);
    Route::post('/cotizaciones/{id}/pdf', [CotizacionController::class, 'generarPDF']); // con graficos PNG del frontend (fallback)
    Route::post('/cotizaciones/{id}/guardar-graficos-png', [CotizacionController::class, 'guardarGraficosPng']);
    Route::get('/cotizaciones/{id}/orden-trabajo', [CotizacionController::class, 'generarOrdenTrabajo']);
    Route::get('/cotizaciones/{id}/hoja-cortes', [ProduccionController::class, 'hojaCortes']);
    Route::get('/cotizaciones/{id}/materiales', [ProduccionController::class, 'resumenMateriales']);
    Route::post('/cotizaciones/{id}/duplicar', [CotizacionController::class, 'duplicar']);
    Route::patch('/cotizaciones/{id}/estado', [CotizacionController::class, 'cambiarEstado']);
    Route::post('/cotizaciones/{id}/restablecer-precio', [CotizacionController::class, 'restablecerPrecio']);
    Route::patch('/cotizaciones/{id}/ajustar-precio', [CotizacionController::class, 'ajustarPrecioWinperfil']);
    Route::post('/cotizaciones/{id}/confirmar-import-winperfil', [CotizacionController::class, 'confirmarImportWinperfil']);
    Route::patch('/cotizaciones/{id}/desbloquear-precio', [\App\Http\Controllers\WinperfilController::class, 'desbloquearPrecio']);
    Route::post('/cotizaciones/{id}/imagenes', [CotizacionController::class, 'subirImagenes']);
    Route::get('/estados-cotizacion', [EstadoCotizacionController::class, 'index']);
    Route::put('/ventanas/{id}', [VentanaController::class, 'update']);
    Route::post('/importar-productos', [ImportacionController::class, 'importarProductos']);
    Route::post('/importar-pcp', [ImportacionController::class, 'importarProductoColorProveedor']);

    // PRODUCTOS - Requiere permiso para crear/editar/eliminar
    Route::get('/perfiles-constructor', [ProductoController::class, 'perfilesConstructor']);
    Route::get('/productos', [ProductoController::class, 'index']);
    Route::get('/productos/{id}', [ProductoController::class, 'show']);
    Route::middleware(['permission:area_productos'])->group(function () {
        Route::post('/productos', [ProductoController::class, 'store']);
        Route::post('/productos/crear-lote', [ProductoController::class, 'crearLote']);
        Route::put('/productos/{id}', [ProductoController::class, 'update']);
        Route::delete('/productos/{id}', [ProductoController::class, 'destroy']);

        // Normalización de costos de componentes (etapa 1 del recetario). No toca producto_color_proveedor ni listas de precios.
        Route::get('/normalizacion/formatos', [\App\Http\Controllers\ProductoFormatoController::class, 'index']);
        Route::post('/normalizacion/formatos', [\App\Http\Controllers\ProductoFormatoController::class, 'store']);
        Route::put('/normalizacion/formatos/{id}', [\App\Http\Controllers\ProductoFormatoController::class, 'update']);
        Route::post('/normalizacion/formatos/{id}/confirmar', [\App\Http\Controllers\ProductoFormatoController::class, 'confirmar']);
        Route::post('/normalizacion/formatos/{id}/dudoso', [\App\Http\Controllers\ProductoFormatoController::class, 'dudoso']);
        Route::delete('/normalizacion/formatos/{id}', [\App\Http\Controllers\ProductoFormatoController::class, 'destroy']);
        Route::get('/normalizacion/compras', [\App\Http\Controllers\ProductoFormatoController::class, 'compras']);
        Route::get('/normalizacion/productos', [\App\Http\Controllers\ProductoFormatoController::class, 'productos']);

        // Calculadora de termopanel fabricado (etapa 2): solo lectura, no se conecta a cotizaciones ni a ventanas.
        Route::get('/normalizacion/calculadora/opciones', [\App\Http\Controllers\CalculadoraTermopanelController::class, 'opciones']);
        Route::post('/normalizacion/calculadora', [\App\Http\Controllers\CalculadoraTermopanelController::class, 'calcular']);

        // Recetas de termopanel guardadas y versionadas (etapa 3): una lista compartida, sin conexión a ventanas ni cotizaciones.
        Route::get('/normalizacion/recetas', [\App\Http\Controllers\RecetaTermopanelController::class, 'index']);
        Route::post('/normalizacion/recetas', [\App\Http\Controllers\RecetaTermopanelController::class, 'store']);
        Route::get('/normalizacion/recetas/{id}', [\App\Http\Controllers\RecetaTermopanelController::class, 'show']);
        Route::put('/normalizacion/recetas/{id}', [\App\Http\Controllers\RecetaTermopanelController::class, 'update']);
        Route::post('/normalizacion/recetas/{id}/versiones', [\App\Http\Controllers\RecetaTermopanelController::class, 'nuevaVersion']);
        Route::get('/normalizacion/recetas/{id}/versiones/{numero}', [\App\Http\Controllers\RecetaTermopanelController::class, 'version']);
        Route::get('/normalizacion/recetas/{id}/comparar', [\App\Http\Controllers\RecetaTermopanelController::class, 'comparar']);
        // Costo fijo del termopanel fabricado: ver el costo nuevo desde la receta y, si se confirma, guardarlo en la combinación
        Route::get('/productos/combinaciones/{id}/costo-receta', [\App\Http\Controllers\RecetaCostoProductoController::class, 'vista']);
        Route::post('/productos/combinaciones/{id}/costo-receta', [\App\Http\Controllers\RecetaCostoProductoController::class, 'aplicar']);
    });

    Route::get('/proveedores', [ProveedorController::class, 'index']);
    Route::post('/proveedores', [ProveedorController::class, 'store']);
    Route::put('/proveedores/{proveedor}', [ProveedorController::class, 'update']);
    Route::delete('/proveedores/{proveedor}', [ProveedorController::class, 'destroy']);
    Route::get('/colores', [ColorController::class, 'index']);
    Route::post('/colores', [ColorController::class, 'store']);
    Route::get('/unidades', [UnidadController::class, 'index']);
    Route::get('/tipos_material', [CotizadorController::class, 'tiposMaterial']);
    Route::put('/tipos_material/{id}/margen', [CotizadorController::class, 'updateMargenMaterial']);
    Route::get('/tipos_producto', [CotizadorController::class, 'tiposProducto']);
    Route::get('/tipos_ventana', [TipoVentanaController::class, 'index']);
    Route::post('/cotizador/calcular-materiales', [App\Http\Controllers\CotizadorController::class, 'calcularMateriales']);
    Route::get('/bsale-clientes', [BsaleClientController::class, 'index']);
    Route::get('/bsale-clientes/buscar', [BsaleClientController::class, 'search']);
    Route::get('/bsale-oficinas', [BsaleClientController::class, 'getOffices']);
    Route::get('/bsale-tipos-documento', [BsaleClientController::class, 'getDocumentTypes']);
    Route::post('/clientes', [ClienteController::class, 'store']);
    Route::post('/clientes/importar-todos', [\App\Http\Controllers\ClienteController::class, 'importarTodos']);
    Route::post('/clientes/sincronizar-bsale', [ClienteController::class, 'sincronizarBsale']);
    Route::post('/bsale-clientes/crear', [ClienteController::class, 'crearClienteBsale']);
    Route::post('/bsale-clientes', [BsaleClientController::class, 'store']);
    Route::get('/clientes/buscar', [ClienteController::class, 'buscar']);
    Route::get('/clientes', [ClienteController::class, 'index']);
    Route::get('/clientes/{cliente}', [ClienteController::class, 'show']);
    Route::put('/clientes/{cliente}', [ClienteController::class, 'update']);
    Route::patch('/clientes/{cliente}/descuento', [ClienteController::class, 'actualizarDescuento']);
    // Contactos de un cliente: personas de la empresa a las que se dirige una cotización
    Route::get('/clientes/{cliente}/contactos',  [\App\Http\Controllers\ClienteContactoController::class, 'index']);
    Route::post('/clientes/{cliente}/contactos', [\App\Http\Controllers\ClienteContactoController::class, 'store']);
    Route::put('/contactos/{id}',                [\App\Http\Controllers\ClienteContactoController::class, 'update']);
    Route::delete('/contactos/{id}',             [\App\Http\Controllers\ClienteContactoController::class, 'destroy']);
    Route::get('proveedores/{productoId}/{colorId}', [ProductoController::class, 'getProveedoresPorProductoYColor']);

    // Rutas Lista de Precios - Las específicas ANTES del resource
    Route::post('/lista-precios/importar', [ListaPrecioController::class, 'importarDesdeProductoColorProveedor']);
    Route::get('/lista-precios/exportar', [ListaPrecioController::class, 'exportar']);
    Route::post('/lista-precios/ajuste-masivo/preview', [ListaPrecioController::class, 'ajusteMasivoPreview']);
    Route::post('/lista-precios/ajuste-masivo/aplicar', [ListaPrecioController::class, 'ajusteMasivoAplicar']);
    Route::apiResource('lista-precios', ListaPrecioController::class);

    // Rutas COMPRAS
    Route::prefix('compras')->group(function () {
        Route::get('/estadisticas',                 [\App\Http\Controllers\CompraController::class, 'estadisticas']);
        Route::get('/buscar-producto',              [\App\Http\Controllers\CompraController::class, 'buscarProducto']);
        Route::get('/top-productos-proveedor',      [\App\Http\Controllers\CompraController::class, 'topProductosProveedor']);
        Route::get('/proveedores-emisores',         [\App\Http\Controllers\CompraController::class, 'proveedoresEmisores']);
        Route::get('/alertas-precio',              [\App\Http\Controllers\CompraController::class, 'alertasPrecio']);
        Route::get('/sin-codigo',                  [\App\Http\Controllers\CompraController::class, 'sinCodigo']);
        Route::post('/matchear',                   [\App\Http\Controllers\CompraController::class, 'matchear']);
        Route::patch('/actualizar-costo',          [\App\Http\Controllers\CompraController::class, 'actualizarCosto']);
        Route::patch('/asignar-codigo',            [\App\Http\Controllers\CompraController::class, 'asignarCodigo']);
        Route::post('/sincronizar',                [\App\Http\Controllers\CompraController::class, 'sincronizar']);
        Route::post('/cargar-xmls-pendientes',     [\App\Http\Controllers\CompraController::class, 'cargarXmlsPendientes']);
        Route::post('/vincular-ncs',               [\App\Http\Controllers\CompraController::class, 'vincularNcsPendientes']);
        Route::post('/aplicar-ncs-revision',       [\App\Http\Controllers\CompraController::class, 'aplicarNcsPendientesRevision']);
        Route::post('/limpiar-badges-nc',          [\App\Http\Controllers\CompraController::class, 'limpiarBadgesNc']);
        Route::post('/sincronizar-conciliacion-chipax', [\App\Http\Controllers\CompraController::class, 'sincronizarConciliacionChipax']);
        Route::post('/sincronizar',                      [\App\Http\Controllers\CompraController::class, 'sincronizar']);
        Route::post('/vincular-ncs-por-monto',         [\App\Http\Controllers\CompraController::class, 'vincularNcsPorMonto']);
        Route::post('/vincular-ncs-via-bsale',         [\App\Http\Controllers\CompraController::class, 'vincularNcsViaBsale']);
        Route::post('/sincronizar-folio',              [\App\Http\Controllers\CompraController::class, 'sincronizarFolio']);
        Route::get('/diagnostico-proveedor',           [\App\Http\Controllers\CompraController::class, 'diagnosticoProveedor']);
        Route::get('/debug-nc-xml',                    [\App\Http\Controllers\CompraController::class, 'debugNcXml']);
        Route::post('/vincular-nc-xml',                [\App\Http\Controllers\CompraController::class, 'vincularNcXml']);
        Route::post('/vincular-todas-ncs-xml',         [\App\Http\Controllers\CompraController::class, 'vincularTodasNcsXml']);
        Route::get('/categorias',                  [\App\Http\Controllers\CompraController::class, 'categorias']);
        Route::patch('/{compraId}/categoria',      [\App\Http\Controllers\ReglaProveedorController::class, 'asignarCategoria']);
        Route::post('/{compra}/cargar-xml',        [\App\Http\Controllers\CompraController::class, 'cargarXml']);
        Route::get('/{compra}',                    [\App\Http\Controllers\CompraController::class, 'show']);
        Route::get('/',                            [\App\Http\Controllers\CompraController::class, 'index']);
    });

    Route::prefix('reglas-proveedor')->group(function () {
        Route::get('/',           [\App\Http\Controllers\ReglaProveedorController::class, 'index']);
        Route::get('/categorias', [\App\Http\Controllers\ReglaProveedorController::class, 'categorias']);
        Route::post('/',          [\App\Http\Controllers\ReglaProveedorController::class, 'store']);
        Route::put('/{id}',       [\App\Http\Controllers\ReglaProveedorController::class, 'update']);
        Route::delete('/{id}',    [\App\Http\Controllers\ReglaProveedorController::class, 'destroy']);
        Route::post('/aplicar',   [\App\Http\Controllers\ReglaProveedorController::class, 'aplicar']);
    });

    // Rutas BSALE
    Route::prefix('bsale')->group(function () {
        Route::get('/test-conexion', [\App\Http\Controllers\BsaleController::class, 'testConexion']);
        Route::get('/dynamic-attributes', [\App\Http\Controllers\BsaleController::class, 'getDynamicAttributes']);
        Route::get('/tipos-documento', [\App\Http\Controllers\BsaleController::class, 'getTiposDocumento']);
        Route::get('/oficinas', [\App\Http\Controllers\BsaleController::class, 'getOficinas']);
        Route::get('/clientes', [\App\Http\Controllers\BsaleController::class, 'getClientes']);
        Route::get('/clientes-sincronizados', [\App\Http\Controllers\BsaleController::class, 'getClientesSincronizados']);
        Route::post('/clientes', [\App\Http\Controllers\BsaleController::class, 'crearCliente']);
        Route::post('/documento', [\App\Http\Controllers\BsaleController::class, 'crearDocumentoDesdeCotzacion']);
        Route::get('/documento/{id}', [\App\Http\Controllers\BsaleController::class, 'getDocumento']);
        Route::get('/documento/{id}/pdf', [\App\Http\Controllers\BsaleController::class, 'descargarPdf']);
        Route::post('/documento/{id}/enviar-email', [\App\Http\Controllers\BsaleController::class, 'enviarEmail']);
    });

    // Documentos de facturación
    Route::get('/cotizaciones/{id}/documentos-facturacion', [DocumentoFacturacionController::class, 'index']);
    Route::post('/cotizaciones/{id}/documentos-facturacion', [DocumentoFacturacionController::class, 'store']);
    Route::patch('/documentos-facturacion/{id}/emitir', [DocumentoFacturacionController::class, 'marcarEmitido']);
    Route::patch('/documentos-facturacion/{id}/vincular', [DocumentoFacturacionController::class, 'vincular']);
    Route::patch('/documentos-facturacion/{id}/anular', [DocumentoFacturacionController::class, 'anular']);
    Route::get('/documentos-facturacion/huerfanos', [DocumentoFacturacionController::class, 'huerfanos']);
    Route::post('/documentos-facturacion/{id}/repartir', [DocumentoFacturacionController::class, 'repartir']);
    Route::delete('/documentos-facturacion/{id}/repartir', [DocumentoFacturacionController::class, 'desrepartir']);
    Route::delete('/documentos-facturacion/{id}', [DocumentoFacturacionController::class, 'destroy']);

    // Venta Express (POS): emite boleta/factura directo a Bsale
    Route::get('/venta-express/productos', [\App\Http\Controllers\VentaExpressController::class, 'buscarProductos']);
    Route::post('/venta-express/emitir',   [\App\Http\Controllers\VentaExpressController::class, 'emitir']);
    Route::post('/venta-express/cotizacion', [\App\Http\Controllers\VentaExpressController::class, 'guardarCotizacion']);
    Route::post('/venta-express/nota-venta', [\App\Http\Controllers\VentaExpressController::class, 'guardarNotaVenta']);
    Route::get('/venta-express/notas-abiertas', [\App\Http\Controllers\VentaExpressController::class, 'notasAbiertas']);
    Route::post('/venta-express/nota-venta/{id}/emitir', [\App\Http\Controllers\VentaExpressController::class, 'emitirDesdeNota']);
    Route::get('/ordenes-corte',           [\App\Http\Controllers\VentaExpressController::class, 'ordenesCorte']);

    // Conciliación bancaria
    Route::prefix('conciliacion')->group(function () {
        Route::get('/test-conexion',      [\App\Http\Controllers\ConciliacionController::class, 'testConexion']);
        Route::get('/saldo',              [\App\Http\Controllers\ConciliacionController::class, 'saldo']);
        Route::post('/importar',          [\App\Http\Controllers\ConciliacionController::class, 'importar']);
        Route::post('/importar-cartola',  [\App\Http\Controllers\ConciliacionController::class, 'importarCartola']);
        Route::get('/movimientos',        [\App\Http\Controllers\ConciliacionController::class, 'index']);
        Route::patch('/movimientos/{id}', [\App\Http\Controllers\ConciliacionController::class, 'update']);
        Route::post('/auto-concilar',     [\App\Http\Controllers\ConciliacionController::class, 'autoConcilar']);
        Route::get('/flujo-caja',         [\App\Http\Controllers\ConciliacionController::class, 'flujoCaja']);
        Route::get('/cuentas',            [\App\Http\Controllers\ConciliacionController::class, 'cuentas']);
        Route::get('/sugerencias',        [\App\Http\Controllers\ConciliacionController::class, 'sugerencias']);
        // Reglas de categorización
        Route::get('/reglas',             [\App\Http\Controllers\ReglaConciliacionController::class, 'index']);
        Route::post('/reglas',            [\App\Http\Controllers\ReglaConciliacionController::class, 'store']);
        Route::put('/reglas/{id}',        [\App\Http\Controllers\ReglaConciliacionController::class, 'update']);
        Route::delete('/reglas/{id}',     [\App\Http\Controllers\ReglaConciliacionController::class, 'destroy']);
        Route::post('/reglas/aplicar',    [\App\Http\Controllers\ReglaConciliacionController::class, 'aplicar']);

        // Conciliar movimiento ↔ facturas (perspectiva desde movimiento)
        Route::get('/movimientos/{id}/compras',              [\App\Http\Controllers\CompraMovimientoController::class, 'indexPorMovimiento']);
        Route::get('/movimientos/{id}/compras-disponibles',  [\App\Http\Controllers\CompraMovimientoController::class, 'disponiblesPorMovimiento']);
        Route::post('/movimientos/{id}/compras',             [\App\Http\Controllers\CompraMovimientoController::class, 'storePorMovimiento']);
        Route::delete('/movimientos/{id}/compras/{pivotId}', [\App\Http\Controllers\CompraMovimientoController::class, 'destroyPorMovimiento']);
        // Conciliar movimiento ↔ gastos (perspectiva desde movimiento)
        Route::get('/movimientos/{id}/gastos',              [\App\Http\Controllers\GastoMovimientoController::class, 'indexPorMovimiento']);
        Route::get('/movimientos/{id}/gastos-disponibles',  [\App\Http\Controllers\GastoMovimientoController::class, 'disponiblesPorMovimiento']);
        Route::post('/movimientos/{id}/gastos',             [\App\Http\Controllers\GastoMovimientoController::class, 'storePorMovimiento']);
        Route::delete('/movimientos/{id}/gastos/{pivotId}', [\App\Http\Controllers\GastoMovimientoController::class, 'destroyPorMovimiento']);
        // Conciliar movimiento ↔ sueldos
        Route::get('/movimientos/{id}/sueldos',             [\App\Http\Controllers\SueldoMovimientoController::class, 'indexPorMovimiento']);
        Route::get('/movimientos/{id}/sueldos-disponibles', [\App\Http\Controllers\SueldoMovimientoController::class, 'disponiblesPorMovimiento']);
        Route::post('/movimientos/{id}/sueldos',            [\App\Http\Controllers\SueldoMovimientoController::class, 'storePorMovimiento']);
        Route::delete('/movimientos/{id}/sueldos/{pagoId}', [\App\Http\Controllers\SueldoMovimientoController::class, 'destroyPorMovimiento']);
        // Conciliar movimiento crédito ↔ ventas/facturas (excluye boletas)
        Route::get('/movimientos/{id}/ventas',              [\App\Http\Controllers\VentaMovimientoController::class, 'indexPorMovimiento']);
        Route::get('/movimientos/{id}/ventas-disponibles',  [\App\Http\Controllers\VentaMovimientoController::class, 'disponiblesPorMovimiento']);
        Route::post('/movimientos/{id}/ventas',             [\App\Http\Controllers\VentaMovimientoController::class, 'storePorMovimiento']);
        Route::delete('/movimientos/{id}/ventas/{pivotId}', [\App\Http\Controllers\VentaMovimientoController::class, 'destroyPorMovimiento']);
        // Conciliar movimiento crédito ↔ boletas (un documento agregado por mes)
        Route::get('/movimientos/{id}/boletas',              [\App\Http\Controllers\BoletaResumenController::class, 'asignadosPorMovimiento']);
        Route::get('/movimientos/{id}/boletas-disponibles',  [\App\Http\Controllers\BoletaResumenController::class, 'disponiblesPorMovimiento']);
        Route::post('/movimientos/{id}/boletas',             [\App\Http\Controllers\BoletaResumenController::class, 'vincularPorMovimiento']);
        Route::delete('/movimientos/{id}/boletas/{pivotId}', [\App\Http\Controllers\BoletaResumenController::class, 'destroyPorMovimiento']);
        // Conciliar movimiento crédito ↔ ingresos manuales (sin doc SII)
        Route::get('/movimientos/{id}/ingresos',              [\App\Http\Controllers\IngresoManualController::class, 'indexPorMovimiento']);
        Route::post('/movimientos/{id}/ingresos',             [\App\Http\Controllers\IngresoManualController::class, 'storePorMovimiento']);
        Route::delete('/movimientos/{id}/ingresos/{pivotId}', [\App\Http\Controllers\IngresoManualController::class, 'destroyPorMovimiento']);
        // Vincular una nota de venta existente (creada en Operaciones) a un movimiento
        Route::get('/notas-venta-pendientes',                 [\App\Http\Controllers\IngresoManualController::class, 'notasVentaPendientes']);
        Route::post('/movimientos/{id}/vincular-nota-venta',  [\App\Http\Controllers\IngresoManualController::class, 'vincularExistentePorMovimiento']);
        // Movimientos crédito disponibles (para conciliar un ingreso desde su perspectiva)
        Route::get('/movimientos-credito-disponibles',        [\App\Http\Controllers\IngresoManualController::class, 'movimientosCreditoDisponibles']);
    });

    // Ingresos manuales (para EERR y módulo)
    Route::get('/ingresos-manuales',         [\App\Http\Controllers\IngresoManualController::class, 'index']);
    Route::get('/ingresos-manuales-detalle', [\App\Http\Controllers\IngresoManualController::class, 'detalle']);
    Route::post('/ingresos-manuales',        [\App\Http\Controllers\IngresoManualController::class, 'store']);
    Route::put('/ingresos-manuales/{id}',    [\App\Http\Controllers\IngresoManualController::class, 'update']);
    Route::delete('/ingresos-manuales/{id}', [\App\Http\Controllers\IngresoManualController::class, 'destroy']);
    Route::get('/ingresos-manuales/{id}/conciliaciones', [\App\Http\Controllers\IngresoManualController::class, 'conciliacionesDeIngreso']);

    // Empleados
    Route::prefix('empleados')->group(function () {
        Route::get('/',                         [\App\Http\Controllers\EmpleadoController::class, 'index']);
        Route::post('/',                        [\App\Http\Controllers\EmpleadoController::class, 'store']);
        Route::put('/{id}',                     [\App\Http\Controllers\EmpleadoController::class, 'update']);
        Route::delete('/{id}',                  [\App\Http\Controllers\EmpleadoController::class, 'destroy']);
        Route::get('/{id}/pagos',               [\App\Http\Controllers\EmpleadoController::class, 'pagos']);
        Route::post('/{id}/pagos',              [\App\Http\Controllers\EmpleadoController::class, 'storePago']);
        Route::put('/pagos/{pagoId}',           [\App\Http\Controllers\EmpleadoController::class, 'updatePago']);
        Route::delete('/pagos/{pagoId}',        [\App\Http\Controllers\EmpleadoController::class, 'destroyPago']);
        Route::post('/generar-sueldos',         [\App\Http\Controllers\EmpleadoController::class, 'generarSueldos']);
        Route::get('/resumen-mensual',          [\App\Http\Controllers\EmpleadoController::class, 'resumenMensual']);
        Route::get('/pagos-por-periodo',        [\App\Http\Controllers\EmpleadoController::class, 'pagosPorPeriodo']);
    });

    // Cuentas por Pagar
    Route::get('/cuentas-por-pagar',                   [\App\Http\Controllers\CuentasPorPagarController::class, 'index']);
    Route::get('/cuentas-por-pagar/por-revisar',       [\App\Http\Controllers\CuentasPorPagarController::class, 'porRevisar']);
    Route::get('/cuentas-por-pagar/{rut}/facturas',    [\App\Http\Controllers\CuentasPorPagarController::class, 'facturas']);
    Route::get('/cuentas-por-pagar/{rut}/ncs',         [\App\Http\Controllers\CuentasPorPagarController::class, 'ncsDisponibles']);

    // Estado de Resultados
    Route::get('/eerr', [\App\Http\Controllers\EERRController::class, 'index']);
    Route::get('/eerr/detalle', [\App\Http\Controllers\EERRController::class, 'detalle']);
    Route::get('/eerr/anual-mensual', [\App\Http\Controllers\EERRController::class, 'anualMensual']);

    // Sync ventas desde Bsale → documentos_facturacion
    Route::post('/ventas/sincronizar',            [\App\Http\Controllers\BsaleVentaSyncController::class, 'sincronizar']);
    Route::post('/ventas/backfill-comprobantes',  [\App\Http\Controllers\BsaleVentaSyncController::class, 'backfillComprobantes']);
    Route::post('/ventas/backfill-forma-pago',    [\App\Http\Controllers\BsaleVentaSyncController::class, 'backfillFormaPago']);
    Route::post('/ventas/importar-lineas',        [\App\Http\Controllers\BsaleVentaSyncController::class, 'importarLineas']);
    Route::get('/ventas/lineas-pendientes',       [\App\Http\Controllers\BsaleVentaSyncController::class, 'pendientesLineas']);
    Route::post('/ventas/{id}/resync-pago',       [\App\Http\Controllers\BsaleVentaSyncController::class, 'resyncPago']);
    Route::patch('/ventas/{id}/forma-pago',       [\App\Http\Controllers\BsaleVentaSyncController::class, 'actualizarFormaPago']);
    Route::get('/ventas/historial-productos',     [\App\Http\Controllers\BsaleVentaSyncController::class, 'historialProductos']);
    Route::get('/ventas/buscar-documentos',       [\App\Http\Controllers\BsaleVentaSyncController::class, 'buscarDocumentos']);
    // Enviar boletas/facturas al cliente: PDF como archivo (correo adjunto o WhatsApp)
    Route::get('/ventas/documento/{id}/pdf',      [\App\Http\Controllers\DocumentoEnvioController::class, 'pdf']);
    Route::post('/ventas/documento/{id}/enviar',  [\App\Http\Controllers\DocumentoEnvioController::class, 'enviar']);
    Route::get('/ventas/documento/{id}/items',    [\App\Http\Controllers\BsaleVentaSyncController::class, 'documentoItems']);
    Route::get('/ventas/top-productos',           [\App\Http\Controllers\BsaleVentaSyncController::class, 'topProductos']);

    // Boletas — resúmenes mensuales por forma de pago
    Route::prefix('boletas')->group(function () {
        Route::get('/resumenes',                                    [\App\Http\Controllers\BoletaResumenController::class, 'index']);
        Route::get('/resumenes/{id}/boletas',                       [\App\Http\Controllers\BoletaResumenController::class, 'boletas']);
        Route::get('/resumenes/{id}/estado',                        [\App\Http\Controllers\BoletaResumenController::class, 'estado']);
        Route::get('/resumenes/{id}/movimientos-disponibles',       [\App\Http\Controllers\BoletaResumenController::class, 'movimientosDisponibles']);
        Route::post('/resumenes/{id}/conciliar',                    [\App\Http\Controllers\BoletaResumenController::class, 'conciliar']);
        Route::delete('/resumenes/movimiento/{pivotId}',            [\App\Http\Controllers\BoletaResumenController::class, 'desvincular']);
        Route::post('/resumenes/recalcular',                        [\App\Http\Controllers\BoletaResumenController::class, 'recalcular']);
        Route::patch('/resumenes/{id}/conciliar-transbank',         [\App\Http\Controllers\BoletaResumenController::class, 'toggleConciliadoTransbank']);
    });

    // Cuentas por Cobrar
    Route::get('/cuentas-por-cobrar',                        [\App\Http\Controllers\CuentasPorCobrarController::class, 'index']);
    Route::get('/cuentas-por-cobrar/por-revisar',            [\App\Http\Controllers\CuentasPorCobrarController::class, 'porRevisar']);
    Route::post('/cuentas-por-cobrar/detalle-cobro',         [\App\Http\Controllers\CuentasPorCobrarController::class, 'detalleCobro']);
    Route::post('/cuentas-por-cobrar/detalle-cobro/pdf',     [\App\Http\Controllers\CuentasPorCobrarController::class, 'detalleCobroPdf']);
    Route::get('/cuentas-por-cobrar/{clienteId}/facturas',   [\App\Http\Controllers\CuentasPorCobrarController::class, 'facturas']);
    Route::put('/cuentas-cobrar/{id}/cobro-manual',          [\App\Http\Controllers\CuentasPorCobrarController::class, 'marcarCobradoManual']);
    Route::delete('/cuentas-cobrar/{id}/cobro-manual',       [\App\Http\Controllers\CuentasPorCobrarController::class, 'desmarcarCobradoManual']);
    Route::get('/registro-ventas',                           [\App\Http\Controllers\CuentasPorCobrarController::class, 'registroVentas']);
    Route::get('/registro-compras',                          [\App\Http\Controllers\CuentasPorPagarController::class,  'registroCompras']);
    Route::get('/ventas/{id}/movimientos', [\App\Http\Controllers\VentaMovimientoController::class, 'index']);
    Route::get('/ventas/{id}/movimientos-disponibles', [\App\Http\Controllers\VentaMovimientoController::class, 'disponibles']);
    Route::post('/ventas/{id}/movimientos', [\App\Http\Controllers\VentaMovimientoController::class, 'store']);
    Route::delete('/ventas/{id}/movimientos/{pivotId}', [\App\Http\Controllers\VentaMovimientoController::class, 'destroy']);

    // Gastos Generales
    Route::prefix('gastos')->group(function () {
        Route::get('/',        [\App\Http\Controllers\GastoController::class, 'index']);
        Route::post('/',       [\App\Http\Controllers\GastoController::class, 'store']);
        Route::put('/{id}',    [\App\Http\Controllers\GastoController::class, 'update']);
        Route::delete('/{id}', [\App\Http\Controllers\GastoController::class, 'destroy']);
        Route::get('/{id}/movimientos',              [\App\Http\Controllers\GastoMovimientoController::class, 'index']);
        Route::get('/{id}/movimientos-disponibles',  [\App\Http\Controllers\GastoMovimientoController::class, 'disponibles']);
        Route::post('/{id}/movimientos',             [\App\Http\Controllers\GastoMovimientoController::class, 'store']);
        Route::delete('/{id}/movimientos/{pivotId}', [\App\Http\Controllers\GastoMovimientoController::class, 'destroy']);
    });

    // Conciliación factura ↔ movimiento (pivot many-to-many)
    Route::get('/compras/{id}/movimientos', [\App\Http\Controllers\CompraMovimientoController::class, 'index']);
    Route::get('/compras/{id}/movimientos-disponibles', [\App\Http\Controllers\CompraMovimientoController::class, 'disponibles']);
    Route::post('/compras/{id}/movimientos', [\App\Http\Controllers\CompraMovimientoController::class, 'store']);
    Route::delete('/compras/{id}/movimientos/{pivotId}', [\App\Http\Controllers\CompraMovimientoController::class, 'destroy']);

    // ── Notas de Crédito ─────────────────────────────────────────────────────
    Route::prefix('nc')->group(function () {
        // Badge global
        Route::get('/compra/badge',                       [\App\Http\Controllers\NcController::class, 'badgeCompra']);
        Route::get('/venta/badge',                        [\App\Http\Controllers\NcController::class, 'badgeVenta']);
        // Compras (DTE 61)
        Route::post('/compra/{nc_id}/vincular',           [\App\Http\Controllers\NcController::class, 'vincularCompra']);
        Route::delete('/compra/{nc_id}/vincular',         [\App\Http\Controllers\NcController::class, 'desvincularCompra']);
        Route::post('/compra/{nc_id}/aplicar',            [\App\Http\Controllers\NcController::class, 'aplicarCompra']);
        Route::delete('/compra/aplicacion/{id}',          [\App\Http\Controllers\NcController::class, 'eliminarAplicacionCompra']);
        Route::patch('/compra/factura/{id}/estado',       [\App\Http\Controllers\NcController::class, 'estadoFacturaCompra']);
        // Ventas (tipo Bsale 2)
        Route::post('/venta/{nc_id}/vincular',            [\App\Http\Controllers\NcController::class, 'vincularVenta']);
        Route::delete('/venta/{nc_id}/vincular',          [\App\Http\Controllers\NcController::class, 'desvincularVenta']);
        Route::post('/venta/{nc_id}/aplicar',             [\App\Http\Controllers\NcController::class, 'aplicarVenta']);
        Route::delete('/venta/aplicacion/{id}',           [\App\Http\Controllers\NcController::class, 'eliminarAplicacionVenta']);
        Route::patch('/venta/factura/{id}/estado',        [\App\Http\Controllers\NcController::class, 'estadoFacturaVenta']);
    });

    // Conciliación: créditos bancarios ↔ NCs de proveedores (DTE 61)
    // Se usa el CompraMovimientoController ya existente, pero el frontend filtra por tipo_dte=61
    Route::get('/conciliacion/movimientos/{id}/nc-compras-disponibles',
        [\App\Http\Controllers\CompraMovimientoController::class, 'ncDisponiblesPorMovimiento']);

    // Órdenes de trabajo de termopanel (se llenan solas al pasar la cotización a «En Producción»)
    Route::get('/ordenes-termopanel', [\App\Http\Controllers\OrdenTermopanelController::class, 'index']);
    Route::get('/ordenes-termopanel/pdf', [\App\Http\Controllers\OrdenTermopanelController::class, 'pdf']);
    Route::get('/ordenes-termopanel/resumen-mensual', [\App\Http\Controllers\OrdenTermopanelController::class, 'resumenMensual']);
    Route::post('/ordenes-termopanel/estado', [\App\Http\Controllers\OrdenTermopanelController::class, 'cambiarEstado']);
    Route::post('/ordenes-termopanel/enviar-a-corte', [\App\Http\Controllers\OrdenTermopanelController::class, 'enviarACorte']);
    Route::get('/ordenes-termopanel/productos', [\App\Http\Controllers\OrdenTermopanelController::class, 'productos']);
    Route::post('/ordenes-termopanel', [\App\Http\Controllers\OrdenTermopanelController::class, 'crear']);
    Route::post('/ordenes-termopanel/importar-excel', [\App\Http\Controllers\OrdenTermopanelController::class, 'importarExcel']);
    Route::patch('/ordenes-termopanel/{id}', [\App\Http\Controllers\OrdenTermopanelController::class, 'actualizar']);
    Route::post('/cotizaciones/{id}/ordenes-termopanel/sincronizar', [\App\Http\Controllers\OrdenTermopanelController::class, 'sincronizar']);
    // CNC de corte de vidrio
    Route::get('/cnc-piezas', [\App\Http\Controllers\CncPiezaController::class, 'index']);
    Route::get('/cnc-piezas/exportar', [\App\Http\Controllers\CncPiezaController::class, 'exportar']);
    Route::post('/cnc-piezas', [\App\Http\Controllers\CncPiezaController::class, 'crear']);
    Route::post('/cnc-piezas/estado', [\App\Http\Controllers\CncPiezaController::class, 'cambiarEstado']);
    Route::patch('/cnc-piezas/{id}', [\App\Http\Controllers\CncPiezaController::class, 'actualizar']);
    Route::put('/cnc-materiales/{espesor}', [\App\Http\Controllers\CncPiezaController::class, 'guardarMaterial']);
    Route::post('/cotizaciones/{id}/cnc-piezas/traer', [\App\Http\Controllers\CncPiezaController::class, 'traerDeCotizacion']);

    // Operaciones
    Route::get('/operaciones', [OperacionesController::class, 'index']);
    Route::post('/operaciones/manual', [OperacionesController::class, 'storeManual']);
    Route::delete('/operaciones/manual/{id}', [OperacionesController::class, 'destroyManual']);
    Route::post('/operaciones/manual/{id}/vincular', [OperacionesController::class, 'vincularCotizacion']);
    Route::get('/operaciones/{id}/abonos', [OperacionesController::class, 'abonosDetalle']);
    Route::get('/operaciones/{id}/detalle', [OperacionesController::class, 'detalle']);
    Route::patch('/operaciones/{id}', [OperacionesController::class, 'update']);
    Route::patch('/operaciones/historial/{id}', [OperacionesController::class, 'actualizarHistorial']);
    Route::post('/operaciones/{id}/historial', [OperacionesController::class, 'storeHistorial']);
    Route::delete('/operaciones/historial/{id}', [OperacionesController::class, 'destroyHistorial']);
    Route::post('/operaciones/{id}/abonos', [OperacionesController::class, 'storeAbono']);
    Route::delete('/operaciones/abonos/{abonoId}', [OperacionesController::class, 'destroyAbono']);
    Route::post('/operaciones/{id}/nota-venta', [OperacionesController::class, 'storeNotaVenta']);
    Route::delete('/operaciones/nota-venta/{ingresoId}', [OperacionesController::class, 'destroyNotaVenta']);

    // Taller (vista de fabricación con etapas)
    Route::get('/taller', [\App\Http\Controllers\ProduccionController::class, 'taller']);
    Route::get('/produccion/m2-mensual', [\App\Http\Controllers\ProduccionController::class, 'm2Mensual']);
    Route::post('/taller/{id}/etapas', [\App\Http\Controllers\ProduccionController::class, 'guardarEtapa']);

    // Logo como dataURL (evita problemas de CORS al capturar PDF en el frontend)
    Route::get('/logo', function () {
        $url  = env('LOGO_URL', 'https://pub-7467388c2656489e9222164e85545a03.r2.dev/assets/logovialum.png');
        $data = @file_get_contents($url);
        return response()->json([
            'logo' => $data !== false ? 'data:image/png;base64,' . base64_encode($data) : null,
        ]);
    });

    // Órdenes de compra
    Route::get('/ordenes-compra', [\App\Http\Controllers\OrdenCompraController::class, 'index']);
    Route::post('/ordenes-compra', [\App\Http\Controllers\OrdenCompraController::class, 'store']);
    Route::get('/ordenes-compra/{id}', [\App\Http\Controllers\OrdenCompraController::class, 'show']);
    Route::get('/ordenes-compra/{id}/pdf', [\App\Http\Controllers\OrdenCompraController::class, 'pdf']);
    Route::get('/ordenes-compra/{id}/excel', [\App\Http\Controllers\OrdenCompraController::class, 'excel']);
    Route::post('/ordenes-compra/{id}/enviar', [\App\Http\Controllers\OrdenCompraController::class, 'enviar']);
    Route::post('/ordenes-compra/{id}/validar-cotizacion', [\App\Http\Controllers\OrdenCompraController::class, 'validarCotizacion']);

    // Calendario y recordatorios
    Route::get('/calendario/eventos', [\App\Http\Controllers\CalendarioController::class, 'eventos']);
    Route::get('/recordatorios', [\App\Http\Controllers\RecordatorioController::class, 'index']);
    Route::post('/recordatorios', [\App\Http\Controllers\RecordatorioController::class, 'store']);
    Route::patch('/recordatorios/{id}', [\App\Http\Controllers\RecordatorioController::class, 'update']);
    Route::delete('/recordatorios/{id}', [\App\Http\Controllers\RecordatorioController::class, 'destroy']);

    // routes/api.php
    Route::get('/dashboard/ventas-mensuales', [DashboardController::class, 'ventasMensuales']);
    Route::get('/dashboard-financiero', [DashboardFinancieroController::class, 'index']);
    Route::get('/compras-terceros-mensuales', [DashboardController::class, 'comprasTercerosMensuales']);

    // DEBUG temporal Bsale (eliminar después)
    Route::get('/bsale/debug/payments/{id}', [\App\Http\Controllers\BsaleController::class, 'debugPayments']);

    // ── Winperfil API Integration ──────────────────────────────────────────────
    Route::prefix('winperfil')->group(function () {
        // Debug (temporal — ver estructura real de respuesta)
        Route::get('/debug-raw',                [WinperfilController::class, 'debugRaw']);

        // Conectividad
        Route::get('/test',                     [WinperfilController::class, 'testConexion']);

        // Lista de materiales (lismonta, en vivo)
        Route::get('/materiales',               [WinperfilController::class, 'materiales']);
        Route::get('/materiales-pendientes',    [WinperfilController::class, 'materialesPendientes']);
        // Pendientes técnicos (semáforo 🔴🟡🟢)
        Route::get('/pendientes',               [WinperfilController::class, 'pendientes']);
        Route::get('/pendientes/{id}/ofertas',  [WinperfilController::class, 'ofertasCandidatas']);
        Route::patch('/estado-tecnico',         [WinperfilController::class, 'estadoTecnico']);
        // Hoja de cortes (bin-packing sobre lismonta; pedbarra a futuro)
        Route::get('/hoja-cortes',              [WinperfilController::class, 'hojaCortes']);

        // Proxy (lectura directa desde Winperfil, sin persistir)
        Route::get('/presupuestos',             [WinperfilController::class, 'getPresupuestos']);
        Route::get('/presupuesto',              [WinperfilController::class, 'getPresupuesto']);
        Route::get('/pedidos',                  [WinperfilController::class, 'getPedidos']);
        Route::get('/clientes',                 [WinperfilController::class, 'getClientes']);

        // Sincronización (persiste en BD)
        Route::post('/sync/clientes',           [WinperfilController::class, 'syncClientes']);
        Route::post('/sync/presupuestos',       [WinperfilController::class, 'syncPresupuestos']);
        Route::post('/importar-uno',            [WinperfilController::class, 'importarUno']);
        Route::post('/sync/pedidos',            [WinperfilController::class, 'syncPedidos']);
        Route::post('/sync/todo',               [WinperfilController::class, 'syncTodo']);
        Route::post('/sync/resync',             [WinperfilController::class, 'resyncSincronizados']);

        // Listado de cotizaciones sincronizadas
        Route::get('/cotizaciones',             [WinperfilController::class, 'cotizacionesSincronizadas']);
    });

    // Banco de Chile — importadores
    Route::post('/banco/importar-portal', [BancochilePortalController::class, 'importar']);
    Route::post('/banco/importar-json',   [BancochilePortalController::class, 'importarJson']);
    Route::get('/banco/estado-cartola',   [BancochilePortalController::class, 'estadoCartola']);

    // Transbank
    Route::prefix('transbank')->group(function () {
        Route::get('/',                [\App\Http\Controllers\TransbankController::class, 'index']);
        Route::post('/subir',          [\App\Http\Controllers\TransbankController::class, 'subir']);
        Route::post('/saldar-comisiones', [\App\Http\Controllers\TransbankController::class, 'saldarComisiones']);
        Route::delete('/{id}',         [\App\Http\Controllers\TransbankController::class, 'destroy']);
        Route::get('/{id}/abonos',     [\App\Http\Controllers\TransbankController::class, 'abonos']);
        Route::get('/depositos',       [\App\Http\Controllers\TransbankController::class, 'depositos']);
        Route::get('/movimientos-disponibles', [\App\Http\Controllers\TransbankController::class, 'movimientosDisponibles']);
        Route::get('/resumen-sii',                  [\App\Http\Controllers\TransbankController::class, 'resumenSii']);
        Route::get('/documentos',                   [\App\Http\Controllers\TransbankController::class, 'documentos']);
        Route::get('/resumen-documentos',           [\App\Http\Controllers\TransbankController::class, 'resumenDocumentos']);
        Route::post('/auto-link',                   [\App\Http\Controllers\TransbankController::class, 'autoLink']);
        Route::post('/auto-link-boletas',           [\App\Http\Controllers\TransbankController::class, 'autoLinkBoletas']);
        Route::get('/facturas-disponibles',         [\App\Http\Controllers\TransbankController::class, 'facturasDisponibles']);
        Route::post('/transaccion/{id}/link',       [\App\Http\Controllers\TransbankController::class, 'linkDocumento']);
        Route::delete('/transaccion/{id}/link',     [\App\Http\Controllers\TransbankController::class, 'unlinkDocumento']);
        Route::delete('/documento/{id}/links',      [\App\Http\Controllers\TransbankController::class, 'unlinkDocumentoLinks']);
        Route::get('/movimiento/{id}/detalle',      [\App\Http\Controllers\TransbankController::class, 'detalleMovimiento']);
        Route::get('/transacciones-sin-doc',               [\App\Http\Controllers\TransbankController::class, 'transaccionesSinDoc']);
        Route::post('/transaccion/{id}/ingreso-manual',    [\App\Http\Controllers\IngresoManualController::class, 'storePorTransaccion']);
        Route::post('/auto-match',     [\App\Http\Controllers\TransbankController::class, 'autoMatch']);
        Route::post('/deposito/match', [\App\Http\Controllers\TransbankController::class, 'matchDeposito']);
        Route::post('/chipax-csv',     [\App\Http\Controllers\TransbankController::class, 'importarChipaxCsv']);
    });






    

});
