<?php

namespace Tests\Unit\Normalizacion;

use App\Http\Controllers\CncPiezaController;
use App\Models\CncPieza;
use App\Models\OrdenTermopanel;
use App\Services\CncPiezaService;
use App\Services\OrdenTermopanelService;
use App\Support\XlsWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/** Lista de vidrios para la CNC (etapa 3): piezas desde las órdenes, vidrios sueltos y archivo de salida. */
class CncPiezaTest extends NormalizacionTestCase
{
    private int $cotizacionId;

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('estados_cotizacion', function ($t) { $t->id(); $t->string('nombre'); $t->timestamps(); });
        Schema::create('clientes', function ($t) { $t->id(); $t->string('razon_social')->nullable(); $t->string('first_name')->nullable(); $t->string('last_name')->nullable(); $t->timestamps(); });
        Schema::create('cotizaciones', function ($t) {
            $t->id(); $t->unsignedBigInteger('cliente_id')->nullable(); $t->unsignedBigInteger('estado_cotizacion_id')->nullable();
            $t->string('estado_produccion')->nullable(); $t->string('public_token')->nullable(); $t->string('winperfil_numero')->nullable();
            $t->string('winperfil_serie')->nullable(); $t->string('winperfil_presupuesto')->nullable(); $t->unsignedInteger('winperfil_oferta')->nullable();
            $t->string('estado_tecnico')->nullable(); $t->decimal('total', 12, 2)->default(0); $t->timestamps();
        });
        Schema::create('cotizacion_detalles', function ($t) { $t->id(); $t->unsignedBigInteger('cotizacion_id'); $t->string('tipo_item')->nullable(); $t->string('descripcion')->nullable(); $t->timestamps(); });
        foreach (['Blanco', 'Negro', 'Sin Color'] as $i => $n) {
            DB::table('colores')->insert(['id' => $i + 1, 'nombre' => $n]);
        }
        (include base_path('database/migrations/2026_12_22_100000_create_ordenes_termopanel_table.php'))->up();
        (include base_path('database/migrations/2026_12_23_100000_create_cnc_piezas_tables.php'))->up();
        (include base_path('database/migrations/2026_12_29_110000_add_tipo_vidrio_to_cnc_tables.php'))->up();
        $cliente = DB::table('clientes')->insertGetId(['razon_social' => 'Cliente de Prueba SpA']);
        $this->cotizacionId = DB::table('cotizaciones')->insertGetId([
            'cliente_id' => $cliente, 'winperfil_numero' => '900', 'winperfil_serie' => 'A', 'winperfil_presupuesto' => '800', 'winperfil_oferta' => 1,
        ]);
    }

    private function orden(array $extra = []): OrdenTermopanel
    {
        return OrdenTermopanel::create($extra + [
            'cotizacion_id' => $this->cotizacionId, 'origen' => 'winperfil', 'clave' => 'k' . uniqid(), 'cliente' => 'Cliente de Prueba SpA',
            'ventana' => 'V1', 'referencia' => 'DVH04+10+04CL', 'composicion' => '4+10+4', 'esp_ext_mm' => 4, 'camara_mm' => 10, 'esp_int_mm' => 4,
            'tipo_vidrio' => 'claro', 'ancho_mm' => 932, 'alto_mm' => 1418, 'cantidad' => 1, 'es_propio' => true, 'estado' => 'pendiente',
        ]);
    }

    private function sync(): array
    {
        return app(CncPiezaService::class)->sincronizarCotizacion($this->cotizacionId);
    }

    public function test_un_termo_4_10_4_son_dos_vidrios_de_4_mm_en_un_solo_grupo(): void
    {
        $this->orden(['cantidad' => 2]);
        $this->sync();
        $p = CncPieza::all();
        $this->assertCount(1, $p);
        $this->assertSame([4, 4, 932, 1418], [$p[0]->cantidad, $p[0]->espesor_mm, $p[0]->ancho_mm, $p[0]->alto_mm]);
        $this->assertSame('termopanel', $p[0]->origen);
    }

    public function test_un_termo_4_10_5_se_separa_por_espesor(): void
    {
        $this->orden(['composicion' => '4+10+5', 'esp_int_mm' => 5, 'cantidad' => 3]);
        $this->sync();
        $p = CncPieza::orderBy('espesor_mm')->get();
        $this->assertCount(2, $p);
        $this->assertSame([[4, 3], [5, 3]], [[$p[0]->espesor_mm, $p[0]->cantidad], [$p[1]->espesor_mm, $p[1]->cantidad]]);
    }

    public function test_termo_empavonado_son_dos_vidrios_uno_claro_y_uno_empavonado_y_lo_comprado_no_entra(): void
    {
        $this->orden(['tipo_vidrio' => 'empavonado', 'referencia' => 'DVH04+10+04EMP']);
        $this->orden(['es_propio' => false, 'ventana' => 'V2']);
        $this->sync();
        $this->assertSame(2, CncPieza::count());
        $this->assertSame(1, (int) CncPieza::where('tipo_vidrio', 'claro')->value('cantidad'));
        $emp = CncPieza::where('tipo_vidrio', 'empavonado')->first();
        $this->assertSame(1, (int) $emp->cantidad);
        $this->assertSame('EMPAVONADO', $emp->nota);
    }

    public function test_cada_vidrio_del_termo_toma_el_tipo_de_su_lado(): void
    {
        $caso = fn (string $ref, int $e, int $i) => OrdenTermopanel::make([
            'referencia' => $ref, 'tipo_vidrio' => 'claro', 'esp_ext_mm' => $e, 'esp_int_mm' => $i, 'cantidad' => 2, 'es_propio' => true]);

        $g = CncPiezaService::gruposDeTermopanel($caso('DVH04+10+06LAM', 4, 6));
        $this->assertSame([[4, 'claro', 2], [6, 'laminado', 2]], array_map(fn ($x) => [$x['espesor_mm'], $x['tipo'], $x['cantidad']], $g));

        $g = CncPiezaService::gruposDeTermopanel($caso('DVH04SEM+10+06LAM', 4, 6));
        $this->assertSame(['semilla', 'laminado'], array_column($g, 'tipo'));

        $g = CncPiezaService::gruposDeTermopanel($caso('TP06LAM+10+06LAM', 6, 6)); // los dos iguales: un solo grupo
        $this->assertCount(1, $g);
        $this->assertSame([6, 'laminado', 4], [$g[0]['espesor_mm'], $g[0]['tipo'], $g[0]['cantidad']]);

        $g = CncPiezaService::gruposDeTermopanel($caso('DVH04+10+04CL', 4, 4));
        $this->assertSame([4, 'claro', 4], [$g[0]['espesor_mm'], $g[0]['tipo'], $g[0]['cantidad']]);

        $g = CncPiezaService::gruposDeTermopanel($caso('TP05+12+04 LOWE ARG', 5, 4));
        $this->assertSame(['claro', 'low-e'], array_column($g, 'tipo'));
    }

    public function test_tipos_de_vidrios_sueltos(): void
    {
        $t = fn ($r, $d) => CncPiezaService::tipoDeSuelto($r, $d);
        $this->assertSame('claro', $t('CR04CL', 'CRISTAL 4 MM CLARO'));
        $this->assertSame('templado', $t('TEMP10CL', 'CRISTAL TEMPLADO 10 MM CLARO'));
        $this->assertSame('saten', $t('CR04SATEN', 'CRISTAL 4 MM SATEN'));
        $this->assertSame('espejo', $t('ESP04CL', 'ESPEJO 4MM CALRO'));
        $this->assertSame('laminado', $t('LAM06CL', 'LAMINADO DE SEGURIDAD 3+3 CLARO'));
        $this->assertSame('semilla', $t('CR04SEM', 'CRISTAL 4 MM SEMILLA'));
    }

    public function test_resincronizar_actualiza_lo_pendiente_no_pisa_la_nota_y_no_toca_lo_exportado(): void
    {
        $o = $this->orden();
        $this->sync();
        CncPieza::first()->update(['nota' => 'mi nota']);
        $o->update(['ancho_mm' => 1000]);
        $r = $this->sync();
        $this->assertSame(1, $r['actualizadas']);
        $this->assertSame([1000, 'mi nota'], [CncPieza::first()->ancho_mm, CncPieza::first()->nota]);

        CncPieza::first()->update(['estado' => 'exportada']);
        $o->update(['ancho_mm' => 1200]);
        $this->sync();
        $this->assertSame(1000, CncPieza::first()->ancho_mm, 'ya exportada: no se modifica');
        $this->assertSame(1, CncPieza::count());
    }

    public function test_si_la_orden_sale_o_se_descarta_la_pieza_pendiente_se_borra_y_no_vuelve(): void
    {
        $o = $this->orden();
        $this->sync();
        $o->update(['estado' => 'descartada']);
        $r = $this->sync();
        $this->assertSame(1, $r['eliminadas']);
        $this->assertSame(0, CncPieza::count());
    }

    public function test_una_pieza_descartada_a_mano_no_se_recrea(): void
    {
        $this->orden();
        $this->sync();
        CncPieza::first()->update(['estado' => 'descartada']);
        $this->sync();
        $this->assertSame(1, CncPieza::count());
    }

    public function test_laminado_suma_sus_dos_laminas(): void
    {
        $this->assertSame(6, CncPiezaService::espesorDeTexto('LAMINADO DE SEGURIDAD 3+3 CLARO'));
        $this->assertSame(8, CncPiezaService::espesorDeTexto('LAMINADO DE SEGURIDAD 4+4 CLARO'));
        $this->assertSame(10, CncPiezaService::espesorDeTexto('LAMINADO DE SEGURIDAD 5+5 CLARO'));
        $this->assertSame(10, CncPiezaService::espesorDeTexto('LAM10CL'));
        $this->assertSame(10, CncPiezaService::espesorDeTexto('CRISTAL TEMPLADO LAMINAD 10 MM CLARO'));
        $this->assertSame(4, CncPiezaService::espesorDeTexto('Vidrio 4mm'));
    }

    public function test_espesor_se_lee_de_la_referencia_o_la_descripcion(): void
    {
        $this->assertSame(5, CncPiezaService::espesorDeTexto('CR05CL'));
        $this->assertSame(6, CncPiezaService::espesorDeTexto('LAM06CL'));
        $this->assertSame(5, CncPiezaService::espesorDeTexto('Cristal 5 mm claro'));
        $this->assertSame(10, CncPiezaService::espesorDeTexto('Vidrio 10mm'));
        $this->assertNull(CncPiezaService::espesorDeTexto('Vidrio templado'));
    }

    public function test_trae_los_vidrios_simples_de_winperfil_y_no_los_termopaneles(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        $det = fn ($ref, $desc, $a, $h, $u) => ['TipoElemento' => 1, 'Referencia' => $ref, 'Descripcion' => $desc, 'Longitud' => $a, 'Alto' => $h, 'Cantidad' => 1, 'TotalUnidades' => $u];
        Http::fake(['*/erp/lismonta*' => Http::response(['datos' => ['modelos' => [
            ['Tipo' => 'V1', 'Color' => 'BLANCO', 'Cantidad' => 1, 'detalle' => [$det('CR05CL', 'CRISTAL 5 MM CLARO', 500, 700, 2), $det('CR05CL', 'CRISTAL 5 MM CLARO', 500, 700, 1), $det('DVH04+10+04CL', 'TERMOPANEL', 900, 900, 1)]],
        ]]], 200)]);
        $cot = \App\Models\Cotizacion::findOrFail($this->cotizacionId);
        $r = app(CncPiezaService::class)->traerVidriosDeCotizacion($cot);
        $this->assertSame(1, $r['creadas']);
        $p = CncPieza::first();
        $this->assertSame([3, 5, 500, 700, 'cotizacion'], [$p->cantidad, $p->espesor_mm, $p->ancho_mm, $p->alto_mm, $p->origen]);
        // volver a traer no duplica
        $r2 = app(CncPiezaService::class)->traerVidriosDeCotizacion($cot);
        $this->assertSame([0, 1, 1], [$r2['creadas'], $r2['existentes'], CncPieza::count()]);
    }

    public function test_el_archivo_usa_la_cabecera_de_la_maquina_los_codigos_2_y_4_y_ordena_por_espesor(): void
    {
        $a = CncPieza::create(['origen' => 'manual', 'cliente' => 'Francisco Loyola', 'ventana' => 'v7', 'ancho_mm' => 932, 'alto_mm' => 1418, 'cantidad' => 2, 'espesor_mm' => 5, 'estado' => 'pendiente']);
        $b = CncPieza::create(['origen' => 'manual', 'cliente' => 'Ñandú', 'ventana' => 'v8', 'ancho_mm' => 700, 'alto_mm' => 900, 'cantidad' => 4, 'espesor_mm' => 4, 'nota' => 'EMPAVONADO', 'estado' => 'pendiente']);
        $c = CncPieza::create(['origen' => 'manual', 'ancho_mm' => 100, 'alto_mm' => 100, 'cantidad' => 1, 'espesor_mm' => 8, 'estado' => 'pendiente']);

        $r = app(CncPiezaService::class)->filasParaArchivo([$a->id, $b->id, $c->id]);
        $this->assertSame('Piece Number', $r['filas'][0][0]);
        $this->assertSame(24, count($r['filas'][0]));
        $this->assertSame([4, 700, 900, 'Ñandú', 'v8', 2, 'EMPAVONADO', '', 0], $r['filas'][1]);
        $this->assertSame([2, 932, 1418, 'Francisco Loyola', 'v7', 4, '', '', 0], $r['filas'][2]);
        $this->assertCount(1, $r['omitidas'], 'el de 8 mm no tiene código y se avisa');
    }

    public function test_csv_con_comillas_y_latin1_y_xls_con_firma_ole(): void
    {
        $s = app(CncPiezaService::class);
        $csv = $s->csv([['Piece Number', 'Customer'], [2, 'Pérez, "Juan"']]);
        $this->assertSame("Piece Number,Customer\r\n2,\"P\xE9rez, \"\"Juan\"\"\"\r\n", $csv);
        $this->assertSame("\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1", substr($s->xls([['a', 1, 2.5]]), 0, 8));
        $this->assertSame(0, strlen(XlsWriter::build([['x']])) % 512);
    }

    public function test_exportar_marca_como_exportada_solo_si_se_pide_y_responde_422_si_no_hay_nada(): void
    {
        $this->actingAs(new \Illuminate\Auth\GenericUser(['id' => 5, 'name' => 'T']), 'api');
        $p = CncPieza::create(['origen' => 'manual', 'ancho_mm' => 100, 'alto_mm' => 200, 'cantidad' => 1, 'espesor_mm' => 4, 'estado' => 'pendiente']);
        $malo = CncPieza::create(['origen' => 'manual', 'ancho_mm' => 100, 'alto_mm' => 200, 'cantidad' => 1, 'espesor_mm' => 9, 'estado' => 'pendiente']);
        $c = app(CncPiezaController::class);

        $resp = $c->exportar(Request::create('/x', 'GET', ['ids' => [$p->id, $malo->id], 'formato' => 'csv']), app(CncPiezaService::class));
        $this->assertSame('1', $resp->headers->get('X-Cnc-Omitidas'));
        $this->assertSame('pendiente', $p->fresh()->estado, 'sin marcar no cambia de estado');

        $c->exportar(Request::create('/x', 'GET', ['ids' => [$p->id, $malo->id], 'formato' => 'xls', 'marcar' => 1]), app(CncPiezaService::class));
        $this->assertSame('exportada', $p->fresh()->estado);
        $this->assertNotNull($p->fresh()->exportada_at);
        $this->assertSame(5, (int) $p->fresh()->exportada_por);
        $this->assertSame('pendiente', $malo->fresh()->estado, 'la omitida no se marca');

        $vacio = $c->exportar(Request::create('/x', 'GET', ['ids' => [$malo->id], 'formato' => 'xls']), app(CncPiezaService::class));
        $this->assertSame(422, $vacio->getStatusCode());
    }

    public function test_crear_manual_y_cambiar_estado_con_fecha(): void
    {
        $this->actingAs(new \Illuminate\Auth\GenericUser(['id' => 5, 'name' => 'T']), 'api');
        $c = app(CncPiezaController::class);
        $resp = $c->crear(Request::create('/x', 'POST', ['ancho_mm' => 800, 'alto_mm' => 900, 'cantidad' => 2, 'espesor_mm' => 5]));
        $this->assertSame(201, $resp->getStatusCode());
        $id = CncPieza::first()->id;
        $c->cambiarEstado(Request::create('/x', 'POST', ['ids' => [$id], 'estado' => 'exportada', 'fecha' => '2026-12-10']));
        $this->assertSame('2026-12-10', CncPieza::first()->exportada_at->format('Y-m-d'));
        $c->cambiarEstado(Request::create('/x', 'POST', ['ids' => [$id], 'estado' => 'pendiente']));
        $this->assertNull(CncPieza::first()->exportada_at);
    }

    public function test_descartar_una_orden_desde_el_controlador_saca_sus_piezas(): void
    {
        $this->actingAs(new \Illuminate\Auth\GenericUser(['id' => 5, 'name' => 'T']), 'api');
        $o = $this->orden();
        $this->sync();
        app(\App\Http\Controllers\OrdenTermopanelController::class)->cambiarEstado(Request::create('/x', 'POST', ['ids' => [$o->id], 'estado' => 'descartada']));
        $this->assertSame(0, CncPieza::count());
    }

    public function test_enviar_a_corte_manda_las_filas_del_excel_y_avisa_lo_que_no_pudo(): void
    {
        $this->actingAs(new \Illuminate\Auth\GenericUser(['id' => 5, 'name' => 'T']), 'api');
        $excel = $this->orden(['cotizacion_id' => null, 'origen' => 'excel', 'cantidad' => 2]);
        $sinComp = $this->orden(['cotizacion_id' => null, 'origen' => 'excel', 'composicion' => null, 'esp_ext_mm' => null, 'esp_int_mm' => null]);
        $descartada = $this->orden(['cotizacion_id' => null, 'origen' => 'excel', 'estado' => 'descartada']);
        $c = app(\App\Http\Controllers\OrdenTermopanelController::class);
        $ids = [$excel->id, $sinComp->id, $descartada->id];

        $r = $c->enviarACorte(Request::create('/x', 'POST', ['ids' => $ids]), app(CncPiezaService::class))->getData(true);
        $this->assertSame(1, $r['resumen']['creadas']);
        $this->assertSame(1, $r['resumen']['sin_composicion']);
        $this->assertSame(1, $r['resumen']['descartadas']);
        $pieza = CncPieza::first();
        $this->assertSame(4, (int) $pieza->cantidad); // 2 termos = 4 vidrios
        $this->assertSame($excel->id, (int) $pieza->orden_termopanel_id);

        $c->enviarACorte(Request::create('/x', 'POST', ['ids' => $ids]), app(CncPiezaService::class)); // repetir no duplica
        $this->assertSame(1, CncPieza::count());
    }

    public function test_el_empavonado_va_aparte_con_su_codigo_y_sin_codigo_no_se_exporta(): void
    {
        $this->orden(['ventana' => 'V1', 'cantidad' => 2]);
        $this->orden(['ventana' => 'V6', 'cantidad' => 1, 'tipo_vidrio' => 'empavonado', 'referencia' => 'DVH04+10+04EMP', 'ancho_mm' => 402, 'alto_mm' => 402]);
        $this->sync();

        $this->assertSame('claro', CncPieza::where('ventana', 'V1')->first()->tipo_vidrio);
        $emp = CncPieza::where('ventana', 'V6')->where('tipo_vidrio', 'empavonado')->first();
        $this->assertNotNull($emp);

        $ids = CncPieza::pluck('id')->all();
        $r = app(CncPiezaService::class)->filasParaArchivo($ids);
        $this->assertCount(1, $r['omitidas']); // el vidrio empavonado sin código no se corta como claro
        $this->assertSame('empavonado', $r['omitidas'][0]->tipo_vidrio);
        $this->assertCount(3, $r['filas']);    // cabecera + V1 + el vidrio claro de V6

        app(\App\Http\Controllers\CncPiezaController::class)->guardarMaterial(
            Request::create('/x', 'PUT', ['codigo' => 7, 'tipo_vidrio' => 'empavonado']), 4);
        $r = app(CncPiezaService::class)->filasParaArchivo($ids);
        $this->assertCount(0, $r['omitidas']);
        $this->assertSame([2, 2, 7], array_map(fn ($f) => $f[5], array_slice($r['filas'], 1))); // claros con 2, el empavonado con 7
        $this->assertSame(1, DB::table('cnc_materiales')->where('espesor_mm', 4)->where('tipo_vidrio', 'claro')->count());
    }
}
