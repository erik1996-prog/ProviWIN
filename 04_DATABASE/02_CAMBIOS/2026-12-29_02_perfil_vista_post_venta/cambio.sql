-- 04_DATABASE/02_CAMBIOS/2026-12-29_02_perfil_vista_post_venta/cambio.sql
-- Fecha: 2026-12-29
-- Qué cambia y por qué (pedido del usuario: «crea un perfil nuevo, vista postventa o algo así, porque van a crear un usuario que
-- solo va a tener vista de los casos que son exclusivamente de postventa, para ver cómo va el proceso, en qué estado va»):
--   - Perfil nuevo «Vista Post venta» (código VPV): en Casos VT ve todos los casos de Post venta de sus zonas (estado de escritorio
--     y de campo, quién lo atiende, desde cuándo y su historial) sin registrar ni cambiar nada. No ve Avería ni Back Office.
--     Tipo base Coordinador y «Sus zonas a cargo» (como se crearon Back Office y Supervisor de escritorio): no registra turno ni
--     recibe los avisos de pendientes. Se puede cambiar en Usuarios y perfiles → Perfiles.
--   - Sus permisos: «Casos de visita técnica → Ver» y el permiso nuevo «Ver Post venta» (casos_vt.postventa).
--   - Lo pueden asignar los mismos que asignan Back Office y Supervisor de escritorio: Líder técnico, Subgerente, Gerente general
--     y Administrador (regla de 2026-12-28: cada uno asigna los perfiles de abajo).
-- Tablas afectadas: perfiles (1 fila), perfil_permisos (2 filas), perfil_asignables (hasta 4 filas).
-- Cómo deshacerlo: reversion.sql (misma carpeta) o: php 07_SCRIPTS/migrar.php --revertir 2026-12-29_02_perfil_vista_post_venta
-- Aplicar: en la PC, con migrar.php contra la base local; en el hosting, solo esta carpeta y anotarla en sgs_migracion.
-- Idempotente: INSERT IGNORE no duplica (nombre y código son únicos en perfiles; las otras dos tablas tienen llave compuesta).

SET NAMES utf8mb4;

INSERT IGNORE INTO perfiles (nombre, codigo, descripcion, rol_base, alcance) VALUES ('Vista Post venta', 'VPV', 'Solo mira los casos de visita técnica de Post venta: su estado y su avance, sin cambiarlos.', 'Coordinador', 'zonas');

INSERT IGNORE INTO perfil_permisos (perfil_id, permiso) SELECT id, 'casos_vt.view' FROM perfiles WHERE codigo = 'VPV';

INSERT IGNORE INTO perfil_permisos (perfil_id, permiso) SELECT id, 'casos_vt.postventa' FROM perfiles WHERE codigo = 'VPV';

INSERT IGNORE INTO perfil_asignables (perfil_id, asignable_id) SELECT p.id, a.id FROM perfiles p JOIN perfiles a ON a.codigo = 'VPV' WHERE p.codigo IN ('LT', 'SUBG', 'GG', 'ADMIN');
