<?php
// Checklist (2026-11-30, pedido del usuario): un criterio es observación SOLO si salió mal. Un checklist que pasa bien queda en
// su supervisión y no entra a Observaciones. Estados de falla de cada sección (Bueno/Regular/Malo/No tiene, Sí/No/Para cambio, Sí/No/Mal estado).
const SGS_CHECKLIST_FALLAS = ['Malo', 'No tiene', 'No', 'Para cambio', 'Mal estado'];
/** Condición SQL: el criterio del checklist salió mal ($alias = alias de checklist_respuestas, o vacío). */
function sgsChecklistFallaSql(string $alias = ''): string {
    return ($alias !== '' ? $alias . '.' : '') . "estado IN ('" . implode("','", SGS_CHECKLIST_FALLAS) . "')";
}

/** ¿El partner existe, está activo y tiene al menos un usuario habilitado con acceso al sistema? */
function sgsPartnerHabilitadoObservaciones(PDO $pdo, int $partnerId, bool $fresh = false): bool {
    if ($partnerId <= 0) return false;
    static $cache = [];
    if (!$fresh && array_key_exists($partnerId, $cache)) return $cache[$partnerId];
    $st = $pdo->prepare("
        SELECT 1
        FROM partners p
        WHERE p.id = :pid
          AND p.estado = 1
          AND EXISTS (
              SELECT 1
              FROM usuarios u
              WHERE u.partner_id = p.id
                AND u.activo = 1
                AND COALESCE(u.por_activar, 0) = 0
                AND TRIM(COALESCE(u.usuario, '')) <> ''
          )
        LIMIT 1
    ");
    $st->execute([':pid' => $partnerId]);
    return $cache[$partnerId] = (bool)$st->fetchColumn();
}

function observationRegisterFilters(array $source): array {
    return [
        'partner_id' => max(0, (int)($source['partner_id'] ?? 0)),
        'cuadrilla' => trim((string)($source['cuadrilla'] ?? '')),
        'departamento' => trim((string)($source['departamento'] ?? '')),
        'codigo' => mb_substr(trim((string)($source['codigo'] ?? '')), 0, 60),
        // «Buscar por» (2026-12-08, como en Supervisiones): pedido = código de pedido o ticket; orden = número de orden; supervision = código SUP.
        'buscar_por' => in_array((string)($source['buscar_por'] ?? ''), ['orden', 'supervision'], true) ? (string)$source['buscar_por'] : 'pedido',
        'fecha_desde' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($source['fecha_desde'] ?? '')) ? $source['fecha_desde'] : '',
        'fecha_hasta' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($source['fecha_hasta'] ?? '')) ? $source['fecha_hasta'] : ''
        ,'tipo_registro' => in_array((string)($source['tipo_registro'] ?? ''), ['Checklist','Campo','Hallazgo'], true) ? (string)$source['tipo_registro'] : ''
        ,'supervision_id' => max(0, (int)($source['supervision_id'] ?? 0))
        ,'estado' => in_array((string)($source['estado'] ?? ''), ['Pendiente','En revisión','Validado','Penalizado','Reabierto','Anulada'], true) ? (string)$source['estado'] : ''
    ];
}

