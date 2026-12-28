-- 04_DATABASE/02_CAMBIOS/2026-12-28_01_perfiles_que_puede_asignar_por_rango/cambio.sql
-- Fecha: 2026-12-28
-- Qué cambia y por qué (pedido del usuario: «el líder técnico va a poder crear usuarios en base a los que están abajo, por
-- ejemplo un supervisor de escritorio, un back office, un supervisor de última milla… pero no puede crear un usuario para
-- gerente, subgerente»). Regla: el de más rango asigna también lo que asignan los de abajo; nadie asigna perfiles de más
-- rango que el suyo (ya era así). Solo se agregan filas; no se quita nada de lo que ya tenía cada perfil.
--   - Líder técnico: también Back Office y Supervisor de escritorio (ya tenía Supervisor UM - LIMA, de SGI, de SGA y de partner).
--   - Subgerente: también lo que asignan el coordinador y el líder técnico que tiene a cargo: Supervisor de SGI, de SGA,
--     Supervisor UM - LIMA, Back Office y Supervisor de escritorio.
--   - Gerente general y Administrador: también los tres perfiles nuevos de Lima (Supervisor UM - LIMA, Back Office y
--     Supervisor de escritorio). El gerente no registra usuarios hoy (no tiene «Su equipo»); queda listo si se lo dan.
--   - El coordinador no cambia (asigna Jefe de operaciones, Gestor y Supervisor de partner).
-- Se marcan en Usuarios y perfiles → Perfiles → «Perfiles que puede asignar» (solo la cuenta principal los cambia).
-- Tablas afectadas: perfil_asignables (filas nuevas).
-- Cómo deshacerlo: reversion.sql (misma carpeta). En el hosting ninguna de estas filas existía antes (revisado el 2026-12-28).
-- Aplicar: en la PC, con migrar.php contra la base local; en el hosting, solo esta carpeta y anotarla en sgs_migracion.
-- Idempotente: INSERT IGNORE no duplica (la llave es perfil_id + asignable_id).

SET NAMES utf8mb4;

INSERT IGNORE INTO perfil_asignables (perfil_id, asignable_id) SELECT p.id, a.id FROM perfiles p JOIN perfiles a ON a.codigo IN ('BO', 'SESC') WHERE p.codigo = 'LT';

INSERT IGNORE INTO perfil_asignables (perfil_id, asignable_id) SELECT p.id, a.id FROM perfiles p JOIN perfiles a ON a.codigo IN ('SSGI', 'SSGA', 'SUL', 'BO', 'SESC') WHERE p.codigo = 'SUBG';

INSERT IGNORE INTO perfil_asignables (perfil_id, asignable_id) SELECT p.id, a.id FROM perfiles p JOIN perfiles a ON a.codigo IN ('SUL', 'BO', 'SESC') WHERE p.codigo IN ('GG', 'ADMIN');
