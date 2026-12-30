<?php
// 05_TEST/integration/casos_vt_borrar_test.php - (2026-12-30) Casos VT: borrar un caso registrado por error (permiso «Borrar casos»;
// el cambio de base 2026-12-30_03 se lo da a Líder técnico y Supervisor de escritorio). Reglas que prueba (pedido del usuario: «que el
// perfil del líder técnico y de los supervisores de escritorio puedan borrar los casos de repente mal subidos»):
//   - Sin el permiso no se borra (403) y la pantalla no trae «Borrar caso».
//   - Con el permiso, solo los casos que ve (los demás: 404), con el motivo (al menos 5 caracteres) y la versión al día (409).
//   - Se borra el caso con su historial, su atención de campo y sus avisos viejos; avisa una vez a quien lo registró y a los
//     supervisores a cargo (no a quien borra) y deja una copia completa en el registro de auditoría.
//   - El líder técnico (ve todos) borra también los casos de otro supervisor de escritorio.
// Crea perfiles PRUEBABC* y usuarios con DNI 99999851-53 y sus casos; BORRA todo al final.
// Uso (solo CLI): php 05_TEST/integration/casos_vt_borrar_test.php [url_base=http://localhost/ProviWIN]
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$base = rtrim($argv[1] ?? 'http://localhost/ProviWIN', '/');
$_SESSION = [];
require dirname(__DIR__, 2) . '/02_BACKEND/src/config/config.php';
require BACKEND_PATH . '/config/auth.php';
require BACKEND_PATH . '/services/UsuarioService.php';
require BACKEND_PATH . '/config/casos_vt.php';
require __DIR__ . '/fixtures/perfil_prueba.php';
$pdo = Database::getConnection();

$dnis = ['99999851', '99999852', '99999853'];
$usuarios = ['bc.lider', 'bc.esc', 'bc.campo'];
$jars = [];
$cleanup = function () use ($pdo, $dnis, $usuarios, &$jars) {
    $us = $pdo->query("SELECT id FROM usuarios WHERE dni IN ('" . implode("','", $dnis) . "')")->fetchAll(PDO::FETCH_COLUMN);
    if ($us) {
        $in = implode(',', array_map('intval', $us));
        $pdo->exec("DELETE FROM casos_vt WHERE registrado_por IN ($in) OR supervisor_id IN ($in) OR escritorio_id IN ($in)"); // historial y atenciones se borran con el caso
        $pdo->exec("DELETE FROM casos_vt_atenciones WHERE supervisor_id IN ($in)");
        foreach (['notificaciones' => 'usuario_id', 'usuario_departamentos_acceso' => 'usuario_id', 'usuario_empresas' => 'usuario_id'] as $t => $c) {
            $pdo->exec("DELETE FROM $t WHERE $c IN ($in)");
        }
        $pdo->exec("DELETE FROM usuarios WHERE id IN ($in)");
    }
    $pdo->exec("DELETE FROM perfiles WHERE codigo LIKE 'PRUEBABC%'");
    foreach ($usuarios as $u) foreach (['::1', '127.0.0.1'] as $ip) $pdo->prepare('DELETE FROM login_attempts WHERE fingerprint = :f')->execute([':f' => hash('sha256', "$ip|$u")]);
    foreach ($jars as $j) @unlink($j);
};
$cleanup();
register_shutdown_function($cleanup);

$admin = (int)$pdo->query("SELECT id FROM usuarios WHERE rol='Administrador' AND activo=1 ORDER BY id LIMIT 1")->fetchColumn();
$clave = 'BcPrueba#' . random_int(1000, 9999);
$ok = 0; $fail = 0;
$check = function (string $name, bool $cond, $got = null) use (&$ok, &$fail) { echo ($cond ? '  ✓ ' : '  ✗ ') . $name . ($cond ? '' : ' → ' . json_encode($got, JSON_UNESCAPED_UNICODE)) . "\n"; $cond ? $ok++ : $fail++; };
echo "Casos VT: borrar casos registrados por error — $base\n";

