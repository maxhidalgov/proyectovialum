<?php

namespace App\Services;

use App\Models\Producto;
use Illuminate\Support\Facades\Log;
use App\Models\ProductoColorProveedor;

class CalculoVentanaService
{
    /**
     * Registro opcional de los vidrios (medida de cada paño) que usa el cálculo de una ventana.
     * null = no registra (el cálculo de precios no cambia). Lo llena vidriosDe().
     */
    public static ?array $registroVidrios = null;

    protected static function registrarVidrio($ancho, $alto, $panos, $productoId, $proveedorId): void
    {
        if (self::$registroVidrios === null || $panos <= 0) {
            return;
        }
        self::$registroVidrios[] = [
            'ancho_mm'     => (float) $ancho,
            'alto_mm'      => (float) $alto,
            'cantidad'     => (int) round($panos),
            'producto_id'  => $productoId ? (int) $productoId : null,
            'proveedor_id' => $proveedorId ? (int) $proveedorId : null,
        ];
    }

    /**
     * Paños de vidrio de una ventana (mismas medidas con las que se calcula su costo).
     * Devuelve [['ancho_mm','alto_mm','cantidad' (ya con la cantidad de ventanas),'producto_id','proveedor_id'], …].
     * Lanza la misma excepción que calcularMateriales si la ventana no se puede calcular.
     */
    public static function vidriosDe(array $ventana): array
    {
        $anterior = self::$registroVidrios;
        self::$registroVidrios = [];
        try {
            self::calcularMateriales($ventana);

            return self::$registroVidrios;
        } finally {
            self::$registroVidrios = $anterior;
        }
    }

    public static function calcularMateriales(array $ventana): array
    {
        $tipoVentanaId = $ventana['tipo'] ?? null;

        // ✅ Ventana fija AL42
        if ($tipoVentanaId == 1) {
            return self::calcularFijaAL42($ventana);
        }

        if ($tipoVentanaId == 2) {
            return self::calcularFijaS60($ventana);
        }

        if ($tipoVentanaId == 3) {
            return self::calcularCorrederaSliding($ventana);
        }

        if ($tipoVentanaId == 45) {
            return self::calcularProyectanteS60($ventana);
        }

        if ($tipoVentanaId == 46) {
            return self::calcularCorrederaAndes($ventana);
        }

        if ($tipoVentanaId == 53) {
            return self::calcularCorrederaMonorriel($ventana);
        }

        if ($tipoVentanaId == 49) {
            return self::calcularAbatirS60($ventana);
        }
        // ✅ NUEVO: Puerta S60
        if ($tipoVentanaId == 50) {
            return self::calcularPuertaS60($ventana);
        }

        if ($tipoVentanaId == 51) {
            return self::calcularPuerta2HojasS60($ventana);
        }

        if ($tipoVentanaId == 52) {
            return self::calcularCorrederaSliding98($ventana);
        }

        if ($tipoVentanaId == 47) {
        return self::calcularBayWindow($ventana);
        }

        // ✅ NUEVO: Ventana Proyectante AL42
        if ($tipoVentanaId == 56) {
            return self::calcularProyectanteAL42($ventana);
        }

        // ✅ NUEVO: Ventana Corredera AL25
        if ($tipoVentanaId == 55) {
            return self::calcularCorrederaAL25($ventana);
        }

        // ✅ NUEVO: Ventana Compuesta AL42
        if ($tipoVentanaId == 57) {
            return self::calcularCompuestaAL42($ventana);
        }

        // ✅ NUEVO: Ventana Universal (Armador)
        if ($tipoVentanaId == 58) {
            return self::calcularVentanaUniversal($ventana);
        }

        // Ventana compuesta flexible
        if ($tipoVentanaId == 54) {
            return self::calcularCompuestaFlexible($ventana);
        }

        // Constructor de Marco (tipos 59 y 60)
        if ($tipoVentanaId == 59 || $tipoVentanaId == 60) {
            return self::calcularConstructorMarco($ventana);
        }

        // Puerta Templada (tipo 61)
        if ($tipoVentanaId == 61) {
            return self::calcularPuertaTemplada($ventana);
        }

        return [
            'materiales' => [],
            'costo_total' => 0,
        ];
    }

    // ✅ VENTANA FIJA AL42 - ALUMINIO
    protected static function calcularFijaAL42(array $ventana): array
    {
        $colorId = $ventana['color'] ?? null;
        
        Log::info("🔴🔴🔴 INICIO calcularFijaAL42 - COLOR RECIBIDO: " . $colorId . " 🔴🔴🔴");
        Log::info("🪟 Calculando Fija AL42 - Parámetros recibidos:", $ventana);

        $alto = $ventana['alto'];
        $ancho = $ventana['ancho'];
        $productoVidrioId = $ventana['productoVidrio'];
        $colorId = $ventana['color'];
        $proveedorVidrio = $ventana['proveedorVidrio'];
        $tipoVidrioId = $ventana['tipoVidrio'] ?? null;
        $cantidad = $ventana['cantidad'] ?? 1;

        Log::info("🪟 Configuración Fija AL42", [
            'alto' => $alto,
            'ancho' => $ancho,
            'tipo_vidrio_raw' => $tipoVidrioId,
            'tipo_vidrio_type' => gettype($tipoVidrioId),
            'cantidad' => $cantidad,
            'color' => $colorId
        ]);

        // ✅ Determinar qué junquillo usar según tipo de vidrio
        $idJunquillo = match ($tipoVidrioId) {
            1 => 151, // Monolítico (código 4229)
            2 => 153, // Termopanel (código 4206)
            default => 151, // Default monolítico
        };

        Log::info("🔍 Junquillo seleccionado", [
            'tipo_vidrio_id' => $tipoVidrioId,
            'junquillo_id' => $idJunquillo,
            'nombre' => $tipoVidrioId == 1 ? 'Monolítico (151/4229)' : 'Termopanel (153/4206)'
        ]);

        // ✅ Tabla de descuentos según imagen
        // id_producto | DESC. | CANT. | Fórmula
        $perfilesConfig = [
            ['id' => 148, 'desc' => 'X', 'cant' => 1, 'formula' => fn($x, $y) => $x], // Marco superior
            ['id' => 152, 'desc' => 'X+40', 'cant' => 1, 'formula' => fn($x, $y) => $x + 40], // Marco inferior
            ['id' => 148, 'desc' => 'Y-20', 'cant' => 2, 'formula' => fn($x, $y) => $y - 20], // Marco lateral (2x)
            ['id' => $idJunquillo, 'desc' => 'X-25.6', 'cant' => 2, 'formula' => fn($x, $y) => $x - 25.6], // Junquillo horizontal (2x)
            ['id' => $idJunquillo, 'desc' => 'Y-45.61', 'cant' => 2, 'formula' => fn($x, $y) => $y - 45.61], // Junquillo vertical (2x)
        ];

        // ✅ IDs de herrajes universales (iguales a S60)
        $idPuente = 36;
        $idCalzoAmarillo = 37;
        $idCalzoCeleste = 38;
        $idCalzoRojo = 39;
        $idTornilloAuto = 40;
        $idTornilloAmo = 41;
        $idTapaDesague = 43;
        $idTapaTornillo = 42;
        $idSilicona = 44;

        // ✅ IDs únicos de perfiles AL42 + herrajes + vidrio
        $perfilIds = array_merge(
            array_unique(array_column($perfilesConfig, 'id')),
            [$productoVidrioId, $idPuente, $idCalzoAmarillo, $idCalzoCeleste, $idCalzoRojo, 
             $idTornilloAuto, $idTornilloAmo, $idTapaDesague, $idTapaTornillo, $idSilicona]
        );

        $productos = Producto::with('coloresPorProveedor.proveedor')
            ->whereIn('id', $perfilIds)
            ->get()
            ->keyBy('id');

        Log::info("📦 Productos cargados", [
            'solicitados' => count($perfilIds),
            'encontrados' => count($productos),
            'faltantes' => array_diff($perfilIds, $productos->keys()->toArray())
        ]);

        $materiales = [];

        // 🔧 Función helper para agregar perfiles (igual que calcularCorrederaSliding)
        $addLinea = function ($id, $cantidad, $largoMm) use (&$materiales, $productos, $colorId) {
            $largoMm = max(0, $largoMm); // Guard: negative lengths produce negative costs
            $producto = $productos[$id];
            $largoMt = $largoMm / 1000;
            $costoBarra = self::buscarCostoPorColor($producto, $colorId);
            $costoPorMetro = $producto->largo_total > 0 ? $costoBarra / $producto->largo_total : 0;
            $costoTotal = $cantidad * $largoMt * $costoPorMetro;

            $materiales[] = [
                'producto_id' => $producto->id,
                'nombre' => $producto->nombre,
                'unidad' => 'm',
                'cantidad' => round($cantidad * $largoMt, 3),
                'costo_unitario' => round($costoPorMetro),
                'costo_total' => round($costoTotal),
                'proveedor' => self::buscarNombreProveedor($producto, $colorId),
            ];
        };

        // ✅ Calcular perfiles según tabla (incluye junquillo condicional)
        foreach ($perfilesConfig as $config) {
            $largoMm = $config['formula']($ancho, $alto);
            $cantidadTotal = $config['cant'] * $cantidad;
            
            if (isset($productos[$config['id']])) {
                $addLinea($config['id'], $cantidadTotal, $largoMm);
                
                Log::info("✅ Perfil agregado", [
                    'id' => $config['id'],
                    'desc' => $config['desc'],
                    'cantidad' => $cantidadTotal,
                    'largo_mm' => $largoMm
                ]);
            } else {
                Log::warning("⚠️ Producto no encontrado", ['id' => $config['id']]);
            }
        }

        // ✅ Herrajes universales (iguales a S60)
        $materiales[] = self::crearHerraje($productos[$idPuente], $alto, $ancho, null, $colorId);
        $materiales[] = self::crearHerraje($productos[$idCalzoAmarillo], $alto, $ancho, null, $colorId);
        $materiales[] = self::crearHerraje($productos[$idCalzoCeleste], $alto, $ancho, null, $colorId);
        $materiales[] = self::crearHerraje($productos[$idCalzoRojo], $alto, $ancho, null, $colorId);
        $materiales[] = self::crearHerraje($productos[$idTornilloAuto], $alto, $ancho, ceil((($alto / 250) * 2 + ($ancho / 250) * 2) * $cantidad), $colorId);
        $materiales[] = self::crearHerraje($productos[$idTornilloAmo], $alto, $ancho, ceil((($alto * 2) / 500 + ($ancho * 2) / 500) * $cantidad), $colorId);
        $materiales[] = self::crearHerraje($productos[$idTapaDesague], $alto, $ancho, self::calcularCantidadTapaDesague($ancho) * $cantidad, $colorId);
        $materiales[] = self::crearHerraje($productos[$idTapaTornillo], $alto, $ancho, ceil((($alto * 2) / 500 + ($ancho * 2) / 500) * $cantidad), $colorId);
        $materiales[] = self::crearHerraje($productos[$idSilicona], $alto, $ancho, ceil((((($alto * $ancho) / 10000) * 2) * 0.7) / 300 + 1) * $cantidad, $colorId);

        // ✅ Cálculo vidrio AL42 - Dimensiones específicas
        // X = ancho - 45.6
        // Y = alto - 65.6
        $anchoVidrio = max(0, $ancho - 45.6);
        $altoVidrio  = max(0, $alto - 65.6);
        $areaM2 = ($anchoVidrio / 1000) * ($altoVidrio / 1000);
        self::registrarVidrio($anchoVidrio, $altoVidrio, $cantidad, $productoVidrioId, $proveedorVidrio);
        
        $productoVidrio = $productos[$productoVidrioId];
        
        // Verifica combinación exacta color + proveedor
        $vidrioMatch = $productoVidrio->coloresPorProveedor->first(function ($cpp) use ($colorId, $proveedorVidrio) {
            return (int)$cpp->color_id === (int)$colorId && (int)$cpp->proveedor_id === (int)$proveedorVidrio;
        });

        // Si no existe, intenta con color_id 3
        $colorIdVidrio = $vidrioMatch ? $colorId : 3;
        $costoVidrio = self::buscarCostoPorColor($productoVidrio, $colorIdVidrio, $proveedorVidrio);
        $matchVidrio = $productoVidrio->coloresPorProveedor
            ->first(fn($cpp) => $cpp->color_id == $colorIdVidrio && $cpp->proveedor_id == $proveedorVidrio);

        $materiales[] = [
            'producto_id' => $productoVidrio->id,
            'nombre' => $productoVidrio->nombre,
            'unidad' => 'm2',
            'cantidad' => round($areaM2, 3) * $cantidad,
            'costo_unitario' => round($costoVidrio),
            'costo_total' => round($costoVidrio * $areaM2) * $cantidad,
            'proveedor' => $matchVidrio?->proveedor?->nombre ?? 'N/A',
        ];

        $costoTotal = array_sum(array_column($materiales, 'costo_total'));

        Log::info("💰 Fija AL42 calculada", [
            'costo_total' => $costoTotal,
            'costo_unitario' => round($costoTotal / $cantidad),
            'materiales_count' => count($materiales),
            'ancho_vidrio_mm' => $anchoVidrio,
            'alto_vidrio_mm' => $altoVidrio,
            'area_vidrio_m2' => $areaM2
        ]);

        return [
            'materiales' => $materiales,
            'costo_total' => round($costoTotal),
            'costo_unitario' => round($costoTotal / $cantidad),
        ];
    }

    // ✅ VENTANA PROYECTANTE AL42 - ALUMINIO
    protected static function calcularProyectanteAL42(array $ventana): array
    {
        Log::info("🪟 Calculando Proyectante AL42 - Parámetros recibidos:", $ventana);

        $alto = $ventana['alto'];
        $ancho = $ventana['ancho'];
        $productoVidrioId = $ventana['productoVidrio'];
        $colorId = $ventana['color'];
        $proveedorVidrio = $ventana['proveedorVidrio'];
        $tipoVidrioId = $ventana['tipoVidrio'] ?? null;
        $cantidad = $ventana['cantidad'] ?? 1;

        Log::info("🪟 Configuración Proyectante AL42", [
            'alto' => $alto,
            'ancho' => $ancho,
            'tipo_vidrio_raw' => $tipoVidrioId,
            'cantidad' => $cantidad,
            'color' => $colorId
        ]);

        // ✅ Determinar qué junquillo usar según tipo de vidrio
        $idJunquillo = match ($tipoVidrioId) {
            1 => 151, // Monolítico (código 4229)
            2 => 153, // Termopanel (código 4206)
            default => 151, // Default monolítico
        };

        Log::info("🔍 Junquillo seleccionado (Proyectante)", [
            'tipo_vidrio_id' => $tipoVidrioId,
            'junquillo_id' => $idJunquillo,
            'nombre' => $tipoVidrioId == 1 ? 'Monolítico (151/4229)' : 'Termopanel (153/4206)'
        ]);

        // ✅ Tabla de perfiles para Proyectante AL42 según tabla proporcionada
        $perfilesConfig = [
            // MARCO SUP. (ID 148)
            ['id' => 148, 'desc' => 'X', 'cant' => 1, 'formula' => fn($x, $y) => $x],
            
            // CÁMARA DE AGUA (ID 152)
            ['id' => 152, 'desc' => 'X+40', 'cant' => 1, 'formula' => fn($x, $y) => $x + 40],
            
            // JAMBA (ID 148)
            ['id' => 148, 'desc' => 'Y-20', 'cant' => 2, 'formula' => fn($x, $y) => $y - 20],
            
            // HOJA SUP. (ID 150)
            ['id' => 150, 'desc' => 'X-18', 'cant' => 1, 'formula' => fn($x, $y) => $x - 18],
            
            // JUNQUILLO (ID 151 o 153 según tipo vidrio) - Primera aparición
            ['id' => $idJunquillo, 'desc' => 'X-90', 'cant' => 1, 'formula' => fn($x, $y) => $x - 90],
            
            // HOJA INF. (ID 150)
            ['id' => 150, 'desc' => 'X-18', 'cant' => 1, 'formula' => fn($x, $y) => $x - 18],
            
            // JUNQUILLO (ID 151 o 153 según tipo vidrio) - Segunda aparición
            ['id' => $idJunquillo, 'desc' => 'X-90', 'cant' => 1, 'formula' => fn($x, $y) => $x - 90],
            
            // PIERNA (ID 150)
            ['id' => 150, 'desc' => 'Y-38', 'cant' => 1, 'formula' => fn($x, $y) => $y - 38],
            
            // JUNQUILLO (ID 151 o 153 según tipo vidrio) - Tercera aparición
            ['id' => $idJunquillo, 'desc' => 'Y-110', 'cant' => 1, 'formula' => fn($x, $y) => $y - 110],
            
            // PIERNA (ID 150)
            ['id' => 150, 'desc' => 'Y-38', 'cant' => 1, 'formula' => fn($x, $y) => $y - 38],
            
            // JUNQUILLO (ID 151 o 153 según tipo vidrio) - Cuarta aparición
            ['id' => $idJunquillo, 'desc' => 'Y-110', 'cant' => 1, 'formula' => fn($x, $y) => $y - 110],
        ];

        // ✅ IDs de herrajes universales
        $idPuente = 36;
        $idCalzoAmarillo = 37;
        $idCalzoCeleste = 38;
        $idCalzoRojo = 39;
        $idTornilloAuto = 40;
        $idTornilloAmo = 41;
        $idTapaDesague = 43;
        $idTapaTornillo = 42;
        $idSilicona = 44;
        // IDs brazos Acero Inoxidable (221=DT20, 222=DT8, 223=DT12, 224=DT10, 225=DT16, 226=DT24)
        $idsBrazos = [221, 222, 223, 224, 225, 226];
        $idManilla        = 227;
        $idEscuadra       = 220;
        $idBurleteRedondo = 228;
        $idBurleteBase    = 229;
        $idBurleteCuna    = 230;

        // ✅ IDs únicos de perfiles + herrajes + brazos + vidrio
        $perfilIds = array_merge(
            array_unique(array_column($perfilesConfig, 'id')),
            [$productoVidrioId, $idCalzoAmarillo, $idCalzoCeleste, $idCalzoRojo,
             $idSilicona, $idManilla,
             $idEscuadra, $idBurleteRedondo, $idBurleteBase, $idBurleteCuna],
            $idsBrazos
        );

        $productos = Producto::with('coloresPorProveedor.proveedor')
            ->whereIn('id', $perfilIds)
            ->get()
            ->keyBy('id');

        Log::info("📦 Productos cargados (Proyectante AL42)", [
            'solicitados' => count($perfilIds),
            'encontrados' => count($productos),
            'faltantes' => array_diff($perfilIds, $productos->keys()->toArray())
        ]);

        $materiales = [];

        // 🔧 Función helper para agregar perfiles (igual que calcularCorrederaSliding)
        $addLinea = function ($id, $cantidad, $largoMm) use (&$materiales, $productos, $colorId) {
            $largoMm = max(0, $largoMm); // Guard: negative lengths produce negative costs
            $producto = $productos[$id];
            $largoMt = $largoMm / 1000;
            $costoBarra = self::buscarCostoPorColor($producto, $colorId);
            $costoPorMetro = $producto->largo_total > 0 ? $costoBarra / $producto->largo_total : 0;
            $costoTotal = $cantidad * $largoMt * $costoPorMetro;

            $materiales[] = [
                'producto_id' => $producto->id,
                'nombre' => $producto->nombre,
                'unidad' => 'm',
                'cantidad' => round($cantidad * $largoMt, 3),
                'costo_unitario' => round($costoPorMetro),
                'costo_total' => round($costoTotal),
                'proveedor' => self::buscarNombreProveedor($producto, $colorId),
            ];
        };

        // ✅ Calcular perfiles según tabla
        foreach ($perfilesConfig as $config) {
            $largoMm = $config['formula']($ancho, $alto);
            $cantidadTotal = $config['cant'] * $cantidad;
            
            if (isset($productos[$config['id']])) {
                $addLinea($config['id'], $cantidadTotal, $largoMm);
                
                Log::info("✅ Perfil agregado (Proyectante)", [
                    'id' => $config['id'],
                    'desc' => $config['desc'],
                    'cantidad' => $cantidadTotal,
                    'largo_mm' => $largoMm
                ]);
            } else {
                Log::warning("⚠️ Producto no encontrado", ['id' => $config['id']]);
            }
        }

        // ✅ Herrajes
        $materiales[] = self::crearHerraje($productos[$idCalzoAmarillo], $alto, $ancho, null, $colorId);
        $materiales[] = self::crearHerraje($productos[$idCalzoCeleste], $alto, $ancho, null, $colorId);
        $materiales[] = self::crearHerraje($productos[$idCalzoRojo], $alto, $ancho, null, $colorId);
        $materiales[] = self::crearHerraje($productos[$idSilicona], $alto, $ancho, ceil((((($alto * $ancho) / 10000) * 2) * 0.7) / 300 + 1) * $cantidad, $colorId);
        $materiales[] = self::crearHerraje($productos[$idManilla],  $alto, $ancho, $cantidad, $colorId);
        $materiales[] = self::crearHerraje($productos[$idEscuadra], $alto, $ancho, 8 * $cantidad, $colorId);

        // ✅ Burletes (cantidad en metros lineales)
        $perimetro = (2 * $ancho + 2 * $alto) / 1000; // en metros
        $addBurlete = function($idBurlete, $factorPerimetro) use (&$materiales, $productos, $colorId, $perimetro, $cantidad) {
            $producto = $productos[$idBurlete] ?? null;
            if (!$producto) return;
            $largo = $producto->largo_total > 0 ? $producto->largo_total : 1;
            $costo = self::buscarCostoPorColor($producto, $colorId);
            $costoPorMetro = $costo / $largo;
            $metros = $factorPerimetro * $perimetro * $cantidad;
            $materiales[] = [
                'producto_id'    => $producto->id,
                'nombre'         => $producto->nombre,
                'unidad'         => 'm',
                'cantidad'       => round($metros, 3),
                'costo_unitario' => round($costoPorMetro),
                'costo_total'    => round($costoPorMetro * $metros),
                'proveedor'      => self::buscarNombreProveedor($producto, $colorId),
            ];
        };
        $addBurlete($idBurleteBase,    1); // (2*ancho + 2*alto) metros
        $addBurlete($idBurleteCuna,    1); // (2*ancho + 2*alto) metros
        $addBurlete($idBurleteRedondo, 2); // (4*ancho + 4*alto) metros

        // ✅ Calcular vidrio con dimensiones: X-93, Y-113
        $anchoVidrio = max(0, $ancho - 93);
        $altoVidrio  = max(0, $alto - 113);
        $areaM2 = ($anchoVidrio / 1000) * ($altoVidrio / 1000);
        self::registrarVidrio($anchoVidrio, $altoVidrio, $cantidad, $productoVidrioId, $proveedorVidrio);

        $productoVidrio = $productos[$productoVidrioId] ?? null;
        if (!$productoVidrio) {
            throw new \Exception("Producto vidrio no encontrado ID: {$productoVidrioId}");
        }

        $vidrioMatch = $productoVidrio->coloresPorProveedor
            ->first(fn($cpp) => $cpp->color_id == $colorId && $cpp->proveedor_id == $proveedorVidrio);
        $colorIdVidrio = $vidrioMatch ? $colorId : 3;
        $costoVidrio = self::buscarCostoPorColor($productoVidrio, $colorIdVidrio, $proveedorVidrio);
        $matchVidrio = $productoVidrio->coloresPorProveedor
            ->first(fn($cpp) => $cpp->color_id == $colorIdVidrio && $cpp->proveedor_id == $proveedorVidrio);

        $materiales[] = [
            'producto_id' => $productoVidrio->id,
            'nombre' => $productoVidrio->nombre,
            'unidad' => 'm2',
            'cantidad' => round($areaM2, 3) * $cantidad,
            'costo_unitario' => round($costoVidrio),
            'costo_total' => round($costoVidrio * $areaM2) * $cantidad,
            'proveedor' => $matchVidrio?->proveedor?->nombre ?? 'N/A',
        ];

        // ✅ Brazos - peso de hoja: todos los perfiles de la hoja + vidrio
        // Hoja AL42: sup(X-18) + inf(X-18) + pierna(Y-38)×2 + junquillo horiz(X-90)×2 + junquillo lateral(Y-110)×2 + vidrio
        $productoHoja      = $productos[150] ?? null;        // ID 150: hoja sup/inf y piernas
        $productoJunquillo = $productos[$idJunquillo] ?? null;
        $pesoPerfil150     = $productoHoja      ? ($productoHoja->peso_por_metro      ?? 0) : 0;
        $pesoJunquillo     = $productoJunquillo ? ($productoJunquillo->peso_por_metro ?? 0) : 0;
        $pesoHoja = 0;
        $pesoHoja += $pesoPerfil150 * (($ancho - 18)  / 1000) * 2; // hoja sup + hoja inf
        $pesoHoja += $pesoPerfil150 * (($alto - 38)   / 1000) * 2; // pierna izq + pierna der
        $pesoHoja += $pesoJunquillo * (($ancho - 90)  / 1000) * 2; // junquillo horiz sup + inf
        $pesoHoja += $pesoJunquillo * (($alto - 110)  / 1000) * 2; // junquillo lateral izq + der
        $pesoHoja += ($productoVidrio->peso_por_metro ?? 0) * $areaM2; // vidrio

        // Selección de brazo según alto de vidrio (mm) y peso de hoja (kg)
        // Fórmula Excel: ALTO en metros → aquí se compara altoVidrio en mm
        // IDs: 222=DT8, 224=DT10, 223=DT12, 225=DT16, 221=DT20, 226=DT24
        $brazoId = 226; // default: DT 24
        $brazoReglas = [
            ['id' => 222, 'a_min' => 296, 'a_max' => 400,  'p_min' => 0,    'p_max' => 10],   // DT 8
            ['id' => 224, 'a_min' => 296, 'a_max' => 400,  'p_min' => 10.1, 'p_max' => 16],   // DT 10
            ['id' => 223, 'a_min' => 396, 'a_max' => 400,  'p_min' => 16.1, 'p_max' => 22.2], // DT 12
            ['id' => 224, 'a_min' => 401, 'a_max' => 500,  'p_min' => 0,    'p_max' => 16],   // DT 10
            ['id' => 223, 'a_min' => 401, 'a_max' => 500,  'p_min' => 16.1, 'p_max' => 21],   // DT 12
            ['id' => 225, 'a_min' => 496, 'a_max' => 500,  'p_min' => 16.1, 'p_max' => 22],   // DT 16
            ['id' => 223, 'a_min' => 501, 'a_max' => 600,  'p_min' => 0,    'p_max' => 21.1], // DT 12
            ['id' => 225, 'a_min' => 501, 'a_max' => 600,  'p_min' => 21.1, 'p_max' => 22],   // DT 16
            ['id' => 221, 'a_min' => 596, 'a_max' => 600,  'p_min' => 22.1, 'p_max' => 24],   // DT 20
            ['id' => 225, 'a_min' => 601, 'a_max' => 700,  'p_min' => 0,    'p_max' => 22],   // DT 16
            ['id' => 221, 'a_min' => 601, 'a_max' => 700,  'p_min' => 22.1, 'p_max' => 24],   // DT 20
            ['id' => 226, 'a_min' => 696, 'a_max' => 700,  'p_min' => 24.1, 'p_max' => 32],   // DT 24
            ['id' => 225, 'a_min' => 701, 'a_max' => 800,  'p_min' => 0,    'p_max' => 22],   // DT 16
            ['id' => 221, 'a_min' => 701, 'a_max' => 800,  'p_min' => 22.1, 'p_max' => 24],   // DT 20
            ['id' => 226, 'a_min' => 701, 'a_max' => 800,  'p_min' => 24.1, 'p_max' => 32],   // DT 24
            ['id' => 226, 'a_min' => 801, 'a_max' => 1400, 'p_min' => 24.1, 'p_max' => 32],   // DT 24
            ['id' => 226, 'a_min' => 801, 'a_max' => 1400, 'p_min' => 0,    'p_max' => 26],   // DT 24
        ];

        foreach ($brazoReglas as $regla) {
            if (
                $altoVidrio >= $regla['a_min'] && $altoVidrio <= $regla['a_max'] &&
                $pesoHoja >= $regla['p_min'] && $pesoHoja <= $regla['p_max']
            ) {
                $brazoId = $regla['id'];
                break;
            }
        }

        if (isset($productos[$brazoId])) {
            $brazo = $productos[$brazoId];
            $costoBrazo = self::buscarCostoPorColor($brazo, $colorId);
            $materiales[] = [
                'producto_id' => $brazo->id,
                'nombre'      => $brazo->nombre,
                'unidad'      => 'par',
                'cantidad'    => $cantidad,
                'costo_unitario' => round($costoBrazo),
                'costo_total'    => round($costoBrazo * $cantidad),
                'proveedor'   => self::buscarNombreProveedor($brazo, $colorId),
            ];
            Log::info("✅ Brazo Proyectante AL42", [
                'brazo_id' => $brazoId,
                'nombre'  => $brazo->nombre,
                'alto_vidrio_mm' => $altoVidrio,
                'peso_hoja_kg' => round($pesoHoja, 3),
            ]);
        } else {
            Log::warning("⚠️ Brazo ID {$brazoId} no encontrado en productos (Proyectante AL42)", [
                'alto_vidrio_mm' => $altoVidrio,
                'peso_hoja_kg' => round($pesoHoja, 3),
            ]);
        }

        $costoTotal = array_sum(array_column($materiales, 'costo_total'));

        Log::info("💰 Proyectante AL42 calculada", [
            'costo_total' => $costoTotal,
            'materiales_count' => count($materiales),
            'ancho_vidrio_mm' => $anchoVidrio,
            'alto_vidrio_mm' => $altoVidrio,
            'area_vidrio_m2' => $areaM2
        ]);

        return [
            'materiales' => $materiales,
            'costo_total' => round($costoTotal),
            'costo_unitario' => round($costoTotal / $cantidad),
        ];
    }

