<?php

namespace Tests\Unit\Normalizacion;

use App\Http\Controllers\ProductoController;
use App\Http\Controllers\ProductoFormatoController;
use App\Models\Producto;
use App\Models\ProductoColorProveedor;
use App\Models\ProductoFormato;
use App\Models\Proveedor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pantalla de normalización (etapa 1): vincular líneas de compra, crear producto/proveedor, confirmar a mano.
 * Garantías: no toca producto_color_proveedor ni lista_precios; las compras nuevas no cambian nada;
 * los productos nuevos no están disponibles en cotizaciones.
 */
class ProductoFormatoControllerTest extends NormalizacionTestCase
{
    private function ctrl(): ProductoFormatoController
    {
        return app(ProductoFormatoController::class);
    }

    private function req(array $datos, int $userId = 7): Request
    {
        $r = Request::create('/x', 'POST', $datos);
        $r->setUserResolver(fn() => (object) ['id' => $userId]);
        return $r;
    }

    private function lineaHotmelt(): \App\Models\CompraItem
    {
        return $this->linea('COMERCIAL SOLUEX SpA', 586532, '2026-05-11', [
            'codigo' => '20202STC004', 'nombre' => 'Sellotec 114 Hotmelt SBS 7 kg', 'cantidad' => 28, 'unidad' => 'KG',
            'precio_unitario' => 5680, 'descuento' => 0, 'total_linea' => 159040,
        ]);
    }

    private function datosHotmelt(int $lineaId, array $extra = []): array
    {
        return array_merge([
            'producto_nuevo' => ['nombre' => 'Hotmelt Sellotec 114 SBS'],
            'proveedor_nuevo' => ['nombre' => 'COMERCIAL SOLUEX SpA'],
            'codigo_proveedor' => '20202STC004',
            'formato' => 'bolsa', 'modo_precio' => 'por_formato', 'contenido' => 7, 'unidad_contenido' => 'kg', 'unidad_consumo' => 'g',
            'precio_ingresado' => 39760, 'precio_con_iva' => false, 'descuento_pct' => 0,
            'origen' => 'compra', 'compra_item_id' => $lineaId,
        ], $extra);
    }

    private function snapshotPrecios(): array
    {
        return [
            'pcp'   => DB::table('producto_color_proveedor')->orderBy('id')->get()->toJson(),
            'lista' => DB::table('lista_precios')->orderBy('id')->get()->toJson(),
        ];
    }

    public function test_crear_desde_linea_de_compra_crea_producto_y_proveedor_y_no_toca_precios_del_catalogo(): void
    {
        $existente = Producto::create(['nombre' => 'Cristal Claro 4mm']);
        $pcp = ProductoColorProveedor::create(['producto_id' => $existente->id, 'proveedor_id' => 1, 'costo' => 6334]);
        DB::table('lista_precios')->insert(['producto_id' => $existente->id, 'precio_costo' => 6334, 'precio_venta' => 10000]);
        $antes = $this->snapshotPrecios();

        $linea = $this->lineaHotmelt();
        $resp = $this->ctrl()->store($this->req($this->datosHotmelt($linea->id)));
        $fila = $resp->getData(true)['data'];

        $this->assertSame(201, $resp->getStatusCode());
        $this->assertSame('propuesto', $fila['estado']);                    // nunca nace confirmada
        $this->assertEqualsWithDelta(5.68, $fila['costo_unitario'], 1e-9);  // por gramo, sin redondear
        $this->assertEqualsWithDelta(39760, $fila['precio_neto'], 1e-9);
        $this->assertEquals(1000.0, $fila['factor']);   // kg → g
        $this->assertFalse($fila['producto']['disponible_cotizacion']);     // el producto nuevo NO queda disponible en cotizaciones
        $this->assertSame('COMERCIAL SOLUEX SpA', $fila['proveedor']['nombre']);
        $this->assertSame('compra', $fila['origen']);
        $this->assertSame('2026-05-11', $fila['fecha_precio']);

        // Nada del catálogo cambió y no se creó ningún pcp ni fila de lista de precios
        $this->assertSame($antes, $this->snapshotPrecios());
        $this->assertSame(1, ProductoColorProveedor::count());
        $this->assertSame(6334, (int) $pcp->fresh()->costo);
    }

