-- Reversión de 2026-11-26_01: quita el número de orden (se pierden los números cargados).
ALTER TABLE `supervisiones` DROP INDEX IF EXISTS `idx_supervisiones_numero_orden`, DROP COLUMN IF EXISTS `numero_orden`;
