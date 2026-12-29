<?php

namespace App\Services;

use App\Models\Cotizacion;
use App\Models\OrdenTermopanel;
use App\Models\CncPieza;
use App\Support\XlsWriter;
use Illuminate\Support\Facades\DB;

/**
 * Lista de vidrios para la CNC de corte y el archivo (.xls / .csv) que lee su software.
 * Cada fila = un grupo de vidrios iguales (misma medida y espesor).
 */
class CncPiezaService
{
    public const CABECERA = [
        'Piece Number', 'X DIM', 'Y DIM', 'Customer', 'Order', 'MATERIAL CODE ', 'NOTE', 'RACK', 'Priority',
        '', '', '', '', '',
        'EXTRADATA1', 'EXTRADATA2', 'EXTRADATA3', 'EXTRADATA4', 'EXTRADATA5',
        'EXTRADATA6', 'EXTRADATA7', 'EXTRADATA8', 'EXTRADATA9', 'EXTRADATA10',
    ];

    public function __construct(private OrdenTermopanelService $ordenes)
    {
    }

    /** Espesor en mm que aparece en un texto («Vidrio 5mm», «CR05CL», «LAM06CL»). */
    public static function espesorDeTexto(string $texto): ?int
    {
        // Laminado «3+3», «4+4», «5+5»: el espesor es la suma (6, 8 y 10 mm).
        if (stripos($texto, 'LAMINAD') !== false && preg_match('/(?<!\d)(\d{1,2})\s*\+\s*(\d{1,2})(?!\s*\+|\d)/', $texto, $m) && $m[1] === $m[2]) {
            return (int) $m[1] * 2;
        }
        if (preg_match('/(\d{1,2})\s*mm/i', $texto, $m)) {
            return (int) $m[1];
        }
        if (preg_match('/^[A-Z]{2,4}\s*0?(\d{1,2})(?!\d)/i', trim($texto), $m)) {
            return (int) $m[1];
        }

        return null;
    }

    /** Tipo de vidrio que indica un tramo de la referencia de Winperfil («04», «06LAM», «04SEM», «04EMP», «06TEMLOWE»). */
    private static function tipoDeTramo(string $tramo): string
    {
        $t = strtoupper($tramo);
        if (str_contains($t, 'EMP')) {
            return 'empavonado';
        }
        if (str_contains($t, 'SEM')) {
            return 'semilla';
        }
        if (str_contains($t, 'LOWE') || str_contains($t, 'LOW-E') || str_contains($t, 'LOW E')) {
            return 'low-e';
        }
        if (str_contains($t, 'SOLAR') || preg_match('/\d\s*SC\b/', $t)) {
            return 'control solar';
        }
        if (str_contains($t, 'LAM')) {
            return 'laminado';
        }

        return 'claro';
    }

    /**
     * Tipo de cada uno de los 2 vidrios de un termopanel: [exterior, interior].
     * Con la referencia de Winperfil (DVH04SEM+10+06LAM) cada lado toma el suyo. Si la fila no la tiene (Excel, a mano)
     * y su tipo no es claro, vale para un solo vidrio (el interior) y el otro es claro.
     */
    public static function tiposPorVidrio(OrdenTermopanel $o): array
    {
        $ext = $int = 'claro';
        $ref = preg_replace('/^(DVH|TP)\s*/', '', strtoupper(trim((string) $o->referencia)));
        $tramos = explode('+', $ref);
        if (count($tramos) === 3) {
            $ext = self::tipoDeTramo($tramos[0]);
            $int = self::tipoDeTramo($tramos[2]);
        }
        $fila = in_array($o->tipo_vidrio, CncPieza::TIPOS, true) ? $o->tipo_vidrio : 'claro';
        if ($ext === 'claro' && $int === 'claro' && $fila !== 'claro') {
            $int = $fila;
        }

        return [$ext, $int];
    }

    /** Tipo de un vidrio suelto (no termopanel) según su referencia/descripción: además de los de termopanel, templado, satén y espejo. */
    public static function tipoDeSuelto(string $ref, string $desc): string
    {
        $t = strtoupper($ref . ' ' . $desc);
        if (str_contains($t, 'SATEN') || str_contains($t, 'SATÉN')) {
            return 'saten';
        }
        if (str_contains($t, 'ESPEJO') || preg_match('/^ESP\d/', strtoupper(trim($ref)))) {
            return 'espejo';
        }
        $tipo = OrdenTermopanelService::interpretarVidrio($ref, $desc)['tipo_vidrio'];
        if ($tipo === 'claro' && (str_contains($t, 'TEMPLADO') || preg_match('/^TEMP\d/', strtoupper(trim($ref))))) {
            return 'templado';
        }

        return $tipo;
    }

