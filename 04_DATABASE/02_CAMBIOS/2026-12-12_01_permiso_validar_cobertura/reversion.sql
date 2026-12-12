-- 04_DATABASE/02_CAMBIOS/2026-12-12_01_permiso_validar_cobertura/reversion.sql
-- Deshace el cambio: quita el permiso «Validar cobertura» de todos los perfiles.

DELETE FROM perfil_permisos WHERE permiso = 'cobertura.validar';
