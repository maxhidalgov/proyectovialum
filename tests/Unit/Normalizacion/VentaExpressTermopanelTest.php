<?php

namespace Tests\Unit\Normalizacion;

use App\Models\OrdenTermopanel;
use App\Services\OrdenTermopanelService;
use Illuminate\Support\Facades\DB;

/** Venta Express: los termopaneles que fabricamos entran a Órdenes de termopanel al vender (boleta/factura). */
class VentaExpressTermopanelTest extends NormalizacionTestCase
{
    private int $pcpVialumConReceta;
    private int $pcpVialumSinReceta;
    private int $pcpDigosa;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('colores')->insert(['id' => 3, 'nombre' => 'Sin Color']);
        (include base_path('database/migrations/2026_12_22_100000_create_ordenes_termopanel_table.php'))->up();
        (include base_path('database/migrations/2026_12_21_100000_add_receta_termopanel_to_producto_color_proveedor.php'))->up();
        (include base_path('database/migrations/2026_12_31_200000_ordenes_termopanel_documento_facturacion.php'))->up();

        $dig  = DB::table('proveedors')->insertGetId(['nombre' => 'Digosa']);
        $vial = DB::table('proveedors')->insertGetId(['nombre' => 'Vialum']);
        $p    = DB::table('productos')->insertGetId(['nombre' => 'Termopanel 4+10+4']);
        $emp  = DB::table('productos')->insertGetId(['nombre' => 'Termopanel Empavonado 4+10+4']);
        $this->pcpVialumConReceta = DB::table('producto_color_proveedor')->insertGetId(['producto_id' => $p, 'proveedor_id' => $vial, 'color_id' => 3, 'costo' => 28000, 'receta_termopanel_id' => 1, 'receta_termopanel_numero' => 3]);
        $this->pcpVialumSinReceta = DB::table('producto_color_proveedor')->insertGetId(['producto_id' => $emp, 'proveedor_id' => $vial, 'color_id' => 3, 'costo' => 33000]);
        $this->pcpDigosa          = DB::table('producto_color_proveedor')->insertGetId(['producto_id' => $p, 'proveedor_id' => $dig, 'color_id' => 3, 'costo' => 42800]);
    }

    private function servicio(): OrdenTermopanelService
    {
        return app(OrdenTermopanelService::class);
    }

    public function test_el_termopanel_propio_con_receta_crea_su_orden_con_el_separador_elegido(): void
    {
        $r = $this->servicio()->desdeVenta([
            ['pcp_id' => $this->pcpVialumConReceta, 'ancho' => 1000, 'alto' => 800, 'piezas' => 3, 'separador' => 'BRONCE CLARO'],
        ], null, 77, 'Juanito', 'Venta Express · Boleta N° 123');

        $this->assertSame(['creadas' => 1, 'omitidas' => 0], $r);
        $o = OrdenTermopanel::firstOrFail();
        $this->assertSame('venta_express', $o->origen);
        $this->assertSame(77, (int) $o->documento_facturacion_id);
        $this->assertNull($o->cotizacion_id);
        $this->assertSame('Juanito', $o->cliente);
        $this->assertSame('4+10+4', $o->composicion);
        $this->assertSame(1000, (int) $o->ancho_mm);
        $this->assertSame(800, (int) $o->alto_mm);
        $this->assertSame(3, (int) $o->cantidad);                 // piezas, no m²
        $this->assertSame(975, (int) $o->sep_ancho_mm);           // medida del vidrio − 25 mm
        $this->assertSame(775, (int) $o->sep_alto_mm);
        $this->assertSame('BRONCE CLARO', $o->separador);
        $this->assertSame('pendiente', $o->estado);
        $this->assertTrue((bool) $o->es_propio);
    }

    public function test_solo_entran_los_que_fabricamos_nosotros(): void
    {
        $r = $this->servicio()->desdeVenta([
            ['pcp_id' => $this->pcpVialumSinReceta, 'ancho' => 1000, 'alto' => 1000, 'piezas' => 1],   // Vialum sin receta
            ['pcp_id' => $this->pcpDigosa, 'ancho' => 1000, 'alto' => 1000, 'piezas' => 1],            // comprado a Digosa
            ['pcp_id' => null, 'ancho' => 1000, 'alto' => 1000, 'piezas' => 1],                        // ítem libre
            ['pcp_id' => $this->pcpVialumConReceta, 'ancho' => 0, 'alto' => 1000, 'piezas' => 1],      // sin medidas
        ], null, 1, null);

        $this->assertSame(['creadas' => 0, 'omitidas' => 2], $r);
        $this->assertSame(0, OrdenTermopanel::count());
    }

    public function test_repetir_la_llamada_no_duplica_y_un_separador_invalido_queda_sin_definir(): void
    {
        $lineas = [['pcp_id' => $this->pcpVialumConReceta, 'ancho' => 500, 'alto' => 500, 'piezas' => 2, 'separador' => 'ROSA']];
        $this->servicio()->desdeVenta($lineas, null, 5, null);
        $r = $this->servicio()->desdeVenta($lineas, null, 5, null);

        $this->assertSame(0, $r['creadas']);
        $this->assertSame(1, OrdenTermopanel::count());
        $this->assertNull(OrdenTermopanel::first()->separador);
        // Otro documento con la misma línea sí crea su propia orden
        $this->servicio()->desdeVenta($lineas, null, 6, null);
        $this->assertSame(2, OrdenTermopanel::count());
    }

    public function test_el_separador_va_vacio_si_no_se_elige(): void
    {
        $this->servicio()->desdeVenta([['pcp_id' => $this->pcpVialumConReceta, 'ancho' => 600, 'alto' => 600, 'piezas' => 1]], null, 9, null);
        $this->assertNull(OrdenTermopanel::first()->separador);
        $this->assertNull(OrdenTermopanel::first()->color_id);
    }

    public function test_la_migracion_es_idempotente(): void
    {
        (include base_path('database/migrations/2026_12_31_200000_ordenes_termopanel_documento_facturacion.php'))->up();
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasColumn('ordenes_termopanel', 'documento_facturacion_id'));
    }
}