    /**
     * Grupos de vidrios de una fila de termopanel: siempre 2 vidrios por termo (exterior e interior), cada uno con su
     * espesor y su tipo. Si los dos son iguales van en un solo grupo.
     */
    public static function gruposDeTermopanel(OrdenTermopanel $o): array
    {
        $cant = (int) $o->cantidad;
        $ext = $o->esp_ext_mm ? (int) $o->esp_ext_mm : null;
        $int = $o->esp_int_mm ? (int) $o->esp_int_mm : null;
        [$tExt, $tInt] = self::tiposPorVidrio($o);
        $nota = fn (string $t) => in_array($t, ['empavonado', 'semilla'], true) ? strtoupper($t) : null;

        if ($ext === $int && $tExt === $tInt) {
            return [['espesor_mm' => $ext, 'cantidad' => $cant * 2, 'nota' => $nota($tExt), 'tipo' => $tExt, 'sufijo' => (string) $ext]];
        }

        return [
            ['espesor_mm' => $ext, 'cantidad' => $cant, 'nota' => $nota($tExt), 'tipo' => $tExt, 'sufijo' => "e$ext"],
            ['espesor_mm' => $int, 'cantidad' => $cant, 'nota' => $nota($tInt), 'tipo' => $tInt, 'sufijo' => "i$int"],
        ];
    }

    /**
     * Regenera las piezas que vienen de las órdenes de termopanel de una cotización.
     * Las pendientes se ajustan; las ya exportadas no se tocan; las descartadas a mano no vuelven.
     * Solo entran los termopaneles fabricados por nosotros.
     */
    public function sincronizarCotizacion(int $cotizacionId): array
    {
        $ordenes = OrdenTermopanel::where('cotizacion_id', $cotizacionId)
            ->where('estado', '!=', 'descartada')->where('es_propio', true)->get();
        $existentes = CncPieza::where('origen', 'termopanel')->where('cotizacion_id', $cotizacionId)->get();

        return $this->aplicarOrdenes($ordenes, $existentes, $cotizacionId);
    }

    /** Lo mismo para un termopanel agregado a mano (sin cotización). */
    public function sincronizarOrden(OrdenTermopanel $orden): array
    {
        $ordenes = ($orden->estado !== 'descartada' && $orden->es_propio) ? collect([$orden]) : collect();
        $existentes = CncPieza::where('origen', 'termopanel')->where('orden_termopanel_id', $orden->id)->get();

        return $this->aplicarOrdenes($ordenes, $existentes, $orden->cotizacion_id);
    }

    private function aplicarOrdenes($ordenes, $existentes, ?int $cotizacionId): array
    {
        $res = ['creadas' => 0, 'actualizadas' => 0, 'eliminadas' => 0];

        DB::transaction(function () use ($ordenes, $existentes, $cotizacionId, &$res) {
            $deseadas = [];
            foreach ($ordenes as $o) {
                foreach (self::gruposDeTermopanel($o) as $g) {
                    $deseadas["t{$o->id}|{$g['sufijo']}"] = $g + [
                        'orden_termopanel_id' => $o->id, 'cliente' => $o->cliente, 'ventana' => $o->ventana,
                        'ancho_mm' => $o->ancho_mm, 'alto_mm' => $o->alto_mm,
                    ];
                }
            }

            $existentes = $existentes->keyBy('clave');
            foreach ($deseadas as $clave => $g) {
                $datos = [
                    'orden_termopanel_id' => $g['orden_termopanel_id'], 'cliente' => $g['cliente'], 'ventana' => $g['ventana'],
                    'ancho_mm' => $g['ancho_mm'], 'alto_mm' => $g['alto_mm'], 'cantidad' => $g['cantidad'],
                    'espesor_mm' => $g['espesor_mm'], 'tipo_vidrio' => $g['tipo'],
                ];
                $fila = $existentes[$clave] ?? null;
                if (!$fila) {
                    CncPieza::create($datos + ['origen' => 'termopanel', 'cotizacion_id' => $cotizacionId, 'clave' => $clave,
                        'nota' => $g['nota'], 'estado' => 'pendiente']);
                    $res['creadas']++;
                } elseif ($fila->estado === 'pendiente') {
                    $fila->fill($datos); // la nota se edita a mano: no se pisa
                    if ($fila->isDirty()) {
                        $fila->save();
                        $res['actualizadas']++;
                    }
                }
            }
            foreach ($existentes as $clave => $fila) {
                if (!isset($deseadas[$clave]) && $fila->estado === 'pendiente') {
                    $fila->delete();
                    $res['eliminadas']++;
                }
            }
        });

        return $res;
    }

