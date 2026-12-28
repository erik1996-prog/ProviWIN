-- 04_DATABASE/02_CAMBIOS/2026-12-24_01_perfiles_back_office_y_supervisor_de_escritorio/reversion.sql
-- Deshace el cambio del 2026-12-24: borra los perfiles «Back Office» (BO) y «Supervisor de escritorio» (SESC).
-- Ejecutar con: php 07_SCRIPTS/migrar.php --revertir 2026-12-24_01_perfiles_back_office_y_supervisor_de_escritorio
-- Solo borra el perfil que no tiene usuarios: si alguno ya tiene, primero hay que pasarlos a otro perfil en Usuarios y roles.
-- Sus permisos y «perfiles que puede asignar» se borran solos con el perfil (llaves con ON DELETE CASCADE).

DELETE FROM perfiles WHERE codigo IN ('BO', 'SESC') AND id NOT IN (SELECT perfil_id FROM usuarios WHERE perfil_id IS NOT NULL);
