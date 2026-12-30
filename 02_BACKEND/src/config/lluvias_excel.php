<?php
// 02_BACKEND/src/config/lluvias_excel.php - Excel de lluvias de Clima (2026-12-30, pedido del usuario: «descargarlo en automático
// siempre, el mismo Excel que me mandaste, pero de acuerdo a las fechas o el mes que yo quiero… el cuadro y el de detalles»).
// Dos hojas:
//   «Matriz»: zonas a la izquierda, días arriba (día de la semana y número), horas:minutos de lluvia de cada día con los tonos de
//     la matriz de la pantalla (menos de 1 h, de 1 h a menos de 3 h, 3 h o más) y el TOTAL por zona con fórmula. Cada lluvia
//     cuenta en el día en que empezó; la que sigue abierta cuenta hasta la hora de la descarga (lo dice debajo del título).
//   «Detalle»: las mismas columnas que el Excel de siempre (fecha, ciudad, supervisor, inicio, final, observaciones, minutos,
//     tramo horario y mes), con filtros y el encabezado fijo.
// Un mes o un rango de hasta SGS_LLUVIAS_EXCEL_DIAS días. Sin ZipArchive: el paquete lo arma sgsEmpaquetarZip (como XlsxWriter).
require_once __DIR__ . '/excel_lector.php'; // sgsEmpaquetarZip

const SGS_LLUVIAS_EXCEL_DIAS = 93; // unos 3 meses: la matriz sigue legible y el archivo se arma al instante

/** Valida el rango del Excel por fechas: [desde, hasta sin incluir] (AAAA-MM-DD) o el mensaje de error para el usuario. */
function sgsLluviasExcelRango(string $desde, string $hasta): array|string
{
    $d1 = DateTimeImmutable::createFromFormat('!Y-m-d', $desde);
    $d2 = DateTimeImmutable::createFromFormat('!Y-m-d', $hasta);
    if (!$d1 || !$d2 || $d1->format('Y-m-d') !== $desde || $d2->format('Y-m-d') !== $hasta) return 'Elige fechas válidas.';
    if ($d2 < $d1) return '«Hasta» no puede ser antes de «Desde».';
    $dias = $d1->diff($d2)->days + 1;
    if ($dias > SGS_LLUVIAS_EXCEL_DIAS) return 'El rango puede tener hasta ' . SGS_LLUVIAS_EXCEL_DIAS . " días (elegiste {$dias}).";
    return [$desde, $d2->modify('+1 day')->format('Y-m-d')];
}

/**
 * Arma el .xlsx y devuelve su contenido. $lluvias: de la más antigua a la más nueva, con zona, inicio, fin (null = sigue
 * lloviendo), aviso, observacion, minutos y sigue (la bitácora de api/dashboard_lluvias.php). $zonas: filas de la matriz (las
 * mismas de la pantalla). $desde y $hasta: primer y último día incluidos (AAAA-MM-DD). $zona: la zona del filtro, si hay.
 */
