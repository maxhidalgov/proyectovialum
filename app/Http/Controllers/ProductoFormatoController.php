<?php

namespace App\Http\Controllers;

use App\Models\CompraItem;
use App\Models\Producto;
use App\Models\ProductoColorProveedor;
use App\Models\ProductoFormato;
use App\Models\Proveedor;
use App\Services\CostoFormatoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Etapa 1 del recetario: normalización de costos de componentes (termopanel).
 *
 * Reglas de seguridad de esta pantalla:
 *  - NUNCA escribe producto_color_proveedor ni lista_precios (no cambia ningún precio que use la app).
 *  - Las compras nuevas NO actualizan nada solas: la ficha solo cambia cuando una persona la edita y la confirma.
 *  - Los productos que se crean aquí quedan con disponible_cotizacion = 0 (no aparecen en cotizaciones).
 */
class ProductoFormatoController extends Controller
{
    private const FORMATOS = ['saco', 'rollo', 'tira', 'envase', 'plancha', 'bolsa', 'caja', 'barra', 'unidad', 'otro'];
    private const ORIGENES = ['manual', 'compra', 'importado'];

    // ── Listado de fichas ────────────────────────────────────────────────────────
    public function index(Request $request)
    {
        $q = ProductoFormato::with(['producto:id,nombre,disponible_cotizacion', 'proveedor:id,nombre', 'color:id,nombre', 'compraItem.compra:id,folio,fecha_emision,nombre_emisor']);

        if ($estado = $request->query('estado')) {
            if ($estado === 'sin_confirmar') {
                $q->where('estado', '!=', 'confirmado');
            } elseif (in_array($estado, ['propuesto', 'dudoso', 'confirmado'], true)) {
                $q->where('estado', $estado);
            }
        }
        if ($pid = $request->query('proveedor_id')) {
            $q->where('proveedor_id', (int) $pid);
        }
        $texto = trim((string) $request->query('q', ''));
        foreach (array_filter(preg_split('/\s+/', $texto)) as $palabra) {
            $q->where(function ($w) use ($palabra) {
                $w->where('codigo_proveedor', 'like', "%$palabra%")
                  ->orWhereHas('producto', fn($p) => $p->where('nombre', 'like', "%$palabra%"))
                  ->orWhereHas('proveedor', fn($p) => $p->where('nombre', 'like', "%$palabra%"));
            });
        }

        $fichas = $q->orderByDesc('id')->limit(300)->get();
        return response()->json(['data' => $fichas->map(fn($f) => $this->fila($f))->values()]);
    }

    // ── Búsqueda de líneas de compra (para normalizar desde una factura) ─────────
    public function compras(Request $request)
    {
        $texto = trim((string) $request->query('q', ''));
        $emisor = trim((string) $request->query('proveedor', ''));
        $soloSinVincular = $request->query('vinculo') === 'sin_vincular';

        if (mb_strlen($texto) < 2 && $emisor === '') {
            return response()->json(['data' => []]);
        }

        $q = CompraItem::query()
            ->join('compras', 'compra_items.compra_id', '=', 'compras.id')
            ->select('compra_items.*', 'compras.folio as c_folio', 'compras.fecha_emision as c_fecha', 'compras.nombre_emisor as c_emisor');

        foreach (array_filter(preg_split('/\s+/', $texto)) as $palabra) {
            $q->where(function ($w) use ($palabra) {
                $w->where('compra_items.nombre', 'like', "%$palabra%")->orWhere('compra_items.codigo', 'like', "%$palabra%");
            });
        }
        if ($emisor !== '') {
            $q->where('compras.nombre_emisor', 'like', "%$emisor%");
        }
        if ($soloSinVincular) {
            $q->whereNotIn('compra_items.id', ProductoFormato::whereNotNull('compra_item_id')->select('compra_item_id'));
        }

        $lineas = $q->orderByDesc('compras.fecha_emision')->orderByDesc('compra_items.id')->limit(150)->get();
        $vinculos = ProductoFormato::whereIn('compra_item_id', $lineas->pluck('id'))->get(['id', 'compra_item_id', 'estado'])->groupBy('compra_item_id');

        $data = $lineas->map(function ($l) use ($vinculos) {
            $cant = (float) $l->cantidad;
            $total = (float) $l->total_linea;
            $factorDesc = 1 - (float) $l->descuento / 100;
            $neto = (float) $l->precio_unitario * $factorDesc;
            $esperado = $cant * $neto;
            // El precio unitario de la factura viene como entero (redondeado/truncado); el valor exacto por unidad
            // sale de total_linea ÷ cantidad. precio_lista_exacto = ese neto antes del descuento de línea.
            $netoExacto = ($cant > 0 && $total > 0) ? $total / $cant : null;
            $listaExacto = ($netoExacto !== null && $factorDesc > 0) ? round($netoExacto / $factorDesc, 4) : null;
            return [
                'compra_item_id'     => $l->id,
                'folio'              => $l->c_folio,
                'fecha'              => $l->c_fecha ? substr((string) $l->c_fecha, 0, 10) : null,
                'proveedor_emisor'   => $l->c_emisor,
                'codigo'             => $l->codigo,
                'nombre'             => $l->nombre,
                'cantidad'           => (float) $l->cantidad,
                'unidad_texto'       => $l->unidad,
                'precio_lista'       => (float) $l->precio_unitario,   // precio unitario de la factura, antes del descuento de línea
                'descuento_pct'      => (float) $l->descuento,
                'precio_neto'        => $neto,                          // P.U. entero de la factura × (1 − desc.): aproximado
                'precio_neto_exacto' => $netoExacto,                    // total_linea ÷ cantidad: el neto real por unidad (ya con el descuento)
                'precio_lista_exacto' => $listaExacto,                  // neto exacto antes del descuento de línea (para prellenar la ficha)
                'total_linea'        => $total,
                // Verificación: ¿el total de la línea ya incluye el descuento? Tolera la diferencia de truncar el P.U. a entero
                // (hasta 1 peso por unidad). Si no coincide, probablemente el descuento no está en el total: revisar la factura.
                'total_incluye_descuento' => abs($esperado - $total) <= $cant * $factorDesc + 1,
                'fichas'             => ($vinculos[$l->id] ?? collect())->map(fn($f) => ['id' => $f->id, 'estado' => $f->estado])->values(),
            ];
        })->values();

        return response()->json(['data' => $data]);
    }

