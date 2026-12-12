// 03_FRONTEND/src/assets/js/cobertura.js - Ventana "Validar cobertura" de Supervisiones (2026-12-12). Lógica: config/cobertura.php.
// Sin sondeos de fondo: pregunta el estado al abrir la ventana y, tras validar, espera el resultado cada 1,5 s solo mientras la
// ventana siga abierta. appcrm responde por el programa «Vínculo Sistema» de una laptop, una consulta a la vez.
// Horizontal (7): solo el punto. Vertical (8): distrito → condominio → torre (opcional) y el punto.
// El mapa (Leaflet) se descarga recién al abrir la ventana.
(() => {
  const modal = document.getElementById('modalCobertura');
  if (!modal) return;
  const $ = id => document.getElementById(id);
  const esc = t => String(t ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const token = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
  const color = v => getComputedStyle(document.documentElement).getPropertyValue(v).trim();
  const ESPERA_MS = 1500;
  let turno = 0, turnoLista = 0, activo = false, punto = null, cajas = [];
  let tipo = '7', condominios = [];                                  // 7 = Horizontal, 8 = Vertical
  const vert = { distrito: '', condominio: '', torre: '' };
  const M = { mapa: null, punto: null, capa: null, ruta: null };

  async function api(accion, datos, id = '') {
    let r;
    try {
      r = await fetch(`api/cobertura.php?action=${accion}${id ? '&id=' + encodeURIComponent(id) : ''}`, datos
        ? { method: 'POST', headers: { 'X-CSRF-Token': token(), Accept: 'application/json' }, body: datos }
        : { headers: { Accept: 'application/json' } });
    } catch { throw new Error('No se pudo conectar con el servidor.'); }
    const d = await r.json().catch(() => ({}));
    if (!r.ok || d.status !== 'success') throw new Error(d.message || 'No se pudo completar la consulta.');
    return d;
  }

  const estado = (tipo, texto) => { $('cobEstado').dataset.estado = tipo; $('cobEstado').textContent = texto; };
  const refrescarBoton = () => { $('cobValidar').disabled = !activo || !punto || (tipo === '8' && !vert.condominio); };
  async function verEstado() {
    estado('buscando', 'Revisando si la validación de cobertura está activa…');
    try {
      const d = await api('estado');
      activo = d.activo;
      activo ? estado('ok', `Validación de cobertura activa hasta las ${d.vence}.`)
        : estado('error', 'La validación de cobertura no está activa en este momento.');
    } catch (e) { activo = false; estado('error', e.message); }
    refrescarBoton();
    if ($('cobDesactivar')) $('cobDesactivar').disabled = !activo;
  }

  // ── Mapa ──
  const LEAFLET = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet';
  const cargarLeaflet = () => window.L ? Promise.resolve() : new Promise((listo, falla) => {
    const css = document.createElement('link'); css.rel = 'stylesheet'; css.href = LEAFLET + '.css'; document.head.appendChild(css);
    const js = document.createElement('script'); js.src = LEAFLET + '.js'; js.onload = listo; js.onerror = falla; document.head.appendChild(js);
  });
  function iniciarMapa() {
    if (M.mapa) { M.mapa.invalidateSize(); return; }
    M.mapa = L.map('cobMapa').setView([-9.19, -75.02], 5);
    L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Street_Map/MapServer/tile/{z}/{y}/{x}', { maxZoom: 19, attribution: 'Tiles © Esri' }).addTo(M.mapa);
    M.capa = L.layerGroup().addTo(M.mapa);
    M.mapa.on('click', ev => marcar(ev.latlng.lat, ev.latlng.lng, false));
  }
  const num = v => { const n = parseFloat(String(v ?? '').replace(',', '.')); return Number.isFinite(n) ? n : null; };
  const enPeru = (lat, lon) => lat >= -18.6 && lat <= 0.2 && lon >= -81.6 && lon <= -68.4;
  // Acepta "-12.0864, -77.0376" (como lo copia Google Maps), con espacio o punto y coma.
  function leerCoordenadas(texto) {
    const m = String(texto).trim().match(/^(-?\d+(?:\.\d+)?)\s*[,; ]\s*(-?\d+(?:\.\d+)?)$/);
    if (!m) return null;
    const lat = +m[1], lon = +m[2];
    return enPeru(lat, lon) ? [lat, lon] : null;
  }
  function marcar(lat, lon, centrar) {
    punto = [+lat.toFixed(7), +lon.toFixed(7)];
    $('cobCoordenadas').value = `${punto[0]}, ${punto[1]}`;
    if (M.mapa) {
      if (!M.punto) M.punto = L.marker(punto, { draggable: true }).addTo(M.mapa).on('dragend', e => { const p = e.target.getLatLng(); marcar(p.lat, p.lng, false); });
      else M.punto.setLatLng(punto);
      if (centrar) M.mapa.setView(punto, 17);
    }
    refrescarBoton();
  }
  $('cobCoordenadas').addEventListener('change', () => {
    const c = leerCoordenadas($('cobCoordenadas').value);
    if (c) marcar(c[0], c[1], true); else { punto = null; refrescarBoton(); }
  });
  $('cobUbicacion').addEventListener('click', () => {
    if (!navigator.geolocation) { $('cobAvance').textContent = 'Este equipo no permite usar la ubicación.'; return; }
    $('cobAvance').textContent = 'Buscando tu ubicación…';
    navigator.geolocation.getCurrentPosition(p => { $('cobAvance').textContent = ''; marcar(p.coords.latitude, p.coords.longitude, true); },
      () => { $('cobAvance').textContent = 'No se pudo obtener tu ubicación. Revisa el permiso de ubicación del navegador.'; },
      { enableHighAccuracy: true, timeout: 15000, maximumAge: 30000 });
  });

  // Polígonos de cobertura, CTO cercanas y recorrido de la elegida.
  function dibujar(d) {
    if (!M.mapa) return;
    M.capa.clearLayers(); M.ruta = null;
    const naranja = color('--sgs-orange'), verde = color('--sgs-success'), gris = color('--sgs-muted');
    const limites = [punto];
    (Array.isArray(d.geometriaCobertura) ? d.geometriaCobertura : []).forEach(g => {
      const forma = (g?.points || []).map(p => [num(p.latitude), num(p.longitude)]).filter(p => p[0] !== null && p[1] !== null);
      if (forma.length >= 3) M.capa.addLayer(L.polygon(forma, { color: verde, weight: 1.5, fillOpacity: 0.12, interactive: false }));
    });
    cajas.forEach((e, i) => {
      const c = e.caja, lat = num(c.latSitio), lon = num(c.lonSitio);
      if (lat === null || lon === null) return;
      limites.push([lat, lon]);
      M.capa.addLayer(L.circleMarker([lat, lon], { radius: 8, color: '#fff', weight: 2, fillColor: i === 0 ? naranja : gris, fillOpacity: 1 })
        .bindTooltip(`${esc(c.codSitio)} · ${c.distancia ?? '—'} m`).on('click', () => seleccionar(i)));
    });
    if (limites.length > 1) M.mapa.fitBounds(limites, { padding: [30, 30], maxZoom: 18 });
  }
  function trazarRuta(i) {
    if (!M.mapa) return;
    if (M.ruta) M.capa.removeLayer(M.ruta);
    const r = cajas[i]?.caja?.dataRecorrido?.recorrido;
    const linea = (Array.isArray(r) ? r : []).map(p => [num(p.latitud), num(p.longitud)]).filter(p => p[0] !== null && p[1] !== null);
    M.ruta = linea.length >= 2 ? L.polyline(linea, { color: color('--sgs-orange'), weight: 3, dashArray: '6 6' }).addTo(M.capa) : null;
  }

  // Espera la respuesta de una consulta en la cola (cada 1,5 s, mientras siga vigente).
  async function esperar(id, vigente, texto) {
    for (;;) {
      await new Promise(ok => setTimeout(ok, ESPERA_MS));
      if (!vigente()) return null;   // se cerró la ventana o hay otra consulta
      const r = await api('resultado', null, id);
      if (r.estado === 'lista') return r.datos || {};
      if (r.estado === 'error') throw new Error(r.message);
      $('cobAvance').textContent = r.estado === 'en_espera' && r.antes > 0
        ? `En espera: ${r.antes === 1 ? 'hay 1 consulta' : `hay ${r.antes} consultas`} antes que la tuya…` : texto;
    }
  }

  // ── Vertical: distrito → condominio → torre (listas de appcrm; el servidor las guarda un día) ──
  const items = d => Array.isArray(d) ? d : (Array.isArray(d?.data) ? d.data : []);
  async function pedirLista(tipoLista, valor, texto) {
    const mio = ++turnoLista;
    const datos = new FormData(); datos.append('tipo', tipoLista); datos.append('valor', valor);
    $('cobAvance').textContent = texto;
    try {
      const d = await api('lista', datos);
      const r = d.id ? await esperar(d.id, () => mio === turnoLista, texto) : d.datos;
      if (r === null) return null;
      $('cobAvance').textContent = '';
      return items(r);
    } catch (e) { if (mio === turnoLista) $('cobAvance').textContent = e.message; return null; }
  }
  const lista = (caja, html) => { caja.innerHTML = html; caja.classList.toggle('d-none', !html); };
  const opcion = (id, titulo, sub = '') => `<button type="button" class="list-group-item list-group-item-action" role="option" data-id="${esc(id)}">${esc(titulo)}${sub ? `<small class="d-block text-muted">${esc(sub)}</small>` : ''}</button>`;
  function limpiarCondominio() {
    vert.condominio = ''; vert.torre = '';
    $('cobTorre').innerHTML = '<option value="">—</option>'; $('cobTorre').disabled = true;
    refrescarBoton();
  }
  function limpiarVertical() {
    turnoLista++; vert.distrito = ''; condominios = [];
    $('cobDistrito').value = ''; $('cobCondominio').value = '';
    $('cobCondominio').disabled = true; $('cobCondominio').placeholder = 'Primero elige el distrito';
    lista($('cobDistritos'), ''); lista($('cobCondominios'), '');
    limpiarCondominio();
  }
  function elegirTipo(t) {
    tipo = t;
    $('cobTipo').querySelectorAll('[data-tipo]').forEach(b => { const on = b.dataset.tipo === t; b.classList.toggle('active', on); b.setAttribute('aria-pressed', on); });
    $('cobVertical').classList.toggle('d-none', t !== '8');
    limpiarVertical();
    $('cobResultado').innerHTML = ''; $('cobAvance').textContent = '';
    if (M.capa) { M.capa.clearLayers(); M.ruta = null; }
    refrescarBoton();
  }
  $('cobTipo').addEventListener('click', ev => { const b = ev.target.closest('[data-tipo]'); if (b && b.dataset.tipo !== tipo) elegirTipo(b.dataset.tipo); });

  async function buscarDistrito() {
    const q = $('cobDistrito').value.trim();
    vert.distrito = ''; condominios = [];
    $('cobCondominio').value = ''; $('cobCondominio').disabled = true; limpiarCondominio();
    if (q.length < 3) { $('cobAvance').textContent = 'Escribe al menos 3 letras del distrito.'; return; }
    const ds = await pedirLista('districts', q, 'Buscando distritos…');
    if (ds === null) return;
    lista($('cobDistritos'), ds.length ? ds.map(d => opcion(d.id, d.texto || d.nombre || d.descripcion || d.id)).join('')
      : '<span class="list-group-item text-muted small">Sin resultados</span>');
  }
  $('cobBuscarDistrito').addEventListener('click', buscarDistrito);
  $('cobDistrito').addEventListener('keydown', ev => { if (ev.key === 'Enter') { ev.preventDefault(); buscarDistrito(); } });
  $('cobDistritos').addEventListener('click', async ev => {
    const b = ev.target.closest('[data-id]');
    if (!b) return;
    vert.distrito = b.dataset.id;
    $('cobDistrito').value = b.textContent.trim();
    lista($('cobDistritos'), '');
    $('cobCondominio').placeholder = 'Cargando condominios…';
    const cs = await pedirLista('condominiums', vert.distrito, 'Cargando condominios…');
    if (cs === null) return;
    condominios = cs;
    $('cobCondominio').disabled = false;
    $('cobCondominio').placeholder = cs.length ? `Escribe o elige el condominio (${cs.length})` : 'Este distrito no tiene condominios';
  });
  // Condominios: se filtran en el navegador mientras escribes (hasta 50 a la vista).
  function verCondominios() {
    const f = $('cobCondominio').value.trim().toLowerCase();
    const r = condominios.filter(c => !f || String(c.nomAgrupacion || '').toLowerCase().includes(f) || String(c.desDireccion || '').toLowerCase().includes(f)).slice(0, 50);
    lista($('cobCondominios'), r.length ? r.map(c => opcion(c.id, c.nomAgrupacion || c.id, c.desDireccion)).join('') : '<span class="list-group-item text-muted small">Sin resultados</span>');
  }
  $('cobCondominio').addEventListener('focus', () => { if (condominios.length) verCondominios(); });
  $('cobCondominio').addEventListener('input', () => { limpiarCondominio(); if (condominios.length) verCondominios(); });
  $('cobCondominios').addEventListener('click', async ev => {
    const b = ev.target.closest('[data-id]');
    if (!b) return;
    const c = condominios.find(x => String(x.id) === b.dataset.id);
    if (!c) return;
    vert.condominio = String(c.id);
    $('cobCondominio').value = c.nomAgrupacion || '';
    lista($('cobCondominios'), '');
    const lat = num(c.latDireccion), lon = num(c.longDireccion);
    if (lat !== null && lon !== null && enPeru(lat, lon)) marcar(lat, lon, true);   // el punto del condominio; se puede ajustar
    refrescarBoton();
    $('cobTorre').innerHTML = '<option value="">Cargando…</option>';
    const ts = await pedirLista('towers', vert.condominio, 'Cargando torres…');
    if (ts === null || vert.condominio !== String(c.id)) return;
    $('cobTorre').innerHTML = `<option value="">${ts.length ? 'Sin torre' : 'No tiene torres'}</option>` + ts.map(t => `<option value="${esc(t.id)}">${esc(t.nombre || t.id)}</option>`).join('');
    $('cobTorre').disabled = !ts.length;
  });
  $('cobTorre').addEventListener('change', () => { vert.torre = $('cobTorre').value; });
  document.addEventListener('click', ev => { if (!ev.target.closest('.cob-ac')) { lista($('cobDistritos'), ''); lista($('cobCondominios'), ''); } });

  // ── Resultado ──
  const chip = (ok, si, no, alerta = false) => `<span class="badge ${ok ? 'bg-success' : alerta ? 'bg-warning' : 'bg-danger'}"><i class="bi ${ok ? 'bi-check-circle' : 'bi-x-circle'} me-1"></i>${ok ? si : no}</span>`;
  const postes = c => {
    const ap = c.arrayPoste || {}, msg = String(ap.message || '').trim();
    const alerta = /no hay suficientes/i.test(msg) || (ap.status != null && ap.status !== 0);
    return { texto: msg || (ap.status === 0 ? 'Sin observación' : '—'), alerta };
  };
  function mostrar(d) {
    cajas = (Array.isArray(d.factibilidad) ? d.factibilidad : []).filter(e => e && e.caja)
      .sort((a, b) => (a.caja.distancia ?? 1e9) - (b.caja.distancia ?? 1e9));
    const factible = cajas.length > 0 && !d.factibilidadError;
    let h = `<div class="cob-checks">${chip(!!d.tieneCobertura, 'Cobertura disponible', 'Sin cobertura')}
      ${chip(!d.dentroRestriccion, 'Sin zona de restricción', 'Zona restringida', true)}${chip(factible, 'Factibilidad disponible', 'Sin factibilidad')}</div>`;
    if (d.mensajeCobertura && !d.tieneCobertura) h += `<p class="small text-muted mb-2">${esc(d.mensajeCobertura)}</p>`;
    if (cajas.length) {
      h += `<div class="table-responsive"><table class="table table-sm table-hover mb-0 align-middle sgs-tabla-tarjetas small cob-tabla"><thead><tr>
        <th>CTO</th><th>Referencia</th><th class="text-end">Distancia</th><th class="text-end">Puertos libres</th><th>Postes</th></tr></thead><tbody>
        ${cajas.map((e, i) => { const c = e.caja, p = postes(c); return `<tr data-i="${i}" tabindex="0">
          <td data-label="CTO" class="fw-bold">${esc(c.codSitio || '—')}</td>
          <td data-label="Referencia">${esc(c.referencia || c.nombreProyecto || c.nodo || '—')}</td>
          <td data-label="Distancia" class="text-end pc-num">${c.distancia != null ? esc(c.distancia) + ' m' : '—'}</td>
          <td data-label="Puertos libres" class="text-end pc-num">${e.puertosDisponibles != null ? esc(e.puertosDisponibles) : '—'}</td>
          <td data-label="Postes" class="${p.alerta ? 'text-danger fw-semibold' : ''}">${esc(p.texto)}</td></tr>`; }).join('')}
        </tbody></table></div><div class="pc-ficha mt-2" id="cobDetalle"></div>`;
    } else h += '<p class="small text-muted mb-0"><i class="bi bi-inbox me-1"></i>No se encontraron CTO cercanas.</p>';
    $('cobResultado').innerHTML = h;
    dibujar(d);
    if (cajas.length) seleccionar(0);
  }
  function seleccionar(i) {
    const e = cajas[i];
    if (!e) return;
    const c = e.caja, lat = num(c.latSitio), lon = num(c.lonSitio);
    $('cobResultado').querySelectorAll('tr[data-i]').forEach(tr => tr.classList.toggle('table-active', +tr.dataset.i === i));
    const libres = (Array.isArray(e.puerto) ? e.puerto : []).map(p => p?.puerto).filter(p => p !== '' && p != null);
    const q = lat !== null && lon !== null ? encodeURIComponent(`${lat},${lon}`) : '';
    $('cobDetalle').innerHTML = `<div class="pc-ficha-titulo"><strong>${esc(c.codSitio)}</strong>${c.nodo ? `<small class="text-muted">${esc(c.nodo)}</small>` : ''}</div>
      <span class="text-muted">${c.distancia != null ? esc(c.distancia) + ' m del punto' : ''}${libres.length ? ` · puertos libres: ${libres.map(esc).join(', ')}` : ''}</span>
      <div class="pc-ubicacion">
        <button type="button" class="btn btn-outline-secondary" data-cob="copiar"><i class="bi bi-copy me-1"></i>Copiar código</button>
        ${$('modalPuertosCto') ? '<button type="button" class="btn btn-outline-secondary" data-cob="puertos"><i class="bi bi-hdd-network me-1"></i>Ver puertos</button>' : ''}
        ${q ? `<a class="btn btn-win" target="_blank" rel="noopener" href="https://www.google.com/maps/dir/?api=1&destination=${q}"><i class="bi bi-sign-turn-right me-1"></i>Cómo llegar</a>` : ''}
      </div>`;
    $('cobDetalle').dataset.codigo = c.codSitio || '';
    trazarRuta(i);
  }
  $('cobResultado').addEventListener('click', async ev => {
    const fila = ev.target.closest('tr[data-i]');
    if (fila) { seleccionar(+fila.dataset.i); return; }
    const b = ev.target.closest('[data-cob]'), codigo = $('cobDetalle')?.dataset.codigo || '';
    if (!b || !codigo) return;
    if (b.dataset.cob === 'copiar') {
      try { await navigator.clipboard.writeText(codigo); window.showToast?.('Código copiado.', 'success'); }
      catch { window.prompt('Copia el código:', codigo); }
      return;
    }
    // Ver puertos: abre Consultar puertos con esa CTO ya escrita y consultando.
    modal.addEventListener('hidden.bs.modal', () => {
      const pm = $('modalPuertosCto');
      pm.addEventListener('shown.bs.modal', () => { $('pcCodigo').value = codigo; $('pcForm').requestSubmit(); }, { once: true });
      bootstrap.Modal.getOrCreateInstance(pm).show();
    }, { once: true });
    bootstrap.Modal.getOrCreateInstance(modal).hide();
  });
  $('cobResultado').addEventListener('keydown', ev => { const f = ev.target.closest('tr[data-i]'); if (f && ev.key === 'Enter') seleccionar(+f.dataset.i); });

  async function validar(ev) {
    ev.preventDefault();
    const c = leerCoordenadas($('cobCoordenadas').value);
    if (!c) { $('cobAvance').textContent = 'Escribe coordenadas válidas dentro del Perú, por ejemplo -12.0864, -77.0376.'; return; }
    if (tipo === '8' && !vert.condominio) { $('cobAvance').textContent = 'Elige el distrito y el condominio.'; return; }
    marcar(c[0], c[1], false);
    const mio = ++turno;
    $('cobValidar').disabled = true; $('cobResultado').innerHTML = '';
    if (M.capa) { M.capa.clearLayers(); M.ruta = null; }
    $('cobAvance').textContent = 'Validando cobertura en appcrm…';
    try {
      const datos = new FormData();
      datos.append('latitud', punto[0]); datos.append('longitud', punto[1]); datos.append('tipoDomicilio', tipo);
      if (tipo === '8') { datos.append('idCondominio', vert.condominio); datos.append('idTorre', vert.torre); }
      const { id } = await api('validar', datos);
      const d = await esperar(id, () => mio === turno, 'Validando cobertura en appcrm…');
      if (d === null) return;
      $('cobAvance').textContent = ''; mostrar(d);
    } catch (e) {
      if (mio === turno) { $('cobAvance').textContent = e.message; verEstado(); }
    } finally {
      if (mio === turno) refrescarBoton();
    }
  }

  $('cobForm').addEventListener('submit', validar);
  modal.addEventListener('show.bs.modal', verEstado);
  modal.addEventListener('shown.bs.modal', () => {
    cargarLeaflet().then(() => { iniciarMapa(); if (punto) marcar(punto[0], punto[1], true); })
      .catch(() => { $('cobMapa').textContent = 'No se pudo cargar el mapa. Puedes escribir las coordenadas.'; });
  });
  // Al cerrar se borra todo: al volver a abrir queda lista para una consulta nueva.
  modal.addEventListener('hidden.bs.modal', () => {
    turno++; punto = null; cajas = [];
    elegirTipo('7');
    $('cobCoordenadas').value = ''; $('cobAvance').textContent = ''; $('cobResultado').innerHTML = '';
    if (M.capa) M.capa.clearLayers();
    if (M.punto) { M.punto.remove(); M.punto = null; }
    refrescarBoton();
  });
  $('cobDesactivar')?.addEventListener('click', async () => {
    if (!window.confirm('¿Desactivar la validación de cobertura? Nadie podrá validar hasta que el programa de la laptop la vuelva a activar.')) return;
    try { await api('desactivar', new FormData()); window.showToast?.('Validación de cobertura desactivada.', 'success'); }
    catch (e) { window.showToast?.(e.message, 'error'); }
    verEstado();
  });
})();
