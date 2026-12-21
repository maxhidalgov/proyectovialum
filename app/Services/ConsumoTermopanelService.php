<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * Formas de consumo (lista CERRADA, sin fórmulas libres) para componentes de un paño de termopanel.
 * a = ancho y h = alto del vidrio, en mm. Cada forma entrega una cantidad en una unidad de consumo.
 *
 *  area             m² × veces × (1 + recargo %)                         → m2
 *  perimetro        perímetro (vidrio o marco) × veces × (1 + merma %)   → m
 *  unidades         cantidad por paño × (1 + merma %)                    → unidad
 *  peso_por_metro   (kg o g por metro lineal) × perímetro × (1 + merma %)→ kg | g
 *  volumen_seccion  ancho × fondo (mm²) × perímetro (m) × densidad       → g   (cm³ = mm² × m)
 *  fijo             monto en pesos por paño (mano de obra, otros)         → CLP
 *
 * Perímetro "marco" = (a − 2d) × (h − 2d), con d = descuento por lado en mm (ej. 11 mm hacia adentro).
 * No consulta precios ni la base de datos.
 */
class ConsumoTermopanelService
{
    public const FORMAS = ['area', 'perimetro', 'unidades', 'peso_por_metro', 'volumen_seccion', 'fijo'];
    public const BASES = ['vidrio', 'marco'];

    /** Parámetros numéricos de cada forma y su valor "neutro" (0 pérdida, 1 vez…). null = no tiene valor neutro (no puede quedar pendiente). */
    public const PARAMETROS = [
        'area'            => ['veces' => 1, 'recargo_pct' => 0],
        'perimetro'       => ['descuento_lado_mm' => 0, 'veces' => 1, 'merma_pct' => 0],
        'unidades'        => ['cantidad' => null, 'merma_pct' => 0],
        'peso_por_metro'  => ['cantidad_por_metro' => null, 'descuento_lado_mm' => 0, 'merma_pct' => 0],
        'volumen_seccion' => ['ancho_mm' => null, 'fondo_mm' => null, 'ancho_separador_mm' => 0, 'holgura_butilo_mm' => 0, 'densidad_g_cm3' => null, 'descuento_lado_mm' => 0, 'merma_pct' => 0],
        'fijo'            => ['monto' => null, 'reduccion_pct' => 0],
    ];

    /** Parámetros que, si una receta guardada antes no los trae, valen su valor neutro sin marcarla como incompleta. */
    public const OPCIONALES = ['reduccion_pct'];

    /** Perímetro en metros del vidrio o del marco (vidrio recortado d mm por lado). */
    public static function perimetroM(string $base, float $a, float $h, float $descuentoLadoMm = 0.0): float
    {
        if (!in_array($base, self::BASES, true)) {
            throw new InvalidArgumentException("Base de perímetro inválida: '{$base}'.");
        }
        if ($base === 'vidrio') {
            return 2 * ($a + $h) / 1000;
        }
        $aa = $a - 2 * $descuentoLadoMm;
        $hh = $h - 2 * $descuentoLadoMm;
        if ($aa <= 0 || $hh <= 0) {
            throw new InvalidArgumentException('El descuento por lado deja el marco sin medida: revisa los mm.');
        }
        return 2 * ($aa + $hh) / 1000;
    }

    /**
     * @param array $p parámetros ya resueltos (números; los pendientes con su valor neutro cuando existe)
     * @return array{cantidad: float, unidad: string, detalle: string}
     */
    public static function consumo(string $forma, float $a, float $h, array $p): array
    {
        if ($a <= 0 || $h <= 0) {
            throw new InvalidArgumentException('El ancho y el alto del vidrio deben ser mayores que cero.');
        }
        $n = fn(string $k, float $def = 0.0) => (float) ($p[$k] ?? $def);
        $merma = fn(float $x) => $x * (1 + $n('merma_pct') / 100);

        switch ($forma) {
            case 'area':
                $m2 = $a * $h / 1e6;
                $cant = $m2 * $n('veces', 1) * (1 + $n('recargo_pct') / 100);
                return ['cantidad' => $cant, 'unidad' => 'm2', 'detalle' => sprintf('%.4f m² × %s × (1 + %s %%)', $m2, self::f($n('veces', 1)), self::f($n('recargo_pct')))];

            case 'perimetro':
                $per = self::perimetroM($p['base'] ?? 'vidrio', $a, $h, $n('descuento_lado_mm'));
                return ['cantidad' => $merma($per * $n('veces', 1)), 'unidad' => 'm', 'detalle' => sprintf('perímetro %s %.4f m × %s × (1 + %s %%)', $p['base'] ?? 'vidrio', $per, self::f($n('veces', 1)), self::f($n('merma_pct')))];

            case 'unidades':
                return ['cantidad' => $merma($n('cantidad')), 'unidad' => 'unidad', 'detalle' => sprintf('%s por paño × (1 + %s %%)', self::f($n('cantidad')), self::f($n('merma_pct')))];

            case 'peso_por_metro':
                $per = self::perimetroM($p['base'] ?? 'vidrio', $a, $h, $n('descuento_lado_mm'));
                $u = $p['unidad_cantidad'] ?? 'kg';
                if (!in_array($u, ['kg', 'g'], true)) {
                    throw new InvalidArgumentException("La cantidad por metro debe ir en kg o g (no '{$u}').");
                }
                return ['cantidad' => $merma($n('cantidad_por_metro') * $per), 'unidad' => $u, 'detalle' => sprintf('%s %s/m × perímetro %s %.4f m × (1 + %s %%)', self::f($n('cantidad_por_metro')), $u, $p['base'] ?? 'vidrio', $per, self::f($n('merma_pct')))];

            case 'volumen_seccion':
                $per = self::perimetroM($p['base'] ?? 'vidrio', $a, $h, $n('descuento_lado_mm'));
                $seccion = $n('ancho_mm') * $n('fondo_mm');                 // mm²
                $cm3 = $seccion * $per;                                      // mm² × m = cm³
                $g = $cm3 * $n('densidad_g_cm3');
                return ['cantidad' => $merma($g), 'unidad' => 'g', 'detalle' => sprintf('sección %s × %s mm × perímetro %.4f m × %s g/cm³ × (1 + %s %%)', self::f($n('ancho_mm')), self::f($n('fondo_mm')), $per, self::f($n('densidad_g_cm3')), self::f($n('merma_pct')))];

            case 'fijo':
                // % de disminución: el monto real baja antes de que el sistema le aplique el margen de venta (así la mano de obra no se infla).
                $red = $n('reduccion_pct');
                if ($red > 100) {
                    throw new InvalidArgumentException('El % de disminución no puede pasar de 100.');
                }
                $monto = $n('monto');
                $costo = $monto * (1 - $red / 100);
                return ['cantidad' => $costo, 'unidad' => 'CLP', 'detalle' => $red > 0
                    ? sprintf('monto real $%s − %s %% = $%s por paño (se compensa el margen de venta)', self::f($monto), self::f($red), self::f($costo))
                    : sprintf('monto fijo por paño $%s', self::f($monto))];
        }
        throw new InvalidArgumentException("Forma de consumo inválida: '{$forma}'.");
    }

    private static function f(float $x): string
    {
        return rtrim(rtrim(number_format($x, 6, '.', ''), '0'), '.') ?: '0';
    }
}
