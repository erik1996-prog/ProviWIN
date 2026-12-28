<?php
// 05_TEST/integration/casos_vt_mapa_test.php - (2026-12-28) Mapa de supervisores de Casos VT y ubicación en turno.
// Reglas que prueba:
//   - El supervisor de campo («Atender casos») con turno abierto manda su ubicación (api/asistencia.php?action=ubicacion): se
//     guarda la última del día, como mucho una vez por minuto; sin turno no se guarda. Otros usuarios no pueden mandarla.
//   - El tablero muestra su estado (En turno, En almuerzo…), su supervisión abierta y quién terminó su turno.
//   - La posición (GPS del celular) solo llega a quien tiene «Mapa de supervisores» (pide «Gestionar casos»).
// Crea perfiles PRUEBAMP* y usuarios con DNI 99999958-59; BORRA todo al final.
// Uso (solo CLI): php 05_TEST/integration/casos_vt_mapa_test.php [url_base=http://localhost/ProviWIN]
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$base = rtrim($argv[1] ?? 'http://localhost/ProviWIN', '/');
$_SESSION = [];
require dirname(__DIR__, 2) . '/02_BACKEND/src/config/config.php';
require BACKEND_PATH . '/config/auth.php';
require BACKEND_PATH . '/services/UsuarioService.php';
$pdo = Database::getConnection();

$dnis = ['99999958', '99999959'];
$usuarios = ['mp.campo', 'mp.escritorio'];
$jars = [];
$cleanup = function () use ($pdo, $dnis, $usuarios, &$jars) {
    $us = $pdo->query("SELECT id FROM usuarios WHERE dni IN ('" . implode("','", $dnis) . "')")->fetchAll(PDO::FETCH_COLUMN);
    if ($us) {
        $in = implode(',', array_map('intval', $us));
        $pdo->exec("DELETE FROM supervisiones WHERE supervisor_id IN ($in)");
        foreach (['asistencia_supervisores' => 'supervisor_id', 'notificaciones' => 'usuario_id', 'usuario_departamentos_acceso' => 'usuario_id', 'usuario_empresas' => 'usuario_id'] as $t => $c) {
            $pdo->exec("DELETE FROM $t WHERE $c IN ($in)");
        }
        $pdo->exec("DELETE FROM usuarios WHERE id IN ($in)");
    }
    $pdo->exec("DELETE FROM perfiles WHERE codigo LIKE 'PRUEBAMP%'");
    foreach ($usuarios as $u) foreach (['::1', '127.0.0.1'] as $ip) $pdo->prepare('DELETE FROM login_attempts WHERE fingerprint = :f')->execute([':f' => hash('sha256', "$ip|$u")]);
    foreach ($jars as $j) @unlink($j);
};
$cleanup();
register_shutdown_function($cleanup);

$admin = (int)$pdo->query("SELECT id FROM usuarios WHERE rol='Administrador' AND activo=1 ORDER BY id LIMIT 1")->fetchColumn();
$clave = 'MpPrueba#' . random_int(1000, 9999);
$ok = 0; $fail = 0;
$check = function (string $name, bool $cond, $got = null) use (&$ok, &$fail) { echo ($cond ? '  ✓ ' : '  ✗ ') . $name . ($cond ? '' : ' → ' . json_encode($got, JSON_UNESCAPED_UNICODE)) . "\n"; $cond ? $ok++ : $fail++; };
$valor = fn(string $sql) => $pdo->query($sql)->fetchColumn();
echo "Casos VT: mapa de supervisores y ubicación en turno — $base\n";

// Sesión HTTP propia por usuario (cookie y token CSRF)
$sesion = function (string $usuario) use ($base, $clave, &$jars): Closure {
    $jar = $jars[] = tempnam(sys_get_temp_dir(), 'sgsmp');
    $csrf = '';
    $http = function (string $ruta, ?array $body = null) use ($base, $jar, &$csrf): array {
        $ch = curl_init("$base/$ruta");
        $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_TIMEOUT => 60];
        if ($body !== null) $o += [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => ['X-CSRF-Token: ' . $csrf]];
        curl_setopt_array($ch, $o); $b = (string)curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        return [$code, json_decode($b, true) ?? [], $b];
    };
    $ch = curl_init("$base/api/auth.php?action=login");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['usuario' => $usuario, 'password' => $clave]), CURLOPT_HTTPHEADER => ['Content-Type: application/json']]);
    curl_exec($ch);
    unset($ch); // PHP 8: las cookies se escriben en el archivo al liberar la conexión (curl_close ya no lo hace)
    [, , $pagina] = $http('index.php?page=casos_vt');
    preg_match('/<meta name="csrf-token" content="([^"]+)"/', $pagina, $m); $csrf = $m[1] ?? '';
    return $http;
};

