-- 04_DATABASE/02_CAMBIOS/2026-12-30_03_permiso_borrar_casos_vt/cambio.sql
-- Fecha: 2026-12-30
-- Qué cambia y por qué (pedido del usuario: «quiero que el perfil del líder técnico y de los supervisores de escritorio puedan
-- borrar los casos de repente mal subidos. Que tengan la opción de borrarlos»):
--   - Da el permiso nuevo «Casos de visita técnica → Borrar casos» (casos_vt.delete) a los perfiles Líder técnico (código LT) y
--     Supervisor de escritorio (código SESC). Con él, en la ventana de un caso que ven sale «Borrar caso»: pide el motivo, borra
--     el caso con su historial, avisa a quien lo registró y a los supervisores a cargo y deja una copia en el registro de auditoría.
--   - El permiso ya está en el catálogo (Auth::PERM_CASOS_VT_DELETE): el administrador lo puede dar o quitar a cualquier perfil en
--     Usuarios y perfiles → Perfiles. Solo se da a los perfiles que ya ven Casos VT (pide «Ver»).
-- Tablas afectadas: perfil_permisos (hasta 2 filas).
-- Cómo deshacerlo: reversion.sql (misma carpeta) o: php 07_SCRIPTS/migrar.php --revertir 2026-12-30_03_permiso_borrar_casos_vt
-- Aplicar: en la PC, con migrar.php contra la base local; en el hosting, solo esta carpeta y anotarla en sgs_migracion.
-- Idempotente: INSERT IGNORE no duplica (perfil_permisos tiene llave compuesta perfil_id + permiso).

SET NAMES utf8mb4;

INSERT IGNORE INTO perfil_permisos (perfil_id, permiso)
SELECT p.id, 'casos_vt.delete' FROM perfiles p
WHERE p.codigo IN ('LT', 'SESC') AND EXISTS (SELECT 1 FROM perfil_permisos v WHERE v.perfil_id = p.id AND v.permiso = 'casos_vt.view');
