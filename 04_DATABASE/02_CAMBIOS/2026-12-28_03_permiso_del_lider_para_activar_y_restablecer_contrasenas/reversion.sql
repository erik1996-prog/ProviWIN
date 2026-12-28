-- 04_DATABASE/02_CAMBIOS/2026-12-28_03_permiso_del_lider_para_activar_y_restablecer_contrasenas/reversion.sql
-- Deshace cambio.sql: quita el permiso «Activar y contraseñas» de todos los perfiles.
-- Revertir también el código (auth.php, UsuarioController, UsuarioService, usuarios.php, usuarios.js y novedades.php).

SET NAMES utf8mb4;

DELETE FROM perfil_permisos WHERE permiso = 'users.team.access';
