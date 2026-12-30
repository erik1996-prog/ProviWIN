<?php
// 03_FRONTEND/src/layouts/sidebar.php - Menú lateral de SGS en dos niveles (2026-12-30, pedido del usuario: "más espacio"
// y "más formal", sin cambiar los colores de la empresa): barra naranja angosta con las secciones y panel blanco con las
// pantallas de la sección. Al pasar el mouse por una sección el panel la muestra y con un clic queda fijo con ella (pedido
// del usuario, 2026-12-30). El buscador y la cuenta (Mi información, Instalar app y Cerrar sesión) están en la barra superior
// (layouts/topbar.php). Estilos: sección 89 de sgs-theme.css · programa: assets/js/sgs-menu.js.
// Solo para la web: la app Android oculta #sidebar y arma su propio menú leyendo los grupos .sgs-menu-group del panel
// (title de .sgs-menu-toggle y cada li > a[href] con su ícono, WebSgs.kt): esas marcas y su orden no cambian.
$user = Auth::getLoggedInUser();
$currentPage = $_GET['page'] ?? 'supervision_lista';
$rol = $user['rol'] ?? '';

$isPartnerMenu = $rol === Auth::ROLE_JEFE_OPERACIONES || ($rol === Auth::ROLE_SUPERVISOR && empty($user['is_win_directo']));
$isDirectMenu = Auth::registraTurno($user); // Mi turno: según "Registrar turno" en Permisos (2026-11-05)
$canMonitorShifts = Auth::puede(Auth::PERM_TURNOS_MONITOR, $user); // 2026-11-10: según Permisos
$canViewSupervisions = Auth::can(Auth::PERM_SUPERVISION_VIEW, $user);
$canViewObservations = Auth::can(Auth::PERM_OBSERVATION_VIEW, $user);
$canReviewObservations = Auth::can(Auth::PERM_OBSERVATION_REVIEW, $user);
$canViewDashboard = Auth::can(Auth::PERM_DASHBOARD_VIEW, $user);
$canViewTimeline = Auth::can(Auth::PERM_TIMELINE_VIEW, $user);
$canManageUsers = Auth::can(Auth::PERM_USERS_MANAGE, $user);
// Personal: ver usuarios o agregar/editar datos personales (sin administrar accesos).
$canSeeStaff = $canManageUsers || Auth::can(Auth::PERM_STAFF_MANAGE, $user) || Auth::can(Auth::PERM_USERS_VIEW, $user);

$menuItem = static function (string $href, array $pages, string $icon, string $label, string $current): string {
    $active = in_array($current, $pages, true) ? ' class="active"' : '';
    $aria = $active ? ' aria-current="page"' : '';
    return '<li' . $active . '><a href="' . htmlspecialchars($href) . '" title="' . htmlspecialchars($label) . '"' . $aria . '>'
        . '<i class="bi ' . $icon . '" aria-hidden="true"></i><span>' . htmlspecialchars($label) . '</span></a></li>';
};

