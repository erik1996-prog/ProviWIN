<?php
// 02_BACKEND/src/routes/api/orden_phoenix.php - Datos de una orden en Phoenix por su número (2026-11-26, pedido del usuario).
// La usa la ventana «Ingresa el número de orden» de Nueva supervisión (assets/js/orden_phoenix.js): trae el ticket (Código de
// seguimiento) y el código de pedido (Código de seguimiento cliente) para pegarlos en el formulario. No guarda nada.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../services/WinboService.php';

Auth::requireLogin();
$usuario = Auth::getLoggedInUser();
if (!Auth::can(Auth::PERM_SUPERVISION_CREATE, $usuario)) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Sin permiso para registrar supervisiones.']);
    exit;
}
session_write_close();   // Phoenix puede tardar: no retener la sesión del usuario

$responder = static function (array $d): void { echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; };
// ?inicio=1 (al abrir la ventana): sus supervisiones en curso (para «Continuar») y si Phoenix está activo.
if (isset($_GET['inicio'])) {
    $st = Database::getConnection()->prepare("SELECT id, codigo_supervision AS codigo, numero_orden, ticket_codigo, clasificacion_supervision AS tipo,
            DATE_FORMAT(fecha_registro, '%d/%m %H:%i') AS desde
        FROM supervisiones WHERE supervisor_id = :u AND estado_supervision IN ('Iniciada', 'En proceso') ORDER BY id DESC LIMIT 2");
    $st->execute([':u' => (int)$usuario['id']]);
    $responder(['status' => 'success', 'en_curso' => $st->fetchAll(PDO::FETCH_ASSOC), 'activo' => WinboService::conectado()]);
}
// ?estado=1: solo dice si Phoenix está activo (la ventana lo pregunta al abrirse; es leer un archivo, no consulta Phoenix).
if (isset($_GET['estado'])) $responder(['status' => 'success', 'activo' => WinboService::conectado()]);
if (!WinboService::conectado()) $responder(['status' => 'error', 'sin_phoenix' => true, 'message' => 'Phoenix no está activo: ingresa los datos de la orden manualmente.']);
try {
    $orden = (new WinboService())->buscarOrden((string)($_GET['numero'] ?? ''));
    $responder($orden ? ['status' => 'success', 'data' => $orden]
        : ['status' => 'error', 'message' => 'No se encontró esa orden en Phoenix. Revisa el número o continúa y llena los datos a mano.']);
} catch (Throwable $e) {
    win_log_error('orden_phoenix', $e->getMessage());
    $responder(['status' => 'error', 'sin_phoenix' => true, 'message' => $e->getMessage() === WinboService::SIN_DATOS
        ? 'Phoenix no devolvió datos de esa orden: revisa el número o ingresa los datos manualmente.'
        : 'No se pudo consultar Phoenix: ingresa los datos de la orden manualmente.']);
}