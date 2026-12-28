<?php

namespace App\Services;

use App\Models\OrdenTermopanel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Importa el historial del Excel «OT Termopaneles» (hoja ot, descargada como CSV) a las órdenes de termopanel.
 * Se puede correr varias veces con archivos más nuevos: lo ya importado no se duplica.
 *
 * Columnas del Excel (posición): 0 nombre (solo en filas antiguas) · 1 obra/nombre · 2 ventana · 3 ancho C · 4 alto C ·
 * 5 cantidad · 8 ancho P · 9 alto P · 10 detalle · 11 separador · 13 entregado · 14 ML · 15 M2 · 16 año · 17 fecha.
 */
class OtExcelImportService
{
    private const ORIGEN = 'excel';

    /** @return array resumen (con $simular = true no se guarda nada) */
    public function importar(string $ruta, bool $simular = true, bool $quitarAusentes = false): array
    {
        $filas = $this->leer($ruta);
        $res = [
            'filas_archivo' => 0, 'nuevas' => 0, 'existentes' => 0, 'pasaron_a_entregada' => 0,
            'omitidas' => 0, 'composicion_completada' => 0, 'motivos_omitidas' => [], 'ausentes_pendientes' => 0, 'ausentes_quitados' => 0,
            'archivo' => ['termos' => 0, 'm2' => 0.0, 'por_anio' => []],
            'nuevas_resumen' => ['termos' => 0, 'm2' => 0.0, 'entregadas' => 0, 'pendientes' => 0],
        ];

        $existentes = OrdenTermopanel::where('origen', self::ORIGEN)->get(['id', 'clave', 'estado', 'composicion'])->keyBy('clave');
        $vistas = [];
        $contador = [];
        $nuevas = [];

        foreach ($filas as $n => $f) {
            $d = $this->interpretar($f);
            if (is_string($d)) {
                $res['omitidas']++;
                $res['motivos_omitidas'][$d] = ($res['motivos_omitidas'][$d] ?? 0) + 1;
                continue;
            }
            $res['filas_archivo']++;
            $m2 = round($d['ancho_mm'] / 1000 * $d['alto_mm'] / 1000 * $d['cantidad'], 6);
            $anio = $d['anio_para_resumen'] ?? 's/año';
            $res['archivo']['termos'] += $d['cantidad'];
            $res['archivo']['m2'] += $m2;
            $res['archivo']['por_anio'][$anio]['termos'] = ($res['archivo']['por_anio'][$anio]['termos'] ?? 0) + $d['cantidad'];
            $res['archivo']['por_anio'][$anio]['m2'] = ($res['archivo']['por_anio'][$anio]['m2'] ?? 0) + $m2;

            $base = sha1(implode('|', [$d['cliente'], $d['descripcion'], $d['ventana'], $d['ancho_mm'], $d['alto_mm'], $d['cantidad'], $d['observaciones']]));
            $contador[$base] = ($contador[$base] ?? 0) + 1;
            $clave = 'xls|' . $base . '|' . $contador[$base];
            $vistas[$clave] = true;

            $fila = $existentes[$clave] ?? null;
            if ($fila) {
                $res['existentes']++;
                // Completa la composición de filas importadas antes que no la traían (solo si aquí está vacía)
                if ($fila->composicion === null && $d['composicion'] !== null) {
                    $res['composicion_completada']++;
                    if (!$simular) {
                        OrdenTermopanel::where('id', $fila->id)->whereNull('composicion')->update([
                            'composicion' => $d['composicion'], 'esp_ext_mm' => $d['esp_ext_mm'], 'camara_mm' => $d['camara_mm'], 'esp_int_mm' => $d['esp_int_mm'],
                        ]);
                    }
                }
                // En el Excel se entregó después de la última importación: solo si aquí sigue pendiente
                if ($d['estado'] === 'entregada' && $fila->estado === 'pendiente') {
                    $res['pasaron_a_entregada']++;
                    if (!$simular) {
                        OrdenTermopanel::where('id', $fila->id)->update([
                            'estado' => 'entregada', 'entregada_at' => $d['entregada_at'], 'anio_historico' => $d['anio_historico'], 'updated_at' => now(),
                        ]);
                    }
                }
                continue;
            }

            $res['nuevas']++;
            $res['nuevas_resumen']['termos'] += $d['cantidad'];
            $res['nuevas_resumen']['m2'] += $m2;
            $res['nuevas_resumen'][$d['estado'] === 'entregada' ? 'entregadas' : 'pendientes']++;
            $nuevas[] = $this->paraInsertar($d, $clave);
        }

        foreach ($existentes as $clave => $fila) {
            if (!isset($vistas[$clave]) && $fila->estado === 'pendiente') {
                $res['ausentes_pendientes']++;
                if ($quitarAusentes && !$simular) {
                    $fila->delete();
                    $res['ausentes_quitados']++;
                }
            }
        }

        if (!$simular && $nuevas) {
            DB::transaction(function () use ($nuevas) {
                foreach (array_chunk($nuevas, 400) as $lote) {
                    DB::table('ordenes_termopanel')->insert($lote);
                }
            });
        }

        $res['archivo']['m2'] = round($res['archivo']['m2'], 2);
        $res['nuevas_resumen']['m2'] = round($res['nuevas_resumen']['m2'], 2);
        foreach ($res['archivo']['por_anio'] as &$a) {
            $a['m2'] = round($a['m2'], 2);
        }
        ksort($res['archivo']['por_anio']);
        $res['simulacion'] = $simular;

        return $res;
    }