function sgsLluviasExcel(array $lluvias, array $zonas, string $desde, string $hasta, string $zona = ''): string
{
    // Colores del sistema (sgs-theme.css): naranja WIN, tinta, gris, bordes, lluvia (suave / media = 30 % sobre blanco / fuerte)
    $NARANJA = 'FFFF5A0A'; $BLANCO = 'FFFFFFFF'; $TINTA = 'FF141414'; $GRIS = 'FF6B6D70'; $BORDE = 'FFDDE3EA'; $BORDE_DET = 'FFBFBFBF';
    $LLUVIA = 'FF3F6E8F'; $LLUVIA_OSCURO = 'FF2B5070'; $LLUVIA_MEDIA = 'FFC5D4DD'; $LLUVIA_SUAVE = 'FFEAF2F8'; $FONDO_TOTAL = 'FFFFF6F0';
    $MESES = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Setiembre', 'Octubre', 'Noviembre', 'Diciembre'];
    $SEMANA = ['DOM', 'LUN', 'MAR', 'MIÉ', 'JUE', 'VIE', 'SÁB']; // date('w'): domingo = 0
    // Estilos (índice en cellXfs, ver $xfs más abajo)
    [$TITULO, $SUB, $SIGUE, $ENC, $ENC_ZONA, $ZONA, $CELDA, $TOTAL, $LEY_TIT, $LEY_SUAVE, $LEY_MEDIA, $LEY_FUERTE, $LEY_NADA, $NOTA, $DET_ENC, $DET, $DET_LARGO]
        = range(1, 17);

    $x = static fn(string $v): string => htmlspecialchars(mb_substr(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $v) ?? '', 0, 32000), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $col = static function (int $n): string { $s = ''; for (; $n > 0; $n = intdiv($n - 1, 26)) $s = chr(65 + ($n - 1) % 26) . $s; return $s; };
    $txt = static fn(string $ref, int $s, string $v): string => '<c r="' . $ref . '" s="' . $s . '" t="inlineStr"><is><t xml:space="preserve">' . $x($v) . '</t></is></c>';
    $num = static fn(string $ref, int $s, float $v): string => '<c r="' . $ref . '" s="' . $s . '"><v>' . rtrim(rtrim(sprintf('%.12F', $v), '0'), '.') . '</v></c>';
    $vacia = static fn(string $ref, int $s): string => '<c r="' . $ref . '" s="' . $s . '"/>';
    $fila = static fn(int $r, string $celdas, float $alto = 0): string => '<row r="' . $r . '"' . ($alto > 0 ? ' ht="' . $alto . '" customHeight="1"' : '') . '>' . $celdas . '</row>';

    // Días del periodo y título
    $dias = [];
    for ($d = new DateTimeImmutable($desde); $d->format('Y-m-d') <= $hasta; $d = $d->modify('+1 day')) $dias[] = $d;
    $n = count($dias);
    $ini = $dias[0]; $fin = $dias[$n - 1];
    $mesCompleto = $ini->format('d') === '01' && $fin->format('Y-m') === $ini->format('Y-m') && $fin->format('d') === $fin->format('t');
    $periodo = $mesCompleto ? $MESES[(int)$ini->format('n') - 1] . ' ' . $ini->format('Y')
        : ($n === 1 ? $ini->format('d/m/Y') : 'del ' . $ini->format('d/m/Y') . ' al ' . $fin->format('d/m/Y'));
    $variosMeses = $ini->format('Y-m') !== $fin->format('Y-m'); // entonces el número del día va con su mes (dd/mm)

    // Minutos por zona y día (cada lluvia en el día en que empezó) y las que siguen abiertas
    $minutos = []; $abiertas = [];
    foreach ($lluvias as $l) {
        $k = $l['zona'] . '|' . substr((string)$l['inicio'], 0, 10);
        $minutos[$k] = ($minutos[$k] ?? 0) + max(0, (int)$l['minutos']);
        if (!empty($l['sigue'])) $abiertas[] = $l['zona'] . ' (desde las ' . substr((string)$l['inicio'], 11, 5) . ')';
    }
    $extra = array_values(array_diff(array_unique(array_column($lluvias, 'zona')), $zonas)); // una zona fuera de la lista no se pierde
    sort($extra);
    $zonas = array_values(array_merge($zonas, $extra));

    // Hoja 1: matriz
    [$F1, $F2, $F0] = [5, 6, 7]; // encabezado en dos filas (día de la semana y número) y la primera zona
    $cTotal = $n + 2;
    $LD = $col($n + 1); $LT = $col($cTotal); // última columna de días y la del total
    $filas = [$fila(1, $txt('A1', $TITULO, ($mesCompleto ? 'Matriz mensual de lluvias · ' : 'Matriz de lluvias · ') . $periodo)),
        $fila(2, $txt('A2', $SUB, 'Horas de lluvia por zona y por día (horas:minutos). Datos del SGS al ' . date('d/m/Y H:i') . '.' . ($zona !== '' ? " Zona: {$zona}." : '')))];
    if ($abiertas) $filas[] = $fila(3, $txt('A3', $SIGUE, 'Sigue lloviendo en ' . implode(', ', $abiertas) . ': su tiempo cuenta hasta las ' . date('H:i') . '.'));
    $e1 = $txt('A' . $F1, $ENC_ZONA, 'ZONA'); $e2 = $vacia('A' . $F2, $ENC_ZONA);
    foreach ($dias as $i => $d) {
        $e1 .= $txt($col($i + 2) . $F1, $ENC, $SEMANA[(int)$d->format('w')]);
        $e2 .= $txt($col($i + 2) . $F2, $ENC, $d->format($variosMeses ? 'd/m' : 'd'));
    }
    $filas[] = $fila($F1, $e1 . $txt($LT . $F1, $ENC, 'TOTAL'), 16);
    $filas[] = $fila($F2, $e2 . $vacia($LT . $F2, $ENC), 16);
    foreach ($zonas as $j => $z) {
        $r = $F0 + $j;
        $celdas = $txt('A' . $r, $ZONA, $z);
        $suma = 0;
        foreach ($dias as $i => $d) {
            $m = $minutos[$z . '|' . $d->format('Y-m-d')] ?? 0;
            $suma += $m;
            $celdas .= $num($col($i + 2) . $r, $CELDA, $m / 1440);
        }
        $celdas .= '<c r="' . $LT . $r . '" s="' . $TOTAL . '"><f>SUM(B' . $r . ':' . $LD . $r . ')</f><v>' . rtrim(rtrim(sprintf('%.12F', $suma / 1440), '0'), '.') . '</v></c>';
        $filas[] = $fila($r, $celdas, 20);
    }
    $ultima = $F0 + max(1, count($zonas)) - 1;
    if (!$zonas) $filas[] = $fila($F0, $txt('A' . $F0, $NOTA, 'Sin zonas para mostrar.'));
    // Leyenda (una muestra por tono, con su texto al lado) y la nota: sirve igual para un mes que para pocos días
    $r = $ultima + 2;
    $filas[] = $fila($r, $txt('A' . $r, $LEY_TIT, 'Leyenda'));
    foreach ([['0:45', $LEY_SUAVE, 'Menos de 1 h'], ['1:30', $LEY_MEDIA, 'De 1 h a menos de 3 h'], ['3:15', $LEY_FUERTE, '3 h o más'], ['-', $LEY_NADA, 'Sin lluvia']] as [$muestra, $s, $texto]) {
        $r++;
        $filas[] = $fila($r, $txt('B' . $r, $s, $muestra) . $txt('C' . $r, $NOTA, $texto));
    }
    $r += 2;
    $filas[] = $fila($r, $txt('A' . $r, $NOTA, 'Cada lluvia se cuenta en el día en que empezó. TOTAL = suma del periodo por zona.'));
    $reglas = '';
    foreach ([['&gt;=180', 0], ['&gt;=60', 1], ['&gt;0', 2]] as $i => [$condicion, $dxf]) { // tonos de la pantalla: fuerte, media y leve
        $reglas .= '<cfRule type="expression" dxfId="' . $dxf . '" priority="' . ($i + 1) . '" stopIfTrue="1"><formula>ROUND(B' . $F0 . '*1440,0)' . $condicion . '</formula></cfRule>';
    }
    $anchoZona = max(17, min(40, 2 + max(array_map(static fn($z) => mb_strlen((string)$z), $zonas ?: [''])) * 1.15));
    $xmlns = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';
    $cab = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
    $margenes = '<pageMargins left="0.3" right="0.3" top="0.6" bottom="0.6" header="0.3" footer="0.3"/><pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="0"/>';
    $hoja1 = $cab . '<worksheet ' . $xmlns . '><sheetPr><pageSetUpPr fitToPage="1"/></sheetPr><dimension ref="A1:' . $LT . $r . '"/>'
        . '<sheetViews><sheetView showGridLines="0" tabSelected="1" workbookViewId="0"><pane xSplit="1" ySplit="' . $F2 . '" topLeftCell="B' . $F0 . '" activePane="bottomRight" state="frozen"/>'
        . '<selection pane="topRight"/><selection pane="bottomLeft"/><selection pane="bottomRight" activeCell="B' . $F0 . '" sqref="B' . $F0 . '"/></sheetView></sheetViews>'
        . '<sheetFormatPr defaultRowHeight="15"/><cols><col min="1" max="1" width="' . round($anchoZona, 1) . '" customWidth="1"/>'
        . '<col min="2" max="' . ($n + 1) . '" width="6.3" customWidth="1"/><col min="' . $cTotal . '" max="' . $cTotal . '" width="9" customWidth="1"/></cols>'
        . '<sheetData>' . implode('', $filas) . '</sheetData>'
        . '<mergeCells count="2"><mergeCell ref="A' . $F1 . ':A' . $F2 . '"/><mergeCell ref="' . $LT . $F1 . ':' . $LT . $F2 . '"/></mergeCells>'
        . ($zonas ? '<conditionalFormatting sqref="B' . $F0 . ':' . $LD . $ultima . '">' . $reglas . '</conditionalFormatting>' : '')
        . $margenes . '</worksheet>';

    // Hoja 2: detalle, con las mismas columnas y textos del Excel de siempre
    $duracion = static fn(int $s): string => sprintf('%02dh %02dm %02ds', intdiv($s, 3600), intdiv($s % 3600, 60), $s % 60);
    $columnas = [['FECHA', 12], ['CIUDAD', 14], ['SUPERVISOR', 34], ['INICIO', 10], ['FINAL', 16], ['OBSERVACIONES', 60], ['MINUTOS', 13], ['TRAMO HORARIO', 15], ['MES', 12]];
    $celdas = '';
    foreach ($columnas as $i => [$titulo]) $celdas .= $txt($col($i + 1) . '1', $DET_ENC, $titulo);
    $filas2 = [$fila(1, $celdas, 20)];
    foreach ($lluvias as $j => $l) {
        $r2 = $j + 2;
        $t0 = strtotime((string)$l['inicio']);
        $t1 = !empty($l['sigue']) ? time() : strtotime((string)$l['fin']);
        $valores = [date('d/m/Y', $t0), (string)$l['zona'], (string)$l['aviso'], date('H:i:s', $t0), !empty($l['sigue']) ? 'Sigue lloviendo' : date('H:i:s', $t1),
            trim((string)($l['observacion'] ?? '')) !== '' ? (string)$l['observacion'] : 'Sin observaciones', $duracion(max(0, $t1 - $t0)), date('G', $t0), mb_strtoupper($MESES[(int)date('n', $t0) - 1], 'UTF-8')];
        $celdas = '';
        foreach ($valores as $i => $v) $celdas .= $txt($col($i + 1) . $r2, $i === 5 ? $DET_LARGO : $DET, $v); // tramo (hora de inicio) como texto, igual que siempre
        $filas2[] = $fila($r2, $celdas);
    }
    $ultDet = count($lluvias) + 1;
    $anchos = '';
    foreach ($columnas as $i => [, $ancho]) $anchos .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $ancho . '" customWidth="1"/>';
    $hoja2 = $cab . '<worksheet ' . $xmlns . '><sheetPr><pageSetUpPr fitToPage="1"/></sheetPr><dimension ref="A1:I' . $ultDet . '"/>'
        . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft" activeCell="A2" sqref="A2"/></sheetView></sheetViews>'
        . '<sheetFormatPr defaultRowHeight="15"/><cols>' . $anchos . '</cols><sheetData>' . implode('', $filas2) . '</sheetData>'
        . '<autoFilter ref="A1:I' . $ultDet . '"/>' . $margenes . '</worksheet>';

    // Estilos
    $fuente = static fn(float $tam, string $color, string $extra = ''): string => '<font>' . $extra . '<sz val="' . $tam . '"/><color rgb="' . $color . '"/><name val="Calibri"/><family val="2"/></font>';
    $fuentes = [$fuente(11, 'FF000000'), $fuente(14, $TINTA, '<b/>'), $fuente(10, $GRIS), $fuente(10, $LLUVIA_OSCURO, '<i/>'), $fuente(10, $BLANCO, '<b/>'),
        $fuente(10, $TINTA, '<b/>'), $fuente(9, $GRIS, '<b/>'), $fuente(9, $LLUVIA_OSCURO, '<b/>'), $fuente(9, $BLANCO, '<b/>'), $fuente(9, $GRIS), $fuente(11, $BLANCO, '<b/>')];
    $relleno = static fn(string $c): string => '<fill><patternFill patternType="solid"><fgColor rgb="' . $c . '"/><bgColor indexed="64"/></patternFill></fill>';
    $rellenos = ['<fill><patternFill patternType="none"/></fill>', '<fill><patternFill patternType="gray125"/></fill>', $relleno($NARANJA), $relleno($FONDO_TOTAL),
        $relleno($LLUVIA_SUAVE), $relleno($LLUVIA_MEDIA), $relleno($LLUVIA)];
    $lado = static fn(string $l, string $estilo, string $c): string => '<' . $l . ' style="' . $estilo . '"><color rgb="' . $c . '"/></' . $l . '>';
    $caja = static fn(string $c, string $izq = 'thin', string $cIzq = ''): string => '<border>' . $lado('left', $izq, $cIzq ?: $c) . $lado('right', 'thin', $c) . $lado('top', 'thin', $c) . $lado('bottom', 'thin', $c) . '<diagonal/></border>';
    $bordes = ['<border><left/><right/><top/><bottom/><diagonal/></border>', $caja($BLANCO), $caja($BORDE), $caja($BORDE, 'medium', $NARANJA), $caja($BORDE_DET)];
    // [fuente, relleno, borde, formato, alineación]
    $centro = '<alignment horizontal="center" vertical="center"/>';
    $xfs = [[0, 0, 0, 0, ''], [1, 0, 0, 0, ''], [2, 0, 0, 0, ''], [3, 0, 0, 0, ''], [4, 2, 1, 0, $centro], [4, 2, 1, 0, '<alignment horizontal="left" vertical="center" indent="1"/>'],
        [5, 0, 2, 0, '<alignment horizontal="left" vertical="center" indent="1"/>'], [2, 0, 2, 164, $centro], [5, 3, 3, 164, $centro], [6, 0, 0, 0, ''],
        [7, 4, 2, 0, $centro], [7, 5, 2, 0, $centro], [8, 6, 2, 0, $centro], [6, 0, 2, 0, $centro], [9, 0, 0, 0, ''],
        [10, 2, 4, 0, $centro], [0, 0, 4, 0, '<alignment vertical="top"/>'], [0, 0, 4, 0, '<alignment vertical="top" wrapText="1"/>']];
    $xfsXml = '';
    foreach ($xfs as [$f, $fi, $b, $fmt, $al]) {
        $xfsXml .= '<xf numFmtId="' . $fmt . '" fontId="' . $f . '" fillId="' . $fi . '" borderId="' . $b . '" xfId="0"' . ($fmt ? ' applyNumberFormat="1"' : '')
            . ' applyFont="1"' . ($fi ? ' applyFill="1"' : '') . ($b ? ' applyBorder="1"' : '') . ($al ? ' applyAlignment="1">' . $al . '</xf>' : '/>');
    }
    $dxf = static fn(string $letra, string $fondo): string => '<dxf><font><b/><color rgb="' . $letra . '"/></font><fill><patternFill><bgColor rgb="' . $fondo . '"/></patternFill></fill></dxf>';
    $estilos = $cab . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<numFmts count="1"><numFmt numFmtId="164" formatCode="[h]:mm;;&quot;-&quot;"/></numFmts>' // horas:minutos; sin lluvia = «-»
        . '<fonts count="' . count($fuentes) . '">' . implode('', $fuentes) . '</fonts>'
        . '<fills count="' . count($rellenos) . '">' . implode('', $rellenos) . '</fills>'
        . '<borders count="' . count($bordes) . '">' . implode('', $bordes) . '</borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="' . count($xfs) . '">' . $xfsXml . '</cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        . '<dxfs count="3">' . $dxf($BLANCO, $LLUVIA) . $dxf($LLUVIA_OSCURO, $LLUVIA_MEDIA) . $dxf($LLUVIA_OSCURO, $LLUVIA_SUAVE) . '</dxfs>'
        . '</styleSheet>';

    $tipo = 'application/vnd.openxmlformats-officedocument.spreadsheetml';
    $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    return sgsEmpaquetarZip([
        '[Content_Types].xml' => $cab . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="' . $tipo . '.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="' . $tipo . '.worksheet+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet2.xml" ContentType="' . $tipo . '.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="' . $tipo . '.styles+xml"/></Types>',
        '_rels/.rels' => $cab . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="' . $rel . '/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml' => $cab . '<workbook ' . $xmlns . '><bookViews><workbookView activeTab="0"/></bookViews>'
            . '<sheets><sheet name="Matriz" sheetId="1" r:id="rId1"/><sheet name="Detalle" sheetId="2" r:id="rId2"/></sheets>'
            . '<definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="1" hidden="1">Detalle!$A$1:$I$' . $ultDet . '</definedName>'
            . '<definedName name="_xlnm.Print_Titles" localSheetId="0">Matriz!$A:$A,Matriz!$' . $F1 . ':$' . $F2 . '</definedName></definedNames>'
            . '<calcPr calcId="191029" fullCalcOnLoad="1"/></workbook>',
        'xl/_rels/workbook.xml.rels' => $cab . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="' . $rel . '/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="' . $rel . '/worksheet" Target="worksheets/sheet2.xml"/>'
            . '<Relationship Id="rId3" Type="' . $rel . '/styles" Target="styles.xml"/></Relationships>',
        'xl/styles.xml' => $estilos,
        'xl/worksheets/sheet1.xml' => $hoja1,
        'xl/worksheets/sheet2.xml' => $hoja2,
    ]);
}
