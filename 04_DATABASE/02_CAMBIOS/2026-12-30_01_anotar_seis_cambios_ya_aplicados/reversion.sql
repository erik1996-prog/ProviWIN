-- 04_DATABASE/02_CAMBIOS/2026-12-30_01_anotar_seis_cambios_ya_aplicados/reversion.sql
-- Deshace el cambio del 2026-12-30: quita de sgs_migracion la anotación de los seis cambios (los cambios siguen aplicados;
-- migrar.php los volvería a mostrar como pendientes).
-- Ejecutar con: php 07_SCRIPTS/migrar.php --revertir 2026-12-30_01_anotar_seis_cambios_ya_aplicados

DELETE FROM sgs_migracion WHERE archivo IN ('2026-12-03_02_operadora_en_cuadrillas', '2026-12-04_01_cuadrillas_peru_fibra', '2026-12-07_01_cuenta_de_partner_en_usuarios', '2026-12-08_01_checklist_no_amerita', '2026-12-12_01_permiso_validar_cobertura', '2026-12-17_01_checklist_vigente_por_cuadrilla');
