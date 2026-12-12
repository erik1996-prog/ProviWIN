<?php
// 02_BACKEND/src/config/cobertura.php - Validación de cobertura y factibilidad en appcrm (2026-12-12, pedido del usuario).
// Mismo modelo que Consultar puertos (config/puertos_cto.php): appcrm solo se alcanza con la VPN y la sesión de la laptop, así que
// el servidor NO llama a appcrm. El programa «Vínculo Sistema» de una laptop con permiso jala las consultas por
// api/cobertura_agente.php (misma clave sgsw_ que Consultar puertos), consulta appcrm y devuelve su respuesta tal cual.
//   1) El supervisor marca un punto (o pide una lista de Vertical) → consulta "pendiente" (archivo cuyo nombre empieza con la hora: orden de llegada).
//   2) El programa pregunta cada SGS_COB_SONDEO segundos y recibe UNA consulta a la vez ("tomada").
//   3) La respuesta de appcrm queda "lista" y el supervisor la recoge (una sola vez).
// El vínculo de cobertura es aparte del de Wincore: una laptop puede atender uno, el otro o los dos.
// Sistema liviano: sin base de datos, archivos chicos en 08_LOGS/runtime/cobertura que se borran solos a los 10 minutos.
require_once __DIR__ . '/puertos_cto.php';   // sgsPuertosLeer/Escribir, sgsPuertosIdValido y la clave del programa (sgsAgenteValidar)

const SGS_COB_HORAS = 10;
const SGS_COB_SONDEO = 5;           // segundos entre preguntas del programa
const SGS_COB_SIN_PULSO = 20;       // sin preguntas en este tiempo, el vínculo se considera apagado
const SGS_COB_ESPERA = 40;          // segundos que tiene appcrm para responder desde que se toma la consulta
const SGS_COB_COLA = 15;            // consultas en espera como máximo
const SGS_COB_MAX_BYTES = 1048576;  // respuesta de appcrm: hasta 1 MB (trae polígonos y recorridos)

function sgsCobDir(string $sub = ''): string {
    $dir = STORAGE_PATH . '/cobertura' . ($sub !== '' ? '/' . $sub : '');
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    return $dir;
}

/** Estado del vínculo: activo solo si no venció y el programa preguntó hace poco. */
function sgsCobEstado(): array {
    $p = sgsPuertosLeer(sgsCobDir() . '/puente.json');
    $ahora = time();
    $activo = $p && $p['vence'] > $ahora && $ahora - $p['pulso'] <= SGS_COB_SIN_PULSO;
    return ['activo' => $activo, 'vence' => $activo ? (int)$p['vence'] : null, 'usuario_id' => $p ? (int)$p['usuario_id'] : null];
}

/** Con varias laptops atiende una sola: ¿el vínculo activo es de otra persona? */
function sgsCobDeOtro(int $usuarioId): bool {
    $e = sgsCobEstado();
    return $e['activo'] && $e['usuario_id'] !== $usuarioId;
}

function sgsCobActivar(int $usuarioId): int {
    $vence = time() + SGS_COB_HORAS * 3600;
    sgsPuertosEscribir(sgsCobDir() . '/puente.json', ['usuario_id' => $usuarioId, 'desde' => time(), 'vence' => $vence, 'pulso' => time()]);
    @unlink(sgsCobDir() . '/desactivado.json');
    return $vence;
}

/** Apaga el vínculo y descarta lo que esperaba. $porUsuario: lo apagó la persona; el programa no vuelve a entrar solo. */
function sgsCobDesactivar(bool $porUsuario = false): void {
    @unlink(sgsCobDir() . '/puente.json');
    if ($porUsuario) sgsPuertosEscribir(sgsCobDir() . '/desactivado.json', ['desde' => time()]);
    foreach (glob(sgsCobDir('consultas') . '/*.{pendiente,tomada}.json', GLOB_BRACE) ?: [] as $f) @unlink($f);
}

