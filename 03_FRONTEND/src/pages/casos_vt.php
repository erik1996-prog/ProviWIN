<?php
// 03_FRONTEND/src/pages/casos_vt.php - Casos de visita técnica (2026-12-24; completo el 2026-12-28; por ahora solo Lima).
// Aparte de las pendientes de cancelaciones (Supervisiones). Lo que ve cada quien:
//   - Escritorio («Gestionar casos»): Lista de casos y Tablero de supervisores (arrastrar a un supervisor = derivarlo).
//   - Back Office («Registrar solicitudes»): sus solicitudes.  - Campo («Atender casos»): sus casos asignados.
//   - Líderes («Ver de todos»): los de todos según su alcance.
//   - «Vista Post venta» («Ver Post venta», 2026-12-29): todos los casos de Post venta de su alcance, solo para mirar.
// Programa: assets/js/casos_vt.js; datos y reglas: api/casos_vt.php y config/casos_vt.php; estilos: sección 83 de sgs-theme.css.
require_once BACKEND_PATH . '/config/casos_vt.php';
Auth::requireLogin();
$user = Auth::getLoggedInUser();
$pdo = Database::getConnection();
$cvt = sgsCasosVtPermisos($user);
$cvtListas = sgsCasosVtListas($pdo);
$cvtRegistra = $cvt['gestionar'] || $cvt['solicitud'];
$cvtVeEquipo = $cvt['gestionar'] || $cvt['todos'];
$cvtSupervisores = $cvtVeEquipo ? sgsCasosVtSupervisoresPara($pdo, $cvt, $user) : [];
$cvtEscritorios = [];
if ($cvt['gestionar'] && $cvt['todos']) {
    foreach (sgsCasosVtEscritorios($pdo) as $id => $nombre) $cvtEscritorios[] = ['id' => (int)$id, 'nombre' => $nombre];
}
// 2026-12-29: quien solo ve Post venta (perfil «Vista Post venta») filtra con los estados de Post venta y no ve las pestañas de tipo
$cvtUnTipo = $cvt['solo_bo'] || $cvt['solo_postventa'];
$cvtEstadosFiltro = $cvt['solo_postventa'] ? array_keys(sgsCasosVtEstados('Post venta'))
    : array_unique(array_merge(array_keys(sgsCasosVtEstados('Avería')), array_keys(sgsCasosVtEstados('Back Office'))));
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$opciones = static fn(array $lista): string => implode('', array_map(static fn($v) => '<option value="' . $h($v) . '">' . $h($v) . '</option>', $lista));
?>
<div class="container-fluid p-3 p-md-4" id="casosVt">
    <div class="card sgs-toolbar-card p-3 mb-3">
        <div class="sgs-toolbar">
            <div class="cvt-segmentos">
                <?php if ($cvt['gestionar']): ?>
                <div class="sgs-segmented" role="group" aria-label="Vista" id="cvtVista">
                    <button type="button" class="filter-tab-btn active" data-cvt-vista="lista"><i class="bi bi-list-ul me-1"></i>Lista de casos</button>
                    <button type="button" class="filter-tab-btn" data-cvt-vista="tablero"><i class="bi bi-kanban me-1"></i>Tablero de supervisores</button>
                </div>
                <?php endif; ?>
                <?php if (!$cvtUnTipo): ?>
                <div class="sgs-segmented" role="group" aria-label="Tipo de VT" id="cvtTipos">
                    <button type="button" class="filter-tab-btn active" data-cvt-tipo="">Todos <span class="sgs-seg-count">0</span></button>
                    <?php foreach (SGS_CASOS_VT_TIPOS as $t): ?>
                    <button type="button" class="filter-tab-btn" data-cvt-tipo="<?= $h($t) ?>"><?= $h($t) ?> <span class="sgs-seg-count">0</span></button>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
            <div class="sgs-toolbar-actions">
                <span class="sgs-counter" id="cvtContador">0 casos</span>
                <?php if ($cvt['bandeja']): ?>
                <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#cvtReceptoresModal"><i class="bi bi-inbox me-1"></i>Quién recibe Back Office</button>
                <?php endif; ?>
                <?php if ($cvtRegistra): ?>
                <button type="button" class="btn btn-win" id="cvtNuevo"><i class="bi bi-plus-lg me-1"></i><?= $cvt['gestionar'] ? 'Registrar caso' : 'Registrar solicitud' ?></button>
                <?php endif; ?>
            </div>
        </div>
        <div class="sgs-toolbar-row" id="cvtFiltros"><div class="sgs-filtros">
            <div class="sgs-filtro sgs-filtro--ancho"><label class="form-label" for="cvtBuscar">Buscar</label>
                <div class="sgs-filtro-busqueda"><i class="bi bi-search" aria-hidden="true"></i><input class="form-control" id="cvtBuscar" type="search" placeholder="<?= $cvt['solo_bo'] ? 'Código, solicitante, DNI o dirección' : ($cvt['solo_postventa'] ? 'Orden, ticket, nombre, DNI o dirección' : 'Orden, ticket, BO-0001, nombre, DNI o dirección') ?>" maxlength="80"></div></div>
            <?php // 2026-12-29: filtros de varias opciones (sin elegir = todos); se aplican al marcar, sin botón «Filtrar» ?>
            <div class="sgs-filtro"><label class="form-label" for="cvtFiltroEstado">Estado</label>
                <select class="form-select" id="cvtFiltroEstado" multiple data-sgs-multiple data-plural="estados">
                    <option value="Por revisar">Por revisar</option><option value="Pendiente en campo">Pendiente en campo</option>
                    <?php if (!$cvt['solo_bo']): ?><option value="En atención en campo">En atención en campo</option><option value="Por validar">Por validar</option><?php endif; ?>
                    <?= $opciones($cvtEstadosFiltro) ?>
                </select></div>
            <?php if ($cvtVeEquipo): ?>
            <div class="sgs-filtro"><label class="form-label" for="cvtFiltroSup">Supervisor de campo</label>
                <select class="form-select" id="cvtFiltroSup" multiple data-sgs-multiple data-plural="supervisores">
                    <?php foreach ($cvtSupervisores as $s): ?><option value="<?= (int)$s['id'] ?>"><?= $h($s['nombre']) ?></option><?php endforeach; ?>
                </select></div>
            <div class="sgs-filtro"><label class="form-label" for="cvtFiltroReg">Registrado por</label>
                <select class="form-select" id="cvtFiltroReg" multiple data-sgs-multiple data-plural="personas"></select></div>
            <?php endif; ?>
            <button type="button" class="btn btn-outline-secondary sgs-filtro-limpiar" id="cvtLimpiar"><i class="bi bi-x-lg me-1"></i>Limpiar</button>
        </div></div>
    </div>

    <div id="cvtVistaLista">
        <div class="alert alert-warning d-flex align-items-center gap-2 py-2 px-3 mb-3" id="cvtPorValidar" hidden>
            <i class="bi bi-hourglass-split" aria-hidden="true"></i><span id="cvtPorValidarTexto"></span>
            <button type="button" class="btn btn-link p-0 cvt-link" id="cvtVerPorValidar">Revisar</button>
        </div>
        <div class="card p-0 overflow-hidden">
            <div class="table-responsive">
                <table class="table table-hover mb-0 sgs-tabla-tarjetas cvt-tabla">
                    <?php // 2026-12-30: 6 columnas para que el cuadro entre completo (sección 88). «Estado OT» = estado en Phoenix de la última orden del ticket; Back Office no la tiene (sus casos no tienen ticket) ?>
                    <thead><tr><th class="cvt-c-caso">Caso</th><th class="cvt-c-tipo">Tipo y motivo</th><th class="cvt-c-cliente">Cliente</th><th class="cvt-c-escritorio">Escritorio</th><th class="cvt-c-campo">Campo</th><?php if (!$cvt['solo_bo']): ?><th class="cvt-c-ot">Estado OT</th><?php endif; ?></tr></thead>
                    <tbody id="cvtLista"><tr><td colspan="<?= $cvt['solo_bo'] ? 5 : 6 ?>" class="text-muted">Cargando…</td></tr></tbody>
                </table>
            </div>
            <div class="p-3 text-center d-none" id="cvtMasCaja"><button type="button" class="btn btn-outline-secondary" id="cvtMas">Cargar más</button></div>
        </div>
    </div>

    <?php if ($cvt['mapa']): // 2026-12-28: mapa de supervisores (programa en casos_vt.js; estilos: sección 84 de sgs-theme.css) ?>
    <div class="modal fade" id="cvtMapaModal" tabindex="-1" aria-labelledby="cvtMapaTitulo" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-fullscreen-lg-down">
            <div class="modal-content">
                <div class="modal-header">
                    <div><h5 class="modal-title" id="cvtMapaTitulo"><i class="bi bi-map me-2 text-primary"></i>Mapa de supervisores</h5>
                        <small class="text-muted" id="cvtMapaHora"></small></div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body p-0">
                    <div class="cvt-mapa-vista">
                        <div class="cvt-mapa-lienzo" id="cvtMapa" role="region" aria-label="Mapa con la ubicación de los supervisores"></div>
                        <aside class="cvt-mapa-lado" aria-label="Estados y supervisores">
                            <div class="cvt-mapa-estados" id="cvtMapaEstados"></div>
                            <div class="cvt-mapa-lista" id="cvtMapaLista"></div>
                        </aside>
                    </div>
                </div>
                <div class="modal-footer">
                    <small class="text-muted me-auto"><i class="bi bi-info-circle me-1"></i>La ubicación llega del celular de cada supervisor cada 3 minutos mientras tiene el SGS abierto en su turno. Si lo cerró, se ve la última que llegó, con el aro punteado.</small>
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($cvt['gestionar']): ?>
    <div id="cvtVistaTablero" hidden>
        <div class="card p-3 mb-3 cvt-resumen">
            <div class="cvt-resumen-texto" id="cvtResumen">Cargando…</div>
            <div class="sgs-toolbar-actions">
                <div class="sgs-segmented" role="group" aria-label="Estado de los supervisores" id="cvtCarga">
                    <button type="button" class="filter-tab-btn active" data-cvt-carga="todos">Todos</button>
                    <button type="button" class="filter-tab-btn" data-cvt-carga="disponible">Disponibles</button>
                    <button type="button" class="filter-tab-btn" data-cvt-carga="supervision">En supervisión</button>
                    <button type="button" class="filter-tab-btn" data-cvt-carga="caso">En caso VT</button>
                    <button type="button" class="filter-tab-btn" data-cvt-carga="pausa">En pausa</button>
                </div>
                <select class="form-select cvt-filtro-distrito" id="cvtFiltroDistrito" aria-label="Distrito"><option value="">Todos los distritos</option></select>
                <?php if ($cvt['mapa']): ?><button type="button" class="btn btn-outline-secondary" id="cvtVerMapa"><i class="bi bi-map me-1"></i>Ver mapa</button><?php endif; ?>
                <button type="button" class="btn btn-outline-secondary sgs-btn-icono" id="cvtActualizar" title="Actualizar el tablero" aria-label="Actualizar el tablero"><i class="bi bi-arrow-clockwise"></i></button>
            </div>
        </div>
        <div class="cvt-tablero" id="cvtTablero">
            <section class="card p-3 cvt-bandeja" data-cvt-drop="0" aria-label="Casos por asignar">
                <h5 class="mb-2"><i class="bi bi-inbox me-2 text-primary"></i>Por asignar (<span id="cvtBandejaTotal">0</span>)</h5>
                <div class="cvt-casos" id="cvtBandeja"></div>
            </section>
            <div class="cvt-board" id="cvtBoard"></div>
        </div>
        <p class="text-muted small mt-2 mb-0"><i class="bi bi-info-circle me-1"></i>Arrastra una tarjeta (en celular, desde <i class="bi bi-grip-vertical"></i>) hasta un supervisor para derivarle el caso, o a «Por asignar» para quitárselo. También puedes usar «Mover a». La ubicación es su último registro de hoy en el sistema, no un seguimiento en vivo.</p>
    </div>
    <?php endif; ?>