    protected static function calcularCorrederaAL25(array $ventana): array
    {
        $alto = $ventana['alto'];
        $ancho = $ventana['ancho'];
        $productoVidrioId = $ventana['productoVidrio'];
        $colorId = $ventana['color'];
        $cantidad = $ventana['cantidad'] ?? 1;
        $proveedorVidrio = $ventana['proveedorVidrio'] ?? $ventana['proveedor_vidrio'] ?? 5;
        $tipoVidrioId = $ventana['tipoVidrio'] ?? 2; // 1=monolítico, 2=termopanel
        $manillon = $ventana['manillon'] ?? false; // true=manillón, false=pestillo
        $hojasMoviles = $ventana['hojas_moviles'] ?? 2; // hojas con carro, cremona y manilla

        Log::info("🪟 Iniciando cálculo Corredera AL25", [
            'tipo_ventana_id' => 55,
            'ancho' => $ancho,
            'alto' => $alto,
            'color_id' => $colorId,
            'tipo_vidrio' => $tipoVidrioId,
            'manillon' => $manillon ? 'SI' : 'NO',
            'cantidad' => $cantidad
        ]);

        $materiales = [];

        // 🎯 PERFILES - 4 CASOS según tipo_vidrio + manillon
        // Caso 1: Termopanel + Manillón
        // Caso 2: Termopanel + Pestillo
        // Caso 3: Monolítico + Manillón
        // Caso 4: Monolítico + Pestillo

        $perfilesConfig = [];

        if ($tipoVidrioId == 2 && $manillon) {
            // 📋 CASO 1: TERMOPANEL + MANILLÓN
            $perfilesConfig = [
                ['id' => 154, 'desc' => 'X-16', 'cant' => 1, 'formula' => fn($x, $y) => $x - 16],        // 2501 Riel Superior
                ['id' => 157, 'desc' => 'X-16', 'cant' => 1, 'formula' => fn($x, $y) => $x - 16],        // 2514 Riel Inferior Zona Lluviosa
                ['id' => 160, 'desc' => 'Y', 'cant' => 2, 'formula' => fn($x, $y) => $y],                // 2509 Jamba E
                ['id' => 164, 'desc' => '(X/2)-12', 'cant' => 4, 'formula' => fn($x, $y) => ($x / 2) + 3], // 2516 Zocalo TP
                ['id' => 166, 'desc' => 'Y-46', 'cant' => 2, 'formula' => fn($x, $y) => $y - 58],        // 2517 Pierna Abierta TP Manillon
                ['id' => 165, 'desc' => 'Y-46', 'cant' => 2, 'formula' => fn($x, $y) => $y - 58],        //2519 Traslapo TP
            ];
        } elseif ($tipoVidrioId == 2 && !$manillon) {
            // 📋 CASO 2: TERMOPANEL + PESTILLO
            $perfilesConfig = [
                ['id' => 154, 'desc' => 'X-16', 'cant' => 1, 'formula' => fn($x, $y) => $x - 16], // 2501 Riel Superior
                ['id' => 157, 'desc' => 'X-16', 'cant' => 1, 'formula' => fn($x, $y) => $x - 16], //
                ['id' => 160, 'desc' => 'Y', 'cant' => 2, 'formula' => fn($x, $y) => $y], //    2509 Jamba E
                ['id' => 164, 'desc' => '(X/2)+3', 'cant' => 4, 'formula' => fn($x, $y) => ($x / 2) + 3], // 2516 Zocalo TP
                ['id' => 176, 'desc' => 'Y-58', 'cant' => 2, 'formula' => fn($x, $y) => $y - 58],        // 2518 Pierna Cerrada TP Pestillo
                ['id' => 165, 'desc' => 'Y-58', 'cant' => 2, 'formula' => fn($x, $y) => $y - 58], // 2519 Traslapo TP
            ];
        } elseif ($tipoVidrioId == 1 && $manillon) {
            // 📋 CASO 3: MONOLÍTICO + MANILLÓN
            $perfilesConfig = [
                ['id' => 154, 'desc' => 'X-16', 'cant' => 1, 'formula' => fn($x, $y) => $x - 16], // 2501 Riel Superior
                ['id' => 157, 'desc' => 'X-16', 'cant' => 1, 'formula' => fn($x, $y) => $x - 16], // 2514 Riel Inferior Zona Lluviosa
                ['id' => 160, 'desc' => 'Y', 'cant' => 2, 'formula' => fn($x, $y) => $y], // 2509 Jamba E
                ['id' => 155, 'desc' => '(X/2)-12', 'cant' => 2, 'formula' => fn($x, $y) => ($x / 2) - 12], // 2504 Cabezal
                ['id' => 156, 'desc' => '(X/2)-12', 'cant' => 2, 'formula' => fn($x, $y) => ($x / 2) - 12], // 2505 Zocalo
                ['id' => 161, 'desc' => 'Y-46', 'cant' => 2, 'formula' => fn($x, $y) => $y - 46],        // 2506 Pierna Abierta Manillon
                ['id' => 158, 'desc' => 'Y-46', 'cant' => 2, 'formula' => fn($x, $y) => $y - 46], // TRASLAPO 2507
            ];
        } else {
            // 📋 CASO 4: MONOLÍTICO + PESTILLO
            $perfilesConfig = [
                ['id' => 154, 'desc' => 'X-16', 'cant' => 1, 'formula' => fn($x, $y) => $x - 16], // 2501 Riel Superior
                ['id' => 157, 'desc' => 'X-16', 'cant' => 1, 'formula' => fn($x, $y) => $x - 16], //2514 Riel Inferior Zona Lluviosa
                ['id' => 160, 'desc' => 'Y', 'cant' => 2, 'formula' => fn($x, $y) => $y], // 2509 Jamba E
                ['id' => 155, 'desc' => '(X/2)+3', 'cant' => 2, 'formula' => fn($x, $y) => ($x / 2) + 3], //2504 Cabezal
                ['id' => 156, 'desc' => '(X/2)+3', 'cant' => 2, 'formula' => fn($x, $y) => ($x / 2) + 3], //2505 Zocalo
                ['id' => 159, 'desc' => 'Y-35', 'cant' => 2, 'formula' => fn($x, $y) => $y - 35],        // PIERNA PESTILLO 2510
                ['id' => 158, 'desc' => 'Y-35', 'cant' => 2, 'formula' => fn($x, $y) => $y - 35], // TRASLAPO 2507
            ];
        }

        // ✅ IDs de herrajes
        $idSilicona = 44;
        // Cremonas (mismos IDs que Corredera Sliding E15, solo aplican con manillón)
        $idsCremonas = [55, 57, 58, 59, 60, 61, 63, 64];
        // Carros: 231=Termopanel, 232=Monolítico
        $idCarroTP  = 231;
        $idCarroMon = 232;
        // Manillas: 68=manillón, 233=pestillo <1800mm, 234=pestillo >=1800mm
        $idManillaManillon   = 68;
        $idManillaPestillo   = 233;
        $idManillaPestilloXL = 234;
        // Burlete: termopanel→235(2218), monolítico según espesor: vid4mm(31)→238, vid5mm(240)→237, vid6mm(241)→239
        $burleteMapMonolitico = [31 => 238, 240 => 237, 241 => 239];
        $idBurlete = ($tipoVidrioId == 2)
            ? 235
            : ($burleteMapMonolitico[$productoVidrioId] ?? null);

        $idsHerrajes = array_merge(
            [$idSilicona, $idCarroTP, $idCarroMon, $idManillaManillon, $idManillaPestillo, $idManillaPestilloXL],
            $manillon ? $idsCremonas : [],
            $idBurlete ? [$idBurlete] : []
        );

        // ✅ Cargar productos únicos (perfiles + herrajes + vidrio)
        $idsUnicos = array_unique(array_column($perfilesConfig, 'id'));
        $productos = Producto::with('coloresPorProveedor.proveedor')
            ->whereIn('id', array_merge($idsUnicos, $idsHerrajes, [$productoVidrioId]))
            ->get()
            ->keyBy('id');

        Log::info("📦 Productos cargados (Corredera AL25)", [
            'productos_count' => $productos->count(),
            'caso' => $tipoVidrioId == 2 ? 'Termopanel' : 'Monolítico',
            'herraje' => $manillon ? 'Manillón' : 'Pestillo'
        ]);

        $materiales = [];

        // 🔧 Función helper para agregar perfiles (igual que calcularCorrederaSliding)
        $addLinea = function ($id, $cantidad, $largoMm) use (&$materiales, $productos, $colorId) {
            $largoMm = max(0, $largoMm); // Guard: negative lengths produce negative costs
            $producto = $productos[$id];
            $largoMt = $largoMm / 1000;
            $costoBarra = self::buscarCostoPorColor($producto, $colorId);
            $costoPorMetro = $producto->largo_total > 0 ? $costoBarra / $producto->largo_total : 0;
            $costoTotal = $cantidad * $largoMt * $costoPorMetro;

            $materiales[] = [
                'producto_id' => $producto->id,
                'nombre' => $producto->nombre,
                'unidad' => 'm',
                'cantidad' => round($cantidad * $largoMt, 3),
                'costo_unitario' => round($costoPorMetro),
                'costo_total' => round($costoTotal),
                'proveedor' => self::buscarNombreProveedor($producto, $colorId),
            ];
        };

        // ✅ Agregar perfiles según configuración
        foreach ($perfilesConfig as $config) {
            $producto = $productos[$config['id']] ?? null;
            if (!$producto) {
                Log::warning("⚠️ Producto no encontrado ID: {$config['id']}");
                continue;
            }

            $largoMM = $config['formula']($ancho, $alto);
            $cantTotal = $config['cant'] * $cantidad;

            $addLinea($config['id'], $cantTotal, $largoMM);

            Log::info("✅ Perfil agregado (Corredera AL25)", [
                'id' => $config['id'],
                'nombre' => $producto->nombre,
                'formula' => $config['desc'],
                'largo_mm' => round($largoMM),
                'cantidad' => $cantTotal
            ]);
        }

        // ✅ HERRAJES
        $materiales[] = self::crearHerraje($productos[$idSilicona], $alto, $ancho, ceil((((($alto * $ancho) / 10000) * 2) * 0.7) / 300 + 1) * $cantidad, $colorId);

        // ✅ CARROS - 2 por hoja móvil
        $idCarro = ($tipoVidrioId == 2) ? $idCarroTP : $idCarroMon;
        if (isset($productos[$idCarro])) {
            $carro = $productos[$idCarro];
            $costoCarro = self::buscarCostoPorColor($carro, $colorId);
            $materiales[] = [
                'producto_id'    => $carro->id,
                'nombre'         => $carro->nombre,
                'unidad'         => 'unidad',
                'cantidad'       => $hojasMoviles * 2 * $cantidad,
                'costo_unitario' => round($costoCarro),
                'costo_total'    => round($costoCarro * $hojasMoviles * 2 * $cantidad),
                'proveedor'      => self::buscarNombreProveedor($carro, $colorId),
            ];
        }

        // ✅ CREMONAS - solo cuando es manillón, 1 por hoja móvil
        if ($manillon) {
            $cremonaId = 55; // default: 210mm / 250mm
            if ($alto <= 400)       $cremonaId = 55;
            elseif ($alto <= 800)   $cremonaId = 57;
            elseif ($alto <= 1000)  $cremonaId = 58;
            elseif ($alto <= 1200)  $cremonaId = 59;
            elseif ($alto <= 1400)  $cremonaId = 60;
            elseif ($alto <= 1600)  $cremonaId = 61;
            elseif ($alto <= 2000)  $cremonaId = 63;
            else                    $cremonaId = 64;

            if (isset($productos[$cremonaId])) {
                $cremona = $productos[$cremonaId];
                $costoCremona = self::buscarCostoPorColor($cremona, $colorId);
                $materiales[] = [
                    'producto_id'    => $cremona->id,
                    'nombre'         => $cremona->nombre,
                    'unidad'         => 'unidad',
                    'cantidad'       => $hojasMoviles * $cantidad,
                    'costo_unitario' => round($costoCremona),
                    'costo_total'    => round($costoCremona * $hojasMoviles * $cantidad),
                    'proveedor'      => self::buscarNombreProveedor($cremona, $colorId),
                ];
            }
        }

        // ✅ MANILLAS - 1 por hoja móvil
        $idManilla = $manillon
            ? $idManillaManillon
            : ($alto < 1800 ? $idManillaPestillo : $idManillaPestilloXL);
        if (isset($productos[$idManilla])) {
            $manilla = $productos[$idManilla];
            $costoManilla = self::buscarCostoPorColor($manilla, $colorId);
            $materiales[] = [
                'producto_id'    => $manilla->id,
                'nombre'         => $manilla->nombre,
                'unidad'         => 'unidad',
                'cantidad'       => $hojasMoviles * $cantidad,
                'costo_unitario' => round($costoManilla),
                'costo_total'    => round($costoManilla * $hojasMoviles * $cantidad),
                'proveedor'      => self::buscarNombreProveedor($manilla, $colorId),
            ];
        }

        // ✅ BURLETE - según espesor de cristal monolítico (solo aplica a monolítico)
        // Dimensiones de la hoja (marco): anchoHoja = (X/2)+3, altoHoja = Y-58
        // Cantidad en metros: (4 * anchoHoja + 4 * altoHoja) / 1000  [2 hojas × 2 lados c/u = 4×]
        if ($idBurlete && isset($productos[$idBurlete])) {
            $burlete = $productos[$idBurlete];
            $anchoHoja = ($ancho / 2) + 3;
            $altoHoja  = $alto - 58;
            $metrosBurlete = (4 * $anchoHoja + 4 * $altoHoja) / 1000;
            $costoBurlete = self::buscarCostoPorColor($burlete, $colorId);
            $materiales[] = [
                'producto_id'    => $burlete->id,
                'nombre'         => $burlete->nombre,
                'unidad'         => 'm',
                'cantidad'       => round($metrosBurlete * $cantidad, 3),
                'costo_unitario' => round($costoBurlete),
                'costo_total'    => round($costoBurlete * $metrosBurlete * $cantidad),
                'proveedor'      => self::buscarNombreProveedor($burlete, $colorId),
            ];
        }

        // ✅ Calcular vidrio - 2 hojas con dimensiones específicas
        // Ancho por hoja: (X/2)-68
        // Alto: Y-116
        $anchoVidrioHoja = ($ancho / 2) - 68;
        $altoVidrio = $alto - 116;
        $areaM2Hoja = ($anchoVidrioHoja / 1000) * ($altoVidrio / 1000);
        self::registrarVidrio($anchoVidrioHoja, $altoVidrio, 2 * $cantidad, $productoVidrioId, $proveedorVidrio);
        $areaM2Total = $areaM2Hoja * 2; // 2 hojas

        $productoVidrio = $productos[$productoVidrioId] ?? null;
        if (!$productoVidrio) {
            throw new \Exception("Producto vidrio no encontrado ID: {$productoVidrioId}");
        }

        $vidrioMatch = $productoVidrio->coloresPorProveedor
            ->first(fn($cpp) => $cpp->color_id == $colorId && $cpp->proveedor_id == $proveedorVidrio);
        $colorIdVidrio = $vidrioMatch ? $colorId : 3;
        $costoVidrio = self::buscarCostoPorColor($productoVidrio, $colorIdVidrio, $proveedorVidrio);
        $matchVidrio = $productoVidrio->coloresPorProveedor
            ->first(fn($cpp) => $cpp->color_id == $colorIdVidrio && $cpp->proveedor_id == $proveedorVidrio);

        $materiales[] = [
            'producto_id' => $productoVidrio->id,
            'nombre' => $productoVidrio->nombre,
            'unidad' => 'm2',
            'cantidad' => round($areaM2Total, 3) * $cantidad,
            'costo_unitario' => round($costoVidrio),
            'costo_total' => round($costoVidrio * $areaM2Total) * $cantidad,
            'proveedor' => $matchVidrio?->proveedor?->nombre ?? 'N/A',
        ];

        $costoTotal = array_sum(array_column($materiales, 'costo_total'));

        Log::info("💰 Corredera AL25 calculada", [
            'costo_total' => $costoTotal,
            'materiales_count' => count($materiales),
            'ancho_vidrio_hoja_mm' => $anchoVidrioHoja,
            'alto_vidrio_mm' => $altoVidrio,
            'area_vidrio_total_m2' => $areaM2Total,
            'caso' => $tipoVidrioId == 2 ? 'Termopanel' : 'Monolítico',
            'herraje' => $manillon ? 'Manillón' : 'Pestillo'
        ]);

        return [
            'materiales' => $materiales,
            'costo_total' => round($costoTotal),
            'costo_unitario' => round($costoTotal / $cantidad),
        ];
    }

    protected static function calcularFijaS60(array $ventana): array
    {
        $alto = $ventana['alto'];
        $ancho = $ventana['ancho'];
        $productoVidrioId = $ventana['productoVidrio'];
        $colorId = $ventana['color'];
        $proveedorVidrio = $ventana['proveedorVidrio'];
        $tipoVidrioId = $ventana['tipoVidrio'] ?? null;
        $cantidad = $ventana['cantidad'] ?? 1;

        $idMarco = 32;
        $idRefuerzo = 34;
        $idJunquillo = match ($tipoVidrioId) {
            1 => 45, // Monolítico
            2 => 35, // Termopanel
            default => 35,
        };
        $idPuente = 36;
        $idCalzoAmarillo = 37;
        $idCalzoCeleste = 38;
        $idCalzoRojo = 39;
        $idTornilloAuto = 40;
        $idTornilloAmo = 41;
        $idTapaDesague = 43;
        $idTapaTornillo = 42;
        $idSilicona = 44;

        $perfilIds = [$idMarco, $idRefuerzo, $idJunquillo, $productoVidrioId, $idPuente, $idCalzoAmarillo, $idCalzoCeleste, $idCalzoRojo, $idTornilloAuto, $idTornilloAmo, $idTapaDesague, $idTapaTornillo, $idSilicona];

        $productos = Producto::with('coloresPorProveedor.proveedor')
            ->whereIn('id', $perfilIds)
            ->get()
            ->keyBy('id');

        $materiales = [];

        $materiales[] = self::crearLinea($productos[$idMarco], 2 * $cantidad, $alto, $colorId);
        $materiales[] = self::crearLinea($productos[$idMarco], 2 * $cantidad, $ancho, $colorId);
        $materiales[] = self::crearLinea($productos[$idRefuerzo], 2 * $cantidad, $alto, $colorId);
        $materiales[] = self::crearLinea($productos[$idRefuerzo], 2 * $cantidad, $ancho, $colorId);
        $materiales[] = self::crearLinea($productos[$idJunquillo], 2 * $cantidad, $alto, $colorId);
        $materiales[] = self::crearLinea($productos[$idJunquillo], 2 * $cantidad, $ancho, $colorId);

        $materiales[] = self::crearHerraje($productos[$idPuente], $alto, $ancho, null, $colorId);
        $materiales[] = self::crearHerraje($productos[$idCalzoAmarillo], $alto, $ancho, null, $colorId);
        $materiales[] = self::crearHerraje($productos[$idCalzoCeleste], $alto, $ancho, null, $colorId);
        $materiales[] = self::crearHerraje($productos[$idCalzoRojo], $alto, $ancho, null, $colorId);

        $materiales[] = self::crearHerraje($productos[$idTornilloAuto], $alto, $ancho, ceil((($alto / 250) * 2 + ($ancho / 250) * 2) * $cantidad), $colorId);
        $materiales[] = self::crearHerraje($productos[$idTornilloAmo], $alto, $ancho, ceil((($alto * 2) / 500 + ($ancho * 2) / 500) * $cantidad), $colorId);
        $materiales[] = self::crearHerraje($productos[$idTapaDesague], $alto, $ancho, self::calcularCantidadTapaDesague($ancho)  * $cantidad, $colorId);
        $materiales[] = self::crearHerraje($productos[$idTapaTornillo], $alto, $ancho, ceil((($alto * 2) / 500 + ($ancho * 2) / 500) * $cantidad), $colorId);
        $materiales[] = self::crearHerraje($productos[$idSilicona], $alto, $ancho, ceil((((($alto * $ancho) / 10000) * 2) * 0.7) / 300 + 1) * $cantidad, $colorId);

        $anchoVidrio = max(0, $ancho - 104);
        $altoVidrio  = max(0, $alto - 104);
        $areaM2 = ($anchoVidrio / 1000) * ($altoVidrio / 1000);
        self::registrarVidrio($anchoVidrio, $altoVidrio, $cantidad, $productoVidrioId, $proveedorVidrio);
        $productoVidrio = $productos[$productoVidrioId];
        // Verifica si existe la combinación exacta
        $vidrioMatch = $productoVidrio->coloresPorProveedor->first(function ($cpp) use ($colorId, $proveedorVidrio) {
            return (int)$cpp->color_id === (int)$colorId && (int)$cpp->proveedor_id === (int)$proveedorVidrio;
        });

        // Si no existe, intenta con color_id 3
        $colorIdVidrio = $vidrioMatch ? $colorId : 3;

        // Buscar costo con color ajustado
        $costoVidrio = self::buscarCostoPorColor($productoVidrio, $colorIdVidrio, $proveedorVidrio);
        $proveedorNombreVidrio = self::buscarNombreProveedor($productoVidrio, $colorId, $proveedorVidrio);

        $matchVidrio = $productoVidrio->coloresPorProveedor
            ->first(fn($cpp) => $cpp->color_id == $colorIdVidrio && $cpp->proveedor_id == $proveedorVidrio);

        $materiales[] = [
            'producto_id' => $productoVidrio->id,
            'nombre' => $productoVidrio->nombre,
            'unidad' => 'm2',
            'cantidad' => round($areaM2, 3) * $cantidad,
            'costo_unitario' => round($costoVidrio),
            'costo_total' => round($costoVidrio * $areaM2) * $cantidad,
            'proveedor' => $matchVidrio?->proveedor?->nombre ?? 'N/A',
        ];

        $costoTotal = array_sum(array_column($materiales, 'costo_total'));

        return [
            'materiales' => $materiales,
            'costo_total' => round($costoTotal),
            'costo_unitario' => round($costoTotal / $cantidad),
        ];
    }
    // falta agregar calzos, tornillos, tapas y silicona
    protected static function calcularCorrederaSliding(array $ventana): array
    {
        $alto = $ventana['alto'];
        $ancho = $ventana['ancho'];
        $colorId = $ventana['color'];
        $productoVidrioId = $ventana['productoVidrio'];
        $proveedorVidrioId = $ventana['proveedorVidrio'];
        $hojasTotales = $ventana['hojas_totales'] ?? 2;
        $hojasMoviles = $ventana['hojas_moviles'] ?? 2;
        $cantidad = $ventana['cantidad'] ?? 1;

        $productoIds = [
            46, 47, 48, 49, 50, 51, 52,
            55, 56, 57, 58, 59, 60, 61, 62, 63, 64, // cremonas
            65, 66, 67,                               // carros
            68,                                       // manilla
            // Herrajes adicionales
            201, 43, 42, 44,                          // con color
            207, 206, 203, 209, 210,                  // sin color
            37, 38, 39, 200, 242, 40,                 // sin color
            $productoVidrioId,
        ];

        $productos = Producto::with(['coloresPorProveedor.proveedor'])
            ->whereIn('id', $productoIds)
            ->get()
            ->keyBy('id');

        $materiales = [];

        $addLinea = function ($id, $cantidad, $largoMm) use (&$materiales, $productos, $colorId) {
            $producto = $productos[$id];
            $largoMt = $largoMm / 1000;
            $costoBarra = CalculoVentanaService::buscarCostoPorColor($producto, $colorId);
            $costoPorMetro = $producto->largo_total > 0 ? $costoBarra / $producto->largo_total : 0;
            $costoTotal = $cantidad * $largoMt * $costoPorMetro;
            $materiales[] = [
                'producto_id' => $producto->id,
                'nombre' => $producto->nombre,
                'unidad' => 'm',
                'cantidad' => round($cantidad * $largoMt, 3),
                'costo_unitario' => round($costoPorMetro),
                'costo_total' => round($costoTotal),
                'proveedor' => self::buscarNombreProveedor($producto, $colorId),
            ];
        };

        // Dimensiones de hoja y vidrio
        $anchoHoja   = ($ancho - 92) / 2 + 45;            // ancho de la hoja
        $anchoVidrio = max(0, $anchoHoja - 62 - 62 - 5 - 8);      // ancho del vidrio
        $altoHoja    = $alto - 54 - 54 + 16 + 5;           // altura de la hoja (para cremona)
        $altoVidrio  = max(0, $altoHoja - 62 - 62 - 5 - 8);        // altura del vidrio
        $areaHoja    = ($anchoVidrio / 1000) * ($altoVidrio / 1000);
        self::registrarVidrio($anchoVidrio, $altoVidrio, $hojasTotales * $cantidad, $productoVidrioId, $proveedorVidrioId);

        // Cálculo perfiles
        $addLinea(46, 2 * $cantidad, $alto + 5);
        $addLinea(46, 2 * $cantidad, $ancho + 5);
        $addLinea(47, 2 * $cantidad, $alto - 80);
        $addLinea(47, 2 * $cantidad, $ancho - 80);
        $addLinea(48, $hojasTotales * 2 * $cantidad, $altoHoja);
        $addLinea(48, $hojasTotales * 2 * $cantidad, $anchoHoja);
        $addLinea(49, $hojasTotales * 2 * $cantidad, $altoHoja - 62 - 62 - 20);
        $addLinea(49, $hojasTotales * 2 * $cantidad, $anchoHoja - 62 - 62 - 25);
        $addLinea(50, $hojasTotales * $cantidad, $alto - 54 - 54 + 16 + 5 - 7);
        $addLinea(51, 2 * $cantidad, $ancho - 54 - 54 - 1);
        $addLinea(52, $hojasTotales * 2 * $cantidad, ((($ancho - 92) / 2) + 45 - 62 - 62 - 5));
        $addLinea(52, $hojasTotales * 2 * $cantidad, $alto - 54 - 54 + 16 + 5 - 62 - 62 - 5);

        // Calcular vidrio por hoja (aplica a todas las hojas)

        $productoVidrio = $productos[$productoVidrioId];
        $costoVidrio = self::buscarCostoPorColor($productoVidrio, $colorId, $proveedorVidrioId);

        $materiales[] = [
            'producto_id' => $productoVidrio->id,
            'nombre' => $productoVidrio->nombre,
            'unidad' => 'm2',
            'cantidad' => round($areaHoja * $hojasTotales, 3) * $cantidad,
            'costo_unitario' => round($costoVidrio),
            'costo_total' => round($costoVidrio * $areaHoja * $hojasTotales) * $cantidad,
            'proveedor' => self::buscarNombreProveedor($productoVidrio, null, $proveedorVidrioId),
        ];

        // Carros por hoja móvil
        $pesoVidrioM2 = $productoVidrio->peso_por_metro ?? 0.2;
        $pesoPerfil = $productos[48]->peso_por_metro * ($altoVidrio / 1000);
        $pesoRefuerzo = $productos[49]->peso_por_metro * ($altoVidrio / 1000);
        $pesoVidrio = $pesoVidrioM2 * $areaHoja;
        $pesoHoja = $pesoPerfil + $pesoRefuerzo + $pesoVidrio;

        $carroId = $pesoHoja <= 30 ? 65 : ($pesoHoja <= 60 ? 66 : 67);
        $carro = $productos[$carroId];
        $costoCarro = self::buscarCostoPorColor($carro, $colorId);
        $materiales[] = [
            'producto_id' => $carro->id,
            'nombre' => $carro->nombre,
            'unidad' => 'unidad',
            'cantidad' => $hojasMoviles * 2 * $cantidad,
            'costo_unitario' => round($costoCarro),
            'costo_total' => round($costoCarro * $hojasMoviles * 2 * $cantidad),
            'proveedor' => $carro->coloresPorProveedor->first()?->proveedor?->nombre ?? 'N/A',
        ];

        // Cremona por hoja móvil
        $cremonaId = 55;
        if ($altoHoja >= 400) $cremonaId = 56;
        if ($altoHoja >= 540) $cremonaId = 57;
        if ($altoHoja >= 740) $cremonaId = 58;
        if ($altoHoja >= 1000) $cremonaId = 59;
        if ($altoHoja >= 1200) $cremonaId = 60;
        if ($altoHoja >= 1400) $cremonaId = 61;
        if ($altoHoja >= 1600) $cremonaId = 62;
        if ($altoHoja >= 1800) $cremonaId = 63;
        if ($altoHoja >= 2000) $cremonaId = 64;

        $cremona = $productos[$cremonaId];
        $costoCremona = self::buscarCostoPorColor($cremona, $colorId);
        $materiales[] = [
            'producto_id' => $cremona->id,
            'nombre' => $cremona->nombre,
            'unidad' => 'unidad',
            'cantidad' => $hojasMoviles * $cantidad,
            'costo_unitario' => round($costoCremona),
            'costo_total' => round($costoCremona * $hojasMoviles * $cantidad),
            'proveedor' => $cremona->coloresPorProveedor->first()?->proveedor?->nombre ?? 'N/A',
        ];

        // Manilla por hoja móvil
        $manilla = $productos[68];
        $costoManilla = self::buscarCostoPorColor($manilla, $colorId);
        $materiales[] = [
            'producto_id' => $manilla->id,
            'nombre' => $manilla->nombre,
            'unidad' => 'unidad',
            'cantidad' => $hojasMoviles * $cantidad,
            'costo_unitario' => round($costoManilla),
            'costo_total' => round($costoManilla * $hojasMoviles * $cantidad),
            'proveedor' => $manilla->coloresPorProveedor->first()?->proveedor?->nombre ?? 'N/A',
        ];

        // ─── Herrajes adicionales ────────────────────────────────────────────────
        $addAcc = function (int $id, float $qtd, string $unidad = 'unidad') use (&$materiales, $productos, $colorId, $cantidad) {
            $prod  = $productos[$id];
            $costo = self::buscarCostoPorColor($prod, $colorId);
            $materiales[] = [
                'producto_id'    => $prod->id,
                'nombre'         => $prod->nombre,
                'unidad'         => $unidad,
                'cantidad'       => round($qtd * $cantidad, 3),
                'costo_unitario' => round($costo),
                'costo_total'    => round($costo * $qtd * $cantidad),
                'proveedor'      => self::buscarNombreProveedor($prod, $colorId),
            ];
        };

        $addAccNC = function (int $id, float $qtd, string $unidad = 'unidad') use (&$materiales, $productos, $cantidad) {
            $prod  = $productos[$id];
            $costo = self::buscarCostoPorColor($prod, null);
            $materiales[] = [
                'producto_id'    => $prod->id,
                'nombre'         => $prod->nombre,
                'unidad'         => $unidad,
                'cantidad'       => round($qtd * $cantidad, 3),
                'costo_unitario' => round($costo),
                'costo_total'    => round($costo * $qtd * $cantidad),
                'proveedor'      => self::buscarNombreProveedor($prod, null),
            ];
        };

        // ── Con color ──────────────────────────────────────────────────────────
        // Tope Estanco Corredera S70 (id=201): 2 por ventana
        $addAcc(201, 2);

        // Tapa Desague (id=43): 2 si ancho≤800, 3 si ≤1500, 4 si >1500
        $qtdTapaDesague = $ancho <= 800 ? 2 : ($ancho <= 1500 ? 3 : 4);
        $addAcc(43, $qtdTapaDesague);

        // Silicona Neutra (id=44): (((ancho*alto)/10000)*2*0.7)/300
        $qtdSilicona = ((($ancho * $alto) / 10000) * 2 * 0.7) / 300;
        $addAcc(44, $qtdSilicona);

        // ── Sin color ──────────────────────────────────────────────────────────
        // Tornillos AMO III 80 (id=206): ((alto*2)/500) + ((ancho*2)/500)
        $qtdTornillosAmo = round(($alto * 2 / 500) + ($ancho * 2 / 500));
        $addAccNC(206, $qtdTornillosAmo);

        // Tapa Tornillo AMO III (id=42): misma cantidad que Tornillos AMO III — con color
        $addAcc(42, $qtdTornillosAmo);

        // Seguro antielevación (id=207): 1 por hoja móvil
        $qtdSeguroAnti = $hojasMoviles;
        $addAccNC(207, $qtdSeguroAnti);

        // Tope Amortiguador 13mm (id=203): 2 por hoja móvil
        $addAccNC(203, $hojasMoviles * 2);

        // Felpa 7x6 (id=209): ((alto*6)+(ancho*8))/1000 metros
        $qtdFelpa = (($alto * 6) + ($ancho * 8)) / 1000;
        $addAccNC(209, $qtdFelpa, 'm');

        // Puente de acristalar corredera (id=210): 12
        $addAccNC(210, 12);

        // Calzos (ids 37/38/39): 12 cada uno
        $addAccNC(37, 12);
        $addAccNC(38, 12);
        $addAccNC(39, 12);

        // Cerradero Corredera (id=200): 2/3/4 cerraderos por hoja móvil según cremona
        $cerraderosPorHoja = in_array($cremonaId, [55, 56, 57, 58]) ? 2
            : (in_array($cremonaId, [59, 60, 61, 62]) ? 3 : 4);
        $qtdCerraderos = $cerraderosPorHoja * $hojasMoviles;
        $addAccNC(200, $qtdCerraderos);

        // Tornillo para cerradero (id=242): (cerraderos*2) + (seguros antielevación*2)
        $qtdTornillosCerradero = ($qtdCerraderos * 2) + ($qtdSeguroAnti * 2);
        $addAccNC(242, $qtdTornillosCerradero);

        // Tornillo autoperforante 3,9x25 (id=40)
        $qtdAutoPerf = round(($alto / 250) * 2 + ($ancho / 250) * 2 + ($ancho / 250) * 4 + ($alto / 250) * 2);
        $addAccNC(40, $qtdAutoPerf);

        $costoTotal = array_sum(array_column($materiales, 'costo_total'));

        return [
            'materiales' => $materiales,
            'costo_total' => round($costoTotal),
            'costo_unitario' => round($costoTotal / $cantidad),
        ];
    }

