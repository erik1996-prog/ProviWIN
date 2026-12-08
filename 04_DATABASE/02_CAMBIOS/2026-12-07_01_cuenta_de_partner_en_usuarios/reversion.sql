-- 04_DATABASE/02_CAMBIOS/2026-12-07_01_cuenta_de_partner_en_usuarios/reversion.sql
-- Deshace el cambio del 2026-12-07: cuenta de partner en usuarios.

ALTER TABLE `usuarios`
  MODIFY COLUMN `dni` VARCHAR(8) NOT NULL,
  MODIFY COLUMN `apellidos` VARCHAR(100) DEFAULT NULL;