    public function test_vincular_a_producto_existente_no_modifica_su_precio_del_catalogo(): void
    {
        $existente = Producto::create(['nombre' => 'Sales higroscópicas']);
        ProductoColorProveedor::create(['producto_id' => $existente->id, 'proveedor_id' => 1, 'costo' => 3000]);
        $prov = Proveedor::create(['nombre' => 'Aluminios 2000']);
        $linea = $this->linea('ALUMINIOS 2000 SPA', 409883, '2026-05-19', ['codigo' => '080300017', 'nombre' => 'SALES HIGROSCOPICAS 1 A 1.5MM (BOLSA 2.5 KGS.)', 'cantidad' => 10, 'unidad' => 'BOL', 'precio_unitario' => 7442, 'descuento' => 35, 'total_linea' => 48373]);

        $resp = $this->ctrl()->store($this->req([
            'producto_id' => $existente->id, 'proveedor_id' => $prov->id, 'formato' => 'bolsa', 'modo_precio' => 'por_formato',
            'contenido' => 2.5, 'unidad_contenido' => 'kg', 'unidad_consumo' => 'kg', 'precio_ingresado' => 7442, 'descuento_pct' => 35,
            'origen' => 'compra', 'compra_item_id' => $linea->id,
        ]));
        $fila = $resp->getData(true)['data'];

        $this->assertEqualsWithDelta(1934.92, $fila['costo_unitario'], 1e-9);
        $this->assertSame(3000, (int) ProductoColorProveedor::where('producto_id', $existente->id)->value('costo')); // intacto
        $tipos = array_column($fila['alertas'], 'tipo');
        $this->assertContains('descuento', $tipos);
        $this->assertContains('catalogo_con_precio', $tipos);               // avisa que el catálogo tiene su propio precio
        $this->assertTrue((bool) Producto::find($existente->id)->disponible_cotizacion); // un producto existente no cambia de disponibilidad
    }

    public function test_confirmar_es_manual_y_editar_el_costo_obliga_a_confirmar_de_nuevo(): void
    {
        $linea = $this->lineaHotmelt();
        $id = $this->ctrl()->store($this->req($this->datosHotmelt($linea->id)))->getData(true)['data']['id'];

        $conf = $this->ctrl()->confirmar($this->req([], 7), $id)->getData(true)['data'];
        $this->assertSame('confirmado', $conf['estado']);
        $this->assertSame(7, (int) ProductoFormato::find($id)->confirmado_por);

        // Cambiar origen, nota o código NO cambia el costo ni quita la confirmación
        $this->ctrl()->update($this->req($this->datosHotmelt($linea->id, ['origen' => 'manual', 'compra_item_id' => null, 'nota' => 'ok', 'codigo_proveedor' => 'X'])), $id);
        $this->assertSame('confirmado', ProductoFormato::find($id)->estado);
        $this->assertEqualsWithDelta(5.68, $this->ctrl()->index(Request::create('/x'))->getData(true)['data'][0]['costo_unitario'], 1e-9);

        // Cambiar el precio sí exige confirmar otra vez
        $mod = $this->ctrl()->update($this->req($this->datosHotmelt($linea->id, ['precio_ingresado' => 42000])), $id)->getData(true)['data'];
        $this->assertSame('propuesto', $mod['estado']);
        $this->assertNull(ProductoFormato::find($id)->confirmado_at);
    }

    public function test_una_compra_nueva_no_actualiza_nada_pero_avisa(): void
    {
        $linea = $this->lineaHotmelt();
        $id = $this->ctrl()->store($this->req($this->datosHotmelt($linea->id)))->getData(true)['data']['id'];
        $this->ctrl()->confirmar($this->req([]), $id);
        $antes = ProductoFormato::find($id)->getAttributes();

        // Llega una compra posterior del mismo código con otro precio
        $this->linea('COMERCIAL SOLUEX SpA', 589219, '2026-06-20', ['codigo' => '20202STC004', 'nombre' => 'Sellotec 114 Hotmelt SBS 7 kg', 'cantidad' => 70, 'unidad' => 'KG', 'precio_unitario' => 6100, 'descuento' => 0, 'total_linea' => 427000]);

        $this->assertSame($antes, ProductoFormato::find($id)->getAttributes());          // ficha intacta
        $fila = $this->ctrl()->index(Request::create('/x'))->getData(true)['data'][0];
        $this->assertSame('confirmado', $fila['estado']);
        $this->assertEqualsWithDelta(5.68, $fila['costo_unitario'], 1e-9);
        $this->assertContains('compra_posterior', array_column($fila['alertas'], 'tipo'));
    }

