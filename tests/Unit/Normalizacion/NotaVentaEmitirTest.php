<?php

namespace Tests\Unit\Normalizacion;

use App\Http\Controllers\VentaExpressController;
use App\Models\OrdenTermopanel;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Emitir la boleta/factura DESDE la nota de venta: el pago y la conciliación de la nota pasan al documento (traspaso),
 * sin doble conteo, sin volver a descontar stock ni a crear órdenes de termopanel. Bsale va con fake (nunca se llama de verdad).
 */
class NotaVentaEmitirTest extends NotaVentaBase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.bsale.access_token' => 'token-falso', 'services.bsale.base_url' => 'https://bsale.test/v1/']);
        Http::fake(['*' => Http::response(['id' => 999, 'number' => 555, 'urlPdf' => 'https://x/pdf'], 200)]);
    }

    private function emitirDesde(int $notaId, array $body)
    {
        return app(VentaExpressController::class)->emitirDesdeNota(Request::create('/x', 'POST', $body), $notaId);
    }

    private function movimiento(float $monto): int
    {
        return DB::table('movimientos_bancarios')->insertGetId(['monto' => $monto, 'tipo' => 'C', 'conciliado' => false]);
    }

    /** Concilia el ingreso de la nota con un movimiento bancario (como hace el módulo de conciliación). */
    private function conciliarIngreso(int $ingresoId, int $movId, float $monto): void
    {
        DB::table('ingreso_movimiento')->insert(['ingreso_id' => $ingresoId, 'movimiento_id' => $movId, 'monto' => $monto]);
        $asig = DB::table('ingreso_movimiento')->where('movimiento_id', $movId)->sum('monto');
        DB::table('movimientos_bancarios')->where('id', $movId)->update(['conciliado' => $asig >= DB::table('movimientos_bancarios')->where('id', $movId)->value('monto')]);
    }

    private function totalAbonado(int $cotId): float
    {
        // Misma idea que Operaciones: notas de venta (ingresos) + lo conciliado de los documentos de la cotización
        $notas = (float) DB::table('ingresos_manuales')->where('cotizacion_id', $cotId)->sum('monto');
        $docs  = (float) DB::table('venta_movimiento as vm')->join('documentos_facturacion as df', 'df.id', '=', 'vm.venta_id')->where('df.cotizacion_id', $cotId)->sum('vm.monto');

        return $notas + $docs;
    }

    public function test_nota_pagada_y_conciliada_luego_boleta_traspasa_el_pago_sin_doble_conteo(): void
    {
        $d = $this->crear(['pagos' => [['forma_pago' => 'transferencia', 'monto' => 23800]]])->getData(true);
        $cotId = $d['cotizacion_id'];
        $ingId = (int) DB::table('ingresos_manuales')->value('id');
        $mov   = $this->movimiento(23800);
        $this->conciliarIngreso($ingId, $mov, 23800);
        $this->assertEquals(23800, $this->totalAbonado($cotId));

        $r = $this->emitirDesde($cotId, ['tipo' => 'boleta']);
        $j = $r->getData(true);

        $this->assertSame(200, $r->getStatusCode(), json_encode($j));
        $this->assertTrue($j['success']);
        $this->assertNull($j['advertencia']);
        $doc = DB::table('documentos_facturacion')->first();
        $this->assertSame($cotId, (int) $doc->cotizacion_id);
        $this->assertEquals(23800, $doc->monto);
        $this->assertSame(1, (int) $doc->tipo_documento_bsale_id);
        // El ingreso de la nota ya no cuenta; su conciliación quedó en el documento
        $this->assertSame(0, DB::table('ingresos_manuales')->count());
        $this->assertSame(0, DB::table('ingreso_movimiento')->count());
        $vm = DB::table('venta_movimiento')->get();
        $this->assertCount(1, $vm);
        $this->assertSame((int) $doc->id, (int) $vm[0]->venta_id);
        $this->assertSame($mov, (int) $vm[0]->movimiento_id);
        $this->assertEquals(23800, $vm[0]->monto);
        $this->assertSame(1, (int) DB::table('movimientos_bancarios')->where('id', $mov)->value('conciliado'));
        // Abonado una sola vez
        $this->assertEquals(23800, $this->totalAbonado($cotId));
        // El abono de la nota queda apuntando al documento y ya no cuenta como abono
        $pago = DB::table('cotizacion_pagos')->first();
        $this->assertSame((int) $doc->id, (int) $pago->documento_id);
        $this->assertNull($pago->ingreso_manual_id);
        $this->assertSame(0, (int) $pago->cuenta_como_abono);
        // Stock y órdenes: solo lo de la nota
        $this->assertSame(1, DB::table('inventario_movimientos')->count());
        // Las líneas quedan en el documento (para reimprimir orden de corte)
        $this->assertSame(1, DB::table('documento_items')->where('documento_facturacion_id', $doc->id)->count());
    }

    public function test_nota_parcial_y_luego_factura_reutiliza_el_pago_y_cobra_el_saldo(): void
    {
        $d = $this->crear(['pagos' => [['forma_pago' => 'transferencia', 'monto' => 10000]]])->getData(true);
        $cotId = $d['cotizacion_id'];
        $ingId = (int) DB::table('ingresos_manuales')->value('id');
        $mov   = $this->movimiento(10000);
        $this->conciliarIngreso($ingId, $mov, 10000);

        DB::table('clientes')->where('id', $this->clienteId)->update(['bsale_id' => 321]);   // la factura exige cliente en Bsale
        $r = $this->emitirDesde($cotId, ['tipo' => 'factura', 'pagos' => [['forma_pago' => 'efectivo', 'monto' => 13800]]]);
        $this->assertSame(200, $r->getStatusCode(), json_encode($r->getData(true)));

        // A Bsale van los dos pagos: el de la nota y el del saldo
        $enviado = null;
        Http::assertSent(function (HttpRequest $req) use (&$enviado) { $enviado = $req->data(); return true; });
        $montos = collect($enviado['payments'])->pluck('amount')->sort()->values()->all();
        $this->assertSame([10000, 13800], $montos);
        $this->assertSame(5, $enviado['documentTypeId']);

        $doc = DB::table('documentos_facturacion')->first();
        $this->assertSame(5, (int) $doc->tipo_documento_bsale_id);
        $this->assertEquals(23800, $doc->monto);
        $this->assertSame(0, DB::table('ingresos_manuales')->count());
        // Lo conciliado (10.000) pasa al documento y se cuenta una sola vez
        $this->assertEquals(10000, DB::table('venta_movimiento')->where('venta_id', $doc->id)->sum('monto'));
        $this->assertEquals(10000, $this->totalAbonado($cotId));
    }

    public function test_dos_pagos_de_la_nota_al_mismo_movimiento_se_suman_en_una_sola_fila(): void
    {
        $d = $this->crear(['pagos' => [['forma_pago' => 'transferencia', 'monto' => 10000], ['forma_pago' => 'transferencia', 'monto' => 13800]]])->getData(true);
        $mov = $this->movimiento(23800);
        foreach (DB::table('ingresos_manuales')->get() as $ing) {
            $this->conciliarIngreso($ing->id, $mov, (float) $ing->monto);
        }

        $this->assertSame(200, $this->emitirDesde($d['cotizacion_id'], ['tipo' => 'boleta'])->getStatusCode());
        $vm = DB::table('venta_movimiento')->get();
        $this->assertCount(1, $vm);
        $this->assertEquals(23800, $vm[0]->monto);
    }

    public function test_si_el_saldo_no_esta_cubierto_no_emite_ni_toca_nada(): void
    {
        $d = $this->crear(['pagos' => [['forma_pago' => 'transferencia', 'monto' => 10000]]])->getData(true);

        $r = $this->emitirDesde($d['cotizacion_id'], ['tipo' => 'boleta']);   // faltan 13.800

        $this->assertSame(422, $r->getStatusCode());
        $this->assertSame(0, DB::table('documentos_facturacion')->count());
        $this->assertSame(1, DB::table('ingresos_manuales')->count());
        Http::assertNothingSent();
    }

    public function test_una_nota_no_se_emite_dos_veces(): void
    {
        $d = $this->crear(['pagos' => [['forma_pago' => 'efectivo', 'monto' => 23800]]])->getData(true);
        $this->assertSame(200, $this->emitirDesde($d['cotizacion_id'], ['tipo' => 'boleta'])->getStatusCode());

        $r = $this->emitirDesde($d['cotizacion_id'], ['tipo' => 'factura']);

        $this->assertSame(422, $r->getStatusCode());
        $this->assertSame(1, DB::table('documentos_facturacion')->count());
    }

    public function test_notas_abiertas_lista_con_saldo_y_deja_de_listar_la_emitida(): void
    {
        $a = $this->crear(['pagos' => [['forma_pago' => 'transferencia', 'monto' => 10000]]])->getData(true);
        $b = $this->crear(['pagos' => [['forma_pago' => 'efectivo', 'monto' => 23800]]])->getData(true);

        $lista = fn () => app(VentaExpressController::class)->notasAbiertas(Request::create('/x', 'GET', ['cliente_id' => $this->clienteId]))->getData(true);
        $l = collect($lista())->keyBy('id');
        $this->assertCount(2, $l);
        $this->assertSame('NV-' . $a['cotizacion_id'], $l[$a['cotizacion_id']]['folio']);
        $this->assertEquals(23800, $l[$a['cotizacion_id']]['total']);
        $this->assertEquals(10000, $l[$a['cotizacion_id']]['pagado']);
        $this->assertEquals(13800, $l[$a['cotizacion_id']]['por_cobrar']);
        $this->assertEquals(0, $l[$b['cotizacion_id']]['por_cobrar']);

        $this->emitirDesde($b['cotizacion_id'], ['tipo' => 'boleta']);
        $this->assertSame([$a['cotizacion_id']], collect($lista())->pluck('id')->all());
    }

    public function test_emitir_desde_la_nota_no_repite_ordenes_de_termopanel(): void
    {
        $items = [['nombre' => 'Termopanel 4+10+4 Vialum', 'cantidad' => 1, 'precio' => 56000, 'es_vidrio' => true, 'ancho' => 1000, 'alto' => 1000, 'piezas' => 1, 'pcp_id' => $this->pcpPropio, 'separador' => 'MATE']];
        $d = $this->crear(['pagos' => [['forma_pago' => 'efectivo', 'monto' => 66640]]], $items)->getData(true);
        $this->assertSame(1, OrdenTermopanel::count());

        $r = $this->emitirDesde($d['cotizacion_id'], ['tipo' => 'boleta']);

        $this->assertSame(200, $r->getStatusCode(), json_encode($r->getData(true)));
        $this->assertSame(1, OrdenTermopanel::count());
        $this->assertSame($d['cotizacion_id'], (int) OrdenTermopanel::first()->cotizacion_id);
    }
}
