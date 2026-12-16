<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Etapa 3 del recetario: recetas de termopanel guardadas y versionadas.
 *
 * - Solo CREA dos tablas nuevas. NO toca ninguna tabla existente, ningún precio ni ninguna cotización.
 * - Una receta guardada NO se conecta a ventanas ni al cotizador (eso es la etapa 4).
 * - Idempotente (Railway corre migrate en cada deploy).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('recetas_termopanel')) {
            Schema::create('recetas_termopanel', function (Blueprint $table) {
                $table->id();
                $table->string('nombre', 120)->unique();
                $table->text('nota')->nullable();
                $table->boolean('activa')->default(true);
                $table->unsignedBigInteger('creado_por')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('recetas_termopanel_versiones')) {
            Schema::create('recetas_termopanel_versiones', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('receta_id');
                $table->unsignedInteger('numero');
                $table->decimal('ancho_mm', 10, 2);
                $table->decimal('alto_mm', 10, 2);
                // Lo que se calculó: componentes con parámetros, estados y fuente de precio elegida.
                $table->json('componentes');
                // Foto del resultado al guardar (costos con los precios de ese día), para comparar versiones.
                $table->json('resultado');
                $table->decimal('total', 14, 2)->nullable();      // null si estaba incompleto
                $table->string('estado_total', 20);               // incompleto | provisional | definitivo
                $table->string('comentario', 255)->nullable();
                $table->unsignedBigInteger('creado_por')->nullable();
                $table->timestamps();

                $table->unique(['receta_id', 'numero']);
                $table->index('receta_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('recetas_termopanel_versiones');
        Schema::dropIfExists('recetas_termopanel');
    }
};
