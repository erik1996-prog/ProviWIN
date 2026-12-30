<?php
// 05_TEST/integration/casos_vt_phoenix_test.php - (2026-12-29) Estado de Phoenix por ticket en Casos VT (cambio de base 2026-12-29_03).
// Pedido del usuario: «implementa el estado de los tickets… que actualice cada hora… cuando buscas ese ticket vas a encontrar muchas
// órdenes: tiene que irse a la última orden para validar el estado, si está iniciado, finalizado, cancelado, anulado». Prueba:
//   - La vuelta de cada hora guarda el estado de la ÚLTIMA orden del ticket (número más alto), desde cuándo y cuántas órdenes tiene;
//     un ticket que Phoenix no tiene queda «No está en Phoenix»; uno por el que Phoenix no respondió queda sin revisar y se reintenta.
//   - Solo consulta lo que toca, de a 4 tickets por vuelta: casos de los últimos 30 días; los abiertos cada 50 minutos y los
//     finalizados o anulados una vez al día, por su último intento (un ticket que falla espera su turno y no traba la cola).
//   - No cambia la versión del caso. La lista y el caso traen el estado; Back Office (sin ticket) no.
//   - «Actualizar» (action=phoenix): consulta al momento (no repite dentro de 60 s), avisa si Phoenix no respondió y da 502 si n8n
//     falla; 409 sin ticket; 404 si el caso no es suyo.
//   - Al cambiar el ticket se borra lo anterior y se consulta el nuevo; al quitarlo queda sin estado; otros cambios no lo tocan.
//   - La entrada del sistema (index.php) lanza la vuelta cada 10 minutos como mucho.
// Levanta su propio servidor del sistema (puerto 8097, con fixtures/entorno_servidor_prueba.php) y un n8n de prueba (8098,
// fixtures/n8n_phoenix_falso.php): no consulta el Phoenix real. Crea el perfil PRUEBAPHE, los usuarios phx.esc y phx.esc2 (DNI
// 99999900 y 99999913) y casos de dirección «Av. Prueba PHX»; BORRA todo.
// SOLO contra la base local: se niega a correr contra el hosting.
// Uso (solo CLI): DB_HOST=127.0.0.1 DB_USER=root DB_PASSWORD= DB_NAME=aulacreactiva_erick php 05_TEST/integration/casos_vt_phoenix_test.php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$raiz = dirname(__DIR__, 2);
$n8nUrl = 'http://127.0.0.1:8098/n8n_phoenix_falso.php';
putenv("N8N_PHOENIX_URL=$n8nUrl");
putenv('N8N_PHOENIX_CLAVE=clave-de-prueba');
$_SESSION = [];
require $raiz . '/02_BACKEND/src/config/config.php';
require BACKEND_PATH . '/config/auth.php';
require BACKEND_PATH . '/services/UsuarioService.php';
require BACKEND_PATH . '/config/casos_vt.php';
$pdo = Database::getConnection();
if ($pdo->query('SELECT @@hostname')->fetchColumn() === 'panel') { echo "Esta prueba solo corre contra la base local (DB_HOST=127.0.0.1).\n"; exit(1); }

$tmp = sys_get_temp_dir();
$fase = fn(string $f) => file_put_contents("$tmp/sgs_n8n_falso_fase.txt", $f);
$logN8n = "$tmp/sgs_n8n_falso_log.txt";
$pedidos = static fn(): array => array_map(static fn($l) => json_decode($l, true), array_values(array_filter(explode("\n", (string)@file_get_contents($logN8n)))));
$candado = STORAGE_PATH . '/casos-vt-phoenix.lock';
$base = 'http://127.0.0.1:8097';
$servidores = [];
$jars = [];
$cleanup = function () use ($pdo, &$jars, &$servidores, $tmp, $logN8n) {
    $us = $pdo->query("SELECT id FROM usuarios WHERE dni IN ('99999900', '99999913')")->fetchAll(PDO::FETCH_COLUMN);
    $pdo->exec("DELETE FROM casos_vt WHERE direccion LIKE 'Av. Prueba PHX%'"); // historial y atenciones se borran con el caso
    if ($us) {
        $in = implode(',', array_map('intval', $us));
        foreach (['notificaciones' => 'usuario_id', 'usuario_departamentos_acceso' => 'usuario_id', 'usuario_empresas' => 'usuario_id'] as $t => $c) $pdo->exec("DELETE FROM $t WHERE $c IN ($in)");
        $pdo->exec("DELETE FROM usuarios WHERE id IN ($in)");
    }
    $pdo->exec("DELETE FROM perfiles WHERE codigo = 'PRUEBAPHE'");
    foreach (['phx.esc', 'phx.esc2'] as $u) foreach (['::1', '127.0.0.1'] as $ip) $pdo->prepare('DELETE FROM login_attempts WHERE fingerprint = :f')->execute([':f' => hash('sha256', "$ip|$u")]);
    foreach ($jars as $j) @unlink($j);
    foreach ($servidores as $s) { proc_terminate($s); proc_close($s); }
    $servidores = [];
    @unlink("$tmp/sgs_n8n_falso_fase.txt");
    @unlink($logN8n);
};
$cleanup();
register_shutdown_function($cleanup);

