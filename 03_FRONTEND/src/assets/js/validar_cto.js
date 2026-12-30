// 03_FRONTEND/src/assets/js/validar_cto.js - Ventana "Validar CTO" de Supervisiones (2026-12-23). Lógica: config/validar_cto.php.
// Sin sondeos: una sola consulta al pulsar Consultar; el servidor espera la respuesta del bot de Telegram (suele tardar unos 20 s).
// Pedido del usuario: la ubicación de la CTO con Google Maps y la sección «Ordenado», un puerto por fila con las potencias tal
// como las manda el bot (0 dBm también). El texto del bot no se muestra. Lo que viene del bot se pone con textContent.
(() => {
  const modal = document.getElementById('modalValidarCto');
  if (!modal) return;
  const $ = id => document.getElementById(id);
  const token = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
  const CODIGO = /^[A-Za-z0-9][A-Za-z0-9 ._\/-]{1,39}$/;
  const INACTIVO = 'El sistema de consulta no está activo.';   // pedido del usuario: ante cualquier falla, solo esto
  const INSIGNIA = { libre: ['Libre', 'bg-success'], ocupado: ['Ocupado', 'bg-danger'], suspendido: ['Suspendido', 'bg-warning'] };
  let consultando = false;
  let puertos = [];
  let filtro = 'todos';

  const estado = (tipo, texto) => {
    const e = $('ctoEstado');
    e.classList.toggle('d-none', !texto);
    e.classList.toggle('d-block', !!texto);
    e.dataset.estado = tipo;
    e.textContent = texto;
  };

  // DISPONIBLE = libre; OCUPADO = ocupado, o suspendido si su servicio está suspendido; otro estado se muestra como lo dice el bot.
  const tipoDe = p => /^(DISPONIBLE|LIBRE)/i.test(p.estado) ? 'libre'
    : /^OCUPADO/i.test(p.estado) ? (/SUSPEND/i.test(p.servicio) ? 'suspendido' : 'ocupado') : 'otro';
  const oracion = t => (t ? t.charAt(0).toUpperCase() + t.slice(1).toLowerCase() : '—');
  const potencia = (v, unidad) => (typeof v === 'number' ? `${v} ${unidad}` : '—');

  const celda = (etiqueta, texto, clase) => {
    const td = document.createElement('td');
    td.dataset.label = etiqueta;
    td.className = clase;
    td.textContent = texto;
    return td;
  };

  const marcar = boton => $('ctoFiltros').querySelectorAll('.filter-tab-btn').forEach(b => {
    b.classList.toggle('active', b === boton);
    b.setAttribute('aria-pressed', String(b === boton));
  });

  function pintarFilas() {
    const filas = puertos.filter(p => filtro === 'todos'
      || (filtro === 'libre' ? p.tipo === 'libre' : p.tipo === 'ocupado' || p.tipo === 'suspendido'));
    $('ctoFilas').replaceChildren(...filas.map(p => {
      const libre = p.tipo === 'libre';
      const vacio = libre ? ' cto-vacio' : '';   // en celular, la tarjeta de un puerto libre muestra solo puerto y estado
      const [nombre, color] = INSIGNIA[p.tipo] || [oracion(p.estado), 'bg-secondary'];
      const insignia = document.createElement('span');
      insignia.className = `badge ${color}`;
      insignia.textContent = nombre;
      const conEstado = celda('Estado', '', '');
      conEstado.append(insignia);
      const tr = document.createElement('tr');
      tr.append(
        celda('Puerto', String(p.puerto), 'fw-bold pc-num'),
        conEstado,
        celda('Servicio', libre ? '—' : oracion(p.servicio), vacio.trim()),
        celda('Código de servicio', libre ? '—' : (p.codigo_servicio || '—'), 'pc-num' + vacio),
        celda('ONT', libre ? '—' : potencia(p.ont_dbm, 'dBm'), 'text-end pc-num' + vacio),
        celda('OLT', libre ? '—' : potencia(p.olt_dbm, 'dBm'), 'text-end pc-num' + vacio),
        celda('Diferencia', libre ? '—' : potencia(p.diferencia_db, 'dB'), 'text-end pc-num' + vacio));
      return tr;
    }));
    $('ctoTabla').classList.toggle('d-none', !filas.length);
    $('ctoSinFilas').classList.toggle('d-none', filas.length > 0);
    $('ctoSinFilasTexto').textContent = puertos.length ? 'No hay puertos para mostrar.' : 'El bot no devolvió puertos para esta CTO.';
  }

  // Ubicación de la CTO: coordenadas, copiar, Mapa y Cómo llegar.
  function ubicar(u) {
    const hay = !!u && Number.isFinite(u.lat) && Number.isFinite(u.lon);
    $('ctoUbicacion').classList.toggle('d-none', !hay);
    if (!hay) return;
    const punto = `${u.lat},${u.lon}`;
    $('ctoCoordenadas').textContent = `${u.lat}, ${u.lon}`;
    $('ctoCopiar').dataset.punto = punto;
    $('ctoMapa').href = `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(punto)}`;
    $('ctoLlegar').href = `https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(punto)}`;
  }

  function mostrar(d) {
    puertos = (Array.isArray(d.puertos) ? d.puertos : []).map(p => ({ ...p, tipo: tipoDe(p) }));
    const cuenta = tipo => puertos.filter(p => p.tipo === tipo).length;
    const libres = cuenta('libre'), suspendidos = cuenta('suspendido'), ocupados = cuenta('ocupado') + suspendidos;
    const otros = puertos.length - libres - ocupados;
    $('ctoNombre').textContent = d.cto || d.codigo;
    const estadoCto = $('ctoEstadoCto');
    estadoCto.textContent = d.estado_cto || '';
    estadoCto.className = `badge ${puertos.length ? 'bg-success' : 'bg-secondary'}${d.estado_cto ? '' : ' d-none'}`;
    $('ctoHora').textContent = (d.consulta ? `Consulta: ${d.consulta}` : `Respondió a las ${d.hora}`)
      + (d.guardada ? ' · de hace menos de 5 minutos' : '');
    ubicar(d.ubicacion);
    $('ctoTotal').textContent = puertos.length;
    $('ctoLibres').textContent = libres;
    $('ctoOcupados').textContent = ocupados;
    $('ctoSuspendidos').textContent = suspendidos;
    $('ctoOtros').textContent = otros;
    $('ctoOtrosCaja').classList.toggle('d-none', otros === 0);
    $('ctoCuentaTodos').textContent = puertos.length;
    $('ctoCuentaLibre').textContent = libres;
    $('ctoCuentaOcupado').textContent = ocupados;
    filtro = 'todos';
    marcar($('ctoFiltros').querySelector('[data-filtro="todos"]'));
    pintarFilas();
    $('ctoResultado').classList.remove('d-none');
  }

  // 2026-12-30: el hosting corta cada visita a los 30 s y el bot a veces tarda más. El servidor le pregunta al bot después de
  // contestar («pendiente») y la ventana vuelve a preguntar por la respuesta: pocas veces y solo mientras espera (hasta 1 min).
  const ESPERAS = [14, 8, 8, 10, 10, 12];   // segundos antes de cada nueva pregunta

  async function pedir(codigo, seguir) {
    const datos = new FormData();
    datos.append('codigo', codigo);
    if (seguir) datos.append('seguir', '1');
    let r;
    try {
      r = await fetch('api/validar_cto.php?action=consultar', { method: 'POST', headers: { 'X-CSRF-Token': token(), Accept: 'application/json' }, body: datos });
    } catch { throw new Error(INACTIVO); }
    const d = await r.json().catch(() => ({}));
    if (!r.ok || !['success', 'pendiente'].includes(d.status)) throw new Error(d.message || INACTIVO);
    return d;
  }

  async function consultar(codigo) {
    let d = await pedir(codigo, false);
    for (const s of ESPERAS) {
      if (d.status !== 'pendiente') break;
      await new Promise(listo => setTimeout(listo, s * 1000));
      d = await pedir(codigo, true);
    }
    if (d.status === 'pendiente') throw new Error(INACTIVO);
    return d;
  }

  $('ctoForm').addEventListener('submit', async ev => {
    ev.preventDefault();
    if (consultando) return;
    const codigo = $('ctoCodigo').value.trim().replace(/\s+/g, ' ').toUpperCase();   // el campo ya se ve en mayúsculas
    if (!CODIGO.test(codigo)) {
      estado('error', 'Escribe un código de CTO válido: letras, números y guiones.');
      $('ctoCodigo').focus();
      return;
    }
    consultando = true;
    $('ctoValidar').disabled = true;
    $('ctoResultado').classList.add('d-none');
    estado('buscando', `Preguntándole al bot por ${codigo}…`);
    try {
      mostrar(await consultar(codigo));
      estado('', '');
    } catch (e) {
      estado('error', e.message);
    } finally {
      consultando = false;
      $('ctoValidar').disabled = false;
    }
  });

  $('ctoFiltros').addEventListener('click', ev => {
    const b = ev.target.closest('[data-filtro]');
    if (!b) return;
    filtro = b.dataset.filtro;
    marcar(b);
    pintarFilas();
  });
  $('ctoCopiar').addEventListener('click', async () => {
    const punto = $('ctoCopiar').dataset.punto || '';
    try { await navigator.clipboard.writeText(punto); window.showToast?.('Coordenadas copiadas.', 'success'); }
    catch { window.prompt('Copia las coordenadas:', punto); }
  });
  modal.addEventListener('shown.bs.modal', () => $('ctoCodigo').focus());
})();