    /**
     * Trae a la lista los vidrios «sueltos» de una cotización (no termopanel): vidrios simples de Winperfil
     * o paños de las ventanas de la app que no son termopanel propio. Devuelve cuántos agregó y los avisos.
     */
    public function traerVidriosDeCotizacion(Cotizacion $cotizacion): array
    {
        $cotizacion->loadMissing('cliente');
        $cliente = $this->ordenes->nombreCliente($cotizacion);
        $grupos = [];
        $avisos = [];

        if ($cotizacion->winperfil_numero) {
            $modelos = $this->ordenes->leerModelos($cotizacion);
            $vendidas = $this->ordenes->ventanasVendidas($cotizacion);
            foreach ($modelos as $mi => $m) {
                $ventana = $this->ordenes->limpiar((string) ($m['Tipo'] ?? '')) ?: ('V' . ($mi + 1));
                if ($vendidas && !in_array(mb_strtolower(trim($ventana)), $vendidas, true)) {
                    continue;
                }
                foreach ($m['detalle'] ?? [] as $d) {
                    if ((int) ($d['TipoElemento'] ?? -1) !== 1) {
                        continue;
                    }
                    $ref = $this->ordenes->limpiar((string) ($d['Referencia'] ?? ''));
                    $desc = $this->ordenes->limpiar((string) ($d['Descripcion'] ?? ''));
                    if (OrdenTermopanelService::esTermopanel($ref, $desc)) {
                        continue;
                    }
                    $ancho = (int) round((float) ($d['Longitud'] ?? 0));
                    $alto = (int) round((float) ($d['Alto'] ?? 0));
                    if ($ancho <= 0 || $alto <= 0) {
                        continue;
                    }
                    $esp = self::espesorDeTexto($ref) ?? self::espesorDeTexto($desc);
                    $cant = max(1, (int) ($d['TotalUnidades'] ?? $d['Cantidad'] ?? 1));
                    $this->sumar($grupos, $ventana, $ref, $ancho, $alto, $cant, $esp, $desc,
                        self::tipoDeSuelto($ref, $desc));
                }
            }
        } else {
            $ventanas = $cotizacion->ventanas()
                ->with(['color', 'productoVidrioProveedor.producto', 'productoVidrioProveedor.proveedor'])->orderBy('id')->get();
            $n = 0;
            foreach ($ventanas as $v) {
                $n++;
                $etq = 'V' . $n;
                try {
                    $panos = CalculoVentanaService::vidriosDe($this->ordenes->ventanaParaCalculo($v));
                } catch (\Throwable $e) {
                    $avisos[] = "$etq: no se pudo calcular el vidrio ({$e->getMessage()})";
                    continue;
                }
                foreach ($panos as $p) {
                    $pcp = $this->ordenes->combinacionDelVidrio($v, $p);
                    if ($pcp && $pcp->receta_termopanel_id && stripos((string) $pcp->proveedor?->nombre, 'vialum') !== false) {
                        continue; // es termopanel propio: va por la orden de termopanel
                    }
                    $ancho = (int) round($p['ancho_mm']);
                    $alto = (int) round($p['alto_mm']);
                    if ($ancho <= 0 || $alto <= 0) {
                        continue;
                    }
                    $nombre = (string) $pcp?->producto?->nombre;
                    $this->sumar($grupos, $etq, 'P' . ($pcp->id ?? 0), $ancho, $alto, (int) $p['cantidad'], self::espesorDeTexto($nombre), $nombre,
                        self::tipoDeSuelto('', $nombre));
                }
            }
        }

        $res = ['creadas' => 0, 'existentes' => 0, 'sin_espesor' => 0, 'avisos' => $avisos];
        foreach ($grupos as $clave => $g) {
            $clave = "c{$cotizacion->id}|$clave";
            if (CncPieza::where('clave', $clave)->where('origen', 'cotizacion')->exists()) {
                $res['existentes']++;
                continue;
            }
            CncPieza::create([
                'origen' => 'cotizacion', 'cotizacion_id' => $cotizacion->id, 'clave' => $clave, 'cliente' => $cliente,
                'ventana' => $g['ventana'], 'ancho_mm' => $g['ancho_mm'], 'alto_mm' => $g['alto_mm'], 'cantidad' => $g['cantidad'],
                'espesor_mm' => $g['espesor_mm'], 'tipo_vidrio' => $g['tipo'], 'nota' => null, 'estado' => 'pendiente',
            ]);
            $res['creadas']++;
            if (!$g['espesor_mm']) {
                $res['sin_espesor']++;
            }
        }

        return $res;
    }

