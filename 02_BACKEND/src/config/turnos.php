<?php
// 02_BACKEND/src/config/turnos.php - Cierre automático de turnos olvidados.
// Regla (2026-10-08): un turno que el supervisor no finalizó se cierra a las 23:59 del día en que se abrió.
// Se ejecuta (1) como tarea periódica cuando alguien usa el sistema y (2) desde 07_SCRIPTS/cerrar_turnos.php
// programado a las 23:59. El cálculo de horas es el mismo del cierre manual (api/asistencia.php, action=end).

function sgsCerrarTurnosVencidos(PDO $pdo): int
{
    $pendientes = $pdo->query("SELECT id, supervisor_id, fecha, inicio_turno, observaciones FROM asistencia_supervisores
        WHERE fin_turno IS NULL AND (fecha < CURDATE() OR NOW() >= CONCAT(fecha, ' 23:59:00'))")->fetchAll(PDO::FETCH_ASSOC);
    $cerrados = 0;
    foreach ($pendientes as $a) {
        $cierre = $a['fecha'] . ' 23:59:00';
        $pdo->beginTransaction();
        try {
            // Caso VT iniciado y sin estado (2026-12-29): termina al cierre del turno; el caso sigue pendiente a su cargo
            $pdo->prepare("UPDATE casos_vt_atenciones SET fin = :c, resultado = 'Sin estado: el turno se cerró solo'
                WHERE supervisor_id = :s AND fin IS NULL AND inicio <= :c2")->execute([':c' => $cierre, ':c2' => $cierre, ':s' => $a['supervisor_id']]);
            // Pausas abiertas: terminan al cierre del turno
            $pdo->prepare("UPDATE asistencia_eventos SET fin_evento = :c, duracion_minutos = GREATEST(0, TIMESTAMPDIFF(MINUTE, inicio_evento, :c2))
                WHERE asistencia_id = :id AND fin_evento IS NULL")->execute([':c' => $cierre, ':c2' => $cierre, ':id' => $a['id']]);
            $st = $pdo->prepare("SELECT COALESCE(SUM(TIMESTAMPDIFF(MINUTE, inicio_evento, fin_evento)), 0) FROM asistencia_eventos WHERE asistencia_id = :id AND tipo_evento = 'almuerzo'");
            $st->execute([':id' => $a['id']]);
            $minAlmuerzo = (int)$st->fetchColumn();

            $total = max(0, (strtotime($cierre) - strtotime($a['inicio_turno'])) / 3600);
            $horasAlmuerzo = round($minAlmuerzo / 60, 2);
            if ($horasAlmuerzo < 0.5 && $total > 6) $horasAlmuerzo = 1.0;   // mismo criterio que el cierre manual
            $trabajadas = max(0, round($total - $horasAlmuerzo, 2));
            $extras = max(0, round($trabajadas - 8.0, 2));
            $nota = trim(($a['observaciones'] ?? '') . "\nCierre automático a las 23:59: el supervisor no finalizó su turno.");

            $upd = $pdo->prepare("UPDATE asistencia_supervisores SET fin_turno = :c, horas_trabajadas = :t, horas_almuerzo = :al, horas_extras = :ex,
                estado_turno = 'Fuera de turno', observaciones = :obs WHERE id = :id AND fin_turno IS NULL");
            $upd->execute([':c' => $cierre, ':t' => $trabajadas, ':al' => $horasAlmuerzo, ':ex' => $extras, ':obs' => $nota, ':id' => $a['id']]);
            $pdo->commit();
            if ($upd->rowCount()) {
                $cerrados++;
                win_log_error('audit_shift_autoclosed', 'Turno cerrado automáticamente a las 23:59', ['asistencia_id' => (int)$a['id'], 'target_id' => (int)$a['supervisor_id'], 'fecha' => $a['fecha']]);
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            win_log_error('shift_autoclose_error', $e->getMessage(), ['asistencia_id' => (int)$a['id']]);
        }
    }
    return $cerrados;
}

/**
 * Primera acción del turno (2026-10-08): la primera supervisión, reunión, capacitación, trabajo remoto o trabajo de
 * campo que el supervisor registra después de iniciar el turno. El almuerzo no cuenta como acción.
 * $eventos: filas de asistencia_eventos; $iniciosSupervision: timestamps de inicio de sus supervisiones del día;
 * $iniciosCaso (2026-12-29): timestamps de cuando inició casos VT.
 * Devuelve ['tipo' => 'Supervisión', 'hora' => '08:42', 'minutos' => 27] o null si todavía no hay ninguna.
 */
function sgsPrimeraAccion(string $inicioTurno, array $eventos, array $iniciosSupervision, array $iniciosCaso = []): ?array
{
    $tInicio = strtotime($inicioTurno);
    $nombres = ['reunion' => 'Reunión', 'capacitacion' => 'Capacitación', 'remoto' => 'Trabajo remoto', 'campo' => 'Trabajo de campo'];
    $candidatas = [];
    foreach ($iniciosSupervision as $t) {
        if ($t && $t >= $tInicio) $candidatas[] = [(int)$t, 'Supervisión'];
    }
    foreach ($iniciosCaso as $t) {
        if ($t && $t >= $tInicio) $candidatas[] = [(int)$t, 'Caso VT'];
    }
    foreach ($eventos as $e) {
        $t = strtotime((string)($e['inicio_evento'] ?? ''));
        if ($t && $t >= $tInicio && isset($nombres[$e['tipo_evento'] ?? ''])) $candidatas[] = [$t, $nombres[$e['tipo_evento']]];
    }
    if (!$candidatas) return null;
    usort($candidatas, fn($a, $b) => $a[0] <=> $b[0]);
    [$t, $tipo] = $candidatas[0];
    return ['tipo' => $tipo, 'hora' => date('H:i', $t), 'minutos' => (int)floor(($t - $tInicio) / 60)];
}

/** Turno abierto de hoy del supervisor (id, estado_turno), o null. */
function sgsTurnoAbiertoHoy(PDO $pdo, int $supervisorId): ?array
{
    $st = $pdo->prepare('SELECT id, estado_turno FROM asistencia_supervisores
        WHERE supervisor_id = :s AND fecha = CURRENT_DATE() AND fin_turno IS NULL ORDER BY id DESC LIMIT 1');
    $st->execute([':s' => $supervisorId]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Termina la actividad abierta del turno (almuerzo, reunión, remoto…) y lo deja "En turno". */
function sgsTerminarActividad(PDO $pdo, int $asistenciaId): void
{
    $pdo->prepare('UPDATE asistencia_eventos SET fin_evento = NOW(), duracion_minutos = TIMESTAMPDIFF(MINUTE, inicio_evento, NOW())
        WHERE asistencia_id = :a AND fin_evento IS NULL')->execute([':a' => $asistenciaId]);
    $pdo->prepare("UPDATE asistencia_supervisores SET estado_turno = 'En turno' WHERE id = :a")->execute([':a' => $asistenciaId]);
}

/** Inicia una actividad (cierra la que estuviera abierta) y cambia el estado del turno. Devuelve el estado nuevo. */
function sgsIniciarActividad(PDO $pdo, int $asistenciaId, string $tipo, string $nota = '', ?string $lat = null, ?string $lng = null): string
{
    sgsTerminarActividad($pdo, $asistenciaId);
    $pdo->prepare('INSERT INTO asistencia_eventos (asistencia_id, tipo_evento, inicio_evento, nota, latitud, longitud) VALUES (:a, :t, NOW(), :n, :lat, :lng)')
        ->execute([':a' => $asistenciaId, ':t' => $tipo, ':n' => $nota, ':lat' => $lat, ':lng' => $lng]);
    $estado = ['almuerzo' => 'En almuerzo', 'reunion' => 'En reunión', 'capacitacion' => 'En capacitación', 'remoto' => 'En remoto'][$tipo] ?? 'En turno';
    $pdo->prepare('UPDATE asistencia_supervisores SET estado_turno = :e WHERE id = :a')->execute([':e' => $estado, ':a' => $asistenciaId]);
    return $estado;
}

/**
 * Actividad abierta del turno (2026-10-20): ['tipo_evento', 'nota', 'nombre'] o null. Mientras haya una abierta no se
 * inicia otra: primero se termina ("Reanudar turno").
 */
function sgsActividadAbierta(PDO $pdo, int $asistenciaId): ?array
{
    $st = $pdo->prepare('SELECT tipo_evento, nota FROM asistencia_eventos WHERE asistencia_id = :a AND fin_evento IS NULL ORDER BY id DESC LIMIT 1');
    $st->execute([':a' => $asistenciaId]);
    $a = $st->fetch(PDO::FETCH_ASSOC);
    if (!$a) return null;
    $a['nombre'] = (['almuerzo' => 'almuerzo', 'reunion' => 'reunión', 'capacitacion' => 'capacitación', 'remoto' => 'trabajo remoto', 'campo' => 'trabajo de campo'][$a['tipo_evento']] ?? 'actividad');
    return $a;
}
