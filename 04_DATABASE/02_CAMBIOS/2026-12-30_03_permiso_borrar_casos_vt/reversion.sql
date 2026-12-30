-- 04_DATABASE/02_CAMBIOS/2026-12-30_03_permiso_borrar_casos_vt/reversion.sql
-- Deshace el cambio del 2026-12-30: quita «Borrar casos» (casos_vt.delete) a los perfiles Líder técnico (LT) y Supervisor de
-- escritorio (SESC). Si el administrador se lo dio a otros perfiles desde Usuarios y perfiles, a esos no se les quita.
-- Ejecutar con: php 07_SCRIPTS/migrar.php --revertir 2026-12-30_03_permiso_borrar_casos_vt

DELETE pp FROM perfil_permisos pp JOIN perfiles p ON p.id = pp.perfil_id
WHERE pp.permiso = 'casos_vt.delete' AND p.codigo IN ('LT', 'SESC');
