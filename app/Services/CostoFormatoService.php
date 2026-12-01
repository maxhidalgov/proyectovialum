<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * Conversión de "precio del formato" a "costo por unidad de consumo".
 *
 * Definiciones (sin ambigüedad):
 *  - contenido      = cuánto trae el envase, medido en `unidad_contenido` (saco de 25 → contenido 25, unidad kg).
 *  - unidad_consumo = en qué unidad se consume el componente en una receta (kg, g, m, m2, unidad, litro).
 *  - factor         = unidades de consumo por 1 unidad de contenido (de kg a g, factor = 1000).
 *  - Modo por_formato:   costo_unitario = precio_neto / (contenido × factor)
 *  - Modo ya_por_unidad: costo_unitario = precio_neto  (el precio YA viene por unidad de consumo: NO se divide;
 *                        cualquier contenido de envase que se informe es solo referencia)
 *
 * Ejemplo: saco de 25 kg a $50.000 → $2.000 por kg (factor 1) y $2 por g (factor 1000).
 *
 * Nunca redondea: el costo por gramo o por metro conserva sus decimales (producto_color_proveedor.costo es entero
 * y por eso este servicio NO escribe allí).
 */
class CostoFormatoService
{
    public const UNIDADES = ['kg', 'g', 'm', 'm2', 'unidad', 'litro'];
    public const MODOS = ['por_formato', 'ya_por_unidad'];
    public const IVA = 0.19;

    /** Conversiones permitidas: [unidad de contenido][unidad de consumo] => unidades de consumo por unidad de contenido. */
    private const FACTORES = [
        'kg'     => ['kg' => 1.0, 'g' => 1000.0],
        'g'      => ['g' => 1.0, 'kg' => 0.001],
        'm'      => ['m' => 1.0],
        'm2'     => ['m2' => 1.0],
        'unidad' => ['unidad' => 1.0],
        'litro'  => ['litro' => 1.0],
    ];

    /** Factor de conversión contenido→consumo. Falla si las unidades son incompatibles (p. ej. kg → m). */
    public static function factor(string $unidadContenido, string $unidadConsumo): float
    {
        self::validarUnidad($unidadContenido, 'contenido');
        self::validarUnidad($unidadConsumo, 'consumo');
        $f = self::FACTORES[$unidadContenido][$unidadConsumo] ?? null;
        if ($f === null) {
            throw new InvalidArgumentException("No se puede convertir de {$unidadContenido} a {$unidadConsumo}: unidades incompatibles.");
        }
        return $f;
    }

    /** Precio neto: quita el IVA si el precio ingresado lo incluye y aplica el descuento de línea. Sin redondear. */
    public static function precioNeto(float $precioIngresado, bool $conIva = false, float $descuentoPct = 0.0): float
    {
        if (!is_finite($precioIngresado) || $precioIngresado < 0) {
            throw new InvalidArgumentException('El precio no puede ser negativo.');
        }
        if (!is_finite($descuentoPct) || $descuentoPct < 0 || $descuentoPct >= 100) {
            throw new InvalidArgumentException('El descuento debe estar entre 0 y menos de 100 %.');
        }
        $neto = $conIva ? $precioIngresado / (1 + self::IVA) : $precioIngresado;
        return $neto * (1 - $descuentoPct / 100);
    }

    /** División pura precio / (contenido × factor). Rechaza contenido o factor en cero. */
    public static function dividir(float $precioNeto, float $contenido, float $factor): float
    {
        if (!is_finite($contenido) || $contenido <= 0) {
            throw new InvalidArgumentException('El contenido debe ser mayor que cero.');
        }
        if (!is_finite($factor) || $factor <= 0) {
            throw new InvalidArgumentException('El factor de conversión debe ser mayor que cero.');
        }
        return $precioNeto / ($contenido * $factor);
    }

    /**
     * Costo por unidad de consumo.
     * @return array{costo_unitario: float, factor: ?float, dividido: bool}
     */
    public static function costoUnitario(string $modo, float $precioNeto, ?float $contenido, ?string $unidadContenido, string $unidadConsumo): array
    {
        if (!in_array($modo, self::MODOS, true)) {
            throw new InvalidArgumentException('Modo de precio inválido.');
        }
        self::validarUnidad($unidadConsumo, 'consumo');

        if ($modo === 'ya_por_unidad') {
            // El precio ya está por unidad de consumo. El envase (si se informó) es solo referencia: no se divide.
            return ['costo_unitario' => $precioNeto, 'factor' => null, 'dividido' => false];
        }

        if ($contenido === null || $unidadContenido === null || $unidadContenido === '') {
            throw new InvalidArgumentException('Falta el contenido del formato y su unidad.');
        }
        $factor = self::factor($unidadContenido, $unidadConsumo);
        return ['costo_unitario' => self::dividir($precioNeto, $contenido, $factor), 'factor' => $factor, 'dividido' => true];
    }

    private static function validarUnidad(string $u, string $rol): void
    {
        if (!in_array($u, self::UNIDADES, true)) {
            throw new InvalidArgumentException("Unidad de {$rol} inválida: '{$u}'. Permitidas: " . implode(', ', self::UNIDADES) . '.');
        }
    }
}
