-- 2026-12-03_01_motivo_de_penalidad_en_observaciones
-- Pedido del usuario: distinguir por qué se penalizó una observación.
--   silencio    = el partner no respondió dentro del plazo (silencio administrativo).
--   no_aprobado = el supervisor revisó el descargo y no lo aprobó.
--   directa     = penalidad directa por gravedad Muy Grave.
--   NULL        = no penalizada.
-- Tablas afectadas: observaciones_supervision (columna nueva). Cómo deshacerlo: reversion.sql.
ALTER TABLE `observaciones_supervision`
  ADD COLUMN IF NOT EXISTS `penalidad_motivo` VARCHAR(20) NULL AFTER `estado_respuesta`;
