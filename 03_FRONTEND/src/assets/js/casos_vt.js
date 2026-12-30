// 03_FRONTEND/src/assets/js/casos_vt.js - Casos de visita técnica (2026-12-24; completo el 2026-12-28; por ahora solo Lima).
// Pantalla: pages/casos_vt.php; API: api/casos_vt.php (ahí se validan todas las reglas; aquí solo se muestra lo que toca).
// - Lista de 50 en 50 con filtros y pestañas por tipo de VT.
// - Tablero (escritorio): supervisores de campo en turno hoy con sus casos pendientes; se arrastra una tarjeta a un supervisor
//   (derivar) o a «Por asignar». Se actualiza cada 60 s solo si está a la vista (nunca con la pestaña oculta).
// - 2026-12-28: estado de cada supervisor (en supervisión, disponible, en pausa…), filtros por estado y distrito y «Ver mapa»
//   (permiso «Mapa de supervisores»): su foto en el mapa con el color de su estado y, al costado, la leyenda y la lista.
// - Ventana del caso: muestra cada bloque según lo elegido (como el prototipo del equipo VT) y deja editar solo lo que a cada
//   quien le toca: escritorio todo, campo su parte, Back Office su solicitud mientras siga «Por revisar».
// - 2026-12-29: el perfil «Vista Post venta» (permiso «Ver Post venta») solo mira los casos de Post venta: sin pestañas de tipo
//   ni botones de cambio.
// - 2026-12-30: «Borrar caso» en la ventana del caso (permiso «Borrar casos»: líder técnico y escritorio), con el motivo.
(() => {
    const $ = (id) => document.getElementById(id);
    if (!$('casosVt')) return;
    const D = window.SGS_CASOS_VT, P = D.permisos;
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const fecha = (v) => { const [a, m, d] = String(v || '').slice(0, 10).split('-'); return d ? `${d}/${m}/${a}` : '—'; };
    const fechaHora = (v) => (v ? `${fecha(v)} ${String(v).slice(11, 16)}` : '—');
    const hace = (m) => (m < 60 ? `hace ${m} min` : `hace ${Math.floor(m / 60)} h ${m % 60} min`);
    const mapa = (co) => (co ? `<a class="cvt-mapa" href="https://www.google.com/maps?q=${encodeURIComponent(co)}" target="_blank" rel="noopener"><i class="bi bi-geo-alt me-1"></i>Ver mapa</a>` : '');
    const COLOR = Object.assign({}, ...Object.values(D.estados));
    const insignia = (texto, color) => `<span class="badge bg-${color}">${esc(texto)}</span>`;
    const causa = (c) => c.motivo_cancelacion || c.solicitud || '';
    const pedir = async (url, datos) => {
        const r = await (await fetch(url, datos ? { method: 'POST', body: datos } : {})).json().catch(() => null);
        if (!r) throw new Error('No se pudo conectar. Inténtalo otra vez.');
        if (r.status !== 'success') throw Object.assign(new Error(r.message || 'No se pudo completar.'), { campo: r.campo });
        return r;
    };
    const avisar = (e) => window.showToast?.(e.message, 'error');
    const listo = (m) => window.showToast?.(m, 'success');
    // 2026-12-29: el supervisor de campo inicia el caso (sale en la Línea de tiempo) y escritorio ve desde cuándo lo atiende
    const desde = (v) => (String(v).slice(0, 10) === D.hoy ? String(v).slice(11, 16) : fechaHora(v)); // hora de hoy, o fecha y hora
    const enAtencion = '<span class="badge sgs-badge-caso"><i class="bi bi-house-door me-1" aria-hidden="true"></i>En atención</span>';
    // Estado OT: estado en Phoenix de la última orden del ticket (2026-12-29): verde finalizada, rojo cancelada o anulada, amarillo
    // agendada o pendiente, naranja iniciada; siempre con el texto del estado
    const phoenixColor = (e) => { const x = String(e || '').toUpperCase();
        return x.startsWith('FINALIZ') ? 'success' : /CANCEL|ANUL/.test(x) ? 'danger' : x.startsWith('INICI') ? 'primary' : /AGEND|PENDIENT|REGEST|REPROG/.test(x) ? 'warning' : 'secondary'; };
    const phoenixInsignia = (ph) => insignia(ph.estado || 'Sin estado', phoenixColor(ph.estado));
    const haceDesde = (v) => { const m = Math.max(0, Math.round((Date.now() - new Date(String(v).replace(' ', 'T'))) / 60000)); return m < 1 ? 'recién' : m >= 1440 ? `el ${fechaHora(v)}` : hace(m); };
    const elegidos = (id) => [...($(id)?.selectedOptions || [])].map((o) => o.value); // filtros de varias opciones (2026-12-29)

    // Supervisores de campo (escritorio y líderes): turno de hoy, último registro y casos pendientes
    let supervisores = D.supervisores, supervisoresEn = Date.now();
    const supervisor = (id) => supervisores.find((s) => s.id === id);
    const ubicTexto = (s) => (s?.ultimo ? `${s.ultimo.lugar}${s.ultimo.direccion ? ', ' + s.ultimo.direccion : ''} (${hace(s.ultimo.minutos)})` : 'Sin registros hoy');
    const refrescarSupervisores = async () => {
        try { supervisores = (await pedir('api/casos_vt.php?action=supervisores')).data; supervisoresEn = Date.now(); } catch (e) { avisar(e); }
    };

    // ---------- Lista ----------
    const filtro = { tipo: '', offset: 0 };
    let turno = 0, espera = 0, listaVieja = false;
    const celdaCaso = (c) => `<button type="button" class="btn btn-link p-0 cvt-link" data-cvt-ver="${c.id}">${esc(c.codigo)}</button>`
        + (c.tipo === 'Back Office'
            ? `<small class="d-block">${esc(c.solicitante_nombre)}</small><small class="d-block text-muted">DNI ${esc(c.solicitante_dni)}</small>`
            : `<small class="d-block">${esc(c.ticket || 'Sin ticket')}</small><small class="d-block text-muted">${esc([c.partner, c.cuadrilla].filter(Boolean).join(', ') || '—')}</small>`)
        + `<small class="d-block text-muted">Registró ${esc(c.registrado_por)} · ${fechaHora(c.fecha_registro)}</small>`;
    // Columna «Estado OT» (2026-12-29, pedido del usuario: «que parezca una columna más como estado OT»): estado, desde cuándo y la OT
    const celdaOt = (c) => {
        const ph = c.phoenix;
        if (!ph) return `<span class="text-muted">${c.tipo === 'Back Office' ? '—' : 'Sin ticket'}</span>`;
        if (!ph.revisado) return '<span class="text-muted">Por consultar</span>';
        if (!ph.ordenes) return '<span class="text-muted">No está en Phoenix</span>';
        return phoenixInsignia(ph) + (ph.desde ? `<small class="d-block">Desde ${desde(ph.desde)}</small>` : '')
            + `<small class="d-block text-muted">OT ${esc(ph.orden)}${ph.ordenes > 1 ? ` · ${ph.ordenes} órdenes` : ''}</small>`;
    };
    const celdaEscritorio = (c) => (c.estado_escritorio ? insignia(c.estado_escritorio, COLOR[c.estado_escritorio] || 'primary') : insignia('Por revisar', 'warning'))
        + (c.fecha_visita ? `<small class="d-block">Visita: ${fecha(c.fecha_visita)}</small>` : '')
        + (c.autorizacion ? `<small class="d-block text-muted">${esc(c.autorizacion)}</small>` : '')
        + (P.todos || P.postventa ? `<small class="d-block text-muted">${c.escritorio ? 'A cargo: ' + esc(c.escritorio) : 'En la bandeja de escritorio'}</small>` : '');
    const celdaSupervisor = (c) => {
        if (!c.supervisor) return '<span class="text-muted">Sin asignar</span>';
        const s = supervisor(c.supervisor_id);
        return `<div class="fw-bold">${esc(c.supervisor)}</div>`
            // en el cuadro, solo el lugar y hace cuánto (2026-12-30): la dirección completa está en la ventana del caso y en «Ver mapa»
            + (P.gestionar || P.todos ? `<small class="d-block text-muted">Último registro: ${s?.ultimo ? `${esc(s.ultimo.lugar)} (${hace(s.ultimo.minutos)})` : 'sin registros hoy'}</small>${s?.ultimo ? mapa(s.ultimo.coordenada) : ''}` : '');
    };
    const estadoCampo = (c) => { // de un caso derivado a campo
        if (c.estado_campo === 'En validación') return insignia('En validación', 'warning');
        let h = c.estado_campo ? insignia(c.estado_campo, COLOR[c.estado_campo] || 'primary')
            : c.atencion_inicio ? `${enAtencion}<small class="d-block">Desde las ${desde(c.atencion_inicio)}</small>` : insignia('Pendiente de atención', 'warning');
        if (c.estado_campo && !P.solo_bo) {
            h += `<small class="d-block">${c.validacion_campo === 'Confirmado' ? '<i class="bi bi-check2-circle me-1"></i>Confirmado'
                : c.puede.validar ? `<button type="button" class="btn btn-link p-0 cvt-link" data-cvt-ver="${c.id}">Validar</button>` : 'Por validar'}</small>`;
        } else if (c.devuelto) h += '<small class="d-block text-danger">Devuelto por escritorio</small>';
        if (c.fecha_visita_campo) h += `<small class="d-block">Visita: ${fecha(c.fecha_visita_campo)}</small>`;
        if (c.autorizacion_campo) h += `<small class="d-block text-muted">${esc(c.autorizacion_campo)}</small>`;
        if (c.puede.iniciar) h += `<div class="mt-1"><button type="button" class="btn btn-win btn-sm" data-cvt-iniciar="${c.id}"><i class="bi bi-play-fill me-1" aria-hidden="true"></i>Iniciar caso</button></div>`;
        return h;
    };
    // «Campo» (2026-12-30): el supervisor y el estado de campo en una sola columna
    const celdaCampo = (c) => (c.estado_escritorio === D.derivado ? `${celdaSupervisor(c)}<div class="mt-1">${estadoCampo(c)}</div>`
        : c.supervisor ? celdaSupervisor(c) : '<span class="text-muted">No aplica</span>');
    // Cuadro de 6 columnas (2026-12-30, pedido del usuario: «ordenar para que alcance todo en un cuadro bien ordenadito»; estilos en la
    // sección 88): el registro va en «Caso» y los tres estados (escritorio, campo y Phoenix) seguidos al final. Cada celda es un solo
    // bloque: en celular, la etiqueta a la izquierda y el bloque a la derecha.
    const COLUMNAS = P.solo_bo ? 5 : 6; // Back Office no tiene «Estado OT» (sus casos no tienen ticket)
    const celda = (etiqueta, html) => `<td data-label="${etiqueta}"><div>${html}</div></td>`;
    const fila = (c) => `<tr>${celda('Caso', celdaCaso(c))}`
        + celda('Tipo y motivo', `<div class="fw-bold">${esc(c.tipo)}</div><small>${esc(causa(c))}</small>`)
        + celda('Cliente', `<div class="fw-bold">${esc(c.distrito)}</div><small class="d-block text-muted">${esc(c.direccion)}</small>${mapa(c.coordenada)}`)
        + celda('Escritorio', celdaEscritorio(c)) + celda('Campo', celdaCampo(c)) + (P.solo_bo ? '' : celda('Estado OT', celdaOt(c))) + '</tr>';
    const FILTROS = [['estado', 'cvtFiltroEstado'], ['supervisor', 'cvtFiltroSup'], ['registrado', 'cvtFiltroReg']];
    const hayFiltros = () => !!($('cvtBuscar').value.trim() || FILTROS.some(([, id]) => elegidos(id).length));
    const vacio = () => (hayFiltros() ? 'Ningún caso coincide con los filtros.' : P.solo_bo ? 'Aún no registras solicitudes.'
        : P.solo_postventa ? 'No hay casos de Post venta.' : !P.gestionar && !P.todos ? 'No tienes casos asignados.' : 'No hay casos.');
    const cargar = async (mas = false) => {
        filtro.offset = mas ? filtro.offset + 50 : 0;
        const yo = ++turno;
        const p = new URLSearchParams({ action: 'lista', tipo: filtro.tipo, offset: filtro.offset, q: $('cvtBuscar').value.trim() });
        FILTROS.forEach(([k, id]) => elegidos(id).forEach((v) => p.append(`${k}[]`, v)));
        try {
            const r = await pedir(`api/casos_vt.php?${p}`);
            if (yo !== turno) return; // llegó una respuesta más nueva
            const html = r.data.map(fila).join('');
            if (mas) $('cvtLista').insertAdjacentHTML('beforeend', html);
            else $('cvtLista').innerHTML = html || `<tr><td colspan="${COLUMNAS}" class="text-muted"><i class="bi bi-inbox me-1"></i>${vacio()}</td></tr>`;
            $('cvtMasCaja').classList.toggle('d-none', !r.hay_mas);
            const total = Object.values(r.por_tipo).reduce((a, b) => a + b, 0);
            document.querySelectorAll('[data-cvt-tipo]').forEach((b) => { b.querySelector('.sgs-seg-count').textContent = b.dataset.cvtTipo ? r.por_tipo[b.dataset.cvtTipo] ?? 0 : total; });
            const n = filtro.tipo ? r.por_tipo[filtro.tipo] ?? 0 : total;
            $('cvtContador').textContent = `${n} ${P.solo_bo ? (n === 1 ? 'solicitud' : 'solicitudes') : (n === 1 ? 'caso' : 'casos')}`;
            if (mas) return;
            if (r.por_validar !== undefined) {
                const pv = r.por_validar;
                $('cvtPorValidar').hidden = !pv || elegidos('cvtFiltroEstado').includes('Por validar');
                $('cvtPorValidarTexto').textContent = `${pv === 1 ? '1 estado de campo espera' : pv + ' estados de campo esperan'} validación de escritorio.`;
            }
            if (r.registrantes && $('cvtFiltroReg')) {
                const sel = $('cvtFiltroReg'), antes = elegidos('cvtFiltroReg');
                sel.innerHTML = r.registrantes.map(([id, nombre]) => `<option value="${id}"${antes.includes(String(id)) ? ' selected' : ''}>${esc(nombre)}</option>`).join('');
                window.sgsOpciones?.refrescar(sel);
            }
        } catch (e) { avisar(e); }
    };
    $('cvtBuscar').addEventListener('input', () => { clearTimeout(espera); espera = setTimeout(cargar, 400); });
    // Cada opción marcada se aplica sola (sin botón «Filtrar»); varias seguidas esperan un instante y piden una sola vez
    FILTROS.forEach(([, id]) => $(id)?.addEventListener('change', () => { clearTimeout(espera); espera = setTimeout(cargar, 250); }));
    const desmarcar = (id, valor = null) => { const s = $(id); if (!s) return; [...s.options].forEach((o) => { o.selected = o.value === valor; }); window.sgsOpciones?.refrescar(s); };
    $('cvtLimpiar').addEventListener('click', () => {
        $('cvtBuscar').value = '';
        FILTROS.forEach(([, id]) => desmarcar(id));
        cargar();
    });
    document.querySelectorAll('[data-cvt-tipo]').forEach((b) => b.addEventListener('click', () => {
        document.querySelectorAll('[data-cvt-tipo]').forEach((x) => x.classList.toggle('active', x === b));
        filtro.tipo = b.dataset.cvtTipo;
        cargar();
    }));
    $('cvtMas').addEventListener('click', () => cargar(true));
    $('cvtVerPorValidar').addEventListener('click', () => { desmarcar('cvtFiltroEstado', 'Por validar'); cargar(); });
    document.addEventListener('click', (e) => {
        const ver = e.target.closest('[data-cvt-ver]');
        if (ver && $('casosVt').contains(ver)) abrir(+ver.dataset.cvtVer);
        const ini = e.target.closest('[data-cvt-iniciar]');
        if (ini && $('casosVt').contains(ini)) atencion(+ini.dataset.cvtIniciar, 'iniciar', ini);
    });

    // ---------- Tablero de supervisores (escritorio) ----------
    let vista = 'lista', tablero = null, carga = 'todos';
    const iniciales = (n) => String(n).split(/\s+/).filter(Boolean).slice(0, 2).map((x) => x[0]).join('').toUpperCase();
    const nombreCorto = (n) => { // «NOMBRES APELLIDO1 APELLIDO2» → «Nombre Apellido1» (la misma regla del mapa del Dashboard)
        const w = String(n || '').trim().toLowerCase().split(/\s+/).filter(Boolean);
        return (w.length >= 3 ? [w[0], w[w.length - 2]] : w).map((x) => x.charAt(0).toUpperCase() + x.slice(1)).join(' ');
    };
    // Estado de cada supervisor de campo (2026-12-28). Orden: terminó su turno, en pausa (almuerzo, break, reunión, capacitación),
    // en supervisión, en remoto o disponible. El color sale de la clase cvt-estado--clave (sgs-theme.css, sección 84) y cada estado
    // lleva además su ícono, para no depender solo del color.
    const ESTADOS = [['supervision', 'En supervisión'], ['caso', 'En caso VT'], ['disponible', 'Disponible'], ['almuerzo', 'En almuerzo'], ['break', 'En break'],
        ['reunion', 'En reunión'], ['capacitacion', 'En capacitación'], ['remoto', 'En remoto'], ['fin', 'Terminó su turno']];
    const TEXTO_ESTADO = Object.fromEntries(ESTADOS);
    const ICONO = { supervision: 'bi-clipboard-check', caso: 'bi-house-door-fill', disponible: 'bi-check-lg', almuerzo: 'bi-cup-hot', break: 'bi-pause-fill',
        reunion: 'bi-people-fill', capacitacion: 'bi-mortarboard-fill', remoto: 'bi-house-fill', fin: 'bi-moon-fill' };
    const PAUSAS = { 'En almuerzo': 'almuerzo', 'En break': 'break', 'En reunión': 'reunion', 'En capacitación': 'capacitacion' };
    const enPausa = (k) => Object.values(PAUSAS).includes(k);
    const estadoDe = (s) => (s.fin ? 'fin' : PAUSAS[s.estado] || (s.supervision ? 'supervision' : s.caso ? 'caso' : s.estado === 'En remoto' ? 'remoto' : 'disponible'));
    const contarEstados = (lista) => lista.reduce((c, s) => { const k = estadoDe(s); c[k] = (c[k] || 0) + 1; return c; }, {});
    const distritoSup = (s) => s.supervision?.lugar || s.caso?.lugar || (s.ultimo && s.ultimo.lugar !== 'Inicio de turno' ? s.ultimo.lugar : '');
    const insigniaEstado = (s) => `<span class="badge cvt-estado cvt-estado--${estadoDe(s)}">${esc(TEXTO_ESTADO[estadoDe(s)])}</span>`;
    const foto = (s, extra = '') => {
        const k = estadoDe(s);
        return `<span class="cvt-foto cvt-estado--${k}${extra ? ' ' + extra : ''}" aria-hidden="true"><span class="cvt-foto-img">`
            + `${s.foto ? `<img src="${esc(s.foto)}" alt="" loading="lazy">` : esc(iniciales(s.nombre))}</span><i class="bi ${ICONO[k]} cvt-foto-icono"></i></span>`;
    };
    let distrito = '';
    const pintarDistritos = (enTurno) => { // el distrito de su supervisión de ahora o el de su último registro
        const sel = $('cvtFiltroDistrito');
        if (!sel) return;
        const lugares = [...new Set(enTurno.map(distritoSup).filter(Boolean))].sort((a, b) => a.localeCompare(b, 'es'));
        if (distrito && !lugares.includes(distrito)) lugares.unshift(distrito);
        sel.innerHTML = '<option value="">Todos los distritos</option>'
            + lugares.map((l) => `<option value="${esc(l)}"${l === distrito ? ' selected' : ''}>${esc(l)}</option>`).join('');
    };
    // Caso en campo de otro supervisor de escritorio (2026-12-28, pedido del usuario): no se abre ni se mueve, pero se ve que ese
    // supervisor de campo ya está ocupado, cuál es el caso y quién se lo derivó.
    const cuantos = (n) => (n === 1 ? 'un caso' : `${n} casos`);
    const textoAjeno = (a) => `${a.codigo} (${a.escritorio ? 'de ' + nombreCorto(a.escritorio) : 'sin escritorio a cargo'})`;
    const ajeno = (a) => `<div class="cvt-ajeno" title="Caso de otro supervisor de escritorio: no puedes abrirlo"><i class="bi bi-lock" aria-hidden="true"></i>
        <div><b>${esc(a.codigo)}</b> · ${esc(a.tipo)}<small>${a.escritorio ? 'Se lo derivó ' + esc(nombreCorto(a.escritorio)) : 'Sin supervisor de escritorio a cargo'}`
        + `${a.asignado_en ? ' · ' + fechaHora(a.asignado_en) : ''}</small></div></div>`;
    const tarjeta = (c, enTurno) => `<div class="cvt-caso" data-cvt-caso="${c.id}">
        <div class="cvt-caso-cab"><button type="button" class="btn btn-link p-0 cvt-link" data-cvt-ver="${c.id}">${esc(c.codigo)}</button>
            ${insignia(c.tipo, c.tipo === 'Back Office' ? 'secondary' : 'primary')}
            ${c.puede.mover ? '<span class="cvt-asa" title="Arrastrar" aria-hidden="true"><i class="bi bi-grip-vertical"></i></span>' : ''}</div>
        <div class="cvt-caso-causa">${esc(causa(c))}</div>
        <div class="cvt-caso-ubi">${esc(c.distrito)}, ${esc(c.direccion)}</div>
        <small class="text-muted d-block">${c.asignado_en ? 'Asignado: ' + fechaHora(c.asignado_en) : 'Registrado: ' + fechaHora(c.fecha_registro)}</small>
        ${c.atencion_inicio ? `<div class="mt-1">${enAtencion} <small>desde las ${desde(c.atencion_inicio)}</small></div>` : ''}
        ${c.puede.mover ? `<select class="form-select form-select-sm mt-2" data-cvt-mover="${c.id}" aria-label="Mover ${esc(c.codigo)} a otro supervisor">
            <option value="-">Mover a…</option>${c.supervisor_id ? '<option value="0">Por asignar</option>' : ''}
            ${enTurno.filter((s) => s.id !== c.supervisor_id).map((s) => `<option value="${s.id}">${esc(s.nombre)}${s.activos ? ` (${s.activos === 1 ? '1 caso' : s.activos + ' casos'})` : ''}</option>`).join('')}</select>` : ''}
    </div>`;
    const pintarTablero = () => {
        if (!tablero) return;
        const { casos, hoy } = tablero;
        // 2026-12-28: quien ya terminó su turno deja de salir en el tablero (antes seguía como «en turno» y se le podía derivar)
        const enTurno = supervisores.filter((s) => s.turno && !s.fin), ocupados = enTurno.filter((s) => s.activos > 0);
        const terminaron = supervisores.filter((s) => s.fin);
        // Pendientes de quien no está en el tablero: sin turno hoy, ya terminó su turno o ya no atiende casos (cambió de perfil o se dio de baja)
        const fuera = supervisores.filter((s) => (!s.turno || s.fin) && s.activos > 0).map((s) => ({ ...s, motivo: s.fin ? 'terminó su turno' : 'sin turno' }));
        const deCampo = new Set(supervisores.map((s) => s.id)), sinCampo = {};
        casos.forEach((c) => {
            if (c.supervisor_id && !deCampo.has(c.supervisor_id) && c.estado_escritorio === D.derivado && !c.estado_campo) {
                (sinCampo[c.supervisor_id] ??= { id: c.supervisor_id, nombre: c.supervisor, activos: 0, motivo: 'ya no atiende casos' }).activos++;
            }
        });
        fuera.push(...Object.values(sinCampo));
        const cuenta = contarEstados(enTurno), pausa = Object.values(PAUSAS).reduce((n, k) => n + (cuenta[k] || 0), 0);
        const partes = [[cuenta.supervision, 'en supervisión'], [cuenta.caso, 'en caso VT'], [cuenta.disponible, cuenta.disponible === 1 ? 'disponible' : 'disponibles'],
            [pausa, 'en pausa'], [cuenta.remoto, 'en remoto']].filter(([n]) => n).map(([n, t]) => `${n} ${t}`);
        $('cvtResumen').innerHTML = `<b>${enTurno.length} en turno hoy, ${esc(hoy)}${partes.length ? ':' : '.'}</b> ${partes.join(', ')}${partes.length ? '.' : ''}`
            + (ocupados.length ? ` ${ocupados.length} con casos pendientes.` : '')
            + (terminaron.length ? ` ${terminaron.length} ya ${terminaron.length === 1 ? 'terminó su turno' : 'terminaron su turno'}.` : '')
            + (fuera.length ? `<div class="text-danger small mt-1"><i class="bi bi-exclamation-triangle me-1"></i>Casos pendientes que nadie atiende hoy: ${fuera.map((s) => `${esc(s.nombre)} (${s.activos}, ${s.motivo})`).join(', ')}.
                <button type="button" class="btn btn-link p-0 cvt-link" data-cvt-ver-sup="${fuera[0].id}" data-cvt-nombre="${esc(fuera[0].nombre)}">Ver casos</button></div>` : '')
            + (tablero.hay_mas ? '<div class="small text-muted mt-1">Se muestran los 300 casos abiertos más recientes.</div>' : '');
        const bandeja = casos.filter((c) => !c.estado_escritorio);
        $('cvtBandejaTotal').textContent = bandeja.length;
        $('cvtBandeja').innerHTML = bandeja.map((c) => tarjeta(c, enTurno)).join('')
            || '<p class="text-muted small mb-0">No hay casos por asignar. Suelta aquí una tarjeta para quitarle el supervisor.</p>';
        pintarDistritos(enTurno);
        const lista = enTurno.filter((s) => (carga === 'todos' || carga === estadoDe(s) || (carga === 'pausa' && enPausa(estadoDe(s))))
            && (!distrito || distritoSup(s) === distrito));
        $('cvtBoard').innerHTML = lista.map((s) => {
            const suyos = casos.filter((c) => c.supervisor_id === s.id && c.estado_escritorio === D.derivado && !c.estado_campo), otros = s.ajenos || [];
            return `<article class="card p-3 cvt-sup" data-cvt-drop="${s.id}">
                <header class="cvt-sup-cab">${foto(s)}
                    <div class="cvt-sup-nombre"><div class="fw-bold">${esc(s.nombre)}</div>
                        <small class="text-muted">Turno desde ${esc(s.turno)} · ${s.activos ? `${s.activos} ${s.activos === 1 ? 'caso' : 'casos'}` : 'sin casos'}</small></div>
                    ${insigniaEstado(s)}</header>
                ${s.supervision ? `<div class="cvt-sup-ahora"><i class="bi bi-clipboard-check me-1"></i>En supervisión desde las ${esc(s.supervision.desde)}${s.supervision.lugar ? ' · ' + esc(s.supervision.lugar) : ''}</div>` : ''}
                ${s.caso ? `<div class="cvt-sup-ahora is-caso"><i class="bi bi-house-door me-1"></i>Atiende ${esc(s.caso.codigo)} desde las ${esc(s.caso.desde)}${s.caso.lugar ? ' · ' + esc(s.caso.lugar) : ''}</div>` : ''}
                <div class="cvt-sup-ubi"><small class="text-muted d-block">Último registro${s.ultimo ? ' ' + hace(s.ultimo.minutos) : ''}</small>
                    ${s.ultimo ? `<b>${esc(s.ultimo.lugar)}</b> ${esc(s.ultimo.direccion)} ${mapa(s.ultimo.coordenada)}` : '<b>Sin registros hoy</b>'}</div>
                <div class="cvt-casos">${suyos.map((c) => tarjeta(c, enTurno)).join('')}${otros.map(ajeno).join('')}
                    ${suyos.length || otros.length ? '' : '<div class="cvt-libre">Sin casos pendientes. Suelta aquí una tarjeta.</div>'}</div>
                ${s.activos > suyos.length + otros.length ? `<small class="text-muted d-block mt-2">${s.activos - suyos.length - otros.length} más de otro supervisor de escritorio.</small>` : ''}
            </article>`;
        }).join('') || `<div class="card p-3 text-muted">${enTurno.length ? 'No hay supervisores con esta condición.' : 'Ningún supervisor de campo inició turno hoy.'}</div>`;
    };
    const cargarTablero = async () => {
        try {
            tablero = await pedir('api/casos_vt.php?action=tablero');
            supervisores = tablero.supervisores;
            supervisoresEn = Date.now();
            pintarTablero();
            if (mapaAbierto()) pintarMapa();
        } catch (e) { avisar(e); }
    };
    const ponerVista = (v) => {
        vista = P.gestionar && v === 'tablero' ? 'tablero' : 'lista';
        document.querySelectorAll('[data-cvt-vista]').forEach((b) => b.classList.toggle('active', b.dataset.cvtVista === vista));
        $('cvtVistaLista').hidden = vista !== 'lista';
        if ($('cvtVistaTablero')) $('cvtVistaTablero').hidden = vista !== 'tablero';
        ['cvtFiltros', 'cvtTipos', 'cvtContador'].forEach((id) => { if ($(id)) $(id).hidden = vista !== 'lista'; });
        history.replaceState(null, '', location.pathname + location.search + (vista === 'tablero' ? '#tablero' : ''));
        if (vista === 'tablero') cargarTablero();
        else if (listaVieja) { listaVieja = false; cargar(); }
    };
    document.querySelectorAll('[data-cvt-vista]').forEach((b) => b.addEventListener('click', () => ponerVista(b.dataset.cvtVista)));
    document.querySelectorAll('[data-cvt-carga]').forEach((b) => b.addEventListener('click', () => {
        carga = b.dataset.cvtCarga;
        document.querySelectorAll('[data-cvt-carga]').forEach((x) => x.classList.toggle('active', x === b));
        pintarTablero();
    }));
    $('cvtActualizar')?.addEventListener('click', cargarTablero);
    $('cvtFiltroDistrito')?.addEventListener('change', (e) => { distrito = e.target.value; pintarTablero(); });

    // ---------- Mapa de supervisores (2026-12-28, pedido del usuario) ----------
    // Cada supervisor en turno es su foto con un aro del color de su estado y su ícono. Al costado, la leyenda de estados (pulsar =
    // ver solo ese estado) y la lista de supervisores (pulsar = ubicarlo). Los casos por asignar con coordenada son alfileres rojos.
    // Leaflet se descarga solo al abrir el mapa; se actualiza con el tablero (cada 60 s, solo a la vista).
    const mapaEl = $('cvtMapaModal');
    const M = { mapa: null, capa: null, marcas: {}, solo: '', encuadrado: false, abierto: null };
    const LIMA = [-12.06, -77.03];
    const mapaAbierto = () => Boolean(mapaEl?.classList.contains('show'));
    const cargarLeaflet = () => (window.L ? Promise.resolve() : new Promise((ok, falla) => {
        const base = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet';
        const css = document.createElement('link');
        css.rel = 'stylesheet';
        css.href = base + '.css';
        document.head.append(css);
        const js = document.createElement('script');
        js.src = base + '.js';
        js.onload = ok;
        js.onerror = falla;
        document.head.append(js);
    }));
    const punto = (txt) => { const [a, b] = String(txt || '').split(',').map(Number); return Number.isFinite(a) && Number.isFinite(b) && (a || b) ? [a, b] : null; };
    const cuando = (p) => `${p.fuente === 'GPS del celular' ? 'GPS' : p.fuente} ${hace(p.minutos)}${p.precision ? ` (±${p.precision} m)` : ''}`;
    const filaPop = (etq, val) => (val ? `<div class="sgs-mapa-pop-filaPop"><span>${etq}</span><strong>${esc(val)}</strong></div>` : '');
    const popSup = (s) => `<div class="sgs-mapa-pop">
        <div class="sgs-mapa-pop-titulo"><i class="bi bi-person"></i>${esc(s.nombre)}</div>
        <div class="sgs-mapa-pop-lugar">${esc(TEXTO_ESTADO[estadoDe(s)])}${estadoDe(s) === 'supervision' ? ' desde las ' + esc(s.supervision.desde) : estadoDe(s) === 'caso' ? ' desde las ' + esc(s.caso.desde) : ''}</div>
        ${filaPop('Supervisión', s.supervision ? [s.supervision.codigo, s.supervision.lugar].filter(Boolean).join(' · ') : '')}${filaPop('Dirección', s.supervision?.direccion)}
        ${filaPop('Caso VT', s.caso ? [s.caso.codigo, s.caso.lugar].filter(Boolean).join(' · ') : '')}
        ${filaPop('Turno', `desde las ${s.turno}`)}${filaPop('Casos pendientes', String(s.activos))}${filaPop('Ubicación', cuando(s.posicion))}</div>`;
    const popCaso = (c) => `<div class="sgs-mapa-pop">
        <div class="sgs-mapa-pop-titulo"><i class="bi bi-geo-alt"></i>${esc(c.codigo)}</div>
        <div class="sgs-mapa-pop-lugar">Por asignar · ${esc(c.distrito)}</div>${filaPop('Causa', causa(c))}${filaPop('Dirección', c.direccion)}
        <button type="button" class="btn btn-win btn-sm w-100 mt-2" data-cvt-mapa-caso="${c.id}"><i class="bi bi-box-arrow-up-right me-1"></i>Ver caso</button></div>`;
    // Nombre bajo cada foto solo si no tapa otra foto ni otro nombre (primero los de ubicación reciente); al acercar el mapa salen más.
    const acomodarNombres = () => {
        const marcas = Object.values(M.marcas).map((m) => ({ m, p: M.mapa.latLngToContainerPoint(m.getLatLng()), el: m.getElement()?.querySelector('.cvt-marca-nombre') }));
        const cajas = marcas.map(({ p }) => [p.x - 22, p.y - 22, p.x + 22, p.y + 22]);
        const choca = (a) => cajas.some((b) => a[0] < b[2] && b[0] < a[2] && a[1] < b[3] && b[1] < a[3]);
        marcas.sort((a, b) => b.m.options.zIndexOffset - a.m.options.zIndexOffset).forEach(({ p, el }) => {
            if (!el) return;
            el.hidden = false; // visible para medirlo
            const caja = [p.x - el.offsetWidth / 2, p.y + 27, p.x + el.offsetWidth / 2, p.y + 27 + el.offsetHeight];
            el.hidden = choca(caja);
            if (!el.hidden) cajas.push(caja);
        });
    };
    const pintarMapa = () => {
        if (!M.mapa || !tablero) return;
        const enTurno = supervisores.filter((s) => s.turno && !s.fin), cuenta = contarEstados(enTurno);
        if (M.solo && !cuenta[M.solo]) M.solo = '';
        const casos = tablero.casos.filter((c) => !c.estado_escritorio && punto(c.coordenada));
        $('cvtMapaEstados').innerHTML = `<button type="button" class="cvt-mapa-estado${M.solo ? '' : ' active'}" data-cvt-mapa-estado="">Todos<small>${enTurno.length}</small></button>`
            + ESTADOS.filter(([k]) => cuenta[k]).map(([k, t]) => `<button type="button" class="cvt-mapa-estado${M.solo === k ? ' active' : ''}" data-cvt-mapa-estado="${k}"`
                + ` title="${M.solo === k ? 'Ver todos' : 'Ver solo: ' + t}"><span class="cvt-leyenda cvt-estado--${k}"><i class="bi ${ICONO[k]}"></i></span>${t}<small>${cuenta[k]}</small></button>`).join('')
            + (casos.length ? `<span class="cvt-mapa-estado is-fijo"><i class="bi bi-geo-alt-fill cvt-pin-caso"></i>Casos por asignar<small>${casos.length}</small></span>` : '');
        const visibles = enTurno.filter((s) => !M.solo || estadoDe(s) === M.solo);
        $('cvtMapaLista').innerHTML = visibles.map((s) => {
            const p = punto(s.posicion?.coordenada), lugar = distritoSup(s);
            return `<button type="button" class="cvt-mapa-item" data-cvt-mapa-sup="${s.id}"${p ? '' : ' disabled'}>${foto(s)}<span class="cvt-mapa-item-texto">`
                + `<b>${esc(s.nombre)}</b><small>${esc(TEXTO_ESTADO[estadoDe(s)])}${lugar ? ' · ' + esc(lugar) : ''}</small>`
                + `<small class="text-muted">${p ? esc(cuando(s.posicion)) : 'Sin ubicación hoy'}</small></span></button>`;
        }).join('') || `<p class="text-muted small p-2 mb-0">${enTurno.length ? 'Ningún supervisor con este estado.' : 'Ningún supervisor de campo inició turno hoy.'}</p>`;
        const abierto = M.abierto; // al volver a dibujar, la ventana que estaba abierta se vuelve a abrir
        M.capa.clearLayers();
        M.marcas = {};
        const puntos = [];
        visibles.forEach((s) => {
            const p = punto(s.posicion?.coordenada);
            if (!p) return;
            const vieja = s.posicion.minutos > 15; // ubicación de hace más de 15 minutos: borde punteado y queda debajo de las recientes
            const icon = L.divIcon({ className: 'cvt-marca', html: foto(s, 'cvt-foto--mapa' + (vieja ? ' is-vieja' : ''))
                + `<span class="cvt-marca-nombre">${esc(nombreCorto(s.nombre))}</span>`, iconSize: [44, 44], iconAnchor: [22, 22], popupAnchor: [0, -24] });
            const m = L.marker(p, { icon, title: s.nombre, riseOnHover: true, zIndexOffset: vieja ? 0 : 300 }).bindPopup(popSup(s), { minWidth: 220, maxWidth: 280 }).addTo(M.capa);
            m.on('popupopen', () => { M.abierto = s.id; }).on('popupclose', () => { if (M.abierto === s.id) M.abierto = null; });
            M.marcas[s.id] = m;
            puntos.push(p);
        });
        casos.forEach((c) => {
            const p = punto(c.coordenada);
            L.marker(p, { icon: L.divIcon({ className: 'cvt-marca', html: '<i class="bi bi-geo-alt-fill cvt-pin-caso"></i>', iconSize: [26, 26], iconAnchor: [13, 25], popupAnchor: [0, -24] }),
                title: c.codigo, zIndexOffset: -100 }).bindPopup(popCaso(c), { minWidth: 220, maxWidth: 280 }).addTo(M.capa);
            puntos.push(p);
        });
        acomodarNombres();
        if (abierto && M.marcas[abierto]) M.marcas[abierto].openPopup();
        if (!M.encuadrado) {
            M.encuadrado = true;
            if (puntos.length) M.mapa.fitBounds(puntos, { padding: [40, 40], maxZoom: 15 });
            else M.mapa.setView(LIMA, 11);
        }
        $('cvtMapaHora').textContent = `Actualizado a las ${new Date().toTimeString().slice(0, 5)}`;
    };
    $('cvtVerMapa')?.addEventListener('click', () => bootstrap.Modal.getOrCreateInstance(mapaEl).show());
    mapaEl?.addEventListener('shown.bs.modal', async () => {
        try { await cargarLeaflet(); } catch (_) { avisar(new Error('No se pudo cargar el mapa. Revisa tu conexión e inténtalo otra vez.')); return; }
        if (!M.mapa) {
            M.mapa = L.map('cvtMapa');
            L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Street_Map/MapServer/tile/{z}/{y}/{x}', { maxZoom: 19, attribution: 'Tiles © Esri | WIN' }).addTo(M.mapa);
            M.capa = L.layerGroup().addTo(M.mapa);
            M.mapa.on('zoomend', acomodarNombres);
            M.mapa.setView(LIMA, 11);
        }
        M.mapa.invalidateSize();
        M.encuadrado = false;
        pintarMapa(); // al instante con lo que ya hay y luego con datos frescos
        cargarTablero();
    });
    mapaEl?.addEventListener('click', (e) => {
        const est = e.target.closest('[data-cvt-mapa-estado]');
        if (est) { M.solo = est.dataset.cvtMapaEstado; M.encuadrado = false; pintarMapa(); return; }
        const sup = e.target.closest('[data-cvt-mapa-sup]'), m = sup && M.marcas[sup.dataset.cvtMapaSup];
        if (m) {
            M.mapa.setView(m.getLatLng(), Math.max(M.mapa.getZoom(), 15));
            m.openPopup();
            $('cvtMapa').scrollIntoView({ block: 'nearest', behavior: 'smooth' }); // en celular la lista va debajo del mapa
            return;
        }
        const caso = e.target.closest('[data-cvt-mapa-caso]');
        if (caso) {
            mapaEl.addEventListener('hidden.bs.modal', () => abrir(+caso.dataset.cvtMapaCaso), { once: true });
            bootstrap.Modal.getInstance(mapaEl)?.hide();
        }
    });
    // Quién recibe la bandeja de Back Office: lo elige el líder (2026-12-28)
    $('cvtReceptoresForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        try {
            listo((await pedir('api/casos_vt.php?action=receptores', new FormData(e.target))).message);
            bootstrap.Modal.getInstance($('cvtReceptoresModal'))?.hide();
        } catch (er) { avisar(er); }
    });
    const mover = async (id, destino) => {
        const c = tablero?.casos.find((x) => x.id === id);
        if (!c || !c.puede.mover || (c.supervisor_id || 0) === destino) return;
        const s = supervisor(destino), otros = s?.ajenos || [];
        if (otros.length && !confirm(`${s.nombre} ya tiene ${cuantos(otros.length)} de otro supervisor de escritorio: ${otros.map(textoAjeno).join('; ')}.`
            + `\n\n¿Le derivas también ${c.codigo}?`)) { pintarTablero(); return; } // así el «Mover a…» vuelve a su lugar
        const datos = new FormData();
        datos.append('id', id);
        datos.append('version', c.version);
        datos.append('supervisor', destino);
        try { listo((await pedir('api/casos_vt.php?action=mover', datos)).message); } catch (e) { avisar(e); }
        listaVieja = true;
        cargarTablero();
    };
    const zona = $('cvtTablero');
    zona?.addEventListener('change', (e) => {
        const sel = e.target.closest('[data-cvt-mover]');
        if (sel && sel.value !== '-') mover(+sel.dataset.cvtMover, +sel.value);
    });
    $('cvtVistaTablero')?.addEventListener('click', (e) => {
        const b = e.target.closest('[data-cvt-ver-sup]');
        if (!b) return;
        elegir($('cvtFiltroSup'), b.dataset.cvtVerSup, b.dataset.cvtNombre); // quien ya no atiende casos no está en la lista: se agrega
        $('cvtFiltroEstado').value = 'Pendiente en campo';
        listaVieja = true;
        ponerVista('lista');
    });
    // Arrastrar: con el mouse desde cualquier parte de la tarjeta; en pantallas táctiles, desde el asa
    let dr = null, sinClick = false;
    const fin = () => {
        if (!dr) return;
        cancelAnimationFrame(dr.raf);
        dr.g?.remove();
        dr.el.classList.remove('cvt-moviendo');
        dr.over?.classList.remove('cvt-sobre');
        dr = null;
    };
    const marcar = () => {
        const o = document.elementFromPoint(dr.cx, dr.cy)?.closest('[data-cvt-drop]') || null;
        if (o !== dr.over) { dr.over?.classList.remove('cvt-sobre'); o?.classList.add('cvt-sobre'); dr.over = o; }
    };
    zona?.addEventListener('pointerdown', (e) => {
        sinClick = false;
        const el = e.target.closest('.cvt-caso');
        const c = el && tablero?.casos.find((x) => x.id === +el.dataset.cvtCaso);
        if (!c?.puede.mover || e.button || e.target.closest('select') || (e.pointerType !== 'mouse' && !e.target.closest('.cvt-asa'))) return;
        dr = { el, x: e.clientX, y: e.clientY, p: e.pointerId };
    });
    addEventListener('pointermove', (e) => {
        if (!dr || e.pointerId !== dr.p) return;
        if (!dr.g) {
            if (Math.hypot(e.clientX - dr.x, e.clientY - dr.y) < 6) return;
            const b = dr.el.getBoundingClientRect();
            dr.g = dr.el.cloneNode(true);
            dr.g.classList.add('cvt-fantasma');
            dr.g.style.width = `${b.width}px`;
            document.body.append(dr.g);
            dr.dx = dr.x - b.left;
            dr.dy = dr.y - b.top;
            dr.el.classList.add('cvt-moviendo');
            dr.cx = e.clientX;
            dr.cy = e.clientY;
            const paso = () => { // cerca del borde de la pantalla, la página se desplaza sola
                if (!dr) return;
                const v = dr.cy < 70 ? -12 : dr.cy > innerHeight - 70 ? 12 : 0;
                if (v) { scrollBy(0, v); marcar(); }
                dr.raf = requestAnimationFrame(paso);
            };
            paso();
        }
        e.preventDefault();
        dr.cx = e.clientX;
        dr.cy = e.clientY;
        dr.g.style.left = `${dr.cx - dr.dx}px`;
        dr.g.style.top = `${dr.cy - dr.dy}px`;
        marcar();
    }, { passive: false });
    addEventListener('pointerup', (e) => {
        if (!dr || e.pointerId !== dr.p) return;
        const g = dr.g, o = dr.over, id = +dr.el.dataset.cvtCaso;
        fin();
        if (!g) return;
        sinClick = true;
        setTimeout(() => { sinClick = false; });
        if (o) mover(id, +o.dataset.cvtDrop);
    });
    addEventListener('pointercancel', fin);
    addEventListener('keydown', (e) => { if (e.key === 'Escape') fin(); });
    zona?.addEventListener('dragstart', (e) => e.preventDefault());
    zona?.addEventListener('click', (e) => { if (sinClick) { e.stopPropagation(); e.preventDefault(); } }, true);
    // Actualización: cada 60 s solo con el tablero a la vista, sin arrastrar ni la ventana abierta; y al volver a la pestaña
    const modalEl = $('modalCasoVt');
    const puedeActualizar = () => vista === 'tablero' && !document.hidden && !dr && !modalEl.classList.contains('show');
    if (P.gestionar) {
        setInterval(() => { if (puedeActualizar()) cargarTablero(); }, 60000);
        document.addEventListener('visibilitychange', () => { if (puedeActualizar()) cargarTablero(); });
    }

    // ---------- Ventana del caso ----------
    const form = $('cvtForm');
    const modal = () => bootstrap.Modal.getOrCreateInstance(modalEl); // Bootstrap carga al final de la página
    let actual = null, ordenBuscada = '';
    const val = (id) => $(id).value.trim();
    const opciones = (lista, primero) => `<option value="">${esc(primero)}</option>` + lista.map((v) => `<option value="${esc(v)}">${esc(v)}</option>`).join('');
    $('cvtUbicacion').insertAdjacentHTML('beforeend', D.distritos.map((d) => `<option value="${esc(d.valor)}">${esc(d.distrito)}</option>`).join(''));
    // Elige un valor; si ya no está en la lista (dato antiguo), lo agrega solo para este caso
    const elegir = (sel, valor, texto) => {
        const v = valor == null ? '' : String(valor);
        if (v !== '' && ![...sel.options].some((o) => o.value === v)) {
            const o = new Option(texto || v, v);
            o.dataset.cvtTemporal = '1';
            sel.add(o);
        }
        sel.value = v;
    };
    const ponEstados = (tipo) => {
        const lista = Object.keys(D.estados[tipo] || {});
        const a = $('cvtEstado').value, b = $('cvtEstadoCampo').value;
        $('cvtEstado').innerHTML = opciones(lista, 'Por revisar');
        $('cvtEstadoCampo').innerHTML = opciones(lista.filter((x) => x !== D.derivado), 'Pendiente de atención');
        $('cvtEstado').value = lista.includes(a) ? a : '';
        $('cvtEstadoCampo').value = lista.includes(b) && b !== D.derivado ? b : '';
    };
    const opcionesSupervisor = () => {
        const grupo = (enTurno, titulo) => {
            const a = supervisores.filter((s) => !!s.turno === enTurno);
            return a.length ? `<optgroup label="${titulo}">${a.map((s) => `<option value="${s.id}">${esc(s.nombre)} | ${s.activos ? s.activos + (s.activos > 1 ? ' casos' : ' caso') : 'libre'} | ${s.ultimo ? esc(s.ultimo.lugar) : 'sin registros hoy'}</option>`).join('')}</optgroup>` : '';
        };
        return '<option value="">Selecciona</option>' + grupo(true, 'En turno hoy') + grupo(false, 'Sin turno hoy');
    };
    // Qué bloques se ven según lo elegido (mismas reglas que el prototipo; la API las vuelve a revisar)
    const ver = () => {
        const t = val('cvtTipo'), av = t === 'Avería' || t === 'Post venta', bo = t === 'Back Office';
        const m = val('cvtEstado'), ca = m === D.derivado, k = val('cvtEstadoCampo');
        const nb = !P.gestionar && !actual; // Back Office registrando
        const eje = (x) => D.conFecha.includes(x);
        return { tipo: !!t, av, bo, escritorio: !!t && !nb, aCargo: !!t && P.gestionar && P.todos, compete: bo && !nb,
            fvisita: av && eje(m), aut: av && m === D.conAutorizacion, detMesa: (bo && !nb) || (av && !!m),
            campo: ca, cFecha: ca && av && eje(k), cAut: ca && av && k === D.conAutorizacion,
            val: ca && !!k && P.gestionar, obs: ca && !!k && P.gestionar && val('cvtValidacion') === 'Devolver', hist: !!actual };
    };
    const PRINCIPAL = ['cvtTipo', 'cvtOrden', 'cvtBuscarOrden', 'cvtTrabajo', 'cvtTicket', 'cvtPartner', 'cvtCuadrilla', 'cvtDetCuadrilla', 'cvtMotivo',
        'cvtNombre', 'cvtDni', 'cvtCliente', 'cvtSolicitud', 'cvtDetSolicitud', 'cvtUbicacion', 'cvtDireccion', 'cvtCoordenada'];
    const ESCRITORIO = ['cvtCompete', 'cvtEstado', 'cvtFechaVisita', 'cvtAutorizacion', 'cvtDetEscritorio', 'cvtSupervisor'];
    const CAMPO = ['cvtEstadoCampo', 'cvtFechaCampo', 'cvtAutCampo', 'cvtDetCampo'];
    const cond = () => {
        const w = ver();
        form.querySelectorAll('[data-cvt-w]').forEach((e) => { e.hidden = !w[e.dataset.cvtW]; });
        const a = actual ? actual.puede : { editar: true, campo: P.gestionar, validar: P.gestionar, escritorio: P.gestionar && P.todos };
        PRINCIPAL.forEach((id) => { $(id).disabled = !a.editar; });
        ESCRITORIO.forEach((id) => { $(id).disabled = !(P.gestionar && a.editar); });
        if (!P.gestionar) $('cvtTipo').disabled = true; // Back Office: siempre «Back Office»
        $('cvtEscritorio').disabled = !a.escritorio;
        CAMPO.forEach((id) => { $(id).disabled = !a.campo; });
        ['cvtValidacion', 'cvtMotivoDev'].forEach((id) => { $(id).disabled = !a.validar; });
        $('cvtGuardar').hidden = !(a.editar || a.campo || a.validar);
        if ($('cvtBorrar')) $('cvtBorrar').hidden = !actual?.puede.borrar; // 2026-12-30: permiso «Borrar casos»
        // Atención en campo (2026-12-29): campo inicia el caso para dar su estado; escritorio ve desde cuándo lo atiende
        const atiende = !!actual?.atencion_inicio;
        $('cvtAtencion').hidden = !(a.iniciar || atiende);
        $('cvtAtencionTexto').innerHTML = a.iniciar ? 'Inicia el caso al atenderlo: así queda en la línea de tiempo. Luego das su estado.'
            : atiende ? `${enAtencion} desde las ${desde(actual.atencion_inicio)}${a.dejar ? '. Cuando termines, da su estado.' : actual.supervisor ? ` · ${esc(nombreCorto(actual.supervisor))}` : ''}` : '';
        $('cvtIniciar').hidden = !a.iniciar;
        $('cvtDejar').hidden = !a.dejar;
        const aviso = actual && P.gestionar && !a.editar ? 'Este caso está a cargo de otro supervisor de escritorio: solo puedes consultarlo.'
            : actual?.puede.cerrado ? 'Escritorio ya confirmó este estado y no se puede cambiar.'
            : actual?.devuelto && actual.motivo_devolucion ? `Devuelto por escritorio: ${actual.motivo_devolucion}`
                : actual && !P.gestionar && actual.tipo === 'Back Office' && !a.editar && !a.campo ? 'Solicitud en manos del supervisor de escritorio. Solo puedes consultarla.'
                    : actual && P.solo_postventa ? 'Solo puedes consultar este caso: ves su estado y su avance.' : '';
        $('cvtAvisoCaso').textContent = aviso;
        $('cvtAvisoCaso').hidden = !aviso;
        $('cvtEstadoLabel').textContent = w.bo ? 'Estado supervisor escritorio-Back Office' : 'Estado del supervisor de escritorio';
        const s = supervisor(+val('cvtSupervisor')), otros = s?.ajenos || [];
        $('cvtSupInfo').textContent = s && (P.gestionar || P.todos) ? `Último registro: ${ubicTexto(s)}.${s.turno ? '' : ' No inició turno hoy, así que no aparecerá en el tablero.'}`
            + (otros.length ? ` Ya tiene ${cuantos(otros.length)} de otro supervisor de escritorio: ${otros.map(textoAjeno).join('; ')}.` : '') : '';
        const co = val('cvtCoordenada');
        $('cvtCoordMapa').href = co ? `https://www.google.com/maps?q=${encodeURIComponent(co)}` : '#';
        $('cvtCoordMapa').classList.toggle('disabled', !co);
    };
    const abrir = async (id) => {
        let det = null, historial = [];
        if (id) {
            try { const r = await pedir(`api/casos_vt.php?action=detalle&id=${id}`); det = r.data; historial = r.historial; } catch (e) { avisar(e); return; }
        }
        if (P.gestionar && Date.now() - supervisoresEn > 60000) await refrescarSupervisores();
        actual = det;
        ordenBuscada = det?.orden_id || '';
        form.reset();
        form.querySelectorAll('[data-cvt-temporal]').forEach((o) => o.remove());
        form.querySelectorAll('.is-invalid').forEach((e) => e.classList.remove('is-invalid'));
        $('cvtError').hidden = true;
        $('cvtSupervisor').innerHTML = opcionesSupervisor();
        $('cvtEscritorio').innerHTML = '<option value="0">Bandeja de escritorio (sin asignar)</option>' + D.escritorios.map((e) => `<option value="${e.id}">${esc(e.nombre)}</option>`).join('');
        const c = det || { tipo: P.gestionar ? '' : 'Back Office', fecha_registro: D.hoy };
        $('cvtTitulo').querySelector('span').textContent = det ? det.codigo : P.gestionar ? 'Registrar caso' : 'Registrar solicitud';
        $('cvtGuardar').textContent = det ? 'Guardar cambios' : P.gestionar ? 'Guardar caso' : 'Registrar solicitud';
        $('cvtId').value = det?.id || '';
        $('cvtVersion').value = det?.version || '';
        $('cvtFecha').value = fecha(c.fecha_registro);
        $('cvtFechaVisita').min = $('cvtFechaCampo').min = D.hoy; // la visita no puede ser antes de hoy
        elegir($('cvtTipo'), c.tipo);
        ponEstados(c.tipo);
        const textos = { cvtOrden: c.orden_id, cvtTrabajo: c.tipo_trabajo, cvtTicket: c.ticket, cvtPartner: c.partner, cvtCuadrilla: c.cuadrilla,
            cvtDetCuadrilla: c.detalle_cuadrilla, cvtNombre: c.solicitante_nombre, cvtDni: c.solicitante_dni, cvtDetSolicitud: c.detalle_solicitud,
            cvtDireccion: c.direccion, cvtCoordenada: c.coordenada, cvtFechaVisita: c.fecha_visita, cvtDetEscritorio: c.detalle_escritorio,
            cvtFechaCampo: c.fecha_visita_campo, cvtDetCampo: c.detalle_campo };
        Object.entries(textos).forEach(([campo, v]) => { $(campo).value = v ?? ''; });
        $('cvtCliente').value = c.es_cliente_win == null ? '' : String(c.es_cliente_win);
        elegir($('cvtMotivo'), c.motivo_cancelacion);
        elegir($('cvtSolicitud'), c.solicitud);
        elegir($('cvtAutorizacion'), c.autorizacion);
        elegir($('cvtAutCampo'), c.autorizacion_campo);
        elegir($('cvtCompete'), c.compete_win);
        elegir($('cvtUbicacion'), c.ubicacion, c.distrito);
        elegir($('cvtEstado'), c.estado_escritorio);
        elegir($('cvtSupervisor'), c.supervisor_id, c.supervisor);
        elegir($('cvtEscritorio'), det ? det.escritorio_id ?? 0 : 0, det?.escritorio);
        const enValidacion = c.estado_campo === 'En validación'; // Back Office: estado de campo sin confirmar
        $('cvtEstadoCampo').options[0].textContent = enValidacion ? 'En validación por el supervisor de escritorio' : 'Pendiente de atención';
        if (!enValidacion) elegir($('cvtEstadoCampo'), c.estado_campo);
        $('cvtValidacion').value = c.validacion_campo === 'Confirmado' ? 'Confirmado' : 'Por validar';
        $('cvtHistorial').innerHTML = historial.map((h) => `<li><i class="bi ${+h.interno ? 'bi-lock' : 'bi-dot'}" aria-hidden="true"${+h.interno ? ' title="Interno: Back Office no lo ve"' : ''}></i>
            <div><b>${esc(h.usuario)}</b> · ${fechaHora(h.fecha_registro)}<br>${esc(h.accion)}</div></li>`).join('') || '<li class="text-muted">Sin movimientos.</li>';
        $('cvtOrdenInfo').textContent = det ? '' : 'Escribe la orden: al salir del campo (o con Enter) se traen los datos de Phoenix.';
        $('cvtOrdenInfo').classList.remove('text-danger');
        pintarPhoenix();
        cond();
        modal().show();
    };
    // Estado de Phoenix en la ventana del caso (2026-12-29): se actualiza solo cada hora; «Actualizar» lo consulta ya
    const pintarPhoenix = () => {
        const ph = actual?.phoenix;
        $('cvtPhoenix').hidden = !ph;
        if (!ph) return;
        const otro = val('cvtTicket').toUpperCase() !== String(actual.ticket || '').trim().toUpperCase();
        $('cvtPhoenixActualizar').hidden = otro;
        $('cvtPhoenixTexto').innerHTML = '<b>Estado OT en Phoenix:</b> ' + (otro ? 'cambiaste el ticket; se consulta al guardar.'
            : !ph.revisado ? 'aún no se consulta (se hace solo; tarda hasta una hora).'
            : !ph.ordenes ? `Phoenix no tiene este ticket · revisado ${haceDesde(ph.revisado)}`
            : `${phoenixInsignia(ph)} desde ${ph.desde ? desde(ph.desde) : '—'} · orden ${esc(ph.orden)}${ph.ordenes > 1 ? ` (la más nueva de ${ph.ordenes} del ticket)` : ''} · revisado ${haceDesde(ph.revisado)}`);
    };
    $('cvtTicket').addEventListener('input', () => { if (actual) pintarPhoenix(); });
    $('cvtPhoenixActualizar').addEventListener('click', async (e) => {
        const boton = e.currentTarget, antes = boton.innerHTML;
        boton.disabled = true;
        boton.textContent = 'Consultando…'; // Phoenix tarda unos segundos
        try {
            const datos = new FormData();
            datos.append('id', actual.id);
            const r = await pedir('api/casos_vt.php?action=phoenix', datos);
            actual.phoenix = r.phoenix;
            pintarPhoenix();
            listo(r.message);
            cargar(); // la fila de la lista también muestra lo nuevo
        } catch (err) { avisar(err); } finally { boton.disabled = false; boton.innerHTML = antes; }
    });
    // Iniciar el caso o dejar de atenderlo (desde la lista o desde la ventana del caso)
    const atencion = async (id, paso, boton) => {
        if (paso === 'dejar' && !confirm('¿Dejar de atender este caso? Sigue pendiente a tu cargo y lo puedes iniciar otra vez.')) return;
        boton.disabled = true;
        try {
            const datos = new FormData();
            datos.append('id', id);
            datos.append('paso', paso);
            listo((await pedir('api/casos_vt.php?action=atencion', datos)).message);
            cargar();
            if (modalEl.classList.contains('show')) await abrir(id); // la ventana muestra lo nuevo
        } catch (e) { avisar(e); } finally { boton.disabled = false; }
    };
    $('cvtIniciar').addEventListener('click', (e) => atencion(actual.id, 'iniciar', e.currentTarget));
    $('cvtDejar').addEventListener('click', (e) => atencion(actual.id, 'dejar', e.currentTarget));
    // Borrar un caso registrado por error (2026-12-30, permiso «Borrar casos»): pide el motivo en otra ventana; Cancelar vuelve al caso
    const borrarEl = $('cvtBorrarModal');
    if (borrarEl) {
        const borrarModal = () => bootstrap.Modal.getOrCreateInstance(borrarEl);
        let borrado = false, casoAbierto = false; // Bootstrap ignora hide() mientras la ventana del caso se está abriendo
        modalEl.addEventListener('shown.bs.modal', () => { casoAbierto = true; });
        modalEl.addEventListener('hide.bs.modal', () => { casoAbierto = false; });
        $('cvtBorrar').addEventListener('click', () => {
            if (!actual || !modalEl.classList.contains('show')) return; // la ventana del caso ya se está cerrando
            borrado = false;
            $('cvtBorrarCodigo').textContent = actual.codigo;
            $('cvtBorrarAvance').textContent = actual.atencion_inicio || actual.estado_campo ? ' y lo que avanzó en campo' : '';
            $('cvtBorrarMotivo').value = '';
            $('cvtBorrarMotivo').classList.remove('is-invalid');
            const pasar = () => { modalEl.addEventListener('hidden.bs.modal', () => borrarModal().show(), { once: true }); modal().hide(); };
            if (casoAbierto) pasar(); else modalEl.addEventListener('shown.bs.modal', pasar, { once: true }); // aún se está abriendo
        });
        borrarEl.addEventListener('shown.bs.modal', () => $('cvtBorrarMotivo').focus());
        borrarEl.addEventListener('hidden.bs.modal', () => { if (!borrado && actual) modal().show(); });
        $('cvtBorrarForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            const motivo = $('cvtBorrarMotivo').value.trim();
            $('cvtBorrarMotivo').classList.toggle('is-invalid', motivo.length < 5);
            if (motivo.length < 5) { $('cvtBorrarMotivo').focus(); return; }
            const boton = $('cvtBorrarConfirmar');
            boton.disabled = true;
            try {
                const datos = new FormData();
                datos.append('id', actual.id);
                datos.append('version', actual.version);
                datos.append('motivo', motivo);
                const r = await pedir('api/casos_vt.php?action=borrar', datos);
                borrado = true;
                actual = null;
                borrarModal().hide();
                listo(r.message);
                cargar();
                if (vista === 'tablero') cargarTablero();
            } catch (err) { avisar(err); } finally { boton.disabled = false; }
        });
    }
    $('cvtNuevo')?.addEventListener('click', () => abrir(0));
    $('cvtTipo').addEventListener('change', () => { ponEstados(val('cvtTipo')); cond(); });
    ['cvtEstado', 'cvtEstadoCampo', 'cvtValidacion', 'cvtEscritorio'].forEach((id) => $(id).addEventListener('change', cond));
    $('cvtCoordenada').addEventListener('input', cond);
    // Otro supervisor: la parte de campo empieza de nuevo
    $('cvtSupervisor').addEventListener('change', () => {
        if (actual && +val('cvtSupervisor') !== actual.supervisor_id) {
            CAMPO.forEach((id) => { $(id).value = ''; });
            $('cvtValidacion').value = 'Por validar';
        }
        cond();
    });
    // Phoenix: trae ticket, cuadrilla (y su partner) y dirección; avisa si la orden ya tiene un caso abierto
    const sinTildes = (v) => String(v).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toUpperCase();
    const distritoDe = (direccion) => {
        const dir = ` ${sinTildes(direccion).replace(/[^A-Z0-9]+/g, ' ')} `;
        const hallados = D.distritos.filter((d) => dir.includes(` ${sinTildes(d.distrito)} `));
        return hallados.sort((a, b) => b.distrito.length - a.distrito.length)[0]?.valor || '';
    };
    let ordenTurno = 0;
    const buscarOrden = async () => {
        const numero = val('cvtOrden').replace(/\D/g, '').replace(/^0+/, '');
        if (!numero || numero === ordenBuscada) return;
        ordenBuscada = numero;
        const yo = ++ordenTurno;
        $('cvtOrdenInfo').classList.remove('text-danger');
        $('cvtOrdenInfo').textContent = 'Buscando la orden en Phoenix…';
        try {
            const r = await pedir(`api/casos_vt.php?action=orden&numero=${encodeURIComponent(numero)}&id=${actual?.id || 0}`);
            if (yo !== ordenTurno) return;
            const o = r.orden;
            if (o) {
                [['cvtTicket', o.ticket], ['cvtCuadrilla', o.cuadrilla], ['cvtPartner', o.partner], ['cvtDireccion', o.direccion]].forEach(([campo, v]) => { if (v) $(campo).value = v; });
                if (o.direccion && !val('cvtUbicacion')) $('cvtUbicacion').value = distritoDe(o.direccion);
            }
            $('cvtOrdenInfo').textContent = [r.message, o?.estado ? `Estado en Phoenix: ${o.estado}.` : '', r.duplicado ? `Esta orden ya tiene un caso abierto del ${r.duplicado}.` : ''].filter(Boolean).join(' ');
            $('cvtOrdenInfo').classList.toggle('text-danger', !!r.duplicado);
        } catch (e) {
            if (yo === ordenTurno) $('cvtOrdenInfo').textContent = e.message;
            ordenBuscada = '';
        }
    };
    $('cvtOrden').addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); buscarOrden(); } });
    $('cvtOrden').addEventListener('change', buscarOrden);
    $('cvtBuscarOrden').addEventListener('click', () => { ordenBuscada = ''; buscarOrden(); });
    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        $('cvtError').hidden = true;
        form.querySelectorAll('.is-invalid').forEach((x) => x.classList.remove('is-invalid'));
        const datos = new FormData(form); // los campos bloqueados no se envían: la API conserva lo que no le toca cambiar
        if (!P.gestionar && !actual) datos.set('tipo', 'Back Office');
        $('cvtGuardar').disabled = true;
        try {
            const r = await pedir('api/casos_vt.php?action=guardar', datos);
            modal().hide();
            listo(r.message);
            cargar();
            if (vista === 'tablero') cargarTablero();
        } catch (err) {
            $('cvtError').textContent = err.message;
            $('cvtError').hidden = false;
            const campo = err.campo && form.querySelector(`[name="${err.campo}"]`);
            if (campo) { campo.classList.add('is-invalid'); campo.focus(); }
        } finally {
            $('cvtGuardar').disabled = false;
        }
    });

    // Inicio: la lista; el tablero si se pidió (#tablero); y el caso de un aviso de la campana (?caso=ID)
    cargar();
    if (location.hash === '#tablero') ponerVista('tablero');
    const casoAviso = +new URLSearchParams(location.search).get('caso');
    if (casoAviso) window.addEventListener('load', () => abrir(casoAviso), { once: true }); // Bootstrap carga al final
})();
