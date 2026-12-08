<?php
// 02_BACKEND/src/routes/api/puertos_agente.php - Programa "Vínculo Wincore" de la laptop (2026-11-19). Lógica: config/puertos_cto.php.
// Sin sesión del navegador: el programa se identifica con la clave de su dueño (cabecera X-SGS-Clave).
// Acciones: vincular, tomar, responder (id, datos), desactivar y telegram_estado/token (2026-11-21). Phoenix ya no: lo lee n8n (2026-12-05).
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
define('WIN_JSON_RESPONSE', true);

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/puertos_cto.php';
// Sin sesión del SGS (se identifica con la clave): la que abrió config.php se descarta para no dejar un archivo de sesión por
// cada pregunta (el programa pregunta cada pocos segundos y no guarda cookies).
if (session_status() === PHP_SESSION_ACTIVE) session_destroy();

$salir = static function (int $http, array $datos): void {
    http_response_code($http);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
};

// La clave llega en la cabecera X-SGS-Clave y, por si el hosting o Cloudflare quitan esa cabecera, también en el cuerpo (2026-11-20).
$uid = sgsAgenteValidar(trim((string)(($_SERVER['HTTP_X_SGS_CLAVE'] ?? '') ?: ($_POST['clave'] ?? ''))));
if ($uid === null) {
    usleep(500000); // sin prisa para quien prueba claves
    $salir(401, ['status' => 'error', 'message' => 'La clave del programa no es válida o fue anulada. Genera una nueva en Consultar puertos → Vínculo con Wincore.']);
}
// La clave solo vale mientras su dueño siga siendo la cuenta principal, activa y con el permiso de consultar puertos.
$fila = Database::getConnection()->prepare('SELECT id, rol FROM usuarios WHERE id = ? AND activo = 1');
$fila->execute([$uid]);
$usuario = $fila->fetch(PDO::FETCH_ASSOC);
if (!$usuario || !Auth::puedeVincularWincore(['id' => (int)$usuario['id'], 'rol' => $usuario['rol'], 'is_win_directo' => true])) {
    $salir(403, ['status' => 'error', 'message' => 'Esta clave ya no tiene permiso para vincular Wincore.']);
}
$hora = static fn(?int $t) => $t ? date('H:i', $t) : null;
$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';

switch ((string)($_GET['action'] ?? '')) {
    case 'vincular':
        if (!$post) break;
        // 2026-11-21: si otra laptop tiene el vínculo, esta espera (409: el programa reintenta cada minuto, sin pelearse).
        if (sgsPuenteDeOtro($uid)) $salir(409, ['status' => 'error', 'message' => 'Otra laptop ya tiene activo el vínculo con Wincore: se reintenta cuando esa se desconecte.']);
        $salir(200, ['status' => 'success', 'vence' => $hora(sgsPuenteActivar($uid)), 'sondeo' => SGS_PUENTE_SONDEO]);
    case 'tomar':
        $t = sgsPuenteTomar($uid);
        // desactivado: lo apagó la persona (el programa no vuelve a entrar solo); si no, venció y puede volver a activarse.
        if ($t === null) $salir(200, ['status' => 'success', 'activo' => false, 'desactivado' => is_file(sgsPuertosDir() . '/desactivado.json'),
            'otra_laptop' => sgsPuenteDeOtro($uid)]);   // 2026-11-21: el programa espera sin entrar a Wincore
        $salir(200, ['status' => 'success', 'activo' => true, 'vence' => $hora($t['vence']), 'consulta' => $t['consulta'], 'en_espera' => $t['en_espera']]);
    case 'responder':
        if (!$post) break;
        $datos = json_decode((string)($_POST['datos'] ?? ''), true);
        $ok = is_array($datos) && sgsPuertosGuardarRespuesta((string)($_POST['id'] ?? ''), $datos);
        $salir($ok ? 200 : 404, ['status' => $ok ? 'success' : 'error']);
    case 'desactivar':
        if (!$post) break;
        if (!sgsPuenteDeOtro($uid)) sgsPuenteDesactivar(!empty($_POST['usuario']));   // el programa al detenerse (solo el suyo)
        $salir(200, ['status' => 'success']);

    // Token del bot de Telegram desde el mismo programa (2026-11-21, pedido del usuario: "como Phoenix"). El vigilante pregunta si el
    // SGS ya tiene el token de hoy y, si no, lo entrega. Se comprueba con Telegram (getMe, no envía nada) y se guarda solo hasta las
    // 23:59 (config/telegram_token.php). Nunca se escribe en registros.
    case 'telegram_estado':
    case 'telegram_token':
        require_once __DIR__ . '/../../config/telegram_token.php';
        if ($_GET['action'] === 'telegram_estado') {
            $t = sgsTelegramTokenEstado();
            $salir(200, ['status' => 'success', 'activo' => $t['activo'], 'vence' => $hora($t['vence'])]);
        }
        if (!$post) break;
        $token = trim((string)($_POST['telegram_token'] ?? ''));
        unset($_POST['telegram_token'], $_REQUEST['telegram_token']);
        if (!sgsTelegramTokenValido($token)) $salir(422, ['status' => 'error', 'message' => 'El token de Telegram no tiene el formato correcto.']);
        try {
            $bot = sgsTelegramBotDe($token);
        } catch (Throwable $e) {
            $salir(424, ['status' => 'error', 'message' => 'No se pudo conectar con Telegram; se reintenta luego.']);
        }
        if ($bot === null) $salir(422, ['status' => 'error', 'message' => 'Telegram no aceptó el token.']);
        $vence = sgsTelegramTokenGuardar($token, (int)$usuario['id']);
        $token = '';
        $salir(200, ['status' => 'success', 'activo' => true, 'bot' => $bot, 'vence' => $hora($vence)]);
}
$salir(400, ['status' => 'error', 'message' => 'Acción no válida.']);
