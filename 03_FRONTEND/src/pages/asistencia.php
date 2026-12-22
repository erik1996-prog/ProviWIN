<?php
// 03_FRONTEND/src/pages/asistencia.php - Inicio y fin de turno, pausas e historial (supervisor directo WIN) y monitor de turnos (administración)
Auth::requireLogin();
$user = Auth::getLoggedInUser();
$isAdmin = Auth::puede(Auth::PERM_TURNOS_MONITOR, $user); // Monitor de turnos (2026-11-10: según Permisos)
$isReadOnlyWinSupervisor = Auth::registraTurno($user);

if (!$isReadOnlyWinSupervisor && !$isAdmin) {
    echo '<div class="alert alert-warning m-4"><i class="bi bi-shield-lock-fill me-2"></i>El registro de asistencia e inicio de turno es exclusivo para los supervisores directos de WIN. Será derivado al panel de observaciones. <script>setTimeout(function(){ window.location.href="index.php?page=supervision_lista"; }, 2500);</script></div>';
    exit;
}
?>

<div class="container-fluid p-3 p-md-4 <?= $isReadOnlyWinSupervisor ? 'attendance-supervisor-compact' : '' ?>">
    
    <?php /* Sin pestañas (2026-10-12): el supervisor directo ve su turno; administración, gerencia y coordinación
             no registran turno propio y ven directo el monitor. */ ?>

    <div class="tab-content" id="pills-tabContent">
        <!-- ========================================================= -->
        <!-- PESTAÑA 1: VISTA DE SUPERVISOR (MI CONTROL DE ASISTENCIA) -->
        <!-- ========================================================= -->
        <div class="tab-pane fade<?= $isAdmin ? '' : ' show active' ?>" id="content-mi-asistencia" role="tabpanel">
            <div class="row g-3 g-md-4">
                <!-- Columna Izquierda: Tarjeta Principal de Registro -->
                <div class="col-12 col-lg-7">
                    <div class="card card-win attendance-command-card p-3 p-md-4 shadow-sm border-0">
                        <!-- Estado de Turno -->
                        <div class="attendance-card-title d-flex align-items-center justify-content-between mb-3 border-bottom pb-3 gap-2">
                            <h5 class="mb-0"><i class="bi bi-person-workspace me-2 text-primary"></i>Estado del turno</h5>
                            <span id="badge-shift-status" class="badge badge-status badge-fuera-turno fs-6 py-2 px-3">Consultando...</span>
                        </div>

                        <!-- Temporizador en Vivo -->
                        <div class="shift-hero p-3 p-md-4 rounded-4 text-center mb-3">
                            <div class="mb-1" id="lbl-timer-type">
                                Tiempo en turno
                            </div>
                            <div class="display-5 fw-bold my-1" id="txt-timer-live">
                                00:00:00
                            </div>
                            <div class="small" id="txt-timer-sub">
                                <i class="bi bi-geo-alt me-1"></i><span id="txt-location-status">Obteniendo ubicación GPS...</span>
                            </div>
                        </div>

                        <div class="attendance-metrics row g-2 mb-4" aria-label="Resumen de la jornada">
                            <div class="col-4"><div class="attendance-metric"><i class="bi bi-cup-hot"></i><span>Almuerzo</span><strong id="txt-total-almuerzo">0 min</strong></div></div>
                            <div class="col-4"><div class="attendance-metric"><i class="bi bi-people"></i><span>Reuniones</span><strong id="txt-total-reunion">0 min</strong></div></div>
                            <div class="col-4"><div class="attendance-metric"><i class="bi bi-laptop"></i><span>Remoto</span><strong id="txt-total-remoto">0 min</strong></div></div>
                        </div>

                        <!-- Botones de Acción de Turno -->
                        <div class="mb-4">
                            <p class="sgs-kpi-label mb-2">Turno</p>
                            
                            <!-- Banner de Almuerzo / Reunión Activo -->
                            <div id="box-active-event-alert" class="alert alert-warning border border-warning d-none mb-3 p-3 rounded-3">
                                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                                    <div>
                                        <h6 class="fw-bold mb-1 text-dark" id="txt-active-event-title"><i class="bi bi-cup-hot-fill me-2"></i> En Almuerzo</h6>
                                        <small class="text-secondary d-block" id="txt-active-event-detail">Iniciado a las --:--. Recuerda reanudar tu turno al culminar.</small>
                                    </div>
                                    <button type="button" id="btn-end-event" class="btn btn-dark fw-bold btn-sm py-2 px-3 shadow-sm">
                                        <i class="bi bi-play-fill me-1 text-success"></i> Reanudar turno
                                    </button>
                                </div>
                            </div>

                            <!-- Botones de Inicio / Fin Turno -->
                            <div class="row g-2 mb-3 attendance-primary-actions">
                                <div class="col-6">
                                    <button type="button" id="btn-start-shift" class="btn btn-win btn-lg w-100 py-3" disabled>
                                        <i class="bi bi-play-circle-fill fs-4 d-block mb-1"></i>
                                        <strong>Iniciar turno</strong>
                                    </button>
                                </div>
                                <div class="col-6">
                                    <button type="button" id="btn-end-shift" class="btn btn-outline-danger btn-lg w-100 py-3" disabled>
                                        <i class="bi bi-stop-circle-fill fs-4 d-block mb-1"></i>
                                        <strong>Finalizar turno</strong>
                                    </button>
                                </div>
                                <div class="col-12 d-none" id="wrap-reabrir-turno">
                                    <button type="button" id="btn-reabrir-turno" class="btn btn-outline-secondary w-100"><i class="bi bi-arrow-counterclockwise me-1"></i>¿Lo finalizaste por error? Reabrir turno</button>
                                </div>
                            </div>

                            <!-- Sub-Estados / Pausas durante el turno -->
                            <p class="sgs-kpi-label mt-4 mb-2">Actividades</p>
                            <div class="row g-2 attendance-pause-actions">
                                <div class="col-6 col-md-3">
                                    <button type="button" id="btn-start-almuerzo" class="btn btn-outline-secondary w-100 py-2" disabled>
                                        <i class="bi bi-cup-hot me-1"></i> Almuerzo
                                    </button>
                                </div>
                                <div class="col-6 col-md-3">
                                    <button type="button" id="btn-start-reunion" class="btn btn-outline-secondary w-100 py-2" disabled>
                                        <i class="bi bi-people me-1"></i> Reunión
                                    </button>
                                </div>
                                <div class="col-6 col-md-3">
                                    <button type="button" id="btn-start-capacitacion" class="btn btn-outline-secondary w-100 py-2" disabled>
                                        <i class="bi bi-mortarboard me-1"></i> Capacitación
                                    </button>
                                </div>
                                <div class="col-6 col-md-3">
                                    <button type="button" id="btn-start-remoto" class="btn btn-outline-secondary w-100 py-2" disabled>
                                        <i class="bi bi-laptop me-1"></i> Trabajo remoto
                                    </button>
                                </div>
                            </div>

                            <?php if ($isReadOnlyWinSupervisor && Auth::puede(Auth::PERM_CLIMA_EDIT, $user)): ?>
                            <!-- Clima en su zona (2026-10-20, assets/js/lluvia.js): se ve en la línea de tiempo de todos los de la zona -->
                            <p class="sgs-kpi-label mt-4 mb-2"><i class="bi bi-cloud-sun me-1"></i>Clima en su zona</p>
                            <div id="lluviaZonas" aria-live="polite"><p class="text-muted small mb-0">Consultando…</p></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-lg-5"><div class="card card-win attendance-history-card p-3 p-md-4 shadow-sm border-0 h-100"><h5 class="mb-3 pb-3 border-bottom"><i class="bi bi-journal-text me-2 text-primary"></i>Historial del día</h5><div id="container-timeline-today" class="timeline-today" aria-live="polite"><p class="text-muted small text-center my-3">No hay eventos registrados hoy.</p></div></div></div>
            </div>
        </div>

        <?php if ($isAdmin): ?>
            <!-- ========================================================= -->
            <!-- PESTAÑA 2: VISTA GENERAL ADMINISTRADOR Y MONITOR EN VIVO  -->
            <!-- ========================================================= -->
            <div class="tab-pane fade show active" id="content-vista-admin" role="tabpanel">
                <!-- Tarjetas KPI Administrador -->
                <div class="row g-2 g-md-3 mb-4">
                    <div class="col-6 col-sm-4 col-lg">
                        <div class="sgs-kpi attendance-kpi p-3 h-100">
                            <small class="sgs-kpi-label">Total de personal</small>
                            <h3 class="mb-0 sgs-kpi-value" id="kpi-admin-total">0</h3>
                        </div>
                    </div>
                    <div class="col-6 col-sm-4 col-lg">
                        <div class="sgs-kpi attendance-kpi p-3 h-100 sgs-kpi--success">
                            <small class="sgs-kpi-label">En turno</small>
                            <h3 class="mb-0 sgs-kpi-value" id="kpi-admin-turno">0</h3>
                        </div>
                    </div>
                    <div class="col-6 col-sm-4 col-lg">
                        <div class="sgs-kpi attendance-kpi p-3 h-100 sgs-kpi--warning">
                            <small class="sgs-kpi-label">En almuerzo</small>
                            <h3 class="mb-0 sgs-kpi-value" id="kpi-admin-almuerzo">0</h3>
                        </div>
                    </div>
                    <div class="col-6 col-sm-4 col-lg">
                        <div class="sgs-kpi attendance-kpi p-3 h-100 sgs-kpi--info">
                            <small class="sgs-kpi-label">En reunión</small>
                            <h3 class="mb-0 sgs-kpi-value" id="kpi-admin-reunion">0</h3>
                        </div>
                    </div>
                    <div class="col-6 col-sm-4 col-lg">
                        <div class="sgs-kpi attendance-kpi p-3 h-100 sgs-kpi--info">
                            <small class="sgs-kpi-label">Capacitación</small>
                            <h3 class="mb-0 sgs-kpi-value" id="kpi-admin-capacitacion">0</h3>
                        </div>
                    </div>
                    <div class="col-6 col-sm-4 col-lg">
                        <div class="sgs-kpi attendance-kpi p-3 h-100 sgs-kpi--info">
                            <small class="sgs-kpi-label">En remoto</small>
                            <h3 class="mb-0 sgs-kpi-value" id="kpi-admin-remoto">0</h3>
                        </div>
                    </div>
                    <div class="col-6 col-sm-4 col-lg">
                        <div class="sgs-kpi attendance-kpi p-3 h-100">
                            <small class="sgs-kpi-label">Finalizado</small>
                            <h3 class="mb-0 sgs-kpi-value" id="kpi-admin-finalizado">0</h3>
                        </div>
                    </div>
                </div>

                <!-- Filtros & Herramientas -->
                <div class="card card-win p-3 mb-4 shadow-sm border-0">
                    <div class="row g-2 align-items-center">
                        <div class="col-12 col-sm-6 col-md-3">
                            <label class="form-label small fw-bold mb-1 text-secondary">Fecha de consulta</label>
                            <input type="date" id="filter-admin-fecha" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
                        </div>
                        <div class="col-12 col-sm-6 col-md-3">
                            <label class="form-label small fw-bold mb-1 text-secondary">Filtrar por estado</label>
                            <select id="filter-admin-estado" class="form-select form-select-sm">
                                <option value="">Todos los estados</option>
                                <option value="En turno">En Turno</option>
                                <option value="En almuerzo">En Almuerzo</option>
                                <option value="En reunión">En Reunión</option>
                                <option value="En capacitación">En Capacitación</option>
                                <option value="En remoto">En Remoto</option>
                                <option value="Fuera de turno">Turno Finalizado</option>
                                <option value="Sin iniciar">Sin Iniciar / Ausente</option>
                            </select>
                        </div>
                        <div class="col-12 col-sm-6 col-md-4">
                            <label class="form-label small fw-bold mb-1 text-secondary">Buscar por nombre o DNI</label>
                            <input type="text" id="filter-admin-search" class="form-control form-control-sm" placeholder="Escriba nombre o DNI...">
                        </div>
                        <div class="col-12 col-sm-6 col-md-2 d-flex align-items-end gap-2">
                            <button type="button" id="btn-admin-refresh" class="btn btn-outline-dark btn-sm w-100 py-1.5" title="Actualizar Datos">
                                <i class="bi bi-arrow-clockwise me-1"></i> Refresh
                            </button>
                            <button type="button" id="btn-admin-export" class="btn btn-success btn-sm py-1.5 px-3" title="Exportar CSV">
                                <i class="bi bi-file-earmark-excel"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Tabla de Monitor de Asistencia -->
                <div class="card card-win p-0 shadow-sm border-0 overflow-hidden">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 sgs-tabla-tarjetas" id="table-admin-asistencia">
                            <thead>
                                <tr>
                                    <th class="ps-3 sgs-col-persona">Supervisor</th>
                                    <th>Partner / área</th>
                                    <th>Estado actual</th>
                                    <th>Inicio de turno</th>
                                    <th>Fin de turno</th>
                                    <th>Horas trabajadas</th>
                                    <th>Almuerzo</th>
                                    <th>Horas extra</th>
                                    <th class="text-end pe-3">Acciones</th>
                                </tr>
                            </thead>
                            <tbody id="tbody-admin-asistencia" data-puede-reabrir="<?= Auth::puede(Auth::PERM_TURNOS_REOPEN, $user) ? '1' : '0' ?>">
                                <tr>
                                    <td colspan="9" class="text-center py-4 text-muted">Cargando monitor de asistencia...</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- CONFIRMAR FIN DE TURNO: botón explícito para evitar finalizar por un toque accidental -->
