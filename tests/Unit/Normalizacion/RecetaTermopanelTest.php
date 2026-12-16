<?php

namespace Tests\Unit\Normalizacion;

use App\Http\Controllers\RecetaTermopanelController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Recetas de termopanel guardadas y versionadas (etapa 3): versionado, comparación y aislamiento (solo escribe sus 2 tablas). */
class RecetaTermopanelTest extends NormalizacionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        (include base_path('database/migrations/2026_12_16_100000_create_recetas_termopanel_tables.php'))->up();
    }

    private function ctrl(): RecetaTermopanelController
    {
        return app(RecetaTermopanelController::class);
    }

    private function datos(array $extra = [], float $manoObra = 1000, float $recargo = 20): array
    {
        return $extra + [
            'ancho_mm' => 1000, 'alto_mm' => 1000,
            'componentes' => [
                ['clave' => 'cristal_exterior', 'etiqueta' => 'Cristal exterior', 'forma' => 'area', 'params' => ['veces' => 1, 'recargo_pct' => $recargo], 'estados' => ['recargo_pct' => 'provisional'], 'fuente' => null],
                ['clave' => 'mano_obra', 'etiqueta' => 'Mano de obra', 'forma' => 'fijo', 'params' => ['monto' => $manoObra], 'estados' => ['monto' => 'definido'], 'fuente' => null],
            ],
        ];
    }

    private function req(array $d)
    {
        return Request::create('/x', 'POST', $d);
    }

    public function test_guardar_crea_la_receta_con_version_1_y_la_foto_del_resultado(): void
    {
        $r = $this->ctrl()->store($this->req($this->datos(['nombre' => 'Termopanel 4+10+4', 'nota' => 'base', 'comentario' => 'primera'])))->getData(true)['data'];
        $this->assertSame('Termopanel 4+10+4', $r['nombre']);
        $this->assertCount(1, $r['versiones']);
        $this->assertSame(1, $r['versiones'][0]['numero']);
        $this->assertSame('incompleto', $r['versiones'][0]['estado_total']);   // el cristal no tiene fuente de precio
        $this->assertNull($r['versiones'][0]['total']);

        $v = $this->ctrl()->version($r['id'], 1)->getData(true)['data'];
        $this->assertSame('mano_obra', $v['componentes'][1]['clave']);
        $this->assertEqualsWithDelta(1000.0, $v['resultado']['componentes'][1]['costo'], 1e-9);
    }

    public function test_cada_guardado_crea_una_version_y_las_anteriores_no_se_modifican(): void
    {
        $r = $this->ctrl()->store($this->req($this->datos(['nombre' => 'A'])))->getData(true)['data'];
        $v1antes = $this->ctrl()->version($r['id'], 1)->getData(true)['data'];

        $r2 = $this->ctrl()->nuevaVersion($this->req($this->datos(['comentario' => 'sube mano de obra'], 2500)), $r['id'])->getData(true)['data'];
        $this->assertSame([2, 1], array_column($r2['versiones'], 'numero'));
        $this->assertSame('sube mano de obra', $r2['versiones'][0]['comentario']);

        $this->assertSame($v1antes, $this->ctrl()->version($r['id'], 1)->getData(true)['data']);
        $this->assertSame(2, DB::table('recetas_termopanel_versiones')->count());
    }

    public function test_guardar_sin_cambios_se_rechaza(): void
    {
        $r = $this->ctrl()->store($this->req($this->datos(['nombre' => 'A'])))->getData(true)['data'];
        try {
            $this->ctrl()->nuevaVersion($this->req($this->datos()), $r['id']);
            $this->fail('Debió rechazar la versión idéntica');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('No hay cambios', $e->errors()['componentes'][0]);
        }
        $this->assertSame(1, DB::table('recetas_termopanel_versiones')->count());
    }

    public function test_el_nombre_no_se_repite(): void
    {
        $this->ctrl()->store($this->req($this->datos(['nombre' => 'A'])));
        $this->expectException(ValidationException::class);
        $this->ctrl()->store($this->req($this->datos(['nombre' => 'A'])));
    }

    public function test_comparar_muestra_que_cambio_y_el_delta_de_costo(): void
    {
        $r = $this->ctrl()->store($this->req($this->datos(['nombre' => 'A'])))->getData(true)['data'];
        $this->ctrl()->nuevaVersion($this->req($this->datos([], 2500, 25)), $r['id']);

        $c = $this->ctrl()->comparar(Request::create('/x', 'GET', ['a' => 1, 'b' => 2]), $r['id'])->getData(true)['data'];
        $filas = collect($c['componentes'])->keyBy('clave');
        $this->assertEqualsWithDelta(1500.0, $filas['mano_obra']['delta'], 1e-9);
        $this->assertSame([['campo' => 'monto', 'antes' => 1000, 'despues' => 2500]], $filas['mano_obra']['cambios']);
        $this->assertSame('recargo_pct', $filas['cristal_exterior']['cambios'][0]['campo']);
        $this->assertTrue($c['mismas_medidas']);
        $this->assertSame(1, $c['a']['numero']);
        $this->assertSame(2, $c['b']['numero']);
    }

    public function test_archivar_la_saca_de_la_lista_sin_borrar_sus_versiones(): void
    {
        $r = $this->ctrl()->store($this->req($this->datos(['nombre' => 'A'])))->getData(true)['data'];
        $this->ctrl()->update(Request::create('/x', 'PUT', ['activa' => false]), $r['id']);
        $this->assertCount(0, $this->ctrl()->index()->getData(true)['data']);
        $this->assertSame(1, DB::table('recetas_termopanel_versiones')->count());
    }

    public function test_guardar_una_receta_no_escribe_en_ninguna_otra_tabla(): void
    {
        $antes = $this->snapshot();
        $r = $this->ctrl()->store($this->req($this->datos(['nombre' => 'A'])))->getData(true)['data'];
        $this->ctrl()->nuevaVersion($this->req($this->datos([], 3000)), $r['id']);
        $this->assertSame($antes, $this->snapshot());
    }

    private function snapshot(): array
    {
        $out = [];
        foreach (['productos', 'producto_color_proveedor', 'lista_precios', 'producto_formatos', 'proveedors'] as $t) {
            $out[$t] = DB::table($t)->orderBy('id')->get()->toJson();
        }
        return $out;
    }

    public function test_la_migracion_es_idempotente(): void
    {
        (include base_path('database/migrations/2026_12_16_100000_create_recetas_termopanel_tables.php'))->up();   // 2.ª vez: no falla
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('recetas_termopanel_versiones'));
    }
}
