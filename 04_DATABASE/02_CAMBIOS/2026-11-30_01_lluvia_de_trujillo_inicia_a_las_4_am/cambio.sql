-- 2026-11-30_01_lluvia_de_trujillo_inicia_a_las_4_am
-- Pedido del usuario (2026-11-30): la lluvia de hoy en Trujillo (zona LA LIBERTAD) empezó a las 04:00 de la mañana.
-- Corrección de datos: solo cambia la hora de inicio del registro de lluvia del 2026-11-30 de LA LIBERTAD.
-- Tablas afectadas: lluvias_zona (solo datos).
-- Cómo deshacerlo: reversion.sql (misma carpeta).
UPDATE lluvias_zona
SET inicio = '2026-11-30 04:00:00'
WHERE departamento = 'LA LIBERTAD' AND DATE(inicio) = '2026-11-30';
