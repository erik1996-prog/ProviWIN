<?php
// 02_BACKEND/src/routes/api/observaciones.php - API REST para Registro de Observaciones, Fotos y SLA de Partner (3 Días)
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/uploads.php';
require_once __DIR__ . '/../../config/notifications.php';
require_once __DIR__ . '/../../config/observation_records.php';

Auth::requireLogin();
$user = Auth::getLoggedInUser();
$pdo = Database::getConnection();
$action = $_GET['action'] ?? $_POST['action'] ?? '';
Auth::requireCsrf();
if (!Auth::can(Auth::PERM_OBSERVATION_VIEW, $user)) {
    http_response_code(403);
    echo json_encode(['status'=>'error','message'=>'No tiene acceso al módulo de observaciones.']);
    exit;
}

// 1. Obtener Categorías y Subopciones Maestras
if ($action === 'catalogo') {
    $stmtCats = $pdo->query("SELECT * FROM categorias_observacion ORDER BY id ASC");
    $categorias = $stmtCats->fetchAll();

    $stmtSubs = $pdo->query("SELECT * FROM subopciones_observacion ORDER BY categoria_id ASC, id ASC");
    $subopciones = $stmtSubs->fetchAll();

    echo json_encode([
        'status' => 'success',
        'categorias' => $categorias,
        'subopciones' => $subopciones
    ]);
    exit;
}

// 2. Ejecutar actualización automática de SLA (Transición a Penalidad Directa si supera 3 días)
$pdo->exec("
    UPDATE observaciones_supervision 
    SET estado_respuesta = 'Penalidad Directa', penalidad_motivo = 'silencio' 
    WHERE estado_respuesta = 'Pendiente' AND COALESCE(anulado, 0) = 0 AND fecha_limite_respuesta < NOW()
");

// 3. Registrar Observación con Carga de Hasta 3 Fotos
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'create') {
    if (!Auth::can(Auth::PERM_FORM_FINDINGS)) { // 2026-11-11: "Hallazgos" de Supervisiones (antes, por tipo de usuario)
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'No tiene permisos para registrar observaciones.']);
        exit;
    }
    $supervisionId = intval($_POST['supervision_id'] ?? 0);
    $gravedad = $_POST['gravedad'] ?? 'Leve';
    $categoriaId = intval($_POST['categoria_id'] ?? 0);
    $subopcionId = intval($_POST['subopcion_id'] ?? 0);
    $detalle = trim($_POST['detalle_observacion'] ?? '');
    $subsanacionInmediata = false;
    $fechaPersonalizada = null;
    $plazoDias = 3; // tope normal: 3 días hábiles (~72 h)
    // 2026-12-03 (pedido del usuario): si requiere regularización inmediata, el supervisor fija una fecha/hora más corta (nunca mayor a 72 h).
    if (!empty($_POST['regularizacion_inmediata']) && !empty($_POST['fecha_limite_personalizada'])) {
        $dtIn = DateTime::createFromFormat('Y-m-d\\TH:i', (string)$_POST['fecha_limite_personalizada']);
        if ($dtIn && $dtIn > new DateTime() && $dtIn <= new DateTime(observationBusinessDeadline($plazoDias))) { $subsanacionInmediata = true; $fechaPersonalizada = $dtIn->format('Y-m-d H:i:s'); }
    }

    if ($supervisionId <= 0 || $categoriaId <= 0 || $subopcionId <= 0 || empty($detalle)) {
        echo json_encode(['status' => 'error', 'message' => 'Complete la categoría, subopción, gravedad y detalle de la observación.']);
        exit;
    }

    $stmtSeverity = $pdo->prepare('SELECT gravedad FROM subopciones_observacion WHERE id=:id AND categoria_id=:categoria LIMIT 1');
    $stmtSeverity->execute([':id'=>$subopcionId, ':categoria'=>$categoriaId]);
    $catalogSeverity = $stmtSeverity->fetchColumn();
    if (!$catalogSeverity) {
        http_response_code(422);
        echo json_encode(['status'=>'error','message'=>'La tipificación seleccionada no es válida para esa categoría.']);
        exit;
    }
    $gravedad = (string)$catalogSeverity;
    $penalidadDirecta = $gravedad === 'Muy Grave';

    $stmtSupervision = $pdo->prepare("SELECT supervisor_id,partner_id FROM supervisiones WHERE id = :id LIMIT 1");
    $stmtSupervision->execute([':id' => $supervisionId]);
    $supervision = $stmtSupervision->fetch();
    $ownerId = $supervision['supervisor_id'] ?? 0;
    if (!$ownerId || (!Auth::isAdministrative() && (int)$ownerId !== (int)$user['id'])) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'No tiene acceso a la supervisión indicada.']);
        exit;
    }
    if (!sgsPartnerHabilitadoObservaciones($pdo, (int)($supervision['partner_id'] ?? 0))) {
        http_response_code(422);
        echo json_encode(['status' => 'error', 'message' => 'El partner no está habilitado.']);
        exit;
    }

    // Procesar Carga de Fotos: al menos una, hasta 3 (2026-10-19).
    if (!array_filter([1, 2, 3], fn($n) => isset($_FILES['foto_' . $n]) && $_FILES['foto_' . $n]['error'] === UPLOAD_ERR_OK)) {
        http_response_code(422);
        echo json_encode(['status' => 'error', 'message' => 'Adjunte al menos una foto de evidencia de la observación.']);
        exit;
    }
    $fotoRutas = [null, null, null];
    $fotoComentarios = [trim((string)($_POST['foto_comentario_1'] ?? '')),trim((string)($_POST['foto_comentario_2'] ?? '')),trim((string)($_POST['foto_comentario_3'] ?? ''))];
    for ($i = 1; $i <= 3; $i++) {
        $fileKey = "foto_" . $i;
        if (isset($_FILES[$fileKey]) && $_FILES[$fileKey]['error'] === UPLOAD_ERR_OK) {
            try {
                $validated = validateUploadedFile($_FILES[$fileKey], [
                    'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'
                ], 8 * 1024 * 1024);
                $nombreArchivo = randomUploadName('obs_' . $supervisionId . '_' . $i . '_', $validated['extension']);
                $destino = UPLOAD_DIR . $nombreArchivo;
                if (move_uploaded_file($_FILES[$fileKey]['tmp_name'], $destino)) {
                    $fotoRutas[$i - 1] = UPLOAD_URL . $nombreArchivo;
                }
            } catch (RuntimeException $e) {
                http_response_code(422);
                echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
                exit;
            }
        }
    }
    // 2026-10-12: un solo comentario general (detalle_observacion); el comentario por foto es opcional.

    $fechaLimite = $penalidadDirecta ? date('Y-m-d H:i:s') : ($fechaPersonalizada ?? observationBusinessDeadline($plazoDias));
    $estadoInicial = $penalidadDirecta ? 'Penalidad Directa' : 'Pendiente';
    $motivoInicial = $penalidadDirecta ? 'directa' : null; // Muy Grave = penalidad directa

    try {
        $stmt = $pdo->prepare("
            INSERT INTO observaciones_supervision (
                supervision_id, creado_por, gravedad, categoria_id, subopcion_id,
                detalle_observacion, foto_1, foto_comentario_1, foto_2, foto_comentario_2, foto_3, foto_comentario_3,
                fecha_registro, fecha_limite_respuesta, plazo_subsanacion_dias, subsanacion_inmediata, estado_respuesta, penalidad_motivo
            ) VALUES (
                :sup_id, :creado_por, :grav, :cat_id, :sub_id,
                :det, :f1, :fc1, :f2, :fc2, :f3, :fc3,
                NOW(), :f_lim, :plazo, :inmediata, :estado, :motivo
            )
        ");

        $stmt->execute([
            ':sup_id' => $supervisionId,
            ':creado_por' => (int)$user['id'],
            ':grav' => $gravedad,
            ':cat_id' => $categoriaId,
            ':sub_id' => $subopcionId,
            ':det' => $detalle,
            ':f1' => $fotoRutas[0],
            ':fc1' => $fotoComentarios[0] ?: null,
            ':f2' => $fotoRutas[1],
            ':fc2' => $fotoComentarios[1] ?: null,
            ':f3' => $fotoRutas[2],
            ':fc3' => $fotoComentarios[2] ?: null,
            ':f_lim' => $fechaLimite,
            ':plazo' => $plazoDias,
            ':inmediata' => $subsanacionInmediata ? 1 : 0
            ,':estado' => $estadoInicial
            ,':motivo' => $motivoInicial
        ]);
        $observacionId = (int)$pdo->lastInsertId();
        notifyPartnerObservation($pdo, $observacionId, $supervisionId, (int)($supervision['partner_id'] ?? 0), $plazoDias, $subsanacionInmediata, $penalidadDirecta);

        echo json_encode([
            'status' => 'success',
            'message' => $penalidadDirecta ? 'Observación Muy Grave registrada con Penalidad Directa.' : ($subsanacionInmediata ? 'Observación registrada con subsanación inmediata.' : "Observación registrada con plazo de {$plazoDias} día(s) hábiles."),
            'fecha_limite' => $fechaLimite
        ]);
        exit;
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => 'Error al registrar observación: ' . $e->getMessage()]);
        exit;
    }
}

