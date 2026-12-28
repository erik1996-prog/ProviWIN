<?php
// 05_TEST/integration/lider_activar_contrasenas_test.php - (2026-12-28) «Activar y contraseñas» del líder con su equipo.
// Reglas que prueba:
//   - Con «Activar y contraseñas» (users.team.access) el líder vuelve a activar a los suyos que dio de baja y les restablece la
//     contraseña (temporal; la cambian al ingresar). A los nuevos «Por activar» no los activa (lo hace la cuenta principal).
//   - Solo a su equipo (sus zonas y su área). Sin el permiso, no reactiva ni restablece.
//   - Los perfiles los crea solo la cuenta principal (decisión del usuario): el líder no crea, cambia ni elimina perfiles.
// Crea perfiles PRUEBAAC* y usuarios con DNI 99999955-57; BORRA todo al final.
// Uso (solo CLI): php 05_TEST/integration/lider_activar_contrasenas_test.php [url_base=http://localhost/ProviWIN]
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$base = rtrim($argv[1] ?? 'http://localhost/ProviWIN', '/');
$_SESSION = [];
require dirname(__DIR__, 2) . '/02_BACKEND/src/config/config.php';
require BACKEND_PATH . '/config/auth.php';
require BACKEND_PATH . '/services/UsuarioService.php';
$pdo = Database::getConnection();

$dnis = ['99999955', '99999956', '99999957'];
$usuarios = ['ac.lider', 'ac.sup', 'ac.fuera'];
$jar = tempnam(sys_get_temp_dir(), 'sgsac');
$cleanup = function () use ($pdo, $dnis, $usuarios, $jar) {
    $us = $pdo->query("SELECT id FROM usuarios WHERE dni IN ('" . implode("','", $dnis) . "')")->fetchAll(PDO::FETCH_COLUMN);
    if ($us) {
        $in = implode(',', array_map('intval', $us));
        foreach (['notificaciones', 'usuario_departamentos_acceso', 'usuario_empresas'] as $t) $pdo->exec("DELETE FROM $t WHERE usuario_id IN ($in)");
        $pdo->exec("DELETE FROM usuarios WHERE id IN ($in)");
    }
    $pdo->exec("DELETE FROM perfiles WHERE codigo LIKE 'PRUEBAAC%'");
    foreach ($usuarios as $u) foreach (['::1', '127.0.0.1'] as $ip) $pdo->prepare('DELETE FROM login_attempts WHERE fingerprint = :f')->execute([':f' => hash('sha256', "$ip|$u")]);
    @unlink($jar);
};
$cleanup();
register_shutdown_function($cleanup);

$admin = (int)$pdo->query("SELECT id FROM usuarios WHERE rol='Administrador' AND activo=1 ORDER BY id LIMIT 1")->fetchColumn();
$clave = 'AcPrueba#' . random_int(1000, 9999);
$ok = 0; $fail = 0;
$check = function (string $name, bool $cond, $got = null) use (&$ok, &$fail) { echo ($cond ? '  ✓ ' : '  ✗ ') . $name . ($cond ? '' : ' → ' . json_encode($got, JSON_UNESCAPED_UNICODE)) . "\n"; $cond ? $ok++ : $fail++; };
$valor = fn(string $sql) => $pdo->query($sql)->fetchColumn();
echo "Líder: activar y restablecer contraseñas de su equipo — $base\n";

