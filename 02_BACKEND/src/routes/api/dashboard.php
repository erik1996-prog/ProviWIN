<?php
// 02_BACKEND/src/routes/api/dashboard.php - API REST para Monitoreo en Tiempo Real, Calendario y Matriz Mensual
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/database.php';

Auth::requireLogin();
$action = $_GET['action'] ?? '';
// 2026-11-10: la Línea de tiempo usa el monitoreo en tiempo real: le basta su propio permiso, sin el del Dashboard.
if (!Auth::can(Auth::PERM_DASHBOARD_VIEW) && !($action === 'monitoreo_realtime' && Auth::can(Auth::PERM_TIMELINE_VIEW))) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'No tiene permiso para ver esta información.']);
    exit;
}
$user = Auth::getLoggedInUser();
$pdo = Database::getConnection();

// 1. Monitoreo en Tiempo Real (Estado actual de cada supervisor hoy)
if ($action === 'monitoreo_realtime') {
    // La interfaz consume solo los contadores. Una agregación evita enviar toda
    // la plantilla y elimina el conteo correlacionado por supervisor en cada poll.
    // Estados reales del turno abierto de hoy (2026-10-08: antes se contaba "En break", que no se usa, y quien
    // estaba en almuerzo, reunión o capacitación salía como "Fuera de turno").
    $abierto = "a.id IS NOT NULL AND a.fin_turno IS NULL";
    $summaryRow = $pdo->query("
        SELECT COUNT(*) total_supervisores,
               SUM(CASE WHEN $abierto AND a.estado_turno = 'En turno' THEN 1 ELSE 0 END) en_turno,
               SUM(CASE WHEN $abierto AND a.estado_turno IN ('En almuerzo', 'En break') THEN 1 ELSE 0 END) en_break,
               SUM(CASE WHEN $abierto AND a.estado_turno IN ('En reunión', 'En capacitación', 'En remoto') THEN 1 ELSE 0 END) en_capacitacion,
               SUM(CASE WHEN NOT ($abierto) OR a.estado_turno NOT IN ('En turno', 'En almuerzo', 'En break', 'En reunión', 'En capacitación', 'En remoto') THEN 1 ELSE 0 END) fuera_turno
        FROM usuarios u
        LEFT JOIN partners p ON p.id=u.partner_id
        LEFT JOIN asistencia_supervisores a ON u.id=a.supervisor_id AND a.fecha=CURRENT_DATE()
        WHERE u.rol='Supervisor' AND u.activo=1 AND " . sgsDirectStaffSql() . sgsSoloSupervisoresVisiblesSql($user, $pdo) . "
    ")->fetch() ?: [];
    $resumen = [
        'en_turno' => (int)($summaryRow['en_turno'] ?? 0),
        'fuera_turno' => (int)($summaryRow['fuera_turno'] ?? 0),
        'en_capacitacion' => (int)($summaryRow['en_capacitacion'] ?? 0),
        'en_break' => (int)($summaryRow['en_break'] ?? 0),
        'total_supervisores' => (int)($summaryRow['total_supervisores'] ?? 0),
    ];

    echo json_encode([
        'status' => 'success',
        'resumen' => $resumen
    ]);
    exit;
}

/**
 * Período del Dashboard (filtro general): rango fecha_inicio/fecha_fin (Y-m-d) o, si no viene, mes/anio.
 * @return array{0:DateTimeImmutable,1:DateTimeImmutable} inicio y fin (inclusive)
 */
function sgsDashboardPeriodo(): array {
    $valida = static fn($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false;
    if ($valida($_GET['fecha_inicio'] ?? null) && $valida($_GET['fecha_fin'] ?? null)) {
        $ini = new DateTimeImmutable($_GET['fecha_inicio']); $fin = new DateTimeImmutable($_GET['fecha_fin']);
        return $ini <= $fin ? [$ini, $fin] : [$fin, $ini];
    }
    $mes = max(1, min(12, intval($_GET['mes'] ?? date('m'))));
    $anio = max(2020, min(2100, intval($_GET['anio'] ?? date('Y'))));
    $ini = new DateTimeImmutable(sprintf('%04d-%02d-01', $anio, $mes));
    return [$ini, $ini->modify('last day of this month')];
}

// 2. Matriz de supervisiones finalizadas por día y supervisor (período del filtro general, máx. 62 días)
/** Zona del filtro general (2026-10-11; 2026-10-27 zona = departamento o NORTE CHICO): solo zonas de operación; vacío = todas. */
function sgsDashboardDepartamento(): string {
    $dep = mb_strtoupper(trim((string)($_GET['departamento'] ?? '')), 'UTF-8');
    return in_array($dep, sgsOperationalDepartments(), true) ? $dep : '';
}
/** Deja solo a los supervisores que trabajan ese departamento (zona base o adicional; "todas las zonas" siempre entra). */
function sgsSupervisoresDelDepartamento(array $supervisores, string $dep): array {
    if ($dep === '') return $supervisores;
    $datos = sgsPrecargarUsuarios(array_column($supervisores, 'id'));
    return array_values(array_filter($supervisores, static function ($s) use ($dep, $datos) {
        $zonas = $datos[(int)$s['id']]['zonas'];
        return $zonas === null || in_array($dep, $zonas, true);
    }));
}

if ($action === 'matriz_mensual') {
    [$ini, $fin] = sgsDashboardPeriodo();
    if ($ini->diff($fin)->days + 1 > 62) {
        echo json_encode(['status' => 'error', 'message' => 'La matriz diaria muestra hasta 62 días. Elija un mes o un rango más corto.']);
        exit;
    }
    $supervisorFiltro = max(0, intval($_GET['supervisor_id'] ?? 0));
    $diasEsp = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
    $columnasDias = [];
    for ($d = $ini; $d <= $fin; $d = $d->modify('+1 day')) {
        $columnasDias[] = ['dia_num' => $d->format('Y-m-d'), 'fecha' => $d->format('Y-m-d'),
            'etiqueta' => $diasEsp[(int)$d->format('w')] . ' ' . $d->format('d') . ($ini->format('m') !== $fin->format('m') ? '/' . $d->format('m') : '')];
    }
    $sqlSup = "SELECT u.id, u.nombre_completo, u.dni FROM usuarios u LEFT JOIN partners p ON p.id = u.partner_id
        WHERE u.rol = 'Supervisor' AND u.activo = 1 AND " . sgsDirectStaffSql() . ($supervisorFiltro ? ' AND u.id = :sid' : '') . " ORDER BY u.nombre_completo ASC";
    $stmtSups = $pdo->prepare($sqlSup);
    $stmtSups->execute($supervisorFiltro ? [':sid' => $supervisorFiltro] : []);
    $depFiltro = sgsDashboardDepartamento();
    $supervisores = sgsSupervisoresVisibles($user, sgsSupervisoresDelDepartamento($stmtSups->fetchAll(), $depFiltro));

    // Líder con zonas o área propias (2026-10-28): solo cuenta las supervisiones de su entorno.
    $alcParams = [];
    $alcance = sgsAlcanceSupervisionSql($user, 'supervisiones', $alcParams);
    $stmtCounts = $pdo->prepare("SELECT supervisor_id, DATE(fecha_registro) AS dia, COUNT(*) AS total FROM supervisiones
        WHERE estado_supervision = 'Finalizada' AND fecha_registro >= :inicio AND fecha_registro < :fin AND {$alcance}" . ($depFiltro !== '' ? ' AND ' . sgsZonaSql('supervisiones') . ' = :dep' : '') . "
        GROUP BY supervisor_id, DATE(fecha_registro)");
    $stmtCounts->execute([':inicio' => $ini->format('Y-m-d'), ':fin' => $fin->modify('+1 day')->format('Y-m-d')] + $alcParams + ($depFiltro !== '' ? [':dep' => $depFiltro] : []));
    $matrizData = [];
    foreach ($stmtCounts->fetchAll() as $row) $matrizData[$row['supervisor_id']][$row['dia']] = (int)$row['total'];

    $filasMatriz = [];
    foreach ($supervisores as $sup) {
        $conteo = []; $total = 0;
        foreach ($columnasDias as $c) { $n = $matrizData[$sup['id']][$c['fecha']] ?? 0; $conteo[$c['fecha']] = $n; $total += $n; }
        $filasMatriz[] = ['supervisor_id' => $sup['id'], 'nombre_completo' => $sup['nombre_completo'], 'dni' => $sup['dni'], 'conteo_dias' => $conteo, 'total_mes' => $total];
    }
    echo json_encode(['status' => 'success', 'fecha_inicio' => $ini->format('Y-m-d'), 'fecha_fin' => $fin->format('Y-m-d'),
        'dias_mes' => $columnasDias, 'filas' => $filasMatriz], JSON_UNESCAPED_UNICODE);
    exit;
}

// 3. Cumplimiento de partners: los supervisores de contratas solo se evalúan por tiempo de respuesta.
// Regla: una orden asignada debe atenderse dentro de 24 h; si no, queda bloqueada (incumplimiento).
// 3. Meta de productividad mensual del personal directo.
//    Meta: SGS_META_SUPERVISIONES_DIA supervisiones finalizadas por día.
//    a) Por días laborables: lunes a sábado transcurridos del mes + domingos en que el supervisor trabajó.
//    b) Por días trabajados: días con turno iniciado (incluye domingos trabajados).
//    (2026-11-13, pedido del usuario) No cuentan ni le afectan: los días en que registró trabajo remoto (ni el día ni sus
//    supervisiones, como si no hubiera salido a campo) ni sus vacaciones y licencias aprobadas (se descuentan de la meta).
if ($action === 'productividad_mensual') {
    [$inicio, $finMes] = sgsDashboardPeriodo();
    $supervisorFiltro = max(0, intval($_GET['supervisor_id'] ?? 0));
    $meta = SGS_META_SUPERVISIONES_DIA;
    $hoy = new DateTimeImmutable('today');
    $corte = $finMes < $hoy ? $finMes : $hoy;            // período en curso: hasta hoy
    $habilesTranscurridos = 0; $habilesMes = 0;
    for ($d = $inicio; $d <= $finMes; $d = $d->modify('+1 day')) {
        if ($d->format('w') === '0') continue;            // domingo
        $habilesMes++;
        if ($d <= $corte) $habilesTranscurridos++;
    }

    $stmtLista = $pdo->prepare("SELECT u.id, u.nombre_completo FROM usuarios u LEFT JOIN partners p ON p.id = u.partner_id
        WHERE u.rol = 'Supervisor' AND u.activo = 1 AND " . sgsDirectStaffSql() . ($supervisorFiltro ? ' AND u.id = :sid' : '') . " ORDER BY u.nombre_completo");
    $stmtLista->execute($supervisorFiltro ? [':sid' => $supervisorFiltro] : []);
    $depFiltro = sgsDashboardDepartamento();
    // Competencia sana (2026-11-26, pedido del usuario): el supervisor ve a todos los de su grupo (Lima, con Callao y Norte Chico,
    // o Provincia) con su avance, meta y porcentaje. Es la única pantalla donde ve a otros; el resto lo ve como siempre.
    $esSupervisor = ($user['rol'] ?? '') === Auth::ROLE_SUPERVISOR;
    $lista = sgsSupervisoresDelDepartamento($stmtLista->fetchAll(), $depFiltro);
    if ($esSupervisor) {
        sgsPrecargarUsuarios(array_merge([(int)$user['id']], array_map(static fn($x) => (int)$x['id'], $lista)));
        $miGrupo = sgsGrupoMeta((int)$user['id']);
        $supervisores = array_values(array_filter($lista, static fn($x) => sgsGrupoMeta((int)$x['id']) === $miGrupo));
    } else {
        $supervisores = sgsSupervisoresVisibles($user, $lista);
    }
    $rango = [':ini' => $inicio->format('Y-m-d'), ':fin' => $finMes->modify('+1 day')->format('Y-m-d')];
    $alcParams = [];
    $alcance = $esSupervisor ? '1=1' : sgsAlcanceSupervisionSql($user, 'supervisiones', $alcParams); // líder: solo su entorno (2026-10-28)
    $diaRemoto = "EXISTS (SELECT 1 FROM asistencia_eventos re WHERE re.asistencia_id = %s AND re.tipo_evento = 'remoto')";
    $stmtSup = $pdo->prepare("SELECT supervisor_id, COUNT(*) total FROM supervisiones
        WHERE estado_supervision = 'Finalizada' AND fecha_registro >= :ini AND fecha_registro < :fin AND {$alcance}
          AND NOT EXISTS (SELECT 1 FROM asistencia_supervisores ra WHERE ra.supervisor_id = supervisiones.supervisor_id
              AND ra.fecha = DATE(supervisiones.fecha_registro) AND " . sprintf($diaRemoto, 'ra.id') . ")" . ($depFiltro !== '' ? ' AND ' . sgsZonaSql('supervisiones') . ' = :dep' : '') . " GROUP BY supervisor_id");
    $stmtSup->execute($rango + $alcParams + ($depFiltro !== '' ? [':dep' => $depFiltro] : []));
    $finalizadas = $stmtSup->fetchAll(PDO::FETCH_KEY_PAIR);
    $stmtDias = $pdo->prepare("SELECT supervisor_id, COUNT(DISTINCT fecha) dias, COUNT(DISTINCT CASE WHEN DAYOFWEEK(fecha) = 1 THEN fecha END) domingos
        FROM asistencia_supervisores WHERE fecha >= :ini AND fecha < :fin AND inicio_turno IS NOT NULL
          AND NOT " . sprintf($diaRemoto, 'asistencia_supervisores.id') . " GROUP BY supervisor_id");
    $stmtDias->execute($rango);
    $dias = [];
    foreach ($stmtDias->fetchAll() as $row) $dias[(int)$row['supervisor_id']] = $row;
    // Días laborables (lunes a sábado, hasta hoy) que no se le exigen: remotos y vacaciones o licencias aprobadas.
    $sinMeta = [];
    $hasta = $corte->format('Y-m-d');
    $stmtRem = $pdo->prepare("SELECT supervisor_id, fecha FROM asistencia_supervisores WHERE fecha >= :ini AND fecha <= :hasta
        AND DAYOFWEEK(fecha) <> 1 AND inicio_turno IS NOT NULL AND " . sprintf($diaRemoto, 'asistencia_supervisores.id'));
    $stmtRem->execute([':ini' => $rango[':ini'], ':hasta' => $hasta]);
    foreach ($stmtRem->fetchAll() as $row) $sinMeta[(int)$row['supervisor_id']]['remoto'][$row['fecha']] = true;
    $stmtAus = $pdo->prepare("SELECT supervisor_id, fecha_inicio, fecha_fin FROM ausencias_supervisores
        WHERE estado = 'Aprobada' AND fecha_inicio <= :hasta AND fecha_fin >= :ini");
    $stmtAus->execute([':ini' => $rango[':ini'], ':hasta' => $hasta]);
    foreach ($stmtAus->fetchAll() as $row) {
        $d = max($inicio, new DateTimeImmutable($row['fecha_inicio']));
        $ultimo = min($corte, new DateTimeImmutable($row['fecha_fin']));
        for (; $d <= $ultimo; $d = $d->modify('+1 day')) {
            if ($d->format('w') !== '0') $sinMeta[(int)$row['supervisor_id']]['ausencia'][$d->format('Y-m-d')] = true;
        }
    }

    $filas = []; $totSup = 0; $totDias = 0; $cumplen = 0; $conTurnos = 0;
    foreach ($supervisores as $s) {
        $id = (int)$s['id'];
        $n = (int)($finalizadas[$id] ?? 0);
        $diasTrab = (int)($dias[$id]['dias'] ?? 0);
        $domingos = (int)($dias[$id]['domingos'] ?? 0);
        $promedio = $diasTrab > 0 ? round($n / $diasTrab, 2) : null;
        $remotos = $sinMeta[$id]['remoto'] ?? [];
        $ausente = array_diff_key($sinMeta[$id]['ausencia'] ?? [], $remotos); // un día no se descuenta dos veces
        $metaFecha = round($meta * max(0, $habilesTranscurridos - count($remotos) - count($ausente) + $domingos), 1);
        $avance = $metaFecha > 0 ? (int)round($n / $metaFecha * 100) : null;
        $estado = $promedio === null ? 'sin_turnos' : ($promedio >= $meta ? 'cumple' : ($promedio >= $meta * 0.8 ? 'cerca' : 'bajo'));
        if ($estado === 'cumple') $cumplen++;
        if ($diasTrab > 0) $conTurnos++;
        $totSup += $n; $totDias += $diasTrab;
        $filas[] = ['supervisor_id' => $id, 'nombre' => $s['nombre_completo'], 'finalizadas' => $n, 'dias_trabajados' => $diasTrab,
            'domingos_trabajados' => $domingos, 'dias_remotos' => count($remotos), 'dias_ausencia' => count($ausente), 'promedio_dia_trabajado' => $promedio, 'meta_a_la_fecha' => $metaFecha,
            'avance_pct' => $avance, 'estado' => $estado];
    }
    usort($filas, static fn($a, $b) => [$b['promedio_dia_trabajado'] ?? -1, $b['finalizadas']] <=> [$a['promedio_dia_trabajado'] ?? -1, $a['finalizadas']]);
    echo json_encode(['status' => 'success', 'data' => [
        'fecha_inicio' => $inicio->format('Y-m-d'), 'fecha_fin' => $finMes->format('Y-m-d'), 'meta_diaria' => $meta,
        'dias_habiles_mes' => $habilesMes, 'dias_habiles_transcurridos' => $habilesTranscurridos,
        'resumen' => ['promedio_equipo' => $totDias > 0 ? round($totSup / $totDias, 2) : null, 'finalizadas' => $totSup,
            'supervisores' => count($filas), 'con_turnos' => $conTurnos, 'cumplen' => $cumplen],
        'supervisores' => $filas,
    ]], JSON_UNESCAPED_UNICODE);
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Acción de dashboard no válida.']);