function observationRegisterScope(array $user): array {
    // Gestión (administrador, gerente, coordinador) ve todo; el resto, solo su alcance.
    $effectiveRole = (string)($user['rol'] ?? '');
    if (in_array($effectiveRole, [Auth::ROLE_ADMINISTRADOR, Auth::ROLE_GERENTE, Auth::ROLE_COORDINADOR], true)) {
        // Líder con zonas o área propias (2026-10-27; 2026-10-28 también el área): solo las observaciones de su entorno
        if (sgsAlcanceLimitado($user)) {
            $params = [];
            return [' AND ' . sgsAlcanceSupervisionSql($user, 'registros', $params, ':scope_alc'), $params];
        }
        return ['', []];
    }
    if (($user['rol'] ?? '') === Auth::ROLE_JEFE_OPERACIONES && !empty($user['partner_id'])) {
        // Jefe de operaciones (2026-10-12): todas las observaciones de su partner, en todas sus zonas.
        return [' AND registros.partner_id=:scope_partner', [':scope_partner' => (int)$user['partner_id']]];
    }
    if (empty($user['is_win_directo']) && !empty($user['partner_id'])) {
        // Regla de negocio (2026-10-04): el usuario de un partner ve las observaciones de SU partner
        // y de SU zona (departamento base + accesos adicionales), no solo las de sus órdenes.
        $params = [':scope_partner'=>(int)$user['partner_id']];
        $zone = sgsZoneSql(sgsZonaSql('registros'), (int)$user['id'], $params, ':scope_zona'); // zona: departamento o NORTE CHICO
        // 2026-10-28: y de su área de trabajo (Instalaciones o VT), si tiene una.
        return [' AND registros.partner_id=:scope_partner AND ' . $zone . ' AND ' . sgsAreaSql('registros', (int)$user['id']), $params];
    }
    return [' AND registros.creado_por=:scope_creator', [':scope_creator'=>(int)$user['id']]];
}

