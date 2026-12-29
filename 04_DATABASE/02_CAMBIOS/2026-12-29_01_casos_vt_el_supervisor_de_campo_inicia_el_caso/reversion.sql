-- 04_DATABASE/02_CAMBIOS/2026-12-29_01_casos_vt_el_supervisor_de_campo_inicia_el_caso/reversion.sql
-- Deshace cambio.sql: quita la tabla de atenciones (se pierden las horas de inicio y fin de los casos; los casos no se tocan).
-- Antes de revertir en el hosting, volver a subir el código anterior (sin la tabla, Casos VT y la Línea de tiempo fallarían).

DROP TABLE IF EXISTS `casos_vt_atenciones`;
