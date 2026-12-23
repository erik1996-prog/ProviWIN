<?php
// 03_FRONTEND/src/pages/mi_informacion.php - Perfil del usuario y su actividad según el rol.
//   Supervisor directo WIN: turno de hoy y supervisiones (seguimiento).
//   Supervisor de partner: órdenes asignadas y cumplimiento del plazo de 24 h (único indicador que se le mide).
Auth::requireLogin();
$sessionUser = Auth::getLoggedInUser();
$profileUserId = (int)$sessionUser['id'];

$pdo = Database::getConnection();
$stmt = $pdo->prepare("SELECT u.*, p.nombre_partner FROM usuarios u LEFT JOIN partners p ON p.id = u.partner_id WHERE u.id = :id LIMIT 1");
$stmt->execute([':id' => $profileUserId]);
$profile = $stmt->fetch() ?: [];

$fullName = trim((string)($profile['nombre_completo'] ?? '')) ?: trim(($profile['nombres'] ?? '') . ' ' . ($profile['apellidos'] ?? ''));
$initials = mb_strtoupper(mb_substr(trim((string)($profile['nombres'] ?? $fullName)), 0, 1) . mb_substr(trim((string)($profile['apellidos'] ?? '')), 0, 1));
$avatar = trim((string)($profile['avatar'] ?? ''));
$hasAvatar = $avatar !== '' && !str_contains($avatar, 'default-avatar') && is_file(SHARED_FILES_PATH . '/' . $avatar);
$rolPerfil = (string)($profile['rol'] ?? '');
// Nombre del perfil (2026-11-01): el suyo o, sin perfil, el perfil base de su rol
$stPerfil = $pdo->prepare('SELECT p.nombre FROM usuarios u JOIN perfiles p ON p.id = COALESCE(u.perfil_id, (SELECT b.id FROM perfiles b WHERE b.rol_base = u.rol ORDER BY b.id LIMIT 1)) WHERE u.id = :id');
$stPerfil->execute([':id' => $profileUserId]);
$perfilNombre = (string)($stPerfil->fetchColumn() ?: Auth::etiquetaRol($rolPerfil));
$partnerName = trim((string)($profile['nombre_partner'] ?? ''));
$isDirectStaff = $partnerName === '' || in_array(mb_strtoupper($partnerName), ['WIN', 'WIN DIRECTO'], true);
$organizacion = $isDirectStaff ? 'WIN · Personal directo' : $partnerName . ' · Partner';
$isSupervisor = $rolPerfil === Auth::ROLE_SUPERVISOR;
$isDirectSupervisor = $isSupervisor && $isDirectStaff;
$isPartnerSupervisor = ($isSupervisor && !$isDirectStaff) || $rolPerfil === Auth::ROLE_JEFE_OPERACIONES;
$activo = !empty($profile['activo']);

$departamento = mb_strtoupper(operationalDepartmentFromSite((string)(($profile['sede'] ?? '') ?: ($profile['zona'] ?? ''))), 'UTF-8');
$todasZonas = $departamento === 'PROVINCIAS';
if ($todasZonas) $departamento = '';
$miembroDesde = !empty($profile['fecha_creacion']) ? date('d/m/Y', strtotime((string)$profile['fecha_creacion'])) : '';

// Zonas de trabajo: departamento base + accesos adicionales otorgados
$zonas = $departamento !== '' ? [$departamento] : [];
try {
    $stZ = $pdo->prepare("SELECT departamento FROM usuario_departamentos_acceso WHERE usuario_id = :id AND activo = 1 ORDER BY departamento");
    $stZ->execute([':id' => $profileUserId]);
    foreach ($stZ->fetchAll(PDO::FETCH_COLUMN) as $z) if (!in_array(mb_strtoupper($z), array_map('mb_strtoupper', $zonas), true)) $zonas[] = $z;
} catch (Throwable $e) { win_log_error('perfil_zonas_error', $e->getMessage()); }

