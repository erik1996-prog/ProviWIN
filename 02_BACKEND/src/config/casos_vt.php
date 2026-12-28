<?php
// 02_BACKEND/src/config/casos_vt.php - Casos de visita técnica (2026-12-24, propuesta del equipo VT; por ahora solo Lima).
// Avería, Post venta y Back Office, aparte de las pendientes de cancelaciones. Escritorio registra el caso (o recibe la
// solicitud de Back Office), le da su estado o lo deriva a un supervisor de campo; campo da su estado y escritorio o el líder
// técnico lo valida (Confirmado o Devuelto con motivo). Pantalla: pages/casos_vt.php; programa: assets/js/casos_vt.js;
// datos y reglas: api/casos_vt.php. Tablas casos_vt y casos_vt_historial (cambio 2026-12-24_02).
// Quién ve qué (pedido del usuario, 2026-12-27): cada trabajador ve lo que registró o tiene a su cargo (Back Office,
// escritorio, campo). Los casos sin supervisor de escritorio forman la bandeja de escritorio. Los líderes («Ver de todos»)
// ven según su alcance (todo el país o sus zonas).
require_once __DIR__ . '/territorial.php';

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

/** Qué puede hacer el usuario. solo_bo = Back Office: no ve lo interno ni el estado de campo sin confirmar. */
function sgsCasosVtPermisos(array $u): array
{
    $p = ['ver' => Auth::puede(Auth::PERM_CASOS_VT_VIEW, $u), 'todos' => Auth::puede(Auth::PERM_CASOS_VT_TODOS, $u),
        'solicitud' => Auth::puede(Auth::PERM_CASOS_VT_SOLICITUD, $u), 'gestionar' => Auth::puede(Auth::PERM_CASOS_VT_GESTIONAR, $u),
        'atender' => Auth::puede(Auth::PERM_CASOS_VT_ATENDER, $u)];
    $p['solo_bo'] = $p['solicitud'] && !$p['gestionar'] && !$p['todos'] && !$p['atender'];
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
    if ($perm['todos']) return sgsCasosVtZonas($uid) !== null ? sgsZoneSql(sgsZonaSql('c'), $uid, $p, ':alcz') : '1=1';
    $p[':alc1'] = $p[':alc2'] = $p[':alc3'] = $uid;
    return '(c.registrado_por = :alc1 OR c.supervisor_id = :alc2 OR c.escritorio_id = :alc3' . ($perm['gestionar'] ? ' OR ' . sgsCasosVtBandejaSql() : '') . ')';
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

/** Casos de la bandeja de escritorio (alias c): sin supervisor de escritorio o con uno que ya no gestiona casos (cambió de perfil o se dio de baja). */
function sgsCasosVtBandejaSql(): string
{
    $ids = array_map('intval', array_keys(sgsCasosVtEscritorios(Database::getConnection())));
    return $ids ? '(c.escritorio_id IS NULL OR c.escritorio_id NOT IN (' . implode(',', $ids) . '))' : 'TRUE';
}

/**
 * Supervisores de campo a quienes se puede derivar: «Atender casos» en su perfil y la zona de los casos (o todas). Con su
 * turno de hoy, su último registro de hoy (la supervisión más reciente con coordenadas; si no tiene, el inicio de turno) y
 * cuántos casos pendientes de atención tiene, de todos los de escritorio. [id => ['id', 'nombre', 'turno', 'ultimo', 'activos']]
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
            $lista[(int)$id] = ['id' => (int)$id, 'nombre' => (string)$nombre, 'turno' => null, 'ultimo' => null, 'activos' => 0];
        }
    }
    if (!$lista) return $lista;
    $in = implode(',', array_keys($lista)); // ids enteros
    $minutos = static fn(string $hora): int => max(0, intdiv(time() - (int)strtotime($hora), 60));
    $turnos = $pdo->query("SELECT supervisor_id, inicio_turno, latitud_inicio, longitud_inicio FROM asistencia_supervisores
        WHERE fecha = CURDATE() AND supervisor_id IN ($in)
          AND (estado_turno IS NULL OR estado_turno NOT IN ('Vacaciones', 'Descanso Médico', 'Licencia Paternidad', 'Permiso Fallecimiento'))");
    foreach ($turnos as $t) {
        $s = &$lista[(int)$t['supervisor_id']];
        $s['turno'] = substr((string)$t['inicio_turno'], 11, 5);
        if (is_numeric($t['latitud_inicio']) && is_numeric($t['longitud_inicio'])) {
            $s['ultimo'] = ['lugar' => 'Inicio de turno', 'direccion' => '', 'coordenada' => "{$t['latitud_inicio']},{$t['longitud_inicio']}", 'minutos' => $minutos($t['inicio_turno'])];
        }
        unset($s);
    }
    $ultimos = $pdo->query("SELECT s.supervisor_id, s.distrito, s.direccion, s.latitud, s.longitud, s.fecha_registro FROM supervisiones s
        JOIN (SELECT supervisor_id, MAX(id) AS mid FROM supervisiones WHERE supervisor_id IN ($in) AND fecha_registro >= CURDATE() AND latitud <> ''
              GROUP BY supervisor_id) t ON t.mid = s.id");
    foreach ($ultimos as $u) {
        $lista[(int)$u['supervisor_id']]['ultimo'] = ['lugar' => (string)$u['distrito'], 'direccion' => (string)$u['direccion'],
            'coordenada' => "{$u['latitud']},{$u['longitud']}", 'minutos' => $minutos($u['fecha_registro'])];
    }
    $st = $pdo->prepare("SELECT supervisor_id, COUNT(*) FROM casos_vt WHERE supervisor_id IN ($in) AND estado_escritorio = :d AND estado_campo IS NULL GROUP BY supervisor_id");
    $st->execute([':d' => SGS_CASOS_VT_DERIVADO]);
    foreach ($st->fetchAll(PDO::FETCH_KEY_PAIR) as $id => $n) $lista[(int)$id]['activos'] = (int)$n;
    return $lista;
}

/** Título del caso: «Orden 9000104» (Avería y Post venta) o «BO-0005» (Back Office). */
function sgsCasoVtTitulo(array $c): string
{
    return $c['tipo'] === 'Back Office' ? sprintf('BO-%04d', $c['id']) : 'Orden ' . $c['orden_id'];
}

/** Aviso en la campana del usuario; al tocarlo abre el caso. */
function sgsCasosVtAvisar(PDO $pdo, ?int $usuarioId, string $titulo, string $mensaje, int $casoId): void
{
    if (!$usuarioId) return;
    $pdo->prepare('INSERT INTO notificaciones (usuario_id, titulo, mensaje, url_destino) VALUES (:u, :t, :m, :url)')
        ->execute([':u' => $usuarioId, ':t' => mb_substr($titulo, 0, 160), ':m' => mb_substr($mensaje, 0, 500), ':url' => 'index.php?page=casos_vt&caso=' . $casoId]);
}
