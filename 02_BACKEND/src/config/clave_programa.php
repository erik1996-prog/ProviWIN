<?php
// 02_BACKEND/src/config/clave_programa.php - Clave del programa para n8n (2026-12-23).
// n8n, en el VPS, entrega al SGS la lectura de «Inicio de órdenes» de Phoenix (api/inicio_ordenes_n8n.php) y se identifica con
// esta clave (sgsw_…). Cada persona con permiso crea la suya en Mi información. Se muestra una sola vez: aquí solo se guarda su
// huella sha256. Puede anularla cuando quiera, y crear otra anula la anterior.
// Antes vivía en Consultar puertos (Wincore), que se quitó el 2026-12-23 a pedido del usuario. Los archivos siguen en la carpeta
// «puertos» y con el nombre agente_*.json para que las claves que ya usa n8n sigan sirviendo.
// Sistema liviano: sin base de datos, un archivo chico por persona.

function sgsClaveCarpeta(): string {
    $dir = STORAGE_PATH . '/puertos';
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    return $dir;
}

function sgsClaveArchivo(int $usuarioId): string { return sgsClaveCarpeta() . '/agente_' . $usuarioId . '.json'; }

function sgsClaveLeer(string $archivo): ?array {
    $t = is_file($archivo) ? @file_get_contents($archivo) : false;
    $d = $t === false ? null : json_decode($t, true);
    return is_array($d) ? $d : null;
}

function sgsClaveEscribir(string $archivo, array $datos): void {
    file_put_contents($archivo, json_encode($datos, JSON_UNESCAPED_UNICODE), LOCK_EX);
}

/** Nueva clave para esa persona. Devuelve la clave (solo esta vez). */
function sgsClaveGenerar(int $usuarioId): string {
    $clave = 'sgsw_' . bin2hex(random_bytes(24));
    sgsClaveEscribir(sgsClaveArchivo($usuarioId), ['huella' => hash('sha256', $clave), 'usuario_id' => $usuarioId, 'creada' => time(), 'uso' => null]);
    @chmod(sgsClaveArchivo($usuarioId), 0600);
    return $clave;
}

function sgsClaveAnular(int $usuarioId): void { @unlink(sgsClaveArchivo($usuarioId)); }

/** Estado de su clave (sin la clave): si existe, cuándo se creó y cuándo la usó n8n por última vez. */
function sgsClaveEstado(int $usuarioId): array {
    $a = sgsClaveLeer(sgsClaveArchivo($usuarioId));
    return ['existe' => (bool)$a, 'creada' => $a ? (int)$a['creada'] : null, 'uso' => $a && $a['uso'] ? (int)$a['uso'] : null];
}

/** Id de la persona dueña de la clave, o null si no coincide con ninguna. Marca el último uso (a lo más una vez por minuto). */
function sgsClaveValidar(string $clave): ?int {
    if (!preg_match('/^sgsw_[a-f0-9]{48}$/', $clave)) return null;
    $huella = hash('sha256', $clave);
    foreach (glob(sgsClaveCarpeta() . '/agente_*.json') ?: [] as $f) {
        $a = sgsClaveLeer($f);
        if (!$a || !hash_equals((string)$a['huella'], $huella)) continue;
        if (time() - (int)($a['uso'] ?? 0) >= 60) { $a['uso'] = time(); sgsClaveEscribir($f, $a); }
        return (int)$a['usuario_id'];
    }
    return null;
}
