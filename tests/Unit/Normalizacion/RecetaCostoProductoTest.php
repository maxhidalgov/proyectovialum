<?php

namespace Tests\Unit\Normalizacion;

use App\Http\Controllers\ProductoController;
use App\Http\Controllers\RecetaCostoProductoController;
use App\Http\Controllers\RecetaTermopanelController;
use App\Models\ProductoColorProveedor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Etapa 4: el costo del termopanel fabricado queda FIJO en la combinación (producto + proveedor + color) y solo cambia cuando se
 * aprieta «Actualizar costo desde la receta». Nada del cálculo de ventanas se toca.
 */
class RecetaCostoProductoTest extends NormalizacionTestCase
{
    private int $cristalId;
    private int $termoId;
    private int $digosaId;
    private int $vialumId;
    private int $pcpCristalId;
    private int $pcpVialumId;   // «Termopanel 4+10+4» de Vialum: la combinación a la que se asigna la receta
    private int $pcpDigosaId;   // «Termopanel 4+10+4» de Digosa: queda sin receta

    protected function setUp(): void
    {
        parent::setUp();
        (include base_path('database/migrations/2026_12_16_100000_create_recetas_termopanel_tables.php'))->up();
        (include base_path('database/migrations/2026_12_21_100000_add_receta_termopanel_to_producto_color_proveedor.php'))->up();

        DB::table('unidades')->insert([['id' => 1, 'nombre' => 'm2']]);
        DB::table('tipos_producto')->insert([['id' => 1, 'nombre' => 'Vidrio Monolítico'], ['id' => 2, 'nombre' => 'Termopanel']]);
        DB::table('colores')->insert(['id' => 3, 'nombre' => 'Sin Color']);
        $this->digosaId = DB::table('proveedors')->insertGetId(['nombre' => 'Digosa']);
        $this->vialumId = DB::table('proveedors')->insertGetId(['nombre' => 'Vialum']);
        $this->cristalId = DB::table('productos')->insertGetId(['nombre' => 'Cristal 4 mm', 'tipo' => 'vidrio', 'tipo_producto_id' => 1, 'unidad_id' => 1]);
        $this->pcpCristalId = DB::table('producto_color_proveedor')->insertGetId(['producto_id' => $this->cristalId, 'proveedor_id' => $this->digosaId, 'color_id' => 3, 'costo' => 6000]);
        $this->termoId = DB::table('productos')->insertGetId(['nombre' => 'Termopanel 4+10+4', 'tipo' => 'vidrio', 'tipo_producto_id' => 2, 'unidad_id' => 1]);
        $this->pcpDigosaId = DB::table('producto_color_proveedor')->insertGetId(['producto_id' => $this->termoId, 'proveedor_id' => $this->digosaId, 'color_id' => 3, 'costo' => 42800]);
        $this->pcpVialumId = DB::table('producto_color_proveedor')->insertGetId(['producto_id' => $this->termoId, 'proveedor_id' => $this->vialumId, 'color_id' => 3, 'costo' => 28000]);
        DB::table('lista_precios')->insert(['producto_id' => $this->termoId, 'precio_costo' => 28000, 'margen' => 30, 'precio_venta' => 36400]);
    }

    /** Guarda una receta a 1000×1000 (cristal con precio de catálogo + mano de obra 1.000; el recargo queda provisional) y la asigna a Vialum. */
    private function asignarReceta(bool $completa = true): int
    {
        $componentes = [
            ['clave' => 'cristal_exterior', 'etiqueta' => 'Cristal exterior', 'forma' => 'area', 'params' => ['veces' => 1, 'recargo_pct' => 20], 'estados' => ['recargo_pct' => 'provisional'],
                'fuente' => $completa ? ['tipo' => 'catalogo', 'id' => $this->pcpCristalId] : null],
            ['clave' => 'mano_obra', 'etiqueta' => 'Mano de obra', 'forma' => 'fijo', 'params' => ['monto' => 1000], 'estados' => ['monto' => 'definido'], 'fuente' => null],
        ];
        $r = app(RecetaTermopanelController::class)->store(Request::create('/x', 'POST', [
            'nombre' => 'Receta ' . ($completa ? 'completa' : 'incompleta'), 'ancho_mm' => 1000, 'alto_mm' => 1000, 'componentes' => $componentes,
        ]))->getData(true)['data'];
        DB::table('producto_color_proveedor')->where('id', $this->pcpVialumId)->update(['receta_termopanel_id' => $r['id'], 'receta_termopanel_numero' => 1]);
        return $r['id'];
    }

