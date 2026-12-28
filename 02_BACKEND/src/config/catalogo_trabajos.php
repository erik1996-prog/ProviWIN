<?php
// 02_BACKEND/src/config/catalogo_trabajos.php - Listas de trabajos desde la base (2026-11-25, pedido del usuario: «que la base de
// datos alimente las funciones que las requieran»). Única fuente: la tabla catalogo_trabajos (cambio 2026-11-25_01).
//   · postventa:       «Trabajo programado» de Postventa.
//   · cierre_tecnico:  «Solución aplicada / cierre técnico» de Avería, Reiterada y Garantía.
//   · vt_solicitud, vt_motivo y vt_autorizacion (2026-12-24, Casos VT): tipos de solicitud de Back Office, motivos de cancelación
//     y autorizaciones a brindar. Los lee config/casos_vt.php, no esta función.
// Se administran en la tabla (agregar, cambiar el nombre, activo = 0 para quitarla, orden). Las supervisiones guardadas no cambian.
// Liviano: una sola consulta indexada por petición (caché static); la pantalla las recibe con sus datos (SGS_SUPERVISION).

const SGS_LISTAS_TRABAJOS = ['postventa', 'cierre_tecnico'];

/** Opciones activas de cada lista, en su orden: ['postventa' => [...], 'cierre_tecnico' => [...]]. */
function sgsCatalogoTrabajos(PDO $pdo): array {
    static $listas = null;
    if ($listas !== null) return $listas;
    $listas = array_fill_keys(SGS_LISTAS_TRABAJOS, []);
    $st = $pdo->query('SELECT lista, nombre FROM catalogo_trabajos WHERE activo = 1 ORDER BY lista, orden, nombre');
    foreach ($st as $f) if (isset($listas[$f['lista']])) $listas[$f['lista']][] = (string)$f['nombre'];
    return $listas;
}
