-- 2026-11-26_03_codigo_de_pedido_aparte_del_ticket_en_supervisiones
-- Pedido del usuario: el «Código de pedido o ticket» se separa en dos, como en Phoenix:
--   ticket_codigo = Ticket (Código de seguimiento de Phoenix) · pedido_codigo = Código de pedido (Código de seguimiento cliente).
-- Lo ya guardado sigue en ticket_codigo. La dirección (columna existente) ahora también se llena desde Phoenix.
-- Tablas afectadas: supervisiones (columna e índice nuevos).
-- Cómo deshacerlo: reversion.sql (misma carpeta).
ALTER TABLE `supervisiones`
  ADD COLUMN IF NOT EXISTS `pedido_codigo` VARCHAR(50) NULL AFTER `ticket_codigo`,
  ADD INDEX IF NOT EXISTS `idx_supervisiones_pedido_codigo` (`pedido_codigo`),
  MODIFY `direccion` varchar(255) DEFAULT NULL COMMENT 'Dirección del cliente (carga de cancelaciones o Phoenix)';
