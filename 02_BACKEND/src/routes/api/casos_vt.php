<?php
// 02_BACKEND/src/routes/api/casos_vt.php - Casos de visita técnica (2026-12-24; completo el 2026-12-28; por ahora solo Lima).
//   GET  ?action=lista&tipo=&q=&estado[]=&supervisor[]=&registrado[]=&offset=  → 50 por página (los más nuevos primero) y totales;
//        estado, supervisor y registrado admiten varios valores (2026-12-29, pedido del usuario: «seleccionar más de uno»)
//   GET  ?action=detalle&id=     → el caso con su historial (Back Office no ve lo interno)
//   GET  ?action=orden&numero=&id= → datos de la orden en Phoenix y si ya tiene un caso abierto (escritorio)
//   GET  ?action=supervisores    → supervisores de campo con su turno de hoy, último registro y casos pendientes (escritorio)
//   GET  ?action=tablero         → lo anterior más los casos abiertos que ve: «Por asignar» y pendientes de atención
//   POST ?action=guardar         → registrar o editar; qué puede cambiar depende de quién guarda (ver abajo)
//   POST ?action=mover  id, version, supervisor (0 = Por asignar) → tablero de escritorio
//   POST ?action=atencion  id, paso (iniciar | dejar) → el supervisor de campo inicia el caso o deja de atenderlo (2026-12-29)
//   POST ?action=phoenix   id → consulta ya el estado de Phoenix del ticket del caso (botón «Actualizar», 2026-12-29). La vuelta
//        (cada 10 minutos, de a 4 tickets) la hace index.php y, al registrar o cambiar el ticket, $escribir (las dos después de responder)
//   POST ?action=borrar  id, version, motivo → borra un caso registrado por error (permiso «Borrar casos», 2026-12-30)
// Reglas (prototipo del equipo VT, 2026-12-24):
//   - Escritorio («Gestionar casos»): registra Avería, Post venta y Back Office, da el estado de escritorio, deriva a un
//     supervisor de campo (también arrastrando en el tablero), llena la parte de campo si campo le informa por teléfono y valida
//     el estado de campo: Confirmado (definitivo) o Devuelto con motivo (vuelve pendiente al mismo supervisor).
//   - Campo («Atender casos»): solo sus casos derivados y solo los datos de campo; su estado queda «Por validar»; si escritorio
//     ya lo confirmó, no lo cambia. 2026-12-29: primero inicia el caso (sale en la Línea de tiempo) y al dar su estado termina;
//     uno a la vez, con su turno abierto. Si lo reasignan o escritorio da el estado por él, la atención se cierra sola.
//   - Back Office («Registrar solicitudes»): registra solicitudes y las corrige mientras sigan «Por revisar». No ve el estado ni
//     el detalle de campo hasta que escritorio los confirma, ni las entradas internas del historial.
//   - Un dato que deja de mostrarse se guarda vacío. Cambiar de supervisor reinicia la parte de campo. Cada cambio queda en el
//     historial con quién y cuándo. «version» evita pisar el cambio de otra persona.
// Quién ve qué: sgsCasosVtAlcanceSql (cada trabajador lo suyo; los líderes según su alcance). Lógica común: config/casos_vt.php.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/casos_vt.php';
require_once __DIR__ . '/../../services/WinboService.php';

Auth::requireLogin();
Auth::requireCsrf();
$usuario = Auth::getLoggedInUser();
$uid = (int)$usuario['id'];
session_write_close(); // Phoenix puede tardar: no retener la sesión

$salir = static function (int $http, array $datos): void {
    http_response_code($http);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
};
$error = static fn(int $http, string $mensaje, string $campo = '') => $salir($http, ['status' => 'error', 'message' => $mensaje, 'campo' => $campo]);
$perm = sgsCasosVtPermisos($usuario);
if (!$perm['ver']) $error(403, 'Sin acceso a los casos de visita técnica.');
$pdo = Database::getConnection();
$action = (string)($_GET['action'] ?? '');
$hoy = date('Y-m-d');
$derivadoSql = $pdo->quote(SGS_CASOS_VT_DERIVADO);
$abiertoSql = "(c.estado_escritorio IS NULL OR (c.estado_escritorio = $derivadoSql AND c.estado_campo IS NULL))";
$porValidarSql = "(c.estado_campo IS NOT NULL AND COALESCE(c.validacion_campo, '') <> 'Confirmado')";

$columnasLista = 'c.id, c.tipo, c.registrado_por, c.escritorio_id, c.departamento, c.provincia, c.distrito, c.direccion, c.latitud,
    c.longitud, c.orden_id, c.ticket, c.partner, c.cuadrilla, c.motivo_cancelacion, c.solicitante_nombre, c.solicitante_dni,
    c.solicitud, c.estado_escritorio, c.fecha_visita, c.autorizacion, c.supervisor_id, c.asignado_en, c.estado_campo,
    c.fecha_visita_campo, c.autorizacion_campo, c.validacion_campo, c.motivo_devolucion, c.version, c.fecha_registro,
    c.phoenix_orden, c.phoenix_estado, c.phoenix_desde, c.phoenix_ordenes, c.phoenix_revisado';
$desde = 'FROM casos_vt c JOIN usuarios r ON r.id = c.registrado_por LEFT JOIN usuarios s ON s.id = c.supervisor_id
    LEFT JOIN usuarios e ON e.id = c.escritorio_id';
$nombres = 'r.nombre_completo AS registrado_por_nombre, s.nombre_completo AS supervisor_nombre, e.nombre_completo AS escritorio_nombre,
    (SELECT a.inicio FROM casos_vt_atenciones a WHERE a.caso_id = c.id AND a.supervisor_id = c.supervisor_id AND a.fin IS NULL
     ORDER BY a.id DESC LIMIT 1) AS atencion_inicio'; // 2026-12-29: desde cuándo lo atiende su supervisor de campo (null = no lo inició)
// Un supervisor de escritorio que ya no gestiona casos (cambió de perfil o se dio de baja) deja los suyos en la bandeja
$escVigentes = sgsCasosVtEscritorios($pdo);
$normalizar = static function (array $c) use ($escVigentes): array {
    if ($c['escritorio_id'] !== null && !isset($escVigentes[(int)$c['escritorio_id']])) { $c['escritorio_id'] = null; $c['escritorio_nombre'] = null; }
    return $c;
};
$buscar = static function (int $id) use ($pdo, $usuario, $perm, $desde, $nombres, $normalizar): ?array {
    $p = [':id' => $id];
    $st = $pdo->prepare("SELECT c.*, $nombres $desde WHERE c.id = :id AND " . sgsCasosVtAlcanceSql($usuario, $perm, $p));
    $st->execute($p);
    $c = $st->fetch(PDO::FETCH_ASSOC);
    return $c ? $normalizar($c) : null;
};

