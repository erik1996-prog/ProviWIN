<?php // 03_FRONTEND/src/layouts/cobertura_modal.php - Ventana "Validar cobertura" de Supervisiones (2026-12-12). Lógica: config/cobertura.php.
$puedeVincularCob = Auth::puedeVincularCobertura($effectiveViewUser);
?>
<div class="modal fade" id="modalCobertura" tabindex="-1" aria-labelledby="cobTitulo" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg modal-fullscreen-sm-down">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="cobTitulo"><i class="bi bi-broadcast-pin me-2 text-primary"></i>Validar cobertura</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <div class="modal-body">
        <p class="text-muted small mb-2">Horizontal (casas): toca el mapa, pega las coordenadas o usa tu ubicación. Vertical (edificios): elige distrito y condominio, y ajusta el punto si hace falta.</p>
        <span class="sgs-gps-estado d-block mb-3" id="cobEstado" role="status"></span>
        <div class="sgs-segmented mb-2" role="group" aria-label="Tipo de zona" id="cobTipo">
          <button type="button" class="filter-tab-btn active" data-tipo="7" aria-pressed="true"><i class="bi bi-house me-1"></i>Horizontal</button>
          <button type="button" class="filter-tab-btn" data-tipo="8" aria-pressed="false"><i class="bi bi-building me-1"></i>Vertical</button>
        </div>
        <div class="sgs-filtros mb-2 d-none" id="cobVertical">
          <div class="sgs-filtro cob-ac">
            <label class="form-label" for="cobDistrito">Distrito</label>
            <input class="form-control" id="cobDistrito" type="search" maxlength="60" autocomplete="off" placeholder="Ej.: San Isidro">
            <div class="cob-lista d-none" id="cobDistritos" role="listbox" aria-label="Distritos"></div>
          </div>
          <button type="button" class="btn btn-outline-secondary" id="cobBuscarDistrito"><i class="bi bi-search me-1"></i>Buscar</button>
          <div class="sgs-filtro sgs-filtro--ancho cob-ac">
            <label class="form-label" for="cobCondominio">Condominio o urbanización</label>
            <input class="form-control" id="cobCondominio" type="search" maxlength="80" autocomplete="off" placeholder="Primero elige el distrito" disabled>
            <div class="cob-lista d-none" id="cobCondominios" role="listbox" aria-label="Condominios"></div>
          </div>
          <div class="sgs-filtro">
            <label class="form-label" for="cobTorre">Torre o manzana (opcional)</label>
            <select class="form-select" id="cobTorre" disabled><option value="">—</option></select>
          </div>
        </div>
        <form class="sgs-filtros mb-2" id="cobForm" novalidate>
          <div class="sgs-filtro sgs-filtro--ancho">
            <label class="form-label" for="cobCoordenadas">Coordenadas (latitud, longitud)</label>
            <input class="form-control cob-coordenadas" id="cobCoordenadas" type="text" maxlength="60" autocomplete="off" inputmode="decimal" placeholder="-12.0864, -77.0376" required>
          </div>
          <button type="button" class="btn btn-outline-secondary" id="cobUbicacion"><i class="bi bi-crosshair me-1"></i>Mi ubicación</button>
          <button type="submit" class="btn btn-win" id="cobValidar" disabled><i class="bi bi-check2-circle me-1"></i>Validar</button>
        </form>
        <div class="cob-mapa mb-2" id="cobMapa" role="application" aria-label="Mapa: toca para marcar el punto"></div>
        <p class="text-muted small mb-2" id="cobAvance" role="status"></p>
        <div id="cobResultado"></div>
        <?php if ($puedeVincularCob): ?>
        <details class="pc-vinculo mt-3" id="cobVinculo">
          <summary><i class="bi bi-pc-display me-1"></i>Programa «Vínculo Sistema» <small class="text-muted">(en tu laptop con la VPN)</small></summary>
          <p class="small text-muted mt-2 mb-2">El mismo programa de Consultar puertos atiende la validación de cobertura con tu sesión de appcrm. Usa la misma clave: se crea en Consultar puertos.</p>
          <button type="button" class="btn btn-outline-danger btn-sm" id="cobDesactivar" disabled><i class="bi bi-power me-1"></i>Desactivar vínculo</button>
        </details>
        <?php endif; ?>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
      </div>
    </div>
  </div>
</div>
