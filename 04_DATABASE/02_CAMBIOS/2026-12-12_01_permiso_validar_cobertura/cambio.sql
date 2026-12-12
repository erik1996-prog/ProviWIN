-- 04_DATABASE/02_CAMBIOS/2026-12-12_01_permiso_validar_cobertura/cambio.sql
-- Fecha: 2026-12-12
-- Qué cambia y por qué (pedido del usuario): nueva ventana «Validar cobertura» en Supervisiones (factibilidad en appcrm por el
--   programa «Vínculo Sistema» de la laptop, igual que Consultar puertos). Permiso nuevo cobertura.validar: lo reciben los perfiles
--   que ya tienen «Consultar puertos» (el administrador lo tiene sin marcarlo). Luego se puede quitar o dar en la pestaña Permisos.
-- Tablas afectadas: perfil_permisos (filas nuevas).
-- Cómo deshacerlo: reversion.sql (misma carpeta) o: php 07_SCRIPTS/migrar.php --revertir 2026-12-12_01_permiso_validar_cobertura
-- Aplicar: respaldar antes (php 07_SCRIPTS/respaldar.php base antes-de-cambio) y luego php 07_SCRIPTS/migrar.php
--          En el hosting también se puede importar este archivo en phpMyAdmin (y anotar la carpeta en sgs_migracion).

INSERT IGNORE INTO perfil_permisos (perfil_id, permiso) SELECT x.perfil_id, 'cobertura.validar' FROM perfil_permisos x WHERE x.permiso = 'puertos.cto';
