<?php

namespace Tests\Unit\Precios;

use App\Http\Controllers\CotizacionController;
use App\Models\Cotizacion;
use App\Models\CotizacionDetalle;
use App\Models\CotizacionModificacion;
use App\Models\EstadoCotizacion;
use App\Models\Ventana;
use Illuminate\Http\Request;

/**
 * Historial del precio de venta total: quién/cuándo/de cuánto a cuánto, precio original guardado
 * en el primer ajuste y «Restablecer a precio original».
 */
class HistorialPrecioTest extends PreciosVentanaTestCase
{
    private function ctrl(): CotizacionController
    {
        return app(CotizacionController::class);
    }

    /** Cotización de la app: ventana 100.000 (x1) + producto 2×30.000 + ítem libre 15.000 = 175.000 neto. */
    private function crear(array $extra = []): Cotizacion
    {
        $eval = EstadoCotizacion::firstOrCreate(['nombre' => 'Evaluación']);
        $c = Cotizacion::create(array_merge(['cliente_id' => 1, 'vendedor_id' => 1, 'fecha' => '2026-12-01', 'estado_cotizacion_id' => $eval->id, 'total' => 175000], $extra));
        Ventana::create(['cotizacion_id' => $c->id, 'tipo_ventana_id' => 3, 'ancho' => 1200, 'alto' => 1000, 'color_id' => 1, 'cantidad' => 1, 'costo' => 50000, 'precio' => 100000]);
        CotizacionDetalle::create(['cotizacion_id' => $c->id, 'tipo_item' => 'producto', 'descripcion' => 'Cristal', 'cantidad' => 2, 'precio_unitario' => 30000, 'total' => 60000]);
        CotizacionDetalle::create(['cotizacion_id' => $c->id, 'tipo_item' => 'item_libre', 'descripcion' => 'Flete', 'cantidad' => 1, 'precio_unitario' => 15000, 'total' => 15000]);
        return $c->fresh(['ventanas', 'detalles']);
    }

    /** Petición de edición con los precios multiplicados por $f (como hace «Aplicar» del cotizador) y el ajuste informado. */
    private function peticion(Cotizacion $c, float $f = 1.0, ?array $ajuste = null): Request
    {
        $v = $c->ventanas->first();
        $p = $c->detalles->firstWhere('tipo_item', 'producto');
        $i = $c->detalles->firstWhere('tipo_item', 'item_libre');
        $payload = [
            'cliente_id' => 1, 'fecha' => '2026-12-02', 'estado_cotizacion_id' => $c->estado_cotizacion_id,
            'ventanas' => [[
                'id' => $v->id, 'tipo_ventana_id' => 3, 'ancho' => 1200, 'alto' => 1000, 'color_id' => 1, 'producto_vidrio_proveedor_id' => null,
                'costo' => 50000, 'precio' => round(100000 * $f), 'cantidad' => 1, 'tipo_vidrio' => 1,
            ]],
            'productos' => [[
                'id' => $p->id, 'producto_lista_id' => null, 'lista_precio_id' => null, 'descripcion' => 'Cristal', 'cantidad' => 2,
                'precio_unitario' => round(30000 * $f), 'total' => round(30000 * $f) * 2,
            ]],
            'items_libres' => [[
                'id' => $i->id, 'descripcion' => 'Flete', 'cantidad' => 1, 'precio_unitario' => round(15000 * $f), 'total' => round(15000 * $f),
            ]],
        ];
        if ($ajuste) {
            $payload['ajuste_precio'] = $ajuste + ['originales' => [
                'ventanas' => [['id' => $v->id, 'precio' => 100000]],
                'productos' => [['id' => $p->id, 'total' => 60000]],
                'items_libres' => [['id' => $i->id, 'total' => 15000]],
            ]];
        }
        return Request::create('/', 'PUT', $payload);
    }

    public function test_un_ajuste_guarda_el_precio_original_y_deja_historial_con_base_y_valor(): void
    {
        $c = $this->crear();
        $this->ctrl()->update($this->peticion($c, 1.2, ['base' => 'bruto', 'valor_ingresado' => 249900]), $c->id);

        $c = $c->fresh();
        $this->assertEquals(210000.0, (float) $c->total);                      // 175.000 × 1,2
        $this->assertEquals(175000.0, (float) $c->precio_original_info['total']);
        $mod = CotizacionModificacion::where('cotizacion_id', $c->id)->latest('id')->first();
        $this->assertSame('ajuste_precio', $mod->tipo);
        $this->assertEquals(175000.0, $mod->total_anterior);
        $this->assertEquals(210000.0, $mod->total_nuevo);
        $this->assertSame('bruto', $mod->base);
        $this->assertEquals(249900.0, (float) $mod->valor_ingresado);
    }

    public function test_el_original_se_guarda_una_sola_vez_aunque_se_ajuste_de_nuevo(): void
    {
        $c = $this->crear();
        $this->ctrl()->update($this->peticion($c, 1.2, ['base' => 'neto', 'valor_ingresado' => 210000]), $c->id);
        $c = $c->fresh(['ventanas', 'detalles']);
        // segundo ajuste sobre los precios ya ajustados: los «originales» que manda el front son los de ese momento
        $v = $c->ventanas->first(); $p = $c->detalles->firstWhere('tipo_item', 'producto'); $i = $c->detalles->firstWhere('tipo_item', 'item_libre');
        $req = $this->peticion($c, 1.0, ['base' => 'neto', 'valor_ingresado' => 100000]);
        $this->ctrl()->update($req, $c->id);

        $this->assertEquals(175000.0, (float) $c->fresh()->precio_original_info['total']);  // sigue siendo el primero
    }