    protected static function calcularCorrederaSliding98(array $ventana): array
    {
        Log::info("🪟 Calculando Corredera Sliding 98 - Parámetros recibidos:", $ventana);
        
        $alto = $ventana['alto'];
        $ancho = $ventana['ancho'];
        $colorId = $ventana['color'];
        $productoVidrioId = $ventana['productoVidrio'];
        $proveedorVidrioId = $ventana['proveedorVidrio'];
        $tipoVidrioId = $ventana['tipoVidrio'] ?? 2; // Default termopanel
        $hojasTotales = $ventana['hojas_totales'] ?? 2;
        $hojasMoviles = $ventana['hojas_moviles'] ?? 2;
        $cantidad = $ventana['cantidad'] ?? 1;

        Log::info("🪟 Configuración Corredera Sliding 98", [
            'alto' => $alto,
            'ancho' => $ancho,
            'hojas_totales' => $hojasTotales,
            'hojas_moviles' => $hojasMoviles,
            'tipo_vidrio' => $tipoVidrioId,
            'cantidad' => $cantidad
        ]);

        // ✅ IDs específicos para Corredera Sliding 98 (según tabla)
        $junquilloId = $tipoVidrioId == 1 ? 45 : 35; // Monolítico (45) o Termopanel (35)
        
        $productoIds = [
            46, 47,                                   // marco doble riel, refuerzo marco
            146, 145, 147,                            // hoja 98, refuerzo hoja 98, traslapo 98
            50, 51,                                   // riel, hoja inferior
            $junquilloId,                             // junquillo mono/termo
            55, 56, 57, 58, 59, 60, 61, 62, 63, 64,  // cremonas
            65, 66, 67,                               // carros
            68,                                       // manilla
            // Herrajes con color
            201, 43, 42, 44,
            // Herrajes sin color
            207, 206, 203, 209, 210,
            37, 38, 39, 200, 242, 40,
            $productoVidrioId,
        ];

        $productos = Producto::with(['coloresPorProveedor.proveedor'])
            ->whereIn('id', $productoIds)
            ->get()
            ->keyBy('id');

        $materiales = [];

        // Helper function para agregar líneas
        $addLinea = function ($id, $cantidad, $largoMm) use (&$materiales, $productos, $colorId) {
            $producto = $productos[$id];
            $largoMt = $largoMm / 1000;
            $costoBarra = self::buscarCostoPorColor($producto, $colorId);
            $costoPorMetro = $producto->largo_total > 0 ? $costoBarra / $producto->largo_total : 0;
            $costoTotal = $cantidad * $largoMt * $costoPorMetro;
            $materiales[] = [
                'producto_id' => $producto->id,
                'nombre' => $producto->nombre,
                'unidad' => 'm',
                'cantidad' => round($cantidad * $largoMt, 3),
                'costo_unitario' => round($costoPorMetro),
                'costo_total' => round($costoTotal),
                'proveedor' => self::buscarNombreProveedor($producto, $colorId),
            ];
        };

        // Dimensiones de hoja y vidrio
        $anchoHoja   = ($ancho - 108 + 16) / 2 + 54;          // ancho de la hoja
        $anchoVidrio = max(0, $anchoHoja - 80 - 80 - 5 - 8);   // ancho del vidrio
        $altoHoja    = $alto - 54 - 54 + 16 + 5;               // altura de la hoja (para cremona)
        $altoVidrio  = max(0, $altoHoja - 80 - 80 - 5 - 8);    // altura del vidrio
        $areaHoja    = ($anchoVidrio / 1000) * ($altoVidrio / 1000);
        self::registrarVidrio($anchoVidrio, $altoVidrio, $hojasTotales * $cantidad, $productoVidrioId, $proveedorVidrioId);

        // ✅ Cálculo perfiles según tabla - MISMAS FÓRMULAS pero con IDs nuevos

        // Marco doble riel corredera (ID 46) - igual que original
        $addLinea(46, 2 * $cantidad, $ancho + 5);
        $addLinea(46, 2 * $cantidad, $alto + 5);

        // Refuerzo marco corredera (ID 47) - igual que original
        $addLinea(47, 2 * $cantidad, $ancho + 5 - 85);
        $addLinea(47, 2 * $cantidad, $alto + 5 - 85);

        // ✅ NUEVO: Hoja corredera 98 (ID 146)
        $addLinea(146, 4 * $cantidad, $anchoHoja);
        $addLinea(146, 4 * $cantidad, $altoHoja);

        // ✅ NUEVO: Refuerzo hoja corredera 98 (ID 145)
        $addLinea(145, 4 * $cantidad, $anchoHoja - 80 - 80 - 25);
        $addLinea(145, 4 * $cantidad, $altoHoja - 80 - 80 - 25);

        // Hoja corredera 98 (ID 50)
        $addLinea(50, $hojasTotales * $cantidad, $altoHoja - 7);

        // Riel de aluminio (ID 51)
        $addLinea(51, 2 * $cantidad, $ancho - 54 - 54 - 1);

        // ✅ NUEVO: Traslapo corredera 98 (ID 147)
        $addLinea(147, 2 * $cantidad, $ancho - 54 - 54 + 16 + 5);

        // Junquillo según tipo vidrio
        $addLinea($junquilloId, 4 * $cantidad, $anchoHoja - 80 - 80 - 5);
        $addLinea($junquilloId, 4 * $cantidad, $altoHoja - 80 - 80 - 5);

        // ✅ Calcular vidrio por hoja - FÓRMULA ESPECÍFICA según tabla
        $productoVidrio = $productos[$productoVidrioId];
        $costoVidrio = self::buscarCostoPorColor($productoVidrio, $colorId, $proveedorVidrioId);

        $materiales[] = [
            'producto_id' => $productoVidrio->id,
            'nombre' => $productoVidrio->nombre,
            'unidad' => 'm2',
            'cantidad' => round($areaHoja * $hojasTotales, 3) * $cantidad,
            'costo_unitario' => round($costoVidrio),
            'costo_total' => round($costoVidrio * $areaHoja * $hojasTotales) * $cantidad,
            'proveedor' => self::buscarNombreProveedor($productoVidrio, null, $proveedorVidrioId),
        ];

        // ✅ HARDWARE - Igual que Corredera Sliding original

        // Carros por hoja móvil (según peso)
        $pesoVidrioM2 = $productoVidrio->peso_por_metro ?? 0.2;
        $pesoPerfil   = $productos[146]->peso_por_metro * ($altoVidrio / 1000);
        $pesoRefuerzo = $productos[145]->peso_por_metro * ($altoVidrio / 1000);
        $pesoVidrio   = $pesoVidrioM2 * $areaHoja;
        $pesoHoja     = $pesoPerfil + $pesoRefuerzo + $pesoVidrio;

        $carroId = $pesoHoja <= 30 ? 65 : ($pesoHoja <= 60 ? 66 : 67);
        $carro = $productos[$carroId];
        $costoCarro = self::buscarCostoPorColor($carro, $colorId);
        $materiales[] = [
            'producto_id' => $carro->id,
            'nombre' => $carro->nombre,
            'unidad' => 'unidad',
            'cantidad' => $hojasMoviles * 2 * $cantidad,
            'costo_unitario' => round($costoCarro),
            'costo_total' => round($costoCarro * $hojasMoviles * 2 * $cantidad),
            'proveedor' => self::buscarNombreProveedor($carro, $colorId),
        ];

        // Cremona por hoja móvil (según alto de hoja)
        $cremonaId = 55;
        if ($altoHoja >= 400)  $cremonaId = 56;
        if ($altoHoja >= 540)  $cremonaId = 57;
        if ($altoHoja >= 740)  $cremonaId = 58;
        if ($altoHoja >= 1000) $cremonaId = 59;
        if ($altoHoja >= 1200) $cremonaId = 60;
        if ($altoHoja >= 1400) $cremonaId = 61;
        if ($altoHoja >= 1600) $cremonaId = 62;
        if ($altoHoja >= 1800) $cremonaId = 63;
        if ($altoHoja >= 2000) $cremonaId = 64;

        $cremona = $productos[$cremonaId];
        $costoCremona = self::buscarCostoPorColor($cremona, $colorId);
        $materiales[] = [
            'producto_id' => $cremona->id,
            'nombre' => $cremona->nombre,
            'unidad' => 'unidad',
            'cantidad' => $hojasMoviles * $cantidad,
            'costo_unitario' => round($costoCremona),
            'costo_total' => round($costoCremona * $hojasMoviles * $cantidad),
            'proveedor' => self::buscarNombreProveedor($cremona, $colorId),
        ];

        // Manilla por hoja móvil
        $manilla = $productos[68];
        $costoManilla = self::buscarCostoPorColor($manilla, $colorId);
        $materiales[] = [
            'producto_id' => $manilla->id,
            'nombre' => $manilla->nombre,
            'unidad' => 'unidad',
            'cantidad' => $hojasMoviles * $cantidad,
            'costo_unitario' => round($costoManilla),
            'costo_total' => round($costoManilla * $hojasMoviles * $cantidad),
            'proveedor' => self::buscarNombreProveedor($manilla, $colorId),
        ];

        // ─── Herrajes adicionales ────────────────────────────────────────────────
        $addAcc = function (int $id, float $qtd, string $unidad = 'unidad') use (&$materiales, $productos, $colorId, $cantidad) {
            $prod  = $productos[$id];
            $costo = self::buscarCostoPorColor($prod, $colorId);
            $materiales[] = [
                'producto_id'    => $prod->id,
                'nombre'         => $prod->nombre,
                'unidad'         => $unidad,
                'cantidad'       => round($qtd * $cantidad, 3),
                'costo_unitario' => round($costo),
                'costo_total'    => round($costo * $qtd * $cantidad),
                'proveedor'      => self::buscarNombreProveedor($prod, $colorId),
            ];
        };

        $addAccNC = function (int $id, float $qtd, string $unidad = 'unidad') use (&$materiales, $productos, $cantidad) {
            $prod  = $productos[$id];
            $costo = self::buscarCostoPorColor($prod, null);
            $materiales[] = [
                'producto_id'    => $prod->id,
                'nombre'         => $prod->nombre,
                'unidad'         => $unidad,
                'cantidad'       => round($qtd * $cantidad, 3),
                'costo_unitario' => round($costo),
                'costo_total'    => round($costo * $qtd * $cantidad),
                'proveedor'      => self::buscarNombreProveedor($prod, null),
            ];
        };

        // ── Con color ──────────────────────────────────────────────────────────
        $addAcc(201, 2);
        $qtdTapaDesague = $ancho <= 800 ? 2 : ($ancho <= 1500 ? 3 : 4);
        $addAcc(43, $qtdTapaDesague);
        $qtdSilicona = ((($ancho * $alto) / 10000) * 2 * 0.7) / 300;
        $addAcc(44, $qtdSilicona);

        // ── Sin color ──────────────────────────────────────────────────────────
        $qtdTornillosAmo = round(($alto * 2 / 500) + ($ancho * 2 / 500));
        $addAccNC(206, $qtdTornillosAmo);
        $addAcc(42, $qtdTornillosAmo);

        $qtdSeguroAnti = $hojasMoviles;
        $addAccNC(207, $qtdSeguroAnti);
        $addAccNC(203, $hojasMoviles * 2);

        $qtdFelpa = (($alto * 6) + ($ancho * 8)) / 1000;
        $addAccNC(209, $qtdFelpa, 'm');

        $addAccNC(210, 12);
        $addAccNC(37, 12);
        $addAccNC(38, 12);
        $addAccNC(39, 12);

        $cerraderosPorHoja = in_array($cremonaId, [55, 56, 57, 58]) ? 2
            : (in_array($cremonaId, [59, 60, 61, 62]) ? 3 : 4);
        $qtdCerraderos = $cerraderosPorHoja * $hojasMoviles;
        $addAccNC(200, $qtdCerraderos);

        $addAccNC(242, ($qtdCerraderos * 2) + ($qtdSeguroAnti * 2));

        $qtdAutoPerf = round(($alto / 250) * 2 + ($ancho / 250) * 2 + ($ancho / 250) * 4 + ($alto / 250) * 2);
        $addAccNC(40, $qtdAutoPerf);

        $costoTotal = array_sum(array_column($materiales, 'costo_total'));
        $costoUnitario = $cantidad > 0 ? $costoTotal / $cantidad : 0;

        Log::info("💰 Corredera Sliding 98 calculada", [
            'costo_total' => $costoTotal,
            'costo_unitario' => $costoUnitario,
            'hojas_totales' => $hojasTotales,
            'hojas_moviles' => $hojasMoviles,
            'area_vidrio_total' => $areaHoja * $hojasTotales,
            'peso_hoja' => $pesoHoja,
            'carro_usado' => $carroId,
            'cremona_usada' => $cremonaId,
            'diferencias' => 'IDs 146, 145, 147 vs originales 48, 49, 52'
        ]);

        return [
            'materiales' => $materiales,
            'costo_total' => round($costoTotal),
            'costo_unitario' => round($costoUnitario),
        ];
    }


    protected static function calcularPuertaS60(array $ventana): array
    {
        Log::info("🚪 Calculando Puerta S60 - Parámetros recibidos:", $ventana);

        $alto = $ventana['alto'];
        $ancho = $ventana['ancho'];
        $colorId = $ventana['color'];
        $productoVidrioId = $ventana['productoVidrio'];
        $proveedorVidrioId = $ventana['proveedorVidrio'];
        $tipoVidrioId = $ventana['tipoVidrio'] ?? 2; // Default termopanel
        $cantidad = $ventana['cantidad'] ?? 1;

        // ✅ Parámetros específicos de puerta
        $direccionApertura = $ventana['direccionApertura'] ?? 'exterior';
        $pasoLibre = $ventana['pasoLibre'] ?? false; // true = sin perfil inferior

        Log::info("🚪 Configuración Puerta S60", [
            'direccion' => $direccionApertura,
            'pasoLibre' => $pasoLibre,
            'tipoVidrio' => $tipoVidrioId,
            'alto' => $alto,
            'ancho' => $ancho,
            'cantidad' => $cantidad
        ]);

        if ($direccionApertura === 'exterior') {
            return self::calcularPuertaExterior($ventana, $pasoLibre, $tipoVidrioId);
        } else {
            return self::calcularPuertaInterior($ventana, $pasoLibre, $tipoVidrioId);
        }
    }

    // ✅ APERTURA EXTERIOR - Agregar lógica paso libre
    protected static function calcularPuertaExterior(array $ventana, bool $pasoLibre, int $tipoVidrioId): array
    {
        $alto = $ventana['alto'];
        $ancho = $ventana['ancho'];
        $colorId = $ventana['color'];
        $productoVidrioId = $ventana['productoVidrio'];
        $proveedorVidrioId = $ventana['proveedorVidrio'];
        $cantidad = $ventana['cantidad'] ?? 1;

        Log::info("🔧 Puerta EXTERIOR", [
            'paso_libre' => $pasoLibre,
            'tipo_vidrio' => $tipoVidrioId
        ]);

        // ✅ IDs según la imagen para APERTURA EXTERIOR
        $perfilIds = [
            32,  // Marco FIJO S60
            135, // Hoja puerta exterior
            34,  // Ref. box marco fijo
            137, // Ref. puerta 1,5
            $tipoVidrioId == 1 ? 45 : 35, // Junquillo dinámico
            $productoVidrioId, // vidrio
            141, // Manilla
            140, // Bisagras
            138, 139, // Cremonas
            144, // Cilindro
            40, 41, 42, 43, 44, // tornillos, silicona, tapas
            248, 242, 249, // cerraderos y tornillo cerradero
            36, 37, 38, 39, // puente abatible y calzos
        ];

        $productos = Producto::with(['coloresPorProveedor.proveedor'])
            ->whereIn('id', $perfilIds)
            ->get()
            ->keyBy('id');

        $materiales = [];

        // ✅ DIFERENCIA CLAVE: Cantidad de marcos según paso libre
        $cantidadMarcoAncho = $pasoLibre ? 1 : 2; // ✅ Paso libre = 1, Paso cerrado = 2

        // Marco FIJO S60 (ID 32)
        $materiales[] = self::crearLinea($productos[32], $cantidadMarcoAncho * $cantidad, $ancho + 5, $colorId);
        $materiales[] = self::crearLinea($productos[32], 2 * $cantidad, $alto + 5, $colorId); // Alto siempre 2

        // Hoja puerta exterior (ID 135)
        $materiales[] = self::crearLinea($productos[135], 2 * $cantidad, $ancho - 48 - 48 + 16 + 5, $colorId);
        $materiales[] = self::crearLinea($productos[135], 2 * $cantidad, $alto - 48 - 48 + 16 + 5, $colorId); // Alto siempre 2

        // Ref. box marco fijo (ID 34)
        $materiales[] = self::crearLinea($productos[34], $cantidadMarcoAncho * $cantidad, $ancho - 48 - 48 - 20, $colorId);
        $materiales[] = self::crearLinea($productos[34], 2 * $cantidad, $alto - 48 - 48 - 20, $colorId); // Alto siempre 2

        // Ref. puerta 1,5 (ID 137)
        $materiales[] = self::crearLinea($productos[137], 2 * $cantidad, $ancho - 48 - 48 + 16 - 93.75 - 93.75 - 20, $colorId);
        $materiales[] = self::crearLinea($productos[137], 2 * $cantidad, $alto - 48 - 48 + 16 - 93.75 - 93.75 - 20, $colorId); // Alto siempre 2

        // ✅ Junquillo según tipo vidrio
        $junquilloId = $tipoVidrioId == 1 ? 45 : 35; // Monolítico o Termopanel
        $materiales[] = self::crearLinea($productos[$junquilloId], 2 * $cantidad, $ancho - 48 - 48 + 16 - 93.75 - 93.75, $colorId);
        $materiales[] = self::crearLinea($productos[$junquilloId], 2 * $cantidad, $alto - 48 - 48 + 16 - 93.75 - 93.75, $colorId); // Alto siempre 2

        // Cálculo vidrio exterior (descuento según paso libre)
        $anchoVidrio = max(0, $ancho - 276);
        $altoVidrio  = max(0, $pasoLibre ? $alto - 238 : $alto - 276);
        $areaVidrio  = ($anchoVidrio / 1000) * ($altoVidrio / 1000);
        self::registrarVidrio($anchoVidrio, $altoVidrio, $cantidad, $productoVidrioId, $proveedorVidrioId);

        $productoVidrio = $productos[$productoVidrioId];
        $costoVidrio = self::buscarCostoPorColor($productoVidrio, $colorId, $proveedorVidrioId);
        $materiales[] = [
            'producto_id' => $productoVidrio->id,
            'nombre' => $productoVidrio->nombre,
            'unidad' => 'm2',
            'cantidad' => round($areaVidrio * $cantidad, 3),
            'costo_unitario' => round($costoVidrio),
            'costo_total' => round($costoVidrio * $areaVidrio * $cantidad),
            'proveedor' => self::buscarNombreProveedor($productoVidrio, $colorId, $proveedorVidrioId),
        ];

        // ✅ HARDWARE ESPECÍFICO PUERTA (igual)

        // Manilla (ID 141)
        $manilla = $productos[141];
        $costoManilla = self::buscarCostoPorColor($manilla, $colorId);
        $materiales[] = [
            'producto_id' => $manilla->id,
            'nombre' => $manilla->nombre,
            'unidad' => 'unidad',
            'cantidad' => $cantidad,
            'costo_unitario' => round($costoManilla),
            'costo_total' => round($costoManilla * $cantidad),
            'proveedor' => self::buscarNombreProveedor($manilla, $colorId),
        ];

        // Bisagras (ID 140) - cantidad según alto
        $cantidadBisagras = $alto <= 2250 ? 4 : 5;
        $bisagras = $productos[140];
        $costoBisagras = self::buscarCostoPorColor($bisagras, $colorId);
        $materiales[] = [
            'producto_id' => $bisagras->id,
            'nombre' => $bisagras->nombre,
            'unidad' => 'unidad',
            'cantidad' => $cantidadBisagras * $cantidad,
            'costo_unitario' => round($costoBisagras),
            'costo_total' => round($costoBisagras * $cantidadBisagras * $cantidad),
            'proveedor' => self::buscarNombreProveedor($bisagras, $colorId),
        ];

        // Cremona según alto
        $cremonaId = $alto < 2120 ? 138 : 139; // 138 = cremona 1800, 139 = cremona 2000
        $cremona = $productos[$cremonaId];
        $costoCremona = self::buscarCostoPorColor($cremona, $colorId);
        $materiales[] = [
            'producto_id' => $cremona->id,
            'nombre' => $cremona->nombre,
            'unidad' => 'unidad',
            'cantidad' => $cantidad,
            'costo_unitario' => round($costoCremona),
            'costo_total' => round($costoCremona * $cantidad),
            'proveedor' => self::buscarNombreProveedor($cremona, $colorId),
        ];

        // Cilindro (ID 144)
        $cilindro = $productos[144];
        $costoCilindro = self::buscarCostoPorColor($cilindro, $colorId);
        $materiales[] = [
            'producto_id' => $cilindro->id,
            'nombre' => $cilindro->nombre,
            'unidad' => 'unidad',
            'cantidad' => $cantidad,
            'costo_unitario' => round($costoCilindro),
            'costo_total' => round($costoCilindro * $cantidad),
            'proveedor' => self::buscarNombreProveedor($cilindro, $colorId),
        ];

        // Cerradero 13mm (id=248): 4 por puerta
        $qtdCerraderos = 4 * $cantidad;
        $costoCerradero = self::buscarCostoPorColor($productos[248], null);
        $materiales[] = [
            'producto_id'    => $productos[248]->id,
            'nombre'         => $productos[248]->nombre,
            'unidad'         => 'unidad',
            'cantidad'       => $qtdCerraderos,
            'costo_unitario' => round($costoCerradero),
            'costo_total'    => round($costoCerradero * $qtdCerraderos),
            'proveedor'      => self::buscarNombreProveedor($productos[248], null),
        ];

        // Cerradero central (id=249): 1 por puerta
        $costoCerraderoCentral = self::buscarCostoPorColor($productos[249], null);
        $materiales[] = [
            'producto_id'    => $productos[249]->id,
            'nombre'         => $productos[249]->nombre,
            'unidad'         => 'unidad',
            'cantidad'       => $cantidad,
            'costo_unitario' => round($costoCerraderoCentral),
            'costo_total'    => round($costoCerraderoCentral * $cantidad),
            'proveedor'      => self::buscarNombreProveedor($productos[249], null),
        ];

        // Tornillo cerradero 4,2x45 (id=242): 2 por cerradero (4 cerraderos + 1 central = 5 × 2 = 10)
        $qtdTornillosCerradero = (4 + 1) * 2 * $cantidad;
        $costoTornilloCerradero = self::buscarCostoPorColor($productos[242], null);
        $materiales[] = [
            'producto_id'    => $productos[242]->id,
            'nombre'         => $productos[242]->nombre,
            'unidad'         => 'unidad',
            'cantidad'       => $qtdTornillosCerradero,
            'costo_unitario' => round($costoTornilloCerradero),
            'costo_total'    => round($costoTornilloCerradero * $qtdTornillosCerradero),
            'proveedor'      => self::buscarNombreProveedor($productos[242], null),
        ];

        // Puente de acristalar abatible (ID 36): 6 unidades
        $costoPuente = self::buscarCostoPorColor($productos[36], null);
        $materiales[] = [
            'producto_id'    => $productos[36]->id,
            'nombre'         => $productos[36]->nombre,
            'unidad'         => 'unidad',
            'cantidad'       => 6 * $cantidad,
            'costo_unitario' => round($costoPuente),
            'costo_total'    => round($costoPuente * 6 * $cantidad),
            'proveedor'      => self::buscarNombreProveedor($productos[36], null),
        ];

        // Calzos (IDs 37/38/39): 12 unidades cada uno
        foreach ([37, 38, 39] as $idCalzo) {
            $costoCalzo = self::buscarCostoPorColor($productos[$idCalzo], null);
            $materiales[] = [
                'producto_id'    => $productos[$idCalzo]->id,
                'nombre'         => $productos[$idCalzo]->nombre,
                'unidad'         => 'unidad',
                'cantidad'       => 12 * $cantidad,
                'costo_unitario' => round($costoCalzo),
                'costo_total'    => round($costoCalzo * 12 * $cantidad),
                'proveedor'      => self::buscarNombreProveedor($productos[$idCalzo], null),
            ];
        }

        // ✅ Herrajes universales
        $materiales[] = self::crearHerraje($productos[44], $alto, $ancho, ceil((((($alto * $ancho) / 10000) * 2) * 0.7) / 300 + 1) * $cantidad, $colorId);
        $materiales[] = self::crearHerraje($productos[40], $alto, $ancho, ceil((($alto / 125) * 2 + ($ancho / 125) * 2) * $cantidad), $colorId);
        $materiales[] = self::crearHerraje($productos[41], $alto, $ancho, ceil((($alto * 2) / 500 + ($ancho * 2) / 500) * $cantidad), $colorId);
        $materiales[] = self::crearHerraje($productos[42], $alto, $ancho, ceil((($alto * 2) / 500 + ($ancho * 2) / 500) * $cantidad), $colorId);
        $materiales[] = self::crearHerraje($productos[43], $alto, $ancho, self::calcularCantidadTapaDesague($ancho) * $cantidad, $colorId);

        $costoTotal = array_sum(array_column($materiales, 'costo_total'));
        $costoUnitario = $cantidad > 0 ? $costoTotal / $cantidad : 0;

        Log::info("💰 Puerta EXTERIOR calculada", [
            'costo_total' => $costoTotal,
            'paso_libre' => $pasoLibre,
            'cantidad_marcos_ancho' => $cantidadMarcoAncho,
            'cantidad_bisagras' => $cantidadBisagras,
            'cremona_usada' => $cremonaId,
            'junquillo_usado' => $junquilloId
        ]);

        return [
            'materiales' => $materiales,
            'costo_total' => round($costoTotal),
            'costo_unitario' => round($costoUnitario),
        ];
    }

