<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Historial del precio de venta: guarda el precio ORIGINAL de las líneas antes del primer ajuste
 * (para poder «Restablecer a precio original») y, en cada modificación del total, sobre qué base
 * se escribió (neto/bruto) y el valor ingresado. Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cotizaciones') && !Schema::hasColumn('cotizaciones', 'precios_originales')) {
            Schema::table('cotizaciones', function (Blueprint $table) {
                $table->json('precios_originales')->nullable();
            });
        }
        if (Schema::hasTable('cotizacion_modificaciones')) {
            Schema::table('cotizacion_modificaciones', function (Blueprint $table) {
                if (!Schema::hasColumn('cotizacion_modificaciones', 'base')) {
                    $table->string('base', 10)->nullable();                 // neto | bruto
                }
                if (!Schema::hasColumn('cotizacion_modificaciones', 'valor_ingresado')) {
                    $table->decimal('valor_ingresado', 14, 2)->nullable();  // lo que escribió el usuario
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('cotizaciones', 'precios_originales')) {
            Schema::table('cotizaciones', fn (Blueprint $t) => $t->dropColumn('precios_originales'));
        }
        foreach (['base', 'valor_ingresado'] as $col) {
            if (Schema::hasColumn('cotizacion_modificaciones', $col)) {
                Schema::table('cotizacion_modificaciones', fn (Blueprint $t) => $t->dropColumn($col));
            }
        }
    }
};
