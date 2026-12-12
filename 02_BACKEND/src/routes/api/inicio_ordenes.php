<?php
// 02_BACKEND/src/routes/api/inicio_ordenes.php - Inicio de órdenes (2026-11-19). Solo la cuenta principal (Auth::puedeInicioOrdenes).
//   GET  tablero     → primera atención, curva, órdenes en curso y la última lectura que entregó n8n (2026-12-05).
// Los reportes de Telegram los manda n8n (2026-12-08: el sistema ya no tiene bot ni envío a mano).
// Lógica: services/InicioOrdenesService.php y config/inicio_ordenes.php.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../services/InicioOrdenesService.php';

Auth::requireLogin();
Auth::requireCsrf();
$usuario = Auth::getLoggedInUser();
session_write_close();

$salir = static function (int $http, array $datos): void {
    http_response_code($http);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
};
if (!Auth::puedeInicioOrdenes($usuario)) $salir(403, ['status' => 'error', 'message' => 'Solo la cuenta principal puede ver Inicio de órdenes.']);
$svc = new InicioOrdenesService();

switch ((string)($_GET['action'] ?? '')) {
    case 'tablero':
        $salir(200, ['status' => 'success', 'estado' => $svc->estado()] + $svc->tablero());
}
$salir(400, ['status' => 'error', 'message' => 'Acción no válida.']);
