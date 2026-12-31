<?php

namespace App\Services;

use App\Models\Color;
use App\Models\Cotizacion;
use App\Models\OrdenTermopanel;
use App\Models\ProductoColorProveedor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Órdenes de trabajo de termopanel (etapa 1): lee los termopaneles de una cotización de Winperfil
 * y los deja como filas de `ordenes_termopanel`, con la medida de corte del separador y su color.
 *
 * Reglas del dueño (2026-12-22):
 *  - separador (P) = medida del vidrio (C) − 25 mm, siempre; 4 piezas: 2 de ancho y 2 de alto.
 *  - color del separador según el color de la ventana (columna colores.separador).
 *  - DVH… = lo fabricamos nosotros; TP… = comprado (entra igual, marcado, para revisarlo al ingresar).
 *  - una fila ya entregada a fabricación no se toca: si la cotización cambia, la fila queda con un aviso.
 */
class OrdenTermopanelService
{
    public const DESCUENTO_SEPARADOR_MM = 25;

    /** Colores de separador que se pueden elegir al vender (los mismos que usa la tabla de colores). */
    public const SEPARADORES = ['MATE', 'BRONCE CLARO', 'BRONCE OSCURO'];

    private string $baseUrl;
    private int $empresa;

    public function __construct()
    {
        $this->baseUrl = rtrim(config('services.winperfil.url', 'http://localhost:2024'), '/');
        $this->empresa = (int) config('services.winperfil.empresa', 1);
    }

    // ══════════════════════════════════════════════════════════════════════
    // Interpretación de textos (sin base de datos: se prueban solos)
    // ══════════════════════════════════════════════════════════════════════

    /**
     * Composición, espesores y tipo de vidrio a partir de la referencia y la descripción de Winperfil.
     *   DVH04+10+04CL → 4+10+4 claro · TP06LAM+10+06LAM → 6+10+6 laminado · DVH04+10+04EMP → empavonado
     */
    public static function interpretarVidrio(string $referencia, string $descripcion): array
    {
        $ref  = strtoupper(trim($referencia));
        $desc = strtoupper(trim($descripcion));

        $ext = $cam = $int = null;
        if (preg_match('/^(?:DVH|TP)\s*0?(\d+)\w*\s*\+\s*(\d+)\s*\+\s*0?(\d+)/', $ref, $m)
            || preg_match('/(\d+)\D{0,12}?\+\s*(\d+)\s*\+\s*(\d+)/', $desc, $m)) {
            [$ext, $cam, $int] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        }

        $texto = $ref . ' ' . $desc;
        $tipo = 'claro';
        if (str_contains($texto, 'EMPAV') || preg_match('/\d(EMP)\b/', $ref)) {
            $tipo = 'empavonado';
        } elseif (str_contains($texto, 'SEMILLA')) {
            $tipo = 'semilla';
        } elseif (str_contains($texto, 'LOWE') || str_contains($texto, 'LOW-E') || str_contains($texto, 'LOW E')) {
            $tipo = 'low-e';
        } elseif (str_contains($texto, 'LAM')) {
            $tipo = 'laminado';
        } elseif (str_contains($texto, 'SOLAR') || preg_match('/\d(SC)\b/', $ref)) {
            $tipo = 'control solar';
        }

        return [
            'composicion' => $ext !== null ? "$ext+$cam+$int" : null,
            'esp_ext_mm'  => $ext,
            'camara_mm'   => $cam,
            'esp_int_mm'  => $int,
            'tipo_vidrio' => $tipo,
            'es_propio'   => str_starts_with($ref, 'DVH'),
        ];
    }

    /** ¿La línea de vidrio de Winperfil es un termopanel? */
    public static function esTermopanel(string $referencia, string $descripcion): bool
    {
        return (bool) preg_match('/^(DVH|TP)\s*\d/i', trim($referencia))
            || stripos(trim($descripcion), 'TERMOPANEL') === 0;
    }

    /** Medida de corte de los separadores a partir de la medida del vidrio. */
    public static function medidaSeparador(int $ancho, int $alto): array
    {
        return [
            max(0, $ancho - self::DESCUENTO_SEPARADOR_MM),
            max(0, $alto - self::DESCUENTO_SEPARADOR_MM),
        ];
    }

