<?php
// 02_BACKEND/src/routes/api/observaciones_export.php - Relación de observaciones filtrada, en Excel (.xlsx) o PDF.
// GET ?formato=xlsx|pdf + los mismos filtros de Registro de observaciones (fechas, partner, cuadrilla, departamento, estado, tipo).
// Cada ítem observado es una fila (un checklist con 3 criterios observados = 3 filas). Mismo alcance que el listado.
// 2026-12-08 (pedido del usuario): ?formato=penalidades = Excel de penalidades (lo que se ve en el cuadro, con DNI y cliente de
// Phoenix). Antes de bajarlo, la pantalla pide ?formato=penalidades&faltan=1 (órdenes sin DNI/cliente guardados) y las busca de a
// 20 con POST ?accion=clientes (Phoenix por n8n); lo hallado se guarda 60 días, así la siguiente descarga es inmediata.
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/observation_records.php';
require_once __DIR__ . '/../../utils/XlsxWriter.php';
Auth::requireLogin();
$user = Auth::getLoggedInUser();
if (empty($user['is_win_directo'])) { http_response_code(403); exit('La descarga de observaciones está disponible solo para el personal WIN.'); }
// Mismo permiso que la pantalla Registro de observaciones (2026-12-30, auditoría: antes bastaba ser personal WIN).
if (!Auth::can(Auth::PERM_OBSERVATION_VIEW, $user)) { http_response_code(403); exit('No tiene permiso para ver observaciones.'); }
$formato = in_array($_GET['formato'] ?? '', ['pdf', 'penalidades'], true) ? $_GET['formato'] : 'xlsx';
$pdo = Database::getConnection();

