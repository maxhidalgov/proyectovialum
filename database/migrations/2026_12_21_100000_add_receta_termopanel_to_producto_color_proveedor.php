<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Etapa 4 del recetario: una combinación producto + proveedor + color puede apuntar a una versión FIJA de una receta de termopanel
 * fabricado. Solo agrega 2 columnas opcionales; no cambia ni borra ningún dato y `costo` sigue valiendo lo mismo para el resto del sistema.
 * Idempotente (Railway la corre sola en el pre-deploy).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('producto_color_proveedor', function (Blueprint $t) {
            if (!Schema::hasColumn('producto_color_proveedor', 'receta_termopanel_id')) {
                $t->unsignedBigInteger('receta_termopanel_id')->nullable();
            }
            if (!Schema::hasColumn('producto_color_proveedor', 'receta_termopanel_numero')) {
                $t->unsignedInteger('receta_termopanel_numero')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('producto_color_proveedor', function (Blueprint $t) {
            foreach (['receta_termopanel_numero', 'receta_termopanel_id'] as $c) {
                if (Schema::hasColumn('producto_color_proveedor', $c)) {
                    $t->dropColumn($c);
                }
            }
        });
    }
};
