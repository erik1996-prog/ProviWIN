<?php
// 05_TEST/integration/lluvias_excel_test.php - (2026-12-30) Excel de lluvias de Clima por mes o por rango de fechas.
// Pedido del usuario: «descargarlo en automático siempre, el mismo Excel que me mandaste, pero de acuerdo a las fechas o el mes
// que yo quiero… el cuadro y el de detalles». Reglas que prueba:
//   - api/dashboard_lluvias.php?action=excel con mes=AAAA-MM o desde/hasta (hasta 93 días) da un .xlsx de dos hojas:
//     «Matriz» (zonas × días, horas:minutos en fracción de día, TOTAL con fórmula, tonos con formato condicional) y «Detalle».
//   - Cada lluvia cuenta en el día en que empezó; una zona con lluvia fuera de la lista no se pierde.
//   - Un rango que cruza meses muestra el día con su mes (dd/mm); el nombre del archivo dice el periodo y la zona.
//   - Fechas al revés, más de 93 días o fechas inválidas: 422 con el motivo. Sin sesión no descarga nada.
//   - Un usuario con una sola zona solo ve su zona (matriz y detalle). La lluvia abierta cuenta hasta la descarga y lo avisa.
//   - La pantalla trae la ventana «Descargar Excel de lluvias» con Mes / Rango de fechas.
// Levanta su propio servidor (puerto 8096) contra la base LOCAL; crea los perfiles PRUEBALLX*, usuarios con DNI 99999950 y
// 99999850 y lluvias marcadas «[PRUEBA-LLX]»; BORRA todo al final.
// Uso (solo CLI, con las variables DB_* de la base local de XAMPP; se niega a correr contra el hosting): php 05_TEST/integration/lluvias_excel_test.php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$_SESSION = [];
$raiz = dirname(__DIR__, 2);
require $raiz . '/02_BACKEND/src/config/config.php';
require BACKEND_PATH . '/config/auth.php';
require_once BACKEND_PATH . '/config/territorial.php';
require BACKEND_PATH . '/services/UsuarioService.php';
require_once BACKEND_PATH . '/services/PerfilService.php';
$pdo = Database::getConnection();
if ($pdo->query('SELECT @@hostname')->fetchColumn() === 'panel') { echo "Esta prueba solo corre contra la base local (DB_HOST=127.0.0.1).\n"; exit(1); }

$puerto = '8096';
$base = "http://127.0.0.1:$puerto";
$tmp = sys_get_temp_dir();
$dnis = ['99999950', '99999850'];
$usuarios = ['llx.todo', 'llx.zona'];
$jars = []; $servidor = null; $archivos = [];
$cleanup = function () use ($pdo, $dnis, $usuarios, &$jars, &$servidor, &$archivos) {
    $pdo->exec("DELETE FROM lluvias_zona WHERE observacion LIKE '[PRUEBA-LLX]%'");
    $us = $pdo->query("SELECT id FROM usuarios WHERE dni IN ('" . implode("','", $dnis) . "')")->fetchAll(PDO::FETCH_COLUMN);
    if ($us) {
        $in = implode(',', array_map('intval', $us));
        foreach (['notificaciones' => 'usuario_id', 'usuario_departamentos_acceso' => 'usuario_id', 'usuario_empresas' => 'usuario_id'] as $t => $c) $pdo->exec("DELETE FROM $t WHERE $c IN ($in)");
        $pdo->exec("DELETE FROM usuarios WHERE id IN ($in)"); // sus lluvias se borran con ellos (ON DELETE CASCADE)
    }
    $pdo->exec("DELETE FROM perfiles WHERE codigo LIKE 'PRUEBALLX%'");
    foreach ($usuarios as $u) foreach (['::1', '127.0.0.1'] as $ip) $pdo->prepare('DELETE FROM login_attempts WHERE fingerprint = :f')->execute([':f' => hash('sha256', "$ip|$u")]);
    foreach ($jars as $j) @unlink($j);
    foreach ($archivos as $f) @unlink($f);
    if ($servidor) { proc_terminate($servidor); proc_close($servidor); $servidor = null; }
};
$cleanup();
register_shutdown_function($cleanup);

