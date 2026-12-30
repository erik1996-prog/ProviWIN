-- 04_DATABASE/02_CAMBIOS/2026-12-30_01_anotar_seis_cambios_ya_aplicados/cambio.sql
-- Fecha: 2026-12-30
-- Qué cambia y por qué: auditoría del 2026-12-30. Estos seis cambios ya están aplicados en el hosting (revisado uno por uno:
-- columna, índice y llave de tecnicos.empresa_id; 8 cuadrillas de Perú Fibra; usuarios.dni de 11 sin obligar; «No amerita» en el
-- checklist; tabla checklist_vigente; el permiso de cobertura se aplicó y se quitó del todo el 2026-12-23), pero no figuran en
-- sgs_migracion: si alguien corriera migrar.php los intentaría aplicar otra vez. Solo los anota; no cambia nada más.
-- Tablas afectadas: sgs_migracion
-- Cómo deshacerlo: reversion.sql (misma carpeta) o: php 07_SCRIPTS/migrar.php --revertir 2026-12-30_01_anotar_seis_cambios_ya_aplicados

INSERT IGNORE INTO sgs_migracion (archivo) VALUES
  ('2026-12-03_02_operadora_en_cuadrillas'),
  ('2026-12-04_01_cuadrillas_peru_fibra'),
  ('2026-12-07_01_cuenta_de_partner_en_usuarios'),
  ('2026-12-08_01_checklist_no_amerita'),
  ('2026-12-12_01_permiso_validar_cobertura'),
  ('2026-12-17_01_checklist_vigente_por_cuadrilla');