function observationRecordsBaseQuery(array $user, array $filters): array {
    $sql = "SELECT registros.* FROM (
      SELECT o.id registro_id,o.id observacion_id,'Hallazgo' tipo_registro,s.id supervision_id,s.supervisor_id,s.asignado_por,o.creado_por,
        s.codigo_supervision,s.ticket_codigo,s.tecnico1_nombre cuadrilla,
        s.tecnico1_nombre,s.tecnico1_dni,s.tecnico2_nombre,s.tecnico2_dni,
        s.departamento,s.provincia,s.distrito,
        p.id partner_id,p.nombre_partner,u.nombre_completo supervisor_nombre,o.fecha_registro,
        COALESCE(sub.descripcion_subopcion,c.nombre_categoria,'Observación registrada') titulo,
        o.detalle_observacion comentario,o.gravedad estado_item,o.foto_1,o.foto_comentario_1,o.foto_2,o.foto_comentario_2,o.foto_3,o.foto_comentario_3,
        o.fecha_limite_respuesta,o.estado_respuesta,o.respuesta_partner,o.fecha_respuesta_partner,o.respondido_por_partner,ur.nombre_completo respondido_por_nombre,
        o.descargo_foto_1,o.descargo_comentario_1,o.descargo_foto_2,o.descargo_comentario_2,o.descargo_foto_3,o.descargo_comentario_3,o.sustentacion_evaluacion,o.fecha_evaluacion,
        NULL comentario_general,NULL firma_supervisor,s.clasificacion_supervision,
        COALESCE(o.anulado, 0) anulado,o.anulado_motivo,o.anulado_por,o.anulado_en,uanul.nombre_completo anulado_por_nombre,o.penalidad_motivo,
        s.pedido_codigo,s.numero_orden,c.nombre_categoria motivo,sub.descripcion_subopcion submotivo
      FROM observaciones_supervision o JOIN supervisiones s ON s.id=o.supervision_id
      LEFT JOIN partners p ON p.id=s.partner_id LEFT JOIN usuarios u ON u.id=s.supervisor_id LEFT JOIN usuarios ur ON ur.id=o.respondido_por_partner
      LEFT JOIN usuarios uanul ON uanul.id=o.anulado_por
      LEFT JOIN categorias_observacion c ON c.id=o.categoria_id LEFT JOIN subopciones_observacion sub ON sub.id=o.subopcion_id
      UNION ALL
      SELECT cr.id,NULL,'Checklist',s.id,s.supervisor_id,s.asignado_por,ct.supervisor_id,s.codigo_supervision,s.ticket_codigo,COALESCE(NULLIF(ct.tecnico_nombre,''),s.tecnico1_nombre),
        COALESCE(NULLIF(ct.tecnico_nombre,''),s.tecnico1_nombre) tecnico1_nombre,
        COALESCE(NULLIF(ct.tecnico_dni,''),s.tecnico1_dni) tecnico1_dni,
        s.tecnico2_nombre,s.tecnico2_dni,
        s.departamento,s.provincia,s.distrito,p.id,p.nombre_partner,u.nombre_completo,ct.fecha_registro,
        cr.criterio,COALESCE(cr.observacion,''),cr.estado,cr.foto_evidencia,NULL,NULL,NULL,NULL,NULL,
        COALESCE(ct.fecha_limite_respuesta, CASE WEEKDAY(ct.fecha_registro)
          WHEN 0 THEN DATE_ADD(ct.fecha_registro, INTERVAL 3 DAY)
          WHEN 1 THEN DATE_ADD(ct.fecha_registro, INTERVAL 3 DAY)
          WHEN 2 THEN DATE_ADD(ct.fecha_registro, INTERVAL 3 DAY)
          WHEN 3 THEN DATE_ADD(ct.fecha_registro, INTERVAL 4 DAY)
          WHEN 4 THEN DATE_ADD(ct.fecha_registro, INTERVAL 4 DAY)
          WHEN 5 THEN DATE_ADD(ct.fecha_registro, INTERVAL 4 DAY)
          ELSE DATE_ADD(ct.fecha_registro, INTERVAL 3 DAY)
        END),ct.estado_respuesta,ct.respuesta_general_partner,ct.fecha_respuesta_partner,ct.respondido_por_partner,ur.nombre_completo,cr.descargo_foto,cr.descargo_comentario,NULL,NULL,NULL,NULL,ct.sustentacion_evaluacion,ct.fecha_evaluacion,ct.observacion_general,ct.firma_supervisor,s.clasificacion_supervision,
        COALESCE(ct.anulado, 0),ct.anulado_motivo,ct.anulado_por,ct.anulado_en,uanul.nombre_completo,NULL penalidad_motivo,
        s.pedido_codigo,s.numero_orden,'Checklist técnico',cr.criterio
      FROM checklist_respuestas cr JOIN checklists_tecnicos ct ON ct.id=cr.checklist_id JOIN supervisiones s ON s.id=ct.supervision_id
      LEFT JOIN partners p ON p.id=s.partner_id LEFT JOIN usuarios u ON u.id=ct.supervisor_id LEFT JOIN usuarios ur ON ur.id=ct.respondido_por_partner
      LEFT JOIN usuarios uanul ON uanul.id=ct.anulado_por
      WHERE " . sgsChecklistFallaSql('cr') . "
    ) registros WHERE 1=1";
    [$scopeSql,$params] = observationRegisterScope($user);
    $sql .= $scopeSql;
    if ($filters['partner_id']) { $sql.=' AND registros.partner_id=:partner_id'; $params[':partner_id']=$filters['partner_id']; }
    if ($filters['cuadrilla']!=='') { $sql.=' AND registros.cuadrilla=:cuadrilla'; $params[':cuadrilla']=$filters['cuadrilla']; }
    if ($filters['departamento']!=='') { $sql.=' AND registros.departamento=:departamento'; $params[':departamento']=$filters['departamento']; }
    if ($filters['codigo']!=='') {
        // PDO usa prepares nativos: cada aparición necesita su propio marcador.
        // Reutilizar :codigo en ambos LIKE produce HY093 al aplicar el filtro.
        // 2026-12-08 (pedido del usuario): como en Supervisiones, se elige «Buscar por» (pedido o ticket, número de orden o código SUP).
        $searchCode='%'.addcslashes($filters['codigo'],'%_\\').'%';
        if ($filters['buscar_por']==='orden') {
            $sql.=' AND registros.numero_orden LIKE :codigo_orden'; $params[':codigo_orden']=$searchCode;
        } elseif ($filters['buscar_por']==='supervision') {
            $sql.=' AND registros.codigo_supervision LIKE :codigo_supervision'; $params[':codigo_supervision']=$searchCode;
        } else {
            $sql.=' AND (registros.ticket_codigo LIKE :codigo_ticket OR registros.pedido_codigo LIKE :codigo_pedido)';
            $params[':codigo_ticket']=$searchCode; $params[':codigo_pedido']=$searchCode;
        }
    }
    if ($filters['fecha_desde']!=='') { $sql.=' AND registros.fecha_registro>=:fecha_desde'; $params[':fecha_desde']=$filters['fecha_desde']; }
    if ($filters['fecha_hasta']!=='') { $sql.=' AND registros.fecha_registro<DATE_ADD(:fecha_hasta, INTERVAL 1 DAY)'; $params[':fecha_hasta']=$filters['fecha_hasta']; }
    if ($filters['tipo_registro']==='Campo') {
        $sql.=" AND registros.tipo_registro = 'Hallazgo'";
    } elseif ($filters['tipo_registro']!=='') {
        $sql.=' AND registros.tipo_registro=:tipo_registro';
        $params[':tipo_registro']=$filters['tipo_registro'];
    }
    if ($filters['supervision_id']) { $sql.=' AND registros.supervision_id=:supervision_id'; $params[':supervision_id']=$filters['supervision_id']; }

    // Anuladas (2026-11-25, pedido del usuario): desaparecen de la bandeja del supervisor y del partner. Solo quien puede eliminar
    // observaciones (el administrador) las ve, con el estado «Anulada».
    if (!Auth::puede(Auth::PERM_OBSERVATION_DELETE, $user)) {
        $sql .= ' AND registros.anulado = 0';
    } else {
        if (($filters['estado'] ?? '') === 'Anulada') {
            $sql .= ' AND registros.anulado = 1';
        } elseif (($filters['estado'] ?? '') !== '') {
            $sql .= ' AND registros.anulado = 0';
        }
    }

    if (($filters['estado'] ?? '') !== '' && ($filters['estado'] ?? '') !== 'Anulada') {
        $stateMap = [
            'Pendiente' => ['Pendiente'],
            'En revisión' => ['En revisión'],
            'Validado' => ['Validado','Levantamiento validado','Apelación Aprobada','No penalizado'],
            'Penalizado' => ['Penalizado','Levantamiento rechazado','Penalidad Directa','Apelación Rechazada'],
            'Reabierto' => ['Reabierto'],
        ];
        $stateValues = $stateMap[$filters['estado']] ?? [];
        if ($stateValues) {
            $stateParams = [];
            foreach ($stateValues as $index => $stateValue) {
                $key = ':estado_respuesta_' . $index;
                $stateParams[] = $key;
                $params[$key] = $stateValue;
            }
            $sql .= ' AND registros.estado_respuesta IN (' . implode(',', $stateParams) . ')';
        }
    }
    return [$sql, $params];
}