<div class="modal fade" id="modalFinTurno" tabindex="-1" aria-labelledby="modalFinTurnoTitulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalFinTurnoTitulo"><i class="bi bi-stop-circle me-2 text-danger"></i>Finalizar turno</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">Vas a <strong>terminar tu jornada de hoy</strong>. Si estás en una pausa, también se cerrará.</p>
                <p class="text-muted small mb-0">Si fue un error, podrás reabrirlo durante 15 minutos.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Seguir trabajando</button>
                <button type="button" id="btn-confirm-fin-turno" class="btn btn-danger"><i class="bi bi-stop-circle me-1"></i>Sí, finalizar mi turno</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL PARA REGISTRAR TRABAJO REMOTO -->
<div class="modal fade" id="modalRemoto" tabindex="-1" aria-labelledby="modalRemotoTitulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalRemotoTitulo"><i class="bi bi-laptop me-2 text-primary"></i>Trabajo remoto</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <label for="txt-nota-remoto" class="form-label">¿En qué vas a trabajar? <span class="text-muted">(opcional)</span></label>
                <input type="text" id="txt-nota-remoto" class="form-control" maxlength="250" placeholder="Por ejemplo: reporte de observaciones">
                <p class="text-muted small mt-2 mb-0">Aparecerá en la línea de tiempo. Para terminar, usa "Reanudar turno".</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" id="btn-confirm-remoto" class="btn btn-win"><i class="bi bi-laptop me-1"></i>Iniciar trabajo remoto</button>
            </div>
        </div>
    </div>
