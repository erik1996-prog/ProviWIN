-- Reversión de 2026-11-25_01_catalogo_de_trabajos_postventa_y_cierre_tecnico: vuelve a dejar las listas solo en el programa.
-- Antes de revertir, restaurar supervision_lista.js de la versión v2026-11-25 (o anterior), que aún las tiene escritas.
DROP TABLE IF EXISTS `catalogo_trabajos`;
