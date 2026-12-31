<?php

namespace App\Http\Controllers;

use App\Models\Cotizacion;
use Illuminate\Support\Facades\DB;
use App\Models\Ventana;
use Illuminate\Http\Request;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Log;
use App\Models\EstadoCotizacion;
use Illuminate\Support\Facades\Storage;
use App\Models\Cliente;
use App\Services\BsaleClientService;

class CotizacionController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
{
    $cotizaciones = Cotizacion::with(['cliente', 'contacto', 'vendedor', 'ventanas.tipoVentana', 'estado'])
        ->latest()
        ->get();

    return response()->json($cotizaciones);
}

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */

public function store(Request $request)
{
    if ($sinPrecio = $this->ventanasSinPrecio($request->ventanas)) {
        return $this->respuestaVentanasSinPrecio($sinPrecio);
    }

    try {
        DB::beginTransaction();

        // Buscar o crear cliente localmente desde Bsale
        $cliente = \App\Models\Cliente::find($request->cliente_id);
        
        if (!$cliente) {
            Log::warning("⚠️ Cliente ID {$request->cliente_id} no existe localmente, buscando en Bsale...");
            
            // Intentar obtener el cliente desde Bsale
            try {
                $bsaleService = new BsaleClientService();
                $clienteBsale = $bsaleService->getClient($request->cliente_id);
                
                if ($clienteBsale) {
                    // Crear cliente localmente
                    $cliente = \App\Models\Cliente::create([
                        'id' => $clienteBsale['id'],
                        'razon_social' => $clienteBsale['razon_social'] ?? $clienteBsale['company'] ?? 'Cliente sin nombre',
                        'identification' => $clienteBsale['identification'] ?? '',
                        'email' => $clienteBsale['email'] ?? '',
                        'phone' => $clienteBsale['phone'] ?? '',
                        'address' => $clienteBsale['address'] ?? '',
                        'ciudad' => $clienteBsale['city'] ?? '',
                    ]);
                    
                    Log::info("✅ Cliente sincronizado desde Bsale: {$cliente->id}");
                } else {
                    DB::rollBack();
                    throw new \Exception("Cliente no encontrado en Bsale");
                }
            } catch (\Exception $e) {
                DB::rollBack();
                Log::error("❌ Error al sincronizar cliente desde Bsale", [
                    'cliente_id' => $request->cliente_id,
                    'error' => $e->getMessage()
                ]);
                
                return response()->json([
                    'success' => false,
                    'message' => 'El cliente seleccionado no existe. Por favor, verifica que el cliente esté registrado en el sistema.',
                    'error' => $e->getMessage(),
                    'cliente_id' => $request->cliente_id
                ], 400);
            }
        }

        // Validación adicional: asegurarse que el cliente exista antes de continuar
        if (!$cliente || !$cliente->id) {
            DB::rollBack();
            Log::error("❌ Cliente no pudo ser validado", ['cliente_id' => $request->cliente_id]);
            return response()->json([
                'success' => false,
                'message' => 'Error de validación: el cliente no existe en el sistema.',
                'cliente_id' => $request->cliente_id
            ], 400);
        }

        // precio ya viene como total (precio_unitario × cantidad) desde el frontend
        $totalVentanas = 0;
        if ($request->has('ventanas') && is_array($request->ventanas)) {
            $totalVentanas = collect($request->ventanas)->sum(fn($v) => $v['precio'] ?? 0);
        }
        
        $totalProductos = 0;
        if ($request->has('productos') && is_array($request->productos)) {
            $totalProductos = collect($request->productos)->sum('total');
        }

        // Ítems libres (texto + precio manual): también suman al total (antes quedaba en $0 si solo había ítems libres)
        $totalItemsLibres = 0;
        if ($request->has('items_libres') && is_array($request->items_libres)) {
            $totalItemsLibres = collect($request->items_libres)->sum('total');
        }

        // Crear cotización con cliente validado - USAR $cliente->id que puede ser diferente al request
        $cotizacion = Cotizacion::create([
            'cliente_id' => $cliente->id, // ✅ Usar el ID del cliente sincronizado/encontrado
            'vendedor_id' => $request->vendedor_id,
            'fecha' => $request->fecha,
            'estado_cotizacion_id' => $request->estado_cotizacion_id,
            'observaciones' => $request->observaciones,
            'total' => $totalVentanas + $totalProductos + $totalItemsLibres,
        ]);

        // Guardar ventanas y mantener referencia
        $ventanasGuardadas = [];

        if ($request->has('ventanas') && is_array($request->ventanas)) {
            foreach ($request->ventanas as $index => $ventana) {
            $ventanasGuardadas[] = $cotizacion->ventanas()->create([
                'tipo_ventana_id' => $ventana['tipo_ventana_id'] ?? null,
                'ancho' => $ventana['ancho'] ?? null,
                'alto' => $ventana['alto'] ?? null,
                'cantidad' => $ventana['cantidad'] ?? 1,
                'color_id' => $ventana['color_id'] ?? 3,
                'producto_vidrio_proveedor_id' => $ventana['producto_vidrio_proveedor_id'] ?? null,
                'costo' => $ventana['costo'] ?? 0,
                'precio' => $ventana['precio'] ?? 0,
                'hojas_totales' => $ventana['hojas_totales'] ?? null,
                'hojas_moviles' => $ventana['hojas_moviles'] ?? null,
                'hoja_movil_seleccionada' => $ventana['hoja_movil_seleccionada'] ?? null,
                'hoja1_al_frente' => $ventana['hoja1_al_frente'] ?? null,
                'ancho_izquierda' => $ventana['ancho_izquierda'] ?? null,
                'ancho_centro' => $ventana['ancho_centro'] ?? null,
                'ancho_derecha' => $ventana['ancho_derecha'] ?? null,
                'tipo_ventana_izquierda' => $ventana['tipo_ventana_izquierda'] ?? null,
                'tipo_ventana_centro'    => $ventana['tipo_ventana_centro'] ?? null,
                'tipo_ventana_derecha'   => $ventana['tipo_ventana_derecha'] ?? null,
                // Parámetros extra para recalculo y hoja de cortes
                'config' => array_filter([
                    'tipo_vidrio'     => $ventana['tipo_vidrio'] ?? $ventana['tipoVidrio'] ?? null,
                    'manillon'        => $ventana['manillon'] ?? null,
                    'proveedor_vidrio'=> $ventana['proveedor_vidrio'] ?? $ventana['proveedorVidrio'] ?? null,
                    // Compuesta dinámica (tipo 54)
                    'orientacion_comp' => $ventana['orientacion_comp'] ?? null,
                    'items_comp'       => $ventana['items_comp'] ?? null,
                    // Compuesta AL42 (tipo 57)
                    'filas'            => $ventana['filas'] ?? null,
                    'columnas'         => $ventana['columnas'] ?? null,
                    'altos_filas'      => $ventana['altos_filas'] ?? null,
                    'anchos_columnas'  => $ventana['anchos_columnas'] ?? null,
                    'secciones'        => $ventana['secciones'] ?? null,
                    // Constructor de Marco (tipos 59/60)
                    'perimetro_constructor' => $ventana['perimetro_constructor'] ?? null,
                    'marco_constructor'    => $ventana['marco_constructor'] ?? null,
                    'divisiones_h'     => $ventana['divisiones_h'] ?? null,
                    'divisiones_v'     => $ventana['divisiones_v'] ?? null,
                    'espacios_constructor' => $ventana['espacios_constructor'] ?? null,
                    // Puerta Templada (tipo 61)
                    'tirador_id'       => $ventana['tirador_id'] ?? null,
                ], fn($v) => $v !== null),
            ]);
        }
        } // Cierre del if de ventanas

        // Guardar productos si existen
        if ($request->has('productos') && is_array($request->productos)) {
            foreach ($request->productos as $producto) {
                \App\Models\CotizacionDetalle::create([
                    'cotizacion_id' => $cotizacion->id,
                    'tipo_item' => 'producto',
                    'producto_lista_id' => $producto['producto_lista_id'] ?? null,
                    'lista_precio_id' => $producto['lista_precio_id'] ?? null,
                    'descripcion' => $producto['descripcion'] ?? '',
                    'cantidad' => $producto['cantidad'] ?? 1,
                    'precio_unitario' => $producto['precio_unitario'] ?? 0,
                    'total' => $producto['total'] ?? 0,
                    // Campos adicionales para vidrios
                    'esVidrio' => $producto['esVidrio'] ?? false,
                    'ancho_mm' => $producto['ancho_mm'] ?? null,
                    'alto_mm' => $producto['alto_mm'] ?? null,
                    'm2' => $producto['m2'] ?? null,
                    'pulido' => $producto['pulido'] ?? false
                ]);
            }
        }

        // Guardar items libres (texto + precio manual)
        if ($request->has('items_libres') && is_array($request->items_libres)) {
            foreach ($request->items_libres as $item) {
                \App\Models\CotizacionDetalle::create([
                    'cotizacion_id'  => $cotizacion->id,
                    'tipo_item'      => 'item_libre',
                    'descripcion'    => $item['descripcion'] ?? '',
                    'cantidad'       => $item['cantidad'] ?? 1,
                    'precio_unitario'=> $item['precio_unitario'] ?? 0,
                    'total'          => $item['total'] ?? 0,
                ]);
            }
        }

        // Guardar imágenes con mejor manejo de errores
            if ($request->has('imagenes_ventanas') && is_array($request->imagenes_ventanas)) {
                foreach ($request->imagenes_ventanas as $index => $base64) {
                    try {
                        if (!$base64 || $base64 === null) {
                            continue;
                        }

                        if (!str_starts_with($base64, 'data:image/png;base64,')) {
                            Log::warning("⚠️ Imagen en índice $index no tiene formato correcto, prefijo: " . substr($base64, 0, 30));
                            continue;
                        }

                        $image = str_replace('data:image/png;base64,', '', $base64);
                        $image = str_replace(' ', '+', $image);
                        $imageData = base64_decode($image);

                        if ($imageData === false) {
                            Log::error("❌ Error al decodificar imagen en índice $index");
                            continue;
                        }

                        $imageName = 'cotizacion_' . $cotizacion->id . '_ventana_' . $index . '_' . time() . '.png';
                        $localPath = 'imagenes_ventanas/' . $imageName;
                        Storage::disk('public')->put($localPath, $imageData);
                        $this->respaldarImagenVentanaEnR2($imageName, $imageData);

                        if (isset($ventanasGuardadas[$index])) {
                            $ventanasGuardadas[$index]->update(['imagen' => $imageName]);
                        } else {
                            Log::warning("⚠️ No se encontró ventana para imagen en índice $index");
                        }

                    } catch (\Exception $imageError) {
                        Log::error("❌ Error procesando imagen $index: " . $imageError->getMessage());
                        continue;
                    }
                }
            }

        // Historial de precio: si se ajustó el precio total antes de guardar, queda el original y el registro del ajuste
        $ajusteReq = $request->input('ajuste_precio');
        if (is_array($ajusteReq) && is_array($ajusteReq['originales'] ?? null)) {
            $svc = app(\App\Services\PrecioOriginalService::class);
            $svc->guardarOriginales($cotizacion->fresh(), $ajusteReq['originales'], true);
            $original = (float) (($cotizacion->fresh()->precios_originales['total'] ?? 0));
            $svc->registrar($cotizacion->fresh(), $original, $this->totalDesdeLineas($cotizacion->fresh()), 'ajuste_precio',
                $ajusteReq['base'] ?? null, isset($ajusteReq['valor_ingresado']) ? (float) $ajusteReq['valor_ingresado'] : null);
        }

        DB::commit();
        return response()->json(['message' => 'Cotización guardada correctamente', 'id' => $cotizacion->id], 201);

    } catch (\Exception $e) {
        DB::rollBack();
        Log::error('❌ Error al guardar cotización: ' . $e->getMessage());
        Log::error('Stack trace: ' . $e->getTraceAsString());
        return response()->json(['error' => 'Error al guardar cotización', 'detalle' => $e->getMessage()], 500);
    }
}



    /**
     * Display the specified resource.
     */
    public function show($id)
    {
    $cotizacion = Cotizacion::with([
        'cliente',
        'clienteFacturacion', // ✅ Agregada relación clienteFacturacion
        'vendedor',
        'ventanas.tipoVentana',
        'ventanas',
        'ventanas.color',
        'ventanas.productoVidrioProveedor.producto',
        'ventanas.productoVidrioProveedor.proveedor',
        'estado',
        'detalles.productoLista.tipoProducto',
        'detalles.productoLista.unidad',
        'detalles.listaPrecio',
        'modificaciones',
    ])->findOrFail($id);


    // precio ya es el total (precio_unitario × cantidad), no multiplicar de nuevo
    $cotizacion->ventanas->transform(function ($ventana) {
        $ventana->precio_total = $ventana->precio ?? 0;
        return $ventana;
    });

    // Calcular total de la cotización (ventanas + productos)
    $totalVentanas = $cotizacion->ventanas->sum('precio_total');
    // Σ de TODOS los detalles (productos + ítems libres + líneas Winperfil): antes solo se sumaban los productos y el total
    // del detalle quedaba sin los ítems libres (descuadre de la cotización con total guardado).
    $totalDetalles = $cotizacion->detalles->sum('total');
    $cotizacion->total_general = $totalVentanas + $totalDetalles;
    
    return response()->json($cotizacion);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Cotizacion $cotizacion)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    /**
     * Ventanas que traen costo pero precio 0 (una ventana recalculada a medias, un ajuste de precio sobre una línea ya en 0, etc.).
     * Guardarlas dejaría el total sin esa línea (la ventana saldría gratis). Devuelve «V2 (tipo, ancho×alto)» por cada una.
     */
    private function ventanasSinPrecio($ventanas): array
    {
        if (!is_array($ventanas)) {
            return [];
        }

        $res = [];
        foreach (array_values($ventanas) as $i => $v) {
            if (!is_array($v)) {
                continue;
            }
            $costo  = (float) ($v['costo'] ?? 0);
            $precio = (float) ($v['precio'] ?? 0);
            if ($costo > 0 && $precio <= 0) {
                $res[] = 'V' . ($i + 1) . ' (' . ($v['ancho'] ?? '?') . '×' . ($v['alto'] ?? '?') . ' mm)';
            }
        }

        return $res;
    }

    private function respuestaVentanasSinPrecio(array $ventanas)
    {
        return response()->json([
            'success' => false,
            'message' => 'No se guardó: ' . (count($ventanas) === 1 ? 'la ventana ' : 'las ventanas ') . implode(', ', $ventanas)
                . ' tiene costo pero precio $0, y el total quedaría sin ' . (count($ventanas) === 1 ? 'ella' : 'ellas')
                . '. Edita la ventana para que recalcule el precio y vuelve a guardar.',
        ], 422);
    }

    public function update(Request $request, $id)
    {
        $cotizacion = Cotizacion::with(['ventanas', 'detalles'])->findOrFail($id);

        // Las cotizaciones de Winperfil (sincronizadas por API o importadas desde PDF) tienen su total y sus líneas
        // `winperfil` administrados por Winperfil / "Ajustar precio" / "Actualizar desde PDF". Este guardado del cotizador
        // común recalcula el total SIN esas líneas, así que lo dejaría descuadrado: se bloquea en el servidor.
        if ($this->esCotizacionWinperfil($cotizacion)) {
            return response()->json([
                'message' => 'Esta cotización viene de Winperfil y no se puede guardar desde el cotizador (su total quedaría sin sus líneas de Winperfil). '
                           . 'Para cambiar el precio usa «Ajustar precio»; para cambiar el contenido, sincroniza o actualiza desde Winperfil.',
            ], 422);
        }

        // Sin la lista de ventanas el guardado borraría todas las ventanas o fallaría a mitad de camino.
        if (!$request->has('ventanas') || !is_array($request->ventanas)) {
            return response()->json(['message' => 'Falta la lista de ventanas (puede ir vacía).'], 422);
        }

        if ($sinPrecio = $this->ventanasSinPrecio($request->ventanas)) {
            return $this->respuestaVentanasSinPrecio($sinPrecio);
        }

        $netoAntes = (float) $cotizacion->total;

        DB::transaction(function () use ($request, $cotizacion, $netoAntes) {
            $cotizacion->update([
                'cliente_id' => $request->cliente_id,
                'fecha' => $request->fecha,
                // El estado NO se toca al editar: el cotizador no lo carga y mandaba siempre "1"
                // (Evaluación), lo que devolvía a Evaluación cotizaciones aprobadas / en producción.
                // Los cambios de estado van por cambiarEstado().
                'observaciones' => $request->observaciones,
            ]);

            // ========== MANEJAR VENTANAS ==========
            $idsRecibidos = collect($request->ventanas)->pluck('id')->filter()->all();

            // Eliminar ventanas que ya no existen en el request
            $cotizacion->ventanas()
                ->whereNotIn('id', $idsRecibidos)
                ->delete();

            // Collect ventana models in request order so image indices match exactly
            $ventanasEnOrden = [];

            foreach ($request->ventanas as $ventanaData) {
                if (isset($ventanaData['id'])) {
                    // Actualizar ventana existente
                    $ventana = $cotizacion->ventanas()->where('id', $ventanaData['id'])->first();
                    if ($ventana) {
                        $ventana->update([
                            'tipo_ventana_id' => $ventanaData['tipo_ventana_id'],
                            'ancho' => $ventanaData['ancho'],
                            'alto' => $ventanaData['alto'],
                            'color_id' => $ventanaData['color_id'] ?? 3,
                            'producto_vidrio_proveedor_id' => $ventanaData['producto_vidrio_proveedor_id'],
                            'costo' => $ventanaData['costo'],
                            'precio' => $ventanaData['precio'],
                            'costo_unitario' => $ventanaData['costo_unitario'] ?? null,
                            'precio_unitario' => $ventanaData['precio_unitario'] ?? null,
                            'hojas_totales' => $ventanaData['hojas_totales'] ?? null,
                            'hojas_moviles' => $ventanaData['hojas_moviles'] ?? null,
                            'hoja_movil_seleccionada' => $ventanaData['hoja_movil_seleccionada'] ?? null,
                            'hoja1_al_frente' => $ventanaData['hoja1_al_frente'] ?? null,
                            'cantidad' => $ventanaData['cantidad'] ?? 1,
                            // Bay Window
                            'ancho_izquierda' => $ventanaData['ancho_izquierda'] ?? null,
                            'ancho_centro'    => $ventanaData['ancho_centro'] ?? null,
                            'ancho_derecha'   => $ventanaData['ancho_derecha'] ?? null,
                            'tipo_ventana_izquierda' => $ventanaData['tipo_ventana_izquierda'] ?? null,
                            'tipo_ventana_centro'    => $ventanaData['tipo_ventana_centro'] ?? null,
                            'tipo_ventana_derecha'   => $ventanaData['tipo_ventana_derecha'] ?? null,
                            'config' => array_filter([
                                'tipo_vidrio'      => $ventanaData['tipo_vidrio'] ?? $ventanaData['tipoVidrio'] ?? null,
                                'manillon'         => $ventanaData['manillon'] ?? null,
                                'proveedor_vidrio' => $ventanaData['proveedor_vidrio'] ?? $ventanaData['proveedorVidrio'] ?? null,
                                // Compuesta dinámica (tipo 54)
                                'orientacion_comp' => $ventanaData['orientacion_comp'] ?? null,
                                'items_comp'       => $ventanaData['items_comp'] ?? null,
                                // Compuesta AL42 (tipo 57)
                                'filas'            => $ventanaData['filas'] ?? null,
                                'columnas'         => $ventanaData['columnas'] ?? null,
                                'altos_filas'      => $ventanaData['altos_filas'] ?? null,
                                'anchos_columnas'  => $ventanaData['anchos_columnas'] ?? null,
                                'secciones'        => $ventanaData['secciones'] ?? null,
                                // Constructor de Marco (tipos 59/60)
                                'perimetro_constructor' => $ventanaData['perimetro_constructor'] ?? null,
                                'marco_constructor'    => $ventanaData['marco_constructor'] ?? null,
                                'divisiones_h'     => $ventanaData['divisiones_h'] ?? null,
                                'divisiones_v'     => $ventanaData['divisiones_v'] ?? null,
                                'espacios_constructor' => $ventanaData['espacios_constructor'] ?? null,
                                // Puerta Templada (tipo 61)
                                'tirador_id'       => $ventanaData['tirador_id'] ?? null,
                            ], fn($v) => $v !== null) ?: null,
                        ]);
                        $ventanasEnOrden[] = $ventana;
                    }
                } else {
                    // Crear nueva ventana
                    $ventana = $cotizacion->ventanas()->create([
                        'tipo_ventana_id' => $ventanaData['tipo_ventana_id'],
                        'ancho' => $ventanaData['ancho'],
                        'alto' => $ventanaData['alto'],
                        'color_id' => $ventanaData['color_id'] ?? 3,
                        'producto_vidrio_proveedor_id' => $ventanaData['producto_vidrio_proveedor_id'],
                        'costo' => $ventanaData['costo'] ?? 0,
                        'precio' => $ventanaData['precio'] ?? 0,
                        'hojas_totales' => $ventanaData['hojas_totales'] ?? null,
                        'hojas_moviles' => $ventanaData['hojas_moviles'] ?? null,
                        'hoja_movil_seleccionada' => $ventanaData['hoja_movil_seleccionada'] ?? null,
                        'hoja1_al_frente' => $ventanaData['hoja1_al_frente'] ?? null,
                        'cantidad' => $ventanaData['cantidad'] ?? 1,
                        // Bay Window
                        'ancho_izquierda' => $ventanaData['ancho_izquierda'] ?? null,
                        'ancho_centro'    => $ventanaData['ancho_centro'] ?? null,
                        'ancho_derecha'   => $ventanaData['ancho_derecha'] ?? null,
                        'tipo_ventana_izquierda' => $ventanaData['tipo_ventana_izquierda'] ?? null,
                        'tipo_ventana_centro'    => $ventanaData['tipo_ventana_centro'] ?? null,
                        'tipo_ventana_derecha'   => $ventanaData['tipo_ventana_derecha'] ?? null,
                        'config' => array_filter([
                            'tipo_vidrio'      => $ventanaData['tipo_vidrio'] ?? $ventanaData['tipoVidrio'] ?? null,
                            'manillon'         => $ventanaData['manillon'] ?? null,
                            'proveedor_vidrio' => $ventanaData['proveedor_vidrio'] ?? $ventanaData['proveedorVidrio'] ?? null,
                            // Compuesta dinámica (tipo 54)
                            'orientacion_comp' => $ventanaData['orientacion_comp'] ?? null,
                            'items_comp'       => $ventanaData['items_comp'] ?? null,
                            // Compuesta AL42 (tipo 57)
                            'filas'            => $ventanaData['filas'] ?? null,
                            'columnas'         => $ventanaData['columnas'] ?? null,
                            'altos_filas'      => $ventanaData['altos_filas'] ?? null,
                            'anchos_columnas'  => $ventanaData['anchos_columnas'] ?? null,
                            'secciones'        => $ventanaData['secciones'] ?? null,
                            // Constructor de Marco (tipos 59/60)
                            'perimetro_constructor' => $ventanaData['perimetro_constructor'] ?? null,
                            'marco_constructor'    => $ventanaData['marco_constructor'] ?? null,
                            'divisiones_h'     => $ventanaData['divisiones_h'] ?? null,
                            'divisiones_v'     => $ventanaData['divisiones_v'] ?? null,
                            'espacios_constructor' => $ventanaData['espacios_constructor'] ?? null,
                            // Puerta Templada (tipo 61)
                            'tirador_id'       => $ventanaData['tirador_id'] ?? null,
                        ], fn($v) => $v !== null) ?: null,
                    ]);
                    $ventanasEnOrden[] = $ventana;
                }
            }

            // ========== MANEJAR PRODUCTOS ==========
            if ($request->has('productos')) {
                $idsProductosRecibidos = collect($request->productos)->pluck('id')->filter()->all();

                // Eliminar productos que ya no existen en el request
                $cotizacion->detalles()
                    ->where('tipo_item', 'producto')
                    ->whereNotIn('id', $idsProductosRecibidos)
                    ->delete();

                foreach ($request->productos as $productoData) {
                    if (isset($productoData['id'])) {
                        // Actualizar producto existente
                        $detalle = $cotizacion->detalles()
                            ->where('id', $productoData['id'])
                            ->where('tipo_item', 'producto')
                            ->first();
                        
                        if ($detalle) {
                            // Un producto EXISTENTE conserva sus campos de vidrio (esVidrio, medidas, m², pulido): el cotizador no los
                            // carga al editar y los reenvía como false/null, así que sobrescribirlos los borraría.
                            $detalle->update([
                                'producto_lista_id' => $productoData['producto_lista_id'],
                                'lista_precio_id' => $productoData['lista_precio_id'],
                                'descripcion' => $productoData['descripcion'],
                                'cantidad' => $productoData['cantidad'],
                                'precio_unitario' => $productoData['precio_unitario'],
                                'total' => $productoData['total'],
                            ]);
                        }
                    } else {
                        // Crear nuevo producto (con los campos de vidrio, igual que store(): antes se perdían)
                        $cotizacion->detalles()->create(array_merge([
                            'tipo_item' => 'producto',
                            'producto_lista_id' => $productoData['producto_lista_id'],
                            'lista_precio_id' => $productoData['lista_precio_id'],
                            'descripcion' => $productoData['descripcion'],
                            'cantidad' => $productoData['cantidad'],
                            'precio_unitario' => $productoData['precio_unitario'],
                            'total' => $productoData['total'],
                        ], $this->camposVidrioProducto($productoData)));
                    }
                }
            }

            // ========== MANEJAR ITEMS LIBRES (EDICIÓN) ==========
            if ($request->has('items_libres')) {
                $idsRecibidos = collect($request->items_libres)->pluck('id')->filter()->all();

                $cotizacion->detalles()
                    ->where('tipo_item', 'item_libre')
                    ->whereNotIn('id', $idsRecibidos)
                    ->delete();

                foreach ($request->items_libres as $itemData) {
                    if (isset($itemData['id'])) {
                        $detalle = $cotizacion->detalles()
                            ->where('id', $itemData['id'])
                            ->where('tipo_item', 'item_libre')
                            ->first();
                        if ($detalle) {
                            $detalle->update([
                                'descripcion'     => $itemData['descripcion'],
                                'cantidad'        => $itemData['cantidad'],
                                'precio_unitario' => $itemData['precio_unitario'],
                                'total'           => $itemData['total'],
                            ]);
                        }
                    } else {
                        $cotizacion->detalles()->create([
                            'tipo_item'       => 'item_libre',
                            'descripcion'     => $itemData['descripcion'],
                            'cantidad'        => $itemData['cantidad'],
                            'precio_unitario' => $itemData['precio_unitario'],
                            'total'           => $itemData['total'],
                        ]);
                    }
                }
            }

            // ========== MANEJAR IMÁGENES DE VENTANAS (EDICIÓN) ==========
            if ($request->has('imagenes_ventanas') && is_array($request->imagenes_ventanas)) {
                foreach ($request->imagenes_ventanas as $index => $base64) {
                    try {
                        if (!$base64 || $base64 === null) {
                            continue;
                        }

                        if (!str_starts_with($base64, 'data:image/png;base64,')) {
                            Log::warning("⚠️ Imagen en índice $index no tiene formato correcto");
                            continue;
                        }

                        $image = str_replace('data:image/png;base64,', '', $base64);
                        $image = str_replace(' ', '+', $image);
                        $imageData = base64_decode($image);

                        if ($imageData === false) {
                            Log::error("❌ Error decodificando base64 para imagen $index");
                            continue;
                        }

                        $imageName = 'cotizacion_' . $cotizacion->id . '_ventana_' . $index . '_' . time() . '.png';
                        $localPath = 'imagenes_ventanas/' . $imageName;

                        Storage::disk('public')->put($localPath, $imageData);
                        $this->respaldarImagenVentanaEnR2($imageName, $imageData);

                        if (isset($ventanasEnOrden[$index])) {
                            $ventanasEnOrden[$index]->update(['imagen' => $imageName]);
                        } else {
                            Log::warning("⚠️ No se encontró ventana para imagen en índice $index");
                        }

                    } catch (\Exception $e) {
                        Log::error("❌ Error procesando imagen $index: " . $e->getMessage());
                    }
                }
            }

            // El total se calcula SIEMPRE a partir de lo que queda guardado (ventanas.precio = total de línea + todos los
            // detalles), no de lo que venga en la petición: antes, si la petición no traía productos o ítems libres (o una
            // ventana no existía), el total los dejaba fuera aunque siguieran guardados (caso real: cotización 93 en producción).
            $cotizacion->update(['total' => $this->totalDesdeLineas($cotizacion)]);

            // Historial del precio: quién cambió el total, cuándo y de cuánto a cuánto. Si fue un «Ajuste de precio», además
            // se guarda el precio original de las líneas (una sola vez) para poder restablecerlo.
            $svc = app(\App\Services\PrecioOriginalService::class);
            $ajusteReq = $request->input('ajuste_precio');
            $esAjuste = is_array($ajusteReq) && is_array($ajusteReq['originales'] ?? null);
            if ($esAjuste) {
                $svc->guardarOriginales($cotizacion->fresh(), $ajusteReq['originales'], false);
            }
            $svc->registrar(
                $cotizacion->fresh(), $netoAntes, (float) $cotizacion->fresh()->total,
                $esAjuste ? 'ajuste_precio' : 'edicion_total',
                $esAjuste ? ($ajusteReq['base'] ?? null) : null,
                $esAjuste && isset($ajusteReq['valor_ingresado']) ? (float) $ajusteReq['valor_ingresado'] : null
            );
        });

        return response()->json(['message' => 'Cotización actualizada correctamente']);
    }

    /**
     * «Restablecer a precio original»: devuelve las líneas al precio que tenían antes del primer ajuste de precio.
     * No aplica a cotizaciones de Winperfil (ahí se usa «Desbloquear precio») ni a las ya facturadas.
     */
    public function restablecerPrecio($id)
    {
        $cotizacion = Cotizacion::with('estado')->findOrFail($id);

        if ($this->esCotizacionWinperfil($cotizacion)) {
            return response()->json(['message' => 'Esta cotización viene de Winperfil: usa «Desbloquear precio» para volver al valor de Winperfil.'], 422);
        }
        if (empty($cotizacion->precios_originales)) {
            return response()->json(['message' => 'Esta cotización no tiene un precio original guardado (no se le ha hecho un ajuste de precio).'], 422);
        }
        if (($cotizacion->estado?->nombre === 'Facturada') || !empty($cotizacion->id_documento_bsale)) {
            return response()->json(['message' => 'La cotización ya está facturada: no se puede restablecer su precio.'], 422);
        }

        $netoAntes = (float) $cotizacion->total;
        DB::transaction(function () use ($cotizacion, $netoAntes) {
            $svc = app(\App\Services\PrecioOriginalService::class);
            [$antes, $despues] = $svc->restablecer($cotizacion, $netoAntes, fn ($c) => $this->totalDesdeLineas($c));
            $svc->registrar($cotizacion, $antes, $despues, 'restablecer_precio', null, null, 'Restablecido al precio original');
        });

        return response()->json([
            'message' => 'Precio restablecido al original.',
            'total'   => (float) $cotizacion->fresh()->total,
        ]);
    }

    /** ¿Es una cotización de Winperfil? (número sincronizado, PDF de Winperfil adjunto o líneas `winperfil`). */
    private function esCotizacionWinperfil(Cotizacion $c): bool
    {
        return !empty($c->winperfil_numero)
            || !empty($c->adjunto_winperfil)
            || $c->detalles()->where('tipo_item', 'winperfil')->exists();
    }

    /** Total NETO de una cotización a partir de lo guardado: Σ ventanas.precio (total de línea) + Σ detalles.total. */
    private function totalDesdeLineas(Cotizacion $c): float
    {
        return (float) $c->ventanas()->sum('precio') + (float) $c->detalles()->sum('total');
    }

    /** Campos de vidrio (esVidrio, medidas, m², pulido) de un producto NUEVO, igual que store(). */
    private function camposVidrioProducto(array $p): array
    {
        return [
            'esVidrio' => $p['esVidrio'] ?? false,
            'ancho_mm' => $p['ancho_mm'] ?? null,
            'alto_mm'  => $p['alto_mm'] ?? null,
            'm2'       => $p['m2'] ?? null,
            'pulido'   => $p['pulido'] ?? false,
        ];
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Cotizacion $cotizacion)
    {
        $cotizacion->load('estado');

        if ($cotizacion->estado->nombre !== 'Evaluación') {
            return response()->json([
                'message' => 'Solo se pueden eliminar cotizaciones en estado Evaluación.'
            ], 403);
        }

        DB::transaction(function () use ($cotizacion) {
            $cotizacion->ventanas()->delete();
            $cotizacion->detalles()->delete();
            $cotizacion->delete();
        });

        return response()->json(['message' => 'Cotización eliminada correctamente']);
    }

    public function generarPDF($id, Request $request)
    {
        return $this->construirPdfCotizacion($id, $request)->download('cotizacion_' . $id . '.pdf');
    }

    /** Arma el PDF de la cotización (lo usan la descarga y el envío por correo). */
    private function construirPdfCotizacion($id, Request $request)
    {
        // Imágenes PNG convertidas en el navegador (canvg SVG→PNG), indexadas por detalle ID.
        // Vienen solo cuando el frontend hace POST /api/cotizaciones/{id}/pdf.
        // Cuando la petición es GET (sin parámetros), $graficos estará vacío.
        // PNGs enviados por el browser (fallback si no hay en BD)
        $graficosRequest = $request->input('graficos', []);

        $cotizacion = Cotizacion::with([
            'cliente',
            'vendedor',
            'estado',
            'ventanas.tipoVentana',
            'ventanas.color',
            'ventanas.productoVidrioProveedor.producto',
            'ventanas.productoVidrioProveedor.proveedor',
            'detalles.producto',
            'detalles.productoLista',
            'detalles.listaPrecio.producto',
            'detalles.listaPrecio.productoColorProveedor.color',
            'detalles.listaPrecio.productoColorProveedor.proveedor'
        ])->findOrFail($id);

        // Pre-fetch ventana images as base64 so DomPDF doesn't make
        // external HTTP requests during rendering (fails on Railway).
        // Locally images are in storage/app/public/imagenes_ventanas/,
        // in production they are fetched from the external FTP URL.
        $imagenesBase64 = [];
        $imageBaseUrl = rtrim(env('IMAGENES_BASE_URL', 'https://vialum.cl/laravelupload/imagenes_cotizaciones'), '/');
        foreach ($cotizacion->ventanas as $ventana) {
            if ($ventana->imagen) {
                try {
                    $data = $this->leerImagenVentana($ventana->imagen, $imageBaseUrl);
                    if ($data !== false) {
                        $imagenesBase64[$ventana->id] = 'data:image/png;base64,' . base64_encode($data);
                    }
                } catch (\Exception $e) {
                    Log::warning('PDF: no se pudo cargar imagen para ventana ' . $ventana->id . ': ' . $e->getMessage());
                }
            }
        }

        // Logo: se prefiere el archivo local del repo (rápido, offline). Si no existe,
        // el blade cae al logo tipográfico. (El logo transparente va en public/assets/logo-vialum.png)
        $logoBase64 = null;
        try {
            $logoPath = public_path('img/logo-vialum.png');
            if (is_file($logoPath)) {
                $logoBase64 = 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath));
            }
        } catch (\Exception $e) {
            Log::warning('PDF: no se pudo cargar logo: ' . $e->getMessage());
        }

        // ── Detalle Constructor AL (tipos 59/60) ──────────────────────────────
        $detallesConstructor = [];
        $constructorVentanas = $cotizacion->ventanas->filter(fn($v) => in_array($v->tipo_ventana_id, [59, 60]));

        if ($constructorVentanas->isNotEmpty()) {
            // Phase 1: single-pass collection per ventana
            $allPerfilPcpIds   = [];
            $allPtPcpIds       = [];
            $allTiradorProdIds = [];
            $rawData = []; // ventana_id => ['perfilIds'=>[], 'junquilloIds'=>[], 'ptNodes'=>[]]

            foreach ($constructorVentanas as $v) {
                $cfg      = $v->config ?? [];
                $perimetro = $cfg['perimetro_constructor'] ?? null;
                $marco     = $cfg['marco_constructor'] ?? null;

                $perfilIds = [];
                foreach (['top', 'right', 'bottom', 'left'] as $side) {
                    if (!empty($perimetro[$side]['pcp_id'])) {
                        $id = (int)$perimetro[$side]['pcp_id'];
                        $perfilIds[] = $id;
                        $allPerfilPcpIds[] = $id;
                    }
                }

                $ptNodes = [];
                $junquilloIds = [];
                $collect = null;
                $collect = function (?array $node) use (&$collect, &$perfilIds, &$junquilloIds, &$ptNodes, &$allPerfilPcpIds, &$allPtPcpIds, &$allTiradorProdIds) {
                    if (!$node) return;
                    if (($node['tipo'] ?? 'leaf') === 'leaf') {
                        if (($node['contenido'] ?? '') === 'ventana' && !empty($node['tipo_ventana_id']) && (int)$node['tipo_ventana_id'] === 61) {
                            $ptNodes[] = $node;
                            if (!empty($node['producto_vidrio_proveedor_id'])) $allPtPcpIds[] = (int)$node['producto_vidrio_proveedor_id'];
                            if (!empty($node['tirador_id'])) $allTiradorProdIds[] = (int)$node['tirador_id'];
                        }
                        // Collect junquillo from vidrio leaves
                        if (!empty($node['junquillo_pcp_id'])) {
                            $id = (int)$node['junquillo_pcp_id'];
                            $junquilloIds[] = $id;
                            $allPerfilPcpIds[] = $id; // same batch load as profiles
                        }
                        return;
                    }
                    foreach ($node['positions'] ?? [] as $pos) {
                        if (!empty($pos['pcp_id'])) {
                            $id = (int)$pos['pcp_id'];
                            $perfilIds[] = $id;
                            $allPerfilPcpIds[] = $id;
                        }
                    }
                    foreach ($node['children'] ?? [] as $child) {
                        $collect($child);
                    }
                };
                $collect($marco);

                $rawData[$v->id] = ['perfilIds' => $perfilIds, 'junquilloIds' => $junquilloIds, 'ptNodes' => $ptNodes];
            }

            // Phase 2: batch load
            $pcpMap = [];
            $uniquePerfilIds = array_values(array_unique(array_filter($allPerfilPcpIds)));
            if ($uniquePerfilIds) {
                \App\Models\ProductoColorProveedor::with(['producto', 'color'])
                    ->whereIn('id', $uniquePerfilIds)->get()
                    ->each(function ($pcp) use (&$pcpMap) {
                        $parts = array_filter([$pcp->producto->nombre ?? null, $pcp->color->nombre ?? null]);
                        $pcpMap[$pcp->id] = implode(' · ', $parts);
                    });
            }

            $ptPcpMap = [];
            $uniquePtPcpIds = array_values(array_unique(array_filter($allPtPcpIds)));
            if ($uniquePtPcpIds) {
                \App\Models\ProductoColorProveedor::with('producto')
                    ->whereIn('id', $uniquePtPcpIds)->get()
                    ->each(function ($p) use (&$ptPcpMap) {
                        $ptPcpMap[$p->id] = $p->producto->nombre ?? '?';
                    });
            }

            $tiradorMap = [];
            $uniqueTiradorIds = array_values(array_unique(array_filter($allTiradorProdIds)));
            if ($uniqueTiradorIds) {
                \App\Models\Producto::whereIn('id', $uniqueTiradorIds)->get()
                    ->each(function ($p) use (&$tiradorMap) {
                        $tiradorMap[$p->id] = $p->nombre ?? '?';
                    });
            }

            // Phase 3: build per-ventana detalle strings
            foreach ($constructorVentanas as $v) {
                $d = $rawData[$v->id] ?? ['perfilIds' => [], 'ptNodes' => []];

                $perfiles = array_values(array_unique(array_filter(
                    array_map(fn($id) => $pcpMap[$id] ?? null, array_unique($d['perfilIds']))
                )));

                $vidriosTemplados = [];
                $tiradores = [];
                foreach ($d['ptNodes'] as $pt) {
                    $pvpId = !empty($pt['producto_vidrio_proveedor_id']) ? (int)$pt['producto_vidrio_proveedor_id'] : null;
                    $tirId = !empty($pt['tirador_id']) ? (int)$pt['tirador_id'] : null;
                    if ($pvpId && isset($ptPcpMap[$pvpId])) $vidriosTemplados[] = $ptPcpMap[$pvpId];
                    if ($tirId && isset($tiradorMap[$tirId])) $tiradores[] = $tiradorMap[$tirId];
                }

                $junquillos = array_values(array_unique(array_filter(
                    array_map(fn($id) => $pcpMap[$id] ?? null, array_unique($d['junquilloIds']))
                )));

                $detallesConstructor[$v->id] = [
                    'perfiles'          => $perfiles,
                    'vidrios_templados' => array_values(array_unique($vidriosTemplados)),
                    'tiradores'         => array_values(array_unique($tiradores)),
                    'junquillos'        => $junquillos,
                ];
            }
        }

        // Construir mapa de PNGs: primero los guardados en BD, luego los del request (fallback)
        $graficos = [];
        foreach ($cotizacion->detalles as $det) {
            if ($det->tipo_item === 'winperfil' && $det->winperfil_grafico_png) {
                $graficos[$det->id] = $det->winperfil_grafico_png;
            }
        }
        // Merge con los enviados por el browser (tienen prioridad si la BD no tiene)
        foreach ($graficosRequest as $detalleId => $png) {
            if (!isset($graficos[$detalleId]) && $png) {
                $graficos[$detalleId] = $png;
            }
        }

        $pdf = Pdf::loadView('cotizaciones.pdf', compact('cotizacion', 'imagenesBase64', 'logoBase64', 'detallesConstructor', 'graficos'))
            ->setOptions(['isPhpEnabled' => true]);

        return $pdf;
    }

    /**
     * Guarda los PNGs pre-renderizados por canvg (browser) en la BD.
     * Llamado automáticamente al abrir cotizacion-ver.vue si hay SVGs sin PNG guardado.
     * { graficos: { detalle_id: "data:image/jpeg;base64,..." } }
     */
    public function guardarGraficosPng($id, Request $request)
    {
        $graficos = $request->input('graficos', []);
        if (empty($graficos)) {
            return response()->json(['guardados' => 0]);
        }

        $guardados = 0;
        foreach ($graficos as $detalleId => $png) {
            if (!$png || !str_starts_with($png, 'data:image/')) continue;

            $actualizado = \App\Models\CotizacionDetalle::where('id', $detalleId)
                ->where('cotizacion_id', $id)  // seguridad: solo detalles de esta cotización
                ->whereNull('winperfil_grafico_png')  // no sobreescribir si ya existe
                ->update(['winperfil_grafico_png' => $png]);

            if ($actualizado) $guardados++;
        }

        return response()->json(['guardados' => $guardados]);
    }

    public function generarOrdenTrabajo($id)
    {
        $cotizacion = Cotizacion::with([
            'cliente',
            'vendedor',
            'estado',
            'ventanas.tipoVentana',
            'ventanas.color',
            'ventanas.productoVidrioProveedor.producto',
            'ventanas.productoVidrioProveedor.proveedor',
            'detalles.producto',
            'detalles.productoLista',
            'detalles.listaPrecio.producto',
            'detalles.listaPrecio.productoColorProveedor.color',
            'detalles.listaPrecio.productoColorProveedor.proveedor'
        ])->findOrFail($id);

        $imagenesBase64 = [];
        $imageBaseUrl = rtrim(env('IMAGENES_BASE_URL', 'https://vialum.cl/laravelupload/imagenes_cotizaciones'), '/');
        foreach ($cotizacion->ventanas as $ventana) {
            if ($ventana->imagen) {
                try {
                    $data = $this->leerImagenVentana($ventana->imagen, $imageBaseUrl);
                    if ($data !== false) {
                        $imagenesBase64[$ventana->id] = 'data:image/png;base64,' . base64_encode($data);
                    }
                } catch (\Exception $e) {
                    Log::warning('OT: no se pudo cargar imagen para ventana ' . $ventana->id . ': ' . $e->getMessage());
                }
            }
        }

        $pdf = Pdf::loadView('cotizaciones.orden-trabajo', compact('cotizacion', 'imagenesBase64'));

        return $pdf->download('OT_' . $cotizacion->id . '.pdf');
    }

    public function cambiarEstado(Request $request, $id)
    {
        $cotizacion = Cotizacion::with('estado')->findOrFail($id);
        $estadoActual = $cotizacion->estado->nombre;

        $transicionesPermitidas = [
            'Evaluación'    => ['Aprobada', 'Rechazada', 'Enviada'],
            'Enviada'       => ['Aprobada', 'Rechazada', 'Evaluación'],
            'Aprobada'      => ['En Producción', 'Rechazada'],
            'En Producción' => ['Entregada'],
            'Entregada'     => ['Facturada'],
        ];

        $nuevoNombre = $request->input('estado');
        $permitidos  = $transicionesPermitidas[$estadoActual] ?? [];

        if (!in_array($nuevoNombre, $permitidos)) {
            return response()->json([
                'message' => "No se puede cambiar de '{$estadoActual}' a '{$nuevoNombre}'."
            ], 422);
        }

        $nuevoEstado = EstadoCotizacion::where('nombre', $nuevoNombre)->firstOrFail();
        $cotizacion->update(['estado_cotizacion_id' => $nuevoEstado->id]);

        Log::info("✅ Cotización #{$id} cambiada de '{$estadoActual}' a '{$nuevoNombre}' por usuario " . auth()->id());

        return response()->json([
            'message' => "Estado actualizado a '{$nuevoNombre}'.",
            'estado'  => ['id' => $nuevoEstado->id, 'nombre' => $nuevoEstado->nombre],
        ]);
    }

    /**
     * Ajusta el precio total de una cotización Winperfil y lo distribuye
     * proporcionalmente entre sus ventanas. Marca el candado para que la
     * sincronización automática no lo revierta.
     *
     * Body: { total: number, tipo: 'neto'|'bruto' }
     */
    public function ajustarPrecioWinperfil(Request $request, $id)
    {
        $data = $request->validate([
            'total' => 'required|numeric|min:0',
            'tipo'  => 'required|in:neto,bruto',
        ]);

        $cotizacion = Cotizacion::with('detalles')->findOrFail($id);
        $lineas = $cotizacion->detalles->where('tipo_item', 'winperfil')->values();

        if ($lineas->isEmpty()) {
            return response()->json(['message' => 'La cotización no tiene ventanas Winperfil para ajustar.'], 422);
        }
        if ((float) $lineas->sum('total') <= 0) {
            return response()->json(['message' => 'Las ventanas no tienen precio base para distribuir el ajuste.'], 422);
        }

        // Convención unificada: cotizaciones.total se guarda en NETO. Si el usuario
        // ingresa un bruto, le quitamos el IVA (19%) para obtener el neto a distribuir.
        $nuevoNeto = $data['tipo'] === 'bruto' ? ($data['total'] / $cotizacion->factorIva()) : (float) $data['total'];

        $netoAntes = (float) $cotizacion->total;

        \DB::beginTransaction();
        try {
            $this->prorratearWinperfilNeto($cotizacion, $nuevoNeto);
            // Historial: solo si el total realmente cambió
            if (abs(round($nuevoNeto) - $netoAntes) >= 1) {
                $cotizacion->modificaciones()->create([
                    'tipo'            => 'ajuste_precio',
                    'oferta_anterior' => $cotizacion->winperfil_numero,
                    'oferta_nueva'    => $cotizacion->winperfil_numero,
                    'total_anterior'  => $netoAntes,
                    'total_nuevo'     => round($nuevoNeto),
                    'motivo'          => trim((string) $request->input('motivo', '')) ?: null,
                    'usuario_id'      => auth()->id(),
                ]);
            }
            \DB::commit();
        } catch (\Throwable $e) {
            \DB::rollBack();
            return response()->json(['message' => 'Error al ajustar el precio: ' . $e->getMessage()], 500);
        }

        $cotizacion->load('detalles');

        return response()->json([
            'message'    => 'Precio ajustado y bloqueado ante futuras sincronizaciones.',
            'neto'       => round($nuevoNeto),
            'total'      => $cotizacion->total,
            'cotizacion' => $cotizacion,
        ]);
    }

    /**
     * Distribuye un NETO objetivo proporcionalmente entre las ventanas Winperfil de la
     * cotización (la última línea absorbe el redondeo para cuadrar la suma), actualiza
     * cotizaciones.total y bloquea el precio ante futuras sincronizaciones.
     */
    private function prorratearWinperfilNeto(Cotizacion $cotizacion, float $nuevoNeto): void
    {
        $lineas = $cotizacion->detalles->where('tipo_item', 'winperfil')->values();
        $netoActual = (float) $lineas->sum('total');
        if ($lineas->isEmpty() || $netoActual <= 0) return;

        $factor    = $nuevoNeto / $netoActual;
        $acumulado = 0;
        $ultimoIdx = $lineas->count() - 1;

        foreach ($lineas as $idx => $linea) {
            if ($idx === $ultimoIdx) {
                $nuevoTotalLinea = round($nuevoNeto) - $acumulado;
            } else {
                $nuevoTotalLinea = round((float) $linea->total * $factor);
                $acumulado += $nuevoTotalLinea;
            }
            $cantidad = max((float) $linea->cantidad, 1);
            $linea->update([
                'total'           => $nuevoTotalLinea,
                'precio_unitario' => round($nuevoTotalLinea / $cantidad),
            ]);
        }

        $cotizacion->update([
            'total'                 => round($nuevoNeto), // NETO
            'winperfil_precio_lock' => true,
        ]);
    }

    /**
     * Confirma la importación de una cotización Winperfil desde el modal: setea
     * estado, material (color) y EETT (Operaciones), y prorratea el total (neto/bruto)
     * a todas las ventanas si se ajustó el monto.
     */
    public function confirmarImportWinperfil(Request $request, $id)
    {
        $data = $request->validate([
            'estado_cotizacion_id' => 'nullable|integer|exists:estados_cotizacion,id',
            'material'             => 'nullable|string|max:40',
            'eett'                 => 'nullable|string|max:120',
            'total'                => 'nullable|numeric|min:0',
            'tipo'                 => 'nullable|in:neto,bruto',
            // Venta pactada sin IVA (el bruto = neto)
            'sin_iva'              => 'nullable|boolean',
            // Venta parcial: ventanas del presupuesto que NO se vendieron (se quitan de la cotización)
            'ventanas_excluidas'   => 'nullable|array',
            'ventanas_excluidas.*' => 'integer',
        ]);

        $cotizacion = Cotizacion::with('detalles')->findOrFail($id);

        $upd = [];
        if (!empty($data['estado_cotizacion_id'])) $upd['estado_cotizacion_id'] = $data['estado_cotizacion_id'];

        // Al aprobar, el proyecto entra a Operaciones esperando las medidas (igual que cuando Winperfil lo acepta)
        $aprobadaId = EstadoCotizacion::where('nombre', 'Aprobada')->value('id');
        if ($aprobadaId && (int) ($upd['estado_cotizacion_id'] ?? 0) === (int) $aprobadaId && empty($cotizacion->estado_produccion)) {
            $upd['estado_produccion'] = 'En Espera de Medidas';
        }
        if (array_key_exists('material', $data))    $upd['material'] = $data['material'];
        if (array_key_exists('eett', $data))        $upd['eett']     = $data['eett'];
        if (array_key_exists('sin_iva', $data))     $upd['sin_iva']  = (bool) $data['sin_iva'];

        \DB::beginTransaction();
        try {
            if ($upd) $cotizacion->update($upd);

            // ── Venta parcial: el cliente compró solo parte del presupuesto ──────────────
            $excluidas = array_values(array_unique($data['ventanas_excluidas'] ?? []));
            if ($excluidas) {
                $lineas = $cotizacion->detalles->where('tipo_item', 'winperfil')->values();
                $quitar = $lineas->whereIn('id', $excluidas)->values();
                if ($quitar->count() !== count($excluidas)) {
                    throw new \DomainException('Alguna ventana a excluir no pertenece a esta cotización.');
                }
                if ($quitar->count() >= $lineas->count()) {
                    throw new \DomainException('Tiene que quedar al menos una ventana vendida.');
                }

                $etiqueta = fn ($l) => trim(explode('—', (string) $l->descripcion)[0]) ?: ('ventana ' . $l->id);
                $netoAntes = (float) $lineas->sum('total');
                $vendidas  = $lineas->whereNotIn('id', $excluidas)->values();
                $motivo    = 'Venta parcial: se vendió ' . $vendidas->map($etiqueta)->implode(', ')
                           . ' (' . $vendidas->count() . ' de ' . $lineas->count() . ' ventanas). No incluidas: '
                           . $quitar->map($etiqueta)->implode(', ') . '.';

                \App\Models\CotizacionDetalle::whereIn('id', $quitar->pluck('id'))->delete();
                $cotizacion->load('detalles');

                // Lo vendido queda pendiente de oferta técnica en Winperfil (materiales exactos)
                $cotizacion->update(['estado_tecnico' => 'sin_oferta', 'tecnico_nota' => mb_substr($motivo, 0, 255)]);

                $netoDespues = (float) $cotizacion->detalles->where('tipo_item', 'winperfil')->sum('total');
                $cotizacion->modificaciones()->create([
                    'tipo'            => 'venta_parcial',
                    'oferta_anterior' => $cotizacion->winperfil_numero,
                    'oferta_nueva'    => $cotizacion->winperfil_numero,
                    'total_anterior'  => $netoAntes,
                    'total_nuevo'     => round($netoDespues),
                    'motivo'          => $motivo,
                    'usuario_id'      => auth()->id(),
                ]);
                // El total pasa a ser lo vendido (si no se indicó otro monto abajo); bloquea el precio
                $this->prorratearWinperfilNeto($cotizacion, $netoDespues);
            }

            if (isset($data['total']) && $data['total'] > 0 && !empty($data['tipo'])) {
                $nuevoNeto = $data['tipo'] === 'bruto' ? ($data['total'] / $cotizacion->factorIva()) : (float) $data['total'];
                $this->prorratearWinperfilNeto($cotizacion, $nuevoNeto);

                // Si acaba de hacerse "Cambiar oferta", el total final es el que se fija aquí
                $mod = $cotizacion->modificaciones()->where('tipo', 'cambio_oferta')->latest('id')->first();
                if ($mod && (string) $mod->oferta_nueva === (string) $cotizacion->winperfil_numero) {
                    $mod->update(['total_nuevo' => round($nuevoNeto)]);
                }
            }
            \DB::commit();
        } catch (\DomainException $e) {
            \DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            \DB::rollBack();
            return response()->json(['message' => 'Error al confirmar la importación: ' . $e->getMessage()], 500);
        }

        $cotizacion->load('detalles');
        return response()->json(['ok' => true, 'total' => $cotizacion->total, 'cotizacion' => $cotizacion]);
    }

    /** Cerrar / reabrir manualmente la facturación (ej. cobrado por boletas). */
    public function cerrarFacturacion(Request $request, $id)
    {
        $data = $request->validate(['cerrada' => 'required|boolean']);
        $cotizacion = Cotizacion::findOrFail($id);
        $cotizacion->facturacion_cerrada = $data['cerrada'];
        $cotizacion->save();

        return response()->json(['ok' => true, 'facturacion_cerrada' => (bool) $data['cerrada']]);
    }

    /**
     * Enviar la cotización al cliente (WhatsApp por ahora; correo cuando haya SMTP).
     * Registra el envío, deja la cotización en estado "Enviada" y crea un recordatorio
     * de seguimiento para recontactar.
     */
    public function enviar(Request $request, $id)
    {
        $data = $request->validate([
            'via'      => 'required|in:whatsapp,email,presencial',
            'telefono' => 'nullable|string|max:30',
            'email'    => 'nullable|email|max:120',
            'mensaje'  => 'nullable|string|max:2000',
            // PDF compartido como archivo desde el navegador: solo se deja el registro del envío
            'solo_registrar' => 'nullable|boolean',
        ]);

        $cot = Cotizacion::with(['cliente', 'contacto', 'vendedor', 'estado'])->findOrFail($id);
        $nombre  = $cot->cliente?->razon_social
            ?: trim(($cot->cliente?->first_name ?? '') . ' ' . ($cot->cliente?->last_name ?? ''));

        // Entrega en persona: solo marca el estado + recordatorio, sin link ni mensaje.
        if ($data['via'] === 'presencial') {
            $this->registrarEnvioCotizacion($cot, 'presencial', 'En persona');

            return response()->json(['ok' => true, 'enviado_at' => $cot->enviado_at?->toDateTimeString()]);
        }

        // Link con token no adivinable (no expone IDs secuenciales)
        $pdfUrl  = url("/p/cotizacion/{$cot->publicToken()}");
        $mensaje = ($data['mensaje'] ?? null) ?: (
            ($nombre ? "Hola {$nombre}," : 'Hola,') .
            "\n\nTe comparto la cotización #{$cot->id} de Vialum. Puedes verla y descargarla acá:\n{$pdfUrl}\n\nCualquier duda quedo atento. ¡Saludos!"
        );

        if ($data['via'] === 'email') {
            return $this->enviarPorCorreo($cot, $data);
        }

        // PDF enviado como archivo por WhatsApp (lo comparte el navegador): no hay link ni teléfono que armar
        if (!empty($data['solo_registrar'])) {
            $this->registrarEnvioCotizacion($cot, 'whatsapp', ($data['telefono'] ?? null) ?: 'PDF compartido');

            return response()->json(['ok' => true, 'enviado_at' => $cot->enviado_at?->toDateTimeString()]);
        }

        // WhatsApp
        $tel = ($data['telefono'] ?? null) ?: ($cot->cliente?->telefono ?? $cot->cliente?->phone ?? null);
        if (!$tel) {
            return response()->json(['message' => 'El cliente no tiene teléfono. Ingresa uno para enviar por WhatsApp.'], 422);
        }
        $digitos = preg_replace('/\D+/', '', $tel);
        if (strlen($digitos) === 9 && str_starts_with($digitos, '9')) {
            $digitos = '56' . $digitos; // celular chileno sin código de país
        }
        $waUrl = 'https://wa.me/' . $digitos . '?text=' . rawurlencode($mensaje);

        $this->registrarEnvioCotizacion($cot, 'whatsapp', $tel);

        return response()->json(['ok' => true, 'wa_url' => $waUrl, 'enviado_at' => $cot->enviado_at?->toDateTimeString()]);
    }

    /** Envía la cotización por correo con el PDF ADJUNTO (no un link). */
    private function enviarPorCorreo(Cotizacion $cot, array $data)
    {
        // Con el driver "log"/"array" el envío "funciona" pero no llega a nadie: se avisa en vez de marcar enviada
        if (in_array(config('mail.default'), ['log', 'array'], true)) {
            return response()->json(['message' => 'El correo no está configurado en el servidor (falta el SMTP). Usa WhatsApp por ahora.'], 422);
        }

        $escrito = trim((string) ($data['email'] ?? ''));
        $dest    = $escrito ?: ($cot->contacto?->email ?: $cot->cliente?->email);
        if (!$dest || !filter_var($dest, FILTER_VALIDATE_EMAIL)) {
            return response()->json(['message' => 'El cliente no tiene un correo válido. Ingresa uno para enviar por correo.'], 422);
        }

        $nombre = $cot->contacto_nombre
            ?: ($cot->cliente?->razon_social ?: trim(($cot->cliente?->first_name ?? '') . ' ' . ($cot->cliente?->last_name ?? '')));
        $cuerpo = trim((string) ($data['mensaje'] ?? '')) ?: (
            ($nombre ? "Hola {$nombre}," : 'Hola,')
            . "\n\nTe envío adjunta la cotización #{$cot->id} de Vialum. Cualquier duda quedo atento."
            . "\n\nSaludos,\n" . ($cot->vendedor?->name ?: 'Vialum')
        );

        try {
            $pdf = $this->construirPdfCotizacion($cot->id, new Request())->output();
            \Illuminate\Support\Facades\Mail::to($dest)->send(new \App\Mail\CotizacionMail($cot, $cuerpo, $pdf));
        } catch (\Throwable $e) {
            Log::warning('Cotización: no se pudo enviar el correo', ['cotizacion' => $cot->id, 'error' => $e->getMessage()]);
            return response()->json([
                'message' => 'No se pudo enviar el correo. Revisa la configuración de correo (SMTP) en el servidor.',
                'detalle' => $e->getMessage(),
            ], 500);
        }

        // Si el cliente no tenía correo y se escribió uno, se guarda en su ficha
        if ($escrito && $cot->cliente && empty($cot->cliente->email)) {
            $cot->cliente->update(['email' => $escrito]);
        }

        $this->registrarEnvioCotizacion($cot, 'email', $dest);

        return response()->json(['ok' => true, 'mensaje' => "Cotización enviada a {$dest}", 'enviado_at' => $cot->enviado_at?->toDateTimeString()]);
    }

    private function registrarEnvioCotizacion(Cotizacion $cot, string $via, string $dest): void
    {
        $upd = ['enviado_at' => now(), 'enviado_via' => $via, 'enviado_a' => $dest];

        // Pasar a "Enviada" salvo que ya esté cerrada (Aprobada/Rechazada/Anulada/Facturada)
        $estadoActual = $cot->estado?->nombre;
        if (!in_array($estadoActual, ['Aprobada', 'Rechazada', 'Anulada', 'Facturada'], true)) {
            $enviadaId = \App\Models\EstadoCotizacion::where('nombre', 'Enviada')->value('id');
            if ($enviadaId) $upd['estado_cotizacion_id'] = $enviadaId;
        }
        $cot->update($upd);

        // Recordatorio de seguimiento (recontactar en 3 días)
        $nombre = $cot->cliente?->razon_social
            ?: trim(($cot->cliente?->first_name ?? '') . ' ' . ($cot->cliente?->last_name ?? ''));
        $viaTxt = match ($via) {
            'email'      => 'correo',
            'presencial' => 'en persona',
            default      => 'WhatsApp',
        };
        $entregaTxt = $via === 'presencial'
            ? "Cotización entregada en persona el " . now()->format('d-m-Y') . '.'
            : "Cotización enviada por {$viaTxt} el " . now()->format('d-m-Y') . '.';
        \DB::table('recordatorios')->insert([
            'titulo'        => 'Seguimiento cotización #' . $cot->id . ($nombre ? " · {$nombre}" : ''),
            'descripcion'   => "Recontactar. {$entregaTxt}",
            'fecha'         => now()->addDays(3)->toDateString(),
            'tipo'          => 'seguimiento',
            'estado'        => 'pendiente',
            'cotizacion_id' => $cot->id,
            'cliente_id'    => $cot->cliente_id,
            'origen'        => 'app',
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);
    }

    /**
     * Tablero de seguimiento: cotizaciones enviadas pendientes de respuesta.
     * Semáforo por días desde el envío + métricas de conversión.
     */
    public function seguimiento(Request $request)
    {
        $enviadaId = \App\Models\EstadoCotizacion::where('nombre', 'Enviada')->value('id');

        $cots = Cotizacion::with(['cliente', 'vendedor', 'estado'])
            ->when($enviadaId, fn ($q) => $q->where('estado_cotizacion_id', $enviadaId))
            ->whereNotNull('enviado_at')
            ->orderBy('enviado_at', 'asc')
            ->get();

        // Próximos recordatorios de seguimiento pendientes (una sola consulta)
        $recordatorios = \DB::table('recordatorios')
            ->select('cotizacion_id', \DB::raw('MIN(fecha) as fecha'))
            ->whereIn('cotizacion_id', $cots->pluck('id'))
            ->where('tipo', 'seguimiento')
            ->where('estado', 'pendiente')
            ->groupBy('cotizacion_id')
            ->pluck('fecha', 'cotizacion_id');

        $hoy = now()->startOfDay();

        $items = $cots->map(function ($c) use ($recordatorios, $hoy) {
            $enviado = $c->enviado_at ? \Carbon\Carbon::parse($c->enviado_at) : null;
            $dias = $enviado ? $enviado->copy()->startOfDay()->diffInDays($hoy) : null;
            $semaforo = $dias === null ? 'gris' : ($dias < 3 ? 'verde' : ($dias <= 7 ? 'amarillo' : 'rojo'));

            $nombre = $c->cliente?->razon_social
                ?: trim(($c->cliente?->first_name ?? '') . ' ' . ($c->cliente?->last_name ?? ''));

            return [
                'id'                  => $c->id,
                'public_token'        => $c->public_token,
                'cliente'             => $nombre ?: 'Sin cliente',
                'cliente_telefono'    => $c->cliente?->telefono ?? $c->cliente?->phone ?? null,
                'vendedor'            => $c->vendedor?->name ?? null,
                'total'               => (float) $c->total,
                'total_bruto'         => round(((float) $c->total) * $c->factorIva()),
                'estado'              => $c->estado?->nombre,
                'enviado_at'          => $enviado?->toDateTimeString(),
                'enviado_via'         => $c->enviado_via,
                'dias_desde_envio'    => $dias,
                'semaforo'            => $semaforo,
                'proximo_recordatorio'=> $recordatorios[$c->id] ?? null,
            ];
        })->values();

        // ── Métricas de conversión (sobre cotizaciones que alguna vez se enviaron) ──
        $baseEnviadas = Cotizacion::whereNotNull('enviado_at');
        $totalEnviadas = (clone $baseEnviadas)->count();
        $aprobadas = (clone $baseEnviadas)->whereHas('estado', fn ($q) => $q->where('nombre', 'Aprobada'))->count();
        $rechazadas = (clone $baseEnviadas)->whereHas('estado', fn ($q) => $q->where('nombre', 'Rechazada'))->count();
        $conRespuesta = $aprobadas + $rechazadas;

        $metricas = [
            'pendientes'      => $items->count(),
            'sin_respuesta_7d'=> $items->where('dias_desde_envio', '>', 7)->count(),
            'total_enviadas'  => $totalEnviadas,
            'aprobadas'       => $aprobadas,
            'rechazadas'      => $rechazadas,
            'tasa_conversion' => $conRespuesta > 0 ? round($aprobadas * 100 / $conRespuesta, 1) : null,
        ];

        return response()->json(['cotizaciones' => $items, 'metricas' => $metricas]);
    }

    /**
     * PDF público por TOKEN (no por ID secuencial), para compartir con el
     * cliente sin exponer cotizaciones ajenas cambiando el número en la URL.
     */
    public function generarPDFPublico(Request $request, $token)
    {
        $cot = Cotizacion::where('public_token', $token)->firstOrFail();

        return $this->generarPDF($cot->id, $request);
    }

    /** Devuelve el link público (con token) para compartir la cotización. */
    public function publicLink($id)
    {
        $cot = Cotizacion::findOrFail($id);

        return response()->json([
            'token' => $cot->publicToken(),
            'url'   => url("/p/cotizacion/{$cot->publicToken()}"),
        ]);
    }

    /**
     * Las imágenes de ventanas se guardan en disco local (efímero en Railway: se borra en cada deploy)
     * y, como respaldo durable, en R2. Falla en silencio: el PDF no debe caer por esto.
     */
    private function respaldarImagenVentanaEnR2(string $imageName, string $imageData): void
    {
        try {
            if (config('filesystems.disks.r2.key')) {
                Storage::disk('r2')->put('imagenes_ventanas/' . $imageName, $imageData);
            }
        } catch (\Throwable $e) {
            Log::warning('R2: no se pudo respaldar imagen ' . $imageName . ': ' . $e->getMessage());
        }
    }

    /** Lee la imagen de una ventana: 1) disco local, 2) R2, 3) URL externa (legado vialum.cl). false si no hay. */
    private function leerImagenVentana(string $imageName, string $imageBaseUrl)
    {
        $localPath = storage_path('app/public/imagenes_ventanas/' . $imageName);
        if (file_exists($localPath)) {
            return file_get_contents($localPath);
        }
        try {
            if (config('filesystems.disks.r2.key')) {
                $r2 = Storage::disk('r2');
                if ($r2->exists('imagenes_ventanas/' . $imageName)) {
                    $data = $r2->get('imagenes_ventanas/' . $imageName);
                    // Cachear en local para las próximas lecturas (hasta el siguiente deploy)
                    try { Storage::disk('public')->put('imagenes_ventanas/' . $imageName, $data); } catch (\Throwable $e) {}
                    return $data;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('R2: no se pudo leer imagen ' . $imageName . ': ' . $e->getMessage());
        }
        $ctx = stream_context_create(['http' => ['timeout' => 3]]);
        return @file_get_contents($imageBaseUrl . '/' . $imageName, false, $ctx);
    }

    public function subirImagenes(Request $request, $id)
    {
        $cotizacion = Cotizacion::findOrFail($id);
        $imagenes   = $request->input('imagenes_ventanas', []);

        // Ventanas ordenadas por ID (mismo orden en que se crearon)
        $ventanas = $cotizacion->ventanas()->orderBy('id')->get();

        foreach ($imagenes as $index => $base64) {
            try {
                if (!$base64 || !str_starts_with($base64, 'data:image/png;base64,')) continue;

                $imageData = base64_decode(
                    str_replace([' '], ['+'], str_replace('data:image/png;base64,', '', $base64))
                );
                if ($imageData === false) continue;

                $imageName = 'cotizacion_' . $id . '_ventana_' . $index . '_' . time() . '.png';

                // Guardar localmente (para PDF y OT)
                Storage::disk('public')->put('imagenes_ventanas/' . $imageName, $imageData);
                $this->respaldarImagenVentanaEnR2($imageName, $imageData);

                // Subir a FTP cPanel (almacenamiento permanente)
                try {
                    $ftpConfig = config('filesystems.disks.ftp_cpanel');
                    if ($ftpConfig) {
                        Storage::disk('ftp_cpanel')->put($imageName, $imageData);
                    }
                } catch (\Exception $ftpError) {
                    Log::error("❌ FTP imagen $index: " . $ftpError->getMessage());
                }

                if (isset($ventanas[$index])) {
                    $ventanas[$index]->update(['imagen' => $imageName]);
                }

            } catch (\Exception $e) {
                Log::error("❌ Error imagen $index: " . $e->getMessage());
            }
        }

        return response()->json(['message' => 'Imágenes procesadas']);
    }

    public function duplicar($id)
    {
        $original = Cotizacion::with('ventanas', 'detalles', 'estado')->findOrFail($id);

        // Validar que solo se pueda duplicar si está en estado "Evaluación"
        if ($original->estado->nombre !== 'Evaluación') {
            return response()->json([
                'message' => 'Solo se pueden duplicar cotizaciones en estado Evaluación.'
            ], 403);
        }

        // Por ahora no se duplican cotizaciones de Winperfil: su total y sus líneas dependen del presupuesto de Winperfil
        // y una copia haría pasar el mismo número/líneas por un presupuesto distinto.
        if ($this->esCotizacionWinperfil($original)) {
            return response()->json([
                'message' => 'Las cotizaciones de Winperfil no se pueden duplicar por ahora. Importa o sincroniza el presupuesto desde Winperfil para crear otra.',
            ], 422);
        }

        $nuevoEstadoId = EstadoCotizacion::where('nombre', 'Evaluación')->firstOrFail()->id;

        // Todo o nada: si falla la copia de cualquier línea no queda una cotización a medias.
        $nueva = DB::transaction(function () use ($original, $nuevoEstadoId) {
            // Solo se copian datos comerciales. NO se copian números ni vínculos del original
            // (winperfil_*, documentos/ids de Bsale, estado de facturación/producción, token público, adjuntos, envíos…).
            $nueva = Cotizacion::create([
                'cliente_id' => $original->cliente_id,
                'vendedor_id' => $original->vendedor_id,
                'fecha' => now()->toDateString(),
                'estado_cotizacion_id' => $nuevoEstadoId,
                'observaciones' => $original->observaciones,
                'total' => 0, // se recalcula abajo a partir de las líneas copiadas
                'origen_id' => $original->id, // solo marca de procedencia; ningún flujo lo trata como el original
            ]);

            foreach ($original->ventanas as $ventana) {
                // Copia COMPLETA de la línea (hojas, config con tipo/proveedor de vidrio, medidas bay window, imagen…).
                // precio/costo son totales de línea; los unitarios se derivan solos al guardar (Ventana::saving).
                $copia = $ventana->replicate(['cotizacion_id']);
                $copia->cotizacion_id = $nueva->id;
                $copia->cantidad = $ventana->cantidad ?? 1;
                $copia->costo = $ventana->costo ?? 0;
                $copia->precio = $ventana->precio ?? 0;
                $copia->save();
            }

            // Todos los detalles (productos, ítems libres…): antes la copia los perdía pero conservaba el total.
            foreach ($original->detalles as $detalle) {
                $copia = $detalle->replicate(['cotizacion_id']);
                $copia->cotizacion_id = $nueva->id;
                $copia->save();
            }

            // El total de la copia sale de sus propias líneas, así siempre cuadra.
            $nueva->update(['total' => $this->totalDesdeLineas($nueva)]);

            return $nueva;
        });

        return response()->json(['id' => $nueva->id, 'message' => 'Cotización duplicada']);
    }

public function getAprobadas()
{
    try {
        $cotizaciones = Cotizacion::with([
            'cliente',
            'clienteFacturacion',
            'vendedor',
            'documentosFacturacion',
            'ventanas' => function($query) {
                $query->with([
                    'tipoVentana',
                    'color',
                    'productoVidrioProveedor' => function($q) {
                        $q->with(['producto', 'proveedor']);
                    }
                ]);
            },
            'detalles' => function($query) {
                $query->with([
                    'listaPrecio.producto',
                    'listaPrecio.color',
                ]);
            },
            'estado',
            'modificaciones',
        ])
        ->whereHas('estado', function($query) {
            // Entregada / En Producción también se facturan (el flujo es Entregada → Facturada)
            $query->whereIn('nombre', ['Aprobada', 'En Producción', 'Entregada', 'Facturada']);
        })
        ->orderBy('created_at', 'desc')
        ->get();

        // Enriquecer con cobros reales. Mismo criterio que Cuentas por Cobrar:
        // venta_movimiento + Transbank + cobro manual + NC. Antes solo contaba
        // venta_movimiento, por lo que una factura conciliada por Transbank salía en $0.
        $ventaIds = $cotizaciones->flatMap(fn($c) => $c->documentosFacturacion->pluck('id'));

        // Reparto de un documento entre varias cotizaciones (1 factura ↔ N cotizaciones).
        // El pivot manda: estos documentos no están en la relación (cotizacion_id nulo).
        $cotIds = $cotizaciones->pluck('id');
        $pivotRows = \Illuminate\Support\Facades\DB::table('documento_cotizacion as dc')
            ->join('documentos_facturacion as df', 'df.id', '=', 'dc.documento_facturacion_id')
            ->whereIn('dc.cotizacion_id', $cotIds)
            ->get([
                'dc.cotizacion_id', 'dc.monto as share',
                'df.id as doc_id', 'df.monto as doc_monto', 'df.estado', 'df.tipo_documento_bsale_id',
                'df.numero_documento_bsale', 'df.fecha_emision', 'df.monto_cobrado_manual', 'df.tipo',
            ]);
        $pivotPorCot = $pivotRows->groupBy('cotizacion_id');
        $ventaIds    = $ventaIds->concat($pivotRows->pluck('doc_id'))->unique()->values();

        $cobrosVM = \Illuminate\Support\Facades\DB::table('venta_movimiento')
            ->whereIn('venta_id', $ventaIds)
            ->groupBy('venta_id')->selectRaw('venta_id, SUM(monto) m')->pluck('m', 'venta_id');

        $cobrosTBK = \Illuminate\Support\Facades\DB::table('transbank_factura as tf')
            ->join('transbank_transacciones as tt', 'tt.id', '=', 'tf.transaccion_id')
            ->whereIn('tf.documento_id', $ventaIds)
            ->groupBy('tf.documento_id')->selectRaw('tf.documento_id, SUM(tt.monto_original) m')->pluck('m', 'tf.documento_id');

        // NC aplicada manualmente a la factura
        $cobrosNCf = \Illuminate\Support\Facades\DB::table('venta_nc_aplicacion')
            ->whereIn('factura_id', $ventaIds)
            ->groupBy('factura_id')->selectRaw('factura_id, SUM(monto) m')->pluck('m', 'factura_id');

        // NC de Bsale que referencia la factura y aún no tiene venta_nc_aplicacion
        $cobrosNCref = \Illuminate\Support\Facades\DB::table('documentos_facturacion as nc')
            ->whereIn('nc.nc_referencia_df_id', $ventaIds)
            ->where('nc.tipo_documento_bsale_id', 2)
            ->whereRaw('NOT EXISTS (SELECT 1 FROM venta_nc_aplicacion v WHERE v.nc_id = nc.id)')
            ->groupBy('nc.nc_referencia_df_id')->selectRaw('nc.nc_referencia_df_id did, SUM(nc.monto) m')->pluck('m', 'did');

        $cotizaciones = $cotizaciones->map(function($cotizacion) use ($cobrosVM, $cobrosTBK, $cobrosNCf, $cobrosNCref, $pivotPorCot) {
            // Adjuntar datos de cobro a cada documento
            $cotizacion->documentosFacturacion->each(function($doc) use ($cobrosVM, $cobrosTBK, $cobrosNCf, $cobrosNCref) {
                $cobrado = (float)($cobrosVM[$doc->id] ?? 0)
                         + (float)($cobrosTBK[$doc->id] ?? 0)
                         + (float)($doc->monto_cobrado_manual ?? 0)
                         + (float)($cobrosNCf[$doc->id] ?? 0)
                         + (float)($cobrosNCref[$doc->id] ?? 0);
                $doc->monto_cobrado = min((float)$doc->monto, $cobrado); // no exceder el monto de la factura
                $doc->pendiente     = max(0, $doc->monto - $doc->monto_cobrado);
            });

            // Totales de cobro de la cotización
            $docsEmitidos = $cotizacion->documentosFacturacion->where('estado', 'emitido');
            $totalEmitido = $docsEmitidos->sum('monto');
            $totalCobrado = $docsEmitidos->sum('monto_cobrado');

            // Documentos REPARTIDOS (1 factura ↔ N cotizaciones): sumar solo la porción
            // asignada a esta cotización, y su cobro proporcional.
            $repartidos = [];
            foreach ($pivotPorCot->get($cotizacion->id, collect()) as $p) {
                if ($p->estado !== 'emitido' || (int) $p->tipo_documento_bsale_id === 2) continue;
                $docCobradoFull = min((float) $p->doc_monto,
                    (float)($cobrosVM[$p->doc_id] ?? 0) + (float)($cobrosTBK[$p->doc_id] ?? 0)
                    + (float)($p->monto_cobrado_manual ?? 0)
                    + (float)($cobrosNCf[$p->doc_id] ?? 0) + (float)($cobrosNCref[$p->doc_id] ?? 0));
                $ratio        = (float) $p->doc_monto > 0 ? (float) $p->share / (float) $p->doc_monto : 0;
                $shareCobrado = round($docCobradoFull * $ratio);
                $totalEmitido += (float) $p->share;
                $totalCobrado += $shareCobrado;
                $repartidos[] = [
                    'id'            => $p->doc_id,
                    'numero_documento_bsale' => $p->numero_documento_bsale,
                    'tipo'          => $p->tipo,
                    'tipo_documento_bsale_id' => (int) $p->tipo_documento_bsale_id,
                    'monto'         => (float) $p->share,
                    'monto_cobrado' => $shareCobrado,
                    'fecha_emision' => $p->fecha_emision,
                    'repartida'     => true,
                    'doc_monto'     => (float) $p->doc_monto,
                ];
            }
            $cotizacion->documentos_repartidos = $repartidos;

            $cotizacion->total_emitido   = $totalEmitido;
            $cotizacion->total_cobrado   = $totalCobrado;
            $cotizacion->saldo_por_cobrar = max(0, $totalEmitido - $totalCobrado);

            // Mapear estado para el frontend (simplificado)
            $cotizacion->estado_facturacion = match($cotizacion->estado->nombre ?? '') {
                'Aprobada' => 'aprobada',
                'Facturada' => 'facturada',
                default => 'aprobada'
            };

            // FACTURADO (emisión) ≠ COBRADO (conciliación). Si los documentos emitidos
            // cubren el total (bruto) → 'facturada', aunque el cobro aún no se concilie.
            $totalBruto = round((float) $cotizacion->total * $cotizacion->factorIva());
            if ($totalBruto > 0 && $totalEmitido >= $totalBruto - 1) {
                $cotizacion->estado_facturacion = 'facturada';
            }

            // Si todo lo emitido está cobrado (conciliación real) → dinámicamente 'pagada'
            if ($totalEmitido > 0 && $totalCobrado >= $totalEmitido) {
                $cotizacion->estado_facturacion = 'pagada';
            }

            // Cierre manual (ej. pagado con boletas, que se cuadran en el módulo Boletas)
            if ($cotizacion->getRawOriginal('facturacion_cerrada')) {
                $cotizacion->estado_facturacion = 'pagada';
            }
            $cotizacion->facturacion_cerrada = (bool) $cotizacion->getRawOriginal('facturacion_cerrada');
            
            // Mapear cliente para compatibilidad
            if ($cotizacion->cliente) {
                $cotizacion->cliente->nombre = trim($cotizacion->cliente->first_name . ' ' . $cotizacion->cliente->last_name);
                $cotizacion->cliente->email = $cotizacion->cliente->email;
                $cotizacion->cliente->telefono = $cotizacion->cliente->phone;
                $cotizacion->cliente->direccion = $cotizacion->cliente->address;
            }
            
            // Agregar número de cotización
            $cotizacion->numero = $cotizacion->id;
            
            // Fecha de aprobación
            $cotizacion->fecha_aprobacion = $cotizacion->updated_at;
            
            // ✅ Procesar ventanas y mapear tipo_ventana para compatibilidad
            $cotizacion->ventanas = $cotizacion->ventanas->map(function($ventana) {
                // precio es el TOTAL de la línea; el unitario es precio / cantidad (antes se copiaba el total tal cual)
                $ventana->precio_unitario = \App\Models\Ventana::unitario($ventana->precio, $ventana->cantidad);
                
                // ✅ Mapear tipoVentana a tipo_ventana para compatibilidad con el frontend
                if ($ventana->tipoVentana) {
                    $ventana->tipo_ventana = $ventana->tipoVentana;
                }
                
                return $ventana;
            });
            
            return $cotizacion;
        });

        return response()->json([
            'success' => true,
            'cotizaciones' => $cotizaciones
        ]);

    } catch (\Exception $e) {
        Log::error("❌ Error obteniendo cotizaciones aprobadas:", [
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'trace' => $e->getTraceAsString()
        ]);

        return response()->json([
            'success' => false,
            'error' => 'Error interno del servidor',
            'message' => $e->getMessage()
        ], 500);
    }
}

    // ─────────────────────────────────────────────────────────────
    // PARSEAR PDF WINPERFIL → devuelve datos estructurados
    // ─────────────────────────────────────────────────────────────
    public function parseWinperfil(Request $request)
    {
        $request->validate(['pdf' => 'required|file|mimes:pdf|max:20480']);

        try {
            $parser = new \Smalot\PdfParser\Parser();
            $pdf    = $parser->parseFile($request->file('pdf')->getRealPath());
            $texto  = $pdf->getText();

            return response()->json(self::parsearTextoWinperfil($texto));
        } catch (\Exception $e) {
            Log::error('❌ Error parseando PDF WINPERFIL', ['error' => $e->getMessage()]);
            return response()->json(['error' => 'No se pudo leer el PDF: ' . $e->getMessage()], 422);
        }
    }

    private static function parsearTextoWinperfil(string $text): array
    {
        $text  = str_replace(["\r\n", "\r"], "\n", $text);
        $lines = array_values(array_filter(
            array_map('trim', explode("\n", $text)),
            fn($l) => $l !== ''
        ));

        $resultado = [
            'numero_presupuesto' => '',
            'fecha'              => '',
            'cliente_nombre'     => '',
            'items'              => [],
            'total_neto'         => 0,
        ];

        // ── Presupuesto Nº ──────────────────────────────────────
        foreach ($lines as $line) {
            if (preg_match('/Presupuesto\s+N[ºo°]?\s*[:\-]\s*(.+)/ui', $line, $m)) {
                $resultado['numero_presupuesto'] = trim($m[1]);
                break;
            }
        }

        // ── Fecha DD-MM-YYYY → YYYY-MM-DD ───────────────────────
        foreach ($lines as $line) {
            if (preg_match('/^Fecha:\s*(\d{1,2})[-\/](\d{1,2})[-\/](\d{4})/i', $line, $m)) {
                $resultado['fecha'] = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
                break;
            }
        }

        // ── Cliente: primera línea no vacía después de "OBRA:" ───
        foreach ($lines as $i => $line) {
            if (preg_match('/^OBRA:\s*$/i', $line)) {
                for ($j = $i + 1; $j < min($i + 5, count($lines)); $j++) {
                    if ($lines[$j] !== '' && !preg_match('/^[-\s]*\(/', $lines[$j])) {
                        $resultado['cliente_nombre'] = $lines[$j];
                        break;
                    }
                }
                break;
            }
        }

        // ── Items: buscar filas Vx cant precio CLP$ total CLP$ ──
        $itemMatches = [];
        foreach ($lines as $i => $line) {
            if (preg_match('/^\s*(V\d+[A-Za-z]?)\s+(\d+)\s+([\d\.]+)\s+CLP\$\s+([\d\.]+)\s+CLP\$/i', $line, $m)) {
                $itemMatches[] = [
                    'index'           => $i,
                    'tipo'            => $m[1],
                    'cantidad'        => (int) $m[2],
                    'precio_unitario' => (int) str_replace('.', '', $m[3]),
                    'total'           => (int) str_replace('.', '', $m[4]),
                ];
            }
        }

        // Para cada item, buscar hacia atrás su título, color y medida
        $ignorar = [
            '/GRAFICO/i',           // captura "GRAFICO", "DESCRIPCIÓNGRAFICO", etc.
            '/DESCRIPCI/i',         // captura "DESCRIPCIÓN" y variantes combinadas
            '/^TIPO\s+CANTIDAD/i',
            '/^DATOS DEL/i', '/^Vialum/i', '/^Balmaceda/i', '/^\s*\(/',
            '/^Rut:/i', '/^Tel[eé]/i', '/^Celular/i', '/^Fax/i',
            '/^Forma de/i', '/^OBRA:/i', '/página/ui',
            '/^[⦁•\-]\s/', '/^Presupuesto/i', '/^Fecha/i',
            '/^termopanel/i', '/^m\s*\(/i', '/^\d+[\.,]/i',
        ];

        foreach ($itemMatches as $match) {
            $titulo     = '';
            $serie      = '';
            $color      = '';
            $medida     = '';
            $superficie = '';

            for ($j = $match['index'] - 1; $j >= max(0, $match['index'] - 30); $j--) {
                $l = $lines[$j];

                // Parar si encontramos la línea de otro item (V2, V6A, etc.)
                if ($j < $match['index'] - 1 && preg_match('/^\s*V\d+[A-Za-z]?\s+\d+\s+[\d\.]+\s+CLP\$/i', $l)) {
                    break;
                }

                if (preg_match('/Serie:\s*(.+)/i',      $l, $m)) $serie      = trim($m[1]);
                if (preg_match('/Color:\s*(.+)/i',      $l, $m)) $color      = trim($m[1]);
                if (preg_match('/Medida:\s*(.+)/i',     $l, $m)) $medida     = trim($m[1]);
                if (preg_match('/Superficie:\s*(.+)/i', $l, $m)) $superficie = trim($m[1]);

                // Título: línea sin ":", empieza con mayúscula, no coincide con ignorar
                if (empty($titulo) && strlen($l) > 3 && !str_contains($l, ':') && preg_match('/^\p{Lu}/u', $l)) {
                    $skip = false;
                    foreach ($ignorar as $pat) {
                        if (preg_match($pat, $l)) { $skip = true; break; }
                    }
                    if (!$skip && !preg_match('/^\s*V\d+[A-Za-z]?/i', $l)) {
                        $titulo = strtoupper($l);
                    }
                }
            }

            // Formato: "V1 - TÍTULO, Serie, Color: X, Medida: X, Superficie: X"
            $partes = array_filter([
                $serie,
                $color      ? "Color: $color"           : '',
                $medida     ? "Medida: $medida"         : '',
                $superficie ? "Superficie: $superficie" : '',
            ]);
            $tituloDesc = $titulo ?: "VENTANA PVC";
            $desc = "{$match['tipo']} - {$tituloDesc}, " . implode(', ', $partes);
            $desc = rtrim($desc, ', ');

            $resultado['items'][] = [
                'descripcion'     => $desc,
                'cantidad'        => $match['cantidad'],
                'precio_unitario' => $match['precio_unitario'],
                'total'           => $match['total'],
            ];
        }

        // ── Total neto: número CLP$ justo antes de "Suma Total Neto" ─
        foreach ($lines as $i => $line) {
            if (preg_match('/Suma\s+Total\s+Neto/i', $line)) {
                for ($j = $i - 1; $j >= max(0, $i - 4); $j--) {
                    if (preg_match('/([\d\.]+)\s*CLP\$/i', $lines[$j], $m)) {
                        $resultado['total_neto'] = (int) str_replace('.', '', $m[1]);
                        break 2;
                    }
                    if (preg_match('/^([\d\.]{4,})$/', $lines[$j], $m)) {
                        $resultado['total_neto'] = (int) str_replace('.', '', $m[1]);
                        break 2;
                    }
                }
                break;
            }
        }

        return $resultado;
    }

    // ─────────────────────────────────────────────────────────────
    // IMPORTAR COTIZACIÓN DESDE WINPERFIL (PVC) + guardar PDF
    // ─────────────────────────────────────────────────────────────
    public function importarWinperfil(Request $request)
    {
        $request->validate([
            'cliente_id'              => 'required|exists:clientes,id',
            'fecha'                   => 'required|date',
            'items'                   => 'required|array|min:1',
            'items.*.descripcion'     => 'required|string',
            'items.*.cantidad'        => 'required|numeric|min:0.01',
            'items.*.precio_unitario' => 'required|numeric|min:0',
            'pdf'                     => 'nullable|file|mimes:pdf|max:20480',
        ]);

        try {
            DB::beginTransaction();

            $obs = 'Importado desde WINPERFIL (PVC)';
            if ($request->filled('numero_presupuesto')) {
                $obs .= ' — Presupuesto Nº: ' . $request->numero_presupuesto;
            }
            if ($request->filled('observaciones')) {
                $obs .= "\n" . $request->observaciones;
            }

            $total = collect($request->items)
                ->sum(fn($i) => ($i['cantidad'] ?? 0) * ($i['precio_unitario'] ?? 0));

            $estadoEvaluacion = EstadoCotizacion::where('nombre', 'like', '%valuaci%')->first();

            // Subir PDF a Cloudflare R2
            $adjuntoUrl = null;
            if ($request->hasFile('pdf')) {
                $file     = $request->file('pdf');
                $filename = 'winperfil/' . now()->format('Ymd_His') . '_' . uniqid() . '.pdf';
                \Illuminate\Support\Facades\Storage::disk('r2')->put($filename, file_get_contents($file->getRealPath()), 'public');
                $adjuntoUrl = rtrim(env('R2_PUBLIC_URL'), '/') . '/' . $filename;
            }

            $cotizacion = Cotizacion::create([
                'cliente_id'          => $request->cliente_id,
                'vendedor_id'         => auth()->id(),
                'fecha'               => $request->fecha,
                'estado_cotizacion_id'=> $estadoEvaluacion?->id ?? 1,
                'observaciones'       => $obs,
                'total'               => $total,
                'adjunto_winperfil'   => $adjuntoUrl,
            ]);

            foreach ($request->items as $item) {
                $cant   = $item['cantidad'] ?? 1;
                $precio = $item['precio_unitario'] ?? 0;
                \App\Models\CotizacionDetalle::create([
                    'cotizacion_id'   => $cotizacion->id,
                    'tipo_item'       => 'winperfil',
                    'descripcion'     => $item['descripcion'],
                    'cantidad'        => $cant,
                    'precio_unitario' => $precio,
                    'total'           => $cant * $precio,
                ]);
            }

            DB::commit();

            return response()->json([
                'success'       => true,
                'cotizacion_id' => $cotizacion->id,
                'message'       => 'Cotización WINPERFIL importada correctamente',
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('❌ Error importando WINPERFIL', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    // ─────────────────────────────────────────────────────────────
    // ACTUALIZAR COTIZACIÓN WINPERFIL EXISTENTE
    // ─────────────────────────────────────────────────────────────
    public function actualizarWinperfil(Request $request, $id)
    {
        $request->validate([
            'cliente_id'              => 'required|exists:clientes,id',
            'fecha'                   => 'required|date',
            'items'                   => 'required|array|min:1',
            'items.*.descripcion'     => 'required|string',
            'items.*.cantidad'        => 'required|numeric|min:0.01',
            'items.*.precio_unitario' => 'required|numeric|min:0',
            'pdf'                     => 'nullable|file|mimes:pdf|max:20480',
        ]);

        try {
            DB::beginTransaction();

            $cotizacion = Cotizacion::findOrFail($id);

            $total = collect($request->items)->sum(fn($i) =>
                ($i['cantidad'] ?? 1) * ($i['precio_unitario'] ?? 0)
            );

            $obs = $request->observaciones ?? $cotizacion->observaciones;

            // Subir nuevo PDF si fue adjuntado
            $adjuntoUrl = $cotizacion->adjunto_winperfil;
            if ($request->hasFile('pdf')) {
                $file     = $request->file('pdf');
                $filename = 'winperfil/' . now()->format('Ymd_His') . '_' . uniqid() . '.pdf';
                \Illuminate\Support\Facades\Storage::disk('r2')->put($filename, file_get_contents($file->getRealPath()), 'public');
                $adjuntoUrl = rtrim(env('R2_PUBLIC_URL'), '/') . '/' . $filename;
            }

            $cotizacion->update([
                'cliente_id'        => $request->cliente_id,
                'fecha'             => $request->fecha,
                'observaciones'     => $obs,
                'total'             => $total,
                'adjunto_winperfil' => $adjuntoUrl,
            ]);

            // Reemplazar todos los detalles winperfil
            $cotizacion->detalles()->where('tipo_item', 'winperfil')->delete();

            foreach ($request->items as $item) {
                $cant   = $item['cantidad'] ?? 1;
                $precio = $item['precio_unitario'] ?? 0;
                \App\Models\CotizacionDetalle::create([
                    'cotizacion_id'   => $cotizacion->id,
                    'tipo_item'       => 'winperfil',
                    'descripcion'     => $item['descripcion'],
                    'cantidad'        => $cant,
                    'precio_unitario' => $precio,
                    'total'           => $cant * $precio,
                ]);
            }

            DB::commit();

            return response()->json([
                'success'       => true,
                'cotizacion_id' => $cotizacion->id,
                'message'       => 'Cotización WINPERFIL actualizada correctamente',
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

}
