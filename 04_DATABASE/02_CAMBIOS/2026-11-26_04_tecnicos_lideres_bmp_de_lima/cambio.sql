-- 2026-11-26_04_tecnicos_lideres_bmp_de_lima
-- Pedido del usuario (2026-11-26): 13 técnicos líderes (T1) del partner BMP, zona LIMA, sin DNI (se completa después).
-- INSERT IGNORE: no duplica si ya existen (el nombre del técnico es único). Si no existe el partner BMP, no inserta nada.
-- Tablas afectadas: tecnicos (solo datos). Cómo deshacerlo: reversion.sql (misma carpeta).
INSERT IGNORE INTO tecnicos (nombre_tecnico, tipo_tecnico, estado_operativo, partner_id, provincia, departamento, fecha_registro)
SELECT t.nombre, 1, 'Habilitado', p.id, 'LIMA', 'LIMA', NOW()
FROM (
              SELECT 'K 1 TRASLADO BMP MARCOS CUELLAR CAMPOS' AS nombre
    UNION ALL SELECT 'K 10 TRASLADO BMP LUIS BRAYAN CORRALES QUISPE'
    UNION ALL SELECT 'K 11 TRASLADO BMP JORGE EDUARDO CARDENAS ESPINO'
    UNION ALL SELECT 'K 12 TRASLADO BMP D''ALESSANDRO AGUILAR LEZAMA'
    UNION ALL SELECT 'K 14 TRASLADO BMP FERNANDO CAISAHUANA ARCE'
    UNION ALL SELECT 'K 2 TRASLADO BMP NOE FUT LUGO CORDOVA'
    UNION ALL SELECT 'K 4 MOTOWIN POSTVENTA BMP ALDAIR GARCIA SUMARAN'
    UNION ALL SELECT 'K 4 TRASLADO BMP RENATO MOISES ESPINOZA ARMAS'
    UNION ALL SELECT 'K 5 TRASLADO BMP JONATHAN DAVID CAMACARO MARTINEZ'
    UNION ALL SELECT 'K 6 TRASLADO BMP DAVID AYAYPOMA CHAVEZ'
    UNION ALL SELECT 'K 7 TRASLADO BMP HANS ROBERT TIRADO CASTRO'
    UNION ALL SELECT 'K 8 TRASLADO BMP NEISER MARINO TUESTA RAMOS'
    UNION ALL SELECT 'K 9 TRASLADO BMP RUSVEL FRANCISCO CABANA HAITA'
) t
JOIN partners p ON UPPER(TRIM(p.nombre_partner)) = 'BMP';