    public function test_validaciones_contenido_cero_unidades_incompatibles_y_duplicados(): void
    {
        $linea = $this->lineaHotmelt();
        $intentar = function (array $extra, string $campo) use ($linea) {
            try {
                $this->ctrl()->store($this->req($this->datosHotmelt($linea->id, $extra)));
                $this->fail("Debió rechazar ($campo)");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($campo, $e->errors());
            }
        };
        $intentar(['contenido' => 0], 'contenido');
        $intentar(['contenido' => -3], 'contenido');
        $intentar(['unidad_contenido' => 'kg', 'unidad_consumo' => 'm'], 'unidad_consumo');   // kg → m incompatible
        $intentar(['contenido' => null], 'contenido');                                        // por formato exige contenido
        $intentar(['descuento_pct' => 100], 'descuento_pct');
        $intentar(['precio_ingresado' => -1], 'precio_ingresado');
        $intentar(['origen' => 'compra', 'compra_item_id' => null], 'compra_item_id');
        $this->assertSame(0, ProductoFormato::count());
        $this->assertSame(0, Producto::count());          // una validación fallida no deja productos ni proveedores sueltos
        $this->assertSame(0, Proveedor::count());

        $this->ctrl()->store($this->req($this->datosHotmelt($linea->id)));
        $producto = Producto::first();
        try {
            $this->ctrl()->store($this->req($this->datosHotmelt($linea->id, ['producto_nuevo' => null, 'producto_id' => $producto->id, 'proveedor_nuevo' => null, 'proveedor_id' => Proveedor::first()->id])));
            $this->fail('Debió rechazar la ficha duplicada');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('producto_id', $e->errors());
        }
    }

    public function test_precio_ya_por_metro_con_envase_informado_no_se_divide(): void
    {
        $linea = $this->linea('COMERCIAL SOLUEX SpA', 777, '2026-10-25', ['codigo' => '11101STC001', 'nombre' => 'Sellotec 111 SBS Sep 9,5 x 6,5 Bronce STA 1680 m', 'cantidad' => 1680, 'unidad' => 'M', 'precio_unitario' => 283, 'descuento' => 25, 'total_linea' => 356580]);
        $fila = $this->ctrl()->store($this->req([
            'producto_nuevo' => ['nombre' => 'Separador 9,5 bronce'], 'proveedor_nuevo' => ['nombre' => 'COMERCIAL SOLUEX SpA'],
            'formato' => 'rollo', 'modo_precio' => 'ya_por_unidad', 'contenido' => 1680, 'unidad_contenido' => 'm', 'unidad_consumo' => 'm',
            'precio_ingresado' => 283, 'descuento_pct' => 25, 'origen' => 'compra', 'compra_item_id' => $linea->id,
        ]))->getData(true)['data'];
        $this->assertEqualsWithDelta(212.25, $fila['costo_unitario'], 1e-9);   // ni dividido por 1680 ni con descuento repetido
        $this->assertContains('envase_referencia', array_column($fila['alertas'], 'tipo'));
    }

    public function test_proveedor_nuevo_reutiliza_el_existente_aunque_cambie_la_escritura(): void
    {
        $existente = Proveedor::create(['nombre' => 'Comercial Soluex Ltda.']);
        $otro = Proveedor::create(['nombre' => 'Comercial Otra SpA']);
        $linea = $this->lineaHotmelt();
        $fila = $this->ctrl()->store($this->req($this->datosHotmelt($linea->id)))->getData(true)['data'];   // 'COMERCIAL SOLUEX SpA'
        $this->assertSame($existente->id, $fila['proveedor']['id']);
        $this->assertSame(2, Proveedor::count());   // no creó otro Soluex ni confundió a «Comercial Otra»
        $this->assertNotSame($otro->id, $fila['proveedor']['id']);
    }

