<?php

namespace Tests\Unit\Normalizacion;

use App\Http\Controllers\CalculadoraTermopanelController;
use App\Http\Controllers\ProductoFormatoController;
use App\Models\Producto;
use App\Models\ProductoColorProveedor;
use App\Services\CalculadoraTermopanelService as Calc;
use App\Services\ConsumoTermopanelService as Consumo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Calculadora aislada de termopanel fabricado (etapa 2): consumos, costos con precios de fichas confirmadas y del catálogo,
 * estados (incompleto / provisional / definitivo) y garantía de solo lectura.
 */
class CalculadoraTermopanelTest extends NormalizacionTestCase
{
    private function consumos(float $a, float $h): array
    {
        $out = [];
        foreach (Calc::ligarHotmeltAlSeparador(Calc::recetaBase()) as $c) {
            if ($c['forma'] === 'fijo') {
                continue;
            }
            $params = $c['params'];
            foreach ($params as $k => $v) {
                if ($v === null) {
                    $params[$k] = Consumo::PARAMETROS[$c['forma']][$k] ?? 0;   // pendiente → neutro (sin pérdida)
                }
            }
            $out[$c['clave']] = Consumo::consumo($c['forma'], $a, $h, $params);
        }
        return $out;
    }

    public function test_consumos_1000x1000_coinciden_con_el_control_del_dueno(): void
    {
        $c = $this->consumos(1000, 1000);
        $this->assertEqualsWithDelta(1.2, $c['cristal_exterior']['cantidad'], 1e-9);
        $this->assertEqualsWithDelta(2.4, $c['cristal_exterior']['cantidad'] + $c['cristal_interior']['cantidad'], 1e-9);   // 2,4 m²
        $this->assertEqualsWithDelta(4.485, $c['separador']['cantidad'], 1e-4);        // marco 975×975 (25 mm menos) → 3,9 m × 1,15 = 4,485 m
        $this->assertEquals(4, $c['esquineros']['cantidad']);
        $this->assertEqualsWithDelta(0.16, $c['sales']['cantidad'], 1e-9);              // 0,040 kg/m × 4 m
        $this->assertSame('kg', $c['sales']['unidad']);
        $this->assertEqualsWithDelta(9.6, $c['butilo']['cantidad'], 1e-9);              // 2 × (2a + 2b) × 1,20 (pérdida provisional 20 %)
        $this->assertEqualsWithDelta(534.210, $c['hotmelt']['cantidad'], 0.01);         // 10 × 12,5 mm: ≈ 121,4 g/m × 4 m × 1,10 (pérdida provisional 10 %)
        $this->assertSame('g', $c['hotmelt']['unidad']);
    }

    public function test_hotmelt_ligado_al_separador_ancho_mas_holgura_y_fondo_igual_al_descuento(): void
    {
        $receta = Calc::recetaBase();
        $hot = fn(array $r) => array_values(array_filter(Calc::ligarHotmeltAlSeparador($r), fn($c) => $c['clave'] === 'hotmelt'))[0];

        $h = $hot($receta);
        $this->assertEqualsWithDelta(10.0, $h['params']['ancho_mm'], 1e-9);     // 9,5 + 0,5
        $this->assertEqualsWithDelta(12.5, $h['params']['fondo_mm'], 1e-9);     // descuento por lado del separador
        $this->assertSame('definido', $h['estados']['fondo_mm']);
        $this->assertSame('provisional', $h['estados']['ancho_mm']);             // la holgura del butilo es aproximada

        // Otro separador y otro descuento: el hotmelt los sigue solo
        foreach ($receta as &$c) {
            if ($c['clave'] === 'separador') {
                $c['params']['descuento_lado_mm'] = 14;
            }
            if ($c['clave'] === 'hotmelt') {
                $c['params']['ancho_separador_mm'] = 11.5;
            }
        }
        unset($c);
        $h2 = $hot($receta);
        $this->assertEqualsWithDelta(12.0, $h2['params']['ancho_mm'], 1e-9);
        $this->assertEqualsWithDelta(14.0, $h2['params']['fondo_mm'], 1e-9);

        // Lo que tipee el cliente en ancho/fondo del hotmelt no pisa el vínculo
        foreach ($receta as &$c) {
            if ($c['clave'] === 'hotmelt') {
                $c['params']['ancho_mm'] = 99;
                $c['params']['fondo_mm'] = 99;
            }
        }
        unset($c);
        $h3 = $hot($receta);
        $this->assertEqualsWithDelta(12.0, $h3['params']['ancho_mm'], 1e-9);
        $this->assertEqualsWithDelta(14.0, $h3['params']['fondo_mm'], 1e-9);
    }

