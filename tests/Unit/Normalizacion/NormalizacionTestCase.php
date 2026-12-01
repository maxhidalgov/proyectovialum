<?php

namespace Tests\Unit\Normalizacion;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** SQLite en memoria (nunca MySQL ni producción) con el esquema mínimo de normalización. */
abstract class NormalizacionTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName(), 'Estos tests solo corren en SQLite en memoria');

        Schema::create('colores', function ($t) { $t->id(); $t->string('nombre'); $t->timestamps(); });
        Schema::create('tipos_producto', function ($t) { $t->id(); $t->string('nombre'); $t->timestamps(); });
        Schema::create('unidades', function ($t) { $t->id(); $t->string('nombre'); $t->boolean('requiere_division')->default(false); $t->string('descripcion')->nullable(); $t->timestamps(); });
        Schema::create('proveedors', function ($t) { $t->id(); $t->string('nombre'); $t->string('contacto')->nullable(); $t->string('email')->nullable(); $t->string('telefono')->nullable(); $t->timestamps(); });
        Schema::create('productos', function ($t) {
            $t->id(); $t->string('nombre'); $t->string('tipo')->default('perfil'); $t->unsignedBigInteger('tipo_producto_id')->nullable();
            $t->unsignedBigInteger('unidad_id')->nullable(); $t->decimal('largo_total', 8, 2)->nullable(); $t->decimal('peso_por_metro', 8, 3)->nullable();
            $t->boolean('controla_stock')->default(false); $t->boolean('disponible_cotizacion')->default(true); $t->timestamps();
        });
        Schema::create('producto_color_proveedor', function ($t) {
            $t->id(); $t->unsignedBigInteger('producto_id')->nullable(); $t->unsignedBigInteger('proveedor_id')->nullable(); $t->unsignedBigInteger('color_id')->nullable();
            $t->string('codigo_proveedor')->nullable(); $t->integer('costo')->nullable(); $t->integer('stock')->nullable(); $t->timestamps();
        });
        Schema::create('lista_precios', function ($t) {
            $t->id(); $t->unsignedBigInteger('producto_id'); $t->unsignedBigInteger('color_id')->nullable(); $t->unsignedBigInteger('proveedor_sugerido_id')->nullable();
            $t->unsignedBigInteger('producto_color_proveedor_id')->nullable(); $t->decimal('precio_costo', 12, 2)->default(0); $t->decimal('margen', 5, 2)->default(0);
            $t->decimal('precio_venta', 12, 2)->default(0); $t->date('vigencia_desde')->nullable(); $t->date('vigencia_hasta')->nullable(); $t->boolean('activo')->default(true); $t->timestamps();
        });
        Schema::create('compras', function ($t) {
            $t->id(); $t->unsignedBigInteger('bsale_id')->nullable(); $t->integer('folio')->nullable(); $t->string('nombre_emisor')->nullable(); $t->date('fecha_emision')->nullable();
            $t->bigInteger('neto')->default(0); $t->timestamps();
        });
        Schema::create('compra_items', function ($t) {
            $t->id(); $t->unsignedBigInteger('compra_id'); $t->unsignedBigInteger('pcp_id')->nullable(); $t->string('codigo')->nullable(); $t->string('nombre');
            $t->decimal('cantidad', 12, 3)->default(1); $t->string('unidad')->nullable(); $t->bigInteger('precio_unitario')->default(0); $t->decimal('descuento', 5, 2)->default(0);
            $t->bigInteger('total_linea')->default(0); $t->timestamps();
        });
        // La tabla nueva sale de la migración real (así se prueba también que la migración corre).
        $this->migrarFormatos();
    }

    protected function migrarFormatos(): void
    {
        $m = require base_path('database/migrations/2026_12_01_100000_create_producto_formatos_table.php');
        $m->up();
    }

    protected function linea(string $emisor, int $folio, string $fecha, array $item): \App\Models\CompraItem
    {
        $compra = \App\Models\Compra::firstOrCreate(['folio' => $folio], ['nombre_emisor' => $emisor, 'fecha_emision' => $fecha]);
        return \App\Models\CompraItem::create($item + ['compra_id' => $compra->id]);
    }
}
