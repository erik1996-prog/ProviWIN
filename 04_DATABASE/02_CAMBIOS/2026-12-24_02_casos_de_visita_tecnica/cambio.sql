-- 04_DATABASE/02_CAMBIOS/2026-12-24_02_casos_de_visita_tecnica/cambio.sql
-- Fecha: 2026-12-24 (completado el 2026-12-28)
-- Qué cambia y por qué (propuesta del equipo VT; pedido del usuario: «implementa todo… exclusivamente por ahora para Lima»):
--   - casos_vt: casos de visita técnica de Avería, Post venta y Back Office. Escritorio los registra o recibe las
--     solicitudes de Back Office, les da su estado o los deriva a un supervisor de campo; campo da su estado y escritorio o
--     el líder técnico lo valida (Confirmado o Devuelto con motivo). Aparte de las pendientes de cancelaciones.
--   - casos_vt_historial: quién hizo qué y cuándo. «interno» = no se muestra a Back Office.
--   - catalogo_trabajos: listas vt_solicitud (8 tipos de solicitud de Back Office), vt_motivo (12 motivos de cancelación)
--     y vt_autorizacion (7 autorizaciones a brindar), las del prototipo.
--   - Permisos de la pantalla «Casos de visita técnica» por perfil:
--       Back Office (BO): ver y registrar solicitudes · Supervisor de escritorio (SESC): ver y gestionar casos
--       Líder técnico (LT): ver, ver los de todos y gestionar casos · Supervisor UM - LIMA (SUL): ver y atender casos
-- Tablas afectadas: casos_vt y casos_vt_historial (nuevas), catalogo_trabajos (27 filas y comentarios), perfil_permisos.
-- Requiere: 2026-12-24_01 (perfiles BO y SESC).
-- Cómo deshacerlo: reversion.sql (misma carpeta) o: php 07_SCRIPTS/migrar.php --revertir 2026-12-24_02_casos_de_visita_tecnica
-- Aplicar: respaldar antes (php 07_SCRIPTS/respaldar.php base antes-de-cambio) y luego php 07_SCRIPTS/migrar.php
--          En el hosting también se puede importar este archivo en phpMyAdmin (y anotar la carpeta en sgs_migracion).

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `casos_vt` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tipo` enum('Avería','Post venta','Back Office') NOT NULL COMMENT 'Tipo de VT',
  `registrado_por` int(11) NOT NULL COMMENT 'Usuario que registró el caso',
  `escritorio_id` int(11) DEFAULT NULL COMMENT 'Supervisor de escritorio a cargo; NULL = en la bandeja de escritorio',
  `departamento` varchar(100) NOT NULL COMMENT 'Ubicación del cliente, validada contra ubigeo (por ahora solo Lima)',
  `provincia` varchar(100) NOT NULL,
  `distrito` varchar(100) NOT NULL,
  `direccion` varchar(250) NOT NULL,
  `latitud` decimal(10,7) DEFAULT NULL COMMENT 'Coordenada del cliente (Avería y Post venta)',
  `longitud` decimal(10,7) DEFAULT NULL,
  `orden_id` varchar(20) DEFAULT NULL COMMENT 'Avería y Post venta: OrdenId de Phoenix',
  `tipo_trabajo` varchar(120) DEFAULT NULL,
  `ticket` varchar(60) DEFAULT NULL COMMENT 'Ticket cliente (Phoenix)',
  `partner` varchar(120) DEFAULT NULL,
  `cuadrilla` varchar(150) DEFAULT NULL,
  `detalle_cuadrilla` text DEFAULT NULL COMMENT 'Lo que reporta el técnico',
  `motivo_cancelacion` varchar(150) DEFAULT NULL COMMENT 'catalogo_trabajos, lista vt_motivo',
  `solicitante_nombre` varchar(120) DEFAULT NULL COMMENT 'Back Office: nombre de quien hace la solicitud (dato personal)',
  `solicitante_dni` char(8) DEFAULT NULL COMMENT 'Back Office: DNI de quien hace la solicitud (dato personal)',
  `es_cliente_win` tinyint(1) DEFAULT NULL COMMENT 'Back Office: 1 = es cliente WIN',
  `solicitud` varchar(150) DEFAULT NULL COMMENT 'Back Office: tipo de solicitud (catalogo_trabajos, lista vt_solicitud)',
  `detalle_solicitud` text DEFAULT NULL COMMENT 'Back Office: todo lo que indica el solicitante',
  `compete_win` enum('Sí','No','No determinado') DEFAULT NULL COMMENT 'Back Office: lo define escritorio',
  `estado_escritorio` varchar(60) DEFAULT NULL COMMENT 'Estado del supervisor de escritorio; NULL = Por revisar',
  `detalle_escritorio` text DEFAULT NULL,
  `fecha_visita` date DEFAULT NULL COMMENT 'Fecha programada de visita que da escritorio',
  `autorizacion` varchar(150) DEFAULT NULL COMMENT 'Autorización a brindar que da escritorio (lista vt_autorizacion)',
  `supervisor_id` int(11) DEFAULT NULL COMMENT 'Supervisor de campo a cargo: solo con «Derivado a supervisor de campo»',
  `asignado_en` datetime DEFAULT NULL,
  `estado_campo` varchar(60) DEFAULT NULL COMMENT 'Estado del supervisor de campo; NULL = Pendiente de atención',
  `detalle_campo` text DEFAULT NULL,
  `fecha_visita_campo` date DEFAULT NULL,
  `autorizacion_campo` varchar(150) DEFAULT NULL,
  `validacion_campo` enum('Por validar','Confirmado') DEFAULT NULL COMMENT 'Validación de escritorio o del líder técnico del estado de campo',
  `motivo_devolucion` text DEFAULT NULL COMMENT 'Último motivo con que escritorio devolvió el estado de campo',
  `validado_por` int(11) DEFAULT NULL,
  `validado_en` datetime DEFAULT NULL,
  `version` int(11) NOT NULL DEFAULT 1 COMMENT 'Sube con cada cambio: así no se pisa el cambio de otra persona',
  `fecha_registro` datetime NOT NULL DEFAULT current_timestamp() COMMENT 'Fecha de asignación: cuando se registró',
  `fecha_actualizacion` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_casos_vt_tipo_id` (`tipo`, `id`),
  KEY `idx_casos_vt_registrado_por` (`registrado_por`),
  KEY `idx_casos_vt_escritorio_id` (`escritorio_id`),
  KEY `idx_casos_vt_supervisor_id_estado_campo` (`supervisor_id`, `estado_campo`),
  KEY `idx_casos_vt_orden_id` (`orden_id`),
  KEY `idx_casos_vt_validado_por` (`validado_por`),
  CONSTRAINT `fk_casos_vt_registrado_por` FOREIGN KEY (`registrado_por`) REFERENCES `usuarios` (`id`),
  CONSTRAINT `fk_casos_vt_escritorio_id` FOREIGN KEY (`escritorio_id`) REFERENCES `usuarios` (`id`),
  CONSTRAINT `fk_casos_vt_supervisor_id` FOREIGN KEY (`supervisor_id`) REFERENCES `usuarios` (`id`),
  CONSTRAINT `fk_casos_vt_validado_por` FOREIGN KEY (`validado_por`) REFERENCES `usuarios` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Casos de visita técnica: Avería, Post venta y Back Office (2026-12-24, por ahora solo Lima)';

