<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * La CNC distingue el tipo de vidrio (claro, empavonado, semilla, laminado…): cada combinación espesor + tipo
 * tiene su propio código de material. Idempotente.
 *  - cnc_piezas.tipo_vidrio: tipo del vidrio de la pieza (por defecto claro).
 *  - cnc_materiales.tipo_vidrio: el código pasa a ser único por (espesor, tipo); los existentes quedan como «claro».
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('cnc_piezas', 'tipo_vidrio')) {
            Schema::table('cnc_piezas', function (Blueprint $t) {
                $t->string('tipo_vidrio', 20)->default('claro')->after('espesor_mm');
            });
        }

        if (!Schema::hasColumn('cnc_materiales', 'tipo_vidrio')) {
            Schema::table('cnc_materiales', function (Blueprint $t) {
                $t->string('tipo_vidrio', 20)->default('claro')->after('espesor_mm');
            });
        }
        if (Schema::hasIndex('cnc_materiales', 'cnc_materiales_espesor_mm_unique')) {
            Schema::table('cnc_materiales', function (Blueprint $t) {
                $t->dropUnique('cnc_materiales_espesor_mm_unique');
            });
        }
        if (!Schema::hasIndex('cnc_materiales', 'cnc_materiales_espesor_tipo_unique')) {
            Schema::table('cnc_materiales', function (Blueprint $t) {
                $t->unique(['espesor_mm', 'tipo_vidrio'], 'cnc_materiales_espesor_tipo_unique');
            });
        }

        // Las piezas que ya salieron de una orden toman el tipo de esa orden (antes solo quedaba en la nota).
        $ordenes = DB::table('ordenes_termopanel')->whereNotNull('tipo_vidrio')->where('tipo_vidrio', '!=', 'claro')->pluck('tipo_vidrio', 'id');
        foreach ($ordenes as $id => $tipo) {
            DB::table('cnc_piezas')->where('orden_termopanel_id', $id)->where('tipo_vidrio', 'claro')->update(['tipo_vidrio' => $tipo]);
        }
    }

    public function down(): void
    {
        // Sin marcha atrás: quitar la columna borraría códigos distintos por tipo.
    }
};
