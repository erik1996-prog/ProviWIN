-- 04_DATABASE/02_CAMBIOS/2026-12-28_01_perfiles_que_puede_asignar_por_rango/reversion.sql
-- Deshace cambio.sql: quita solo las filas que ese cambio agregó a perfil_asignables.
-- Ojo: si alguna ya existía antes en otra base, también se quita (en el hosting ninguna existía el 2026-12-28).

SET NAMES utf8mb4;

DELETE pa FROM perfil_asignables pa JOIN perfiles p ON p.id = pa.perfil_id JOIN perfiles a ON a.id = pa.asignable_id WHERE p.codigo = 'LT' AND a.codigo IN ('BO', 'SESC');

DELETE pa FROM perfil_asignables pa JOIN perfiles p ON p.id = pa.perfil_id JOIN perfiles a ON a.id = pa.asignable_id WHERE p.codigo = 'SUBG' AND a.codigo IN ('SSGI', 'SSGA', 'SUL', 'BO', 'SESC');

DELETE pa FROM perfil_asignables pa JOIN perfiles p ON p.id = pa.perfil_id JOIN perfiles a ON a.id = pa.asignable_id WHERE p.codigo IN ('GG', 'ADMIN') AND a.codigo IN ('SUL', 'BO', 'SESC');