$ok = 0; $fail = 0;
$check = function (string $name, bool $cond, $got = null) use (&$ok, &$fail) { echo ($cond ? '  ✓ ' : '  ✗ ') . $name . ($cond ? '' : ' → ' . json_encode($got, JSON_UNESCAPED_UNICODE)) . "\n"; $cond ? $ok++ : $fail++; };
$casi = static fn($a, float $b, float $tol = 0.0000001): bool => is_numeric($a) && abs((float)$a - $b) < $tol;
echo "Clima: Excel de lluvias por mes o por fechas — servidor de prueba $base (base local)\n";

// Servidor del sistema contra la misma base local que esta prueba (sin Phoenix)
$servidor = proc_open([PHP_BINARY, '-d', 'auto_prepend_file=' . __DIR__ . '/fixtures/entorno_servidor_prueba.php', '-S', "127.0.0.1:$puerto", '-t', $raiz],
    [0 => ['pipe', 'r'], 1 => ['file', "$tmp/sgs_llx_srv.log", 'a'], 2 => ['file', "$tmp/sgs_llx_srv.log", 'a']], $pipes, $raiz,
    ['N8N_PHOENIX_URL' => 'desactivado', 'DB_HOST' => DB_HOST, 'DB_PORT' => DB_PORT, 'DB_USER' => DB_USER, 'DB_PASSWORD' => DB_PASS, 'DB_NAME' => DB_NAME] + getenv());
for ($i = 0; $i < 50; $i++) { $f = @fsockopen('127.0.0.1', (int)$puerto, $e1, $e2, 0.2); if ($f) { fclose($f); break; } usleep(100000); }

$clave = 'LlxPrueba#' . random_int(1000, 9999);
// Sesión HTTP propia por usuario; devuelve [código, tipo, cuerpo, nombre del archivo]
$sesion = function (?string $usuario) use ($base, $clave, &$jars): Closure {
    $jar = $jars[] = tempnam(sys_get_temp_dir(), 'sgsllx');
    if ($usuario !== null) {
        $ch = curl_init("$base/api/auth.php?action=login");
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode(['usuario' => $usuario, 'password' => $clave]), CURLOPT_HTTPHEADER => ['Content-Type: application/json']]);
        curl_exec($ch);
        unset($ch); // PHP 8: las cookies se escriben en el archivo al liberar la conexión
    }
    return function (string $ruta) use ($base, $jar): array {
        $nombre = '';
        $ch = curl_init("$base/$ruta");
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_TIMEOUT => 60,
            CURLOPT_HEADERFUNCTION => function ($c, $h) use (&$nombre) { if (preg_match('/filename="([^"]+)"/', $h, $m)) $nombre = $m[1]; return strlen($h); }]);
        $cuerpo = (string)curl_exec($ch);
        return [curl_getinfo($ch, CURLINFO_HTTP_CODE), (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE), $cuerpo, $nombre];
    };
};
// Lee el .xlsx: celdas de cada hoja por referencia (valor, fórmula y estilo) y el XML de cada parte
$leer = function (string $bin) use (&$archivos): array {
    $f = $archivos[] = sys_get_temp_dir() . '/sgs_llx_' . bin2hex(random_bytes(4)) . '.zip';
    file_put_contents($f, $bin);
    $libro = ['xml' => []];
    foreach (['workbook' => 'xl/workbook.xml', 'estilos' => 'xl/styles.xml', 'hoja1' => 'xl/worksheets/sheet1.xml', 'hoja2' => 'xl/worksheets/sheet2.xml'] as $k => $parte) {
        $libro['xml'][$k] = (string)@file_get_contents("phar://$f/$parte");
    }
    foreach (['hoja1', 'hoja2'] as $k) {
        $libro[$k] = [];
        $x = @simplexml_load_string($libro['xml'][$k]);
        if (!$x) continue;
        foreach ($x->sheetData->row as $row) foreach ($row->c as $c) {
            $libro[$k][(string)$c['r']] = ['v' => isset($c->is) ? (string)$c->is->t : (string)$c->v, 'f' => (string)$c->f, 's' => (string)$c['s']];
        }
    }
    return $libro;
};
$v = static fn(array $hoja, string $ref): string => $hoja[$ref]['v'] ?? '';
// Filas de zonas de la matriz (desde la fila 7, hasta la primera vacía): [zona => número de fila]
$zonasMatriz = static function (array $hoja): array {
    $out = [];
    for ($r = 7; ($hoja["A$r"]['v'] ?? '') !== ''; $r++) $out[$hoja["A$r"]['v']] = $r;
    return $out;
};
$filasDetalle = static function (array $hoja): array {
    $out = [];
    for ($r = 2; isset($hoja["A$r"]); $r++) {
        $fila = [];
        foreach (range('A', 'I') as $c) $fila[] = $hoja["$c$r"]['v'] ?? '';
        $out[] = $fila;
    }
    return $out;
};