    public function test_consumos_500x500(): void
    {
        $c = $this->consumos(500, 500);
        $this->assertEqualsWithDelta(0.6, $c['cristal_exterior']['cantidad'] + $c['cristal_interior']['cantidad'], 1e-9);
        $this->assertEqualsWithDelta(2.185, $c['separador']['cantidad'], 1e-4);         // marco 475×475 → 1,9 m × 1,15
        $this->assertEqualsWithDelta(0.08, $c['sales']['cantidad'], 1e-9);
        $this->assertEqualsWithDelta(4.8, $c['butilo']['cantidad'], 1e-9);
        $this->assertEqualsWithDelta(267.105, $c['hotmelt']['cantidad'], 0.01);
    }

    public function test_hotmelt_por_ancho_fondo_y_densidad(): void
    {
        // 9,5 mm de ancho → ≈ 101,5 g por metro; 10,5 mm → ≈ 112,2 g/m (se calcula por sección, no se fija)
        $g95 = Consumo::consumo('volumen_seccion', 1000, 1000, ['base' => 'vidrio', 'ancho_mm' => 9.5, 'fondo_mm' => 11, 'densidad_g_cm3' => 0.97129])['cantidad'] / 4;
        $g105 = Consumo::consumo('volumen_seccion', 1000, 1000, ['base' => 'vidrio', 'ancho_mm' => 10.5, 'fondo_mm' => 11, 'densidad_g_cm3' => 0.97129])['cantidad'] / 4;
        $this->assertEqualsWithDelta(101.5, $g95, 0.01);
        $this->assertEqualsWithDelta(112.18, $g105, 0.02);
    }

    public function test_formas_validan_medidas_y_marco_negativo(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Consumo::consumo('perimetro', 20, 500, ['base' => 'marco', 'descuento_lado_mm' => 11]);   // 20 − 22 < 0
    }

    // ── Con precios ──────────────────────────────────────────────────────────────
    private function ficha(array $extra, bool $confirmar = true): int
    {
        $r = Request::create('/x', 'POST', $extra + ['proveedor_nuevo' => ['nombre' => 'Proveedor de prueba'], 'origen' => 'manual']);
        $r->setUserResolver(fn() => (object) ['id' => 1]);
        $id = app(ProductoFormatoController::class)->store($r)->getData(true)['data']['id'];
        if ($confirmar) {
            app(ProductoFormatoController::class)->confirmar($r, $id);
        }
        return $id;
    }

    /** Fichas con los precios reales de compras (neto) y un cristal del catálogo. */
    private function escenario(bool $confirmarSeparador = true): array
    {
        DB::table('tipos_producto')->insert(['nombre' => 'Vidrio Monolitico']);
        DB::table('unidades')->insert(['nombre' => 'm2']);
        DB::table('proveedors')->insert(['nombre' => 'Digosa']);
        $cristal = Producto::create(['nombre' => 'Cristal Claro 4mm', 'tipo_producto_id' => 1, 'unidad_id' => 1]);
        $pcp = ProductoColorProveedor::create(['producto_id' => $cristal->id, 'proveedor_id' => 1, 'costo' => 6334]);

        $f = [];
        $f['separador'] = $this->ficha(['producto_nuevo' => ['nombre' => 'Separador 9,5 bronce'], 'formato' => 'rollo', 'modo_precio' => 'ya_por_unidad', 'contenido' => 1680, 'unidad_contenido' => 'm', 'unidad_consumo' => 'm', 'precio_ingresado' => 282, 'descuento_pct' => 25], $confirmarSeparador);
        $f['esquineros'] = $this->ficha(['producto_nuevo' => ['nombre' => 'Esquinero 9,5'], 'formato' => 'caja', 'modo_precio' => 'ya_por_unidad', 'unidad_consumo' => 'unidad', 'precio_ingresado' => 18]);
        $f['sales'] = $this->ficha(['producto_nuevo' => ['nombre' => 'Sales'], 'formato' => 'bolsa', 'modo_precio' => 'por_formato', 'contenido' => 2.5, 'unidad_contenido' => 'kg', 'unidad_consumo' => 'kg', 'precio_ingresado' => 7442, 'descuento_pct' => 35]);
        $f['butilo'] = $this->ficha(['producto_nuevo' => ['nombre' => 'Butilo'], 'formato' => 'rollo', 'modo_precio' => 'por_formato', 'contenido' => 50, 'unidad_contenido' => 'm', 'unidad_consumo' => 'm', 'precio_ingresado' => 3290]);
        $f['hotmelt'] = $this->ficha(['producto_nuevo' => ['nombre' => 'Hotmelt'], 'formato' => 'bolsa', 'modo_precio' => 'ya_por_unidad', 'unidad_consumo' => 'kg', 'precio_ingresado' => 6008]);
        return ['fichas' => $f, 'pcp' => $pcp->id];
    }