function fetchObservationRecords(PDO $pdo, array $user, array $filters): array {
    [$sql, $params] = observationRecordsBaseQuery($user, $filters);
    $sql .= ' ORDER BY registros.fecha_registro DESC,registros.registro_id DESC';
    $stmt=$pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Pagina registros lógicos: cada hallazgo ocupa una posición y todas las filas
 * observadas de un mismo checklist viajan juntas. Así una página nunca deja un
 * modal de checklist incompleto.
 *
 * @return array{data:array<int,array<string,mixed>>,total:int,page:int,per_page:int,has_more:bool}
 */
function fetchObservationRecordsPage(PDO $pdo, array $user, array $filters, int $page = 1, int $perPage = 30): array {
    $page = max(1, $page);
    $perPage = min(100, max(10, $perPage));
    $offset = ($page - 1) * $perPage;
    [$baseSql, $params] = observationRecordsBaseQuery($user, $filters);
    $logicalKey = "CASE WHEN filtered.tipo_registro='Checklist'
        THEN CONCAT('C:',filtered.supervision_id)
        ELSE CONCAT('R:',filtered.registro_id) END";

    $countSql = "SELECT COUNT(*) FROM (
        SELECT {$logicalKey} logical_key
        FROM ({$baseSql}) filtered
        GROUP BY logical_key
    ) logical_records";
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $keysSql = "SELECT {$logicalKey} logical_key,MAX(filtered.fecha_registro) logical_date,MAX(filtered.registro_id) logical_id
        FROM ({$baseSql}) filtered
        GROUP BY logical_key
        ORDER BY logical_date DESC,logical_id DESC
        LIMIT :records_limit OFFSET :records_offset";
    $keysStmt = $pdo->prepare($keysSql);
    foreach ($params as $key => $value) $keysStmt->bindValue($key, $value);
    $keysStmt->bindValue(':records_limit', $perPage, PDO::PARAM_INT);
    $keysStmt->bindValue(':records_offset', $offset, PDO::PARAM_INT);
    $keysStmt->execute();
    $keys = $keysStmt->fetchAll(PDO::FETCH_COLUMN);

    if (!$keys) {
        return ['data'=>[],'total'=>$total,'page'=>$page,'per_page'=>$perPage,'has_more'=>false];
    }

    $checklistIds = [];
    $recordIds = [];
    foreach ($keys as $key) {
        [$type, $id] = array_pad(explode(':', (string)$key, 2), 2, '0');
        if ($type === 'C') $checklistIds[] = (int)$id;
        elseif ($type === 'R') $recordIds[] = (int)$id;
    }

    $pageConditions = [];
    if ($checklistIds) {
        $placeholders = [];
        foreach ($checklistIds as $index => $id) {
            $placeholder = ':page_checklist_' . $index;
            $placeholders[] = $placeholder;
            $params[$placeholder] = $id;
        }
        $pageConditions[] = "(registros.tipo_registro='Checklist' AND registros.supervision_id IN (" . implode(',', $placeholders) . '))';
    }
    if ($recordIds) {
        $placeholders = [];
        foreach ($recordIds as $index => $id) {
            $placeholder = ':page_record_' . $index;
            $placeholders[] = $placeholder;
            $params[$placeholder] = $id;
        }
        $pageConditions[] = "(registros.tipo_registro<>'Checklist' AND registros.registro_id IN (" . implode(',', $placeholders) . '))';
    }

    $pageSql = $baseSql . ' AND (' . implode(' OR ', $pageConditions) . ')
        ORDER BY registros.fecha_registro DESC,registros.registro_id DESC';
    $pageStmt = $pdo->prepare($pageSql);
    $pageStmt->execute($params);
    $rows = $pageStmt->fetchAll();

    return [
        'data'=>$rows,
        'total'=>$total,
        'page'=>$page,
        'per_page'=>$perPage,
        'has_more'=>$offset + count($keys) < $total,
    ];
}

