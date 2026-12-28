-- 04_DATABASE/02_CAMBIOS/2026-12-28_04_ubicacion_en_turno_y_mapa_de_supervisores_para_escritorio/cambio.sql
-- Fecha: 2026-12-28
-- Qué cambia y por qué (pedido del usuario: «ver qué supervisores están en una supervisión y en qué zona están… un mapa…
--   en qué estado está… y que salga su foto… que ellos tengan siempre el GPS activo»):
--   1. asistencia_supervisores guarda la ÚLTIMA ubicación del día que envía el celular del supervisor de campo de Casos VT
--      mientras está en turno y tiene el SGS abierto (cada 3 minutos). No se guarda el recorrido: cada envío reemplaza al anterior.
--   2. Permiso nuevo «Mapa de supervisores» (casos_vt.mapa, pide «Gestionar casos»): se da a los perfiles que ya gestionan casos
--      (Supervisor de escritorio y Líder técnico), que son los que usan el tablero de supervisores.
-- Tablas afectadas: asistencia_supervisores (4 columnas nuevas, vacías), perfil_permisos (filas nuevas).
-- Cómo deshacerlo: reversion.sql (misma carpeta).
-- Aplicar: en el hosting, solo esta carpeta (sin migrar.php) y anotarla en sgs_migracion. Primero la base y después el código.
-- Idempotente: ADD COLUMN IF NOT EXISTS e INSERT IGNORE.

SET NAMES utf8mb4;

ALTER TABLE asistencia_supervisores ADD COLUMN IF NOT EXISTS latitud_actual varchar(50) DEFAULT NULL COMMENT 'Última ubicación del día enviada por el celular en turno (mapa de escritorio)' AFTER longitud_fin;
ALTER TABLE asistencia_supervisores ADD COLUMN IF NOT EXISTS longitud_actual varchar(50) DEFAULT NULL COMMENT 'Última ubicación del día enviada por el celular en turno (mapa de escritorio)' AFTER latitud_actual;
ALTER TABLE asistencia_supervisores ADD COLUMN IF NOT EXISTS precision_actual smallint(5) unsigned DEFAULT NULL COMMENT 'Precisión en metros de esa ubicación' AFTER longitud_actual;
ALTER TABLE asistencia_supervisores ADD COLUMN IF NOT EXISTS ubicacion_actualizada datetime DEFAULT NULL COMMENT 'Cuándo llegó esa ubicación' AFTER precision_actual;
INSERT IGNORE INTO perfil_permisos (perfil_id, permiso) SELECT perfil_id, 'casos_vt.mapa' FROM perfil_permisos WHERE permiso = 'casos_vt.gestionar';