    // ✅ APERTURA INTERIOR - Agregar lógica paso libre
    protected static function calcularPuertaInterior(array $ventana, bool $pasoLibre, int $tipoVidrioId): array
    {
        $alto = $ventana['alto'];
        $ancho = $ventana['ancho'];
        $colorId = $ventana['color'];
        $productoVidrioId = $ventana['productoVidrio'];
        $proveedorVidrioId = $ventana['proveedorVidrio'];
        $cantidad = $ventana['cantidad'] ?? 1;

        Log::info("🔧 Puerta INTERIOR", [
            'paso_libre' => $pasoLibre,
            'tipo_vidrio' => $tipoVidrioId
        ]);

        // ✅ IDs según la tabla para APERTURA INTERIOR
        $perfilIds = [
            32,  // Marco FIJO S60
            136, // Hoja puerta interior
            34,  // Ref. box marco fijo
            137, // Ref. puerta 1,5
            $tipoVidrioId == 1 ? 45 : 35, // Junquillo dinámico
            $productoVidrioId, // vidrio
            141, // Manilla
            140, // Bisagras
            138, 139, // Cremonas
            144, // Cilindro
            40, 41, 42, 43, 44, // tornillos, silicona, tapas
            248, 242, 249, // cerraderos y tornillo cerradero
            36, 37, 38, 39, // puente abatible y calzos
        ];

        $productos = Producto::with(['coloresPorProveedor.proveedor'])
            ->whereIn('id', $perfilIds)
            ->get()
            ->keyBy('id');

        $materiales = [];

        // ✅ DIFERENCIA CLAVE: Cantidad de marcos según paso libre
        $cantidadMarcoAncho = $pasoLibre ? 1 : 2; // ✅ Paso libre = 1, Paso cerrado = 2

        // Marco FIJO S60 (ID 32) - igual que exterior
        $materiales[] = self::crearLinea($productos[32], $cantidadMarcoAncho * $cantidad, $ancho + 5, $colorId);
        $materiales[] = self::crearLinea($productos[32], 2 * $cantidad, $alto + 5, $colorId); // Alto siempre 2

        // ✅ DIFERENCIA: Hoja puerta interior (ID 136) en lugar de 135
        $materiales[] = self::crearLinea($productos[136], 2 * $cantidad, $ancho - 48 - 48 + 21, $colorId);
        $materiales[] = self::crearLinea($productos[136], 2 * $cantidad, $alto - 48 - 48 + 16 + 5, $colorId); // Alto siempre 2

        // Ref. box marco fijo (ID 34) - igual que exterior
        $materiales[] = self::crearLinea($productos[34], $cantidadMarcoAncho * $cantidad, $ancho - 48 - 48 - 20, $colorId);
        $materiales[] = self::crearLinea($productos[34], 2 * $cantidad, $alto - 48 - 48 - 20, $colorId); // Alto siempre 2

        // Ref. puerta 1,5 (ID 137) - igual que exterior
        $materiales[] = self::crearLinea($productos[137], 2 * $cantidad, $ancho - 48 - 48 + 16 - 93.75 - 93.75 - 20, $colorId);
        $materiales[] = self::crearLinea($productos[137], 2 * $cantidad, $alto - 48 - 48 + 16 - 93.75 - 93.75 - 20, $colorId); // Alto siempre 2

        // ✅ Junquillo según tipo vidrio (igual que exterior)
        $junquilloId = $tipoVidrioId == 1 ? 45 : 35; // Monolítico o Termopanel
        $materiales[] = self::crearLinea($productos[$junquilloId], 2 * $cantidad, $ancho - 48 - 48 + 16 - 93.75 - 93.75, $colorId);
        $materiales[] = self::crearLinea($productos[$junquilloId], 2 * $cantidad, $alto - 48 - 48 + 16 - 93.75 - 93.75, $colorId); // Alto siempre 2

        // Cálculo vidrio interior (descuento según paso libre)
        $anchoVidrio = max(0, $pasoLibre ? $ancho - 279 : $ancho - 277);
        $altoVidrio  = max(0, $pasoLibre ? $alto - 242  : $alto - 277);
        $areaVidrio  = ($anchoVidrio / 1000) * ($altoVidrio / 1000);
        self::registrarVidrio($anchoVidrio, $altoVidrio, $cantidad, $productoVidrioId, $proveedorVidrioId);

        $productoVidrio = $productos[$productoVidrioId];
        $costoVidrio = self::buscarCostoPorColor($productoVidrio, $colorId, $proveedorVidrioId);
        $materiales[] = [
            'producto_id' => $productoVidrio->id,
            'nombre' => $productoVidrio->nombre,
            'unidad' => 'm2',
            'cantidad' => round($areaVidrio * $cantidad, 3),
            'costo_unitario' => round($costoVidrio),
            'costo_total' => round($costoVidrio * $areaVidrio * $cantidad),
            'proveedor' => self::buscarNombreProveedor($productoVidrio, $colorId, $proveedorVidrioId),
        ];

        // ✅ HARDWARE ESPECÍFICO PUERTA (igual que exterior)

        // Manilla (ID 141)
        $manilla = $productos[141];
        $costoManilla = self::buscarCostoPorColor($manilla, $colorId);
        $materiales[] = [
            'producto_id' => $manilla->id,
            'nombre' => $manilla->nombre,
            'unidad' => 'unidad',
            'cantidad' => $cantidad,
            'costo_unitario' => round($costoManilla),
            'costo_total' => round($costoManilla * $cantidad),
            'proveedor' => self::buscarNombreProveedor($manilla, $colorId),
        ];

        // Bisagras (ID 140) - cantidad según alto
        $cantidadBisagras = $alto <= 2250 ? 4 : 5;
        $bisagras = $productos[140];
        $costoBisagras = self::buscarCostoPorColor($bisagras, $colorId);
        $materiales[] = [
            'producto_id' => $bisagras->id,
            'nombre' => $bisagras->nombre,
            'unidad' => 'unidad',
            'cantidad' => $cantidadBisagras * $cantidad,
            'costo_unitario' => round($costoBisagras),
            'costo_total' => round($costoBisagras * $cantidadBisagras * $cantidad),
            'proveedor' => self::buscarNombreProveedor($bisagras, $colorId),
        ];

        // Cremona según alto (igual que exterior)
        $cremonaId = $alto < 2120 ? 138 : 139; // 138 = cremona 1800, 139 = cremona 2000
        $cremona = $productos[$cremonaId];
        $costoCremona = self::buscarCostoPorColor($cremona, $colorId);
        $materiales[] = [
            'producto_id' => $cremona->id,
            'nombre' => $cremona->nombre,
            'unidad' => 'unidad',
            'cantidad' => $cantidad,
            'costo_unitario' => round($costoCremona),
            'costo_total' => round($costoCremona * $cantidad),
            'proveedor' => self::buscarNombreProveedor($cremona, $colorId),
        ];

        // Cilindro (ID 144)
        $cilindro = $productos[144];
        $costoCilindro = self::buscarCostoPorColor($cilindro, $colorId);
        $materiales[] = [
            'producto_id' => $cilindro->id,
            'nombre' => $cilindro->nombre,
            'unidad' => 'unidad',
            'cantidad' => $cantidad,
            'costo_unitario' => round($costoCilindro),
            'costo_total' => round($costoCilindro * $cantidad),
            'proveedor' => self::buscarNombreProveedor($cilindro, $colorId),
        ];

        // Cerradero 13mm (id=248): 4 por puerta
        $qtdCerraderos = 4 * $cantidad;
        $costoCerradero = self::buscarCostoPorColor($productos[248], null);
        $materiales[] = [
            'producto_id'    => $productos[248]->id,
            'nombre'         => $productos[248]->nombre,
            'unidad'         => 'unidad',
            'cantidad'       => $qtdCerraderos,
            'costo_unitario' => round($costoCerradero),
            'costo_total'    => round($costoCerradero * $qtdCerraderos),
            'proveedor'      => self::buscarNombreProveedor($productos[248], null),
        ];

        // Cerradero central (id=249): 1 por puerta
        $costoCerraderoCentral = self::buscarCostoPorColor($productos[249], null);
        $materiales[] = [
            'producto_id'    => $productos[249]->id,
            'nombre'         => $productos[249]->nombre,
            'unidad'         => 'unidad',
            'cantidad'       => $cantidad,
            'costo_unitario' => round($costoCerraderoCentral),
            'costo_total'    => round($costoCerraderoCentral * $cantidad),
            'proveedor'      => self::buscarNombreProveedor($productos[249], null),
        ];

        // Tornillo cerradero 4,2x45 (id=242): 2 por cerradero (4 + 1 central = 5 × 2 = 10)
        $qtdTornillosCerradero = (4 + 1) * 2 * $cantidad;
        $costoTornilloCerradero = self::buscarCostoPorColor($productos[242], null);
        $materiales[] = [
            'producto_id'    => $productos[242]->id,
            'nombre'         => $productos[242]->nombre,
            'unidad'         => 'unidad',
            'cantidad'       => $qtdTornillosCerradero,
            'costo_unitario' => round($costoTornilloCerradero),
            'costo_total'    => round($costoTornilloCerradero * $qtdTornillosCerradero),
            'proveedor'      => self::buscarNombreProveedor($productos[242], null),
        ];

        // Puente de acristalar abatible (ID 36): 6 unidades
        $costoPuente = self::buscarCostoPorColor($productos[36], null);
        $materiales[] = [
            'producto_id'    => $productos[36]->id,
            'nombre'         => $productos[36]->nombre,
            'unidad'         => 'unidad',
            'cantidad'       => 6 * $cantidad,
            'costo_unitario' => round($costoPuente),
            'costo_total'    => round($costoPuente * 6 * $cantidad),
            'proveedor'      => self::buscarNombreProveedor($productos[36], null),
        ];

        // Calzos (IDs 37/38/39): 12 unidades cada uno
        foreach ([37, 38, 39] as $idCalzo) {
            $costoCalzo = self::buscarCostoPorColor($productos[$idCalzo], null);
            $materiales[] = [
                'producto_id'    => $productos[$idCalzo]->id,
                'nombre'         => $productos[$idCalzo]->nombre,
                'unidad'         => 'unidad',
                'cantidad'       => 12 * $cantidad,
                'costo_unitario' => round($costoCalzo),
                'costo_total'    => round($costoCalzo * 12 * $cantidad),
                'proveedor'      => self::buscarNombreProveedor($productos[$idCalzo], null),
            ];
        }

        // ✅ Herrajes universales
        $materiales[] = self::crearHerraje($productos[44], $alto, $ancho, ceil((((($alto * $ancho) / 10000) * 2) * 0.7) / 300 + 1) * $cantidad, $colorId);
        $materiales[] = self::crearHerraje($productos[40], $alto, $ancho, ceil((($alto / 125) * 2 + ($ancho / 125) * 2) * $cantidad), $colorId);
        $materiales[] = self::crearHerraje($productos[41], $alto, $ancho, ceil((($alto * 2) / 500 + ($ancho * 2) / 500) * $cantidad), $colorId);
        $materiales[] = self::crearHerraje($productos[42], $alto, $ancho, ceil((($alto * 2) / 500 + ($ancho * 2) / 500) * $cantidad), $colorId);
        $materiales[] = self::crearHerraje($productos[43], $alto, $ancho, self::calcularCantidadTapaDesague($ancho) * $cantidad, $colorId);

        $costoTotal = array_sum(array_column($materiales, 'costo_total'));
        $costoUnitario = $cantidad > 0 ? $costoTotal / $cantidad : 0;

        Log::info("💰 Puerta INTERIOR calculada", [
            'costo_total' => $costoTotal,
            'paso_libre' => $pasoLibre,
            'cantidad_marcos_ancho' => $cantidadMarcoAncho,
            'cantidad_bisagras' => $cantidadBisagras,
            'cremona_usada' => $cremonaId,
            'junquillo_usado' => $junquilloId,
            'diferencia_con_exterior' => 'Perfil hoja ID 136 vs 135'
        ]);

        return [
            'materiales' => $materiales,
            'costo_total' => round($costoTotal),
            'costo_unitario' => round($costoUnitario),
        ];
    }


    protected static function calcularPuerta2HojasS60(array $ventana): array
    {
        Log::info("🚪🚪 Calculando Puerta 2 Hojas S60 - Parámetros recibidos:", $ventana);

        $alto = $ventana['alto'];
        $ancho = $ventana['ancho'];
        $colorId = $ventana['color'];
        $productoVidrioId = $ventana['productoVidrio'];
        $proveedorVidrioId = $ventana['proveedorVidrio'];
        $tipoVidrioId = $ventana['tipoVidrio'] ?? 2; // Default termopanel
        $cantidad = $ventana['cantidad'] ?? 1;

        // ✅ Parámetros específicos de puerta 2 hojas
        $direccionApertura = $ventana['direccionApertura'] ?? 'exterior';
        $pasoLibre = $ventana['pasoLibre'] ?? false; // true = sin perfil inferior
        $hojaActiva = $ventana['hojaActiva'] ?? 'izquierda'; // ¿cuál hoja tiene manilla?

        Log::info("🚪🚪 Configuración Puerta 2 Hojas S60", [
            'direccion' => $direccionApertura,
            'pasoLibre' => $pasoLibre,
            'hojaActiva' => $hojaActiva,
            'tipoVidrio' => $tipoVidrioId,
            'alto' => $alto,
            'ancho' => $ancho,
            'cantidad' => $cantidad
        ]);

        if ($direccionApertura === 'exterior') {
            return self::calcularPuerta2HojasExterior($ventana, $pasoLibre, $tipoVidrioId, $hojaActiva);
        } else {
            return self::calcularPuerta2HojasInterior($ventana, $pasoLibre, $tipoVidrioId, $hojaActiva);
        }
    }


    // ✅ APERTURA EXTERIOR 2 HOJAS - Completar con nuevos IDs
    protected static function calcularPuerta2HojasExterior(array $ventana, bool $pasoLibre, int $tipoVidrioId, string $hojaActiva): array
    {
        $alto = $ventana['alto'];
        $ancho = $ventana['ancho'];
        $colorId = $ventana['color'];
        $productoVidrioId = $ventana['productoVidrio'];
        $proveedorVidrioId = $ventana['proveedorVidrio'];
        $cantidad = $ventana['cantidad'] ?? 1;

        Log::info("🔧 Puerta 2 Hojas EXTERIOR", [
            'paso_libre' => $pasoLibre,
            'tipo_vidrio' => $tipoVidrioId,
            'hoja_activa' => $hojaActiva
        ]);

        // ✅ IDs actualizados para APERTURA EXTERIOR 2 HOJAS
        $perfilIds = [
            32,  // Marco FIJO S60
            135, // Hoja puerta exterior
            34,  // Ref. box marco fijo
            137, // Ref. puerta 1,5
            142, // Perfil inversor/poste (entre las 2 hojas)
            $tipoVidrioId == 1 ? 45 : 35, // Junquillo dinámico
            $productoVidrioId, // vidrio
            141, // Manilla (hoja activa)
            140, // Bisagras
            138, 139, // Cremonas
            143, // Picaporte
            144, // Cilindro
            40, 41, 42, 43, 44, // tornillos, silicona, tapas
            260, 261, 242, // cerradero caluga, cerradero central, tornillo cerradero
            36, 37, 38, 39, // puente abatible y calzos
        ];

        $productos = Producto::with(['coloresPorProveedor.proveedor'])
            ->whereIn('id', $perfilIds)
            ->get()
            ->keyBy('id');

        $materiales = [];

        // ✅ Cantidad según paso libre
        $cantidadMarcoAncho = $pasoLibre ? 1 : 2;

        // Marco FIJO S60 (ID 32)
        $materiales[] = self::crearLinea($productos[32], $cantidadMarcoAncho * $cantidad, $ancho + 5, $colorId);
        $materiales[] = self::crearLinea($productos[32], 2 * $cantidad, $alto + 5, $colorId);

        // Hoja puerta exterior (ID 135) - DOBLE cantidad por 2 hojas
        $materiales[] = self::crearLinea($productos[135], 4 * $cantidad, ($ancho / 2) - 48 + 16 + 5, $colorId);
        $materiales[] = self::crearLinea($productos[135], 4 * $cantidad, $alto - 48 - 48 + 16 + 5, $colorId);

        // Ref. box marco fijo (ID 34)
        $materiales[] = self::crearLinea($productos[34], $cantidadMarcoAncho * $cantidad, $ancho - 48 - 48 - 20, $colorId);
        $materiales[] = self::crearLinea($productos[34], 2 * $cantidad, $alto - 48 - 48 - 20, $colorId);

        // Ref. puerta 1,5 (ID 137) - DOBLE cantidad por 2 hojas
        $materiales[] = self::crearLinea($productos[137], 4 * $cantidad, ($ancho / 2) - 48 + 16 - 93.75 - 93.75 - 20, $colorId);
        $materiales[] = self::crearLinea($productos[137], 4 * $cantidad, $alto - 48 - 48 + 16 - 93.75 - 93.75 - 20, $colorId);

        // ✅ NUEVO: Perfil inversor/poste (ID 142) - Entre las 2 hojas
        $materiales[] = self::crearLinea($productos[142], 1 * $cantidad, $alto - 48 - 48, $colorId); // ✅ Solo vertical

        // Junquillo según tipo vidrio - DOBLE cantidad por 2 hojas
        $junquilloId = $tipoVidrioId == 1 ? 45 : 35;
        $materiales[] = self::crearLinea($productos[$junquilloId], 4 * $cantidad, ($ancho / 2) - 48 + 16 - 93.75 - 93.75, $colorId);
        $materiales[] = self::crearLinea($productos[$junquilloId], 4 * $cantidad, $alto - 48 - 48 + 16 - 93.75 - 93.75, $colorId);

        // Cálculo vidrio exterior 2 hojas
        $anchoVidrioPorHoja = max(0, ($ancho / 2) - 241);
        $altoVidrio         = max(0, $pasoLibre ? $alto - 241 : $alto - 277);
        $areaVidrioPorHoja  = ($anchoVidrioPorHoja / 1000) * ($altoVidrio / 1000);
        self::registrarVidrio($anchoVidrioPorHoja, $altoVidrio, 2 * $cantidad, $productoVidrioId, $proveedorVidrioId);
        $areaVidrioTotal    = $areaVidrioPorHoja * 2;

        $productoVidrio = $productos[$productoVidrioId];
        $costoVidrio = self::buscarCostoPorColor($productoVidrio, $colorId, $proveedorVidrioId);
        $materiales[] = [
            'producto_id' => $productoVidrio->id,
            'nombre' => $productoVidrio->nombre,
            'unidad' => 'm2',
            'cantidad' => round($areaVidrioTotal * $cantidad, 3),
            'costo_unitario' => round($costoVidrio),
            'costo_total' => round($costoVidrio * $areaVidrioTotal * $cantidad),
            'proveedor' => self::buscarNombreProveedor($productoVidrio, $colorId, $proveedorVidrioId),
        ];

        // ✅ HARDWARE ESPECÍFICO PUERTA 2 HOJAS

        // Manilla (ID 141) - SOLO 1 para hoja activa
        $manilla = $productos[141];
        $costoManilla = self::buscarCostoPorColor($manilla, $colorId);
        $materiales[] = [
            'producto_id' => $manilla->id,
            'nombre' => $manilla->nombre . " (hoja {$hojaActiva})",
            'unidad' => 'unidad',
            'cantidad' => $cantidad,
            'costo_unitario' => round($costoManilla),
            'costo_total' => round($costoManilla * $cantidad),
            'proveedor' => self::buscarNombreProveedor($manilla, $colorId),
        ];

        // Bisagras (ID 140) - 8 total = 4 por hoja
        $cantidadBisagrasPorHoja = $alto <= 2250 ? 4 : 5;
        $cantidadBisagrasTotal = $cantidadBisagrasPorHoja * 2;
        $bisagras = $productos[140];
        $costoBisagras = self::buscarCostoPorColor($bisagras, $colorId);
        $materiales[] = [
            'producto_id' => $bisagras->id,
            'nombre' => $bisagras->nombre . " (2 hojas)",
            'unidad' => 'unidad',
            'cantidad' => $cantidadBisagrasTotal * $cantidad,
            'costo_unitario' => round($costoBisagras),
            'costo_total' => round($costoBisagras * $cantidadBisagrasTotal * $cantidad),
            'proveedor' => self::buscarNombreProveedor($bisagras, $colorId),
        ];

        // Cremona según alto (igual que puerta 1 hoja)
        $cremonaId = $alto < 2120 ? 138 : 139;
        $cremona = $productos[$cremonaId];
        $costoCremona = self::buscarCostoPorColor($cremona, $colorId);
        $materiales[] = [
            'producto_id' => $cremona->id,
            'nombre' => $cremona->nombre . " (hoja activa)",
            'unidad' => 'unidad',
            'cantidad' => $cantidad,
            'costo_unitario' => round($costoCremona),
            'costo_total' => round($costoCremona * $cantidad),
            'proveedor' => self::buscarNombreProveedor($cremona, $colorId),
        ];

        // ✅ NUEVO: Picaporte (ID 143) - Siempre 2 unidades
        $picaporte = $productos[143];
        $costoPicaporte = self::buscarCostoPorColor($picaporte, $colorId);
        $materiales[] = [
            'producto_id' => $picaporte->id,
            'nombre' => $picaporte->nombre . " (2 hojas)",
            'unidad' => 'unidad',
            'cantidad' => 2 * $cantidad, // ✅ Siempre 2
            'costo_unitario' => round($costoPicaporte),
            'costo_total' => round($costoPicaporte * 2 * $cantidad),
            'proveedor' => self::buscarNombreProveedor($picaporte, $colorId),
        ];

        // ✅ NUEVO: Cilindro (ID 144) - 1 unidad
        $cilindro = $productos[144];
        $costoCilindro = self::buscarCostoPorColor($cilindro, $colorId);
        $materiales[] = [
            'producto_id' => $cilindro->id,
            'nombre' => $cilindro->nombre,
            'unidad' => 'unidad',
            'cantidad' => $cantidad, // ✅ Solo 1 cilindro por puerta
            'costo_unitario' => round($costoCilindro),
            'costo_total' => round($costoCilindro * $cantidad),
            'proveedor' => self::buscarNombreProveedor($cilindro, $colorId),
        ];

        // Cerradero caluga (id=260): 4 por puerta
        $qtdCerraderos = 4 * $cantidad;
        $costoCerradero = self::buscarCostoPorColor($productos[260], null);
        $materiales[] = [
            'producto_id'    => $productos[260]->id,
            'nombre'         => $productos[260]->nombre,
            'unidad'         => 'unidad',
            'cantidad'       => $qtdCerraderos,
            'costo_unitario' => round($costoCerradero),
            'costo_total'    => round($costoCerradero * $qtdCerraderos),
            'proveedor'      => self::buscarNombreProveedor($productos[260], null),
        ];

        // Cerradero central puerta batiente (id=261): 1 por puerta
        $costoCerraderoCentral = self::buscarCostoPorColor($productos[261], null);
        $materiales[] = [
            'producto_id'    => $productos[261]->id,
            'nombre'         => $productos[261]->nombre,
            'unidad'         => 'unidad',
            'cantidad'       => $cantidad,
            'costo_unitario' => round($costoCerraderoCentral),
            'costo_total'    => round($costoCerraderoCentral * $cantidad),
            'proveedor'      => self::buscarNombreProveedor($productos[261], null),
        ];

        // Tornillo cerradero 4,2x45 (id=242): 2 por cerradero (4 + 1 central = 5 × 2 = 10)
        $qtdTornillosCerradero = (4 + 1) * 2 * $cantidad;
        $costoTornilloCerradero = self::buscarCostoPorColor($productos[242], null);
        $materiales[] = [
            'producto_id'    => $productos[242]->id,
            'nombre'         => $productos[242]->nombre,
            'unidad'         => 'unidad',
            'cantidad'       => $qtdTornillosCerradero,
            'costo_unitario' => round($costoTornilloCerradero),
            'costo_total'    => round($costoTornilloCerradero * $qtdTornillosCerradero),
            'proveedor'      => self::buscarNombreProveedor($productos[242], null),
        ];

        // Puente de acristalar abatible (ID 36): 6 unidades por hoja × 2 hojas = 12... confirmado 6?
        $costoPuente = self::buscarCostoPorColor($productos[36], null);
        $materiales[] = [
            'producto_id'    => $productos[36]->id,
            'nombre'         => $productos[36]->nombre,
            'unidad'         => 'unidad',
            'cantidad'       => 6 * 2 * $cantidad,
            'costo_unitario' => round($costoPuente),
            'costo_total'    => round($costoPuente * 6 * 2 * $cantidad),
            'proveedor'      => self::buscarNombreProveedor($productos[36], null),
        ];

        // Calzos (IDs 37/38/39): 12 unidades por hoja × 2 hojas = 24 cada uno
        foreach ([37, 38, 39] as $idCalzo) {
            $costoCalzo = self::buscarCostoPorColor($productos[$idCalzo], null);
            $materiales[] = [
                'producto_id'    => $productos[$idCalzo]->id,
                'nombre'         => $productos[$idCalzo]->nombre,
                'unidad'         => 'unidad',
                'cantidad'       => 12 * 2 * $cantidad,
                'costo_unitario' => round($costoCalzo),
                'costo_total'    => round($costoCalzo * 12 * 2 * $cantidad),
                'proveedor'      => self::buscarNombreProveedor($productos[$idCalzo], null),
            ];
        }

        // Herrajes universales
        $materiales[] = self::crearHerraje($productos[44], $alto, $ancho, ceil((((($alto * $ancho) / 10000) * 2) * 0.7) / 300 + 1) * $cantidad, $colorId);
        $materiales[] = self::crearHerraje($productos[40], $alto, $ancho, ceil((($alto / 125) * 2 + ($ancho / 125) * 2) * $cantidad), $colorId);
        $materiales[] = self::crearHerraje($productos[41], $alto, $ancho, ceil((($alto * 2) / 500 + ($ancho * 2) / 500) * $cantidad), $colorId);
        $materiales[] = self::crearHerraje($productos[42], $alto, $ancho, ceil((($alto * 2) / 500 + ($ancho * 2) / 500) * $cantidad), $colorId);
        $materiales[] = self::crearHerraje($productos[43], $alto, $ancho, self::calcularCantidadTapaDesague($ancho) * $cantidad, $colorId);

        $costoTotal = array_sum(array_column($materiales, 'costo_total'));
        $costoUnitario = $cantidad > 0 ? $costoTotal / $cantidad : 0;

        Log::info("💰 Puerta 2 Hojas EXTERIOR calculada", [
            'costo_total' => $costoTotal,
            'paso_libre' => $pasoLibre,
            'cantidad_marcos_ancho' => $cantidadMarcoAncho,
            'cantidad_bisagras_total' => $cantidadBisagrasTotal,
            'cremona_usada' => $cremonaId,
            'junquillo_usado' => $junquilloId,
            'hoja_activa' => $hojaActiva,
            'area_vidrio_total' => $areaVidrioTotal,
            'perfil_inversor' => 'ID 142',
            'picaportes' => '2 unidades (ID 143)',
            'cilindro' => '1 unidad (ID 144)'
        ]);

        return [
            'materiales' => $materiales,
            'costo_total' => round($costoTotal),
            'costo_unitario' => round($costoUnitario),
        ];
    }

