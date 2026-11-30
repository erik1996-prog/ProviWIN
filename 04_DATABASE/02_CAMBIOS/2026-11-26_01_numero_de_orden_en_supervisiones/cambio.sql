-- 2026-11-26_01_numero_de_orden_en_supervisiones
-- Pedido del usuario: además del «Código de pedido o ticket» (ticket_codigo), cada supervisión guarda su «Número de orden».
-- Obligatorio al finalizar las supervisiones nuevas que llevan pedido; las antiguas quedan vacías. Índice para el buscador.
-- Tablas afectadas: supervisiones (columna e índice nuevos).
-- Cómo deshacerlo: reversion.sql (misma carpeta).
ALTER TABLE `supervisiones`
  ADD COLUMN IF NOT EXISTS `numero_orden` VARCHAR(30) NULL AFTER `ticket_codigo`,
  ADD INDEX IF NOT EXISTS `idx_supervisiones_numero_orden` (`numero_orden`);