CREATE TABLE IF NOT EXISTS `casos_vt_historial` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `caso_id` int(11) NOT NULL,
  `usuario_id` int(11) NOT NULL,
  `accion` varchar(1000) NOT NULL COMMENT 'Qué hizo, en una frase',
  `interno` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = no se muestra a Back Office (estados de campo sin confirmar, devoluciones)',
  `fecha_registro` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_casos_vt_historial_caso_id` (`caso_id`, `id`),
  KEY `idx_casos_vt_historial_usuario_id` (`usuario_id`),
  CONSTRAINT `fk_casos_vt_historial_caso_id` FOREIGN KEY (`caso_id`) REFERENCES `casos_vt` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_casos_vt_historial_usuario_id` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Historial de cada caso de visita técnica: quién, qué y cuándo (2026-12-24)';

ALTER TABLE `catalogo_trabajos` MODIFY COLUMN `lista` varchar(30) NOT NULL COMMENT 'postventa | cierre_tecnico | vt_solicitud | vt_motivo | vt_autorizacion';

ALTER TABLE `catalogo_trabajos` COMMENT = 'Listas que se eligen en las pantallas: trabajos de Postventa, solución aplicada / cierre técnico y listas de Casos de visita técnica';

INSERT IGNORE INTO `catalogo_trabajos` (`lista`, `nombre`, `activo`, `orden`) VALUES ('vt_solicitud', 'Daño a la propiedad', 1, 1), ('vt_solicitud', 'Problemas con el técnico', 1, 2), ('vt_solicitud', 'Desacuerdo con la instalación', 1, 3), ('vt_solicitud', 'Instalación incompleta', 1, 4), ('vt_solicitud', 'Invasión espacio de un tercero', 1, 5), ('vt_solicitud', 'Problemas con el cableado', 1, 6), ('vt_solicitud', 'Problemas estéticos', 1, 7), ('vt_solicitud', 'Retiro de acometida', 1, 8);