// Menú por secciones (2026-10-15): cada sección agrupa las pantallas de una misma tarea. Una sección con una sola pantalla
// visible para el usuario es un enlace directo desde la barra (con su "nombre suelto", si lo tiene).
// [sección, ícono, descripción en el panel, [[visible, href, páginas, ícono, nombre, nombre suelto opcional], …]]
// 2026-10-20: "Indicadores" junta los dashboards y "Personal" a usuarios, técnicos y partners.
// 2026-10-23: los módulos de gestión salen según su permiso de "ver" (Roles y permisos) y solo al personal de WIN.
$ve = static fn(string $perm): bool => Auth::puede($perm, $user);
$menuGroups = [
    ['Inicio', 'bi-house', 'Tu turno del día', [
        [$isDirectMenu, 'index.php?page=asistencia', ['asistencia'], 'bi-play-circle', 'Mi turno'],
    ]],
    ['Supervisiones', 'bi-journal-check', 'Supervisiones y casos de visita técnica', [
        [$canViewSupervisions, 'index.php?page=supervision_lista', ['supervision_lista', 'supervision_registro'], $isPartnerMenu ? 'bi-calendar-check' : 'bi-journal-check', $isPartnerMenu ? ($rol === Auth::ROLE_JEFE_OPERACIONES ? 'Órdenes del partner' : 'Mi agenda') : 'Supervisiones'],
        // 2026-12-24: Casos de visita técnica (paso 1: solicitudes de Back Office)
        [$ve(Auth::PERM_CASOS_VT_VIEW), 'index.php?page=casos_vt', ['casos_vt'], 'bi-house-gear', 'Casos VT', 'Casos de visita técnica'],
    ]],
    ['Seguimiento', 'bi-person-workspace', 'Turnos y avance del equipo en campo', [
        [$canViewTimeline, 'index.php?page=timeline_supervisores', ['timeline_supervisores'], 'bi-diagram-3', 'Línea de tiempo'],
        [$canMonitorShifts, 'index.php?page=asistencia', ['asistencia'], 'bi-clock-history', 'Monitor de turnos'],
        // 2026-11-19: Inicio de órdenes (Phoenix en vivo), solo la cuenta principal.
        [Auth::puedeInicioOrdenes($user), 'index.php?page=inicio_ordenes', ['inicio_ordenes'], 'bi-flag', 'Inicio de órdenes'],
    ]],
    ['Observaciones', 'bi-clipboard2-pulse', 'Registro, control y recurrencia', [
        [$canViewObservations, 'index.php?page=registro_observaciones', ['registro_observaciones', 'observaciones_partner'], 'bi-clipboard2-pulse', 'Registro', 'Observaciones'],
        [$canReviewObservations, 'index.php?page=control_observaciones', ['control_observaciones'], 'bi-exclamation-diamond', 'Control y recurrencia'],
    ]],
    // 2026-10-31: los indicadores van después de Observaciones y antes de Asistencia y Personal (pedido del usuario).
    ['Indicadores', 'bi-graph-up', 'Dashboards y reportes', [
        [$canViewDashboard, 'index.php?page=admin_dashboard', ['admin_dashboard'], 'bi-speedometer2', 'Dashboard de supervisiones'],
        [$ve(Auth::PERM_PARTNERS_DASHBOARD), 'index.php?page=dashboard_partners', ['dashboard_partners'], 'bi-buildings', 'Dashboard de partners'],
        [$ve(Auth::PERM_PENDIENTES_VIEW), 'index.php?page=dashboard_pendientes', ['dashboard_pendientes'], 'bi-arrow-repeat', 'Pendientes y rescates'],
        [$ve(Auth::PERM_CLIMA_VIEW), 'index.php?page=dashboard_lluvias', ['dashboard_lluvias'], 'bi-cloud-sun', 'Clima'],
        [$ve(Auth::PERM_EXAMENES_VIEW), 'index.php?page=examenes', ['examenes'], 'bi-clipboard-check', 'Exámenes'],
    ]],
    // 2026-10-29: "Asistencia" junta las vacaciones y licencias (antes en Mi turno y en el Monitor de turnos) y la matriz.
    ['Asistencia', 'bi-calendar-check', 'Vacaciones, licencias y matriz', [
        [$ve(Auth::PERM_VACACIONES_VIEW), 'index.php?page=vacaciones', ['vacaciones'], 'bi-calendar2-x', 'Vacaciones y licencias'],
        [$ve(Auth::PERM_ASISTENCIA_MATRIZ_VIEW), 'index.php?page=matriz_asistencia', ['matriz_asistencia'], 'bi-calendar3', 'Matriz de asistencia'],
    ]],
    ['Personal', 'bi-people', 'Usuarios, técnicos y partners', [
        [$canSeeStaff, 'index.php?page=usuarios', ['usuarios'], 'bi-person-badge', $canManageUsers ? 'Usuarios y perfiles' : 'Personal'],
        [$ve(Auth::PERM_CUADRILLAS_VIEW), 'index.php?page=cuadrillas', ['cuadrillas'], 'bi-people-fill', 'Técnicos y cuadrillas'],
        [$ve(Auth::PERM_PARTNERS_VIEW), 'index.php?page=partners', ['partners'], 'bi-buildings', 'Partners'],
    ]],
];

// Secciones que el usuario ve. El panel queda fijo (sidebar.tiene-panel) con la sección de la pantalla actual si tiene dos o
// más pantallas. Con un clic en una sección queda fijo con ella y se recuerda (cookie sgs_panel = id de la sección, la escribe
// sgs-menu.js): así sigue a la vista en las pantallas sin sección propia (Mi turno, Mi información). «Ocultar panel» la
// cambia a «oculto» y queda solo la barra.
$panelCookie = (string)($_COOKIE['sgs_panel'] ?? '');
$secciones = [];
$seccionPanel = '';
foreach ($menuGroups as [$nombre, $icono, $descripcion, $items]) {
    $visibles = array_values(array_filter($items, static fn($it) => $it[0]));
    if (!$visibles) continue;
    $id = 'mg-' . preg_replace('/[^a-z]/', '', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $nombre)));
    $actual = (bool)array_filter($visibles, static fn($it) => in_array($currentPage, $it[2], true));
    if ($actual && count($visibles) > 1 && $seccionPanel === '') $seccionPanel = $id;
    $secciones[] = compact('nombre', 'icono', 'descripcion', 'id', 'actual') + ['items' => $visibles];
}
$conPanel = array_column(array_filter($secciones, static fn($s) => count($s['items']) > 1), 'id');
if ($seccionPanel === '' && in_array($panelCookie, $conPanel, true)) $seccionPanel = $panelCookie;
$clasesMenu = 'sgs-sidebar' . ($seccionPanel !== '' ? ' tiene-panel' : '') . ($panelCookie === 'oculto' ? ' is-panel-oculto' : '')
    . (!$conPanel ? ' sin-secciones' : '');
