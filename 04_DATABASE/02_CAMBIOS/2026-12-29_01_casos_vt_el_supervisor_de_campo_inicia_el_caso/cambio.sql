-- 04_DATABASE/02_CAMBIOS/2026-12-29_01_casos_vt_el_supervisor_de_campo_inicia_el_caso/cambio.sql
-- Fecha: 2026-12-29
-- Qué cambia y por qué (pedido del usuario: «cuando se le asigna algún caso, también debería tener la opción de iniciar ese caso
--   para que pueda aparecer en la línea de tiempo. Y ver cómo va el proceso»): el supervisor de campo inicia el caso al atenderlo y
--   lo termina al dar su estado. Cada atención (inicio y fin) queda en una tabla nueva: así sale en la Línea de tiempo con su hora
--   de inicio, de fin y su duración, y escritorio ve qué caso está atendiendo cada supervisor. Un caso puede tener varias atenciones
--   (lo devuelven y vuelve a ir, o pasa a otro supervisor): cada una queda con quién, cuándo y cómo terminó.
-- Tablas afectadas: casos_vt_atenciones (nueva). No cambia permisos: lo hace quien tiene «Atender casos».
-- Cómo deshacerlo: reversion.sql (misma carpeta).
-- Aplicar: respaldar antes y aplicar solo esta carpeta (en el hosting: aplicar_carpetas.php, nunca migrar.php).

CREATE TABLE IF NOT EXISTS `casos_vt_atenciones` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `caso_id` int(11) NOT NULL COMMENT 'Caso VT atendido',
  `supervisor_id` int(11) NOT NULL COMMENT 'Supervisor de campo que lo atendió',
  `inicio` datetime NOT NULL COMMENT 'Cuándo inició el caso (botón «Iniciar caso»)',
  `fin` datetime DEFAULT NULL COMMENT 'Cuándo terminó; NULL = lo sigue atendiendo',
  `resultado` varchar(80) DEFAULT NULL COMMENT 'Estado de campo con que terminó, o por qué se cerró sin estado',
  PRIMARY KEY (`id`),
  KEY `idx_casos_vt_atenciones_supervisor_inicio` (`supervisor_id`,`inicio`),
  KEY `idx_casos_vt_atenciones_caso_fin` (`caso_id`,`fin`),
  CONSTRAINT `fk_casos_vt_atenciones_caso_id` FOREIGN KEY (`caso_id`) REFERENCES `casos_vt` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_casos_vt_atenciones_supervisor_id` FOREIGN KEY (`supervisor_id`) REFERENCES `usuarios` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Casos VT: cuándo el supervisor de campo atendió cada caso, para la línea de tiempo (2026-12-29)';