    private function ctrl(): RecetaCostoProductoController
    {
        return app(RecetaCostoProductoController::class);
    }

    public function test_la_vista_muestra_el_costo_actual_y_el_nuevo_sin_escribir_nada(): void
    {
        $this->asignarReceta();
        $antes = DB::table('producto_color_proveedor')->get()->toJson();
        $r = $this->ctrl()->vista($this->pcpVialumId)->getData(true)['data'];

        // 1000×1000 = 1 m²: cristal 1 m² × 1,20 × $6.000 + mano de obra $1.000 = $8.200 → $8.200 por m².
        $this->assertSame(28000, $r['costo_actual']);
        $this->assertSame(8200, $r['costo_nuevo']);
        $this->assertEqualsWithDelta(8200.0, $r['total'], 0.01);
        $this->assertSame('provisional', $r['estado']);
        $this->assertSame('Receta completa v1', $r['receta']);
        $this->assertSame($antes, DB::table('producto_color_proveedor')->get()->toJson());
    }

    public function test_aplicar_cambia_solo_el_costo_de_esa_combinacion(): void
    {
        $this->asignarReceta();
        $otros = DB::table('producto_color_proveedor')->where('id', '!=', $this->pcpVialumId)->get()->toJson();
        $lista = DB::table('lista_precios')->get()->toJson();

        $r = $this->ctrl()->aplicar($this->pcpVialumId)->getData(true)['data'];
        $this->assertSame(8200, $r['costo_nuevo']);
        $this->assertSame(8200, (int) DB::table('producto_color_proveedor')->where('id', $this->pcpVialumId)->value('costo'));
        $this->assertSame($otros, DB::table('producto_color_proveedor')->where('id', '!=', $this->pcpVialumId)->get()->toJson());   // Digosa y el cristal intactos
        $this->assertSame($lista, DB::table('lista_precios')->get()->toJson());                                                    // una fila de la lista NO enlazada a esa combinación no se toca
        $this->assertSame(1, (int) DB::table('producto_color_proveedor')->where('id', $this->pcpVialumId)->value('receta_termopanel_numero'));
    }

    public function test_aplicar_actualiza_la_fila_de_la_lista_enlazada_y_mantiene_su_margen(): void
    {
        $this->asignarReceta();
        $filaVialum = DB::table('lista_precios')->insertGetId(['producto_id' => $this->termoId, 'producto_color_proveedor_id' => $this->pcpVialumId, 'precio_costo' => 28000, 'margen' => 50, 'precio_venta' => 56000]);
        $filaDigosa = DB::table('lista_precios')->insertGetId(['producto_id' => $this->termoId, 'producto_color_proveedor_id' => $this->pcpDigosaId, 'precio_costo' => 42800, 'margen' => 50, 'precio_venta' => 85600]);
        $digosaAntes = DB::table('lista_precios')->where('id', $filaDigosa)->get()->toJson();

        // La vista (solo lectura) ya muestra el precio de venta que quedaría.
        $v = $this->ctrl()->vista($this->pcpVialumId)->getData(true)['data'];
        $this->assertCount(1, $v['lista']);
        $this->assertSame(16400, $v['lista'][0]['venta_nueva']);
        $this->assertSame(56000, (int) DB::table('lista_precios')->where('id', $filaVialum)->value('precio_venta'));

        $this->ctrl()->aplicar($this->pcpVialumId);
        $fila = DB::table('lista_precios')->where('id', $filaVialum)->first();
        $this->assertSame(8200, (int) $fila->precio_costo);
        $this->assertSame(16400, (int) $fila->precio_venta);          // 8.200 ÷ (1 − 0,50)
        $this->assertSame(50, (int) $fila->margen);                    // el margen elegido no cambia
        $this->assertSame($digosaAntes, DB::table('lista_precios')->where('id', $filaDigosa)->get()->toJson());   // la fila de Digosa queda igual
    }

