<?php
// 02_BACKEND/src/config/casos_vt.php - Casos de visita técnica (2026-12-24, propuesta del equipo VT; por ahora solo Lima).
// Avería, Post venta y Back Office, aparte de las pendientes de cancelaciones. Escritorio registra el caso (o recibe la
// solicitud de Back Office), le da su estado o lo deriva a un supervisor de campo; campo da su estado y escritorio o el líder
// técnico lo valida (Confirmado o Devuelto con motivo). Pantalla: pages/casos_vt.php; programa: assets/js/casos_vt.js;
// datos y reglas: api/casos_vt.php. Tablas casos_vt y casos_vt_historial (cambio 2026-12-24_02).
// Quién ve qué (pedido del usuario, 2026-12-27): cada trabajador ve lo que registró o tiene a su cargo (Back Office,
// escritorio, campo). Los casos sin supervisor de escritorio forman la bandeja de escritorio. Los líderes («Ver de todos»)
// ven según su alcance (todo el país o sus zonas).
// 2026-12-28 (pedido del usuario: «los supervisores de escritorio ven solo sus casos, y el líder técnico pone qué usuario de
// escritorio ve también los casos de Back Office»): la bandeja (solicitudes de Back Office y casos que quedaron sin escritorio) la
// ven solo los que el líder elige (tabla casos_vt_receptores, permiso «Elegir quién recibe Back Office»); si no eligió a nadie,
// todos los de escritorio, como antes. Y en el tablero, escritorio ve qué supervisor de campo ya tiene un caso de otro escritorio.
// 2026-12-29 (pedido del usuario: «cuando se le asigna algún caso, debería tener la opción de iniciar ese caso para que aparezca en la
// línea de tiempo y ver cómo va el proceso»): el supervisor de campo inicia el caso al atenderlo y lo termina al dar su estado
// (tabla casos_vt_atenciones, cambio 2026-12-29_01). Un caso a la vez; con un caso iniciado no cierra su turno (como con una
// supervisión abierta) y el cierre automático de las 23:59 lo cierra sin estado. Sale en la Línea de tiempo y en el tablero.
// 2026-12-29 (pedido del usuario: «implementa el estado de los tickets… que actualice cada hora… tiene que irse a la última orden para
// validar el estado»): cada caso con ticket guarda el estado de Phoenix de la última orden de su ticket (columnas phoenix_*, cambio
// 2026-12-29_03). Se consulta por n8n cada 10 minutos como mucho, de a 4 tickets (después de mandar una pantalla; cada caso abierto
// se revisa más o menos cada hora), al registrar o cambiar el ticket y con «Actualizar» en el caso: sgsCasosVtPhoenixActualizar y
// sgsCasosVtPhoenixTrasLaVisita.
require_once __DIR__ . '/territorial.php';
require_once __DIR__ . '/../services/WinboService.php'; // estado de Phoenix por ticket (2026-12-29)

/** Dónde se registran casos: departamento => provincias. Por ahora solo Lima Metropolitana; para sumar Callao: 'CALLAO' => ['CALLAO']. */
const SGS_CASOS_VT_UBICACIONES = ['LIMA' => ['LIMA']];
const SGS_CASOS_VT_TIPOS = ['Avería', 'Post venta', 'Back Office'];
const SGS_CASOS_VT_DERIVADO = 'Derivado a supervisor de campo';
/** Estados de escritorio con el color de su insignia. Post venta usa los de Avería. Los de campo: los mismos sin «Derivado…». */
const SGS_CASOS_VT_ESTADOS = [
    'Avería' => ['Caso debe ejecutarse' => 'success', 'Caso ejecutable con autorización' => 'warning', 'Caso no puede ejecutarse' => 'danger',
        SGS_CASOS_VT_DERIVADO => 'primary', 'Derivado a PEXT' => 'secondary'],
    'Back Office' => ['Cliente indica ya resuelto' => 'success', 'Cliente no atiende' => 'secondary', 'Derivado a atención con cuadrilla' => 'warning',
        SGS_CASOS_VT_DERIVADO => 'primary'],
];
/** Estados que piden fecha programada de visita; el de autorización pide además la autorización a brindar. */
const SGS_CASOS_VT_CON_FECHA = ['Caso debe ejecutarse', 'Caso ejecutable con autorización'];
const SGS_CASOS_VT_CON_AUTORIZACION = 'Caso ejecutable con autorización';
/** Listas de catalogo_trabajos: ahí se agregan, se renombran o se desactivan (activo = 0). */
const SGS_CASOS_VT_LISTAS = ['solicitud' => 'vt_solicitud', 'motivo' => 'vt_motivo', 'autorizacion' => 'vt_autorizacion'];

