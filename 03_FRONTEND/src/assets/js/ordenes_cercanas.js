// 03_FRONTEND/src/assets/js/ordenes_cercanas.js - Ventana "Órdenes cercanas" de Supervisiones (2026-11-08).
// Sin sondeos: solo consulta al abrir la ventana y al escanear. Pide las páginas de a 3 y se detiene al cerrar.
(() => {
  const modal = document.getElementById('modalOrdenesCercanas');
  if (!modal) return;
  const $ = id => document.getElementById(id);
  const esc = t => String(t).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const fmt = n => Number(n).toLocaleString('es-PE');
  // GPS (2026-12-23, pedido del usuario): hasta 12 s para la primera lectura útil y luego sigue afinando hasta ±20 m o 1 minuto.
  // Verde hasta ±50 m, amarillo («aproximada») hasta ±150 m y rojo de ahí para arriba (antes ±132 m salía en verde).
  const HILOS = 3, GPS_PRIMERA = 12, GPS_AFINAR = 60, GPS_BUENA = 20, GPS_PRECISA = 50, GPS_ACEPTABLE = 150;
  const A = { fecha: '', yo: null, precision: Infinity, afinando: false, puntos: [], vistos: new Set(), escaneando: false, preparando: false, turno: 0 };

  const estado = (id, tipo, texto) => { $(id).dataset.estado = tipo; $(id).textContent = texto; };
  // Un escaneo cada 10 minutos (2026-11-26, pedido del usuario): el servidor lo controla y avisa cuánto falta; aquí el botón lo
  // muestra. El último resultado (lista, mapa y KMZ) sigue disponible mientras tanto.
  let relojEspera = null;
  const faltaMin = () => Math.ceil(Math.max(0, (A.proximo || 0) - Date.now()) / 60000);
  const botones = () => {
    const listo = !!(A.fecha && A.yo);
    const espera = faltaMin();
    const b = $('ocEscanear');
    b.classList.toggle('d-none', !listo);
    b.disabled = A.escaneando || espera > 0;
    b.innerHTML = espera > 0 ? `<i class="bi bi-hourglass-split me-1"></i>Podrás escanear de nuevo en ${espera} min` : '<i class="bi bi-radar me-1"></i>Escanear órdenes cercanas';
    $('ocReintentar').classList.toggle('d-none', listo || A.preparando);
    clearInterval(relojEspera);
    if (espera > 0) relojEspera = setInterval(() => { if (!document.hidden) botones(); }, 30000);
  };
  const esperar = (segundos) => { A.proximo = Date.now() + segundos * 1000; botones(); };

  async function api(q) {
    let r;
    try { r = await fetch('api/ordenes_cercanas.php?' + q, { headers: { Accept: 'application/json' } }); }
    catch { throw new Error('No se pudo conectar con el servidor.'); }
    const d = await r.json().catch(() => ({}));
    if (!r.ok || d.status !== 'success') throw Object.assign(new Error(d.message || 'No se pudo completar la consulta.'), { espera: d.espera || 0 });
    return d;
  }

  // Qué tan exacta es tu ubicación, a la vista: verde hasta ±50 m, amarillo hasta ±150 m, rojo más.
  const mostrarUbicacion = (texto = 'Ubicación detectada') => {
    const m = `±${Math.round(A.precision)} m`, mas = A.afinando ? ', afinando…' : '';
    if (A.precision <= GPS_PRECISA) estado('ocUbicacion', 'ok', `${texto} (${m})`);
    else if (A.precision <= GPS_ACEPTABLE) estado('ocUbicacion', 'baja', `${texto} (${m}): aproximada${mas}`);
    else estado('ocUbicacion', 'error', `${texto} (${m}): poco precisa${mas || '. Activa la ubicación precisa del celular'}`);
  };
  // GPS mientras la ventana está abierta: la primera lectura útil (hasta ±150 m, o la mejor a los 12 s) deja escanear y se sigue
  // afinando hasta ±20 m o 1 minuto. Una mejora clara (20 % más precisa) o un cambio de lugar real (más allá de ambos márgenes)
  // reordena la lista sola. Al cerrar la ventana se apaga, para cuidar la batería.
  let gpsId = null, gpsFin = null;
  const pararGps = () => {
    if (gpsId !== null) navigator.geolocation.clearWatch(gpsId);
    clearTimeout(gpsFin); gpsId = null;
    if (A.afinando) { A.afinando = false; if (A.yo) mostrarUbicacion(); }
  };
  const escucharGps = () => new Promise(listo => {
    if (!navigator.geolocation) {
      if (!A.yo) estado('ocUbicacion', 'error', 'Este navegador no permite detectar la ubicación.');
      return listo();
    }
    pararGps();
    A.afinando = true;
    const sinPermiso = () => { if (!A.yo) estado('ocUbicacion', 'error', 'No se pudo detectar tu ubicación. Permítela y pulsa Reintentar.'); };
    const primera = setTimeout(() => { sinPermiso(); listo(); }, GPS_PRIMERA * 1000);
    gpsId = navigator.geolocation.watchPosition(p => {
      const nueva = { lat: p.coords.latitude, lon: p.coords.longitude }, acc = p.coords.accuracy, primeraVez = !A.yo;
      const seMovio = !primeraVez && distancia(A.yo, nueva) * 1000 > A.precision + acc;
      if (primeraVez || seMovio || acc < A.precision * 0.8) {
        A.yo = nueva; A.precision = acc;
        mostrarUbicacion();
        if (!A.preparando) { if (primeraVez) botones(); pintar(); buscarCasas(); }
      }
      if (A.precision <= GPS_ACEPTABLE) { clearTimeout(primera); listo(); }
      if (A.precision <= GPS_BUENA) pararGps();
    }, e => {
      if (e.code !== e.PERMISSION_DENIED) return;   // sin señal un momento: sigue intentando hasta el minuto
      pararGps(); clearTimeout(primera); sinPermiso(); listo();
    }, { enableHighAccuracy: true, maximumAge: 0 });
    gpsFin = setTimeout(pararGps, GPS_AFINAR * 1000);
  });

  // Ubicación al día (2026-11-20, pedido del usuario): main.js guarda la última ubicación buena del usuario mientras tiene abierta
  // CUALQUIER pantalla del SGS. Si es reciente (menos de 2 min) y precisa, se usa al instante y el GPS sigue afinando por detrás
  // (si se movió de verdad o la precisión mejora, la lista se reordena sola). La fecha y el GPS se buscan a la vez.
  const guardada = () => {
    const m = document.querySelector('meta[name="sgs-ubicacion"]');
    if (!m) return null;
    try {
      const v = JSON.parse(sessionStorage.getItem(`sgs-ubicacion-${m.content}`));
      return v && Date.now() - v.t < 120000 && v.acc <= GPS_ACEPTABLE ? v : null;
    } catch { return null; }
  };
  async function preparar() {
    if (A.preparando) return;
    A.preparando = true; A.fecha = ''; A.yo = null; botones();
    estado('ocFecha', 'buscando', 'Detectando la fecha de hoy desde internet…');
    const g = guardada();
    A.precision = Infinity;
    if (g) {
      A.yo = { lat: g.lat, lon: g.lon }; A.precision = g.acc;
      mostrarUbicacion(`Tu ubicación de hace ${Math.max(1, Math.round((Date.now() - g.t) / 1000))} s`);
    } else estado('ocUbicacion', 'buscando', 'Detectando tu ubicación…');
    const gps = escucharGps();
    try {
      const r = await api('action=fecha');
      A.fecha = r.fecha;
      // Grupo de órdenes según el usuario (provincia, Lima instalaciones, Lima visitas técnicas): selector solo si tiene más de uno.
      $('ocGrupo').innerHTML = r.grupos.map(gr => `<option value="${esc(gr.codigo)}">${esc(gr.nombre)}</option>`).join('');
      $('ocGrupoFiltro').classList.toggle('d-none', r.grupos.length < 2);
      estado('ocFecha', 'ok', `Fecha de hoy: ${A.fecha}`);
    } catch (x) { estado('ocFecha', 'error', x.message); }
    if (!A.yo) await gps;                 // sin ubicación guardada se espera la primera lectura útil; el GPS sigue afinando por detrás
    A.preparando = false; botones(); pintar();
  }

  const distancia = (a, b) => {
    const R = 6371, rad = x => x * Math.PI / 180, dLat = rad(b.lat - a.lat), dLon = rad(b.lon - a.lon);
    const h = Math.sin(dLat / 2) ** 2 + Math.cos(rad(a.lat)) * Math.cos(rad(b.lat)) * Math.sin(dLon / 2) ** 2;
    return 2 * R * Math.asin(Math.sqrt(h));
  };
  // Con ubicación imprecisa no se manda el origen: Google Maps usa la del equipo.
  const ruta = p => `https://www.google.com/maps/dir/?api=1${A.precision <= GPS_ACEPTABLE ? `&origin=${A.yo.lat},${A.yo.lon}` : ''}&destination=${p.lat},${p.lon}&travelmode=driving`;

  const vacio = texto => `<p class="text-muted text-center py-4 mb-0"><i class="bi bi-inbox d-block mb-1"></i>${texto}</p>`;
  // Estados marcados (2026-11-26: se pueden marcar varios). Texto: "iniciadas", "iniciadas y canceladas"…
  const NOMBRE_ESTADO = { en_camino: 'En camino', iniciada: 'Iniciada', agendada: 'Agendada', finalizada: 'Finalizada', cancelada: 'Cancelada' };
  // Tiempo desde el último cambio de estado ('dd/mm/aaaa hh:mm:ss'): «45 min», «2 h 10 min».
  const tiempoDesde = (t) => {
    const m = /^(\d{2})\/(\d{2})\/(\d{4}) (\d{2}):(\d{2})/.exec(t || ''); if (!m) return '—';
    const min = Math.max(0, Math.floor((Date.now() - new Date(+m[3], m[2] - 1, +m[1], +m[4], +m[5])) / 60000));
    return min < 60 ? `${min} min` : `${Math.floor(min / 60)} h${min % 60 ? ` ${min % 60} min` : ''}`;
  };
  // Copiar el número de orden (2026-11-26, pedido del usuario): para pegarlo en «Ingresa el número de orden» de Nueva supervisión.
  const copiarBtn = (id) => id ? `<button type="button" class="btn btn-link btn-sm p-0 ms-1 align-baseline" data-copiar="${esc(id)}" title="Copiar el número de orden" aria-label="Copiar el número de orden ${esc(id)}"><i class="bi bi-clipboard"></i></button>` : '';
  document.addEventListener('click', async (ev) => {
    const b = ev.target.closest('[data-copiar]'); if (!b) return;
    ev.preventDefault();
    try { await navigator.clipboard.writeText(b.dataset.copiar); } catch { const t = document.createElement('textarea'); t.value = b.dataset.copiar; document.body.appendChild(t); t.select(); document.execCommand('copy'); t.remove(); }
    b.innerHTML = '<i class="bi bi-clipboard-check text-success"></i>';
    window.showToast?.(`Número de orden ${b.dataset.copiar} copiado`, 'success');
    setTimeout(() => { b.innerHTML = '<i class="bi bi-clipboard"></i>'; }, 1500);
  });
  const marcados = () => [...document.querySelectorAll('#ocEstados input:checked')];
  const estadoTexto = () => {
    const t = marcados().map(c => c.nextElementSibling.textContent.toLowerCase());
    return t.length > 1 ? t.slice(0, -1).join(', ') + ' y ' + t[t.length - 1] : (t[0] || '');
  };
  function pintar() {
    if (!A.yo) { $('ocLista').innerHTML = ''; return; }
    const l = visibles();
    $('ocVista').classList.toggle('d-none', !l.length || A.escaneando);
    if (A.mapa) dibujarMapa(l);
    if (!l.length) {
      $('ocLista').innerHTML = vacio(A.escaneando ? 'Buscando órdenes…' : A.puntos.length ? 'Ninguna orden en ese radio. Prueba uno mayor.' : A.leido ? `No hay órdenes ${estadoTexto()} hoy.` : 'Pulsa «Escanear órdenes cercanas».');
      return;
    }
    $('ocLista').innerHTML = `<div class="table-responsive"><table class="table table-sm table-hover mb-0 align-middle sgs-tabla-tarjetas small"><thead><tr>
      <th>Tipo de trabajo</th><th>Estado</th><th>Ubicación</th><th>N° de orden</th><th>Cuadrilla</th><th>Hora del estado</th><th>Dirección</th></tr></thead><tbody>${
      l.map(p => `<tr><td data-label="Tipo de trabajo">${esc(p.tipo || '—')}</td><td data-label="Estado">${esc(p.cambio?.estado || NOMBRE_ESTADO[p.estado] || '—')}</td>
        <td data-label="Ubicación"><a class="text-nowrap" href="${ruta(p)}" target="_blank" rel="noopener" title="Ver la ruta en Google Maps"><i class="bi bi-sign-turn-right me-1"></i>${p.km.toFixed(2)} km</a>${ORIGEN[p.origen] || ''}</td>
        <td data-label="N° de orden" class="text-nowrap">${esc(p.id || '—')}${copiarBtn(p.id)}</td><td data-label="Cuadrilla">${esc(p.cuadrilla || '—')}</td>
        <td data-label="Hora del estado" class="text-nowrap" title="Hora en que cambió de estado y tiempo que lleva en él">${p.cambio ? `${esc(p.cambio.desde.slice(11, 16))} · ${tiempoDesde(p.cambio.desde)}` : '—'}</td><td data-label="Dirección">${esc(p.direccion || '—')}</td></tr>`).join('')
    }</tbody></table></div>`;
  }

  // Órdenes del radio elegido, de la más cercana a la más lejana (tabla, mapa y KMZ).
  const visibles = () => {
    const radio = +$('ocRadio').value;
    let l = A.puntos.map(p => ({ ...p, km: distancia(A.yo, p) }));
    if (radio) l = l.filter(p => p.km <= radio);
    return l.sort((a, b) => a.km - b.km);
  };

  // Mapa (2026-11-26, pedido del usuario): gratuito (Leaflet con teselas de Esri, como el Dashboard; sin la API de Google). Se arma
  // solo al pulsar «Ver mapa»: casa verde = foto de la fachada, punto rojo = ubicación de la orden, azul = tú y el círculo del radio.
  // Colores por estado (2026-11-26, pedido del usuario): iniciada verde, cancelada roja, finalizada azul, agendada (pendiente)
  // amarilla; tu ubicación en negro. El estado sale del historial de Phoenix si ya se leyó; si no, del estado buscado.
  const COLOR = { en_camino: '#7B3FB5', iniciada: '#1E7B45', cancelada: '#B3261E', finalizada: '#1565C0', agendada: '#E0A800', otro: '#6B6D70', yo: '#141414' };
  const LEYENDA = [['en_camino', 'En camino'], ['iniciada', 'Iniciada'], ['agendada', 'Agendada / pendiente'], ['finalizada', 'Finalizada'], ['cancelada', 'Cancelada'], ['otro', 'Otro estado']];
  const claveEstado = p => {
    const t = String(p.cambio?.estado || p.estado || '').toLowerCase();
    return (t.startsWith('en cam') || t.startsWith('en_cam')) ? 'en_camino' : t.startsWith('inici') ? 'iniciada' : t.startsWith('cancel') ? 'cancelada' : t.startsWith('finaliz') ? 'finalizada'
      : (t.startsWith('agend') || t.startsWith('pendien')) ? 'agendada' : 'otro';
  };
  // Leaflet se carga solo al abrir el mapa (si la pantalla no lo trae ya): quien no usa el mapa no lo descarga.
  const LEAFLET = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet';
  const cargarLeaflet = () => window.L ? Promise.resolve() : new Promise((listo, falla) => {
    const css = document.createElement('link'); css.rel = 'stylesheet'; css.href = LEAFLET + '.css'; document.head.appendChild(css);
    const js = document.createElement('script'); js.src = LEAFLET + '.js'; js.onload = listo; js.onerror = falla; document.head.appendChild(js);
  });
  function dibujarMapa(l) {
    if (!window.L) return;
    if (!A.mapa) {
      A.mapa = L.map('ocMapa');
      L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Street_Map/MapServer/tile/{z}/{y}/{x}', { maxZoom: 19, attribution: 'Tiles © Esri' }).addTo(A.mapa);
      A.capa = L.layerGroup().addTo(A.mapa);
      A.leyenda = L.control({ position: 'bottomright' });
      A.leyenda.onAdd = () => L.DomUtil.create('div', 'sgs-mapa-leyenda sgs-mapa-leyenda--fija');
      A.leyenda.addTo(A.mapa);
    }
    // Leyenda: solo los estados que hay en el mapa, con cuántas órdenes tiene cada uno.
    const cuenta = {}; l.forEach(p => { const k = claveEstado(p); cuenta[k] = (cuenta[k] || 0) + 1; });
    A.leyenda.getContainer().innerHTML = '<div class="sgs-mapa-leyenda-lista">'
      + LEYENDA.filter(([k]) => cuenta[k]).map(([k, t]) => `<div class="sgs-mapa-leyenda-fila"><span class="sgs-mapa-leyenda-color" style="background:${COLOR[k]}"></span>${t}<small>${cuenta[k]}</small></div>`).join('')
      + `<div class="sgs-mapa-leyenda-fila"><span class="sgs-mapa-leyenda-color" style="background:${COLOR.yo}"></span>Tu ubicación</div></div>`;
    A.capa.clearLayers();
    const yo = [A.yo.lat, A.yo.lon];
    L.circle(yo, { radius: (+$('ocRadio').value || 5) * 1000, color: COLOR.yo, weight: 1, fillOpacity: 0.05 }).addTo(A.capa);
    L.circleMarker(yo, { radius: 7, color: '#fff', weight: 2, fillColor: COLOR.yo, fillOpacity: 1 }).bindPopup('Tu ubicación').addTo(A.capa);
    l.forEach(p => L.circleMarker([p.lat, p.lon], { radius: 7, color: '#fff', weight: 2, fillColor: COLOR[claveEstado(p)], fillOpacity: 0.95 })
      .bindPopup(`<strong>Orden ${esc(p.id || '—')}</strong>${copiarBtn(p.id)}<br>${esc(p.cambio?.estado || NOMBRE_ESTADO[p.estado] || '')}${p.cambio ? ` desde las ${esc(p.cambio.desde.slice(11, 16))} (${tiempoDesde(p.cambio.desde)})` : ''}<br>${esc(p.tipo || '')}<br>${esc(p.cuadrilla || '')}<br>${p.origen === 'casa' ? 'Foto de la fachada' : 'Ubicación de la orden'} · ${p.km.toFixed(2)} km · <a href="${ruta(p)}" target="_blank" rel="noopener">Ver ruta</a>`)
      .addTo(A.capa));
    A.mapa.fitBounds(L.latLngBounds([yo, ...l.map(p => [p.lat, p.lon])]).pad(0.15));
    setTimeout(() => A.mapa.invalidateSize(), 50);
  }
  $('ocVerMapa').addEventListener('click', () => {
    const caja = $('ocMapa'), abrir = caja.classList.contains('d-none');
    caja.classList.toggle('d-none', !abrir);
    $('ocVerMapa').setAttribute('aria-expanded', String(abrir));
    $('ocVerMapa').innerHTML = abrir ? '<i class="bi bi-map me-1"></i>Ocultar mapa' : '<i class="bi bi-map me-1"></i>Ver mapa';
    if (abrir) cargarLeaflet().then(() => dibujarMapa(visibles())).catch(() => { caja.textContent = 'No se pudo cargar el mapa. Revisa tu conexión.'; });
  });

  // KMZ (2026-11-26): las órdenes del radio en un KML comprimido (ZIP sin compresión, armado aquí: sin librerías), para Google Earth.
  const crc32 = (bytes) => { let c, crc = -1; for (let i = 0; i < bytes.length; i++) { c = (crc ^ bytes[i]) & 0xff; for (let k = 0; k < 8; k++) c = c & 1 ? (c >>> 1) ^ 0xEDB88320 : c >>> 1; crc = (crc >>> 8) ^ c; } return (crc ^ -1) >>> 0; };
  function zipUnArchivo(nombre, datos) {
    const n = new TextEncoder().encode(nombre), crc = crc32(datos), t = datos.length;
    const cab = (firma, extra) => { const b = new DataView(new ArrayBuffer(extra)); b.setUint32(0, firma, true); return b; };
    const local = cab(0x04034b50, 30); [[4, 20, 2], [14, crc, 4], [18, t, 4], [22, t, 4], [26, n.length, 2]].forEach(([o, v, z]) => z === 2 ? local.setUint16(o, v, true) : local.setUint32(o, v, true));
    const central = cab(0x02014b50, 46); [[4, 20, 2], [6, 20, 2], [16, crc, 4], [20, t, 4], [24, t, 4], [28, n.length, 2]].forEach(([o, v, z]) => z === 2 ? central.setUint16(o, v, true) : central.setUint32(o, v, true));
    const fin = cab(0x06054b50, 22); [[8, 1, 2], [10, 1, 2], [12, 46 + n.length, 4], [16, 30 + n.length + t, 4]].forEach(([o, v, z]) => z === 2 ? fin.setUint16(o, v, true) : fin.setUint32(o, v, true));
    return new Blob([local, n, datos, central, n, fin], { type: 'application/vnd.google-earth.kmz' });
  }
  $('ocKmz').addEventListener('click', () => {
    const l = visibles(), x = v => String(v ?? '').replace(/[<>&'"]/g, c => ({ '<': '&lt;', '>': '&gt;', '&': '&amp;', "'": '&apos;', '"': '&quot;' }[c]));
    const marca = (id, color) => `<Style id="${id}"><IconStyle><color>${color}</color><Icon><href>http://maps.google.com/mapfiles/kml/paddle/wht-blank.png</href></Icon></IconStyle></Style>`;
    const kml = `<?xml version="1.0" encoding="UTF-8"?><kml xmlns="http://www.opengis.net/kml/2.2"><Document><name>Órdenes cercanas ${x(estadoTexto())}</name>`
      + Object.entries(COLOR).map(([k, h]) => marca(k, 'ff' + h.slice(5, 7) + h.slice(3, 5) + h.slice(1, 3))).join('')
      + `<Placemark><name>Mi ubicación</name><styleUrl>#yo</styleUrl><Point><coordinates>${A.yo.lon},${A.yo.lat},0</coordinates></Point></Placemark>`
      + l.map(p => `<Placemark><name>Orden ${x(p.id)}</name><description>${x([p.tipo, p.cuadrilla, p.direccion, p.cambio?.estado || NOMBRE_ESTADO[p.estado], p.km.toFixed(2) + ' km', p.origen === 'casa' ? 'Foto de la fachada' : 'Ubicación de la orden'].filter(Boolean).join(' · '))}</description><styleUrl>#${claveEstado(p)}</styleUrl><Point><coordinates>${p.lon},${p.lat},0</coordinates></Point></Placemark>`).join('')
      + '</Document></kml>';
    const a = document.createElement('a');
    a.href = URL.createObjectURL(zipUnArchivo('doc.kml', new TextEncoder().encode(kml)));
    const h = new Date(); a.download = `ordenes_cercanas_${h.getFullYear()}${String(h.getMonth() + 1).padStart(2, '0')}${String(h.getDate()).padStart(2, '0')}_${String(h.getHours()).padStart(2, '0')}${String(h.getMinutes()).padStart(2, '0')}.kmz`;
    a.click(); setTimeout(() => URL.revokeObjectURL(a.href), 2000);
  });

  // Ubicación de la casa (2026-11-20, pedido del usuario): para las órdenes que se muestran (las más cercanas) se piden en Phoenix
  // las coordenadas de la foto de la fachada, de a 6 y hasta 18. Con foto, la distancia y la ruta usan esa ubicación; sin foto,
  // la de la orden. Un ícono chico en Ubicación dice cuál es (casa verde / punto rojo; la leyenda va arriba, en «Ten en cuenta»).
  const ORIGEN = {
    casa: '<i class="bi bi-house-fill text-success ms-1" title="Ubicación de la foto de la fachada" aria-label="Ubicación de la foto de la fachada"></i>',
    orden: '<i class="bi bi-geo-alt-fill text-danger ms-1" title="Ubicación de la orden: no hay foto de la fachada" aria-label="Ubicación de la orden"></i>',
  };
  const CASAS_MAX = 18, CASAS_LOTE = 6;
  let buscandoCasas = false;
  async function buscarCasas() {
    if (buscandoCasas || !A.yo || !A.leido) return;
    const turno = A.turno, radio = +$('ocRadio').value;
    let l = A.puntos.map(p => ({ p, km: distancia(A.yo, p) }));
    if (radio) l = l.filter(x => x.km <= radio);
    const faltan = l.sort((a, b) => a.km - b.km).slice(0, CASAS_MAX).map(x => x.p).filter(p => p.id && !p.origen);
    if (!faltan.length) return;
    buscandoCasas = true;
    try {
      for (let i = 0; i < faltan.length && turno === A.turno; i += CASAS_LOTE) {
        const lote = faltan.slice(i, i + CASAS_LOTE);
        let r;
        try { r = await api(`action=casas&ids=${lote.map(p => encodeURIComponent(p.id)).join(',')}`); } catch { break; }
        if (turno !== A.turno) return;
        lote.forEach(p => {
          const c = r.casas && r.casas[p.id]; if (c) { p.lat = c.lat; p.lon = c.lon; p.origen = 'casa'; } else p.origen = 'orden';
          const e = r.estados && r.estados[p.id]; if (e) p.cambio = e;
        });
        pintar();
      }
    } finally { buscandoCasas = false; }
  }
  const agregar = puntos => puntos.forEach(p => {
    const k = p.id || `${p.lat}|${p.lon}|${p.direccion}`;
    if (!A.vistos.has(k)) { A.vistos.add(k); A.puntos.push(p); }
  });

  async function escanear() {
    const turno = ++A.turno, vigente = () => turno === A.turno;
    A.escaneando = true; A.leido = false; A.puntos = []; A.vistos = new Set(); botones(); pintar();
    $('ocAvance').textContent = 'Conectando con Winbo…';
    try {
      const estados = marcados().map(c => c.value);
      if (!estados.length) throw new Error('Marca al menos un estado.');
      const grupo = `grupo=${encodeURIComponent($('ocGrupo').value)}`;
      // Un solo inicio trae la primera página de cada estado marcado; luego se leen las demás páginas de todos.
      const r = await api(`action=inicio&${grupo}&estados=${estados.join(',')}`);
      if (r.espera) esperar(r.espera);
      if (!vigente()) return;
      const conEstado = (puntos, estado) => (puntos || []).map(p => ({ ...p, estado }));
      r.lotes.forEach(l => agregar(conEstado(l.puntos, l.estado))); pintar();
      r.fecha = r.lotes[0]?.fecha || '';
      const cola = r.lotes.flatMap(l => Array.from({ length: Math.max(0, l.paginas - 1) }, (_, i) => ({ l, n: i + 2 })));
      const total = r.lotes.reduce((s, l) => s + Math.max(1, l.paginas), 0);
      let leidas = r.lotes.length, fallos = 0;
      const avance = () => { $('ocAvance').textContent = `Escaneando… página ${fmt(leidas)} de ${fmt(total)}`; };
      avance();
      const trabajador = async () => {
        while (cola.length && vigente()) {
          const { l, n } = cola.shift();
          try { const d = await api(`action=pagina&n=${n}&fecha=${encodeURIComponent(l.fecha)}&${grupo}&estado=${l.estado}`); if (vigente()) { agregar(conEstado(d.puntos, l.estado)); pintar(); } }
          catch { fallos++; }
          leidas++; if (vigente()) avance();
        }
      };
      await Promise.all(Array.from({ length: HILOS }, trabajador));
      if (!vigente()) return;
      A.leido = true;
      $('ocAvance').textContent = `${fmt(A.puntos.length)} órdenes ${estadoTexto()} el ${r.fecha}${fallos ? ` · ${fmt(fallos)} páginas no se pudieron leer` : ''}`;
    } catch (x) {
      if (x.espera) esperar(x.espera);
      if (vigente()) $('ocAvance').textContent = x.message;
    }
    if (vigente()) { A.escaneando = false; botones(); pintar(); buscarCasas(); }
  }

  $('ocEscanear').addEventListener('click', escanear);
  $('ocReintentar').addEventListener('click', preparar);
  $('ocRadio').addEventListener('change', () => { pintar(); buscarCasas(); });
  // Otro grupo u otro estado: lo escaneado ya no vale; se detiene lo que esté en curso y se vuelve a escanear a pedido.
  const reiniciar = () => {
    A.turno++; A.escaneando = false; A.leido = false; A.puntos = []; A.vistos = new Set();
    $('ocAvance').textContent = ''; botones(); pintar();
  };
  $('ocGrupo').addEventListener('change', reiniciar);
  // Combo con checks: el botón muestra lo marcado («Iniciadas, Canceladas» o «Elige estados»).
  $('ocEstados').addEventListener('change', () => {
    $('ocEstadoBtn').textContent = marcados().map(c => c.nextElementSibling.textContent).join(', ') || 'Elige estados';
    reiniciar();
  });
  // Al volver a abrir la ventana, el GPS vuelve a afinar (antes quedaba la ubicación de la primera vez aunque te hubieras movido).
  modal.addEventListener('show.bs.modal', () => { if (!(A.fecha && A.yo)) preparar(); else escucharGps(); });
  modal.addEventListener('hidden.bs.modal', () => { A.turno++; A.escaneando = false; pararGps(); botones(); clearInterval(relojEspera); });

})();
