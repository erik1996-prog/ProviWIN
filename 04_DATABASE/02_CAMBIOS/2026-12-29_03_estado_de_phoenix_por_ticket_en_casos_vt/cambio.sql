-- 04_DATABASE/02_CAMBIOS/2026-12-29_03_estado_de_phoenix_por_ticket_en_casos_vt/cambio.sql
-- Fecha: 2026-12-29
-- Qué cambia y por qué (pedido del usuario: «implementa el estado de los tickets, de las órdenes que tienen ticket… que actualice cada
-- hora… cuando buscas ese ticket vas a encontrar muchas órdenes: tiene que irse a la última orden para validar el estado, si está
-- iniciado, finalizado, cancelado, anulado»):
--   Cada caso VT con ticket (Avería y Post venta) guarda el estado de Phoenix de la última orden de su ticket (la de número más alto),
--   desde cuándo lo tiene, cuántas órdenes tiene el ticket, cuándo se consultó y el último intento. Lo consulta el sistema por el
--   flujo «Reportes Phoenix» de n8n (acción por_tickets): cada 10 minutos como mucho, de a 4 tickets, después de mandar una pantalla
--   (cada caso abierto se revisa más o menos cada hora); al registrar o cambiar el ticket; y con «Actualizar» en el caso. No cambia
--   la versión del caso (no choca con quien lo está editando).
-- Tablas afectadas: casos_vt (6 columnas nuevas, vacías hasta la primera consulta).
-- Cómo deshacerlo: reversion.sql (misma carpeta), DESPUÉS de volver a subir el código anterior (el código nuevo lee estas columnas).
-- Aplicar: en la PC, con migrar.php contra la base local; en el hosting, solo esta carpeta y anotarla en sgs_migracion.
-- Idempotente: ADD COLUMN IF NOT EXISTS.

SET NAMES utf8mb4;

ALTER TABLE casos_vt ADD COLUMN IF NOT EXISTS phoenix_orden varchar(20) NULL COMMENT 'Última orden del ticket en Phoenix (la de número más alto)' AFTER ticket;

ALTER TABLE casos_vt ADD COLUMN IF NOT EXISTS phoenix_estado varchar(60) NULL COMMENT 'Estado de esa orden en Phoenix (Agendada, Iniciada, Finalizada, Cancelada, Anulada…)' AFTER phoenix_orden;

ALTER TABLE casos_vt ADD COLUMN IF NOT EXISTS phoenix_desde datetime NULL COMMENT 'Desde cuándo tiene ese estado, según el historial de Phoenix' AFTER phoenix_estado;

ALTER TABLE casos_vt ADD COLUMN IF NOT EXISTS phoenix_ordenes smallint(6) NULL COMMENT 'Cuántas órdenes tiene el ticket en Phoenix (0 = no está en Phoenix)' AFTER phoenix_desde;

ALTER TABLE casos_vt ADD COLUMN IF NOT EXISTS phoenix_revisado datetime NULL COMMENT 'Última consulta a Phoenix (vacío = aún no se consulta)' AFTER phoenix_ordenes;

ALTER TABLE casos_vt ADD COLUMN IF NOT EXISTS phoenix_intento datetime NULL COMMENT 'Último intento de consulta, aunque Phoenix no respondiera: ordena la vuelta para que ningún ticket la trabe' AFTER phoenix_revisado;