/**
 * Hora de carga de una foto de evidencia (2026-11-25, pedido del usuario: «arriba de la foto, cargada a tal hora»). Las fotos se
 * suben en el mismo envío que guarda la observación o el checklist (su fecha_registro) y las del levantamiento con la respuesta
 * del partner (fecha_respuesta_partner): esa es su hora de carga, sin columnas nuevas.
 */
function sgsFotoCargada(?string $fecha): string {
    $t = $fecha ? strtotime($fecha) : false;
    return $t ? 'Cargada el ' . date('d/m/Y', $t) . ' a las ' . date('H:i', $t) : '';
}

/**
 * Etiqueta visible del estado de una observación (2026-12-03, pedido del usuario): distingue las dos penalizaciones.
 * silencio = "Silencio administrativo" (el partner no respondió); no_aprobado / Levantamiento rechazado = "No aprobado".
 */
function obsEstadoLabel(string $estado, ?string $motivo = ''): string {
    if ($estado === 'Penalidad Directa') {
        return $motivo === 'silencio' ? 'Silencio administrativo' : ($motivo === 'no_aprobado' ? 'No aprobado' : 'Penalidad Directa');
    }
    return match ($estado) {
        'Levantamiento rechazado', 'Apelación Rechazada' => 'No aprobado',
        'Levantamiento validado', 'Apelación Aprobada', 'Validado' => 'Validado',
        'No penalizado' => 'No penalizado',
        '' => 'Pendiente',
        default => $estado,
    };
}
