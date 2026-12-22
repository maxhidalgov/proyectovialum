<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Órdenes de trabajo de termopanel (reemplaza el Excel manual).
 *  - colores.separador: color del separador que se usa con cada color de ventana.
 *  - ordenes_termopanel: una fila por vidrio (termopanel) a fabricar.
 * Idempotente: se puede correr más de una vez sin error ni duplicar datos.
 */
return new class extends Migration
{
    /** Separador por color de ventana (definido por el dueño el 2026-12-22). */
    private const SEPARADOR_POR_COLOR = [
        'blanco'  => 'MATE',
        'negro'   => 'BRONCE OSCURO',
        'roble'   => 'BRONCE CLARO',
        'nogal'   => 'BRONCE CLARO',
        'grafito' => 'BRONCE OSCURO',
        'mate'    => 'MATE',
        'titanio' => 'BRONCE CLARO',
    ];

    public function up(): void
    {
        if (Schema::hasTable('colores') && !Schema::hasColumn('colores', 'separador')) {
            Schema::table('colores', function (Blueprint $t) {
                $t->string('separador', 30)->nullable();
            });
        }

        // Solo completa los colores que aún no tienen separador (nunca pisa lo que el dueño haya editado).
        if (Schema::hasTable('colores') && Schema::hasColumn('colores', 'separador')) {
            foreach (self::SEPARADOR_POR_COLOR as $nombre => $separador) {
                DB::table('colores')
                    ->whereRaw('LOWER(nombre) = ?', [$nombre])
                    ->whereNull('separador')
                    ->update(['separador' => $separador]);
            }
        }

        if (!Schema::hasTable('ordenes_termopanel')) {
            Schema::create('ordenes_termopanel', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('cotizacion_id')->nullable()->index();
                $t->string('origen', 20)->default('winperfil');      // winperfil | app | manual
                $t->string('clave', 150)->nullable()->index();        // identifica la línea al volver a sincronizar
                $t->string('cliente', 200)->nullable();
                $t->string('ventana', 80)->nullable();                // V1, V2…
                $t->string('referencia', 80)->nullable();             // DVH04+10+04CL
                $t->string('descripcion', 200)->nullable();
                $t->string('composicion', 30)->nullable();            // 4+10+4
                $t->unsignedSmallInteger('esp_ext_mm')->nullable();
                $t->unsignedSmallInteger('camara_mm')->nullable();
                $t->unsignedSmallInteger('esp_int_mm')->nullable();
                $t->string('tipo_vidrio', 30)->nullable();            // claro | empavonado | semilla | laminado | low-e | control solar
                $t->unsignedInteger('ancho_mm');                      // medida del vidrio (C)
                $t->unsignedInteger('alto_mm');
                $t->unsignedInteger('cantidad')->default(1);          // termopaneles
                $t->unsignedInteger('sep_ancho_mm')->nullable();      // medida de corte del separador (P)
                $t->unsignedInteger('sep_alto_mm')->nullable();
                $t->string('color_texto', 120)->nullable();           // tal como lo entrega Winperfil
                $t->unsignedBigInteger('color_id')->nullable();
                $t->string('separador', 30)->nullable();              // color del separador
                $t->boolean('es_propio')->default(true);              // DVH = lo fabricamos nosotros; TP = comprado
                $t->text('observaciones')->nullable();
                $t->string('estado', 20)->default('pendiente')->index(); // pendiente | entregada | descartada
                $t->timestamp('entregada_at')->nullable();
                $t->unsignedBigInteger('entregada_por')->nullable();
                $t->text('aviso')->nullable();                        // cambió la cotización y la fila ya estaba entregada
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ordenes_termopanel');
        if (Schema::hasTable('colores') && Schema::hasColumn('colores', 'separador')) {
            Schema::table('colores', function (Blueprint $t) {
                $t->dropColumn('separador');
            });
        }
    }
};
