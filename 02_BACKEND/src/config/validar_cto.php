<?php
// 02_BACKEND/src/config/validar_cto.php - Validar CTO con el bot de Telegram (2026-12-23, pedido del usuario).
// El sistema le pasa el código al flujo «SGS · Validar CTO con el bot» de n8n (VPS). n8n se lo pregunta al bot por el puente
// «sgs-telegram» del VPS (la cuenta de Telegram vinculada ahí) y devuelve la respuesta ya ordenada:
// {status, cto, estado_cto, puertos:[{puerto, estado, servicio, codigo_servicio, ont_dbm, olt_dbm, diferencia_db}], consulta,
// ubicacion:{lat, lon}|null, hora} o {status, message}. El puerto que el bot repite al final ya viene descartado. El texto del
// bot no entra al sistema (pedido del usuario: solo lo ordenado y la ubicación de la CTO con su enlace a Google Maps).
// Dirección: el mismo n8n de 09_CONFIG/phoenix_n8n.json con la ruta SGS_CTO_RUTA (o "cto_url" en ese archivo, o la variable
// N8N_CTO_URL). La clave es la misma de Phoenix (en n8n, la de «Mis datos» del flujo «Reportes Phoenix»).
// Liviano y sin mezclar respuestas del bot: una consulta a la vez para todo el sistema, y cada CTO se guarda 5 minutos para
// todos (lo guardado se borra solo al día siguiente). Desde el 2026-12-30 se le pregunta al bot después de contestar la visita
// (el hosting corta las visitas a los 30 s) y la ventana vuelve a preguntar por la respuesta (sgsCtoConsultar).
// Fallas (pedido del usuario: el bot atiende en cierto horario): el supervisor solo ve SGS_CTO_INACTIVO, sea que n8n no responda,
// el flujo falle o el bot conteste sin datos de la CTO. El motivo real queda en el registro de errores de PHP.

const SGS_CTO_RUTA = 'sgs-cto-bf9ac8b494';
const SGS_CTO_SEGUNDOS = 60;      // espera al bot después de contestar la visita (el puente lo espera hasta 45 s)
const SGS_CTO_GUARDADA = 300;     // segundos que se reutiliza la respuesta de una CTO
const SGS_CTO_INACTIVO = 'El sistema de consulta no está activo.';

/** Código de CTO limpio (letras, números, espacio, punto, guion, guion bajo y barra; de 2 a 40) o null. */
function sgsCtoCodigo(string $texto): ?string {
    $codigo = preg_replace('/\s+/u', ' ', trim($texto)) ?? '';
    return preg_match('#^[A-Za-z0-9][A-Za-z0-9 ._/-]{1,39}$#', $codigo) ? $codigo : null;
}

/** Falla de la consulta: guarda el motivo en el registro de errores y devuelve el aviso único para el supervisor. */
function sgsCtoInactivo(string $motivo): RuntimeException {
    error_log('Validar CTO: ' . $motivo);
    return new RuntimeException(SGS_CTO_INACTIVO);
}

/** Dirección y clave del flujo de n8n, o null si n8n no está configurado. */
function sgsCtoConfig(): ?array {
    $d = json_decode((string)@file_get_contents(BASE_PATH . '/09_CONFIG/phoenix_n8n.json'), true);
    $d = is_array($d) ? $d : [];
    $clave = trim((string)(getenv('N8N_PHOENIX_CLAVE') ?: ($d['clave'] ?? '')));
    $url = trim((string)(getenv('N8N_CTO_URL') ?: ($d['cto_url'] ?? '')));
    if ($url === '') {
        $p = parse_url(trim((string)(getenv('N8N_PHOENIX_URL') ?: ($d['url'] ?? ''))));
        if (!empty($p['scheme']) && !empty($p['host'])) {
            $url = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '') . '/webhook/' . SGS_CTO_RUTA;
        }
    }
    return (preg_match('#^https?://#i', $url) && $clave !== '') ? ['url' => $url, 'clave' => $clave] : null;
}

/**
 * Lo que muestra la ventana, limpio: textos cortos, potencias como número (0 incluido, tal como lo manda el bot) o null si el
 * bot no dio una cifra, hasta 64 puertos y la ubicación de la CTO (coordenadas válidas) o null.
 */
function sgsCtoOrdenada(array $j): array {
    $texto = static fn($v, int $largo): string => mb_substr(trim(is_scalar($v) ? (string)$v : ''), 0, $largo);
    $dbm = static fn($v): ?float => is_numeric($v) ? round((float)$v, 2) : null;
    $puertos = [];
    foreach (array_slice(is_array($j['puertos'] ?? null) ? $j['puertos'] : [], 0, 64) as $p) {
        if (!is_array($p) || !is_numeric($p['puerto'] ?? null)) continue;
        $puertos[] = ['puerto' => (int)$p['puerto'], 'estado' => $texto($p['estado'] ?? '', 30), 'servicio' => $texto($p['servicio'] ?? '', 30),
            'codigo_servicio' => $texto($p['codigo_servicio'] ?? '', 30), 'ont_dbm' => $dbm($p['ont_dbm'] ?? null),
            'olt_dbm' => $dbm($p['olt_dbm'] ?? null), 'diferencia_db' => $dbm($p['diferencia_db'] ?? null)];
    }
    $u = is_array($j['ubicacion'] ?? null) ? $j['ubicacion'] : [];
    $lat = is_numeric($u['lat'] ?? null) ? round((float)$u['lat'], 6) : null;
    $lon = is_numeric($u['lon'] ?? null) ? round((float)$u['lon'], 6) : null;
    $ubicacion = ($lat !== null && $lon !== null && abs($lat) <= 90 && abs($lon) <= 180 && ($lat != 0 || $lon != 0))
        ? ['lat' => $lat, 'lon' => $lon] : null;
    return ['cto' => $texto($j['cto'] ?? '', 40), 'estado_cto' => $texto($j['estado_cto'] ?? '', 40), 'puertos' => $puertos,
        'consulta' => $texto($j['consulta'] ?? '', 20), 'ubicacion' => $ubicacion, 'hora' => $texto($j['hora'] ?? '', 8) ?: date('H:i:s')];
}

