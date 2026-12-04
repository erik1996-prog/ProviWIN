-- 2026-12-03_02_operadora_en_cuadrillas
-- Pedido del usuario: cada cuadrilla pertenece a UNA operadora (empresas): WIN=1, Ultra=2, Perú Fibra=3.
--   WIN  = sus cuadrillas vienen de Phoenix y se actualizan desde ahí (crear / renombrar / inhabilitar).
--   Ultra y Perú Fibra = se cargan A MANO; la sincronización desde Phoenix NUNCA las toca.
-- El área (SGA/SGI) es otro eje: también Perú Fibra se divide en SGA y SGI, por eso no basta el nombre
-- para saber la operadora y hace falta esta columna.
-- Todas las cuadrillas actuales vienen de Phoenix/Excel = WIN, que es el valor por defecto (1).
-- Tablas afectadas: tecnicos (columna nueva + índice + llave foránea). Cómo deshacerlo: reversion.sql.
ALTER TABLE `tecnicos`
  ADD COLUMN IF NOT EXISTS `empresa_id` INT(11) NOT NULL DEFAULT 1
    COMMENT 'Operadora de la cuadrilla (empresas): WIN=1 viene de Phoenix; Ultra=2 y Perú Fibra=3 son manuales' AFTER `partner_id`;
ALTER TABLE `tecnicos`
  ADD INDEX IF NOT EXISTS `idx_tecnicos_empresa_id` (`empresa_id`);
ALTER TABLE `tecnicos`
  ADD CONSTRAINT `fk_tecnicos_empresa_id` FOREIGN KEY (`empresa_id`) REFERENCES `empresas` (`id`);
