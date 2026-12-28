-- 04_DATABASE/02_CAMBIOS/2026-12-28_06_ver_como_su_equipo_para_el_lider_tecnico/reversion.sql
-- Deshace el cambio del 2026-12-28: quita «Ver como su equipo» (users.ver_como) de todos los perfiles.
-- (si se marcó a mano en otro perfil, también se quita)

DELETE FROM perfil_permisos WHERE permiso = 'users.ver_como';