    // ✅ APERTURA INTERIOR 2 HOJAS - Implementar completa
    protected static function calcularPuerta2HojasInterior(array $ventana, bool $pasoLibre, int $tipoVidrioId, string $hojaActiva): array
    {
        $alto = $ventana['alto'];
        $ancho = $ventana['ancho'];
        $colorId = $ventana['color'];
        $productoVidrioId = $ventana['productoVidrio'];
        $proveedorVidrioId = $ventana['proveedorVidrio'];
        $cantidad = $ventana['cantidad'] ?? 1;

        Log::info("🔧 Puerta 2 Hojas INTERIOR", [
            'paso_libre' => $pasoLibre,
            'tipo_vidrio' => $tipoVidrioId,
            'hoja_activa' => $hojaActiva
        ]);

        // ✅ IDs para APERTURA INTERIOR 2 HOJAS
        $perfilIds = [
            32,  // Marco FIJO S60
            136, // Hoja puerta interior
            34,  // Ref. box marco fijo
            137, // Ref. puerta 1,5
            142, // Perfil inversor/poste
            $tipoVidrioId == 1 ? 45 : 35, // Junquillo dinámico
            $productoVidrioId, // vidrio
            141, // Manilla
            140, // Bisagras
            138, 139, // Cremonas
            143, // Picaporte
            144, // Cilindro
            40, 41, 42, 43, 44, // tornillos, silicona, tapas
            260, 261, 242, // cerradero caluga, cerradero central, tornillo cerradero
            36, 37, 38, 39, // puente abatible y calzos
        ];

        $productos = Producto::with(['coloresPorProveedor.proveedor'])
            ->whereIn('id', $perfilIds)
            ->get()
            ->keyBy('id');

        $materiales = [];

        // Cantidad según paso libre
        $cantidadMarcoAncho = $pasoLibre ? 1 : 2;

        // Marco FIJO S60 (ID 32) - igual que exterior
        $materiales[] = self::crearLinea($productos[32], $cantidadMarcoAncho * $cantidad, $ancho + 5, $colorId);
        $materiales[] = self::crearLinea($productos[32], 2 * $cantidad, $alto + 5, $colorId);

        // ✅ DIFERENCIA: Hoja puerta interior (ID 136) en lugar de 135
        $materiales[] = self::crearLinea($productos[136], 4 * $cantidad, ($ancho / 2) - 48 + 21, $colorId);
        $materiales[] = self::crearLinea($productos[136], 4 * $cantidad, $alto - 48 - 48 + 16 + 5, $colorId);

        // Ref. box marco fijo (ID 34) - igual que exterior
        $materiales[] = self::crearLinea($productos[34], $cantidadMarcoAncho * $cantidad, $ancho - 48 - 48 - 20, $colorId);
        $materiales[] = self::crearLinea($productos[34], 2 * $cantidad, $alto - 48 - 48 - 20, $colorId);

        // Ref. puerta 1,5 (ID 137) - igual que exterior
        $materiales[] = self::crearLinea($productos[137], 4 * $cantidad, ($ancho / 2) - 48 + 16 - 93.75 - 93.75 - 20, $colorId);
        $materiales[] = self::crearLinea($productos[137], 4 * $cantidad, $alto - 48 - 48 + 16 - 93.75 - 93.75 - 20, $colorId);

        // Perfil inversor/poste (ID 142) - igual que exterior
        $materiales[] = self::crearLinea($productos[142], 1 * $cantidad, $alto - 48 - 48, $colorId);

        // Junquillo según tipo vidrio - igual que exterior
        $junquilloId = $tipoVidrioId == 1 ? 45 : 35;
        $materiales[] = self::crearLinea($productos[$junquilloId], 4 * $cantidad, ($ancho / 2) - 48 + 16 - 93.75 - 93.75, $colorId);
        $materiales[] = self::crearLinea($productos[$junquilloId], 4 * $cantidad, $alto - 48 - 48 + 16 - 93.75 - 93.75, $colorId);

        // Cálculo vidrio - igual que exterior
        $anchoVidrioPorHoja = max(0, ($ancho / 2) - 48 + 16 - 93.75 - 93.75 - 8);
        $altoVidrio         = max(0, $alto - 48 - 48 + 16 - 93.75 - 93.75 - 8);
        $areaVidrioPorHoja  = ($anchoVidrioPorHoja / 1000) * ($altoVidrio / 1000);
        self::registrarVidrio($anchoVidrioPorHoja, $altoVidrio, 2 * $cantidad, $productoVidrioId, $proveedorVidrioId);
        $areaVidrioTotal = $areaVidrioPorHoja * 2;

        $productoVidrio = $productos[$productoVidrioId];
        $costoVidrio = self::buscarCostoPorColor($productoVidrio, $colorId, $proveedorVidrioId);
        $materiales[] = [
            'producto_id' => $productoVidrio->id,
            'nombre' => $productoVidrio->nombre,
            'unidad' => 'm2',
            'cantidad' => round($areaVidrioTotal * $cantidad, 3),
            'costo_unitario' => round($costoVidrio),
            'costo_total' => round($costoVidrio * $areaVidrioTotal * $cantidad),
            'proveedor' => self::buscarNombreProveedor($productoVidrio, $colorId, $proveedorVidrioId),
        ];

        // ✅ HARDWARE (igual que exterior)

        // Manilla, Bisagras, Cremona (código igual que exterior)
        $manilla = $productos[141];
        $costoManilla = self::buscarCostoPorColor($manilla, $colorId);
        $materiales[] = [
            'producto_id' => $manilla->id,
            'nombre' => $manilla->nombre . " (hoja {$hojaActiva})",
            'unidad' => 'unidad',
            'cantidad' => $cantidad,
            'costo_unitario' => round($costoManilla),
            'costo_total' => round($costoManilla * $cantidad),
            'proveedor' => self::buscarNombreProveedor($manilla, $colorId),
        ];

        $cantidadBisagrasPorHoja = $alto <= 2250 ? 4 : 5;
        $cantidadBisagrasTotal = $cantidadBisagrasPorHoja * 2;
        $bisagras = $productos[140];
        $costoBisagras = self::buscarCostoPorColor($bisagras, $colorId);
        $materiales[] = [
            'producto_id' => $bisagras->id,
            'nombre' => $bisagras->nombre . " (2 hojas)",
            'unidad' => 'unidad',
            'cantidad' => $cantidadBisagrasTotal * $cantidad,
            'costo_unitario' => round($costoBisagras),
            'costo_total' => round($costoBisagras * $cantidadBisagrasTotal * $cantidad),
            'proveedor' => self::buscarNombreProveedor($bisagras, $colorId),
        ];

        $cremonaId = $alto < 2120 ? 138 : 139;
        $cremona = $productos[$cremonaId];
        $costoCremona = self::buscarCostoPorColor($cremona, $colorId);
        $materiales[] = [
            'producto_id' => $cremona->id,
            'nombre' => $cremona->nombre . " (hoja activa)",
            'unidad' => 'unidad',
            'cantidad' => $cantidad,
            'costo_unitario' => round($costoCremona),
            'costo_total' => round($costoCremona * $cantidad),
            'proveedor' => self::buscarNombreProveedor($cremona, $colorId),
        ];

        // Picaporte (ID 143) - 2 unidades
        $picaporte = $productos[143];
        $costoPicaporte = self::buscarCostoPorColor($picaporte, $colorId);
        $materiales[] = [
            'producto_id' => $picaporte->id,
            'nombre' => $picaporte->nombre . " (2 hojas)",
            'unidad' => 'unidad',
            'cantidad' => 2 * $cantidad,
            'costo_unitario' => round($costoPicaporte),
            'costo_total' => round($costoPicaporte * 2 * $cantidad),
            'proveedor' => self::buscarNombreProveedor($picaporte, $colorId),
        ];

        // Cilindro (ID 144) - 1 unidad
        $cilindro = $productos[144];
        $costoCilindro = self::buscarCostoPorColor($cilindro, $colorId);
        $materiales[] = [
            'producto_id' => $cilindro->id,
            'nombre' => $cilindro->nombre,
            'unidad' => 'unidad',
            'cantidad' => $cantidad,
            'costo_unitario' => round($costoCilindro),
            'costo_total' => round($costoCilindro * $cantidad),
            'proveedor' => self::buscarNombreProveedor($cilindro, $colorId),
        ];

        // Cerradero caluga (id=260): 4 por puerta
        $qtdCerraderos = 4 * $cantidad;
        $costoCerradero = self::buscarCostoPorColor($productos[260], null);
        $materiales[] = [
            'producto_id'    => $productos[260]->id,
            'nombre'         => $productos[260]->nombre,
            'unidad'         => 'unidad',
            'cantidad'       => $qtdCerraderos,
            'costo_unitario' => round($costoCerradero),
            'costo_total'    => round($costoCerradero * $qtdCerraderos),
            'proveedor'      => self::buscarNombreProveedor($productos[260], null),
        ];

        // Cerradero central puerta batiente (id=261): 1 por puerta
        $costoCerraderoCentral = self::buscarCostoPorColor($productos[261], null);
        $materiales[] = [
            'producto_id'    => $productos[261]->id,
            'nombre'         => $productos[261]->nombre,
            'unidad'         => 'unidad',
            'cantidad'       => $cantidad,
            'costo_unitario' => round($costoCerraderoCentral),
            'costo_total'    => round($costoCerraderoCentral * $cantidad),
            'proveedor'      => self::buscarNombreProveedor($productos[261], null),
        ];

        // Tornillo cerradero 4,2x45 (id=242): 2 por cerradero (4 + 1 central = 5 × 2 = 10)
        $qtdTornillosCerradero = (4 + 1) * 2 * $cantidad;
        $costoTornilloCerradero = self::buscarCostoPorColor($productos[242], null);
        $materiales[] = [
            'producto_id'    => $productos[242]->id,
            'nombre'         => $productos[242]->nombre,
            'unidad'         => 'unidad',
            'cantidad'       => $qtdTornillosCerradero,
            'costo_unitario' => round($costoTornilloCerradero),
            'costo_total'    => round($costoTornilloCerradero * $qtdTornillosCerradero),
            'proveedor'      => self::buscarNombreProveedor($productos[242], null),
        ];

        // Puente de acristalar abatible (ID 36): 6 × 2 hojas = 12
        $costoPuente = self::buscarCostoPorColor($productos[36], null);
        $materiales[] = [
            'producto_id'    => $productos[36]->id,
            'nombre'         => $productos[36]->nombre,
            'unidad'         => 'unidad',
            'cantidad'       => 6 * 2 * $cantidad,
            'costo_unitario' => round($costoPuente),
            'costo_total'    => round($costoPuente * 6 * 2 * $cantidad),
            'proveedor'      => self::buscarNombreProveedor($productos[36], null),
        ];

        // Calzos (IDs 37/38/39): 12 × 2 hojas = 24 cada uno
        foreach ([37, 38, 39] as $idCalzo) {
            $costoCalzo = self::buscarCostoPorColor($productos[$idCalzo], null);
            $materiales[] = [
                'producto_id'    => $productos[$idCalzo]->id,
                'nombre'         => $productos[$idCalzo]->nombre,
                'unidad'         => 'unidad',
                'cantidad'       => 12 * 2 * $cantidad,
                'costo_unitario' => round($costoCalzo),
                'costo_total'    => round($costoCalzo * 12 * 2 * $cantidad),
                'proveedor'      => self::buscarNombreProveedor($productos[$idCalzo], null),
            ];
        }

        // Herrajes universales
        $materiales[] = self::crearHerraje($productos[44], $alto, $ancho, ceil((((($alto * $ancho) / 10000) * 2) * 0.7) / 300 + 1) * $cantidad, $colorId);
        $materiales[] = self::crearHerraje($productos[40], $alto, $ancho, ceil((($alto / 125) * 2 + ($ancho / 125) * 2) * $cantidad), $colorId);
        $materiales[] = self::crearHerraje($productos[41], $alto, $ancho, ceil((($alto * 2) / 500 + ($ancho * 2) / 500) * $cantidad), $colorId);
        $materiales[] = self::crearHerraje($productos[42], $alto, $ancho, ceil((($alto * 2) / 500 + ($ancho * 2) / 500) * $cantidad), $colorId);
        $materiales[] = self::crearHerraje($productos[43], $alto, $ancho, self::calcularCantidadTapaDesague($ancho) * $cantidad, $colorId);

        $costoTotal = array_sum(array_column($materiales, 'costo_total'));
        $costoUnitario = $cantidad > 0 ? $costoTotal / $cantidad : 0;

        Log::info("💰 Puerta 2 Hojas INTERIOR calculada", [
            'costo_total' => $costoTotal,
            'diferencia_con_exterior' => 'Perfil hoja ID 136 vs 135',
            'perfil_inversor' => 'ID 142',
            'picaportes' => '2 unidades (ID 143)',
            'cilindro' => '1 unidad (ID 144)'
        ]);

        return [
            'materiales' => $materiales,
            'costo_total' => round($costoTotal),
            'costo_unitario' => round($costoUnitario),
        ];
    }


    protected static function calcularProyectanteS60(array $ventana): array
    {
        $alto = $ventana['alto'];
        $ancho = $ventana['ancho'];
        $colorId = $ventana['color'];
        $productoVidrioId = $ventana['productoVidrio'];
        $proveedorVidrioId = $ventana['proveedorVidrio'];
        $tipoVidrioId = $ventana['tipoVidrio'] ?? null;
        $cantidad = $ventana['cantidad'] ?? 1;



        $idJunquillo = $tipoVidrioId == 1 ? 45 : 35; // Monolítico (45) o Termopanel (35)

        // IDs de productos
        $perfilIds = [
            32, 72, 34, 49, $idJunquillo,              // perfiles y junquillos
            77, 78, 79, 80, 81, 82, 83, 84, 85, 86,    // cremonas
            87, 88, 89, 90, 91, 92,                     // brazos
            40, 41, 42, 43, 44,                         // tornillos, tapas, silicona
            36, 37, 38, 39,                             // puente abatible y calzos
            248, 242,                                   // cerradero y tornillo cerradero
            $productoVidrioId,
        ];

        $productos = Producto::with(['coloresPorProveedor.proveedor'])
            ->whereIn('id', $perfilIds)
            ->get()
            ->keyBy('id');

        $materiales = [];

        // Cálculo perfiles y junquillos (según fórmula de imagen)
        $materiales[] = self::crearLinea($productos[32], 2 * $cantidad, $ancho + 5, $colorId);
        $materiales[] = self::crearLinea($productos[32], 2 * $cantidad, $alto + 5, $colorId);
        $materiales[] = self::crearLinea($productos[72], 2 * $cantidad, $ancho - 48 - 48 + 21, $colorId);
        $materiales[] = self::crearLinea($productos[72], 2 * $cantidad, $alto - 48 - 48 + 16 + 5, $colorId);
        $materiales[] = self::crearLinea($productos[34], 2 * $cantidad, $ancho - 48 - 48 - 20, $colorId);
        $materiales[] = self::crearLinea($productos[34], 2 * $cantidad, $alto - 48 - 48 - 20, $colorId);
        $materiales[] = self::crearLinea($productos[49], 2 * $cantidad, $ancho - 48 - 48 + 16 - 57.25 - 57.25 - 20, $colorId);
        $materiales[] = self::crearLinea($productos[49], 2 * $cantidad, $alto - 48 - 48 + 16 - 57.25 - 57.25 - 20, $colorId);
        $materiales[] = self::crearLinea($productos[$idJunquillo], 2 * $cantidad, $ancho - 48 - 48 + 16 - 57.25 - 57.25, $colorId);
        $materiales[] = self::crearLinea($productos[$idJunquillo], 2 * $cantidad, $alto - 48 - 48 + 16 - 57.25 - 57.25, $colorId);

        // Cálculo vidrio
        $anchoHoja   = $ancho - 48 - 48 + 21;
        $altoHoja    = $alto - 48 - 48 + 16 + 5;
        $anchoVidrio = max(0, $ancho - 202);
        $altoVidrio  = max(0, $alto - 202);
        $areaHoja    = ($anchoHoja / 1000) * ($altoHoja / 1000);   // para peso brazo
        $areaVidrio  = ($anchoVidrio / 1000) * ($altoVidrio / 1000);
        self::registrarVidrio($anchoVidrio, $altoVidrio, $cantidad, $productoVidrioId, $proveedorVidrioId);
        $productoVidrio = $productos[$productoVidrioId];
        $costoVidrio = self::buscarCostoPorColor($productoVidrio, $colorId, $proveedorVidrioId);
        $materiales[] = [
            'producto_id' => $productoVidrio->id,
            'nombre' => $productoVidrio->nombre,
            'unidad' => 'm2',
            'cantidad' => round($areaVidrio * $cantidad, 3),
            'costo_unitario' => round($costoVidrio),
            'costo_total' => round($costoVidrio * $areaVidrio * $cantidad),
            'proveedor' => self::buscarNombreProveedor($productoVidrio, $colorId, $proveedorVidrioId),
        ];

        // Cálculo cremona
        $cremonaId = match (true) {
            $anchoHoja >= 2120 => 82,
            $anchoHoja >= 1920 => 81,
            $anchoHoja >= 1720 => 80,
            $anchoHoja >= 1520 => 79,
            $anchoHoja >= 1320 => 78,
            $anchoHoja >= 1120 => 77,
            $anchoHoja >= 920  => 86,
            $anchoHoja >= 720  => 85,
            $anchoHoja >= 520  => 84,
            $anchoHoja >= 210  => 83,
            default => null,
        };

        if ($cremonaId) {
            $cremona = $productos[$cremonaId];
            $costoCremona = self::buscarCostoPorColor($cremona, $colorId);
            $materiales[] = [
                'producto_id' => $cremona->id,
                'nombre' => $cremona->nombre,
                'unidad' => 'unidad',
                'cantidad' => $cantidad,
                'costo_unitario' => round($costoCremona),
                'costo_total' => round($costoCremona * $cantidad),
                'proveedor' => self::buscarNombreProveedor($cremona, $colorId),
            ];

            // Cerradero 13mm (id=248): 2/3/4 según tamaño cremona
            $cerraderosPorHoja = in_array($cremonaId, [83, 84, 85]) ? 2
                : (in_array($cremonaId, [86, 77, 78, 79]) ? 3 : 4);
            $qtdCerraderos = $cerraderosPorHoja * $cantidad;
            $costoCerradero = self::buscarCostoPorColor($productos[248], null);
            $materiales[] = [
                'producto_id'    => $productos[248]->id,
                'nombre'         => $productos[248]->nombre,
                'unidad'         => 'unidad',
                'cantidad'       => $qtdCerraderos,
                'costo_unitario' => round($costoCerradero),
                'costo_total'    => round($costoCerradero * $qtdCerraderos),
                'proveedor'      => self::buscarNombreProveedor($productos[248], null),
            ];

            // Tornillo cerradero 4,2x45 (id=242): 2 por cerradero
            $qtdTornillosCerradero = $qtdCerraderos * 2;
            $costoTornilloCerradero = self::buscarCostoPorColor($productos[242], null);
            $materiales[] = [
                'producto_id'    => $productos[242]->id,
                'nombre'         => $productos[242]->nombre,
                'unidad'         => 'unidad',
                'cantidad'       => $qtdTornillosCerradero,
                'costo_unitario' => round($costoTornilloCerradero),
                'costo_total'    => round($costoTornilloCerradero * $qtdTornillosCerradero),
                'proveedor'      => self::buscarNombreProveedor($productos[242], null),
            ];
        }

        // Cálculo peso hoja para brazo (4 barras perfil + 4 barras refuerzo + vidrio)
        $anchoRefuerzo = $ancho - 48 - 48 + 16 - 57.25 - 57.25 - 20;
        $altoRefuerzo  = $alto  - 48 - 48 + 16 - 57.25 - 57.25 - 20;
        $pesoPerfil   = $productos[72]->peso_por_metro * (2 * $anchoHoja + 2 * $altoHoja) / 1000;
        $pesoRefuerzo = $productos[49]->peso_por_metro * (2 * $anchoRefuerzo + 2 * $altoRefuerzo) / 1000;
        $pesoVidrio   = $productoVidrio->peso_por_metro * $areaVidrio;
        $pesoHoja     = $pesoPerfil + $pesoRefuerzo + $pesoVidrio;

        // Buscar brazo según $altoVidrio y peso (tabla fabricante: alto max y peso max)
        $brazoId = null;
        $brazoReglas = [
            ['id' => 92, 'alto_max' => 350,  'peso_max' => 12],  // 8"
            ['id' => 87, 'alto_max' => 400,  'peso_max' => 16],  // 10"
            ['id' => 88, 'alto_max' => 550,  'peso_max' => 20],  // 12"
            ['id' => 89, 'alto_max' => 750,  'peso_max' => 24],  // 16"
            ['id' => 90, 'alto_max' => 1000, 'peso_max' => 28],  // 20"
            ['id' => 91, 'alto_max' => 1100, 'peso_max' => 35],  // 24"
        ];

        foreach ($brazoReglas as $regla) {
            if ($altoVidrio <= $regla['alto_max'] && $pesoHoja <= $regla['peso_max']) {
                $brazoId = $regla['id'];
                break;
            }
        }

        if ($brazoId) {
            $brazo = $productos[$brazoId];
            $costoBrazo = self::buscarCostoPorColor($brazo, $colorId);
            $materiales[] = [
                'producto_id' => $brazo->id,
                'nombre' => $brazo->nombre,
                'unidad' => 'unidad',
                'cantidad' => 2 * $cantidad,
                'costo_unitario' => round($costoBrazo),
                'costo_total' => round($costoBrazo * 2 * $cantidad),
                'proveedor' => self::buscarNombreProveedor($brazo, $colorId),
            ];
        }

        $manillaId = self::obtenerManillaEstrechaIdPorColor($colorId);

        if ($manillaId) {
            $manilla = ProductoColorProveedor::with('producto')->find($manillaId);

            $materiales[] = [
                'producto_id' => $manilla->producto_id,
                'nombre' => $manilla->producto->nombre,
                'unidad' => 'unidad',
                'cantidad' => $cantidad, // ✅ cambiar aquí
                'costo_unitario' => round($manilla->costo),
                'costo_total' => round($manilla->costo * $cantidad), // ✅ y aquí
                'proveedor' => self::buscarNombreProveedor($manilla->producto, null, $manilla->proveedor_id),
            ];
        }



        // === Herrajes universales ===

        // Silicona (ID 44)
        $materiales[] = self::crearHerraje($productos[44], $alto, $ancho, ceil((((($alto * $ancho) / 10000) * 2) * 0.7) / 300 + 1) * $cantidad, $colorId);

        // Tornillos autoperforantes (ID 40)
        $materiales[] = self::crearHerraje($productos[40], $alto, $ancho, ceil((($alto / 250) * 2 + ($ancho / 250) * 2) * $cantidad), $colorId);

        // Tornillos amortiguados (ID 41)
        $materiales[] = self::crearHerraje($productos[41], $alto, $ancho, ceil((($alto * 2) / 500 + ($ancho * 2) / 500) * $cantidad), $colorId);

        // Tapa tornillo (ID 42)
        $materiales[] = self::crearHerraje($productos[42], $alto, $ancho, ceil((($alto * 2) / 500 + ($ancho * 2) / 500) * $cantidad), $colorId);

        // Tapa desagüe (ID 43)
        $materiales[] = self::crearHerraje($productos[43], $alto, $ancho, self::calcularCantidadTapaDesague($ancho) * $cantidad, $colorId);

        // Puente de acristalar abatible (ID 36): 6 unidades
        $costoPuente = self::buscarCostoPorColor($productos[36], null);
        $materiales[] = [
            'producto_id'    => $productos[36]->id,
            'nombre'         => $productos[36]->nombre,
            'unidad'         => 'unidad',
            'cantidad'       => 6 * $cantidad,
            'costo_unitario' => round($costoPuente),
            'costo_total'    => round($costoPuente * 6 * $cantidad),
            'proveedor'      => self::buscarNombreProveedor($productos[36], null),
        ];

        // Calzos (IDs 37/38/39): 12 unidades cada uno
        foreach ([37, 38, 39] as $idCalzo) {
            $costoCalzo = self::buscarCostoPorColor($productos[$idCalzo], null);
            $materiales[] = [
                'producto_id'    => $productos[$idCalzo]->id,
                'nombre'         => $productos[$idCalzo]->nombre,
                'unidad'         => 'unidad',
                'cantidad'       => 12 * $cantidad,
                'costo_unitario' => round($costoCalzo),
                'costo_total'    => round($costoCalzo * 12 * $cantidad),
                'proveedor'      => self::buscarNombreProveedor($productos[$idCalzo], null),
            ];
        }

        $costoTotal = array_sum(array_column($materiales, 'costo_total'));
        $costoUnitario = $cantidad > 0 ? $costoTotal / $cantidad : 0;

        return [
            'materiales' => $materiales,
            'costo_total' => round($costoTotal),
            'costo_unitario' => round($costoUnitario),
        ];
    }

    protected static function calcularAbatirS60(array $ventana): array
    {
        // ✅ DEBUG: Ver todos los parámetros que llegan
        Log::info("🔍 DEBUGGING Abatir S60 - Parámetros recibidos:", $ventana);
        $alto = $ventana['alto'];
        $ancho = $ventana['ancho'];
        $colorId = $ventana['color'];
        $productoVidrioId = $ventana['productoVidrio'];
        $proveedorVidrioId = $ventana['proveedorVidrio'];
        $tipoVidrioId = $ventana['tipoVidrio'] ?? null;
        $cantidad = $ventana['cantidad'] ?? 1;

        // ✅ Determinar si es apertura interior o exterior
        $direccionApertura = $ventana['direccionApertura'] ?? 'exterior';

        Log::info("🚪 Calculando Abatir S60", [
            'direccion' => $direccionApertura,
            'alto' => $alto,
            'ancho' => $ancho,
            'cantidad' => $cantidad
        ]);

        if ($direccionApertura === 'exterior') {
            return self::calcularAbatirExterior($ventana);
        } else {
            return self::calcularAbatirInterior($ventana);
        }
    }

    // ✅ APERTURA EXTERIOR (igual al proyectante)
    protected static function calcularAbatirExterior(array $ventana): array
    {
        $alto = $ventana['alto'];
        $ancho = $ventana['ancho'];
        $colorId = $ventana['color'];
        $productoVidrioId = $ventana['productoVidrio'];
        $proveedorVidrioId = $ventana['proveedorVidrio'];
        $tipoVidrioId = $ventana['tipoVidrio'] ?? null;
        $cantidad = $ventana['cantidad'] ?? 1;

        $idJunquillo = $tipoVidrioId == 1 ? 45 : 35; // Monolítico (45) o Termopanel (35)

        // ✅ MISMOS IDs que proyectante PERO brazos van en ANCHO
        $perfilIds = [
            32,
            72,
            34,
            49,
            $idJunquillo, // perfiles y junquillos (iguales)
            $productoVidrioId, // vidrio
            40,
            41,
            42,
            43,
            44, // tornillos, silicona, tapas
            77,
            78,
            79,
            80,
            81,
            82,
            83,
            84,
            85,
            86, // cremona
            87,
            88,
            89,
            90,
            91,
            92, // brazos
            36, 37, 38, 39, // puente abatible y calzos
            248, 242,       // cerradero y tornillo cerradero
        ];

        $productos = Producto::with(['coloresPorProveedor.proveedor'])
            ->whereIn('id', $perfilIds)
            ->get()
            ->keyBy('id');

        $materiales = [];

        // ✅ Perfiles (iguales al proyectante)
        $materiales[] = self::crearLinea($productos[32], 2 * $cantidad, $ancho + 5, $colorId);
        $materiales[] = self::crearLinea($productos[32], 2 * $cantidad, $alto + 5, $colorId);
        $materiales[] = self::crearLinea($productos[72], 2 * $cantidad, $ancho - 48 - 48 + 21, $colorId);
        $materiales[] = self::crearLinea($productos[72], 2 * $cantidad, $alto - 48 - 48 + 16 + 5, $colorId);
        $materiales[] = self::crearLinea($productos[34], 2 * $cantidad, $ancho - 48 - 48 - 20, $colorId);
        $materiales[] = self::crearLinea($productos[34], 2 * $cantidad, $alto - 48 - 48 - 20, $colorId);
        $materiales[] = self::crearLinea($productos[49], 2 * $cantidad, $ancho - 48 - 48 + 16 - 57.25 - 57.25 - 20, $colorId);
        $materiales[] = self::crearLinea($productos[49], 2 * $cantidad, $alto - 48 - 48 + 16 - 57.25 - 57.25 - 20, $colorId);
        $materiales[] = self::crearLinea($productos[$idJunquillo], 2 * $cantidad, $ancho - 48 - 48 + 16 - 57.25 - 57.25, $colorId);
        $materiales[] = self::crearLinea($productos[$idJunquillo], 2 * $cantidad, $alto - 48 - 48 + 16 - 57.25 - 57.25, $colorId);

        // ✅ Vidrio exterior
        $anchoHoja   = $ancho - 48 - 48 + 21;
        $altoHoja    = $alto - 48 - 48 + 16 + 5;
        $anchoVidrio = max(0, $ancho - 202);
        $altoVidrio  = max(0, $alto - 202);
        $areaHoja    = ($anchoHoja / 1000) * ($altoHoja / 1000);   // para peso brazo
        $areaVidrio  = ($anchoVidrio / 1000) * ($altoVidrio / 1000);
        self::registrarVidrio($anchoVidrio, $altoVidrio, $cantidad, $productoVidrioId, $proveedorVidrioId);
        $productoVidrio = $productos[$productoVidrioId];
        $costoVidrio = self::buscarCostoPorColor($productoVidrio, $colorId, $proveedorVidrioId);
        $materiales[] = [
            'producto_id' => $productoVidrio->id,
            'nombre' => $productoVidrio->nombre,
            'unidad' => 'm2',
            'cantidad' => round($areaVidrio * $cantidad, 3),
            'costo_unitario' => round($costoVidrio),
            'costo_total' => round($costoVidrio * $areaVidrio * $cantidad),
            'proveedor' => self::buscarNombreProveedor($productoVidrio, $colorId, $proveedorVidrioId),
        ];

        // ✅ Cremona (igual al proyectante - por alto)
        $cremonaId = match (true) {
            $altoHoja >= 2120 => 82,
            $altoHoja >= 1920 => 81,
            $altoHoja >= 1720 => 80,
            $altoHoja >= 1520 => 79,
            $altoHoja >= 1320 => 78,
            $altoHoja >= 1120 => 77,
            $altoHoja >= 920  => 86,
            $altoHoja >= 720  => 85,
            $altoHoja >= 520  => 84,
            $altoHoja >= 210  => 83,
            default => null,
        };

        if ($cremonaId) {
            $cremona = $productos[$cremonaId];
            $costoCremona = self::buscarCostoPorColor($cremona, $colorId);
            $materiales[] = [
                'producto_id' => $cremona->id,
                'nombre' => $cremona->nombre,
                'unidad' => 'unidad',
                'cantidad' => $cantidad,
                'costo_unitario' => round($costoCremona),
                'costo_total' => round($costoCremona * $cantidad),
                'proveedor' => self::buscarNombreProveedor($cremona, $colorId),
            ];

            // Cerradero 13mm (id=248): 2/3/4 según tamaño cremona
            $cerraderosPorHoja = in_array($cremonaId, [83, 84, 85]) ? 2
                : (in_array($cremonaId, [86, 77, 78, 79]) ? 3 : 4);
            $qtdCerraderos = $cerraderosPorHoja * $cantidad;
            $costoCerradero = self::buscarCostoPorColor($productos[248], null);
            $materiales[] = [
                'producto_id'    => $productos[248]->id,
                'nombre'         => $productos[248]->nombre,
                'unidad'         => 'unidad',
                'cantidad'       => $qtdCerraderos,
                'costo_unitario' => round($costoCerradero),
                'costo_total'    => round($costoCerradero * $qtdCerraderos),
                'proveedor'      => self::buscarNombreProveedor($productos[248], null),
            ];

            // Tornillo cerradero 4,2x45 (id=242): 2 por cerradero
            $qtdTornillosCerradero = $qtdCerraderos * 2;
            $costoTornilloCerradero = self::buscarCostoPorColor($productos[242], null);
            $materiales[] = [
                'producto_id'    => $productos[242]->id,
                'nombre'         => $productos[242]->nombre,
                'unidad'         => 'unidad',
                'cantidad'       => $qtdTornillosCerradero,
                'costo_unitario' => round($costoTornilloCerradero),
                'costo_total'    => round($costoTornilloCerradero * $qtdTornillosCerradero),
                'proveedor'      => self::buscarNombreProveedor($productos[242], null),
            ];
        }

        // Brazos van en ANCHO para abatir (usa anchoVidrio como dimensión determinante)
        $anchoRefuerzo = $ancho - 48 - 48 + 16 - 57.25 - 57.25 - 20;
        $altoRefuerzo  = $alto  - 48 - 48 + 16 - 57.25 - 57.25 - 20;
        $pesoPerfil   = $productos[72]->peso_por_metro * (2 * $anchoHoja + 2 * $altoHoja) / 1000;
        $pesoRefuerzo = $productos[49]->peso_por_metro * (2 * $anchoRefuerzo + 2 * $altoRefuerzo) / 1000;
        $pesoVidrio   = $productoVidrio->peso_por_metro * $areaVidrio;
        $pesoHoja     = $pesoPerfil + $pesoRefuerzo + $pesoVidrio;

        // Buscar brazo según anchoVidrio y peso (catálogo Cotswold S60)
        $brazoId = null;
        $brazoReglas = [
            ['id' => 92, 'alto_max' => 350,  'peso_max' => 12],  // 8"
            ['id' => 87, 'alto_max' => 400,  'peso_max' => 16],  // 10"
            ['id' => 88, 'alto_max' => 550,  'peso_max' => 20],  // 12"
            ['id' => 89, 'alto_max' => 750,  'peso_max' => 24],  // 16"
            ['id' => 90, 'alto_max' => 1000, 'peso_max' => 28],  // 20"
            ['id' => 91, 'alto_max' => 1100, 'peso_max' => 35],  // 24"
        ];

        foreach ($brazoReglas as $regla) {
            if ($anchoVidrio <= $regla['alto_max'] && $pesoHoja <= $regla['peso_max']) {
                $brazoId = $regla['id'];
                break;
            }
        }

        if ($brazoId) {
            $brazo = $productos[$brazoId];
            $costoBrazo = self::buscarCostoPorColor($brazo, $colorId);
            $materiales[] = [
                'producto_id' => $brazo->id,
                'nombre' => $brazo->nombre,
                'unidad' => 'unidad',
                'cantidad' => 2 * $cantidad,
                'costo_unitario' => round($costoBrazo),
                'costo_total' => round($costoBrazo * 2 * $cantidad),
                'proveedor' => self::buscarNombreProveedor($brazo, $colorId),
            ];
        }

        // ✅ Manilla (igual)
        $manillaId = self::obtenerManillaEstrechaIdPorColor($colorId);
        if ($manillaId) {
            $manilla = ProductoColorProveedor::with('producto')->find($manillaId);
            $materiales[] = [
                'producto_id' => $manilla->producto_id,
                'nombre' => $manilla->producto->nombre,
                'unidad' => 'unidad',
                'cantidad' => $cantidad,
                'costo_unitario' => round($manilla->costo),
                'costo_total' => round($manilla->costo * $cantidad),
                'proveedor' => self::buscarNombreProveedor($manilla->producto, null, $manilla->proveedor_id),
            ];
        }

        // ✅ Herrajes universales (iguales)
        $materiales[] = self::crearHerraje($productos[44], $alto, $ancho, ceil((((($alto * $ancho) / 10000) * 2) * 0.7) / 300 + 1) * $cantidad, $colorId);
        $materiales[] = self::crearHerraje($productos[40], $alto, $ancho, ceil((($alto / 250) * 2 + ($ancho / 250) * 2) * $cantidad), $colorId);
        $materiales[] = self::crearHerraje($productos[41], $alto, $ancho, ceil((($alto * 2) / 500 + ($ancho * 2) / 500) * $cantidad), $colorId);
        $materiales[] = self::crearHerraje($productos[42], $alto, $ancho, ceil((($alto * 2) / 500 + ($ancho * 2) / 500) * $cantidad), $colorId);
        $materiales[] = self::crearHerraje($productos[43], $alto, $ancho, self::calcularCantidadTapaDesague($ancho) * $cantidad, $colorId);

        // Puente de acristalar abatible (ID 36): 6 unidades
        $costoPuente = self::buscarCostoPorColor($productos[36], null);
        $materiales[] = [
            'producto_id'    => $productos[36]->id,
            'nombre'         => $productos[36]->nombre,
            'unidad'         => 'unidad',
            'cantidad'       => 6 * $cantidad,
            'costo_unitario' => round($costoPuente),
            'costo_total'    => round($costoPuente * 6 * $cantidad),
            'proveedor'      => self::buscarNombreProveedor($productos[36], null),
        ];

        // Calzos (IDs 37/38/39): 12 unidades cada uno
        foreach ([37, 38, 39] as $idCalzo) {
            $costoCalzo = self::buscarCostoPorColor($productos[$idCalzo], null);
            $materiales[] = [
                'producto_id'    => $productos[$idCalzo]->id,
                'nombre'         => $productos[$idCalzo]->nombre,
                'unidad'         => 'unidad',
                'cantidad'       => 12 * $cantidad,
                'costo_unitario' => round($costoCalzo),
                'costo_total'    => round($costoCalzo * 12 * $cantidad),
                'proveedor'      => self::buscarNombreProveedor($productos[$idCalzo], null),
            ];
        }

        $costoTotal = array_sum(array_column($materiales, 'costo_total'));
        $costoUnitario = $cantidad > 0 ? $costoTotal / $cantidad : 0;

        return [
            'materiales' => $materiales,
            'costo_total' => round($costoTotal),
            'costo_unitario' => round($costoUnitario),
        ];
    }

