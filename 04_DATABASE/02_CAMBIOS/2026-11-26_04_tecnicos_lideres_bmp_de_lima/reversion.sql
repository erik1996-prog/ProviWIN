-- Reversión de 2026-11-26_04_tecnicos_lideres_bmp_de_lima: quita esos 13 técnicos si aún no tienen supervisiones.
DELETE t FROM tecnicos t JOIN partners p ON p.id = t.partner_id AND UPPER(TRIM(p.nombre_partner)) = 'BMP'
WHERE t.nombre_tecnico LIKE 'K % BMP %' AND NOT EXISTS (SELECT 1 FROM supervisiones s WHERE s.tecnico1_id = t.id);