/**
 * Lo último de una CTO para la ventana: lo de sgsCtoOrdenada() + 'guardada' => bool, o ['pendiente' => true] mientras el bot
 * contesta. 2026-12-30: el hosting corta cada visita a los 30 s (el supervisor veía un error 504) y el bot a veces tarda más,
 * así que la pregunta al bot corre después de contestar la visita y deja la respuesta en el archivo de la CTO; la ventana
 * vuelve a preguntar con $seguir. Lanza RuntimeException: SGS_CTO_INACTIVO ante cualquier falla, o el aviso con código 429 si
 * el bot atiende otra consulta.
 */
function sgsCtoConsultar(string $codigo, bool $seguir = false): array {
    $dir = STORAGE_PATH . '/validar_cto';
    if (!is_dir($dir)) @mkdir($dir, 0750, true);
    $archivo = $dir . '/' . sha1(mb_strtoupper($codigo, 'UTF-8')) . '.json';
    $ultimo = static function () use ($archivo, $seguir): ?array {
        $g = json_decode((string)@file_get_contents($archivo), true);
        $edad = time() - (int)($g['t'] ?? 0);
        if (is_array($g['dato'] ?? null) && $edad < SGS_CTO_GUARDADA) return $g['dato'] + ['guardada' => !$seguir];
        return !empty($g['pendiente']) && $edad < SGS_CTO_SEGUNDOS + 10 ? ['pendiente' => true] : null;
    };
    if ($u = $ultimo()) return $u;
    if ($seguir) throw new RuntimeException(SGS_CTO_INACTIVO);   // el bot no contestó; el motivo ya quedó en el registro
    $c = sgsCtoConfig();
    if (!$c) throw sgsCtoInactivo('falta conectar n8n (09_CONFIG/phoenix_n8n.json)');
    $candado = @fopen($dir . '/consulta.lock', 'c');
    if (!$candado) throw sgsCtoInactivo('no se pudo abrir ' . $dir . '/consulta.lock');
    if (!flock($candado, LOCK_EX | LOCK_NB)) {
        fclose($candado);
        throw new RuntimeException('El bot está atendiendo otra consulta. Intenta de nuevo en unos segundos.', 429);
    }
    $soltar = static function () use ($candado): void { flock($candado, LOCK_UN); fclose($candado); };
    if ($u = $ultimo()) { $soltar(); return $u; }    // alguien acaba de consultar la misma CTO
    // Sin PHP-FPM (en la PC) no se puede contestar antes: se pregunta dentro de la visita, sin pasar el límite del hosting.
    if (!function_exists('fastcgi_finish_request') && !function_exists('litespeed_finish_request')) {
        try { return sgsCtoPreguntar($codigo, $c, $archivo, SGS_ESPERA_EN_VISITA) + ['guardada' => false]; }
        finally { $soltar(); }
    }
    @file_put_contents($archivo, json_encode(['t' => time(), 'pendiente' => true]), LOCK_EX);
    register_shutdown_function(static function () use ($codigo, $c, $archivo, $soltar): void {
        ignore_user_abort(true);
        @set_time_limit(SGS_CTO_SEGUNDOS + 30);
        if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
        else litespeed_finish_request();
        try { sgsCtoPreguntar($codigo, $c, $archivo, SGS_CTO_SEGUNDOS); }
        catch (Throwable) { @unlink($archivo); }      // al volver a preguntar, la ventana muestra SGS_CTO_INACTIVO
        finally { $soltar(); }
    });
    return ['pendiente' => true];
}

/** Le pregunta al bot por n8n y deja la respuesta ordenada en el archivo de la CTO (5 minutos para todos). */
function sgsCtoPreguntar(string $codigo, array $c, string $archivo, int $segundos): array {
    $ch = curl_init($c['url']);
    curl_setopt_array($ch, sgsCurlCa() + [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['codigo' => $codigo, 'clave' => $c['clave']], JSON_UNESCAPED_UNICODE),
        CURLOPT_TIMEOUT => $segundos, CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-SGS-Clave: ' . $c['clave']]]);
    $r = curl_exec($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $falla = curl_error($ch);
    unset($ch);
    if ($r === false) throw sgsCtoInactivo('n8n no respondió: ' . $falla);
    $j = json_decode((string)$r, true);
    if (!is_array($j) || !isset($j['status'])) throw sgsCtoInactivo("n8n respondió HTTP $http sin el formato esperado (¿flujo sin publicar o con error?)");
    if ($j['status'] !== 'success') throw sgsCtoInactivo('n8n: ' . mb_substr((string)($j['message'] ?? 'sin mensaje'), 0, 300));
    $dato = sgsCtoOrdenada($j);
    if (!$dato['puertos'] && $dato['estado_cto'] === '') throw sgsCtoInactivo("el bot contestó sin datos de la CTO $codigo (¿fuera de su horario?)");
    @file_put_contents($archivo, json_encode(['t' => time(), 'dato' => $dato], JSON_UNESCAPED_UNICODE), LOCK_EX);
    $dir = dirname($archivo);
    win_run_periodic_task('validar_cto_limpieza', 86400, static function () use ($dir): void {
        foreach (glob($dir . '/*.json') ?: [] as $f) if (filemtime($f) < time() - 86400) @unlink($f);
    });
    return $dato;
}
