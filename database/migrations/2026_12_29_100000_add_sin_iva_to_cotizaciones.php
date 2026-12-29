<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('cotizaciones', 'sin_iva')) {
            Schema::table('cotizaciones', function (Blueprint $table) {
                // Venta pactada sin IVA: lo que paga el cliente = total (neto), sin ×1,19
                $table->boolean('sin_iva')->default(false)->after('oculto_operaciones');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('cotizaciones', 'sin_iva')) {
            Schema::table('cotizaciones', function (Blueprint $table) {
                $table->dropColumn('sin_iva');
            });
        }
    }
};