    // ── Búsqueda de productos del catálogo (incluye los no disponibles en cotizaciones) ─
    public function productos(Request $request)
    {
        $texto = trim((string) $request->query('q', ''));
        $q = Producto::query()->select('id', 'nombre', 'disponible_cotizacion');
        foreach (array_filter(preg_split('/\s+/', $texto)) as $palabra) {
            $q->where('nombre', 'like', "%$palabra%");
        }
        return response()->json(['data' => $q->orderBy('nombre')->limit(40)->get()]);
    }

    // ── Crear ficha ──────────────────────────────────────────────────────────────
    public function store(Request $request)
    {
        $datos = $this->validar($request, null);

        $ficha = DB::transaction(function () use ($request, $datos) {
            $productoId = $datos['producto_id'] ?? null;
            if (!$productoId) {
                $p = new Producto(['nombre' => trim($datos['producto_nuevo']['nombre']), 'tipo_producto_id' => $datos['producto_nuevo']['tipo_producto_id'] ?? null]);
                $p->disponible_cotizacion = false;   // un componente nuevo NO queda disponible en cotizaciones
                $p->save();
                $productoId = $p->id;
            }

            $proveedorId = $datos['proveedor_id'] ?? null;
            if (!$proveedorId && !empty($datos['proveedor_nuevo']['nombre'])) {
                $nombre = trim($datos['proveedor_nuevo']['nombre']);
                $clave = self::claveProveedor($nombre);
                $existente = $clave === '' ? null : Proveedor::select('id', 'nombre')->get()->first(fn($p) => self::claveProveedor($p->nombre) === $clave);
                $proveedorId = $existente?->id ?? Proveedor::create(['nombre' => $nombre])->id;
            }

            if (ProductoFormato::where('producto_id', $productoId)->where('proveedor_id', $proveedorId)->where('color_id', $datos['color_id'] ?? null)->exists()) {
                throw ValidationException::withMessages(['producto_id' => ['Ya existe una ficha para este producto, proveedor y color. Edítala en lugar de crear otra.']]);
            }

            return ProductoFormato::create($this->camposFicha($datos) + [
                'producto_id'  => $productoId,
                'proveedor_id' => $proveedorId,
                'estado'       => 'propuesto',          // nunca se crea confirmada
                'creado_por'   => $request->user()?->id,
            ]);
        });

        return response()->json(['data' => $this->fila($ficha->load(['producto', 'proveedor', 'color', 'compraItem.compra']))], 201);
    }