// Qué puede hacer el usuario con el caso. Escritorio trabaja los casos a su cargo o de la bandeja (los que registró y pasaron a
// otro supervisor de escritorio solo los consulta); el líder, todos los que ve.
$acciones = static function (array $c) use ($perm, $uid): array {
    $derivado = $c['estado_escritorio'] === SGS_CASOS_VT_DERIVADO;
    $esc = $perm['gestionar'] && ($perm['todos'] || $c['escritorio_id'] === null || (int)$c['escritorio_id'] === $uid);
    $esCampo = !$perm['gestionar'] && $perm['atender'] && $derivado && (int)$c['supervisor_id'] === $uid;
    $abierto = $esCampo && $c['validacion_campo'] !== 'Confirmado';
    $atiende = $c['atencion_inicio'] !== null;
    return [
        'editar' => $esc || (!$perm['gestionar'] && $perm['solicitud'] && $c['tipo'] === 'Back Office' && (int)$c['registrado_por'] === $uid && $c['estado_escritorio'] === null),
        // Campo da su estado con el caso iniciado; mientras escritorio no lo valida, lo corrige sin volver a iniciarlo
        'campo' => $esc ? $derivado : $abierto && ($atiende || $c['estado_campo'] !== null),
        'iniciar' => $abierto && !$atiende && $c['estado_campo'] === null,
        'dejar' => $esCampo && $atiende,
        'validar' => $esc && $derivado,
        'mover' => $esc && ($c['estado_escritorio'] === null || ($derivado && $c['estado_campo'] === null)),
        'escritorio' => $esc && $perm['todos'],
        'cerrado' => $esCampo && $c['validacion_campo'] === 'Confirmado',
        'borrar' => $perm['borrar'], // 2026-12-30: cualquiera de los que ve (líder técnico y escritorio)
    ];
};
// Lo que se muestra. A Back Office: el estado de campo sin confirmar queda «En validación», sin su detalle.
$publico = static function (array $c, bool $detalle = false) use ($perm, $acciones, $normalizar): array {
    $c = $normalizar($c);
    $oculto = $perm['solo_bo'] && $c['estado_campo'] !== null && $c['validacion_campo'] !== 'Confirmado';
    $d = [
        'id' => (int)$c['id'], 'tipo' => $c['tipo'], 'codigo' => sgsCasoVtTitulo($c), 'version' => (int)$c['version'],
        'registrado_por' => $c['registrado_por_nombre'], 'fecha_registro' => $c['fecha_registro'],
        'ubicacion' => "{$c['departamento']}|{$c['provincia']}|{$c['distrito']}", 'distrito' => $c['distrito'], 'direccion' => $c['direccion'],
        'coordenada' => $c['latitud'] !== null ? (float)$c['latitud'] . ',' . (float)$c['longitud'] : '',
        'orden_id' => $c['orden_id'], 'ticket' => $c['ticket'], 'partner' => $c['partner'], 'cuadrilla' => $c['cuadrilla'],
        'motivo_cancelacion' => $c['motivo_cancelacion'], 'solicitante_nombre' => $c['solicitante_nombre'],
        'solicitante_dni' => $c['solicitante_dni'], 'solicitud' => $c['solicitud'],
        'estado_escritorio' => $c['estado_escritorio'], 'fecha_visita' => $c['fecha_visita'], 'autorizacion' => $c['autorizacion'],
        'escritorio_id' => $c['escritorio_id'] !== null ? (int)$c['escritorio_id'] : null,
        'escritorio' => $perm['solo_bo'] ? null : $c['escritorio_nombre'],
        'supervisor_id' => $c['supervisor_id'] !== null ? (int)$c['supervisor_id'] : null, 'supervisor' => $c['supervisor_nombre'],
        'asignado_en' => $c['asignado_en'],
        'estado_campo' => $oculto ? 'En validación' : $c['estado_campo'],
        'validacion_campo' => $oculto ? null : $c['validacion_campo'],
        'fecha_visita_campo' => $oculto ? null : $c['fecha_visita_campo'],
        'autorizacion_campo' => $oculto ? null : $c['autorizacion_campo'],
        'devuelto' => !$perm['solo_bo'] && $c['motivo_devolucion'] !== null && $c['estado_campo'] === null,
        'atencion_inicio' => $perm['solo_bo'] ? null : $c['atencion_inicio'], // Back Office no ve el avance de campo
        // Estado de Phoenix de la última orden del ticket (2026-12-29); null = el caso no tiene ticket
        'phoenix' => trim((string)$c['ticket']) === '' ? null : ['orden' => $c['phoenix_orden'], 'estado' => $c['phoenix_estado'],
            'desde' => $c['phoenix_desde'], 'ordenes' => $c['phoenix_ordenes'] === null ? null : (int)$c['phoenix_ordenes'], 'revisado' => $c['phoenix_revisado']],
        'puede' => $acciones($c),
    ];
    if ($detalle) $d += [
        'tipo_trabajo' => $c['tipo_trabajo'], 'detalle_cuadrilla' => $c['detalle_cuadrilla'],
        'es_cliente_win' => $c['es_cliente_win'] === null ? null : (int)$c['es_cliente_win'], 'detalle_solicitud' => $c['detalle_solicitud'],
        'compete_win' => $c['compete_win'], 'detalle_escritorio' => $c['detalle_escritorio'],
        'detalle_campo' => $oculto ? null : $c['detalle_campo'],
        'motivo_devolucion' => $perm['solo_bo'] ? null : $c['motivo_devolucion'],
    ];
    return $d;
};

if ($action === 'lista') {
    $p = [];
    $donde = [sgsCasosVtAlcanceSql($usuario, $perm, $p)];
    $q = trim((string)($_GET['q'] ?? ''));
    if ($q !== '') {
        $p[':qid'] = preg_match('/^(?:BO-?)?0*(\d{1,9})$/i', $q, $m) && stripos($q, 'BO') === 0 ? (int)$m[1] : 0;
        // Cada marcador una sola vez: la conexión no simula las consultas preparadas (ATTR_EMULATE_PREPARES = false)
        $p[':qorden'] = $p[':qticket'] = $p[':qdni'] = addcslashes($q, '%_\\') . '%';
        $p[':qnombre'] = $p[':qdir'] = $p[':qdist'] = $p[':qmotivo'] = $p[':qsol'] = '%' . addcslashes($q, '%_\\') . '%';
        $donde[] = '(c.id = :qid OR c.orden_id LIKE :qorden OR c.ticket LIKE :qticket OR c.solicitante_dni LIKE :qdni OR c.solicitante_nombre LIKE :qnombre
            OR c.direccion LIKE :qdir OR c.distrito LIKE :qdist OR c.motivo_cancelacion LIKE :qmotivo OR c.solicitud LIKE :qsol)';
    }
    // Varios valores por filtro (2026-12-29): un caso entra si cumple cualquiera de los elegidos
    $valores = static fn(string $k): array => array_slice(array_values(array_unique(array_filter(array_map('strval', (array)($_GET[$k] ?? [])), 'strlen'))), 0, 50);
    $estadosEscritorio = array_unique(array_merge(array_keys(sgsCasosVtEstados('Avería')), array_keys(sgsCasosVtEstados('Back Office'))));
    $porEstado = [];
    foreach ($valores('estado') as $i => $estado) {
        if ($estado === 'Por revisar') $porEstado[] = 'c.estado_escritorio IS NULL';
        elseif ($estado === 'Pendiente en campo') $porEstado[] = "(c.estado_escritorio = $derivadoSql AND " . ($perm['solo_bo'] ? "COALESCE(c.validacion_campo, '') <> 'Confirmado')" : 'c.estado_campo IS NULL)');
        elseif ($estado === 'En atención en campo' && !$perm['solo_bo']) $porEstado[] = 'EXISTS (SELECT 1 FROM casos_vt_atenciones a WHERE a.caso_id = c.id AND a.supervisor_id = c.supervisor_id AND a.fin IS NULL)';
        elseif ($estado === 'Por validar' && !$perm['solo_bo']) $porEstado[] = $porValidarSql;
        elseif (in_array($estado, $estadosEscritorio, true)) { $porEstado[] = "c.estado_escritorio = :estado$i"; $p[":estado$i"] = $estado; }
    }
    if ($porEstado) $donde[] = '(' . implode(' OR ', $porEstado) . ')';
    if ($perm['gestionar'] || $perm['todos']) {
        foreach (['supervisor' => 'c.supervisor_id', 'registrado' => 'c.registrado_por'] as $k => $col) {
            $ids = array_filter(array_map('intval', $valores($k)), static fn(int $v): bool => $v > 0);
            if ($ids) $donde[] = "$col IN (" . implode(',', $ids) . ')'; // enteros
        }
    }
    // Totales por tipo con los mismos filtros (para las pestañas), luego la página del tipo elegido
    $st = $pdo->prepare('SELECT c.tipo, COUNT(*) FROM casos_vt c WHERE ' . implode(' AND ', $donde) . ' GROUP BY c.tipo');
    $st->execute($p);
    $porTipo = array_fill_keys(SGS_CASOS_VT_TIPOS, 0);
    foreach ($st->fetchAll(PDO::FETCH_KEY_PAIR) as $t => $n) $porTipo[$t] = (int)$n;
    $tipo = (string)($_GET['tipo'] ?? '');
    if (in_array($tipo, SGS_CASOS_VT_TIPOS, true)) { $donde[] = 'c.tipo = :tipo'; $p[':tipo'] = $tipo; }
    $offset = max(0, (int)($_GET['offset'] ?? 0));
    $st = $pdo->prepare("SELECT $columnasLista, $nombres $desde WHERE " . implode(' AND ', $donde) . " ORDER BY c.id DESC LIMIT 51 OFFSET $offset");
    $st->execute($p);
    $filas = $st->fetchAll(PDO::FETCH_ASSOC);
    $r = ['status' => 'success', 'data' => array_map($publico, array_slice($filas, 0, 50)), 'hay_mas' => count($filas) > 50, 'por_tipo' => $porTipo];
    if ($offset === 0) {
        // Estados de campo que esperan validación (aviso de escritorio) y quiénes registraron (filtro «Registrado por»)
        $pb = [];
        if ($perm['gestionar']) { // solo los que puede validar: a su cargo o de la bandeja (el líder, todos)
            if (!$perm['todos']) $pb[':pvu'] = $uid;
            $st = $pdo->prepare('SELECT COUNT(*) FROM casos_vt c WHERE ' . sgsCasosVtAlcanceSql($usuario, $perm, $pb) . " AND c.estado_escritorio = $derivadoSql AND $porValidarSql"
                . ($perm['todos'] ? '' : ' AND (c.escritorio_id = :pvu OR ' . sgsCasosVtBandejaSql() . ')'));
            $st->execute($pb);
            $r['por_validar'] = (int)$st->fetchColumn();
        }
        if ($perm['gestionar'] || $perm['todos']) {
            $pb = [];
            $st = $pdo->prepare('SELECT DISTINCT r.id, r.nombre_completo FROM casos_vt c JOIN usuarios r ON r.id = c.registrado_por WHERE '
                . sgsCasosVtAlcanceSql($usuario, $perm, $pb) . ' ORDER BY r.nombre_completo LIMIT 200');
            $st->execute($pb);
            $r['registrantes'] = $st->fetchAll(PDO::FETCH_NUM);
        }
    }
    $salir(200, $r);
}

