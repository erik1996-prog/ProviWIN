<?php
/* =====================================================================
   VÍNCULO COBERTURA · AGENTE SGS  (appcrm)
   ---------------------------------------------------------------------
   Igual que el agente de Wincore, pero para cobertura:
     - Mantiene viva la sesión de appcrm (session-verify) con la sesión
       que capturas con el favorito «Capturar sesión».
     - Se vincula al SGS (api/cobertura_agente.php con la clave) y, cada
       pocos segundos, toma la siguiente consulta, la resuelve en appcrm
       y devuelve SOLO el resultado. El token NUNCA sale de la laptop.
     - Vínculo aparte del de Wincore: usa la MISMA clave, pero su endpoint
       es cobertura_agente.php. Por eso el vigilante puede correr los dos.

   Regla de oro: solo se vincula y pregunta cuando la sesión de appcrm
   está viva. Si se cae la VPN o la sesión, DEJA de preguntar → a los 20 s
   el SGS muestra «sin conexión» y se apaga el botón Validar. Cuando vuelve
   la sesión, se reconecta solo.

   Uso: php vinculo_cobertura_agente.php <config.json> [registro.log]
   config.json: { "sgs": "...", "clave": "sgsw_...", "sesion": "(opcional)",
                  "vida_seg": 480, "sondeo": 5 }
   Detener: Ctrl + C, o crear el archivo <registro>.detener
   ===================================================================== */
if (PHP_SAPI !== 'cli') { exit("Solo por consola.\n"); }
error_reporting(E_ALL & ~E_DEPRECATED);
date_default_timezone_set('America/Lima');
if (!function_exists('curl_init')) { fwrite(STDERR, "Este PHP no tiene 'curl'. Ábrelo con su lanzador.\n"); exit(4); }

$CFGPATH = $argv[1] ?? (__DIR__ . '/vinculo_cobertura.json');
$REG     = $argv[2] ?? (__DIR__ . '/vinculo_cobertura.log');
$DETENER = $REG !== '' ? $REG . '.detener' : '';
$APAGADO = $REG !== '' ? $REG . '.apagado' : '';   // el vigilante no lo relanza mientras exista (lo borra «Vinculo Sistema»)
$apagar = static function (string $motivo) use ($APAGADO): void { if ($APAGADO !== '') @file_put_contents($APAGADO, $motivo); };
if ($DETENER !== '') @unlink($DETENER);

$cfg = json_decode((string)@file_get_contents($CFGPATH), true);
if (!is_array($cfg)) $cfg = [];

/* La clave y la dirección del SGS son las mismas de Consultar puertos.
   Si no están en este config, se leen del de Wincore (no se piden dos veces). */
if (empty($cfg['sgs']) || empty($cfg['clave'])) {
    $wc = json_decode((string)@file_get_contents((getenv('APPDATA') ?: '') . '/SGS/vinculo_wincore.json'), true);
    if (is_array($wc)) { $cfg['sgs'] = $cfg['sgs'] ?? ($wc['sgs'] ?? ''); $cfg['clave'] = $cfg['clave'] ?? ($wc['clave'] ?? ''); }
}
$SGS   = rtrim(preg_replace(['~[?#].*$~', '~/(index\.php|api/.*)$~i'], '', trim((string)($cfg['sgs'] ?? ''))), '/');
$CLAVE = (string)($cfg['clave'] ?? '');
$VIDA  = max(60, (int)($cfg['vida_seg'] ?? 480));   // keep-alive de appcrm tras silencio
$SONDEO = max(3, (int)($cfg['sondeo'] ?? 5));        // cada cuánto se pregunta al SGS
$TIMEOUT_APP = 35;                                   // < 40 s que el SGS da de plazo

$log = static function (string $txt) use ($REG): void {
    $linea = '[' . date('d/m H:i:s') . '] ' . $txt;
    echo $linea . PHP_EOL;
    if ($REG !== '') @file_put_contents($REG, $linea . PHP_EOL, FILE_APPEND | LOCK_EX);
};
if ($SGS === '' || $CLAVE === '') { $log('Falta la dirección del SGS o la clave (configura «Vínculo Wincore»).'); exit(2); }

