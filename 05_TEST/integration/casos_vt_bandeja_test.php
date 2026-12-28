<?php
// 05_TEST/integration/casos_vt_bandeja_test.php - (2026-12-28) Casos VT: quién recibe Back Office y casos de otro escritorio.
// Reglas que prueba (pedido del usuario):
//   - La bandeja (solicitudes de Back Office y casos sin supervisor de escritorio) la ven solo los supervisores de escritorio que
//     elige el líder («Elegir quién recibe Back Office»). Si no eligió a nadie, la ven todos los de escritorio. Los demás ven solo
//     sus casos (ni la lista, ni el detalle, ni moverlos).
//   - Solo quien tiene el permiso elige, y solo entre supervisores de escritorio vigentes.
//   - En el tablero, cada supervisor de escritorio ve qué supervisor de campo ya tiene un caso de otro escritorio: cuál es, quién se
//     lo derivó y cuándo (sin dirección ni detalle). Al dueño del caso y al líder no les sale como «de otro».
// Crea perfiles PRUEBABJ* y usuarios con DNI 99999960-64; BORRA todo al final y deja la lista de quién recibe Back Office como estaba.
// Uso (solo CLI): php 05_TEST/integration/casos_vt_bandeja_test.php [url_base=http://localhost/ProviWIN]
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$base = rtrim($argv[1] ?? 'http://localhost/ProviWIN', '/');
$_SESSION = [];
require dirname(__DIR__, 2) . '/02_BACKEND/src/config/config.php';
require BACKEND_PATH . '/config/auth.php';
require BACKEND_PATH . '/services/UsuarioService.php';
$pdo = Database::getConnection();

$dnis = ['99999960', '99999961', '99999962', '99999963', '99999964'];
$usuarios = ['bj.campo', 'bj.esc1', 'bj.esc2', 'bj.lider', 'bj.bo'];
$previos = $pdo->query('SELECT usuario_id, asignado_por FROM casos_vt_receptores')->fetchAll(PDO::FETCH_ASSOC);
$jars = [];
$cleanup = function () use ($pdo, $dnis, $usuarios, $previos, &$jars) {
    $us = $pdo->query("SELECT id FROM usuarios WHERE dni IN ('" . implode("','", $dnis) . "')")->fetchAll(PDO::FETCH_COLUMN);
    if ($us) {
        $in = implode(',', array_map('intval', $us));
        $pdo->exec("DELETE FROM casos_vt WHERE registrado_por IN ($in) OR supervisor_id IN ($in) OR escritorio_id IN ($in)"); // su historial se borra con el caso
        foreach (['casos_vt_receptores' => 'usuario_id', 'notificaciones' => 'usuario_id', 'usuario_departamentos_acceso' => 'usuario_id', 'usuario_empresas' => 'usuario_id'] as $t => $c) {
            $pdo->exec("DELETE FROM $t WHERE $c IN ($in)");
        }
        $pdo->exec("DELETE FROM usuarios WHERE id IN ($in)");
    }
    $pdo->exec("DELETE FROM perfiles WHERE codigo LIKE 'PRUEBABJ%'");
    // Quién recibe Back Office: como estaba antes de la prueba
    $pdo->exec('DELETE FROM casos_vt_receptores');
    $st = $pdo->prepare('INSERT IGNORE INTO casos_vt_receptores (usuario_id, asignado_por) SELECT id, :p FROM usuarios WHERE id = :u');
    foreach ($previos as $f) $st->execute([':u' => $f['usuario_id'], ':p' => $f['asignado_por']]);
    foreach ($usuarios as $u) foreach (['::1', '127.0.0.1'] as $ip) $pdo->prepare('DELETE FROM login_attempts WHERE fingerprint = :f')->execute([':f' => hash('sha256', "$ip|$u")]);
    foreach ($jars as $j) @unlink($j);
};
$cleanup();
register_shutdown_function($cleanup);

$admin = (int)$pdo->query("SELECT id FROM usuarios WHERE rol='Administrador' AND activo=1 ORDER BY id LIMIT 1")->fetchColumn();
$clave = 'BjPrueba#' . random_int(1000, 9999);
$ok = 0; $fail = 0;
$check = function (string $name, bool $cond, $got = null) use (&$ok, &$fail) { echo ($cond ? '  ✓ ' : '  ✗ ') . $name . ($cond ? '' : ' → ' . json_encode($got, JSON_UNESCAPED_UNICODE)) . "\n"; $cond ? $ok++ : $fail++; };
echo "Casos VT: quién recibe Back Office y casos de otro escritorio — $base\n";