// 4. Respuesta del Partner a las observaciones de un checklist
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'responder_checklist_partner') {
    // Personal del partner con el permiso de responder (el supervisor lo trae; al jefe de operaciones se le puede activar).
    $esRepresentantePartner = empty($user['is_win_directo']) && !empty($user['partner_id']) && Auth::can(Auth::PERM_OBSERVATION_RESPOND, $user);
    if (!$esRepresentantePartner && !Auth::puede(Auth::PERM_OBSERVATION_MANAGE, $user)) { // "Observaciones de otros" (2026-11-11)
        http_response_code(403); echo json_encode(['status'=>'error','message'=>'Solo el partner asignado puede responder este checklist.']); exit;
    }
    $supervisionId=(int)($_POST['supervision_id']??0); $respuestaGeneral=trim((string)($_POST['respuesta_general']??''));
    $stmt=$pdo->prepare("SELECT ct.*,s.partner_id,s.supervisor_id," . sgsZonaSql('s') . " AS departamento_orden,COALESCE(ct.fecha_limite_respuesta,CASE WEEKDAY(ct.fecha_registro) WHEN 0 THEN DATE_ADD(ct.fecha_registro,INTERVAL 3 DAY) WHEN 1 THEN DATE_ADD(ct.fecha_registro,INTERVAL 3 DAY) WHEN 2 THEN DATE_ADD(ct.fecha_registro,INTERVAL 3 DAY) WHEN 3 THEN DATE_ADD(ct.fecha_registro,INTERVAL 4 DAY) WHEN 4 THEN DATE_ADD(ct.fecha_registro,INTERVAL 4 DAY) WHEN 5 THEN DATE_ADD(ct.fecha_registro,INTERVAL 4 DAY) ELSE DATE_ADD(ct.fecha_registro,INTERVAL 3 DAY) END) fecha_limite FROM checklists_tecnicos ct JOIN supervisiones s ON s.id=ct.supervision_id WHERE ct.supervision_id=:id ORDER BY ct.id DESC LIMIT 1");
    $stmt->execute([':id'=>$supervisionId]);$checklist=$stmt->fetch();$checklistId=(int)($checklist['id']??0);
    if(!$checklist){http_response_code(404);echo json_encode(['status'=>'error','message'=>'Checklist no encontrado.']);exit;}
    if($esRepresentantePartner&&(int)$checklist['partner_id']!==(int)$user['partner_id']){http_response_code(403);echo json_encode(['status'=>'error','message'=>'Este checklist no pertenece a su partner.']);exit;}
    if($esRepresentantePartner&&!sgsUserInZone((int)$user['id'],$checklist['departamento_orden']??'')){http_response_code(403);echo json_encode(['status'=>'error','message'=>'Este checklist no pertenece a su zona de trabajo.']);exit;}
    if(!in_array($checklist['estado_respuesta'],['Pendiente','Reabierto'],true)){http_response_code(422);echo json_encode(['status'=>'error','message'=>'Este checklist no está habilitado para recibir descargos.']);exit;}
    if(strtotime($checklist['fecha_limite'])<time()){http_response_code(422);echo json_encode(['status'=>'error','message'=>'El plazo de levantamiento ya venció.']);exit;}
    if($respuestaGeneral===''){http_response_code(422);echo json_encode(['status'=>'error','message'=>'Ingrese el comentario general del levantamiento.']);exit;}
    $itemsStmt=$pdo->prepare("SELECT id,descargo_foto FROM checklist_respuestas WHERE checklist_id=:id AND " . sgsChecklistFallaSql());$itemsStmt->execute([':id'=>$checklistId]);$itemRows=$itemsStmt->fetchAll();$itemIds=array_map('intval',array_column($itemRows,'id'));$existingPhotos=[];foreach($itemRows as $itemRow)$existingPhotos[(int)$itemRow['id']]=$itemRow['descargo_foto'];
    if(!$itemIds){http_response_code(422);echo json_encode(['status'=>'error','message'=>'El checklist no tiene observaciones pendientes.']);exit;}
    $updates=[];
    foreach($itemIds as $itemId){$comment=trim((string)($_POST['comentario_item'][$itemId]??''));$fileKey='foto_item_'.$itemId;$photo=$existingPhotos[$itemId]??null;if($comment===''){http_response_code(422);echo json_encode(['status'=>'error','message'=>'Ingrese el comentario de cada descargo.']);exit;}if(isset($_FILES[$fileKey])&&$_FILES[$fileKey]['error']===UPLOAD_ERR_OK){try{$validated=validateUploadedFile($_FILES[$fileKey],['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'],8*1024*1024);$name=randomUploadName('checklist_descargo_'.$itemId.'_',$validated['extension']);if(!move_uploaded_file($_FILES[$fileKey]['tmp_name'],UPLOAD_DIR.$name))throw new RuntimeException('No se pudo guardar una evidencia.');$photo=UPLOAD_URL.$name;}catch(RuntimeException $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);exit;}}if(!$photo){http_response_code(422);echo json_encode(['status'=>'error','message'=>'Adjunte una foto para cada descargo.']);exit;}$updates[]=[$itemId,$photo,$comment];}
    $pdo->beginTransaction();try{$update=$pdo->prepare("UPDATE checklist_respuestas SET descargo_foto=:foto,descargo_comentario=:comentario WHERE id=:id AND checklist_id=:checklist");foreach($updates as [$itemId,$photo,$comment])$update->execute([':foto'=>$photo,':comentario'=>$comment,':id'=>$itemId,':checklist'=>$checklistId]);$pdo->prepare("UPDATE checklists_tecnicos SET respuesta_general_partner=:respuesta,fecha_respuesta_partner=NOW(),respondido_por_partner=:respondido_por,estado_respuesta='En revisión' WHERE id=:id")->execute([':respuesta'=>$respuestaGeneral,':respondido_por'=>(int)$user['id'],':id'=>$checklistId]);$notify=$pdo->prepare("INSERT INTO notificaciones(usuario_id,titulo,mensaje,url_destino) VALUES(:uid,'Checklist respondido por el partner',:mensaje,'index.php?page=registro_observaciones')");$notify->execute([':uid'=>$checklist['supervisor_id'],':mensaje'=>'Se recibió el levantamiento del checklist de '.$checklist['tecnico_nombre'].'.']);$pdo->commit();echo json_encode(['status'=>'success','message'=>'El levantamiento fue enviado a revisión.']);}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}exit;
}

