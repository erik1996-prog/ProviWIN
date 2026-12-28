-- 04_DATABASE/02_CAMBIOS/2026-12-24_02_casos_de_visita_tecnica/reversion.sql
-- Deshace el cambio: quita los permisos de «Casos de visita técnica», las listas vt_* y las tablas casos_vt y
-- casos_vt_historial.
-- Ejecutar con: php 07_SCRIPTS/migrar.php --revertir 2026-12-24_02_casos_de_visita_tecnica
-- ¡OJO! Borra los casos registrados: se recuperan del respaldo tomado antes del cambio, en 10_RESPALDOS/base.

DELETE FROM `perfil_permisos` WHERE `permiso` IN ('casos_vt.view', 'casos_vt.todos', 'casos_vt.solicitud', 'casos_vt.gestionar', 'casos_vt.atender');

DELETE FROM `catalogo_trabajos` WHERE `lista` IN ('vt_solicitud', 'vt_motivo', 'vt_autorizacion');

ALTER TABLE `catalogo_trabajos` MODIFY COLUMN `lista` varchar(30) NOT NULL COMMENT 'postventa | cierre_tecnico';

ALTER TABLE `catalogo_trabajos` COMMENT = 'Listas de trabajos de Supervisiones: Postventa y solución aplicada / cierre técnico (Avería, Reiterada, Garantía)';

DROP TABLE IF EXISTS `casos_vt_historial`;

DROP TABLE IF EXISTS `casos_vt`;
