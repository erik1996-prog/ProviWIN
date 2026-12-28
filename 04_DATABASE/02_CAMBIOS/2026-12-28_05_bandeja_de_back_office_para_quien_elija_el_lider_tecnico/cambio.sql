-- 04_DATABASE/02_CAMBIOS/2026-12-28_05_bandeja_de_back_office_para_quien_elija_el_lider_tecnico/cambio.sql
-- Fecha: 2026-12-28
-- Qué cambia y por qué (pedido del usuario: «los supervisores de escritorio ven solo sus casos, y el líder técnico puede poner qué
--   usuario de escritorio va a ver también los casos de Back Office»): la bandeja de escritorio (solicitudes de Back Office y casos que
--   quedaron sin supervisor de escritorio) la ven solo los supervisores de escritorio que elige el líder. Si no elige a nadie, la ven
--   todos los de escritorio, como hasta ahora. Permiso nuevo «Elegir quién recibe Back Office» (casos_vt.bandeja) para los perfiles
--   que ven los casos de todos (Líder técnico); el administrador lo tiene sin marcarlo.
-- Tablas afectadas: casos_vt_receptores (nueva), perfil_permisos (solo se agregan filas).
-- Cómo deshacerlo: reversion.sql (misma carpeta).
-- Aplicar: respaldar antes y aplicar solo esta carpeta (en el hosting: aplicar_carpetas.php, nunca migrar.php).

CREATE TABLE IF NOT EXISTS `casos_vt_receptores` (
  `usuario_id` int(11) NOT NULL COMMENT 'Supervisor de escritorio que recibe la bandeja (Back Office y casos sin escritorio)',
  `asignado_por` int(11) DEFAULT NULL COMMENT 'Quién lo eligió (líder técnico)',
  `fecha_registro` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`usuario_id`),
  KEY `idx_casos_vt_receptores_asignado_por` (`asignado_por`),
  CONSTRAINT `fk_casos_vt_receptores_usuario_id` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_casos_vt_receptores_asignado_por` FOREIGN KEY (`asignado_por`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Casos VT: supervisores de escritorio que reciben la bandeja; vacía = la ven todos (2026-12-28)';

INSERT IGNORE INTO `perfil_permisos` (`perfil_id`, `permiso`) SELECT `perfil_id`, 'casos_vt.bandeja' FROM `perfil_permisos` WHERE `permiso` = 'casos_vt.todos';
