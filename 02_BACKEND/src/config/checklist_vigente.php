<?php
// 02_BACKEND/src/config/checklist_vigente.php - Checklist vigente por cuadrilla (2026-12-17, pedido del usuario: no llenar la base).
// Cada cuadrilla (su técnico líder) tiene UNA fila por ítem con su último estado (tabla checklist_vigente). Al abrir el checklist
// sale marcado con ese estado y el supervisor cambia solo lo distinto. La supervisión guarda su registro corto
// (checklists_tecnicos) y en checklist_respuestas solo lo que no quedó conforme o lleva comentario o foto: las fallas son las
// observaciones, como antes. Cuando el supervisor valida el sustento del partner, el ítem vigente pasa a su estado bueno.
// SOAT, revisión técnica, extintor y brevete no van aquí: su estado sale de las fechas (vencimientos.php).
require_once __DIR__ . '/observation_records.php';

/** Estados que no requieren nada: el ítem está bien o el técnico no lo necesita. */
const SGS_CHECKLIST_CONFORMES = ['Bueno', 'Sí', 'No amerita'];
/** Estado bueno de cada falla al levantarla (secciones Bueno/Regular/Malo/No tiene y Sí/No/Para cambio/Mal estado). */
const SGS_CHECKLIST_LEVANTADO = ['Malo' => 'Bueno', 'No tiene' => 'Bueno', 'No' => 'Sí', 'Para cambio' => 'Sí', 'Mal estado' => 'Sí'];

function sgsChecklistConforme(string $estado): bool {
    return in_array($estado, SGS_CHECKLIST_CONFORMES, true);
}

/** Tabla aún no creada en la base (cambio 2026-12-17_01 sin aplicar): el checklist funciona como antes, sin el vigente. */
function sgsChecklistVigenteSinTabla(PDOException $e): bool {
    return ($e->errorInfo[0] ?? '') === '42S02';
}

/** Último estado de cada ítem de la cuadrilla: [criterio => ['estado', 'observacion', 'fecha']]. */
function sgsChecklistVigenteLeer(PDO $pdo, int $tecnicoId): array {
    if ($tecnicoId <= 0) return [];
    try {
        $st = $pdo->prepare('SELECT criterio, estado, observacion, fecha_actualizacion FROM checklist_vigente WHERE tecnico_id = :t');
        $st->execute([':t' => $tecnicoId]);
    } catch (PDOException $e) {
        if (sgsChecklistVigenteSinTabla($e)) return [];
        throw $e;
    }
    $items = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $fila) {
        $items[$fila['criterio']] = ['estado' => $fila['estado'], 'observacion' => $fila['observacion'], 'fecha' => $fila['fecha_actualizacion']];
    }
    return $items;
}

/** Actualiza el vigente de la cuadrilla en una sola consulta. $items = [criterio => [estado, observacion, foto]]. */
function sgsChecklistVigenteGuardar(PDO $pdo, int $tecnicoId, int $supervisionId, int $usuarioId, array $items): void {
    if ($tecnicoId <= 0 || !$items) return;
    $filas = []; $params = [];
    foreach (array_values(array_keys($items)) as $n => $criterio) {
        [$estado, $observacion, $foto] = $items[$criterio];
        $filas[] = "(:t{$n}, :c{$n}, :e{$n}, :o{$n}, :f{$n}, :s{$n}, :u{$n})";
        $params += [":t{$n}" => $tecnicoId, ":c{$n}" => $criterio, ":e{$n}" => $estado, ":o{$n}" => $observacion, ":f{$n}" => $foto,
            ":s{$n}" => $supervisionId ?: null, ":u{$n}" => $usuarioId ?: null];
    }
    try {
        $pdo->prepare('INSERT INTO checklist_vigente (tecnico_id, criterio, estado, observacion, foto_evidencia, supervision_id, actualizado_por) VALUES '
            . implode(',', $filas) . ' ON DUPLICATE KEY UPDATE estado = VALUES(estado), observacion = VALUES(observacion),
              foto_evidencia = VALUES(foto_evidencia), supervision_id = VALUES(supervision_id), actualizado_por = VALUES(actualizado_por)')
            ->execute($params);
    } catch (PDOException $e) {
        if (!sgsChecklistVigenteSinTabla($e)) throw $e;
    }
}

/** Sustento válido: las fallas de ese checklist pasan a su estado bueno, si ninguna supervisión posterior ya las cambió. */
function sgsChecklistVigenteLevantar(PDO $pdo, int $checklistId, int $supervisionId, int $usuarioId): void {
    $st = $pdo->prepare('SELECT tecnico1_id FROM supervisiones WHERE id = :id');
    $st->execute([':id' => $supervisionId]);
    $tecnicoId = (int)$st->fetchColumn();
    if ($tecnicoId <= 0) return;
    $fallas = $pdo->prepare('SELECT criterio, estado FROM checklist_respuestas WHERE checklist_id = :c AND ' . sgsChecklistFallaSql());
    $fallas->execute([':c' => $checklistId]);
    try {
        $upd = $pdo->prepare('UPDATE checklist_vigente SET estado = :e, observacion = NULL, actualizado_por = :u
            WHERE tecnico_id = :t AND criterio = :c AND supervision_id = :s');
        foreach ($fallas->fetchAll(PDO::FETCH_ASSOC) as $falla) {
            if (!isset(SGS_CHECKLIST_LEVANTADO[$falla['estado']])) continue;
            $upd->execute([':e' => SGS_CHECKLIST_LEVANTADO[$falla['estado']], ':u' => $usuarioId ?: null, ':t' => $tecnicoId, ':c' => $falla['criterio'], ':s' => $supervisionId]);
        }
    } catch (PDOException $e) {
        if (!sgsChecklistVigenteSinTabla($e)) throw $e;
    }
}