// 5. Evaluación del supervisor directo al levantamiento del checklist
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'evaluar_checklist') {
    $input=json_decode(file_get_contents('php://input'),true)??[];$supervisionId=(int)($input['supervision_id']??0);$approve=!empty($input['aprobar']);$comment=$approve?'Válido':trim((string)($input['comentario']??''));
    if(!$approve&&$comment===''){http_response_code(422);echo json_encode(['status'=>'error','message'=>'Indique por qué no se valida la observación.']);exit;}
    $stmt=$pdo->prepare("SELECT ct.id,ct.supervisor_id,ct.estado_respuesta,ct.tecnico_nombre,s.partner_id FROM checklists_tecnicos ct JOIN supervisiones s ON s.id=ct.supervision_id WHERE ct.supervision_id=:sid ORDER BY ct.id DESC LIMIT 1");$stmt->execute([':sid'=>$supervisionId]);$checklist=$stmt->fetch();
    if(!$checklist){http_response_code(404);echo json_encode(['status'=>'error','message'=>'Checklist no encontrado.']);exit;}
    $isAdmin=Auth::puede(Auth::PERM_OBSERVATION_MANAGE,$user);$isDirect=($user['rol']===Auth::ROLE_SUPERVISOR&&!empty($user['is_win_directo'])&&(int)$checklist['supervisor_id']===(int)$user['id']);
    if(!$isAdmin&&!$isDirect){http_response_code(403);echo json_encode(['status'=>'error','message'=>'Solo el supervisor directo responsable puede evaluar este levantamiento.']);exit;}
    if($checklist['estado_respuesta']!=='En revisión'){http_response_code(422);echo json_encode(['status'=>'error','message'=>'El checklist no tiene un levantamiento pendiente de evaluación.']);exit;}
    $newState=$approve?'Validado':'Penalizado';$pdo->prepare("UPDATE checklists_tecnicos SET estado_respuesta=:estado,sustentacion_evaluacion=:comentario,fecha_evaluacion=NOW(),evaluado_por=:usuario WHERE id=:id")->execute([':estado'=>$newState,':comentario'=>$comment,':usuario'=>$user['id'],':id'=>$checklist['id']]);
    // Checklist vigente (2026-12-17): sustento válido = las fallas pasan a su estado bueno en el checklist de la cuadrilla.
    if($approve){require_once __DIR__.'/../../config/checklist_vigente.php';sgsChecklistVigenteLevantar($pdo,(int)$checklist['id'],$supervisionId,(int)$user['id']);}
    $partnerUsers=$pdo->prepare("SELECT id FROM usuarios WHERE partner_id=:partner AND rol='Jefe de operaciones' AND activo=1");$partnerUsers->execute([':partner'=>$checklist['partner_id']]);$notify=$pdo->prepare("INSERT INTO notificaciones(usuario_id,titulo,mensaje,url_destino) VALUES(:uid,:titulo,:mensaje,'index.php?page=registro_observaciones')");foreach($partnerUsers->fetchAll(PDO::FETCH_COLUMN) as $partnerUserId)$notify->execute([':uid'=>$partnerUserId,':titulo'=>$approve?'Descargo validado':'Observación penalizada',':mensaje'=>'Resultado para '.$checklist['tecnico_nombre'].': '.$newState.'.']);echo json_encode(['status'=>'success','message'=>$approve?'El descargo fue validado.':'El descargo no fue aceptado y la observación pasó a Penalizado.']);exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'reabrir_checklist') {
    $input=json_decode(file_get_contents('php://input'),true)??[];$supervisionId=(int)($input['supervision_id']??0);$stmt=$pdo->prepare("SELECT ct.id,ct.supervisor_id,ct.estado_respuesta,ct.tecnico_nombre,s.partner_id FROM checklists_tecnicos ct JOIN supervisiones s ON s.id=ct.supervision_id WHERE ct.supervision_id=:sid ORDER BY ct.id DESC LIMIT 1");$stmt->execute([':sid'=>$supervisionId]);$checklist=$stmt->fetch();
    if(!$checklist){http_response_code(404);echo json_encode(['status'=>'error','message'=>'Checklist no encontrado.']);exit;}$isAdmin=Auth::puede(Auth::PERM_OBSERVATION_MANAGE,$user);$isDirect=$user['rol']===Auth::ROLE_SUPERVISOR&&!empty($user['is_win_directo'])&&(int)$checklist['supervisor_id']===(int)$user['id'];if(!$isAdmin&&!$isDirect){http_response_code(403);echo json_encode(['status'=>'error','message'=>'No tiene permiso para reabrir esta observación.']);exit;}if($checklist['estado_respuesta']!=='Penalizado'){http_response_code(422);echo json_encode(['status'=>'error','message'=>'Solo se pueden reabrir observaciones penalizadas.']);exit;}
    $pdo->prepare("UPDATE checklists_tecnicos SET estado_respuesta='Reabierto',fecha_limite_respuesta=CASE WEEKDAY(NOW()) WHEN 0 THEN DATE_ADD(NOW(),INTERVAL 3 DAY) WHEN 1 THEN DATE_ADD(NOW(),INTERVAL 3 DAY) WHEN 2 THEN DATE_ADD(NOW(),INTERVAL 3 DAY) WHEN 3 THEN DATE_ADD(NOW(),INTERVAL 4 DAY) WHEN 4 THEN DATE_ADD(NOW(),INTERVAL 4 DAY) WHEN 5 THEN DATE_ADD(NOW(),INTERVAL 4 DAY) ELSE DATE_ADD(NOW(),INTERVAL 3 DAY) END,sustentacion_evaluacion=NULL,fecha_evaluacion=NULL,evaluado_por=NULL WHERE id=:id")->execute([':id'=>$checklist['id']]);$partnerUsers=$pdo->prepare("SELECT id FROM usuarios WHERE partner_id=:partner AND rol='Jefe de operaciones' AND activo=1");$partnerUsers->execute([':partner'=>$checklist['partner_id']]);$notify=$pdo->prepare("INSERT INTO notificaciones(usuario_id,titulo,mensaje,url_destino) VALUES(:uid,'Observación reabierta',:mensaje,'index.php?page=registro_observaciones')");foreach($partnerUsers->fetchAll(PDO::FETCH_COLUMN) as $partnerUserId)$notify->execute([':uid'=>$partnerUserId,':mensaje'=>'Puede actualizar los descargos de '.$checklist['tecnico_nombre'].' dentro del nuevo plazo.']);echo json_encode(['status'=>'success','message'=>'La observación fue reabierta por 3 días hábiles.']);exit;
}

