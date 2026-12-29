<?php
// 05_TEST/integration/casos_vt_atencion_test.php - (2026-12-29) Casos VT: el supervisor de campo inicia el caso y sale en la Línea
// de tiempo; filtros de varias opciones. Reglas que prueba (pedido del usuario: «tener la opción de iniciar ese caso para que pueda
// aparecer en la línea de tiempo. Y ver cómo va el proceso» y «seleccionar más de uno»):
//   - Para dar el estado primero se inicia el caso; se inicia con el turno de hoy abierto y uno a la vez.
//   - Al dar el estado, al dejar de atenderlo o si escritorio lo pasa a otro supervisor, la atención termina (con su resultado).
//   - No se cierra el turno con un caso iniciado; el cierre automático de las 23:59 sí lo termina.
//   - Escritorio ve en el tablero qué caso atiende cada supervisor; la Línea de tiempo trae el bloque del caso y el traslado
//     entre actividades; la lista filtra por varios estados, supervisores y registradores (y «En atención en campo»).
// Crea perfiles PRUEBAAT* y usuarios con DNI 99999966-68, sus casos, turnos y atenciones; BORRA todo al final.
// Uso (solo CLI): php 05_TEST/integration/casos_vt_atencion_test.php [url_base=http://localhost/ProviWIN]
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$base = rtrim($argv[1] ?? 'http://localhost/ProviWIN', '/');
$_SESSION = [];
require dirname(__DIR__, 2) . '/02_BACKEND/src/config/config.php';
require BACKEND_PATH . '/config/auth.php';
require BACKEND_PATH . '/services/UsuarioService.php';
require BACKEND_PATH . '/config/turnos.php';
require BACKEND_PATH . '/config/casos_vt.php';
$pdo = Database::getConnection();

$dnis = ['99999966', '99999967', '99999968'];
$usuarios = ['at.campo', 'at.esc', 'at.campo2'];
$jars = [];
$cleanup = function () use ($pdo, $dnis, $usuarios, &$jars) {
    $us = $pdo->query("SELECT id FROM usuarios WHERE dni IN ('" . implode("','", $dnis) . "')")->fetchAll(PDO::FETCH_COLUMN);
    if ($us) {
        $in = implode(',', array_map('intval', $us));
        $pdo->exec("DELETE FROM casos_vt WHERE registrado_por IN ($in) OR supervisor_id IN ($in) OR escritorio_id IN ($in)"); // historial y atenciones se borran con el caso
        $pdo->exec("DELETE FROM casos_vt_atenciones WHERE supervisor_id IN ($in)");
        $pdo->exec("DELETE FROM asistencia_eventos WHERE asistencia_id IN (SELECT id FROM asistencia_supervisores WHERE supervisor_id IN ($in))");
        $pdo->exec("DELETE FROM asistencia_supervisores WHERE supervisor_id IN ($in)");
        foreach (['notificaciones' => 'usuario_id', 'usuario_departamentos_acceso' => 'usuario_id', 'usuario_empresas' => 'usuario_id'] as $t => $c) {
            $pdo->exec("DELETE FROM $t WHERE $c IN ($in)");
        }
        $pdo->exec("DELETE FROM usuarios WHERE id IN ($in)");
    }
    $pdo->exec("DELETE FROM perfiles WHERE codigo LIKE 'PRUEBAAT%'");
    foreach ($usuarios as $u) foreach (['::1', '127.0.0.1'] as $ip) $pdo->prepare('DELETE FROM login_attempts WHERE fingerprint = :f')->execute([':f' => hash('sha256', "$ip|$u")]);
    foreach ($jars as $j) @unlink($j);
};
$cleanup();
register_shutdown_function($cleanup);

$admin = (int)$pdo->query("SELECT id FROM usuarios WHERE rol='Administrador' AND activo=1 ORDER BY id LIMIT 1")->fetchColumn();
$clave = 'AtPrueba#' . random_int(1000, 9999);
$ok = 0; $fail = 0;
$check = function (string $name, bool $cond, $got = null) use (&$ok, &$fail) { echo ($cond ? '  ✓ ' : '  ✗ ') . $name . ($cond ? '' : ' → ' . json_encode($got, JSON_UNESCAPED_UNICODE)) . "\n"; $cond ? $ok++ : $fail++; };
echo "Casos VT: el supervisor de campo inicia el caso — $base\n";