    private function payload(float $a, float $h, array $esc, array $cambios = []): array
    {
        $comps = [];
        foreach (Calc::recetaBase() as $c) {
            $fuente = match ($c['clave']) {
                'cristal_exterior', 'cristal_interior' => ['tipo' => 'catalogo', 'id' => $esc['pcp']],
                'separador', 'esquineros', 'sales', 'butilo', 'hotmelt' => ['tipo' => 'ficha', 'id' => $esc['fichas'][$c['clave']]],
                default => null,
            };
            $comp = ['clave' => $c['clave'], 'etiqueta' => $c['etiqueta'], 'forma' => $c['forma'], 'params' => $c['params'], 'estados' => $c['estados'], 'fuente' => $fuente];
            if (isset($cambios[$c['clave']])) {
                $comp = array_replace_recursive($comp, $cambios[$c['clave']]);
            }
            $comps[] = $comp;
        }
        return ['ancho_mm' => $a, 'alto_mm' => $h, 'componentes' => $comps];
    }

    private function calcular(array $payload): array
    {
        return app(CalculadoraTermopanelController::class)->calcular(Request::create('/x', 'POST', $payload))->getData(true)['data'];
    }

    private function porClave(array $res): array
    {
        return collect($res['componentes'])->keyBy('clave')->all();
    }

    public function test_con_precios_pero_pendientes_el_total_no_existe_y_el_subtotal_es_parcial(): void
    {
        $esc = $this->escenario();
        $pendientes = [
            'butilo'    => ['params' => ['merma_pct' => null], 'estados' => ['merma_pct' => 'pendiente']],
            'hotmelt'   => ['params' => ['merma_pct' => null], 'estados' => ['merma_pct' => 'pendiente']],
            'mano_obra' => ['params' => ['monto' => null], 'estados' => ['monto' => 'pendiente']],
            'otros'     => ['params' => ['monto' => null], 'estados' => ['monto' => 'pendiente']],
        ];
        $res = $this->calcular($this->payload(1000, 1000, $esc, $pendientes));
        $c = $this->porClave($res);

        $this->assertEqualsWithDelta(1.2 * 6334, $c['cristal_exterior']['costo'], 0.01);
        $this->assertEqualsWithDelta(4.485 * 211.5, $c['separador']['costo'], 0.1);       // $282 − 25 % = $211,50/m
        $this->assertEqualsWithDelta(4 * 18, $c['esquineros']['costo'], 1e-6);
        $this->assertEqualsWithDelta(0.16 * 1934.92, $c['sales']['costo'], 0.01);
        $this->assertEqualsWithDelta(8 * 65.8, $c['butilo']['costo'], 0.01);              // sin pérdida: parcial
        $this->assertEqualsWithDelta(0.485645 * 6008, $c['hotmelt']['costo'], 0.1);          // g → kg

        $this->assertSame('incompleto', $res['estado_total']);
        $this->assertNull($res['total']);                                                   // jamás un costo incompleto como total
        $this->assertStringContainsString('NO es el costo', $res['nota']);
        $this->assertGreaterThan(18000, $res['subtotal_parcial']);
        $faltan = array_column($res['faltantes'], 'clave');
        $this->assertEqualsCanonicalizing(['butilo', 'hotmelt', 'mano_obra', 'otros'], $faltan);   // pérdidas y mano de obra pendientes
        $this->assertSame('incompleto', $c['butilo']['estado']);
        $this->assertNotEmpty($c['mano_obra']['motivos']);
        $this->assertNull($c['mano_obra']['costo']);
    }

