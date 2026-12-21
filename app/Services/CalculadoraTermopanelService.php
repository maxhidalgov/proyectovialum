<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * Calculadora AISLADA del costo de un paño de termopanel fabricado (etapa 2 del recetario).
 * No guarda nada, no toca cotizaciones, ventanas ni precios, y no crea productos.
 *
 * Reglas:
 *  - Un componente solo cuenta con precio si su fuente es una ficha CONFIRMADA o un producto del catálogo con precio por m²/m/unidad.
 *  - Un parámetro puede estar definido, provisional o pendiente. Pendiente = sin valor (se muestra el consumo con el valor neutro
 *    —0 % de pérdida— pero el componente queda INCOMPLETO). Provisional = usa el valor pero el resultado se marca PROVISIONAL.
 *  - Un costo incompleto NUNCA se presenta como total: se entrega solo un subtotal parcial rotulado.
 *  - El costo va separado del margen: aquí no hay margen.
 */
class CalculadoraTermopanelService
{
    public const ESTADOS_PARAM = ['definido', 'provisional', 'pendiente'];

    /**
     * @param array $componentes cada uno: clave, etiqueta, forma, params[], estados[param=>estado], fuente(null|array resuelta)
     *        fuente resuelta: ['tipo','id','nombre','proveedor','costo_unitario','unidad_costo','usable','motivo']
     */
    public static function calcular(float $ancho, float $alto, array $componentes): array
    {
        if ($ancho <= 0 || $alto <= 0) {
            throw new InvalidArgumentException('El ancho y el alto deben ser mayores que cero.');
        }

        $componentes = self::ligarHotmeltAlSeparador($componentes);

        $filas = [];
        foreach ($componentes as $c) {
            $filas[] = self::componente($ancho, $alto, $c);
        }

        $incompletos = array_values(array_filter($filas, fn($f) => $f['estado'] === 'incompleto'));
        $provisionales = array_values(array_filter($filas, fn($f) => $f['estado'] === 'provisional'));
        $subtotal = array_sum(array_map(fn($f) => $f['costo'] ?? 0, $filas));

        $estado = $incompletos ? 'incompleto' : ($provisionales ? 'provisional' : 'definitivo');

        return [
            'ancho_mm'        => $ancho,
            'alto_mm'         => $alto,
            'area_m2'         => $ancho * $alto / 1e6,
            'perimetro_vidrio_m' => 2 * ($ancho + $alto) / 1000,
            'componentes'     => $filas,
            'estado_total'    => $estado,
            // El total solo existe si no falta nada. Provisional = completo pero con parámetros sin confirmar.
            'total'           => $estado === 'incompleto' ? null : round($subtotal, 2),
            'subtotal_parcial' => round($subtotal, 2),
            'faltantes'       => array_map(fn($f) => ['clave' => $f['clave'], 'etiqueta' => $f['etiqueta'], 'motivos' => $f['motivos']], $incompletos),
            'nota'            => $estado === 'incompleto'
                ? 'INCOMPLETO: el subtotal parcial suma solo lo que tiene precio y parámetros; NO es el costo del termopanel.'
                : ($estado === 'provisional' ? 'PROVISIONAL: completo, pero usa parámetros sin confirmar.' : 'Costo definitivo con los parámetros y fichas confirmados.'),
        ];
    }

    /**
     * El hotmelt llena el espacio que deja el separador: ancho = ancho del separador + holgura del butilo (0,25 mm por lado)
     * y fondo = el descuento por lado que se le hace al separador. Se calcula aquí (no se tipea) para que no se desfasen.
     * Sin separador en la lista, el hotmelt se calcula con los valores que traiga.
     */
    public static function ligarHotmeltAlSeparador(array $componentes): array
    {
        $iSep = $iHot = null;
        foreach ($componentes as $i => $c) {
            if (($c['clave'] ?? null) === 'separador') {
                $iSep = $i;
            } elseif (($c['clave'] ?? null) === 'hotmelt') {
                $iHot = $i;
            }
        }
        if ($iSep === null || $iHot === null) {
            return $componentes;
        }

        $peor = function (string ...$estados): string {
            foreach (['pendiente', 'provisional'] as $e) {
                if (in_array($e, $estados, true)) {
                    return $e;
                }
            }
            return 'definido';
        };
        $num = fn($v) => ($v === null || $v === '' || !is_numeric($v)) ? null : (float) $v;
        $estado = fn(array $c, string $k): string => $c['estados'][$k] ?? 'definido';

        $sep = $componentes[$iSep];
        $hot = $componentes[$iHot];

        $fondo = $num($sep['params']['descuento_lado_mm'] ?? null);
        $anchoSep = $num($hot['params']['ancho_separador_mm'] ?? null);
        $holgura = $num($hot['params']['holgura_butilo_mm'] ?? 0) ?? 0.0;

        $estSep = $estado($sep, 'descuento_lado_mm');
        $estAnchoSep = $estado($hot, 'ancho_separador_mm');
        $estHolgura = $estado($hot, 'holgura_butilo_mm');

        $hot['params']['fondo_mm'] = $estSep === 'pendiente' ? null : $fondo;
        $hot['estados']['fondo_mm'] = $fondo === null ? 'pendiente' : $estSep;
        $hot['params']['ancho_mm'] = ($anchoSep === null || $estAnchoSep === 'pendiente') ? null : $anchoSep + $holgura;
        $hot['estados']['ancho_mm'] = $anchoSep === null ? 'pendiente' : $peor($estAnchoSep, $estHolgura);
        $componentes[$iHot] = $hot;
        return $componentes;
    }