try {
    // 1. Datos de prueba: dos zonas reales, una zona fuera de la lista y lluvias de febrero de 2020 (sin datos reales)
    $deps = sgsOperationalDepartments();
    sort($deps);
    [$z1, $z2] = [$deps[0], $deps[1]];
    $admin = (int)$pdo->query("SELECT id FROM usuarios WHERE rol='Administrador' AND activo=1 ORDER BY id LIMIT 1")->fetchColumn();
    $perfiles = new PerfilService($pdo);
    $pTodo = $perfiles->guardar(['nombre' => 'Prueba lluvias todo', 'codigo' => 'PRUEBALLXT', 'datos' => 'todo'], 0)['id'];
    $pZona = $perfiles->guardar(['nombre' => 'Prueba lluvias zona', 'codigo' => 'PRUEBALLXZ', 'datos' => 'zonas'], 0)['id'];
    $perfiles->guardarPermisos($pTodo, [Auth::PERM_CLIMA_VIEW], $admin);
    $perfiles->guardarPermisos($pZona, [Auth::PERM_CLIMA_VIEW], $admin);
    $svc = new UsuarioService($pdo);
    $crear = fn(string $dni, string $usuario, int $perfil, array $zonas): int => (int)$svc->guardar(['dni' => $dni, 'nombres' => 'Prueba', 'apellidos' => "Lluvias $usuario",
        'email' => "$usuario@proviwin.test", 'usuario' => $usuario, 'perfil_id' => $perfil, 'organizacion' => 'directo', 'zonas' => $zonas, 'todas_zonas' => !$zonas,
        'password' => $clave], 0, $admin)['id'];
    $uTodo = $crear('99999950', 'llx.todo', $pTodo, []);
    $uZona = $crear('99999850', 'llx.zona', $pZona, [$z1]);
    $ins = $pdo->prepare('INSERT INTO lluvias_zona (departamento, inicio, fin, reportado_por, observacion) VALUES (:z, :i, :f, :u, :o)');
    $lluvia = fn(string $z, string $i, ?string $f, string $o) => $ins->execute([':z' => $z, ':i' => $i, ':f' => $f, ':u' => $uTodo, ':o' => "[PRUEBA-LLX] $o"]);
    $lluvia($z1, '2020-01-31 10:00:00', '2020-01-31 11:00:00', 'enero');                 // 60 min, para el rango
    $lluvia($z2, '2020-02-01 08:00:00', '2020-02-01 08:20:00', 'primero de febrero');    // 20 min
    $lluvia($z1, '2020-02-03 09:07:00', '2020-02-03 09:52:00', 'mañana');                // 45 min
    $lluvia($z1, '2020-02-03 15:00:00', '2020-02-03 16:30:00', 'tarde & "comillas"');    // 90 min: el día suma 2:15
    $lluvia('ZONA PRUEBA LLX', '2020-02-05 10:00:00', '2020-02-05 10:30:00', 'zona fuera de la lista');
    $lluvia($z2, '2020-02-10 23:30:00', '2020-02-11 03:00:00', 'de noche');              // 210 min, cuenta el 10
    $abierta = date('Y-m-d H:i:s', max(strtotime('today'), time() - 90 * 60));
    $lluvia($z1, $abierta, null, 'sigue lloviendo');

    $todo = $sesion('llx.todo');
    $zona = $sesion('llx.zona');

    // 2. Sin sesión no descarga nada
    [$c, , $b] = $sesion(null)('api/dashboard_lluvias.php?action=excel&mes=2020-02');
    $check('sin sesión no descarga nada', $c !== 200 || !str_starts_with($b, 'PK'), $c);

    // 3. Un mes (febrero de 2020, bisiesto): las dos hojas
    [$c, $tipo, $b, $nombre] = $todo('api/dashboard_lluvias.php?action=excel&mes=2020-02');
    $check('mes: responde un .xlsx', $c === 200 && str_contains($tipo, 'spreadsheetml') && str_starts_with($b, 'PK'), [$c, $tipo, mb_substr($b, 0, 200)]);
    $check('mes: el archivo se llama lluvias_2020-02_…', str_starts_with($nombre, 'lluvias_2020-02_') && str_ends_with($nombre, '.xlsx'), $nombre);
    $x = $leer($b);
    $check('dos hojas: Matriz y Detalle', preg_match('/<sheet name="Matriz"[^>]*\/><sheet name="Detalle"/', $x['xml']['workbook']) === 1, $x['xml']['workbook']);
    $h1 = $x['hoja1'];
    $check('título del mes', $v($h1, 'A1') === 'Matriz mensual de lluvias · Febrero 2020', $v($h1, 'A1'));
    $check('encabezado: ZONA, el 1 es sábado, 29 días y TOTAL', $v($h1, 'A5') === 'ZONA' && $v($h1, 'B5') === 'SÁB' && $v($h1, 'B6') === '01' && $v($h1, 'AD6') === '29' && $v($h1, 'AE5') === 'TOTAL',
        [$v($h1, 'A5'), $v($h1, 'B5'), $v($h1, 'B6'), $v($h1, 'AD6'), $v($h1, 'AE5')]);
    $zm = $zonasMatriz($h1);
    $check('filas: todas las zonas de la pantalla y al final la zona con lluvia que no está en la lista',
        array_keys($zm) === array_merge($deps, ['ZONA PRUEBA LLX']), array_keys($zm));
    $r1 = $zm[$z1] ?? 0; $r2 = $zm[$z2] ?? 0;
    $check('las dos lluvias del 3 suman 2:15 en ese día', $casi($v($h1, "D$r1"), 135 / 1440), $v($h1, "D$r1"));
    $check('la lluvia que cruza la medianoche cuenta en el día en que empezó (3:30 el 10, nada el 11)',
        $casi($v($h1, "K$r2"), 210 / 1440) && $casi($v($h1, "L$r2"), 0), [$v($h1, "K$r2"), $v($h1, "L$r2")]);
    $check('TOTAL con fórmula y su valor', ($h1["AE$r2"]['f'] ?? '') === "SUM(B$r2:AD$r2)" && $casi($v($h1, "AE$r2"), 230 / 1440), $h1["AE$r2"] ?? null);
    $check('un día sin lluvia vale 0 (se ve «-» con el formato)', $casi($v($h1, "C$r1"), 0), $v($h1, "C$r1"));
    $ultima = max($zm);
    $check('tonos: 3 reglas (3 h o más, de 1 a 3 h, menos de 1 h) sobre todos los días',
        str_contains($x['xml']['hoja1'], '<conditionalFormatting sqref="B7:AD' . $ultima . '">') && substr_count($x['xml']['hoja1'], '<cfRule ') === 3
        && str_contains($x['xml']['hoja1'], 'ROUND(B7*1440,0)&gt;=180'), substr_count($x['xml']['hoja1'], '<cfRule '));
    $check('formato horas:minutos con «-» para cero', str_contains($x['xml']['estilos'], 'formatCode="[h]:mm;;&quot;-&quot;"'));
    $check('encabezado y zonas fijos; listo para imprimir', str_contains($x['xml']['hoja1'], 'state="frozen"') && str_contains($x['xml']['hoja1'], 'orientation="landscape"')
        && str_contains($x['xml']['workbook'], 'Matriz!$A:$A,Matriz!$5:$6'));
    $leyenda = array_filter($h1, static fn($c) => in_array($c['v'], ['Menos de 1 h', 'De 1 h a menos de 3 h', '3 h o más', 'Sin lluvia'], true));
    $check('leyenda con los tres tonos y sin lluvia', count($leyenda) === 4, array_column($leyenda, 'v'));
    $check('sin lluvia abierta no sale el aviso de «sigue lloviendo»', !isset($h1['A3']), $h1['A3'] ?? null);
    $det = $filasDetalle($x['hoja2']);
    $check('detalle: encabezado de siempre', $v($x['hoja2'], 'A1') === 'FECHA' && $v($x['hoja2'], 'F1') === 'OBSERVACIONES' && $v($x['hoja2'], 'I1') === 'MES');
    $check('detalle: las 5 lluvias del mes, de la más antigua a la más nueva', array_column($det, 0) === ['01/02/2020', '03/02/2020', '03/02/2020', '05/02/2020', '10/02/2020'], array_column($det, 0));
    $noche = $det[4] ?? [];
    $check('detalle: la de noche con inicio, final, minutos, tramo y mes',
        $noche[3] === '23:30:00' && $noche[4] === '03:00:00' && $noche[6] === '03h 30m 00s' && $noche[7] === '23' && $noche[8] === 'FEBRERO', $noche);
    $check('detalle: observación con signos tal cual', ($det[2][5] ?? '') === '[PRUEBA-LLX] tarde & "comillas"', $det[2] ?? null);
    $check('detalle: con filtros', str_contains($x['xml']['hoja2'], '<autoFilter ref="A1:I6"/>'));

    // 4. Un rango que cruza meses
    [$c, , $b, $nombre] = $todo('api/dashboard_lluvias.php?action=excel&desde=2020-01-30&hasta=2020-02-02');
    $x = $leer($b); $h1 = $x['hoja1'];
    $check('rango: responde y el archivo dice las fechas', $c === 200 && str_starts_with($nombre, 'lluvias_2020-01-30_al_2020-02-02_'), [$c, $nombre]);
    $check('rango: título con las fechas', $v($h1, 'A1') === 'Matriz de lluvias · del 30/01/2020 al 02/02/2020', $v($h1, 'A1'));
    $check('rango: 4 días con su mes (30/01 … 02/02) y TOTAL', $v($h1, 'B6') === '30/01' && $v($h1, 'E6') === '02/02' && $v($h1, 'F5') === 'TOTAL', [$v($h1, 'B6'), $v($h1, 'E6'), $v($h1, 'F5')]);
    $zm = $zonasMatriz($h1);
    $check('rango: cada lluvia en su día', $casi($v($h1, 'C' . ($zm[$z1] ?? 0)), 60 / 1440) && $casi($v($h1, 'D' . ($zm[$z2] ?? 0)), 20 / 1440));
    $check('rango: en el detalle solo las 2 lluvias del rango', array_column($filasDetalle($x['hoja2']), 0) === ['31/01/2020', '01/02/2020'], array_column($filasDetalle($x['hoja2']), 0));
    $check('rango: la zona fuera de la lista no sale si no llovió en el rango', !isset($zm['ZONA PRUEBA LLX']));

    // 5. Una zona
    [$c, , $b, $nombre] = $todo('api/dashboard_lluvias.php?action=excel&mes=2020-02&zona=' . rawurlencode($z2));
    $x = $leer($b);
    $check('zona: una sola fila y el subtítulo la nombra', array_keys($zonasMatriz($x['hoja1'])) === [$z2] && str_contains($v($x['hoja1'], 'A2'), "Zona: $z2."), [array_keys($zonasMatriz($x['hoja1'])), $v($x['hoja1'], 'A2')]);
    $check('zona: el detalle trae solo sus 2 lluvias', count($filasDetalle($x['hoja2'])) === 2 && array_unique(array_column($filasDetalle($x['hoja2']), 1)) === [$z2]);
    $check('zona: el archivo la lleva en el nombre', str_starts_with($nombre, 'lluvias_2020-02_' . preg_replace('/[^A-Za-z0-9]+/', '_', $z2) . '_'), $nombre);

    // 6. Validaciones del rango
    [$c, , $b] = $todo('api/dashboard_lluvias.php?action=excel&desde=2020-02-10&hasta=2020-02-01');
    $check('fechas al revés: 422 con el motivo', $c === 422 && str_contains(json_decode($b, true)['message'] ?? '', 'antes'), [$c, $b]);
    [$c, , $b] = $todo('api/dashboard_lluvias.php?action=excel&desde=2020-01-01&hasta=2020-04-30');
    $check('más de 93 días: 422 y dice cuántos eligió', $c === 422 && str_contains(json_decode($b, true)['message'] ?? '', 'hasta 93 días (elegiste 121)'), [$c, $b]);
    [$c, , $b] = $todo('api/dashboard_lluvias.php?action=excel&desde=2020-02-30&hasta=2020-03-02');
    $check('fecha que no existe: 422', $c === 422 && (json_decode($b, true)['message'] ?? '') === 'Elige fechas válidas.', [$c, $b]);
    [$c, , $b] = $todo('api/dashboard_lluvias.php?action=excel&desde=2020-01-01&hasta=2020-04-02');
    $check('exactamente 93 días: sí descarga (93 columnas de días)', $c === 200 && $v($leer($b)['hoja1'], 'CQ5') === 'TOTAL', [$c, mb_substr($b, 0, 120)]);

    // 7. Usuario con una sola zona: solo la suya, aunque no elija zona
    [$c, , $b] = $zona('api/dashboard_lluvias.php?action=excel&mes=2020-02');
    $x = $leer($b);
    $check('una zona a cargo: la matriz solo trae su zona', $c === 200 && array_keys($zonasMatriz($x['hoja1'])) === [$z1], [$c, array_keys($zonasMatriz($x['hoja1']))]);
    $check('una zona a cargo: el detalle solo trae sus lluvias', array_unique(array_column($filasDetalle($x['hoja2']), 1)) === [$z1] && count($filasDetalle($x['hoja2'])) === 2,
        array_column($filasDetalle($x['hoja2']), 1));

    // 8. Lluvia abierta: cuenta hasta la descarga y lo avisa
    $hoy = date('Y-m-d');
    [$c, , $b] = $todo("api/dashboard_lluvias.php?action=excel&desde=$hoy&hasta=$hoy&zona=" . rawurlencode($z1));
    $x = $leer($b); $h1 = $x['hoja1'];
    $check('abierta: el aviso dice desde qué hora sigue lloviendo', str_contains($v($h1, 'A3'), "Sigue lloviendo en $z1 (desde las " . substr($abierta, 11, 5) . ')'), $v($h1, 'A3'));
    $esperado = intdiv(time() - strtotime($abierta), 60);
    $check('abierta: cuenta hasta ahora en la matriz', is_numeric($v($h1, 'B7')) && abs((float)$v($h1, 'B7') * 1440 - $esperado) <= 2, [$v($h1, 'B7'), $esperado]);
    $check('abierta: en el detalle dice «Sigue lloviendo»', in_array('Sigue lloviendo', array_column($filasDetalle($x['hoja2']), 4), true));

    // 9. La pantalla: ventana con Mes / Rango de fechas y sin el enlace viejo
    [$c, , $pagina] = $todo('index.php?page=dashboard_lluvias');
    $check('pantalla: trae la ventana «Descargar Excel de lluvias»', $c === 200 && str_contains($pagina, 'id="dllExcelModal"') && str_contains($pagina, 'data-periodo="rango"')
        && str_contains($pagina, 'id="dllExcelDesde"') && str_contains($pagina, 'data-bs-target="#dllExcelModal"'), $c);
    $check('pantalla: ya no trae el enlace directo de antes', !str_contains($pagina, 'data-base="api/dashboard_lluvias.php?action=excel"'));
} catch (Throwable $e) {
    $check('sin errores inesperados', false, $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
}

echo "\n$ok correctas, $fail con error\n";
exit($fail ? 1 : 0);
