// 03_FRONTEND/src/assets/js/app-instalable.js - Registra sw.js, que muestra la página «Sin conexión» (PWA, 2026-10-26). Lo
// cargan index.php y login.php. Desde 2026-12-30 (pedido del usuario: «el instalar app debería salir del APK que nosotros
// tenemos») «Instalar app» descarga la app Android (api/descargar_app.php): aquí se calla el aviso del navegador que ofrece
// instalar la versión web, para que no compita con la app.
(() => {
    if (!('serviceWorker' in navigator) || !window.isSecureContext) return;
    // La ruta del sistema (ej. /ProviWIN/) sale de la propia página: el trabajador de fondo vale para todo el sistema
    const base = new URL('.', location.href).pathname;
    window.addEventListener('load', () => navigator.serviceWorker.register(base + 'sw.js', { scope: base }).catch(() => {}));
    window.addEventListener('beforeinstallprompt', (ev) => ev.preventDefault());
})();