// 6. Respuesta del Partner a una Observación
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'responder_partner') {
    // Personal del partner con el permiso de responder (el supervisor lo trae; al jefe de operaciones se le puede activar).
    $esRepresentantePartner = empty($user['is_win_directo']) && !empty($user['partner_id']) && Auth::can(Auth::PERM_OBSERVATION_RESPOND, $user);
    if (!$esRepresentantePartner && !Auth::puede(Auth::PERM_OBSERVATION_MANAGE, $user)) { // "Observaciones de otros" (2026-11-11)
        echo json_encode(['status' => 'error', 'message' => 'Solo los representantes del Partner pueden responder observaciones.']);
        exit;
    }

    $input = $_POST;
    if (!$input) $input = json_decode(file_get_contents('php://input'), true) ?? [];
    $obsId = intval($input['observacion_id'] ?? 0);
    $respuesta = trim($input['respuesta_partner'] ?? '');

    if ($obsId <= 0 || empty($respuesta)) {
        echo json_encode(['status' => 'error', 'message' => 'Ingrese el comentario del levantamiento.']);
        exit;
    }

    // Verificar estado actual
    $stmt = $pdo->prepare("SELECT o.*, s.partner_id, s.supervisor_id, " . sgsZonaSql('s') . " AS departamento_orden FROM observaciones_supervision o JOIN supervisiones s ON s.id = o.supervision_id WHERE o.id = :id");
    $stmt->execute([':id' => $obsId]);
    $obs = $stmt->fetch();

    if (!$obs) {
        echo json_encode(['status' => 'error', 'message' => 'Observación no encontrada.']);
        exit;
    }

    if ($esRepresentantePartner && (int)$obs['partner_id'] !== (int)$user['partner_id']) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Esta observación no pertenece a su empresa.']);
        exit;
    }
    if ($esRepresentantePartner && !sgsUserInZone((int)$user['id'], $obs['departamento_orden'] ?? '')) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Esta observación no pertenece a su zona de trabajo.']);
        exit;
    }

    if ($obs['estado_respuesta'] === 'Penalidad Directa') {
        echo json_encode(['status' => 'error', 'message' => 'El plazo de subsanación venció. Esta observación ya se encuentra en Penalidad Directa.']);
        exit;
    }
    if (strtotime((string)$obs['fecha_limite_respuesta']) < time()) {
        $pdo->prepare("UPDATE observaciones_supervision SET estado_respuesta='Penalidad Directa', penalidad_motivo='silencio' WHERE id=:id")->execute([':id'=>$obsId]);
        echo json_encode(['status'=>'error','message'=>'El plazo de regularización venció. La observación pasó a Silencio administrativo.']);
        exit;
    }

    if ($obs['estado_respuesta'] !== 'Pendiente') { // 2026-12-03: tras rechazo no hay nueva respuesta; solo un líder reabre
        echo json_encode(['status' => 'error', 'message' => 'La observación ya no admite descargo (está en revisión, penalizada o cerrada).']);
        exit;
    }

    $fotosDescargo = [];
    $comentariosDescargo = [];
    // 2026-10-19: al menos una foto del levantamiento, hasta 3 (antes las 3 obligatorias).
    if (!array_filter([1, 2, 3], fn($n) => isset($_FILES['descargo_foto_' . $n]) && $_FILES['descargo_foto_' . $n]['error'] === UPLOAD_ERR_OK)) {
        http_response_code(422);
        echo json_encode(['status' => 'error', 'message' => 'Adjunte al menos una foto del levantamiento.']);
        exit;
    }
    for ($i = 1; $i <= 3; $i++) {
        $key = 'descargo_foto_' . $i;
        if (!isset($_FILES[$key]) || $_FILES[$key]['error'] !== UPLOAD_ERR_OK) {
            $fotosDescargo[] = null;
            $comentariosDescargo[] = null;
            continue;
        }
        // 2026-10-12: el levantamiento lleva un solo comentario general; el de cada foto queda opcional.
        $comentariosDescargo[] = trim((string)($input['descargo_comentario_'.$i] ?? '')) ?: null;
        try {
            $validated = validateUploadedFile($_FILES[$key], [
                'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'
            ], 8 * 1024 * 1024);
            $nombreArchivo = randomUploadName('descargo_' . $obsId . '_' . $i . '_', $validated['extension']);
            if (!move_uploaded_file($_FILES[$key]['tmp_name'], UPLOAD_DIR . $nombreArchivo)) {
                throw new RuntimeException('No se pudo guardar una fotografía del descargo.');
            }
            $fotosDescargo[] = UPLOAD_URL . $nombreArchivo;
        } catch (RuntimeException $e) {
            http_response_code(422);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
            exit;
        }
    }

    $stmtUpd = $pdo->prepare("
        UPDATE observaciones_supervision SET 
            respuesta_partner = :resp,
            descargo_foto_1 = :foto1,
            descargo_comentario_1 = :comentario1,
            descargo_foto_2 = :foto2,
            descargo_comentario_2 = :comentario2,
            descargo_foto_3 = :foto3,
            descargo_comentario_3 = :comentario3,
            fecha_respuesta_partner = NOW(),
            respondido_por_partner = :respondido_por,
            evaluacion_supervisor = NULL,
            sustentacion_evaluacion = NULL,
            fecha_evaluacion = NULL,
            evaluado_por = NULL,
            estado_respuesta = 'En revisión'
        WHERE id = :id
    ");
    $stmtUpd->execute([':resp' => $respuesta, ':foto1'=>$fotosDescargo[0], ':comentario1'=>$comentariosDescargo[0], ':foto2'=>$fotosDescargo[1], ':comentario2'=>$comentariosDescargo[1], ':foto3'=>$fotosDescargo[2], ':comentario3'=>$comentariosDescargo[2], ':respondido_por'=>(int)$user['id'], ':id' => $obsId]);
    $stmtNotify = $pdo->prepare("INSERT INTO notificaciones (usuario_id,observacion_id,titulo,mensaje,url_destino) VALUES (:uid,:oid,'Descargo pendiente de revisión','El partner envió un descargo con evidencias fotográficas.','index.php?page=registro_observaciones')");
    $stmtNotify->execute([':uid'=>(int)$obs['supervisor_id'],':oid'=>$obsId]);

    echo json_encode(['status' => 'success', 'message' => 'Descargo enviado. Quedó pendiente de revisión por WIN.']);
    exit;
}

