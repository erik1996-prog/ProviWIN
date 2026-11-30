<?php
// 02_BACKEND/src/config/imprimir.php - Documentos para imprimir o «Guardar como PDF» desde el navegador (2026-11-25).
// Reemplaza a los PDF hechos con Python: el hosting compartido no permite exec() ni tiene Python, así que nunca funcionaban allí.
// Liviano: sin librerías; el servidor solo arma HTML y el navegador hace el PDF. Estilos en assets/css/sgs-imprimir.css y el
// botón de imprimir en assets/js/sgs-imprimir.js (abre la ventana de impresión al cargar).

/** Escapa un texto para HTML. */
function sgsImpE($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

/**
 * Envía la página de impresión completa. $titulo: nombre del documento. $datos: líneas bajo el título (filtros, quién lo
 * generó…). $cuerpo: HTML ya escapado. $horizontal: A4 apaisado (tablas anchas).
 */
function sgsImprimirDocumento(string $titulo, array $datos, string $cuerpo, bool $horizontal = false): void {
    $assets = '../03_FRONTEND/src/assets';       // las rutas de impresión viven en /api
    $v = rawurlencode(ASSET_VERSION);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . sgsImpE($titulo) . '</title>'
        . '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Nunito:wght@500;600;700&display=swap">'
        . '<link rel="stylesheet" href="' . $assets . '/css/sgs-imprimir.css?v=' . $v . '"></head>'
        . '<body class="imp' . ($horizontal ? ' imp--horizontal' : '') . '">'
        . '<div class="imp-barra"><button type="button" id="impImprimir">Imprimir o guardar como PDF</button>'
        . '<span>En la ventana de impresión, elige «Guardar como PDF».</span></div>'
        . '<header class="imp-cabecera"><div><h1>' . sgsImpE($titulo) . '</h1>'
        . implode('', array_map(static fn($d) => '<p>' . sgsImpE($d) . '</p>', array_filter($datos))) . '</div>'
        . '<strong class="imp-marca">WIN · ' . sgsImpE(SYSTEM_CODE) . '</strong></header>'
        . $cuerpo
        . '<script src="' . $assets . '/js/sgs-imprimir.js?v=' . $v . '"></script></body></html>';
}