    public function test_la_receta_base_sin_tocar_queda_provisional_con_total_y_mano_de_obra_cero_definida(): void
    {
        $res = $this->calcular($this->payload(1000, 1000, $this->escenario()));
        $c = $this->porClave($res);
        $this->assertSame('provisional', $res['estado_total']);
        $this->assertNotNull($res['total']);
        $this->assertSame('ok', $c['mano_obra']['estado']);                 // 0 y definida: el costo no incluye mano de obra
        $this->assertEqualsWithDelta(0.0, $c['mano_obra']['costo'], 1e-9);
        $this->assertEqualsWithDelta(20 / 100 * 0 + 9.6 * 65.8, $c['butilo']['costo'], 0.01);
        $this->assertEqualsWithDelta(0.53421 * 6008, $c['hotmelt']['costo'], 0.1);
        $this->assertSame('provisional', $c['otros']['estado']);
    }

    public function test_completo_con_parametros_provisionales_es_provisional_y_sin_provisionales_es_definitivo(): void
    {
        $esc = $this->escenario();
        $completar = [
            'butilo'    => ['params' => ['merma_pct' => 5], 'estados' => ['merma_pct' => 'definido']],
            'hotmelt'   => ['params' => ['merma_pct' => 5], 'estados' => ['merma_pct' => 'definido']],
            'mano_obra' => ['params' => ['monto' => 1500], 'estados' => ['monto' => 'definido']],
            'otros'     => ['params' => ['monto' => 0], 'estados' => ['monto' => 'definido']],
        ];
        $res = $this->calcular($this->payload(1000, 1000, $esc, $completar));
        $this->assertSame('provisional', $res['estado_total']);          // sigue habiendo parámetros provisionales (20 %, 40 g/m…)
        $this->assertNotNull($res['total']);
        $this->assertEqualsWithDelta($res['subtotal_parcial'], $res['total'], 0.01);
        $this->assertStringContainsString('PROVISIONAL', $res['nota']);

        // Confirmando todo lo provisional queda definitivo con el mismo número
        $todo = $completar;
        foreach (Calc::recetaBase() as $c) {
            foreach ($c['estados'] as $k => $e) {
                if ($e === 'provisional') {
                    $todo[$c['clave']]['estados'][$k] = 'definido';
                }
            }
        }
        $res2 = $this->calcular($this->payload(1000, 1000, $esc, $todo));
        $this->assertSame('definitivo', $res2['estado_total']);
        $this->assertEqualsWithDelta($res['total'], $res2['total'], 0.01);
        // Butilo y hotmelt con 5 % de pérdida y mano de obra $1.500 suman más que el parcial sin ellos (~$18.600)
        $this->assertGreaterThan(20000, $res2['total']);
    }

    public function test_una_ficha_sin_confirmar_no_se_usa(): void
    {
        $esc = $this->escenario(false);   // separador queda "propuesto"
        $res = $this->calcular($this->payload(1000, 1000, $esc));
        $sep = $this->porClave($res)['separador'];
        $this->assertSame('incompleto', $sep['estado']);
        $this->assertNull($sep['costo']);
        $this->assertStringContainsString('solo se usan fichas confirmadas', implode(' ', $sep['motivos']));
        $this->assertContains('separador', array_column($res['faltantes'], 'clave'));
    }

    public function test_unidades_incompatibles_y_fuente_faltante(): void
    {
        $esc = $this->escenario();
        // Sales (ficha en kg) pedidas en metros → incompatible; esquineros sin fuente → falta el precio
        $res = $this->calcular($this->payload(1000, 1000, $esc, [
            'sales'      => ['forma' => 'perimetro', 'params' => ['base' => 'vidrio', 'descuento_lado_mm' => 0, 'veces' => 1, 'merma_pct' => 0], 'estados' => []],
            'esquineros' => ['fuente' => null],
        ]));
        $c = $this->porClave($res);
        $this->assertStringContainsString('Unidades incompatibles', implode(' ', $c['sales']['motivos']));
        $this->assertNull($c['sales']['costo']);
        $this->assertStringContainsString('Falta elegir', implode(' ', $c['esquineros']['motivos']));
        $this->assertSame('incompleto', $res['estado_total']);
        $this->assertNull($res['total']);
    }

    public function test_marco_imposible_deja_el_componente_incompleto_sin_romper(): void
    {
        $esc = $this->escenario();
        $res = $this->calcular($this->payload(20, 500, $esc));      // 20 mm − 22 mm < 0 en el separador
        $sep = $this->porClave($res)['separador'];
        $this->assertSame('incompleto', $sep['estado']);
        $this->assertStringContainsString('sin medida', implode(' ', $sep['motivos']));
        $this->assertNull($res['total']);
    }