    /**
     * Color de nuestra tabla que corresponde al texto de Winperfil («NEGRO (12) - New Black» → Negro).
     * Si el texto nombra más de un color gana el que aparece primero («NEGRO MATE» → Negro).
     * Devuelve [color_id|null, separador|null].
     */
    public function colorYSeparador(?string $textoColor): array
    {
        $texto = strtoupper(Str::ascii((string) $textoColor));
        if (trim($texto) === '') {
            return [null, null];
        }

        $mejor = null;
        $mejorPos = PHP_INT_MAX;
        foreach (Color::all() as $color) {
            $nombre = strtoupper(Str::ascii(trim((string) $color->nombre)));
            if ($nombre === '' || $nombre === 'SIN COLOR') {
                continue;
            }
            $pos = strpos($texto, $nombre);
            if ($pos !== false && $pos < $mejorPos) {
                $mejor = $color;
                $mejorPos = $pos;
            }
        }

        return $mejor ? [$mejor->id, $mejor->separador ?: null] : [null, null];
    }

    // ══════════════════════════════════════════════════════════════════════
    // Sincronización con Winperfil
    // ══════════════════════════════════════════════════════════════════════

    /**
     * Trae los termopaneles de la cotización desde Winperfil (lismonta) y los deja en la orden de trabajo.
     * Lanza \RuntimeException con un mensaje claro si Winperfil no responde o no tiene materiales.
     *
     * @return array{creadas:int, actualizadas:int, eliminadas:int, avisos:int, total:int}
     */
    public function sincronizarDesdeWinperfil(Cotizacion $cotizacion): array
    {
        if (!$cotizacion->winperfil_numero) {
            throw new \RuntimeException('La cotización no proviene de Winperfil.');
        }

        $modelos = $this->leerModelos($cotizacion);
        $lineas  = $this->extraerLineas($modelos, $this->ventanasVendidas($cotizacion));

        return $this->aplicar($cotizacion, $lineas, 'winperfil');
    }

    // ══════════════════════════════════════════════════════════════════════
    // Ventanas de nuestra app
    // ══════════════════════════════════════════════════════════════════════

    /**
     * Qué sincronizar según el origen de la cotización: Winperfil o las ventanas del cotizador propio.
     *
     * @return array{creadas:int, actualizadas:int, eliminadas:int, avisos:int, total:int, errores?:array}
     */
    public function sincronizar(Cotizacion $cotizacion): array
    {
        return $cotizacion->winperfil_numero
            ? $this->sincronizarDesdeWinperfil($cotizacion)
            : $this->sincronizarDesdeApp($cotizacion);
    }

    /**
     * Termopaneles de las ventanas del cotizador propio: solo los que fabricamos nosotros
     * (producto con proveedor Vialum y receta asignada). La medida de cada paño sale del mismo
     * cálculo que usa el costo de la ventana (CalculoVentanaService::vidriosDe).
     */
    public function sincronizarDesdeApp(Cotizacion $cotizacion, ?callable $panosDe = null): array
    {
        $errores = [];
        $ventanas = $cotizacion->ventanas()
            ->with(['color', 'productoVidrioProveedor.producto', 'productoVidrioProveedor.proveedor'])
            ->orderBy('id')->get();
        $lineas = $this->lineasDeVentanas($ventanas, $panosDe, $errores);

        $res = $this->aplicar($cotizacion, $lineas, 'app');
        $res['errores'] = $errores;

        return $res;
    }

    /**
     * Líneas de termopanel de las ventanas. $panosDe permite probar sin el cálculo real:
     * recibe la ventana y devuelve sus paños [['ancho_mm','alto_mm','cantidad','producto_id','proveedor_id'], …].
     */
    public function lineasDeVentanas(iterable $ventanas, ?callable $panosDe = null, array &$errores = []): array
    {
        $panosDe ??= fn ($v) => CalculoVentanaService::vidriosDe($this->ventanaParaCalculo($v));

        $grupos = [];
        $n = 0;
        foreach ($ventanas as $v) {
            $n++;
            $etq = 'V' . $n; // igual que la orden de trabajo en PDF de la cotización
            try {
                $panos = $panosDe($v);
            } catch (\Throwable $e) {
                $errores[] = "$etq: no se pudo calcular el vidrio ({$e->getMessage()})";
                continue;
            }

            foreach ($panos as $p) {
                $pcp = $this->combinacionDelVidrio($v, $p);
                if (!$this->esTermopanelPropio($pcp)) {
                    continue;
                }
                $ancho = (int) round($p['ancho_mm']);
                $alto  = (int) round($p['alto_mm']);
                if ($ancho <= 0 || $alto <= 0) {
                    continue;
                }

                $k = "$etq|{$pcp->id}|$ancho|$alto";
                if (isset($grupos[$k])) {
                    $grupos[$k]['cantidad'] += (int) $p['cantidad'];
                } else {
                    $grupos[$k] = [
                        'ventana' => $etq, 'referencia' => 'PCP' . $pcp->id, 'descripcion' => (string) $pcp->producto?->nombre,
                        'ancho_mm' => $ancho, 'alto_mm' => $alto, 'cantidad' => (int) $p['cantidad'],
                        'color_texto' => (string) ($v->color?->nombre ?? ''), 'es_propio' => true,
                    ];
                }
            }
        }

        return $this->numerarClaves($grupos);
    }

