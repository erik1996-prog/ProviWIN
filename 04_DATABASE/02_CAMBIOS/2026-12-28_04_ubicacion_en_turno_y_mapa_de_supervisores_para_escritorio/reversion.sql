-- 04_DATABASE/02_CAMBIOS/2026-12-28_04_ubicacion_en_turno_y_mapa_de_supervisores_para_escritorio/reversion.sql
-- Deshace cambio.sql: quita el permiso «Mapa de supervisores» y las 4 columnas de la última ubicación del turno.
-- Revertir también el código (auth.php, config/casos_vt.php, api casos_vt y asistencia, main.js, casos_vt.js/.php, index.php,
-- sgs-theme.css y novedades.php).

SET NAMES utf8mb4;

DELETE FROM perfil_permisos WHERE permiso = 'casos_vt.mapa';
ALTER TABLE asistencia_supervisores DROP COLUMN IF EXISTS ubicacion_actualizada;
ALTER TABLE asistencia_supervisores DROP COLUMN IF EXISTS precision_actual;
ALTER TABLE asistencia_supervisores DROP COLUMN IF EXISTS longitud_actual;
ALTER TABLE asistencia_supervisores DROP COLUMN IF EXISTS latitud_actual;
