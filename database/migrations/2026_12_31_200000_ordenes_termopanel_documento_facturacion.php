<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Venta Express: los termopaneles propios vendidos con boleta o factura (sin cotización) entran a Órdenes de termopanel.
 * La fila guarda el documento del que vino. Idempotente: se puede correr más de una vez sin error.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ordenes_termopanel') && !Schema::hasColumn('ordenes_termopanel', 'documento_facturacion_id')) {
            Schema::table('ordenes_termopanel', function (Blueprint $t) {
                $t->unsignedBigInteger('documento_facturacion_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ordenes_termopanel') && Schema::hasColumn('ordenes_termopanel', 'documento_facturacion_id')) {
            Schema::table('ordenes_termopanel', function (Blueprint $t) {
                $t->dropColumn('documento_facturacion_id');
            });
        }
    }
};
