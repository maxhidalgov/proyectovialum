<?php

namespace Tests\Unit\Normalizacion;

use App\Http\Controllers\OrdenTermopanelController;
use App\Models\Cotizacion;
use App\Models\OrdenTermopanel;
use App\Services\OrdenTermopanelService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/**
 * Órdenes de trabajo de termopanel (etapa 1). Todo en SQLite en memoria y con Winperfil simulado:
 * nunca se llama a Winperfil, a Bsale ni a producción.
 */
class OrdenTermopanelTest extends NormalizacionTestCase
{
    private int $enProduccionId;
    private int $cotizacionId;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('estados_cotizacion', function ($t) { $t->id(); $t->string('nombre'); $t->timestamps(); });
        Schema::create('clientes', function ($t) { $t->id(); $t->string('razon_social')->nullable(); $t->string('first_name')->nullable(); $t->string('last_name')->nullable(); $t->timestamps(); });
        Schema::create('cotizaciones', function ($t) {
            $t->id();
            $t->unsignedBigInteger('cliente_id')->nullable();
            $t->unsignedBigInteger('estado_cotizacion_id')->nullable();
            $t->string('estado_produccion')->nullable();
            $t->string('public_token')->nullable();
            $t->string('winperfil_numero')->nullable();
            $t->string('winperfil_serie')->nullable();
            $t->string('winperfil_presupuesto')->nullable();
            $t->unsignedInteger('winperfil_oferta')->nullable();
            $t->string('estado_tecnico')->nullable();
            $t->decimal('total', 12, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('cotizacion_detalles', function ($t) { $t->id(); $t->unsignedBigInteger('cotizacion_id'); $t->string('tipo_item')->nullable(); $t->string('descripcion')->nullable(); $t->timestamps(); });
        Schema::create('cotizacion_estado_historial', function ($t) {
            $t->id(); $t->unsignedBigInteger('cotizacion_id'); $t->string('tipo', 20); $t->string('estado', 60)->nullable();
            $t->string('estado_anterior', 60)->nullable(); $t->timestamp('fecha')->nullable(); $t->timestamps();
        });

        foreach ([['Blanco'], ['Negro'], ['Sin Color'], ['Roble'], ['Nogal'], ['Grafito'], ['Mate'], ['Titanio']] as $i => [$nombre]) {
            DB::table('colores')->insert(['id' => $i + 1, 'nombre' => $nombre]);
        }
        (include base_path('database/migrations/2026_12_22_100000_create_ordenes_termopanel_table.php'))->up();

        $aprobada = DB::table('estados_cotizacion')->insertGetId(['nombre' => 'Aprobada']);
        $this->enProduccionId = DB::table('estados_cotizacion')->insertGetId(['nombre' => 'En Producción']);
        $cliente = DB::table('clientes')->insertGetId(['razon_social' => 'Cliente de Prueba SpA']);
        $this->cotizacionId = DB::table('cotizaciones')->insertGetId([
            'cliente_id' => $cliente, 'estado_cotizacion_id' => $aprobada, 'winperfil_numero' => '900',
            'winperfil_serie' => 'A', 'winperfil_presupuesto' => '800', 'winperfil_oferta' => 1,
        ]);
    }

    /** Un «modelo» de lismonta (una ventana) con sus líneas de vidrio. */
    private function modelo(string $tipo, string $color, array $vidrios, int $cantidad = 1): array
    {
        $detalle = [['TipoElemento' => 0, 'Referencia' => 'PERFIL', 'Descripcion' => 'Perfil', 'Longitud' => 1000, 'Alto' => 0, 'TotalUnidades' => 4]];
        foreach ($vidrios as [$ref, $desc, $ancho, $alto, $unid]) {
            $detalle[] = ['TipoElemento' => 1, 'Referencia' => $ref, 'Descripcion' => $desc, 'Longitud' => $ancho, 'Alto' => $alto, 'Cantidad' => 1, 'TotalUnidades' => $unid];
        }

        return ['Tipo' => $tipo, 'Color' => $color, 'Cantidad' => $cantidad, 'detalle' => $detalle];
    }

    private function winperfilResponde(array $modelos): void
    {
        Http::fake(['*/erp/lismonta*' => Http::response(['datos' => ['cabecera' => [], 'modelos' => $modelos]], 200)]);
    }

    private function cotizacion(): Cotizacion
    {
        return Cotizacion::with('cliente')->findOrFail($this->cotizacionId);
    }

    // ── Interpretación de textos ─────────────────────────────────────────

    public function test_interpreta_composicion_tipo_y_si_es_nuestro(): void
    {
        $casos = [
            // referencia, descripción, composición, tipo, propio
            ['DVH04+10+04CL', 'TERMOPANEL 4+10+4 CLARO', '4+10+4', 'claro', true],
            ['DVH04+10+04EMP', 'TERMOPANEL 4+10+4 EMPAVONADO', '4+10+4', 'empavonado', true],
            ['DVH04+10+06LAM', 'TERMOPANEL 4+10+6 LAMINADO CLARO', '4+10+6', 'laminado', true],
            ['DVH05+10+04CL', 'TERMOPANEL 5+10+4 CLARO', '5+10+4', 'claro', true],
            ['DVH04+12+04CL', 'TERMOPANEL 4+12+4 CLARO', '4+12+4', 'claro', true],
            ['TP06LAM+10+06LAM', 'TERMOPANEL LAMINADO 6+10+6 LAMINADO', '6+10+6', 'laminado', false],
            ['TP05+12+04 LOWE ARG', 'TERMOPANEL 5+12+4  LOW-E - ARGON', '5+12+4', 'low-e', false],
            ['TP04+10+04SEMILLA', 'TERMOPANEL 4+10+4 SEMILLA', '4+10+4', 'semilla', false],
            ['DVH04+10+04SC', 'Termopanel 4Claro+10+4solarcool', '4+10+4', 'control solar', true],
        ];
        foreach ($casos as [$ref, $desc, $comp, $tipo, $propio]) {
            $r = OrdenTermopanelService::interpretarVidrio($ref, $desc);
            $this->assertSame($comp, $r['composicion'], $ref);
            $this->assertSame($tipo, $r['tipo_vidrio'], $ref);
            $this->assertSame($propio, $r['es_propio'], $ref);
        }
        $this->assertSame(4, OrdenTermopanelService::interpretarVidrio('DVH04+10+06LAM', '')['esp_ext_mm']);
        $this->assertSame(10, OrdenTermopanelService::interpretarVidrio('DVH04+10+06LAM', '')['camara_mm']);
        $this->assertSame(6, OrdenTermopanelService::interpretarVidrio('DVH04+10+06LAM', '')['esp_int_mm']);
    }

    public function test_solo_los_termopaneles_cuentan_no_los_cristales_simples(): void
    {
        $this->assertTrue(OrdenTermopanelService::esTermopanel('DVH04+10+04CL', 'TERMOPANEL 4+10+4 CLARO'));
        $this->assertTrue(OrdenTermopanelService::esTermopanel('TP05+10+05CL', 'TERMOPANEL 5+10+5 CLARO'));
        $this->assertFalse(OrdenTermopanelService::esTermopanel('CR05CL', 'CRISTAL 5 MM CLARO'));
        $this->assertFalse(OrdenTermopanelService::esTermopanel('LAM06CL', 'LAMINADO DE SEGURIDAD 3+3 CLARO'));
    }

    public function test_el_separador_mide_el_vidrio_menos_25_mm(): void
    {
        // Filas reales del Excel del dueño
        $this->assertSame([1024, 2166], OrdenTermopanelService::medidaSeparador(1049, 2191));
        $this->assertSame([80, 1325], OrdenTermopanelService::medidaSeparador(105, 1350));
        $this->assertSame([1891, 1832], OrdenTermopanelService::medidaSeparador(1916, 1857));
        $this->assertSame([0, 0], OrdenTermopanelService::medidaSeparador(10, 20)); // nunca negativo
    }

    public function test_color_de_winperfil_calza_con_nuestra_tabla_de_colores_y_separadores(): void
    {
        $s = app(OrdenTermopanelService::class);
        $casos = [
            'BLANCO (3) - 9010'                => [1, 'MATE'],
            'BLANCO (3) - BLANCO'              => [1, 'MATE'],
            'NEGRO (12) - New Black'           => [2, 'BRONCE OSCURO'],
            'NEGRO (12) - NEGRO'               => [2, 'BRONCE OSCURO'],
            'ROBLE DORADO (3110) - GOLDEN OAK' => [4, 'BRONCE CLARO'],
            'NOGAL (3154) - NOGAL'             => [5, 'BRONCE CLARO'],
            'GRAFITO GRIS - GRIS GRAFITO'      => [6, 'BRONCE OSCURO'],
            'TITANIO (1) - TITANIO'            => [8, 'BRONCE CLARO'],
            'NEGRO MATE'                       => [2, 'BRONCE OSCURO'], // gana el primero que aparece
            'MATE'                             => [7, 'MATE'],
        ];
        foreach ($casos as $texto => $esperado) {
            $this->assertSame($esperado, $s->colorYSeparador($texto), $texto);
        }
        $this->assertSame([null, null], $s->colorYSeparador('VERDE LIMON'));
        $this->assertSame([null, null], $s->colorYSeparador(''));
        $this->assertSame([null, null], $s->colorYSeparador(null));
    }

    public function test_la_migracion_es_idempotente_y_no_pisa_un_separador_editado(): void
    {
        DB::table('colores')->where('nombre', 'Blanco')->update(['separador' => 'OTRO']);
        (include base_path('database/migrations/2026_12_22_100000_create_ordenes_termopanel_table.php'))->up();
        $this->assertSame('OTRO', DB::table('colores')->where('nombre', 'Blanco')->value('separador'));
        $this->assertSame('BRONCE OSCURO', DB::table('colores')->where('nombre', 'Negro')->value('separador'));
        $this->assertNull(DB::table('colores')->where('nombre', 'Sin Color')->value('separador'));
    }

    // ── Lectura de Winperfil ─────────────────────────────────────────────

    public function test_junta_las_lineas_iguales_ignora_perfiles_y_cristales_y_respeta_la_cantidad_del_modelo(): void
    {
        $modelos = [
            // Corredera con 2 hojas iguales → 1 línea de cantidad 2
            $this->modelo('V3', 'NEGRO (12) - New Black', [
                ['DVH04+10+04CL', 'TERMOPANEL 4+10+4 CLARO', 1067, 2177, 1],
                ['DVH04+10+04CL', 'TERMOPANEL 4+10+4 CLARO', 1067, 2177, 1],
            ]),
            // El modelo se repite 4 veces: Winperfil ya entrega TotalUnidades = 4
            $this->modelo('V1', 'BLANCO (3) - 9010', [['DVH05+10+05CL', 'TERMOPANEL 5+10+5 CLARO', 1896, 2196, 4]], 4),
            // Dos medidas distintas en la misma ventana → dos líneas
            $this->modelo('V4', 'BLANCO (3) - 9010', [
                ['DVH04+10+04CL', 'TERMOPANEL 4+10+4 CLARO', 587, 1822, 1],
                ['DVH04+10+04CL', 'TERMOPANEL 4+10+4 CLARO', 639, 1920, 1],
                ['CR05CL', 'CRISTAL 5 MM CLARO', 500, 500, 1],           // no es termopanel
            ]),
        ];
        $lineas = app(OrdenTermopanelService::class)->extraerLineas($modelos);

        $this->assertCount(4, $lineas);
        $this->assertSame(['V3', 1067, 2177, 2], [$lineas[0]['ventana'], $lineas[0]['ancho_mm'], $lineas[0]['alto_mm'], $lineas[0]['cantidad']]);
        $this->assertSame(4, $lineas[1]['cantidad']);
        $this->assertSame('V4|DVH04+10+04CL|1', $lineas[2]['clave']);
        $this->assertSame('V4|DVH04+10+04CL|2', $lineas[3]['clave']);
    }

    public function test_venta_parcial_solo_toma_las_ventanas_vendidas(): void
    {
        $modelos = [
            $this->modelo('V1', 'BLANCO', [['DVH04+10+04CL', 'TERMOPANEL 4+10+4 CLARO', 500, 600, 1]]),
            $this->modelo('V2', 'BLANCO', [['DVH04+10+04CL', 'TERMOPANEL 4+10+4 CLARO', 700, 800, 1]]),
        ];
        $lineas = app(OrdenTermopanelService::class)->extraerLineas($modelos, ['v2']);
        $this->assertCount(1, $lineas);
        $this->assertSame('V2', $lineas[0]['ventana']);
    }

    // ── Sincronización ───────────────────────────────────────────────────

    public function test_sincroniza_crea_las_filas_con_separador_color_y_marca_lo_comprado(): void
    {
        $this->winperfilResponde([
            $this->modelo('V11', 'NEGRO (12) - New Black', [['DVH04+10+04CL', 'TERMOPANEL 4+10+4 CLARO', 1049, 2191, 1]]),
            $this->modelo('V12', 'ROBLE DORADO (3110) - GOLDEN OAK', [['TP05+10+05CL', 'TERMOPANEL 5+10+5 CLARO', 600, 700, 2]]),
        ]);

        $r = app(OrdenTermopanelService::class)->sincronizarDesdeWinperfil($this->cotizacion());

        $this->assertSame(['creadas' => 2, 'actualizadas' => 0, 'eliminadas' => 0, 'avisos' => 0, 'total' => 2], $r);
        $v11 = OrdenTermopanel::where('ventana', 'V11')->first();
        $this->assertSame('Cliente de Prueba SpA', $v11->cliente);
        $this->assertSame([1049, 2191, 1024, 2166, 1], [$v11->ancho_mm, $v11->alto_mm, $v11->sep_ancho_mm, $v11->sep_alto_mm, $v11->cantidad]);
        $this->assertSame('BRONCE OSCURO', $v11->separador);
        $this->assertTrue($v11->es_propio);
        $this->assertSame('pendiente', $v11->estado);

        $v12 = OrdenTermopanel::where('ventana', 'V12')->first();
        $this->assertFalse($v12->es_propio, 'TP = comprado');
        $this->assertSame('BRONCE CLARO', $v12->separador);
    }

    public function test_sincronizar_dos_veces_no_duplica_ni_pisa_las_observaciones(): void
    {
        $this->winperfilResponde([$this->modelo('V1', 'BLANCO', [['DVH04+10+04CL', 'TERMOPANEL 4+10+4 CLARO', 500, 600, 1]])]);
        $s = app(OrdenTermopanelService::class);
        $s->sincronizarDesdeWinperfil($this->cotizacion());
        OrdenTermopanel::first()->update(['observaciones' => 'Empavonar la cara interior']);

        $r = $s->sincronizarDesdeWinperfil($this->cotizacion());

        $this->assertSame(1, OrdenTermopanel::count());
        $this->assertSame(0, $r['creadas'] + $r['actualizadas'] + $r['eliminadas'] + $r['avisos']);
        $this->assertSame('Empavonar la cara interior', OrdenTermopanel::first()->observaciones);
    }

    public function test_una_fila_pendiente_se_actualiza_y_una_ya_entregada_solo_recibe_aviso(): void
    {
        $s = app(OrdenTermopanelService::class);
        $this->winperfilResponde([
            $this->modelo('V1', 'BLANCO', [['DVH04+10+04CL', 'TERMOPANEL 4+10+4 CLARO', 500, 600, 1]]),
            $this->modelo('V2', 'BLANCO', [['DVH04+10+04CL', 'TERMOPANEL 4+10+4 CLARO', 700, 800, 1]]),
        ]);
        $s->sincronizarDesdeWinperfil($this->cotizacion());
        OrdenTermopanel::where('ventana', 'V2')->update(['estado' => 'entregada', 'entregada_at' => now()]);

        // El cliente cambia las medidas de las dos ventanas
        $this->winperfilResponde([
            $this->modelo('V1', 'BLANCO', [['DVH04+10+04CL', 'TERMOPANEL 4+10+4 CLARO', 510, 620, 1]]),
            $this->modelo('V2', 'BLANCO', [['DVH04+10+04CL', 'TERMOPANEL 4+10+4 CLARO', 750, 850, 3]]),
        ]);
        $r = $s->sincronizarDesdeWinperfil($this->cotizacion());

        $this->assertSame(1, $r['actualizadas']);
        $this->assertSame(1, $r['avisos']);
        $v1 = OrdenTermopanel::where('ventana', 'V1')->first();
        $this->assertSame([510, 620, 485, 595], [$v1->ancho_mm, $v1->alto_mm, $v1->sep_ancho_mm, $v1->sep_alto_mm]);

        $v2 = OrdenTermopanel::where('ventana', 'V2')->first();
        $this->assertSame([700, 800, 1, 'entregada'], [$v2->ancho_mm, $v2->alto_mm, $v2->cantidad, $v2->estado], 'la entregada no se toca');
        $this->assertStringContainsString('medida 750×850 (entregada 700×800)', $v2->aviso);
        $this->assertStringContainsString('cantidad 3 (entregada 1)', $v2->aviso);

        // Sin nuevos cambios, el aviso no se repite
        $this->assertSame(0, $s->sincronizarDesdeWinperfil($this->cotizacion())['avisos']);
    }

    public function test_lo_que_sale_de_la_cotizacion_se_borra_si_esta_pendiente_y_avisa_si_ya_se_entrego(): void
    {
        $s = app(OrdenTermopanelService::class);
        $this->winperfilResponde([
            $this->modelo('V1', 'BLANCO', [['DVH04+10+04CL', 'TERMOPANEL 4+10+4 CLARO', 500, 600, 1]]),
            $this->modelo('V2', 'BLANCO', [['DVH04+10+04CL', 'TERMOPANEL 4+10+4 CLARO', 700, 800, 1]]),
            $this->modelo('V3', 'BLANCO', [['DVH04+10+04CL', 'TERMOPANEL 4+10+4 CLARO', 300, 400, 1]]),
            $this->modelo('V4', 'BLANCO', [['DVH04+10+04CL', 'TERMOPANEL 4+10+4 CLARO', 900, 950, 1]]),
        ]);
        $s->sincronizarDesdeWinperfil($this->cotizacion());
        OrdenTermopanel::where('ventana', 'V2')->update(['estado' => 'entregada']);
        OrdenTermopanel::where('ventana', 'V3')->update(['estado' => 'descartada']);

        $this->winperfilResponde([$this->modelo('V1', 'BLANCO', [['DVH04+10+04CL', 'TERMOPANEL 4+10+4 CLARO', 500, 600, 1]])]);
        $r = $s->sincronizarDesdeWinperfil($this->cotizacion());

        $this->assertSame(1, $r['eliminadas'], 'V4 estaba pendiente: se borra');
        $this->assertSame(0, OrdenTermopanel::where('ventana', 'V4')->count());
        $this->assertSame(1, $r['avisos']);
        $this->assertSame(1, OrdenTermopanel::where('ventana', 'V2')->count());
        $this->assertStringContainsString('ya no está en la cotización', OrdenTermopanel::where('ventana', 'V2')->first()->aviso);
        $this->assertSame('descartada', OrdenTermopanel::where('ventana', 'V3')->first()->estado, 'la descartada se respeta');
    }

    public function test_una_fila_descartada_a_mano_no_vuelve_a_aparecer(): void
    {
        $s = app(OrdenTermopanelService::class);
        $this->winperfilResponde([$this->modelo('V1', 'BLANCO', [['TP04+10+04CL', 'TERMOPANEL 4+10+4 CLARO', 500, 600, 1]])]);
        $s->sincronizarDesdeWinperfil($this->cotizacion());
        OrdenTermopanel::first()->update(['estado' => 'descartada']);

        $s->sincronizarDesdeWinperfil($this->cotizacion());

        $this->assertSame(1, OrdenTermopanel::count());
        $this->assertSame('descartada', OrdenTermopanel::first()->estado);
    }

    public function test_si_winperfil_no_responde_se_avisa_con_un_mensaje_claro(): void
    {
        Http::fake(['*/erp/lismonta*' => Http::response('', 500)]);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Winperfil respondió 500');
        app(OrdenTermopanelService::class)->sincronizarDesdeWinperfil($this->cotizacion());
    }

    public function test_una_cotizacion_que_no_es_de_winperfil_se_rechaza(): void
    {
        DB::table('cotizaciones')->where('id', $this->cotizacionId)->update(['winperfil_numero' => null]);
        $this->expectException(\RuntimeException::class);
        app(OrdenTermopanelService::class)->sincronizarDesdeWinperfil($this->cotizacion());
    }

    // ── Al pasar a «En Producción» ───────────────────────────────────────

    public function test_al_pasar_a_en_produccion_los_termopaneles_entran_solos(): void
    {
        $this->winperfilResponde([$this->modelo('V1', 'BLANCO', [['DVH04+10+04CL', 'TERMOPANEL 4+10+4 CLARO', 500, 600, 2]])]);

        $c = $this->cotizacion();
        $this->assertSame(0, OrdenTermopanel::count(), 'aprobar no los crea todavía');
        $c->update(['estado_cotizacion_id' => $this->enProduccionId]);

        $this->assertSame(1, OrdenTermopanel::count());
        $this->assertSame(2, OrdenTermopanel::first()->cantidad);
    }

    public function test_si_winperfil_esta_apagado_el_cambio_de_estado_igual_se_guarda(): void
    {
        Http::fake(['*/erp/lismonta*' => Http::response('', 503)]);

        $this->cotizacion()->update(['estado_cotizacion_id' => $this->enProduccionId]);

        $this->assertSame($this->enProduccionId, (int) DB::table('cotizaciones')->where('id', $this->cotizacionId)->value('estado_cotizacion_id'));
        $this->assertSame(0, OrdenTermopanel::count());
    }

    public function test_otros_cambios_de_estado_no_llaman_a_winperfil(): void
    {
        Http::fake();
        $otro = DB::table('estados_cotizacion')->insertGetId(['nombre' => 'Entregada']);
        $this->cotizacion()->update(['estado_cotizacion_id' => $otro]);
        Http::assertNothingSent();
    }

    // ── Listado ──────────────────────────────────────────────────────────

    public function test_el_listado_calcula_m2_y_ml_como_el_excel_y_avisa_que_revisar(): void
    {
        $this->winperfilResponde([
            $this->modelo('V11', 'NEGRO (12) - New Black', [['DVH04+10+04CL', 'TERMOPANEL 4+10+4 CLARO', 1049, 2191, 1]]),
            $this->modelo('BW', 'BLANCO', [['DVH04+10+04CL', 'TERMOPANEL 4+10+4 CLARO', 105, 1350, 2]]),
            $this->modelo('V9', 'VERDE LIMON', [['TP05+10+05CL', 'TERMOPANEL 5+10+5 CLARO', 600, 700, 1]]),
        ]);
        app(OrdenTermopanelService::class)->sincronizarDesdeWinperfil($this->cotizacion());

        $json = app(OrdenTermopanelController::class)->index(new Request())->getData(true);
        $filas = collect($json['data'])->keyBy('ventana');

        // Excel del dueño: V11 → ML 6.48, M2 2.298359 · BW → ML 5.82, M2 0.2835
        $this->assertEqualsWithDelta(6.48, $filas['V11']['ml'], 0.0001);
        $this->assertEqualsWithDelta(2.298359, $filas['V11']['m2'], 0.000001);
        $this->assertEqualsWithDelta(5.82, $filas['BW']['ml'], 0.0001);
        $this->assertEqualsWithDelta(0.2835, $filas['BW']['m2'], 0.000001);
        $this->assertSame([], $filas['V11']['revisar']);
        $this->assertCount(2, $filas['V9']['revisar'], 'comprado + color sin separador');
        $this->assertSame(4, $json['totales']['termos']);

        $soloPropios = app(OrdenTermopanelController::class)->index(new Request(['propio' => 1]))->getData(true);
        $this->assertSame(2, $soloPropios['totales']['filas']);
    }

    public function test_el_endpoint_de_sincronizar_responde_503_con_el_motivo_si_winperfil_falla(): void
    {
        Http::fake(['*/erp/lismonta*' => Http::response('', 502)]);
        $resp = app(OrdenTermopanelController::class)->sincronizar(app(OrdenTermopanelService::class), $this->cotizacionId);
        $this->assertSame(503, $resp->getStatusCode());
        $this->assertStringContainsString('Winperfil respondió 502', $resp->getData(true)['message']);
    }
}