    /** Combinación producto + proveedor + color del vidrio de un paño (misma regla de color que el cálculo de costos). */
    public function combinacionDelVidrio($ventana, array $pano): ?ProductoColorProveedor
    {
        if (empty($pano['producto_id']) || empty($pano['proveedor_id'])) {
            return null;
        }
        $propia = $ventana->productoVidrioProveedor;
        if ($propia && (int) $propia->producto_id === (int) $pano['producto_id'] && (int) $propia->proveedor_id === (int) $pano['proveedor_id']) {
            return $propia;
        }

        $candidatas = ProductoColorProveedor::with(['producto', 'proveedor'])
            ->where('producto_id', $pano['producto_id'])
            ->where('proveedor_id', $pano['proveedor_id'])
            ->whereIn('color_id', array_filter([(int) $ventana->color_id, 3]))
            ->get();

        return $candidatas->firstWhere('color_id', (int) $ventana->color_id) ?? $candidatas->firstWhere('color_id', 3);
    }

    /** Termopanel fabricado por nosotros: proveedor Vialum y con receta asignada. */
    private function esTermopanelPropio(?ProductoColorProveedor $pcp): bool
    {
        return $pcp && $pcp->receta_termopanel_id && stripos((string) $pcp->proveedor?->nombre, 'vialum') !== false;
    }

    /** Mismo arreglo que arma ProduccionController::resumenMateriales para calcular una ventana guardada. */
    public function ventanaParaCalculo($v): array
    {
        $cpp    = $v->productoVidrioProveedor;
        $config = $v->config ?? [];

        return [
            'tipo'             => $v->tipo_ventana_id,
            'ancho'            => (float) $v->ancho,
            'alto'             => (float) $v->alto,
            'color'            => $v->color_id,
            'cantidad'         => max(1, (int) $v->cantidad),
            'productoVidrio'   => $cpp?->producto_id,
            'proveedorVidrio'  => $cpp?->proveedor_id ?? $config['proveedor_vidrio'] ?? null,
            'tipoVidrio'       => $config['tipo_vidrio'] ?? 2,
            'manillon'         => $config['manillon'] ?? false,
            'hojas_totales'    => $v->hojas_totales,
            'hojas_moviles'    => $v->hojas_moviles,
            'hojaMovilSeleccionada' => $v->hoja_movil_seleccionada,
            'hoja1AlFrente'    => (bool) $v->hoja1_al_frente,
            'ancho_izquierda'  => $v->ancho_izquierda,
            'ancho_centro'     => $v->ancho_centro,
            'ancho_derecha'    => $v->ancho_derecha,
            'tipoVentanaIzquierda' => $v->tipo_ventana_izquierda,
            'tipoVentanaCentro'    => $v->tipo_ventana_centro,
            'tipoVentanaDerecha'   => $v->tipo_ventana_derecha,
            'orientacionComp'  => $config['orientacion_comp'] ?? null,
            'itemsComp'        => $config['items_comp'] ?? [],
            'filas'            => $config['filas'] ?? null,
            'columnas'         => $config['columnas'] ?? null,
            'altos_filas'      => $config['altos_filas'] ?? null,
            'anchos_columnas'  => $config['anchos_columnas'] ?? null,
            'secciones'        => $config['secciones'] ?? null,
            'perimetro_constructor' => $config['perimetro_constructor'] ?? null,
            'marco_constructor'     => $config['marco_constructor'] ?? null,
            'divisiones_h'     => $config['divisiones_h'] ?? [],
            'divisiones_v'     => $config['divisiones_v'] ?? [],
            'espacios_constructor'  => $config['espacios_constructor'] ?? null,
            'tirador_id'       => $config['tirador_id'] ?? null,
        ];
    }

