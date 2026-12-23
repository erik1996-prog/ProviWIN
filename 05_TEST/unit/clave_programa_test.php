<?php
// 05_TEST/unit/clave_programa_test.php - (2026-12-23) Clave del programa para n8n (config/clave_programa.php).
//   Crear, validar, ver el estado y anular; las claves que ya existían (agente_<id>.json y agente_<id>_pc.json) siguen
//   sirviendo; una clave mal formada o anulada no pasa. Sin base de datos ni servidor: usa una carpeta temporal.
// Uso (solo CLI): php 05_TEST/unit/clave_programa_test.php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$tmp = sys_get_temp_dir() . '/sgs_clave_' . bin2hex(random_bytes(4));
define('STORAGE_PATH', $tmp);
require dirname(__DIR__, 2) . '/02_BACKEND/src/config/clave_programa.php';

$ok = $fail = 0;
$check = function (string $nombre, bool $cond) use (&$ok, &$fail) { echo ($cond ? '  ✓ ' : '  ✗ ') . $nombre . "\n"; $cond ? $ok++ : $fail++; };

$check('sin clave: el estado dice que no existe', sgsClaveEstado(41) === ['existe' => false, 'creada' => null, 'uso' => null]);
$clave = sgsClaveGenerar(41);
$check('la clave nueva tiene el formato sgsw_ + 48 caracteres', (bool)preg_match('/^sgsw_[a-f0-9]{48}$/', $clave));
$check('se guarda solo su huella, no la clave', !str_contains((string)file_get_contents(sgsClaveArchivo(41)), $clave));
$check('se guarda en la misma carpeta de antes (puertos/agente_41.json)', is_file($tmp . '/puertos/agente_41.json'));
$e = sgsClaveEstado(41);
$check('el estado dice que existe y que n8n aún no la usa', $e['existe'] && $e['creada'] > 0 && $e['uso'] === null);
$check('la clave identifica a su dueño', sgsClaveValidar($clave) === 41);
$check('al usarla queda marcado el último uso', sgsClaveEstado(41)['uso'] !== null);
$check('una clave mal formada no pasa', sgsClaveValidar('sgsw_123') === null && sgsClaveValidar('') === null);
$check('una clave con buen formato pero desconocida no pasa', sgsClaveValidar('sgsw_' . str_repeat('a', 48)) === null);

$otra = sgsClaveGenerar(41);
$check('crear otra anula la anterior', sgsClaveValidar($clave) === null && sgsClaveValidar($otra) === 41);

// Clave creada a mano antes del cambio (agente_41_pc.json, la de la PC de escritorio): debe seguir sirviendo.
$pc = 'sgsw_' . str_repeat('b', 48);
file_put_contents($tmp . '/puertos/agente_41_pc.json', json_encode(['huella' => hash('sha256', $pc), 'usuario_id' => 41, 'creada' => time(), 'uso' => null]));
$check('una clave que ya existía con otro nombre (agente_41_pc.json) sigue sirviendo', sgsClaveValidar($pc) === 41);

sgsClaveAnular(41);
$check('al anularla deja de servir', sgsClaveValidar($otra) === null && !sgsClaveEstado(41)['existe']);
$check('anular la suya no toca la de otro archivo', sgsClaveValidar($pc) === 41);

array_map('unlink', glob($tmp . '/puertos/*') ?: []);
@rmdir($tmp . '/puertos');
@rmdir($tmp);
echo "\n$ok correctas, $fail con error.\n";
exit($fail ? 1 : 0);
