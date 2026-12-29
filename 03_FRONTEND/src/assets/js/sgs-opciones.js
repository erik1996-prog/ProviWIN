// 03_FRONTEND/src/assets/js/sgs-opciones.js - Desplegables con buscador y filtros de varias opciones, en todo el sistema.
// 2026-12-29, pedido del usuario: «donde haya muchas opciones en el desplegable que nos permita buscar… Si hay 4 o 5, no» y, en los
// filtros, «la opción para seleccionar más de uno».
// - Todo desplegable visible con 10 opciones o más abre esta lista con buscador en vez de la del navegador. El desplegable es el mismo
//   (su valor, si está deshabilitado y lo que cambie el programa de cada pantalla siguen igual): solo cambia cómo se elige. Al elegir
//   dispara «input» y «change» como si se eligiera a mano. Para dejar uno con la lista del navegador: data-sin-buscar.
// - <select multiple data-sgs-multiple data-plural="estados"> se ve como un desplegable con casillas; sin marcar = «Todos». Cada
//   casilla dispara «change» (la pantalla filtra sola). Si el programa cambia sus opciones o lo marcado: window.sgsOpciones.refrescar(select).
(() => {
    'use strict';
    const MINIMO = 10; // con menos opciones, la lista del navegador basta
    const sinTildes = (t) => String(t).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    const punteroFino = window.matchMedia('(pointer: fine)'); // en celular no se abre el teclado solo
    let abierto = null; // { select, boton, panel, lista, buscar, items, activa, propio }
    let numero = 0;

    // Opciones que cuentan: sin las ocultas ni el primer «Selecciona» / «Todos» vacío
    const reales = (s) => [...s.options].filter((o, i) => !o.hidden && !(i === 0 && !s.multiple && (o.value === '' || o.value === '0')));
    const esMultiple = (s) => s.multiple && 'sgsMultiple' in s.dataset;
    const califica = (s) => s instanceof HTMLSelectElement && !s.multiple && s.size <= 1 && !s.disabled && !('sinBuscar' in s.dataset)
        && s.dataset.searchableSelect !== '1' && s.getAttribute('aria-readonly') !== 'true' && !s.classList.contains('sgs-campo-bloqueado')
        && !s.closest('.flatpickr-calendar') && reales(s).length >= MINIMO;
    const disparar = (s) => ['input', 'change'].forEach((t) => s.dispatchEvent(new Event(t, { bubbles: true })));
    const avisar = (s) => { // cambio hecho en la lista de varias opciones: la pantalla se entera y el texto del botón se actualiza
        abierto.propio = true;
        try { disparar(s); refrescar(s); } finally { if (abierto) abierto.propio = false; }
        const pie = abierto?.panel.querySelector('[data-sgs-opc-cuenta]');
        if (pie) pie.textContent = cuenta(s);
    };
    const cuenta = (s) => { const n = s.selectedOptions.length; return n ? `${n} elegido${n === 1 ? '' : 's'}` : 'Sin elegir: se muestran todos'; };

    // ---------- Texto del desplegable de varias opciones ----------
    const refrescar = (s) => {
        if (!(s instanceof HTMLSelectElement)) return;
        if (esMultiple(s)) {
            if (!s.dataset.sgsListo) return iniciarMultiple(s);
            const b = document.getElementById(s.dataset.sgsListo);
            const elegidas = [...s.selectedOptions];
            b.textContent = !elegidas.length ? (s.dataset.todos || 'Todos') : elegidas.length === 1 ? elegidas[0].text.trim()
                : `${elegidas.length} ${s.dataset.plural || 'elegidos'}`;
            b.title = elegidas.map((o) => o.text.trim()).join(', ');
            b.classList.toggle('is-elegido', elegidas.length > 0);
            b.disabled = s.disabled;
        }
        if (abierto?.select === s && !abierto.propio) pintar(); // si lo cambió la propia lista, ya está al día (y no salta arriba)
    };
    const iniciarMultiple = (s) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = `form-select sgs-opc-multiple${s.classList.contains('form-select-sm') ? ' form-select-sm' : ''}`;
        b.id = `${s.id || 'sgsOpc'}Elegir${++numero}`;
        b.setAttribute('aria-haspopup', 'listbox');
        b.setAttribute('aria-expanded', 'false');
        s.dataset.sgsListo = b.id;
        s.hidden = true;
        s.after(b);
        if (s.id) document.querySelectorAll(`label[for="${CSS.escape(s.id)}"]`).forEach((l) => { l.htmlFor = b.id; });
        b.addEventListener('click', () => (abierto?.select === s ? cerrar(true) : abrir(s, b)));
        b.addEventListener('keydown', (e) => { if (e.key === 'ArrowDown' && abierto?.select !== s) { e.preventDefault(); abrir(s, b); } });
        s.addEventListener('change', () => refrescar(s));
        refrescar(s);
    };

    // ---------- Lista ----------
    const pintar = () => {
        const { select, lista, buscar } = abierto;
        const multiple = select.multiple;
        const q = buscar ? sinTildes(buscar.value.trim()) : '';
        lista.textContent = '';
        abierto.items = [];
        let grupo = null;
        [...select.options].forEach((o, i) => {
            const texto = o.text.trim();
            if (o.hidden || (q && !sinTildes(texto).includes(q))) return;
            const g = o.parentElement instanceof HTMLOptGroupElement ? o.parentElement : null;
            if (g && g !== grupo) {
                const h = document.createElement('div');
                h.className = 'sgs-opc-grupo';
                h.textContent = g.label;
                lista.append(h);
            }
            grupo = g;
            const item = document.createElement('div');
            item.className = 'sgs-opc-item';
            item.id = `${lista.id}-${i}`;
            item.dataset.i = i;
            item.setAttribute('role', 'option');
            item.setAttribute('aria-selected', String(o.selected));
            if (o.disabled || g?.disabled) item.setAttribute('aria-disabled', 'true');
            if (multiple) {
                const c = document.createElement('input');
                c.type = 'checkbox';
                c.className = 'form-check-input';
                c.checked = o.selected;
                c.tabIndex = -1;
                c.setAttribute('aria-hidden', 'true');
                item.append(c);
            }
            const t = document.createElement('span');
            t.textContent = texto || '—';
            item.append(t);
            lista.append(item);
            abierto.items.push(item);
        });
        if (!abierto.items.length) {
            const v = document.createElement('div');
            v.className = 'sgs-opc-vacio';
            v.textContent = 'Sin resultados';
            lista.append(v);
        }
        const pie = abierto.panel.querySelector('[data-sgs-opc-cuenta]');
        if (pie) pie.textContent = cuenta(select);
        const elegida = abierto.items.findIndex((it) => it.getAttribute('aria-selected') === 'true');
        activar(multiple || q || elegida < 0 ? 0 : elegida);
    };
    const activar = (n) => {
        const { items } = abierto;
        items.forEach((it) => it.classList.remove('is-activa'));
        abierto.activa = Math.max(0, Math.min(n, items.length - 1));
        const it = items[abierto.activa];
        if (!it) return;
        it.classList.add('is-activa');
        const l = abierto.lista; // solo se desplaza la lista, nunca la página
        if (it.offsetTop < l.scrollTop) l.scrollTop = it.offsetTop;
        else if (it.offsetTop + it.offsetHeight > l.scrollTop + l.clientHeight) l.scrollTop = it.offsetTop + it.offsetHeight - l.clientHeight;
        (abierto.buscar || abierto.lista).setAttribute('aria-activedescendant', it.id);
    };
    const elegir = (item) => {
        if (!item || item.getAttribute('aria-disabled') === 'true') return;
        const { select } = abierto;
        const o = select.options[+item.dataset.i];
        if (select.multiple) { // la lista queda abierta para marcar varias
            o.selected = !o.selected;
            item.setAttribute('aria-selected', String(o.selected));
            item.querySelector('input').checked = o.selected;
            avisar(select);
            return;
        }
        const cambio = select.selectedIndex !== o.index;
        select.selectedIndex = o.index;
        cerrar(true);
        if (cambio) disparar(select);
    };

    // ---------- Abrir, ubicar y cerrar ----------
    const abrir = (select, boton = null) => {
        cerrar(false);
        const panel = document.createElement('div');
        const id = `sgsOpcLista${++numero}`;
        const conBuscar = reales(select).length >= MINIMO;
        panel.className = 'sgs-opc-panel';
        panel.innerHTML = (conBuscar ? `<div class="sgs-opc-buscar"><i class="bi bi-search" aria-hidden="true"></i><input type="search" class="form-control"
                placeholder="Escribe para buscar" autocomplete="off" aria-label="Buscar en la lista" aria-controls="${id}"></div>` : '')
            + `<div class="sgs-opc-lista" id="${id}" role="listbox" tabindex="-1"${select.multiple ? ' aria-multiselectable="true"' : ''}></div>`
            + (select.multiple ? '<div class="sgs-opc-pie"><span data-sgs-opc-cuenta></span><button type="button" class="btn btn-link btn-sm p-0" data-sgs-opc-limpiar>Limpiar</button></div>' : '');
        (select.closest('.modal, .offcanvas') || document.body).append(panel); // dentro del modal: su foco y su Esc siguen funcionando
        abierto = { select, boton, panel, lista: panel.querySelector('.sgs-opc-lista'), buscar: panel.querySelector('input'), items: [], activa: 0 };
        (boton || select).setAttribute('aria-expanded', 'true');
        pintar();
        colocar();
        activar(abierto.activa); // ya con su alto: la opción elegida a la vista
        if (punteroFino.matches) (abierto.buscar || abierto.lista).focus({ preventScroll: true });
        else document.activeElement?.blur?.();
        abierto.buscar?.addEventListener('input', pintar);
        panel.addEventListener('mousedown', (e) => { if (e.target !== abierto?.buscar) e.preventDefault(); }); // el buscador no pierde el foco
        panel.addEventListener('click', (e) => {
            if (e.target.closest('[data-sgs-opc-limpiar]')) {
                [...select.options].forEach((o) => { o.selected = false; });
                avisar(select);
                pintar();
                return;
            }
            elegir(e.target.closest('.sgs-opc-item'));
        });
        panel.addEventListener('keydown', teclas);
    };
    const teclas = (e) => {
        if (!abierto) return;
        const { items, activa, select } = abierto;
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); activar(activa + (e.key === 'ArrowDown' ? 1 : -1)); }
        else if (e.key === 'Home' && !abierto.buscar) { e.preventDefault(); activar(0); }
        else if (e.key === 'End' && !abierto.buscar) { e.preventDefault(); activar(items.length - 1); }
        else if (e.key === 'Enter' || (e.key === ' ' && select.multiple && e.target !== abierto.buscar)) { e.preventDefault(); elegir(items[activa]); }
        else if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); cerrar(true); } // no cierra el modal de atrás
        else if (e.key === 'Tab') cerrar(true);
    };
    const colocar = () => {
        if (!abierto) return;
        const ancla = abierto.boton || abierto.select;
        if (!ancla.isConnected || !ancla.getClientRects().length) { cerrar(false); return; }
        const r = ancla.getBoundingClientRect();
        const vv = window.visualViewport; // con el teclado del celular abierto, lo visible es más bajo
        const techo = vv ? vv.offsetTop : 0, piso = vv ? vv.offsetTop + vv.height : window.innerHeight;
        if (r.bottom < techo || r.top > piso) { cerrar(false); return; } // el desplegable salió de la vista
        const p = abierto.panel, ancho = document.documentElement.clientWidth;
        const w = Math.min(Math.max(r.width, 240), ancho - 16);
        const abajo = piso - r.bottom - 8, arriba = r.top - techo - 8;
        const haciaAbajo = abajo >= 220 || abajo >= arriba;
        p.style.width = `${w}px`;
        p.style.left = `${Math.min(Math.max(8, r.left), ancho - w - 8)}px`;
        p.style.maxHeight = `${Math.max(150, Math.min(340, haciaAbajo ? abajo : arriba))}px`;
        p.style.top = `${haciaAbajo ? r.bottom + 4 : r.top - 4 - p.offsetHeight}px`;
    };
    const cerrar = (devolverFoco) => {
        if (!abierto) return;
        const { select, boton, panel } = abierto;
        abierto = null;
        panel.remove();
        (boton || select).setAttribute('aria-expanded', 'false');
        if (devolverFoco && punteroFino.matches) (boton || select).focus({ preventScroll: true });
    };

    // ---------- Quién abre la lista ----------
    // Clic (o toque) en un desplegable con muchas opciones: esta lista en vez de la del navegador
    document.addEventListener('mousedown', (e) => {
        if (e.button !== 0 || !(e.target instanceof Element)) return;
        const s = e.target.closest('select');
        if (!califica(s)) return;
        e.preventDefault();
        if (abierto?.select === s) cerrar(true);
        else abrir(s);
    }, true);
    // Teclado sobre el desplegable: Espacio, Enter, F4 o Alt+flecha abren la lista (las flechas solas cambian la opción, como siempre)
    document.addEventListener('keydown', (e) => {
        const s = e.target;
        if (abierto?.select === s || !califica(s)) return;
        if (e.key === ' ' || e.key === 'Enter' || e.key === 'F4' || (e.altKey && (e.key === 'ArrowDown' || e.key === 'ArrowUp'))) {
            e.preventDefault();
            abrir(s);
        }
    }, true);
    // Fuera de la lista: se cierra; al desplazar o cambiar el tamaño, se vuelve a ubicar
    document.addEventListener('pointerdown', (e) => {
        if (abierto && !abierto.panel.contains(e.target) && !(abierto.boton || abierto.select).contains(e.target)) cerrar(false);
    }, true);
    document.addEventListener('scroll', (e) => { if (abierto && !abierto.panel.contains(e.target)) colocar(); }, { capture: true, passive: true });
    window.addEventListener('resize', colocar);
    window.visualViewport?.addEventListener('resize', colocar);
    document.addEventListener('hide.bs.modal', () => cerrar(false));

    document.querySelectorAll('select[multiple][data-sgs-multiple]').forEach(iniciarMultiple);
    window.sgsOpciones = { refrescar };
})();