    /** Filas del CSV (sin la cabecera). Acepta UTF-8 o Windows-1252. */
    private function leer(string $ruta): array
    {
        $texto = file_get_contents($ruta);
        if ($texto === false) {
            throw new \RuntimeException('No se pudo leer el archivo.');
        }
        $texto = preg_replace('/^\xEF\xBB\xBF/', '', $texto);
        if (!mb_check_encoding($texto, 'UTF-8')) {
            $texto = mb_convert_encoding($texto, 'UTF-8', 'Windows-1252');
        }

        $h = fopen('php://temp', 'r+');
        fwrite($h, $texto);
        rewind($h);
        $filas = [];
        $primera = true;
        while (($f = fgetcsv($h, 0, ',', '"', '')) !== false) {
            if ($primera) {
                $primera = false;
                continue;
            }
            $filas[] = $f;
        }
        fclose($h);

        return $filas;
    }

    /** Fila del Excel → datos de la orden, o un texto con el motivo si no sirve. */
    private function interpretar(array $f): array|string
    {
        $t = fn (int $i) => trim((string) ($f[$i] ?? ''));
        $num = fn (int $i) => is_numeric(str_replace(',', '.', $t($i))) ? (float) str_replace(',', '.', $t($i)) : null;

        $ancho = $num(3);
        $alto = $num(4);
        $cant = $num(5);
        if (!$ancho || $ancho <= 0 || !$alto || $alto <= 0) {
            return 'sin medidas';
        }
        if ($ancho < 50 || $alto < 50 || $ancho > 10000 || $alto > 10000) {
            return 'medida dudosa';
        }
        if (!$cant || $cant <= 0 || $cant > 1000) {
            return 'sin cantidad';
        }

        $cliente = $t(0) !== '' ? $t(0) : $t(1);
        $obra = $t(0) !== '' ? $t(1) : '';
        $detalle = $t(10);
        $ancho = (int) round($ancho);
        $alto = (int) round($alto);

        $comp = $ext = $cam = $int = null;
        if (preg_match('/(\d{1,2})\s*\+\s*(\d{1,2})\s*\+\s*(\d{1,2})/', $detalle . ' ' . $obra, $m)) {
            [$ext, $cam, $int] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            $comp = "$ext+$cam+$int";
        }
        // Regla del dueño (2026-12-28): detalle vacío = termopanel 4+10+4. Salvo que la obra indique otro espesor (5, 5mm, laminado…).
        if ($comp === null && $detalle === '' && !preg_match('/(^|\s)([5-9]|1\d)\s*(mm)?(\s|$)|lamin/i', $obra)) {
            [$ext, $cam, $int] = [4, 10, 4];
            $comp = '4+10+4';
        }
        $txt = mb_strtolower($detalle . ' ' . $obra);
        $tipo = str_contains($txt, 'empav') ? 'empavonado' : (str_contains($txt, 'semilla') ? 'semilla' : (preg_match('/\blam/', $txt) ? 'laminado' : 'claro'));

        $sepAncho = $num(8) > 0 ? (int) round($num(8)) : max(0, $ancho - OrdenTermopanelService::DESCUENTO_SEPARADOR_MM);
        $sepAlto = $num(9) > 0 ? (int) round($num(9)) : max(0, $alto - OrdenTermopanelService::DESCUENTO_SEPARADOR_MM);

        $sep = mb_strtoupper($t(11));
        $sep = in_array($sep, ['', 'X'], true) ? null : $sep;

        $entregado = strtoupper($t(13)) !== 'FALSE';
        $fecha = null;
        if ($entregado && preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $t(17), $m)) {
            try {
                $fecha = Carbon::create((int) $m[3], (int) $m[1], (int) $m[2], 12, 0, 0);
            } catch (\Throwable $e) {
                $fecha = null;
            }
        }
        $anioCol = preg_match('/^\d{4}$/', $t(16)) ? (int) $t(16) : null;