// 5. Evaluación del Supervisor sobre la Apelación del Partner
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'actualizar_plazo') {
    // Ampliar el plazo MIENTRAS la observación está pendiente (antes de penalizar). El dueño amplía hasta 72 h; un líder, más (2026-12-03).
    if (!Auth::can(Auth::PERM_OBSERVATION_VIEW)) {
        http_response_code(403); echo json_encode(['status'=>'error','message'=>'No tiene permisos para actualizar el plazo.']); exit;
    }
    $input=json_decode(file_get_contents('php://input'),true)??$_POST;
    $obsId=(int)($input['observacion_id']??0); $fecha=trim((string)($input['fecha_limite_respuesta']??''));
    $date=DateTime::createFromFormat('Y-m-d\TH:i',$fecha);
    if(!$date){http_response_code(422);echo json_encode(['status'=>'error','message'=>'Seleccione una fecha y hora válidas.']);exit;}
    $stmt=$pdo->prepare('SELECT s.supervisor_id,s.asignado_por,o.estado_respuesta FROM observaciones_supervision o JOIN supervisiones s ON s.id=o.supervision_id WHERE o.id=:id LIMIT 1');
    $stmt->execute([':id'=>$obsId]);$owner=$stmt->fetch();
    $esLider = Auth::puede(Auth::PERM_OBSERVATION_EXTEND,$user) || Auth::puede(Auth::PERM_OBSERVATION_MANAGE,$user); // 2026-12-28: por permiso, no por tipo de usuario
    $esDueno = $owner && ((int)$owner['supervisor_id']===(int)$user['id'] || (int)$owner['asignado_por']===(int)$user['id']);
    if(!$owner || (!$esLider && !$esDueno)){http_response_code(403);echo json_encode(['status'=>'error','message'=>'No puede modificar el plazo de una observación ajena.']);exit;}
    if($owner['estado_respuesta']!=='Pendiente'){http_response_code(422);echo json_encode(['status'=>'error','message'=>'Solo se amplía el plazo mientras la observación está pendiente. Si ya está penalizada, usa Reabrir.']);exit;}
    if($date <= new DateTime()){http_response_code(422);echo json_encode(['status'=>'error','message'=>'La nueva fecha debe ser futura.']);exit;}
    if(!$esLider && $date > new DateTime(observationBusinessDeadline(3))){http_response_code(422);echo json_encode(['status'=>'error','message'=>'El plazo no puede pasar de 72 horas. Un líder puede ampliarlo más.']);exit;}
    $pdo->prepare('UPDATE observaciones_supervision SET fecha_limite_respuesta=:fecha WHERE id=:id')->execute([':fecha'=>$date->format('Y-m-d H:i:s'),':id'=>$obsId]);
    win_log_error('audit_observation_deadline', 'Plazo de observación ampliado', ['observacion_id'=>$obsId, 'nuevo_plazo'=>$date->format('Y-m-d H:i'), 'por_lider'=>$esLider]);
    echo json_encode(['status'=>'success','message'=>'Plazo de regularización ampliado.']);exit;
}