    public function test_medidas_invalidas_se_rechazan(): void
    {
        $esc = $this->escenario();
        foreach ([['ancho_mm' => 0], ['alto_mm' => -5], ['ancho_mm' => 'abc']] as $cambio) {
            try {
                $this->calcular(array_merge($this->payload(1000, 1000, $esc), $cambio));
                $this->fail('Debió rechazar las medidas');
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }
    }

    public function test_la_calculadora_es_de_solo_lectura(): void
    {
        $esc = $this->escenario();
        $tablas = ['productos', 'producto_color_proveedor', 'lista_precios', 'producto_formatos', 'proveedors', 'compra_items', 'compras'];
        $antes = array_map(fn($t) => md5(DB::table($t)->orderBy('id')->get()->toJson()), $tablas);

        $this->calcular($this->payload(1000, 1000, $esc));
        $this->calcular($this->payload(500, 500, $esc));
        app(CalculadoraTermopanelController::class)->opciones();

        $despues = array_map(fn($t) => md5(DB::table($t)->orderBy('id')->get()->toJson()), $tablas);
        $this->assertSame($antes, $despues);
        $this->assertSame(6334, (int) ProductoColorProveedor::first()->costo);            // el catálogo no se toca
    }

    public function test_opciones_entrega_receta_base_fichas_y_cristales_del_catalogo(): void
    {
        $this->escenario(false);
        $o = app(CalculadoraTermopanelController::class)->opciones()->getData(true);
        $this->assertCount(9, $o['receta_base']);
        $this->assertCount(5, $o['fichas']);
        $this->assertSame(4, collect($o['fichas'])->where('usable', true)->count());       // la ficha sin confirmar no es usable
        $this->assertCount(1, $o['cristales']);
        $this->assertEqualsWithDelta(6334, $o['cristales'][0]['costo_unitario'], 1e-9);
    }

    // ── mano de obra con % de disminución (compensa el margen de venta) ────────────────────────────────

    public function test_la_mano_de_obra_con_disminucion_baja_el_costo_y_muestra_el_monto_real(): void
    {
        $esc = $this->escenario();
        $cambio = fn($monto, $red) => ['mano_obra' => ['params' => ['monto' => $monto, 'reduccion_pct' => $red], 'estados' => ['monto' => 'definido', 'reduccion_pct' => 'definido']]];

        $sin = $this->porClave($this->calcular($this->payload(1000, 1000, $esc, $cambio(3000, 0))));
        $con = $this->porClave($this->calcular($this->payload(1000, 1000, $esc, $cambio(3000, 50))));
        $this->assertEqualsWithDelta(3000.0, $sin['mano_obra']['costo'], 1e-9);
        $this->assertEqualsWithDelta(1500.0, $con['mano_obra']['costo'], 1e-9);          // con 50 % de margen, 1.500 × 2 = 3.000 de venta
        $this->assertStringContainsString('monto real $3000', $con['mano_obra']['detalle']);
        $this->assertStringContainsString('50 %', $con['mano_obra']['detalle']);
        $this->assertSame('ok', $con['mano_obra']['estado']);
    }

    public function test_una_receta_guardada_antes_de_existir_el_parametro_sigue_completa(): void
    {
        $esc = $this->escenario();
        $p = $this->payload(1000, 1000, $esc, ['mano_obra' => ['params' => ['monto' => 3000], 'estados' => ['monto' => 'definido']]]);
        foreach ($p['componentes'] as $i => $c) {
            if ($c['clave'] === 'mano_obra') {
                unset($p['componentes'][$i]['params']['reduccion_pct'], $p['componentes'][$i]['estados']['reduccion_pct']);   // como las versiones guardadas antes
            }
        }
        $mo = $this->porClave($this->calcular($p))['mano_obra'];
        $this->assertSame('ok', $mo['estado']);
        $this->assertEmpty($mo['motivos']);
        $this->assertEqualsWithDelta(3000.0, $mo['costo'], 1e-9);
    }

    public function test_una_disminucion_mayor_a_100_o_negativa_deja_la_mano_de_obra_incompleta(): void
    {
        $esc = $this->escenario();
        foreach ([150, -5] as $red) {
            $mo = $this->porClave($this->calcular($this->payload(1000, 1000, $esc, ['mano_obra' => ['params' => ['monto' => 3000, 'reduccion_pct' => $red], 'estados' => ['monto' => 'definido', 'reduccion_pct' => 'definido']]])))['mano_obra'];
            $this->assertSame('incompleto', $mo['estado'], "reduccion $red");
            $this->assertNull($mo['costo']);
        }
    }
}