// Sesión HTTP propia por usuario (cookie y token CSRF)
$sesion = function (string $usuario) use ($base, $clave, &$jars): Closure {
    $jar = $jars[] = tempnam(sys_get_temp_dir(), 'sgsat');
    $csrf = '';
    $http = function (string $ruta, ?array $body = null) use ($base, $jar, &$csrf): array {
        $ch = curl_init("$base/$ruta");
        $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_TIMEOUT => 60];
        if ($body !== null) $o += [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($body), CURLOPT_HTTPHEADER => ['X-CSRF-Token: ' . $csrf]];
        curl_setopt_array($ch, $o); $b = (string)curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        return [$code, json_decode($b, true) ?? [], $b];
    };
    $ch = curl_init("$base/api/auth.php?action=login");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['usuario' => $usuario, 'password' => $clave]), CURLOPT_HTTPHEADER => ['Content-Type: application/json']]);
    curl_exec($ch);
    unset($ch); // PHP 8: las cookies se escriben en el archivo al liberar la conexión
    [, , $pagina] = $http('index.php?page=casos_vt');
    preg_match('/<meta name="csrf-token" content="([^"]+)"/', $pagina, $m); $csrf = $m[1] ?? '';
    return $http;
};
$detalle = function (Closure $h, int $id): array { [$c, $r] = $h("api/casos_vt.php?action=detalle&id=$id"); return $c === 200 ? $r['data'] : ['error' => $c]; };
$atencion = fn(Closure $h, int $id, string $paso): array => $h('api/casos_vt.php?action=atencion', ['id' => $id, 'paso' => $paso]);
$abiertas = fn(int $sup): array => $pdo->query("SELECT caso_id, inicio, fin, resultado FROM casos_vt_atenciones WHERE supervisor_id = $sup ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
$ultima = function (int $caso) use ($pdo): array {
    return $pdo->query("SELECT supervisor_id, fin, resultado FROM casos_vt_atenciones WHERE caso_id = $caso ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: [];
};
$lista = function (Closure $h, string $query): array { [$c, $r] = $h("api/casos_vt.php?action=lista&$query"); return $c === 200 ? array_map(static fn($x) => (int)$x['id'], $r['data']) : ['error' => $c]; };

try {
    $perfiles = new PerfilService($pdo);
    $perfil = function (string $codigo, string $nombre, string $datos, array $permisos) use ($perfiles, $admin): int {
        $id = $perfiles->guardar(['nombre' => $nombre, 'codigo' => $codigo, 'datos' => $datos], 0)['id'];
        $perfiles->guardarPermisos($id, $permisos, $admin);
        return $id;
    };
    $pCampo = $perfil('PRUEBAATC', 'Prueba campo AT', 'propio', ['attendance.self', 'casos_vt.view', 'casos_vt.atender']);
    $pEsc = $perfil('PRUEBAATE', 'Prueba escritorio AT', 'zonas', ['casos_vt.view', 'casos_vt.gestionar', 'timeline.view']);
    $svc = new UsuarioService($pdo);
    $crear = function (string $dni, string $usuario, int $perfil) use ($svc, $admin, $clave, $pdo): int {
        $id = (int)$svc->guardar(['dni' => $dni, 'nombres' => 'Prueba', 'apellidos' => "Atencion $usuario", 'email' => "$usuario@proviwin.test", 'usuario' => $usuario,
            'perfil_id' => $perfil, 'organizacion' => 'directo', 'zonas' => ['LIMA'], 'area_trabajo' => 'VT (visitas técnicas)', 'password' => $clave], 0, $admin)['id'];
        $pdo->exec("UPDATE usuarios SET debe_cambiar_password = 0, activo = 1, por_activar = 0 WHERE id = $id");
        return $id;
    };
    $campo = $crear('99999966', 'at.campo', $pCampo);
    $esc = $crear('99999967', 'at.esc', $pEsc);
    $campo2 = $crear('99999968', 'at.campo2', $pCampo);
    // Solicitudes de Back Office ya derivadas por escritorio a un supervisor de campo
    $derivado = function (int $sup) use ($pdo, $esc): int {
        $pdo->prepare("INSERT INTO casos_vt (tipo, registrado_por, departamento, provincia, distrito, direccion, solicitud, estado_escritorio, supervisor_id,
            escritorio_id, asignado_en) VALUES ('Back Office', :e, 'LIMA', 'LIMA', 'SAN BORJA', 'Av. Prueba 456', 'Prueba de atención', :d, :s, :e2, NOW())")
            ->execute([':e' => $esc, ':e2' => $esc, ':d' => SGS_CASOS_VT_DERIVADO, ':s' => $sup]);
        return (int)$pdo->lastInsertId();
    };
    $caso1 = $derivado($campo); $caso2 = $derivado($campo); $caso3 = $derivado($campo); $caso4 = $derivado($campo2);
    $codigo1 = sprintf('BO-%04d', $caso1);
    $hc = $sesion('at.campo'); $he = $sesion('at.esc');

    // 1. Sin iniciar no da el estado; sin turno no inicia
    $d = $detalle($hc, $caso1);
    $check('el caso derivado le ofrece «Iniciar caso» y aún no deja dar el estado', ($d['puede']['iniciar'] ?? null) === true && ($d['puede']['campo'] ?? null) === false
        && $d['atencion_inicio'] === null, $d['puede'] ?? $d);
    [$c, $r] = $hc('api/casos_vt.php?action=guardar', ['id' => $caso1, 'version' => $d['version'], 'estado_campo' => 'Cliente no atiende', 'detalle_campo' => 'Prueba']);
    $check('dar el estado sin iniciar el caso: no se puede (pide iniciarlo)', $c === 409 && str_contains($r['message'] ?? '', 'Primero inicia el caso'), [$c, $r]);
    [$c, $r] = $atencion($hc, $caso1, 'iniciar');
    $check('sin turno de hoy no inicia casos', $c === 403 && str_contains($r['message'] ?? '', 'Inicia tu turno'), [$c, $r]);

    // 2. Con turno: inicia uno a la vez
    [$c, $r] = $hc('api/asistencia.php?action=start', []);
    $check('inicia su turno', $c === 200 && ($r['status'] ?? '') === 'success', [$c, $r]);
    [$c, $r] = $atencion($hc, $caso1, 'iniciar');
    $d = $detalle($hc, $caso1);
    $check('con turno inicia el caso: queda en atención y ya puede dar el estado o dejarlo', $c === 200 && $d['atencion_inicio'] !== null
        && $d['puede']['campo'] === true && $d['puede']['dejar'] === true && $d['puede']['iniciar'] === false && count($abiertas($campo)) === 1, [$c, $r, $d['puede'] ?? $d]);
    [$c, $r] = $atencion($hc, $caso1, 'iniciar');
    $check('iniciarlo dos veces: no', $c === 409, [$c, $r]);
    [$c, $r] = $atencion($hc, $caso2, 'iniciar');
    $check('otro caso mientras atiende uno: no (dice cuál atiende)', $c === 409 && str_contains($r['message'] ?? '', $codigo1), [$c, $r]);
    $hist = $pdo->query("SELECT accion, interno FROM casos_vt_historial WHERE caso_id = $caso1 ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $check('queda en el historial interno del caso', ($hist['accion'] ?? '') === 'Inició el caso en campo' && (int)$hist['interno'] === 1, $hist);

    // 3. Escritorio lo ve: tablero y lista con varios filtros
    [$c, $t] = $he('api/casos_vt.php?action=tablero');
    $s = null;
    foreach ($t['supervisores'] ?? [] as $x) if ((int)$x['id'] === $campo) $s = $x;
    $check('en el tablero de escritorio el supervisor sale atendiendo ese caso (desde qué hora)', ($s['caso']['codigo'] ?? '') === $codigo1 && !empty($s['caso']['desde']), $s);
    $enCaso = null;
    foreach ($t['casos'] ?? [] as $x) if ((int)$x['id'] === $caso1) $enCaso = $x;
    $check('y la tarjeta del caso trae desde cuándo lo atiende', !empty($enCaso['atencion_inicio']), $enCaso);
    $check('filtro «En atención en campo»: solo el caso iniciado', $lista($he, 'estado[]=' . rawurlencode('En atención en campo')) === [$caso1]);
    $todos = $lista($he, 'estado[]=' . rawurlencode('En atención en campo') . '&estado[]=' . rawurlencode('Pendiente en campo'));
    $check('dos estados a la vez: cumple cualquiera de los dos', $todos === [$caso4, $caso3, $caso2, $caso1], $todos);
    $check('varios supervisores a la vez', $lista($he, "supervisor[]=$campo&supervisor[]=$campo2") === [$caso4, $caso3, $caso2, $caso1]
        && $lista($he, "supervisor[]=$campo2") === [$caso4] && $lista($he, "supervisor=$campo2") === [$caso4]);
    $check('registrado por (varios valores) y la combinación de filtros', $lista($he, "registrado[]=$esc&registrado[]=$campo") === [$caso4, $caso3, $caso2, $caso1]
        && $lista($he, "supervisor[]=$campo&estado[]=" . rawurlencode('En atención en campo')) === [$caso1]);

    // 4. No cierra el turno con el caso iniciado
    [$c, $r] = $hc('api/asistencia.php?action=end', []);
    $check('no puede cerrar su turno con el caso iniciado (dice cuál)', $c === 409 && (int)($r['caso_abierto'] ?? 0) === $caso1 && str_contains($r['message'] ?? '', $codigo1), [$c, $r]);

    // 5. Al dar el estado termina; luego puede iniciar otro; dejar de atender; escritorio lo pasa a otro
    [$c, $r] = $hc('api/casos_vt.php?action=guardar', ['id' => $caso1, 'version' => $d['version'], 'estado_campo' => 'Cliente no atiende', 'detalle_campo' => 'Prueba de atención']);
    $u = $ultima($caso1);
    $check('al dar el estado, la atención termina con ese estado', $c === 200 && $u['fin'] !== null && $u['resultado'] === 'Cliente no atiende', [$c, $r, $u]);
    $d = $detalle($hc, $caso1);
    $check('y puede corregir su estado sin volver a iniciarlo', $d['puede']['campo'] === true && $d['puede']['iniciar'] === false, $d['puede']);
    [$c, $r] = $atencion($hc, $caso2, 'iniciar');
    $check('ya puede iniciar otro caso', $c === 200, [$c, $r]);
    [$c, $r] = $atencion($hc, $caso2, 'dejar');
    $u = $ultima($caso2);
    $check('deja de atenderlo sin dar el estado: termina y el caso le vuelve a ofrecer «Iniciar caso»', $c === 200 && $u['fin'] !== null
        && $u['resultado'] === 'Dejó de atenderlo sin dar el estado' && $detalle($hc, $caso2)['puede']['iniciar'] === true, [$c, $r, $u]);
    $atencion($hc, $caso2, 'iniciar');
    $v = (int)$pdo->query("SELECT version FROM casos_vt WHERE id = $caso2")->fetchColumn();
    [$c, $r] = $he('api/casos_vt.php?action=mover', ['id' => $caso2, 'version' => $v, 'supervisor' => $campo2]);
    $u = $ultima($caso2);
    $check('si escritorio lo pasa a otro supervisor, la atención del primero termina', $c === 200 && (int)$u['supervisor_id'] === $campo && $u['fin'] !== null
        && $u['resultado'] === 'Pasó a otro supervisor', [$c, $r, $u]);
    [$c] = $atencion($hc, $caso2, 'dejar');
    $check('y el primero ya no lo puede tocar', $c === 404, $c);

    // 6. Línea de tiempo: bloques del caso y traslado entre actividades (horas fijas de hoy para medirlo)
    $hoy = date('Y-m-d');
    $pdo->exec("UPDATE asistencia_supervisores SET inicio_turno = '$hoy 07:00:00' WHERE supervisor_id = $campo AND fecha = '$hoy'");
    $ids = $pdo->query("SELECT id FROM casos_vt_atenciones WHERE supervisor_id = $campo ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
    foreach ([['08:00', '08:30'], ['09:00', '09:20'], ['10:00', '10:05']] as $i => [$ini, $fin]) {
        $pdo->exec("UPDATE casos_vt_atenciones SET inicio = '$hoy $ini:00', fin = '$hoy $fin:00' WHERE id = " . (int)$ids[$i]);
    }
    [$c, $tl] = $he("api/asistencia.php?action=timeline_diaria&fecha=$hoy");
    $yo = null;
    foreach ($tl['supervisores'] ?? [] as $x) if ((int)$x['supervisor_id'] === $campo) $yo = $x;
    $bloques = $yo['timeline_blocks'] ?? [];
    $casos = array_values(array_filter($bloques, static fn($b) => $b['type'] === 'caso'));
    $traslados = array_values(array_filter($bloques, static fn($b) => $b['type'] === 'travel' && empty($b['primera'])));
    $primera = array_values(array_filter($bloques, static fn($b) => $b['type'] === 'travel' && !empty($b['primera'])));
    $check('la Línea de tiempo trae un bloque por cada vez que atendió un caso, con su resultado', $c === 200 && count($casos) === 3 && (int)$yo['total_casos'] === 3
        && $casos[0]['codigo'] === $codigo1 && $casos[0]['resultado'] === 'Cliente no atiende' && $casos[0]['duracion_minutos'] === 30
        && $casos[1]['resultado'] === 'Dejó de atenderlo sin dar el estado' && $casos[2]['resultado'] === 'Pasó a otro supervisor', $casos ?: [$c, $tl]);
    $check('el traslado se cuenta entre casos (30 y 40 min) y desde el inicio del turno hasta el primero (60 min)', array_column($traslados, 'duracion_minutos') === [30, 40]
        && ($primera[0]['duracion_minutos'] ?? null) === 60, [$traslados, $primera]);
    $check('la primera acción del turno es el caso VT (a los 60 min) y escritorio puede abrir el caso desde ahí', ($yo['primera_accion']['tipo'] ?? '') === 'Caso VT'
        && $yo['primera_accion']['minutos'] === 60 && ($tl['ver_casos'] ?? null) === true, [$yo['primera_accion'] ?? null, $tl['ver_casos'] ?? null]);

    // 7. Ya sin caso iniciado cierra su turno; después no inicia casos
    [$c, $r] = $hc('api/asistencia.php?action=end', []);
    $check('sin caso iniciado cierra su turno', $c === 200 && ($r['status'] ?? '') === 'success', [$c, $r]);
    [$c, $r] = $atencion($hc, $caso3, 'iniciar');
    $check('con el turno ya finalizado no inicia casos', $c === 403 && str_contains($r['message'] ?? '', 'Ya finalizaste'), [$c, $r]);

    // 8. Cierre automático de las 23:59: termina el caso que quedó iniciado (turno de ayer sin cerrar)
    $ayer = date('Y-m-d', strtotime('-1 day'));
    $pdo->exec("INSERT INTO asistencia_supervisores (supervisor_id, fecha, inicio_turno, estado_turno) VALUES ($campo2, '$ayer', '$ayer 08:00:00', 'En turno')");
    $pdo->exec("INSERT INTO casos_vt_atenciones (caso_id, supervisor_id, inicio) VALUES ($caso4, $campo2, '$ayer 09:00:00')");
    sgsCerrarTurnosVencidos($pdo);
    $u = $ultima($caso4);
    $check('el cierre automático del turno termina el caso iniciado a las 23:59 (el caso sigue pendiente)', $u['fin'] === "$ayer 23:59:00"
        && $u['resultado'] === 'Sin estado: el turno se cerró solo' && $pdo->query("SELECT estado_campo FROM casos_vt WHERE id = $caso4")->fetchColumn() === null, $u);
} catch (Throwable $e) {
    $check('sin errores inesperados', false, $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine());
}

echo "\n$ok correctas, $fail con error.\n";
exit($fail ? 1 : 0);