</div>

<div class="modal fade" id="modalCasoVt" tabindex="-1" aria-labelledby="cvtTitulo" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" id="cvtForm" novalidate>
            <div class="modal-header">
                <h5 class="modal-title" id="cvtTitulo"><i class="bi bi-house-gear me-2"></i><span>Registrar caso</span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="id" id="cvtId"><input type="hidden" name="version" id="cvtVersion">
                <div class="alert alert-info py-2 px-3 small" id="cvtAvisoCaso" hidden></div>
                <div class="row g-2">
                    <div class="col-md-6"><label class="form-label" for="cvtTipo">Tipo de VT</label>
                        <select class="form-select" name="tipo" id="cvtTipo" required><option value="">Selecciona</option><?= $opciones(SGS_CASOS_VT_TIPOS) ?></select></div>
                    <div class="col-md-6"><label class="form-label" for="cvtFecha">Fecha de asignación</label>
                        <input class="form-control" id="cvtFecha" type="text" readonly tabindex="-1"></div>
                </div>

                <fieldset class="cvt-seccion" data-cvt-w="av">
                    <legend>Datos de la orden</legend>
                    <div class="row g-2">
                        <div class="col-md-6"><label class="form-label" for="cvtOrden">OrdenId</label>
                            <div class="input-group"><input class="form-control" name="orden_id" id="cvtOrden" inputmode="numeric" maxlength="12" autocomplete="off">
                                <button type="button" class="btn btn-outline-secondary" id="cvtBuscarOrden" title="Traer los datos de Phoenix" aria-label="Traer los datos de la orden de Phoenix"><i class="bi bi-search"></i></button></div>
                            <small class="text-muted d-block mt-1" id="cvtOrdenInfo">Escribe la orden: al salir del campo (o con Enter) se traen los datos de Phoenix.</small></div>
                        <div class="col-md-6"><label class="form-label" for="cvtTrabajo">Tipo de trabajo</label><input class="form-control" name="tipo_trabajo" id="cvtTrabajo" maxlength="120"></div>
                        <div class="col-md-4"><label class="form-label" for="cvtTicket">Ticket cliente</label><input class="form-control" name="ticket" id="cvtTicket" maxlength="60"></div>
                        <div class="col-md-4"><label class="form-label" for="cvtPartner">Partner</label><input class="form-control" name="partner" id="cvtPartner" maxlength="120"></div>
                        <div class="col-md-4"><label class="form-label" for="cvtCuadrilla">Cuadrilla</label><input class="form-control" name="cuadrilla" id="cvtCuadrilla" maxlength="150"></div>
                        <?php // 2026-12-29: estado de Phoenix de la última orden del ticket (programa en casos_vt.js; estilos: sección 87) ?>
                        <div class="col-12" id="cvtPhoenix" hidden>
                            <div class="cvt-phoenix">
                                <span class="cvt-phoenix-texto" id="cvtPhoenixTexto"></span>
                                <button type="button" class="btn btn-outline-secondary btn-sm" id="cvtPhoenixActualizar"><i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i>Actualizar</button>
                            </div>
                        </div>
                        <div class="col-12"><label class="form-label" for="cvtDetCuadrilla">Detalle cuadrilla</label>
                            <textarea class="form-control" name="detalle_cuadrilla" id="cvtDetCuadrilla" rows="2" maxlength="2000" placeholder="Lo que reporta el técnico"></textarea></div>
                        <div class="col-md-6"><label class="form-label" for="cvtMotivo">Motivo de cancelación</label>
                            <select class="form-select" name="motivo_cancelacion" id="cvtMotivo"><option value="">Selecciona</option><?= $opciones($cvtListas['motivo']) ?></select></div>
                    </div>
                </fieldset>

                <fieldset class="cvt-seccion" data-cvt-w="bo">
                    <legend>Datos de la solicitud</legend>
                    <div class="row g-2">
                        <div class="col-md-6"><label class="form-label" for="cvtNombre">Nombre</label><input class="form-control" name="solicitante_nombre" id="cvtNombre" maxlength="120" autocomplete="off"></div>
                        <div class="col-md-3"><label class="form-label" for="cvtDni">DNI</label><input class="form-control" name="solicitante_dni" id="cvtDni" inputmode="numeric" maxlength="8" pattern="\d{8}" autocomplete="off"></div>
                        <div class="col-md-3"><label class="form-label" for="cvtCliente">¿Es cliente WIN?</label>
                            <select class="form-select" name="es_cliente_win" id="cvtCliente"><option value="">Selecciona</option><option value="1">Sí</option><option value="0">No</option></select></div>
                        <div class="col-md-6"><label class="form-label" for="cvtSolicitud">Solicitud</label>
                            <select class="form-select" name="solicitud" id="cvtSolicitud"><option value="">Selecciona</option><?= $opciones($cvtListas['solicitud']) ?></select></div>
                        <div class="col-12"><label class="form-label" for="cvtDetSolicitud">Detalle de solicitud</label>
                            <textarea class="form-control" name="detalle_solicitud" id="cvtDetSolicitud" rows="2" maxlength="2000" placeholder="Todo lo que indica el solicitante"></textarea></div>
                    </div>
                </fieldset>

                <fieldset class="cvt-seccion" data-cvt-w="tipo">
                    <legend>Ubicación del cliente</legend>
                    <div class="row g-2">
                        <div class="col-md-4"><label class="form-label" for="cvtUbicacion">Distrito (Lima)</label>
                            <select class="form-select" name="ubicacion" id="cvtUbicacion"><option value="">Selecciona</option></select></div>
                        <div class="col-md-8"><label class="form-label" for="cvtDireccion">Dirección</label><input class="form-control" name="direccion" id="cvtDireccion" maxlength="250"></div>
                        <div class="col-md-6" data-cvt-w="av"><label class="form-label" for="cvtCoordenada">Coordenada</label>
                            <div class="input-group"><input class="form-control" name="coordenada" id="cvtCoordenada" maxlength="40" placeholder="-12.0464,-77.0428" autocomplete="off">
                                <a class="btn btn-outline-secondary" id="cvtCoordMapa" href="#" target="_blank" rel="noopener" title="Ver en el mapa" aria-label="Ver la coordenada en el mapa"><i class="bi bi-geo-alt"></i></a></div></div>
                    </div>
                </fieldset>

                <fieldset class="cvt-seccion" data-cvt-w="escritorio">
                    <legend>Supervisor de escritorio</legend>
                    <div class="row g-2">
                        <div class="col-md-6" data-cvt-w="aCargo"><label class="form-label" for="cvtEscritorio">Supervisor de escritorio a cargo</label>
                            <select class="form-select" name="escritorio_id" id="cvtEscritorio"></select></div>
                        <div class="col-md-6" data-cvt-w="compete"><label class="form-label" for="cvtCompete">¿Compete a WIN?</label>
                            <select class="form-select" name="compete_win" id="cvtCompete"><option value="">Selecciona</option><option>Sí</option><option>No</option><option>No determinado</option></select></div>
                        <div class="col-md-6"><label class="form-label" for="cvtEstado" id="cvtEstadoLabel">Estado del supervisor de escritorio</label>
                            <select class="form-select" name="estado_escritorio" id="cvtEstado"></select></div>
                        <div class="col-md-6" data-cvt-w="fvisita"><label class="form-label" for="cvtFechaVisita">Fecha programada de visita</label>
                            <input class="form-control" type="date" name="fecha_visita" id="cvtFechaVisita"></div>
                        <div class="col-md-6" data-cvt-w="aut"><label class="form-label" for="cvtAutorizacion">Autorización a brindar</label>
                            <select class="form-select" name="autorizacion" id="cvtAutorizacion"><option value="">Selecciona</option><?= $opciones($cvtListas['autorizacion']) ?></select></div>
                        <div class="col-12" data-cvt-w="detMesa"><label class="form-label" for="cvtDetEscritorio">Detalle de supervisor de escritorio</label>
                            <textarea class="form-control" name="detalle_escritorio" id="cvtDetEscritorio" rows="2" maxlength="2000"></textarea></div>
                    </div>
                </fieldset>

                <fieldset class="cvt-seccion" data-cvt-w="campo">
                    <legend>Supervisor de campo</legend>
                    <?php // 2026-12-29: el supervisor de campo inicia el caso (sale en la Línea de tiempo) y escritorio ve desde cuándo lo atiende ?>
                    <div class="cvt-atencion" id="cvtAtencion" hidden>
                        <div class="cvt-atencion-texto" id="cvtAtencionTexto"></div>
                        <div class="cvt-atencion-botones">
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="cvtDejar" hidden><i class="bi bi-pause-fill me-1" aria-hidden="true"></i>Dejar de atender</button>
                            <button type="button" class="btn btn-win btn-sm" id="cvtIniciar" hidden><i class="bi bi-play-fill me-1" aria-hidden="true"></i>Iniciar caso</button>
                        </div>
                    </div>
                    <div class="row g-2">
                        <div class="col-md-6"><label class="form-label" for="cvtSupervisor">Supervisor de campo a cargo</label>
                            <select class="form-select" name="supervisor_id" id="cvtSupervisor"></select>
                            <small class="text-muted d-block mt-1" id="cvtSupInfo"></small></div>
                        <div class="col-md-6"><label class="form-label" for="cvtEstadoCampo">Estado del supervisor de campo</label>
                            <select class="form-select" name="estado_campo" id="cvtEstadoCampo"></select></div>
                        <div class="col-md-6" data-cvt-w="cFecha"><label class="form-label" for="cvtFechaCampo">Fecha programada de visita</label>
                            <input class="form-control" type="date" name="fecha_visita_campo" id="cvtFechaCampo"></div>
                        <div class="col-md-6" data-cvt-w="cAut"><label class="form-label" for="cvtAutCampo">Autorización a brindar</label>
                            <select class="form-select" name="autorizacion_campo" id="cvtAutCampo"><option value="">Selecciona</option><?= $opciones($cvtListas['autorizacion']) ?></select></div>
                        <div class="col-12"><label class="form-label" for="cvtDetCampo">Detalle supervisor de campo</label>
                            <textarea class="form-control" name="detalle_campo" id="cvtDetCampo" rows="2" maxlength="2000"></textarea></div>
                    </div>
                </fieldset>

                <fieldset class="cvt-seccion" data-cvt-w="val">
                    <legend>Validación de escritorio</legend>
                    <div class="row g-2">
                        <div class="col-md-6"><label class="form-label" for="cvtValidacion">Estado del supervisor de campo</label>
                            <select class="form-select" name="validacion" id="cvtValidacion">
                                <option value="Por validar">Por validar</option><option value="Confirmado">Confirmado (el estado es definitivo)</option><option value="Devolver">Devolver al supervisor de campo</option>
                            </select></div>
                        <div class="col-12" data-cvt-w="obs"><label class="form-label" for="cvtMotivoDev">Motivo de la devolución</label>
                            <textarea class="form-control" name="motivo_devolucion" id="cvtMotivoDev" rows="2" maxlength="1000"></textarea></div>
                    </div>
                </fieldset>

                <fieldset class="cvt-seccion" data-cvt-w="hist">
                    <legend>Historial</legend>
                    <ul class="list-unstyled mb-0 sgs-rescate-historial" id="cvtHistorial"></ul>
                </fieldset>
            </div>
            <div class="modal-footer">
                <?php if ($cvt['borrar']): ?><button type="button" class="btn btn-outline-danger me-auto" id="cvtBorrar" title="Borrar caso" aria-label="Borrar caso" hidden><i class="bi bi-trash3 me-sm-1" aria-hidden="true"></i><span class="d-none d-sm-inline">Borrar caso</span></button><?php endif; ?>
                <div class="alert alert-danger py-2 px-3 mb-0 me-auto small" id="cvtError" hidden></div>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
                <button type="submit" class="btn btn-win" id="cvtGuardar">Guardar caso</button>
            </div>
        </form>
    </div>
