-- 04_DATABASE/02_CAMBIOS/2026-12-28_05_bandeja_de_back_office_para_quien_elija_el_lider_tecnico/reversion.sql
-- Deshace cambio.sql: quita el permiso «Elegir quién recibe Back Office» y la tabla de quién recibe la bandeja (vuelve a verla todo
-- escritorio). Antes de revertir en el hosting, volver a subir el código anterior (sin la tabla, Casos VT fallaría).

DELETE FROM `perfil_permisos` WHERE `permiso` = 'casos_vt.bandeja';
DROP TABLE IF EXISTS `casos_vt_receptores`;