    private static function componente(float $a, float $h, array $c): array
    {
        $forma = $c['forma'] ?? '';
        $params = $c['params'] ?? [];
        $estados = $c['estados'] ?? [];
        $motivos = [];
        $alertas = [];
        $provisional = false;

        if (!isset(ConsumoTermopanelService::PARAMETROS[$forma])) {
            return self::fila($c, null, null, null, null, null, 'incompleto', ["Forma de consumo inválida: '{$forma}'."], []);
        }

        // Resolver parámetros numéricos: pendiente → valor neutro (si existe) o consumo imposible
        $resueltos = $params;
        $consumoImposible = false;
        foreach (ConsumoTermopanelService::PARAMETROS[$forma] as $k => $neutro) {
            $est = $estados[$k] ?? 'definido';
            if (!in_array($est, self::ESTADOS_PARAM, true)) {
                $est = 'definido';
            }
            $valor = $params[$k] ?? null;
            $vacio = $valor === null || $valor === '';
            if ($vacio && !isset($estados[$k]) && in_array($k, ConsumoTermopanelService::OPCIONALES, true)) {
                $resueltos[$k] = $neutro;   // receta guardada antes de existir este parámetro: vale su valor neutro y sigue completa
                continue;
            }
            if ($est === 'pendiente' || $vacio) {
                $motivos[] = "Parámetro pendiente: {$k}";
                if ($neutro === null) {
                    $consumoImposible = true;
                } else {
                    $resueltos[$k] = $neutro;
                }
                continue;
            }
            if (!is_numeric($valor) || (float) $valor < 0) {
                $motivos[] = "Parámetro inválido: {$k}";
                $consumoImposible = true;
                continue;
            }
            $resueltos[$k] = (float) $valor;
            if ($est === 'provisional') {
                $provisional = true;
                $alertas[] = "{$k} es provisional";
            }
        }

        $consumo = null;
        if (!$consumoImposible) {
            try {
                $consumo = ConsumoTermopanelService::consumo($forma, $a, $h, $resueltos);
            } catch (InvalidArgumentException $e) {
                $motivos[] = $e->getMessage();
            }
        }

        // Mano de obra / otros: el monto es el costo
        if ($forma === 'fijo') {
            $costo = $consumo ? $consumo['cantidad'] : null;
            $estado = $motivos ? 'incompleto' : ($provisional ? 'provisional' : 'ok');
            return self::fila($c, $consumo, null, null, $costo, null, $estado, $motivos, $alertas);
        }

        // Fuente de precio
        $fuente = $c['fuente'] ?? null;
        $costo = null;
        $costoUnit = null;
        if (!$fuente) {
            $motivos[] = 'Falta elegir de dónde sale el precio (ficha confirmada o producto del catálogo).';
        } elseif (empty($fuente['usable'])) {
            $motivos[] = $fuente['motivo'] ?? 'La fuente de precio no se puede usar.';
        } elseif ($consumo) {
            try {
                $f = CostoFormatoService::factor($consumo['unidad'], $fuente['unidad_costo']);   // unidades de costo por unidad de consumo
                $cantidadEnUnidadCosto = $consumo['cantidad'] * $f;
                $costoUnit = (float) $fuente['costo_unitario'];
                $costo = $cantidadEnUnidadCosto * $costoUnit;
            } catch (InvalidArgumentException $e) {
                $motivos[] = "Unidades incompatibles: el consumo va en {$consumo['unidad']} y el precio en {$fuente['unidad_costo']}.";
            }
        }

        $estado = $motivos ? 'incompleto' : ($provisional ? 'provisional' : 'ok');
        return self::fila($c, $consumo, $fuente, $costoUnit, $costo, $fuente['unidad_costo'] ?? null, $estado, $motivos, $alertas);
    }

