-- 04_DATABASE/02_CAMBIOS/2026-12-08_01_checklist_no_amerita/reversion.sql
-- Deshace el cambio del 2026-12-08: los «No amerita» pasan a «No revisado» y se quita el estado.

UPDATE `checklist_respuestas` SET `estado` = 'No revisado' WHERE `estado` = 'No amerita';
ALTER TABLE `checklist_respuestas`
  MODIFY COLUMN `estado` ENUM('Bueno','Regular','Malo','No tiene','Sí','No','Para cambio','No revisado','Mal estado') NOT NULL;