</div>
<?php if ($cvt['borrar']): // 2026-12-30: borrar un caso registrado por error (permiso «Borrar casos»), con el motivo ?>
<div class="modal fade" id="cvtBorrarModal" tabindex="-1" aria-labelledby="cvtBorrarTitulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="cvtBorrarForm" novalidate>
            <div class="modal-header">
                <h5 class="modal-title" id="cvtBorrarTitulo"><i class="bi bi-trash3 me-2 text-danger" aria-hidden="true"></i>Borrar caso</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger small mb-3">Se borrará para siempre el caso <strong id="cvtBorrarCodigo"></strong> con su historial<span id="cvtBorrarAvance"></span>, y dejará de contar en las listas y el tablero. Se avisará a quien lo registró y a los supervisores a cargo. Queda una copia en el registro de auditoría.</div>
                <label for="cvtBorrarMotivo" class="form-label">Motivo *</label>
                <textarea class="form-control" id="cvtBorrarMotivo" name="motivo" rows="3" minlength="5" maxlength="500" required placeholder="Por ejemplo: registrado dos veces o con otra orden"></textarea>
                <div class="invalid-feedback">Escribe por qué lo borras (al menos 5 caracteres).</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-danger" id="cvtBorrarConfirmar"><i class="bi bi-trash3 me-1" aria-hidden="true"></i>Borrar definitivamente</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
