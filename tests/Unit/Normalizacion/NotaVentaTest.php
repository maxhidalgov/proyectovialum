<?php

namespace Tests\Unit\Normalizacion;

use App\Http\Controllers\VentaExpressController;
use App\Models\Cotizacion;
use App\Models\OrdenTermopanel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Venta Express → Nota de venta: cotización aprobada de respaldo, con pagos opcionales, stock y órdenes de termopanel. */
class NotaVentaTest extends NormalizacionTestCase
{
    private int $clienteId;
    private int $pcpPropio;
    private int $pcpDigosa;
    private int $productoStock;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('colores')->insert(['id' => 3, 'nombre' => 'Sin Color']);

        Schema::create('clientes', function ($t) {
            $t->id(); $t->string('razon_social')->nullable(); $t->string('first_name')->nullable(); $t->string('last_name')->nullable(); $t->timestamps();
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

    private function crear(array $extra = [], array $items = null)
    {
        $items ??= [['nombre' => 'Silicona', 'cantidad' => 2, 'precio' => 10000, 'producto_id' => $this->productoStock]];   // neto 20.000 → bruto 23.800
        $payload = array_merge(['cliente_id' => $this->clienteId, 'items' => $items], $extra);

        return app(VentaExpressController::class)->guardarNotaVenta(Request::create('/api/venta-express/nota-venta', 'POST', $payload));
    }

    public function test_crea_la_nota_como_cotizacion_aprobada_y_sin_pagos_queda_por_cobrar(): void
    {
        $r = $this->crear();
        $d = $r->getData(true);

        $this->assertSame(200, $r->getStatusCode());
        $this->assertTrue($d['success']);
        $this->assertSame('NV-' . $d['cotizacion_id'], $d['folio']);
        $this->assertEquals(23800, $d['total']);
        $this->assertEquals(0, $d['pagado']);
        $this->assertEquals(23800, $d['por_cobrar']);

        $c = Cotizacion::findOrFail($d['cotizacion_id']);
        $this->assertTrue((bool) $c->es_nota_venta);
        $this->assertSame(2, (int) $c->estado_cotizacion_id);          // Aprobada
        $this->assertEquals(20000, $c->total);                          // total = NETO
        $this->assertNotEmpty($c->public_token);
        $this->assertSame(1, DB::table('cotizacion_detalles')->where('cotizacion_id', $c->id)->count());
        $this->assertSame(0, DB::table('ingresos_manuales')->count());
        $this->assertSame(0, DB::table('cotizacion_pagos')->count());
    }

    public function test_un_pago_parcial_crea_el_ingreso_y_el_abono_y_deja_el_saldo(): void
    {
        $d = $this->crear(['pagos' => [['forma_pago' => 'transferencia', 'monto' => 10000]]])->getData(true);

        $this->assertEquals(10000, $d['pagado']);
        $this->assertEquals(13800, $d['por_cobrar']);
        $ing = DB::table('ingresos_manuales')->first();
        $this->assertSame('Nota de venta', $ing->categoria);
        $this->assertSame($d['cotizacion_id'], (int) $ing->cotizacion_id);
        $this->assertEquals(10000, $ing->monto);
        $pago = DB::table('cotizacion_pagos')->first();
        $this->assertSame((int) $ing->id, (int) $pago->ingreso_manual_id);
        $this->assertSame(1, (int) $pago->cuenta_como_abono);
        $this->assertNull($pago->documento_id);
        $this->assertSame('venta_express', $pago->origen);
    }

    public function test_el_pago_completo_deja_saldo_cero(): void
    {
        $d = $this->crear(['pagos' => [['forma_pago' => 'efectivo', 'monto' => 20000], ['forma_pago' => 'tarjeta_debito', 'monto' => 3800, 'voucher' => 'V123']]])->getData(true);

        $this->assertEquals(23800, $d['pagado']);
        $this->assertEquals(0, $d['por_cobrar']);
        $this->assertSame(2, DB::table('ingresos_manuales')->count());
    }

    public function test_si_los_pagos_superan_el_total_no_crea_nada(): void
    {
        $r = $this->crear(['pagos' => [['forma_pago' => 'efectivo', 'monto' => 30000]]]);

        $this->assertSame(422, $r->getStatusCode());
        $this->assertSame(0, Cotizacion::count());
        $this->assertSame(0, DB::table('ingresos_manuales')->count());
        $this->assertSame(0, DB::table('inventario_movimientos')->count());
    }

    public function test_descuenta_stock_con_la_referencia_de_cotizacion_para_no_duplicar_al_facturar(): void
    {
        $d = $this->crear()->getData(true);

        $mov = DB::table('inventario_movimientos')->get();
        $this->assertCount(1, $mov);
        $this->assertSame('venta', $mov[0]->tipo);
        $this->assertSame('cotizacion', $mov[0]->referencia_tipo);      // misma referencia que revisa BsaleController::descontarStockCotizacion
        $this->assertSame($d['cotizacion_id'], (int) $mov[0]->referencia_id);
        $this->assertEquals(-2, $mov[0]->cantidad);
    }

    public function test_los_termopaneles_propios_entran_a_ordenes_con_la_cotizacion(): void
    {
        $items = [
            ['nombre' => 'Termopanel 4+10+4 Vialum', 'cantidad' => 0.8, 'precio' => 56000, 'es_vidrio' => true, 'ancho' => 1000, 'alto' => 800, 'piezas' => 1, 'pcp_id' => $this->pcpPropio, 'separador' => 'MATE'],
            ['nombre' => 'Termopanel 4+10+4 Digosa', 'cantidad' => 0.8, 'precio' => 85600, 'es_vidrio' => true, 'ancho' => 1000, 'alto' => 800, 'piezas' => 1, 'pcp_id' => $this->pcpDigosa],
        ];
        $d = $this->crear([], $items)->getData(true);

        $this->assertSame(1, OrdenTermopanel::count());
        $o = OrdenTermopanel::first();
        $this->assertSame($d['cotizacion_id'], (int) $o->cotizacion_id);
        $this->assertSame('venta_express', $o->origen);
        $this->assertSame('MATE', $o->separador);
        $this->assertSame('Juanito SpA', $o->cliente);
        $this->assertNull($o->documento_facturacion_id);
    }

    public function test_el_cliente_es_obligatorio(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(VentaExpressController::class)->guardarNotaVenta(Request::create('/x', 'POST', ['items' => [['nombre' => 'x', 'cantidad' => 1, 'precio' => 1]]]));
    }

    public function test_la_migracion_es_idempotente(): void
    {
        (include base_path('database/migrations/2027_01_01_100000_cotizaciones_es_nota_venta.php'))->up();
        $this->assertTrue(Schema::hasColumn('cotizaciones', 'es_nota_venta'));
    }
}
