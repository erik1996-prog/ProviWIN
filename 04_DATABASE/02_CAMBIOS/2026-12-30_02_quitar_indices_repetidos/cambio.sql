-- 04_DATABASE/02_CAMBIOS/2026-12-30_02_quitar_indices_repetidos/cambio.sql
-- Fecha: 2026-12-30
-- Qué cambia y por qué: auditoría del 2026-12-30. Dos índices repiten la primera columna de otro índice compuesto de la misma
-- tabla: la base los mantiene en cada alta o cambio y nunca los necesita (las consultas y las llaves foráneas usan el compuesto).
--   documentos_vencimiento.fk_documentos_vencimiento_supervision (supervision_id)
--     ← lo cubre idx_documentos_vencimiento_supervision_aplicado (supervision_id, aplicado)
--   observaciones_supervision.idx_observaciones_supervision_supervision_id (supervision_id)
--     ← lo cubre idx_observaciones_supervision_supervision_id_estado_respuesta (supervision_id, estado_respuesta)
-- Tablas afectadas: documentos_vencimiento, observaciones_supervision (sin cambio de datos)
-- Cómo deshacerlo: reversion.sql (misma carpeta) o: php 07_SCRIPTS/migrar.php --revertir 2026-12-30_02_quitar_indices_repetidos

ALTER TABLE documentos_vencimiento DROP INDEX IF EXISTS fk_documentos_vencimiento_supervision;

ALTER TABLE observaciones_supervision DROP INDEX IF EXISTS idx_observaciones_supervision_supervision_id;
