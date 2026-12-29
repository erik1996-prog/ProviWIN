<?php
// 02_BACKEND/src/routes/api/asistencia.php - Turnos del supervisor directo WIN (inicio, pausas, fin, historial)
// y lectura para administración (monitor, Línea de tiempo, Dashboard). Permisos, calendario y vacaciones siguen en el sistema de origen.
ob_start();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/database.php';

Auth::requireLogin();
$user = Auth::getLoggedInUser();
$pdo = Database::getConnection();
require_once __DIR__ . '/../../config/turnos.php';
require_once __DIR__ . '/../../config/lluvias.php';
require_once __DIR__ . '/../../config/ausencias.php';
require_once __DIR__ . '/../../config/casos_vt.php'; // 2026-12-29: casos VT iniciados (cierre de turno y Línea de tiempo)
win_run_periodic_task('cierre-turnos', 300, static fn() => sgsCerrarTurnosVencidos($pdo)); // turnos olvidados: se cierran a las 23:59
$action = $_GET['action'] ?? $_POST['action'] ?? '';
Auth::requireCsrf();

if (!in_array($action, ['status', 'start', 'end', 'reabrir', 'start_event', 'end_event', 'my_history', 'admin_summary', 'timeline_diaria', 'list_filters', 'ubicacion'], true)) {
    ob_clean();
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'Acción no disponible en ' . SYSTEM_CODE . '.']);
    exit;
}

// Restricción: El registro de turno es exclusivo para personal directo de WIN
// Lecturas de seguimiento (línea de tiempo y filtros): solo administración. Antes cualquier usuario
// con sesión, incluido un supervisor de partner, podía ver la jornada de todo el personal directo.
if (in_array($action, ['timeline_diaria', 'list_filters'], true)
    && !Auth::can(Auth::PERM_TIMELINE_VIEW, $user) && !Auth::can(Auth::PERM_DASHBOARD_VIEW, $user)) {
    ob_clean();
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Acceso no autorizado.']);
    exit;
}

if (in_array($action, ['start', 'end', 'start_event', 'end_event'], true) && empty($user['is_win_directo'])) {
    ob_clean();
    echo json_encode([
        'status' => 'error',
        'message' => 'El registro de asistencia e inicio de turno es exclusivo para los supervisores directos de WIN.'
    ]);
    exit;
}

// Control del turno: lo registra SOLO el propio supervisor directo con "Registrar turno" (Permisos), con su sesión.
if (in_array($action, ['start', 'end', 'start_event', 'end_event'], true)) {
    if (!Auth::registraTurno($user)) {
        ob_clean(); http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Su perfil no registra turno (permiso "Registrar turno").']);
        exit;
    }
}
// Reabrir un turno: el propio supervisor directo o el administrador (reglas en la acción 'reabrir').
if ($action === 'reabrir' && !Auth::puede(Auth::PERM_TURNOS_REOPEN, $user)
    && (($user['rol'] ?? '') !== Auth::ROLE_SUPERVISOR || empty($user['is_win_directo']))) {
    ob_clean(); http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Solo el supervisor o el administrador pueden reabrir un turno.']);
    exit;
}
$sgsShiftUserId = (int)$user['id'];

// Helper para obtener datos JSON o POST
/** El propio supervisor puede reabrir su turno de hoy hasta 15 minutos después de finalizarlo (no si lo cerró el sistema). */
function sgsPuedeReabrirTurnoPropio(?array $turno): bool {
    if (!$turno || empty($turno['fin_turno']) || ($turno['fecha'] ?? '') !== date('Y-m-d')) return false;
    if (str_contains((string)($turno['observaciones'] ?? ''), 'Cierre automático')) return false;
    return time() - strtotime((string)$turno['fin_turno']) <= 15 * 60;
}

function getRequestData() {
    $raw = file_get_contents('php://input');
    $json = json_decode($raw, true);
    return is_array($json) ? array_merge($_POST, $json) : $_POST;
}

if ($action === 'my_history') {
    if (empty($user['is_win_directo']) || ($user['rol'] ?? '') !== Auth::ROLE_SUPERVISOR) {
        http_response_code(403); ob_clean(); echo json_encode(['status'=>'error','message'=>'Acceso restringido al historial personal.']); exit;
    }
    $stmt=$pdo->prepare("SELECT fecha,TIME_FORMAT(inicio_turno,'%H:%i') inicio,TIME_FORMAT(fin_turno,'%H:%i') fin,COALESCE(horas_trabajadas,0) horas,estado_turno estado,DATE_FORMAT(fecha,'%d/%m/%Y') fecha_formateada FROM asistencia_supervisores WHERE supervisor_id=:uid ORDER BY fecha DESC,id DESC LIMIT 60");
    $historyUserId = (int)$user['id'];
    $stmt->execute([':uid'=>$historyUserId]); ob_clean(); echo json_encode(['status'=>'success','data'=>$stmt->fetchAll()],JSON_UNESCAPED_UNICODE); exit;
}