    public function test_un_margen_invalido_deja_el_precio_de_venta_como_estaba(): void
    {
        $this->asignarReceta();
        $fila = DB::table('lista_precios')->insertGetId(['producto_id' => $this->termoId, 'producto_color_proveedor_id' => $this->pcpVialumId, 'precio_costo' => 28000, 'margen' => 100, 'precio_venta' => 56000]);
        $this->ctrl()->aplicar($this->pcpVialumId);
        $this->assertSame(56000, (int) DB::table('lista_precios')->where('id', $fila)->value('precio_venta'));
        $this->assertSame(8200, (int) DB::table('lista_precios')->where('id', $fila)->value('precio_costo'));
    }

    public function test_el_costo_queda_fijo_hasta_que_se_vuelve_a_actualizar(): void
    {
        $this->asignarReceta();
        $this->ctrl()->aplicar($this->pcpVialumId);
        DB::table('producto_color_proveedor')->where('id', $this->pcpCristalId)->update(['costo' => 9000]);   // sube el cristal

        $this->assertSame(8200, (int) ProductoColorProveedor::find($this->pcpVialumId)->costo);               // sigue fijo
        $nuevo = $this->ctrl()->vista($this->pcpVialumId)->getData(true)['data'];                              // pero la vista ya muestra el nuevo
        $this->assertSame(8200, $nuevo['costo_actual']);
        $this->assertSame(11800, $nuevo['costo_nuevo']);                                                        // 1 × 1,2 × 9.000 + 1.000
        $this->ctrl()->aplicar($this->pcpVialumId);
        $this->assertSame(11800, (int) ProductoColorProveedor::find($this->pcpVialumId)->costo);
    }

    public function test_la_medida_de_referencia_es_la_de_la_version_guardada(): void
    {
        $this->asignarReceta();
        // Misma receta guardada a 2000×1000 (2 m²): cristal 2 × 1,2 × 6.000 + 1.000 = 15.400 → 7.700 por m².
        $comp = [
            ['clave' => 'cristal_exterior', 'etiqueta' => 'Cristal exterior', 'forma' => 'area', 'params' => ['veces' => 1, 'recargo_pct' => 20], 'estados' => ['recargo_pct' => 'provisional'], 'fuente' => ['tipo' => 'catalogo', 'id' => $this->pcpCristalId]],
            ['clave' => 'mano_obra', 'etiqueta' => 'Mano de obra', 'forma' => 'fijo', 'params' => ['monto' => 1000], 'estados' => ['monto' => 'definido'], 'fuente' => null],
        ];
        $id = (int) DB::table('producto_color_proveedor')->where('id', $this->pcpVialumId)->value('receta_termopanel_id');
        app(RecetaTermopanelController::class)->nuevaVersion(Request::create('/x', 'POST', ['ancho_mm' => 2000, 'alto_mm' => 1000, 'componentes' => $comp]), $id);
        DB::table('producto_color_proveedor')->where('id', $this->pcpVialumId)->update(['receta_termopanel_numero' => 2]);

        $r = $this->ctrl()->vista($this->pcpVialumId)->getData(true)['data'];
        $this->assertSame(7700, $r['costo_nuevo']);
        $this->assertEqualsWithDelta(2.0, $r['area_m2'], 1e-9);
    }