<?php if ($cvt['bandeja']): $cvtReceptores = sgsCasosVtReceptores($pdo); $cvtElegibles = sgsCasosVtElegiblesBandeja($pdo); // 2026-12-28: el líder elige quién recibe la bandeja ?>
<div class="modal fade" id="cvtReceptoresModal" tabindex="-1" aria-labelledby="cvtReceptoresTitulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="cvtReceptoresForm">
            <div class="modal-header">
                <h5 class="modal-title" id="cvtReceptoresTitulo"><i class="bi bi-inbox me-2 text-primary"></i>Quién recibe Back Office</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small">Las solicitudes de Back Office (y los casos que quedan sin supervisor de escritorio) les llegan solo a los que marques. Los demás de escritorio ven solo sus casos. Si no marcas a nadie, les llegan a todos.</p>
                <?php foreach ($cvtElegibles as $id => $nombre): ?>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="ids[]" value="<?= (int)$id ?>" id="cvtRec<?= (int)$id ?>"<?= isset($cvtReceptores[$id]) ? ' checked' : '' ?>>
                    <label class="form-check-label" for="cvtRec<?= (int)$id ?>"><?= $h($nombre) ?></label>
                </div>
                <?php endforeach; ?>
                <?php if (!$cvtElegibles): ?><p class="text-muted small mb-0">Todavía no hay supervisores de escritorio.</p><?php endif; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-win">Guardar</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
<script>
// Datos del servidor para casos_vt.js (2026-12-28)
window.SGS_CASOS_VT = <?= json_encode([
    'permisos' => $cvt, 'hoy' => date('Y-m-d'), 'tipos' => SGS_CASOS_VT_TIPOS,
    'estados' => array_combine(SGS_CASOS_VT_TIPOS, array_map('sgsCasosVtEstados', SGS_CASOS_VT_TIPOS)),
    'derivado' => SGS_CASOS_VT_DERIVADO, 'conFecha' => SGS_CASOS_VT_CON_FECHA, 'conAutorizacion' => SGS_CASOS_VT_CON_AUTORIZACION,
    'distritos' => sgsCasosVtDistritos($pdo), 'supervisores' => $cvtSupervisores, 'escritorios' => $cvtEscritorios,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
</script>
<script src="03_FRONTEND/src/assets/js/casos_vt.js?v=<?= rawurlencode(ASSET_VERSION) ?>"></script>