// En la barra, una sección de una sola pantalla lleva el nombre de esa pantalla si entra en dos líneas; si no, el de la sección.
$enBarra = static function (array $s): array {
    $item = $s['items'][0];
    foreach ([$item[5] ?? null, $item[4]] as $nombre) {
        if ($nombre !== null && mb_strlen($nombre) <= 18) return [$nombre, $item[3]];
    }
    return [$s['nombre'], $s['icono']];
};
?>
<nav id="sidebar" class="<?= $clasesMenu ?>" aria-label="Navegación principal">
    <div class="sgs-riel">
        <div class="sgs-riel-logo">
            <img src="03_FRONTEND/src/assets/img/win-logo-blanco.png" width="58" height="24" alt="WIN">
            <span><?= htmlspecialchars(SYSTEM_CODE) ?></span>
        </div>
        <div class="sgs-riel-secciones">
            <?php foreach ($secciones as $s):
                $clase = 'sgs-riel-item' . ($s['actual'] ? ' is-current' : '');
                if (count($s['items']) === 1):
                    [, $href, , , $etiqueta] = $s['items'][0];
                    [$nombreBarra, $iconoBarra] = $enBarra($s); ?>
            <a class="<?= $clase ?>" href="<?= htmlspecialchars($href) ?>" title="<?= htmlspecialchars($s['items'][0][5] ?? $etiqueta) ?>"<?= $s['actual'] ? ' aria-current="page"' : '' ?>><i class="bi <?= $iconoBarra ?>" aria-hidden="true"></i><span class="sgs-riel-texto"><?= htmlspecialchars($nombreBarra) ?></span></a>
            <?php else: ?>
            <button type="button" class="<?= $clase ?>" data-seccion="<?= $s['id'] ?>" aria-controls="<?= $s['id'] ?>" aria-expanded="false"><i class="bi <?= $s['icono'] ?>" aria-hidden="true"></i><span class="sgs-riel-texto"><?= htmlspecialchars($s['nombre']) ?></span></button>
            <?php endif; endforeach; ?>
        </div>
    </div>
    <div class="sgs-panel">
        <!-- Botones: «Ocultar panel» (panel fijo), «Dejar el panel fijo» y la × (panel encima o celular) -->
        <div class="sgs-panel-top">
            <button type="button" class="sgs-panel-btn" data-panel="ocultar" title="Ocultar panel" aria-label="Ocultar panel"><i class="bi bi-chevron-double-left" aria-hidden="true"></i></button>
            <button type="button" class="sgs-panel-btn" data-panel="fijar" title="Dejar el panel fijo" aria-label="Dejar el panel fijo"><i class="bi bi-pin-angle" aria-hidden="true"></i></button>
            <button type="button" id="sidebarCloseMobile" class="sgs-panel-btn" title="Cerrar menú" aria-label="Cerrar menú"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </div>
        <div class="sgs-panel-lista">
            <?php foreach ($secciones as $s):
                if (count($s['items']) === 1):
                    [, $href, $pages, $icono, $etiqueta] = $s['items'][0]; ?>
            <div class="sgs-menu-group sgs-menu-directo" data-nombre="<?= htmlspecialchars($s['nombre']) ?>">
                <ul class="list-unstyled mb-0"><?= $menuItem($href, $pages, $icono, $s['items'][0][5] ?? $etiqueta, $currentPage) ?></ul>
            </div>
            <?php else: ?>
            <div class="sgs-menu-group sgs-menu-seccion<?= $s['id'] === $seccionPanel ? ' is-open' : '' ?>" data-seccion="<?= $s['id'] ?>" data-nombre="<?= htmlspecialchars($s['nombre']) ?>">
                <div class="sgs-menu-toggle sgs-panel-cabeza" title="<?= htmlspecialchars($s['nombre']) ?>">
                    <span class="sgs-panel-titulo"><?= htmlspecialchars($s['nombre']) ?></span>
                    <span class="sgs-panel-desc"><?= htmlspecialchars($s['descripcion']) ?></span>
                </div>
                <div class="sgs-menu-items" id="<?= $s['id'] ?>">
                    <ul class="list-unstyled mb-0" aria-label="<?= htmlspecialchars($s['nombre']) ?>">
                        <?php foreach ($s['items'] as [, $href, $pages, $icono, $etiqueta]) echo $menuItem($href, $pages, $icono, $etiqueta, $currentPage); ?>
                    </ul>
                </div>
            </div>
            <?php endif; endforeach; ?>
        </div>
    </div>
</nav>
