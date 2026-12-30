<?php
// 05_TEST/integration/casos_vt_postventa_test.php - (2026-12-29) Perfil «Vista Post venta» (cambio de base 2026-12-29_02).
// Pedido del usuario: «un usuario que solo va a tener vista de ver los casos que son exclusivamente de postventa, para ver cómo va
// el proceso, en qué estado va». Reglas que prueba:
//   - El perfil VPV existe con «Ver» Casos VT y «Ver Post venta», tipo Coordinador y «Sus zonas a cargo»; lo asignan el líder
//     técnico, el subgerente, el gerente general y el administrador.
//   - Ve todos los casos de Post venta de sus zonas (aunque no los registró ni los tenga a cargo) y ningún otro tipo.
//   - Ve todo el avance (escritorio, campo, atención e historial interno) pero no cambia nada: ni guardar, ni registrar, ni
//     iniciar, ni tablero, ni supervisores. Su pantalla no trae pestañas de tipo ni botón de registrar y empieza en Casos VT.
//   - Con otra zona no ve los casos de Lima. Escritorio sin «Ver Post venta» sigue viendo solo lo suyo.
// Usa el perfil VPV real; crea el perfil PRUEBAPVE (escritorio), usuarios con DNI 99999988, 99999989, 99999994 y 99999969 y sus
// casos; BORRA todo al final.
// Uso (solo CLI): php 05_TEST/integration/casos_vt_postventa_test.php [url_base=http://localhost/ProviWIN]
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$base = rtrim($argv[1] ?? 'http://localhost/ProviWIN', '/');
$_SESSION = [];
require dirname(__DIR__, 2) . '/02_BACKEND/src/config/config.php';
require BACKEND_PATH . '/config/auth.php';
require BACKEND_PATH . '/services/UsuarioService.php';
require BACKEND_PATH . '/config/casos_vt.php';
$pdo = Database::getConnection();

$dnis = ['99999988', '99999989', '99999994', '99999969'];
$usuarios = ['pv.ver', 'pv.esc', 'pv.cusco', 'pv.esc2'];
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
    $pdo->exec("DELETE FROM perfiles WHERE codigo LIKE 'PRUEBAPV%'");
    foreach ($usuarios as $u) foreach (['::1', '127.0.0.1'] as $ip) $pdo->prepare('DELETE FROM login_attempts WHERE fingerprint = :f')->execute([':f' => hash('sha256', "$ip|$u")]);
    foreach ($jars as $j) @unlink($j);
};
$cleanup();
register_shutdown_function($cleanup);

$admin = (int)$pdo->query("SELECT id FROM usuarios WHERE rol='Administrador' AND activo=1 ORDER BY id LIMIT 1")->fetchColumn();
$clave = 'PvPrueba#' . random_int(1000, 9999);
$ok = 0; $fail = 0;
$check = function (string $name, bool $cond, $got = null) use (&$ok, &$fail) { echo ($cond ? '  ✓ ' : '  ✗ ') . $name . ($cond ? '' : ' → ' . json_encode($got, JSON_UNESCAPED_UNICODE)) . "\n"; $cond ? $ok++ : $fail++; };
echo "Casos VT: perfil «Vista Post venta» — $base\n";