    public function test_los_productos_nuevos_no_aparecen_en_el_listado_de_productos_del_cotizador(): void
    {
        Producto::create(['nombre' => 'Cristal Claro 4mm']);
        $linea = $this->lineaHotmelt();
        $this->ctrl()->store($this->req($this->datosHotmelt($linea->id)));
        $this->assertSame(2, Producto::count());

        $lista = app(ProductoController::class)->index()->getData(true);
        $nombres = array_column($lista, 'nombre');
        $this->assertContains('Cristal Claro 4mm', $nombres);
        $this->assertNotContains('Hotmelt Sellotec 114 SBS', $nombres);        // no disponible en cotizaciones

        // Pero la pantalla de normalización sí lo encuentra
        $busq = $this->ctrl()->productos(Request::create('/x', 'GET', ['q' => 'hotmelt']))->getData(true)['data'];
        $this->assertCount(1, $busq);
        $this->assertSame(0, (int) $busq[0]['disponible_cotizacion']);
    }

    public function test_busqueda_de_compras_muestra_neto_sin_redondear_y_si_el_total_ya_trae_el_descuento(): void
    {
        $sales = $this->linea('ALUMINIOS 2000 SPA', 409883, '2026-05-19', ['codigo' => '080300017', 'nombre' => 'SALES HIGROSCOPICAS 1 A 1.5MM (BOLSA 2.5 KGS.)', 'cantidad' => 10, 'unidad' => 'BOL', 'precio_unitario' => 7442, 'descuento' => 35, 'total_linea' => 48373]);
        $this->linea('COMERCIAL SOLUEX SpA', 777, '2026-10-25', ['codigo' => '11101STC001', 'nombre' => 'Sellotec 111 SBS Sep 9,5 x 6,5 Bronce STA 1680 m', 'cantidad' => 1680, 'unidad' => 'M', 'precio_unitario' => 283, 'descuento' => 25, 'total_linea' => 356580]);

        $r = $this->ctrl()->compras(Request::create('/x', 'GET', ['q' => 'sep 9,5']))->getData(true)['data'];
        $this->assertCount(1, $r);
        $this->assertEqualsWithDelta(212.25, $r[0]['precio_neto'], 1e-9);
        $this->assertEqualsWithDelta(283.0, $r[0]['precio_lista'], 1e-9);
        $this->assertTrue($r[0]['total_incluye_descuento']);                    // 1680 × 212,25 = 356.580

        $s = $this->ctrl()->compras(Request::create('/x', 'GET', ['q' => 'sales']))->getData(true)['data'][0];
        $this->assertEqualsWithDelta(4837.3, $s['precio_neto'], 1e-9);
        $this->assertTrue($s['total_incluye_descuento']);

        // Una vez vinculada deja de aparecer en "sin vincular"
        $this->ctrl()->store($this->req([
            'producto_nuevo' => ['nombre' => 'Sales'], 'proveedor_nuevo' => ['nombre' => 'Aluminios 2000'], 'formato' => 'bolsa', 'modo_precio' => 'por_formato',
            'contenido' => 2.5, 'unidad_contenido' => 'kg', 'unidad_consumo' => 'kg', 'precio_ingresado' => 7442, 'descuento_pct' => 35, 'origen' => 'compra', 'compra_item_id' => $sales->id,
        ]));
        $sin = $this->ctrl()->compras(Request::create('/x', 'GET', ['q' => 'sales', 'vinculo' => 'sin_vincular']))->getData(true)['data'];
        $this->assertCount(0, $sin);
    }

