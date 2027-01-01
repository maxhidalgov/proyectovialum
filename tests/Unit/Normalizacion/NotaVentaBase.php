<?php

namespace Tests\Unit\Normalizacion;

use App\Http\Controllers\VentaExpressController;
use App\Models\Cotizacion;
use App\Models\OrdenTermopanel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Venta Express → Nota de venta: cotización aprobada de respaldo, con pagos opcionales, stock y órdenes de termopanel. */
abstract class NotaVentaBase extends NormalizacionTestCase
{
    protected int $clienteId;
    protected int $pcpPropio;
    protected int $pcpDigosa;
    protected int $productoStock;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('colores')->insert(['id' => 3, 'nombre' => 'Sin Color']);

        Schema::create('clientes', function ($t) {
            $t->id(); $t->string('razon_social')->nullable(); $t->string('first_name')->nullable(); $t->string('last_name')->nullable(); $t->unsignedBigInteger('bsale_id')->nullable(); $t->timestamps();
        });
        Schema::create('cliente_contactos', function ($t) {
            $t->id(); $t->unsignedBigInteger('cliente_id'); $t->string('nombre')->nullable(); $t->timestamps();
        });
        Schema::create('estados_cotizacion', function ($t) {
            $t->id(); $t->string('nombre'); $t->timestamps();
        });
        Schema::create('cotizaciones', function ($t) {
            $t->id();
            $t->unsignedBigInteger('cliente_id')->nullable(); $t->unsignedBigInteger('contacto_id')->nullable(); $t->string('contacto_nombre')->nullable();
            $t->unsignedBigInteger('vendedor_id')->nullable(); $t->date('fecha')->nullable(); $t->unsignedBigInteger('estado_cotizacion_id')->nullable();
            $t->text('observaciones')->nullable(); $t->decimal('total', 14, 2)->default(0); $t->string('public_token')->nullable();
            $t->string('estado_produccion')->nullable(); $t->timestamps();
        });
        Schema::create('cotizacion_detalles', function ($t) {
            $t->id(); $t->unsignedBigInteger('cotizacion_id'); $t->unsignedBigInteger('producto_id')->nullable(); $t->string('tipo_item')->nullable();
            $t->unsignedBigInteger('producto_lista_id')->nullable(); $t->unsignedBigInteger('lista_precio_id')->nullable(); $t->string('descripcion')->nullable();
            $t->decimal('cantidad', 12, 2)->default(0); $t->decimal('precio_unitario', 14, 2)->default(0); $t->decimal('total', 14, 2)->default(0);
            $t->boolean('esVidrio')->default(false); $t->decimal('ancho_mm', 10, 2)->nullable(); $t->decimal('alto_mm', 10, 2)->nullable();
            $t->decimal('m2', 12, 4)->nullable(); $t->boolean('pulido')->default(false);
            $t->text('winperfil_grafico')->nullable(); $t->text('winperfil_grafico_png')->nullable(); $t->timestamps();
        });
        Schema::create('ingresos_manuales', function ($t) {
            $t->id(); $t->date('fecha')->nullable(); $t->string('descripcion')->nullable(); $t->decimal('monto', 14, 2)->default(0);
            $t->string('categoria')->nullable(); $t->text('notas')->nullable(); $t->unsignedBigInteger('transbank_transaccion_id')->nullable();
            $t->unsignedBigInteger('cotizacion_id')->nullable(); $t->timestamps();
        });
        Schema::create('documentos_facturacion', function ($t) {
            $t->id(); $t->unsignedBigInteger('cotizacion_id')->nullable(); $t->string('tipo')->nullable(); $t->decimal('porcentaje', 8, 2)->nullable();
            $t->decimal('monto', 14, 2)->default(0); $t->decimal('neto', 14, 2)->nullable(); $t->string('estado')->nullable();
            $t->unsignedBigInteger('id_documento_bsale')->nullable(); $t->string('numero_documento_bsale')->nullable(); $t->string('url_pdf_bsale')->nullable();
            $t->date('fecha_emision')->nullable(); $t->text('nota')->nullable(); $t->integer('tipo_documento_bsale_id')->nullable(); $t->string('forma_pago')->nullable();
            $t->unsignedBigInteger('cliente_id')->nullable(); $t->string('bsale_cliente_rut')->nullable(); $t->string('bsale_cliente_nombre')->nullable();
            $t->string('nro_comprobante_transbank')->nullable(); $t->boolean('pagado_con_tarjeta')->default(false); $t->integer('payment_type_id')->nullable(); $t->timestamps();
        });
        Schema::create('documento_items', function ($t) {
            $t->id(); $t->unsignedBigInteger('documento_facturacion_id'); $t->unsignedBigInteger('producto_id')->nullable(); $t->string('nombre')->nullable();
            $t->decimal('cantidad', 12, 4)->default(0); $t->integer('precio_unitario')->default(0); $t->decimal('descuento', 8, 2)->default(0); $t->integer('total_neto')->default(0);
            $t->boolean('es_vidrio')->default(false); $t->integer('ancho')->nullable(); $t->integer('alto')->nullable(); $t->integer('piezas')->nullable(); $t->boolean('pulido')->default(false); $t->timestamps();
        });
        Schema::create('movimientos_bancarios', function ($t) {
            $t->id(); $t->decimal('monto', 14, 2); $t->string('tipo', 1)->default('C'); $t->boolean('conciliado')->default(false); $t->timestamps();
        });
        Schema::create('venta_movimiento', function ($t) {
            $t->id(); $t->unsignedBigInteger('venta_id'); $t->unsignedBigInteger('movimiento_id'); $t->decimal('monto', 12, 2); $t->timestamps();
        });
        Schema::create('ingreso_movimiento', function ($t) {
            $t->id(); $t->unsignedBigInteger('ingreso_id'); $t->unsignedBigInteger('movimiento_id'); $t->decimal('monto', 12, 2); $t->timestamps();
        });
        (include base_path('database/migrations/2026_10_22_100000_create_cotizacion_pagos_table.php'))->up();
        (include base_path('database/migrations/2026_07_23_120100_create_inventario_movimientos_table.php'))->up();
        (include base_path('database/migrations/2026_12_22_100000_create_ordenes_termopanel_table.php'))->up();
        (include base_path('database/migrations/2026_12_21_100000_add_receta_termopanel_to_producto_color_proveedor.php'))->up();
        (include base_path('database/migrations/2026_12_31_200000_ordenes_termopanel_documento_facturacion.php'))->up();
        (include base_path('database/migrations/2027_01_01_100000_cotizaciones_es_nota_venta.php'))->up();