    // ✅ APERTURA INTERIOR (IDs diferentes + brazos en ancho)
    protected static function calcularAbatirInterior(array $ventana): array
    {
        $alto = $ventana['alto'];
        $ancho = $ventana['ancho'];
        $colorId = $ventana['color'];
        $productoVidrioId = $ventana['productoVidrio'];
        $proveedorVidrioId = $ventana['proveedorVidrio'];
        $tipoVidrioId = $ventana['tipoVidrio'] ?? null;
        $cantidad = $ventana['cantidad'] ?? 1;

        $idJunquillo = $tipoVidrioId == 1 ? 45 : 35; // Monolítico (45) o Termopanel (35)

        // ✅ IDs ESPECÍFICOS PARA APERTURA INTERIOR
        $perfilIds = [
            32, // Marco (igual)
            134, // ✅ Perfil hoja abatir interior (en lugar de 72)
            34, // Refuerzo marco (igual)
            49, // Refuerzo hoja (igual)
            $idJunquillo, // Junquillo dinámico
            $productoVidrioId, // vidrio
            40,
            41,
            42,
            43,
            44, // tornillos, silicona, tapas (iguales)
            77,
            78,
            79,
            80,
            81,
            82,
            83,
            84,
            85,
            86, // cremona (iguales)
            87,
            88,
            89,
            90,
            91,
            92, // brazos (iguales)
            36, 37, 38, 39, // puente abatible y calzos
            248, 242,       // cerradero y tornillo cerradero
        ];

        $productos = Producto::with(['coloresPorProveedor.proveedor'])
            ->whereIn('id', $perfilIds)
            ->get()
            ->keyBy('id');

        $materiales = [];

        // ✅ Perfiles - MISMAS FÓRMULAS pero con ID 134
        $materiales[] = self::crearLinea($productos[32], 2 * $cantidad, $ancho + 5, $colorId);
        $materiales[] = self::crearLinea($productos[32], 2 * $cantidad, $alto + 5, $colorId);
        $materiales[] = self::crearLinea($productos[134], 2 * $cantidad, $ancho - 48 - 48 + 21, $colorId);
        $materiales[] = self::crearLinea($productos[134], 2 * $cantidad, $alto - 48 - 48 + 16 + 5, $colorId);
        $materiales[] = self::crearLinea($productos[34], 2 * $cantidad, $ancho - 48 - 48 - 20, $colorId);
        $materiales[] = self::crearLinea($productos[34], 2 * $cantidad, $alto - 48 - 48 - 20, $colorId);
        $materiales[] = self::crearLinea($productos[49], 2 * $cantidad, $ancho - 48 - 48 + 16 - 57.25 - 57.25 - 20, $colorId);
        $materiales[] = self::crearLinea($productos[49], 2 * $cantidad, $alto - 48 - 48 + 16 - 57.25 - 57.25 - 20, $colorId);
        $materiales[] = self::crearLinea($productos[$idJunquillo], 2 * $cantidad, $ancho - 48 - 48 + 16 - 57.25 - 57.25, $colorId);
        $materiales[] = self::crearLinea($productos[$idJunquillo], 2 * $cantidad, $alto - 48 - 48 + 16 - 57.25 - 57.25, $colorId);

        // ✅ Vidrio interior
        $anchoHoja   = $ancho - 48 - 48 + 21;
        $altoHoja    = $alto - 48 - 48 + 16 + 5;
        $anchoVidrio = max(0, $ancho - 204);
        $altoVidrio  = max(0, $alto - 204);
        $areaHoja    = ($anchoHoja / 1000) * ($altoHoja / 1000);   // para peso brazo
        $areaVidrio  = ($anchoVidrio / 1000) * ($altoVidrio / 1000);
        self::registrarVidrio($anchoVidrio, $altoVidrio, $cantidad, $productoVidrioId, $proveedorVidrioId);
        $productoVidrio = $productos[$productoVidrioId];
        $costoVidrio = self::buscarCostoPorColor($productoVidrio, $colorId, $proveedorVidrioId);
        $materiales[] = [
            'producto_id' => $productoVidrio->id,
            'nombre' => $productoVidrio->nombre,
            'unidad' => 'm2',
            'cantidad' => round($areaVidrio * $cantidad, 3),
            'costo_unitario' => round($costoVidrio),
            'costo_total' => round($costoVidrio * $areaVidrio * $cantidad),
            'proveedor' => self::buscarNombreProveedor($productoVidrio, $colorId, $proveedorVidrioId),
        ];

        // ✅ Cremona (igual)
        $cremonaId = match (true) {
            $altoHoja >= 2120 => 82,
            $altoHoja >= 1920 => 81,
            $altoHoja >= 1720 => 80,
            $altoHoja >= 1520 => 79,
            $altoHoja >= 1320 => 78,
            $altoHoja >= 1120 => 77,
            $altoHoja >= 920  => 86,
            $altoHoja >= 720  => 85,
            $altoHoja >= 520  => 84,
            $altoHoja >= 210  => 83,
            default => null,
        };

        if ($cremonaId) {
            $cremona = $productos[$cremonaId];
            $costoCremona = self::buscarCostoPorColor($cremona, $colorId);
            $materiales[] = [
                'producto_id' => $cremona->id,
                'nombre' => $cremona->nombre,
                'unidad' => 'unidad',
                'cantidad' => $cantidad,
                'costo_unitario' => round($costoCremona),
                'costo_total' => round($costoCremona * $cantidad),
                'proveedor' => self::buscarNombreProveedor($cremona, $colorId),
            ];

            // Cerradero 13mm (id=248): 2/3/4 según tamaño cremona
            $cerraderosPorHoja = in_array($cremonaId, [83, 84, 85]) ? 2
                : (in_array($cremonaId, [86, 77, 78, 79]) ? 3 : 4);
            $qtdCerraderos = $cerraderosPorHoja * $cantidad;
            $costoCerradero = self::buscarCostoPorColor($productos[248], null);
            $materiales[] = [
                'producto_id'    => $productos[248]->id,
                'nombre'         => $productos[248]->nombre,
                'unidad'         => 'unidad',
                'cantidad'       => $qtdCerraderos,
                'costo_unitario' => round($costoCerradero),
                'costo_total'    => round($costoCerradero * $qtdCerraderos),
                'proveedor'      => self::buscarNombreProveedor($productos[248], null),
            ];

            // Tornillo cerradero 4,2x45 (id=242): 2 por cerradero
            $qtdTornillosCerradero = $qtdCerraderos * 2;
            $costoTornilloCerradero = self::buscarCostoPorColor($productos[242], null);
            $materiales[] = [
                'producto_id'    => $productos[242]->id,
                'nombre'         => $productos[242]->nombre,
                'unidad'         => 'unidad',
                'cantidad'       => $qtdTornillosCerradero,
                'costo_unitario' => round($costoTornilloCerradero),
                'costo_total'    => round($costoTornilloCerradero * $qtdTornillosCerradero),
                'proveedor'      => self::buscarNombreProveedor($productos[242], null),
            ];
        }

        // Brazos van en ANCHO para abatir interior (usa anchoVidrio como dimensión determinante)
        $anchoRefuerzo = $ancho - 48 - 48 + 16 - 57.25 - 57.25 - 20;
        $altoRefuerzo  = $alto  - 48 - 48 + 16 - 57.25 - 57.25 - 20;
        $pesoPerfil   = $productos[134]->peso_por_metro * (2 * $anchoHoja + 2 * $altoHoja) / 1000;
        $pesoRefuerzo = $productos[49]->peso_por_metro * (2 * $anchoRefuerzo + 2 * $altoRefuerzo) / 1000;
        $pesoVidrio   = $productoVidrio->peso_por_metro * $areaVidrio;
        $pesoHoja     = $pesoPerfil + $pesoRefuerzo + $pesoVidrio;

        // Buscar brazo según anchoVidrio y peso (catálogo Cotswold S60)
        $brazoId = null;
        $brazoReglas = [
            ['id' => 92, 'alto_max' => 350,  'peso_max' => 12],  // 8"
            ['id' => 87, 'alto_max' => 400,  'peso_max' => 16],  // 10"
            ['id' => 88, 'alto_max' => 550,  'peso_max' => 20],  // 12"
            ['id' => 89, 'alto_max' => 750,  'peso_max' => 24],  // 16"
            ['id' => 90, 'alto_max' => 1000, 'peso_max' => 28],  // 20"
            ['id' => 91, 'alto_max' => 1100, 'peso_max' => 35],  // 24"
        ];

        foreach ($brazoReglas as $regla) {
            if ($anchoVidrio <= $regla['alto_max'] && $pesoHoja <= $regla['peso_max']) {
                $brazoId = $regla['id'];
                break;
            }
        }

        if ($brazoId) {
            $brazo = $productos[$brazoId];
            $costoBrazo = self::buscarCostoPorColor($brazo, $colorId);
            $materiales[] = [
                'producto_id' => $brazo->id,
                'nombre' => $brazo->nombre,
                'unidad' => 'unidad',
                'cantidad' => 2 * $cantidad,
                'costo_unitario' => round($costoBrazo),
                'costo_total' => round($costoBrazo * 2 * $cantidad),
                'proveedor' => self::buscarNombreProveedor($brazo, $colorId),
            ];
        }

        // ✅ Manilla y herrajes (iguales)
        $manillaId = self::obtenerManillaEstrechaIdPorColor($colorId);
        if ($manillaId) {
            $manilla = ProductoColorProveedor::with('producto')->find($manillaId);
            $materiales[] = [
                'producto_id' => $manilla->producto_id,
                'nombre' => $manilla->producto->nombre,
                'unidad' => 'unidad',
                'cantidad' => $cantidad,
                'costo_unitario' => round($manilla->costo),
                'costo_total' => round($manilla->costo * $cantidad),
                'proveedor' => self::buscarNombreProveedor($manilla->producto, null, $manilla->proveedor_id),
            ];
        }

        $materiales[] = self::crearHerraje($productos[44], $alto, $ancho, ceil((((($alto * $ancho) / 10000) * 2) * 0.7) / 300 + 1) * $cantidad, $colorId);
        $materiales[] = self::crearHerraje($productos[40], $alto, $ancho, ceil((($alto / 250) * 2 + ($ancho / 250) * 2) * $cantidad), $colorId);
        $materiales[] = self::crearHerraje($productos[41], $alto, $ancho, ceil((($alto * 2) / 500 + ($ancho * 2) / 500) * $cantidad), $colorId);
        $materiales[] = self::crearHerraje($productos[42], $alto, $ancho, ceil((($alto * 2) / 500 + ($ancho * 2) / 500) * $cantidad), $colorId);
        $materiales[] = self::crearHerraje($productos[43], $alto, $ancho, self::calcularCantidadTapaDesague($ancho) * $cantidad, $colorId);

        // Puente de acristalar abatible (ID 36): 6 unidades
        $costoPuente = self::buscarCostoPorColor($productos[36], null);
        $materiales[] = [
            'producto_id'    => $productos[36]->id,
            'nombre'         => $productos[36]->nombre,
            'unidad'         => 'unidad',
            'cantidad'       => 6 * $cantidad,
            'costo_unitario' => round($costoPuente),
            'costo_total'    => round($costoPuente * 6 * $cantidad),
            'proveedor'      => self::buscarNombreProveedor($productos[36], null),
        ];

        // Calzos (IDs 37/38/39): 12 unidades cada uno
        foreach ([37, 38, 39] as $idCalzo) {
            $costoCalzo = self::buscarCostoPorColor($productos[$idCalzo], null);
            $materiales[] = [
                'producto_id'    => $productos[$idCalzo]->id,
                'nombre'         => $productos[$idCalzo]->nombre,
                'unidad'         => 'unidad',
                'cantidad'       => 12 * $cantidad,
                'costo_unitario' => round($costoCalzo),
                'costo_total'    => round($costoCalzo * 12 * $cantidad),
                'proveedor'      => self::buscarNombreProveedor($productos[$idCalzo], null),
            ];
        }

        $costoTotal = array_sum(array_column($materiales, 'costo_total'));
        $costoUnitario = $cantidad > 0 ? $costoTotal / $cantidad : 0;

        return [
            'materiales' => $materiales,
            'costo_total' => round($costoTotal),
            'costo_unitario' => round($costoUnitario),
        ];
    }




// ✅ NUEVO MÉTODO: Calcular Bay Window
protected static function calcularBayWindow(array $ventana): array
{
    Log::info("🏠 Calculando Bay Window - Parámetros recibidos:", $ventana);
    
    $alto = $ventana['alto'];
    $colorId = $ventana['color'];
    $cantidad = $ventana['cantidad'] ?? 1;
    $tipoVidrioId = $ventana['tipoVidrio'] ?? 2;
    $productoVidrioId = $ventana['productoVidrio'];
    $proveedorVidrioId = $ventana['proveedorVidrio'];
    
    // ✅ Datos específicos de Bay Window del frontend
    $anchoIzquierda = $ventana['ancho_izquierda'] ?? 0;
    $anchoCentro = $ventana['ancho_centro'] ?? 0;
    $anchoDerecha = $ventana['ancho_derecha'] ?? 0;
    
    $tipoVentanaIzquierda = $ventana['tipoVentanaIzquierda'] ?? null;
    $tipoVentanaCentro = $ventana['tipoVentanaCentro'] ?? null;
    $tipoVentanaDerecha = $ventana['tipoVentanaDerecha'] ?? null;
    
    Log::info("🏠 Configuración Bay Window", [
        'alto' => $alto,
        'anchos' => [$anchoIzquierda, $anchoCentro, $anchoDerecha],
        'tipos' => [$tipoVentanaIzquierda, $tipoVentanaCentro, $tipoVentanaDerecha],
        'cantidad' => $cantidad
    ]);
    
    $materialesTotal = [];
    $costoTotal = 0;
    
    // ✅ Calcular cada sección por separado
    $secciones = [
        'izquierda' => [
            'ancho' => $anchoIzquierda,
            'config' => $tipoVentanaIzquierda,
            'nombre' => 'Ventana Izquierda'
        ],
        'centro' => [
            'ancho' => $anchoCentro,
            'config' => $tipoVentanaCentro,
            'nombre' => 'Ventana Centro'
        ],
        'derecha' => [
            'ancho' => $anchoDerecha,
            'config' => $tipoVentanaDerecha,
            'nombre' => 'Ventana Derecha'
        ]
    ];
    
    foreach ($secciones as $posicion => $seccion) {
        if ($seccion['ancho'] > 0 && $seccion['config']) {
            Log::info("🔧 Procesando sección {$posicion}", $seccion);
            
            $resultadoSeccion = self::calcularSeccionBayWindow(
                $ventana,
                $seccion,
                $alto,
                $cantidad,
                $posicion
            );
            
            // Agregar prefijo al nombre para identificar la sección
            foreach ($resultadoSeccion['materiales'] as &$material) {
                $material['nombre'] = "[{$seccion['nombre']}] " . $material['nombre'];
            }
            
            $materialesTotal = array_merge($materialesTotal, $resultadoSeccion['materiales']);
            $costoTotal += $resultadoSeccion['costo_total'];
            
            Log::info("💰 Sección {$posicion} calculada", [
                'costo' => $resultadoSeccion['costo_total'],
                'materiales_count' => count($resultadoSeccion['materiales'])
            ]);
        }
    }
    
    // === ESQUINEROS ===
    // Forma U (frontal + 2 laterales) → 2 esquineros
    // Forma L (frontal + 1 lateral) → 1 esquinero
    $tieneIzquierda = $anchoIzquierda > 0 && !empty($tipoVentanaIzquierda);
    $tieneDerecha   = $anchoDerecha   > 0 && !empty($tipoVentanaDerecha);
    $numEsquineros  = ($tieneIzquierda ? 1 : 0) + ($tieneDerecha ? 1 : 0);

    if ($numEsquineros > 0) {
        // Si el frontal (centro) es corredera → esquinero 70 mm CORREDERA
        // En caso contrario → esquinero 60 mm S60
        $centroEsCorredera = isset($tipoVentanaCentro['tipo']) && (int)$tipoVentanaCentro['tipo'] === 3;

        $idEsquinero = $centroEsCorredera ? 255 : 253; // 70mm CORREDERA : 60mm S60
        $idRefuerzo  = $centroEsCorredera ? 257 : 256; // Refuerzo interior corredera : S60

        $productosEsquineros = Producto::with('coloresPorProveedor.proveedor')
            ->whereIn('id', [$idEsquinero, $idRefuerzo])
            ->get()
            ->keyBy('id');

        $cantTotal = $numEsquineros * $cantidad;

        Log::info("📐 Bay Window - Esquineros", [
            'forma'             => $numEsquineros === 2 ? 'U' : 'L',
            'num_esquineros'    => $numEsquineros,
            'centro_corredera'  => $centroEsCorredera,
            'id_esquinero'      => $idEsquinero,
            'id_refuerzo'       => $idRefuerzo,
            'cantidad_total'    => $cantTotal,
        ]);

        if (isset($productosEsquineros[$idEsquinero])) {
            $matEsquinero = self::crearHerraje($productosEsquineros[$idEsquinero], $alto, $anchoCentro, $cantTotal, $colorId);
            $matEsquinero['nombre'] = '[Esquineros] ' . $matEsquinero['nombre'];
            $materialesTotal[] = $matEsquinero;
            $costoTotal += $matEsquinero['costo_total'];
        }

        if (isset($productosEsquineros[$idRefuerzo])) {
            $matRefuerzo = self::crearHerraje($productosEsquineros[$idRefuerzo], $alto, $anchoCentro, $cantTotal, $colorId);
            $matRefuerzo['nombre'] = '[Esquineros] ' . $matRefuerzo['nombre'];
            $materialesTotal[] = $matRefuerzo;
            $costoTotal += $matRefuerzo['costo_total'];
        }
    }

    Log::info("💰 Bay Window calculada - TOTAL", [
        'costo_total' => $costoTotal,
        'secciones_calculadas' => count(array_filter($secciones, fn($s) => $s['ancho'] > 0)),
        'materiales_count_total' => count($materialesTotal)
    ]);

    return [
        'materiales' => $materialesTotal,
        'costo_total' => round($costoTotal),
        'costo_unitario' => round($costoTotal / max($cantidad, 1)),
    ];
}

// ✅ Procesar cada sección individual
protected static function calcularSeccionBayWindow($ventanaOriginal, $seccion, $alto, $cantidad, $posicion)
{
    $config = $seccion['config'];
    
    // ✅ Si es ventana compuesta (tiene partes)
    if (isset($config['compuesta']) && $config['compuesta'] && isset($config['partes'])) {
        return self::calcularVentanaCompuestaBay($ventanaOriginal, $seccion, $alto, $cantidad, $posicion);
    }
    
    // ✅ Si es ventana simple
    return self::calcularVentanaSimpleBay($ventanaOriginal, $seccion, $alto, $cantidad, $posicion);
}

// ✅ Calcular ventana simple de Bay Window
protected static function calcularVentanaSimpleBay($ventanaOriginal, $seccion, $alto, $cantidad, $posicion)
{
    $config = $seccion['config'];
    
    // ✅ Construir ventana individual para calcular
    $ventanaIndividual = [
        'tipo' => $config['partes'][0]['tipo'] ?? $config['tipo'] ?? 2,
        'alto' => $alto,
        'ancho' => $seccion['ancho'],
        'color' => $ventanaOriginal['color'],
        'productoVidrio' => $ventanaOriginal['productoVidrio'],
        'proveedorVidrio' => $ventanaOriginal['proveedorVidrio'],
        'tipoVidrio' => $ventanaOriginal['tipoVidrio'] ?? 2,
        'cantidad' => $cantidad,
    ];
    
    // ✅ Agregar propiedades específicas según el tipo
    if (isset($config['direccionApertura'])) {
        $ventanaIndividual['direccionApertura'] = $config['direccionApertura'];
    }
    
    if (isset($config['ladoApertura'])) {
        $ventanaIndividual['ladoApertura'] = $config['ladoApertura'];
    }
    
    if (isset($config['hojas_totales'])) {
        $ventanaIndividual['hojas_totales'] = $config['hojas_totales'];
        $ventanaIndividual['hojas_moviles'] = $config['hojas_moviles'] ?? $config['hojas_totales'];
        $ventanaIndividual['hojaMovilSeleccionada'] = $config['hojaMovilSeleccionada'] ?? 1;
        $ventanaIndividual['hoja1AlFrente'] = $config['hoja1AlFrente'] ?? true;
    }
    
    Log::info("🔧 Calculando ventana simple {$posicion}", $ventanaIndividual);
    
    // ✅ Usar el método normal de cálculo
    return self::calcularMateriales($ventanaIndividual);
}

// ✅ Calcular ventana compuesta de Bay Window
protected static function calcularVentanaCompuestaBay($ventanaOriginal, $seccion, $alto, $cantidad, $posicion)
{
    $config = $seccion['config'];
    $partes = $config['partes'] ?? [];
    $numPartes = max(1, count($partes));

    $materialesTotal = [];
    $costoTotal = 0;

    foreach ($partes as $index => $parte) {
        $nombreParte = $index === 0 ? 'Superior' : 'Inferior';

        // Si la parte no tiene alto definido, dividir el alto total en partes iguales
        $altoParte = (isset($parte['alto']) && (float)$parte['alto'] > 0)
            ? (float)$parte['alto']
            : $alto / $numPartes;

        $ventanaParte = [
            'tipo' => $parte['tipo'],
            'alto' => $altoParte,
            'ancho' => $seccion['ancho'],
            'color' => $ventanaOriginal['color'],
            'productoVidrio' => $ventanaOriginal['productoVidrio'],
            'proveedorVidrio' => $ventanaOriginal['proveedorVidrio'],
            'tipoVidrio' => $ventanaOriginal['tipoVidrio'] ?? 2,
            'cantidad' => $cantidad,
        ];
        
        // Agregar propiedades específicas de la parte
        if (isset($parte['direccionApertura'])) {
            $ventanaParte['direccionApertura'] = $parte['direccionApertura'];
        }
        
        if (isset($parte['ladoApertura'])) {
            $ventanaParte['ladoApertura'] = $parte['ladoApertura'];
        }
        
        if (isset($parte['hojas_totales'])) {
            $ventanaParte['hojas_totales'] = $parte['hojas_totales'];
            $ventanaParte['hojas_moviles'] = $parte['hojas_moviles'] ?? $parte['hojas_totales'];
        }
        
        Log::info("🔧 Calculando parte {$nombreParte} de {$posicion}", $ventanaParte);
        
        $resultadoParte = self::calcularMateriales($ventanaParte);
        
        // Agregar prefijo al nombre de materiales
        foreach ($resultadoParte['materiales'] as &$material) {
            $material['nombre'] = "[$nombreParte] " . $material['nombre'];
        }
        
        $materialesTotal = array_merge($materialesTotal, $resultadoParte['materiales']);
        $costoTotal += $resultadoParte['costo_total'];
    }
    
    return [
        'materiales' => $materialesTotal,
        'costo_total' => $costoTotal,
    ];
}

