<?php
// 03_FRONTEND/src/pages/usuarios.php - Usuarios y perfiles / Personal.
// Flujo: pantalla -> api/usuarios.php -> UsuarioController -> UsuarioService -> UsuarioRepository
// Según el permiso: administrar (todo) · su equipo (líder, 2026-10-27: los perfiles que el suyo asigna, sus zonas y su área;
// el servidor pone los límites) · agregar y editar personal (solo datos personales) · ver (solo consulta).
// Perfiles (2026-10-31): pestañas Perfiles y Permisos; solo la cuenta principal los crea y edita (los demás administradores, consulta).
Auth::requireLogin();
$esAdminTotal = Auth::can(Auth::PERM_USERS_MANAGE);
$esAdminUsuarios = $esAdminTotal || Auth::can(Auth::PERM_USERS_TEAM); // formulario completo (el líder, con sus límites)
$gestionaPersonal = $esAdminUsuarios || Auth::can(Auth::PERM_STAFF_MANAGE);
if (!$gestionaPersonal && !Auth::can(Auth::PERM_USERS_VIEW)) {
    echo '<div class="alert alert-danger m-4">No tiene permiso para ver usuarios.</div>';
    return;
}
$miId = (int)Auth::getLoggedInUser()['id'];
$editaPerfiles = Auth::esCuentaPrincipal($miId);
// 2026-12-28: el líder con «Activar y contraseñas» vuelve a activar y restablece la contraseña de los suyos
$accesoEquipo = !$esAdminTotal && Auth::can(Auth::PERM_USERS_TEAM) && Auth::can(Auth::PERM_USERS_TEAM_ACCESS);
?>