$ok = 0; $fail = 0;
$check = function (string $name, bool $cond, $got = null) use (&$ok, &$fail) { echo ($cond ? '  ✓ ' : '  ✗ ') . $name . ($cond ? '' : ' → ' . json_encode($got, JSON_UNESCAPED_UNICODE)) . "\n"; $cond ? $ok++ : $fail++; };
echo "Casos VT: estado de Phoenix por ticket — servidor de prueba $base con n8n de prueba\n";

// Servidores: el n8n de prueba y el sistema apuntando a él (misma base que esta prueba)
$levantar = function (string $puerto, string $carpeta, array $env) use (&$servidores, $tmp): void {
    $servidores[] = proc_open([PHP_BINARY, '-d', 'auto_prepend_file=' . __DIR__ . '/fixtures/entorno_servidor_prueba.php', '-S', "127.0.0.1:$puerto", '-t', $carpeta], [0 => ['pipe', 'r'], 1 => ['file', "$tmp/sgs_phx_srv_$puerto.log", 'a'], 2 => ['file', "$tmp/sgs_phx_srv_$puerto.log", 'a']], $pipes, $carpeta, $env);
    for ($i = 0; $i < 50; $i++) { $f = @fsockopen('127.0.0.1', (int)$puerto, $e1, $e2, 0.2); if ($f) { fclose($f); return; } usleep(100000); }
    throw new RuntimeException("No levantó el servidor de prueba en el puerto $puerto (¿está ocupado?).");
};
$fase('1');
$levantar('8098', __DIR__ . '/fixtures', getenv());
$levantar('8097', $raiz, ['N8N_PHOENIX_URL' => $n8nUrl, 'N8N_PHOENIX_CLAVE' => 'clave-de-prueba', 'DB_HOST' => DB_HOST, 'DB_PORT' => DB_PORT,
    'DB_USER' => DB_USER, 'DB_PASSWORD' => DB_PASS, 'DB_NAME' => DB_NAME] + getenv()); // la misma base que esta prueba (la local)
file_put_contents($candado, (string)time()); // que la vuelta de cada hora no corra al iniciar sesión (se prueba al final)