    // ── Editar ficha (si cambia algo que afecta el costo, vuelve a "propuesto" y hay que confirmar de nuevo) ──
    public function update(Request $request, int $id)
    {
        $ficha = ProductoFormato::findOrFail($id);
        $datos = $this->validar($request, $ficha);

        DB::transaction(function () use ($ficha, $datos) {
            $nuevos = $this->camposFicha($datos) + ['proveedor_id' => $datos['proveedor_id'] ?? $ficha->proveedor_id];
            $ficha->fill($nuevos);
            if ($ficha->estado === 'confirmado' && $ficha->isDirty(ProductoFormato::CAMPOS_DE_COSTO)) {
                $ficha->estado = 'propuesto';
                $ficha->confirmado_por = null;
                $ficha->confirmado_at = null;
            }
            $ficha->save();
        });

        return response()->json(['data' => $this->fila($ficha->fresh(['producto', 'proveedor', 'color', 'compraItem.compra']))]);
    }

    // ── Confirmar (solo una persona; nunca automático) ───────────────────────────
    public function confirmar(Request $request, int $id)
    {
        $ficha = ProductoFormato::findOrFail($id);
        $calc = $ficha->calculo();
        if (!$calc) {
            throw ValidationException::withMessages(['estado' => ['Faltan datos para calcular el costo por unidad de consumo.']]);
        }
        if ($ficha->precioNeto() <= 0) {
            throw ValidationException::withMessages(['precio_ingresado' => ['No se puede confirmar con precio cero.']]);
        }
        $ficha->update(['estado' => 'confirmado', 'confirmado_por' => $request->user()?->id, 'confirmado_at' => now()]);
        return response()->json(['data' => $this->fila($ficha->fresh(['producto', 'proveedor', 'color', 'compraItem.compra']))]);
    }

    public function dudoso(Request $request, int $id)
    {
        $ficha = ProductoFormato::findOrFail($id);
        $ficha->update(['estado' => 'dudoso', 'confirmado_por' => null, 'confirmado_at' => null, 'nota' => $request->input('nota', $ficha->nota)]);
        return response()->json(['data' => $this->fila($ficha->fresh(['producto', 'proveedor', 'color', 'compraItem.compra']))]);
    }

    public function destroy(int $id)
    {
        $ficha = ProductoFormato::findOrFail($id);
        if ($ficha->estado === 'confirmado') {
            return response()->json(['message' => 'No se puede eliminar una ficha confirmada. Márcala como dudosa o edítala.'], 422);
        }
        $ficha->delete();   // solo la ficha: el producto y los precios del catálogo no se tocan
        return response()->json(['ok' => true]);
    }

    // ── Validación ───────────────────────────────────────────────────────────────
    private function validar(Request $request, ?ProductoFormato $actual): array
    {
        $reglas = [
            'producto_id'                 => [$actual ? 'nullable' : 'nullable', 'integer', 'exists:productos,id'],
            'producto_nuevo.nombre'       => ['nullable', 'string', 'max:255'],
            'producto_nuevo.tipo_producto_id' => ['nullable', 'integer', 'exists:tipos_producto,id'],
            'proveedor_id'                => ['nullable', 'integer', 'exists:proveedors,id'],
            'proveedor_nuevo.nombre'      => ['nullable', 'string', 'max:255'],
            'color_id'                    => ['nullable', 'integer', 'exists:colores,id'],
            'codigo_proveedor'            => ['nullable', 'string', 'max:255'],
            'formato'                     => ['required', 'in:' . implode(',', self::FORMATOS)],
            'modo_precio'                 => ['required', 'in:' . implode(',', CostoFormatoService::MODOS)],
            'contenido'                   => ['nullable', 'numeric'],
            'unidad_contenido'            => ['nullable', 'in:' . implode(',', CostoFormatoService::UNIDADES)],
            'unidad_consumo'              => ['required', 'in:' . implode(',', CostoFormatoService::UNIDADES)],
            'precio_ingresado'            => ['required', 'numeric', 'min:0'],
            'precio_con_iva'              => ['nullable', 'boolean'],
            'descuento_pct'               => ['nullable', 'numeric', 'min:0', 'lt:100'],
            'origen'                      => ['nullable', 'in:' . implode(',', self::ORIGENES)],
            'compra_item_id'              => ['nullable', 'integer', 'exists:compra_items,id'],
            'nota'                        => ['nullable', 'string', 'max:2000'],
        ];
        $datos = Validator::make($request->all(), $reglas)->validate();

        if (!$actual && empty($datos['producto_id']) && empty($datos['producto_nuevo']['nombre'] ?? null)) {
            throw ValidationException::withMessages(['producto_id' => ['Elige un producto existente o escribe el nombre del producto nuevo.']]);
        }

        // Coherencia de unidades y contenido (mismas reglas que el cálculo)
        $modo = $datos['modo_precio'];
        $contenido = isset($datos['contenido']) && $datos['contenido'] !== '' ? (float) $datos['contenido'] : null;
        try {
            if ($modo === 'por_formato') {
                CostoFormatoService::costoUnitario($modo, 1.0, $contenido, $datos['unidad_contenido'] ?? null, $datos['unidad_consumo']);
            } elseif ($contenido !== null && $contenido <= 0) {
                throw new \InvalidArgumentException('El contenido, si se informa, debe ser mayor que cero.');
            }
            CostoFormatoService::precioNeto((float) $datos['precio_ingresado'], (bool) ($datos['precio_con_iva'] ?? false), (float) ($datos['descuento_pct'] ?? 0));
        } catch (\InvalidArgumentException $e) {
            $campo = str_contains($e->getMessage(), 'contenido') ? 'contenido' : (str_contains($e->getMessage(), 'unidad') || str_contains($e->getMessage(), 'convertir') ? 'unidad_consumo' : 'precio_ingresado');
            throw ValidationException::withMessages([$campo => [$e->getMessage()]]);
        }

        if (($datos['origen'] ?? 'manual') === 'compra' && empty($datos['compra_item_id'])) {
            throw ValidationException::withMessages(['compra_item_id' => ['El origen "compra" requiere elegir la línea de compra.']]);
        }

        return $datos;
    }

