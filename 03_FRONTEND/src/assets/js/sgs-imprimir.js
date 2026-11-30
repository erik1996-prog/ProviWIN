// 03_FRONTEND/src/assets/js/sgs-imprimir.js - Documentos para imprimir o «Guardar como PDF» (2026-11-25, config/imprimir.php).
// Abre la ventana de impresión cuando cargaron las fotos y deja el botón para volver a abrirla.
(() => {
  const imprimir = () => window.print();
  document.getElementById('impImprimir')?.addEventListener('click', imprimir);
  window.addEventListener('load', () => setTimeout(imprimir, 300));
})();
