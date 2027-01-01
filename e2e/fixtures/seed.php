<?php
// Datos de prueba para las pruebas de pantalla. Se ejecuta sobre la base DESECHABLE (nunca la real).
// Uso: php e2e/fixtures/seed.php   (con las variables DB_* apuntando a la base de pruebas)

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require __DIR__ . '/../../vendor/autoload.php';
$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

// Salvaguarda: jamás sembrar en otra base que no sea la de pruebas.
if (DB::getDatabaseName() !== 'vialum_e2e') {
    fwrite(STDERR, "ABORTADO: la base activa no es vialum_e2e (" . DB::getDatabaseName() . ")\n");
    exit(1);
}

set_exception_handler(function ($e) { fwrite(STDERR, 'SEED FALLÓ: ' . $e->getMessage() . "\n"); exit(1); });
$ahora = now();

// ── Usuario de prueba con acceso a todas las áreas ──────────────────────────────
$permisos = ['area_ventas', 'area_clientes', 'area_produccion', 'area_productos', 'area_compras', 'area_finanzas', 'area_rrhh', 'area_admin'];
$roleId = DB::table('roles')->insertGetId(['nombre' => 'E2E Admin', 'created_at' => $ahora, 'updated_at' => $ahora]);
foreach ($permisos as $p) {
    $pid = DB::table('permissions')->insertGetId(['nombre' => $p, 'created_at' => $ahora, 'updated_at' => $ahora]);
    DB::table('role_permission')->insert(['role_id' => $roleId, 'permission_id' => $pid, 'created_at' => $ahora, 'updated_at' => $ahora]);
}
DB::table('users')->insert([
    'name' => 'Usuario E2E', 'email' => 'e2e@vialum.test', 'password' => Hash::make('e2e-clave-1234'),
    'role_id' => $roleId, 'created_at' => $ahora, 'updated_at' => $ahora,
]);

// ── Catálogos básicos ───────────────────────────────────────────────────────────
foreach ([1 => 'Evaluación', 2 => 'Aprobada', 3 => 'Rechazada', 4 => 'Anulada', 5 => 'Enviada', 6 => 'Facturada', 7 => 'En Producción', 8 => 'Entregada'] as $id => $n) {
    DB::table('estados_cotizacion')->insert(['id' => $id, 'nombre' => $n, 'created_at' => $ahora, 'updated_at' => $ahora]);
}
DB::table('colores')->insert(['id' => 3, 'nombre' => 'Sin Color', 'created_at' => $ahora, 'updated_at' => $ahora]);
$vial = DB::table('proveedors')->insertGetId(['nombre' => 'Vialum', 'created_at' => $ahora, 'updated_at' => $ahora]);
$dig  = DB::table('proveedors')->insertGetId(['nombre' => 'Digosa', 'created_at' => $ahora, 'updated_at' => $ahora]);

DB::table('recetas_termopanel')->insert(['id' => 1, 'nombre' => 'Termopanel 4+10T+4', 'activa' => 1, 'created_at' => $ahora, 'updated_at' => $ahora]);

foreach ([1 => 'Cristal', 2 => 'Espejo', 7 => 'Termopanel', 8 => 'Insumo'] as $id => $n) {
    DB::table('tipos_producto')->insert(['id' => $id, 'nombre' => $n, 'created_at' => $ahora, 'updated_at' => $ahora]);
}

// ── Productos y lista de precios ────────────────────────────────────────────────
$tp = DB::table('productos')->insertGetId(['nombre' => 'Termopanel 4+10T+4', 'tipo' => 'vidrio', 'tipo_producto_id' => 7, 'created_at' => $ahora, 'updated_at' => $ahora]);
$pcpPropio = DB::table('producto_color_proveedor')->insertGetId(['producto_id' => $tp, 'proveedor_id' => $vial, 'color_id' => 3, 'costo' => 28000, 'receta_termopanel_id' => 1, 'receta_termopanel_numero' => 3, 'created_at' => $ahora, 'updated_at' => $ahora]);
$tpD = DB::table('productos')->insertGetId(['nombre' => 'Termopanel 4+10+4 importado', 'tipo' => 'vidrio', 'tipo_producto_id' => 7, 'created_at' => $ahora, 'updated_at' => $ahora]);
$pcpDigosa = DB::table('producto_color_proveedor')->insertGetId(['producto_id' => $tpD, 'proveedor_id' => $dig, 'color_id' => 3, 'costo' => 42800, 'created_at' => $ahora, 'updated_at' => $ahora]);
DB::table('lista_precios')->insert([
    ['producto_id' => $tp, 'color_id' => 3, 'producto_color_proveedor_id' => $pcpPropio, 'precio_costo' => 28000, 'margen' => 45, 'precio_venta' => 50000, 'activo' => 1, 'created_at' => $ahora, 'updated_at' => $ahora],
    ['producto_id' => $tpD, 'color_id' => 3, 'producto_color_proveedor_id' => $pcpDigosa, 'precio_costo' => 42800, 'margen' => 45, 'precio_venta' => 65000, 'activo' => 1, 'created_at' => $ahora, 'updated_at' => $ahora],
]);

$sil = DB::table('productos')->insertGetId(['nombre' => 'Silicona neutra', 'tipo' => 'accesorio', 'controla_stock' => 1, 'created_at' => $ahora, 'updated_at' => $ahora]);
DB::table('lista_precios')->insert(['producto_id' => $sil, 'color_id' => 3, 'precio_costo' => 4000, 'margen' => 50, 'precio_venta' => 10000, 'activo' => 1, 'created_at' => $ahora, 'updated_at' => $ahora]);

// ── Clientes ────────────────────────────────────────────────────────────────────
DB::table('clientes')->insert([
    ['razon_social' => 'Juanito SpA', 'first_name' => 'Juanito', 'last_name' => 'Pérez', 'identification' => '76123456-7', 'bsale_id' => 1001, 'email' => 'juanito@example.test', 'tipo_cliente' => 'empresa', 'created_at' => $ahora, 'updated_at' => $ahora],
    ['razon_social' => 'Maria Constructora', 'first_name' => 'Maria', 'last_name' => 'Soto', 'identification' => '77222333-4', 'bsale_id' => 1002, 'email' => 'maria@example.test', 'tipo_cliente' => 'empresa', 'created_at' => $ahora, 'updated_at' => $ahora],
]);

echo "Datos de prueba listos\n";
