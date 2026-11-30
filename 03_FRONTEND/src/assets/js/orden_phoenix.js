// 03_FRONTEND/src/assets/js/orden_phoenix.js - Ventana «Ingresa el número de orden» de Nueva supervisión (2026-11-26).
// Va APARTE de supervision_lista.js a propósito: si algo falla aquí, la lista y el formulario siguen funcionando como siempre.
// Flujo: «Nueva supervisión» → esta ventana → busca en Phoenix (api/orden_phoenix.php) → abre el formulario de siempre
// (window.sgsAbrirNuevaSupervision) y pega número de orden, ticket y código de pedido. Ahí termina; no guarda nada por su cuenta.
// Arranca con DOMContentLoaded: la página carga este archivo antes que Bootstrap (index.php lo pone al final).
document.addEventListener('DOMContentLoaded', () => {
  try {
    const boton = document.getElementById('toggleNewBtn');
    if (!boton || !window.bootstrap || typeof window.sgsAbrirNuevaSupervision !== 'function') return;
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const caja = document.createElement('div');
    caja.innerHTML = `<div class="modal fade" id="modalOrdenPhoenix" tabindex="-1" aria-labelledby="modalOrdenPhoenixTitulo" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered modal-sm"><div class="modal-content"><form id="formOrdenPhoenix" novalidate>
        <div class="modal-header"><h5 class="modal-title" id="modalOrdenPhoenixTitulo"><i class="bi bi-hash me-2 text-primary"></i>Nueva supervisión</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
        <div class="modal-body">
          <div id="opEnCurso" class="d-none mb-3"></div>
          <div id="opConPhoenix">
            <label class="form-label" for="opNumero">Ingresa el número de orden</label>
            <input class="form-control" id="opNumero" inputmode="numeric" maxlength="15" placeholder="Ej. 3637064" autocomplete="off">
          </div>
          <small class="text-muted d-block mt-1" id="opAyuda">Se buscará en Phoenix y se llenarán el ticket, el código de pedido y la dirección.</small>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-win d-none" id="opModoNueva"><i class="bi bi-plus-lg me-1"></i>Nueva supervisión</button>
          <button type="button" class="btn btn-outline-secondary" id="opManual">Ingresar manualmente</button>
          <button type="submit" class="btn btn-win" id="opBuscar"><i class="bi bi-search me-1"></i>Buscar y continuar</button>
        </div>
      </form></div></div></div>`;
    document.body.appendChild(caja.firstElementChild);
    const $ = (id) => document.getElementById(id);
    const modal = bootstrap.Modal.getOrCreateInstance($('modalOrdenPhoenix'));
    let sinResultado = '';   // número que no se encontró: el segundo clic continúa con él

    // Paso 1: si tiene supervisiones en curso, elige «Continuar» una de ellas o «Nueva supervisión» (máximo 2 en curso).
    const MAX_EN_CURSO = 2;
    let enCurso = [];   // sus supervisiones en curso (se leen al abrir la ventana)
    const mismoNumero = (a, b) => String(a || '').replace(/\D/g, '').replace(/^0+/, '') === String(b || '').replace(/\D/g, '').replace(/^0+/, '');
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const pasoNumero = (activo) => {
      $('opEnCurso').classList.add('d-none');
      $('opModoNueva').classList.add('d-none');
      $('opManual').classList.remove('d-none');
      if (activo) {
        $('opConPhoenix').classList.remove('d-none'); $('opBuscar').classList.remove('d-none'); $('opBuscar').disabled = false;
        $('opManual').textContent = 'Ingresar manualmente'; $('opManual').className = 'btn btn-outline-secondary';
        $('opAyuda').textContent = 'Phoenix conectado: se llenarán el ticket, el código de pedido y la dirección.';
        setTimeout(() => $('opNumero').focus(), 50);
        return;
      }
      $('opConPhoenix').classList.add('d-none'); $('opBuscar').classList.add('d-none');
      $('opManual').textContent = 'Continuar manualmente'; $('opManual').className = 'btn btn-win';
      $('opAyuda').innerHTML = '<span class="text-danger"><i class="bi bi-exclamation-triangle me-1"></i>Phoenix no está activo: ingresa los códigos de manera manual.</span>';
    };
    const pasoEleccion = (lista, activo) => {
      const llena = lista.length >= MAX_EN_CURSO;
      $('opEnCurso').innerHTML = `<p class="small text-muted mb-2">${lista.length === 1 ? 'Tienes una supervisión en curso:' : '¿Qué supervisión deseas continuar?'}</p>`
        + lista.map(x => `<button type="button" class="btn btn-outline-secondary w-100 text-start mb-2" data-continuar="${x.id}">
            <i class="bi bi-play-circle me-1"></i><strong>Continuar ${esc(x.codigo)}</strong>
            <small class="d-block text-muted">${esc([x.numero_orden ? 'Orden ' + x.numero_orden : (x.ticket_codigo || ''), x.tipo, x.desde ? 'desde ' + x.desde : ''].filter(Boolean).join(' · '))}</small></button>`).join('')
        + (llena ? `<p class="small text-danger mb-0"><i class="bi bi-exclamation-triangle me-1"></i>Ya tienes ${MAX_EN_CURSO} en curso: termina una para iniciar otra.</p>` : '');
      $('opEnCurso').classList.remove('d-none');
      $('opConPhoenix').classList.add('d-none'); $('opBuscar').classList.add('d-none'); $('opManual').classList.add('d-none');
      $('opModoNueva').classList.toggle('d-none', llena);
      $('opAyuda').textContent = '';
      $('opModoNueva').onclick = () => pasoNumero(activo);
    };
    $('modalOrdenPhoenix').addEventListener('click', (ev) => {
      const b = ev.target.closest('[data-continuar]'); if (!b) return;
      modal.hide();
      window.sgsAbrirSupervision?.(Number(b.dataset.continuar));
    });

    const abrir = async (datos) => {
      modal.hide();
      const nueva = await window.sgsAbrirNuevaSupervision();
      if (!nueva || !datos) return;   // si se abrió una supervisión ya en curso, no se le pisa nada
      [['new_numero_orden', datos.numero], ['new_ticket_codigo', datos.ticket], ['new_pedido_codigo', datos.pedido], ['new_direccion', datos.direccion]].forEach(([id, valor]) => {
        const el = $(id);
        if (el && valor && !el.disabled) { el.value = valor; el.dispatchEvent(new Event('input', { bubbles: true })); el.dispatchEvent(new Event('change', { bubbles: true })); }
      });
      // Se guarda al instante en la supervisión en proceso: al continuarla después, los datos siguen ahí.
      try { await window.sgsGuardarNuevaAhora?.(); } catch {}
    };

    // El botón «Nueva supervisión» abre primero esta ventana (el formulario se abre después, con abrir()).
    boton.addEventListener('click', (ev) => {
      ev.stopImmediatePropagation(); ev.preventDefault();
      sinResultado = ''; $('opNumero').value = ''; $('opNumero').classList.remove('is-invalid');
      $('opConPhoenix').classList.remove('d-none'); $('opBuscar').classList.remove('d-none');
      $('opManual').textContent = 'Ingresar manualmente'; $('opManual').className = 'btn btn-outline-secondary';
      $('opBuscar').disabled = true; $('opBuscar').innerHTML = '<i class="bi bi-search me-1"></i>Buscar y continuar';
      $('opAyuda').textContent = 'Conectando con Phoenix…';
      modal.show();
      // Al abrir (2026-11-26): sus supervisiones en curso y si Phoenix está activo, en una sola consulta.
      $('opEnCurso').classList.add('d-none'); $('opModoNueva').classList.add('d-none');
      fetch('api/orden_phoenix.php?inicio=1', { headers: { 'X-CSRF-Token': csrf } }).then(r => r.json()).catch(() => ({ en_curso: [], activo: false })).then(r => {
        const lista = Array.isArray(r.en_curso) ? r.en_curso : [];
        enCurso = lista;
        if (lista.length) pasoEleccion(lista, !!r.activo); else pasoNumero(!!r.activo);
      });
    }, true);
    $('modalOrdenPhoenix').addEventListener('shown.bs.modal', () => $('opNumero').focus());
    $('opManual').addEventListener('click', () => abrir(null));
    $('formOrdenPhoenix').addEventListener('submit', async (ev) => {
      ev.preventDefault();
      const numero = $('opNumero').value.replace(/\D/g, '');
      if (!numero) { $('opNumero').classList.add('is-invalid'); $('opAyuda').textContent = 'Escribe el número de orden o pulsa «Ingresar manualmente».'; return; }
      // Misma orden que una supervisión que ya tiene en curso: se avisa y se ofrece continuar esa (2026-11-26).
      const repetida = enCurso.find(x => mismoNumero(x.numero_orden, numero));
      if (repetida) {
        $('opAyuda').innerHTML = `<span class="text-danger"><i class="bi bi-exclamation-triangle me-1"></i>Ya tienes una supervisión en curso con esa orden (${esc(repetida.codigo)}).</span> <button type="button" class="btn btn-link btn-sm p-0 align-baseline" data-continuar="${repetida.id}">Continuarla</button>`;
        return;
      }
      if (sinResultado === numero) return abrir({ numero });
      $('opBuscar').disabled = true; $('opAyuda').textContent = 'Buscando en Phoenix…';
      try {
        const r = await (await fetch(`api/orden_phoenix.php?numero=${encodeURIComponent(numero)}`, { headers: { 'X-CSRF-Token': csrf } })).json();
        if (r.status === 'success') return abrir(r.data);
        sinResultado = numero;
        $('opAyuda').textContent = (r.message || 'No se encontró la orden.') + ' Pulsa «Continuar» para seguir con este número.';
      } catch {
        sinResultado = numero;
        $('opAyuda').textContent = 'No se pudo consultar Phoenix. Pulsa «Continuar» para seguir con este número.';
      } finally {
        $('opBuscar').disabled = false;
        if (sinResultado === numero) $('opBuscar').innerHTML = '<i class="bi bi-arrow-right-circle me-1"></i>Continuar';
      }
    });
  } catch (e) {
    console.error('Ventana del número de orden desactivada:', e);   // Supervisiones sigue como siempre
  }
});
