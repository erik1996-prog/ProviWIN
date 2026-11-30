<?php // 03_FRONTEND/src/layouts/ordenes_cercanas_modal.php - Ventana "Órdenes cercanas" de Supervisiones (2026-11-08).
// La sesión de Phoenix la conecta solo el programa «Vínculo Wincore» de la laptop (2026-11-21; su estado se ve arriba, en el
// indicador Phoenix de la barra superior).
?>
<div class="modal fade" id="modalOrdenesCercanas" tabindex="-1" aria-labelledby="ocTitulo" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg modal-fullscreen-sm-down">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="ocTitulo"><i class="bi bi-geo-alt me-2 text-primary"></i>Órdenes cercanas</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <div class="modal-body">
        <p class="text-muted small mb-1">Órdenes de hoy, de la más cercana a la más lejana. Abre la ubicación para ver la ruta en Google Maps.</p>
        <p class="small mb-3"><strong>Ten en cuenta:</strong>
          <span class="text-nowrap"><i class="bi bi-house-fill text-success" aria-hidden="true"></i> ubicación de la foto de la fachada</span> ·
          <span class="text-nowrap"><i class="bi bi-geo-alt-fill text-danger" aria-hidden="true"></i> ubicación de la orden (sin foto de la fachada)</span></p>
        <div class="d-flex flex-column gap-1 mb-3">
          <span class="sgs-gps-estado" id="ocFecha"></span>
          <span class="sgs-gps-estado" id="ocUbicacion"></span>
        </div>
        <div class="sgs-filtros mb-3">
          <div class="sgs-filtro">
            <label class="form-label" for="ocEstadoBtn">Estado</label>
            <div class="dropdown" id="ocEstados">
              <button type="button" class="form-select text-start" id="ocEstadoBtn" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">Iniciadas</button>
              <div class="dropdown-menu p-2">
                <div class="form-check"><input class="form-check-input" type="checkbox" id="ocEstCam" value="en_camino"><label class="form-check-label" for="ocEstCam">En camino</label></div>
                <div class="form-check"><input class="form-check-input" type="checkbox" id="ocEstIni" value="iniciada" checked><label class="form-check-label" for="ocEstIni">Iniciadas</label></div>
                <div class="form-check"><input class="form-check-input" type="checkbox" id="ocEstAge" value="agendada"><label class="form-check-label" for="ocEstAge">Agendadas</label></div>
                <div class="form-check"><input class="form-check-input" type="checkbox" id="ocEstFin" value="finalizada"><label class="form-check-label" for="ocEstFin">Finalizadas</label></div>
                <div class="form-check"><input class="form-check-input" type="checkbox" id="ocEstCan" value="cancelada"><label class="form-check-label" for="ocEstCan">Canceladas</label></div>
              </div>
            </div>
          </div>
          <div class="sgs-filtro d-none" id="ocGrupoFiltro">
            <label class="form-label" for="ocGrupo">Órdenes de</label>
            <select class="form-select" id="ocGrupo"></select>
          </div>
          <div class="sgs-filtro">
            <label class="form-label" for="ocRadio">Radio</label>
            <select class="form-select" id="ocRadio">
              <option value="1">1 km</option><option value="2">2 km</option><option value="3" selected>3 km</option>
              <option value="5">5 km</option>
            </select>
          </div>
        </div>
        <p class="text-muted small mb-2" id="ocAvance" role="status"></p>
        <!-- 2026-11-26: ver las órdenes en un mapa gratuito (OpenStreetMap/Esri con Leaflet, sin API de Google) o descargarlas en KMZ -->
        <div class="d-flex flex-wrap gap-2 mb-2 d-none" id="ocVista">
          <button type="button" class="btn btn-outline-secondary btn-sm" id="ocVerMapa" aria-expanded="false"><i class="bi bi-map me-1"></i>Ver mapa</button>
          <button type="button" class="btn btn-outline-secondary btn-sm" id="ocKmz"><i class="bi bi-download me-1"></i>Descargar KMZ</button>
        </div>
        <div class="oc-mapa d-none mb-3" id="ocMapa" role="region" aria-label="Mapa de órdenes cercanas"></div>
        <div id="ocLista"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary d-none" id="ocReintentar"><i class="bi bi-arrow-clockwise me-1"></i>Reintentar</button>
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
        <button type="button" class="btn btn-win d-none" id="ocEscanear"><i class="bi bi-radar me-1"></i>Escanear órdenes cercanas</button>
      </div>
    </div>
  </div>
</div>
