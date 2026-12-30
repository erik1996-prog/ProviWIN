<?php
// 03_FRONTEND/src/layouts/topbar.php - Barra superior: título de la pantalla y, a la derecha, el buscador de pantallas, Phoenix,
// la fecha, las notificaciones y la cuenta (2026-12-30, pedido del usuario: el buscador «en esa barra superior que está a nivel
// general de todo el sistema» y la cuenta «en toda la esquina superior derecha… el icono… con una flecha… de tipo Google»).
// La foto con su flecha despliega Mi información, Instalar app y Cerrar sesión (programa: assets/js/sgs-menu.js; estilos:
// sección 90). En la app Android (body.es-app) no se ven el buscador ni la cuenta, que la app tiene propios; la app sí lee el
// nombre del perfil de .sgs-role-pill (WebSgs.kt), por eso la cuenta va siempre en la página.
$user = Auth::getLoggedInUser();
$verComo = Auth::verComoActivo(); // 2026-10-28: el administrador general ve el sistema como otro usuario (solo mirar)

// Cuenta (antes al pie del menú lateral): nombre corto, foto o iniciales, punto de turno y solo el nombre de su perfil.
$cuentaPartes = array_values(array_filter(explode(' ', trim((string)($user['nombre'] ?? '')))));
$cuentaNombre = count($cuentaPartes) <= 2 ? implode(' ', $cuentaPartes) : $cuentaPartes[0] . ' ' . $cuentaPartes[count($cuentaPartes) >= 4 ? 2 : 1];
$cuentaIniciales = (static function (array $u): string {
    $nombre = trim((string)($u['nombres'] ?? ''));
    $apellido = trim((string)($u['apellidos'] ?? ''));
    if ($nombre !== '' && $apellido !== '') return mb_strtoupper(mb_substr($nombre, 0, 1) . mb_substr($apellido, 0, 1));
    $partes = array_values(array_filter(preg_split('/\s+/u', trim((string)($u['nombre'] ?? '')))));
    if (!$partes) return 'U';
    return mb_strtoupper(mb_substr($partes[0], 0, 1) . (count($partes) > 1 ? mb_substr($partes[count($partes) - 1], 0, 1) : ''));
})($user);
$cuentaFoto = (string)($user['avatar'] ?? '');
$cuentaConFoto = $cuentaFoto !== '' && !str_contains($cuentaFoto, 'default-avatar') && is_file(SHARED_FILES_PATH . '/' . $cuentaFoto);
$cuentaEnTurno = false;
try {
    $stCuenta = Database::getConnection()->prepare("SELECT estado_turno FROM asistencia_supervisores WHERE supervisor_id = :uid AND fecha = CURRENT_DATE() AND fin_turno IS NULL");
    $stCuenta->execute([':uid' => $user['id']]);
    $cuentaEnTurno = in_array((string)$stCuenta->fetchColumn(), ['En turno', 'En almuerzo', 'En reunión', 'En capacitación'], true);
} catch (Throwable $t) {
    win_log_error('topbar_status_error', $t->getMessage());
}
// Nombre del perfil (2026-10-31): el suyo o, sin perfil, el perfil base de su rol; si no hay perfiles, el nombre del rol
$cuentaPerfil = Auth::etiquetaRol((string)($user['rol'] ?? ''));
try {
    $stCuenta = Database::getConnection()->prepare('SELECT p.nombre FROM usuarios u JOIN perfiles p ON p.id = COALESCE(u.perfil_id, (SELECT b.id FROM perfiles b WHERE b.rol_base = u.rol ORDER BY b.id LIMIT 1)) WHERE u.id = :uid');
    $stCuenta->execute([':uid' => $user['id']]);
    $cuentaPerfil = $stCuenta->fetchColumn() ?: $cuentaPerfil;
} catch (Throwable $t) {
    win_log_error('topbar_profile_error', $t->getMessage());
}
$cuentaAvatar = static function (string $clase = '') use ($cuentaConFoto, $cuentaFoto, $cuentaIniciales, $cuentaEnTurno): string {
    return '<span class="sgs-avatar' . $clase . '">'
        . ($cuentaConFoto ? '<img src="' . htmlspecialchars($cuentaFoto) . '" alt="">' : '<span>' . htmlspecialchars($cuentaIniciales) . '</span>')
        . '<i class="sgs-status-dot' . ($cuentaEnTurno ? ' is-on' : '') . '" title="' . ($cuentaEnTurno ? 'En turno' : 'Fuera de turno') . '"></i></span>';
};
$enMiInformacion = ($_GET['page'] ?? '') === 'mi_informacion';
?>
<?php if ($verComo): ?>
<div class="sgs-ver-como" role="status">
    <i class="bi bi-eye" aria-hidden="true"></i>
    <span>Estás viendo como <strong><?= htmlspecialchars((string)$verComo['objetivo']) ?></strong> (<?= htmlspecialchars(Auth::etiquetaRol((string)($user['rol'] ?? ''))) ?>) · solo mirar, no se guarda nada.</span>
    <button type="button" class="btn btn-win btn-sm" data-ver-como-salir><i class="bi bi-box-arrow-left me-1"></i>Volver a mi cuenta</button>