    protected static function calcularCorrederaAndes(array $ventana): array
    {
        $alto = $ventana['alto'];
        $ancho = $ventana['ancho'];
        $colorId = $ventana['color'];
        $productoVidrioId = $ventana['productoVidrio'];
        $proveedorVidrioId = $ventana['proveedorVidrio'];
        $tipoVidrioId = $ventana['tipoVidrio'] ?? 2;
        $hojasTotales = $ventana['hojas_totales'] ?? 2;
        $hojasMoviles = $ventana['hojas_moviles'] ?? 2;
        $cantidad = $ventana['cantidad'] ?? 1;

        $idJunquillo = match ($tipoVidrioId) {
            1 => 95, // Monolítico
            2 => 96, // Termopanel
            default => 96,
        };

        $ids = [
            98, 94, 101, 103, 104, 51,
            105, 106, 107, 108, 109, 110, 111, 112, 113, // cremonas
            114, 115,                                      // carros
            68,                                            // manilla
            $idJunquillo,
            // Herrajes con color
            247, 43, 42, 44,
            // Herrajes sin color
            207, 206, 203, 209, 210,
            37, 38, 39, 200, 242, 246,
            $productoVidrioId,
        ];

        $productos = Producto::with('coloresPorProveedor.proveedor')
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        $materiales = [];

        $addLinea = function ($id, $cant, $largo) use (&$materiales, $productos, $colorId) {
            $producto = $productos[$id];
            $largoMt = $largo / 1000;
            $costoBarra = self::buscarCostoPorColor($producto, $colorId);
            $costoPorMetro = $producto->largo_total > 0 ? $costoBarra / $producto->largo_total : 0;
            $materiales[] = [
                'producto_id' => $producto->id,
                'nombre' => $producto->nombre,
                'unidad' => 'm',
                'cantidad' => round($cant * $largoMt, 3),
                'costo_unitario' => round($costoPorMetro),
                'costo_total' => round($cant * $largoMt * $costoPorMetro),
                'proveedor' => self::buscarNombreProveedor($producto, $colorId),
            ];
        };

        // Fórmulas verificadas contra Winperfil (cotización #305, dic-2026): las hojas se
        // traslapan, por eso el ancho de hoja es ancho/2 + 2,4 (antes ancho/2 − 34, 36 mm corto).
        $anchoHoja = ($ancho / 2) + 2.4;
        $altoHoja  = $alto - 62.6;

        $addLinea(98, 2 * $cantidad, $ancho + 5);
        $addLinea(98, 2 * $cantidad, $alto + 5);
        $addLinea(94, 4 * $cantidad, $anchoHoja);
        $addLinea(94, 4 * $cantidad, $altoHoja);
        $addLinea($idJunquillo, 4 * $cantidad, $anchoHoja - 109);
        $addLinea($idJunquillo, 4 * $cantidad, $altoHoja - 109);
        $addLinea(101, 2 * $cantidad, $alto - 67.7);
        $addLinea(103, 4 * $cantidad, $anchoHoja - 129);
        $addLinea(103, 4 * $cantidad, $altoHoja - 129);
        $addLinea(104, 2 * $cantidad, $ancho - 80);
        $addLinea(104, 2 * $cantidad, $alto - 80);
        $addLinea(51, 2 * $cantidad, $ancho - 44 - 44 - 1);

        $anchoVidrio = max(0, $anchoHoja - 109 - 6);
        $altoVidrio  = max(0, $altoHoja - 109 - 6);
        $areaVidrio  = ($anchoVidrio / 1000) * ($altoVidrio / 1000);
        self::registrarVidrio($anchoVidrio, $altoVidrio, $hojasTotales * $cantidad, $productoVidrioId, $proveedorVidrioId);

        $productoVidrio = $productos[$productoVidrioId];
        $costoVidrio = self::buscarCostoPorColor($productoVidrio, $colorId, $proveedorVidrioId);

        $materiales[] = [
            'producto_id' => $productoVidrio->id,
            'nombre' => $productoVidrio->nombre,
            'unidad' => 'm2',
            'cantidad' => round($areaVidrio * $hojasTotales * $cantidad, 3),
            'costo_unitario' => round($costoVidrio),
            'costo_total' => round($costoVidrio * $areaVidrio * $hojasTotales * $cantidad),
            'proveedor' => self::buscarNombreProveedor($productoVidrio, $colorId, $proveedorVidrioId),
        ];

        $pesoHoja = $productos[94]->peso_por_metro * ($altoVidrio / 1000)
            + $productos[$idJunquillo]->peso_por_metro * ($altoVidrio / 1000)
            + $productoVidrio->peso_por_metro * $areaVidrio
            + $productos[103]->peso_por_metro * ($altoVidrio / 1000);

        $carroId = $pesoHoja <= 45 ? 114 : 115;
        $carro = $productos[$carroId];
        $costoCarro = self::buscarCostoPorColor($carro, $colorId);
        $materiales[] = [
            'producto_id' => $carro->id,
            'nombre' => $carro->nombre,
            'unidad' => 'unidad',
            'cantidad' => $hojasMoviles * 2 * $cantidad,
            'costo_unitario' => round($costoCarro),
            'costo_total' => round($costoCarro * $hojasMoviles * 2 * $cantidad),
            'proveedor' => self::buscarNombreProveedor($carro, $colorId),
        ];

        // Cremona según altoVidrio = alto - 178 (cremona debe cubrir el panel)
        $cremonaId = null;
        $ranges = [
            [400,  578,  111], // altoVidrio ≤ 400mm
            [579,  778,  112], // altoVidrio ≤ 600mm
            [779,  978,  113], // altoVidrio ≤ 800mm
            [979,  1178, 105], // altoVidrio ≤ 1000mm
            [1179, 1378, 106], // altoVidrio ≤ 1200mm
            [1379, 1578, 107], // altoVidrio ≤ 1400mm
            [1579, 1778, 108], // altoVidrio ≤ 1600mm
            [1779, 1978, 109], // altoVidrio ≤ 1800mm
            [1979, 2500, 110], // altoVidrio ≤ 2000mm
        ];
        foreach ($ranges as [$min, $max, $id]) {
            if ($alto >= $min && $alto <= $max) {
                $cremonaId = $id;
                break;
            }
        }

        if ($cremonaId) {
            $cremona = $productos[$cremonaId];
            $costoCremona = self::buscarCostoPorColor($cremona, $colorId);
            $materiales[] = [
                'producto_id' => $cremona->id,
                'nombre' => $cremona->nombre,
                'unidad' => 'unidad',
                'cantidad' => $hojasMoviles * $cantidad,
                'costo_unitario' => round($costoCremona),
                'costo_total' => round($costoCremona * $hojasMoviles * $cantidad),
                'proveedor' => self::buscarNombreProveedor($cremona, $colorId),
            ];
        }

        // Manilla (id=68): 1 por hoja móvil
        $manilla = $productos[68];
        $costoManilla = self::buscarCostoPorColor($manilla, $colorId);
        $materiales[] = [
            'producto_id'    => $manilla->id,
            'nombre'         => $manilla->nombre,
            'unidad'         => 'unidad',
            'cantidad'       => $hojasMoviles * $cantidad,
            'costo_unitario' => round($costoManilla),
            'costo_total'    => round($costoManilla * $hojasMoviles * $cantidad),
            'proveedor'      => self::buscarNombreProveedor($manilla, $colorId),
        ];

        // ─── Herrajes adicionales ────────────────────────────────────────────────
        $addAcc = function (int $id, float $qtd, string $unidad = 'unidad') use (&$materiales, $productos, $colorId, $cantidad) {
            $prod  = $productos[$id];
            $costo = self::buscarCostoPorColor($prod, $colorId);
            $materiales[] = [
                'producto_id'    => $prod->id,
                'nombre'         => $prod->nombre,
                'unidad'         => $unidad,
                'cantidad'       => round($qtd * $cantidad, 3),
                'costo_unitario' => round($costo),
                'costo_total'    => round($costo * $qtd * $cantidad),
                'proveedor'      => self::buscarNombreProveedor($prod, $colorId),
            ];
        };

        $addAccNC = function (int $id, float $qtd, string $unidad = 'unidad') use (&$materiales, $productos, $cantidad) {
            $prod  = $productos[$id];
            $costo = self::buscarCostoPorColor($prod, null);
            $materiales[] = [
                'producto_id'    => $prod->id,
                'nombre'         => $prod->nombre,
                'unidad'         => $unidad,
                'cantidad'       => round($qtd * $cantidad, 3),
                'costo_unitario' => round($costo),
                'costo_total'    => round($costo * $qtd * $cantidad),
                'proveedor'      => self::buscarNombreProveedor($prod, null),
            ];
        };

        // ── Con color ──────────────────────────────────────────────────────────
        $addAcc(247, 2); // Tope Estanco Marco Doble Riel
        $qtdTapaDesague = $ancho <= 800 ? 2 : ($ancho <= 1500 ? 3 : 4);
        $addAcc(43, $qtdTapaDesague);
        $qtdSilicona = ((($ancho * $alto) / 10000) * 2 * 0.7) / 300;
        $addAcc(44, $qtdSilicona);

        // ── Sin color ──────────────────────────────────────────────────────────
        $qtdTornillosAmo = round(($alto * 2 / 500) + ($ancho * 2 / 500));
        $addAccNC(206, $qtdTornillosAmo);
        $addAcc(42, $qtdTornillosAmo);

        $qtdSeguroAnti = $hojasMoviles;
        $addAccNC(207, $qtdSeguroAnti);
        $addAccNC(203, $hojasMoviles * 2);

        $qtdFelpa = (($alto * 6) + ($ancho * 8)) / 1000;
        $addAccNC(209, $qtdFelpa, 'm');

        $addAccNC(210, 12);
        $addAccNC(37, 12);
        $addAccNC(38, 12);
        $addAccNC(39, 12);

        $cerraderosPorHoja = in_array($cremonaId, [111, 112, 113]) ? 2
            : (in_array($cremonaId, [105, 106, 107, 108]) ? 3 : 4);
        $qtdCerraderos = $cerraderosPorHoja * $hojasMoviles;
        $addAccNC(200, $qtdCerraderos);
        $addAccNC(242, ($qtdCerraderos * 2) + ($qtdSeguroAnti * 2));

        $qtdAutoPerf = round(($alto / 250) * 2 + ($ancho / 250) * 2 + ($ancho / 250) * 4 + ($alto / 250) * 2);
        $addAccNC(246, $qtdAutoPerf); // Tornillo Autoperforante 3,9x13

        $costoTotal = array_sum(array_column($materiales, 'costo_total'));
        return [
            'materiales' => $materiales,
            'costo_total' => round($costoTotal),
            'costo_unitario' => round($costoTotal / max($cantidad, 1)),
        ];
    }

    protected static function calcularCorrederaMonorriel(array $ventana): array
    {
        $alto = $ventana['alto'];
        $ancho = $ventana['ancho'];
        $colorId = $ventana['color'];
        $productoVidrioId = $ventana['productoVidrio'];
        $proveedorVidrioId = $ventana['proveedorVidrio'];
        $tipoVidrioId = $ventana['tipoVidrio'] ?? 2;
        $hojasTotales = $ventana['hojas_totales'] ?? 2;
        $hojasMoviles = 1; // Monorriel: siempre 1 hoja móvil
        $cantidad = $ventana['cantidad'] ?? 1;

        $idJunquillo = match ($tipoVidrioId) {
            1 => 95, // Monolítico
            2 => 96, // Termopanel
            default => 96,
        };

        $ids = [
            99, 94, 100, 101, 103, 104, 51,
            105, 106, 107, 108, 109, 110, 111, 112, 113, 114, 115,
            68,                                       // manilla
            $idJunquillo,
            // Herrajes con color
            243, 245, 43, 42, 44,
            // Herrajes sin color
            207, 206, 203, 209, 244,
            37, 38, 39, 200, 242, 246,
            $productoVidrioId,
        ];

        $productos = Producto::with('coloresPorProveedor.proveedor')
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        $materiales = [];

        $addLinea = function ($id, $cant, $largo) use (&$materiales, $productos, $colorId) {
            $producto = $productos[$id];
            $largoMt = $largo / 1000;
            $costoBarra = self::buscarCostoPorColor($producto, $colorId);
            $costoPorMetro = $producto->largo_total > 0 ? $costoBarra / $producto->largo_total : 0;
            $materiales[] = [
                'producto_id' => $producto->id,
                'nombre' => $producto->nombre,
                'unidad' => 'm',
                'cantidad' => round($cant * $largoMt, 3),
                'costo_unitario' => round($costoPorMetro),
                'costo_total' => round($cant * $largoMt * $costoPorMetro),
                'proveedor' => self::buscarNombreProveedor($producto, $colorId),
            ];
        };

        $addLinea(99, 2 * $cantidad, $ancho + 5);
        $addLinea(99, 2 * $cantidad, $alto + 5);
        $addLinea(94, 2 * $cantidad, (($ancho / 2) - 44 + 8 + 33 + 5));
        $addLinea(94, 2 * $cantidad, $alto - 44 - 44 + 20 + 5);
        $addLinea(94, 1 * $cantidad, $alto - 36 - 36 + 4); //hoja que se usa para dividir el marco de la ventana entre hoja fija y móvil
        $addLinea($idJunquillo, 2 * $cantidad, ((($ancho / 2) - 44 + 8 + 33 + 5)) - 109);
        $addLinea($idJunquillo, 2 * $cantidad, ($alto - 44 - 44 + 20 + 5 - 109));
        $addLinea($idJunquillo, 2 * $cantidad, (($ancho / 2) - 36 - 19));
        $addLinea($idJunquillo, 2 * $cantidad, $alto - 37 - 37);
        $addLinea(101, 2 * $cantidad, (($ancho / 2) - 44 + 8 + 33 + 5) - 117); //traslapo
        $addLinea(103, 2 * $cantidad, (($ancho - 88 + 16) / 2 + 33 + 5) - 117); //refuerzo hoja andes
        $addLinea(103, 2 * $cantidad, ($alto - 44 - 44 + 20 + 5) - 117); //refuerzo hoja andes
        $addLinea(103, 1 * $cantidad, $alto - 36 - 36 + 4 - 80); //refuerzo hoja andes
        $addLinea(104, 2 * $cantidad, $ancho + 5 - 84); //refuerzo marco
        $addLinea(104, 2 * $cantidad, $alto + 5 - 84); //Refuerzo marco
        $addLinea(51, 2 * $cantidad, $ancho - 44 - 44 - 1); //riel aluminio
        $addLinea(100, 2 * $cantidad, ($ancho / 2) - 36 - 36); //tapa
        $addLinea(100, 1 * $cantidad, $alto - 36 - 36); // tapa


        // Vidrio hoja móvil (va dentro del perfil hoja)
        $anchoVidrio = max(0, (($ancho - 88 + 16) / 2 + 33 + 5) - 109 - 6);
        $altoVidrio  = max(0, ($alto - 44 - 44 + 20 + 5) - 109 - 6);
        $areaVidrio  = ($anchoVidrio / 1000) * ($altoVidrio / 1000);
        self::registrarVidrio($anchoVidrio, $altoVidrio, $hojasMoviles * $cantidad, $productoVidrioId, $proveedorVidrioId);

        // Vidrio hoja fija (directo al marco con junquillo)
        $anchoVidrioFijo = max(0, ($ancho / 2) - 36 - 19 - 6);
        $altoVidrioFijo  = max(0, ($alto - 37 - 37) - 6);
        $areaVidrioFijo  = ($anchoVidrioFijo / 1000) * ($altoVidrioFijo / 1000);

        $hojasFijas = $hojasTotales - $hojasMoviles;
        if ($hojasFijas > 0) { self::registrarVidrio($anchoVidrioFijo, $altoVidrioFijo, $hojasFijas * $cantidad, $productoVidrioId, $proveedorVidrioId); }

        $productoVidrio = $productos[$productoVidrioId];
        $costoVidrio = self::buscarCostoPorColor($productoVidrio, $colorId, $proveedorVidrioId);

        // Hoja(s) móvil(es)
        $materiales[] = [
            'producto_id'    => $productoVidrio->id,
            'nombre'         => $productoVidrio->nombre . ' (hoja móvil)',
            'unidad'         => 'm2',
            'cantidad'       => round($areaVidrio * $hojasMoviles * $cantidad, 3),
            'costo_unitario' => round($costoVidrio),
            'costo_total'    => round($costoVidrio * $areaVidrio * $hojasMoviles * $cantidad),
            'proveedor'      => self::buscarNombreProveedor($productoVidrio, $colorId, $proveedorVidrioId),
        ];

        // Hoja(s) fija(s)
        if ($hojasFijas > 0) {
            $materiales[] = [
                'producto_id'    => $productoVidrio->id,
                'nombre'         => $productoVidrio->nombre . ' (hoja fija)',
                'unidad'         => 'm2',
                'cantidad'       => round($areaVidrioFijo * $hojasFijas * $cantidad, 3),
                'costo_unitario' => round($costoVidrio),
                'costo_total'    => round($costoVidrio * $areaVidrioFijo * $hojasFijas * $cantidad),
                'proveedor'      => self::buscarNombreProveedor($productoVidrio, $colorId, $proveedorVidrioId),
            ];
        }

        $pesoHoja = $productos[94]->peso_por_metro * ($altoVidrio / 1000)
            + $productos[$idJunquillo]->peso_por_metro * ($altoVidrio / 1000)
            + $productoVidrio->peso_por_metro * $areaVidrio
            + $productos[103]->peso_por_metro * ($altoVidrio / 1000);

        $carroId = $pesoHoja <= 45 ? 114 : 115;
        $carro = $productos[$carroId];
        $costoCarro = self::buscarCostoPorColor($carro, $colorId);
        $materiales[] = [
            'producto_id' => $carro->id,
            'nombre' => $carro->nombre,
            'unidad' => 'unidad',
            'cantidad' => $hojasMoviles * 2 * $cantidad,
            'costo_unitario' => round($costoCarro),
            'costo_total' => round($costoCarro * $hojasMoviles * 2 * $cantidad),
            'proveedor' => self::buscarNombreProveedor($carro, $colorId),
        ];

        // Cremona según altoVidrio = alto - 178 (cremona debe cubrir el panel)
        $cremonaId = null;
        $ranges = [
            [400,  578,  111], // altoVidrio ≤ 400mm
            [579,  778,  112], // altoVidrio ≤ 600mm
            [779,  978,  113], // altoVidrio ≤ 800mm
            [979,  1178, 105], // altoVidrio ≤ 1000mm
            [1179, 1378, 106], // altoVidrio ≤ 1200mm
            [1379, 1578, 107], // altoVidrio ≤ 1400mm
            [1579, 1778, 108], // altoVidrio ≤ 1600mm
            [1779, 1978, 109], // altoVidrio ≤ 1800mm
            [1979, 2500, 110], // altoVidrio ≤ 2000mm
        ];
        foreach ($ranges as [$min, $max, $id]) {
            if ($alto >= $min && $alto <= $max) {
                $cremonaId = $id;
                break;
            }
        }

        if ($cremonaId) {
            $cremona = $productos[$cremonaId];
            $costoCremona = self::buscarCostoPorColor($cremona, $colorId);
            $materiales[] = [
                'producto_id' => $cremona->id,
                'nombre' => $cremona->nombre,
                'unidad' => 'unidad',
                'cantidad' => $hojasMoviles * $cantidad,
                'costo_unitario' => round($costoCremona),
                'costo_total' => round($costoCremona * $hojasMoviles * $cantidad),
                'proveedor' => self::buscarNombreProveedor($cremona, $colorId),
            ];
        }

        // Manilla (id=68): 1 por hoja móvil
        $manilla = $productos[68];
        $costoManilla = self::buscarCostoPorColor($manilla, $colorId);
        $materiales[] = [
            'producto_id'    => $manilla->id,
            'nombre'         => $manilla->nombre,
            'unidad'         => 'unidad',
            'cantidad'       => $hojasMoviles * $cantidad,
            'costo_unitario' => round($costoManilla),
            'costo_total'    => round($costoManilla * $hojasMoviles * $cantidad),
            'proveedor'      => self::buscarNombreProveedor($manilla, $colorId),
        ];

        // ─── Herrajes adicionales ────────────────────────────────────────────────
        $addAcc = function (int $id, float $qtd, string $unidad = 'unidad') use (&$materiales, $productos, $colorId, $cantidad) {
            $prod  = $productos[$id];
            $costo = self::buscarCostoPorColor($prod, $colorId);
            $materiales[] = [
                'producto_id'    => $prod->id,
                'nombre'         => $prod->nombre,
                'unidad'         => $unidad,
                'cantidad'       => round($qtd * $cantidad, 3),
                'costo_unitario' => round($costo),
                'costo_total'    => round($costo * $qtd * $cantidad),
                'proveedor'      => self::buscarNombreProveedor($prod, $colorId),
            ];
        };

        $addAccNC = function (int $id, float $qtd, string $unidad = 'unidad') use (&$materiales, $productos, $cantidad) {
            $prod  = $productos[$id];
            $costo = self::buscarCostoPorColor($prod, null);
            $materiales[] = [
                'producto_id'    => $prod->id,
                'nombre'         => $prod->nombre,
                'unidad'         => $unidad,
                'cantidad'       => round($qtd * $cantidad, 3),
                'costo_unitario' => round($costo),
                'costo_total'    => round($costo * $qtd * $cantidad),
                'proveedor'      => self::buscarNombreProveedor($prod, null),
            ];
        };

        // ── Con color ──────────────────────────────────────────────────────────
        $addAcc(243, 2);  // Tope Estanco Monorriel
        $addAcc(245, 2);  // Conector Poste Vertical Andes 66
        $qtdTapaDesague = $ancho <= 800 ? 2 : ($ancho <= 1500 ? 3 : 4);
        $addAcc(43, $qtdTapaDesague);
        $qtdSilicona = ((($ancho * $alto) / 10000) * 2 * 0.7) / 300;
        $addAcc(44, $qtdSilicona);

        // ── Sin color ──────────────────────────────────────────────────────────
        $qtdTornillosAmo = round(($alto * 2 / 500) + ($ancho * 2 / 500));
        $addAccNC(206, $qtdTornillosAmo);
        $addAcc(42, $qtdTornillosAmo);

        $qtdSeguroAnti = $hojasMoviles;
        $addAccNC(207, $qtdSeguroAnti);
        $addAccNC(203, $hojasMoviles * 2);

        $qtdFelpa = (($alto * 6) + ($ancho * 8)) / 1000;
        $addAccNC(209, $qtdFelpa, 'm');

        $addAccNC(244, 12); // Puente Acristalar Monorriel
        $addAccNC(37, 12);
        $addAccNC(38, 12);
        $addAccNC(39, 12);

        // Cerradero: cremonas 111-113 (cortas) → 2, 105-108 (medias) → 3, 109-110 (altas) → 4
        $cerraderosPorHoja = in_array($cremonaId, [111, 112, 113]) ? 2
            : (in_array($cremonaId, [105, 106, 107, 108]) ? 3 : 4);
        $qtdCerraderos = $cerraderosPorHoja * $hojasMoviles;
        $addAccNC(200, $qtdCerraderos);
        $addAccNC(242, ($qtdCerraderos * 2) + ($qtdSeguroAnti * 2));

        $qtdAutoPerf = round(($alto / 250) * 2 + ($ancho / 250) * 2 + ($ancho / 250) * 4 + ($alto / 250) * 2);
        $addAccNC(246, $qtdAutoPerf); // Tornillo Autoperforante 3,9x13

        $costoTotal = array_sum(array_column($materiales, 'costo_total'));
        return [
            'materiales' => $materiales,
            'costo_total' => round($costoTotal),
            'costo_unitario' => round($costoTotal / max($cantidad, 1)),
        ];
    }


    public static function obtenerManillaEstrechaIdPorColor($colorId)
    {
        return match ($colorId) {
            1 => 122, // Blanco
            4 => 123, // Roble o Nogal
            2 => 124, // Negro o Grafito
            default => null,
        };
    }







    protected static function crearLinea($producto, $cantidad, $largoMm, $colorId)
    {
        $largoMm = max(0, $largoMm); // Guard: negative lengths produce negative costs
        $largoMt = $largoMm / 1000;
        $costoBarra = self::buscarCostoPorColor($producto, $colorId);
        $costoPorMetro = $producto->largo_total > 0 ? $costoBarra / $producto->largo_total : 0;
        $costoTotal = $cantidad * $largoMt * $costoPorMetro;

        Log::info("🔧 crearLinea", [
            'producto_id' => $producto->id,
            'producto_nombre' => $producto->nombre,
            'color_id_recibido' => $colorId,
            'costo_barra' => $costoBarra,
            'largo_total' => $producto->largo_total,
            'costo_por_metro' => $costoPorMetro,
        ]);

        return [
            'producto_id' => $producto->id,
            'nombre' => $producto->nombre,
            'unidad' => 'm',
            'cantidad' => round($cantidad * $largoMt, 3),
            'costo_unitario' => round($costoPorMetro),
            'costo_total' => round($costoTotal),
            'proveedor' => self::buscarNombreProveedor($producto, $colorId)
        ];
    }

    protected static function crearHerraje($producto, $alto, $ancho, $cantidad = null, $colorId = 3)
    {
        $cantidad = $cantidad ?? 6;
        $costoUnitario = self::buscarCostoPorColor($producto, $colorId);
        return [
            'producto_id' => $producto->id,
            'nombre' => $producto->nombre,
            'unidad' => 'unidad',
            'cantidad' => $cantidad,
            'costo_unitario' => round($costoUnitario),
            'costo_total' => round($costoUnitario * $cantidad),
            'proveedor' => self::buscarNombreProveedor($producto, $colorId),
        ];
    }


    public static function buscarCostoPorColor($producto, $colorId = null, $proveedorId = null)
    {
        $colorData = self::encontrarColorProveedor($producto, $colorId, $proveedorId);
        
        Log::info("💰 buscarCostoPorColor", [
            'producto_id' => $producto->id,
            'producto_nombre' => $producto->nombre,
            'color_id_solicitado' => $colorId,
            'proveedor_id_solicitado' => $proveedorId,
            'color_encontrado_id' => $colorData?->color_id,
            'proveedor_encontrado_id' => $colorData?->proveedor_id,
            'costo' => $colorData?->costo ?? 0,
        ]);
        
        return $colorData?->costo ?? 0;
    }

    protected static function buscarNombreProveedor($producto, $colorId = null, $proveedorId = null)
    {
        $colorData = self::encontrarColorProveedor($producto, $colorId, $proveedorId);
        return $colorData?->proveedor?->nombre ?? 'N/A';
    }

    protected static function encontrarColorProveedor($producto, $colorId = null, $proveedorId = null)
    {
        Log::info("🔍 encontrarColorProveedor - Inicio", [
            'producto_id' => $producto->id,
            'producto_nombre' => $producto->nombre,
            'color_id' => $colorId,
            'proveedor_id' => $proveedorId,
            'colores_disponibles' => $producto->coloresPorProveedor->map(fn($cpp) => [
                'id' => $cpp->id,
                'color_id' => $cpp->color_id,
                'proveedor_id' => $cpp->proveedor_id,
                'costo' => $cpp->costo,
            ])->toArray()
        ]);
        
        // 1. Buscar por color y proveedor exacto
        if ($colorId && $proveedorId) {
            $match = $producto->coloresPorProveedor->first(
                fn($item) =>
                $item->color_id == $colorId && $item->proveedor_id == $proveedorId
            );
            if ($match) {
                Log::info("✅ Encontrado por color + proveedor exacto", [
                    'color_id' => $match->color_id,
                    'proveedor_id' => $match->proveedor_id,
                    'costo' => $match->costo
                ]);
                return $match;
            }
        }

        // 2. Buscar por proveedor (si es vidrio o específico)
        if ($proveedorId && in_array($producto->tipo_producto_id, [1, 2])) {
            $match = $producto->coloresPorProveedor->first(fn($item) => $item->proveedor_id == $proveedorId);
            if ($match) {
                Log::info("✅ Encontrado por proveedor (vidrio)", [
                    'color_id' => $match->color_id,
                    'proveedor_id' => $match->proveedor_id,
                    'costo' => $match->costo
                ]);
                return $match;
            }
        }

        // 3. Buscar por color
        if ($colorId) {
            $match = $producto->coloresPorProveedor->first(fn($item) => $item->color_id == $colorId);
            if ($match) {
                Log::info("✅ Encontrado solo por color", [
                    'color_id' => $match->color_id,
                    'proveedor_id' => $match->proveedor_id,
                    'costo' => $match->costo
                ]);
                return $match;
            } else {
                // ⚠️ Color no encontrado - intentar fallback
                Log::warning("⚠️ Color NO encontrado - Intentando fallback sin color", [
                    'producto_id' => $producto->id,
                    'producto_nombre' => $producto->nombre,
                    'color_solicitado' => $colorId,
                    'tipo_producto_id' => $producto->tipo_producto_id
                ]);
                // Intentar buscar primer registro sin filtro de color (útil para refuerzos y productos estructurales)
                $match = $producto->coloresPorProveedor->first();
                if ($match) {
                    Log::info("✅ Usando primer costo disponible (producto sin color específico)", [
                        'color_id' => $match->color_id,
                        'proveedor_id' => $match->proveedor_id,
                        'costo' => $match->costo
                    ]);
                    return $match;
                }
                return null;
            }
        }

        // 4. Último recurso: primer proveedor disponible (cuando no se especifica color)
        $match = $producto->coloresPorProveedor->first();
        if ($match) {
            Log::info("⚠️ Usando primer proveedor disponible (sin color especificado)", [
                'color_id' => $match?->color_id,
                'proveedor_id' => $match?->proveedor_id,
                'costo' => $match?->costo
            ]);
            return $match;
        }
        
        // Si no hay ningún costo disponible, devolver null
        Log::warning("❌ No se encontró ningún costo disponible para este producto");
        return null;
    }

    protected static function calcularCantidadTapaDesague($ancho)
    {
        return $ancho <= 800 ? 2 : ($ancho <= 1500 ? 3 : 4);
    }

    protected static function calcularCantidadTapaTornillo($alto, $ancho)
    {
        return (($alto * 2) / 500 + ($ancho * 2) / 500);
    }

    // VENTANA COMPUESTA FLEXIBLE (tipo 54)
    protected static function calcularCompuestaFlexible(array $ventana): array
    {
        $alto        = $ventana['alto'];
        $ancho       = $ventana['ancho'];
        $orientacion = $ventana['orientacionComp'] ?? 'horizontal';
        $itemsComp   = $ventana['itemsComp'] ?? [];
        $colorId     = $ventana['color'];
        $cantidad    = $ventana['cantidad'] ?? 1;

        if (empty($itemsComp)) {
            return ['materiales' => [], 'costo_total' => 0, 'costo_unitario' => 0];
        }

        // Normalizar porcentajes (si no suman 100, repartir igual)
        $totalPct = array_sum(array_column($itemsComp, 'sizePercent'));
        if ($totalPct <= 0) {
            $pctIgual = 100 / count($itemsComp);
            foreach ($itemsComp as &$it) {
                $it['sizePercent'] = $pctIgual;
            }
            unset($it);
            $totalPct = 100;
        }

        // Cargar acople mini (id=252) con color
        $acopleProduct = Producto::with(['coloresPorProveedor.proveedor'])->find(252);

        $materialesAgregados = [];
        $costoTotal = 0;

        foreach ($itemsComp as $item) {
            $pct = ($item['sizePercent'] ?? (100 / count($itemsComp))) / $totalPct;

            // Dimensiones según orientación
            if ($orientacion === 'horizontal') {
                $anchoSeccion = round($ancho * $pct);
                $altoSeccion  = $alto;
            } else {
                $anchoSeccion = $ancho;
                $altoSeccion  = round($alto * $pct);
            }

            // Sección compuesta anidada (generada al usar botones de borde con cambio de orientación)
            if (($item['tipo'] ?? null) === 'compuesta') {
                $ventanaAnidada = array_merge($ventana, [
                    'tipo'            => 54,
                    'ancho'           => $anchoSeccion,
                    'alto'            => $altoSeccion,
                    'cantidad'        => $cantidad,
                    'orientacionComp' => $item['orientacion'] ?? 'horizontal',
                    'itemsComp'       => $item['items'] ?? [],
                ]);
                $resultado = self::calcularCompuestaFlexible($ventanaAnidada);
            } else {
                // Sección simple
                $ventanaSeccion = array_merge($ventana, [
                    'tipo'              => $item['tipo'] ?? 2,
                    'ancho'             => $anchoSeccion,
                    'alto'              => $altoSeccion,
                    'cantidad'          => $cantidad,
                    'direccionApertura' => $item['direccionApertura'] ?? ($ventana['direccionApertura'] ?? 'exterior'),
                    'ladoApertura'      => $item['ladoApertura']      ?? ($ventana['ladoApertura']      ?? 'derecha'),
                ]);
                $resultado = self::calcularMateriales($ventanaSeccion);
            }

            // Agregar materiales fusionando por producto_id
            foreach ($resultado['materiales'] as $mat) {
                $pid = $mat['producto_id'];
                if (isset($materialesAgregados[$pid])) {
                    $materialesAgregados[$pid]['cantidad']    += $mat['cantidad'];
                    $materialesAgregados[$pid]['costo_total'] += $mat['costo_total'];
                } else {
                    $materialesAgregados[$pid] = $mat;
                }
            }

            $costoTotal += $resultado['costo_total'];
        }

        // Acople mini (id=252): (n-1) uniones × longitud según orientación
        $nJoints = count($itemsComp) - 1;
        if ($nJoints > 0 && $acopleProduct) {
            $longitudAcople = $orientacion === 'horizontal' ? $alto : $ancho;
            $lineaAcople    = self::crearLinea($acopleProduct, $nJoints * $cantidad, $longitudAcople, $colorId);
            $pid = $acopleProduct->id;
            if (isset($materialesAgregados[$pid])) {
                $materialesAgregados[$pid]['cantidad']    += $lineaAcople['cantidad'];
                $materialesAgregados[$pid]['costo_total'] += $lineaAcople['costo_total'];
            } else {
                $materialesAgregados[$pid] = $lineaAcople;
            }
            $costoTotal += $lineaAcople['costo_total'];
        }

        $costoUnitario = $cantidad > 0 ? $costoTotal / $cantidad : 0;

        return [
            'materiales'     => array_values($materialesAgregados),
            'costo_total'    => round($costoTotal),
            'costo_unitario' => round($costoUnitario),
        ];
    }