</div>

<?php if ($isReadOnlyWinSupervisor && Auth::puede(Auth::PERM_CLIMA_EDIT, $user)): ?>
<!-- Aviso de lluvia (2026-10-23, assets/js/lluvia.js): foto y comentario que se publican en el grupo de Teams (la foto queda 90 días en el
     servidor para verla nítida y ampliada desde Teams, 2026-10-26) -->
<div class="modal fade" id="modalLluvia" tabindex="-1" aria-labelledby="modalLluviaTitulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalLluviaTitulo"><i class="bi bi-cloud-rain-heavy me-2 text-primary"></i>Está lloviendo en <span id="lluviaZonaTitulo"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <!-- Foto (2026-11-03): tomarla con la cámara o subirla de la galería -->
                <span class="form-label d-block" id="lluviaFotoEtiqueta">Foto de la lluvia</span>
                <div class="d-flex gap-2" role="group" aria-labelledby="lluviaFotoEtiqueta">
                    <label class="btn btn-outline-secondary flex-fill mb-0" for="lluviaFotoCamara"><i class="bi bi-camera me-1"></i>Tomar foto</label>
                    <label class="btn btn-outline-secondary flex-fill mb-0" for="lluviaFotoGaleria"><i class="bi bi-image me-1"></i>Subir foto</label>
                </div>
                <input type="file" id="lluviaFotoCamara" class="visually-hidden" accept="image/*" capture="environment" data-sin-comprimir>
                <input type="file" id="lluviaFotoGaleria" class="visually-hidden" accept="image/*" data-sin-comprimir>
                <img id="lluviaFotoPrevia" class="sgs-lluvia-foto mt-2" alt="Foto de la lluvia elegida" hidden>
                <label for="lluviaComentario" class="form-label mt-3">Comentario</label>
                <textarea id="lluviaComentario" class="form-control" rows="2" maxlength="200" placeholder="Por ejemplo: lluvia fuerte en el centro de la ciudad"></textarea>
                <p class="text-muted small mt-2 mb-0">La foto y el comentario se publican en el grupo de Teams de lluvias.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" id="lluviaEnviar" class="btn btn-win"><i class="bi bi-cloud-rain-heavy me-1"></i>Avisar lluvia</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