// Sesión HTTP propia por usuario (cookie y token CSRF); devuelve también la página de Casos VT
$sesion = function (string $usuario) use ($base, $clave, &$jars): array {
    $jar = $jars[] = tempnam(sys_get_temp_dir(), 'sgsbc');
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
    return [$http, $pagina];
};
$detalle = function (Closure $h, int $id): array { [$c, $r] = $h("api/casos_vt.php?action=detalle&id=$id"); return $c === 200 ? $r['data'] : ['error' => $c]; };
$borrar = fn(Closure $h, int $id, int $version, string $motivo): array => $h('api/casos_vt.php?action=borrar', ['id' => $id, 'version' => $version, 'motivo' => $motivo]);
$existe = fn(string $tabla, string $columna, int $id): int => (int)$pdo->query("SELECT COUNT(*) FROM $tabla WHERE $columna = $id")->fetchColumn();
$avisos = function (int $usuario) use ($pdo): array {
    return $pdo->query("SELECT titulo, mensaje, url_destino FROM notificaciones WHERE usuario_id = $usuario ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
};
// Entradas del registro de auditoría de hoy con el caso borrado
$auditoria = function (int $caso): array {
    $f = LOG_PATH . '/backend/' . SYSTEM_CODE . '-BACKEND-' . date('Y-m-d') . '.log';
    $hallados = [];
    foreach (is_file($f) ? file($f, FILE_IGNORE_NEW_LINES) : [] as $l) {
        $r = json_decode($l, true);
        if (($r['type'] ?? '') === 'audit_caso_vt_deleted' && (int)($r['context']['caso_id'] ?? 0) === $caso) $hallados[] = $r;
    }
    return $hallados;
};

try {
    // Perfiles de prueba como los reales: líder técnico (ve todos), escritorio y campo (este sin «Borrar casos»)
    $pLider = sgsPerfilPrueba($pdo, 'PRUEBABCL', 'zonas', ['casos_vt.view', 'casos_vt.todos', 'casos_vt.gestionar', 'casos_vt.delete']);
    $pEsc = sgsPerfilPrueba($pdo, 'PRUEBABCE', 'zonas', ['casos_vt.view', 'casos_vt.gestionar', 'casos_vt.delete']);
    $pCampo = sgsPerfilPrueba($pdo, 'PRUEBABCC', 'propio', ['attendance.self', 'casos_vt.view', 'casos_vt.atender']);
    $svc = new UsuarioService($pdo);
    $crear = function (string $dni, string $usuario, int $perfil) use ($svc, $admin, $clave, $pdo): int {
        $id = (int)$svc->guardar(['dni' => $dni, 'nombres' => 'Prueba', 'apellidos' => "Borrar $usuario", 'email' => "$usuario@proviwin.test", 'usuario' => $usuario,
            'perfil_id' => $perfil, 'organizacion' => 'directo', 'zonas' => ['LIMA'], 'area_trabajo' => 'VT (visitas técnicas)', 'password' => $clave], 0, $admin)['id'];
        $pdo->exec("UPDATE usuarios SET debe_cambiar_password = 0, activo = 1, por_activar = 0 WHERE id = $id");
        return $id;
    };
    $lider = $crear('99999851', 'bc.lider', $pLider);
    $esc = $crear('99999852', 'bc.esc', $pEsc);
    $campo = $crear('99999853', 'bc.campo', $pCampo);
    // Solicitudes de Back Office con su supervisor de escritorio a cargo (y una ya derivada a campo, con historial y atención abierta)
    $caso = function (int $registro, int $escritorio, ?int $supervisor) use ($pdo): int {
        $pdo->prepare("INSERT INTO casos_vt (tipo, registrado_por, departamento, provincia, distrito, direccion, solicitud, estado_escritorio, supervisor_id,
            escritorio_id, asignado_en) VALUES ('Back Office', :r, 'LIMA', 'LIMA', 'SAN BORJA', 'Av. Prueba 789', 'Prueba de borrado', :d, :s, :e, :a)")
            ->execute([':r' => $registro, ':e' => $escritorio, ':s' => $supervisor, ':d' => $supervisor ? SGS_CASOS_VT_DERIVADO : null, ':a' => $supervisor ? date('Y-m-d H:i:s') : null]);
        return (int)$pdo->lastInsertId();
    };
    $c1 = $caso($esc, $esc, $campo);   // de escritorio, derivado a campo
    $c2 = $caso($lider, $lider, null); // a cargo del líder: escritorio no lo ve
    $c3 = $caso($esc, $esc, null);     // de escritorio: lo borra el líder
    $h = $pdo->prepare('INSERT INTO casos_vt_historial (caso_id, usuario_id, accion, interno) VALUES (:c, :u, :a, :i)');
    $h->execute([':c' => $c1, ':u' => $esc, ':a' => 'Registró la solicitud', ':i' => 0]);
    $h->execute([':c' => $c1, ':u' => $esc, ':a' => 'Asignó a Prueba Borrar bc.campo', ':i' => 1]);
    $pdo->prepare('INSERT INTO casos_vt_atenciones (caso_id, supervisor_id, inicio) VALUES (:c, :s, NOW())')->execute([':c' => $c1, ':s' => $campo]);
    sgsCasosVtAvisar($pdo, $campo, 'Caso VT asignado: ' . sprintf('BO-%04d', $c1), 'Prueba de borrado.', $c1); // aviso viejo: se borra con el caso
    $codigo1 = sprintf('BO-%04d', $c1);
    [$hl, $pagLider] = $sesion('bc.lider');
    [$he, $pagEsc] = $sesion('bc.esc');
    [$hc, $pagCampo] = $sesion('bc.campo');

    // 1. Pantalla y permisos
    $check('escritorio con el permiso: la pantalla trae «Borrar caso» y su ventana con el motivo',
        str_contains($pagEsc, 'id="cvtBorrar"') && str_contains($pagEsc, 'id="cvtBorrarModal"') && str_contains($pagEsc, 'id="cvtBorrarMotivo"'));
    $check('campo sin el permiso: la pantalla no trae «Borrar caso»', str_contains($pagCampo, 'id="cvtForm"') && !str_contains($pagCampo, 'cvtBorrar'));
    $d = $detalle($hc, $c1);
    $check('campo ve su caso derivado, pero sin la opción de borrar', ($d['puede']['borrar'] ?? null) === false, $d['puede'] ?? $d);
    [$c, $r] = $borrar($hc, $c1, (int)($d['version'] ?? 0), 'Prueba sin permiso');
    $check('campo no puede borrar (403)', $c === 403 && str_contains($r['message'] ?? '', 'No tienes permiso para borrar casos'), [$c, $r]);
    $d = $detalle($he, $c1);
    $check('escritorio ve la opción de borrar en su caso', ($d['puede']['borrar'] ?? null) === true, $d['puede'] ?? $d);

    // 2. Solo los que ve, con el motivo y la versión al día
    [$c, $r] = $borrar($he, $c2, 1, 'Prueba de alcance');
    $check('escritorio no borra un caso que no ve (404) y el caso sigue', $c === 404 && $existe('casos_vt', 'id', $c2) === 1, [$c, $r]);
    [$c, $r] = $borrar($he, $c1, (int)$d['version'], 'mal');
    $check('sin motivo de al menos 5 caracteres no se borra (y marca el campo motivo)', $c === 400 && ($r['campo'] ?? '') === 'motivo' && $existe('casos_vt', 'id', $c1) === 1, [$c, $r]);
    [$c, $r] = $borrar($he, $c1, (int)$d['version'] + 1, 'Registrado dos veces');
    $check('con la versión vieja (otro lo cambió) no se borra (409)', $c === 409 && $existe('casos_vt', 'id', $c1) === 1, [$c, $r]);

    // 3. Se borra con todo lo suyo, avisa y deja la copia
    $motivo = 'Registrado dos veces por error [PRUEBA-BC]';
    [$c, $r] = $borrar($he, $c1, (int)$d['version'], $motivo);
    $check('escritorio borra su caso', $c === 200 && ($r['message'] ?? '') === "$codigo1 borrado. Quedó una copia en el registro de auditoría.", [$c, $r]);
    $check('el caso ya no existe, ni su historial ni su atención de campo',
        $existe('casos_vt', 'id', $c1) === 0 && $existe('casos_vt_historial', 'caso_id', $c1) === 0 && $existe('casos_vt_atenciones', 'caso_id', $c1) === 0);
    $a = $avisos($campo);
    $check('el supervisor de campo recibe «Caso VT borrado» con el motivo, y su aviso viejo del caso se borró',
        count($a) === 1 && $a[0]['titulo'] === "Caso VT borrado: $codigo1" && str_contains($a[0]['mensaje'], $motivo) && $a[0]['url_destino'] === 'index.php?page=casos_vt', $a);
    $check('quien borra (y lo registró) no se avisa a sí mismo', $avisos($esc) === [], $avisos($esc));
    $au = $auditoria($c1);
    $check('queda una copia en el registro de auditoría: quién, el motivo, el caso y su historial', count($au) === 1 && (int)$au[0]['user_id'] === $esc
        && $au[0]['context']['motivo'] === $motivo && (int)$au[0]['context']['copia']['id'] === $c1 && count($au[0]['context']['historial']) === 2, $au);
    [$c, $r] = $borrar($he, $c1, (int)$d['version'], $motivo);
    $check('borrarlo otra vez: ya no existe (404)', $c === 404, [$c, $r]);

    // 4. El líder técnico borra el de otro supervisor de escritorio; escritorio (lo registró y lo tenía a cargo) recibe un solo aviso
    $d3 = $detalle($hl, $c3);
    [$c, $r] = $borrar($hl, $c3, (int)($d3['version'] ?? 0), 'Solicitud de prueba que no correspondía');
    $a = $avisos($esc);
    $check('el líder técnico borra un caso de escritorio y escritorio recibe un solo aviso', $c === 200 && $existe('casos_vt', 'id', $c3) === 0
        && count($a) === 1 && str_contains($a[0]['mensaje'], 'Solicitud de prueba que no correspondía'), [$c, $r, $a]);
    [$c, $r] = $he('api/casos_vt.php?action=lista');
    $ids = array_map(static fn($x) => (int)$x['id'], $r['data'] ?? []);
    $check('la lista de escritorio ya no trae los casos borrados', $c === 200 && !in_array($c1, $ids, true) && !in_array($c3, $ids, true), [$c, $ids]);

    // 5. Los perfiles reales tienen el permiso (cambio de base 2026-12-30_03)
    $reales = $pdo->query("SELECT p.codigo FROM perfil_permisos pp JOIN perfiles p ON p.id = pp.perfil_id WHERE pp.permiso = 'casos_vt.delete' AND p.codigo IN ('LT', 'SESC') ORDER BY p.codigo")->fetchAll(PDO::FETCH_COLUMN);
    $check('Líder técnico y Supervisor de escritorio tienen «Borrar casos»', $reales === ['LT', 'SESC'], $reales);
} catch (Throwable $e) {
    $check('sin excepciones', false, $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
}

echo "\n$ok correctas, $fail con error.\n";
exit($fail ? 1 : 0);
