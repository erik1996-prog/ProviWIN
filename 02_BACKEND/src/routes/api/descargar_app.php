<?php
// 02_BACKEND/src/routes/api/descargar_app.php - «Instalar app» del menú de la cuenta (2026-12-30, pedido del usuario: «el
// instalar app debería salir del APK que nosotros tenemos… ese APK debería descargar»). Lleva al APK vigente de la app Android
// SGS WIN: el que dice sgs-app/version.json, la carpeta al lado de ProviWIN en el hosting con la que la app se actualiza sola.
// Cada versión tiene su propio nombre (SGS-WIN-1.6-8.apk), así Cloudflare nunca entrega una vieja. Es público, como el propio
// APK (el enlace también sirve para mandarlo por WhatsApp), y liviano: no abre sesión ni base de datos (por eso no carga
// config.php) y solo lee un archivo de menos de 1 KB al tocar el enlace.
$carpeta = dirname(__DIR__, 5) . '/sgs-app'; // routes/api → … → ProviWIN → su carpeta padre
$version = json_decode((string)@file_get_contents($carpeta . '/version.json'), true);
$archivo = is_array($version) ? (string)($version['archivo'] ?? '') : '';
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
if (!preg_match('/^[\w.-]+\.apk$/', $archivo) || !is_file($carpeta . '/' . $archivo)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('La app no está disponible en este momento. Inténtalo más tarde.');
}
header('Location: ../../sgs-app/' . rawurlencode($archivo), true, 302); // relativo a /ProviWIN/api/
