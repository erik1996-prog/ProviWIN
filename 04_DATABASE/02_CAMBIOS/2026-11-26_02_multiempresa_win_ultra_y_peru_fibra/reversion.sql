-- Reversión de 2026-11-26_02: quita la multiempresa (todo vuelve a ser solo WIN; se pierden las empresas marcadas).
ALTER TABLE `supervisiones` DROP FOREIGN KEY IF EXISTS `fk_supervisiones_empresa_id`;
ALTER TABLE `supervisiones` DROP INDEX IF EXISTS `idx_supervisiones_empresa_id`, DROP COLUMN IF EXISTS `empresa_id`;
DROP TABLE IF EXISTS `usuario_empresas`;
DROP TABLE IF EXISTS `partner_empresas`;
DROP TABLE IF EXISTS `empresas`;
