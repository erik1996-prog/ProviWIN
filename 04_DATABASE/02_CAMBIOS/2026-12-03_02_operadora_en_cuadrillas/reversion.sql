-- Deshace 2026-12-03_02_operadora_en_cuadrillas.
ALTER TABLE `tecnicos` DROP FOREIGN KEY `fk_tecnicos_empresa_id`;
ALTER TABLE `tecnicos` DROP INDEX `idx_tecnicos_empresa_id`;
ALTER TABLE `tecnicos` DROP COLUMN `empresa_id`;