<div class="container-fluid p-3 p-md-4">
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
    <?php if ($esAdminTotal): ?>
    <div class="usr-tabs" role="tablist">
      <button class="btn active" data-tab="usuarios" role="tab"><i class="bi bi-people"></i>Usuarios</button>
      <button class="btn" data-tab="perfiles" role="tab"><i class="bi bi-person-vcard"></i>Perfiles</button>
      <button class="btn" data-tab="permisos" role="tab"><i class="bi bi-shield-lock"></i>Permisos</button>
    </div>
    <?php else: ?><span class="sgs-counter" id="usrContador">—</span><?php endif; ?>
    <div class="d-flex gap-2">
      <?php if ($editaPerfiles): ?><button class="btn btn-win d-none" id="btnNuevoPerfil"><i class="bi bi-plus-lg"></i>Registrar perfil</button><?php endif; ?>
      <?php if ($esAdminUsuarios): ?><button class="btn btn-win" id="btnNuevoUsuario"><i class="bi bi-person-plus"></i>Nuevo usuario</button>
      <?php elseif ($gestionaPersonal): ?><button class="btn btn-win" id="btnNuevoPersonal"><i class="bi bi-person-plus"></i>Agregar personal</button><?php endif; ?>
    </div>
  </div>

  <!-- ===== Pestaña Usuarios ===== -->
  <section id="tab-usuarios">
    <?php if ($esAdminUsuarios): ?>
    <div class="row g-3 mb-3" id="usrKpis">
      <div class="col-6 col-lg-3"><div class="sgs-kpi p-3 h-100"><small class="sgs-kpi-label">Usuarios activos</small><h3 class="mb-0 sgs-kpi-value" id="kActivos">—</h3></div></div>
      <div class="col-6 col-lg-3"><div class="sgs-kpi p-3 h-100"><small class="sgs-kpi-label">Personal directo WIN</small><h3 class="mb-0 sgs-kpi-value" id="kDirectos">—</h3></div></div>
      <div class="col-6 col-lg-3"><div class="sgs-kpi p-3 h-100"><small class="sgs-kpi-label">Usuarios de partners</small><h3 class="mb-0 sgs-kpi-value" id="kPartners">—</h3></div></div>
      <div class="col-6 col-lg-3"><div class="sgs-kpi p-3 h-100"><small class="sgs-kpi-label">Administradores</small><h3 class="mb-0 sgs-kpi-value" id="kAdmins">—</h3></div></div>
    </div>
    <?php endif; ?>

    <div class="card p-3 mb-3">
      <?php if ($esAdminUsuarios): ?>
      <div class="sgs-segmented mb-3" role="group" aria-label="Estado de acceso" id="usrEstados">
        <button type="button" class="filter-tab-btn active" data-estado="">Todos <span class="sgs-seg-count" data-cuenta="todos">0</span></button>
        <button type="button" class="filter-tab-btn" data-estado="con_acceso" title="Activos que ya ingresaron al sistema">Con acceso <span class="sgs-seg-count" data-cuenta="con_acceso">0</span></button>
        <button type="button" class="filter-tab-btn" data-estado="por_ingresar" title="Activos que aún no ingresan por primera vez">Por ingresar <span class="sgs-seg-count" data-cuenta="por_ingresar">0</span></button>
        <button type="button" class="filter-tab-btn" data-estado="por_activar" title="Creados por otro administrador: esperan que la cuenta principal los active">Por activar <span class="sgs-seg-count" data-cuenta="por_activar">0</span></button>
        <button type="button" class="filter-tab-btn" data-estado="sin_acceso" title="Registrados solo con datos personales: falta darles usuario y contraseña">Sin acceso <span class="sgs-seg-count" data-cuenta="sin_acceso">0</span></button>
        <button type="button" class="filter-tab-btn" data-estado="desactivados">Desactivados <span class="sgs-seg-count" data-cuenta="desactivados">0</span></button>
        <button type="button" class="filter-tab-btn" data-estado="bloqueados" title="3 intentos fallidos de contraseña">Bloqueados <span class="sgs-seg-count" data-cuenta="bloqueados">0</span></button>
      </div>
      <?php endif; ?>
      <div class="usr-toolbar">
        <input type="search" class="form-control form-control-sm" id="fQ" placeholder="Buscar por nombre, usuario, DNI o correo">
        <?php if ($esAdminUsuarios): ?>
        <select class="form-select form-select-sm" id="fPerfil" aria-label="Perfil"><option value="">Todos los perfiles</option></select>
        <select class="form-select form-select-sm" id="fOrg"><option value="">Todas las organizaciones</option><option value="directo">WIN Directo</option></select>
        <?php endif; ?>
        <button class="btn btn-outline-secondary btn-sm" id="fLimpiar"><i class="bi bi-x-lg"></i>Limpiar</button>
      </div>
    </div>

    <div class="card p-0 overflow-hidden">
      <div class="table-responsive">
        <table class="table table-hover mb-0 usr-table">
          <thead><tr><th>Usuario</th><th>Perfil y organización</th><th>Zonas</th><?php if ($esAdminUsuarios): ?><th>Estado</th><?php endif; ?><th class="text-end">Acciones</th></tr></thead>
          <tbody id="usrBody"><tr><td colspan="<?= $esAdminUsuarios ? 5 : 4 ?>" class="text-center text-muted py-4">Cargando…</td></tr></tbody>
        </table>
      </div>
    </div>
  </section>

  <!-- ===== Pestaña Perfiles (2026-10-31): los cargos del organigrama; los permisos se asignan por perfil ===== -->
  <section id="tab-perfiles" class="d-none">
    <p class="text-muted small mb-3">Cada usuario tiene un perfil. El perfil define qué datos ve, qué puede hacer en cada pantalla y qué perfiles puede asignar a su equipo.<?= $editaPerfiles ? '' : ' Solo el administrador general crea y edita perfiles.' ?></p>
    <div class="card p-0 overflow-hidden"><div class="table-responsive">
      <table class="table table-hover mb-0 align-middle sgs-tabla-tarjetas">
        <thead><tr><th>Perfil</th><th>Tipo de acceso</th><th>Datos que ve</th><th class="text-center">Trabajadores</th><th class="text-end">Acciones</th></tr></thead>
        <tbody id="perfBody"><tr><td colspan="5" class="text-center text-muted py-4">Cargando…</td></tr></tbody>
      </table>
    </div></div>
  </section>

  <!-- ===== Pestaña Permisos (2026-10-31): perfil a la izquierda; a la derecha, cada pantalla con Ver · Registrar · Editar · Eliminar ===== -->
  <section id="tab-permisos" class="d-none">
    <div class="row g-3">
      <div class="col-lg-4 col-xl-3"><div class="card p-2 perm-perfiles" id="permPerfiles" role="listbox" aria-label="Perfiles"></div></div>
      <div class="col-lg-8 col-xl-9">
        <div class="alert alert-primary small d-flex gap-2 align-items-start mb-3" id="permAviso"><i class="bi bi-shield-check mt-1"></i><span></span></div>
        <div id="permGrupos"></div>
        <?php if ($editaPerfiles): ?><div class="perm-guardar"><button type="button" class="btn btn-win" id="btnGuardarPermisos"><i class="bi bi-check2 me-1"></i>Guardar permisos</button></div><?php endif; ?>
      </div>
    </div>
  </section>
