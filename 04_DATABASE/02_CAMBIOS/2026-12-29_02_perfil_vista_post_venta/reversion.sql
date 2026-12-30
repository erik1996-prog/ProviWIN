-- 04_DATABASE/02_CAMBIOS/2026-12-29_02_perfil_vista_post_venta/reversion.sql
-- Deshace el cambio del 2026-12-29: borra el perfil «Vista Post venta» (VPV) y el permiso «Ver Post venta» de todos los perfiles.
-- Ejecutar con: php 07_SCRIPTS/migrar.php --revertir 2026-12-29_02_perfil_vista_post_venta
-- El perfil solo se borra si no tiene usuarios: si alguno ya lo tiene, primero hay que pasarlo a otro perfil en Usuarios y perfiles.
-- Sus filas de perfil_permisos y perfil_asignables se borran solas con el perfil (llaves con ON DELETE CASCADE).

DELETE FROM perfil_permisos WHERE permiso = 'casos_vt.postventa';

DELETE FROM perfiles WHERE codigo = 'VPV' AND id NOT IN (SELECT perfil_id FROM usuarios WHERE perfil_id IS NOT NULL);
