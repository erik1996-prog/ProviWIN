-- 04_DATABASE/02_CAMBIOS/2026-12-28_02_permiso_evaluar_observaciones_de_otros/reversion.sql
-- Deshace cambio.sql: quita el permiso «Evaluar de otros» de todos los perfiles. Si se revierte, el código anterior volvía a
-- dejar evaluar por tipo de usuario: revertir también api/observaciones.php y pages/registro_observaciones.php.

SET NAMES utf8mb4;

DELETE FROM perfil_permisos WHERE permiso = 'observation.evaluate';