/** Punto a validar (tipo validate), limpio, o null si no es válido. Solo dentro del Perú (con margen). */
function sgsCobConsultaValida(array $e): ?array {
    $lat = is_numeric($e['latitud'] ?? null) ? round((float)$e['latitud'], 7) : null;
    $lon = is_numeric($e['longitud'] ?? null) ? round((float)$e['longitud'], 7) : null;
    if ($lat === null || $lon === null || $lat < -18.6 || $lat > 0.2 || $lon < -81.6 || $lon > -68.4) return null;
    $tipo = (int)($e['tipoDomicilio'] ?? 7);
    if (!in_array($tipo, [7, 8], true)) return null;                       // 7 = Horizontal, 8 = Vertical
    $id = static fn($v) => is_numeric($v) && (int)$v > 0 ? (int)$v : null;
    $condominio = $tipo === 8 ? $id($e['idCondominio'] ?? null) : null;
    if ($tipo === 8 && $condominio === null) return null;                  // Vertical: el condominio es obligatorio
    return ['tipo' => 'validate', 'latitud' => $lat, 'longitud' => $lon, 'checkFactibilidad' => true, 'tipoDomicilio' => $tipo,
        'idCondominio' => $condominio, 'idTorre' => $tipo === 8 ? $id($e['idTorre'] ?? null) : null];
}

/**
 * Listas de Vertical (2026-12-12): districts (query), condominiums (districtId) y towers (condominiumId). null si no es válida.
 * Cambian poco: lo que appcrm devuelve se guarda un día (SGS_COB_LISTA_HORAS) y se entrega sin pasar por la laptop.
 */
const SGS_COB_LISTAS = ['districts' => 'query', 'condominiums' => 'districtId', 'towers' => 'condominiumId'];
const SGS_COB_LISTA_HORAS = 24;
function sgsCobListaValida(string $tipo, string $valor): ?array {
    if (!isset(SGS_COB_LISTAS[$tipo])) return null;
    $v = trim($valor);
    if ($tipo === 'districts') {
        $v = mb_strtolower(preg_replace('/\s+/u', ' ', $v));
        if (mb_strlen($v) < 3 || mb_strlen($v) > 60) return null;
    } elseif (!preg_match('/^\d{1,12}$/', $v)) return null;
    return ['tipo' => $tipo, SGS_COB_LISTAS[$tipo] => $v];
}
function sgsCobListaArchivo(array $consulta): string {
    return sgsCobDir('listas') . '/' . sha1(json_encode($consulta, JSON_UNESCAPED_UNICODE)) . '.json';
}
/** Lista guardada (lo que dio appcrm) o null si no hay o ya pasó un día. */
function sgsCobListaGuardada(array $consulta): ?array {
    $f = sgsCobListaArchivo($consulta);
    return is_file($f) && filemtime($f) > time() - SGS_COB_LISTA_HORAS * 3600 ? sgsPuertosLeer($f) : null;
}

/** Nueva consulta al final de la cola. null si ya hay SGS_COB_COLA en espera. */
function sgsCobCrearConsulta(int $usuarioId, array $consulta): ?string {
    $dir = sgsCobDir('consultas');
    foreach (glob($dir . '/*.json') ?: [] as $f) if (filemtime($f) < time() - 600) @unlink($f);   // nada se guarda más de 10 min
    if (count(glob("$dir/*.pendiente.json") ?: []) >= SGS_COB_COLA) return null;
    $id = sprintf('%014d', (int)(microtime(true) * 1000)) . bin2hex(random_bytes(6));
    sgsPuertosEscribir("$dir/$id.pendiente.json", ['usuario_id' => $usuarioId, 'consulta' => $consulta, 'creada' => time()]);
    return $id;
}

/** Respuesta de appcrm para una consulta tomada: se guarda tal cual (o el error que mandó la laptop). */
function sgsCobGuardarRespuesta(string $id, string $datos): bool {
    if (!sgsPuertosIdValido($id) || strlen($datos) > SGS_COB_MAX_BYTES) return false;
    $r = json_decode($datos, true);
    if (!is_array($r)) return false;
    $dir = sgsCobDir('consultas');
    $c = sgsPuertosLeer("$dir/$id.tomada.json");
    if (!$c) return false;
    if (!empty($r['error']) && !isset($r['tieneCobertura']) && !isset($r['data'])) $c['error'] = mb_substr(trim((string)$r['error']), 0, 300);
    else {
        $c['datos'] = $r;
        if (($c['consulta']['tipo'] ?? '') !== 'validate') {   // lista de Vertical: se guarda un día
            foreach (glob(sgsCobDir('listas') . '/*.json') ?: [] as $f) if (filemtime($f) < time() - SGS_COB_LISTA_HORAS * 3600) @unlink($f);
            sgsPuertosEscribir(sgsCobListaArchivo($c['consulta']), $r);
        }
    }
    sgsPuertosEscribir("$dir/$id.lista.json", $c);
    @unlink("$dir/$id.tomada.json");
    return true;
}