if (($_GET['accion'] ?? '') === 'clientes') {
    header('Content-Type: application/json; charset=utf-8');
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); exit('{"status":"error","message":"Solo POST."}'); }
    Auth::requireCsrf();
    session_write_close();   // Phoenix tarda: no retener la sesión del usuario
    require_once __DIR__ . '/../../services/WinboService.php';
    try {
        $n = (new WinboService())->buscarClientes((array)($_POST['numeros'] ?? []));
        echo json_encode(['status' => 'success', 'hallados' => $n], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        win_log_error('observaciones_clientes', $e->getMessage());
        http_response_code(424);
        echo json_encode(['status' => 'error', 'message' => 'No se pudo consultar Phoenix: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// Mismas restricciones de filtros que la pantalla
$filters = observationRegisterFilters($_GET);
if (!Auth::can(Auth::PERM_OBSERVATION_FILTER_DATE, $user)) { $filters['fecha_desde'] = ''; $filters['fecha_hasta'] = ''; }
if (!Auth::can(Auth::PERM_OBSERVATION_FILTER_ADVANCED, $user)) { $filters['partner_id'] = 0; $filters['cuadrilla'] = ''; $filters['departamento'] = ''; $filters['estado'] = ''; }

$registros = fetchObservationRecords($pdo, $user, $filters);
$limite = $formato === 'pdf' ? 3000 : 50000;
if ($formato === 'penalidades') {
    require_once __DIR__ . '/../../services/WinboService.php';
    $winbo = new WinboService();
    $guardados = $winbo->clientesGuardados();
    $numeroDe = static fn(array $r): string => ltrim((string)preg_replace('/\D/', '', (string)($r['numero_orden'] ?? '')), '0');
    if (!empty($_GET['faltan'])) {
        header('Content-Type: application/json; charset=utf-8');
        $faltan = [];
        foreach ($registros as $r) { $n = $numeroDe($r); if ($n !== '' && !isset($guardados[$n])) $faltan[$n] = true; }
        echo json_encode(['status' => 'success', 'total' => count($registros), 'faltan' => array_keys($faltan), 'phoenix' => WinboService::conectado()]);
        exit;
    }
    if (count($registros) > $limite) { http_response_code(422); header('Content-Type: text/plain; charset=utf-8'); exit('Hay demasiadas observaciones con estos filtros: acota las fechas.'); }
    $cols = ['Fecha de ingreso de penalidad' => 18, 'Área' => 14, 'Provincia' => 16, 'Distrito' => 18, 'Partner' => 22, 'Código de seguimiento' => 18,
        'Código de seguimiento cliente' => 20, 'DNI' => 13, 'Cliente' => 34, 'Motivo' => 26, 'Submotivo' => 42, 'Monto' => 10, 'Cuadrilla' => 30];
    $filas = [];
    foreach ($registros as $r) {
        $c = $guardados[$numeroDe($r)] ?? [];
        $filas[] = [$r['fecha_registro'] ? date('d/m/Y H:i', strtotime((string)$r['fecha_registro'])) : '', 'Instalaciones', (string)($r['provincia'] ?? ''),
            (string)($r['distrito'] ?? ''), (string)($r['nombre_partner'] ?? ''), (string)($r['ticket_codigo'] ?? ''), (string)($r['pedido_codigo'] ?? ''),
            (string)($c['dni'] ?? ''), (string)($c['cliente'] ?? ''), (string)($r['motivo'] ?? ''), (string)($r['submotivo'] ?? $r['titulo'] ?? ''), '',
            (string)($r['cuadrilla'] ?? '')];
    }
    win_log_error('audit_observations_export', 'Exportó el Excel de penalidades', ['filas' => count($filas), 'filtros' => array_filter($filters)]);
    $rango = ($filters['fecha_desde'] || $filters['fecha_hasta'])
        ? 'Del ' . ($filters['fecha_desde'] ? date('d/m/Y', strtotime($filters['fecha_desde'])) : 'inicio') . ' al ' . ($filters['fecha_hasta'] ? date('d/m/Y', strtotime($filters['fecha_hasta'])) : 'hoy') . ' · '
        : '';
    $xlsx = XlsxWriter::build('Penalidades', array_keys($cols), $filas, array_values($cols), 'WIN · Penalidades de observaciones',
        $rango . count($filas) . ' registros · Generado el ' . date('d/m/Y H:i') . ' por ' . (string)($user['nombre'] ?: $user['usuario']));
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="penalidades_' . date('Ymd_His') . '.xlsx"');
    header('Content-Length: ' . strlen($xlsx));
    echo $xlsx;
    exit;
}
if (count($registros) > $limite) {
    http_response_code(422); header('Content-Type: text/plain; charset=utf-8');
    exit('Hay ' . count($registros) . ' observaciones con estos filtros. Acota el rango de fechas (máximo ' . number_format($limite, 0, ',', '.') . ' para ' . strtoupper($formato) . ').');
}

function sgsObsResultado(string $estado): string
{
    return match ($estado) {
        'Validado', 'Levantamiento validado', 'Apelación Aprobada' => 'Aceptado',
        'Penalizado', 'Levantamiento rechazado', 'Penalidad Directa', 'Apelación Rechazada' => 'Penalizado',
        'En revisión' => 'En revisión',
        'Reabierto' => 'Reabierto',
        default => 'Pendiente',
    };
}
$fecha = static fn($v, string $fmt = 'd/m/Y H:i') => $v ? date($fmt, strtotime((string)$v)) : '';

$filas = []; $resumen = [];
foreach ($registros as $r) {
    $estado = (string)($r['estado_respuesta'] ?: 'Pendiente');
    $resultado = sgsObsResultado($estado);
    $resumen[$resultado] = ($resumen[$resultado] ?? 0) + 1;
    $filas[] = [
        'fecha' => $fecha($r['fecha_registro']),
        'tipo' => $r['tipo_registro'] === 'Checklist' ? 'Checklist' : 'Campo',
        'pedido' => trim((string)$r['ticket_codigo']) !== '' ? $r['ticket_codigo'] : '',
        'codigo' => (string)$r['codigo_supervision'],
        'partner' => (string)($r['nombre_partner'] ?? ''),
        'cuadrilla' => (string)($r['cuadrilla'] ?? ''),
        'departamento' => (string)($r['departamento'] ?? ''),
        'provincia' => (string)($r['provincia'] ?? ''),
        'distrito' => (string)($r['distrito'] ?? ''),
        'supervisor' => (string)($r['supervisor_nombre'] ?? ''),
        'observacion' => (string)($r['titulo'] ?? ''),
        'detalle' => trim((string)($r['comentario'] ?? '')),
        'gravedad' => (string)($r['estado_item'] ?? ''),
        'plazo' => $fecha($r['fecha_limite_respuesta']),
        'estado' => $estado,
        'resultado' => $resultado,
        'f_respuesta' => $fecha($r['fecha_respuesta_partner']),
        'respuesta' => trim((string)($r['respuesta_partner'] ?? '')),
        'evaluacion' => trim((string)($r['sustentacion_evaluacion'] ?? '')),
    ];
}
$orden = ['Penalizado', 'Pendiente', 'En revisión', 'Reabierto', 'Aceptado'];
uksort($resumen, static fn($a, $b) => array_search($a, $orden, true) <=> array_search($b, $orden, true));

// Texto de filtros para el encabezado del PDF
$estadoTexto = ['Pendiente' => 'Pendientes', 'En revisión' => 'En revisión', 'Validado' => 'Aceptados', 'Penalizado' => 'Penalizados', 'Reabierto' => 'Reabiertos'];
$textoFiltros = [];
if ($filters['fecha_desde'] || $filters['fecha_hasta']) {
    $textoFiltros[] = 'Fechas: ' . ($filters['fecha_desde'] ? $fecha($filters['fecha_desde'], 'd/m/Y') : 'inicio') . ' al ' . ($filters['fecha_hasta'] ? $fecha($filters['fecha_hasta'], 'd/m/Y') : 'hoy');
}
if ($filters['tipo_registro']) $textoFiltros[] = 'Tipo: ' . ($filters['tipo_registro'] === 'Checklist' ? 'Checklist' : 'Observaciones en campo');
if ($filters['estado']) $textoFiltros[] = 'Estado: ' . $estadoTexto[$filters['estado']];
if ($filters['partner_id']) {
    $st = $pdo->prepare('SELECT nombre_partner FROM partners WHERE id = :id'); $st->execute([':id' => $filters['partner_id']]);
    $textoFiltros[] = 'Partner: ' . ($st->fetchColumn() ?: '#' . $filters['partner_id']);
}
if ($filters['departamento']) $textoFiltros[] = 'Departamento: ' . $filters['departamento'];
if ($filters['cuadrilla']) $textoFiltros[] = 'Cuadrilla: ' . $filters['cuadrilla'];
if ($filters['codigo']) $textoFiltros[] = 'Código: ' . $filters['codigo'];

$nombreBase = 'observaciones_' . ($filters['estado'] ? strtolower(str_replace(' ', '_', $estadoTexto[$filters['estado']])) . '_' : '') . date('Ymd_His');
win_log_error('audit_observations_export', 'Exportó la relación de observaciones', ['formato' => $formato, 'filas' => count($filas), 'filtros' => array_filter($filters)]);

if ($formato === 'xlsx') {
    $cols = ['Fecha de ingreso' => 16, 'Tipo' => 10, 'Pedido / ticket' => 16, 'Código de supervisión' => 18, 'Partner' => 24, 'Cuadrilla (T1)' => 28,
        'Departamento' => 15, 'Provincia' => 15, 'Distrito' => 18, 'Supervisor' => 26, 'Observación' => 36, 'Detalle' => 50, 'Gravedad / criterio' => 16,
        'Plazo para regularizar' => 18, 'Estado' => 20, 'Resultado' => 13, 'Fecha de respuesta' => 16, 'Respuesta del partner' => 45, 'Sustentación de la evaluación' => 45];
    $xlsx = XlsxWriter::build('Observaciones', array_keys($cols), array_map('array_values', $filas), array_values($cols), 'WIN · Relación de observaciones',
        ($textoFiltros ? implode(' · ', $textoFiltros) . ' · ' : '') . count($filas) . ' registros · Generado el ' . date('d/m/Y H:i') . ' por ' . (string)($user['nombre'] ?: $user['usuario']));
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $nombreBase . '.xlsx"');
    header('Content-Length: ' . strlen($xlsx));
    echo $xlsx;
    exit;
}

// PDF (2026-11-25): página para imprimir o «Guardar como PDF» desde el navegador (antes Python + reportlab, que el hosting no permite).
require_once __DIR__ . '/../../config/imprimir.php';
$cols = ['Fecha', 'Tipo', 'Pedido / ticket', 'Partner', 'Cuadrilla', 'Zona', 'Supervisor', 'Observación', 'Plazo', 'Estado'];
$cuerpo = '<div class="imp-resumen">' . implode('', array_map(static fn($k, $n) => '<span>' . sgsImpE($k) . ': <b>' . (int)$n . '</b></span>', array_keys($resumen), $resumen)) . '</div>';
$cuerpo .= '<table class="imp-tabla"><thead><tr>' . implode('', array_map(static fn($c) => '<th>' . sgsImpE($c) . '</th>', $cols)) . '</tr></thead><tbody>';
foreach ($filas as $f) {
    $celdas = [$f['fecha'], $f['tipo'], $f['pedido'] ?: $f['codigo'], $f['partner'], $f['cuadrilla'],
        implode(' / ', array_filter([$f['departamento'], $f['provincia']])), $f['supervisor'],
        $f['observacion'] . ($f['detalle'] !== '' ? "
" . mb_strimwidth($f['detalle'], 0, 220, '…') : ''),
        $f['plazo'], $f['estado'] === $f['resultado'] ? $f['estado'] : $f['estado'] . "
(" . $f['resultado'] . ')'];
    $cuerpo .= '<tr>' . implode('', array_map(static fn($c) => '<td>' . sgsImpE($c) . '</td>', $celdas)) . '</tr>';
}
$cuerpo .= $filas ? '</tbody></table>' : '</tbody></table><p class="imp-vacio">No hay observaciones con estos filtros.</p>';
sgsImprimirDocumento('Relación de observaciones' . ($filters['estado'] ? ' · ' . $estadoTexto[$filters['estado']] : ''),
    [implode(' · ', $textoFiltros), 'Generado el ' . date('d/m/Y H:i') . ' por ' . (string)($user['nombre'] ?: $user['usuario']) . ' · ' . count($filas) . ' registros'], $cuerpo, true);
