<?php
// 05_TEST/integration/fixtures/entorno_servidor_prueba.php - (2026-12-29) Lo carga antes de cada página el servidor del sistema que
// levanta casos_vt_phoenix_test.php (php -d auto_prepend_file=…). Windows no pasa a otro proceso una variable de entorno vacía, y sin
// DB_PASSWORD el sistema tomaría la contraseña del .env (la del hosting): aquí se repone vacía, como la de la base local de XAMPP.
if (getenv('DB_PASSWORD') === false) putenv('DB_PASSWORD=');
