-- 04_DATABASE/02_CAMBIOS/2026-12-08_01_checklist_no_amerita/cambio.sql
-- Fecha: 2026-12-08
-- Qué cambia y por qué: nuevo estado «No amerita» en los criterios del checklist técnico, para implementos que el técnico no
-- necesita (p. ej. el que trabaja en moto no lleva escaleras, conos, barras, taladro ni extensión). No es falla ni genera observación.
-- Tablas afectadas: checklist_respuestas (estado).
-- Cómo deshacerlo: reversion.sql

ALTER TABLE `checklist_respuestas`
  MODIFY COLUMN `estado` ENUM('Bueno','Regular','Malo','No tiene','Sí','No','Para cambio','No revisado','Mal estado','No amerita') NOT NULL;
