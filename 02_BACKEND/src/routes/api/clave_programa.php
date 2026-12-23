<?php
// 02_BACKEND/src/routes/api/clave_programa.php - Clave del programa para n8n (2026-12-23; antes en Consultar puertos).
//   estado (GET), generar y anular (POST). Solo quien ve Phoenix por n8n: la cuenta principal o quien tenga «Clave para n8n».
//   La usa la tarjeta «Clave para n8n» de Mi información. Lógica: config/clave_programa.php.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/clave_programa.php';

Auth::requireLogin();
Auth::requireCsrf();
$usuario = Auth::getLoggedInUser();
$uid = (int)$usuario['id'];
session_write_close();

$salir = static function (int $http, array $datos): void {
    http_response_code($http);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
};
if (!Auth::puedeVincularPhoenix($usuario)) $salir(403, ['status' => 'error', 'message' => 'Sin acceso a la clave para n8n.']);

$action = (string)($_GET['action'] ?? '');
if ($action === 'estado') {
    $a = sgsClaveEstado($uid);
    $fecha = static fn(?int $x) => $x ? date('d/m/Y H:i', $x) : null;
    $salir(200, ['status' => 'success', 'existe' => $a['existe'], 'creada' => $fecha($a['creada']), 'uso' => $fecha($a['uso'])]);
}
if ($action === 'generar' || $action === 'anular') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') $salir(405, ['status' => 'error', 'message' => 'Método no permitido.']);
    if ($action === 'anular') {
        sgsClaveAnular($uid);
        $salir(200, ['status' => 'success']);
    }
    $salir(200, ['status' => 'success', 'clave' => sgsClaveGenerar($uid)]);
}
$salir(400, ['status' => 'error', 'message' => 'Acción no válida.']);