<!-- MODAL PARA REGISTRAR MOTIVO DE REUNIÓN -->
<div class="modal fade" id="modalReunion" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-info text-dark">
                <h6 class="modal-title fw-bold"><i class="bi bi-people-fill me-1"></i> Registrar reunión</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <label for="txt-motivo-reunion" class="form-label small fw-bold text-secondary">Motivo o tema de la reunión</label>
                <input type="text" id="txt-motivo-reunion" class="form-control form-control-sm" placeholder="Ej: Coordinación de Operaciones WIN">
            </div>
            <div class="modal-footer p-2">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" id="btn-confirm-reunion" class="btn btn-sm btn-win fw-bold">Iniciar reunión</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL DE DETALLE Y AUDITORÍA DE SUPERVISOR (ADMIN) -->
<div class="modal fade" id="modalDetailSupervisor" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-dark text-white">
                <h6 class="modal-title fw-bold" id="modalDetailTitle"><i class="bi bi-card-checklist me-1 text-warning"></i> Detalle de asistencia</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="modalDetailBody">
                <p class="text-center text-muted">Cargando detalle...</p>
            </div>
        </div>
    </div>
</div>


<script src="03_FRONTEND/src/assets/js/asistencia.js?v=<?= rawurlencode(ASSET_VERSION) ?>"></script>
<?php if ($isReadOnlyWinSupervisor && Auth::puede(Auth::PERM_CLIMA_EDIT, $user)): ?><script src="03_FRONTEND/src/assets/js/lluvia.js?v=<?= rawurlencode(ASSET_VERSION) ?>"></script><?php endif; ?>
