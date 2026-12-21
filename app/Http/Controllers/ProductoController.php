<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Producto;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use App\Models\ProductoColorProveedor;

class ProductoController extends Controller
{
    /**
     * Crea varios productos de una (desde "Productos por crear" en Compras).
     * Por cada ítem: producto + producto_color_proveedor (código + costo) +
     * entrada en lista_precios (precio_costo, margen → precio_venta).
     */
    public function crearLote(Request $request)
    {
        $data = $request->validate([
            'items'                     => 'required|array|min:1',
            'items.*.nombre'            => 'required|string|max:255',
            'items.*.codigo_proveedor'  => 'nullable|string',
            'items.*.costo'             => 'required|numeric|min:0',
            'items.*.margen'            => 'nullable|numeric|min:0',
            'items.*.proveedor_id'      => 'required|exists:proveedors,id',
            'items.*.color_id'          => 'required|exists:colores,id',
            'items.*.tipo_producto_id'  => 'nullable|exists:tipos_producto,id',
            'items.*.unidad_id'         => 'nullable|exists:unidades,id',
        ]);

        $creados = 0;
        $errores = [];

        foreach ($data['items'] as $it) {
            try {
                DB::transaction(function () use ($it, &$creados) {
                    $producto = Producto::create([
                        'nombre'           => $it['nombre'],
                        'tipo_producto_id' => $it['tipo_producto_id'] ?? null,
                        'unidad_id'        => $it['unidad_id'] ?? null,
                    ]);

                    $pcp = ProductoColorProveedor::create([
                        'producto_id'      => $producto->id,
                        'proveedor_id'     => $it['proveedor_id'],
                        'color_id'         => $it['color_id'],
                        'costo'            => $it['costo'],
                        'codigo_proveedor' => $it['codigo_proveedor'] ?: null,
                        'stock'            => 0,
                    ]);

                    $margen = (float) ($it['margen'] ?? 0);
                    DB::table('lista_precios')->insert([
                        'producto_id'                 => $producto->id,
                        'color_id'                    => $it['color_id'],
                        'proveedor_sugerido_id'       => $it['proveedor_id'],
                        'producto_color_proveedor_id' => $pcp->id,
                        'precio_costo'                => $it['costo'],
                        'margen'                      => $margen,
                        'precio_venta'                => round($it['costo'] * (1 + $margen / 100)),
                        'vigencia_desde'              => now()->toDateString(),
                        'activo'                      => 1,
                        'created_at'                  => now(),
                        'updated_at'                  => now(),
                    ]);
                    $creados++;
                });
            } catch (\Throwable $e) {
                $errores[] = ['nombre' => $it['nombre'] ?? '?', 'error' => $e->getMessage()];
            }
        }

        return response()->json(['creados' => $creados, 'errores' => $errores]);
    }

    public function index()
    {
        try {
            $productos = Producto::with([
                'coloresPorProveedor.proveedor',
                'coloresPorProveedor.color',
                'unidad',
                'tipoProducto',
                'listaPrecios.color',
                'listaPrecios.productoColorProveedor.color',
                'listaPrecios.productoColorProveedor.proveedor'
            ])
            // Los componentes creados por la pantalla de normalización no están disponibles en cotizaciones.
            ->where('disponible_cotizacion', true)
            ->get();

            return response()->json($productos);
        } catch (\Exception $e) {
            Log::error('Error en ProductoController@index: ' . $e->getMessage());
            Log::error('Stack trace: ' . $e->getTraceAsString());
            return response()->json([
                'error' => 'Error al cargar productos',
                'message' => $e->getMessage(),
                'line' => $e->getLine(),
                'file' => $e->getFile()
            ], 500);
        }
    }

