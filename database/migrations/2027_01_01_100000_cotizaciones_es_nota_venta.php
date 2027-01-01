<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marca las cotizaciones que nacen como "Nota de venta" desde Venta Express
 * (venta rápida de respaldo; luego puede pasar a boleta/factura o quedar como nota).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cotizaciones') && !Schema::hasColumn('cotizaciones', 'es_nota_venta')) {
            Schema::table('cotizaciones', function (Blueprint $table) {
                $table->boolean('es_nota_venta')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('cotizaciones', 'es_nota_venta')) {
            Schema::table('cotizaciones', function (Blueprint $table) {
                $table->dropColumn('es_nota_venta');
            });
        }
    }
};
