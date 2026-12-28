-- 04_DATABASE/02_CAMBIOS/2026-12-24_01_perfiles_back_office_y_supervisor_de_escritorio/cambio.sql
-- Fecha: 2026-12-24
-- Qué cambia y por qué (pedido del usuario, primer paso de «Casos de visita técnica»):
--   Se crean dos perfiles nuevos, SIN pantallas por ahora (sin filas en perfil_permisos: el usuario pidió no asignarles
--   ninguna ventana todavía):
--   - «Back Office» (BO): registrará las solicitudes de visita técnica de Back Office y consultará su avance.
--   - «Supervisor de escritorio» (SESC): registrará, asignará y validará los casos de visita técnica.
--   Los dos con «¿Qué datos puede ver?» = «Sus zonas a cargo» (tipo base Coordinador, alcance zonas): ven sus zonas y su
--   área, no registran turno y no reciben los avisos de pendientes, que son solo para el tipo Supervisor. Se puede cambiar
--   en Usuarios y roles → Perfiles.
--   Sin «perfiles que puede asignar» ni quién los asigne: por ahora solo los asigna el administrador general.
-- Tablas afectadas: perfiles (2 filas nuevas).
-- Cómo deshacerlo: reversion.sql (misma carpeta) o: php 07_SCRIPTS/migrar.php --revertir 2026-12-24_01_perfiles_back_office_y_supervisor_de_escritorio
-- Aplicar: respaldar antes (php 07_SCRIPTS/respaldar.php base antes-de-cambio) y luego php 07_SCRIPTS/migrar.php
--          En el hosting también se puede importar este archivo en phpMyAdmin (y anotar la carpeta en sgs_migracion).
-- Idempotente: INSERT IGNORE no duplica (nombre y código son únicos en perfiles).

SET NAMES utf8mb4;

INSERT IGNORE INTO perfiles (nombre, codigo, descripcion, rol_base, alcance) VALUES ('Back Office', 'BO', 'Registra las solicitudes de visita técnica de Back Office y consulta su avance.', 'Coordinador', 'zonas');

INSERT IGNORE INTO perfiles (nombre, codigo, descripcion, rol_base, alcance) VALUES ('Supervisor de escritorio', 'SESC', 'Registra, asigna y valida los casos de visita técnica.', 'Coordinador', 'zonas');
