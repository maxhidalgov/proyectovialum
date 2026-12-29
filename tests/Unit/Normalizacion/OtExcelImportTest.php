<?php

namespace Tests\Unit\Normalizacion;

use App\Http\Controllers\OrdenTermopanelController;
use App\Models\CncPieza;
use App\Models\OrdenTermopanel;
use App\Services\OtExcelImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Importación del Excel «OT Termopaneles» y alta manual de termopaneles. */
class OtExcelImportTest extends NormalizacionTestCase
{
    private string $archivo;

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('cotizaciones', function ($t) { $t->id(); $t->timestamps(); });
        foreach (['Blanco', 'Negro', 'Sin Color'] as $i => $n) {
            DB::table('colores')->insert(['id' => $i + 1, 'nombre' => $n]);
        }
        (include base_path('database/migrations/2026_12_22_100000_create_ordenes_termopanel_table.php'))->up();
        (include base_path('database/migrations/2026_12_23_100000_create_cnc_piezas_tables.php'))->up();
        (include base_path('database/migrations/2026_12_29_110000_add_tipo_vidrio_to_cnc_tables.php'))->up();
        (include base_path('database/migrations/2026_12_28_100000_add_anio_historico_to_ordenes_termopanel.php'))->up();
        $this->archivo = tempnam(sys_get_temp_dir(), 'ot') . '.csv';
    }

    protected function tearDown(): void
    {
        @unlink($this->archivo);
        parent::tearDown();
    }

    private const CAB = ",Nombre,Ventana,Ancho C.,Alto C.,Cantidad de Termos,Inicial,ID,Ancho P.,Alto P.,Detalle,Separador,L,Entregado a fabricación,ML,M2,AÑO,FECHA ENTREGADO A FABRICACION";

    private function csv(array $filas): string
    {
        file_put_contents($this->archivo, self::CAB . "\n" . implode("\n", $filas) . "\n");

        return $this->archivo;
    }

    private function importar(array $filas, bool $simular = false, bool $quitar = false): array
    {
        return app(OtExcelImportService::class)->importar($this->csv($filas), $simular, $quitar);
    }

    // Fila antigua (nombre en la col. 0) y fila nueva (nombre en la col. 1)
    private const ANTIGUA = 'Ramon Fuentes,4mm,V001.A,712,1190,2,,1,687,1165,,,,TRUE,7.6,1.69,2023,';
    private const NUEVA_CON_FECHA = ',Cuel EP,V2,502,867,2,,,477,842,4+12+4,mate,,TRUE,5.4,0.87,2025,6/23/2025';
    private const NUEVA_SIN_FECHA = ',Karin Tapia,v1,642,1120,1,,,617,1095,EMPAVONADO,Titanio,,TRUE,3.5,0.7,2024,';
    private const PENDIENTE = ',Pesa Piquen,V1,860,894,2,,,835,869,,bronce,,FALSE,7.0,1.5,2026,';

    public function test_importa_filas_antiguas_y_nuevas_con_estado_fecha_y_anio(): void
    {
        $r = $this->importar([self::ANTIGUA, self::NUEVA_CON_FECHA, self::NUEVA_SIN_FECHA, self::PENDIENTE]);
        $this->assertSame([4, 4, 0], [$r['filas_archivo'], $r['nuevas'], $r['existentes']]);

        $a = OrdenTermopanel::where('cliente', 'Ramon Fuentes')->first();
        $this->assertSame(['4mm', 'V001.A', 712, 1190, 687, 1165, 2, 'excel', 'entregada'], [$a->descripcion, $a->ventana, $a->ancho_mm, $a->alto_mm, $a->sep_ancho_mm, $a->sep_alto_mm, $a->cantidad, $a->origen, $a->estado]);
        $this->assertSame(2023, $a->anio_historico);
        $this->assertNull($a->entregada_at);

        $c = OrdenTermopanel::where('cliente', 'Cuel EP')->first();
        $this->assertSame('2025-06-23', $c->entregada_at->format('Y-m-d'));
        $this->assertNull($c->anio_historico);
        $this->assertSame(['4+12+4', 'MATE'], [$c->composicion, $c->separador]);

        $k = OrdenTermopanel::where('cliente', 'Karin Tapia')->first();
        $this->assertSame(['empavonado', 'TITANIO', 2024], [$k->tipo_vidrio, $k->separador, $k->anio_historico]);

        $p = OrdenTermopanel::where('cliente', 'Pesa Piquen')->first();
        $this->assertSame(['pendiente', null], [$p->estado, $p->entregada_at]);
        $this->assertNull($p->anio_historico);
    }

    public function test_repetir_la_importacion_no_duplica_y_solo_agrega_lo_nuevo(): void
    {
        $this->importar([self::ANTIGUA, self::NUEVA_CON_FECHA]);
        $r = $this->importar([self::ANTIGUA, self::NUEVA_CON_FECHA, self::NUEVA_SIN_FECHA]);
        $this->assertSame([1, 2], [$r['nuevas'], $r['existentes']]);
        $this->assertSame(3, OrdenTermopanel::count());
    }

    public function test_filas_identicas_dentro_del_archivo_se_cuentan_una_por_una(): void
    {
        $r = $this->importar([self::NUEVA_CON_FECHA, self::NUEVA_CON_FECHA]);
        $this->assertSame(2, $r['nuevas']);
        $r2 = $this->importar([self::NUEVA_CON_FECHA, self::NUEVA_CON_FECHA]);
        $this->assertSame([0, 2], [$r2['nuevas'], $r2['existentes']]);
        $this->assertSame(2, OrdenTermopanel::count());
    }

    public function test_una_pendiente_que_en_el_excel_se_entrego_pasa_a_entregada_pero_una_entregada_aqui_no_se_toca(): void
    {
        $this->importar([self::PENDIENTE, self::NUEVA_CON_FECHA]);
        $entregadaEnExcel = ',Pesa Piquen,V1,860,894,2,,,835,869,,bronce,,TRUE,7.0,1.5,2026,12/20/2026';
        $r = $this->importar([$entregadaEnExcel, self::NUEVA_CON_FECHA]);
        $this->assertSame(1, $r['pasaron_a_entregada'], 'la que aquí seguía pendiente y en el Excel se entregó');
        $this->assertSame('entregada', OrdenTermopanel::where('cliente', 'Pesa Piquen')->first()->estado);
        $this->assertSame('2026-12-20', OrdenTermopanel::where('cliente', 'Pesa Piquen')->first()->entregada_at->format('Y-m-d'));

        OrdenTermopanel::where('cliente', 'Pesa Piquen')->update(['estado' => 'entregada', 'entregada_at' => '2026-12-27 10:00:00']);
        $this->importar([',Pesa Piquen,V1,860,894,2,,,835,869,,bronce,,FALSE,7.0,1.5,2026,', self::NUEVA_CON_FECHA]);
        $this->assertSame('2026-12-27', OrdenTermopanel::where('cliente', 'Pesa Piquen')->first()->entregada_at->format('Y-m-d'), 'lo ya entregado aquí no se revierte');
    }

    public function test_simular_no_guarda_nada_y_omite_filas_sin_medidas_o_cantidad(): void
    {
        $r = $this->importar([self::ANTIGUA, ',,,,,,,,,,,,,,0,0,2025,', ',Sin cant,V1,500,500,,,,,,,,,TRUE,0,0,2025,'], true);
        $this->assertSame([1, 2, true], [$r['nuevas'], $r['omitidas'], $r['simulacion']]);
        $this->assertSame(['sin medidas' => 1, 'sin cantidad' => 1], $r['motivos_omitidas']);
        $this->assertSame(0, OrdenTermopanel::count());
    }

    public function test_separador_negativo_o_medida_absurda_no_rompe_la_importacion(): void
    {
        $r = $this->importar([',Neg,V1,500,600,1,,,-25,-25,,mate,,TRUE,0,0,2024,', ',Chica,V1,1,1045,1,,,,,,,,TRUE,0,0,2024,']);
        $this->assertSame([1, 1], [$r['nuevas'], $r['omitidas']]);
        $this->assertSame([475, 575], [OrdenTermopanel::first()->sep_ancho_mm, OrdenTermopanel::first()->sep_alto_mm]);
    }

    public function test_resumen_por_anio_y_totales_del_archivo(): void
    {
        $r = $this->importar([self::ANTIGUA, self::NUEVA_CON_FECHA, self::NUEVA_SIN_FECHA], true);
        $this->assertSame(5, $r['archivo']['termos']);
        $this->assertSame(2, $r['archivo']['por_anio'][2023]['termos']);
        $this->assertSame(2, $r['archivo']['por_anio'][2025]['termos']);
        $this->assertEqualsWithDelta(0.712 * 1.19 * 2, $r['archivo']['por_anio'][2023]['m2'], 0.01);
    }

    public function test_quitar_ausentes_solo_borra_pendientes_importadas_que_ya_no_estan(): void
    {
        $this->importar([self::PENDIENTE, self::NUEVA_CON_FECHA]);
        $sin = $this->importar([self::NUEVA_CON_FECHA], true);
        $this->assertSame(1, $sin['ausentes_pendientes']);
        $this->assertSame(2, OrdenTermopanel::count());
        $r = $this->importar([self::NUEVA_CON_FECHA], false, true);
        $this->assertSame(1, $r['ausentes_quitados']);
        $this->assertSame(['Cuel EP'], OrdenTermopanel::pluck('cliente')->all());
    }

    public function test_detalle_vacio_es_4_10_4_salvo_que_la_obra_indique_otro_espesor(): void
    {
        $this->importar([
            ',Cliente A,V1,500,600,1,,,475,575,,mate,,TRUE,0,0,2024,',                 // nueva: detalle vacío
            'Cliente B,4mm,V1,500,601,1,,,475,576,,mate,,TRUE,0,0,2023,',              // antigua con 4mm
            'Cliente C,5mm,V1,500,602,1,,,475,577,,mate,,TRUE,0,0,2023,',              // antigua con 5mm: no se asume
            ',Cliente D,V1,500,603,1,,,475,578,EMPAVONADO,mate,,TRUE,0,0,2024,',       // con detalle sin composición: no se asume
            ',Cliente E,V1,500,604,1,,,475,579,5+10+5,mate,,TRUE,0,0,2024,',
        ]);
        $c = OrdenTermopanel::pluck('composicion', 'cliente')->all();
        $this->assertSame(['Cliente A' => '4+10+4', 'Cliente B' => '4+10+4', 'Cliente C' => null, 'Cliente D' => null, 'Cliente E' => '5+10+5'], $c);
        $this->assertSame([4, 10, 4], [OrdenTermopanel::where('cliente', 'Cliente A')->value('esp_ext_mm'), OrdenTermopanel::where('cliente', 'Cliente A')->value('camara_mm'), OrdenTermopanel::where('cliente', 'Cliente A')->value('esp_int_mm')]);
    }

    public function test_al_reimportar_completa_la_composicion_vacia_sin_pisar_las_que_ya_tienen(): void
    {
        $this->importar([self::NUEVA_CON_FECHA, self::PENDIENTE]);
        // simula lo importado antes de la regla: composición vacía en la pendiente, y una editada a mano en la otra
        OrdenTermopanel::where('cliente', 'Pesa Piquen')->update(['composicion' => null, 'esp_ext_mm' => null, 'camara_mm' => null, 'esp_int_mm' => null]);
        OrdenTermopanel::where('cliente', 'Cuel EP')->update(['composicion' => '6+12+6']);

        $sim = $this->importar([self::NUEVA_CON_FECHA, self::PENDIENTE], true);
        $this->assertSame(1, $sim['composicion_completada']);
        $this->assertNull(OrdenTermopanel::where('cliente', 'Pesa Piquen')->value('composicion'), 'simular no guarda');

        $r = $this->importar([self::NUEVA_CON_FECHA, self::PENDIENTE]);
        $this->assertSame([0, 1], [$r['nuevas'], $r['composicion_completada']]);
        $this->assertSame('4+10+4', OrdenTermopanel::where('cliente', 'Pesa Piquen')->value('composicion'));
        $this->assertSame('6+12+6', OrdenTermopanel::where('cliente', 'Cuel EP')->value('composicion'), 'lo ya definido no se pisa');
    }

    public function test_acepta_archivo_en_windows_1252(): void
    {
        $fila = mb_convert_encoding(',Nuñez Peña,V1,500,600,1,,,475,575,,mate,,TRUE,0,0,2024,', 'Windows-1252', 'UTF-8');
        file_put_contents($this->archivo, self::CAB . "\n" . $fila . "\n");
        app(OtExcelImportService::class)->importar($this->archivo, false);
        $this->assertSame('Nuñez Peña', OrdenTermopanel::first()->cliente);
    }

    public function test_el_resumen_mensual_agrega_las_entregadas_sin_mes_por_anio(): void
    {
        $this->importar([self::ANTIGUA, self::NUEVA_SIN_FECHA, self::NUEVA_CON_FECHA]);
        $j = app(OrdenTermopanelController::class)->resumenMensual(Request::create('/x', 'GET', ['meses' => 12]))->getData(true);
        $anios = collect($j['sin_mes'])->keyBy('anio');
        $this->assertSame([2, 1], [$anios[2023]['termos'], $anios[2024]['termos']]);
        $this->assertCount(2, $anios, 'la de 2025 tiene fecha y no aparece aquí');
    }

    public function test_agregar_a_mano_crea_la_fila_con_separador_menos_25_y_sus_vidrios_para_la_cnc(): void
    {
        $r = app(OrdenTermopanelController::class)->crear(Request::create('/x', 'POST', [
            'cliente' => 'Cliente Mano', 'ventana' => 'V1', 'ancho_mm' => 932, 'alto_mm' => 1418, 'cantidad' => 2,
            'composicion' => '4+10+5', 'tipo_vidrio' => 'empavonado', 'separador' => 'MATE',
        ]));
        $this->assertSame(201, $r->getStatusCode());
        $o = OrdenTermopanel::first();
        $this->assertSame(['manual', null, 907, 1393, 'pendiente', true], [$o->origen, $o->cotizacion_id, $o->sep_ancho_mm, $o->sep_alto_mm, $o->estado, $o->es_propio]);
        $piezas = CncPieza::orderBy('espesor_mm')->get();
        $this->assertSame([[4, 2], [5, 2]], [[$piezas[0]->espesor_mm, $piezas[0]->cantidad], [$piezas[1]->espesor_mm, $piezas[1]->cantidad]]);

        // descartarla saca sus vidrios de la CNC
        app(OrdenTermopanelController::class)->cambiarEstado(Request::create('/x', 'POST', ['ids' => [$o->id], 'estado' => 'descartada']));
        $this->assertSame(0, CncPieza::count());
    }

    public function test_la_lista_de_composiciones_sale_de_los_productos_tipo_2(): void
    {
        foreach ([['Termopanel 4+10+4', 2], ['Termopanel Empavonado 4+10+4', 2], ['Termopanel 5+10+4', 2], ['Perfil X', 1]] as [$n, $tp]) {
            DB::table('productos')->insert(['nombre' => $n, 'tipo_producto_id' => $tp]);
        }
        $d = app(OrdenTermopanelController::class)->productos()->getData(true)['data'];
        $this->assertCount(3, $d);
        $porNombre = collect($d)->keyBy('nombre');
        $this->assertSame(['4+10+4', 'empavonado'], [$porNombre['Termopanel Empavonado 4+10+4']['composicion'], $porNombre['Termopanel Empavonado 4+10+4']['tipo_vidrio']]);
        $this->assertSame(['5+10+4', 'claro'], [$porNombre['Termopanel 5+10+4']['composicion'], $porNombre['Termopanel 5+10+4']['tipo_vidrio']]);
    }

    public function test_agregar_a_mano_valida_los_datos(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(OrdenTermopanelController::class)->crear(Request::create('/x', 'POST', ['cliente' => 'X', 'ancho_mm' => 0, 'alto_mm' => 100, 'cantidad' => 1]));
    }
}
