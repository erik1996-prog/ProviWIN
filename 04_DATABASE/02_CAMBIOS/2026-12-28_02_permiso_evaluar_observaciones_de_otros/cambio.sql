-- 04_DATABASE/02_CAMBIOS/2026-12-28_02_permiso_evaluar_observaciones_de_otros/cambio.sql
-- Fecha: 2026-12-28
-- Qué cambia y por qué (pedido del usuario: «los permisos tienen que estar ligados a todo tipo de ventana y opciones, y yo
-- pueda activarlos según el perfil»). En Observaciones, aprobar o rechazar el levantamiento del partner en una observación
-- ajena se permitía a cualquier usuario de tipo Gerente o Coordinador, sin permiso que se pudiera quitar. Ahora pide el
-- permiso nuevo «Evaluar de otros» (observation.evaluate) u «Observaciones de otros» (observation.manage).
-- Para que nadie pierda lo que hacía, lo reciben los perfiles de tipo Gerente y Coordinador que ven Observaciones (en el
-- hosting: Gerente general, Subgerente, Coordinador y Líder técnico). El Administrador lo tiene sin marcarlo.
-- Se puede quitar en Usuarios y perfiles → Perfiles → Permisos → Observaciones → «Evaluar de otros».
-- Tablas afectadas: perfil_permisos (filas nuevas).
-- Cómo deshacerlo: reversion.sql (misma carpeta).
-- Idempotente: INSERT IGNORE no duplica (la llave es perfil_id + permiso).

SET NAMES utf8mb4;

INSERT IGNORE INTO perfil_permisos (perfil_id, permiso) SELECT p.id, 'observation.evaluate' FROM perfiles p WHERE p.rol_base IN ('Gerente', 'Coordinador') AND EXISTS (SELECT 1 FROM perfil_permisos pp WHERE pp.perfil_id = p.id AND pp.permiso = 'observation.view');
