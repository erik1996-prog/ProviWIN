<?php
// 02_BACKEND/src/routes/api/ordenes_cercanas.php - Órdenes de hoy para "Órdenes cercanas" (2026-11-08; estado a elegir 2026-11-10).
// Solo consulta. Cada petición lee una sola página de Winbo; el navegador pide las demás de a pocas.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../services/WinboService.php';

Auth::requireLogin();
$usuario = Auth::getLoggedInUser();
if (!Auth::puedeOrdenesCercanas($usuario)) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Sin acceso a las órdenes cercanas.']);
    exit;
}
session_write_close();   // Winbo tarda: no retener la sesión mientras tanto, para no frenar las otras peticiones del usuario

const ESTADOS = ['en_camino' => 'En camino', 'iniciada' => 'Iniciada', 'agendada' => 'Agendada', 'finalizada' => 'Finalizada', 'cancelada' => 'Cancelada'];
// Si falla Winbo, internet o su configuración se responde 424: la ventana muestra el motivo. Con 502/503/504, el monitor global
// (error-monitor.js) pondría la franja roja de "Conexión interrumpida", como si se hubiera caído todo el SGS.

$salir = static function (int $http, array $datos): void {
    http_response_code($http);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
};

const SGS_ESCANEO_CADA = 600;   // segundos entre escaneos de un mismo usuario (2026-11-26)
$permitidas = WinboService::gruposDe($usuario);
$NOMBRES = ['GP' => 'Gestión provincia', 'SGI' => 'Lima · Instalaciones (SGI)', 'SGA' => 'Lima · Visitas técnicas (SGA)'];

$action = $_GET['action'] ?? '';
if ($action === 'fecha' || $action === 'inicio') {
    $hoy = WinboService::fechaInternet();
    if ($hoy === null) $salir(424, ['status' => 'error', 'message' => 'No cuenta con internet para detectar la fecha.']);
    if ($action === 'fecha') $salir(200, ['status' => 'success', 'fecha' => $hoy,
        'grupos' => array_map(static fn($c) => ['codigo' => $c, 'nombre' => $NOMBRES[$c]], $permitidas)]);
}
if (!WinboService::conectado()) $salir(424, ['status' => 'error', 'message' => WinboService::SIN_SESION]);
// Varios estados a la vez (2026-11-26, pedido del usuario): «estados=iniciada,agendada» en el inicio; cada página, con su «estado».
$estados = array_values(array_unique(array_filter(explode(',', (string)($_GET['estados'] ?? $_GET['estado'] ?? 'iniciada')))));
if (!$estados || array_diff($estados, array_keys(ESTADOS))) $salir(400, ['status' => 'error', 'message' => 'Estado no válido.']);
$estado = ESTADOS[$estados[0]];
$grupo = (string)($_GET['grupo'] ?? $permitidas[0]);
if (!in_array($grupo, $permitidas, true)) $salir(403, ['status' => 'error', 'message' => 'No tienes acceso a ese grupo de órdenes.']);

try {
    $winbo = new WinboService();
    // Ubicación de la casa (2026-11-20): coordenadas de la foto de la fachada de las órdenes que se muestran (pocas a la vez).
    if ($action === 'casas') {
        $ids = explode(',', (string)($_GET['ids'] ?? ''));
        // 2026-11-26: con la casa, el último cambio de estado de esas órdenes (hora y tiempo en el estado).
        $r = $winbo->casasYEstados($ids);
        $salir(200, ['status' => 'success', 'casas' => (object)$r['casas'], 'estados' => (object)$r['estados']]);
    }
    if ($action === 'inicio') {
        // Un escaneo cada 10 minutos por usuario (2026-11-26, pedido del usuario: no sobrecargar Phoenix ni el hosting). Las
        // páginas siguientes del mismo escaneo no cuentan; el último resultado sigue a la vista en la pantalla.
        $marca = STORAGE_PATH . '/winbo/escaneo_' . (int)$usuario['id'] . '.txt';
        // El administrador escanea sin espera (2026-11-26, pedido del usuario).
        $sinLimite = ($usuario['rol'] ?? '') === Auth::ROLE_ADMINISTRADOR;
        $espera = $sinLimite ? 0 : SGS_ESCANEO_CADA - (time() - (int)@file_get_contents($marca));
        if ($espera > 0) $salir(429, ['status' => 'error', 'espera' => $espera, 'message' => 'Podrás escanear de nuevo en ' . (int)ceil($espera / 60) . ' min.']);
        $lotes = [];
        foreach ($estados as $e) $lotes[] = ['estado' => $e] + $winbo->inicio(ESTADOS[$e], (string)$hoy, $grupo);
        @file_put_contents($marca, (string)time(), LOCK_EX);
        $salir(200, ['status' => 'success', 'espera' => $sinLimite ? 0 : SGS_ESCANEO_CADA, 'lotes' => $lotes]);
    }
    if ($action === 'pagina') {
        $fecha = (string)($_GET['fecha'] ?? '');
        if (!preg_match('#^\d{2}/\d{2}/\d{4}$#', $fecha)) $salir(400, ['status' => 'error', 'message' => 'Fecha no válida.']);
        $salir(200, ['status' => 'success'] + $winbo->pagina($estado, $fecha, (int)($_GET['n'] ?? 0), $grupo));
    }
    $salir(400, ['status' => 'error', 'message' => 'Acción no válida.']);
} catch (InvalidArgumentException | RuntimeException $e) {
    win_log_error('winbo', $e->getMessage());
    $salir(424, ['status' => 'error', 'message' => $e->getMessage()]);
}
