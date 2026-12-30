<?php
// 05_TEST/integration/observaciones_export_test.php - Relación de observaciones filtrada en Excel y PDF (por HTTP).
// Crea un coordinador temporal (DNI 99999912), otro usuario WIN sin permiso (99999913) y sus perfiles de prueba; descarga
// los archivos y BORRA todo al final.
// Uso (solo CLI): php 05_TEST/integration/observaciones_export_test.php [url_base=http://localhost/ProviWIN]
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$base = rtrim($argv[1] ?? 'http://localhost/ProviWIN', '/');
$_SESSION = [];
require dirname(__DIR__, 2) . '/02_BACKEND/src/config/config.php';
require BACKEND_PATH . '/config/auth.php';
require BACKEND_PATH . '/services/UsuarioService.php';
require __DIR__ . '/fixtures/perfil_prueba.php';
$pdo = Database::getConnection();

$clave = 'ExportPrueba' . random_int(1000, 9999);
$jar = tempnam(sys_get_temp_dir(), 'sgsc');
$cleanup = function () use ($pdo) {
    $pdo->exec("DELETE FROM usuarios WHERE dni IN ('99999912', '99999913')");
    $pdo->exec("DELETE FROM perfiles WHERE codigo IN ('PRUEBAEXP', 'PRUEBAEXN')");
    $pdo->exec("DELETE FROM observaciones_supervision WHERE detalle_observacion LIKE '[PRUEBA-EXPORT]%'");
    foreach (['::1', '127.0.0.1'] as $ip) foreach (['export.prueba', 'export.sin'] as $u) $pdo->prepare('DELETE FROM login_attempts WHERE fingerprint = :f')->execute([':f' => hash('sha256', "$ip|$u")]);
};
$cleanup();
$admin = (int)$pdo->query("SELECT id FROM usuarios WHERE rol='Administrador' AND activo=1 ORDER BY id LIMIT 1")->fetchColumn();
// Permisos por perfil (2026-12-28): el coordinador ve observaciones con todos sus filtros; el otro usuario WIN no las ve.
(new UsuarioService($pdo))->guardar(['dni' => '99999913', 'nombres' => 'Export', 'apellidos' => 'Sin Permiso', 'email' => 'export.sin@proviwin.test', 'usuario' => 'export.sin',
    'perfil_id' => sgsPerfilPrueba($pdo, 'PRUEBAEXN', 'zonas', ['casos_vt.view']), 'organizacion' => 'directo', 'zonas' => [], 'todas_zonas' => true, 'password' => $clave], 0, $admin);
(new UsuarioService($pdo))->guardar(['dni' => '99999912', 'nombres' => 'Export', 'apellidos' => 'Prueba SGS', 'email' => 'export.prueba@proviwin.test', 'usuario' => 'export.prueba',
    'perfil_id' => sgsPerfilPrueba($pdo, 'PRUEBAEXP', 'zonas', ['observation.view', 'observation.filter.date', 'observation.filter.advanced']), 'organizacion' => 'directo', 'zonas' => [], 'todas_zonas' => true, 'password' => $clave], 0, $admin); // todas las zonas: compara con el total (2026-10-27: con zonas, el coordinador ve solo esas)
// Sin cambio obligatorio de contraseña: si no, la API respondería 403 por eso y no por el permiso.
$pdo->exec("UPDATE usuarios SET debe_cambiar_password = 0 WHERE dni IN ('99999912', '99999913')");
// Dos observaciones temporales sobre una supervisión existente: una en Penalidad Directa y otra Pendiente
$sup = (int)$pdo->query('SELECT id FROM supervisiones ORDER BY id DESC LIMIT 1')->fetchColumn();
$sub = $pdo->query('SELECT id, categoria_id FROM subopciones_observacion ORDER BY id LIMIT 1')->fetch();
if ($sup && $sub) {
    $ins = $pdo->prepare("INSERT INTO observaciones_supervision (supervision_id, creado_por, gravedad, categoria_id, subopcion_id, detalle_observacion, fecha_limite_respuesta, estado_respuesta)
        VALUES (:s, :u, :g, :c, :o, :d, NOW() + INTERVAL 3 DAY, :e)");
    $ins->execute([':s' => $sup, ':u' => $admin, ':g' => 'Muy Grave', ':c' => $sub['categoria_id'], ':o' => $sub['id'], ':d' => '[PRUEBA-EXPORT] Cable sin rotular; texto con "comillas" & <signos>', ':e' => 'Penalidad Directa']);
    $ins->execute([':s' => $sup, ':u' => $admin, ':g' => 'Leve', ':c' => $sub['categoria_id'], ':o' => $sub['id'], ':d' => '[PRUEBA-EXPORT] Falta orden en la caja', ':e' => 'Pendiente']);
}

$http = function (string $url, ?array $json = null) use ($jar): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_TIMEOUT => 120]);
    if ($json !== null) curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($json)]);
    $body = (string)curl_exec($ch);
    $info = ['code' => curl_getinfo($ch, CURLINFO_HTTP_CODE), 'type' => (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE), 'body' => $body];
    curl_close($ch);
    return $info;
};
// Lee la hoja 1 de un .xlsx y devuelve las filas como arreglos de texto
$leerXlsx = function (string $bin): array {
    $f = sys_get_temp_dir() . '/sgs_test_' . bin2hex(random_bytes(4)) . '.zip';
    file_put_contents($f, $bin);
    $xml = file_get_contents('phar://' . $f . '/xl/worksheets/sheet1.xml');
    $rows = [];
    foreach (simplexml_load_string($xml)->sheetData->row as $row) {
        $r = [];
        foreach ($row->c as $c) $r[] = isset($c->is) ? (string)$c->is->t : (string)$c->v;
        $rows[] = $r;
    }
    @unlink($f);
    return $rows;
};