/** Estados de escritorio del tipo: [estado => color]. */
function sgsCasosVtEstados(string $tipo): array
{
    return SGS_CASOS_VT_ESTADOS[$tipo === 'Back Office' ? 'Back Office' : 'Avería'];
}

/** Estados de campo del tipo (sin «Derivado a supervisor de campo»: campo no deriva). */
function sgsCasosVtEstadosCampo(string $tipo): array
{
    return array_values(array_diff(array_keys(sgsCasosVtEstados($tipo)), [SGS_CASOS_VT_DERIVADO]));
}

/** Qué puede hacer el usuario. solo_bo = Back Office: no ve lo interno ni el estado de campo sin confirmar.
 *  solo_postventa = perfil «Vista Post venta»: mira todo el avance de los casos de Post venta, sin cambiar nada. */
function sgsCasosVtPermisos(array $u): array
{
    $p = ['ver' => Auth::puede(Auth::PERM_CASOS_VT_VIEW, $u), 'todos' => Auth::puede(Auth::PERM_CASOS_VT_TODOS, $u),
        'solicitud' => Auth::puede(Auth::PERM_CASOS_VT_SOLICITUD, $u), 'gestionar' => Auth::puede(Auth::PERM_CASOS_VT_GESTIONAR, $u),
        'atender' => Auth::puede(Auth::PERM_CASOS_VT_ATENDER, $u)];
    $p['mapa'] = $p['gestionar'] && Auth::puede(Auth::PERM_CASOS_VT_MAPA, $u); // 2026-12-28: mapa de supervisores
    $p['bandeja'] = Auth::puede(Auth::PERM_CASOS_VT_BANDEJA, $u); // 2026-12-28: elegir quién recibe Back Office
    $p['borrar'] = Auth::puede(Auth::PERM_CASOS_VT_DELETE, $u); // 2026-12-30: borrar casos mal registrados (de los que ve)
    $p['solo_bo'] = $p['solicitud'] && !$p['gestionar'] && !$p['todos'] && !$p['atender'];
    // 2026-12-29: «Ver Post venta» suma todos los casos de Post venta; con solo eso (perfil «Vista Post venta») ve únicamente esos
    $p['postventa'] = Auth::puede(Auth::PERM_CASOS_VT_POSTVENTA, $u);
    $p['solo_postventa'] = $p['postventa'] && !$p['todos'] && !$p['gestionar'] && !$p['solicitud'] && !$p['atender'];
    return $p;
}

/** Opciones activas de las listas, en su orden: ['solicitud' => [...], 'motivo' => [...], 'autorizacion' => [...]]. */
function sgsCasosVtListas(PDO $pdo): array
{
    static $listas = null;
    if ($listas !== null) return $listas;
    $listas = array_fill_keys(array_keys(SGS_CASOS_VT_LISTAS), []);
    $clave = array_flip(SGS_CASOS_VT_LISTAS);
    $st = $pdo->prepare('SELECT lista, nombre FROM catalogo_trabajos WHERE lista IN (?, ?, ?) AND activo = 1 ORDER BY lista, orden, nombre');
    $st->execute(array_values(SGS_CASOS_VT_LISTAS));
    foreach ($st as $f) $listas[$clave[$f['lista']]][] = (string)$f['nombre'];
    return $listas;
}