    public function test_sin_receta_o_con_receta_incompleta_no_se_puede_actualizar(): void
    {
        foreach ([fn() => $this->ctrl()->vista($this->pcpDigosaId), fn() => $this->ctrl()->aplicar($this->pcpDigosaId)] as $f) {
            try {
                $f();
                $this->fail('Debió rechazar: la combinación no tiene receta');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('receta', $e->errors());
            }
        }
        $this->asignarReceta(false);
        try {
            $this->ctrl()->aplicar($this->pcpVialumId);
            $this->fail('Debió rechazar la receta incompleta');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('incompleta', $e->errors()['receta'][0]);
        }
        $this->assertSame(28000, (int) DB::table('producto_color_proveedor')->where('id', $this->pcpVialumId)->value('costo'));   // no se tocó
    }

    // ── asignación desde el formulario de producto ──────────────────────────────────────────────────────

    private function actualizarProducto(array $comboExtra): void
    {
        $combos = [
            ['proveedor_id' => $this->digosaId, 'color_id' => 3, 'costo' => 42800],
            ['proveedor_id' => $this->vialumId, 'color_id' => 3, 'costo' => 28000] + $comboExtra,
        ];
        app(ProductoController::class)->update(Request::create('/x', 'PUT', ['nombre' => 'Termopanel 4+10+4', 'tipo_producto_id' => 2, 'unidad_id' => 1, 'producto_color_proveedor' => $combos]), $this->termoId);
    }

    public function test_el_formulario_asigna_y_quita_la_receta_sin_cambiar_el_costo_ni_los_ids(): void
    {
        $recetaId = $this->asignarReceta();
        DB::table('producto_color_proveedor')->where('id', $this->pcpVialumId)->update(['receta_termopanel_id' => null, 'receta_termopanel_numero' => null]);

        $this->actualizarProducto(['receta_termopanel_id' => $recetaId, 'receta_termopanel_numero' => 1]);
        $p = ProductoColorProveedor::find($this->pcpVialumId);   // mismo id: no se recreó la fila
        $this->assertSame($recetaId, (int) $p->receta_termopanel_id);
        $this->assertSame(28000, (int) $p->costo);               // asignar NO cambia el costo: solo el botón «Actualizar» lo hace
        $this->assertNull(ProductoColorProveedor::find($this->pcpDigosaId)->receta_termopanel_id);

        $this->actualizarProducto([]);                           // un cliente viejo que no manda la clave NO borra la receta
        $this->assertSame($recetaId, (int) ProductoColorProveedor::find($this->pcpVialumId)->receta_termopanel_id);

        $this->actualizarProducto(['receta_termopanel_id' => null, 'receta_termopanel_numero' => null]);   // mandarla vacía la quita
        $this->assertNull(ProductoColorProveedor::find($this->pcpVialumId)->receta_termopanel_id);
    }

    public function test_el_formulario_rechaza_una_version_que_no_existe_o_esta_incompleta(): void
    {
        $inc = $this->asignarReceta(false);
        foreach ([['receta_termopanel_id' => 999, 'receta_termopanel_numero' => 1], ['receta_termopanel_id' => $inc, 'receta_termopanel_numero' => 1]] as $extra) {
            try {
                $this->actualizarProducto($extra);
                $this->fail('Debió rechazar la receta');
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }
    }

    public function test_la_migracion_es_idempotente_y_no_toca_costos(): void
    {
        $m = include base_path('database/migrations/2026_12_21_100000_add_receta_termopanel_to_producto_color_proveedor.php');
        $m->up();
        $m->up();
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasColumns('producto_color_proveedor', ['receta_termopanel_id', 'receta_termopanel_numero']));
        $this->assertSame(28000, (int) DB::table('producto_color_proveedor')->where('id', $this->pcpVialumId)->value('costo'));
    }
}
