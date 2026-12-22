<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lista de vidrios para la CNC de corte.
 *  - cnc_materiales: código de material de la CNC para cada espesor (hoy solo se corta 4 y 5 mm).
 *  - cnc_piezas: una fila por grupo de vidrios iguales a cortar. Viene de las órdenes de termopanel (cada termo = 2 vidrios),
 *    de vidrios de una cotización o se agrega a mano.
 * Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('cnc_materiales')) {
            Schema::create('cnc_materiales', function (Blueprint $t) {
                $t->id();
                $t->unsignedSmallInteger('espesor_mm')->unique();
                $t->unsignedSmallInteger('codigo');           // «MATERIAL CODE» del archivo para la CNC
                $t->timestamps();
            });
        }
        // Códigos definidos por el dueño (2026-12-22): 4 mm = 2, 5 mm = 4. No pisa lo que ya exista.
        foreach ([4 => 2, 5 => 4] as $espesor => $codigo) {
            if (!DB::table('cnc_materiales')->where('espesor_mm', $espesor)->exists()) {
                DB::table('cnc_materiales')->insert(['espesor_mm' => $espesor, 'codigo' => $codigo, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        if (!Schema::hasTable('cnc_piezas')) {
            Schema::create('cnc_piezas', function (Blueprint $t) {
                $t->id();
                $t->string('origen', 20);                              // termopanel | cotizacion | manual
                $t->unsignedBigInteger('orden_termopanel_id')->nullable()->index();
                $t->unsignedBigInteger('cotizacion_id')->nullable()->index();
                $t->string('clave', 150)->nullable()->index();         // identifica la pieza al volver a sincronizar
                $t->string('cliente', 200)->nullable();               // «Customer»
                $t->string('ventana', 80)->nullable();                // «Order»
                $t->unsignedInteger('ancho_mm');                      // «X DIM»
                $t->unsignedInteger('alto_mm');                       // «Y DIM»
                $t->unsignedInteger('cantidad')->default(1);          // «Piece Number»: vidrios a cortar
                $t->unsignedSmallInteger('espesor_mm')->nullable();
                $t->string('nota', 255)->nullable();                  // «NOTE»
                $t->string('estado', 20)->default('pendiente')->index(); // pendiente | exportada | descartada
                $t->timestamp('exportada_at')->nullable();
                $t->unsignedBigInteger('exportada_por')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cnc_piezas');
        Schema::dropIfExists('cnc_materiales');
    }
};