/** Zonas del líder: null = todas (perfil de todo el país o sin zonas marcadas). */
function sgsCasosVtZonas(int $userId): ?array
{
    return sgsUserAlcance($userId) === 'zonas' ? (sgsUserZones($userId) ?: null) : null;
}

/** Condición SQL (alias c) de los casos que ve el usuario. Cada marcador va una sola vez: la conexión no simula las consultas preparadas. */
function sgsCasosVtAlcanceSql(array $u, array $perm, array &$p): string
{
    $uid = (int)$u['id'];
    // Por referencia: sgsZoneSql agrega sus marcadores a $p (una función flecha trabajaría sobre una copia)
    $zonas = static function () use ($uid, &$p): string { return sgsCasosVtZonas($uid) !== null ? sgsZoneSql(sgsZonaSql('c'), $uid, $p, ':alcz') : '1=1'; };
    if ($perm['todos']) return $zonas();
    $postventa = $perm['postventa'] ? "(c.tipo = 'Post venta' AND " . $zonas() . ')' : '';
    if ($perm['solo_postventa']) return $postventa;
    $p[':alc1'] = $p[':alc2'] = $p[':alc3'] = $uid;
    return '(c.registrado_por = :alc1 OR c.supervisor_id = :alc2 OR c.escritorio_id = :alc3'
        . ($perm['gestionar'] && sgsCasosVtVeBandeja($uid) ? ' OR ' . sgsCasosVtBandejaSql() : '') . ($postventa ? " OR $postventa" : '') . ')';
}

/** Zonas de trabajo (las de sgsZonaDeUbicacion) donde caen los casos: así se eligen los supervisores de campo. */
function sgsCasosVtZonasCubiertas(): array
{
    $zonas = [];
    foreach (SGS_CASOS_VT_UBICACIONES as $dep => $provincias) foreach ($provincias as $prov) $zonas[] = sgsZonaDeUbicacion($dep, $prov);
    return array_values(array_unique($zonas));
}

/** Distritos que se pueden elegir, validados contra ubigeo: [['valor' => 'DEP|PROV|DIST', 'distrito' => …], …]. La API valida con esta lista. */
function sgsCasosVtDistritos(PDO $pdo): array
{
    static $lista = null;
    if ($lista !== null) return $lista;
    $lista = [];
    $st = $pdo->prepare('SELECT distrito FROM ubigeo WHERE departamento = :d AND provincia = :p ORDER BY distrito');
    foreach (SGS_CASOS_VT_UBICACIONES as $dep => $provincias) {
        foreach ($provincias as $prov) {
            $st->execute([':d' => $dep, ':p' => $prov]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $dist) $lista[] = ['valor' => "$dep|$prov|$dist", 'distrito' => (string)$dist];
        }
    }
    return $lista;
}

