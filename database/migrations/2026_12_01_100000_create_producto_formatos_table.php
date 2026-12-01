<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Etapa 1 del recetario: normalización de costos de componentes (p. ej. termopanel).
 *
 * - NO carga precios, NO confirma nada, NO crea productos ni proveedores.
 * - NO toca producto_color_proveedor.costo ni las listas de precios.
 * - productos.disponible_cotizacion: los productos que cree la pantalla de normalización quedan en 0
 *   y no aparecen en los listados que usa el cotizador. Todos los productos existentes quedan en 1.
 * Idempotente (Railway corre migrate en cada deploy).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('productos', 'disponible_cotizacion')) {
            Schema::table('productos', function (Blueprint $table) {
                $table->boolean('disponible_cotizacion')->default(true);
            });
        }

        if (!Schema::hasTable('producto_formatos')) {
            Schema::create('producto_formatos', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('producto_id');
                $table->unsignedBigInteger('proveedor_id')->nullable();
                $table->unsignedBigInteger('color_id')->nullable();
                $table->string('codigo_proveedor')->nullable();

                // Formato de compra (saco, rollo, tira…). Informativo: el cálculo no depende de este texto.
                $table->string('formato', 20);

                // Cómo se interpreta el precio. Independiente del origen del dato.
                //   por_formato   → el precio es del envase completo; costo = precio / (contenido × factor)
                //   ya_por_unidad → el precio ya viene por unidad de consumo; NO se divide
                $table->string('modo_precio', 20);

                $table->decimal('contenido', 18, 6)->nullable();
                $table->string('unidad_contenido', 10)->nullable();
                $table->string('unidad_consumo', 10);
                // Unidades de consumo por 1 unidad de contenido (kg→g = 1000). Se deriva de las unidades.
                $table->decimal('factor', 18, 8)->nullable();

                // Precio tal como se ingresó + cómo leerlo (neto/IVA) y descuento. El neto se calcula.
                $table->decimal('precio_ingresado', 14, 4);
                $table->boolean('precio_con_iva')->default(false);
                $table->decimal('descuento_pct', 5, 2)->default(0);

                // Origen del dato (manual, compra, importado). NUNCA cambia el cálculo.
                $table->string('origen', 20)->default('manual');
                $table->unsignedBigInteger('compra_item_id')->nullable();
                $table->date('fecha_precio')->nullable();

                $table->string('estado', 20)->default('propuesto'); // propuesto | dudoso | confirmado
                $table->text('nota')->nullable();
                $table->unsignedBigInteger('creado_por')->nullable();
                $table->unsignedBigInteger('confirmado_por')->nullable();
                $table->timestamp('confirmado_at')->nullable();
                $table->timestamps();

                $table->index('producto_id');
                $table->index('proveedor_id');
                $table->index('compra_item_id');
                $table->index('estado');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('producto_formatos');
        if (Schema::hasColumn('productos', 'disponible_cotizacion')) {
            Schema::table('productos', function (Blueprint $table) {
                $table->dropColumn('disponible_cotizacion');
            });
        }
    }
};