/* ── sesion.json (token capturado) — toma el más nuevo ─────────────── */
$rutasSesion = static function () use ($cfg): array {
    $r = [__DIR__ . '/sesion_activa.json'];
    if (!empty($cfg['sesion'])) $r[] = (string)$cfg['sesion'];
    $r[] = __DIR__ . '/sesion.json';
    $dl = (getenv('USERPROFILE') ?: '') . '/Downloads';
    foreach (glob($dl . '/sesion*.json') ?: [] as $g) $r[] = $g;
    return $r;
};
$leerSesion = static function () use ($rutasSesion): ?array {
    clearstatcache();
    $mejor = null; $mt = -1;
    foreach ($rutasSesion() as $ruta) {
        if (is_file($ruta)) {
            $m = @filemtime($ruta) ?: 0;
            if ($m > $mt) {
                $j = json_decode((string)@file_get_contents($ruta), true);
                if (is_array($j) && !empty($j['token'])) { $j['_ruta'] = $ruta; $j['_mtime'] = $m; $mejor = $j; $mt = $m; }
            }
        }
    }
    return $mejor;
};

/* ── Certificado (igual que el puente / Wincore) ───────────────────── */
$caBase = null; $local = getenv('LOCALAPPDATA') ?: '';
foreach ([__DIR__ . '/php/cacert.pem', __DIR__ . '/cacert.pem',
          ($local !== '' ? $local . '/VinculoWincore/php/cacert.pem' : ''),
          'C:/xampp/apache/bin/curl-ca-bundle.crt'] as $f) if ($f !== '' && is_file($f)) { $caBase = $f; break; }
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
        $extra .= trim($pem) . "\n"; $pend[] = $pem;
    }
    if ($extra !== '') @file_put_contents($propia, $texto . "\n" . $extra);
    return $opts;
};

final class SinRed extends RuntimeException {}
final class SinSesion extends RuntimeException {}
final class ClaveMala extends RuntimeException {}   // 401/403 del SGS: no reintentar
final class OtraLaptop extends RuntimeException {}  // 409 del SGS: reintentar cada minuto

