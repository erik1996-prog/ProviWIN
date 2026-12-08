<?php
/* =====================================================================
   VÍNCULO COBERTURA (appcrm)  ·  Etapa 2: puente + mantener sesión
   ---------------------------------------------------------------------
   - Mantiene viva la sesión de cobertura (session-verify), con señal de
     vida solo tras silencio.
   - Abre una puerta local (http://127.0.0.1:PUERTO) para que la cara
     (cobertura-cara.html) consulte datos REALES: distritos, condominios,
     torres y validación de cobertura. El token nunca sale de la laptop.
   - Detecta solo cuando capturas una sesión nueva (sesion.json) y recarga.

   NO inicia sesión por su cuenta (el login de appcrm es con tu correo).
   NO guarda contraseñas.

   Uso:  php vinculo_cobertura.php [config.json] [registro.log]
   Detener: Ctrl + C, o crear el archivo <registro>.detener
   ===================================================================== */
if (PHP_SAPI !== 'cli') { exit("Solo por consola.\n"); }
error_reporting(E_ALL & ~E_DEPRECATED);
date_default_timezone_set('America/Lima');
if (!function_exists('curl_init')) {
    fwrite(STDERR, "Este PHP no tiene 'curl'. Abre el programa con su lanzador (.cmd), que carga las extensiones.\n");
    exit(4);
}

$CFGPATH  = $argv[1] ?? (__DIR__ . '/vinculo_cobertura.json');
$REG      = $argv[2] ?? (__DIR__ . '/vinculo_cobertura.log');
$DETENER  = $REG !== '' ? $REG . '.detener' : '';
if ($DETENER !== '') @unlink($DETENER);

$cfg = json_decode((string)@file_get_contents($CFGPATH), true);
if (!is_array($cfg)) $cfg = [];
$VIDA   = max(60, (int)($cfg['vida_seg'] ?? 480));
$PUERTO = (int)($cfg['puerto'] ?? 8777);

$log = static function (string $txt) use ($REG): void {
    $linea = '[' . date('d/m H:i:s') . '] ' . $txt;
    echo $linea . PHP_EOL;
    if ($REG !== '') @file_put_contents($REG, $linea . PHP_EOL, FILE_APPEND | LOCK_EX);
};

/* ── sesion.json (token capturado) ─────────────────────────────────── */
$rutasSesion = static function () use ($cfg): array {
    $r = [];
    if (!empty($cfg['sesion'])) $r[] = (string)$cfg['sesion'];
    $r[] = __DIR__ . '/sesion.json';
    $dl = (getenv('USERPROFILE') ?: '') . '/Downloads/sesion.json';
    if (trim($dl, '/') !== '') $r[] = $dl;
    return $r;
};
$leerSesion = static function () use ($rutasSesion): ?array {
    clearstatcache();
    foreach ($rutasSesion() as $ruta) {
        if (is_file($ruta)) {
            $j = json_decode((string)@file_get_contents($ruta), true);
            if (is_array($j) && !empty($j['token'])) { $j['_ruta'] = $ruta; $j['_mtime'] = @filemtime($ruta) ?: 0; return $j; }
        }
    }
    return null;
};

