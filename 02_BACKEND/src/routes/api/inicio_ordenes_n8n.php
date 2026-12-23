<?php
// 02_BACKEND/src/routes/api/inicio_ordenes_n8n.php - Recibe la lectura de Inicio de órdenes que hace n8n en el VPS (2026-12-05).
// Sin sesión del navegador: n8n se identifica con una clave de programa (sgsw_…, se crea en Mi información → Clave para n8n),
// en la cabecera X-SGS-Clave o, si Cloudflare la quita, en el cuerpo ("clave"). Solo POST con JSON {dia, leido, total, aviso, ordenes}.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
define('WIN_JSON_RESPONSE', true);

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/clave_programa.php';
require_once __DIR__ . '/../../services/InicioOrdenesService.php';
if (session_status() === PHP_SESSION_ACTIVE) session_destroy();

$salir = static function (int $http, array $datos): void {
    http_response_code($http);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
};
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') $salir(405, ['status' => 'error', 'message' => 'Solo POST.']);

$crudo = (string)file_get_contents('php://input');
if (strlen($crudo) > 20 * 1024 * 1024) $salir(413, ['status' => 'error', 'message' => 'La lectura es demasiado grande.']);
$d = json_decode($crudo, true);
if (!is_array($d)) $salir(400, ['status' => 'error', 'message' => 'Se esperaba JSON.']);

$uid = sgsClaveValidar(trim((string)(($_SERVER['HTTP_X_SGS_CLAVE'] ?? '') ?: ($d['clave'] ?? ''))));
if ($uid === null) {
    usleep(500000);
    $salir(401, ['status' => 'error', 'message' => 'La clave no es válida o fue anulada. Crea una en Mi información → Clave para n8n.']);
}
$fila = Database::getConnection()->prepare('SELECT id, rol FROM usuarios WHERE id = ? AND activo = 1');
$fila->execute([$uid]);
$usuario = $fila->fetch(PDO::FETCH_ASSOC);
if (!$usuario || !Auth::puedeVincularPhoenix(['id' => (int)$usuario['id'], 'rol' => $usuario['rol'], 'is_win_directo' => true])) {
    $salir(403, ['status' => 'error', 'message' => 'Esta clave ya no tiene permiso.']);
}

$svc = new InicioOrdenesService();
try {
    $n = $svc->recibirLectura($d);
} catch (Throwable $e) {
    win_log_error('inicio_ordenes_n8n', $e->getMessage());
    $salir(500, ['status' => 'error', 'message' => 'No se pudo guardar la lectura.']);
}
if ($n === null) $salir(409, ['status' => 'error', 'message' => 'La lectura no es de hoy.']);
// WhatsApp en sus cortes, DESPUÉS de responder (n8n no espera los envíos).
register_shutdown_function(static function () use ($svc): void {
    ignore_user_abort(true);
    @set_time_limit(90);
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
    $svc->whatsappCortes();
});
$salir(200, ['status' => 'success', 'ordenes' => $n]);