/** Usuarios activos con el permiso marcado en su perfil (el administrador, que lo tiene todo sin marcarlo, no cuenta): [id => nombre]. */
function sgsCasosVtUsuariosConPermiso(PDO $pdo, string $permiso): array
{
    $st = $pdo->prepare('SELECT u.id, u.nombre_completo FROM usuarios u JOIN perfil_permisos pp ON pp.perfil_id = u.perfil_id AND pp.permiso = :p
        WHERE u.activo = 1 ORDER BY u.nombre_completo');
    $st->execute([':p' => $permiso]);
    return $st->fetchAll(PDO::FETCH_KEY_PAIR);
}

/** Supervisores de escritorio vigentes: activos y con «Gestionar casos» en su perfil. [id => nombre] */
function sgsCasosVtEscritorios(PDO $pdo): array
{
    static $lista = null;
    return $lista ??= sgsCasosVtUsuariosConPermiso($pdo, Auth::PERM_CASOS_VT_GESTIONAR);
}

/** A quiénes puede elegir el líder para recibir la bandeja: supervisores de escritorio vigentes sin «Ver de todos» (los líderes ya lo ven todo). */
function sgsCasosVtElegiblesBandeja(PDO $pdo): array
{
    return array_diff_key(sgsCasosVtEscritorios($pdo), sgsCasosVtUsuariosConPermiso($pdo, Auth::PERM_CASOS_VT_TODOS));
}

/** Supervisores de escritorio que el líder eligió para recibir la bandeja (vigentes): [id => nombre]. Vacío = la ven todos los de escritorio. */
function sgsCasosVtReceptores(PDO $pdo): array
{
    static $lista = null;
    return $lista ??= array_intersect_key(sgsCasosVtElegiblesBandeja($pdo),
        array_flip(array_map('intval', $pdo->query('SELECT usuario_id FROM casos_vt_receptores')->fetchAll(PDO::FETCH_COLUMN))));
}

/** ¿Ve la bandeja este supervisor de escritorio? Si el líder eligió quiénes la reciben, solo ellos; si no eligió a nadie, todos. */
function sgsCasosVtVeBandeja(int $uid): bool
{
    $receptores = sgsCasosVtReceptores(Database::getConnection());
    return !$receptores || isset($receptores[$uid]);
}

/** Casos de la bandeja de escritorio (alias c): sin supervisor de escritorio o con uno que ya no gestiona casos (cambió de perfil o se dio de baja). */
function sgsCasosVtBandejaSql(): string
{
    $ids = array_map('intval', array_keys(sgsCasosVtEscritorios(Database::getConnection())));
    return $ids ? '(c.escritorio_id IS NULL OR c.escritorio_id NOT IN (' . implode(',', $ids) . '))' : 'TRUE';
}

/**
 * Supervisores de campo a quienes se puede derivar: «Atender casos» en su perfil y la zona de los casos (o todas). Con su
 * turno de hoy, su último registro de hoy (la supervisión más reciente con coordenadas; si no tiene, el inicio de turno) y
 * cuántos casos pendientes de atención tiene, de todos los de escritorio.
 * 2026-12-28 (mapa de supervisores, pedido del usuario): también su estado de turno (En turno, En almuerzo, En reunión…), la
 * hora en que terminó su turno, la supervisión que tiene abierta ahora, su foto y su posición más reciente: la que manda su
 * celular en turno (cada 3 minutos), la de su última supervisión o la del inicio de turno. La posición solo la recibe quien
 * tiene «Mapa de supervisores» (sgsCasosVtSupervisoresPara).
 * 2026-12-29: también el caso que atiende ahora ('caso': lo inició y aún no dio su estado).
 * [id => ['id', 'nombre', 'foto', 'turno', 'fin', 'estado', 'supervision', 'caso', 'ultimo', 'posicion', 'activos']]
 */
function sgsCasosVtSupervisores(PDO $pdo): array
{
    static $lista = null;
    if ($lista !== null) return $lista;
    $candidatos = sgsCasosVtUsuariosConPermiso($pdo, Auth::PERM_CASOS_VT_ATENDER);
    $datos = $candidatos ? sgsPrecargarUsuarios(array_keys($candidatos)) : [];
    $lista = [];
    foreach ($candidatos as $id => $nombre) {
        $zonas = $datos[$id]['zonas'] ?? null; // null o [] = sin límite de zona
        if (!$zonas || array_intersect($zonas, sgsCasosVtZonasCubiertas())) {
            $lista[(int)$id] = ['id' => (int)$id, 'nombre' => (string)$nombre, 'foto' => '', 'turno' => null, 'fin' => null, 'estado' => null,
                'supervision' => null, 'caso' => null, 'ultimo' => null, 'posicion' => null, 'activos' => 0];
        }
    }
    if (!$lista) return $lista;
    $in = implode(',', array_keys($lista)); // ids enteros
    $minutos = static fn(string $hora): int => max(0, intdiv(time() - (int)strtotime($hora), 60));
    $hora = static fn(?string $fecha): ?string => $fecha ? substr($fecha, 11, 5) : null;
    $punto = static fn($lat, $lng): ?string => is_numeric($lat) && is_numeric($lng) ? (float)$lat . ',' . (float)$lng : null;
    $lugares = []; // [id => [[cuándo, posición, orden], …]]: gana la más reciente; si empatan, el GPS, luego la supervisión
    $turnos = $pdo->query("SELECT supervisor_id, inicio_turno, fin_turno, estado_turno, latitud_inicio, longitud_inicio,
            latitud_actual, longitud_actual, precision_actual, ubicacion_actualizada FROM asistencia_supervisores
        WHERE fecha = CURDATE() AND supervisor_id IN ($in)
          AND (estado_turno IS NULL OR estado_turno NOT IN ('Vacaciones', 'Descanso Médico', 'Licencia Paternidad', 'Permiso Fallecimiento'))");
    foreach ($turnos as $t) {
        $id = (int)$t['supervisor_id'];
        $s = &$lista[$id];
        $s['turno'] = $hora($t['inicio_turno']);
        $s['fin'] = $hora($t['fin_turno']);
        $s['estado'] = $t['estado_turno'] ?: 'En turno';
        if (is_numeric($t['latitud_inicio']) && is_numeric($t['longitud_inicio'])) {
            $s['ultimo'] = ['lugar' => 'Inicio de turno', 'direccion' => '', 'coordenada' => "{$t['latitud_inicio']},{$t['longitud_inicio']}", 'minutos' => $minutos($t['inicio_turno'])];
            $lugares[$id][] = [$t['inicio_turno'], ['coordenada' => $punto($t['latitud_inicio'], $t['longitud_inicio']), 'minutos' => $minutos($t['inicio_turno']),
                'fuente' => 'Inicio de turno', 'precision' => null], 1];
        }
        if ($t['ubicacion_actualizada'] && ($co = $punto($t['latitud_actual'], $t['longitud_actual']))) {
            $lugares[$id][] = [$t['ubicacion_actualizada'], ['coordenada' => $co, 'minutos' => $minutos($t['ubicacion_actualizada']), 'fuente' => 'GPS del celular',
                'precision' => $t['precision_actual'] === null ? null : (int)$t['precision_actual']], 3];
        }
        unset($s);
    }
    $ultimos = $pdo->query("SELECT s.supervisor_id, s.distrito, s.direccion, s.latitud, s.longitud, s.fecha_registro FROM supervisiones s
        JOIN (SELECT supervisor_id, MAX(id) AS mid FROM supervisiones WHERE supervisor_id IN ($in) AND fecha_registro >= CURDATE() AND latitud <> ''
              GROUP BY supervisor_id) t ON t.mid = s.id");
    foreach ($ultimos as $u) {
        $id = (int)$u['supervisor_id'];
        $lista[$id]['ultimo'] = ['lugar' => (string)$u['distrito'], 'direccion' => (string)$u['direccion'],
            'coordenada' => "{$u['latitud']},{$u['longitud']}", 'minutos' => $minutos($u['fecha_registro'])];
        if ($co = $punto($u['latitud'], $u['longitud'])) {
            $lugares[$id][] = [$u['fecha_registro'], ['coordenada' => $co, 'minutos' => $minutos($u['fecha_registro']), 'fuente' => 'Supervisión', 'precision' => null], 2];
        }
    }
    foreach ($lugares as $id => $l) {
        usort($l, static fn($a, $b) => strcmp((string)$b[0], (string)$a[0]) ?: $b[2] <=> $a[2]); // la más reciente primero
        $lista[$id]['posicion'] = $l[0][1];
    }
    // Supervisión que tiene abierta ahora (empezó hoy y no la finalizó)
    $abiertas = $pdo->query("SELECT s.supervisor_id, s.codigo_supervision, s.ticket_codigo, s.distrito, s.direccion, s.fecha_registro FROM supervisiones s
        JOIN (SELECT supervisor_id, MAX(id) AS mid FROM supervisiones WHERE supervisor_id IN ($in) AND fecha_registro >= CURDATE()
              AND estado_supervision IN ('Iniciada', 'En proceso') GROUP BY supervisor_id) t ON t.mid = s.id");
    foreach ($abiertas as $a) {
        $lista[(int)$a['supervisor_id']]['supervision'] = ['desde' => $hora($a['fecha_registro']), 'minutos' => $minutos($a['fecha_registro']),
            'lugar' => (string)$a['distrito'], 'direccion' => (string)$a['direccion'], 'codigo' => (string)($a['ticket_codigo'] ?: $a['codigo_supervision'])];
    }
    // Caso que atiende ahora (2026-12-29): lo inició y aún no dio su estado
    $atiende = $pdo->query("SELECT a.supervisor_id, a.inicio, c.id, c.tipo, c.orden_id, c.distrito FROM casos_vt_atenciones a
        JOIN casos_vt c ON c.id = a.caso_id AND c.supervisor_id = a.supervisor_id WHERE a.fin IS NULL AND a.supervisor_id IN ($in) ORDER BY a.inicio");
    foreach ($atiende as $a) {
        $lista[(int)$a['supervisor_id']]['caso'] = ['desde' => $hora($a['inicio']), 'minutos' => $minutos($a['inicio']), 'codigo' => sgsCasoVtTitulo($a),
            'lugar' => (string)$a['distrito']];
    }
    // Foto de perfil, si el archivo existe (como en el menú)
    foreach ($pdo->query("SELECT id, avatar FROM usuarios WHERE id IN ($in) AND avatar LIKE 'uploads/avatars/%'") as $u) {
        if (preg_match('#^uploads/avatars/[A-Za-z0-9_-]+\.(?:jpe?g|png|webp)$#i', (string)$u['avatar']) && is_file(SHARED_FILES_PATH . '/' . $u['avatar'])) {
            $lista[(int)$u['id']]['foto'] = (string)$u['avatar'];
        }
    }
    $st = $pdo->prepare("SELECT supervisor_id, COUNT(*) FROM casos_vt WHERE supervisor_id IN ($in) AND estado_escritorio = :d AND estado_campo IS NULL GROUP BY supervisor_id");
    $st->execute([':d' => SGS_CASOS_VT_DERIVADO]);
    foreach ($st->fetchAll(PDO::FETCH_KEY_PAIR) as $id => $n) $lista[(int)$id]['activos'] = (int)$n;
    return $lista;
}

/**
 * Supervisores de campo para la pantalla: la posición (GPS del celular) solo va a quien tiene «Mapa de supervisores».
 * 2026-12-28 (pedido del usuario: «si un supervisor de escritorio ya le asignó un caso, al otro debe salirle que ese supervisor ya
 * tiene un caso»): al supervisor de escritorio le llegan, por supervisor de campo, los casos pendientes de atención que no puede
 * ver (de otro supervisor de escritorio): solo cuál es, quién lo derivó y cuándo, sin dirección ni detalle. 'ajenos' => [...].
 */
function sgsCasosVtSupervisoresPara(PDO $pdo, array $perm, array $u): array
{
    $ajenos = [];
    if ($perm['gestionar'] && !$perm['todos']) {
        $p = [':dva' => SGS_CASOS_VT_DERIVADO];
        $st = $pdo->prepare('SELECT c.id, c.tipo, c.orden_id, c.supervisor_id, c.asignado_en, e.nombre_completo AS escritorio
            FROM casos_vt c LEFT JOIN usuarios e ON e.id = c.escritorio_id
            WHERE c.estado_escritorio = :dva AND c.estado_campo IS NULL AND c.supervisor_id IS NOT NULL
              AND NOT COALESCE(' . sgsCasosVtAlcanceSql($u, $perm, $p) . ', FALSE) ORDER BY c.asignado_en, c.id LIMIT 300');
        $st->execute($p);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $c) {
            $ajenos[(int)$c['supervisor_id']][] = ['codigo' => sgsCasoVtTitulo($c), 'tipo' => $c['tipo'], 'escritorio' => (string)$c['escritorio'],
                'asignado_en' => $c['asignado_en']];
        }
    }
    return array_map(static fn(array $s): array => ($perm['mapa'] ? [] : ['posicion' => null]) + ['ajenos' => $ajenos[$s['id']] ?? []] + $s,
        array_values(sgsCasosVtSupervisores($pdo)));
}

/** Título del caso: «Orden 9000104» (Avería y Post venta) o «BO-0005» (Back Office). */
function sgsCasoVtTitulo(array $c): string
{
    return $c['tipo'] === 'Back Office' ? sprintf('BO-%04d', $c['id']) : 'Orden ' . $c['orden_id'];
}

/** Caso que el supervisor está atendiendo (lo inició y no dio su estado), con su código, o null (2026-12-29). */
function sgsCasosVtAtencionAbierta(PDO $pdo, int $supervisorId): ?array
{
    $st = $pdo->prepare('SELECT a.caso_id AS id, a.inicio, c.tipo, c.orden_id FROM casos_vt_atenciones a JOIN casos_vt c ON c.id = a.caso_id AND c.supervisor_id = a.supervisor_id
        WHERE a.supervisor_id = :s AND a.fin IS NULL ORDER BY a.id DESC LIMIT 1');
    $st->execute([':s' => $supervisorId]);
    $a = $st->fetch(PDO::FETCH_ASSOC);
    return $a ? ['id' => (int)$a['id'], 'inicio' => $a['inicio'], 'codigo' => sgsCasoVtTitulo($a)] : null;
}

/** Aviso en la campana del usuario; al tocarlo abre el caso (sin caso, la lista: el caso se borró). */
function sgsCasosVtAvisar(PDO $pdo, ?int $usuarioId, string $titulo, string $mensaje, ?int $casoId): void
{
    if (!$usuarioId) return;
    $pdo->prepare('INSERT INTO notificaciones (usuario_id, titulo, mensaje, url_destino) VALUES (:u, :t, :m, :url)')
        ->execute([':u' => $usuarioId, ':t' => mb_substr($titulo, 0, 160), ':m' => mb_substr($mensaje, 0, 500), ':url' => sgsCasosVtUrl($casoId)]);
}

/** Dirección de un caso en la pantalla (la de sus avisos); null = la lista. */
function sgsCasosVtUrl(?int $casoId): string
{
    return 'index.php?page=casos_vt' . ($casoId ? '&caso=' . $casoId : '');
}

// ---------- Estado de Phoenix por ticket (2026-12-29) ----------
/** Estados de Phoenix que ya no cambian: esos casos se vuelven a revisar una vez al día; los demás, cada hora (50 min). */
const SGS_CASOS_VT_PHOENIX_FINALES = ['FINALIZADA', 'ANULADA'];
/** Solo se siguen los casos registrados en los últimos N días (los más viejos guardan lo último que se supo). */
const SGS_CASOS_VT_PHOENIX_DIAS = 30;

/**
 * Casos que toca consultar: [id => TICKET]. Con ids: esos (si tienen ticket). Sin ids (la vuelta): primero los nunca intentados
 * (los más nuevos antes) y luego los que llevan más tiempo sin intentar; los abiertos cada 50 minutos y los finalizados o anulados
 * una vez al día. Va por el último INTENTO (phoenix_intento), no por la última respuesta: un ticket por el que Phoenix no responde
 * espera su turno y no traba la cola. Hasta WinboService::TICKETS_POR_PEDIDO tickets distintos por vuelta.
 */
function sgsCasosVtPhoenixPendientes(PDO $pdo, array $ids = []): array
{
    if ($ids) {
        $filas = $pdo->query('SELECT id, ticket FROM casos_vt WHERE id IN (' . implode(',', array_map('intval', $ids)) . ") AND ticket IS NOT NULL AND ticket <> ''")
            ->fetchAll(PDO::FETCH_KEY_PAIR);
    } else {
        $finales = "'" . implode("','", SGS_CASOS_VT_PHOENIX_FINALES) . "'";
        $filas = $pdo->query("SELECT id, ticket FROM casos_vt WHERE ticket IS NOT NULL AND ticket <> ''
              AND fecha_registro >= NOW() - INTERVAL " . SGS_CASOS_VT_PHOENIX_DIAS . " DAY
              AND (phoenix_intento IS NULL OR phoenix_intento < NOW() - INTERVAL IF(UPPER(COALESCE(phoenix_estado, '')) IN ($finales), 1440, 50) MINUTE)
            ORDER BY phoenix_intento IS NOT NULL, phoenix_intento, id DESC LIMIT 200")->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    $casos = [];
    foreach ($filas as $id => $ticket) {
        $t = strtoupper(sgsPrimerTicket((string)$ticket)); // el campo puede traer más de uno: vale el primero
        if (preg_match('/^[\w.\-\/]{3,40}$/', $t)) $casos[(int)$id] = $t;
    }
    $tickets = array_slice(array_values(array_unique($casos)), 0, WinboService::TICKETS_POR_PEDIDO);
    return array_filter($casos, static fn(string $t): bool => in_array($t, $tickets, true));
}

/** «29/12/2026 12:54:29» (historial de Phoenix) → «2026-12-29 12:54:29»; null si no se entiende. */
function sgsCasosVtFechaPhoenix(string $texto): ?string
{
    foreach (['d/m/Y H:i:s', 'd/m/Y H:i'] as $formato) {
        $d = DateTime::createFromFormat('!' . $formato, trim($texto));
        if ($d) return $d->format('Y-m-d H:i:s');
    }
    return null;
}

/**
 * Consulta Phoenix y guarda en cada caso el estado de la última orden de su ticket. Devuelve cuántos casos se actualizaron. Si n8n o
 * Phoenix no responden lanza la excepción; un ticket por el que Phoenix no respondió queda como estaba (se reintenta en la siguiente
 * vuelta). No cambia la versión del caso: no choca con quien lo está editando.
 */
function sgsCasosVtPhoenixActualizar(PDO $pdo, array $ids = []): int
{
    $casos = sgsCasosVtPhoenixPendientes($pdo, $ids);
    if (!$casos) return 0;
    $pdo->exec('UPDATE casos_vt SET phoenix_intento = NOW() WHERE id IN (' . implode(',', array_keys($casos)) . ')'); // aunque falle: que pase su turno
    $estados = (new WinboService())->estadosPorTicket(array_values(array_unique($casos)));
    $st = $pdo->prepare('UPDATE casos_vt SET phoenix_orden = :o, phoenix_estado = :e, phoenix_desde = :d, phoenix_ordenes = :n, phoenix_revisado = NOW(), phoenix_intento = NOW() WHERE id = :id');
    $n = 0;
    foreach ($casos as $id => $ticket) {
        if (!array_key_exists($ticket, $estados)) continue;
        $x = $estados[$ticket]; // null = Phoenix no tiene ese ticket
        $st->execute([':o' => $x['orden'] ?? null, ':e' => $x ? (mb_substr($x['estado'], 0, 60) ?: null) : null,
            ':d' => $x ? sgsCasosVtFechaPhoenix($x['desde']) : null, ':n' => $x ? $x['ordenes'] : 0, ':id' => $id]);
        $n++;
    }
    return $n;
}

/**
 * Consulta Phoenix después de mandar la página o la respuesta, sin hacer esperar a nadie (modelo: sgsEnviarCortesTrasLaVisita).
 * Sin ids: la vuelta (index.php, cada 10 minutos con win_run_periodic_task). Con ids: el caso al que le registraron o cambiaron el ticket.
 */
function sgsCasosVtPhoenixTrasLaVisita(array $ids = []): void
{
    if (PHP_SAPI === 'cli' || !WinboService::conectado()) return;
    register_shutdown_function(static function () use ($ids): void {
        ignore_user_abort(true);
        @set_time_limit(120);
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close(); // que el usuario pueda seguir navegando mientras tanto
        if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
        elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
        WinboService::$trasLaVisita = true;
        try { sgsCasosVtPhoenixActualizar(Database::getConnection(), $ids); }
        catch (Throwable $e) { win_log_error('casos_vt_phoenix', 'No se pudo actualizar el estado de Phoenix de los casos VT', ['error' => $e->getMessage()]); }
    });
}
