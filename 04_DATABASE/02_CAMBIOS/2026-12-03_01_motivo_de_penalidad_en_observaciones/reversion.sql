-- Reversión de 2026-12-03_01: quita el motivo de penalidad (las etiquetas vuelven a "Penalizado" genérico).
ALTER TABLE `observaciones_supervision` DROP COLUMN IF EXISTS `penalidad_motivo`;
