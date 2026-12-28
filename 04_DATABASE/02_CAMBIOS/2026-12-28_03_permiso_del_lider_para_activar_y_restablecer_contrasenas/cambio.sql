-- 04_DATABASE/02_CAMBIOS/2026-12-28_03_permiso_del_lider_para_activar_y_restablecer_contrasenas/cambio.sql
-- Fecha: 2026-12-28
-- Qué cambia y por qué: permiso nuevo «Activar y contraseñas» (users.team.access, pide «Su equipo»): el líder vuelve a
--   activar y restablece la contraseña de los suyos; a los usuarios nuevos «Por activar» los sigue activando la cuenta
--   principal. Se da solo al perfil Líder técnico (LT), como se acordó con el usuario. Los perfiles los sigue creando solo la
--   cuenta principal (decisión del usuario: «el perfil lo voy a crear definitivamente yo como administrador general»).
-- Tablas afectadas: perfil_permisos (1 fila nueva).
-- Cómo deshacerlo: reversion.sql (misma carpeta).
-- Aplicar: en el hosting, solo esta carpeta (sin migrar.php) y anotarla en sgs_migracion. Primero la base y después el código.
-- Idempotente: INSERT IGNORE.

SET NAMES utf8mb4;

INSERT IGNORE INTO perfil_permisos (perfil_id, permiso) SELECT id, 'users.team.access' FROM perfiles WHERE codigo = 'LT';