    private function sumar(array &$grupos, string $ventana, string $ref, int $ancho, int $alto, int $cant, ?int $esp, string $desc, string $tipo = 'claro'): void
    {
        $k = "$ventana|$ref|{$ancho}x{$alto}";
        if (isset($grupos[$k])) {
            $grupos[$k]['cantidad'] += $cant;
        } else {
            $grupos[$k] = ['ventana' => $ventana, 'ancho_mm' => $ancho, 'alto_mm' => $alto, 'cantidad' => $cant, 'espesor_mm' => $esp, 'desc' => $desc, 'tipo' => $tipo];
        }
    }

    /**
     * Filas del archivo para la CNC, ordenadas por espesor. Las piezas sin código de material
     * (espesor no definido en cnc_materiales) quedan fuera y se devuelven aparte.
     *
     * @return array{filas:array, omitidas:array, piezas:\Illuminate\Support\Collection}
     */
    public function filasParaArchivo(array $ids): array
    {
        $codigos = self::codigosDeMaterial();
        $piezas = CncPieza::whereIn('id', $ids)->where('estado', '!=', 'descartada')
            ->orderBy('espesor_mm')->orderBy('tipo_vidrio')->orderBy('cliente')->orderBy('ventana')->orderBy('id')->get();

        $filas = [self::CABECERA];
        $omitidas = [];
        $usadas = collect();
        foreach ($piezas as $p) {
            $codigo = self::codigoDe($codigos, $p);
            if ($codigo === null) {
                $omitidas[] = $p;
                continue;
            }
            $filas[] = [(int) $p->cantidad, (int) $p->ancho_mm, (int) $p->alto_mm, (string) $p->cliente, (string) $p->ventana,
                (int) $codigo, (string) $p->nota, '', 0];
            $usadas->push($p);
        }

        return ['filas' => $filas, 'omitidas' => $omitidas, 'piezas' => $usadas];
    }

    /** Códigos de material de la CNC, por «espesor|tipo» (cada tipo de vidrio tiene el suyo; sin código no se exporta). */
    public static function codigosDeMaterial(): array
    {
        $r = [];
        foreach (DB::table('cnc_materiales')->get() as $m) {
            $r[$m->espesor_mm . '|' . ($m->tipo_vidrio ?: 'claro')] = (int) $m->codigo;
        }

        return $r;
    }

    public static function codigoDe(array $codigos, CncPieza $p): ?int
    {
        return $p->espesor_mm ? ($codigos[$p->espesor_mm . '|' . ($p->tipo_vidrio ?: 'claro')] ?? null) : null;
    }

    public function xls(array $filas): string
    {
        return XlsWriter::build($filas);
    }

    /** CSV con coma, comillas cuando hace falta y saltos \r\n; en Latin-1 (software de máquina antiguo). */
    public function csv(array $filas): string
    {
        $out = '';
        foreach ($filas as $f) {
            $celdas = array_map(function ($v) {
                $v = (string) $v;
                if (preg_match('/[",\r\n]/', $v)) {
                    $v = '"' . str_replace('"', '""', $v) . '"';
                }

                return $v;
            }, $f);
            $out .= implode(',', $celdas) . "\r\n";
        }

        return mb_convert_encoding($out, 'ISO-8859-1', 'UTF-8');
    }
}