try {
    $check('el permiso «Mapa de supervisores» existe y pide «Gestionar casos»',
        isset(Auth::permissionCatalog()['casos_vt.mapa']) && Auth::permisoRequerido('casos_vt.mapa') === 'casos_vt.gestionar' && Auth::conDependencias(['casos_vt.mapa']) === []);

    $perfiles = new PerfilService($pdo);
    $pCampo = $perfiles->guardar(['nombre' => 'Prueba campo MP', 'codigo' => 'PRUEBAMPC', 'datos' => 'propio'], 0)['id'];
    $perfiles->guardarPermisos($pCampo, ['attendance.self', 'casos_vt.view', 'casos_vt.atender'], $admin);
    $pEsc = $perfiles->guardar(['nombre' => 'Prueba escritorio MP', 'codigo' => 'PRUEBAMPE', 'datos' => 'zonas'], 0)['id'];
    $perfiles->guardarPermisos($pEsc, ['casos_vt.view', 'casos_vt.gestionar', 'casos_vt.mapa'], $admin);
    $svc = new UsuarioService($pdo);
    $crear = function (string $dni, string $usuario, int $perfil) use ($svc, $admin, $clave, $pdo): int {
        $id = (int)$svc->guardar(['dni' => $dni, 'nombres' => 'Prueba', 'apellidos' => "Mapa $usuario", 'email' => "$usuario@proviwin.test", 'usuario' => $usuario,
            'perfil_id' => $perfil, 'organizacion' => 'directo', 'zonas' => ['LIMA'], 'area_trabajo' => 'VT (visitas técnicas)', 'password' => $clave], 0, $admin)['id'];
        $pdo->exec("UPDATE usuarios SET debe_cambiar_password = 0, activo = 1, por_activar = 0 WHERE id = $id");
        return $id;
    };
    $campo = $crear('99999958', 'mp.campo', $pCampo);
    $esc = $crear('99999959', 'mp.escritorio', $pEsc);
    $pdo->exec("INSERT INTO asistencia_supervisores (supervisor_id, fecha, inicio_turno, estado_turno, latitud_inicio, longitud_inicio)
        VALUES ($campo, CURDATE(), NOW(), 'En turno', '-12.0500000', '-77.0400000')");

    // Supervisor de campo: manda su ubicación
    $hc = $sesion('mp.campo');
    [, , $paginaCampo] = $hc('index.php?page=casos_vt');
    $check('la pantalla del supervisor de campo trae la marca para mandar su ubicación en turno', str_contains($paginaCampo, '<meta name="sgs-ubicacion-turno"'));
    [$c1, $r1] = $hc('api/asistencia.php?action=ubicacion', ['lat' => '-12.0975', 'lng' => '-77.0365', 'precision' => '25']);
    $fila = $pdo->query("SELECT latitud_actual, longitud_actual, precision_actual, ubicacion_actualizada FROM asistencia_supervisores WHERE supervisor_id = $campo")->fetch(PDO::FETCH_ASSOC);
    $check('con turno abierto se guarda su ubicación (la próxima en 3 minutos)', $c1 === 200 && ($r1['guardado'] ?? null) === true && ($r1['siguiente'] ?? 0) === 180
        && (float)$fila['latitud_actual'] === -12.0975 && (int)$fila['precision_actual'] === 25 && $fila['ubicacion_actualizada'] !== null, [$c1, $r1, $fila]);
    [$c2, $r2] = $hc('api/asistencia.php?action=ubicacion', ['lat' => '-12.2', 'lng' => '-77.1', 'precision' => '10']);
    $check('si la manda otra vez antes del minuto no se guarda (como mucho una vez por minuto)', $c2 === 200 && ($r2['guardado'] ?? null) === false
        && (float)$valor("SELECT latitud_actual FROM asistencia_supervisores WHERE supervisor_id = $campo") === -12.0975, [$c2, $r2]);
    [$c3] = $hc('api/asistencia.php?action=ubicacion', ['lat' => '999', 'lng' => '-77.1']);
    $check('una ubicación imposible se rechaza', $c3 === 400, $c3);

    // Escritorio: tablero con estado y posición
    $he = $sesion('mp.escritorio');
    [, , $paginaEsc] = $he('index.php?page=casos_vt');
    $check('escritorio con el permiso ve «Ver mapa» y su ventana; no manda ubicación', str_contains($paginaEsc, 'id="cvtVerMapa"') && str_contains($paginaEsc, 'id="cvtMapaModal"')
        && !str_contains($paginaEsc, 'sgs-ubicacion-turno'));
    $sup = function () use ($he, $campo): ?array {
        [, $r] = $he('api/casos_vt.php?action=tablero');
        foreach ($r['supervisores'] ?? [] as $s) if ((int)$s['id'] === $campo) return $s;
        return null;
    };
    $s = $sup();
    $check('en el tablero sale en turno, sin supervisión abierta y con su posición del GPS', $s && $s['estado'] === 'En turno' && $s['fin'] === null && $s['supervision'] === null
        && ($s['posicion']['fuente'] ?? '') === 'GPS del celular' && ($s['posicion']['coordenada'] ?? '') === '-12.0975,-77.0365' && ($s['posicion']['precision'] ?? 0) === 25, $s);
    [$c4] = $he('api/asistencia.php?action=ubicacion', ['lat' => '-12.1', 'lng' => '-77.0']);
    $check('quien no atiende casos no puede mandar ubicación', $c4 === 403, $c4);

    // Supervisión abierta, pausa y fin de turno
    $pdo->exec("INSERT INTO supervisiones (codigo_supervision, supervisor_id, derivacion_orden, departamento, provincia, distrito, tipo_supervision_inicial,
            clasificacion_supervision, area_servicio, estado_supervision, fecha_registro, latitud, longitud)
        VALUES ('PRUEBAMP-1', $campo, 'Autogestión', 'LIMA', 'LIMA', 'SAN ISIDRO', 'En caliente', 'Prueba', 'Prueba', 'En proceso', NOW(), '-12.0970000', '-77.0360000')");
    $s = $sup();
    $check('con una supervisión abierta sale «en supervisión» con su distrito y hora', ($s['supervision']['lugar'] ?? '') === 'SAN ISIDRO' && ($s['supervision']['desde'] ?? '') === date('H:i')
        && ($s['supervision']['codigo'] ?? '') === 'PRUEBAMP-1', $s['supervision'] ?? null);
    $pdo->exec("UPDATE asistencia_supervisores SET estado_turno = 'En almuerzo' WHERE supervisor_id = $campo");
    $check('en almuerzo sale con ese estado', ($sup()['estado'] ?? '') === 'En almuerzo');
    $pdo->exec("UPDATE asistencia_supervisores SET estado_turno = 'Fuera de turno', fin_turno = NOW() WHERE supervisor_id = $campo");
    $pdo->exec("UPDATE asistencia_supervisores SET ubicacion_actualizada = NOW() - INTERVAL 2 MINUTE WHERE supervisor_id = $campo");
    [$c5, $r5] = $hc('api/asistencia.php?action=ubicacion', ['lat' => '-12.3', 'lng' => '-77.2']);
    $check('al terminar su turno sale la hora en que terminó y ya no se guarda su ubicación (prueba cada 10 minutos)', ($sup()['fin'] ?? null) === date('H:i')
        && $c5 === 200 && ($r5['guardado'] ?? null) === false && ($r5['siguiente'] ?? 0) === 600, [$c5, $r5]);

    // Sin «Mapa de supervisores»: sin botón y sin posición
    $perfiles->guardarPermisos($pEsc, ['casos_vt.view', 'casos_vt.gestionar'], $admin);
    [, , $paginaSin] = $he('index.php?page=casos_vt');
    [, $rSin] = $he('api/casos_vt.php?action=tablero');
    $conPosicion = array_filter($rSin['supervisores'] ?? [], static fn($x) => $x['posicion'] !== null);
    $check('sin «Mapa de supervisores» no hay «Ver mapa» ni llega la posición de nadie', !str_contains($paginaSin, 'id="cvtVerMapa"') && isset($rSin['supervisores']) && !$conPosicion,
        count($conPosicion));
} catch (Throwable $e) {
    $check('sin errores inesperados', false, $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine());
}

echo "\n$ok correctas, $fail con error.\n";
exit($fail ? 1 : 0);