/* ── appcrm (sesión + consultas) ───────────────────────────────────── */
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
/* Guarda el token rotado en sesion_activa.json (NO en Downloads) para sobrevivir reinicios. */
$guardarToken = function () use (&$S, $log): void {
    $destino = __DIR__ . '/sesion_activa.json';
    $base = ['base' => $S['base'], 'verify' => $S['verify'], 'validate' => $S['validate'], 'cookies' => $S['cookies']];
    $base['token'] = $S['token'];
    if (@file_put_contents($destino, json_encode($base, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX) !== false) {
        clearstatcache(true, $destino);
        $S['ruta'] = $destino; $S['mtime'] = @filemtime($destino) ?: $S['mtime'];
    }
};
$http = static function (string $metodo, string $ruta, ?string $cuerpo, string $tipoCuerpo) use (&$S, &$caOpts, $TIMEOUT_APP) {
    $ch = curl_init($S['base'] . $ruta);
    $headers = ['Authorization: ' . $S['token'], 'Accept: application/json, text/plain, */*',
        'X-Requested-With: XMLHttpRequest', 'Origin: ' . $S['base'], 'Referer: ' . $S['base'] . '/'];
    if ($cuerpo !== null) $headers[] = 'Content-Type: ' . $tipoCuerpo;
    $opts = [CURLOPT_CUSTOMREQUEST => $metodo, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => $TIMEOUT_APP, CURLOPT_HTTPHEADER => $headers,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/152.0 Safari/537.36 SGS-VinculoCobertura'];
    if ($cuerpo !== null) $opts[CURLOPT_POSTFIELDS] = $cuerpo;
    if ($S['cookies'] !== '') $opts[CURLOPT_COOKIE] = $S['cookies'];
    curl_setopt_array($ch, $caOpts + $opts);
    $r = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($r === false) throw new SinRed('Sin conexión a appcrm (' . $err . ').');
    if ($code === 401 || $code === 403) throw new SinSesion('appcrm rechazó la sesión (HTTP ' . $code . ').');
    return [(string)$r, $code];
};
$verificar = function () use ($http, &$S, $comoAuth, $guardarToken): void {
    [$body, $code] = $http('GET', $S['verify'], null, '');
    if ($code === 200) { $j = json_decode((string)$body, true); if (is_array($j) && !empty($j['token'])) { $S['token'] = $comoAuth((string)$j['token']); $guardarToken(); } }
};
$apiBase = preg_replace('~/coverage/validate.*$~', '', $S['validate']);

/* Resuelve una consulta del SGS contra appcrm según su tipo. Devuelve el cuerpo (string JSON). */
$resolver = function (array $c) use ($http, $verificar, $apiBase, &$S): array {
    $tipo = (string)($c['tipo'] ?? 'validate');
    if ($tipo === 'districts')         { $ruta = $apiBase . '/location/districts?query=' . rawurlencode((string)($c['query'] ?? '')); $met = 'GET'; $cuerpo = null; }
    elseif ($tipo === 'condominiums')  { $ruta = $apiBase . '/location/condominiums?districtId=' . rawurlencode((string)($c['districtId'] ?? '')); $met = 'GET'; $cuerpo = null; }
    elseif ($tipo === 'towers')        { $ruta = $apiBase . '/location/towers?condominiumId=' . rawurlencode((string)($c['condominiumId'] ?? '')); $met = 'GET'; $cuerpo = null; }
    else { // validate
        $ruta = $S['validate']; $met = 'POST';
        $cuerpo = json_encode([
            'latitud' => $c['latitud'] ?? null, 'longitud' => $c['longitud'] ?? null,
            'checkFactibilidad' => $c['checkFactibilidad'] ?? true,
            'tipoDomicilio' => $c['tipoDomicilio'] ?? 7,
            'idCondominio' => $c['idCondominio'] ?? null, 'idTorre' => $c['idTorre'] ?? null,
        ], JSON_UNESCAPED_UNICODE);
    }
    // Un reintento si el token fue rechazado: renueva una vez.
    for ($i = 0; $i < 2; $i++) {
        try { return $http($met, $ruta, $cuerpo, 'application/json'); }
        catch (SinSesion $e) { if ($i === 0) { try { $verificar(); continue; } catch (Throwable $_) {} } throw $e; }
    }
    throw new SinRed('No se pudo resolver la consulta.');
};

/* ── SGS (cobertura_agente.php) ────────────────────────────────────── */
$jarSgs = tempnam(sys_get_temp_dir(), 'vcs');
register_shutdown_function(static function () use ($jarSgs) { @unlink($jarSgs); });
// Certificado para el SGS (revisión 2026-12-12): el mismo cacert.pem del paquete. Antes usaba $caOpts, que es el de appcrm y
// al crear esta función todavía estaba vacío: sin certificado, PHP no puede abrir https y nunca se vinculaba.
$caSgs = $caBase ? [CURLOPT_CAINFO => $caBase] : (defined('CURLSSLOPT_NATIVE_CA') ? [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA] : []);
$sgs = static function (string $accion, ?array $post = null) use ($SGS, $CLAVE, $caSgs, $jarSgs) {
    $ch = curl_init($SGS . '/api/cobertura_agente.php?action=' . $accion);
    curl_setopt_array($ch, $caSgs + [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 30,
        CURLOPT_COOKIEFILE => $jarSgs, CURLOPT_COOKIEJAR => $jarSgs, CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query(($post ?? []) + ['clave' => $CLAVE]),
        CURLOPT_HTTPHEADER => ['X-SGS-Clave: ' . $CLAVE, 'Accept: application/json'], CURLOPT_USERAGENT => 'SGS-VinculoCobertura']);
    $r = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($r === false) throw new SinRed('No se pudo conectar con el SGS.');
    $d = json_decode((string)$r, true) ?? [];
    if ($code === 409) throw new OtraLaptop($d['message'] ?? 'Otra laptop ya tiene el vínculo.');
    if ($code === 401 || $code === 403) throw new ClaveMala($d['message'] ?? "El SGS rechazó la clave ($code). Revisa permisos «Validar cobertura» y «Conectar desde su laptop».");
    if ($code !== 200 || ($d['status'] ?? '') !== 'success') throw new SinRed($d['message'] ?? "El SGS no respondió bien ($code).");
    return $d;
};

/* ── Arranque ───────────────────────────────────────────────────────── */
$log('================ VÍNCULO COBERTURA · AGENTE SGS ================');
$log('SGS: ' . $SGS . '  ·  endpoint: /api/cobertura_agente.php');
$parar = false;
if (function_exists('sapi_windows_set_ctrl_handler')) sapi_windows_set_ctrl_handler(static function () use (&$parar) { $parar = true; });
if (function_exists('pcntl_signal')) { pcntl_async_signals(true); pcntl_signal(SIGINT, static function () use (&$parar) { $parar = true; }); }
$pedirParar = static fn(): bool => $DETENER !== '' && is_file($DETENER);

$sesionViva = false; $vinculado = false; $atendidas = 0; $ultimaVida = time();
$avisoSinSesion = false; $avisoOtra = false;

while (!$parar && !($parar = $pedirParar())) {

    /* 1) ¿Hay una sesión nueva capturada? Cargarla (y re-verificar). */
    $nueva = $leerSesion();
    if ($nueva && (int)$nueva['_mtime'] > $S['mtime'] && basename((string)($nueva['_ruta'] ?? '')) !== 'sesion_activa.json') {
        $cargarSesion($nueva); $sesionViva = false; $avisoSinSesion = false;
    } elseif (!$S['cargada'] && $nueva) {
        $cargarSesion($nueva);
    }

    /* 2) Si la sesión no está viva: intentar verificarla; mientras tanto NO preguntar al SGS. */
    if (!$sesionViva) {
        if (!$S['cargada']) {
            if (!$avisoSinSesion) { $log('Aún no hay sesión capturada. Pulsa el favorito «Capturar sesión».'); $avisoSinSesion = true; }
            for ($i = 0; $i < 4 && !$parar && !$pedirParar(); $i++) usleep(500000); continue;
        }
        try { $verificar(); $sesionViva = true; $vinculado = false; $ultimaVida = time(); $avisoSinSesion = false; $log('Sesión de appcrm viva. ✔'); }
        catch (SinSesion $e) { if (!$avisoSinSesion) { $log('La sesión capturada ya no sirve. Captúrala de nuevo.'); $avisoSinSesion = true; } for ($i = 0; $i < 6 && !$parar && !$pedirParar(); $i++) usleep(500000); continue; }
        catch (SinRed $e) { if (!$avisoSinSesion) { $log($e->getMessage() . ' ¿VPN?'); $avisoSinSesion = true; } for ($i = 0; $i < 6 && !$parar && !$pedirParar(); $i++) usleep(500000); continue; }
    }

    /* 3) Vincularse al SGS si hace falta. */
    if (!$vinculado) {
        try { $v = $sgs('vincular'); $vinculado = true; $avisoOtra = false; $log('Vinculado con el SGS hasta las ' . ($v['vence'] ?? '?') . '. Cobertura activa.'); }
        catch (OtraLaptop $e) { if (!$avisoOtra) { $log('Otra laptop ya tiene el vínculo de cobertura: se espera.'); $avisoOtra = true; } for ($i = 0; $i < 120 && !$parar && !$pedirParar(); $i++) usleep(500000); continue; }
        catch (ClaveMala $e) { $log($e->getMessage()); $apagar('clave'); break; }
        catch (SinRed $e) { $log('No se pudo vincular: ' . $e->getMessage() . ' Reintento.'); for ($i = 0; $i < 10 && !$parar && !$pedirParar(); $i++) usleep(500000); continue; }
    }

    /* 4) Tomar la siguiente consulta. */
    try { $t = $sgs('tomar'); }
    catch (ClaveMala $e) { $log($e->getMessage()); $apagar('clave'); break; }
    catch (OtraLaptop $e) { $vinculado = false; continue; }
    catch (SinRed $e) { $log('Sin respuesta del SGS: ' . $e->getMessage()); for ($i = 0; $i < $SONDEO * 2 && !$parar && !$pedirParar(); $i++) usleep(500000); continue; }

    if (empty($t['activo'])) {
        if (!empty($t['desactivado'])) { $log('Se desactivó el vínculo de cobertura en el SGS.'); $apagar('desactivado'); break; } // no re-entrar solo
        $vinculado = false; continue; // venció: re-vincular
    }

    if (!empty($t['consulta'])) {
        $c = $t['consulta']; $id = (string)($c['id'] ?? ''); // el id es TEXTO
        try {
            [$b, $code] = $resolver($c);
            // appcrm tal cual, pero solo si es JSON: una página de error (HTML) el SGS la rechaza y el supervisor quedaría esperando.
            $datos = ($code >= 200 && $code < 300 && is_array(json_decode($b, true))) ? $b
                : json_encode(['error' => 'appcrm respondió con un error (HTTP ' . $code . '). Vuelve a intentarlo en un momento.']);
            $sgs('responder', ['id' => $id, 'datos' => $datos]);
            $atendidas++; $ultimaVida = time(); // una consulta a appcrm cuenta como actividad reciente
            $log('Consulta ' . $id . ' (' . ($c['tipo'] ?? 'validate') . ') resuelta.' . (!empty($t['en_espera']) ? ' En espera: ' . $t['en_espera'] . '.' : ''));
        } catch (SinSesion $e) {
            try { $sgs('responder', ['id' => $id, 'datos' => json_encode(['error' => 'La sesión de cobertura se cayó. Vuelve a intentar en un momento.'])]); } catch (Throwable $_) {}
            $sesionViva = false; $log('La sesión de appcrm se cayó: dejo de preguntar hasta recapturar.'); continue;
        } catch (SinRed $e) {
            try { $sgs('responder', ['id' => $id, 'datos' => json_encode(['error' => 'appcrm no respondió a tiempo. Vuelve a intentar.'])]); } catch (Throwable $_) {}
            $log('appcrm no respondió: ' . $e->getMessage());
        } catch (Throwable $e) {
            try { $sgs('responder', ['id' => $id, 'datos' => json_encode(['error' => $e->getMessage()])]); } catch (Throwable $_) {}
            $log('Consulta ' . $id . ': ' . $e->getMessage());
        }
        continue; // la siguiente de una vez
    }

    /* 5) No hay consulta: keep-alive de appcrm tras silencio. */
    if (time() - $ultimaVida >= $VIDA) {
        $ultimaVida = time();
        try { $verificar(); $log('Señal de vida: OK (token renovado).'); }
        catch (SinSesion $e) { $sesionViva = false; $log('La sesión se cerró. Recaptúrala; lo detecto solo.'); continue; }
        catch (SinRed $e) { $log('Sin conexión en la señal de vida: ' . $e->getMessage()); }
    }

    for ($i = 0; $i < $SONDEO * 2 && !$parar && !$pedirParar(); $i++) usleep(500000);
}

/* Al detenerlo la persona: avisar al SGS que se apagó a propósito. */
if ($parar && $vinculado) { try { $sgs('desactivar', ['usuario' => '1']); } catch (Throwable $_) {} }
if ($parar) $apagar('detenido');
if ($DETENER !== '') @unlink($DETENER);
$log('Agente de cobertura detenido. Consultas atendidas: ' . $atendidas . '.');
$log('===============================================================');