    private static function fila(array $c, ?array $consumo, ?array $fuente, ?float $costoUnit, ?float $costo, ?string $unidadCosto, string $estado, array $motivos, array $alertas): array
    {
        return [
            'clave'          => $c['clave'] ?? null,
            'etiqueta'       => $c['etiqueta'] ?? ($c['clave'] ?? ''),
            'forma'          => $c['forma'] ?? null,
            'cantidad'       => $consumo['cantidad'] ?? null,
            'unidad'         => $consumo['unidad'] ?? null,
            'detalle'        => $consumo['detalle'] ?? null,
            'fuente'         => $fuente ? ['tipo' => $fuente['tipo'] ?? null, 'id' => $fuente['id'] ?? null, 'nombre' => $fuente['nombre'] ?? null, 'proveedor' => $fuente['proveedor'] ?? null] : null,
            'costo_unitario' => $costoUnit,
            'unidad_costo'   => $unidadCosto,
            'costo'          => $costo,           // con parámetros pendientes puede ser "sin pérdida": no cuenta como completo
            'estado'         => $estado,          // ok | provisional | incompleto
            'motivos'        => $motivos,
            'alertas'        => $alertas,
        ];
    }

    /** Receta de partida: termopanel 4+10+4 fabricado, con los valores que dio el dueño (provisionales o pendientes según corresponda). */
    public static function recetaBase(): array
    {
        return [
            ['clave' => 'cristal_exterior', 'etiqueta' => 'Cristal exterior', 'forma' => 'area', 'params' => ['veces' => 1, 'recargo_pct' => 20], 'estados' => ['recargo_pct' => 'provisional'], 'tipo_fuente' => 'catalogo'],
            ['clave' => 'cristal_interior', 'etiqueta' => 'Cristal interior', 'forma' => 'area', 'params' => ['veces' => 1, 'recargo_pct' => 20], 'estados' => ['recargo_pct' => 'provisional'], 'tipo_fuente' => 'catalogo'],
            ['clave' => 'separador', 'etiqueta' => 'Separador', 'forma' => 'perimetro', 'params' => ['base' => 'marco', 'descuento_lado_mm' => 12.5, 'veces' => 1, 'merma_pct' => 15], 'estados' => ['merma_pct' => 'provisional'], 'tipo_fuente' => 'ficha'],
            ['clave' => 'esquineros', 'etiqueta' => 'Esquineros', 'forma' => 'unidades', 'params' => ['cantidad' => 4, 'merma_pct' => 0], 'estados' => [], 'tipo_fuente' => 'ficha'],
            ['clave' => 'sales', 'etiqueta' => 'Sales (dentro del separador)', 'forma' => 'peso_por_metro', 'params' => ['base' => 'vidrio', 'cantidad_por_metro' => 0.040, 'unidad_cantidad' => 'kg', 'descuento_lado_mm' => 0, 'merma_pct' => 0], 'estados' => ['cantidad_por_metro' => 'provisional'], 'tipo_fuente' => 'ficha'],
            ['clave' => 'butilo', 'etiqueta' => 'Butilo (ambas caras)', 'forma' => 'perimetro', 'params' => ['base' => 'vidrio', 'descuento_lado_mm' => 0, 'veces' => 2, 'merma_pct' => 20], 'estados' => ['merma_pct' => 'provisional'], 'tipo_fuente' => 'ficha'],
            ['clave' => 'hotmelt', 'etiqueta' => 'Hotmelt', 'forma' => 'volumen_seccion', 'params' => ['base' => 'vidrio', 'ancho_separador_mm' => 9.5, 'holgura_butilo_mm' => 0.5, 'densidad_g_cm3' => 0.97129, 'descuento_lado_mm' => 0, 'merma_pct' => 10], 'estados' => ['holgura_butilo_mm' => 'provisional', 'densidad_g_cm3' => 'provisional', 'merma_pct' => 'provisional'], 'tipo_fuente' => 'ficha'],
            ['clave' => 'mano_obra', 'etiqueta' => 'Mano de obra', 'forma' => 'fijo', 'params' => ['monto' => 0, 'reduccion_pct' => 0], 'estados' => ['monto' => 'definido', 'reduccion_pct' => 'definido'], 'tipo_fuente' => 'ninguna'],
            ['clave' => 'otros', 'etiqueta' => 'Otros materiales', 'forma' => 'fijo', 'params' => ['monto' => 0, 'reduccion_pct' => 0], 'estados' => ['monto' => 'provisional', 'reduccion_pct' => 'definido'], 'tipo_fuente' => 'ninguna'],
        ];
    }
}
