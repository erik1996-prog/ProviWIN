<?php // 03_FRONTEND/src/layouts/validar_cto_modal.php - Ventana "Validar CTO" de Supervisiones (2026-12-23). Lógica: config/validar_cto.php.
// Pedido del usuario: la ubicación de la CTO con Google Maps y la sección «Ordenado» (un puerto por fila, con la tabla de Consultar
// puertos). El texto del bot no se muestra. Lo llena validar_cto.js. ?>
<div class="modal fade" id="modalValidarCto" tabindex="-1" aria-labelledby="ctoTitulo" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg modal-fullscreen-sm-down">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="ctoTitulo"><i class="bi bi-telegram me-2 text-primary"></i>Validar CTO</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <div class="modal-body">
        <p class="text-muted small mb-3">Escribe el código de la CTO: el sistema se lo pregunta al bot de Telegram y te muestra dónde está y sus puertos ordenados. Suele tardar unos 20 segundos.</p>
        <form class="sgs-filtros mb-3" id="ctoForm" novalidate>
          <div class="sgs-filtro sgs-filtro--ancho">
            <label class="form-label" for="ctoCodigo">Código de la CTO</label>
            <input class="form-control pc-codigo" id="ctoCodigo" type="text" maxlength="40" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="WN-73651-1270700" required>
          </div>
          <button type="submit" class="btn btn-win" id="ctoValidar"><i class="bi bi-search me-1"></i>Consultar</button>
        </form>
        <span class="sgs-gps-estado d-none mb-2" id="ctoEstado" role="status"></span>
        <div class="d-none" id="ctoResultado">
          <div class="pc-ficha">
            <div class="pc-ficha-titulo"><strong id="ctoNombre"></strong><span class="badge d-none" id="ctoEstadoCto"></span><small class="text-muted" id="ctoHora"></small></div>
            <div class="pc-ubicacion d-none" id="ctoUbicacion">
              <span><i class="bi bi-geo-alt me-1"></i><span id="ctoCoordenadas"></span></span>
              <button type="button" class="btn btn-outline-secondary" id="ctoCopiar" title="Copiar coordenadas" aria-label="Copiar coordenadas"><i class="bi bi-copy"></i></button>
              <a class="btn btn-outline-secondary" id="ctoMapa" target="_blank" rel="noopener" href="#"><i class="bi bi-map me-1"></i>Mapa</a>
              <a class="btn btn-win" id="ctoLlegar" target="_blank" rel="noopener" href="#"><i class="bi bi-sign-turn-right me-1"></i>Cómo llegar</a>
            </div>
          </div>
          <div class="cto-kpis mb-3">
            <div class="cto-kpi"><small>Puertos</small><strong id="ctoTotal">0</strong></div>
            <div class="cto-kpi cto-kpi--libre"><small>Libres</small><strong id="ctoLibres">0</strong></div>
            <div class="cto-kpi cto-kpi--ocupado"><small>Ocupados</small><strong id="ctoOcupados">0</strong></div>
            <div class="cto-kpi cto-kpi--suspendido"><small>Suspendidos</small><strong id="ctoSuspendidos">0</strong></div>
            <div class="cto-kpi d-none" id="ctoOtrosCaja"><small>Otros</small><strong id="ctoOtros">0</strong></div>
          </div>
          <div class="sgs-toolbar mb-2">
            <span class="cto-seccion" id="ctoSeccion"><i class="bi bi-list-ol me-1"></i>Ordenado</span>
            <div class="sgs-segmented" role="group" aria-label="Filtrar puertos" id="ctoFiltros">
              <button type="button" class="filter-tab-btn active" data-filtro="todos" aria-pressed="true">Todos <span class="sgs-seg-count" id="ctoCuentaTodos">0</span></button>
              <button type="button" class="filter-tab-btn" data-filtro="libre" aria-pressed="false">Libres <span class="sgs-seg-count" id="ctoCuentaLibre">0</span></button>
              <button type="button" class="filter-tab-btn" data-filtro="ocupado" aria-pressed="false">Ocupados <span class="sgs-seg-count" id="ctoCuentaOcupado">0</span></button>
            </div>
          </div>
          <div class="table-responsive" id="ctoTabla"><table class="table table-sm table-hover mb-0 align-middle sgs-tabla-tarjetas small pc-tabla cto-tabla" aria-labelledby="ctoSeccion">
            <thead><tr><th scope="col">Puerto</th><th scope="col">Estado</th><th scope="col">Servicio</th><th scope="col">Código de servicio</th><th scope="col" class="text-end">ONT</th><th scope="col" class="text-end">OLT</th><th scope="col" class="text-end">Diferencia</th></tr></thead>
            <tbody id="ctoFilas"></tbody>
          </table></div>
          <p class="text-muted small text-center py-3 mb-0 d-none" id="ctoSinFilas"><i class="bi bi-inbox me-1"></i><span id="ctoSinFilasTexto"></span></p>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
      </div>
    </div>
  </div>
</div>
