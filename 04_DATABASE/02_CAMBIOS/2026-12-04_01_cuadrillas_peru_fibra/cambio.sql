-- 2026-12-04_01_cuadrillas_peru_fibra
-- Pedido del usuario: cargar a mano las 10 cuadrillas (T1) de Perú Fibra (operadora empresa_id = 3), zona Lima.
-- Cada una indica su partner (por nombre) y su operadora. Son técnicos líderes (tipo_tecnico = 1).
-- DEPENDE de 2026-12-03_02 (la columna tecnicos.empresa_id debe existir). Aplicar DESPUÉS de ese cambio.
-- INSERT IGNORE: si alguna ya existe (uq_tecnicos_nombre_tecnico) no se duplica. El DNI queda vacío (la imagen no lo trae).
-- Cómo deshacerlo: reversion.sql.
INSERT IGNORE INTO `tecnicos`
  (`nombre_tecnico`, `dni`, `tipo_tecnico`, `estado_operativo`, `partner_id`, `empresa_id`, `provincia`, `departamento`, `fecha_registro`)
VALUES
  ('K 26 EJAS SGI JOHAN ANTONIO MEJIAS MEJIAS', NULL, 1, 'Habilitado', (SELECT id FROM partners WHERE UPPER(nombre_partner) = 'EJAS' AND estado = 1 ORDER BY id LIMIT 1), 3, 'LIMA', 'LIMA', NOW()),
  ('K 5 COMFICA SGI WINSTON JHONATAN RUIZ APAZA', NULL, 1, 'Habilitado', (SELECT id FROM partners WHERE UPPER(nombre_partner) = 'COMFICA' AND estado = 1 ORDER BY id LIMIT 1), 3, 'LIMA', 'LIMA', NOW()),
  ('K 2 CESPEDES SGA YOFRE DAVID AGUIN MONTOYA', NULL, 1, 'Habilitado', (SELECT id FROM partners WHERE UPPER(nombre_partner) = 'CESPEDES' AND estado = 1 ORDER BY id LIMIT 1), 3, 'LIMA', 'LIMA', NOW()),
  ('K 16 TLI SGA ANTHONY JOHN ADARMES DIAZ', NULL, 1, 'Habilitado', (SELECT id FROM partners WHERE UPPER(nombre_partner) = 'TLI' AND estado = 1 ORDER BY id LIMIT 1), 3, 'LIMA', 'LIMA', NOW()),
  ('K 4 EJAS SGI JHON JHAMPIER PAUCAR NAZAR', NULL, 1, 'Habilitado', (SELECT id FROM partners WHERE UPPER(nombre_partner) = 'EJAS' AND estado = 1 ORDER BY id LIMIT 1), 3, 'LIMA', 'LIMA', NOW()),
  ('K 15 DIGETEL SGA ELMER DE LA CRUZ CCANTO', NULL, 1, 'Habilitado', (SELECT id FROM partners WHERE UPPER(nombre_partner) = 'DIGETEL' AND estado = 1 ORDER BY id LIMIT 1), 3, 'LIMA', 'LIMA', NOW()),
  ('K 29 TLI SGA ROGER CAÑA MAMANI', NULL, 1, 'Habilitado', (SELECT id FROM partners WHERE UPPER(nombre_partner) = 'TLI' AND estado = 1 ORDER BY id LIMIT 1), 3, 'LIMA', 'LIMA', NOW()),
  ('K 27 TLI SGA ROBINSON MIGUEL VIDAL ALBORNOZ', NULL, 1, 'Habilitado', (SELECT id FROM partners WHERE UPPER(nombre_partner) = 'TLI' AND estado = 1 ORDER BY id LIMIT 1), 3, 'LIMA', 'LIMA', NOW()),
  ('K 7 AVANTEL ELISBITH MACEDO ESCUDERO', NULL, 1, 'Habilitado', (SELECT id FROM partners WHERE UPPER(nombre_partner) = 'AVANTEL' AND estado = 1 ORDER BY id LIMIT 1), 3, 'LIMA', 'LIMA', NOW()),
  ('K 28 DIGETEL SGI GUSTAVO CALONGOS AIRA', NULL, 1, 'Habilitado', (SELECT id FROM partners WHERE UPPER(nombre_partner) = 'DIGETEL' AND estado = 1 ORDER BY id LIMIT 1), 3, 'LIMA', 'LIMA', NOW());
