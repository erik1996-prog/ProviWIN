<?php
// 02_BACKEND/src/controllers/UsuarioController.php - Traduce peticiones HTTP a llamadas del servicio y responde JSON.
// Flujo (guía, sección 8): Route (api/usuarios.php) -> Controller -> Service -> Repository -> BD

require_once BACKEND_PATH . '/services/UsuarioService.php';

final class UsuarioController
{
    /** Acciones que requieren administrar usuarios (PERM_USERS_MANAGE). */
    private const ADMIN = ['catalogos', 'detalle', 'guardar', 'estado', 'restablecer_password', 'desbloquear', 'perfil_guardar', 'perfil_permisos', 'perfil_eliminar'];
    /** Perfiles (2026-10-31): solo la cuenta principal (administrador general) los crea, edita y elimina. */
    private const PERFILES = ['perfil_guardar', 'perfil_permisos', 'perfil_eliminar'];
    /** De esas, las que también hace un líder con su equipo (PERM_USERS_TEAM, 2026-10-27; el servicio pone los límites). */
    private const EQUIPO = ['catalogos', 'detalle', 'guardar', 'estado', 'desbloquear']; // 2026-11-26: el líder desbloquea a su equipo
    // 2026-12-28: con «Activar y contraseñas» (PERM_USERS_TEAM_ACCESS) el líder también restablece la contraseña de los suyos y
    // los vuelve a activar ('estado'). Los perfiles los crea solo la cuenta principal (decisión del usuario).
    /** Ver la lista de personal: PERM_USERS_VIEW, PERM_STAFF_MANAGE o PERM_USERS_MANAGE (cada uno con su alcance). */
    private const CONSULTA = ['listar', 'ficha', 'zonas_propias'];
    /** Agregar y editar solo datos personales: PERM_STAFF_MANAGE (o PERM_USERS_MANAGE). */
    private const PERSONAL = ['guardar_personal'];
    /** Acciones disponibles para cualquier usuario con sesión. */
    private const PROPIAS = ['cambiar_password_propia', 'mi_foto', 'quitar_mi_foto'];
    private const ESCRITURA = ['guardar', 'guardar_personal', 'estado', 'restablecer_password', 'desbloquear', 'cambiar_password_propia', 'mi_foto', 'quitar_mi_foto', 'perfil_guardar', 'perfil_permisos', 'perfil_eliminar'];

    public function __construct(private UsuarioService $service, private array $user) {}

