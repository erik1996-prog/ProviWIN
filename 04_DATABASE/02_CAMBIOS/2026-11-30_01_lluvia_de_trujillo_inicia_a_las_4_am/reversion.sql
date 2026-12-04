-- Reversión de 2026-11-30_01: no hay copia de la hora de inicio que tenía antes (la avisó un supervisor).
-- Para deshacerlo, poner a mano la hora original:
-- UPDATE lluvias_zona SET inicio = '2026-11-30 HH:MM:00' WHERE departamento = 'LA LIBERTAD' AND DATE(inicio) = '2026-11-30';
SELECT 'Sin reversión automática: ver el comentario de este archivo' AS aviso;
