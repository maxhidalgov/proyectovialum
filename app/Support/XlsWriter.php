<?php

namespace App\Support;

/**
 * Escritor mínimo de archivos .xls (Excel 97-2003, BIFF8 dentro de un contenedor OLE2) con UNA hoja de texto y números.
 * Sin librerías ni extensiones: se arma la misma estructura que escribe xlwt/Excel (el archivo base se tomó de un .xls
 * generado por xlwt y se verifica leyéndolo de vuelta). Lo usa la exportación de vidrios para la CNC.
 */
class XlsWriter
{
    // Registros fijos del libro (hasta antes de la hoja «Sheet1») y de la hoja, tomados de un .xls de referencia.
    private const GLOBALS = '0908100000060500bb0dcc070000000006000000e1000200b004c10002000000e20000005c0070004e6f6e6520202020202020202020202020202020202020202020202020202020202020202020202020202020202020202020202020202020202020202020202020202020202020202020202020202020202020202020202020202020202020202020202020202020202020202020202042000200b0046101020000003d01020001009c0002000e00190002000000120002000000630002000000130002000000af0102000000bc01020000004000020000008d00020000003d001200e0015a00cf3f4e2a380000000000010058022200020000000e0002000100b70102000000da000200000031001500c8000000ff7f90010000000001000500417269616c31001500c8000000ff7f90010000000001000500417269616c31001500c8000000ff7f90010000000001000500417269616c31001500c8000000ff7f90010000000001000500417269616c31001500c8000000ff7f90010000000001000500417269616c31001500c8000000ff7f90010000000001000500417269616c31001500c8000000ff7f90010000000001000500417269616c1e040c00a40007000047656e6572616ce00014000600a400f5ff200000f40000000000000000c020e00014000600a400f5ff200000f40000000000000000c020e00014000600a400f5ff200000f40000000000000000c020e00014000600a400f5ff200000f40000000000000000c020e00014000600a400f5ff200000f40000000000000000c020e00014000600a400f5ff200000f40000000000000000c020e00014000600a400f5ff200000f40000000000000000c020e00014000600a400f5ff200000f40000000000000000c020e00014000600a400f5ff200000f40000000000000000c020e00014000600a400f5ff200000f40000000000000000c020e00014000600a400f5ff200000f40000000000000000c020e00014000600a400f5ff200000f40000000000000000c020e00014000600a400f5ff200000f40000000000000000c020e00014000600a400f5ff200000f40000000000000000c020e00014000600a400f5ff200000f40000000000000000c020e00014000600a400f5ff200000f40000000000000000c020e00014000600a4000100200000f80000000000000000c020e00014000700a4000100200000f80000000000000000c02093020400008000ff600102000100';
    private const SHEET_PREFIX = '0908100000061000bb0dcc0700000000060000000d00020001000c00020064000f000200010011000200000010000800fca9f1d24d62503f5f0002000000800008000000000001000000250204000000ff0081000200010c00020e0000000000020000000000040000002a00020000002b00020000008200020001001b00020000001a000200000014000500020000265015000500020000264683000200010084000200000026000800333333333333d33f27000800333333333333d33f2800080085eb51b81e85e33f29000800ae47e17a14aed73fa10022000900640001000100010083002c012c019a9999999999b93f9a9999999999b93f0100120002000000dd0002000000190002000000630002000000130002000000';
    private const SHEET_SUFFIX = '3e021200b602000000004000000000000000000000000a000000';
    private const DIM_OFFSET = 88;   // posición del registro DIMENSIONS dentro del prefijo de la hoja

    /**
     * @param array<int, array<int, int|float|string|null>> $filas  filas de celdas (null = celda vacía)
     */
    public static function build(array $filas): string
    {
        $filas = array_values($filas);
        $nCols = 0;
        foreach ($filas as $f) {
            $nCols = max($nCols, count($f));
        }

        // Tabla de cadenas compartidas (SST)
        $sst = [];
        $refs = 0;
        foreach ($filas as $f) {
            foreach ($f as $v) {
                if (is_string($v) && $v !== '') {
                    $refs++;
                    $sst[$v] ??= count($sst);
                }
            }
        }

        // Hoja
        $hoja = hex2bin(self::SHEET_PREFIX);
        $dim = self::DIM_OFFSET + 4;
        $hoja = substr_replace($hoja, pack('VVvvv', 0, max(1, count($filas)), 0, max(1, $nCols), 0), $dim, 14);
        foreach ($filas as $r => $celdas) {
            $ultima = 0;
            foreach ($celdas as $c => $v) {
                if ($v !== null && $v !== '') {
                    $ultima = $c + 1;
                }
            }
            if ($ultima === 0) {
                continue;
            }
            $hoja .= self::registro(0x0208, pack('vvvvvvvv', $r, 0, $ultima, 0x00FF, 0, 0, 0x0100, 0x000F));
            foreach ($celdas as $c => $v) {
                if ($v === null || $v === '') {
                    continue;
                }
                if (is_string($v)) {
                    $hoja .= self::registro(0x00FD, pack('vvvV', $r, $c, 0x0011, $sst[$v]));
                } else {
                    $hoja .= self::registro(0x0203, pack('vvv', $r, $c, 0x0011) . pack('e', (float) $v));
                }
            }
        }
        $hoja .= hex2bin(self::SHEET_SUFFIX);

        // Libro: globales + BOUNDSHEET (con el desplazamiento de la hoja) + SST + EOF + hoja
        $sstRegistros = self::registrosSst($sst, $refs);
        $bound = self::registro(0x0085, pack('VCC', 0, 0, 0) . chr(6) . chr(0) . 'Sheet1');
        $globales = hex2bin(self::GLOBALS) . $bound . $sstRegistros . self::registro(0x000A, '');
        $offsetHoja = strlen($globales);
        $bound = self::registro(0x0085, pack('VCC', $offsetHoja, 0, 0) . chr(6) . chr(0) . 'Sheet1');
        $globales = hex2bin(self::GLOBALS) . $bound . $sstRegistros . self::registro(0x000A, '');

        return self::contenedorOle($globales . $hoja);
    }

