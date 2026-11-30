-- 2026-11-25_02_perfil_supervisor_um_pasa_a_supervisor_um_provincia
-- Pedido del usuario: el perfil «Supervisor UM» pasa a llamarse «Supervisor UM - Provincia», para distinguirlo de
-- «Supervisor UM - LIMA». Solo cambia el nombre visible: el perfil, sus permisos y los usuarios que lo tienen siguen igual.
-- Tablas afectadas: perfiles (1 fila).
-- Cómo deshacerlo: reversion.sql (misma carpeta).
UPDATE perfiles SET nombre = 'Supervisor UM - Provincia' WHERE nombre = 'Supervisor UM';