    public function test_editar_sin_ajuste_registra_el_cambio_de_total_sin_tocar_el_original(): void
    {
        $c = $this->crear();
        $req = $this->peticion($c, 1.0);
        $d = $req->all(); $d['ventanas'][0]['precio'] = 120000; $d['ventanas'][0]['costo'] = 60000;
        $this->ctrl()->update(Request::create('/', 'PUT', $d), $c->id);

        $mod = CotizacionModificacion::where('cotizacion_id', $c->id)->first();
        $this->assertSame('edicion_total', $mod->tipo);
        $this->assertEquals(175000.0, $mod->total_anterior);
        $this->assertEquals(195000.0, $mod->total_nuevo);
        $this->assertNull($c->fresh()->precio_original_info);
    }

    public function test_guardar_sin_cambiar_el_total_no_deja_historial(): void
    {
        $c = $this->crear();
        $this->ctrl()->update($this->peticion($c, 1.0), $c->id);
        $this->assertSame(0, CotizacionModificacion::where('cotizacion_id', $c->id)->count());
    }

    public function test_restablecer_devuelve_las_lineas_y_el_total_al_original(): void
    {
        $c = $this->crear();
        $this->ctrl()->update($this->peticion($c, 0.8, ['base' => 'neto', 'valor_ingresado' => 140000]), $c->id);
        $this->assertEquals(140000.0, (float) $c->fresh()->total);

        $res = $this->ctrl()->restablecerPrecio($c->id);
        $this->assertSame(200, $res->getStatusCode());

        $c = $c->fresh(['ventanas', 'detalles']);
        $this->assertEquals(175000.0, (float) $c->total);
        $this->assertEquals(100000.0, (float) $c->ventanas->first()->precio);
        $this->assertEquals(100000.0, (float) $c->ventanas->first()->precio_unitario);
        $this->assertEquals(60000.0, (float) $c->detalles->firstWhere('tipo_item', 'producto')->total);
        $this->assertEquals(30000.0, (float) $c->detalles->firstWhere('tipo_item', 'producto')->precio_unitario);
        $this->assertEquals(15000.0, (float) $c->detalles->firstWhere('tipo_item', 'item_libre')->total);
        $this->assertNull($c->precio_original_info);                                          // ya no hay ajuste vigente
        $ultimo = CotizacionModificacion::where('cotizacion_id', $c->id)->latest('id')->first();
        $this->assertSame('restablecer_precio', $ultimo->tipo);
        $this->assertEquals(140000.0, $ultimo->total_anterior);
        $this->assertEquals(175000.0, $ultimo->total_nuevo);
    }

    public function test_no_se_puede_restablecer_sin_original_ni_facturada_ni_winperfil(): void
    {
        $c = $this->crear();
        $this->assertSame(422, $this->ctrl()->restablecerPrecio($c->id)->getStatusCode());      // sin original

        $this->ctrl()->update($this->peticion($c, 1.1, ['base' => 'neto', 'valor_ingresado' => 1]), $c->id);
        $c->fresh()->update(['id_documento_bsale' => '123']);                                      // facturada
        $this->assertSame(422, $this->ctrl()->restablecerPrecio($c->id)->getStatusCode());
        $this->assertEquals(192500.0, (float) $c->fresh()->total);                                // no cambió nada

        $w = $this->crear(['winperfil_numero' => 55]);
        $this->assertSame(422, $this->ctrl()->restablecerPrecio($w->id)->getStatusCode());
    }

    public function test_al_crear_las_lineas_se_asocian_por_orden_y_se_puede_restablecer(): void
    {
        // Como en store(): las líneas recién creadas ya tienen el precio ajustado y no hay ids en lo que manda el front
        $c = $this->crear();
        $c->ventanas->first()->update(['precio' => 120000]);
        CotizacionDetalle::where('cotizacion_id', $c->id)->where('tipo_item', 'producto')->update(['total' => 72000, 'precio_unitario' => 36000]);
        CotizacionDetalle::where('cotizacion_id', $c->id)->where('tipo_item', 'item_libre')->update(['total' => 18000, 'precio_unitario' => 18000]);
        $c->update(['total' => 210000]);

        app(\App\Services\PrecioOriginalService::class)->guardarOriginales($c->fresh(), [
            'ventanas' => [['id' => null, 'precio' => 100000]],
            'productos' => [['id' => null, 'total' => 60000]],
            'items_libres' => [['id' => null, 'total' => 15000]],
        ], true);
        $this->assertEquals(175000.0, (float) $c->fresh()->precio_original_info['total']);

        $this->assertSame(200, $this->ctrl()->restablecerPrecio($c->id)->getStatusCode());
        $this->assertEquals(175000.0, (float) $c->fresh()->total);
        $this->assertEquals(100000.0, (float) Ventana::where('cotizacion_id', $c->id)->first()->precio);
    }
}