$ok = 0; $fail = 0;
$check = function (string $name, bool $cond, $got = null) use (&$ok, &$fail) { echo ($cond ? '  ✓ ' : '  ✗ ') . $name . ($cond ? '' : ' → ' . json_encode($got, JSON_UNESCAPED_UNICODE)) . "\n"; $cond ? $ok++ : $fail++; };
echo "Relación de observaciones (Excel / PDF) — $base\n";
$sinSesion = $http("$base/api/observaciones_export.php?formato=xlsx");
$check('sin sesión no descarga nada', $sinSesion['code'] !== 200 || !str_starts_with($sinSesion['body'], 'PK'), $sinSesion['code']);
$login = json_decode($http("$base/api/auth.php?action=login", ['usuario' => 'export.prueba', 'password' => $clave])['body'], true);
$check('ingresa el coordinador de prueba', ($login['status'] ?? '') === 'success', $login);

// El Excel trae título y filtros arriba (2026-12-08): el encabezado es la fila que empieza con «Fecha de ingreso».
$tabla = function (array $filas): array {
    foreach ($filas as $i => $f) if (($f[0] ?? '') === 'Fecha de ingreso') return [$f, array_slice($filas, 0, $i), array_slice($filas, $i + 1)];
    return [[], $filas, []];
};
$todo = $http("$base/api/observaciones_export.php?formato=xlsx");
$check('Excel: responde un .xlsx', $todo['code'] === 200 && str_contains($todo['type'], 'spreadsheetml') && str_starts_with($todo['body'], 'PK'), [$todo['code'], $todo['type'], mb_substr($todo['body'], 0, 120)]);
[$enc, $arriba, $datos] = $tabla($leerXlsx($todo['body']));
$check('Excel: encabezado con Fecha, Estado y Resultado (debajo del título)', in_array('Estado', $enc, true) && in_array('Resultado', $enc, true)
    && str_contains(implode(' ', array_merge(...$arriba ?: [[]])), 'Relación de observaciones'), [$enc, $arriba]);
$total = count($datos);
echo "     ($total observaciones en total)\n";

$pen = $http("$base/api/observaciones_export.php?formato=xlsx&estado=Penalizado");
[$encPen, $arribaPen, $datosPen] = $tabla($leerXlsx($pen['body']));
$soloPen = array_values(array_unique(array_column($datosPen, array_search('Resultado', $encPen, true))));
$check('Excel filtrado por Penalizados: solo trae penalizadas', $soloPen === [] || $soloPen === ['Penalizado'], $soloPen);
$check('el filtro reduce o iguala el total', count($datosPen) <= $total, [count($datosPen), $total]);
echo '     (' . count($datosPen) . " penalizadas)\n";
$detalles = array_column($datosPen, array_search('Detalle', $encPen, true));
$check('trae la observación de prueba penalizada y no la pendiente', (bool)preg_grep('/^\[PRUEBA-EXPORT\] Cable sin rotular/', $detalles)
    && !preg_grep('/^\[PRUEBA-EXPORT\] Falta orden/', $detalles), count($detalles));
preg_match('/(\d+) registros/', implode(' ', array_merge(...$arribaPen ?: [[]])), $m);
$check('las filas coinciden con los registros que dice el Excel arriba', (int)($m[1] ?? -1) === count($datosPen), [$m[1] ?? null, count($datosPen)]);

// «PDF» (2026-11-25): página para imprimir o «Guardar como PDF» desde el navegador.
$pdf = $http("$base/api/observaciones_export.php?formato=pdf&estado=Penalizado");
$check('PDF: responde la página para imprimir con las penalizadas', $pdf['code'] === 200 && str_contains($pdf['type'], 'text/html')
    && str_contains($pdf['body'], 'Relación de observaciones · Penalizados') && str_contains($pdf['body'], '[PRUEBA-EXPORT] Cable sin rotular'), [$pdf['code'], $pdf['type']]);
$vacio = $http("$base/api/observaciones_export.php?formato=pdf&fecha_desde=1990-01-01&fecha_hasta=1990-01-02");
$check('PDF sin resultados igual se genera (con aviso)', $vacio['code'] === 200 && str_contains($vacio['body'], 'No hay observaciones con estos filtros.'), $vacio['code']);

// Sin «Ver observaciones» en su perfil no descarga nada, aunque sea personal WIN (2026-12-30).
$jarSin = tempnam(sys_get_temp_dir(), 'sgsc');
$sin = function (string $url, ?array $json = null) use ($jarSin): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jarSin, CURLOPT_COOKIEFILE => $jarSin, CURLOPT_TIMEOUT => 60]);
    if ($json !== null) curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($json)]);
    $body = (string)curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return ['code' => $code, 'body' => $body];
};
$sin("$base/api/auth.php?action=login", ['usuario' => 'export.sin', 'password' => $clave]);
$rx = $sin("$base/api/observaciones_export.php?formato=xlsx"); $rp = $sin("$base/api/observaciones_pdf.php");
$check('sin el permiso de ver observaciones: ni Excel ni PDF (403)', $rx['code'] === 403 && $rp['code'] === 403
    && str_contains($rx['body'], 'No tiene permiso para ver observaciones') && str_contains($rp['body'], 'No tiene permiso para ver observaciones'), [$rx['code'], $rp['code'], mb_substr($rx['body'], 0, 90)]);
@unlink($jarSin);

$cleanup(); @unlink($jar);
echo "\n$ok correctas, $fail con error. Usuario de prueba eliminado.\n";
exit($fail ? 1 : 0);
