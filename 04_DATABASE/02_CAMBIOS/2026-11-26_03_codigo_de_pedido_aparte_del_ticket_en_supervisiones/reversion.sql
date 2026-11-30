-- Reversión de 2026-11-26_03: quita el código de pedido (se pierden los pedidos cargados aparte).
ALTER TABLE `supervisiones` DROP INDEX IF EXISTS `idx_supervisiones_pedido_codigo`, DROP COLUMN IF EXISTS `pedido_codigo`;