    // ══════════════════════════════════════════════════════════════════════
    // Winperfil (continuación)
    // ══════════════════════════════════════════════════════════════════════

    /** lismonta de Winperfil: los «modelos» (una ventana cada uno) con sus componentes. */
    public function leerModelos(Cotizacion $c): array
    {
        try {
            $res = Http::connectTimeout(10)->timeout(60)->get("{$this->baseUrl}/erp/lismonta", [
                'empresa'     => $this->empresa,
                'serie'       => $c->winperfil_serie,
                'presupuesto' => $c->winperfil_presupuesto ?: $c->winperfil_numero,
                'oferta'      => (int) ($c->winperfil_oferta ?: 1),
            ]);
        } catch (\Throwable $e) {
            throw new \RuntimeException('No se pudo conectar con Winperfil: ' . $e->getMessage());
        }

        if ($res->failed()) {
            throw new \RuntimeException("Winperfil respondió {$res->status()}.");
        }

        $modelos = $res->json()['datos']['modelos'] ?? null;
        if (!is_array($modelos) || !$modelos) {
            throw new \RuntimeException('Winperfil no devolvió materiales para este presupuesto/oferta.');
        }

        return $modelos;
    }

    /** Venta parcial: solo las ventanas vendidas (mismo criterio que la lista de materiales). */
    public function ventanasVendidas(Cotizacion $c): ?array
    {
        if ($c->estado_tecnico !== 'sin_oferta') {
            return null;
        }
        $etq = [];
        foreach ($c->detalles()->where('tipo_item', 'winperfil')->get() as $d) {
            $e = mb_strtolower(trim(explode('—', (string) $d->descripcion)[0]));
            if (!preg_match('/^v\d+$/', $e)) {
                return null;
            }
            $etq[] = $e;
        }

        return $etq ?: null;
    }

    /**
     * Líneas de termopanel de los modelos: se juntan las idénticas de una misma ventana
     * (las 2 hojas de una corredera iguales son 1 línea de cantidad 2).
     */
    public function extraerLineas(array $modelos, ?array $vendidas = null): array
    {
        $grupos = [];
        foreach ($modelos as $mi => $m) {
            $ventana = $this->limpiar((string) ($m['Tipo'] ?? '')) ?: ('V' . ($mi + 1));
            if ($vendidas && !in_array(mb_strtolower(trim($ventana)), $vendidas, true)) {
                continue;
            }
            $colorTexto = $this->limpiar((string) ($m['Color'] ?? ''));

            foreach ($m['detalle'] ?? [] as $d) {
                if ((int) ($d['TipoElemento'] ?? -1) !== 1) {
                    continue; // solo vidrios
                }
                $ref  = $this->limpiar((string) ($d['Referencia'] ?? ''));
                $desc = $this->limpiar((string) ($d['Descripcion'] ?? ''));
                if (!self::esTermopanel($ref, $desc)) {
                    continue;
                }
                $ancho = (int) round((float) ($d['Longitud'] ?? 0));
                $alto  = (int) round((float) ($d['Alto'] ?? 0));
                if ($ancho <= 0 || $alto <= 0) {
                    continue;
                }
                $cant = max(1, (int) ($d['TotalUnidades'] ?? $d['Cantidad'] ?? 1));

                $k = "$ventana|$ref|$ancho|$alto";
                if (isset($grupos[$k])) {
                    $grupos[$k]['cantidad'] += $cant;
                } else {
                    $grupos[$k] = [
                        'ventana' => $ventana, 'referencia' => $ref, 'descripcion' => $desc,
                        'ancho_mm' => $ancho, 'alto_mm' => $alto, 'cantidad' => $cant,
                        'color_texto' => $colorTexto,
                    ];
                }
            }
        }

        return $this->numerarClaves($grupos);
    }

    /** Identidad estable de cada línea: ventana + referencia + n° de orden dentro de esa ventana/referencia. */
    private function numerarClaves(array $grupos): array
    {
        $contador = [];
        $lineas = [];
        foreach ($grupos as $g) {
            $base = $g['ventana'] . '|' . $g['referencia'];
            $contador[$base] = ($contador[$base] ?? 0) + 1;
            $g['clave'] = $base . '|' . $contador[$base];
            $lineas[] = $g;
        }

        return $lineas;
    }