try {
    $catalogo = Auth::permissionCatalog();
    $check('el permiso «Activar y contraseñas» existe y pide «Su equipo»; no hay permiso para que el líder cree perfiles',
        isset($catalogo['users.team.access']) && Auth::permisoRequerido('users.team.access') === 'users.team' && !isset($catalogo['users.team.profiles']));
    $check('sin «Ver» usuarios no queda «Su equipo» ni «Activar y contraseñas» (regla en cadena)', Auth::conDependencias(['users.team', 'users.team.access']) === []);

    // Perfiles de prueba: el del líder (Sus zonas a cargo, asigna el del supervisor) y el del supervisor
    $perfiles = new PerfilService($pdo);
    $sup = $perfiles->guardar(['nombre' => 'Prueba sup AC', 'codigo' => 'PRUEBAACS', 'datos' => 'propio'], 0)['id'];
    $perfiles->guardarPermisos($sup, ['supervision.view'], $admin);
    $lider = $perfiles->guardar(['nombre' => 'Prueba líder AC', 'codigo' => 'PRUEBAACL', 'datos' => 'zonas', 'asignables' => [$sup]], 0)['id'];
    $permisosLider = ['users.view', 'users.team', 'users.team.access'];
    $perfiles->guardarPermisos($lider, $permisosLider, $admin);

    $svc = new UsuarioService($pdo);
    $crear = function (string $dni, string $usuario, int $perfil, array $zonas) use ($svc, $admin, $clave, $pdo): int {
        $id = (int)$svc->guardar(['dni' => $dni, 'nombres' => 'Prueba', 'apellidos' => "Activar $usuario", 'email' => "$usuario@proviwin.test", 'usuario' => $usuario,
            'perfil_id' => $perfil, 'organizacion' => 'directo', 'zonas' => $zonas, 'area_trabajo' => 'VT (visitas técnicas)', 'password' => $clave], 0, $admin)['id'];
        $pdo->exec("UPDATE usuarios SET debe_cambiar_password = 0, activo = 1, por_activar = 0 WHERE id = $id");
        return $id;
    };
    $ids = ['lider' => $crear('99999955', 'ac.lider', $lider, ['LIMA']), 'sup' => $crear('99999956', 'ac.sup', $sup, ['LIMA']), 'fuera' => $crear('99999957', 'ac.fuera', $sup, ['NORTE CHICO'])];

    // Sesión del líder
    $csrf = '';
    $http = function (string $url, ?array $body = null) use ($jar, &$csrf): array {
        $ch = curl_init($url);
        $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_TIMEOUT => 60];
        if ($body !== null) $o += [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body), CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrf]];
        curl_setopt_array($ch, $o); $b = (string)curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        return [$code, json_decode($b, true) ?? [], $b];
    };
    $http("$base/api/auth.php?action=login", ['usuario' => 'ac.lider', 'password' => $clave]);
    [, , $pagina] = $http("$base/index.php?page=usuarios");
    preg_match('/<meta name="csrf-token" content="([^"]+)"/', $pagina, $m); $csrf = $m[1] ?? '';
    $api = "$base/api/usuarios.php";
    $check('en Usuarios el líder tiene «Activar y contraseñas» y no ve las pestañas Perfiles ni Permisos',
        str_contains($pagina, '"accesoEquipo":true') && !str_contains($pagina, 'data-tab="perfiles"') && !str_contains($pagina, 'id="mPerfil"'));

    // Perfiles: solo la cuenta principal
    [$c1] = $http("$api?action=perfil_guardar", ['id' => 0, 'nombre' => 'Prueba del líder AC', 'codigo' => 'PRUEBAACX', 'datos' => 'propio']);
    [$c2] = $http("$api?action=perfil_permisos", ['id' => $sup, 'permisos' => ['supervision.view', 'supervision.create']]);
    [$c3] = $http("$api?action=perfil_eliminar", ['id' => $sup]);
    [, $cat] = $http("$api?action=catalogos");
    $check('no crea, cambia ni elimina perfiles; solo elige entre los que su perfil asigna (sin catálogo de permisos)',
        $c1 === 403 && $c2 === 403 && $c3 === 403 && !(int)$valor("SELECT COUNT(*) FROM perfiles WHERE codigo = 'PRUEBAACX'")
        && array_map('intval', array_column($cat['data']['perfiles'] ?? [], 'id')) === [$sup] && ($cat['data']['permisos'] ?? null) === [], [$c1, $c2, $c3]);

    // Activar
    [$c4] = $http("$api?action=estado", ['id' => $ids['sup'], 'activo' => false]);
    [$c5, $r5] = $http("$api?action=estado", ['id' => $ids['sup'], 'activo' => true]);
    $check('da de baja y vuelve a activar a uno de su equipo', $c4 === 200 && $c5 === 200 && (int)$valor("SELECT activo FROM usuarios WHERE id = {$ids['sup']}") === 1, [$c4, $c5, $r5['message'] ?? '']);
    $pdo->exec("UPDATE usuarios SET activo = 0 WHERE id = {$ids['fuera']}");
    [$c6] = $http("$api?action=estado", ['id' => $ids['fuera'], 'activo' => true]);
    $check('no activa a alguien fuera de su equipo (otra zona)', $c6 === 422 && (int)$valor("SELECT activo FROM usuarios WHERE id = {$ids['fuera']}") === 0, $c6);
    $pdo->exec("UPDATE usuarios SET activo = 0, por_activar = 1 WHERE id = {$ids['sup']}");
    [$c7] = $http("$api?action=estado", ['id' => $ids['sup'], 'activo' => true]);
    $check('a un usuario nuevo «Por activar» no lo activa (lo hace la cuenta principal)', $c7 === 403 && (int)$valor("SELECT activo FROM usuarios WHERE id = {$ids['sup']}") === 0, $c7);
    $pdo->exec("UPDATE usuarios SET activo = 1, por_activar = 0 WHERE id = {$ids['sup']}");

    // Contraseñas
    [$c8, $r8] = $http("$api?action=restablecer_password", ['id' => $ids['sup']]);
    [$c9] = $http("$api?action=restablecer_password", ['id' => $ids['fuera']]);
    $check('restablece la contraseña de uno de su equipo (temporal, se cambia al ingresar); no la de alguien de otra zona',
        $c8 === 200 && strlen((string)($r8['password'] ?? '')) >= 8 && (int)$valor("SELECT debe_cambiar_password FROM usuarios WHERE id = {$ids['sup']}") === 1 && $c9 === 422, [$c8, $c9]);

    // Sin el permiso
    $perfiles->guardarPermisos($lider, ['users.view', 'users.team'], $admin);
    $pdo->exec("UPDATE usuarios SET activo = 0 WHERE id = {$ids['sup']}");
    [$c10] = $http("$api?action=estado", ['id' => $ids['sup'], 'activo' => true]);
    [$c11] = $http("$api?action=restablecer_password", ['id' => $ids['sup']]);
    [$c12] = $http("$api?action=estado", ['id' => $ids['sup'], 'activo' => false]);
    $check('sin «Activar y contraseñas» no reactiva ni restablece (dar de baja sigue con «Su equipo»)', $c10 === 403 && $c11 === 403 && $c12 === 200, [$c10, $c11, $c12]);
} catch (Throwable $e) {
    $check('sin errores inesperados', false, $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine());
}

echo "\n$ok correctas, $fail con error.\n";
exit($fail ? 1 : 0);