// -------------------------------------------------------------
// 1. ESTADO ACTUAL DEL TURNO (Para el Supervisor en Sesión)
// -------------------------------------------------------------
if ($action === 'status') {
    $stmt = $pdo->prepare("
        SELECT * FROM asistencia_supervisores 
        WHERE supervisor_id = :sup_id AND fecha = CURRENT_DATE()
        ORDER BY id DESC LIMIT 1
    ");
    $stmt->execute([':sup_id' => $sgsShiftUserId]);
    $asistencia = $stmt->fetch();

    if (!$asistencia) {
        ob_clean();
        echo json_encode([
            'status' => 'success',
            'estado_turno' => 'Fuera de turno',
            'asistencia' => null,
            'evento_activo' => null,
            'eventos' => [],
            'tipos_registrados' => [],
            'minutos_almuerzo' => 0,
            'minutos_reunion' => 0,
            'horas_ordinarias' => 0,
            'horas_extras' => 0,
            'total_horas' => 0
        ]);
        exit;
    }

    // Obtener eventos del turno
    $stmtEventos = $pdo->prepare("
        SELECT * FROM asistencia_eventos 
        WHERE asistencia_id = :asist_id 
        ORDER BY id ASC
    ");
    $stmtEventos->execute([':asist_id' => $asistencia['id']]);
    $eventos = $stmtEventos->fetchAll();

    // Evento activo si existe
    $eventoActivo = null;
    $minutosAlmuerzo = 0;
    $minutosReunion = 0;
    $minutosRemoto = 0;

    foreach ($eventos as $e) {
        $inicioE = new DateTime($e['inicio_evento']);
        $finE = $e['fin_evento'] ? new DateTime($e['fin_evento']) : new DateTime();
        $duracion = max(0, round(($finE->getTimestamp() - $inicioE->getTimestamp()) / 60));

        if ($e['tipo_evento'] === 'almuerzo') {
            $minutosAlmuerzo += $duracion;
        } elseif ($e['tipo_evento'] === 'reunion') {
            $minutosReunion += $duracion;
        } elseif ($e['tipo_evento'] === 'remoto') {
            $minutosRemoto += $duracion;
        }

        if ($e['fin_evento'] === null) {
            $eventoActivo = $e;
            $eventoActivo['duracion_actual_min'] = $duracion;
        }
    }

    // Tiempos globales
    $inicio = new DateTime($asistencia['inicio_turno']);
    $fin = $asistencia['fin_turno'] ? new DateTime($asistencia['fin_turno']) : new DateTime();
    $diffSegundos = max(0, $fin->getTimestamp() - $inicio->getTimestamp());
    $totalHorasShift = round($diffSegundos / 3600, 2);

    $horasDescuentoAlmuerzo = round($minutosAlmuerzo / 60, 2);
    $jornadaNeta = max(0, $totalHorasShift - $horasDescuentoAlmuerzo);

    $horasOrdinarias = min(8.0, $jornadaNeta);
    $horasExtras = max(0.0, $jornadaNeta - 8.0);

    // Tipos de eventos ya registrados hoy en este turno
    $tiposRegistrados = [];
    if ($asistencia) {
        $stmtTipos = $pdo->prepare("SELECT DISTINCT tipo_evento FROM asistencia_eventos WHERE asistencia_id = :aid");
        $stmtTipos->execute([':aid' => $asistencia['id']]);
        $tiposRegistrados = $stmtTipos->fetchAll(PDO::FETCH_COLUMN);
    }

    ob_clean();
    echo json_encode([
        'status' => 'success',
        'estado_turno' => $asistencia['estado_turno'],
        'asistencia' => $asistencia,
        'evento_activo' => $eventoActivo,
        'eventos' => $eventos,
        'tipos_registrados' => $tiposRegistrados,
        'minutos_almuerzo' => $minutosAlmuerzo,
        'minutos_reunion' => $minutosReunion,
        'minutos_remoto' => $minutosRemoto,
        'horas_ordinarias' => round($horasOrdinarias, 2),
        'horas_extras' => round($horasExtras, 2),
        'total_horas' => $totalHorasShift,
        // Si lo finalizó por error, puede reabrirlo durante 15 minutos (no aplica al cierre automático de las 23:59).
        'puede_reabrir' => sgsPuedeReabrirTurnoPropio($asistencia)
    ]);
    exit;
}

// -------------------------------------------------------------
// 2. INICIAR TURNO
// -------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'start') {
    $data = getRequestData();

    $stmtCheck = $pdo->prepare("
        SELECT id, fin_turno FROM asistencia_supervisores
        WHERE supervisor_id = :sup_id AND fecha = CURRENT_DATE()
        LIMIT 1
    ");
    $stmtCheck->execute([':sup_id' => $user['id']]);
    $turnoHoy = $stmtCheck->fetch();
    // 2026-10-26: con una ausencia aprobada (vacaciones, descanso médico, licencia) ese día no se inicia turno
    if (!$turnoHoy && ($ausencia = sgsAusenciaAprobada($pdo, (int)$user['id'], date('Y-m-d')))) {
        http_response_code(409);
        echo json_encode(['status' => 'error', 'message' => 'No puede iniciar turno: tiene una ausencia aprobada (' . sgsTextoAusencia($ausencia) . ').'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($turnoHoy) {
        $mensaje = empty($turnoHoy['fin_turno'])
            ? 'Ya tienes un turno activo iniciado hoy.'
            : 'Ya registraste y finalizaste tu turno de hoy. Solo se permite iniciar turno una vez al día.';
        echo json_encode(['status' => 'error', 'message' => $mensaje]);
        exit;
    }

    $lat = !empty($data['latitud']) ? trim($data['latitud']) : null;
    $lng = !empty($data['longitud']) ? trim($data['longitud']) : null;
    $obs = !empty($data['observaciones']) ? trim($data['observaciones']) : null;

    $stmtInsert = $pdo->prepare("
        INSERT INTO asistencia_supervisores 
        (supervisor_id, fecha, inicio_turno, estado_turno, latitud_inicio, longitud_inicio, observaciones)
        VALUES (:sup_id, CURRENT_DATE(), NOW(), 'En turno', :lat, :lng, :obs)
    ");
    $stmtInsert->execute([
        ':sup_id' => $user['id'],
        ':lat' => $lat,
        ':lng' => $lng,
        ':obs' => $obs
    ]);

    echo json_encode(['status' => 'success', 'message' => '¡Inicio de turno registrado correctamente!']);
    exit;
}

// -------------------------------------------------------------
// 3. FINALIZAR TURNO
// -------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'end') {
    $data = getRequestData();

    $stmt = $pdo->prepare("
        SELECT * FROM asistencia_supervisores 
        WHERE supervisor_id = :sup_id AND fecha = CURRENT_DATE() AND fin_turno IS NULL
        ORDER BY id DESC LIMIT 1
    ");
    $stmt->execute([':sup_id' => $user['id']]);
    $asistencia = $stmt->fetch();

    if (!$asistencia) {
        echo json_encode(['status' => 'error', 'message' => 'No tienes un turno activo para finalizar.']);
        exit;
    }

    // 2026-10-26: no se cierra el turno con una supervisión abierta (Iniciada o En proceso): primero se finaliza o se cancela.
    // Los rescates no cuentan (quedan Pendientes). El cierre automático de las 23:59 (sgsCerrarTurnosVencidos) no se bloquea.
    $abierta = $pdo->prepare("SELECT id, codigo_supervision, ticket_codigo FROM supervisiones WHERE supervisor_id = :u AND estado_supervision IN ('Iniciada', 'En proceso') ORDER BY id DESC LIMIT 1");
    $abierta->execute([':u' => $user['id']]);
    if ($sup = $abierta->fetch(PDO::FETCH_ASSOC)) {
        http_response_code(409);
        echo json_encode(['status' => 'error', 'supervision_abierta' => (int)$sup['id'],
            'message' => 'No puede cerrar su turno: tiene la supervisión ' . $sup['codigo_supervision'] . ($sup['ticket_codigo'] ? ' (pedido ' . $sup['ticket_codigo'] . ')' : '')
                . ' en proceso. Finalícela o cancélela primero.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    // 2026-12-29: tampoco con un caso VT iniciado y sin estado (el cierre automático de las 23:59 sí lo cierra)
    if ($caso = sgsCasosVtAtencionAbierta($pdo, (int)$user['id'])) {
        http_response_code(409);
        echo json_encode(['status' => 'error', 'caso_abierto' => $caso['id'],
            'message' => 'No puede cerrar su turno: está atendiendo el caso ' . $caso['codigo'] . '. Dé su estado o deje de atenderlo primero.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Cerrar cualquier evento activo si estaba en almuerzo/reunión/capacitación
    $stmtCerrarEventos = $pdo->prepare("
        UPDATE asistencia_eventos 
        SET fin_evento = NOW(),
            duracion_minutos = TIMESTAMPDIFF(MINUTE, inicio_evento, NOW())
        WHERE asistencia_id = :asist_id AND fin_evento IS NULL
    ");
    $stmtCerrarEventos->execute([':asist_id' => $asistencia['id']]);

    // Calcular minutos totales de almuerzo acumulados
    $stmtAlm = $pdo->prepare("
        SELECT COALESCE(SUM(TIMESTAMPDIFF(MINUTE, inicio_evento, fin_evento)), 0) 
        FROM asistencia_eventos 
        WHERE asistencia_id = :asist_id AND tipo_evento = 'almuerzo'
    ");
    $stmtAlm->execute([':asist_id' => $asistencia['id']]);
    $minAlmuerzo = (int)$stmtAlm->fetchColumn();

    // Calcular tiempos finales
    $inicio = new DateTime($asistencia['inicio_turno']);
    $fin = new DateTime();
    $totalHorasShift = ($fin->getTimestamp() - $inicio->getTimestamp()) / 3600;
    
    $horasAlmuerzo = round($minAlmuerzo / 60, 2);
    // Si no registró almuerzo formal, asumir mínimo 1 hora por ley si superó 6h
    if ($horasAlmuerzo < 0.5 && $totalHorasShift > 6) {
        $horasAlmuerzo = 1.0;
    }

    $horasTrabajadas = max(0, round($totalHorasShift - $horasAlmuerzo, 2));
    $horasExtras = max(0, round($horasTrabajadas - 8.0, 2));

    $lat = !empty($data['latitud']) ? trim($data['latitud']) : null;
    $lng = !empty($data['longitud']) ? trim($data['longitud']) : null;

    $stmtUpdate = $pdo->prepare("
        UPDATE asistencia_supervisores SET 
            fin_turno = NOW(),
            horas_trabajadas = :h_trab,
            horas_almuerzo = :h_alm,
            horas_extras = :h_ext,
            estado_turno = 'Fuera de turno',
            latitud_fin = :lat,
            longitud_fin = :lng
        WHERE id = :id
    ");
    $stmtUpdate->execute([
        ':h_trab' => $horasTrabajadas,
        ':h_alm' => $horasAlmuerzo,
        ':h_ext' => $horasExtras,
        ':lat' => $lat,
        ':lng' => $lng,
        ':id' => $asistencia['id']
    ]);
    sgsCerrarLluviasDe($pdo, (int)$user['id']); // la lluvia que avisó y nadie cerró

    echo json_encode([
        'status' => 'success', 
        'message' => "Fin de turno registrado. Horas trabajadas netas: {$horasTrabajadas}h. Horas extras: {$horasExtras}h."
    ]);
    exit;
}

// -------------------------------------------------------------
// 3.1 REABRIR TURNO FINALIZADO POR ERROR (2026-10-12)
//     - El supervisor: su turno de hoy, dentro de los 15 minutos siguientes a finalizarlo.
//     - El administrador: el turno de hoy de cualquier supervisor.
//     El turno vuelve a "En turno"; las pausas que se cerraron al finalizar quedan como estaban.
// -------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'reabrir') {
    $data = getRequestData();
    $esAdmin = Auth::puede(Auth::PERM_TURNOS_REOPEN, $user); // "Reabrir turnos" (2026-11-11; antes solo el Administrador)
    $supervisorId = $esAdmin && !empty($data['supervisor_id']) ? (int)$data['supervisor_id'] : (int)$user['id'];
    $stmt = $pdo->prepare("SELECT * FROM asistencia_supervisores WHERE supervisor_id = :s AND fecha = CURRENT_DATE() ORDER BY id DESC LIMIT 1");
    $stmt->execute([':s' => $supervisorId]);
    $turno = $stmt->fetch();
    if (!$turno || empty($turno['fin_turno'])) {
        echo json_encode(['status' => 'error', 'message' => 'No hay un turno finalizado hoy para reabrir.']); exit;
    }
    if (!$esAdmin && !sgsPuedeReabrirTurnoPropio($turno)) {
        echo json_encode(['status' => 'error', 'message' => 'Pasaron más de 15 minutos desde que finalizaste el turno. Pide al administrador que lo reabra.']); exit;
    }
    $nota = trim(($turno['observaciones'] ?? '') . "\nTurno reabierto a las " . date('H:i') . ' por ' . ($user['nombre_completo'] ?? 'el usuario')
        . ' (se había finalizado a las ' . substr((string)$turno['fin_turno'], 11, 5) . ').');
    // La pausa que el fin de turno cortó (capacitación, reunión, almuerzo o remoto) sigue abierta, como si el error no hubiera
    // pasado: si no, la capacitación quedaría en 0 minutos y no se podría registrar otra el mismo día.
    $stEv = $pdo->prepare("SELECT id, tipo_evento FROM asistencia_eventos WHERE asistencia_id = :a
        AND fin_evento BETWEEN DATE_SUB(:f1, INTERVAL 5 SECOND) AND DATE_ADD(:f2, INTERVAL 5 SECOND) ORDER BY inicio_evento DESC LIMIT 1");
    $stEv->execute([':a' => $turno['id'], ':f1' => $turno['fin_turno'], ':f2' => $turno['fin_turno']]);
    $pausaCortada = $stEv->fetch();
    $estadosPausa = ['almuerzo' => 'En almuerzo', 'reunion' => 'En reunión', 'capacitacion' => 'En capacitación', 'remoto' => 'En remoto'];
    $estadoNuevo = $pausaCortada ? ($estadosPausa[$pausaCortada['tipo_evento']] ?? 'En turno') : 'En turno';
    $pdo->beginTransaction();
    try {
        if ($pausaCortada && $estadoNuevo !== 'En turno') {
            $pdo->prepare('UPDATE asistencia_eventos SET fin_evento = NULL, duracion_minutos = NULL WHERE id = :id')->execute([':id' => $pausaCortada['id']]);
        }
        $pdo->prepare("UPDATE asistencia_supervisores SET fin_turno = NULL, horas_trabajadas = 0, horas_extras = 0, estado_turno = :estado,
            latitud_fin = NULL, longitud_fin = NULL, observaciones = :obs WHERE id = :id AND fin_turno IS NOT NULL")
            ->execute([':estado' => $estadoNuevo, ':obs' => $nota, ':id' => $turno['id']]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    win_log_error('audit_shift_reopened', 'Turno reabierto', ['asistencia_id' => (int)$turno['id'], 'target_id' => $supervisorId,
        'actor_id' => (int)$user['id'], 'fin_anterior' => $turno['fin_turno']]);
    echo json_encode(['status' => 'success', 'message' => $estadoNuevo === 'En turno' ? 'Turno reabierto. Puedes seguir registrando tus actividades.' : "Turno reabierto. Sigues {$estadoNuevo}, como estabas antes del cierre."]);
    exit;
}

// -------------------------------------------------------------
// 4. REGISTRAR ACTIVIDAD DEL TURNO (Almuerzo / Reunión / Capacitación / Trabajo remoto)
// -------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'start_event') {
    $data = getRequestData();
    $tipo = $data['tipo_evento'] ?? '';
    $nota = !empty($data['nota']) ? trim($data['nota']) : '';
    $lat = !empty($data['latitud']) ? trim($data['latitud']) : null;
    $lng = !empty($data['longitud']) ? trim($data['longitud']) : null;

    $tiposPermitidos = ['almuerzo', 'reunion', 'capacitacion', 'campo', 'remoto'];
    if (!in_array($tipo, $tiposPermitidos)) {
        echo json_encode(['status' => 'error', 'message' => 'Tipo de actividad no válido.']);
        exit;
    }

    $asistencia = sgsTurnoAbiertoHoy($pdo, (int)$user['id']);

    if (!$asistencia) {
        echo json_encode(['status' => 'error', 'message' => 'Debes iniciar turno antes de registrar un cambio de estado.']);
        exit;
    }
    // Una actividad a la vez (2026-10-20): con remoto por lluvia, almuerzo, reunión… abierta, primero se termina.
    if ($abierta = sgsActividadAbierta($pdo, (int)$asistencia['id'])) {
        echo json_encode(['status' => 'error', 'message' => "Primero termine su {$abierta['nombre']}."], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Las reuniones pueden repetirse durante el turno; almuerzo y capacitación conservan su límite.
    if (in_array($tipo, ['almuerzo', 'capacitacion'], true)) {
        $stmtCheckDup = $pdo->prepare("
            SELECT COUNT(*) FROM asistencia_eventos 
            WHERE asistencia_id = :asist_id AND tipo_evento = :tipo
        ");
        $stmtCheckDup->execute([':asist_id' => $asistencia['id'], ':tipo' => $tipo]);
        if ($stmtCheckDup->fetchColumn() > 0) {
            $nombres = [
                'almuerzo' => 'almuerzo',
                'capacitacion' => 'capacitación'
            ];
            $nomStr = $nombres[$tipo] ?? $tipo;
            echo json_encode(['status' => 'error', 'message' => "Solo puedes registrar 1 {$nomStr} al día."]);
            exit;
        }
    }

    // Registra la nueva actividad y cambia el estado del turno
    $nuevoEstado = sgsIniciarActividad($pdo, (int)$asistencia['id'], $tipo, $nota, $lat, $lng);

    echo json_encode([
        'status' => 'success',
        'message' => "Estado actualizado a '{$nuevoEstado}' correctamente."
    ]);
    exit;
}

// -------------------------------------------------------------
// 5. REANUDAR TRABAJO / FINALIZAR PAUSA
// -------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'end_event') {
    $asistencia = sgsTurnoAbiertoHoy($pdo, (int)$user['id']);
    if (!$asistencia) {
        echo json_encode(['status' => 'error', 'message' => 'No tienes un turno activo.']);
        exit;
    }
    sgsTerminarActividad($pdo, (int)$asistencia['id']);

    echo json_encode(['status' => 'success', 'message' => 'Pausa finalizada. Has reanudado tu turno activo.']);
    exit;
}

// -------------------------------------------------------------
// 5b. UBICACIÓN EN TURNO (2026-12-28, mapa de supervisores de Casos VT)
// El celular del supervisor de campo («Atender casos»), mientras está en turno y tiene el SGS abierto, manda aquí la lectura del
// control de GPS cada 3 minutos (main.js). Solo se guarda la última del día, nunca el recorrido; con el turno cerrado no se guarda.
// 'siguiente' = segundos hasta el próximo envío. Como mucho una vez por minuto, aunque llamen más seguido.
// -------------------------------------------------------------
if ($action === 'ubicacion') {
    ob_clean();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || Auth::verComoActivo() || !Auth::registraTurno($user) || !Auth::puede(Auth::PERM_CASOS_VT_ATENDER, $user)) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Acceso no autorizado.', 'siguiente' => 3600]);
        exit;
    }
    $lat = filter_var($_POST['lat'] ?? null, FILTER_VALIDATE_FLOAT);
    $lng = filter_var($_POST['lng'] ?? null, FILTER_VALIDATE_FLOAT);
    $precision = filter_var($_POST['precision'] ?? null, FILTER_VALIDATE_INT);
    if ($lat === false || $lng === false || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 || ($lat == 0 && $lng == 0)) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Ubicación no válida.', 'siguiente' => 180]);
        exit;
    }
    $st = $pdo->prepare("UPDATE asistencia_supervisores SET latitud_actual = :la, longitud_actual = :lo, precision_actual = :pr, ubicacion_actualizada = NOW()
        WHERE supervisor_id = :u AND fecha = CURDATE() AND fin_turno IS NULL
          AND (ubicacion_actualizada IS NULL OR ubicacion_actualizada <= NOW() - INTERVAL 60 SECOND)");
    $st->execute([':la' => number_format($lat, 7, '.', ''), ':lo' => number_format($lng, 7, '.', ''),
        ':pr' => $precision === false ? null : max(0, min(65535, $precision)), ':u' => (int)$user['id']]);
    $guardado = $st->rowCount() > 0;
    $enTurno = $guardado || (bool)sgsTurnoAbiertoHoy($pdo, (int)$user['id']);
    echo json_encode(['status' => 'success', 'guardado' => $guardado, 'siguiente' => $enTurno ? 180 : 600]);
    exit;
}

// -------------------------------------------------------------
// 6. VISTA GENERAL DE ASISTENCIA (ADMINISTRADOR / GERENCIA / COORDINADOR)
// -------------------------------------------------------------
if ($action === 'admin_summary') {
    // Verificar permisos
    if (!Auth::puede(Auth::PERM_TURNOS_MONITOR, $user)) { // 2026-11-10: según Permisos
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Acceso no autorizado.']);
        exit;
    }

    $fechaFiltro = $_GET['fecha'] ?? date('Y-m-d');
    $search = trim($_GET['search'] ?? '');
    $partnerFiltro = $_GET['partner_id'] ?? '';
    $estadoFiltro = $_GET['estado'] ?? '';

    // Obtener todos los supervisores registrados en el sistema
    $sqlSupervisores = "
        SELECT u.id, u.nombre_completo, u.email, u.dni, u.rol, u.avatar, p.nombre_partner
        FROM usuarios u
        LEFT JOIN partners p ON u.partner_id = p.id
        WHERE u.activo = 1 AND u.rol IN ('Supervisor', 'Coordinador', 'Administrador') AND " . sgsDirectStaffSql() . "
    ";
    $paramsSup = [];

    if (!empty($search)) {
        $sqlSupervisores .= " AND (u.nombre_completo LIKE :search OR u.dni LIKE :search OR u.email LIKE :search)";
        $paramsSup[':search'] = "%{$search}%";
    }
    if (!empty($partnerFiltro)) {
        $sqlSupervisores .= " AND u.partner_id = :part_id";
        $paramsSup[':part_id'] = $partnerFiltro;
    }

    $sqlSupervisores .= " ORDER BY u.nombre_completo ASC";
    $stmtSup = $pdo->prepare($sqlSupervisores);
    $stmtSup->execute($paramsSup);
    $listaSupervisores = sgsSupervisoresVisibles($user, $stmtSup->fetchAll()); // líder: los de sus zonas y su área

    // Obtener registros de asistencia para la fecha seleccionada
    $stmtAsist = $pdo->prepare("
        SELECT a.*, TIMESTAMPDIFF(MINUTE, a.inicio_turno, COALESCE(a.fin_turno, NOW())) as minutos_transcurridos
        FROM asistencia_supervisores a
        WHERE a.fecha = :fecha
    ");
    $stmtAsist->execute([':fecha' => $fechaFiltro]);
    $asistenciasBySup = [];
    foreach ($stmtAsist->fetchAll() as $row) {
        $asistenciasBySup[$row['supervisor_id']] = $row;
    }

    // Ausencias aprobadas que cubren el día (2026-10-26): vacaciones, descanso médico o licencia
    $stmtAus = $pdo->prepare("SELECT supervisor_id, tipo, fecha_inicio, fecha_fin FROM ausencias_supervisores WHERE estado = 'Aprobada' AND fecha_inicio <= :f1 AND fecha_fin >= :f2");
    $stmtAus->execute([':f1' => $fechaFiltro, ':f2' => $fechaFiltro]);
    $ausenciasBySup = [];
    foreach ($stmtAus->fetchAll() as $row) $ausenciasBySup[(int)$row['supervisor_id']] = $row;

    // Obtener todos los eventos del día
    $stmtEvs = $pdo->prepare("
        SELECT e.*, a.supervisor_id 
        FROM asistencia_eventos e
        JOIN asistencia_supervisores a ON e.asistencia_id = a.id
        WHERE a.fecha = :fecha
        ORDER BY e.inicio_evento ASC
    ");
    $stmtEvs->execute([':fecha' => $fechaFiltro]);
    $eventosBySup = [];
    foreach ($stmtEvs->fetchAll() as $ev) {
        $eventosBySup[$ev['supervisor_id']][] = $ev;
    }

    // Armar reporte consolidado y métricas KPI
    $reporte = [];
    $kpis = [
        'total_personal' => count($listaSupervisores),
        'en_turno' => 0,
        'en_almuerzo' => 0,
        'en_reunion' => 0,
        'en_capacitacion' => 0,
        'en_remoto' => 0,
        'turno_finalizado' => 0,
        'sin_iniciar' => 0,
        'con_ausencia' => 0
    ];

    // Inicio de las supervisiones del día de cada supervisor (para la primera acción del turno)
    $iniciosSupBySup = [];
    $stmtIniSup = $pdo->prepare("SELECT supervisor_id, fecha_registro FROM supervisiones WHERE fecha_registro >= :desde AND fecha_registro < DATE_ADD(:hasta, INTERVAL 1 DAY)");
    $stmtIniSup->execute([':desde' => $fechaFiltro, ':hasta' => $fechaFiltro]);
    foreach ($stmtIniSup->fetchAll() as $row) $iniciosSupBySup[(int)$row['supervisor_id']][] = strtotime($row['fecha_registro']);
    $iniciosCasoBySup = []; // 2026-12-29: también cuando inició un caso VT
    $idsResumen = array_map('intval', array_column($listaSupervisores, 'id'));
    if ($idsResumen) {
        $stmtIniCaso = $pdo->prepare('SELECT supervisor_id, inicio FROM casos_vt_atenciones WHERE supervisor_id IN (' . implode(',', $idsResumen) . ')
            AND inicio >= :desde AND inicio < DATE_ADD(:hasta, INTERVAL 1 DAY)');
        $stmtIniCaso->execute([':desde' => $fechaFiltro, ':hasta' => $fechaFiltro]);
        foreach ($stmtIniCaso->fetchAll() as $row) $iniciosCasoBySup[(int)$row['supervisor_id']][] = strtotime($row['inicio']);
    }

    foreach ($listaSupervisores as $sup) {
        $supId = $sup['id'];
        $asist = $asistenciasBySup[$supId] ?? null;
        $eventos = $eventosBySup[$supId] ?? [];

        $ausencia = $ausenciasBySup[(int)$supId] ?? null;
        $estadoActual = $ausencia ? $ausencia['tipo'] : 'Sin iniciar';
        $eventoActivo = null;
        $minAlmuerzo = 0;
        $minReunion = 0;

        if ($asist) {
            $estadoActual = $asist['estado_turno'];

            foreach ($eventos as $e) {
                $inicioE = new DateTime($e['inicio_evento']);
                $finE = $e['fin_evento'] ? new DateTime($e['fin_evento']) : new DateTime();
                $durMin = max(0, round(($finE->getTimestamp() - $inicioE->getTimestamp()) / 60));

                if ($e['tipo_evento'] === 'almuerzo') $minAlmuerzo += $durMin;
                if ($e['tipo_evento'] === 'reunion') $minReunion += $durMin;

                if ($e['fin_evento'] === null) {
                    $eventoActivo = $e;
                    $eventoActivo['duracion_minutos_actual'] = $durMin;
                }
            }
        }

        // Aplicar filtro de estado en respuesta
        if (!empty($estadoFiltro) && $estadoActual !== $estadoFiltro) {
            continue;
        }

        // Conteo KPI
        if ($estadoActual === 'En turno') $kpis['en_turno']++;
        elseif ($estadoActual === 'En almuerzo') $kpis['en_almuerzo']++;
        elseif ($estadoActual === 'En reunión') $kpis['en_reunion']++;
        elseif ($estadoActual === 'En capacitación') $kpis['en_capacitacion']++;
        elseif ($estadoActual === 'En remoto') $kpis['en_remoto']++;
        elseif ($estadoActual === 'Fuera de turno') $kpis['turno_finalizado']++;
        elseif ($ausencia && !$asist) $kpis['con_ausencia']++;
        else $kpis['sin_iniciar']++;

        $reporte[] = [
            'supervisor' => [
                'id' => $sup['id'],
                'nombre' => $sup['nombre_completo'],
                'dni' => $sup['dni'],
                'email' => $sup['email'],
                'rol' => $sup['rol'],
                'avatar' => $sup['avatar'],
                'partner' => $sup['nombre_partner'] ?: 'WIN Interno'
            ],
            'asistencia' => $asist,
            'estado_actual' => $estadoActual,
            'ausencia' => $ausencia ? sgsTextoAusencia($ausencia) : null,
            'evento_activo' => $eventoActivo,
            'minutos_almuerzo' => $minAlmuerzo,
            'minutos_reunion' => $minReunion,
            'primera_accion' => $asist ? sgsPrimeraAccion($asist['inicio_turno'], $eventos, $iniciosSupBySup[(int)$supId] ?? [], $iniciosCasoBySup[(int)$supId] ?? []) : null,
            'eventos' => $eventos
        ];
    }

    echo json_encode([
        'status' => 'success',
        'fecha' => $fechaFiltro,
        'kpis' => $kpis,
        'reporte' => $reporte
    ]);
    exit;
}

// -------------------------------------------------------------
// 7. LISTA DE SUPERVISORES PARA FILTROS
// -------------------------------------------------------------
if ($action === 'list_filters') {
    $stmtSups = $pdo->query("
        SELECT u.id, u.nombre_completo, u.dni, u.partner_id, p.nombre_partner
        FROM usuarios u
        LEFT JOIN partners p ON u.partner_id = p.id
        WHERE u.activo = 1 AND u.rol IN ('Supervisor', 'Coordinador', 'Administrador') AND " . sgsDirectStaffSql() . "
        ORDER BY u.nombre_completo ASC
    ");
    $supervisores = sgsSupervisoresVisibles($user, $stmtSups->fetchAll());
    // Zonas de cada supervisor (null = todas) para filtrar la lista por departamento en pantalla
    $datos = sgsPrecargarUsuarios(array_column($supervisores, 'id'));
    foreach ($supervisores as &$s) $s['zonas'] = $datos[(int)$s['id']]['zonas'];
    unset($s);
    // Partners (2026-10-11: no se enviaban y el filtro del Dashboard quedaba vacío)
    $partners = $pdo->query("SELECT id, nombre_partner FROM partners WHERE estado = 1 AND UPPER(TRIM(nombre_partner)) NOT IN ('WIN', 'WIN DIRECTO') ORDER BY nombre_partner")->fetchAll();

    echo json_encode([
        'status' => 'success',
        'supervisores' => $supervisores,
        'partners' => $partners,
        'departamentos' => sgsOperationalDepartments()
    ]);
    exit;
}

// (2026-10-26) Se quitaron el calendario mensual de asistencia y el registro de permisos y vacaciones: no tenían pantalla.

// -------------------------------------------------------------
// 10. LÍNEA DE TIEMPO DIARIA DE SUPERVISORES Y DESPLAZAMIENTOS
// -------------------------------------------------------------
if ($action === 'timeline_diaria') {
    $fechaSel = $_GET['fecha'] ?? date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaSel)) $fechaSel = date('Y-m-d');
    
    // Obtener todos los supervisores
    $stmtSups = $pdo->prepare("
        SELECT u.id, u.nombre_completo, u.rol, u.avatar, p.nombre_partner
        FROM usuarios u
        LEFT JOIN partners p ON u.partner_id = p.id
        WHERE u.rol IN ('Supervisor', 'Coordinador') AND u.activo=1 AND " . sgsDirectStaffSql() . "
        ORDER BY u.nombre_completo ASC
    ");
    $stmtSups->execute();
    $listSupervisores = sgsSupervisoresVisibles($user, $stmtSups->fetchAll());

    // Carga por lotes: evita ejecutar varias consultas por cada supervisor.
    $asistenciasPorSupervisor = [];
    $eventosPorAsistencia = [];
    $supervisionesPorSupervisor = [];
    $casosPorSupervisor = [];
    $supervisorIds = array_map('intval', array_column($listSupervisores, 'id'));
    if ($supervisorIds) {
        $idPlaceholders = [];
        $idParams = [':timeline_fecha' => $fechaSel];
        foreach ($supervisorIds as $index => $supervisorId) {
            $key = ':timeline_sup_' . $index;
            $idPlaceholders[] = $key;
            $idParams[$key] = $supervisorId;
        }
        $inClause = implode(',', $idPlaceholders);

        $stmtAsistencias = $pdo->prepare("SELECT * FROM asistencia_supervisores WHERE fecha=:timeline_fecha AND supervisor_id IN ({$inClause})");
        $stmtAsistencias->execute($idParams);
        foreach ($stmtAsistencias->fetchAll() as $attendanceRow) {
            $asistenciasPorSupervisor[(int)$attendanceRow['supervisor_id']] = $attendanceRow;
        }

        $stmtEventos = $pdo->prepare("SELECT e.* FROM asistencia_eventos e JOIN asistencia_supervisores a ON a.id=e.asistencia_id WHERE a.fecha=:timeline_fecha AND a.supervisor_id IN ({$inClause}) ORDER BY e.inicio_evento ASC");
        $stmtEventos->execute($idParams);
        foreach ($stmtEventos->fetchAll() as $eventRow) {
            $eventosPorAsistencia[(int)$eventRow['asistencia_id']][] = $eventRow;
        }

        $stmtSupervisionesDia = $pdo->prepare("SELECT s.id,s.codigo_supervision,s.ticket_codigo,s.tipo_supervision_inicial,s.fecha_registro,s.departamento,s.partner_id,s.tecnico1_nombre,s.supervisor_id,p.nombre_partner,s.estado_supervision,(SELECT MIN(h.fecha_cambio) FROM supervision_estado_historial h WHERE h.supervision_id=s.id AND h.estado_nuevo='Finalizada') AS fecha_fin FROM supervisiones s LEFT JOIN partners p ON s.partner_id=p.id WHERE s.supervisor_id IN ({$inClause}) AND s.estado_supervision != 'Pendiente' AND s.fecha_registro>=:timeline_inicio AND s.fecha_registro<DATE_ADD(:timeline_fin,INTERVAL 1 DAY) ORDER BY s.fecha_registro ASC");
        $supervisionParams = $idParams;
        unset($supervisionParams[':timeline_fecha']);
        $supervisionParams[':timeline_inicio'] = $fechaSel;
        $supervisionParams[':timeline_fin'] = $fechaSel;
        $stmtSupervisionesDia->execute($supervisionParams);
        foreach ($stmtSupervisionesDia->fetchAll() as $supervisionRow) {
            $supervisionesPorSupervisor[(int)$supervisionRow['supervisor_id']][] = $supervisionRow;
        }
        // Casos VT que atendió en el día (2026-12-29): de cuando los inició a cuando dio su estado
        $stmtCasosDia = $pdo->prepare("SELECT a.caso_id, a.supervisor_id, a.inicio, a.fin, a.resultado, c.tipo, c.orden_id, c.distrito FROM casos_vt_atenciones a
            JOIN casos_vt c ON c.id = a.caso_id WHERE a.supervisor_id IN ({$inClause}) AND a.inicio >= :timeline_inicio
              AND a.inicio < DATE_ADD(:timeline_fin, INTERVAL 1 DAY) ORDER BY a.inicio ASC");
        $stmtCasosDia->execute($supervisionParams);
        foreach ($stmtCasosDia->fetchAll(PDO::FETCH_ASSOC) as $casoRow) {
            $casosPorSupervisor[(int)$casoRow['supervisor_id']][] = $casoRow;
        }
    }

    $resultTimeline = [];
    $lluviasDelDia = sgsLluviasDelDia($pdo, $fechaSel);

    foreach ($listSupervisores as $sup) {
        $supId = $sup['id'];

        // Avatar (si la columna existe)
        $avatarPath = $sup['avatar'] ?? null;

        // Nombre corto (1er nombre + 1er apellido)
        $parts = array_values(array_filter(explode(' ', trim($sup['nombre_completo']))));
        $shortName = count($parts) >= 2 ? ($parts[0] . ' ' . ($parts[count($parts) >= 4 ? 2 : 1])) : $sup['nombre_completo'];

        // Datos precargados del día.
        $asistencia = $asistenciasPorSupervisor[(int)$supId] ?? null;

        // Estado General
        $estadoGeneral = 'Inactivo';
        $subEstado = 'Fuera de turno';
        $esLicencia = false;

        if ($asistencia) {
            $est = $asistencia['estado_turno'];
            if (in_array($est, ['Vacaciones', 'Descanso Médico', 'Licencia Paternidad', 'Permiso Fallecimiento'])) {
                $estadoGeneral = "Inactivo por {$est}";
                $subEstado = $est;
                $esLicencia = true;
            } elseif ($asistencia['fin_turno'] === null) {
                $estadoGeneral = 'Activo';
                $subEstado = $est;
            } else {
                $estadoGeneral = 'Inactivo';
                $subEstado = 'Turno Finalizado';
            }
        }

        // Eventos de pausa
        $eventos = $asistencia ? ($eventosPorAsistencia[(int)$asistencia['id']] ?? []) : [];

        // Supervisiones del día
        $supervisiones = $supervisionesPorSupervisor[(int)$supId] ?? [];
        // Lluvia de su zona en el día (2026-10-20): se muestra como una nube junto a su nombre
        $lluvias = $esLicencia ? [] : sgsLluviasDelSupervisor($lluviasDelDia, (int)$supId, array_column($supervisiones, 'departamento'));

        // Armar bloques horizontales unificados de la jornada (Turno, Supervisiones, Traslados, Pausas)
        $timelineBlocks = [];

        if ($asistencia) {
            $hIni = date('H:i', strtotime($asistencia['inicio_turno']));
            $timelineBlocks[] = [
                'type' => 'shift_start',
                'title' => 'Inicio de Turno',
                'hora' => $hIni,
                'icon' => 'arrow-right-circle-fill',
                'color_class' => 'bg-primary text-white',
                'timestamp' => strtotime($asistencia['inicio_turno'])
            ];
        }

        // Intercalar supervisiones, casos VT y desplazamientos
        $listItems = [];
        $trabajos = []; // supervisiones y casos VT del día: [inicio, fin (null = no registrado), índice en $listItems o null]
        $totalSupsCount = count($supervisiones);

        for ($i = 0; $i < $totalSupsCount; $i++) {
            $curr = $supervisiones[$i];
            $tInicio = strtotime($curr['fecha_registro']);
            // Horas reales: inicio = fecha de registro; fin = cambio a "Finalizada" en el historial de estados.
            // (Antes se asumían 35 minutos fijos.) Registros antiguos finalizados sin historial: fin no registrado.
            $finalizada = in_array($curr['estado_supervision'] ?? '', ['Finalizada', 'Culminada', 'Finalizado'], true);
            $tFin = ($finalizada && !empty($curr['fecha_fin'])) ? strtotime($curr['fecha_fin']) : null;
            if ($tFin !== null) {
                $duracionSupMin = max(1, (int)round(($tFin - $tInicio) / 60));
            } elseif (!$finalizada && $fechaSel === date('Y-m-d')) {
                $duracionSupMin = max(0, (int)round((time() - $tInicio) / 60)); // en curso: tiempo transcurrido
            } else {
                $duracionSupMin = null;
            }

            $timelineBlocks[] = [
                'type' => 'supervision',
                'id' => $curr['id'],
                'codigo' => $curr['codigo_supervision'],
                'estado' => $finalizada ? 'finalizada' : 'en_curso',
                'hora_inicio' => date('H:i', $tInicio),
                'hora_fin' => $tFin !== null ? date('H:i', $tFin) : null,
                'duracion_minutos' => $duracionSupMin,
                'tecnico' => $curr['tecnico1_nombre'] ?? 'Personal Técnico',
                'partner' => $curr['nombre_partner'] ?? ($sup['nombre_partner'] ?? 'WIN'),
                'color_class' => $finalizada ? 'sgs-tl-sup is-fin' : 'sgs-tl-sup is-curso',
                'timestamp' => $tInicio,
                'ts_inicio' => $tInicio, 'ts_fin' => $tFin,
                'ticket' => $curr['ticket_codigo'] ?? null,
                'modalidad' => $curr['tipo_supervision_inicial'] ?? null,
            ];

            $trabajos[] = [$tInicio, $tFin, count($listItems)];
            $listItems[] = [
                'id' => $curr['id'],
                'codigo' => $curr['codigo_supervision'],
                'estado' => $finalizada ? 'finalizada' : 'en_curso',
                'hora_inicio' => date('H:i', $tInicio),
                'hora_fin' => $tFin !== null ? date('H:i', $tFin) : null,
                'duracion_minutos' => $duracionSupMin,
                'desplazamiento_siguiente_minutos' => 0, // se llena abajo con el traslado que sigue
                'tecnico' => $curr['tecnico1_nombre'] ?? 'Personal Técnico',
                'partner' => $curr['nombre_partner'] ?? ($sup['nombre_partner'] ?? 'WIN')
            ];
        }

        // Casos VT (2026-12-29): de cuando inició el caso a cuando dio su estado (o se cerró sin estado)
        $casosDia = $casosPorSupervisor[(int)$supId] ?? [];
        foreach ($casosDia as $cv) {
            $tInicio = strtotime($cv['inicio']);
            $tFin = $cv['fin'] !== null ? strtotime($cv['fin']) : null;
            $timelineBlocks[] = [
                'type' => 'caso',
                'id' => (int)$cv['caso_id'],
                'codigo' => sgsCasoVtTitulo(['id' => $cv['caso_id']] + $cv),
                'tipo' => $cv['tipo'],
                'distrito' => $cv['distrito'],
                'estado' => $tFin !== null ? 'terminado' : 'en_curso',
                'resultado' => $cv['resultado'],
                'hora_inicio' => date('H:i', $tInicio),
                'hora_fin' => $tFin !== null ? date('H:i', $tFin) : null,
                'duracion_minutos' => $tFin !== null ? max(1, (int)round(($tFin - $tInicio) / 60))
                    : ($fechaSel === date('Y-m-d') ? max(0, (int)round((time() - $tInicio) / 60)) : null),
                'timestamp' => $tInicio,
                'ts_inicio' => $tInicio, 'ts_fin' => $tFin,
            ];
            $trabajos[] = [$tInicio, $tFin, null];
        }

        // Traslado = desde que terminó lo anterior (supervisión o caso VT) hasta que empezó lo siguiente. Si lo anterior no tiene fin
        // registrado, no se calcula; si dos se cruzan, cuenta el que termina más tarde.
        usort($trabajos, static fn($a, $b) => $a[0] <=> $b[0]);
        $finPrevio = null;
        $duenoPrevio = null;
        foreach ($trabajos as [$tIniTrabajo, $tFinTrabajo, $indice]) {
            if ($finPrevio !== null && $tIniTrabajo > $finPrevio && ($trasladoMin = (int)round(($tIniTrabajo - $finPrevio) / 60)) > 0) {
                $timelineBlocks[] = [
                    'type' => 'travel',
                    'duracion_minutos' => $trasladoMin,
                    'title' => "{$trasladoMin} min de traslado",
                    'color_class' => 'bg-warning text-dark fw-bold',
                    'timestamp' => $finPrevio,
                    'ts_inicio' => $finPrevio, 'ts_fin' => $tIniTrabajo,
                ];
                if ($duenoPrevio !== null) $listItems[$duenoPrevio]['desplazamiento_siguiente_minutos'] = $trasladoMin;
            }
            if ($tFinTrabajo === null) { $finPrevio = null; $duenoPrevio = null; }
            elseif ($finPrevio === null || $tFinTrabajo > $finPrevio) { $finPrevio = $tFinTrabajo; $duenoPrevio = $indice; }
        }

        // Agregar eventos de pausas (Almuerzo / Reunión / Capacitación)
        foreach ($eventos as $ev) {
            $tEvIni = strtotime($ev['inicio_evento']);
            $hEvIni = date('H:i', $tEvIni);
            $hEvFin = $ev['fin_evento'] ? date('H:i', strtotime($ev['fin_evento'])) : 'En curso';
            $durEv = $ev['duracion_minutos'] ?: 60;
            $nombresEv = ['almuerzo' => 'Almuerzo', 'reunion' => 'Reunión', 'capacitacion' => 'Capacitación', 'campo' => 'Trabajo de campo', 'remoto' => 'Trabajo remoto'];
            $tipoEvText = $nombresEv[$ev['tipo_evento']] ?? ucfirst($ev['tipo_evento']);

            // El trabajo remoto es trabajo (no una pausa): bloque propio en la línea de tiempo
            if ($ev['tipo_evento'] === 'remoto') {
                $timelineBlocks[] = [
                    'type' => 'remote',
                    'title' => 'Trabajo remoto',
                    'nota' => (string)($ev['nota'] ?? ''),
                    'hora_inicio' => $hEvIni,
                    'hora_fin' => $hEvFin,
                    'duracion_minutos' => $ev['fin_evento'] ? (int)$ev['duracion_minutos'] : max(0, (int)round((time() - $tEvIni) / 60)),
                    'color_class' => 'sgs-tl-remoto',
                    'timestamp' => $tEvIni,
                    'ts_inicio' => $tEvIni, 'ts_fin' => $ev['fin_evento'] ? strtotime($ev['fin_evento']) : null,
                ];
                continue;
            }

            $timelineBlocks[] = [
                'type' => 'pause',
                'title' => $ev['tipo_evento'] === 'almuerzo' ? 'Almuerzo' : $tipoEvText,
                'hora_inicio' => $hEvIni,
                'hora_fin' => $hEvFin,
                'duracion_minutos' => $durEv,
                'color_class' => 'bg-pausa text-white', // mismo color que la leyenda (antes bg-purple, que no existe: el bloque salía invisible)
                'timestamp' => $tEvIni,
                'ts_inicio' => $tEvIni, 'ts_fin' => $ev['fin_evento'] ? strtotime($ev['fin_evento']) : null,
                'tipo_evento' => $ev['tipo_evento'],
            ];
        }

        // Desde el inicio del turno hasta su primera actividad (2026-10-20): antes ese tiempo no se veía ni se sumaba.
        // Si aún no hace nada (hoy, turno abierto), el tramo sigue corriendo.
        if ($asistencia && !$esLicencia) {
            $tTurno = strtotime($asistencia['inicio_turno']);
            $tFinTurno = $asistencia['fin_turno'] ? strtotime($asistencia['fin_turno']) : null;
            $inicios = array_filter(array_column($timelineBlocks, 'ts_inicio'), static fn($t) => $t >= $tTurno);
            $sigueSinActividad = !$inicios && $tFinTurno === null && $fechaSel === date('Y-m-d');
            $tPrimera = $inicios ? min($inicios) : null;
            if ($sigueSinActividad || ($tPrimera !== null && $tPrimera - $tTurno >= 60)) {
                $timelineBlocks[] = [
                    'type' => 'travel', 'primera' => true,
                    'duracion_minutos' => (int)round((($tPrimera ?? time()) - $tTurno) / 60),
                    'timestamp' => $tTurno, 'ts_inicio' => $tTurno, 'ts_fin' => $tPrimera,
                ];
            }
        }

        // Fin de Turno (Flecha Mirando a la Izquierda ⬅️)
        if ($asistencia && !empty($asistencia['fin_turno'])) {
            $hFin = date('H:i', strtotime($asistencia['fin_turno']));
            $timelineBlocks[] = [
                'type' => 'shift_end',
                'title' => 'Fin de Turno',
                'hora' => $hFin,
                'icon' => 'arrow-left-circle-fill',
                'color_class' => 'bg-danger text-white',
                'timestamp' => strtotime($asistencia['fin_turno'])
            ];
        }

        usort($timelineBlocks, function($a, $b) {
            return ($a['timestamp'] ?? 0) <=> ($b['timestamp'] ?? 0);
        });

        $resultTimeline[] = [
            'supervisor_id' => $supId,
            'nombre_completo' => $sup['nombre_completo'],
            'nombre_corto' => $shortName,
            'avatar' => $avatarPath,
            'partner' => $sup['nombre_partner'] ?? 'WIN',
            'estado_general' => $estadoGeneral,
            'sub_estado' => $subEstado,
            'es_licencia' => $esLicencia,
            'asistencia' => $asistencia,
            'eventos' => $eventos,
            'supervisiones' => $listItems,
            'timeline_blocks' => $timelineBlocks,
            'lluvias' => $lluvias,
            'total_supervisiones' => $totalSupsCount,
            'total_casos' => count($casosDia),
            // Escala de horas (2026-10-13): inicio y fin reales del turno en segundos (fin null = sigue en turno).
            'turno_ts' => $asistencia && !$esLicencia ? ['inicio' => strtotime($asistencia['inicio_turno']), 'fin' => $asistencia['fin_turno'] ? strtotime($asistencia['fin_turno']) : null] : null,
            'primera_accion' => $asistencia && !$esLicencia ? sgsPrimeraAccion($asistencia['inicio_turno'], $eventos, array_map(fn($x) => strtotime($x['fecha_registro']), $supervisiones),
                array_map(fn($x) => strtotime($x['inicio']), $casosDia)) : null
        ];
    }

    ob_clean();
    echo json_encode([
        'status' => 'success',
        'fecha' => $fechaSel,
        'ahora' => time(),
        'es_hoy' => $fechaSel === date('Y-m-d'),
        'puede_reabrir' => Auth::puede(Auth::PERM_TURNOS_REOPEN, $user),
        'ver_casos' => Auth::puede(Auth::PERM_CASOS_VT_VIEW, $user), // 2026-12-29: enlace «Abrir caso» en la ventana del bloque
        'supervisores' => $resultTimeline
    ]);
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Acción no permitida.']);
