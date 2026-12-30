-- 04_DATABASE/02_CAMBIOS/2026-12-29_03_estado_de_phoenix_por_ticket_en_casos_vt/reversion.sql
-- Deshace el cambio del 2026-12-29: quita de casos_vt las 6 columnas del estado de Phoenix (se pierde lo último consultado; Phoenix
-- lo sigue teniendo).
-- ORDEN: primero volver a subir el código anterior (el nuevo lee estas columnas) y recién después correr esto.
-- Ejecutar con: php 07_SCRIPTS/migrar.php --revertir 2026-12-29_03_estado_de_phoenix_por_ticket_en_casos_vt

ALTER TABLE casos_vt DROP COLUMN IF EXISTS phoenix_intento;

ALTER TABLE casos_vt DROP COLUMN IF EXISTS phoenix_revisado;

ALTER TABLE casos_vt DROP COLUMN IF EXISTS phoenix_ordenes;

ALTER TABLE casos_vt DROP COLUMN IF EXISTS phoenix_desde;

ALTER TABLE casos_vt DROP COLUMN IF EXISTS phoenix_estado;

ALTER TABLE casos_vt DROP COLUMN IF EXISTS phoenix_orden;
