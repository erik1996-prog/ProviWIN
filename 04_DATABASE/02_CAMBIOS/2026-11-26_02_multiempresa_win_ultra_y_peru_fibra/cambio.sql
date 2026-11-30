-- 2026-11-26_02_multiempresa_win_ultra_y_peru_fibra
-- Pedido del usuario: el sistema supervisa a varias empresas (WIN, Ultra y Perú Fibra).
--   Empresa → contratas (partners) → técnicos. Una contrata puede trabajar para varias empresas (muchos a muchos).
--   A cada usuario se le marcan las empresas que puede supervisar (por defecto, WIN).
--   Cada supervisión guarda su empresa (las existentes quedan como WIN).
-- Tablas afectadas: empresas, partner_empresas, usuario_empresas (nuevas); supervisiones (columna empresa_id + índice + FK).
-- Cómo deshacerlo: reversion.sql (misma carpeta).

CREATE TABLE IF NOT EXISTS `empresas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(60) NOT NULL,
  `estado` tinyint(1) NOT NULL DEFAULT 1,
  `orden` tinyint(3) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_empresas_nombre` (`nombre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Empresas que se supervisan (WIN, Ultra, Perú Fibra); WIN = 1';

INSERT IGNORE INTO `empresas` (`id`, `nombre`, `orden`) VALUES (1, 'WIN', 1), (2, 'Ultra', 2), (3, 'Perú Fibra', 3);

CREATE TABLE IF NOT EXISTS `partner_empresas` (
  `partner_id` int(11) NOT NULL,
  `empresa_id` int(11) NOT NULL,
  PRIMARY KEY (`partner_id`, `empresa_id`),
  KEY `idx_partner_empresas_empresa_id` (`empresa_id`),
  CONSTRAINT `fk_partner_empresas_partner_id` FOREIGN KEY (`partner_id`) REFERENCES `partners` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_partner_empresas_empresa_id` FOREIGN KEY (`empresa_id`) REFERENCES `empresas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Empresas para las que trabaja cada contrata (muchos a muchos)';

INSERT IGNORE INTO `partner_empresas` (`partner_id`, `empresa_id`) SELECT `id`, 1 FROM `partners`;

CREATE TABLE IF NOT EXISTS `usuario_empresas` (
  `usuario_id` int(11) NOT NULL,
  `empresa_id` int(11) NOT NULL,
  PRIMARY KEY (`usuario_id`, `empresa_id`),
  KEY `idx_usuario_empresas_empresa_id` (`empresa_id`),
  CONSTRAINT `fk_usuario_empresas_usuario_id` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_usuario_empresas_empresa_id` FOREIGN KEY (`empresa_id`) REFERENCES `empresas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Empresas que puede supervisar cada usuario (por defecto WIN)';

INSERT IGNORE INTO `usuario_empresas` (`usuario_id`, `empresa_id`) SELECT `id`, 1 FROM `usuarios`;

ALTER TABLE `supervisiones`
  ADD COLUMN IF NOT EXISTS `empresa_id` int(11) NOT NULL DEFAULT 1 AFTER `partner_id`,
  ADD INDEX IF NOT EXISTS `idx_supervisiones_empresa_id` (`empresa_id`);

ALTER TABLE `supervisiones`
  ADD CONSTRAINT `fk_supervisiones_empresa_id` FOREIGN KEY IF NOT EXISTS (`empresa_id`) REFERENCES `empresas` (`id`);
