<?php

namespace Tests\Unit\Normalizacion;

use App\Models\ProductoFormato;
use App\Services\CostoFormatoService as S;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Conversión precio del formato → costo por unidad de consumo (sin base de datos).
 *   factor = unidades de consumo por 1 unidad de contenido
 *   por_formato:   costo = precio_neto / (contenido × factor)
 *   ya_por_unidad: costo = precio_neto (no se divide)
 */
class CostoFormatoServiceTest extends TestCase
{
    public function test_saco_de_25_kg_a_50000_son_2000_por_kg_y_2_por_gramo(): void
    {
        $kg = S::costoUnitario('por_formato', 50000, 25, 'kg', 'kg');
        $this->assertEqualsWithDelta(2000.0, $kg['costo_unitario'], 1e-9);
        $this->assertSame(1.0, $kg['factor']);

        $g = S::costoUnitario('por_formato', 50000, 25, 'kg', 'g');
        $this->assertEqualsWithDelta(2.0, $g['costo_unitario'], 1e-9);
        $this->assertSame(1000.0, $g['factor']);
    }

    public function test_el_costo_por_gramo_no_se_redondea(): void
    {
        // Bolsa de hotmelt de 7 kg a $39.760 → $5.680/kg = $5,68/g (con decimales).
        $g = S::costoUnitario('por_formato', 39760, 7, 'kg', 'g');
        $this->assertEqualsWithDelta(5.68, $g['costo_unitario'], 1e-9);
        $this->assertNotEquals(round($g['costo_unitario']), $g['costo_unitario']);   // conserva los decimales (5,68, no 6)
    }

    public function test_contenido_cero_o_negativo_se_rechaza(): void
    {
        foreach ([0, -5] as $c) {
            try {
                S::costoUnitario('por_formato', 1000, $c, 'kg', 'kg');
                $this->fail('Debió rechazar contenido ' . $c);
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('contenido', $e->getMessage());
            }
        }
        $this->expectException(InvalidArgumentException::class);
        S::costoUnitario('por_formato', 1000, null, null, 'kg');
    }

    public function test_factor_cero_se_rechaza(): void
    {
        $this->expectException(InvalidArgumentException::class);
        S::dividir(1000.0, 10.0, 0.0);
    }

    public function test_unidades_incompatibles_se_rechazan(): void
    {
        foreach ([['kg', 'm'], ['m', 'm2'], ['litro', 'kg'], ['unidad', 'g'], ['m2', 'm']] as [$contenido, $consumo]) {
            try {
                S::factor($contenido, $consumo);
                $this->fail("Debió rechazar {$contenido} → {$consumo}");
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('incompatibles', $e->getMessage());
            }
        }
        $this->expectException(InvalidArgumentException::class);
        S::factor('kg', 'quintal');
    }

    public function test_precio_que_ya_viene_por_metro_no_se_divide_por_los_metros_del_envase(): void
    {
        // Separador $212/m (ya por metro) en rollo de 1680 m: el costo es $212/m, NO 212/1680.
        $ya = S::costoUnitario('ya_por_unidad', 212, 1680, 'm', 'm');
        $this->assertEqualsWithDelta(212.0, $ya['costo_unitario'], 1e-9);
        $this->assertFalse($ya['dividido']);

        // El mismo dato expresado como precio del rollo ($356.160) da el mismo costo por metro.
        $rollo = S::costoUnitario('por_formato', 212 * 1680, 1680, 'm', 'm');
        $this->assertEqualsWithDelta(212.0, $rollo['costo_unitario'], 1e-9);
        $this->assertTrue($rollo['dividido']);
    }

    public function test_el_origen_del_dato_nunca_cambia_el_calculo(): void
    {
        $base = ['modo_precio' => 'por_formato', 'contenido' => 2.5, 'unidad_contenido' => 'kg', 'unidad_consumo' => 'kg',
                 'precio_ingresado' => 7442, 'descuento_pct' => 35, 'formato' => 'bolsa'];
        $costos = [];
        foreach (['manual', 'compra', 'importado'] as $origen) {
            $costos[$origen] = (new ProductoFormato($base + ['origen' => $origen]))->calculo()['costo_unitario'];
        }
        $this->assertEqualsWithDelta($costos['manual'], $costos['compra'], 1e-12);
        $this->assertEqualsWithDelta($costos['manual'], $costos['importado'], 1e-12);
        // Y el modo (cómo se interpreta el precio) sí lo cambia: es otra decisión, explícita.
        $ya = (new ProductoFormato(array_merge($base, ['modo_precio' => 'ya_por_unidad', 'origen' => 'compra'])))->calculo()['costo_unitario'];
        $this->assertEqualsWithDelta(7442 * 0.65, $ya, 1e-9);
    }

    public function test_descuento_se_aplica_una_sola_vez_y_sin_redondear(): void
    {
        // P.U. de lista $283 con 25 % → 212,25 (la búsqueda de compras mostraba 212 redondeado).
        $this->assertEqualsWithDelta(212.25, S::precioNeto(283, false, 25), 1e-9);
        // Sales: bolsa 2,5 kg, lista $7.442, 35 % → $4.837,30 la bolsa → $1.934,92 por kg.
        $this->assertEqualsWithDelta(4837.3, S::precioNeto(7442, false, 35), 1e-9);
        $kg = S::costoUnitario('por_formato', S::precioNeto(7442, false, 35), 2.5, 'kg', 'kg');
        $this->assertEqualsWithDelta(1934.92, $kg['costo_unitario'], 1e-9);
    }

    public function test_iva_se_distingue_del_neto(): void
    {
        $this->assertEqualsWithDelta(100.0, S::precioNeto(119, true, 0), 1e-9);
        $this->assertEqualsWithDelta(100.0, S::precioNeto(100, false, 0), 1e-9);
        $this->assertEqualsWithDelta(75.0, S::precioNeto(119, true, 25), 1e-9);
    }

    public function test_precio_negativo_o_descuento_100_se_rechazan(): void
    {
        foreach ([[-1, false, 0], [10, false, 100], [10, false, -1]] as [$p, $i, $d]) {
            try {
                S::precioNeto($p, $i, $d);
                $this->fail('Debió rechazar');
            } catch (InvalidArgumentException $e) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