    /**
     * Termopaneles propios de una venta de mostrador (Venta Express): línea de vidrio con medidas y producto
     * Vialum con receta (la verdad se revisa aquí, no se confía en lo que mande la pantalla). Se llama una sola vez al
     * emitir/guardar; si se repite no duplica (la clave identifica la línea de ese documento o cotización).
     *
     * @param array<int,array> $items  líneas de la venta: pcp_id, ancho, alto, piezas, separador
     * @return array{creadas:int, omitidas:int}
     */
    public function desdeVenta(array $items, ?int $cotizacionId, ?int $documentoId, ?string $cliente, ?string $nota = null): array
    {
        $res = ['creadas' => 0, 'omitidas' => 0];
        $ref = $cotizacionId ? "C{$cotizacionId}" : "D{$documentoId}";

        foreach (array_values($items) as $i => $it) {
            $ancho  = (int) round((float) ($it['ancho'] ?? 0));
            $alto   = (int) round((float) ($it['alto'] ?? 0));
            $piezas = (int) ($it['piezas'] ?? 0);
            if (empty($it['pcp_id']) || $ancho <= 0 || $alto <= 0 || $piezas <= 0) {
                continue;
            }
            $pcp = ProductoColorProveedor::with(['producto', 'proveedor'])->find($it['pcp_id']);
            if (!$this->esTermopanelPropio($pcp)) {
                $res['omitidas']++;
                continue;
            }
            $clave = "VE|{$ref}|" . ($i + 1);
            if (OrdenTermopanel::where('origen', 'venta_express')->where('clave', $clave)->exists()) {
                continue;
            }
            $sep = $it['separador'] ?? null;
            $datos = $this->datosFila([
                'ventana' => 'VE', 'referencia' => 'PCP' . $pcp->id, 'descripcion' => (string) $pcp->producto?->nombre,
                'ancho_mm' => $ancho, 'alto_mm' => $alto, 'cantidad' => $piezas, 'color_texto' => '', 'es_propio' => true,
                'separador' => in_array($sep, self::SEPARADORES, true) ? $sep : null,
            ], $cliente);

            OrdenTermopanel::create($datos + [
                'cotizacion_id' => $cotizacionId, 'documento_facturacion_id' => $documentoId, 'origen' => 'venta_express',
                'clave' => $clave, 'estado' => 'pendiente', 'observaciones' => $nota,
            ]);
            $res['creadas']++;
        }

        return $res;
    }

    private function aplicar(Cotizacion $cotizacion, array $lineas, string $origen): array
    {
        $cliente = $this->nombreCliente($cotizacion);
        $res = ['creadas' => 0, 'actualizadas' => 0, 'eliminadas' => 0, 'avisos' => 0, 'total' => count($lineas)];

        DB::transaction(function () use ($cotizacion, $lineas, $cliente, $origen, &$res) {
            $existentes = OrdenTermopanel::where('cotizacion_id', $cotizacion->id)
                ->where('origen', $origen)->get()->keyBy('clave');
            $vistas = [];

            foreach ($lineas as $l) {
                $vistas[$l['clave']] = true;
                $datos = $this->datosFila($l, $cliente);
                $fila  = $existentes[$l['clave']] ?? null;

                if (!$fila) {
                    OrdenTermopanel::create($datos + [
                        'cotizacion_id' => $cotizacion->id, 'origen' => $origen, 'clave' => $l['clave'],
                        'estado' => 'pendiente',
                    ]);
                    $res['creadas']++;
                    continue;
                }
                if ($fila->estado === 'descartada') {
                    continue; // el usuario la sacó a mano: no se vuelve a crear
                }
                if ($fila->estado === 'pendiente') {
                    $fila->fill($datos);
                    if ($fila->isDirty()) {
                        $fila->aviso = null;
                        $fila->save();
                        $res['actualizadas']++;
                    }
                    continue;
                }

                // Ya entregada a fabricación: no se modifica, solo se avisa si cambió algo
                $dif = $this->diferencias($fila, $datos);
                if ($dif && $fila->aviso !== $dif) {
                    $fila->aviso = $dif;
                    $fila->save();
                    $res['avisos']++;
                }
            }

            foreach ($existentes as $clave => $fila) {
                if (isset($vistas[$clave]) || $fila->estado === 'descartada') {
                    continue;
                }
                if ($fila->estado === 'pendiente') {
                    $fila->delete();
                    $res['eliminadas']++;
                } else {
                    $aviso = $origen === 'winperfil' ? 'Esta línea ya no está en la cotización de Winperfil.' : 'Esta línea ya no está en la cotización.';
                    if ($fila->aviso !== $aviso) {
                        $fila->aviso = $aviso;
                        $fila->save();
                        $res['avisos']++;
                    }
                }
            }
        });

        // La lista de la CNC se mantiene al día con las órdenes (nunca debe bloquear la sincronización)
        try {
            app(CncPiezaService::class)->sincronizarCotizacion($cotizacion->id);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('CNC: no se pudo actualizar la lista', ['cotizacion' => $cotizacion->id, 'error' => $e->getMessage()]);
        }

        return $res;
    }