/**
 * Pregunta del programa: marca el pulso y, si appcrm no está atendiendo otra, entrega la que llegó primero (rename: no se toma dos
 * veces). La que no respondió en SGS_COB_ESPERA se cierra con error. null si el vínculo venció o fue desactivado.
 */
function sgsCobTomar(int $usuarioId): ?array {
    $archivo = sgsCobDir() . '/puente.json';
    $p = sgsPuertosLeer($archivo);
    if (!$p || (int)$p['usuario_id'] !== $usuarioId || $p['vence'] <= time()) return null;
    $p['pulso'] = time();
    sgsPuertosEscribir($archivo, $p);
    $dir = sgsCobDir('consultas');
    $ocupado = false;
    foreach (glob("$dir/*.tomada.json") ?: [] as $f) {
        $c = sgsPuertosLeer($f);
        if ($c && time() - (int)($c['tomada'] ?? 0) <= SGS_COB_ESPERA) $ocupado = true;
        else sgsCobGuardarRespuesta(basename($f, '.tomada.json'), '{"error":"appcrm no respondió a tiempo. Vuelve a intentarlo en un momento."}');
    }
    $pendientes = glob("$dir/*.pendiente.json") ?: [];
    $consulta = null;
    if (!$ocupado && $pendientes) {
        $id = basename(array_shift($pendientes), '.pendiente.json');
        if (@rename("$dir/$id.pendiente.json", "$dir/$id.tomada.json") && ($c = sgsPuertosLeer("$dir/$id.tomada.json"))) {
            $c['tomada'] = time();
            sgsPuertosEscribir("$dir/$id.tomada.json", $c);
            $consulta = ['id' => $id] + $c['consulta'];
        }
    }
    return ['vence' => (int)$p['vence'], 'consulta' => $consulta, 'en_espera' => count($pendientes)];
}

/** Resultado para quien la pidió (null si no existe o no es suya): en_espera (con "antes"), consultando, lista o error. */
function sgsCobResultado(int $usuarioId, string $id): ?array {
    if (!sgsPuertosIdValido($id)) return null;
    $dir = sgsCobDir('consultas');
    foreach (['lista', 'tomada', 'pendiente'] as $estado) {
        $archivo = "$dir/$id.$estado.json";
        $c = sgsPuertosLeer($archivo);
        if (!$c) continue;
        if ((int)$c['usuario_id'] !== $usuarioId) return null;
        if ($estado === 'lista') {
            @unlink($archivo);
            return !empty($c['error']) ? ['estado' => 'error', 'message' => $c['error']] : ['estado' => 'lista', 'datos' => $c['datos']];
        }
        $sinVinculo = !sgsCobEstado()['activo'];
        if ($sinVinculo || ($estado === 'tomada' && time() - (int)$c['tomada'] > SGS_COB_ESPERA + 2 * SGS_COB_SONDEO)) {
            @unlink($archivo);
            return ['estado' => 'error', 'message' => $sinVinculo ? 'La validación de cobertura se desactivó. Vuelve a intentarlo más tarde.' : 'appcrm no respondió a tiempo. Vuelve a intentarlo en un momento.'];
        }
        if ($estado === 'tomada') return ['estado' => 'consultando'];
        $antes = count(glob("$dir/*.tomada.json") ?: []);
        foreach (glob("$dir/*.pendiente.json") ?: [] as $f) { if (basename($f) >= basename($archivo)) break; $antes++; }
        return ['estado' => 'en_espera', 'antes' => $antes];
    }
    return null;
}
