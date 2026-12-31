<?php

namespace Tests\Unit\Normalizacion;

use App\Http\Controllers\VentaExpressController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Venta Express: la búsqueda indica (solo para uso interno) de qué proveedor es cada fila de la lista. */
class VentaExpressProveedorTest extends NormalizacionTestCase
{
    public function test_la_busqueda_distingue_termopanel_propio_y_de_proveedor(): void
    {
        (include base_path('database/migrations/2026_12_21_100000_add_receta_termopanel_to_producto_color_proveedor.php'))->up();
        Schema::create('inventario_movimientos', function ($t) { $t->id(); $t->unsignedBigInteger('producto_id'); $t->unsignedBigInteger('color_id')->nullable(); $t->decimal('cantidad', 12, 3); });
        DB::table('colores')->insert(['id' => 3, 'nombre' => 'Sin Color']);
        DB::table('tipos_producto')->insert(['id' => 2, 'nombre' => 'Termopanel']);
        $dig = DB::table('proveedors')->insertGetId(['nombre' => 'Digosa']);
        $vial = DB::table('proveedors')->insertGetId(['nombre' => 'Vialum']);
        $p = DB::table('productos')->insertGetId(['nombre' => 'Termopanel 4+10+4', 'tipo_producto_id' => 2]);
        $pd = DB::table('producto_color_proveedor')->insertGetId(['producto_id' => $p, 'proveedor_id' => $dig, 'color_id' => 3, 'costo' => 42800]);
        $pv = DB::table('producto_color_proveedor')->insertGetId(['producto_id' => $p, 'proveedor_id' => $vial, 'color_id' => 3, 'costo' => 28000, 'receta_termopanel_id' => 1, 'receta_termopanel_numero' => 3]);
        DB::table('lista_precios')->insert(['producto_id' => $p, 'producto_color_proveedor_id' => $pd, 'precio_costo' => 42800, 'margen' => 50, 'precio_venta' => 85600]);
        DB::table('lista_precios')->insert(['producto_id' => $p, 'producto_color_proveedor_id' => $pv, 'precio_costo' => 28000, 'margen' => 50, 'precio_venta' => 56000]);

        $items = collect(app(VentaExpressController::class)->buscarProductos(Request::create('/x', 'GET', ['q' => 'termopanel']))->getData(true));

        $this->assertCount(2, $items);
        $d = $items->firstWhere('precio_venta', 85600);
        $v = $items->firstWhere('precio_venta', 56000);
        $this->assertSame('Digosa', $d['proveedor']);
        $this->assertFalse($d['es_propio']);
        $this->assertSame($pd, $d['pcp_id']);
        $this->assertFalse($d['fabrica_termopanel']);          // Digosa: comprado
        $this->assertSame($pv, $v['pcp_id']);
        $this->assertTrue($v['fabrica_termopanel']);            // Vialum con receta: pide el color del separador
        $this->assertSame('Vialum', $v['proveedor']);
        $this->assertTrue($v['es_propio']);
        // El nombre (lo que va al documento) no lleva al proveedor.
        $this->assertSame('Termopanel 4+10+4 - Sin Color', $v['nombre']);
        $this->assertSame($d['nombre'], $v['nombre']);
    }
}