    /** Campos de la ficha ya validados (factor derivado de las unidades; nunca escrito a mano). */
    private function camposFicha(array $d): array
    {
        $modo = $d['modo_precio'];
        $factor = null;
        if ($modo === 'por_formato') {
            $factor = CostoFormatoService::factor($d['unidad_contenido'], $d['unidad_consumo']);
        }
        $fecha = null;
        if (!empty($d['compra_item_id'])) {
            $fecha = optional(CompraItem::with('compra:id,fecha_emision')->find($d['compra_item_id'])?->compra)->fecha_emision;
        }
        return [
            'color_id'         => $d['color_id'] ?? null,
            'codigo_proveedor' => $d['codigo_proveedor'] ?? null,
            'formato'          => $d['formato'],
            'modo_precio'      => $modo,
            'contenido'        => isset($d['contenido']) && $d['contenido'] !== '' ? $d['contenido'] : null,
            'unidad_contenido' => $d['unidad_contenido'] ?? null,
            'unidad_consumo'   => $d['unidad_consumo'],
            'factor'           => $factor,
            'precio_ingresado' => $d['precio_ingresado'],
            'precio_con_iva'   => (bool) ($d['precio_con_iva'] ?? false),
            'descuento_pct'    => $d['descuento_pct'] ?? 0,
            'origen'           => $d['origen'] ?? 'manual',
            'compra_item_id'   => $d['compra_item_id'] ?? null,
            'fecha_precio'     => $fecha ? substr((string) $fecha, 0, 10) : null,
            'nota'             => $d['nota'] ?? null,
        ];
    }

    // ── Presentación ─────────────────────────────────────────────────────────────
    private function fila(ProductoFormato $f): array
    {
        $calc = $f->calculo();
        $neto = null;
        try { $neto = $f->precioNeto(); } catch (\InvalidArgumentException $e) {}

        return [
            'id'               => $f->id,
            'producto'         => $f->producto ? ['id' => $f->producto->id, 'nombre' => $f->producto->nombre, 'disponible_cotizacion' => (bool) $f->producto->disponible_cotizacion] : null,
            'proveedor'        => $f->proveedor ? ['id' => $f->proveedor->id, 'nombre' => $f->proveedor->nombre] : null,
            'color'            => $f->color ? ['id' => $f->color->id, 'nombre' => $f->color->nombre] : null,
            'codigo_proveedor' => $f->codigo_proveedor,
            'formato'          => $f->formato,
            'modo_precio'      => $f->modo_precio,
            'contenido'        => $f->contenido !== null ? (float) $f->contenido : null,
            'unidad_contenido' => $f->unidad_contenido,
            'unidad_consumo'   => $f->unidad_consumo,
            'factor'           => $f->factor !== null ? (float) $f->factor : null,
            'precio_ingresado' => (float) $f->precio_ingresado,
            'precio_con_iva'   => (bool) $f->precio_con_iva,
            'descuento_pct'    => (float) $f->descuento_pct,
            'precio_neto'      => $neto,
            'costo_unitario'   => $calc['costo_unitario'] ?? null,   // sin redondear
            'origen'           => $f->origen,
            'compra'           => $f->compraItem ? [
                'compra_item_id' => $f->compraItem->id, 'nombre_linea' => $f->compraItem->nombre,
                'folio' => $f->compraItem->compra?->folio, 'fecha' => $f->compraItem->compra?->fecha_emision ? substr((string) $f->compraItem->compra->fecha_emision, 0, 10) : null,
                'emisor' => $f->compraItem->compra?->nombre_emisor, 'unidad_texto' => $f->compraItem->unidad, 'cantidad' => (float) $f->compraItem->cantidad,
            ] : null,
            'fecha_precio'     => $f->fecha_precio ? substr((string) $f->fecha_precio, 0, 10) : null,
            'estado'           => $f->estado,
            'nota'             => $f->nota,
            'confirmado_at'    => $f->confirmado_at?->toDateTimeString(),
            'completo'         => $calc !== null,
            'alertas'          => $this->alertas($f),
        ];
    }

