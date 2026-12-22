-- 04_DATABASE/02_CAMBIOS/2026-12-17_01_checklist_vigente_por_cuadrilla/reversion.sql
-- Deshace el cambio del 2026-12-17: quita el checklist vigente por cuadrilla. Los checklists guardados en cada supervisión
-- (checklists_tecnicos y checklist_respuestas) no se tocan.

DROP TABLE IF EXISTS `checklist_vigente`;