// Sesión HTTP propia por usuario (cookie y token CSRF)
$sesion = function (string $usuario) use ($base, $clave, &$jars): Closure {
    $jar = $jars[] = tempnam(sys_get_temp_dir(), 'sgspv');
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
// Lista con la búsqueda de los casos de esta prueba (así no cuentan otros casos de la base)
$lista = function (Closure $h, string $query = '') { [$c, $r] = $h('api/casos_vt.php?action=lista&q=' . rawurlencode('Av. Prueba PV') . $query); return $c === 200 ? $r : ['error' => $c]; };
$ids = static fn(array $r): array => array_map(static fn($x) => (int)$x['id'], $r['data'] ?? []);

try {
    // 1. El perfil que crea el cambio de base
    $vpv = $pdo->query("SELECT id, nombre, rol_base, alcance FROM perfiles WHERE codigo = 'VPV'")->fetch(PDO::FETCH_ASSOC);
    $check('existe el perfil «Vista Post venta» (tipo Coordinador, sus zonas a cargo)', $vpv && $vpv['nombre'] === 'Vista Post venta'
        && $vpv['rol_base'] === 'Coordinador' && $vpv['alcance'] === 'zonas', $vpv);
    if (!$vpv) throw new RuntimeException('Falta aplicar el cambio de base 2026-12-29_02_perfil_vista_post_venta.');
    $permisos = $pdo->query("SELECT permiso FROM perfil_permisos WHERE perfil_id = {$vpv['id']} ORDER BY permiso")->fetchAll(PDO::FETCH_COLUMN);
    $check('sus permisos: Ver Casos VT y Ver Post venta, nada más', $permisos === ['casos_vt.postventa', 'casos_vt.view'], $permisos);
    $asignan = $pdo->query("SELECT p.codigo FROM perfil_asignables pa JOIN perfiles p ON p.id = pa.perfil_id WHERE pa.asignable_id = {$vpv['id']} ORDER BY p.codigo")->fetchAll(PDO::FETCH_COLUMN);
    $check('lo asignan el administrador, el gerente general, el líder técnico y el subgerente', $asignan === ['ADMIN', 'GG', 'LT', 'SUBG'], $asignan);

    $perfiles = new PerfilService($pdo);
    $pEsc = $perfiles->guardar(['nombre' => 'Prueba escritorio PV', 'codigo' => 'PRUEBAPVE', 'datos' => 'zonas'], 0)['id'];
    $perfiles->guardarPermisos($pEsc, ['casos_vt.view', 'casos_vt.gestionar'], $admin);
    $svc = new UsuarioService($pdo);
    $crear = function (string $dni, string $usuario, int $perfil, string $zona) use ($svc, $admin, $clave, $pdo): int {
        $id = (int)$svc->guardar(['dni' => $dni, 'nombres' => 'Prueba', 'apellidos' => "Postventa $usuario", 'email' => "$usuario@proviwin.test", 'usuario' => $usuario,
            'perfil_id' => $perfil, 'organizacion' => 'directo', 'zonas' => [$zona], 'area_trabajo' => 'VT (visitas técnicas)', 'password' => $clave], 0, $admin)['id'];
        $pdo->exec("UPDATE usuarios SET debe_cambiar_password = 0, activo = 1, por_activar = 0 WHERE id = $id");
        return $id;
    };
    $ver = $crear('99999988', 'pv.ver', (int)$vpv['id'], 'LIMA');
    $esc = $crear('99999989', 'pv.esc', $pEsc, 'LIMA');
    $cusco = $crear('99999994', 'pv.cusco', (int)$vpv['id'], 'CUSCO');
    $esc2 = $crear('99999969', 'pv.esc2', $pEsc, 'LIMA');

    // Casos: dos de Post venta (de dos supervisores de escritorio), uno de Avería y uno de Back Office. pv.esc2 hace también de
    // supervisor de campo (cualquier usuario sirve: la prueba no inicia sesión con él)
    $caso = function (string $tipo, int $escritorio, array $extra = []) use ($pdo): int {
        $c = $extra + ['tipo' => $tipo, 'registrado_por' => $escritorio, 'escritorio_id' => $escritorio, 'departamento' => 'LIMA', 'provincia' => 'LIMA',
            'distrito' => 'SAN BORJA', 'direccion' => 'Av. Prueba PV 123', 'orden_id' => $tipo === 'Back Office' ? null : (string)random_int(9100000, 9199999),
            'ticket' => $tipo === 'Back Office' ? null : 'T' . random_int(100000, 999999), 'solicitud' => $tipo === 'Back Office' ? 'Prueba de vista' : null];
        $pdo->prepare('INSERT INTO casos_vt (' . implode(', ', array_keys($c)) . ') VALUES (:' . implode(', :', array_keys($c)) . ')')->execute($c);
        return (int)$pdo->lastInsertId();
    };
    $pv1 = $caso('Post venta', $esc, ['estado_escritorio' => SGS_CASOS_VT_DERIVADO, 'supervisor_id' => $esc2, 'asignado_en' => date('Y-m-d H:i:s'),
        'estado_campo' => 'Caso no puede ejecutarse', 'detalle_campo' => 'Prueba de campo PV']);
    $pv2 = $caso('Post venta', $esc2, ['estado_escritorio' => SGS_CASOS_VT_DERIVADO, 'supervisor_id' => $esc2, 'asignado_en' => date('Y-m-d H:i:s')]);
    $av = $caso('Avería', $esc);
    $bo = $caso('Back Office', $esc);
    $pdo->prepare('INSERT INTO casos_vt_historial (caso_id, usuario_id, accion, interno) VALUES (:c, :u, :a, 1)')->execute([':c' => $pv1, ':u' => $esc, ':a' => 'Prueba interna PV']);
    $pdo->prepare('INSERT INTO casos_vt_atenciones (caso_id, supervisor_id, inicio) VALUES (:c, :s, NOW())')->execute([':c' => $pv2, ':s' => $esc2]);

    $hv = $sesion('pv.ver'); $he = $sesion('pv.esc'); $hc = $sesion('pv.cusco');

    // 2. Lista: todos los de Post venta de su zona y ningún otro tipo
    $r = $lista($hv);
    $check('ve los dos casos de Post venta (de dos supervisores de escritorio) y no los de Avería ni Back Office', $ids($r) === [$pv2, $pv1], $r);
    $check('las pestañas solo cuentan Post venta', ($r['por_tipo'] ?? null) === ['Avería' => 0, 'Post venta' => 2, 'Back Office' => 0], $r['por_tipo'] ?? $r);
    $check('no le llegan los filtros de escritorio (por validar, registrantes)', !isset($r['por_validar']) && !isset($r['registrantes']), array_keys($r));
    $check('filtro «En atención en campo»: el que se está atendiendo', $ids($lista($hv, '&estado[]=' . rawurlencode('En atención en campo'))) === [$pv2]);
    $check('filtro «Por validar»: el que espera validación de escritorio', $ids($lista($hv, '&estado[]=Por%20validar')) === [$pv1]);
    $check('pedir la pestaña Avería: nada', $ids($lista($hv, '&tipo=' . rawurlencode('Avería'))) === []);

    // 3. Detalle: todo el avance, nada para cambiar
    [$c, $d] = $hv("api/casos_vt.php?action=detalle&id=$pv1");
    $x = $d['data'] ?? [];
    $check('abre el caso de Post venta con el estado de campo y su detalle (no «En validación»)', $c === 200 && ($x['estado_campo'] ?? '') === 'Caso no puede ejecutarse'
        && ($x['detalle_campo'] ?? '') === 'Prueba de campo PV' && ($x['escritorio'] ?? '') !== '', [$c, $x]);
    $check('no puede hacer nada con el caso', isset($x['puede']) && !array_filter($x['puede']), $x['puede'] ?? $x);
    $check('ve el historial interno', in_array('Prueba interna PV', array_column($d['historial'] ?? [], 'accion'), true), $d['historial'] ?? $d);
    [$c, $d] = $hv("api/casos_vt.php?action=detalle&id=$pv2");
    $check('ve desde cuándo lo atiende el supervisor de campo', $c === 200 && ($d['data']['atencion_inicio'] ?? null) !== null, [$c, $d['data'] ?? $d]);
    foreach (['Avería' => $av, 'Back Office' => $bo] as $tipo => $id) {
        [$c] = $hv("api/casos_vt.php?action=detalle&id=$id");
        $check("un caso de $tipo: no existe para él (404)", $c === 404, $c);
    }

    // 4. No cambia nada
    $version = (int)$pdo->query("SELECT version FROM casos_vt WHERE id = $pv1")->fetchColumn();
    [$c, $r] = $hv('api/casos_vt.php?action=guardar', ['id' => $pv1, 'version' => $version, 'validacion_campo' => 'Confirmar', 'detalle_escritorio' => 'Prueba']);
    $check('guardar cambios en un caso: no', $c === 409 && ($r['message'] ?? '') === 'No puedes cambiar este caso.', [$c, $r]);
    [$c] = $hv('api/casos_vt.php?action=guardar', ['tipo' => 'Post venta', 'ubicacion' => 'LIMA|LIMA|SAN BORJA', 'direccion' => 'Av. Prueba PV 999']);
    $check('registrar un caso: no (403)', $c === 403, $c);
    [$c] = $hv('api/casos_vt.php?action=atencion', ['id' => $pv1, 'paso' => 'iniciar']);
    $check('iniciar un caso: no', $c === 409, $c);
    foreach (['tablero', 'supervisores', 'orden&numero=123'] as $accion) {
        [$c] = $hv("api/casos_vt.php?action=$accion");
        $check("«{$accion}» es solo de escritorio (403)", $c === 403, $c);
    }
    [$c] = $hv('api/casos_vt.php?action=receptores', ['ids' => [$ver]]);
    $check('elegir quién recibe Back Office: no (403)', $c === 403, $c);
    $check('el caso quedó igual', (int)$pdo->query("SELECT version FROM casos_vt WHERE id = $pv1")->fetchColumn() === $version
        && $pdo->query("SELECT validacion_campo FROM casos_vt WHERE id = $pv1")->fetchColumn() === null);

    // 5. Su pantalla
    [$c, , $pagina] = $hv('index.php?page=casos_vt');
    $check('la pantalla abre sin pestañas de tipo, sin tablero y sin botón de registrar', $c === 200 && str_contains($pagina, 'id="casosVt"')
        && !str_contains($pagina, 'id="cvtTipos"') && !str_contains($pagina, 'data-cvt-vista="tablero"') && !str_contains($pagina, 'id="cvtNuevo"'), $c);
    $check('el filtro de estado trae los de Post venta y no los de Back Office', str_contains($pagina, '>Derivado a PEXT<') && !str_contains($pagina, '>Cliente indica ya resuelto<'));
    $check('el programa sabe que solo mira Post venta', str_contains($pagina, '"solo_postventa":true') && str_contains($pagina, '"gestionar":false'));
    [$c, , $pagina] = $hv('index.php');
    $check('al entrar empieza en Casos VT', $c === 200 && str_contains($pagina, 'id="casosVt"'), $c);

    // 6. Otra zona y escritorio sin «Ver Post venta»
    $r = $lista($hc);
    $check('con la zona Cusco no ve los casos de Lima', $ids($r) === [] && array_sum($r['por_tipo'] ?? [1]) === 0, $r);
    $r = $lista($he);
    $check('escritorio sin «Ver Post venta» sigue viendo solo lo suyo (no el Post venta de otro escritorio)', $ids($r) === [$bo, $av, $pv1], $ids($r));
} catch (Throwable $e) {
    $check('sin errores: ' . $e->getMessage(), false);
}

echo "\n$ok correctas, $fail con error.\n";
exit($fail ? 1 : 0);
