<?php
// 02_BACKEND/src/routes/api/cobertura.php - Validación de cobertura (2026-12-12). Lógica: config/cobertura.php.
//   Quien tiene "Validar cobertura": estado (GET), validar (POST latitud, longitud, tipoDomicilio, idCondominio, idTorre),
//   lista (POST tipo = districts|condominiums|towers, valor; si está guardada responde con datos al instante) y resultado (GET id).
//   Quien además puede conectar desde su laptop: desactivar. La clave del programa es la misma de Consultar puertos.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/cobertura.php';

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
$action = (string)($_GET['action'] ?? '');
if ($action === 'desactivar' ? !Auth::puedeVincularCobertura($usuario) : !Auth::puedeValidarCobertura($usuario)) {
    $salir(403, ['status' => 'error', 'message' => 'Sin acceso a la validación de cobertura.']);
}
$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';

switch ($action) {
    case 'estado':
        $e = sgsCobEstado();
        $salir(200, ['status' => 'success', 'activo' => $e['activo'], 'vence' => $e['vence'] ? date('H:i', $e['vence']) : null]);
    case 'validar':
        if (!$post) break;
        $consulta = sgsCobConsultaValida($_POST);
        if ($consulta === null) $salir(400, ['status' => 'error', 'message' => 'Marca un punto válido dentro del Perú y, si es Vertical, elige el condominio.']);
        // 424 (no 503): con 5xx el monitor de errores pondría la franja de "Conexión interrumpida".
        if (!sgsCobEstado()['activo']) $salir(424, ['status' => 'error', 'message' => 'La validación de cobertura no está activa en este momento.']);
        $id = sgsCobCrearConsulta($uid, $consulta);
        if ($id === null) $salir(429, ['status' => 'error', 'message' => 'Hay muchas consultas en este momento. Intenta de nuevo en un minuto.']);
        $salir(200, ['status' => 'success', 'id' => $id]);
    case 'lista':
        if (!$post) break;
        $consulta = sgsCobListaValida((string)($_POST['tipo'] ?? ''), (string)($_POST['valor'] ?? ''));
        if ($consulta === null) $salir(400, ['status' => 'error', 'message' => 'Escribe al menos 3 letras del distrito.']);
        $guardada = sgsCobListaGuardada($consulta);
        if ($guardada !== null) $salir(200, ['status' => 'success', 'datos' => $guardada]);
        if (!sgsCobEstado()['activo']) $salir(424, ['status' => 'error', 'message' => 'La validación de cobertura no está activa en este momento.']);
        $id = sgsCobCrearConsulta($uid, $consulta);
        if ($id === null) $salir(429, ['status' => 'error', 'message' => 'Hay muchas consultas en este momento. Intenta de nuevo en un minuto.']);
        $salir(200, ['status' => 'success', 'id' => $id]);
    case 'resultado':
        $r = sgsCobResultado($uid, (string)($_GET['id'] ?? ''));
        if ($r === null) $salir(404, ['status' => 'error', 'message' => 'La consulta ya no existe. Vuelve a validar.']);
        $salir(200, ['status' => 'success'] + $r);
    case 'desactivar':
        if (!$post) break;
        if (sgsCobDeOtro($uid) && Auth::cuentaPrincipalId() !== $uid) $salir(409, ['status' => 'error', 'message' => 'El vínculo activo es de otra laptop.']);
        sgsCobDesactivar(true);
        $salir(200, ['status' => 'success']);
}
$salir(400, ['status' => 'error', 'message' => 'Acción no válida.']);