// Sesión HTTP propia por usuario (cookie y token CSRF)
$sesion = function (string $usuario) use ($base, $clave, &$jars): Closure {
    $jar = $jars[] = tempnam(sys_get_temp_dir(), 'sgsbj');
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
$tablero = function (Closure $h): array { [$c, $r] = $h('api/casos_vt.php?action=tablero'); return $c === 200 ? $r : ['error' => $c]; };
$ids = fn(array $t): array => array_map(static fn($c) => (int)$c['id'], $t['casos'] ?? []);
$supDe = function (array $t, int $id): ?array { foreach ($t['supervisores'] ?? [] as $s) if ((int)$s['id'] === $id) return $s; return null; };

try {
    $check('el permiso «Elegir quién recibe Back Office» existe y pide «Ver de todos»', isset(Auth::permissionCatalog()['casos_vt.bandeja'])
        && Auth::permisoRequerido('casos_vt.bandeja') === 'casos_vt.todos');

    $perfiles = new PerfilService($pdo);
    $perfil = function (string $codigo, string $nombre, string $datos, array $permisos) use ($perfiles, $admin): int {
        $id = $perfiles->guardar(['nombre' => $nombre, 'codigo' => $codigo, 'datos' => $datos], 0)['id'];
        $perfiles->guardarPermisos($id, $permisos, $admin);
        return $id;
    };
    $pCampo = $perfil('PRUEBABJC', 'Prueba campo BJ', 'propio', ['attendance.self', 'casos_vt.view', 'casos_vt.atender']);
    $pEsc = $perfil('PRUEBABJE', 'Prueba escritorio BJ', 'zonas', ['casos_vt.view', 'casos_vt.gestionar']);
    $pLider = $perfil('PRUEBABJL', 'Prueba líder BJ', 'zonas', ['casos_vt.view', 'casos_vt.todos', 'casos_vt.gestionar', 'casos_vt.bandeja']);
    $pBo = $perfil('PRUEBABJB', 'Prueba Back Office BJ', 'zonas', ['casos_vt.view', 'casos_vt.solicitud']);
    $svc = new UsuarioService($pdo);
    $crear = function (string $dni, string $usuario, int $perfil) use ($svc, $admin, $clave, $pdo): int {
        $id = (int)$svc->guardar(['dni' => $dni, 'nombres' => 'Prueba', 'apellidos' => "Bandeja $usuario", 'email' => "$usuario@proviwin.test", 'usuario' => $usuario,
            'perfil_id' => $perfil, 'organizacion' => 'directo', 'zonas' => ['LIMA'], 'area_trabajo' => 'VT (visitas técnicas)', 'password' => $clave], 0, $admin)['id'];
        $pdo->exec("UPDATE usuarios SET debe_cambiar_password = 0, activo = 1, por_activar = 0 WHERE id = $id");
        return $id;
    };
    $campo = $crear('99999960', 'bj.campo', $pCampo);
    $esc1 = $crear('99999961', 'bj.esc1', $pEsc);
    $esc2 = $crear('99999962', 'bj.esc2', $pEsc);
    $lider = $crear('99999963', 'bj.lider', $pLider);
    $bo = $crear('99999964', 'bj.bo', $pBo);
    $nuevoBo = function () use ($pdo, $bo): int { // solicitud de Back Office recién registrada: queda en la bandeja
        $pdo->exec("INSERT INTO casos_vt (tipo, registrado_por, departamento, provincia, distrito, direccion, solicitud)
            VALUES ('Back Office', $bo, 'LIMA', 'LIMA', 'SAN BORJA', 'Av. Prueba 123', 'Prueba de bandeja')");
        return (int)$pdo->lastInsertId();
    };
    $pdo->exec('DELETE FROM casos_vt_receptores'); // empieza sin nadie elegido (se restaura al final)
    $caso1 = $nuevoBo();

    $h1 = $sesion('bj.esc1'); $h2 = $sesion('bj.esc2'); $hl = $sesion('bj.lider');
    $check('sin nadie elegido, la solicitud de Back Office la ven los dos de escritorio', in_array($caso1, $ids($tablero($h1)), true) && in_array($caso1, $ids($tablero($h2)), true));

    [$c, $r] = $h1('api/casos_vt.php?action=receptores', ['ids' => [$esc1]]);
    $check('un supervisor de escritorio no puede elegir quién recibe Back Office', $c === 403, [$c, $r]);
    [$c, $r] = $hl('api/casos_vt.php?action=receptores', ['ids' => [$campo]]);
    [$cl, $rl] = $hl('api/casos_vt.php?action=receptores', ['ids' => [$lider]]);
    $check('el líder solo puede elegir supervisores de escritorio (ni de campo ni líderes, que ya lo ven todo)', $c === 400 && $cl === 400, [$c, $r, $cl, $rl]);
    [$c, $r] = $hl('api/casos_vt.php?action=receptores', ['ids' => [$esc1]]);
    $fila = $pdo->query('SELECT usuario_id, asignado_por FROM casos_vt_receptores')->fetchAll(PDO::FETCH_ASSOC);
    $check('el líder elige a escritorio 1: queda anotado con quién lo eligió', $c === 200 && count($fila) === 1 && (int)$fila[0]['usuario_id'] === $esc1
        && (int)$fila[0]['asignado_por'] === $lider, [$c, $r, $fila]);

    $t1 = $tablero($h1); $t2 = $tablero($h2);
    $check('escritorio 1 (elegido) ve la solicitud; escritorio 2 ya no', in_array($caso1, $ids($t1), true) && !in_array($caso1, $ids($t2), true), [$ids($t1), $ids($t2)]);
    [$c] = $h2("api/casos_vt.php?action=detalle&id=$caso1");
    $check('escritorio 2 tampoco puede abrirla', $c === 404, $c);
    $version = 0;
    foreach ($t1['casos'] as $x) if ((int)$x['id'] === $caso1) $version = (int)$x['version'];
    [$c] = $h2('api/casos_vt.php?action=mover', ['id' => $caso1, 'version' => $version, 'supervisor' => $campo]);
    $check('ni moverla en el tablero', $c === 404, $c);
    $check('el líder la sigue viendo', in_array($caso1, $ids($tablero($hl)), true));
    [, , $paginaLider] = $hl('index.php?page=casos_vt');
    [, , $paginaEsc] = $h1('index.php?page=casos_vt');
    $check('el líder tiene «Quién recibe Back Office» con los de escritorio (escritorio 1 marcado) y sin líderes; escritorio no', str_contains($paginaLider, 'id="cvtReceptoresModal"')
        && (bool)preg_match('/value="' . $esc1 . '" id="cvtRec' . $esc1 . '" checked/', $paginaLider) && str_contains($paginaLider, 'id="cvtRec' . $esc2 . '"')
        && !str_contains($paginaLider, 'id="cvtRec' . $lider . '"') && !str_contains($paginaEsc, 'cvtReceptoresModal'));

    // Escritorio 1 deriva la solicitud al supervisor de campo: escritorio 2 ve que ese supervisor ya está ocupado
    [$c, $r] = $h1('api/casos_vt.php?action=mover', ['id' => $caso1, 'version' => $version, 'supervisor' => $campo]);
    $check('escritorio 1 deriva la solicitud al supervisor de campo y la toma', $c === 200
        && (int)$pdo->query("SELECT escritorio_id FROM casos_vt WHERE id = $caso1")->fetchColumn() === $esc1, [$c, $r]);
    $s2 = $supDe($tablero($h2), $campo);
    $a = $s2['ajenos'][0] ?? [];
    $check('a escritorio 2 le sale que el supervisor ya tiene ese caso: cuál, de quién y cuándo (sin dirección)', $s2 && (int)$s2['activos'] === 1 && count($s2['ajenos']) === 1
        && $a['codigo'] === sprintf('BO-%04d', $caso1) && $a['tipo'] === 'Back Office' && stripos($a['escritorio'], 'bj.esc1') !== false && !empty($a['asignado_en'])
        && !isset($a['direccion']), $s2);
    $check('a escritorio 1 (el dueño) y al líder no les sale como «de otro escritorio»', ($supDe($tablero($h1), $campo)['ajenos'] ?? null) === []
        && ($supDe($tablero($hl), $campo)['ajenos'] ?? null) === []);
    [, $rs] = $h2('api/casos_vt.php?action=supervisores');
    $enLista = null;
    foreach ($rs['data'] ?? [] as $x) if ((int)$x['id'] === $campo) $enLista = $x;
    $check('la lista de supervisores de la ventana del caso también lo trae', count($enLista['ajenos'] ?? []) === 1, $enLista);

    // Sin nadie elegido otra vez: la bandeja vuelve a llegarles a todos
    [$c] = $hl('api/casos_vt.php?action=receptores', []);
    $caso2 = $nuevoBo();
    $check('si el líder quita a todos, la bandeja vuelve a llegarles a todos los de escritorio', $c === 200
        && (int)$pdo->query('SELECT COUNT(*) FROM casos_vt_receptores')->fetchColumn() === 0 && in_array($caso2, $ids($tablero($h2)), true), $c);
} catch (Throwable $e) {
    $check('sin errores inesperados', false, $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine());
}

echo "\n$ok correctas, $fail con error.\n";
exit($fail ? 1 : 0);
