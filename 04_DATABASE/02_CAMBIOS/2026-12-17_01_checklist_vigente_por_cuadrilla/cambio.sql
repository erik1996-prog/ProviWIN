-- 04_DATABASE/02_CAMBIOS/2026-12-17_01_checklist_vigente_por_cuadrilla/cambio.sql
-- Fecha: 2026-12-17
-- Qué cambia y por qué: checklist vigente por cuadrilla (pedido del usuario, para no llenar la base). Cada cuadrilla (su
-- técnico líder) tiene UNA fila por ítem con su último estado, que se actualiza en cada supervisión. La supervisión guarda solo
-- su registro corto (checklists_tecnicos: quién, cuándo, firma y comentario) y en checklist_respuestas solo los ítems con
-- falla, que son las observaciones. Cuando el supervisor valida el sustento del partner, el ítem vigente pasa a «Bueno».
-- Tablas afectadas: checklist_vigente (nueva). Los checklists ya guardados no se tocan.
-- Cómo deshacerlo: reversion.sql (misma carpeta) o: php 07_SCRIPTS/migrar.php --revertir 2026-12-17_01_checklist_vigente_por_cuadrilla
-- Aplicar: respaldar antes y luego aplicar_cambios.php / migrar.php.

CREATE TABLE IF NOT EXISTS `checklist_vigente` (
  `tecnico_id` int(11) NOT NULL,
  `criterio` varchar(255) NOT NULL,
  `estado` enum('Bueno','Regular','Malo','No tiene','Sí','No','Para cambio','No revisado','Mal estado','No amerita') NOT NULL,
  `observacion` varchar(500) DEFAULT NULL,
  `foto_evidencia` varchar(255) DEFAULT NULL,
  `supervision_id` int(11) DEFAULT NULL,
  `actualizado_por` int(11) DEFAULT NULL,
  `fecha_creacion` datetime NOT NULL DEFAULT current_timestamp(),
  `fecha_actualizacion` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`tecnico_id`, `criterio`),
  KEY `idx_checklist_vigente_supervision_id` (`supervision_id`),
  KEY `idx_checklist_vigente_actualizado_por` (`actualizado_por`),
  CONSTRAINT `fk_checklist_vigente_tecnico_id` FOREIGN KEY (`tecnico_id`) REFERENCES `tecnicos` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_checklist_vigente_supervision_id` FOREIGN KEY (`supervision_id`) REFERENCES `supervisiones` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_checklist_vigente_actualizado_por` FOREIGN KEY (`actualizado_por`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Último estado de cada ítem del checklist técnico por cuadrilla (técnico líder)';