</div>

<!-- ===== Modal usuario ===== -->
<div class="modal fade" id="mUsuario" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <form class="modal-content" id="formUsuario" novalidate>
      <div class="modal-header"><h5 class="modal-title" id="mUsuarioTitulo">Nuevo usuario</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
      <div class="modal-body">
        <input type="hidden" name="id" value="0">
        <div class="alert alert-danger d-none" id="uError"></div>

        <div class="usr-section" id="uDatosTitulo">Datos personales</div>
        <div class="row g-3 mb-3">
          <div class="col-md-4" id="wrapDni"><label class="form-label" id="lblDni" for="uDni">DNI *</label><input class="form-control" id="uDni" name="dni" maxlength="8" inputmode="numeric" required></div>
          <div class="col-md-4" id="wrapNombres"><label class="form-label" id="lblNombres" for="uNombres">Nombres *</label><input class="form-control" id="uNombres" name="nombres" required></div>
          <div class="col-md-4" id="wrapApellidos"><label class="form-label" for="uApellidos">Apellidos *</label><input class="form-control" id="uApellidos" name="apellidos" required></div>
          <div class="col-md-4"><label class="form-label" for="uEmail">Correo *</label><input class="form-control" type="email" id="uEmail" name="email" maxlength="150" autocomplete="off" required></div>
          <div class="col-md-4"><label class="form-label">Teléfono personal</label><input class="form-control" name="telefono_personal"></div>
          <div class="col-md-4"><label class="form-label">Teléfono corporativo</label><input class="form-control" name="telefono_corporativo"></div>
        </div>


        <div class="usr-section">Organización y perfil</div>
        <div class="row g-3 mb-3">
          <div class="col-md-6"><label class="form-label">Organización *</label>
            <select class="form-select" name="organizacion"><option value="directo">WIN · Personal directo</option><option value="partner">Partner (contrata)</option></select></div>
          <div class="col-md-6" id="wrapPartner"><label class="form-label">Partner *</label><select class="form-select" name="partner_id"><option value="0">Seleccione…</option></select></div>
          <div class="col-12 d-none" id="wrapCuentaPartner"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="uCuentaPartner" name="cuenta_partner" value="1"><label class="form-check-label" for="uCuentaPartner">Cuenta por partner / empresa (sin persona natural: no pide apellidos ni DNI)</label></div></div>
          <div class="col-md-6"><label class="form-label" for="uArea">Área de trabajo</label><select class="form-select" id="uArea" name="area_trabajo" aria-describedby="uAreaAyuda"><option value="">—</option></select>
            <div class="form-text" id="uAreaAyuda">Instalaciones o VT (visitas técnicas): el supervisor solo ve las pendientes de su área. Con ambas, ve todas.</div></div>
          <div class="col-md-6"><label class="form-label" for="uPerfil">Perfil *</label><select class="form-select" id="uPerfil" name="perfil_id" aria-describedby="uPerfilAyuda"></select>
            <div class="form-text" id="uPerfilAyuda"></div></div>
          <!-- Líder (2026-10-27): personas sin acceso al sistema (p. ej. asistentes o analistas): solo se guardan sus datos -->
          <div class="col-12 d-none" id="wrapSinAcceso"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="uSinAcceso" name="sin_acceso" value="1"><label class="form-check-label" for="uSinAcceso">Solo registrar sus datos (sin acceso al sistema)</label></div></div>
          <div class="col-md-6"><label class="form-label">Modalidad</label><select class="form-select" name="modalidad"><option value="">—</option><option>PRESENCIAL</option><option>REMOTO</option><option>HÍBRIDO</option></select></div>
          <div class="col-md-6"><label class="form-label">Turno</label><select class="form-select" name="turno"><option value="">—</option><option>Día</option><option>Noche</option></select></div>
        </div>

        <div class="usr-section">Procesos en los que se le copia en los correos</div>
        <p class="small text-muted mb-2">Marque los procesos de los que debe recibir copia, o "Todos".</p>
        <div class="usr-zonas mb-3" id="procesos"></div>

        <div id="wrapZonas">
          <div class="usr-section">Zonas de trabajo <small class="text-muted text-transform-none">(lo que el usuario puede ver; el Norte Chico son las provincias Huaura, Huaral y Barranca)</small></div>
          <p class="form-text mt-0 mb-2 d-none" id="zonasLider">Perfil con "Sus zonas y su área": sin zonas ve todo; con zonas, solo esas (y solo su área de trabajo, si es Instalaciones o VT).</p>
          <div class="form-check form-switch mb-2" id="wrapTodasZonas"><input class="form-check-input" type="checkbox" role="switch" id="chkTodasZonas" name="todas_zonas" value="1"><label class="form-check-label" for="chkTodasZonas">Todas las zonas</label></div>
          <div class="usr-zonas mb-3" id="zonas"></div>
        </div>

        <div class="usr-section">Empresas que supervisa</div>
        <p class="small text-muted mb-2">Las empresas cuyas supervisiones puede registrar y ver (por defecto, WIN).</p>
        <div class="usr-zonas mb-3" id="empresas"></div>

        <div class="alert alert-warning small d-none" id="sinAccesoAviso">La persona queda registrada <strong>sin acceso</strong> al sistema: solo se guardan sus datos.</div>
        <div id="wrapAcceso">
        <div class="usr-section">Acceso</div>
        <div class="row g-3 mb-3">
          <div class="col-md-6"><label class="form-label">Usuario</label><input class="form-control" name="usuario" placeholder="Se genera si lo dejas vacío"></div>
          <div class="col-md-6"><label class="form-label" id="lblPassword">Contraseña *</label>
            <div class="input-group"><input class="form-control" name="password" id="uPassword" type="text" autocomplete="new-password" placeholder="Mínimo 10, letras y números"><button type="button" class="btn btn-outline-secondary" id="btnGenerarPw" title="Generar contraseña segura"><i class="bi bi-magic"></i></button></div>
            <small class="text-muted" id="hintPassword">Compártela con el usuario por un medio seguro.</small>
            <div data-password-meter="uPassword"></div>
            <div class="form-check form-switch mt-2"><input class="form-check-input" type="checkbox" role="switch" id="uPedirCambio" name="pedir_cambio" value="1" checked><label class="form-check-label small" for="uPedirCambio">Pedir que la cambie al ingresar</label></div></div>
        </div>

        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn btn-win" id="btnGuardarUsuario"><i class="bi bi-check2"></i>Guardar</button></div>
    </form>
  </div>