// Actividad según el rol (solo lectura)
$actividad = null;
try {
    if ($isDirectSupervisor) {
        $stT = $pdo->prepare("SELECT estado_turno, inicio_turno, fin_turno FROM asistencia_supervisores WHERE supervisor_id = :id AND fecha = CURRENT_DATE() LIMIT 1");
        $stT->execute([':id' => $profileUserId]);
        $turno = $stT->fetch() ?: null;
        $stS = $pdo->prepare("SELECT
                SUM(DATE(fecha_registro) = CURRENT_DATE()) AS hoy,
                COUNT(*) AS mes,
                SUM(estado_supervision = 'Finalizada') AS finalizadas
            FROM supervisiones
            WHERE supervisor_id = :id AND fecha_registro >= DATE_FORMAT(CURRENT_DATE(), '%Y-%m-01')");
        $stS->execute([':id' => $profileUserId]);
        $sup = $stS->fetch() ?: [];
        if (!$turno) { $turnoTxt = 'Sin iniciar'; $turnoCls = 'sgs-kpi--danger'; $turnoSub = 'Necesario para supervisar'; }
        elseif (!empty($turno['fin_turno'])) { $turnoTxt = 'Finalizado'; $turnoCls = 'sgs-kpi--info'; $turnoSub = 'De ' . date('H:i', strtotime($turno['inicio_turno'])) . ' a ' . date('H:i', strtotime($turno['fin_turno'])); }
        else { $turnoTxt = (string)($turno['estado_turno'] ?: 'En turno'); $turnoCls = 'sgs-kpi--success'; $turnoSub = 'Desde las ' . date('H:i', strtotime($turno['inicio_turno'])); }
        $actividad = [
            'titulo' => 'Mi actividad', 'icono' => 'bi-activity',
            'nota' => 'Como personal directo de WIN, tu turno y tus supervisiones forman parte del seguimiento diario.',
            'kpis' => [
                ['Turno de hoy', $turnoTxt, $turnoCls, $turnoSub],
                ['Supervisiones hoy', (int)($sup['hoy'] ?? 0), 'sgs-kpi--warning', 'Registradas por ti'],
                ['Supervisiones del mes', (int)($sup['mes'] ?? 0), 'sgs-kpi--info', date('m/Y')],
                ['Finalizadas del mes', (int)($sup['finalizadas'] ?? 0), 'sgs-kpi--success', 'Con cierre definitivo'],
            ],
            'accion' => Auth::registraTurno($sessionUser) ? ['index.php?page=asistencia', 'bi-play-circle', 'Ir a mi turno'] : null, // según "Registrar turno"
        ];
    } elseif ($isPartnerSupervisor) {
        $lim = 'DATE_ADD(fecha_asignacion, INTERVAL 24 HOUR)';
        $stP = $pdo->prepare("SELECT
                SUM(estado_atencion_partner <> 'Atendida' AND estado_supervision = 'Pendiente' AND NOW() <= {$lim}) AS en_plazo,
                SUM(estado_atencion_partner <> 'Atendida' AND NOW() > {$lim}) AS bloqueadas,
                SUM(estado_atencion_partner = 'Atendida' AND fecha_atencion_partner <= {$lim}) AS a_tiempo
            FROM supervisiones
            WHERE supervisor_id = :id AND partner_id = :partner AND fecha_asignacion IS NOT NULL
              AND fecha_asignacion >= DATE_FORMAT(CURRENT_DATE(), '%Y-%m-01')");
        $stP->execute([':id' => $profileUserId, ':partner' => (int)($profile['partner_id'] ?? 0)]);
        $pm = array_map('intval', $stP->fetch() ?: []);
        $cerradas = ($pm['a_tiempo'] ?? 0) + ($pm['bloqueadas'] ?? 0);
        $pct = $cerradas > 0 ? round(($pm['a_tiempo'] ?? 0) * 100 / $cerradas) : null;
        $actividad = [
            'titulo' => 'Mi cumplimiento del mes', 'icono' => 'bi-stopwatch',
            'nota' => 'Se te evalúa por el tiempo de respuesta: cada orden asignada debe atenderse dentro de las 24 horas; si vence, se bloquea y cuenta como incumplimiento.',
            'kpis' => [
                ['Por atender (en plazo)', $pm['en_plazo'] ?? 0, 'sgs-kpi--warning', 'Antes de que venzan las 24 h'],
                ['Atendidas a tiempo', $pm['a_tiempo'] ?? 0, 'sgs-kpi--success', 'Dentro del plazo'],
                ['Bloqueadas', $pm['bloqueadas'] ?? 0, 'sgs-kpi--danger', 'Incumplimientos'],
                ['Cumplimiento', $pct === null ? '—' : $pct . '%', $pct === null ? 'sgs-kpi--info' : ($pct >= 90 ? 'sgs-kpi--success' : ($pct >= 70 ? 'sgs-kpi--warning' : 'sgs-kpi--danger')), date('m/Y')],
            ],
            'accion' => ['index.php?page=supervision_lista', 'bi-calendar-check', 'Ir a mi agenda'],
        ];
    }
} catch (Throwable $e) {
    win_log_error('perfil_actividad_error', $e->getMessage(), ['user_id' => $profileUserId]);
}

$esCuentaPartner = !$isDirectStaff && trim((string)($profile['apellidos'] ?? '')) === '';
$docPerfil = (string)($profile['dni'] ?? '');
$grupos = [
    [$esCuentaPartner ? 'Datos del partner' : 'Datos personales', 'bi-person', $esCuentaPartner
        ? [['Nombre del partner', $profile['nombres'] ?? ''], ['RUC', $docPerfil !== '' ? $docPerfil : 'No registrado']]
        : [['Nombres', $profile['nombres'] ?? ''], ['Apellidos', $profile['apellidos'] ?? ''], ['DNI', $docPerfil]]],
    ['Contacto', 'bi-telephone', [
        ['Correo electrónico', $profile['email'] ?? '', 'mailto'],
        ['Teléfono personal', $profile['telefono_personal'] ?? '', 'tel'],
        ['Teléfono corporativo', $profile['telefono_corporativo'] ?? '', 'tel'],
    ]],
    ['Datos laborales', 'bi-briefcase', [
        ['Usuario', $profile['usuario'] ?? ''], ['Perfil', $perfilNombre], ['Organización', $organizacion],
        ['Área de trabajo', $profile['area_trabajo'] ?? ''], 
        ['Modalidad', $profile['modalidad'] ?? ''], ['Turno', $profile['turno'] ?? ''],
    ]],
];
$e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
?>

<div class="container-fluid p-3 p-md-4">
<div class="sgs-profile-page">
  

  <div class="row g-4">
    <!-- Tarjeta de perfil -->
    <div class="col-lg-4">
      <div class="card sgs-pcard h-100">
        <div class="sgs-pcard-band" aria-hidden="true"></div>
        <div class="sgs-pcard-photo">
          <?php if ($hasAvatar): ?>
            <img class="sgs-pcard-avatar" id="pcAvatar" src="<?= $e($avatar) ?>" alt="Foto de perfil de <?= $e($fullName) ?>" decoding="async">
          <?php else: ?>
            <div class="sgs-pcard-avatar" id="pcAvatar" aria-hidden="true"><?= $e($initials ?: 'U') ?></div>
          <?php endif; ?>
          
          <button type="button" class="sgs-pcard-camera" id="btnFoto" title="Cambiar foto" aria-label="Cambiar foto de perfil"><i class="bi bi-camera-fill"></i></button>
          <input type="file" id="inpFoto" accept="image/jpeg,image/png,image/webp" data-sin-comprimir hidden>
          
        </div>
        
        <div class="sgs-pcard-photo-actions" id="fotoAcciones">
          <button type="button" class="btn btn-link<?= $hasAvatar ? '' : ' d-none' ?>" id="btnQuitarFoto">Quitar foto</button>
          <div class="small" id="fotoMsg" role="status"></div>
        </div>
        
        <h3 class="sgs-pcard-name"><?= $e($fullName ?: 'Usuario') ?></h3>
        <div class="sgs-pcard-chips">
          <span class="sgs-chip sgs-chip--brand"><i class="bi bi-person-badge"></i><?= $e($perfilNombre ?: 'Sin perfil') ?></span>
          <span class="sgs-chip"><i class="bi bi-building"></i><?= $e($isDirectStaff ? 'WIN Directo' : $partnerName) ?></span>
          <span class="sgs-chip <?= $activo ? 'sgs-chip--ok' : 'sgs-chip--off' ?>"><?= $activo ? 'Cuenta activa' : 'Cuenta inactiva' ?></span>
        </div>
        <div class="sgs-pcard-contact">
          <?php if (!empty($profile['email'])): ?><a class="btn btn-outline-secondary w-100" href="mailto:<?= $e($profile['email']) ?>"><i class="bi bi-envelope"></i><?= $e($profile['email']) ?></a><?php endif; ?>
          <?php $tel = trim((string)($profile['telefono_corporativo'] ?? '')) ?: trim((string)($profile['telefono_personal'] ?? '')); ?>
          <?php if ($tel !== ''): ?><a class="btn btn-outline-secondary w-100" href="tel:<?= $e(preg_replace('/[^0-9+]/', '', $tel)) ?>"><i class="bi bi-telephone"></i><?= $e($tel) ?></a><?php endif; ?>
        </div>
        <div class="sgs-pcard-meta mt-auto">
          <span>Usuario<br><strong><?= $e($profile['usuario'] ?? '—') ?></strong></span>
          <span class="text-end">Miembro desde<br><strong><?= $e($miembroDesde ?: '—') ?></strong></span>
        </div>
      </div>
    </div>

    <div class="col-lg-8 d-flex flex-column gap-4">
      <?php if ($actividad): ?>
      <!-- Actividad según el rol -->
      <div class="card p-3 p-md-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
          <div class="sgs-section-head mb-0"><i class="bi <?= $actividad['icono'] ?>"></i><h2><?= $e($actividad['titulo']) ?></h2></div>
          <?php if ($actividad['accion']): ?><a class="btn btn-win btn-sm" href="<?= $actividad['accion'][0] ?>"><i class="bi <?= $actividad['accion'][1] ?>"></i><?= $e($actividad['accion'][2]) ?></a><?php endif; ?>
        </div>
        <div class="row g-3">
          <?php foreach ($actividad['kpis'] as [$label, $valor, $cls, $sub]): ?>
          <div class="col-6 col-xl-3">
            <div class="sgs-kpi <?= $cls ?> p-3 h-100">
              <small class="sgs-kpi-label"><?= $e($label) ?></small>
              <h3 class="mb-0 sgs-kpi-value <?= is_numeric($valor) || str_ends_with((string)$valor, '%') || $valor === '—' ? '' : 'is-text' ?>"><?= $e($valor) ?></h3>
              <small class="sgs-kpi-sub"><?= $e($sub) ?></small>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
        <div class="sgs-activity-note"><i class="bi bi-info-circle"></i><span><?= $e($actividad['nota']) ?></span></div>
      </div>
      <?php endif; ?>

      <!-- Datos agrupados -->
      <div class="card p-3 p-md-4">
        <div class="row g-4">
          <?php foreach ($grupos as $i => [$titulo, $icono, $campos]): ?>
          <div class="<?= $i === 2 ? 'col-12' : 'col-md-6' ?>">
            <div class="sgs-section-head"><i class="bi <?= $icono ?>"></i><h2><?= $e($titulo) ?></h2></div>
            <div class="row g-0 column-gap-4">
              <?php foreach ($campos as $campo): [$label, $valor] = $campo; $tipo = $campo[2] ?? null; $valor = trim((string)$valor); ?>
              <div class="<?= $i === 2 ? 'col-sm-6 col-xl' : 'col-12' ?> <?= $i === 2 ? 'sgs-field-col' : '' ?>" style="<?= $i === 2 ? 'flex:1 1 30%;' : '' ?>">
                <div class="sgs-field">
                  <small><?= $e($label) ?></small>
                  <?php if ($valor === ''): ?>
                    <span class="is-empty">No registrado</span>
                  <?php elseif ($tipo === 'mailto'): ?>
                    <span><a href="mailto:<?= $e($valor) ?>"><?= $e($valor) ?></a></span>
                  <?php elseif ($tipo === 'tel'): ?>
                    <span><a href="tel:<?= $e(preg_replace('/[^0-9+]/', '', $valor)) ?>"><?= $e($valor) ?></a></span>
                  <?php else: ?>
                    <span><?= $e($valor) ?></span>
                  <?php endif; ?>
                </div>
              </div>
              <?php endforeach; ?>
            </div>
          </div>
          <?php endforeach; ?>
        </div>

        <?php if ($isSupervisor && ($zonas || $todasZonas)): ?>
        <div class="mt-4">
          <div class="sgs-section-head"><i class="bi bi-geo-alt"></i><h2>Zonas de trabajo</h2></div>
          <div class="sgs-zonas">
            <?php if ($todasZonas): ?><span class="sgs-chip sgs-chip--brand"><i class="bi bi-globe-americas"></i>Todas las zonas</span><?php endif; ?>
            <?php foreach ($zonas as $zona): ?><span class="sgs-chip sgs-chip--brand"><i class="bi bi-pin-map"></i><?= $e(mb_strtoupper($zona, 'UTF-8')) ?></span><?php endforeach; ?>
          </div>
        </div>
        <?php endif; ?>

        <div class="sgs-activity-note mt-4 pt-3 border-top"><i class="bi bi-shield-lock"></i><span>Estos datos son de consulta. Para corregir información personal, comunícate con el administrador del sistema. Tu foto la cambias con el botón de cámara. Tu contraseña la puedes cambiar abajo.</span></div>
      </div>
      
      <!-- Cambiar contraseña (cuenta propia) -->
      <div class="card p-3 p-md-4" id="cardPassword">
        <div class="sgs-section-head"><i class="bi bi-key"></i><h2>Cambiar contraseña</h2></div>
        <form id="formPassword" class="row g-3 align-items-end" novalidate autocomplete="off">
          <div class="col-md-4"><label class="form-label" for="pwActual">Contraseña actual</label><input class="form-control" type="password" id="pwActual" name="actual" autocomplete="current-password" required></div>
          <div class="col-md-4"><label class="form-label" for="pwNueva">Nueva contraseña</label><input class="form-control" type="password" id="pwNueva" name="nueva" autocomplete="new-password" required><div data-password-meter="pwNueva"></div></div>
          <div class="col-md-4"><label class="form-label" for="pwConfirma">Repite la nueva</label><input class="form-control" type="password" id="pwConfirma" autocomplete="new-password" required></div>
          <div class="col-md-8"><small class="text-muted">Mínimo 10 caracteres, con letras y números. Al cambiarla, la anterior deja de funcionar.</small></div>
          <div class="col-md-4"><button class="btn btn-win w-100" type="submit" id="btnPassword"><i class="bi bi-check2"></i>Actualizar contraseña</button></div>
          <div class="col-12"><div class="alert d-none mb-0" id="pwMsg" role="alert"></div></div>
        </form>
      </div>
      <?php $verClavePrograma = Auth::puedeVincularPhoenix($sessionUser) && !Auth::verComoActivo(); if ($verClavePrograma): ?>
      <!-- Clave para n8n (2026-12-23; antes en Consultar puertos): con ella n8n entrega las órdenes de Phoenix. js/clave_programa.js -->
      <div class="card p-3 p-md-4" id="cardClavePrograma">
        <div class="sgs-section-head"><i class="bi bi-key"></i><h2>Clave para n8n</h2></div>
        <p class="text-muted small mb-2">n8n la usa para entregar al sistema las órdenes de Phoenix. Al crearla se muestra una sola vez: cópiala y pégala en n8n. Crear otra o anularla deja sin efecto la anterior.</p>
        <span class="d-block small text-muted mb-3" id="clEstado" role="status">Revisando…</span>
        <div class="alert alert-warning py-2 px-3 small mb-3 d-none" id="clCaja">
          <strong>Copia tu clave y pégala en n8n.</strong> Solo se muestra ahora:
          <div class="d-flex gap-2 mt-2"><input class="form-control form-control-sm" id="clTexto" readonly aria-label="Clave para n8n">
            <button type="button" class="btn btn-outline-secondary btn-sm" id="clCopiar"><i class="bi bi-clipboard me-1"></i>Copiar</button></div>
        </div>
        <div class="d-flex flex-wrap gap-2">
          <button type="button" class="btn btn-outline-secondary" id="clGenerar"><i class="bi bi-key me-1"></i>Crear clave</button>
          <button type="button" class="btn btn-outline-danger d-none" id="clAnular"><i class="bi bi-x-circle me-1"></i>Anular clave</button>
        </div>
      </div>
      <?php endif; ?>
      <?php if (Auth::esCuentaPrincipal($profileUserId) && !Auth::verComoActivo()): ?>
      <!-- Respaldo de la base de datos (2026-11-01): solo el administrador general; api/respaldos.php -->
      <div class="card p-3 p-md-4" id="cardRespaldos">
        <div class="sgs-section-head"><i class="bi bi-database-down"></i><h2>Respaldo de la base de datos</h2></div>
        <p class="text-muted small mb-3">El sistema hace un respaldo automático cada 6 horas y conserva los de la última semana. Puede crear uno ahora y descargarlo. Se restaura en phpMyAdmin → Importar. Guárdelo en un lugar seguro: trae todos los datos del sistema.</p>
        <div class="mb-3"><button type="button" class="btn btn-win" id="btnCrearRespaldo"><i class="bi bi-plus-lg"></i>Crear respaldo ahora</button></div>
        <div class="table-responsive"><table class="table table-hover mb-0 align-middle sgs-tabla-tarjetas">
          <thead><tr><th>Fecha</th><th>Archivo</th><th class="text-end">Tamaño</th><th class="text-end">Descargar</th></tr></thead>
          <tbody id="respaldosBody"><tr><td colspan="4" class="text-center text-muted py-3">Cargando…</td></tr></tbody>
        </table></div>
      </div>
      <?php endif; ?>
      
    </div>
  </div>
</div>
</div>

<!-- Editor de foto: mover (arrastrar), zoom, girar; vista previa circular -->
<div class="modal fade" id="mFoto" tabindex="-1" aria-labelledby="mFotoTitulo" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="mFotoTitulo"><i class="bi bi-crop me-2"></i>Ajustar foto</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <div class="modal-body">
        <div class="sgs-crop-stage" id="cropStage"><canvas id="cropCanvas"></canvas><div class="sgs-crop-mask"></div></div>
        <div class="sgs-crop-tools">
          <button type="button" class="btn btn-outline-secondary" id="cropMenos" title="Alejar" aria-label="Alejar"><i class="bi bi-zoom-out"></i></button>
          <input type="range" class="form-range" id="cropZoom" min="1" max="4" step="0.01" value="1" aria-label="Zoom">
          <button type="button" class="btn btn-outline-secondary" id="cropMas" title="Acercar" aria-label="Acercar"><i class="bi bi-zoom-in"></i></button>
          <button type="button" class="btn btn-outline-secondary" id="cropGirar" title="Girar" aria-label="Girar 90 grados"><i class="bi bi-arrow-clockwise"></i></button>
        </div>
        <div class="sgs-crop-hint">Arrastra la imagen para encuadrarla. Acerca con el zoom, la rueda del mouse o con dos dedos.</div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary me-auto" id="cropOtra"><i class="bi bi-image me-1"></i>Otra imagen</button>
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
        <button type="button" class="btn btn-win" id="cropGuardar"><i class="bi bi-check2 me-1"></i>Guardar foto</button>
      </div>
    </div>
  </div>
</div>
<script src="03_FRONTEND/src/assets/js/mi_informacion.js?v=<?= rawurlencode(ASSET_VERSION) ?>"></script>
<?php if ($verClavePrograma): ?><script src="03_FRONTEND/src/assets/js/clave_programa.js?v=<?= rawurlencode(ASSET_VERSION) ?>"></script><?php endif; ?>

