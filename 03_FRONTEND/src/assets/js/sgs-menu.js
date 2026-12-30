// 03_FRONTEND/src/assets/js/sgs-menu.js - Menú en dos niveles y barra superior (2026-12-30).
// Menú: barra de secciones y panel de pantallas. Con el mouse, al pasar por una sección el panel muestra sus pantallas (encima
// de la página si el panel no está fijo) y vuelve a lo de antes al salir del menú; con un clic queda fijo con esa sección y se
// recuerda (cookie sgs_panel = id de la sección; «Ocultar panel» guarda «oculto»; sidebar.php la lee para no parpadear). De
// 992 a 1199 px o con pantalla táctil, el clic deja el panel abierto encima: se cierra al tocar fuera, con Esc o con la ×. En
// celular, barra y panel van en el menú deslizable (main.js) y tocar una sección cambia las pantallas del panel.
// Barra superior: buscador de pantallas (las del menú y «Mi información», sin importar tildes; flechas y Enter; Ctrl+K o «/»
// lo enfocan; en celular se abre con la lupa) y «Cerrar sesión» del menú de la cuenta.
(() => {
    const menu = document.getElementById('sidebar');
    const panel = menu?.querySelector('.sgs-panel');
    const celular = () => window.innerWidth < 992;

    if (panel) {
        const fichas = [...menu.querySelectorAll('.sgs-riel-item[data-seccion]')];
        const directas = [...menu.querySelectorAll('.sgs-riel-item:not([data-seccion])')];
        const grupos = [...panel.querySelectorAll('.sgs-menu-seccion')];
        const conMouse = window.matchMedia('(hover: hover) and (pointer: fine)');
        let base = grupos.find((g) => g.classList.contains('is-open'))?.dataset.seccion || ''; // la del panel fijo
        let seccion = base; // la que se ve ahora (puede ser la del mouse)
        let porMouse = false; // panel encima abierto solo por el mouse: se cierra al salir del menú
        let tAbrir = 0;
        let tSoltar = 0;

        const fijo = () => getComputedStyle(panel).position !== 'absolute';
        const encima = () => menu.classList.contains('is-flyout');
        const ficha = (id) => fichas.find((f) => f.dataset.seccion === id);
        const leer = () => (document.cookie.match(/(?:^|;\s*)sgs_panel=([^;]*)/) || [])[1] || '';
        const recordar = (valor) => {
            const ruta = location.pathname.replace(/[^/]*$/, '') || '/';
            document.cookie = `sgs_panel=${valor}; path=${ruta}; max-age=31536000; SameSite=Lax${location.protocol === 'https:' ? '; Secure' : ''}`;
        };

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
        // Muestra una sección: en el panel fijo cambia sus pantallas; si no está fijo, lo abre encima.
        function mostrar(id, mouse) {
            seccion = id;
            if (!fijo()) {
                if (!encima()) porMouse = mouse;
                menu.classList.add('is-flyout');
            }
            pintar();
        }
        // Cierra el panel encima y vuelve a la sección del panel fijo.
        function cerrar() {
            clearTimeout(tAbrir);
            menu.classList.remove('is-flyout');
            porMouse = false;
            seccion = base;
            pintar();
        }
        // El mouse dejó el menú o pasó a una sección sin panel: si lo abrió el mouse, se cierra; si no, vuelve a la fijada.
        function soltar() {
            clearTimeout(tAbrir);
            if (porMouse) cerrar();
            else if (seccion !== base) { seccion = base; pintar(); }
        }
        // Clic en una sección: el panel queda fijo con ella y se recuerda; en ventanas angostas queda abierto encima.
        function fijar(id) {
            clearTimeout(tAbrir);
            base = seccion = id;
            porMouse = false;
            menu.classList.add('tiene-panel');
            menu.classList.remove('is-panel-oculto');
            recordar(id);
            menu.classList.toggle('is-flyout', !fijo());
            pintar();
        }

        fichas.forEach((f) => {
            f.addEventListener('click', () => {
                if (celular()) { seccion = f.dataset.seccion; pintar(); return; }
                fijar(f.dataset.seccion);
            });
            f.addEventListener('pointerenter', (e) => {
                if (e.pointerType !== 'mouse' || !conMouse.matches || celular()) return;
                clearTimeout(tSoltar);
                clearTimeout(tAbrir);
                tAbrir = setTimeout(() => mostrar(f.dataset.seccion, true), fijo() || encima() ? 80 : 150);
            });
            // Cruzarla de paso (camino al panel) no la abre
            f.addEventListener('pointerleave', () => clearTimeout(tAbrir));
        });
        directas.forEach((a) => a.addEventListener('pointerenter', (e) => {
            if (e.pointerType === 'mouse' && !celular()) soltar();
        }));
        menu.addEventListener('pointerleave', (e) => {
            if (e.pointerType !== 'mouse' || celular()) return;
            clearTimeout(tAbrir);
            tSoltar = setTimeout(soltar, 300);
        });
        menu.addEventListener('pointerenter', () => clearTimeout(tSoltar));

        // «Ocultar panel» (panel fijo) y «Dejar el panel fijo» (panel encima); se recuerda en este equipo.
        panel.querySelector('[data-panel="ocultar"]')?.addEventListener('click', () => {
            menu.classList.add('is-panel-oculto');
            menu.classList.remove('is-flyout');
            porMouse = false;
            recordar('oculto');
            pintar();
            ficha(seccion)?.focus({ preventScroll: true });
        });
        panel.querySelector('[data-panel="fijar"]')?.addEventListener('click', () => fijar(seccion));
        // La × cierra el panel encima (en celular, main.js cierra todo el menú).
        document.getElementById('sidebarCloseMobile')?.addEventListener('click', () => { if (!celular()) cerrar(); });

        document.addEventListener('click', (e) => { if (encima() && !menu.contains(e.target)) cerrar(); });
        document.addEventListener('keydown', (e) => {
            if (e.key !== 'Escape' || celular() || (!encima() && seccion === base)) return;
            const f = ficha(seccion);
            cerrar();
            f?.focus({ preventScroll: true });
        });
        let cuadro = 0;
        window.addEventListener('resize', () => {
            cancelAnimationFrame(cuadro);
            cuadro = requestAnimationFrame(() => {
                if (encima() && fijo()) { menu.classList.remove('is-flyout'); porMouse = false; }
                pintar();
            });
        });

        // Con el panel fijado por un clic, la sección de la pantalla que se abre pasa a ser la recordada.
        if (fijo() && base && /^mg-/.test(leer()) && leer() !== base) recordar(base);
        pintar();
    }

    // Buscador de pantallas de la barra superior.
    const caja = document.querySelector('.sgs-buscar');
    const campo = document.getElementById('sgsBuscarCampo');
    const lista = document.getElementById('sgsBuscarLista');
    if (caja && campo && lista) {
        const barra = caja.closest('.sgs-topbar');
        const cajaCampo = caja.querySelector('.sgs-buscar-caja');
        const sinTildes = (t) => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
        const indice = [
            ...[...(menu?.querySelectorAll('.sgs-menu-group li > a[href]') || [])]
                .map((a) => [a, a.title || a.textContent.trim(), a.closest('.sgs-menu-group')?.dataset.nombre || '']),
            ...[...document.querySelectorAll('.sgs-cuenta-menu a[data-buscable]')].map((a) => [a, a.dataset.buscable, 'Tu cuenta']),
        ].filter(([a]) => a.getAttribute('href') !== '#').map(([a, texto, donde]) => ({
            href: a.getAttribute('href'), texto, donde, icono: a.querySelector('i'), nombre: sinTildes(texto), clave: sinTildes(`${texto} ${donde}`),
        }));
        let activa = -1;

        const opciones = () => [...lista.querySelectorAll('.sgs-buscar-opcion')];
        function abrir(si) {
            lista.hidden = !si;
            campo.setAttribute('aria-expanded', si ? 'true' : 'false');
            if (!si) activa = -1;
            if (!si || activa < 0) campo.removeAttribute('aria-activedescendant');
        }
        function marcar(n) {
            const ops = opciones();
            if (!ops.length) return;
            activa = (n + ops.length) % ops.length;
            ops.forEach((o, i) => {
                o.classList.toggle('is-activa', i === activa);
                o.setAttribute('aria-selected', i === activa ? 'true' : 'false');
            });
            campo.setAttribute('aria-activedescendant', ops[activa].id);
            ops[activa].scrollIntoView({ block: 'nearest' });
        }
        function buscar() {
            const q = sinTildes(campo.value);
            caja.classList.toggle('tiene-texto', campo.value !== '');
            activa = -1;
            if (!q) { lista.replaceChildren(); abrir(false); return; }
            // Primero las que empiezan con lo escrito; como mucho 12
            const hallados = indice.filter((x) => x.clave.includes(q))
                .sort((a, b) => Number(b.nombre.startsWith(q)) - Number(a.nombre.startsWith(q)))
                .slice(0, 12);
            if (!hallados.length) {
                const vacio = document.createElement('p');
                vacio.className = 'sgs-buscar-vacio';
                vacio.textContent = 'No hay pantallas con ese nombre.';
                lista.replaceChildren(vacio);
                abrir(true);
                return;
            }
            lista.replaceChildren(...hallados.map((x, i) => {
                const op = document.createElement('a');
                op.className = 'sgs-buscar-opcion';
                op.id = `sgsBuscarOp${i}`;
                op.href = x.href;
                op.tabIndex = -1;
                op.setAttribute('role', 'option');
                if (x.icono) op.append(x.icono.cloneNode(false));
                const texto = document.createElement('span');
                texto.className = 'sgs-buscar-texto';
                const nombre = document.createElement('span');
                nombre.textContent = x.texto;
                const donde = document.createElement('small');
                donde.textContent = x.donde;
                texto.append(nombre, donde);
                op.append(texto);
                op.addEventListener('pointermove', () => { if (activa !== i) marcar(i); });
                return op;
            }));
            abrir(true);
            marcar(0);
        }
        function cerrarBusqueda() {
            campo.value = '';
            buscar();
            barra?.classList.remove('is-buscando');
        }
        campo.addEventListener('input', buscar);
        campo.addEventListener('focus', () => { if (campo.value) buscar(); });
        campo.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                if (lista.hidden) buscar();
                marcar(activa + (e.key === 'ArrowDown' ? 1 : -1));
            } else if (e.key === 'Enter') {
                const op = opciones()[Math.max(activa, 0)];
                if (op && !lista.hidden) { e.preventDefault(); location.href = op.href; }
            } else if (e.key === 'Escape') {
                e.stopPropagation();
                if (campo.value) { campo.value = ''; buscar(); } else { cerrarBusqueda(); campo.blur(); }
            }
        });
        caja.querySelector('.sgs-buscar-abrir')?.addEventListener('click', () => {
            barra?.classList.add('is-buscando');
            campo.focus();
        });
        caja.querySelector('.sgs-buscar-cerrar')?.addEventListener('click', () => {
            const enCelular = barra?.classList.contains('is-buscando');
            cerrarBusqueda();
            (enCelular ? caja.querySelector('.sgs-buscar-abrir') : campo)?.focus();
        });
        document.addEventListener('pointerdown', (e) => {
            if (caja.contains(e.target)) return;
            abrir(false);
            if (!campo.value) barra?.classList.remove('is-buscando');
        });
        // Ctrl+K (o «/» fuera de un campo) lleva al buscador; no en la app, que no lo muestra.
        document.addEventListener('keydown', (e) => {
            const tecla = (e.key || '').toLowerCase();
            const atajo = ((e.ctrlKey || e.metaKey) && !e.altKey && tecla === 'k')
                || (tecla === '/' && !e.ctrlKey && !e.metaKey && !e.altKey && !e.target.closest?.('input, textarea, select, [contenteditable]'));
            if (!atajo || document.querySelector('.modal.show') || getComputedStyle(caja).display === 'none') return;
            e.preventDefault();
            if (!cajaCampo?.offsetParent) barra?.classList.add('is-buscando');
            campo.focus();
            campo.select();
        });
    }

    // Cerrar sesión (menú de la cuenta).
    const salir = document.getElementById('btnCerrarSesion');
    salir?.addEventListener('click', async (e) => {
        e.preventDefault();
        if (!confirm('¿Desea cerrar la sesión actual?') || salir.dataset.processing === '1') return;
        salir.dataset.processing = '1';
        const original = salir.innerHTML;
        salir.innerHTML = '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span><span>Cerrando…</span>';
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