</div>

<!-- ===== Modal personal: solo datos personales ===== -->
<div class="modal fade" id="mPersonal" tabindex="-1" aria-labelledby="mPersonalTitulo" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form class="modal-content" id="formPersonal" novalidate>
      <div class="modal-header"><h5 class="modal-title" id="mPersonalTitulo">Agregar personal</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
      <div class="modal-body">
        <input type="hidden" name="id" value="0">
        <div class="alert alert-danger d-none" id="pError"></div>
        <p class="small text-muted mb-3" id="pAyuda">Complete los datos de la persona. El turno queda en Día y la modalidad en Presencial; el administrador le dará acceso al sistema.</p>
        <div class="row g-3">
          <div class="col-md-4"><label class="form-label" for="pDni">DNI *</label><input class="form-control" id="pDni" name="dni" maxlength="8" inputmode="numeric" required></div>
          <div class="col-md-4"><label class="form-label" for="pNombres">Nombres *</label><input class="form-control" id="pNombres" name="nombres" required></div>
          <div class="col-md-4"><label class="form-label" for="pApellidos">Apellidos *</label><input class="form-control" id="pApellidos" name="apellidos" required></div>
          <div class="col-md-4"><label class="form-label" for="pEmail">Correo *</label><input class="form-control" type="email" id="pEmail" name="email" maxlength="150" required></div>
          <div class="col-md-4"><label class="form-label" for="pTelPersonal">Teléfono personal</label><input class="form-control" id="pTelPersonal" name="telefono_personal"></div>
          <div class="col-md-4"><label class="form-label" for="pTelCorp">Teléfono corporativo</label><input class="form-control" id="pTelCorp" name="telefono_corporativo"></div>
          <div class="col-md-4"><label class="form-label" for="pArea">Área de trabajo</label><select class="form-select" id="pArea" name="area_trabajo"><option value="">—</option></select></div>
          <div class="col-md-4 d-none" id="pWrapOrg"><label class="form-label" for="pOrg">Organización *</label><select class="form-select" id="pOrg" name="organizacion"><option value="directo">WIN · Personal directo</option><option value="partner">Partner (contrata)</option></select></div>
          <div class="col-md-4 d-none" id="pWrapPartner"><label class="form-label" for="pPartner">Partner *</label><select class="form-select" id="pPartner" name="partner_id"><option value="0">Seleccione el partner</option></select></div>
          <div class="col-md-4 d-none" id="pWrapZona"><label class="form-label" for="pZona" id="pZonaLabel">Zona de trabajo</label><select class="form-select" id="pZona" name="zona"><option value="">Seleccione la zona</option></select></div>
          <div class="col-12 d-none" id="pInfo"></div>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button><button type="submit" class="btn btn-win" id="btnGuardarPersonal"><i class="bi bi-check2"></i>Guardar</button></div>
    </form>
  </div>
