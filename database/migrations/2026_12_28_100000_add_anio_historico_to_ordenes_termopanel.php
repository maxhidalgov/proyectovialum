<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Historial importado del Excel: muchas filas entregadas no tienen fecha, solo el año.
 * Esa columna permite sumarlas por año aunque no tengan mes. Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ordenes_termopanel') && !Schema::hasColumn('ordenes_termopanel', 'anio_historico')) {
            Schema::table('ordenes_termopanel', function (Blueprint $t) {
                $t->unsignedSmallInteger('anio_historico')->nullable()->after('entregada_por');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ordenes_termopanel', 'anio_historico')) {
            Schema::table('ordenes_termopanel', function (Blueprint $t) {
                $t->dropColumn('anio_historico');
            });
        }
    }
};