    public function handle(string $action): array
    {
        if (!in_array($action, array_merge(self::ADMIN, self::CONSULTA, self::PERSONAL, self::PROPIAS), true)) return $this->error(404, 'Acción no válida.');
        $admin = Auth::can(Auth::PERM_USERS_MANAGE, $this->user);
        $gestionaPersonal = $admin || Auth::can(Auth::PERM_STAFF_MANAGE, $this->user);
        if (in_array($action, self::CONSULTA, true) && !$gestionaPersonal && !Auth::can(Auth::PERM_USERS_VIEW, $this->user)) return $this->error(403, 'No tiene permiso para ver usuarios.');
        if (in_array($action, self::PERSONAL, true) && !$gestionaPersonal) return $this->error(403, 'No tiene permiso para agregar o editar personal.');
        if (in_array($action, self::ESCRITURA, true) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') return $this->error(405, 'Use POST para esta acción.');
        $lider = !$admin && Auth::can(Auth::PERM_USERS_TEAM, $this->user)
            && (in_array($action, self::EQUIPO, true) || ($action === 'restablecer_password' && Auth::can(Auth::PERM_USERS_TEAM_ACCESS, $this->user)));
        if (in_array($action, self::ADMIN, true) && !$admin && !$lider) return $this->error(403, 'Solo el administrador puede gestionar usuarios y roles.');
        if (in_array($action, self::PERFILES, true) && !Auth::esCuentaPrincipal((int)$this->user['id'])) return $this->error(403, 'Solo el administrador general crea y edita perfiles.');

        $in = $this->input();
        $actor = (int)$this->user['id'];
        // Cuenta protegida (2026-10-26, Auth::USUARIOS_PROTEGIDOS): solo su titular la ve en detalle o la modifica
        $objetivo = (int)($in['id'] ?? $_GET['id'] ?? 0);
        if (in_array($action, ['detalle', 'ficha', 'guardar', 'guardar_personal', 'estado', 'restablecer_password', 'desbloquear'], true)
            && $objetivo > 0 && $objetivo !== $actor && Auth::esProtegido($objetivo)) {
            win_log_error('audit_protected_account', 'Intento de acción sobre una cuenta protegida', ['actor_id' => $actor, 'target_id' => $objetivo, 'accion' => $action]);
            return $this->error(403, 'Esta cuenta está protegida: solo su titular puede verla o modificarla.');
        }
        try {
            switch ($action) {
                case 'catalogos':
                    return ['status' => 'success', 'data' => $this->service->catalogos($this->user)];
                case 'listar':
                    return ['status' => 'success'] + $this->service->listar($_GET, $this->user);
                case 'ficha':
                    return ['status' => 'success', 'data' => $this->service->detallePersonal((int)($_GET['id'] ?? 0), $this->user)];
                case 'zonas_propias':
                    // Zonas donde puede registrar personal: las suyas (partner) o todas (directo WIN).
                    $alcance = $this->service->alcance($this->user);
                    return ['status' => 'success', 'data' => ['zonas' => $alcance === null ? sgsOperationalDepartments() : ($alcance['zonas'] ?? sgsOperationalDepartments()),
                        'es_partner' => $alcance !== null, 'partners' => $alcance === null ? $this->service->partnersOperativos() : [],
                        'areas' => UsuarioValidator::AREAS]];
                case 'guardar_personal':
                    $id = (int)($in['id'] ?? 0);
                    $r = $this->service->guardarPersonal($in, $id, $this->user);
                    win_log_error('audit_staff_saved', ($r['nuevo'] ? 'Personal registrado (sin acceso): ' : 'Datos personales actualizados: ') . $r['nombre'], ['target_id' => $r['id'], 'actor_id' => $actor]);
                    return ['status' => 'success', 'message' => $r['nuevo'] ? "{$r['nombre']} quedó registrado. El administrador le dará acceso al sistema." : 'Datos actualizados.', 'data' => $r];
                case 'detalle':
                    $this->service->verificarEquipo((int)($_GET['id'] ?? 0), $this->user); // el líder, solo a su equipo
                    return ['status' => 'success', 'data' => $this->service->detalle((int)($_GET['id'] ?? 0))];
                case 'guardar':
                    $id = (int)($in['id'] ?? 0);
                    // 2026-10-26: si no lo crea la cuenta principal, el usuario queda "Por activar" hasta que ella lo active
                    // Líder (2026-10-27): con "Solo registrar sus datos" la persona queda sin acceso (p. ej. asistentes, analistas)
                    if ($lider && !empty($in['sin_acceso'])) {
                        $r = $this->service->guardarSinAcceso($in, $id, $this->user);
                        win_log_error('audit_staff_saved', 'Personal sin acceso registrado por un líder: ' . $r['nombre'], ['target_id' => $r['id'], 'actor_id' => $actor]);
                        return ['status' => 'success', 'message' => "{$r['nombre']} quedó registrado sin acceso al sistema.", 'data' => $r];
                    }
                    // Lo que registra un líder con su equipo entra de inmediato (2026-10-27, decisión del administrador)
                    $r = $this->service->guardar($in, $id, $actor, $lider || Auth::esCuentaPrincipal($actor), $lider ? $this->service->equipo($this->user) : null);
                    win_log_error('audit_user_saved', ($id ? 'Usuario actualizado' : 'Usuario creado') . ": {$r['usuario']}", ['target_id' => $r['id'], 'actor_id' => $actor, 'por_activar' => $r['por_activar']]);
                    if ($r['por_activar']) {
                        $this->service->avisarCuentaPrincipal('Usuario por activar', "{$this->user['nombre']} creó el usuario {$r['usuario']} ({$r['nombre']}). Actívelo en Usuarios y perfiles para que pueda ingresar.");
                        return ['status' => 'success', 'message' => "Usuario {$r['usuario']} registrado. Queda por activar: podrá ingresar cuando la cuenta principal lo active.", 'data' => $r];
                    }
                    return ['status' => 'success', 'message' => $id ? 'Usuario actualizado.' : "Usuario creado: {$r['usuario']}", 'data' => $r];
                case 'perfil_guardar':
                    $perfiles = new PerfilService(Database::getConnection());
                    $r = $perfiles->guardar($in, (int)($in['id'] ?? 0));
                    win_log_error('audit_profile_saved', ($r['nuevo'] ? 'Perfil creado: ' : 'Perfil actualizado: ') . $r['nombre'], ['target_id' => $r['id'], 'actor_id' => $actor]);
                    return ['status' => 'success', 'message' => $r['nuevo'] ? "Perfil {$r['nombre']} creado con los permisos de su tipo base. Ajústelos en Permisos." : 'Perfil actualizado.', 'data' => $r];
                case 'perfil_permisos':
                    (new PerfilService(Database::getConnection()))->guardarPermisos((int)($in['id'] ?? 0), (array)($in['permisos'] ?? []), $actor);
                    win_log_error('audit_profile_permissions', 'Permisos del perfil actualizados', ['target_id' => (int)($in['id'] ?? 0), 'actor_id' => $actor]);
                    return ['status' => 'success', 'message' => 'Permisos guardados. Valen para todos los usuarios de este perfil.'];
                case 'perfil_eliminar':
                    $nombre = (new PerfilService(Database::getConnection()))->eliminar((int)($in['id'] ?? 0));
                    win_log_error('audit_profile_deleted', "Perfil eliminado: {$nombre}", ['target_id' => (int)($in['id'] ?? 0), 'actor_id' => $actor]);
                    return ['status' => 'success', 'message' => "Perfil {$nombre} eliminado."];
                case 'estado':
                    $activo = !empty($in['activo']);
                    // 2026-12-28: el líder con «Activar y contraseñas» vuelve a activar a los suyos; a los nuevos «Por activar» los activa la cuenta principal
                    $reactiva = $lider && Auth::can(Auth::PERM_USERS_TEAM_ACCESS, $this->user);
                    if ($activo && !Auth::esCuentaPrincipal($actor) && !$reactiva) return $this->error(403, 'Solo la cuenta principal activa usuarios. Usted sí puede desactivarlos.');
                    $this->service->verificarEquipo((int)($in['id'] ?? 0), $this->user); // el líder da de baja solo a su equipo
                    if ($activo && $reactiva && $this->service->esPorActivar((int)($in['id'] ?? 0))) return $this->error(403, 'Es un usuario nuevo: lo activa la cuenta principal.');
                    $this->service->cambiarEstado((int)($in['id'] ?? 0), $activo, $actor);
                    win_log_error('audit_user_status', $activo ? 'Usuario activado' : 'Usuario desactivado', ['target_id' => (int)($in['id'] ?? 0), 'actor_id' => $actor]);
                    return ['status' => 'success', 'message' => $activo ? 'Usuario activado.' : 'Usuario desactivado.'];
                case 'restablecer_password':
                    $this->service->verificarEquipo((int)($in['id'] ?? 0), $this->user); // 2026-12-28: el líder, solo a su equipo
                    $temporal = $this->service->restablecerPassword((int)($in['id'] ?? 0), (string)($in['password'] ?? ''), !array_key_exists('pedir_cambio', $in) || !empty($in['pedir_cambio']));
                    win_log_error('audit_password_reset', $lider ? 'Contraseña restablecida por su líder' : 'Contraseña restablecida por el administrador', ['target_id' => (int)($in['id'] ?? 0), 'actor_id' => $actor]);
                    return ['status' => 'success', 'message' => 'Contraseña restablecida.', 'password' => empty($in['password']) ? $temporal : null];
                case 'desbloquear':
                    $this->service->verificarEquipo((int)($in['id'] ?? 0), $this->user); // el líder, solo a su equipo
                    Auth::unlockAccount((int)($in['id'] ?? 0));
                    win_log_error('audit_account_unlocked', 'Usuario desbloqueado por el administrador', ['target_id' => (int)($in['id'] ?? 0), 'actor_id' => $actor]);
                    return ['status' => 'success', 'message' => 'Usuario desbloqueado. Ya puede volver a ingresar.'];
                case 'cambiar_password_propia':
                    $this->service->cambiarPasswordPropia($actor, (string)($in['actual'] ?? ''), (string)($in['nueva'] ?? ''));
                    win_log_error('audit_password_changed', 'El usuario cambió su contraseña', ['actor_id' => $actor]);
                    return ['status' => 'success', 'message' => 'Tu contraseña se actualizó.'];
                case 'mi_foto':
                    $url = $this->service->cambiarFotoPropia($actor, $_FILES['foto'] ?? []);
                    $_SESSION['user_avatar'] = $url;
                    win_log_error('audit_avatar_changed', 'El usuario cambió su foto de perfil', ['actor_id' => $actor]);
                    return ['status' => 'success', 'message' => 'Tu foto de perfil se actualizó.', 'avatar_url' => $url];
                case 'quitar_mi_foto':
                    $this->service->quitarFotoPropia($actor);
                    $_SESSION['user_avatar'] = 'assets/img/default-avatar.png';
                    return ['status' => 'success', 'message' => 'Se quitó tu foto de perfil.'];
            }
        } catch (ValidationException $e) {
            return $this->error(422, $e->getMessage(), $e->field);
        }
        return $this->error(404, 'Acción no válida.');
    }

    private function input(): array
    {
        $raw = (string)file_get_contents('php://input');
        $json = $raw !== '' ? json_decode($raw, true) : null;
        return is_array($json) ? $json : $_POST;
    }

    private function error(int $code, string $message, ?string $field = null): array
    {
        http_response_code($code);
        return array_filter(['status' => 'error', 'message' => $message, 'field' => $field], static fn($v) => $v !== null);
    }
}
