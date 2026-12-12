<?php
// 02_BACKEND/src/routes/api/cobertura_agente.php - Programa «Vínculo Sistema» de la laptop: validación de cobertura en appcrm
// (2026-12-12). Misma base que api/puertos_agente.php. Lógica: config/cobertura.php.
// Sin sesión del navegador: el programa se identifica con la clave de su dueño (cabecera X-SGS-Clave y también `clave` en el cuerpo).
// Acciones (POST): vincular, tomar, responder (id, datos = JSON de appcrm tal cual) y desactivar (usuario=1).
// La consulta lleva «tipo»: validate (cobertura), districts, condominiums o towers (listas de Vertical).
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
define('WIN_JSON_RESPONSE', true);

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/cobertura.php';
// Sin sesión del SGS: la que abrió config.php se descarta para no dejar un archivo de sesión por cada pregunta.
if (session_status() === PHP_SESSION_ACTIVE) session_destroy();

$salir = static function (int $http, array $datos): void {
    http_response_code($http);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
};

$uid = sgsAgenteValidar(trim((string)(($_SERVER['HTTP_X_SGS_CLAVE'] ?? '') ?: ($_POST['clave'] ?? ''))));
if ($uid === null) {
    usleep(500000); // sin prisa para quien prueba claves
    $salir(401, ['status' => 'error', 'message' => 'La clave del programa no es válida o fue anulada. Genera una nueva en Consultar puertos → Programa «Vínculo Sistema».']);
}
// La clave solo vale mientras su dueño siga activo y con los permisos de validar cobertura y conectar desde su laptop.
$fila = Database::getConnection()->prepare('SELECT id, rol FROM usuarios WHERE id = ? AND activo = 1');
$fila->execute([$uid]);
$usuario = $fila->fetch(PDO::FETCH_ASSOC);
if (!$usuario || !Auth::puedeVincularCobertura(['id' => (int)$usuario['id'], 'rol' => $usuario['rol'], 'is_win_directo' => true])) {
    $salir(403, ['status' => 'error', 'message' => 'Esta clave no tiene permiso para vincular la validación de cobertura.']);
}
$fecha = static fn(?int $t) => $t ? date('Y-m-d H:i:s', $t) : null;
$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';

switch ((string)($_GET['action'] ?? '')) {
    case 'vincular':
        if (!$post) break;
        // Si otra laptop tiene el vínculo, esta espera (409: el programa reintenta cada minuto, sin pelearse).
        if (sgsCobDeOtro($uid)) $salir(409, ['status' => 'error', 'message' => 'Otra laptop ya tiene activa la validación de cobertura: se reintenta cuando esa se desconecte.']);
        $salir(200, ['status' => 'success', 'sondeo' => SGS_COB_SONDEO, 'vence' => $fecha(sgsCobActivar($uid))]);
    case 'tomar':
        if (!$post) break;
        $t = sgsCobTomar($uid);
        if ($t === null) $salir(200, ['status' => 'success', 'activo' => false, 'desactivado' => is_file(sgsCobDir() . '/desactivado.json'),
            'otra_laptop' => sgsCobDeOtro($uid)]);
        $r = ['status' => 'success', 'activo' => true, 'vence' => $fecha($t['vence']), 'en_espera' => $t['en_espera']];
        if ($t['consulta']) $r['consulta'] = $t['consulta'];
        $salir(200, $r);
    case 'responder':
        if (!$post) break;
        $ok = sgsCobGuardarRespuesta((string)($_POST['id'] ?? ''), (string)($_POST['datos'] ?? ''));
        $salir($ok ? 200 : 404, ['status' => $ok ? 'success' : 'error']);
    case 'desactivar':
        if (!$post) break;
        if (!sgsCobDeOtro($uid)) sgsCobDesactivar(!empty($_POST['usuario']));   // el programa al detenerse (solo el suyo)
        $salir(200, ['status' => 'success']);
}
$salir(400, ['status' => 'error', 'message' => 'Acción no válida.']);