</div>

<?php if ($editaPerfiles): ?>
<!-- ===== Modal perfil (2026-10-31; 2026-11-01 como el sistema de referencia: perfil administrador y qué datos ve) ===== -->
<div class="modal fade" id="mPerfil" tabindex="-1" aria-labelledby="mPerfilTitulo" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form class="modal-content" id="formPerfil" novalidate>
      <div class="modal-header"><div class="perf-cabecera"><span class="perf-cabecera-icono" aria-hidden="true"><i class="bi bi-shield-check"></i></span><div><h5 class="modal-title" id="mPerfilTitulo">Registrar perfil</h5><small>Los campos con * son obligatorios.</small></div></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
      <div class="modal-body">
        <input type="hidden" name="id" value="0">
        <div class="alert alert-danger d-none" id="perfError" role="alert"></div>
        <div class="usr-section">Datos del perfil</div>
        <div class="row g-3 mb-3">
          <div class="col-md-8"><label class="form-label" for="perfNombre">Nombre *</label><input class="form-control" id="perfNombre" name="nombre" maxlength="60" required placeholder="Ej.: Jefe técnico"></div>
          <div class="col-md-4"><label class="form-label" for="perfCodigo">Código</label><input class="form-control text-uppercase" id="perfCodigo" name="codigo" maxlength="10" placeholder="Se arma solo"></div>
          <div class="col-12"><label class="form-label" for="perfDescripcion">Descripción</label><textarea class="form-control" id="perfDescripcion" name="descripcion" rows="2" maxlength="255"></textarea></div>
        </div>
        <label class="perf-admin mb-3" for="perfAdmin"><span class="perf-admin-icono" aria-hidden="true"><i class="bi bi-shield-lock"></i></span>
          <span class="perf-admin-texto"><strong>Perfil administrador</strong><small>Tiene acceso total a todas las pantallas y acciones, sin necesidad de asignar permisos (menos registrar supervisiones y su turno, que son de campo).</small></span>
          <span class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" role="switch" id="perfAdmin" name="es_admin" value="1"></span></label>
        <div class="usr-section">¿Qué datos puede ver? *</div>
        <p class="small text-muted mb-2" id="perfDatosAyuda">Los permisos dicen qué puede hacer; aquí eliges sobre qué datos. Si lo cambias, cambia para todos los usuarios con este perfil.</p>
        <div class="perf-alcances mb-3" id="perfAlcances" role="radiogroup" aria-label="Qué datos puede ver"></div>
        <div class="usr-section">Perfiles que puede asignar</div>
        <p class="small text-muted mb-2">Al registrar o editar a su equipo, quien tenga este perfil solo podrá elegir los perfiles marcados.</p>
        <div class="perf-asignables" id="perfAsignables"></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn btn-win" id="btnGuardarPerfil"><i class="bi bi-check2 me-1"></i>Guardar perfil</button></div>
    </form>
  </div>
