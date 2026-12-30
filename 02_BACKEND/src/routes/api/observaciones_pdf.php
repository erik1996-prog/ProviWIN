<?php
// 02_BACKEND/src/routes/api/observaciones_pdf.php - Reporte de observaciones con sus fotos, para imprimir o «Guardar como PDF».
// 2026-11-25: antes lo armaba un script de Python con exec(), que el hosting compartido no permite (nunca funcionaba allí). Ahora el
// servidor arma una página de impresión (config/imprimir.php) y el navegador hace el PDF. Cada foto lleva su hora de carga.
// Mismos filtros y alcance que Registro de observaciones (fetchObservationRecords). El partner no lo descarga (regla anterior).
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/observation_records.php';
require_once __DIR__ . '/../../config/imprimir.php';
Auth::requireLogin();
$user = Auth::getLoggedInUser();
if (empty($user['is_win_directo']) && !empty($user['partner_id'])) { http_response_code(403); exit('La descarga PDF no está habilitada para supervisores del partner.'); }
// Mismo permiso que la pantalla Registro de observaciones (2026-12-30, auditoría: antes bastaba ser personal WIN).
if (!Auth::can(Auth::PERM_OBSERVATION_VIEW, $user)) { http_response_code(403); exit('No tiene permiso para ver observaciones.'); }
session_write_close();

const SGS_IMP_MAX_REGISTROS = 300;          // con fotos: más que esto se vuelve pesado para imprimir
$filters = observationRegisterFilters($_GET);
$filas = fetchObservationRecords(Database::getConnection(), $user, $filters);
if (count($filas) > SGS_IMP_MAX_REGISTROS) {
    http_response_code(422); header('Content-Type: text/plain; charset=utf-8');
    exit('Hay ' . count($filas) . ' observaciones con estos filtros. Acota el rango (máximo ' . SGS_IMP_MAX_REGISTROS . ' para el reporte con fotos).');
}

// Foto con su hora de carga (las rutas son relativas a la raíz del sistema; esta página vive en /api).
$foto = static function (?string $ruta, string $cargada, string $comentario = ''): string {
    $ruta = trim((string)$ruta);
    if ($ruta === '') return '';
    $src = preg_match('#^https?://#i', $ruta) ? $ruta : '../' . ltrim(str_replace('\\', '/', $ruta), '/');
    return '<div class="imp-foto">' . ($cargada !== '' ? '<small>' . sgsImpE($cargada) . '</small>' : '')
        . '<img src="' . sgsImpE($src) . '" alt="Evidencia" loading="eager">' . ($comentario !== '' ? '<span>' . sgsImpE($comentario) . '</span>' : '') . '</div>';
};
$claseEstado = static fn(string $e) => preg_match('/Validad|Aprobad|Aceptad|Levantamiento validado/u', $e) ? 'ok'
    : (preg_match('/Penali|Rechaz|Directa/u', $e) ? 'error' : 'alerta');

$cuerpo = '';
foreach ($filas as $r) {
    $evidencias = '';
    for ($i = 1; $i <= 3; $i++) $evidencias .= $foto($r['foto_' . $i] ?? null, sgsFotoCargada($r['fecha_registro'] ?? null), (string)($r['foto_comentario_' . $i] ?? ''));
    $descargos = '';
    for ($i = 1; $i <= 3; $i++) $descargos .= $foto($r['descargo_foto_' . $i] ?? null, sgsFotoCargada($r['fecha_respuesta_partner'] ?? null), (string)($r['descargo_comentario_' . $i] ?? ''));
    $estado = (string)($r['estado_respuesta'] ?? '');
    $dato = static fn(string $e, $v) => trim((string)$v) !== '' ? '<span>' . sgsImpE($e) . ': <b>' . sgsImpE($v) . '</b></span>' : '';
    $cuerpo .= '<section class="imp-ficha"><h2>' . sgsImpE(($r['tipo_registro'] === 'Checklist' ? 'Checklist · ' : '') . ($r['titulo'] ?? ''))
        . ' <span class="imp-estado imp-estado--' . $claseEstado($estado) . '">' . sgsImpE($estado ?: 'Pendiente') . '</span></h2>'
        . '<div class="imp-datos">'
        . $dato('Pedido / ticket', $r['ticket_codigo'] ?: $r['codigo_supervision']) . $dato('Fecha', $r['fecha_registro'] ? date('d/m/Y H:i', strtotime($r['fecha_registro'])) : '')
        . $dato('Partner', $r['nombre_partner'] ?? '') . $dato('Cuadrilla', $r['cuadrilla'] ?? '') . $dato('Supervisor', $r['supervisor_nombre'] ?? '')
        . $dato('Zona', implode(' / ', array_filter([$r['departamento'] ?? '', $r['provincia'] ?? '', $r['distrito'] ?? ''])))
        . $dato('Gravedad', $r['estado_item'] ?? '') . '</div>'
        . (trim((string)($r['comentario'] ?? '')) !== '' ? '<p>' . sgsImpE($r['comentario']) . '</p>' : '')
        . ($evidencias !== '' ? '<div class="imp-fotos">' . $evidencias . '</div>' : '')
        . (trim((string)($r['respuesta_partner'] ?? '')) !== '' || $descargos !== ''
            ? '<p><b>Levantamiento del partner:</b> ' . sgsImpE($r['respuesta_partner'] ?? '') . '</p>' . ($descargos !== '' ? '<div class="imp-fotos">' . $descargos . '</div>' : '') : '')
        . '</section>';
}
if ($cuerpo === '') $cuerpo = '<p class="imp-vacio">No hay observaciones con estos filtros.</p>';

win_log_error('audit_observations_export', 'Imprimió el reporte de observaciones con fotos', ['filas' => count($filas), 'filtros' => array_filter($filters)]);
sgsImprimirDocumento('Reporte de observaciones', ['Generado el ' . date('d/m/Y H:i') . ' por ' . (string)($user['nombre'] ?: $user['usuario']) . ' · ' . count($filas) . ' registros'], $cuerpo);
