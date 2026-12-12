<?php
// 02_BACKEND/src/utils/XlsxWriter.php - Genera un .xlsx simple (una hoja, encabezado con estilo, filtros y fila fija).
// No depende de ZipArchive (la extensión zip no está habilitada en el servidor). 2026-12-08: el paquete se arma con
// sgsEmpaquetarZip (antes PharData, cuyos .xlsx Excel no abría) y lleva el diseño WIN (pedido del usuario): título con
// la marca, encabezado naranja WIN, filas alternadas en naranja suave, bordes finos, filtros y encabezado fijo.
require_once __DIR__ . '/../config/excel_lector.php';

final class XlsxWriter
{
    // Estilos (índice en cellXfs)
    private const S_ENCABEZADO = 1, S_CELDA = 2, S_CELDA_ALTERNA = 3, S_TITULO = 4, S_SUBTITULO = 5;

    /**
     * @param string[] $headers  Títulos de columna
     * @param array<int,array<int,string|int|float|null>> $rows
     * @param int[] $widths  Ancho de cada columna (caracteres)
     * @param string $titulo  Título arriba de la tabla (opcional); $subtitulo va debajo, en gris (filtros, fecha)
     * @return string Contenido binario del archivo .xlsx
     */
    public static function build(string $sheetName, array $headers, array $rows, array $widths = [], string $titulo = '', string $subtitulo = ''): string
    {
        $sheetName = mb_substr(preg_replace('/[\\\\\/?*\[\]:]/u', ' ', $sheetName), 0, 31) ?: 'Hoja1';
        $nCols = max(1, count($headers));
        $ultima = self::col($nCols);
        // Con título: fila 1 título, fila 2 subtítulo, fila 3 en blanco y el encabezado en la fila 4.
        $filaEnc = $titulo !== '' ? 4 : 1;
        $filaFin = $filaEnc + count($rows);

        $zip = [];
        $zip['[Content_Types].xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
        $zip['_rels/.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
        $zip['xl/workbook.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . self::esc($sheetName) . '" sheetId="1" r:id="rId1"/></sheets>'
            . '<definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">' . self::esc("'" . str_replace("'", "''", $sheetName) . "'")
            . '!$A$' . $filaEnc . ':$' . $ultima . '$' . $filaFin . '</definedName></definedNames>'
            . '</workbook>';
        $zip['xl/_rels/workbook.xml.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';

        // Colores WIN: naranja FF5A0A (encabezado), naranja oscuro D8450B (título), naranja suave FFF6F0 (filas alternas),
        // texto 141414, gris 6B6D70 (subtítulo), borde EDE4DE.
        $borde = '<color rgb="FFEDE4DE"/>';
        $zip['xl/styles.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="5">'
            . '<font><sz val="10"/><color rgb="FF141414"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="15"/><color rgb="FFD8450B"/><name val="Calibri"/></font>'
            . '<font><sz val="9"/><color rgb="FF6B6D70"/><name val="Calibri"/></font>'
            . '<font><sz val="10"/><color rgb="FF141414"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFFF5A0A"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFFFF6F0"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="3"><border/>'
            . '<border><left style="thin">' . $borde . '</left><right style="thin">' . $borde . '</right><top style="thin">' . $borde . '</top><bottom style="thin">' . $borde . '</bottom></border>'
            . '<border><bottom style="medium"><color rgb="FFFF5A0A"/></bottom></border></borders>'
            . '<cellStyleXfs count="1"><xf/></cellStyleXfs>'
            . '<cellXfs count="6"><xf fontId="0"/>'
            . '<xf fontId="1" fillId="2" borderId="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            . '<xf fontId="4" borderId="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
            . '<xf fontId="4" fillId="3" borderId="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
            . '<xf fontId="2" borderId="2" applyFont="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            . '<xf fontId="3" applyFont="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            . '</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
            . '<sheetViews><sheetView workbookViewId="0" showGridLines="0"><pane ySplit="' . $filaEnc . '" topLeftCell="A' . ($filaEnc + 1) . '" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="18" customHeight="1"/>';
        if ($widths) {
            $xml .= '<cols>';
            foreach (array_values($widths) as $i => $w) $xml .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . (float)$w . '" customWidth="1"/>';
            $xml .= '</cols>';
        }
        $xml .= '<sheetData>';
        if ($titulo !== '') {
            // El título lleva la línea naranja de la marca a todo el ancho de la tabla.
            $xml .= self::row(1, array_pad([$titulo], $nCols, ''), self::S_TITULO, 26);
            $xml .= self::row(2, [$subtitulo], self::S_SUBTITULO, 16);
        }
        $xml .= self::row($filaEnc, $headers, self::S_ENCABEZADO, 30);
        foreach (array_values($rows) as $i => $r) $xml .= self::row($filaEnc + 1 + $i, array_values($r), $i % 2 ? self::S_CELDA_ALTERNA : self::S_CELDA);
        $xml .= '</sheetData>'
            . '<autoFilter ref="A' . $filaEnc . ':' . $ultima . $filaFin . '"/>'
            . '<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.3" footer="0.3"/>'
            . '<pageSetup orientation="landscape" fitToWidth="1" fitToHeight="0"/>'
            . '</worksheet>';
        $zip['xl/worksheets/sheet1.xml'] = $xml;
        return sgsEmpaquetarZip($zip);
    }

    private static function row(int $n, array $cells, int $style, float $alto = 0): string
    {
        $out = '<row r="' . $n . '"' . ($alto > 0 ? ' ht="' . $alto . '" customHeight="1"' : '') . '>';
        foreach (array_values($cells) as $i => $v) {
            $ref = self::col($i + 1) . $n;
            if ($v === null || $v === '') { $out .= '<c r="' . $ref . '" s="' . $style . '"/>'; continue; }
            if ((is_int($v) || is_float($v)) && is_finite((float)$v)) { $out .= '<c r="' . $ref . '" s="' . $style . '"><v>' . $v . '</v></c>'; continue; }
            $out .= '<c r="' . $ref . '" s="' . $style . '" t="inlineStr"><is><t xml:space="preserve">' . self::esc((string)$v) . '</t></is></c>';
        }
        return $out . '</row>';
    }

    private static function col(int $n): string
    {
        $s = '';
        for (; $n > 0; $n = intdiv($n - 1, 26)) $s = chr(65 + ($n - 1) % 26) . $s;
        return $s;
    }

    private static function esc(string $v): string
    {
        // Quita caracteres de control no válidos en XML y limita al máximo de Excel por celda
        $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $v) ?? '';
        return htmlspecialchars(mb_substr($v, 0, 32000), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