        DB::table('estados_cotizacion')->insert([['id' => 1, 'nombre' => 'Evaluación'], ['id' => 2, 'nombre' => 'Aprobada']]);
        $this->clienteId = DB::table('clientes')->insertGetId(['razon_social' => 'Juanito SpA']);

        $dig  = DB::table('proveedors')->insertGetId(['nombre' => 'Digosa']);
        $vial = DB::table('proveedors')->insertGetId(['nombre' => 'Vialum']);
        $tp   = DB::table('productos')->insertGetId(['nombre' => 'Termopanel 4+10+4']);
        $this->pcpPropio = DB::table('producto_color_proveedor')->insertGetId(['producto_id' => $tp, 'proveedor_id' => $vial, 'color_id' => 3, 'costo' => 28000, 'receta_termopanel_id' => 1, 'receta_termopanel_numero' => 3]);
        $this->pcpDigosa = DB::table('producto_color_proveedor')->insertGetId(['producto_id' => $tp, 'proveedor_id' => $dig, 'color_id' => 3, 'costo' => 42800]);

        if (!Schema::hasColumn('productos', 'controla_stock')) {
            Schema::table('productos', fn ($t) => $t->boolean('controla_stock')->default(false));
        }
        $this->productoStock = DB::table('productos')->insertGetId(['nombre' => 'Silicona', 'controla_stock' => 1]);
    }

    protected function crear(array $extra = [], array $items = null)
    {
        $items ??= [['nombre' => 'Silicona', 'cantidad' => 2, 'precio' => 10000, 'producto_id' => $this->productoStock]];   // neto 20.000 → bruto 23.800
        $payload = array_merge(['cliente_id' => $this->clienteId, 'items' => $items], $extra);

        return app(VentaExpressController::class)->guardarNotaVenta(Request::create('/api/venta-express/nota-venta', 'POST', $payload));
    }
}
