<?php

namespace App\Models;

use App\Services\CostoFormatoService;
use Illuminate\Database\Eloquent\Model;

/**
 * Ficha de normalización de un componente comprado a un proveedor (formato, contenido, unidad de consumo, precio).
 * No modifica producto_color_proveedor.costo: el precio de esta ficha vive aquí, con decimales.
 */
class ProductoFormato extends Model
{
    protected $table = 'producto_formatos';

    protected $fillable = [
        'producto_id', 'proveedor_id', 'color_id', 'codigo_proveedor',
        'formato', 'modo_precio', 'contenido', 'unidad_contenido', 'unidad_consumo', 'factor',
        'precio_ingresado', 'precio_con_iva', 'descuento_pct',
        'origen', 'compra_item_id', 'fecha_precio',
        'estado', 'nota', 'creado_por', 'confirmado_por', 'confirmado_at',
    ];

    protected $casts = [
        'precio_con_iva' => 'boolean',
        'confirmado_at'  => 'datetime',
    ];

    /** Campos que, si cambian, obligan a confirmar de nuevo. */
    public const CAMPOS_DE_COSTO = [
        'producto_id', 'proveedor_id', 'color_id', 'modo_precio', 'contenido', 'unidad_contenido', 'unidad_consumo',
        'precio_ingresado', 'precio_con_iva', 'descuento_pct',
    ];

    public function producto()
    {
        return $this->belongsTo(Producto::class);
    }

    public function proveedor()
    {
        return $this->belongsTo(Proveedor::class);
    }

    public function color()
    {
        return $this->belongsTo(Color::class);
    }

    public function compraItem()
    {
        return $this->belongsTo(CompraItem::class);
    }

    /** Precio neto (sin IVA, con descuento), con decimales. */
    public function precioNeto(): float
    {
        return CostoFormatoService::precioNeto((float) $this->precio_ingresado, (bool) $this->precio_con_iva, (float) $this->descuento_pct);
    }

    /** @return array{costo_unitario: float, factor: ?float, dividido: bool}|null null si los datos no alcanzan para calcular */
    public function calculo(): ?array
    {
        try {
            return CostoFormatoService::costoUnitario(
                $this->modo_precio,
                $this->precioNeto(),
                $this->contenido !== null ? (float) $this->contenido : null,
                $this->unidad_contenido,
                $this->unidad_consumo
            );
        } catch (\InvalidArgumentException $e) {
            return null;
        }
    }
}