    // ✅ VENTANA COMPUESTA AL42 - ALUMINIO CON PALILLOS DIVISORES
    protected static function calcularCompuestaAL42(array $ventana): array
    {
        Log::info("🪟 Calculando Ventana Compuesta AL42 - Parámetros recibidos:", $ventana);

        $alto = $ventana['alto'];
        $ancho = $ventana['ancho'];
        $colorId = $ventana['color'];
        $cantidad = $ventana['cantidad'] ?? 1;
        
        // Configuración de la cuadrícula
        $filas = $ventana['filas'] ?? 1; // Número de filas (divisiones horizontales + 1)
        $columnas = $ventana['columnas'] ?? 1; // Número de columnas (divisiones verticales + 1)
        $altosFilas = $ventana['altos_filas'] ?? []; // Array con alto de cada fila en mm
        $anchosColumnas = $ventana['anchos_columnas'] ?? []; // Array con ancho de cada columna en mm
        $secciones = $ventana['secciones'] ?? []; // Array de arrays con tipo de cada sección
        
        Log::info("📐 Configuración cuadrícula:", [
            'filas' => $filas,
            'columnas' => $columnas,
            'altos_filas' => $altosFilas,
            'anchos_columnas' => $anchosColumnas,
            'secciones' => $secciones
        ]);

        $materiales = [];

        // Definir IDs de perfiles que se van a usar
        $perfilIds = [
            148, // Marco superior/inferior y palillos horizontales
            149, // Marco lateral y palillos verticales
            150, // Junquillo fijo AL42
            152, // Hoja proyectante superior
            154, // Hoja proyectante inferior
            155, // Hoja proyectante lateral
        ];

        // Cargar productos indexados por ID
        $productos = Producto::with('coloresPorProveedor.proveedor')
            ->whereIn('id', $perfilIds)
            ->get()
            ->keyBy('id');

        Log::info("📦 Productos cargados para Compuesta AL42", [
            'solicitados' => count($perfilIds),
            'encontrados' => count($productos),
        ]);

        // Closure para agregar material
        $addLinea = function ($id, $cantidad, $largoMm) use (&$materiales, $productos, $colorId) {
            $producto = $productos[$id];
            $largoMt = $largoMm / 1000;
            $costoBarra = self::buscarCostoPorColor($producto, $colorId);
            $costoPorMetro = $producto->largo_total > 0 ? $costoBarra / $producto->largo_total : 0;
            $costoTotal = $cantidad * $largoMt * $costoPorMetro;

            $materiales[] = [
                'producto_id' => $producto->id,
                'nombre' => $producto->nombre,
                'unidad' => 'm',
                'cantidad' => round($cantidad * $largoMt, 3),
                'costo_unitario' => round($costoPorMetro),
                'costo_total' => round($costoTotal),
                'proveedor' => self::buscarNombreProveedor($producto, $colorId),
            ];
        };

        // === 1. MARCO EXTERIOR AL42 ===
        // Todo el marco usa perfil 148 (en los 4 lados)
        $perimetroMarco = 2 * $ancho + 2 * $alto;
        $addLinea(148, $cantidad, $perimetroMarco);

        Log::info("✅ Marco exterior calculado (perímetro completo con perfil 148)");

        // === 2. PALILLOS DIVISORES ===
        // Palillo horizontal: ID 149 (divide filas, va horizontal)
        // Palillo vertical: ID 149 (divide columnas, va vertical)
        
        // Palillos horizontales (dividen filas)
        $numPalillosHorizontales = $filas - 1;
        if ($numPalillosHorizontales > 0) {
            $addLinea(149, $numPalillosHorizontales * $cantidad, $ancho);
            Log::info("✅ Palillos horizontales: {$numPalillosHorizontales}");
        }

        // Palillos verticales (dividen columnas)
        $numPalillosVerticales = $columnas - 1;
        if ($numPalillosVerticales > 0) {
            $addLinea(149, $numPalillosVerticales * $cantidad, $alto);
            Log::info("✅ Palillos verticales: {$numPalillosVerticales}");
        }

        // === 3. CALCULAR CADA SECCIÓN ===
        foreach ($secciones as $fila => $columnasArray) {
            foreach ($columnasArray as $col => $seccion) {
                $tipoSeccion = $seccion['tipo'] ?? 1; // 1=Fija, 56=Proyectante
                $altoSeccion = $altosFilas[$fila] ?? ($alto / $filas);
                $anchoSeccion = $anchosColumnas[$col] ?? ($ancho / $columnas);

                Log::info("🔧 Procesando sección [{$fila}][{$col}]:", [
                    'tipo' => $tipoSeccion,
                    'alto' => $altoSeccion,
                    'ancho' => $anchoSeccion
                ]);

                // Crear ventana temporal para esta sección
                $ventanaSeccion = [
                    'tipo' => $tipoSeccion,
                    'alto' => $altoSeccion,
                    'ancho' => $anchoSeccion,
                    'color' => $colorId,
                    'cantidad' => $cantidad,
                    'productoVidrio' => $ventana['productoVidrio'] ?? null,
                    'proveedorVidrio' => $ventana['proveedorVidrio'] ?? null,
                    'tipoVidrio' => $ventana['tipoVidrio'] ?? null,
                ];

                // Calcular materiales de esta sección (sin marco, solo interior)
                if ($tipoSeccion == 1) {
                    // Fija: solo vidrio y junquillos
                    $materialesSeccion = self::calcularFijaAL42($ventanaSeccion);
                } elseif ($tipoSeccion == 56) {
                    // Proyectante: hoja con perfiles
                    $materialesSeccion = self::calcularProyectanteAL42($ventanaSeccion);
                } else {
                    Log::warning("⚠️ Tipo de sección no soportado: {$tipoSeccion}");
                    continue;
                }

                // Agregar materiales de la sección (excepto el marco exterior que ya se agregó)
                foreach ($materialesSeccion['materiales'] as $mat) {
                    // Filtrar perfiles de marco (148, 149) para evitar duplicados
                    if (!in_array($mat['producto_id'], [148, 149])) {
                        $materiales[] = $mat;
                    }
                }

                Log::info("✅ Sección [{$fila}][{$col}] calculada");
            }
        }

        // Calcular costo total
        $costoTotal = array_sum(array_column($materiales, 'costo_total'));
        $costoUnitario = $cantidad > 0 ? $costoTotal / $cantidad : 0;

        Log::info("💰 Costo total Compuesta AL42: $" . number_format($costoTotal, 2));

        return [
            'materiales' => $materiales,
            'costo_total' => $costoTotal,
            'costo_unitario' => $costoUnitario,
        ];
    }

    /**
     * ✅ VENTANA UNIVERSAL (ARMADOR) - ID 58
     * Calcula materiales de una ventana diseñada con el armador universal (estructura recursiva)
     */
    protected static function calcularVentanaUniversal(array $ventana): array
    {
        Log::info("🏗️ Calculando Ventana Universal (Armador Recursivo) - Parámetros recibidos:", $ventana);

        $colorId = $ventana['color'] ?? null;
        $cantidad = $ventana['cantidad'] ?? 1;
        
        // Configuración del armador (estructura recursiva)
        $estructura = $ventana['configuracionArmador'] ?? null;
        
        if (!$estructura) {
            Log::warning("⚠️ No se encontró estructura del armador");
            return [
                'materiales' => [],
                'costo_total' => 0,
                'costo_unitario' => 0,
            ];
        }

        Log::info("🔧 Estructura Armador:", [
            'tipo' => $estructura['tipo'] ?? 'desconocido',
            'ancho' => $estructura['ancho'] ?? 0,
            'alto' => $estructura['alto'] ?? 0,
            'tiene_hijos' => isset($estructura['hijos']),
        ]);

        // Recolectar IDs de productos necesarios
        $productoIds = [];
        self::recolectarProductosRecursivo($estructura, $productoIds);
        
        // Agregar producto de vidrio si existe
        if (!empty($ventana['productoVidrio'])) {
            $productoIds[] = $ventana['productoVidrio'];
        }

        $productoIds = array_unique(array_filter($productoIds));

        if (empty($productoIds)) {
            Log::warning("⚠️ No se encontraron perfiles configurados");
            return [
                'materiales' => [],
                'costo_total' => 0,
                'costo_unitario' => 0,
            ];
        }

        // Cargar productos
        $productos = Producto::with('coloresPorProveedor.proveedor')
            ->whereIn('id', $productoIds)
            ->get()
            ->keyBy('id');

        $materiales = [];

        // Helper para agregar líneas
        $addLinea = function ($id, $cantidadTotal, $largoMm, $descripcion = '') 
            use (&$materiales, $productos, $colorId) {
            if (!isset($productos[$id])) {
                Log::warning("⚠️ Producto no encontrado: {$id}");
                return;
            }

            $producto = $productos[$id];
            $largoMt = $largoMm / 1000;
            $costoBarra = self::buscarCostoPorColor($producto, $colorId);
            $costoPorMetro = $producto->largo_total > 0 ? $costoBarra / $producto->largo_total : 0;
            $costoTotal = $cantidadTotal * $largoMt * $costoPorMetro;

            $materiales[] = [
                'producto_id' => $producto->id,
                'nombre' => $producto->nombre . ($descripcion ? " ({$descripcion})" : ''),
                'unidad' => 'm',
                'cantidad' => round($cantidadTotal * $largoMt, 3),
                'costo_unitario' => round($costoPorMetro),
                'costo_total' => round($costoTotal),
                'proveedor' => self::buscarNombreProveedor($producto, $colorId),
            ];
        };

        // === CALCULAR MARCO PRINCIPAL ===
        if (!empty($estructura['perfilId'])) {
            $perimetroMarco = 2 * $estructura['ancho'] + 2 * $estructura['alto'];
            $addLinea($estructura['perfilId'], $cantidad, $perimetroMarco, 'Marco principal');
            Log::info("✅ Marco principal: {$perimetroMarco}mm");
        }

        // === PROCESAR ESTRUCTURA RECURSIVAMENTE ===
        self::procesarNodoRecursivo($estructura, $cantidad, $addLinea, $ventana, $colorId, $materiales);

        // Calcular costo total
        $costoTotal = array_sum(array_column($materiales, 'costo_total'));
        $costoUnitario = $cantidad > 0 ? $costoTotal / $cantidad : 0;

        Log::info("💰 Cálculo finalizado", [
            'materiales' => count($materiales),
            'costo_total' => $costoTotal,
            'costo_unitario' => $costoUnitario,
        ]);

        return [
            'materiales' => $materiales,
            'costo_total' => round($costoTotal),
            'costo_unitario' => round($costoUnitario),
        ];
    }

    /**
     * Recolecta recursivamente todos los IDs de productos usados en la estructura
     */
    protected static function recolectarProductosRecursivo($nodo, &$productoIds)
    {
        // Agregar perfil del nodo actual
        if (!empty($nodo['perfilId'])) {
            $productoIds[] = $nodo['perfilId'];
        }

        // Si tiene hijos, procesar recursivamente
        if (!empty($nodo['hijos'])) {
            // Agregar perfil del divisor
            if (!empty($nodo['hijos']['divisor']['perfilId'])) {
                $productoIds[] = $nodo['hijos']['divisor']['perfilId'];
            }

            // Procesar nodos hijos
            if (!empty($nodo['hijos']['nodo1'])) {
                self::recolectarProductosRecursivo($nodo['hijos']['nodo1'], $productoIds);
            }
            if (!empty($nodo['hijos']['nodo2'])) {
                self::recolectarProductosRecursivo($nodo['hijos']['nodo2'], $productoIds);
            }
        }
    }

    /**
     * Procesa recursivamente cada nodo para calcular divisores y ventanas
     */
    protected static function procesarNodoRecursivo($nodo, $cantidad, $addLinea, $ventana, $colorId, &$materiales)
    {
        // Si el nodo tiene un tipo de ventana asignado, calcular esa ventana
        if (!empty($nodo['tipoVentanaId'])) {
            Log::info("🪟 Procesando ventana tipo {$nodo['tipoVentanaId']} - {$nodo['ancho']}x{$nodo['alto']}mm");
            
            // Crear una ventana temporal para calcular
            $ventanaTemporal = [
                'tipo' => $nodo['tipoVentanaId'],
                'ancho' => $nodo['ancho'],
                'alto' => $nodo['alto'],
                'cantidad' => $cantidad,
                'color' => $colorId,
                'tipoVidrio' => $ventana['tipoVidrio'] ?? null,
                'productoVidrio' => $ventana['productoVidrio'] ?? null,
                'proveedorVidrio' => $ventana['proveedorVidrio'] ?? null,
            ];

            // Calcular materiales de esta ventana
            $resultadoVentana = self::calcularMateriales($ventanaTemporal);
            
            // Agregar materiales al array principal
            if (!empty($resultadoVentana['materiales'])) {
                foreach ($resultadoVentana['materiales'] as $material) {
                    $materiales[] = $material;
                }
            }
        }

        // Si tiene hijos (divisiones), procesarlos
        if (!empty($nodo['hijos'])) {
            $hijos = $nodo['hijos'];
            $orientacion = $hijos['orientacion'] ?? 'horizontal';
            $divisor = $hijos['divisor'] ?? [];

            // Calcular largo del divisor
            if (!empty($divisor['perfilId'])) {
                $largoDivisor = $orientacion === 'horizontal' 
                    ? $nodo['ancho'] 
                    : $nodo['alto'];
                
                $addLinea(
                    $divisor['perfilId'], 
                    $cantidad, 
                    $largoDivisor, 
                    "Divisor " . ($orientacion === 'horizontal' ? 'H' : 'V')
                );
                
                Log::info("✅ Divisor {$orientacion}: {$largoDivisor}mm");
            }

            // Procesar nodos hijos recursivamente
            if (!empty($hijos['nodo1'])) {
                self::procesarNodoRecursivo($hijos['nodo1'], $cantidad, $addLinea, $ventana, $colorId, $materiales);
            }
            if (!empty($hijos['nodo2'])) {
                self::procesarNodoRecursivo($hijos['nodo2'], $cantidad, $addLinea, $ventana, $colorId, $materiales);
            }
        }
    }

    // =====================================================================
    // CONSTRUCTOR DE MARCO (tipos 59 y 60)
    // =====================================================================

    protected static function calcularConstructorMarco(array $ventana): array
    {
        $ancho     = $ventana['ancho'];
        $alto      = $ventana['alto'];
        $colorId   = $ventana['color'] ?? null;
        $cantidad  = $ventana['cantidad'] ?? 1;
        $perimetro = $ventana['perimetro_constructor'] ?? [];
        $marco     = $ventana['marco_constructor'] ?? null;

        // Collect all pcp_ids from perimeter and division tree
        $pcpIds = [];
        foreach (['top', 'right', 'bottom', 'left'] as $lado) {
            $id = $perimetro[$lado]['pcp_id'] ?? null;
            if ($id) $pcpIds[] = (int)$id;
        }
        self::recolectarPcpIdsArbol($marco, $pcpIds);
        $pcpIds = array_values(array_unique(array_filter($pcpIds)));

        // Load PCP records with product + proveedor in one query
        $pcpMap = collect();
        if (!empty($pcpIds)) {
            $pcpMap = ProductoColorProveedor::with(['producto', 'proveedor'])
                ->whereIn('id', $pcpIds)
                ->get()
                ->keyBy('id');
        }

        // Preload glass product (used for all glass leaves)
        $productoVidrio = null;
        $productoVidrioId = $ventana['productoVidrio'] ?? null;
        if ($productoVidrioId) {
            $productoVidrio = Producto::with('coloresPorProveedor.proveedor')->find($productoVidrioId);
        }

        $materiales = [];

        // Helper: add a profile line using a direct PCP record
        $addPcp = function ($pcpId, $cantTotal, $largoMm, $desc = '') use (&$materiales, $pcpMap) {
            if (!$pcpId) return;
            $pcp = $pcpMap[$pcpId] ?? null;
            if (!$pcp || !$pcp->producto) return;
            $largoMm  = max(0, $largoMm);
            $largoMt  = $largoMm / 1000;
            $largoBar = $pcp->producto->largo_total > 0 ? $pcp->producto->largo_total : 1;
            $cpm      = $pcp->costo / $largoBar;
            $costoTot = $cantTotal * $largoMt * $cpm;
            $materiales[] = [
                'producto_id'    => $pcp->producto->id,
                'nombre'         => $pcp->producto->nombre . ($desc ? " ({$desc})" : ''),
                'unidad'         => 'm',
                'cantidad'       => round($cantTotal * $largoMt, 3),
                'costo_unitario' => round($cpm),
                'costo_total'    => round($costoTot),
                'proveedor'      => $pcp->proveedor?->nombre ?? 'N/A',
            ];
        };

        // === PERIMETER ===
        $perimLengths = ['top' => $ancho, 'bottom' => $ancho, 'left' => $alto, 'right' => $alto];
        $perimLabels  = [
            'top'    => 'Marco superior',
            'bottom' => 'Marco inferior',
            'left'   => 'Marco lateral izq.',
            'right'  => 'Marco lateral der.',
        ];
        foreach ($perimLengths as $lado => $mm) {
            $addPcp($perimetro[$lado]['pcp_id'] ?? null, $cantidad, $mm, $perimLabels[$lado]);
        }

        // === DIVISION BARS + LEAVES (recursive tree) ===
        self::calcularArbolConstructor(
            $marco, $ancho, $alto, $cantidad,
            $ventana, $colorId, $productoVidrio, $addPcp, $materiales
        );

        $costoTotal    = array_sum(array_column($materiales, 'costo_total'));
        $costoUnitario = $cantidad > 0 ? $costoTotal / $cantidad : 0;

        return [
            'materiales'     => $materiales,
            'costo_total'    => round($costoTotal),
            'costo_unitario' => round($costoUnitario),
        ];
    }

    protected static function recolectarPcpIdsArbol(?array $node, array &$pcpIds): void
    {
        if (!$node) return;
        if (($node['tipo'] ?? 'leaf') === 'leaf') {
            if (!empty($node['junquillo_pcp_id'])) $pcpIds[] = (int)$node['junquillo_pcp_id'];
            return;
        }
        foreach ($node['positions'] ?? [] as $pos) {
            if (!empty($pos['pcp_id'])) $pcpIds[] = (int)$pos['pcp_id'];
        }
        foreach ($node['children'] ?? [] as $child) {
            self::recolectarPcpIdsArbol($child, $pcpIds);
        }
    }

    protected static function calcularArbolConstructor(
        ?array $node,
        float $mmW, float $mmH,
        int $cantidad,
        array $ventana,
        $colorId,
        ?object $productoVidrio,
        callable $addPcp,
        array &$materiales
    ): void {
        $BARRA_MM = 40;

        $tipo = $node['tipo'] ?? 'leaf';

        if ($tipo === 'leaf' || !$node) {
            $contenido = $node['contenido'] ?? 'vidrio';

            if ($contenido === 'ventana' && !empty($node['tipo_ventana_id'])) {
                // Sub-window: recursively calculate its materials
                $sub = array_merge($ventana, [
                    'tipo'     => (int)$node['tipo_ventana_id'],
                    'ancho'    => (int)round($mmW),
                    'alto'     => (int)round($mmH),
                    'cantidad' => $cantidad,
                ]);

                // Puerta Templada (tipo 61): override glass and tirador from leaf settings
                if ((int)$node['tipo_ventana_id'] === 61) {
                    if (!empty($node['tirador_id'])) {
                        $sub['tirador_id'] = (int)$node['tirador_id'];
                    }
                    if (!empty($node['producto_vidrio_proveedor_id'])) {
                        $pcp = \App\Models\ProductoColorProveedor::find((int)$node['producto_vidrio_proveedor_id']);
                        if ($pcp) {
                            $sub['productoVidrio']               = $pcp->producto_id;
                            $sub['proveedorVidrio']              = $pcp->proveedor_id;
                            $sub['producto_vidrio_proveedor_id'] = $pcp->id;
                        }
                    }
                    // Inherit parent color for herraje lookup (defaults to Sin Color fallback in service)
                    $sub['color']    = $sub['color_id'] ?? null;
                    $sub['color_id'] = $sub['color_id'] ?? null;
                }

                $res = self::calcularMateriales($sub);
                foreach ($res['materiales'] ?? [] as $m) {
                    $materiales[] = $m;
                }
            } else {
                // Glass leaf
                if ($productoVidrio) {
                    $proveedorVidrio = $ventana['proveedorVidrio'] ?? null;
                    $match = $productoVidrio->coloresPorProveedor->first(
                        fn($cpp) => (int)$cpp->color_id === (int)$colorId
                                 && (int)$cpp->proveedor_id === (int)$proveedorVidrio
                    );
                    $cid  = $match ? $colorId : 3;
                    $cost = self::buscarCostoPorColor($productoVidrio, $cid, $proveedorVidrio);
                    $mv   = $productoVidrio->coloresPorProveedor->first(
                        fn($cpp) => $cpp->color_id == $cid && $cpp->proveedor_id == $proveedorVidrio
                    );
                    $area = ($mmW / 1000) * ($mmH / 1000);
                    self::registrarVidrio($mmW, $mmH, $cantidad, $productoVidrio->id, $proveedorVidrio);
                    $materiales[] = [
                        'producto_id'    => $productoVidrio->id,
                        'nombre'         => $productoVidrio->nombre,
                        'unidad'         => 'm2',
                        'cantidad'       => round($area * $cantidad, 3),
                        'costo_unitario' => round($cost),
                        'costo_total'    => round($cost * $area * $cantidad),
                        'proveedor'      => $mv?->proveedor?->nombre ?? 'N/A',
                    ];
                }
                // Junquillo (optional glazing bead around the glass perimeter)
                if (!empty($node['junquillo_pcp_id'])) {
                    $perimeterMm = 2 * ($mmW + $mmH);
                    $addPcp((int)$node['junquillo_pcp_id'], $cantidad, $perimeterMm, 'Junquillo');
                }
            }
            return;
        }

        // split node
        $isV      = ($node['direction'] ?? 'v') === 'v';
        $positions = $node['positions'] ?? [];
        $children  = $node['children'] ?? [];
        $n        = count($positions);

        // Division bars: 'v' splits width → bars are vertical spanning full height
        //                'h' splits height → bars are horizontal spanning full width
        $barLengthMm = $isV ? $mmH : $mmW;
        foreach ($positions as $pos) {
            $addPcp(
                $pos['pcp_id'] ?? null,
                $cantidad,
                $barLengthMm,
                $isV ? 'Barra vertical' : 'Barra horizontal'
            );
        }

        // Compute section sizes (mirrors getSections() in VistaConstructorMarco.vue)
        $posMMs  = array_column($positions, 'posicion');
        sort($posMMs);
        $totalMM = $isV ? $mmW : $mmH;
        $sections = [];
        $prev     = 0;
        foreach ($posMMs as $p) {
            if ($p > $prev && $p < $totalMM) {
                $sections[] = $p - $prev;
                $prev = $p;
            }
        }
        $sections[] = $totalMM - $prev;
        if (empty($sections)) $sections = [$totalMM];

        // Scale sections down to account for bar thickness
        $totalSec = array_sum($sections);
        $availMM  = $totalMM - $n * $BARRA_MM;
        $scale    = $totalSec > 0 ? $availMM / $totalSec : 1;

        for ($i = 0; $i <= $n; $i++) {
            $secMM    = ($sections[$i] ?? end($sections)) * $scale;
            $childMmW = $isV ? $secMM : $mmW;
            $childMmH = $isV ? $mmH   : $secMM;
            self::calcularArbolConstructor(
                $children[$i] ?? null,
                $childMmW, $childMmH, $cantidad,
                $ventana, $colorId, $productoVidrio, $addPcp, $materiales
            );
        }
    }

    // =====================================================================
    // PUERTA TEMPLADA (tipo 61)
    // =====================================================================

    // IDs de herrajes puerta templada (ajustar si el INSERT no generó estos IDs exactos)
    const ID_PIVOTE         = 261;
    const ID_BISAGRA_SUP    = 262;
    const ID_BISAGRA_INF    = 263;
    const ID_CERRADURA      = 264;
    const ID_QUICIO         = 265;
    const TIRADORES_MM      = [
        450  => 266,
        600  => 267,
        800  => 268,
        1000 => 269,
        1200 => 270,
        1800 => 271,
    ];

    protected static function calcularPuertaTemplada(array $ventana): array
    {
        $ancho           = $ventana['ancho'];
        $alto            = $ventana['alto'];
        $colorId         = $ventana['color'] ?? null;
        $cantidad        = $ventana['cantidad'] ?? 1;
        $productoVidrioId = $ventana['productoVidrio'] ?? null;
        $proveedorVidrio  = $ventana['proveedorVidrio'] ?? null;

        // Tirador: usa el enviado desde frontend o auto-selecciona por alto de puerta
        $tiradorId = $ventana['tirador_id'] ?? self::seleccionarTiradorTemplado($alto);

        $productoIds = array_filter([
            $productoVidrioId,
            self::ID_PIVOTE,
            self::ID_BISAGRA_SUP,
            self::ID_BISAGRA_INF,
            self::ID_CERRADURA,
            self::ID_QUICIO,
            $tiradorId,
        ]);

        $productos = Producto::with('coloresPorProveedor.proveedor')
            ->whereIn('id', $productoIds)
            ->get()
            ->keyBy('id');

        $materiales = [];

        // Helper herraje: precio unitario (sin largo_total porque son unidades, no metros)
        $addHerraje = function (int $id, int $qty) use (&$materiales, $productos, $colorId) {
            $producto = $productos[$id] ?? null;
            if (!$producto) return;
            $costo = self::buscarCostoPorColor($producto, $colorId);
            $materiales[] = [
                'producto_id'    => $producto->id,
                'nombre'         => $producto->nombre,
                'unidad'         => 'un',
                'cantidad'       => $qty,
                'costo_unitario' => round($costo),
                'costo_total'    => round($costo * $qty),
                'proveedor'      => self::buscarNombreProveedor($producto, $colorId),
            ];
        };

        // Vidrio templado (m²)
        if ($productoVidrioId && isset($productos[$productoVidrioId])) {
            $pv    = $productos[$productoVidrioId];
            $match = $pv->coloresPorProveedor->first(
                fn($cpp) => (int)$cpp->color_id === (int)$colorId
                         && (int)$cpp->proveedor_id === (int)$proveedorVidrio
            );
            $cid  = $match ? $colorId : null;
            $cost = self::buscarCostoPorColor($pv, $cid, $proveedorVidrio);
            $mv   = $pv->coloresPorProveedor->first(
                fn($cpp) => $cpp->color_id == $cid && $cpp->proveedor_id == $proveedorVidrio
            );
            $area = ($ancho / 1000) * ($alto / 1000);
            $materiales[] = [
                'producto_id'    => $pv->id,
                'nombre'         => $pv->nombre,
                'unidad'         => 'm2',
                'cantidad'       => round($area * $cantidad, 3),
                'costo_unitario' => round($cost),
                'costo_total'    => round($cost * $area * $cantidad),
                'proveedor'      => $mv?->proveedor?->nombre ?? 'N/A',
            ];
        }

        // Herrajes fijos (1 por puerta)
        $addHerraje(self::ID_PIVOTE,      $cantidad);
        $addHerraje(self::ID_BISAGRA_SUP, $cantidad);
        $addHerraje(self::ID_BISAGRA_INF, $cantidad);
        $addHerraje(self::ID_CERRADURA,   $cantidad);
        $addHerraje(self::ID_QUICIO,      $cantidad);

        // Tirador (1 por puerta, tamaño auto-seleccionado o elegido por usuario)
        if ($tiradorId) {
            $addHerraje($tiradorId, $cantidad);
        }

        $costoTotal    = array_sum(array_column($materiales, 'costo_total'));
        $costoUnitario = $cantidad > 0 ? $costoTotal / $cantidad : 0;

        return [
            'materiales'     => $materiales,
            'costo_total'    => round($costoTotal),
            'costo_unitario' => round($costoUnitario),
        ];
    }

    // Selecciona el tirador más apropiado según el alto de la puerta
    protected static function seleccionarTiradorTemplado(float $alto): int
    {
        foreach ([900 => 450, 1100 => 600, 1400 => 800, 1600 => 1000, 2000 => 1200] as $limiteAlto => $mmTirador) {
            if ($alto <= $limiteAlto) return self::TIRADORES_MM[$mmTirador];
        }
        return self::TIRADORES_MM[1800]; // puerta mayor a 2000mm
    }
}