    public function test_el_precio_exacto_sale_del_total_de_la_linea_porque_el_precio_unitario_de_la_factura_es_entero(): void
    {
        // Casos reales de producción (Soluex, separadores Sellotec 111 en metros)
        $this->linea('COMERCIAL SOLUEX SpA', 583813, '2026-04-24', ['codigo' => '11110STC040', 'nombre' => 'Sellotec 111 SBS Sep 9,5 x 6,5 Bronce Claro STA 1680 m', 'cantidad' => 1680, 'unidad' => 'MT', 'precio_unitario' => 196, 'descuento' => 0, 'total_linea' => 330624]);
        $this->linea('COMERCIAL SOLUEX SpA', 618305, '2026-10-26', ['codigo' => '11110STC043', 'nombre' => 'Sellotec 111 SBS Sep 9,5 x 6,5 Bronce STA 1680 m', 'cantidad' => 1680, 'unidad' => 'MT', 'precio_unitario' => 282, 'descuento' => 25, 'total_linea' => 355320]);

        $filas = collect($this->ctrl()->compras(Request::create('/x', 'GET', ['q' => 'sep 9,5']))->getData(true)['data'])->keyBy('folio');

        // Sin descuento: P.U. entero 196 (truncado) pero el total dice $196,80 por metro
        $a = $filas[583813];
        $this->assertEqualsWithDelta(196.8, $a['precio_neto_exacto'], 1e-9);
        $this->assertEqualsWithDelta(196.8, $a['precio_lista_exacto'], 1e-9);
        $this->assertEqualsWithDelta(196.0, $a['precio_neto'], 1e-9);           // el aproximado queda disponible
        $this->assertTrue($a['total_incluye_descuento']);                       // la diferencia es solo el truncado del P.U.

        // Con 25 %: $282 × 0,75 = $211,50 exacto; el precio "de lista" exacto vuelve a $282
        $b = $filas[618305];
        $this->assertEqualsWithDelta(211.5, $b['precio_neto_exacto'], 1e-9);
        $this->assertEqualsWithDelta(282.0, $b['precio_lista_exacto'], 1e-9);
        $this->assertTrue($b['total_incluye_descuento']);

        // Prellenar la ficha con el precio exacto (y el descuento) da el neto exacto UNA sola vez
        $fila = $this->ctrl()->store($this->req([
            'producto_nuevo' => ['nombre' => 'Separador 9,5 bronce'], 'proveedor_nuevo' => ['nombre' => 'COMERCIAL SOLUEX SpA'],
            'formato' => 'rollo', 'modo_precio' => 'ya_por_unidad', 'contenido' => 1680, 'unidad_contenido' => 'm', 'unidad_consumo' => 'm',
            'precio_ingresado' => $b['precio_lista_exacto'], 'descuento_pct' => $b['descuento_pct'], 'origen' => 'compra', 'compra_item_id' => $b['compra_item_id'],
        ]))->getData(true)['data'];
        $this->assertEqualsWithDelta(211.5, $fila['costo_unitario'], 1e-6);
        $this->assertContains('descuento', array_column($fila['alertas'], 'tipo'));   // el aviso del descuento se mantiene
    }

    public function test_si_el_total_de_la_linea_no_trae_el_descuento_se_avisa(): void
    {
        // P.U. $283 con 25 % declarado, pero el total es 1680 × 283 (sin descuento)
        $this->linea('COMERCIAL SOLUEX SpA', 999, '2026-10-25', ['codigo' => 'X1', 'nombre' => 'Sellotec 111 SBS Sep 9,5 x 6,5 prueba', 'cantidad' => 1680, 'unidad' => 'MT', 'precio_unitario' => 283, 'descuento' => 25, 'total_linea' => 475440]);
        $f = $this->ctrl()->compras(Request::create('/x', 'GET', ['q' => 'prueba']))->getData(true)['data'][0];
        $this->assertFalse($f['total_incluye_descuento']);
        $this->assertEqualsWithDelta(283.0, $f['precio_neto_exacto'], 1e-9);   // el exacto sigue siendo total ÷ cantidad
    }

    public function test_la_migracion_no_carga_precios_ni_confirma_nada_y_los_productos_existentes_quedan_disponibles(): void
    {
        // El esquema ya corrió la migración en setUp(): tablas vacías, ningún producto/proveedor/pcp creado.
        $this->assertSame(0, ProductoFormato::count());
        $this->assertSame(0, ProductoColorProveedor::count());
        $this->assertSame(0, DB::table('lista_precios')->count());

        // Escenario real: productos que existían ANTES de la migración quedan disponibles (default 1) y la migración es idempotente.
        DB::statement('DROP TABLE producto_formatos');
        DB::statement('CREATE TABLE productos_previos AS SELECT id, nombre FROM productos');
        \Illuminate\Support\Facades\Schema::drop('productos');
        \Illuminate\Support\Facades\Schema::create('productos', function ($t) { $t->id(); $t->string('nombre'); $t->timestamps(); });
        DB::table('productos')->insert([['nombre' => 'Antiguo A'], ['nombre' => 'Antiguo B']]);
        $this->migrarFormatos();
        $this->migrarFormatos();   // dos veces: sin error
        $this->assertSame(2, DB::table('productos')->where('disponible_cotizacion', 1)->count());
        $this->assertSame(0, DB::table('producto_formatos')->count());
    }
}