if ($action === 'detalle') {
    $c = $buscar((int)($_GET['id'] ?? 0));
    if (!$c) $error(404, 'El caso no existe o no está a tu cargo.');
    $st = $pdo->prepare('SELECT h.accion, h.interno, h.fecha_registro, u.nombre_completo AS usuario FROM casos_vt_historial h
        JOIN usuarios u ON u.id = h.usuario_id WHERE h.caso_id = :id' . ($perm['solo_bo'] ? ' AND h.interno = 0' : '') . ' ORDER BY h.id DESC LIMIT 100');
    $st->execute([':id' => (int)$c['id']]);
    $salir(200, ['status' => 'success', 'data' => $publico($c, true), 'historial' => $st->fetchAll(PDO::FETCH_ASSOC)]);
}

if (in_array($action, ['orden', 'supervisores', 'tablero', 'mover'], true) && !$perm['gestionar']) $error(403, 'Solo para el supervisor de escritorio.');

if ($action === 'orden') {
    $numero = ltrim((string)preg_replace('/\D/', '', (string)($_GET['numero'] ?? '')), '0');
    if ($numero === '' || strlen($numero) > 12) $error(400, 'Ingresa el OrdenId (solo números).', 'orden_id');
    // ¿Ya tiene un caso abierto? Se revisan todos los casos, pero solo se dice la fecha
    $st = $pdo->prepare("SELECT c.fecha_registro FROM casos_vt c WHERE c.orden_id = :o AND c.id <> :id AND $abiertoSql ORDER BY c.id DESC LIMIT 1");
    $st->execute([':o' => $numero, ':id' => (int)($_GET['id'] ?? 0)]);
    $abierto = $st->fetchColumn();
    $r = ['status' => 'success', 'numero' => $numero, 'duplicado' => $abierto ? date('d/m/Y', strtotime((string)$abierto)) : null, 'orden' => null];
    if (!WinboService::conectado()) $salir(200, $r + ['message' => 'Phoenix no está activo: ingresa los datos de la orden manualmente.']);
    try {
        $o = (new WinboService())->buscarOrden($numero);
        if (!$o) $salir(200, $r + ['message' => 'No se encontró esta orden en Phoenix: revisa el número o llena los datos a mano.']);
        $cuadrilla = trim((string)($o['cuadrilla'] ?? ''));
        $partner = '';
        if ($cuadrilla !== '') {
            $st = $pdo->prepare('SELECT p.nombre_partner FROM tecnicos t JOIN partners p ON p.id = t.partner_id WHERE t.nombre_tecnico = :c LIMIT 1');
            $st->execute([':c' => $cuadrilla]);
            $partner = (string)($st->fetchColumn() ?: '');
        }
        $r['orden'] = ['ticket' => trim((string)($o['ticket'] ?? '')), 'direccion' => trim((string)($o['direccion'] ?? '')),
            'cuadrilla' => $cuadrilla, 'partner' => $partner, 'estado' => trim((string)($o['estado'] ?? ''))];
        $salir(200, $r + ['message' => 'Datos de la orden cargados.']);
    } catch (Throwable $e) {
        win_log_error('casos_vt_orden', $e->getMessage());
        $salir(200, $r + ['message' => 'No se pudo consultar Phoenix: ingresa los datos de la orden manualmente.']);
    }
}

if ($action === 'supervisores') $salir(200, ['status' => 'success', 'data' => sgsCasosVtSupervisoresPara($pdo, $perm, $usuario)]);

if ($action === 'tablero') {
    $p = [];
    $st = $pdo->prepare("SELECT $columnasLista, $nombres $desde WHERE " . sgsCasosVtAlcanceSql($usuario, $perm, $p) . " AND $abiertoSql ORDER BY c.id DESC LIMIT 301");
    $st->execute($p);
    $filas = $st->fetchAll(PDO::FETCH_ASSOC);
    $salir(200, ['status' => 'success', 'supervisores' => sgsCasosVtSupervisoresPara($pdo, $perm, $usuario),
        'casos' => array_map($publico, array_slice($filas, 0, 300)), 'hay_mas' => count($filas) > 300, 'hoy' => date('d/m/Y')]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !in_array($action, ['guardar', 'mover', 'receptores', 'atencion', 'phoenix', 'borrar'], true)) $error(400, 'Acción no válida.');

// ---------- Estado de Phoenix al momento (2026-12-29): «Actualizar» en el caso; lo puede pedir quien ve el caso ----------
if ($action === 'phoenix') {
    $c = $buscar((int)($_POST['id'] ?? 0));
    if (!$c) $error(404, 'El caso no existe o no está a tu cargo.');
    if (trim((string)$c['ticket']) === '') $error(409, 'Este caso no tiene ticket: no hay nada que buscar en Phoenix.');
    if (!WinboService::conectado()) $error(503, 'Phoenix no está activo en el sistema.');
    $antes = $c['phoenix_revisado'];
    if ($antes === null || strtotime((string)$antes) < time() - 60) { // dos clics seguidos no vuelven a consultar
        try { sgsCasosVtPhoenixActualizar($pdo, [(int)$c['id']]); }
        catch (Throwable $e) {
            win_log_error('casos_vt_phoenix', $e->getMessage(), ['caso' => (int)$c['id']]);
            $error(502, 'No se pudo consultar Phoenix. Intenta de nuevo en unos minutos.');
        }
        $c = $buscar((int)$c['id']);
    }
    $sinRespuesta = $c['phoenix_revisado'] === $antes && ($antes === null || strtotime((string)$antes) < time() - 60);
    $salir(200, ['status' => 'success', 'phoenix' => $publico($c)['phoenix'],
        'message' => $sinRespuesta ? 'Phoenix no respondió por este ticket: queda lo último que se supo.' : 'Estado de Phoenix al día.']);
}

// ---------- Quién recibe la bandeja (2026-12-28, pedido del usuario: «el líder técnico puede poner qué usuario de escritorio va a ver
// también los casos de Back Office»). Sin nadie elegido, la bandeja la ven todos los de escritorio. ----------
if ($action === 'receptores') {
    if (!$perm['bandeja']) $error(403, 'Solo el líder técnico o el administrador eligen quién recibe Back Office.');
    $escritorios = sgsCasosVtElegiblesBandeja($pdo);
    $ids = array_values(array_unique(array_map('intval', (array)($_POST['ids'] ?? []))));
    foreach ($ids as $id) if (!isset($escritorios[$id])) $error(400, 'Elige solo supervisores de escritorio vigentes (sin «Ver de todos»).');
    $pdo->beginTransaction();
    $pdo->exec('DELETE FROM casos_vt_receptores');
    $st = $pdo->prepare('INSERT INTO casos_vt_receptores (usuario_id, asignado_por) VALUES (:u, :p)');
    foreach ($ids as $id) $st->execute([':u' => $id, ':p' => $uid]);
    $pdo->commit();
    $salir(200, ['status' => 'success', 'message' => $ids
        ? 'Listo: Back Office le llega a ' . implode(', ', array_map(static fn($id) => $escritorios[$id], $ids)) . '. Los demás de escritorio ven solo sus casos.'
        : 'Listo: no elegiste a nadie, así que Back Office lo ven todos los de escritorio.']);
}

// ---------- Guardar ----------
$texto = static function (string $campo, int $max, bool $obligatorio, string $nombre) use ($error): ?string {
    $v = trim((string)($_POST[$campo] ?? ''));
    if ($v === '') { if ($obligatorio) $error(400, "Completa: $nombre.", $campo); return null; }
    if (mb_strlen($v) > $max) $error(400, "$nombre: máximo $max caracteres.", $campo);
    return $v;
};
$deLista = static function (string $campo, array $lista, ?string $actual, bool $obligatorio, string $nombre) use ($error): ?string {
    $v = trim((string)($_POST[$campo] ?? ''));
    if ($v === '') { if ($obligatorio) $error(400, "Elige: $nombre.", $campo); return null; }
    if (!in_array($v, $lista, true) && $v !== $actual) $error(400, "$nombre: elige una opción de la lista.", $campo);
    return $v;
};
$fecha = static function (string $campo, ?string $actual, string $nombre) use ($error, $hoy): string {
    $v = trim((string)($_POST[$campo] ?? ''));
    if ($v === '') $error(400, "Completa: $nombre.", $campo);
    $d = DateTime::createFromFormat('!Y-m-d', $v);
    if (!$d || $d->format('Y-m-d') !== $v) $error(400, "$nombre: fecha no válida.", $campo);
    if ($v !== $actual && $v < $hoy) $error(400, 'La fecha de visita no puede ser anterior a hoy.', $campo);
    return $v;
};
$ubicacion = static function (?array $c) use ($pdo, $error): array {
    $v = trim((string)($_POST['ubicacion'] ?? ''));
    $actual = $c ? "{$c['departamento']}|{$c['provincia']}|{$c['distrito']}" : null;
    if ($v === '') $error(400, 'Elige el distrito del cliente.', 'ubicacion');
    if ($v !== $actual && !in_array($v, array_column(sgsCasosVtDistritos($pdo), 'valor'), true)) $error(400, 'Elige un distrito de Lima de la lista.', 'ubicacion');
    return explode('|', $v, 3);
};
// Se compara como texto: la base devuelve texto y los valores nuevos se arman igual (coordenadas con 7 decimales)
$mismo = static fn($a, $b): bool => (string)($a ?? '') === (string)($b ?? '');
$cambiaron = static function (?array $c, array $n, array $campos) use ($mismo): array {
    return array_values(array_filter($campos, static fn($k) => !$mismo($c[$k] ?? null, $n[$k] ?? null)));
};
const CVT_ETIQUETAS = ['tipo' => 'tipo de VT', 'orden_id' => 'OrdenId', 'tipo_trabajo' => 'tipo de trabajo', 'ticket' => 'ticket cliente',
    'partner' => 'partner', 'cuadrilla' => 'cuadrilla', 'latitud' => 'coordenada', 'longitud' => 'coordenada', 'detalle_cuadrilla' => 'detalle cuadrilla',
    'motivo_cancelacion' => 'motivo de cancelación', 'solicitante_nombre' => 'nombre', 'solicitante_dni' => 'DNI', 'es_cliente_win' => '¿es cliente WIN?',
    'solicitud' => 'solicitud', 'detalle_solicitud' => 'detalle de solicitud', 'compete_win' => '¿compete a WIN?', 'departamento' => 'distrito',
    'provincia' => 'distrito', 'distrito' => 'distrito', 'direccion' => 'dirección', 'detalle_escritorio' => 'detalle de escritorio',
    'fecha_visita' => 'fecha de visita', 'autorizacion' => 'autorización'];
const CVT_CAMPO = ['estado_campo', 'detalle_campo', 'fecha_visita_campo', 'autorizacion_campo'];
const CVT_SIN_CAMPO = ['supervisor_id' => null, 'asignado_en' => null, 'estado_campo' => null, 'detalle_campo' => null, 'fecha_visita_campo' => null,
    'autorizacion_campo' => null, 'validacion_campo' => null, 'motivo_devolucion' => null];
// Guarda el caso y su historial ([texto, interno]) en una sola transacción; con «version» no pisa el cambio de otra persona.
// $cerrar (2026-12-29): si el caso tenía una atención de campo abierta, la termina con ese resultado.
$escribir = static function (?array $c, array $n, array $entradas, ?string $cerrar = null) use ($pdo, $uid, $error): int {
    // Estado de Phoenix (2026-12-29): con otro ticket, lo consultado antes ya no vale (se borra en el mismo guardado) y el nuevo se
    // consulta después de responder
    $otroTicket = array_key_exists('ticket', $n) && strtoupper(sgsPrimerTicket((string)$n['ticket'])) !== strtoupper(sgsPrimerTicket((string)($c['ticket'] ?? '')));
    if ($otroTicket) $n += array_fill_keys(['phoenix_orden', 'phoenix_estado', 'phoenix_desde', 'phoenix_ordenes', 'phoenix_revisado', 'phoenix_intento'], null);
    $p = [];
    foreach ($n as $k => $v) $p[":$k"] = $v;
    $pdo->beginTransaction();
    try {
        if ($c === null) {
            $pdo->prepare('INSERT INTO casos_vt (' . implode(', ', array_keys($n)) . ') VALUES (' . implode(', ', array_keys($p)) . ')')->execute($p);
            $id = (int)$pdo->lastInsertId();
        } else {
            $p[':id'] = (int)$c['id'];
            $p[':version'] = (int)$c['version'];
            $st = $pdo->prepare('UPDATE casos_vt SET ' . implode(', ', array_map(static fn($k) => "$k = :$k", array_keys($n))) . ', version = version + 1 WHERE id = :id AND version = :version');
            $st->execute($p);
            if ($st->rowCount() !== 1) {
                $pdo->rollBack();
                $error(409, 'Otra persona cambió este caso mientras lo veías. Ciérralo y vuelve a abrirlo para ver lo último.');
            }
            $id = (int)$c['id'];
        }
        if ($c !== null && $cerrar !== null) {
            $pdo->prepare('UPDATE casos_vt_atenciones SET fin = NOW(), resultado = :r WHERE caso_id = :c AND fin IS NULL')
                ->execute([':r' => mb_substr($cerrar, 0, 80), ':c' => $id]);
        }
        $h = $pdo->prepare('INSERT INTO casos_vt_historial (caso_id, usuario_id, accion, interno) VALUES (:c, :u, :a, :i)');
        foreach ($entradas as [$accion, $interno]) $h->execute([':c' => $id, ':u' => $uid, ':a' => mb_substr($accion, 0, 1000), ':i' => $interno ? 1 : 0]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    if ($otroTicket && sgsPrimerTicket((string)$n['ticket']) !== '') sgsCasosVtPhoenixTrasLaVisita([$id]);
    return $id;
};
$avisar = static function (?int $para, string $titulo, string $mensaje, ?int $casoId) use ($pdo, $uid): void {
    if ($para && $para !== $uid) sgsCasosVtAvisar($pdo, $para, $titulo, $mensaje, $casoId);
};

// ---------- El supervisor de campo inicia el caso o deja de atenderlo (2026-12-29, pedido del usuario: «tener la opción de iniciar
// ese caso para que pueda aparecer en la línea de tiempo. Y ver cómo va el proceso»). Termina al dar su estado (ruta campo). ----------
if ($action === 'atencion') {
    $c = $buscar((int)($_POST['id'] ?? 0));
    if (!$c) $error(404, 'El caso no existe o no está a tu cargo.');
    $a = $acciones($c);
    $titulo = sgsCasoVtTitulo($c);
    $dejar = ($_POST['paso'] ?? '') === 'dejar';
    if ($dejar && !$a['dejar']) $error(409, 'No estás atendiendo este caso.');
    if (!$dejar) {
        if (!$a['iniciar']) $error(409, $c['atencion_inicio'] !== null ? 'Ya iniciaste este caso.' : ($a['cerrado'] ? 'Escritorio ya confirmó este estado y no se puede cambiar.'
            : ($a['campo'] ? 'Ya diste el estado de este caso.' : 'Este caso no está a tu cargo.')));
        // Como con las supervisiones: con su turno de hoy abierto (si su perfil registra turno)
        if (Auth::registraTurno($usuario)) {
            $st = $pdo->prepare('SELECT fin_turno FROM asistencia_supervisores WHERE supervisor_id = :s AND fecha = CURRENT_DATE() LIMIT 1');
            $st->execute([':s' => $uid]);
            $turno = $st->fetch(PDO::FETCH_ASSOC);
            if (!$turno) $error(403, 'Inicia tu turno de hoy para iniciar casos.');
            if ($turno['fin_turno'] !== null) $error(403, 'Ya finalizaste tu turno de hoy: no puedes iniciar casos.');
        }
    }
    $pdo->beginTransaction();
    try {
        if ($dejar) {
            $pdo->prepare("UPDATE casos_vt_atenciones SET fin = NOW(), resultado = 'Dejó de atenderlo sin dar el estado' WHERE caso_id = :c AND supervisor_id = :u AND fin IS NULL")
                ->execute([':c' => (int)$c['id'], ':u' => $uid]);
        } else {
            $pdo->prepare('SELECT id FROM usuarios WHERE id = :u FOR UPDATE')->execute([':u' => $uid]); // dos toques a la vez: uno espera al otro
            // Si escritorio lo reasigna en ese mismo instante, uno espera al otro y no queda una atención colgada
            $st = $pdo->prepare('SELECT supervisor_id, estado_escritorio, estado_campo FROM casos_vt WHERE id = :c FOR UPDATE');
            $st->execute([':c' => (int)$c['id']]);
            $ahora = $st->fetch(PDO::FETCH_ASSOC);
            if (!$ahora || (int)$ahora['supervisor_id'] !== $uid || $ahora['estado_escritorio'] !== SGS_CASOS_VT_DERIVADO || $ahora['estado_campo'] !== null) {
                $pdo->rollBack();
                $error(409, 'Este caso cambió mientras lo veías. Vuelve a abrirlo para ver lo último.');
            }
            if ($otro = sgsCasosVtAtencionAbierta($pdo, $uid)) {
                $pdo->rollBack();
                $error(409, $otro['id'] === (int)$c['id'] ? 'Ya iniciaste este caso.' : "Ya estás atendiendo {$otro['codigo']}: da su estado o deja de atenderlo para iniciar otro.");
            }
            $pdo->prepare('INSERT INTO casos_vt_atenciones (caso_id, supervisor_id, inicio) VALUES (:c, :u, NOW())')->execute([':c' => (int)$c['id'], ':u' => $uid]);
        }
        $pdo->prepare('INSERT INTO casos_vt_historial (caso_id, usuario_id, accion, interno) VALUES (:c, :u, :a, 1)')
            ->execute([':c' => (int)$c['id'], ':u' => $uid, ':a' => $dejar ? 'Dejó de atender el caso sin dar el estado' : 'Inició el caso en campo']);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    $salir(200, ['status' => 'success', 'message' => $dejar ? "Dejaste de atender $titulo: sigue pendiente a tu cargo." : "Iniciaste $titulo. Cuando termines, da su estado."]);
}

// ---------- Borrar un caso registrado por error (2026-12-30, pedido del usuario: «que el perfil del líder técnico y de los supervisores
// de escritorio puedan borrar los casos mal subidos»). Permiso «Borrar casos»; solo los casos que ve y con el motivo. El historial y
// la atención de campo se borran con el caso (ON DELETE CASCADE); también sus avisos, que ya no abrirían nada. Avisa a quien lo
// registró y a los supervisores a cargo, y deja una copia completa en el registro de auditoría (08_LOGS/backend). ----------
if ($action === 'borrar') {
    if (!$perm['borrar']) $error(403, 'No tienes permiso para borrar casos.');
    $c = $buscar((int)($_POST['id'] ?? 0));
    if (!$c) $error(404, 'El caso no existe o no está a tu cargo.');
    if ((int)($_POST['version'] ?? 0) !== (int)$c['version']) $error(409, 'Otra persona cambió este caso mientras lo veías. Ciérralo y vuelve a abrirlo para ver lo último.');
    $motivo = trim((string)($_POST['motivo'] ?? ''));
    if (mb_strlen($motivo) < 5) $error(400, 'Escribe por qué lo borras (al menos 5 caracteres).', 'motivo');
    $motivo = mb_substr($motivo, 0, 500);
    $id = (int)$c['id'];
    $titulo = sgsCasoVtTitulo($c);
    $st = $pdo->prepare('SELECT * FROM casos_vt WHERE id = :id');
    $st->execute([':id' => $id]);
    $copia = $st->fetch(PDO::FETCH_ASSOC);
    $st = $pdo->prepare('SELECT usuario_id, accion, interno, fecha_registro FROM casos_vt_historial WHERE caso_id = :id ORDER BY id');
    $st->execute([':id' => $id]);
    $historial = $st->fetchAll(PDO::FETCH_ASSOC);
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('DELETE FROM casos_vt WHERE id = :id AND version = :version');
        $st->execute([':id' => $id, ':version' => (int)$c['version']]);
        if ($st->rowCount() !== 1) {
            $pdo->rollBack();
            $error(409, 'Otra persona cambió este caso mientras lo veías. Ciérralo y vuelve a abrirlo para ver lo último.');
        }
        $pdo->prepare('DELETE FROM notificaciones WHERE url_destino = :url')->execute([':url' => sgsCasosVtUrl($id)]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    win_log_error('audit_caso_vt_deleted', "Caso VT borrado: $titulo", ['caso_id' => $id, 'motivo' => $motivo, 'copia' => $copia, 'historial' => $historial]);
    $avisados = array_unique(array_filter([(int)$c['registrado_por'], (int)$c['supervisor_id'], (int)$c['escritorio_id']]));
    foreach ($avisados as $para) $avisar($para, "Caso VT borrado: $titulo", "{$usuario['nombre']} lo borró. Motivo: $motivo", null);
    $salir(200, ['status' => 'success', 'message' => "$titulo borrado. Quedó una copia en el registro de auditoría."]);
}

if ($action === 'mover') {
    $c = $buscar((int)($_POST['id'] ?? 0));
    if (!$c) $error(404, 'El caso no existe o no está a tu cargo.');
    if ((int)($_POST['version'] ?? 0) !== (int)$c['version']) $error(409, 'Otra persona cambió este caso. Se actualizó el tablero.');
    $a = $acciones($c);
    if (!$a['editar']) $error(409, 'Este caso está a cargo de otro supervisor de escritorio: solo puedes consultarlo.');
    if (!$a['mover']) $error(409, 'Solo se mueven los casos «Por revisar» o pendientes de atención.');
    $destino = (int)($_POST['supervisor'] ?? 0);
    $antes = $c['supervisor_id'] !== null ? (int)$c['supervisor_id'] : null;
    if ($destino === (int)$antes) $salir(200, ['status' => 'success', 'message' => 'El caso ya estaba ahí.']);
    $sups = sgsCasosVtSupervisores($pdo);
    if ($destino > 0 && !isset($sups[$destino])) $error(400, 'Ese supervisor no atiende casos de visita técnica.');
    $n = ['estado_escritorio' => $destino ? SGS_CASOS_VT_DERIVADO : null, 'fecha_visita' => null, 'autorizacion' => null]
        + CVT_SIN_CAMPO;
    if ($destino) { $n['supervisor_id'] = $destino; $n['asignado_en'] = date('Y-m-d H:i:s'); }
    $entradas = [[$destino ? 'Asignó a ' . $sups[$destino]['nombre'] . ($antes ? " (antes: {$c['supervisor_nombre']})" : '') : "Quitó a {$c['supervisor_nombre']}. Queda por asignar", false]];
    // Si estaba en la bandeja, lo toma quien lo mueve (el líder lo deja en la bandeja: lo elige en la ventana)
    if ($c['escritorio_id'] === null && !$perm['todos']) { $n['escritorio_id'] = $uid; $entradas[] = ['Tomó el caso (supervisor de escritorio a cargo)', true]; }
    $id = $escribir($c, $n, $entradas, $destino ? 'Pasó a otro supervisor' : 'Quedó por asignar');
    $titulo = sgsCasoVtTitulo($c);
    if ($destino) $avisar($destino, "Caso VT asignado: $titulo", ($c['motivo_cancelacion'] ?? $c['solicitud']) . " · {$c['distrito']}, {$c['direccion']}. Te lo asignó {$usuario['nombre']}.", $id);
    $salir(200, ['status' => 'success', 'message' => "$titulo: " . ($destino ? 'asignado a ' . $sups[$destino]['nombre'] : 'por asignar') . '.']);
}

// guardar: escritorio, campo o Back Office según quién guarda
$id = (int)($_POST['id'] ?? 0);
$c = null;
if ($id > 0) {
    $c = $buscar($id);
    if (!$c) $error(404, 'El caso no existe o no está a tu cargo.');
    if ((int)($_POST['version'] ?? 0) !== (int)$c['version']) $error(409, 'Otra persona cambió este caso mientras lo veías. Ciérralo y vuelve a abrirlo para ver lo último.');
    $a = $acciones($c);
    $ruta = $perm['gestionar'] ? ($a['editar'] ? 'escritorio' : '') : ($a['editar'] ? 'back_office' : ($a['campo'] ? 'campo' : ''));
    if ($ruta === '') $error(409, $perm['gestionar'] ? 'Este caso está a cargo de otro supervisor de escritorio: solo puedes consultarlo.'
        : ($a['cerrado'] ? 'Escritorio ya confirmó este estado y no se puede cambiar.'
        : ($a['iniciar'] ? 'Primero inicia el caso: así queda en la línea de tiempo. Luego das su estado.'
        : ($c['tipo'] === 'Back Office' && (int)$c['registrado_por'] === $uid ? 'La solicitud ya está en manos del supervisor de escritorio: solo puedes consultarla.' : 'No puedes cambiar este caso.'))));
} else {
    $ruta = $perm['gestionar'] ? 'escritorio' : ($perm['solicitud'] ? 'back_office' : '');
    if ($ruta === '') $error(403, 'Sin permiso para registrar casos.');
}
$listas = sgsCasosVtListas($pdo);
$titulo = $c ? sgsCasoVtTitulo($c) : '';

if ($ruta === 'campo') {
    $tipo = $c['tipo'];
    $n = ['estado_campo' => $deLista('estado_campo', sgsCasosVtEstadosCampo($tipo), null, false, 'Estado del supervisor de campo')];
    $ec = $n['estado_campo'];
    $n['fecha_visita_campo'] = $tipo !== 'Back Office' && in_array($ec, SGS_CASOS_VT_CON_FECHA, true) ? $fecha('fecha_visita_campo', $c['fecha_visita_campo'], 'Fecha programada de visita') : null;
    $n['autorizacion_campo'] = $tipo !== 'Back Office' && $ec === SGS_CASOS_VT_CON_AUTORIZACION ? $deLista('autorizacion_campo', $listas['autorizacion'], $c['autorizacion_campo'], true, 'Autorización a brindar') : null;
    $n['detalle_campo'] = $texto('detalle_campo', 2000, $ec !== null, 'Detalle supervisor de campo');
    $cambios = $cambiaron($c, $n, CVT_CAMPO);
    if (!$cambios) $salir(200, ['status' => 'success', 'message' => 'No había cambios que guardar.', 'id' => $id]);
    // Con estado: queda «Por validar» y se borra el motivo de la última devolución; sin estado se conserva
    if ($ec !== null) { $n['validacion_campo'] = 'Por validar'; $n['motivo_devolucion'] = null; } else $n['validacion_campo'] = null;
    $privado = [];
    if (in_array('estado_campo', $cambios, true)) $privado[] = 'Estado de campo: ' . ($ec ?? 'Pendiente de atención');
    if (in_array('detalle_campo', $cambios, true) && $n['detalle_campo'] !== null) $privado[] = 'Detalle de campo: ' . $n['detalle_campo'];
    $escribir($c, $n, [[implode('. ', $privado) ?: 'Editó los datos de campo', true]], $ec); // con estado, termina la atención
    if ($ec !== null) $avisar($c['escritorio_id'] !== null ? (int)$c['escritorio_id'] : null, "Caso VT por validar: $titulo", "{$usuario['nombre']} dio el estado «{$ec}». Falta validarlo.", $id);
    $salir(200, ['status' => 'success', 'id' => $id, 'message' => $ec !== null ? 'Guardado. Escritorio debe validar el estado.' : 'Caso guardado.']);
}

// Datos de la solicitud de Back Office (los registra Back Office o escritorio)
$datosSolicitud = static function (?array $c) use ($texto, $deLista, $error, $listas): array {
    $dni = trim((string)($_POST['solicitante_dni'] ?? ''));
    if (!preg_match('/^\d{8}$/', $dni)) $error(400, 'El DNI debe tener 8 dígitos.', 'solicitante_dni');
    $cliente = (string)($_POST['es_cliente_win'] ?? '');
    if (!in_array($cliente, ['1', '0'], true)) $error(400, 'Indica si es cliente WIN.', 'es_cliente_win');
    return ['solicitante_nombre' => $texto('solicitante_nombre', 120, true, 'Nombre'), 'solicitante_dni' => $dni, 'es_cliente_win' => (int)$cliente,
        'solicitud' => $deLista('solicitud', $listas['solicitud'], $c['solicitud'] ?? null, true, 'Solicitud'),
        'detalle_solicitud' => $texto('detalle_solicitud', 2000, true, 'Detalle de solicitud')];
};

if ($ruta === 'back_office') {
    $n = ['tipo' => 'Back Office'] + $datosSolicitud($c);
    [$n['departamento'], $n['provincia'], $n['distrito']] = $ubicacion($c);
    $n['direccion'] = $texto('direccion', 250, true, 'Dirección');
    if ($c === null) {
        $id = $escribir(null, $n + ['registrado_por' => $uid], [['Registró la solicitud: Por revisar', false]]);
        $salir(200, ['status' => 'success', 'id' => $id, 'message' => sprintf('Solicitud BO-%04d registrada: queda Por revisar.', $id)]);
    }
    $cambios = array_values(array_unique(array_map(static fn($k) => CVT_ETIQUETAS[$k], $cambiaron($c, $n, array_keys($n)))));
    if (!$cambios) $salir(200, ['status' => 'success', 'id' => $id, 'message' => 'No había cambios que guardar.']);
    $escribir($c, $n, [['Corrigió: ' . implode(', ', $cambios), false]]);
    $salir(200, ['status' => 'success', 'id' => $id, 'message' => "Solicitud $titulo corregida."]);
}

// Escritorio: todo el caso. Lo que deja de mostrarse se guarda vacío.
$tipo = (string)($_POST['tipo'] ?? ($c['tipo'] ?? ''));
if (!in_array($tipo, SGS_CASOS_VT_TIPOS, true)) $error(400, 'Elige el tipo de VT.', 'tipo');
$av = $tipo !== 'Back Office';
$n = ['tipo' => $tipo];
if ($av) {
    $orden = ltrim((string)preg_replace('/\D/', '', (string)($_POST['orden_id'] ?? '')), '0');
    if ($orden === '' || strlen($orden) > 12) $error(400, 'Ingresa el OrdenId (solo números).', 'orden_id');
    $n += ['orden_id' => $orden, 'tipo_trabajo' => $texto('tipo_trabajo', 120, false, 'Tipo de trabajo'), 'ticket' => $texto('ticket', 60, false, 'Ticket cliente'),
        'partner' => $texto('partner', 120, false, 'Partner'), 'cuadrilla' => $texto('cuadrilla', 150, false, 'Cuadrilla'),
        'latitud' => null, 'longitud' => null, 'detalle_cuadrilla' => $texto('detalle_cuadrilla', 2000, true, 'Detalle cuadrilla'),
        'motivo_cancelacion' => $deLista('motivo_cancelacion', $listas['motivo'], $c['motivo_cancelacion'] ?? null, true, 'Motivo de cancelación')];
    $coord = trim((string)($_POST['coordenada'] ?? ''));
    if ($coord !== '') {
        if (!preg_match('/^(-?\d{1,2}(?:\.\d+)?)\s*,\s*(-?\d{1,3}(?:\.\d+)?)$/', $coord, $m) || abs((float)$m[1]) > 90 || abs((float)$m[2]) > 180) {
            $error(400, 'Coordenada: escribe latitud,longitud (por ejemplo -12.0464,-77.0428).', 'coordenada');
        }
        $n['latitud'] = number_format((float)$m[1], 7, '.', '');
        $n['longitud'] = number_format((float)$m[2], 7, '.', '');
    }
    $n += array_fill_keys(['solicitante_nombre', 'solicitante_dni', 'es_cliente_win', 'solicitud', 'detalle_solicitud', 'compete_win'], null);
} else {
    $n += $datosSolicitud($c) + array_fill_keys(['orden_id', 'tipo_trabajo', 'ticket', 'partner', 'cuadrilla', 'latitud', 'longitud', 'detalle_cuadrilla', 'motivo_cancelacion'], null);
}
[$n['departamento'], $n['provincia'], $n['distrito']] = $ubicacion($c);
$n['direccion'] = $texto('direccion', 250, true, 'Dirección');
$estado = $deLista('estado_escritorio', array_keys(sgsCasosVtEstados($tipo)), null, false, $av ? 'Estado del supervisor de escritorio' : 'Estado supervisor escritorio-Back Office');
$derivado = $estado === SGS_CASOS_VT_DERIVADO;
$n['estado_escritorio'] = $estado;
if (!$av) $n['compete_win'] = $deLista('compete_win', ['Sí', 'No', 'No determinado'], null, $estado !== null, '¿Compete a WIN?');
$n['fecha_visita'] = $av && in_array($estado, SGS_CASOS_VT_CON_FECHA, true) ? $fecha('fecha_visita', $c['fecha_visita'] ?? null, 'Fecha programada de visita') : null;
$n['autorizacion'] = $av && $estado === SGS_CASOS_VT_CON_AUTORIZACION ? $deLista('autorizacion', $listas['autorizacion'], $c['autorizacion'] ?? null, true, 'Autorización a brindar') : null;
$n['detalle_escritorio'] = $av && $estado === null ? null : $texto('detalle_escritorio', 2000, $estado !== null && !$derivado, 'Detalle de supervisor de escritorio');

// Supervisor de campo y parte de campo (escritorio la llena si campo le informa por teléfono)
$supAntes = $c && $c['supervisor_id'] !== null ? (int)$c['supervisor_id'] : null;
$sups = [];
$n += CVT_SIN_CAMPO;
if ($derivado) {
    $sups = sgsCasosVtSupervisores($pdo);
    $sup = (int)($_POST['supervisor_id'] ?? 0);
    if ($sup < 1) $error(400, 'Elige el supervisor de campo a cargo.', 'supervisor_id');
    if (!isset($sups[$sup]) && $sup !== $supAntes) $error(400, 'Ese supervisor no atiende casos de visita técnica.', 'supervisor_id');
    $n['supervisor_id'] = $sup;
    $n['asignado_en'] = $sup === $supAntes ? $c['asignado_en'] : date('Y-m-d H:i:s');
    $ec = $deLista('estado_campo', sgsCasosVtEstadosCampo($tipo), null, false, 'Estado del supervisor de campo');
    $n['estado_campo'] = $ec;
    $n['fecha_visita_campo'] = $av && in_array($ec, SGS_CASOS_VT_CON_FECHA, true) ? $fecha('fecha_visita_campo', $c['fecha_visita_campo'] ?? null, 'Fecha programada de visita (campo)') : null;
    $n['autorizacion_campo'] = $av && $ec === SGS_CASOS_VT_CON_AUTORIZACION ? $deLista('autorizacion_campo', $listas['autorizacion'], $c['autorizacion_campo'] ?? null, true, 'Autorización a brindar (campo)') : null;
    $n['detalle_campo'] = $texto('detalle_campo', 2000, $ec !== null, 'Detalle supervisor de campo');
    // Cambiar de supervisor reinicia la parte de campo (salvo que escritorio la llene en este mismo guardado)
    if ($c && $sup !== $supAntes && $ec === $c['estado_campo']) {
        $n = array_merge($n, array_fill_keys(CVT_CAMPO, null));
        $ec = null;
    }
}
$cambiosCampo = $cambiaron($c, $n, CVT_CAMPO);
$publicas = $privadas = [];
$confirmo = '';
$devolvio = null;
if ($c === null) $publicas[] = 'Registró el caso: ' . ($estado ?? 'Por revisar');
else {
    if (!$mismo($c['estado_escritorio'], $estado)) $publicas[] = 'Estado de escritorio: ' . ($estado ?? 'Por revisar');
    $editados = array_values(array_unique(array_map(static fn($k) => CVT_ETIQUETAS[$k], $cambiaron($c, $n, array_keys(CVT_ETIQUETAS)))));
    if ($editados) $publicas[] = 'Editó: ' . implode(', ', $editados);
}
if ($n['supervisor_id'] !== $supAntes && $n['supervisor_id'] !== null) $publicas[] = 'Asignó a ' . $sups[$n['supervisor_id']]['nombre'] . ($supAntes ? " (antes: {$c['supervisor_nombre']})" : '');
if ($derivado && in_array('estado_campo', $cambiosCampo, true)) $privadas[] = 'Estado de campo: ' . ($n['estado_campo'] ?? 'Pendiente de atención');
if ($derivado && in_array('detalle_campo', $cambiosCampo, true) && $n['detalle_campo'] !== null) $privadas[] = 'Detalle de campo: ' . $n['detalle_campo'];
// Validación de escritorio del estado de campo
if ($derivado && $n['estado_campo'] === null) {
    if ($c && $n['supervisor_id'] === $supAntes) $n['motivo_devolucion'] = $c['motivo_devolucion']; // el mismo supervisor sigue viendo el motivo
} elseif ($derivado) {
    $validacion = (string)($_POST['validacion'] ?? 'Por validar');
    if (!in_array($validacion, ['Por validar', 'Confirmado', 'Devolver'], true)) $error(400, 'Elige la validación del estado de campo.', 'validacion');
    if ($validacion === 'Devolver') {
        $devolvio = $texto('motivo_devolucion', 1000, true, 'Motivo de la devolución');
        $privadas[] = 'Devolvió el estado al supervisor de campo: ' . $devolvio;
        $n['estado_campo'] = null;
        $n['motivo_devolucion'] = $devolvio;
    } else {
        $n['validacion_campo'] = $validacion;
        if ($validacion === 'Por validar' && ($c['validacion_campo'] ?? null) === 'Confirmado' && !$cambiosCampo) $privadas[] = 'Volvió a dejar el estado de campo Por validar';
        if ($validacion === 'Confirmado' && (($c['validacion_campo'] ?? null) !== 'Confirmado' || $cambiosCampo)) {
            $confirmo = 'Confirmó el estado del supervisor: ' . $n['estado_campo'] . ($n['detalle_campo'] !== null ? '. ' . $n['detalle_campo'] : '');
            $n['validado_por'] = $uid;
            $n['validado_en'] = date('Y-m-d H:i:s');
        }
    }
}
// Supervisor de escritorio a cargo: lo elige el líder; si el caso estaba en la bandeja, lo toma quien lo trabaja
$escAntes = $c && $c['escritorio_id'] !== null ? (int)$c['escritorio_id'] : null;
$escNuevo = $c ? $escAntes : $uid;
$escritorios = [];
if ($perm['todos'] && isset($_POST['escritorio_id']) && $_POST['escritorio_id'] !== '') {
    $escNuevo = (int)$_POST['escritorio_id'] ?: null;
    $escritorios = $escVigentes;
    if ($escNuevo !== null && $escNuevo !== $escAntes && !isset($escritorios[$escNuevo])) $error(400, 'Elige un supervisor de escritorio de la lista.', 'escritorio_id');
} elseif ($c && $escAntes === null && ($publicas || $privadas || $confirmo)) $escNuevo = $uid;
$n['escritorio_id'] = $escNuevo;
if ($c && $escNuevo !== $escAntes) {
    $privadas[] = $escNuevo === null ? 'Pasó a la bandeja de escritorio'
        : ($escNuevo === $uid && !isset($escritorios[$escNuevo]) ? 'Tomó el caso (supervisor de escritorio a cargo)' : 'Supervisor de escritorio a cargo: ' . ($escritorios[$escNuevo] ?? $usuario['nombre']));
}
if ($c && !$publicas && !$privadas && !$confirmo && !$cambiaron($c, $n, array_keys($n))) $salir(200, ['status' => 'success', 'id' => $id, 'message' => 'No había cambios que guardar.']);
$entradas = [];
if ($publicas) $entradas[] = [implode('. ', $publicas), false];
if ($privadas || (!$publicas && !$confirmo)) $entradas[] = [implode('. ', $privadas) ?: 'Editó los datos de campo', true]; // Back Office no ve estas entradas
if ($confirmo) $entradas[] = [$confirmo, false];
// Atención de campo abierta (2026-12-29): se cierra si el caso pasa a otro supervisor (o a nadie) o si escritorio da el estado por él
$cerrar = $n['supervisor_id'] !== $supAntes ? ($n['supervisor_id'] === null ? 'Quedó sin supervisor de campo' : 'Pasó a otro supervisor')
    : ($derivado && $n['estado_campo'] !== null ? $n['estado_campo'] : null);
$id = $escribir($c, $c ? $n : $n + ['registrado_por' => $uid], $entradas, $cerrar);
$titulo = sgsCasoVtTitulo(['id' => $id] + $n);

// Avisos en la campana
$causa = ($n['motivo_cancelacion'] ?? $n['solicitud']) . " · {$n['distrito']}, {$n['direccion']}";
if ($n['supervisor_id'] !== null && $n['supervisor_id'] !== $supAntes) $avisar($n['supervisor_id'], "Caso VT asignado: $titulo", "$causa. Te lo asignó {$usuario['nombre']}.", $id);
if ($devolvio !== null) $avisar($n['supervisor_id'], "Caso VT devuelto: $titulo", "Escritorio devolvió tu estado: $devolvio", $id);
if ($c && $escNuevo !== null && $escNuevo !== $escAntes) $avisar($escNuevo, "Caso VT a tu cargo: $titulo", "$causa. Te lo pasó {$usuario['nombre']}.", $id);
if (!$av && $c && (int)$c['registrado_por'] !== $uid) {
    if ($confirmo) $avisar((int)$c['registrado_por'], "Solicitud $titulo atendida", "Estado confirmado: {$n['estado_campo']}.", $id);
    elseif ($estado !== null && !$derivado && !$mismo($c['estado_escritorio'], $estado)) $avisar((int)$c['registrado_por'], "Solicitud $titulo: $estado", "El supervisor de escritorio la marcó «{$estado}».", $id);
}
$mensaje = $confirmo ? 'Estado confirmado' . (!$av ? '. Back Office ya puede verlo.' : '.')
    : ($devolvio !== null ? 'Estado devuelto al supervisor de campo.' : ($c ? 'Caso guardado.' : "$titulo registrado: " . ($estado ?? 'queda Por revisar') . '.'));
$salir(200, ['status' => 'success', 'id' => $id, 'message' => $mensaje]);