    /** Campos calculados de una fila a partir de una línea de Winperfil. */
    private function datosFila(array $l, ?string $cliente): array
    {
        $v = self::interpretarVidrio($l['referencia'], $l['descripcion']);
        [$sepAncho, $sepAlto] = self::medidaSeparador($l['ancho_mm'], $l['alto_mm']);
        [$colorId, $separador] = $this->colorYSeparador($l['color_texto']);
        if (array_key_exists('separador', $l)) {
            // Elegido a mano (venta de mostrador): no se deduce del color de una ventana
            [$colorId, $separador] = [null, $l['separador'] ?: null];
        }

        if (array_key_exists('es_propio', $l)) {
            $v['es_propio'] = (bool) $l['es_propio'];
        }

        return $v + [
            'cliente'      => $cliente,
            'ventana'      => $l['ventana'],
            'referencia'   => $l['referencia'],
            'descripcion'  => $l['descripcion'],
            'ancho_mm'     => $l['ancho_mm'],
            'alto_mm'      => $l['alto_mm'],
            'cantidad'     => $l['cantidad'],
            'sep_ancho_mm' => $sepAncho,
            'sep_alto_mm'  => $sepAlto,
            'color_texto'  => $l['color_texto'],
            'color_id'     => $colorId,
            'separador'    => $separador,
        ];
    }

    /** Texto con lo que cambió respecto de una fila ya entregada (null si no cambió nada que importe). */
    private function diferencias(OrdenTermopanel $fila, array $nuevos): ?string
    {
        $partes = [];
        if ((int) $fila->ancho_mm !== (int) $nuevos['ancho_mm'] || (int) $fila->alto_mm !== (int) $nuevos['alto_mm']) {
            $partes[] = "medida {$nuevos['ancho_mm']}×{$nuevos['alto_mm']} (entregada {$fila->ancho_mm}×{$fila->alto_mm})";
        }
        if ((int) $fila->cantidad !== (int) $nuevos['cantidad']) {
            $partes[] = "cantidad {$nuevos['cantidad']} (entregada {$fila->cantidad})";
        }
        if ((string) $fila->composicion !== (string) $nuevos['composicion'] || (string) $fila->tipo_vidrio !== (string) $nuevos['tipo_vidrio']) {
            $partes[] = "vidrio {$nuevos['composicion']} {$nuevos['tipo_vidrio']} (entregado {$fila->composicion} {$fila->tipo_vidrio})";
        }
        if ((string) $fila->separador !== (string) $nuevos['separador']) {
            $partes[] = 'separador ' . ($nuevos['separador'] ?: 'sin definir') . ' (entregado ' . ($fila->separador ?: 'sin definir') . ')';
        }

        return $partes ? 'La cotización cambió después de entregar: ' . implode('; ', $partes) . '.' : null;
    }

    public function nombreCliente(Cotizacion $c): ?string
    {
        $cl = $c->cliente;
        if (!$cl) {
            return null;
        }
        $n = trim((string) ($cl->razon_social ?? ''));
        if ($n === '') {
            $n = trim(($cl->first_name ?? '') . ' ' . ($cl->last_name ?? ''));
        }

        return $n !== '' ? $n : null;
    }

    public function limpiar(string $s): string
    {
        if ($s !== '' && !mb_check_encoding($s, 'UTF-8')) {
            $s = mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
        }
        $s = str_replace("\u{FFFD}", '', $s);

        return trim(preg_replace('/\s+/', ' ', str_replace(["\r\n", "\r", "\n"], ' ', $s)));
    }
}