</div>
<?php endif; ?>

<!-- ===== Modal contraseña temporal ===== -->
<div class="modal fade" id="mPassword" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title">Contraseña temporal</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
    <div class="modal-body">
      <p class="mb-2">Nueva contraseña de <strong id="pwUsuario"></strong>. Se muestra <strong>solo esta vez</strong>:</p>
      <div class="pw-box mb-3" id="pwValor"></div>
      <p class="small text-muted mb-0">Compártela por un medio seguro. Al ingresar, el sistema le pedirá que cree su propia contraseña.</p>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" id="btnCopiarPw"><i class="bi bi-clipboard"></i>Copiar</button><button type="button" class="btn btn-win" data-bs-dismiss="modal">Listo</button></div>
  </div></div>
</div>

<script>window.SGS_USUARIOS = <?= json_encode([
    'miId' => $miId, 'esAdmin' => $esAdminUsuarios, 'gestiona' => $gestionaPersonal, 'esTotal' => $esAdminTotal,
    'etiquetasRol' => Auth::ETIQUETAS_ROL, 'puedeActivar' => $editaPerfiles, 'editaPerfiles' => $editaPerfiles,
    'accesoEquipo' => $accesoEquipo, // 2026-12-28: el líder reactiva y restablece contraseñas de los suyos
    // "Ver como" (2026-10-28): el administrador general (cuenta principal) y, desde 2026-12-28, el líder con «Ver como su equipo»
    // (su lista ya trae solo a los suyos; Auth::verComo lo vuelve a revisar). No mientras ya ve como otro.
    'verComo' => !Auth::verComoActivo() && ((Auth::hasRole([Auth::ROLE_ADMINISTRADOR]) && Auth::esCuentaPrincipal($miId)) || (!$esAdminTotal && Auth::can(Auth::PERM_USERS_VER_COMO))),
], JSON_UNESCAPED_UNICODE) ?>;</script>
<script src="03_FRONTEND/src/assets/js/usuarios.js?v=<?= rawurlencode(ASSET_VERSION) ?>"></script>