    private function alertas(ProductoFormato $f): array
    {
        $a = [];
        if ($f->estado === 'dudoso') {
            $a[] = ['tipo' => 'dudoso', 'texto' => 'Marcada como dudosa' . ($f->nota ? ': ' . $f->nota : '') . '.'];
        } elseif ($f->estado !== 'confirmado') {
            $a[] = ['tipo' => 'sin_confirmar', 'texto' => 'Pendiente de tu confirmación: no se usa en ningún cálculo.'];
        }
        if ((float) $f->descuento_pct > 0) {
            $a[] = ['tipo' => 'descuento', 'texto' => 'El costo usa un descuento de ' . rtrim(rtrim(number_format((float) $f->descuento_pct, 2, '.', ''), '0'), '.') . ' %. Confirma que se obtiene siempre.'];
        }
        if ($f->precio_con_iva) {
            $a[] = ['tipo' => 'iva', 'texto' => 'El precio ingresado incluía IVA; el costo usa el neto (sin IVA).'];
        }
        if ($f->modo_precio === 'ya_por_unidad' && $f->contenido !== null) {
            $a[] = ['tipo' => 'envase_referencia', 'texto' => 'El precio ya es por ' . $f->unidad_consumo . ': el contenido del envase es solo referencia y NO se divide.'];
        }

        $pcp = ProductoColorProveedor::where('producto_id', $f->producto_id)->whereNotNull('costo')->where('costo', '>', 0)->first();
        if ($pcp) {
            $a[] = ['tipo' => 'catalogo_con_precio', 'texto' => 'El producto ya tiene un precio en el catálogo ($' . number_format($pcp->costo, 0, ',', '.') . '). Esta ficha NO lo modifica.'];
        }

        // Compra posterior con otro precio: solo avisa, jamás actualiza.
        if ($f->compra_item_id && $f->compraItem && $f->compraItem->codigo) {
            $base = $f->compraItem;
            $netoBase = (float) $base->precio_unitario * (1 - (float) $base->descuento / 100);
            $fechaBase = $base->compra?->fecha_emision;
            $posterior = CompraItem::join('compras', 'compras.id', '=', 'compra_items.compra_id')
                ->where('compra_items.codigo', $base->codigo)
                ->where('compra_items.id', '!=', $base->id)
                ->when($fechaBase, fn($q) => $q->where('compras.fecha_emision', '>', $fechaBase))
                ->orderByDesc('compras.fecha_emision')
                ->first(['compra_items.precio_unitario', 'compra_items.descuento', 'compras.folio', 'compras.fecha_emision']);
            if ($posterior) {
                $netoNuevo = (float) $posterior->precio_unitario * (1 - (float) $posterior->descuento / 100);
                if ($netoBase > 0 && abs($netoNuevo - $netoBase) / $netoBase > 0.005) {
                    $a[] = ['tipo' => 'compra_posterior', 'texto' => 'Hay una compra posterior (folio ' . $posterior->folio . ', ' . substr((string) $posterior->fecha_emision, 0, 10) . ') con precio neto $' . number_format($netoNuevo, 2, ',', '.') . ' por unidad de compra; esta ficha usa $' . number_format($netoBase, 2, ',', '.') . '. No se cambió nada: revísala y edítala si corresponde.'];
                }
            }
        }
        return $a;
    }

    /** Nombre de proveedor comparable: sin tildes, mayúsculas, puntuación ni sufijos societarios (SpA, Ltda, S.A., EIRL…). */
    public static function claveProveedor(string $nombre): string
    {
        $n = mb_strtolower(trim($nombre));
        $n = strtr($n, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        $n = preg_replace('/[^a-z0-9 ]+/', ' ', $n);
        $n = preg_replace('/\b(spa|ltda|limitada|sa|eirl|sociedad anonima|s a|s p a)\b/', ' ', $n);
        return trim(preg_replace('/\s+/', ' ', $n));
    }
}