/* ── Certificado (almacén de Windows + cadena completada) ──────────── */
$caBase = null;
$local = getenv('LOCALAPPDATA') ?: '';
foreach ([__DIR__ . '/php/cacert.pem', __DIR__ . '/cacert.pem',
          ($local !== '' ? $local . '/VinculoWincore/php/cacert.pem' : ''),
          'C:/xampp/apache/bin/curl-ca-bundle.crt'] as $f) {
    if ($f !== '' && is_file($f)) { $caBase = $f; break; }
}
$construirCA = static function (string $url, ?string $base, string $carpeta): array {
    $opts = defined('CURLSSLOPT_NATIVE_CA') ? [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA] : [];
    if (!$base) return $opts;
    $opts[CURLOPT_CAINFO] = $base;
    if ($carpeta === '') return $opts;
    $propia = $carpeta . '/appcrm_ca.pem';
    $texto = (string)@file_get_contents($base);
    @file_put_contents($propia, $texto);
    $opts[CURLOPT_CAINFO] = $propia;
    $probar = static function () use ($url, $opts): int {
        $ch = curl_init($url);
        curl_setopt_array($ch, $opts + [CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 15]);
        curl_exec($ch); $e = curl_errno($ch); curl_close($ch); return $e;
    };
    if ($probar() !== 60) return $opts;
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => false, CURLOPT_CERTINFO => true, CURLOPT_TIMEOUT => 15]);
    curl_exec($ch); $pend = array_column((array)curl_getinfo($ch, CURLINFO_CERTINFO), 'Cert'); curl_close($ch);
    $extra = '';
    for ($i = 0; $i < 6 && $pend; $i++) {
        $x = @openssl_x509_parse(array_shift($pend));
        if (!$x || !preg_match('~CA Issuers - URI:(\S+)~', (string)($x['extensions']['authorityInfoAccess'] ?? ''), $m)) continue;
        $der = @file_get_contents($m[1], false, stream_context_create(['http' => ['timeout' => 10]]));
        if (!$der) continue;
        $pem = str_contains($der, 'BEGIN CERTIFICATE') ? $der : "-----BEGIN CERTIFICATE-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END CERTIFICATE-----\n";
        if (!@openssl_x509_parse($pem) || str_contains($extra, trim($pem))) continue;
        $extra .= trim($pem) . "\n";
        $pend[] = $pem;
    }
    if ($extra !== '') @file_put_contents($propia, $texto . "\n" . $extra);
    return $opts;
};

final class SinRed extends RuntimeException {}
final class SinSesion extends RuntimeException {}

$S = ['base' => 'https://appcrm.win.pe', 'verify' => '/sso/session-verify.php',
      'validate' => '/bff-instalaciones/api/v1/coverage/validate', 'cookies' => '',
      'token' => '', 'bearer' => false, 'mtime' => 0, 'ruta' => '', 'cargada' => false];
$caOpts = [];

$cargarSesion = function (array $s) use (&$S, &$caOpts, $construirCA, $caBase, $REG, $log): void {
    $S['base']     = rtrim((string)($s['base'] ?? $S['base']), '/');
    $S['verify']   = (string)($s['verify'] ?? $S['verify']);
    $S['validate'] = (string)($s['validate'] ?? $S['validate']);
    $S['cookies']  = (string)($s['cookies'] ?? '');
    $tok = (string)$s['token'];
    $S['bearer'] = (bool)preg_match('~^\s*bearer\s~i', $tok);
    $S['token']  = $tok;
    $S['mtime']  = (int)($s['_mtime'] ?? 0);
    $S['ruta']   = (string)($s['_ruta'] ?? '');
    $S['cargada'] = true;
    $caOpts = $construirCA($S['base'] . '/', $caBase, $REG !== '' ? dirname($REG) : '');
    $log('Sesión cargada desde ' . basename($S['ruta']) . ' (base ' . $S['base'] . ').');
};
$comoAuth = static function (string $t) use (&$S): string {
    $t = preg_replace('~^\s*bearer\s+~i', '', trim($t));
    return $S['bearer'] ? 'Bearer ' . $t : $t;
};
/* Guarda el token vigente de vuelta en sesion.json. Los tokens son de un solo uso: si el puente se reinicia,
   así lee el último token bueno y no muere con el viejo. Actualiza mtime para no tomarlo como "sesión nueva". */
