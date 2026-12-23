// 03_FRONTEND/src/assets/js/clave_programa.js - Tarjeta «Clave para n8n» de Mi información (2026-12-23; antes estaba en
// Consultar puertos). n8n usa la clave para entregar al sistema las órdenes de Phoenix. Se muestra una sola vez: el servidor
// guarda solo su huella. Crear otra o anularla deja sin efecto la anterior. API: api/clave_programa.php.
(() => {
  const $ = id => document.getElementById(id);
  if (!$('cardClavePrograma')) return;
  const token = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

  async function api(accion, post = false) {
    let r;
    try {
      r = await fetch(`api/clave_programa.php?action=${accion}`, post
        ? { method: 'POST', headers: { 'X-CSRF-Token': token(), Accept: 'application/json' }, body: new FormData() }
        : { headers: { Accept: 'application/json' } });
    } catch { throw new Error('No se pudo conectar con el servidor.'); }
    const d = await r.json().catch(() => ({}));
    if (!r.ok || d.status !== 'success') throw new Error(d.message || 'No se pudo completar la acción.');
    return d;
  }

  const mostrar = d => {
    $('clEstado').textContent = d.existe
      ? `Clave creada el ${d.creada}${d.uso ? ` · n8n la usó por última vez el ${d.uso}` : ' · n8n aún no la usa'}.`
      : 'Aún no tienes una clave.';
    $('clGenerar').innerHTML = `<i class="bi bi-key me-1"></i>${d.existe ? 'Crear otra clave' : 'Crear clave'}`;
    $('clAnular').classList.toggle('d-none', !d.existe);
  };
  const verEstado = async () => {
    try { mostrar(await api('estado')); } catch (e) { $('clEstado').textContent = e.message; }
  };
  const ocultarClave = () => { $('clTexto').value = ''; $('clCaja').classList.add('d-none'); };

  $('clGenerar').addEventListener('click', async () => {
    if (!$('clAnular').classList.contains('d-none')
      && !window.confirm('¿Crear otra clave? La anterior deja de funcionar: tendrás que pegar la nueva en n8n.')) return;
    try {
      $('clTexto').value = (await api('generar', true)).clave;
      $('clCaja').classList.remove('d-none');
    } catch (e) { window.showToast?.(e.message, 'error'); }
    verEstado();
  });
  $('clCopiar').addEventListener('click', async () => {
    try { await navigator.clipboard.writeText($('clTexto').value); window.showToast?.('Clave copiada.', 'success'); }
    catch { $('clTexto').select(); document.execCommand('copy'); }
  });
  $('clAnular').addEventListener('click', async () => {
    if (!window.confirm('¿Anular la clave? n8n dejará de entregar las órdenes de Phoenix hasta que crees otra y la pegues en n8n.')) return;
    try { await api('anular', true); ocultarClave(); window.showToast?.('Clave anulada.', 'success'); }
    catch (e) { window.showToast?.(e.message, 'error'); }
    verEstado();
  });
  verEstado();
})();
