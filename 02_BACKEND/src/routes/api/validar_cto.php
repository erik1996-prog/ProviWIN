<?php
// 02_BACKEND/src/routes/api/validar_cto.php - Validar CTO con el bot de Telegram (2026-12-23). Lógica: config/validar_cto.php.
//   Quien tiene "Validar CTO": consultar (POST codigo) → la CTO ordenada (puertos con estado, servicio y potencias), su
//   ubicación, la hora de la consulta y si es una respuesta de los últimos 5 minutos; o 202 «pendiente» mientras el bot
//   contesta, y la ventana vuelve a preguntar con seguir=1 (2026-12-30).
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/validar_cto.php';

Auth::requireLogin();
Auth::requireCsrf();
$usuario = Auth::getLoggedInUser();
session_write_close();      // el bot puede tardar ~30 s: la sesión no queda bloqueada mientras tanto

$salir = static function (int $http, array $datos): void {
    http_response_code($http);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
};
if (!Auth::puedeValidarCto($usuario)) $salir(403, ['status' => 'error', 'message' => 'Sin acceso a Validar CTO.']);
if (($_GET['action'] ?? '') !== 'consultar' || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    $salir(400, ['status' => 'error', 'message' => 'Acción no válida.']);
}
$codigo = sgsCtoCodigo((string)($_POST['codigo'] ?? ''));
if ($codigo === null) $salir(400, ['status' => 'error', 'message' => 'Escribe un código de CTO válido: letras, números y guiones (de 2 a 40).']);
try {
    $r = sgsCtoConsultar($codigo, ($_POST['seguir'] ?? '') === '1');   // seguir: la ventana pregunta por la respuesta
} catch (RuntimeException $e) {
    // 424 (no 503): con 5xx el monitor de errores pondría la franja de "Conexión interrumpida".
    $salir($e->getCode() === 429 ? 429 : 424, ['status' => 'error', 'message' => $e->getMessage()]);
}
if (!empty($r['pendiente'])) $salir(202, ['status' => 'pendiente', 'codigo' => $codigo]);   // el bot todavía no contesta
$salir(200, ['status' => 'success', 'codigo' => $codigo] + $r);