</div>
<?php endif; ?>
<header class="sgs-topbar sticky-top" aria-label="Barra superior">
    <button type="button" id="sidebarToggleMobile" class="sgs-icon-btn d-lg-none" title="Mostrar u ocultar menú" aria-label="Mostrar u ocultar menú lateral" aria-controls="sidebar" aria-expanded="true">
        <i class="bi bi-list"></i>
    </button>
    <div class="sgs-topbar-title">
        <h1><?= htmlspecialchars($pageTitle ?? APP_NAME) ?></h1>
        <?php if (!empty($pageDescription)): ?><p><?= htmlspecialchars($pageDescription) ?></p><?php endif; ?>
    </div>
    <div class="sgs-topbar-acciones">
        <!-- Buscador de pantallas: las del menú y «Mi información», sin importar tildes (sgs-menu.js); en celular, con la lupa -->
        <div class="sgs-buscar" role="search">
            <button type="button" class="sgs-icon-btn sgs-buscar-abrir" title="Buscar pantalla" aria-label="Buscar pantalla"><i class="bi bi-search" aria-hidden="true"></i></button>
            <div class="sgs-buscar-caja">
                <i class="bi bi-search" aria-hidden="true"></i>
                <input type="search" id="sgsBuscarCampo" class="sgs-buscar-campo" placeholder="Buscar pantalla" aria-label="Buscar pantalla" autocomplete="off" spellcheck="false" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="sgsBuscarLista">
                <span class="sgs-buscar-atajo" aria-hidden="true">Ctrl K</span>
                <button type="button" class="sgs-buscar-cerrar" title="Cerrar búsqueda" aria-label="Cerrar búsqueda"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
                <div class="sgs-buscar-lista" id="sgsBuscarLista" role="listbox" aria-label="Pantallas encontradas" hidden></div>
            </div>
        </div>
        <?php
        // Vínculo con Phoenix (2026-11-19; 2026-12-17, pedido del usuario: solo «Phoenix», verde si está conectado y rojo si no;
        // Wincore y Cobertura ya no se muestran). Phoenix lo lee n8n en el VPS: «conectado» si entregó una lectura en los últimos
        // 40 min (pulso.json, unos bytes). Solo informa; para la cuenta principal y quien tenga «Conectar desde su laptop».
        if (!$verComo && Auth::puedeVincularLaptop($user) && Auth::puedeVincularPhoenix($user)):
            $pulso = json_decode((string)@file_get_contents(STORAGE_PATH . '/inicio_ordenes/pulso.json'), true);
            $t = (int)($pulso['actualizado'] ?? 0);
            $phxActivo = $t && time() - $t <= 2400;
            $phxTexto = $phxActivo ? 'Phoenix conectado: leído a las ' . date('H:i', $t) : 'Phoenix sin conexión';
        ?>
        <div class="sgs-vinculos">
            <span class="sgs-phx" data-estado="<?= $phxActivo ? 'ok' : 'sin' ?>" role="status" title="<?= htmlspecialchars($phxTexto) ?>" aria-label="<?= htmlspecialchars($phxTexto) ?>">
                <i class="bi bi-plug" aria-hidden="true"></i><span class="sgs-phx-texto">Phoenix</span>
            </span>
        </div>
        <?php endif; ?>
        <div class="sgs-topbar-date d-none <?= sgsEsAppAndroid() ? 'd-md-flex' : 'd-xxl-flex' ?>"><i class="bi bi-calendar3"></i><span><?= htmlspecialchars(date("d/m/Y")) ?></span></div>
        <div class="dropdown floating-notifications">
            <button class="floating-notification-trigger position-relative" id="notificationBell" data-bs-toggle="dropdown" aria-expanded="false" title="Notificaciones" aria-label="Abrir notificaciones">
                <i class="bi bi-bell-fill"></i><span id="notificationCount" class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger d-none">0</span>
            </button>
            <div class="dropdown-menu dropdown-menu-end shadow border-0 p-0 sgs-notif-menu" aria-labelledby="notificationBell">
                <div class="p-3 border-bottom fw-bold">Notificaciones</div>
                <div id="notificationList" class="sgs-notif-lista"><div class="p-4 text-center text-muted small">No hay notificaciones nuevas.</div></div>
            </div>
        </div>
        <!-- Cuenta: la foto con su flecha despliega Mi información, Instalar app y Cerrar sesión -->
        <div class="dropdown sgs-cuenta">
            <button type="button" class="sgs-cuenta-btn" id="sgsCuentaBtn" data-bs-toggle="dropdown" data-bs-offset="0,8" aria-expanded="false" title="Tu cuenta" aria-label="Tu cuenta: <?= htmlspecialchars($cuentaNombre) ?>">
                <?= $cuentaAvatar() ?><i class="bi bi-chevron-down sgs-cuenta-flecha" aria-hidden="true"></i>
            </button>
            <div class="dropdown-menu dropdown-menu-end sgs-cuenta-menu" aria-labelledby="sgsCuentaBtn">
                <div class="sgs-cuenta-cabeza">
                    <?= $cuentaAvatar(' sgs-avatar--grande') ?>
                    <div class="sgs-cuenta-datos">
                        <div class="sgs-profile-name text-truncate" title="<?= htmlspecialchars($user['nombre'] ?? '') ?>"><?= htmlspecialchars($cuentaNombre) ?></div>
                        <span class="sgs-role-pill"><?= htmlspecialchars($cuentaPerfil) ?></span>
                    </div>
                </div>
                <ul class="list-unstyled mb-0">
                    <li><a class="dropdown-item<?= $enMiInformacion ? ' is-actual' : '' ?>" href="index.php?page=mi_informacion" data-buscable="Mi información"<?= $enMiInformacion ? ' aria-current="page"' : '' ?>><i class="bi bi-person-vcard" aria-hidden="true"></i><span>Mi información<small>Tus datos, foto y contraseña</small></span></a></li>
                    <?php if (sgsPuedeInstalarApk()): // 2026-12-30, pedido del usuario: descarga el APK vigente de la app Android ?>
                    <li><a class="dropdown-item" href="api/descargar_app.php"><i class="bi bi-android2" aria-hidden="true"></i><span>Instalar app<small>Descarga la app SGS WIN para Android</small></span></a></li>
                    <?php endif; ?>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item sgs-cuenta-salir" href="#" id="btnCerrarSesion"><i class="bi bi-box-arrow-right" aria-hidden="true"></i><span>Cerrar sesión</span></a></li>
                </ul>
                <div class="sgs-cuenta-pie"><?= htmlspecialchars(SYSTEM_CODE) ?> v<?= htmlspecialchars(APP_VERSION) ?> · <?= htmlspecialchars(APP_ENV) ?></div>
            </div>
        </div>
    </div>
