<?php
// 05_TEST/integration/fixtures/n8n_phoenix_falso.php - (2026-12-29) Imita al flujo «Phoenix SGS» de n8n para casos_vt_phoenix_test.php:
// solo la acción por_tickets, con respuestas fijas. Anota en un archivo qué tickets le preguntaron (así la prueba revisa qué consultó
// el sistema) y lee la «fase» de otro archivo (2 = apareció una orden nueva en el ticket PRUEBA-1001; caido = Phoenix no responde).
// Lo levanta la misma prueba (php -S 127.0.0.1:8098 -t 05_TEST/integration/fixtures) y lo apaga al terminar.
header('Content-Type: application/json; charset=utf-8');
$q = json_decode((string)file_get_contents('php://input'), true) ?: [];
if (($_SERVER['HTTP_X_SGS_CLAVE'] ?? '') !== 'clave-de-prueba') { echo json_encode(['status' => 'error', 'message' => 'Clave incorrecta.']); exit; }
if (($q['accion'] ?? '') !== 'por_tickets') { echo json_encode(['status' => 'error', 'message' => 'Acción no válida.']); exit; }
$tmp = sys_get_temp_dir();
$fase = trim((string)@file_get_contents("$tmp/sgs_n8n_falso_fase.txt")) ?: '1';
if ($fase === 'caido') { echo json_encode(['status' => 'error', 'message' => 'Phoenix no responde.']); exit; } // n8n sin sesión en Phoenix
// Órdenes desordenadas a propósito: el sistema debe quedarse con la de número más alto. n8n solo trae «desde» de la más nueva.
$datos = [
    'PRUEBA-1001' => ['ordenes' => $fase === '2'
        ? [['ordenId' => '3000001', 'estado' => 'Finalizada'], ['ordenId' => '3000011', 'estado' => 'Finalizada', 'desde' => '29/12/2026 11:40:00'],
           ['ordenId' => '3000010', 'estado' => 'Anulada'], ['ordenId' => '3000005', 'estado' => 'Cancelada']]
        : [['ordenId' => '3000001', 'estado' => 'Finalizada'], ['ordenId' => '3000010', 'estado' => 'Agendada', 'desde' => '29/12/2026 09:15:00'],
           ['ordenId' => '3000005', 'estado' => 'Cancelada']]],
    'PRUEBA-1002' => null,                                   // Phoenix no tiene ese ticket
    'PRUEBA-1003' => ['error' => 'Phoenix no respondió'],    // falló esa búsqueda
    'PRUEBA-1004' => ['ordenes' => [['ordenId' => '3000020', 'estado' => 'Finalizada', 'desde' => '28/12/2026 18:00:00']]],
];
$pedidos = array_values(array_map('strval', (array)($q['tickets'] ?? [])));
file_put_contents("$tmp/sgs_n8n_falso_log.txt", json_encode($pedidos) . "\n", FILE_APPEND);
$r = [];
foreach ($pedidos as $t) if (array_key_exists($t, $datos)) $r[$t] = $datos[$t];
echo json_encode(['status' => 'success', 'tickets' => (object)$r], JSON_UNESCAPED_UNICODE);
