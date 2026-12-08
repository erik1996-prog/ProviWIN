/* ============================================================
   Capturar sesión de cobertura (appcrm) — para la PRUEBA
   Toma el token de tu sesión ya iniciada y arma el archivo
   sesion.json que lee el script de prueba (prueba_cobertura.php).
   No manda nada a internet. Al recargar la página desaparece.
   ============================================================ */
(() => {
  if (!/(^|\.)appcrm\.win\.pe$/.test(location.hostname)) {
    alert('Abre primero appcrm.win.pe (validación de cobertura) y luego haz clic en este favorito.');
    return;
  }
  if (window.__wcap) { window.__wcap.panel.style.display = 'block'; return; }

  const S = { token: null, verify: '/sso/session-verify.php', validate: '/bff-instalaciones/api/v1/coverage/validate', tipo: 7, listo: false };
  window.__wcap = S;
  const of = window.fetch;

  window.fetch = function (input, init) {
    try {
      const url = typeof input === 'string' ? input : (input && input.url);
      if (url && /session-verify/i.test(url)) S.verify = new URL(url, location.href).pathname;
      if (url && /validate/i.test(url)) {
        S.validate = new URL(url, location.href).pathname;
        const h = new Headers((init && init.headers) || (input instanceof Request ? input.headers : undefined));
        const a = h.get('authorization');
        if (a) S.token = a;
        if (init && typeof init.body === 'string') { try { const b = JSON.parse(init.body); if (b.tipoDomicilio != null) S.tipo = b.tipoDomicilio; } catch (e) {} }
        if (S.token) { S.listo = true; pintar(); }
      }
    } catch (e) {}
    return of.apply(this, arguments);
  };

  function sesion() {
    return {
      base: location.origin,
      verify: S.verify,
      validate: S.validate,
      token: S.token || '',
      cookies: document.cookie || '',
      tipoDomicilio: S.tipo,
      testLat: -12.08059738411636,
      testLon: -75.20414669711808,
      intervaloSeg: 480,
      validarCadaSeg: 480
    };
  }

  const panel = document.createElement('div');
  S.panel = panel;
  panel.innerHTML = `
  <style>
    #wcap{position:fixed;right:16px;top:16px;width:420px;max-width:calc(100vw - 32px);z-index:2147483647;background:#fff;color:#222;
      border-radius:12px;box-shadow:0 10px 40px rgba(0,0,0,.35);font:13px/1.45 system-ui,"Segoe UI",sans-serif;overflow:hidden}
    #wcap header{background:#1d4ed8;color:#fff;padding:9px 12px;display:flex;gap:8px;align-items:center}
    #wcap header b{flex:1}
    #wcap header button{background:rgba(255,255,255,.25);color:#fff;border:0;border-radius:6px;padding:3px 9px;cursor:pointer}
    #wcap .b{padding:12px}
    #wcap .st{font-weight:600;margin-bottom:8px}
    #wcap textarea{width:100%;height:120px;font:11px Consolas,monospace;border:1px solid #ccc;border-radius:6px;padding:6px;box-sizing:border-box}
    #wcap .row{display:flex;gap:8px;margin-top:8px}
    #wcap .btn{flex:1;border:0;border-radius:7px;padding:9px;font-weight:700;cursor:pointer}
    #wcap .btn.p{background:#1d4ed8;color:#fff}#wcap .btn.s{background:#eee}
    #wcap small{color:#666;display:block;margin-top:8px}
    #wcap .warn{color:#b45309;font-weight:600}
  </style>
  <div id="wcap">
    <header><b>🔑 Capturar sesión de cobertura (prueba)</b><button id="wc-x">✕</button></header>
    <div class="b">
      <div class="st" id="wc-st"></div>
      <textarea id="wc-json" readonly placeholder="Haz una validación normal en la página para capturar la sesión…"></textarea>
      <div class="row">
        <button class="btn s" id="wc-copy">Copiar</button>
        <button class="btn p" id="wc-dl">Descargar sesion.json</button>
      </div>
      <small>Guarda <b>sesion.json</b> junto al script <b>prueba_cobertura.php</b>. El token no sale a internet; queda solo en tu laptop.</small>
      <small class="warn">Contiene tu token de sesión: no lo compartas ni lo pegues en sitios públicos.</small>
    </div>
  </div>`;
  document.body.appendChild(panel);
  const $ = s => panel.querySelector(s);

  function pintar() {
    $('#wc-st').innerHTML = S.listo
      ? '<span style="color:#16a34a">● Sesión capturada.</span> Copia o descarga el archivo.'
      : '<span class="warn">● Falta un paso:</span> haz una validación normal en la página.';
    $('#wc-json').value = S.listo ? JSON.stringify(sesion(), null, 2) : '';
  }

  $('#wc-copy').onclick = () => {
    if (!S.listo) { alert('Primero haz una validación normal en la página.'); return; }
    const txt = JSON.stringify(sesion(), null, 2);
    (navigator.clipboard ? navigator.clipboard.writeText(txt) : Promise.reject()).then(
      () => { const b = $('#wc-copy'); b.textContent = '✔ Copiado'; setTimeout(() => b.textContent = 'Copiar', 1500); },
      () => { $('#wc-json').select(); document.execCommand('copy'); });
  };
  $('#wc-dl').onclick = () => {
    if (!S.listo) { alert('Primero haz una validación normal en la página.'); return; }
    const blob = new Blob([JSON.stringify(sesion(), null, 2)], { type: 'application/json' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob); a.download = 'sesion.json';
    document.body.appendChild(a); a.click(); a.remove();
    setTimeout(() => URL.revokeObjectURL(a.href), 5000);
  };
  $('#wc-x').onclick = () => { window.fetch = of; panel.remove(); delete window.__wcap; };

  pintar();
  console.log('%c🔑 Capturar sesión de cobertura: listo. Haz una validación normal.', 'color:#1d4ed8;font-weight:bold');
})();