    private static function registro(int $tipo, string $cuerpo): string
    {
        return pack('vv', $tipo, strlen($cuerpo)) . $cuerpo;
    }

    /** SST; si pasa de 8224 bytes se parte en registros CONTINUE entre cadena y cadena. */
    private static function registrosSst(array $sst, int $refs): string
    {
        $cadenas = [];
        foreach (array_keys($sst) as $texto) {
            $texto = (string) $texto;
            $ascii = mb_check_encoding($texto, 'ASCII') || self::esLatin1($texto);
            if ($ascii) {
                $cadenas[] = pack('vC', mb_strlen($texto, 'UTF-8'), 0) . mb_convert_encoding($texto, 'ISO-8859-1', 'UTF-8');
            } else {
                $cadenas[] = pack('vC', mb_strlen($texto, 'UTF-8'), 1) . mb_convert_encoding($texto, 'UTF-16LE', 'UTF-8');
            }
        }

        $cuerpos = [pack('VV', $refs, count($cadenas))];
        $i = 0;
        foreach ($cadenas as $c) {
            if (strlen($cuerpos[$i]) + strlen($c) > 8224) {
                $cuerpos[++$i] = '';
            }
            $cuerpos[$i] .= $c;
        }
        $salida = '';
        foreach ($cuerpos as $k => $cuerpo) {
            $salida .= self::registro($k === 0 ? 0x00FC : 0x003C, $cuerpo);
        }

        return $salida;
    }

    private static function esLatin1(string $s): bool
    {
        return @mb_convert_encoding(mb_convert_encoding($s, 'ISO-8859-1', 'UTF-8'), 'UTF-8', 'ISO-8859-1') === $s;
    }

    /** Contenedor OLE2 (versión 3, sectores de 512 bytes) con un solo flujo «Workbook» de al menos 4096 bytes (sin mini-flujo). */
    private static function contenedorOle(string $libro): string
    {
        $libro = str_pad($libro, max(4096, (int) (ceil(strlen($libro) / 512) * 512)), "\0");
        $tam = strlen($libro);
        $sectoresLibro = intdiv($tam, 512);
        $nFat = 1;
        while ($nFat * 128 < $sectoresLibro + $nFat + 1) {
            $nFat++;
        }
        if ($nFat > 109) {
            throw new \RuntimeException('El archivo .xls es demasiado grande.');
        }
        $sectorDir = $sectoresLibro + $nFat;

        $fat = [];
        for ($i = 0; $i < $sectoresLibro; $i++) {
            $fat[] = $i < $sectoresLibro - 1 ? $i + 1 : 0xFFFFFFFE;
        }
        for ($i = 0; $i < $nFat; $i++) {
            $fat[] = 0xFFFFFFFD;
        }
        $fat[] = 0xFFFFFFFE;                                  // directorio
        while (count($fat) % 128 !== 0) {
            $fat[] = 0xFFFFFFFF;
        }
        $fatBin = '';
        foreach ($fat as $e) {
            $fatBin .= pack('V', $e);
        }

        $difat = '';
        for ($i = 0; $i < 109; $i++) {
            $difat .= pack('V', $i < $nFat ? $sectoresLibro + $i : 0xFFFFFFFF);
        }
        $cab = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1" . str_repeat("\0", 16)
            . pack('vvvvv', 0x003E, 3, 0xFFFE, 9, 6) . str_repeat("\0", 6)
            . pack('VVVVVVVVV', 0, $nFat, $sectorDir, 0, 4096, 0xFFFFFFFE, 0, 0xFFFFFFFE, 0)
            . $difat;

        $dir = self::entradaDir('Root Entry', 5, 0xFFFFFFFF, 0xFFFFFFFF, 1, 0xFFFFFFFE, 0)
            . self::entradaDir('Workbook', 2, 0xFFFFFFFF, 0xFFFFFFFF, 0xFFFFFFFF, 0, $tam)
            . self::entradaDir('', 0, 0xFFFFFFFF, 0xFFFFFFFF, 0xFFFFFFFF, 0xFFFFFFFE, 0)
            . self::entradaDir('', 0, 0xFFFFFFFF, 0xFFFFFFFF, 0xFFFFFFFF, 0xFFFFFFFE, 0);

        return $cab . $libro . $fatBin . $dir;
    }

    private static function entradaDir(string $nombre, int $tipo, int $izq, int $der, int $hijo, int $inicio, int $tam): string
    {
        $n = $nombre === '' ? '' : mb_convert_encoding($nombre, 'UTF-16LE', 'UTF-8') . "\0\0";

        return str_pad($n, 64, "\0") . pack('vCC', strlen($n), $tipo, 1)
            . pack('VVV', $izq, $der, $hijo) . str_repeat("\0", 16) . pack('V', 0) . str_repeat("\0", 16)
            . pack('VVV', $inicio, $tam, 0);
    }
}
