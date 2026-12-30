-- 04_DATABASE/02_CAMBIOS/2026-12-30_02_quitar_indices_repetidos/reversion.sql
-- Deshace el cambio del 2026-12-30: vuelve a crear los dos índices de una columna.
-- Ejecutar con: php 07_SCRIPTS/migrar.php --revertir 2026-12-30_02_quitar_indices_repetidos

ALTER TABLE documentos_vencimiento ADD INDEX IF NOT EXISTS fk_documentos_vencimiento_supervision (supervision_id);

ALTER TABLE observaciones_supervision ADD INDEX IF NOT EXISTS idx_observaciones_supervision_supervision_id (supervision_id);
