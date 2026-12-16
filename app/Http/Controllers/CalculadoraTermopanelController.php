<?php

namespace App\Http\Controllers;

use App\Models\ProductoColorProveedor;
use App\Models\ProductoFormato;
use App\Services\CalculadoraTermopanelService;
use App\Services\ConsumoTermopanelService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Calculadora de termopanel fabricado (etapa 2). SOLO LECTURA: no escribe en ninguna tabla,
 * no crea productos ni fichas y no se conecta a cotizaciones ni al cálculo de ventanas.
 * Los precios salen de fichas de normalización CONFIRMADAS o del catálogo (producto_color_proveedor, sin modificarlo).
 */
class CalculadoraTermopanelController extends Controller
{
    /** Unidad de consumo equivalente a la unidad del producto del catálogo. */
    private const UNIDAD_CATALOGO = ['m2' => 'm2', 'metro' => 'm', 'unidad' => 'unidad'];

    public function opciones()
    {
        $fichas = ProductoFormato::with(['producto:id,nombre', 'proveedor:id,nombre'])->orderBy('id')->get()->map(function ($f) {
            $calc = $f->calculo();
            return [
                'id'             => $f->id,
                'nombre'         => trim(($f->producto?->nombre ?? '?') . ' · ' . ($f->proveedor?->nombre ?? 'sin proveedor')),
                'unidad_consumo' => $f->unidad_consumo,
                'costo_unitario' => $calc['costo_unitario'] ?? null,
                'estado'         => $f->estado,
                'usable'         => $f->estado === 'confirmado' && $calc !== null,
            ];
        })->values();

        $cristales = ProductoColorProveedor::query()
            ->join('productos', 'productos.id', '=', 'producto_color_proveedor.producto_id')
            ->join('tipos_producto', 'tipos_producto.id', '=', 'productos.tipo_producto_id')
            ->leftJoin('unidades', 'unidades.id', '=', 'productos.unidad_id')
            ->leftJoin('proveedors', 'proveedors.id', '=', 'producto_color_proveedor.proveedor_id')
            ->where('tipos_producto.nombre', 'like', 'Vidrio%')
            ->where('unidades.nombre', 'm2')
            ->where('producto_color_proveedor.costo', '>', 0)
            ->orderBy('productos.nombre')
            ->get(['producto_color_proveedor.id as pcp_id', 'productos.nombre as producto', 'proveedors.nombre as proveedor', 'producto_color_proveedor.costo'])
            ->map(fn($r) => ['id' => $r->pcp_id, 'nombre' => $r->producto . ' · ' . ($r->proveedor ?? 'sin proveedor'), 'costo_unitario' => (float) $r->costo, 'unidad_costo' => 'm2'])
            ->values();

        return response()->json([
            'receta_base' => CalculadoraTermopanelService::recetaBase(),
            'fichas'      => $fichas,
            'cristales'   => $cristales,
            'formas'      => ConsumoTermopanelService::PARAMETROS,
        ]);
    }

    /** Reglas de validación del cálculo (se reutilizan al guardar una receta). */
    public static function reglasCalculo(): array
    {
        return [
            'ancho_mm'                 => ['required', 'numeric', 'gt:0', 'max:10000'],
            'alto_mm'                  => ['required', 'numeric', 'gt:0', 'max:10000'],
            'componentes'              => ['required', 'array', 'min:1', 'max:30'],
            'componentes.*.clave'      => ['required', 'string', 'max:40'],
            'componentes.*.etiqueta'   => ['nullable', 'string', 'max:80'],
            'componentes.*.forma'      => ['required', 'in:' . implode(',', ConsumoTermopanelService::FORMAS)],
            'componentes.*.params'     => ['nullable', 'array'],
            'componentes.*.estados'    => ['nullable', 'array'],
            'componentes.*.fuente'     => ['nullable', 'array'],
            'componentes.*.fuente.tipo' => ['nullable', 'in:ficha,catalogo'],
            'componentes.*.fuente.id'  => ['nullable', 'integer'],
        ];
    }

    public function calcular(Request $request)
    {
        return response()->json(['data' => $this->calcularDatos($request->validate(self::reglasCalculo()))]);
    }

    /** Calcula con los precios de hoy a partir de datos ya validados (no escribe nada). */
    public function calcularDatos(array $datos): array
    {
        $componentes = [];
        foreach ($datos['componentes'] as $c) {
            $c['fuente'] = $this->resolverFuente($c['fuente'] ?? null);
            $componentes[] = $c;
        }

        try {
            return CalculadoraTermopanelService::calcular((float) $datos['ancho_mm'], (float) $datos['alto_mm'], $componentes);
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['ancho_mm' => [$e->getMessage()]]);
        }
    }

    /** Busca la fuente de precio (solo lectura). */
    private function resolverFuente(?array $f): ?array
    {
        if (!$f || empty($f['tipo']) || empty($f['id'])) {
            return null;
        }

        if ($f['tipo'] === 'ficha') {
            $ficha = ProductoFormato::with(['producto:id,nombre', 'proveedor:id,nombre'])->find($f['id']);
            if (!$ficha) {
                return ['tipo' => 'ficha', 'id' => $f['id'], 'usable' => false, 'motivo' => "La ficha #{$f['id']} no existe."];
            }
            $calc = $ficha->calculo();
            $usable = $ficha->estado === 'confirmado' && $calc !== null;
            return [
                'tipo' => 'ficha', 'id' => $ficha->id, 'nombre' => $ficha->producto?->nombre, 'proveedor' => $ficha->proveedor?->nombre,
                'costo_unitario' => $calc['costo_unitario'] ?? null, 'unidad_costo' => $ficha->unidad_consumo, 'usable' => $usable,
                'motivo' => $usable ? null : "La ficha #{$ficha->id} está {$ficha->estado}: solo se usan fichas confirmadas.",
            ];
        }

        $pcp = ProductoColorProveedor::with(['producto.unidad', 'proveedor:id,nombre'])->find($f['id']);
        if (!$pcp) {
            return ['tipo' => 'catalogo', 'id' => $f['id'], 'usable' => false, 'motivo' => "El producto del catálogo #{$f['id']} no existe."];
        }
        $unidad = self::UNIDAD_CATALOGO[$pcp->producto?->unidad?->nombre ?? ''] ?? null;
        $usable = $unidad !== null && (float) $pcp->costo > 0;
        return [
            'tipo' => 'catalogo', 'id' => $pcp->id, 'nombre' => $pcp->producto?->nombre, 'proveedor' => $pcp->proveedor?->nombre,
            'costo_unitario' => (float) $pcp->costo, 'unidad_costo' => $unidad, 'usable' => $usable,
            'motivo' => $usable ? null : 'Este producto del catálogo no tiene precio por m², m o unidad (por ejemplo, viene por barra).',
        ];
    }
}