        return [
            'cliente' => $cliente, 'descripcion' => $obra !== '' ? $obra : null, 'ventana' => $t(2),
            'ancho_mm' => $ancho, 'alto_mm' => $alto, 'cantidad' => (int) round($cant),
            'sep_ancho_mm' => $sepAncho, 'sep_alto_mm' => $sepAlto,
            'composicion' => $comp, 'esp_ext_mm' => $ext, 'camara_mm' => $cam, 'esp_int_mm' => $int, 'tipo_vidrio' => $tipo,
            'separador' => $sep, 'observaciones' => $detalle !== '' ? $detalle : null,
            'estado' => $entregado ? 'entregada' : 'pendiente',
            'entregada_at' => $fecha,
            'anio_historico' => $entregado && !$fecha ? $anioCol : null,
            'anio_para_resumen' => $entregado ? ($anioCol ?? $fecha?->year) : null,
        ];
    }

    private function paraInsertar(array $d, string $clave): array
    {
        $creada = $d['entregada_at'] ?? ($d['anio_historico'] ? Carbon::create($d['anio_historico'], 1, 1, 12) : now());

        return [
            'cotizacion_id' => null, 'origen' => self::ORIGEN, 'clave' => $clave,
            'cliente' => mb_substr((string) $d['cliente'], 0, 200), 'ventana' => mb_substr((string) $d['ventana'], 0, 80),
            'referencia' => null, 'descripcion' => $d['descripcion'] ? mb_substr($d['descripcion'], 0, 200) : null,
            'composicion' => $d['composicion'], 'esp_ext_mm' => $d['esp_ext_mm'], 'camara_mm' => $d['camara_mm'], 'esp_int_mm' => $d['esp_int_mm'],
            'tipo_vidrio' => $d['tipo_vidrio'], 'ancho_mm' => $d['ancho_mm'], 'alto_mm' => $d['alto_mm'], 'cantidad' => $d['cantidad'],
            'sep_ancho_mm' => $d['sep_ancho_mm'], 'sep_alto_mm' => $d['sep_alto_mm'], 'color_texto' => null, 'color_id' => null,
            'separador' => $d['separador'] ? mb_substr($d['separador'], 0, 30) : null, 'es_propio' => 1,
            'observaciones' => $d['observaciones'], 'estado' => $d['estado'],
            'entregada_at' => $d['entregada_at'], 'entregada_por' => null, 'anio_historico' => $d['anio_historico'], 'aviso' => null,
            'created_at' => $creada, 'updated_at' => $creada,
        ];
    }
}
