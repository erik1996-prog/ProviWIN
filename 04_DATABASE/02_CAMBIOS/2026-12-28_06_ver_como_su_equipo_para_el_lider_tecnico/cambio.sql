-- 04_DATABASE/02_CAMBIOS/2026-12-28_06_ver_como_su_equipo_para_el_lider_tecnico/cambio.sql
-- Fecha: 2026-12-28
-- Qué cambia y por qué (pedido del usuario: «el líder técnico quiere también ver, así como yo veo… modo vista de algunos usuarios»):
--   permiso nuevo «Ver como su equipo» (users.ver_como) para el perfil Líder técnico (LT). Con él ve el sistema como uno de su
--   equipo (la regla de «Su equipo»: perfiles que puede asignar, sus zonas y su área), solo para mirar y con registro. Nunca como
--   administradores, gerentes ni otros líderes. La cuenta principal ve como cualquiera sin marcarlo; los demás administradores no
--   lo tienen (Auth::PERMISOS_EXPLICITOS).
-- Tablas afectadas: perfil_permisos (solo se agrega una fila, si el perfil LT existe y tiene «Su equipo»).
-- Cómo deshacerlo: reversion.sql (misma carpeta).
-- Aplicar: respaldar antes y aplicar solo esta carpeta (en el hosting: aplicar_carpetas.php, nunca migrar.php).

INSERT IGNORE INTO perfil_permisos (perfil_id, permiso) SELECT p.id, 'users.ver_como' FROM perfiles p WHERE p.codigo = 'LT' AND EXISTS (SELECT 1 FROM perfil_permisos t WHERE t.perfil_id = p.id AND t.permiso = 'users.team');
