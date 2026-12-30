// 03_FRONTEND/src/assets/js/sgs-menu.js - Menú lateral en dos niveles (2026-12-30): barra de secciones y panel de pantallas.
// Panel fijo (escritorio ancho) o en celular: tocar una sección cambia las pantallas del panel. Panel oculto o pantalla más
// angosta: tocar una sección abre el panel encima; se cierra al tocar fuera, con Esc, con la × o con la misma sección.
// «Ocultar panel» se recuerda con la cookie sgs_panel (sidebar.php la lee para no parpadear). El buscador encuentra cualquier
// pantalla del menú (sin importar tildes); Enter abre la primera. Aquí también se cierra la sesión.
(() => {
    const menu = document.getElementById('sidebar');
    const panel = menu?.querySelector('.sgs-panel');
    if (!panel) return;
    const fichas = [...menu.querySelectorAll('.sgs-riel-item[data-seccion]')];
    const grupos = [...panel.querySelectorAll('.sgs-menu-seccion')];
    const buscador = document.getElementById('sgsMenuBuscar');
    const resultados = panel.querySelector('.sgs-panel-resultados');
    const actual = fichas.find((f) => f.classList.contains('is-current'))?.dataset.seccion || '';
    let seccion = grupos.find((g) => g.classList.contains('is-open'))?.dataset.seccion || '';

    const celular = () => window.innerWidth < 992;
    const fijo = () => getComputedStyle(panel).position !== 'absolute';
    const encima = () => menu.classList.contains('is-flyout');

    function pintar() {
        if (!seccion && celular() && fichas[0]) seccion = fichas[0].dataset.seccion; // en celular el panel siempre muestra una sección
        const visible = fijo() || encima();
        grupos.forEach((g) => g.classList.toggle('is-open', g.dataset.seccion === seccion));
        fichas.forEach((f) => {
            const si = visible && f.dataset.seccion === seccion;
            f.classList.toggle('is-open', si);
            f.setAttribute('aria-expanded', si ? 'true' : 'false');
        });
    }

    function cerrar() {
        if (!encima()) return;
        menu.classList.remove('is-flyout');
        if (actual) seccion = actual;
        limpiar();
        pintar();
    }

    fichas.forEach((f) => f.addEventListener('click', () => {
        const id = f.dataset.seccion;
        if (!fijo() && encima() && seccion === id) { cerrar(); return; }
        seccion = id;
        if (!fijo()) menu.classList.add('is-flyout');
        limpiar();
        pintar();
    }));

    // «Ocultar panel» (panel fijo) y «Dejar el panel fijo» (panel encima); se recuerda en este equipo.
    const recordar = (oculto) => {
        const ruta = location.pathname.replace(/[^/]*$/, '') || '/';
        document.cookie = `sgs_panel=${oculto ? 'oculto' : ''}; path=${ruta}; max-age=${oculto ? 31536000 : 0}; SameSite=Lax${location.protocol === 'https:' ? '; Secure' : ''}`;
    };
    panel.querySelector('[data-panel="ocultar"]')?.addEventListener('click', () => {
        menu.classList.add('is-panel-oculto');
        recordar(true);
        pintar();
        fichas.find((f) => f.dataset.seccion === seccion)?.focus({ preventScroll: true });
    });
    panel.querySelector('[data-panel="fijar"]')?.addEventListener('click', () => {
        menu.classList.remove('is-panel-oculto', 'is-flyout');
        recordar(false);
        pintar();
    });
    // La × cierra el panel encima (en celular, main.js cierra todo el menú).
    document.getElementById('sidebarCloseMobile')?.addEventListener('click', () => { if (!celular()) cerrar(); });

    document.addEventListener('click', (e) => { if (encima() && !menu.contains(e.target)) cerrar(); });
    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape' || !encima()) return;
        const ficha = fichas.find((f) => f.dataset.seccion === seccion);
        cerrar();
        ficha?.focus({ preventScroll: true });
    });
    let cuadro = 0;
    window.addEventListener('resize', () => {
        cancelAnimationFrame(cuadro);
        cuadro = requestAnimationFrame(() => {
            if (encima() && fijo()) menu.classList.remove('is-flyout');
            pintar();
        });
    });

    // Buscador de pantallas: todas las del menú, también «Mi información».
    const sinTildes = (t) => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
    const indice = [...menu.querySelectorAll('.sgs-menu-group li > a[href]')]
        .filter((a) => a.getAttribute('href') !== '#')
        .map((a) => {
            const texto = a.title || a.textContent.trim();
            const donde = a.closest('.sgs-menu-group')?.dataset.nombre || '';
            return { a, texto, donde, clave: sinTildes(`${texto} ${donde}`) };
        });

    function buscar() {
        const q = sinTildes(buscador.value);
        panel.classList.toggle('is-buscando', q !== '');
        resultados.hidden = q === '';
        if (!q) { resultados.replaceChildren(); return; }
        const hallados = indice.filter((x) => x.clave.includes(q));
        if (!hallados.length) {
            const vacio = document.createElement('p');
            vacio.className = 'sgs-panel-vacio';
            vacio.textContent = 'No hay pantallas con ese nombre.';
            resultados.replaceChildren(vacio);
            return;
        }
        const lista = document.createElement('ul');
        lista.className = 'list-unstyled mb-0';
        hallados.forEach(({ a, texto, donde }) => {
            const enlace = document.createElement('a');
            enlace.href = a.getAttribute('href');
            const icono = a.querySelector('i')?.cloneNode(false);
            if (icono) enlace.append(icono);
            const caja = document.createElement('span');
            const nombre = document.createElement('span');
            nombre.textContent = texto;
            const seccionTexto = document.createElement('small');
            seccionTexto.textContent = donde;
            caja.append(nombre, seccionTexto);
            enlace.append(caja);
            const li = document.createElement('li');
            li.append(enlace);
            lista.append(li);
        });
        resultados.replaceChildren(lista);
    }
    function limpiar() {
        if (!buscador || !buscador.value) return;
        buscador.value = '';
        buscar();
    }
    buscador?.addEventListener('input', buscar);
    buscador?.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            const primero = resultados.querySelector('a');
            if (primero) { e.preventDefault(); location.href = primero.href; }
        } else if (e.key === 'Escape' && buscador.value) {
            e.stopPropagation();
            limpiar();
        }
    });

    pintar();

    // Cerrar sesión (antes incrustado en sidebar.php).
    const salir = document.getElementById('btn-logout-sidebar');
    salir?.addEventListener('click', async (e) => {
        e.preventDefault();
        if (!confirm('¿Desea cerrar la sesión actual?') || salir.dataset.processing === '1') return;
        salir.dataset.processing = '1';
        const original = salir.innerHTML;
        salir.innerHTML = '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span><span class="sgs-riel-texto">Cerrando…</span>';
        try {
            const response = await fetch('api/auth.php?action=logout', { method: 'POST' });
            const result = await response.json();
            if (!response.ok || result.status !== 'success') throw new Error(result.message || 'No se pudo cerrar la sesión.');
            location.replace('index.php?page=login');
        } catch (error) {
            delete salir.dataset.processing;
            salir.innerHTML = original;
            (window.showToast || alert)(error.message || 'No se pudo cerrar la sesión. Inténtelo nuevamente.', 'error');
        }
    });
})();