    public function store(Request $request)
    {
        $validatedData = $request->validate([
            'nombre' => 'required|string|max:255',
            'unidad_id' => 'nullable|exists:unidades,id',
            'largo_total' => 'nullable|numeric',
            'peso_por_metro' => 'nullable|numeric',
            'tipo_producto_id' => 'nullable|exists:tipos_producto,id',
            'producto_color_proveedor' => 'nullable|array',
            'producto_color_proveedor.*.proveedor_id' => 'required|exists:proveedors,id',
            'producto_color_proveedor.*.color_id' => 'required|exists:colores,id',
            'producto_color_proveedor.*.costo' => 'required|numeric|min:0',
            'producto_color_proveedor.*.codigo_proveedor' => 'nullable|string',
            'producto_color_proveedor.*.receta_termopanel_id' => 'nullable|integer',
            'producto_color_proveedor.*.receta_termopanel_numero' => 'nullable|integer|min:1',
        ]);
        $this->validarRecetasDeCombos($validatedData['producto_color_proveedor'] ?? []);

        try {
            $producto = Producto::create([
                'nombre' => $validatedData['nombre'],
                'tipo_producto_id' => $validatedData['tipo_producto_id'] ?? null,
                'unidad_id' => $validatedData['unidad_id'] ?? null,
                'largo_total' => $validatedData['largo_total'] ?? null,
                'peso_por_metro' => $validatedData['peso_por_metro'] ?? null,
                
            ]);

            if (!empty($request->producto_color_proveedor)) {
                foreach ($request->producto_color_proveedor as $combo) {
                    ProductoColorProveedor::create([
                        'producto_id' => $producto->id,
                        'proveedor_id' => $combo['proveedor_id'],
                        'color_id' => $combo['color_id'],
                        'costo' => $combo['costo'],
                        'codigo_proveedor' => $combo['codigo_proveedor'] ?? null,
                        'stock' => 0,
                    ] + $this->recetaDelCombo($combo));
                }
            }

            return response()->json([
                'message' => 'Producto y combinaciones creados exitosamente',
                'data' => $producto
            ], 201);
        } catch (\Exception $e) {
            Log::error('Error al crear producto: ' . $e->getMessage());
            return response()->json([
                'message' => 'Error al crear producto',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function show($id)
    {
        $producto = Producto::with(['coloresPorProveedor.proveedor', 'coloresPorProveedor.color'])->find($id);

        if (!$producto) {
            return response()->json(['message' => 'Producto no encontrado'], 404);
        }

        return response()->json($producto, 200);
    }

    public function update(Request $request, $id)
    {
        $producto = Producto::find($id);

        if (!$producto) {
            return response()->json(['message' => 'Producto no encontrado'], 404);
        }

        $validatedData = $request->validate([
            'nombre' => 'required|string|max:255',
            'unidad_id' => 'nullable|exists:unidades,id',
            'largo_total' => 'nullable|numeric',
            'peso_por_metro' => 'nullable|numeric',
            'tipo_producto_id' => 'nullable|exists:tipos_producto,id',
            'producto_color_proveedor' => 'nullable|array',
            'producto_color_proveedor.*.proveedor_id' => 'required|exists:proveedors,id',
            'producto_color_proveedor.*.color_id' => 'required|exists:colores,id',
            'producto_color_proveedor.*.costo' => 'required|numeric|min:0',
            'producto_color_proveedor.*.codigo_proveedor' => 'nullable|string',
            'producto_color_proveedor.*.receta_termopanel_id' => 'nullable|integer',
            'producto_color_proveedor.*.receta_termopanel_numero' => 'nullable|integer|min:1',
        ]);
        $this->validarRecetasDeCombos($validatedData['producto_color_proveedor'] ?? []);

        try {
            $producto->update([
                'nombre' => $validatedData['nombre'],
                'tipo_producto_id' => $validatedData['tipo_producto_id'] ?? null,
                'unidad_id' => $validatedData['unidad_id'] ?? null,
                'largo_total' => $validatedData['largo_total'] ?? null,
                'peso_por_metro' => $validatedData['peso_por_metro'] ?? null,
                
            ]);

            if (!empty($validatedData['producto_color_proveedor'])) {
                // Obtener IDs de combos existentes para no perder referencias
                $combosExistentes = ProductoColorProveedor::where('producto_id', $producto->id)->get();
                $idsAMantener = [];

                foreach ($validatedData['producto_color_proveedor'] as $combo) {
                    // Buscar si ya existe esta combinación
                    $existente = $combosExistentes->first(function($item) use ($combo) {
                        return $item->proveedor_id == $combo['proveedor_id'] 
                            && $item->color_id == $combo['color_id'];
                    });

                    if ($existente) {
                        // ACTUALIZAR el existente para mantener el ID
                        $existente->update([
                            'costo' => $combo['costo'],
                            'codigo_proveedor' => $combo['codigo_proveedor'] ?? null,
                        ] + $this->recetaDelCombo($combo));
                        $idsAMantener[] = $existente->id;
                    } else {
                        // CREAR nuevo si no existe
                        $nuevo = ProductoColorProveedor::create([
                            'producto_id' => $producto->id,
                            'proveedor_id' => $combo['proveedor_id'],
                            'color_id' => $combo['color_id'],
                            'costo' => $combo['costo'],
                            'codigo_proveedor' => $combo['codigo_proveedor'] ?? null,
                            'stock' => 0,
                        ] + $this->recetaDelCombo($combo));
                        $idsAMantener[] = $nuevo->id;
                    }
                }

                // SOLO eliminar los que ya NO están en la lista
                ProductoColorProveedor::where('producto_id', $producto->id)
                    ->whereNotIn('id', $idsAMantener)
                    ->delete();
            }

            return response()->json([
                'message' => 'Producto actualizado correctamente',
                'data' => $producto
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Error al actualizar producto',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /** Receta de termopanel de una combinación: solo si la pantalla mandó la clave (un cliente viejo no la borra). */
    private function recetaDelCombo(array $combo): array
    {
        if (!array_key_exists('receta_termopanel_id', $combo)) {
            return [];
        }
        $id = $combo['receta_termopanel_id'] ?: null;
        return ['receta_termopanel_id' => $id, 'receta_termopanel_numero' => $id ? ($combo['receta_termopanel_numero'] ?? null) : null];
    }

    /** La receta y la versión elegidas deben existir (las incompletas no se pueden asignar: no tienen costo). */
    private function validarRecetasDeCombos(array $combos): void
    {
        foreach ($combos as $i => $combo) {
            $id = $combo['receta_termopanel_id'] ?? null;
            if (!$id) {
                continue;
            }
            $v = \App\Models\RecetaTermopanelVersion::where('receta_id', $id)->where('numero', $combo['receta_termopanel_numero'] ?? 0)->first();
            if (!$v) {
                throw \Illuminate\Validation\ValidationException::withMessages(["producto_color_proveedor.$i.receta_termopanel_id" => ['La receta o la versión elegida no existe.']]);
            }
            if ($v->estado_total === 'incompleto') {
                throw \Illuminate\Validation\ValidationException::withMessages(["producto_color_proveedor.$i.receta_termopanel_id" => ['Esa versión de la receta está incompleta (no tiene costo): elige otra o complétala en la calculadora.']]);
            }
        }
    }

    public function destroy($id)
    {
        $producto = Producto::find($id);

        if (!$producto) {
            return response()->json([
                'message' => 'Producto no encontrado'
            ], 404);
        }

        try {
            $producto->delete();

            return response()->json([
                'message' => 'Producto eliminado correctamente'
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error al eliminar producto: ' . $e->getMessage());
            return response()->json([
                'message' => 'Error al eliminar producto',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    public function getProveedoresPorProductoYColor($productoId, $colorId)
    {
        $proveedores = \App\Models\ProductoColorProveedor::with('proveedor')
            ->where('producto_id', $productoId)
            ->where('color_id', $colorId)
            ->get();

        return response()->json($proveedores);
    }

    public function perfilesConstructor()
    {
        $perfiles = \Illuminate\Support\Facades\DB::table('producto_color_proveedor as pcp')
            ->join('productos as p', 'p.id', '=', 'pcp.producto_id')
            ->join('colores as c', 'c.id', '=', 'pcp.color_id')
            ->join('proveedors as pr', 'pr.id', '=', 'pcp.proveedor_id')
            ->where('p.tipo_producto_id', 3)
            ->get([
                'pcp.id',
                'p.id as producto_id',
                'p.nombre as producto_nombre',
                'c.id as color_id',
                'c.nombre as color_nombre',
                'pr.id as proveedor_id',
                'pr.nombre as proveedor_nombre',
                'pcp.costo',
            ]);

        return response()->json($perfiles);
    }
}