// Reabrir una observación penalizada (solo líder técnico o administrador): nuevo plazo, vuelve a Pendiente (2026-12-03, pedido del usuario).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'reabrir') {
    if (!Auth::puede(Auth::PERM_OBSERVATION_REOPEN,$user) && !Auth::puede(Auth::PERM_OBSERVATION_MANAGE,$user)) {
        http_response_code(403); echo json_encode(['status'=>'error','message'=>'No tiene permiso para reabrir observaciones.']); exit;
    }
    $input=json_decode(file_get_contents('php://input'),true)??$_POST;
    $obsId=(int)($input['observacion_id']??0); $fecha=trim((string)($input['fecha_limite_respuesta']??''));
    $date=DateTime::createFromFormat('Y-m-d\TH:i',$fecha);
    if(!$date || $date <= new DateTime()){http_response_code(422);echo json_encode(['status'=>'error','message'=>'Elige una fecha y hora futuras para el nuevo plazo.']);exit;}
    $stmt=$pdo->prepare('SELECT o.estado_respuesta,o.supervision_id,s.partner_id FROM observaciones_supervision o JOIN supervisiones s ON s.id=o.supervision_id WHERE o.id=:id AND COALESCE(o.anulado,0)=0 LIMIT 1');
    $stmt->execute([':id'=>$obsId]);$obsR=$stmt->fetch();
    if(!$obsR){http_response_code(404);echo json_encode(['status'=>'error','message'=>'Observación no encontrada.']);exit;}
    if(!in_array($obsR['estado_respuesta'],['Penalidad Directa','Levantamiento rechazado','No penalizado'],true)){http_response_code(422);echo json_encode(['status'=>'error','message'=>'Solo se reabre una observación penalizada o cerrada.']);exit;}
    $pdo->prepare("UPDATE observaciones_supervision SET estado_respuesta='Pendiente', penalidad_motivo=NULL, fecha_limite_respuesta=:fecha, evaluacion_supervisor=NULL, sustentacion_evaluacion=NULL, fecha_evaluacion=NULL, evaluado_por=NULL WHERE id=:id")
        ->execute([':fecha'=>$date->format('Y-m-d H:i:s'),':id'=>$obsId]);
    notifyPartnerObservation($pdo,$obsId,(int)$obsR['supervision_id'],(int)$obsR['partner_id'],3,false,false);
    win_log_error('audit_observation_reopen','Observación reabierta',['observacion_id'=>$obsId,'estado_anterior'=>$obsR['estado_respuesta'],'nuevo_plazo'=>$date->format('Y-m-d H:i'),'actor_id'=>(int)$user['id']]);
    echo json_encode(['status'=>'success','message'=>'Observación reabierta. El partner puede regularizar hasta el nuevo plazo.']);exit;
}

// Quitar la penalización: pasa a "No penalizado" (solo líder técnico o administrador) (2026-12-03, pedido del usuario).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'quitar_penalidad') {
    if (!Auth::puede(Auth::PERM_OBSERVATION_PENALTY,$user) && !Auth::puede(Auth::PERM_OBSERVATION_MANAGE,$user)) {
        http_response_code(403); echo json_encode(['status'=>'error','message'=>'No tiene permiso para quitar penalizaciones.']); exit;
    }
    $input=json_decode(file_get_contents('php://input'),true)??$_POST;
    $obsId=(int)($input['observacion_id']??0); $motivo=trim((string)($input['motivo']??''));
    if($motivo===''){http_response_code(422);echo json_encode(['status'=>'error','message'=>'Escribe el motivo por el que no se penaliza.']);exit;}
    $stmt=$pdo->prepare('SELECT estado_respuesta FROM observaciones_supervision WHERE id=:id AND COALESCE(anulado,0)=0 LIMIT 1');
    $stmt->execute([':id'=>$obsId]);$est=$stmt->fetchColumn();
    if($est===false){http_response_code(404);echo json_encode(['status'=>'error','message'=>'Observación no encontrada.']);exit;}
    if(!in_array($est,['Penalidad Directa','Levantamiento rechazado'],true)){http_response_code(422);echo json_encode(['status'=>'error','message'=>'Esta observación no está penalizada.']);exit;}
    $pdo->prepare("UPDATE observaciones_supervision SET estado_respuesta='No penalizado', penalidad_motivo=NULL, evaluacion_supervisor='No penalizado', sustentacion_evaluacion=:m, fecha_evaluacion=NOW(), evaluado_por=:u WHERE id=:id")
        ->execute([':m'=>$motivo,':u'=>(int)$user['id'],':id'=>$obsId]);
    win_log_error('audit_observation_penalty','Penalización quitada (No penalizado)',['observacion_id'=>$obsId,'estado_anterior'=>$est,'motivo'=>$motivo,'actor_id'=>(int)$user['id']]);
    echo json_encode(['status'=>'success','message'=>'La observación pasó a No penalizado.']);exit;
}