$clave = 'PhxPrueba#' . random_int(1000, 9999);
$sesion = function (string $usuario) use ($base, $clave, &$jars): Closure {
    $jar = $jars[] = tempnam(sys_get_temp_dir(), 'sgsphx');
    $csrf = '';
    $http = function (string $ruta, ?array $body = null) use ($base, $jar, &$csrf): array {
        $ch = curl_init("$base/$ruta");
        $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_TIMEOUT => 90];
        if ($body !== null) $o += [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($body), CURLOPT_HTTPHEADER => ['X-CSRF-Token: ' . $csrf]];
        curl_setopt_array($ch, $o); $b = (string)curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        return [$code, json_decode($b, true) ?? [], $b];
    };
    $ch = curl_init("$base/api/auth.php?action=login");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['usuario' => $usuario, 'password' => $clave]), CURLOPT_HTTPHEADER => ['Content-Type: application/json']]);
    $login = json_decode((string)curl_exec($ch), true);
    unset($ch); // PHP 8: las cookies se escriben en el archivo al liberar la conexión
    if (($login['status'] ?? '') !== 'success') throw new RuntimeException("No pudo iniciar sesión $usuario: " . ($login['message'] ?? 'sin respuesta'));
    [, , $pagina] = $http('index.php?page=casos_vt');
    preg_match('/<meta name="csrf-token" content="([^"]+)"/', $pagina, $m); $csrf = $m[1] ?? '';
    return $http;
};
$fila = static fn(int $id): array => $pdo->query("SELECT phoenix_orden, phoenix_estado, phoenix_desde, phoenix_ordenes, phoenix_revisado, version FROM casos_vt WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
$hace = static fn(int $min): string => date('Y-m-d H:i:s', time() - $min * 60);
$marcar = static fn(int $id, ?string $estado, ?string $revisado) => $pdo->prepare('UPDATE casos_vt SET phoenix_estado = :e, phoenix_revisado = :r, phoenix_intento = :i WHERE id = :id')->execute([':e' => $estado, ':r' => $revisado, ':i' => $revisado, ':id' => $id]);

try {
    $cols = $pdo->query("SHOW COLUMNS FROM casos_vt LIKE 'phoenix%'")->fetchAll(PDO::FETCH_COLUMN);
    $check('la base tiene las 6 columnas del estado de Phoenix', $cols === ['phoenix_orden', 'phoenix_estado', 'phoenix_desde', 'phoenix_ordenes', 'phoenix_revisado', 'phoenix_intento'], $cols);
    if (count($cols) !== 6) throw new RuntimeException('Falta aplicar el cambio de base 2026-12-29_03_estado_de_phoenix_por_ticket_en_casos_vt.');

    $admin = (int)$pdo->query("SELECT id FROM usuarios WHERE rol='Administrador' AND activo=1 ORDER BY id LIMIT 1")->fetchColumn();
    $perfiles = new PerfilService($pdo);
    $pEsc = $perfiles->guardar(['nombre' => 'Prueba escritorio PHX', 'codigo' => 'PRUEBAPHE', 'datos' => 'zonas'], 0)['id'];
    $perfiles->guardarPermisos($pEsc, ['casos_vt.view', 'casos_vt.gestionar'], $admin);
    $crear = function (string $dni, string $usuario) use ($pdo, $pEsc, $admin, $clave): int {
        $id = (int)(new UsuarioService($pdo))->guardar(['dni' => $dni, 'nombres' => 'Prueba', 'apellidos' => "Phoenix $usuario", 'email' => "$usuario@proviwin.test",
            'usuario' => $usuario, 'perfil_id' => $pEsc, 'organizacion' => 'directo', 'zonas' => ['LIMA'], 'area_trabajo' => 'VT (visitas técnicas)', 'password' => $clave], 0, $admin)['id'];
        $pdo->exec("UPDATE usuarios SET debe_cambiar_password = 0, activo = 1, por_activar = 0 WHERE id = $id");
        return $id;
    };
    $esc = $crear('99999900', 'phx.esc');
    $esc2 = $crear('99999913', 'phx.esc2'); // otro supervisor de escritorio (no inicia sesión)
    $he = $sesion('phx.esc');

    // Casos (después de iniciar sesión, así ninguna vuelta los toca antes de tiempo)
    $caso = function (string $tipo, ?string $ticket, array $extra = []) use ($pdo, $esc): int {
        $c = $extra + ['tipo' => $tipo, 'registrado_por' => $esc, 'escritorio_id' => $esc, 'departamento' => 'LIMA', 'provincia' => 'LIMA', 'distrito' => 'SAN BORJA',
            'direccion' => 'Av. Prueba PHX 100', 'orden_id' => $tipo === 'Back Office' ? null : (string)random_int(9200000, 9299999), 'ticket' => $ticket,
            'motivo_cancelacion' => $tipo === 'Back Office' ? null : 'Prueba PHX motivo', 'detalle_cuadrilla' => $tipo === 'Back Office' ? null : 'Prueba PHX cuadrilla',
            'solicitud' => $tipo === 'Back Office' ? 'Prueba PHX' : null];
        $pdo->prepare('INSERT INTO casos_vt (' . implode(', ', array_keys($c)) . ') VALUES (:' . implode(', :', array_keys($c)) . ')')->execute($c);
        return (int)$pdo->lastInsertId();
    };
    $c1 = $caso('Avería', 'PRUEBA-1001');                                   // 3 órdenes: la última (3000010) está Agendada
    $c2 = $caso('Post venta', 'prueba-1002 / otro texto');                  // Phoenix no lo tiene (vale el primer ticket, en mayúsculas)
    $c3 = $caso('Post venta', 'PRUEBA-1003');                               // Phoenix no respondió por ese ticket
    $c4 = $caso('Back Office', null);                                       // sin ticket
    $c5 = $caso('Avería', 'PRUEBA-1004', ['fecha_registro' => $hace(40 * 1440)]); // de hace 40 días: ya no se sigue
    $c6 = $caso('Avería', 'PRUEBA-1004');                                   // Iniciada, revisado hace 30 min: aún no toca
    $c7 = $caso('Post venta', 'PRUEBA-1004');                               // Finalizada, revisado hace 2 h: toca una vez al día
    $c8 = $caso('Avería', 'PRUEBA-1004');                                   // Iniciada, revisado hace 2 h: toca
    $ajeno = $caso('Avería', 'PRUEBA-1001', ['registrado_por' => $esc2, 'escritorio_id' => $esc2]); // de otro supervisor de escritorio
    $marcar($c6, 'Iniciada', $hace(30));
    $marcar($c7, 'Finalizada', $hace(120));
    $marcar($c8, 'Iniciada', $hace(120));
    $version1 = (int)$fila($c1)['version'];
    $revisado7 = $fila($c7)['phoenix_revisado'];

    // 1. La vuelta (la misma función que corre después de mandar una página), hasta que no quede nada que consultar
    $n = 0;
    for ($i = 0, $antes = -1; $i < 30 && count($pedidos()) !== $antes; $i++) { $antes = count($pedidos()); $n += sgsCasosVtPhoenixActualizar($pdo); }
    $todos = array_merge(...($pedidos() ?: [[]]));
    $check('cada vuelta pide hasta 4 tickets, cada uno una vez, en mayúsculas y solo el primero del campo', count(array_intersect($todos, ['PRUEBA-1001', 'PRUEBA-1002', 'PRUEBA-1003', 'PRUEBA-1004'])) === 4
        && count($todos) === count(array_unique($todos)) && !preg_grep('/OTRO|prueba/', $todos) && max(array_map('count', $pedidos())) <= WinboService::TICKETS_POR_PEDIDO, $pedidos());
    $f1 = $fila($c1);
    $check('se queda con la última orden del ticket (la de número más alto) y su estado', $f1['phoenix_orden'] === '3000010' && $f1['phoenix_estado'] === 'Agendada', $f1);
    $check('guarda desde cuándo tiene ese estado y cuántas órdenes tiene el ticket', $f1['phoenix_desde'] === '2026-12-29 09:15:00' && (int)$f1['phoenix_ordenes'] === 3 && $f1['phoenix_revisado'] !== null, $f1);
    $check('no cambia la versión del caso (no choca con quien lo edita)', (int)$f1['version'] === $version1, $f1);
    $f2 = $fila($c2);
    $check('ticket que Phoenix no tiene: revisado, sin estado y 0 órdenes', $f2['phoenix_revisado'] !== null && $f2['phoenix_estado'] === null && (int)$f2['phoenix_ordenes'] === 0, $f2);
    $check('ticket por el que Phoenix no respondió: queda sin revisar', $fila($c3)['phoenix_revisado'] === null, $fila($c3));
    $check('caso de hace 40 días: ya no se sigue', $fila($c5)['phoenix_revisado'] === null, $fila($c5));
    $check('revisado hace 30 min: aún no toca (sigue Iniciada)', $fila($c6)['phoenix_estado'] === 'Iniciada' && $fila($c6)['phoenix_ordenes'] === null, $fila($c6));
    $check('Finalizada revisado hace 2 h: se revisa una vez al día', $fila($c7)['phoenix_ordenes'] === null && $fila($c7)['phoenix_revisado'] === $revisado7, $fila($c7));
    $f8 = $fila($c8);
    $check('Iniciada revisado hace 2 h: se actualiza (ahora Finalizada, orden 3000020)', $f8['phoenix_estado'] === 'Finalizada' && $f8['phoenix_orden'] === '3000020'
        && $f8['phoenix_desde'] === '2026-12-28 18:00:00' && (int)$f8['phoenix_ordenes'] === 1, $f8);
    $check('el caso de otro escritorio también se sigue (la vuelta es para todo el sistema)', $fila($ajeno)['phoenix_orden'] === '3000010', $fila($ajeno));
    $check('cuenta los casos actualizados', $n >= 4, $n);
    $antes = count($pedidos());
    sgsCasosVtPhoenixActualizar($pdo);
    $check('la vuelta siguiente no repite nada (ni el que no respondió: espera su turno)', count($pedidos()) === $antes, array_slice($pedidos(), $antes));
    $pdo->exec("UPDATE casos_vt SET phoenix_intento = NOW() - INTERVAL 2 HOUR WHERE id = $c3");
    sgsCasosVtPhoenixActualizar($pdo);
    $check('pasado su turno, reintenta el que no respondió', (end($pedidos()) ?: []) === ['PRUEBA-1003'], end($pedidos()));

    // 2. Lista y caso
    [$c, $r] = $he('api/casos_vt.php?action=lista&q=' . rawurlencode('Av. Prueba PHX'));
    $porId = array_column($r['data'] ?? [], null, 'id');
    $ph = $porId[$c1]['phoenix'] ?? null;
    $check('la lista trae el estado de Phoenix del caso', $c === 200 && ($ph['estado'] ?? '') === 'Agendada' && ($ph['orden'] ?? '') === '3000010' && ($ph['ordenes'] ?? 0) === 3
        && ($ph['desde'] ?? '') === '2026-12-29 09:15:00' && !empty($ph['revisado']), [$c, $ph]);
    $check('Back Office (sin ticket): sin estado de Phoenix', array_key_exists($c4, $porId) && $porId[$c4]['phoenix'] === null, $porId[$c4] ?? $r);
    $check('sin revisar todavía: trae el ticket pendiente de consulta', isset($porId[$c3]) && $porId[$c3]['phoenix']['revisado'] === null, $porId[$c3] ?? null);
    $check('no está en Phoenix: 0 órdenes', ($porId[$c2]['phoenix']['ordenes'] ?? null) === 0, $porId[$c2] ?? null);
    [$c, $d] = $he("api/casos_vt.php?action=detalle&id=$c1");
    $check('el caso abierto trae el estado de Phoenix', $c === 200 && ($d['data']['phoenix']['estado'] ?? '') === 'Agendada', [$c, $d['data']['phoenix'] ?? $d]);

    // 3. «Actualizar»
    $antes = count($pedidos());
    $fase('2');
    [$c, $r] = $he('api/casos_vt.php?action=phoenix', ['id' => $c1]);
    $check('dentro de 60 s no vuelve a consultar Phoenix (dos clics seguidos)', $c === 200 && count($pedidos()) === $antes && ($r['phoenix']['estado'] ?? '') === 'Agendada', [$c, $r]);
    $marcar($c1, 'Agendada', $hace(120));
    [$c, $r] = $he('api/casos_vt.php?action=phoenix', ['id' => $c1]);
    $check('consulta al momento: apareció una orden nueva y esa manda (3000011 Finalizada, 4 órdenes)', $c === 200 && ($r['phoenix']['orden'] ?? '') === '3000011'
        && ($r['phoenix']['estado'] ?? '') === 'Finalizada' && ($r['phoenix']['ordenes'] ?? 0) === 4 && ($r['message'] ?? '') === 'Estado de Phoenix al día.', [$c, $r]);
    $check('pidió solo el ticket de ese caso', (end($pedidos()) ?: []) === ['PRUEBA-1001'], end($pedidos()));
    $check('quedó guardado en el caso', $fila($c1)['phoenix_estado'] === 'Finalizada' && $fila($c1)['phoenix_desde'] === '2026-12-29 11:40:00', $fila($c1));
    [$c, $r] = $he('api/casos_vt.php?action=phoenix', ['id' => $c3]);
    $check('si Phoenix no respondió por ese ticket, lo avisa y deja lo último que se supo', $c === 200 && str_contains($r['message'] ?? '', 'no respondió')
        && array_key_exists('revisado', $r['phoenix'] ?? []) && $r['phoenix']['revisado'] === null, [$c, $r]);
    [$c, $r] = $he('api/casos_vt.php?action=phoenix', ['id' => $c4]);
    $check('Back Office (sin ticket): no hay nada que buscar (409)', $c === 409, [$c, $r]);
    [$c, $r] = $he('api/casos_vt.php?action=phoenix', ['id' => $ajeno]);
    $check('caso de otro escritorio: no existe para él (404)', $c === 404, [$c, $r]);
    $fase('caido');
    $marcar($c8, 'Finalizada', $hace(2000));
    $revisado8 = $fila($c8)['phoenix_revisado'];
    [$c, $r] = $he('api/casos_vt.php?action=phoenix', ['id' => $c8]);
    $check('si n8n o Phoenix fallan: 502 con aviso y el caso queda como estaba', $c === 502 && str_contains($r['message'] ?? '', 'No se pudo consultar Phoenix')
        && $fila($c8)['phoenix_revisado'] === $revisado8 && $fila($c8)['phoenix_estado'] === 'Finalizada', [$c, $r, $fila($c8)]);
    $fase('1');

    // 4. Cambiar o quitar el ticket al guardar el caso (escritorio)
    $guardar = function (int $id, array $cambios) use ($he, $pdo): array {
        $x = $pdo->query("SELECT * FROM casos_vt WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
        return $he('api/casos_vt.php?action=guardar', $cambios + ['id' => $id, 'version' => $x['version'], 'tipo' => $x['tipo'], 'orden_id' => $x['orden_id'], 'ticket' => $x['ticket'],
            'ubicacion' => "{$x['departamento']}|{$x['provincia']}|{$x['distrito']}", 'direccion' => $x['direccion'], 'motivo_cancelacion' => $x['motivo_cancelacion'],
            'detalle_cuadrilla' => $x['detalle_cuadrilla'], 'estado_escritorio' => '']);
    };
    [$c, $r] = $guardar($c1, ['detalle_cuadrilla' => 'Prueba PHX cuadrilla, corregido']);
    $check('guardar otro dato no toca el estado de Phoenix', $c === 200 && $fila($c1)['phoenix_orden'] === '3000011', [$c, $r, $fila($c1)]);
    [$c, $r] = $guardar($c1, ['ticket' => 'PRUEBA-1004']);
    $f1 = $fila($c1);
    $check('con otro ticket: borra lo anterior y consulta el nuevo después de responder', $c === 200 && $f1['phoenix_orden'] === '3000020' && $f1['phoenix_estado'] === 'Finalizada'
        && (int)$f1['phoenix_ordenes'] === 1, [$c, $r, $f1]);
    $check('pidió el ticket nuevo', (end($pedidos()) ?: []) === ['PRUEBA-1004'], end($pedidos()));
    $fase('caido');
    [$c, $r] = $guardar($c1, ['ticket' => 'PRUEBA-1001']);
    $f1 = $fila($c1);
    $check('si Phoenix no responde al cambiar el ticket: el caso se guarda igual y queda por consultar', $c === 200 && $f1['phoenix_revisado'] === null && $f1['phoenix_orden'] === null, [$c, $r, $f1]);
    $fase('1');
    [$c, $r] = $guardar($c1, ['ticket' => '']);
    $f1 = $fila($c1);
    [, $d] = $he("api/casos_vt.php?action=detalle&id=$c1");
    $check('sin ticket: queda sin estado de Phoenix', $c === 200 && $f1['phoenix_revisado'] === null && array_key_exists('phoenix', $d['data'] ?? []) && $d['data']['phoenix'] === null, [$c, $f1, $d['data']['phoenix'] ?? $d]);

    // 5. La entrada del sistema lanza la vuelta de cada hora
    $marcar($c8, 'Iniciada', $hace(120));
    file_put_contents($candado, '0');
    [$c] = $he('index.php?page=casos_vt');
    $check('al mostrar una pantalla, si pasaron 10 minutos, corre la vuelta (después de mandarla)', $c === 200 && $fila($c8)['phoenix_estado'] === 'Finalizada' && $fila($c8)['phoenix_revisado'] >= $hace(1), [$c, $fila($c8)]);
    $check('y anota la hora para no repetirla en 10 minutos', (int)file_get_contents($candado) >= time() - 120, file_get_contents($candado));
    $marcar($c8, 'Iniciada', $hace(120));
    $he('index.php?page=casos_vt');
    $check('dentro de los 10 minutos no la repite', $fila($c8)['phoenix_estado'] === 'Iniciada', $fila($c8));
} catch (Throwable $e) {
    $check('sin errores inesperados', false, $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
}
echo "\n$ok correctas, $fail con error\n";
exit($fail ? 1 : 0);
