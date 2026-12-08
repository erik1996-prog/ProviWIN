-- 04_DATABASE/02_CAMBIOS/2026-12-07_01_cuenta_de_partner_en_usuarios/cambio.sql
-- Fecha: 2026-12-07
-- Qué cambia y por qué: Permite crear usuarios como "Cuenta de partner" (con nombre del partner, sin apellidos y RUC opcional de 11 dígitos en lugar de DNI de 8).
-- Tablas afectadas: usuarios (dni pasa a VARCHAR(11) DEFAULT NULL para admitir RUC de 11 dígitos o NULL sin colisionar en uq_usuarios_dni).
-- Cómo deshacerlo: reversion.sql

ALTER TABLE `usuarios`
  MODIFY COLUMN `dni` VARCHAR(11) DEFAULT NULL COMMENT 'DNI (8 dígitos), RUC del partner (11 dígitos) o NULL en cuentas de partner sin documento',
  MODIFY COLUMN `apellidos` VARCHAR(100) DEFAULT '';