// Eliminar una observación o checklist (solo administrador, regla de negocio).
// Supervisores UM / directos deben usar "anular". Antes de borrar se guarda auditoría.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'eliminar') {
    if (!Auth::puede(Auth::PERM_OBSERVATION_DELETE, $user)) {
        http_response_code(403);
        echo json_encode(['status'=>'error','message'=>'Solo el administrador puede eliminar permanentemente penalidades u observaciones. Los supervisores pueden anularlas.']);
        exit;
    }
    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $tipoRegistro = trim((string)($input['tipo_registro'] ?? ''));
    $obsId = (int)($input['observacion_id'] ?? ($input['id'] ?? 0));
    $supervisionId = (int)($input['supervision_id'] ?? 0);
    $motivo = trim((string)($input['motivo'] ?? ''));
    if (($obsId <= 0 && $supervisionId <= 0) || mb_strlen($motivo) < 5) {
        http_response_code(422);
        echo json_encode(['status'=>'error','message'=>'Indique el motivo de la eliminación (al menos 5 caracteres).']);
        exit;
    }

    if ($tipoRegistro === 'Checklist' || ($supervisionId > 0 && $obsId <= 0)) {
        $targetSupId = $supervisionId > 0 ? $supervisionId : $obsId;
        $stmtChk = $pdo->prepare('SELECT * FROM checklists_tecnicos WHERE supervision_id = :sup_id LIMIT 1');
        $stmtChk->execute([':sup_id' => $targetSupId]);
        $copiaChk = $stmtChk->fetch();
        if (!$copiaChk) {
            http_response_code(404);
            echo json_encode(['status'=>'error','message'=>'El checklist ya no existe.']);
            exit;
        }
        $checklistId = (int)$copiaChk['id'];
        $pdo->prepare('DELETE FROM checklist_respuestas WHERE checklist_id = :chk_id')->execute([':chk_id' => $checklistId]);
        $pdo->prepare('DELETE FROM checklists_tecnicos WHERE id = :chk_id')->execute([':chk_id' => $checklistId]);
        win_log_error('audit_checklist_deleted', 'Checklist eliminado por el administrador', [
            'supervision_id' => (int)$copiaChk['supervision_id'],
            'checklist_id' => $checklistId,
            'motivo' => $motivo,
            'copia' => $copiaChk
        ]);
        echo json_encode(['status'=>'success','message'=>'Checklist eliminado. Quedó una copia en el registro de auditoría.']);
        exit;
    }

    $stmt = $pdo->prepare('SELECT * FROM observaciones_supervision WHERE id = :id');
    $stmt->execute([':id' => $obsId]);
    $copia = $stmt->fetch();
    if (!$copia) {
        http_response_code(404);
        echo json_encode(['status'=>'error','message'=>'La observación ya no existe.']);
        exit;
    }
    $pdo->prepare('DELETE FROM observaciones_supervision WHERE id = :id')->execute([':id' => $obsId]); // sus notificaciones se borran solas (ON DELETE CASCADE)
    win_log_error('audit_observation_deleted', 'Observación eliminada por el administrador', [
        'observacion_id' => $obsId,
        'motivo' => $motivo,
        'copia' => $copia
    ]);
    echo json_encode(['status'=>'success','message'=>'Observación eliminada. Quedó una copia en el registro de auditoría.']);
    exit;
}

// Anular una observación o checklist (supervisores UM / UM LIMA / directos y administradores).
// Al anularse desaparece de la bandeja del supervisor y partner; el administrador puede ver las anuladas.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'anular') {
    // 2026-11-25 (pedido del usuario): el partner no anula ni elimina; el supervisor solo anula lo que ve en su bandeja.
    if (!Auth::puede(Auth::PERM_OBSERVATION_VOID, $user)) {
        http_response_code(403);
        echo json_encode(['status'=>'error','message'=>'No tiene permiso para anular observaciones.']);
        exit;
    }
    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $tipoRegistro = trim((string)($input['tipo_registro'] ?? ''));
    $id = (int)($input['id'] ?? ($input['observacion_id'] ?? ($input['supervision_id'] ?? 0)));
    $motivo = trim((string)($input['motivo'] ?? ''));
    if ($id <= 0 || mb_strlen($motivo) < 5) {
        http_response_code(422);
        echo json_encode(['status'=>'error','message'=>'Indique el motivo de la anulación (al menos 5 caracteres).']);
        exit;
    }
    [$visSql, $visParams] = observationRecordsBaseQuery($user, observationRegisterFilters([]));
    $visSql .= $tipoRegistro === 'Checklist' ? " AND registros.tipo_registro='Checklist' AND registros.supervision_id=:vis_id" : ' AND registros.observacion_id=:vis_id';
    $vis = $pdo->prepare($visSql . ' LIMIT 1');
    $vis->execute($visParams + [':vis_id' => $id]);
    if (!$vis->fetch()) {
        http_response_code(404);
        echo json_encode(['status'=>'error','message'=>'La observación no está en su bandeja o ya fue anulada.']);
        exit;
    }

    if ($tipoRegistro === 'Checklist') {
        $stmtChk = $pdo->prepare('SELECT id, supervision_id, estado_respuesta FROM checklists_tecnicos WHERE supervision_id = :id LIMIT 1');
        $stmtChk->execute([':id' => $id]);
        $chk = $stmtChk->fetch();
        if (!$chk) {
            http_response_code(404);
            echo json_encode(['status'=>'error','message'=>'El checklist no fue encontrado.']);
            exit;
        }
        $upd = $pdo->prepare('UPDATE checklists_tecnicos SET anulado = 1, anulado_motivo = :motivo, anulado_por = :por, anulado_en = NOW() WHERE id = :id');
        $upd->execute([':motivo' => $motivo, ':por' => (int)$user['id'], ':id' => (int)$chk['id']]);
        win_log_error('audit_checklist_voided', 'Checklist anulado por supervisor o administrador', [
            'checklist_id' => (int)$chk['id'],
            'supervision_id' => (int)$chk['supervision_id'],
            'anulado_por' => (int)$user['id'],
            'motivo' => $motivo
        ]);
        echo json_encode(['status'=>'success','message'=>'Checklist anulado correctamente. Ha desaparecido de su bandeja y queda registrado para el administrador.']);
        exit;
    }

    $stmtObs = $pdo->prepare('SELECT id, supervision_id, estado_respuesta FROM observaciones_supervision WHERE id = :id LIMIT 1');
    $stmtObs->execute([':id' => $id]);
    $obs = $stmtObs->fetch();
    if (!$obs) {
        http_response_code(404);
        echo json_encode(['status'=>'error','message'=>'La observación no fue encontrada.']);
        exit;
    }
    $upd = $pdo->prepare('UPDATE observaciones_supervision SET anulado = 1, anulado_motivo = :motivo, anulado_por = :por, anulado_en = NOW() WHERE id = :id');
    $upd->execute([':motivo' => $motivo, ':por' => (int)$user['id'], ':id' => (int)$obs['id']]);
    win_log_error('audit_observation_voided', 'Observación anulada por supervisor o administrador', [
        'observacion_id' => (int)$obs['id'],
        'anulado_por' => (int)$user['id'],
        'motivo' => $motivo
    ]);
    echo json_encode(['status'=>'success','message'=>'Observación anulada correctamente. Ha desaparecido de su bandeja y queda registrada para el administrador.']);
    exit;
}