</header>

<script>
    const notificationCsrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const notificationAlertKey = 'sgs-notification-alerted-<?= (int)$user['id'] ?>';
    let lastNotificationShown = 0;
    let notificationRequestRunning = false;
    try { lastNotificationShown = Number(localStorage.getItem(notificationAlertKey)) || 0; } catch (_) {}

    function safeNotificationDestination(value) {
        try {
            const url = new URL(String(value || '#'), location.href);
            return url.origin === location.origin ? url.href : '#';
        } catch (_) {
            return '#';
        }
    }

    function renderNotifications(items) {
        const list = document.getElementById('notificationList');
        list.replaceChildren();
        if (!items.length) {
            const empty = document.createElement('div');
            empty.className = 'p-4 text-center text-muted small';
            empty.textContent = 'No hay notificaciones nuevas.';
            list.appendChild(empty);
            return;
        }
        items.forEach((item) => {
            const link = document.createElement('a');
            link.className = 'dropdown-item p-3 border-bottom text-wrap notification-item';
            link.href = safeNotificationDestination(item.url_destino);
            link.dataset.id = String(item.id || '');
            const title = document.createElement('strong');
            title.className = 'd-block small text-danger';
            title.textContent = item.titulo || 'Notificación';
            const message = document.createElement('span');
            message.className = 'd-block small mt-1';
            message.textContent = item.mensaje || '';
            const date = document.createElement('small');
            date.className = 'text-muted';
            date.textContent = item.fecha_registro || '';
            link.append(title, message, date);
            list.appendChild(link);
        });
    }

    async function loadNotifications(showAlert = false) {
        if (notificationRequestRunning || (document.hidden && showAlert)) return;
        notificationRequestRunning = true;
        const bell = document.getElementById('notificationBell');
        bell?.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch('api/notificaciones.php?action=list', {cache:'no-store'});
            const data = await response.json();
            if (!response.ok || data.status !== 'success') throw new Error(data.message || 'No se pudieron cargar las notificaciones.');
            const badge = document.getElementById('notificationCount');
            const items = Array.isArray(data.items) ? data.items : [];
            const count = Number(data.count) || 0;
            badge.textContent = String(count);
            badge.classList.toggle('d-none', count < 1);
            renderNotifications(items);
            if (!items.length) return;
            const newest = items.reduce((latest, item) => Number(item.id) > Number(latest.id) ? item : latest, items[0]);
            // El aviso se muestra una vez; la notificación permanece guardada hasta que se lea.
            if (showAlert && Number(newest.id) > lastNotificationShown) {
                lastNotificationShown = Number(newest.id);
                try { localStorage.setItem(notificationAlertKey, String(lastNotificationShown)); } catch (_) {}
                showToast(`${newest.titulo}: ${newest.mensaje}`, 'warning');
            }
        } catch (error) {
            if (!showAlert) showToast(error.message || 'No se pudieron actualizar las notificaciones.', 'error');
        } finally {
            notificationRequestRunning = false;
            bell?.removeAttribute('aria-busy');
        }
    }
    window.addEventListener('storage', event => {
        if (event.key === notificationAlertKey) lastNotificationShown = Math.max(lastNotificationShown, Number(event.newValue) || 0);
    });
    document.getElementById('notificationList')?.addEventListener('click', async event => {
        const item = event.target.closest('.notification-item'); if (!item) return;
        event.preventDefault();
        if (item.dataset.reading) return;
        item.dataset.reading = '1';
        item.setAttribute('aria-disabled', 'true');
        item.classList.add('opacity-50');
        const body = new URLSearchParams({id:item.dataset.id});
        try {
            const response = await fetch('api/notificaciones.php?action=read',{method:'POST',headers:{'X-CSRF-Token':notificationCsrf,'Content-Type':'application/x-www-form-urlencoded'},body});
            const result = await response.json();
            if (!response.ok || result.status !== 'success') throw new Error('No se pudo marcar la notificación como leída.');
            const destination = new URL(item.href, location.href);
            item.remove();
            await loadNotifications();
            if (destination.origin === location.origin && destination.href !== location.href + '#') window.winNavigate(destination.href);
        } catch (error) {
            delete item.dataset.reading;
            item.removeAttribute('aria-disabled');
            item.classList.remove('opacity-50');
            showToast(error.message || 'No se pudo abrir la notificación. Inténtelo de nuevo.', 'error');
        }
    });
    document.addEventListener('DOMContentLoaded', () => {
        loadNotifications(true);
        // Sistema liviano (2026-10-26): con la pestaña oculta no se consulta; al volver se actualiza (visibilitychange)
        window.setInterval(() => { if (!document.hidden) loadNotifications(true); }, 60000);
    });
    document.addEventListener('visibilitychange', () => { if (!document.hidden) loadNotifications(true); });

</script>