$guardarToken = function () use (&$S, $log): void {
    if ($S['ruta'] === '' || !is_file($S['ruta'])) return;
    $j = json_decode((string)@file_get_contents($S['ruta']), true);
    if (!is_array($j) || ($j['token'] ?? null) === $S['token']) return;
    $j['token'] = $S['token']; unset($j['_ruta'], $j['_mtime']);
    if (@file_put_contents($S['ruta'], json_encode($j, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX) !== false) {
        clearstatcache(true, $S['ruta']);
        $S['mtime'] = @filemtime($S['ruta']) ?: $S['mtime'];
    }
};

/* Una petición a appcrm (devuelve [cuerpo, código]). Lanza SinRed/SinSesion. */
$http = static function (string $metodo, string $ruta, ?string $cuerpo, string $tipoCuerpo) use (&$S, &$caOpts) {
    $ch = curl_init($S['base'] . $ruta);
    $headers = ['Authorization: ' . $S['token'], 'Accept: application/json, text/plain, */*',
        'X-Requested-With: XMLHttpRequest', 'Origin: ' . $S['base'], 'Referer: ' . $S['base'] . '/'];
    if ($cuerpo !== null) $headers[] = 'Content-Type: ' . $tipoCuerpo;
    $opts = [CURLOPT_CUSTOMREQUEST => $metodo, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 40, CURLOPT_HTTPHEADER => $headers,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/152.0 Safari/537.36 SGS-VinculoCobertura'];
    if ($cuerpo !== null) $opts[CURLOPT_POSTFIELDS] = $cuerpo;
    if ($S['cookies'] !== '') $opts[CURLOPT_COOKIE] = $S['cookies'];
    $opts = $caOpts + $opts;
    curl_setopt_array($ch, $opts);
    $r = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($r === false) throw new SinRed('Sin conexión a appcrm (' . $err . ').');
    if ($code === 401 || $code === 403) throw new SinSesion('El servidor rechazó la sesión (HTTP ' . $code . ').');
    return [(string)$r, $code];
};
$verificar = function () use ($http, &$S, $comoAuth, $guardarToken): void {
    [$body, $code] = $http('GET', $S['verify'], null, '');
    if ($code === 200) { $j = json_decode((string)$body, true); if (is_array($j) && !empty($j['token'])) { $S['token'] = $comoAuth((string)$j['token']); $guardarToken(); } }
};

$estado = ['caida' => false, 'consultas' => 0, 'ultimaVida' => time()];
/* Proxy con reintento: si el token fue rechazado, renueva una vez y reintenta. */
$proxy = function (string $metodo, string $ruta, ?string $cuerpo) use ($http, $verificar, &$estado): array {
    for ($i = 0; $i < 2; $i++) {
        try {
            $res = $http($metodo, $ruta, $cuerpo, 'application/json');
            $estado['caida'] = false;
            return $res;
        } catch (SinSesion $e) {
            if ($i === 0) { try { $verificar(); continue; } catch (Throwable $e2) {} }
            $estado['caida'] = true;
            return [json_encode(['error' => 'Sesión caída. Inicia sesión en el navegador y vuelve a pulsar «Capturar sesión».']), 401];
        } catch (SinRed $e) {
            return [json_encode(['error' => 'Sin conexión a appcrm. ¿Internet/VPN?']), 502];
        }
    }
    return [json_encode(['error' => 'Error']), 500];
};

/* ── Puerta local (servidor HTTP mínimo) ───────────────────────────── */
$apiBase = preg_replace('~/coverage/validate.*$~', '', $S['validate']); // p.ej. /bff-instalaciones/api/v1
$CORS = "Access-Control-Allow-Origin: *\r\nAccess-Control-Allow-Methods: GET, POST, OPTIONS\r\nAccess-Control-Allow-Headers: Content-Type\r\nAccess-Control-Allow-Private-Network: true\r\n";
$responder = static function ($conn, int $code, string $cuerpo, string $ctype = 'application/json') use ($CORS) {
    $txt = [200 => 'OK', 204 => 'No Content', 400 => 'Bad Request', 401 => 'Unauthorized', 404 => 'Not Found', 500 => 'Internal Server Error', 502 => 'Bad Gateway'][$code] ?? 'OK';
    $out = "HTTP/1.1 $code $txt\r\nContent-Type: $ctype\r\nContent-Length: " . strlen($cuerpo) . "\r\nConnection: close\r\nCache-Control: no-store\r\n" . $CORS . "\r\n" . $cuerpo;
    $total = strlen($out);
    for ($w = 0; $w < $total;) { $n = @fwrite($conn, substr($out, $w)); if ($n === false || $n === 0) break; $w += $n; }
    @fclose($conn);
};
$leerPeticion = static function ($conn): ?array {
    stream_set_timeout($conn, 5);
    $data = '';
    while (strpos($data, "\r\n\r\n") === false) {
        $chunk = @fread($conn, 8192);
        if ($chunk === '' || $chunk === false) { if ($data === '') return null; break; }
        $data .= $chunk;
        if (strlen($data) > 262144) break;
    }
    $partes = explode("\r\n\r\n", $data, 2);
    $head = $partes[0]; $body = $partes[1] ?? '';
    $lineas = explode("\r\n", $head);
    $reqline = array_shift($lineas);
    if (!preg_match('~^(\S+)\s+(\S+)~', (string)$reqline, $m)) return null;
    $headers = [];
    foreach ($lineas as $l) { if (strpos($l, ':') !== false) { [$k, $v] = explode(':', $l, 2); $headers[strtolower(trim($k))] = trim($v); } }
    $len = (int)($headers['content-length'] ?? 0);
    while (strlen($body) < $len) { $chunk = @fread($conn, 8192); if ($chunk === '' || $chunk === false) break; $body .= $chunk; }
    return ['metodo' => strtoupper($m[1]), 'uri' => $m[2], 'headers' => $headers, 'body' => $body];
};

$server = @stream_socket_server("tcp://127.0.0.1:$PUERTO", $errno, $errstr);
if (!$server) { $log("No se pudo abrir el puerto $PUERTO ($errstr). ¿Ya hay otro Vínculo Cobertura corriendo?"); exit(5); }
stream_set_blocking($server, false);

/* ── Arranque ───────────────────────────────────────────────────────── */
$log('================ VÍNCULO COBERTURA (Etapa 2 · puente) ================');
$log("Puente escuchando en http://127.0.0.1:$PUERTO  ·  la cara ya abre; la sesión la capturas con el favorito «Capturar sesión».");

$parar = false;
if (function_exists('sapi_windows_set_ctrl_handler')) sapi_windows_set_ctrl_handler(static function () use (&$parar) { $parar = true; });
if (function_exists('pcntl_signal')) { pcntl_async_signals(true); pcntl_signal(SIGINT, static function () use (&$parar) { $parar = true; }); }
$pedirParar = static fn(): bool => $DETENER !== '' && is_file($DETENER);

// Si ya hay una sesión capturada, cargarla de una vez; si no, el bucle la detecta en cuanto aparezca.
$sesion = $leerSesion();
if ($sesion !== null) {
    $cargarSesion($sesion);
    try { $verificar(); $log('Sesión viva. ✔'); } catch (SinSesion $e) { $estado['caida'] = true; $log('La sesión capturada ya no sirve. Captúrala de nuevo.'); } catch (SinRed $e) { $log($e->getMessage()); }
} else {
    $log('Aún no hay sesión capturada: la cara mostrará «Esperando sesión». Pulsa el favorito «Capturar sesión» y lo detecto solo.');
}
$estado['ultimaVida'] = time();

while (!$parar && !($parar = $pedirParar())) {
    // ¿sesión nueva capturada? → recargar
    $nueva = $leerSesion();
    if ($nueva && (int)$nueva['_mtime'] > $S['mtime']) {
        $cargarSesion($nueva); $estado['caida'] = false; $estado['ultimaVida'] = time();
        try { $verificar(); $log('Sesión nueva detectada y activa. ✔'); } catch (Throwable $e) { $log('Sesión nueva detectada; aún sin responder: ' . $e->getMessage()); }
    }

    // atender una conexión (si hay), con espera de 1 s
    $lee = [$server]; $w = null; $e = null;
    if (@stream_select($lee, $w, $e, 1) > 0) {
        $conn = @stream_socket_accept($server, 0);
        if ($conn) {
          // Espera breve a que llegue la petición (los navegadores abren conexiones de prueba sin datos;
          // así no se congela el puente y no da ERR_SOCKET_NOT_CONNECTED).
          stream_set_blocking($conn, false);
          $cr = [$conn]; $cw = null; $ce = null;
          if (@stream_select($cr, $cw, $ce, 2) <= 0) { @fclose($conn); continue; }
          stream_set_blocking($conn, true);
          try {
            $pet = $leerPeticion($conn);
            if ($pet === null) { @fclose($conn); }
            else {
                $u = parse_url($pet['uri']);
                $ruta = $u['path'] ?? '/';
                $query = $u['query'] ?? '';
                $estado['ultimaVida'] = time(); // una consulta cuenta como actividad
                if ($pet['metodo'] === 'OPTIONS') { $responder($conn, 204, ''); }
                elseif ($ruta === '/' || $ruta === '/index.html' || $ruta === '/cobertura-cara.html') {
                    $html = @file_get_contents(__DIR__ . '/cobertura-cara.html');
                    if ($html === false) $responder($conn, 404, '<h1>Falta cobertura-cara.html junto al programa</h1>', 'text/html; charset=utf-8');
                    else $responder($conn, 200, $html, 'text/html; charset=utf-8');
                }
                elseif ($ruta === '/favicon.ico') { $responder($conn, 204, ''); }
                elseif ($ruta === '/status') { $responder($conn, 200, json_encode(['ok' => true, 'sinSesion' => !$S['cargada'], 'caida' => $estado['caida'], 'consultas' => $estado['consultas'], 'base' => $S['base']])); }
                elseif (!$S['cargada'] && ($ruta === '/location/districts' || $ruta === '/location/condominiums' || $ruta === '/location/towers' || $ruta === '/coverage/validate')) {
                    $responder($conn, 503, json_encode(['error' => 'Aún no capturas la sesión. Entra a appcrm, inicia sesión y pulsa el favorito «Capturar sesión».']));
                }
                elseif ($ruta === '/location/districts' || $ruta === '/location/condominiums' || $ruta === '/location/towers') {
                    [$b, $c] = $proxy('GET', $apiBase . $ruta . ($query !== '' ? '?' . $query : ''), null);
                    $estado['consultas']++; $responder($conn, $c, $b);
                }
                elseif ($ruta === '/coverage/validate' && $pet['metodo'] === 'POST') {
                    [$b, $c] = $proxy('POST', $S['validate'], $pet['body']);
                    $estado['consultas']++; $log('Consulta de cobertura atendida.'); $responder($conn, $c, $b);
                }
                else { $responder($conn, 404, json_encode(['error' => 'Ruta no encontrada'])); }
            }
          } catch (Throwable $e) { @fclose($conn); $log('Error atendiendo una conexión: ' . $e->getMessage()); }
        }
    }

    // señal de vida tras silencio
    if ($S['cargada'] && !$estado['caida'] && time() - $estado['ultimaVida'] >= $VIDA) {
        $estado['ultimaVida'] = time();
        try { $verificar(); $log('Señal de vida: OK (token renovado).'); }
        catch (SinSesion $e) { $estado['caida'] = true; $log('La sesión se cerró. Inicia sesión y vuelve a pulsar «Capturar sesión»; lo detecto solo.'); }
        catch (SinRed $e) { $log('Sin conexión: ' . $e->getMessage()); }
    }
}
@fclose($server);
if ($DETENER !== '') @unlink($DETENER);
$log('Puente detenido. Consultas atendidas: ' . $estado['consultas'] . '.');
$log('=====================================================================');