// Restaurar una observación o checklist previamente anulada (solo administrador).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'restaurar') {
    if (!Auth::puede(Auth::PERM_OBSERVATION_DELETE, $user)) {
        http_response_code(403);
        echo json_encode(['status'=>'error','message'=>'Solo el administrador puede restaurar observaciones anuladas.']);
        exit;
    }
    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $tipoRegistro = trim((string)($input['tipo_registro'] ?? ''));
    $id = (int)($input['id'] ?? ($input['observacion_id'] ?? ($input['supervision_id'] ?? 0)));
    if ($id <= 0) {
        http_response_code(422);
        echo json_encode(['status'=>'error','message'=>'Identificador no válido.']);
        exit;
    }
    if ($tipoRegistro === 'Checklist') {
        $pdo->prepare('UPDATE checklists_tecnicos SET anulado = 0, anulado_motivo = NULL, anulado_por = NULL, anulado_en = NULL WHERE supervision_id = :id')
            ->execute([':id' => $id]);
    } else {
        $pdo->prepare('UPDATE observaciones_supervision SET anulado = 0, anulado_motivo = NULL, anulado_por = NULL, anulado_en = NULL WHERE id = :id')
            ->execute([':id' => $id]);
    }
    echo json_encode(['status'=>'success','message'=>'Observación restaurada correctamente a su estado activo.']);
    exit;
}

// 5. Evaluación del Supervisor sobre la Apelación del Partner
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'evaluar_supervisor') {
    if (!Auth::can(Auth::PERM_OBSERVATION_VIEW)) { // 2026-11-11: según Permisos; además debe ser suya o tener "Observaciones de otros"
        echo json_encode(['status' => 'error', 'message' => 'No tiene permisos para evaluar apelaciones.']);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $obsId = intval($input['observacion_id'] ?? 0);
    $aprobado = !empty($input['aprobar_apelacion']); // true o false
    $sustento = trim($input['sustentacion_evaluacion'] ?? '');

    $stmtOwner = $pdo->prepare("SELECT s.supervisor_id,s.asignado_por,o.estado_respuesta FROM observaciones_supervision o JOIN supervisiones s ON s.id = o.supervision_id WHERE o.id = :id LIMIT 1");
    $stmtOwner->execute([':id' => $obsId]);
    $owner = $stmtOwner->fetch();
    // 2026-12-28: evaluar lo de otros pide «Evaluar de otros» u «Observaciones de otros» (antes bastaba ser de tipo Gerente o Coordinador)
    if (!$owner || (!Auth::puede(Auth::PERM_OBSERVATION_EVALUATE, $user) && !Auth::puede(Auth::PERM_OBSERVATION_MANAGE, $user) && (int)$owner['supervisor_id'] !== (int)$user['id'] && (int)$owner['asignado_por'] !== (int)$user['id'])) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'No puede evaluar una observación ajena.']);
        exit;
    }
    if ($owner['estado_respuesta'] !== 'En revisión') {
        echo json_encode(['status' => 'error', 'message' => 'La observación no tiene un descargo pendiente de revisión.']);
        exit;
    }

    if ($obsId <= 0 || $sustento === '') {
        echo json_encode(['status' => 'error', 'message' => 'Ingrese el comentario de la revisión.']);
        exit;
    }

    $nuevoEstado = $aprobado ? 'Levantamiento validado' : 'Levantamiento rechazado';

    $stmtUpd = $pdo->prepare("
        UPDATE observaciones_supervision SET 
            evaluacion_supervisor = :eval,
            sustentacion_evaluacion = :sust,
            fecha_evaluacion = NOW(),
            evaluado_por = :evaluado_por,
            estado_respuesta = :est,
            penalidad_motivo = :motivo
        WHERE id = :id
    ");
    $stmtUpd->execute([
        ':eval' => $nuevoEstado,
        ':sust' => $sustento,
        ':evaluado_por' => (int)$user['id'],
        ':est' => $nuevoEstado,
        ':motivo' => $aprobado ? null : 'no_aprobado',
        ':id' => $obsId
    ]);

    echo json_encode(['status' => 'success', 'message' => $aprobado ? 'Se validó el levantamiento de la observación.' : 'Se rechazó el levantamiento de la observación.']);
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Acción no válida.']);