INSERT IGNORE INTO `catalogo_trabajos` (`lista`, `nombre`, `activo`, `orden`) VALUES ('vt_motivo', 'Sin postes de apoyo', 1, 1), ('vt_motivo', 'Exceso de acometida', 1, 2), ('vt_motivo', 'Zona sin red externa', 1, 3), ('vt_motivo', 'Edificio sin red', 1, 4), ('vt_motivo', 'Ducto obstruido', 1, 5), ('vt_motivo', 'Municipalidad no permite tendido', 1, 6), ('vt_motivo', 'Incumplimiento DMS', 1, 7), ('vt_motivo', 'Zona peligrosa', 1, 8), ('vt_motivo', 'Sin facilidades casa cliente', 1, 9), ('vt_motivo', 'Caja CTO/NAP sin potencia', 1, 10), ('vt_motivo', 'Caja CTO/NAP saturada', 1, 11), ('vt_motivo', 'Caja CTO/NAP no habilitada', 1, 12);

INSERT IGNORE INTO `catalogo_trabajos` (`lista`, `nombre`, `activo`, `orden`) VALUES ('vt_autorizacion', 'Cruce de Av principal', 1, 1), ('vt_autorizacion', 'Uso de brazo extensor de otro operador', 1, 2), ('vt_autorizacion', 'Uso de diagonal', 1, 3), ('vt_autorizacion', 'Metraje mayor a los 300', 1, 4), ('vt_autorizacion', 'Poste de otro operador', 1, 5), ('vt_autorizacion', 'Poste de metal', 1, 6), ('vt_autorizacion', 'Poste de madera', 1, 7);

INSERT IGNORE INTO `perfil_permisos` (`perfil_id`, `permiso`) SELECT `id`, 'casos_vt.view' FROM `perfiles` WHERE `codigo` IN ('BO', 'SESC', 'LT', 'SUL');

INSERT IGNORE INTO `perfil_permisos` (`perfil_id`, `permiso`) SELECT `id`, 'casos_vt.solicitud' FROM `perfiles` WHERE `codigo` = 'BO';

INSERT IGNORE INTO `perfil_permisos` (`perfil_id`, `permiso`) SELECT `id`, 'casos_vt.gestionar' FROM `perfiles` WHERE `codigo` IN ('SESC', 'LT');

INSERT IGNORE INTO `perfil_permisos` (`perfil_id`, `permiso`) SELECT `id`, 'casos_vt.todos' FROM `perfiles` WHERE `codigo` = 'LT';

INSERT IGNORE INTO `perfil_permisos` (`perfil_id`, `permiso`) SELECT `id`, 'casos_vt.atender' FROM `perfiles` WHERE `codigo` = 'SUL';
