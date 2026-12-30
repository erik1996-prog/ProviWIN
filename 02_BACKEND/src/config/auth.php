<?php
require_once __DIR__ . '/territorial.php';
// config/auth.php - Sistema de Autenticación y Autorización por Roles (RBAC)

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/database.php';


class Auth {
    // Roles permitidos en el sistema
    public const ROLE_ADMINISTRADOR = 'Administrador';
    public const ROLE_GERENTE = 'Gerente';
    public const ROLE_COORDINADOR = 'Coordinador';
    public const ROLE_SUPERVISOR = 'Supervisor';
    /** Jefe de operaciones de un partner (2026-10-12, reemplaza al rol "Partner"): solo consulta lo de su partner. */
    public const ROLE_JEFE_OPERACIONES = 'Jefe de operaciones';

    // Capacidades funcionales. Los roles definen el punto de partida y las
    // reglas territoriales/propiedad completan la autorización de cada registro.
    public const PERM_SUPERVISION_VIEW_ALL = 'supervision.view_all';
    public const PERM_SUPERVISION_VIEW = 'supervision.view';
    public const PERM_SUPERVISION_CREATE = 'supervision.create';
    public const PERM_SUPERVISION_ASSIGN = 'supervision.assign';
    public const PERM_SUPERVISION_DELETE = 'supervision.delete';
    public const PERM_SUPERVISION_IMPORT = 'supervision.import';
    public const PERM_OBSERVATION_REVIEW = 'observation.review';
    public const PERM_OBSERVATION_VIEW = 'observation.view';
    /** Responder observaciones y checklists de su partner (levantamiento con fotos). Por defecto: supervisor del partner. */
    public const PERM_OBSERVATION_RESPOND = 'observation.respond';
    public const PERM_SUPERVISION_FILTERS = 'supervision.filters';
    public const PERM_SUPERVISION_FILTER_DATE = 'supervision.filter.date';
    public const PERM_SUPERVISION_FILTER_STATUS = 'supervision.filter.status';
    public const PERM_SUPERVISION_FILTER_COLUMNS = 'supervision.filter.columns';
    public const PERM_OBSERVATION_FILTER_DATE = 'observation.filter.date';
    public const PERM_OBSERVATION_FILTER_ADVANCED = 'observation.filter.advanced';
    public const PERM_SUPERVISION_MAP = 'supervision.map';
    public const PERM_FORM_FINDINGS = 'supervision.form.findings';
    public const PERM_FORM_CHECKLIST = 'supervision.form.checklist';
    /** Ver la lista de usuarios (solo consulta). Directo WIN: todos; partner: su partner y sus zonas. */
    public const PERM_USERS_VIEW = 'users.view';
    /** Agregar y editar solo datos personales del personal (sin usuario, contraseña, rol, ni activar/desactivar). */
    public const PERM_STAFF_MANAGE = 'users.staff';
    public const PERM_USERS_TEAM = 'users.team'; // 2026-10-27: el líder registra y da de baja a su equipo (hacia abajo)
    public const PERM_USERS_TEAM_ACCESS = 'users.team.access'; // 2026-12-28: el líder vuelve a activar y restablece la contraseña de los suyos
    public const PERM_USERS_VER_COMO = 'users.ver_como'; // 2026-12-28: el líder ve el sistema como uno de su equipo (solo mirar)
    public const PERM_USERS_MANAGE = 'users.manage';
    public const PERM_DASHBOARD_VIEW = 'dashboard.view';
    public const PERM_SYSTEM_MANAGE = 'system.manage';
    public const PERM_ATTENDANCE_SELF = 'attendance.self';
    public const PERM_TIMELINE_VIEW = 'timeline.view';
    // Módulos con ver / editar / eliminar (2026-10-23). El supervisor de partner no entra a estos módulos aunque su rol
    // los tenga: además del permiso se exige personal administrativo o directo (Auth::esPersonalWin).
    public const PERM_PARTNERS_DASHBOARD = 'dashboard.partners';
    public const PERM_PENDIENTES_VIEW = 'pendientes.view';
    /** Matriz de asistencia mensual (2026-10-28): ver y corregir celdas. */
    public const PERM_ASISTENCIA_MATRIZ_VIEW = 'asistencia_matriz.view';
    public const PERM_ASISTENCIA_MATRIZ_EDIT = 'asistencia_matriz.edit';
    public const PERM_CLIMA_VIEW = 'clima.view';
    public const PERM_CLIMA_EDIT = 'clima.edit';
    public const PERM_CLIMA_DELETE = 'clima.delete';
    public const PERM_EXAMENES_VIEW = 'examenes.view';
    public const PERM_EXAMENES_EDIT = 'examenes.edit';
    public const PERM_EXAMENES_DELETE = 'examenes.delete';
    public const PERM_TURNOS_MONITOR = 'turnos.monitor';         // 2026-11-10: antes fijo por tipo de usuario
    // 2026-11-11: acciones que antes eran solo del Administrador (o del personal administrativo)
    public const PERM_TURNOS_REOPEN = 'turnos.reopen';
    public const PERM_SUPERVISION_CORRECT = 'supervision.correct';
    public const PERM_RESCATES_MANAGE = 'rescates.manage';
    public const PERM_SUPERVISION_FILTER_PEOPLE = 'supervision.filter_people';
    public const PERM_OBSERVATION_MANAGE = 'observation.manage';
    public const PERM_CLIMA_TEAMS = 'clima.teams';
    public const PERM_CUADRILLAS_MERGE = 'cuadrillas.merge'; // 2026-11-11: unir duplicados T1/T2 y pasar un T1 a T2
    public const PERM_ORDENES_CERCANAS = 'ordenes.cercanas';     // 2026-11-10: antes fijo por tipo de usuario
    public const PERM_VALIDAR_CTO = 'cto.validar';             // 2026-12-23: validar una CTO con el bot de Telegram (por n8n)
    public const PERM_VINCULOS = 'vinculos.laptop';            // 2026-11-21; desde 2026-12-23: estado de Phoenix y clave para n8n
    public const PERM_EXAMENES_PURGE = 'examenes.purge'; // borrar exámenes de prueba (2026-11-05): solo perfiles administradores, salvo que se marque
    public const PERM_CUADRILLAS_VIEW = 'cuadrillas.view';
    public const PERM_CUADRILLAS_EDIT = 'cuadrillas.edit';
    public const PERM_CUADRILLAS_IMPORT = 'cuadrillas.import';
    public const PERM_CUADRILLAS_DELETE = 'cuadrillas.delete';
    public const PERM_CUADRILLAS_CREATE_T2 = 'cuadrillas.create_t2'; // agregar técnicos de apoyo (2026-11-04); el T1 va con cuadrillas.import
    public const PERM_VACACIONES_VIEW = 'vacaciones.view';       // Vacaciones y licencias (2026-11-04)
    public const PERM_VACACIONES_REQUEST = 'vacaciones.request';
    public const PERM_VACACIONES_APPROVE = 'vacaciones.approve';
    public const PERM_PARTNERS_VIEW = 'partners.view';
    public const PERM_PARTNERS_EDIT = 'partners.edit';
    public const PERM_PARTNERS_DELETE = 'partners.delete';
    public const PERM_OBSERVATION_DELETE = 'observation.delete';
    public const PERM_OBSERVATION_VOID = 'observation.void';
    // 2026-12-03 (pedido del usuario): poderes de líder técnico sobre observaciones. El supervisor no los tiene; el administrador sí (automático).
    public const PERM_OBSERVATION_REOPEN = 'observation.reopen';   // reabrir una observación penalizada (nuevo plazo para regularizar)
    public const PERM_OBSERVATION_PENALTY = 'observation.penalty'; // quitar la penalización (pasar a No penalizado)
    public const PERM_OBSERVATION_EXTEND = 'observation.extend';   // ampliar el plazo, incluso vencido o más de 72 h     // 2026-11-25: anular observaciones y penalidades (desaparecen de su bandeja)
    public const PERM_OBSERVATION_EVALUATE = 'observation.evaluate'; // 2026-12-28: evaluar levantamientos de otros (antes bastaba ser de tipo Gerente o Coordinador)
    // 2026-12-24: Casos de visita técnica (propuesta del equipo VT; por ahora solo Lima). Cada trabajador ve lo que registró o
    // tiene a su cargo; quien tiene «Ver de todos» (líderes) ve según su alcance (todo el país o sus zonas).
    public const PERM_CASOS_VT_VIEW = 'casos_vt.view';
    public const PERM_CASOS_VT_TODOS = 'casos_vt.todos';           // líder técnico
    public const PERM_CASOS_VT_SOLICITUD = 'casos_vt.solicitud';   // Back Office
    public const PERM_CASOS_VT_GESTIONAR = 'casos_vt.gestionar';   // supervisor de escritorio y líder técnico
    public const PERM_CASOS_VT_ATENDER = 'casos_vt.atender';       // supervisor de campo
    public const PERM_CASOS_VT_MAPA = 'casos_vt.mapa';             // 2026-12-28: mapa de supervisores (escritorio)
    public const PERM_CASOS_VT_BANDEJA = 'casos_vt.bandeja';       // 2026-12-28: el líder elige quién recibe Back Office
    public const PERM_CASOS_VT_POSTVENTA = 'casos_vt.postventa';   // 2026-12-29: perfil «Vista Post venta» (solo mira los de Post venta)
    public const PERM_CASOS_VT_DELETE = 'casos_vt.delete';         // 2026-12-30: borrar casos mal registrados (líder técnico y escritorio)

    /** Orden de los roles (2026-10-27): un líder solo asigna roles por debajo del suyo. */
    public const NIVEL_ROL = ['Administrador' => 5, 'Gerente' => 4, 'Coordinador' => 3, 'Jefe de operaciones' => 2, 'Supervisor' => 1];
    /** Nombre que se muestra de cada rol (2026-10-27): por lo que hace, para no repetir los cargos. El valor guardado no cambia. */
    public const ETIQUETAS_ROL = ['Coordinador' => 'Gestión', 'Gerente' => 'Consulta', 'Jefe de operaciones' => 'Partner'];

    public static function nivelRol(string $rol): int { return self::NIVEL_ROL[$rol] ?? 0; }
    public static function etiquetaRol(string $rol): string { return self::ETIQUETAS_ROL[$rol] ?? $rol; }

    private const ROLE_PERMISSIONS = [
        self::ROLE_ADMINISTRADOR => [
            self::PERM_SUPERVISION_VIEW, self::PERM_SUPERVISION_VIEW_ALL, self::PERM_SUPERVISION_ASSIGN,
            self::PERM_SUPERVISION_DELETE, self::PERM_SUPERVISION_IMPORT,
            self::PERM_OBSERVATION_VIEW, self::PERM_OBSERVATION_REVIEW, self::PERM_USERS_VIEW,
            self::PERM_USERS_MANAGE, self::PERM_DASHBOARD_VIEW,
            self::PERM_SYSTEM_MANAGE, self::PERM_SUPERVISION_FILTERS,
            self::PERM_SUPERVISION_MAP, self::PERM_FORM_FINDINGS,
            self::PERM_FORM_CHECKLIST, self::PERM_STAFF_MANAGE,
            self::PERM_TIMELINE_VIEW,
            self::PERM_SUPERVISION_FILTER_DATE, self::PERM_SUPERVISION_FILTER_STATUS, self::PERM_SUPERVISION_FILTER_COLUMNS,
            self::PERM_OBSERVATION_FILTER_DATE, self::PERM_OBSERVATION_FILTER_ADVANCED,
            self::PERM_PARTNERS_DASHBOARD, self::PERM_PENDIENTES_VIEW, self::PERM_CLIMA_VIEW, self::PERM_CLIMA_DELETE,
            self::PERM_ASISTENCIA_MATRIZ_VIEW, self::PERM_ASISTENCIA_MATRIZ_EDIT,
            self::PERM_EXAMENES_VIEW, self::PERM_EXAMENES_EDIT, self::PERM_EXAMENES_DELETE,
            self::PERM_CUADRILLAS_VIEW, self::PERM_CUADRILLAS_EDIT, self::PERM_CUADRILLAS_IMPORT, self::PERM_CUADRILLAS_DELETE, self::PERM_CUADRILLAS_CREATE_T2,
            self::PERM_VACACIONES_VIEW, self::PERM_VACACIONES_APPROVE,
            self::PERM_PARTNERS_VIEW, self::PERM_PARTNERS_EDIT, self::PERM_PARTNERS_DELETE, self::PERM_OBSERVATION_DELETE, self::PERM_OBSERVATION_VOID,
            self::PERM_TURNOS_MONITOR, self::PERM_ORDENES_CERCANAS, self::PERM_VALIDAR_CTO,
        ],
        self::ROLE_GERENTE => [
            self::PERM_SUPERVISION_VIEW, self::PERM_SUPERVISION_VIEW_ALL,
            self::PERM_OBSERVATION_VIEW, self::PERM_OBSERVATION_EVALUATE, self::PERM_USERS_VIEW,
            self::PERM_DASHBOARD_VIEW, self::PERM_SUPERVISION_FILTERS,
            self::PERM_SUPERVISION_FILTER_DATE, self::PERM_SUPERVISION_FILTER_STATUS, self::PERM_SUPERVISION_FILTER_COLUMNS,
            self::PERM_OBSERVATION_FILTER_DATE, self::PERM_OBSERVATION_FILTER_ADVANCED,
            self::PERM_PARTNERS_DASHBOARD, self::PERM_PENDIENTES_VIEW, self::PERM_CLIMA_VIEW, self::PERM_ASISTENCIA_MATRIZ_VIEW,
            self::PERM_EXAMENES_VIEW, self::PERM_EXAMENES_EDIT, self::PERM_EXAMENES_DELETE,
            self::PERM_CUADRILLAS_VIEW, self::PERM_CUADRILLAS_EDIT, self::PERM_CUADRILLAS_IMPORT, self::PERM_CUADRILLAS_DELETE, self::PERM_CUADRILLAS_CREATE_T2,
            self::PERM_VACACIONES_VIEW, self::PERM_VACACIONES_APPROVE,
            self::PERM_TURNOS_MONITOR, self::PERM_ORDENES_CERCANAS, self::PERM_SUPERVISION_FILTER_PEOPLE, self::PERM_CLIMA_TEAMS,
        ],
        self::ROLE_COORDINADOR => [
            self::PERM_SUPERVISION_VIEW, self::PERM_SUPERVISION_VIEW_ALL,
            self::PERM_OBSERVATION_VIEW, self::PERM_OBSERVATION_REVIEW, self::PERM_OBSERVATION_EVALUATE,
            self::PERM_USERS_VIEW, self::PERM_DASHBOARD_VIEW,
            self::PERM_SUPERVISION_FILTERS, self::PERM_SUPERVISION_MAP,
            self::PERM_TIMELINE_VIEW,
            self::PERM_SUPERVISION_FILTER_DATE, self::PERM_SUPERVISION_FILTER_STATUS, self::PERM_SUPERVISION_FILTER_COLUMNS,
            self::PERM_OBSERVATION_FILTER_DATE, self::PERM_OBSERVATION_FILTER_ADVANCED,
            self::PERM_PARTNERS_DASHBOARD, self::PERM_PENDIENTES_VIEW, self::PERM_CLIMA_VIEW, self::PERM_ASISTENCIA_MATRIZ_VIEW,
            self::PERM_EXAMENES_VIEW, self::PERM_EXAMENES_EDIT, self::PERM_EXAMENES_DELETE,
            self::PERM_CUADRILLAS_VIEW, self::PERM_CUADRILLAS_EDIT, self::PERM_CUADRILLAS_IMPORT, self::PERM_CUADRILLAS_DELETE, self::PERM_CUADRILLAS_CREATE_T2,
            self::PERM_VACACIONES_VIEW, self::PERM_VACACIONES_APPROVE,
            self::PERM_USERS_TEAM, // 2026-10-27: el líder (Gestión) registra a sus supervisores de su zona y área
            self::PERM_TURNOS_MONITOR, self::PERM_ORDENES_CERCANAS, self::PERM_SUPERVISION_FILTER_PEOPLE, self::PERM_CLIMA_TEAMS,
        ],
        self::ROLE_SUPERVISOR => [
            self::PERM_SUPERVISION_VIEW, self::PERM_SUPERVISION_CREATE,
            self::PERM_SUPERVISION_ASSIGN, self::PERM_OBSERVATION_VIEW, self::PERM_OBSERVATION_RESPOND,
            self::PERM_ATTENDANCE_SELF, self::PERM_SUPERVISION_FILTERS, self::PERM_ORDENES_CERCANAS,
            self::PERM_SUPERVISION_MAP, self::PERM_FORM_FINDINGS,
            self::PERM_FORM_CHECKLIST,
            self::PERM_SUPERVISION_FILTER_DATE, self::PERM_SUPERVISION_FILTER_STATUS,
            self::PERM_SUPERVISION_FILTER_COLUMNS, self::PERM_OBSERVATION_FILTER_DATE,
            self::PERM_PENDIENTES_VIEW, self::PERM_CLIMA_VIEW, self::PERM_CLIMA_EDIT,
            self::PERM_EXAMENES_VIEW, self::PERM_EXAMENES_EDIT, self::PERM_EXAMENES_DELETE,
            self::PERM_CUADRILLAS_VIEW, self::PERM_CUADRILLAS_EDIT, self::PERM_CUADRILLAS_CREATE_T2,
            self::PERM_VACACIONES_VIEW, self::PERM_VACACIONES_REQUEST, self::PERM_OBSERVATION_VOID,
        ],
        self::ROLE_JEFE_OPERACIONES => [self::PERM_SUPERVISION_VIEW, self::PERM_OBSERVATION_VIEW, self::PERM_OBSERVATION_FILTER_DATE, self::PERM_USERS_VIEW],
    ];

    /** Permisos del perfil de cada usuario leído en esta petición: [id => [permiso => true]] o null (aún sin perfiles). */
    private static array $permisosPerfil = [];

    /** Acciones de campo (2026-11-01): un perfil administrador no las tiene aunque tenga acceso total (no registra supervisiones,
     *  ni su turno, ni avisa lluvias, ni responde observaciones como partner). Se dan marcándolas en otros perfiles. */
    public const PERMISOS_DE_CAMPO = [self::PERM_SUPERVISION_CREATE, self::PERM_ATTENDANCE_SELF, self::PERM_CLIMA_EDIT, self::PERM_OBSERVATION_RESPOND,
        self::PERM_VACACIONES_REQUEST, self::PERM_CASOS_VT_ATENDER]; // 2026-12-24: el administrador no sale como supervisor de campo

    /** Permisos que un perfil administrador NO tiene por defecto (2026-11-21): solo si se marcan en su perfil. La clave para n8n
     *  entrega al sistema las órdenes de Phoenix con la cuenta de esa persona: se da a propósito. */
    public const PERMISOS_EXPLICITOS = [self::PERM_VINCULOS,
        self::PERM_USERS_VER_COMO]; // 2026-12-28: «Ver como» es de la cuenta principal (sin marcar) y del líder al que se lo marquen

    /**
     * Perfiles (2026-10-31): los permisos salen del perfil del usuario (sin perfil: el perfil base de su rol). Desde
     * 2026-11-01 no hay reservados: todos se dan por perfil, y un perfil administrador tiene todos (menos los de campo)
     * aunque no estén marcados. Sin sesión (id 0) valen los de partida del rol.
     */
    public static function can(string $permission, ?array $user = null): bool {
        $role = (string)($user['rol'] ?? ($_SESSION['user_rol'] ?? ''));
        $allowed = in_array($permission, self::ROLE_PERMISSIONS[$role] ?? [], true);
        $userId = (int)($user['id'] ?? ($_SESSION['user_id'] ?? 0));
        if ($userId < 1 || !isset(self::permissionCatalog()[$permission])) return $allowed;
        if (!array_key_exists($userId, self::$permisosPerfil)) {
            try {
                $st = Database::getConnection()->prepare('SELECT p.rol_base, pp.permiso FROM usuarios u
                    JOIN perfiles p ON p.id = COALESCE(u.perfil_id, (SELECT b.id FROM perfiles b WHERE b.rol_base = u.rol ORDER BY b.id LIMIT 1))
                    LEFT JOIN perfil_permisos pp ON pp.perfil_id = p.id WHERE u.id = :id');
                $st->execute([':id' => $userId]);
                $filas = $st->fetchAll();
                self::$permisosPerfil[$userId] = ['admin' => ($filas[0]['rol_base'] ?? '') === self::ROLE_ADMINISTRADOR,
                    'permisos' => array_fill_keys(array_filter(array_column($filas, 'permiso')), true)];
            } catch (Throwable $error) {
                self::$permisosPerfil[$userId] = null; // migración pendiente: se conservan los permisos del rol
            }
        }
        $perfil = self::$permisosPerfil[$userId];
        $tiene = $perfil === null ? $allowed
            : ($perfil['admin'] && !in_array($permission, self::PERMISOS_EXPLICITOS, true) ? !in_array($permission, self::PERMISOS_DE_CAMPO, true) : isset($perfil['permisos'][$permission]));
        // 2026-10-26: sin "Ver" de la pantalla no hay editar, eliminar ni opciones en ella (aunque hubiera quedado marcado)
        if ($tiene && ($requerido = self::permisoRequerido($permission)) !== null) return self::can($requerido, $user);
        return $tiene;
    }

    /** Permiso "Ver" de la pantalla a la que pertenece $permission (null si es el propio Ver o no depende de uno). */
    public static function permisoRequerido(string $permission): ?string {
        static $ver = null;
        if ($ver === null) {
            $ver = [];
            foreach (self::permissionCatalog() as $clave => $d) if (($d['action'] ?? '') === 'ver') $ver[$d['group']] = $clave;
        }
        $d = self::permissionCatalog()[$permission] ?? null;
        if (!$d || ($d['action'] ?? '') === 'ver') return null;
        // 'requiere' => false (2026-11-11): la acción sale en más de una pantalla y no depende del "Ver" de ninguna.
        if (array_key_exists('requiere', $d)) return $d['requiere'] ?: null;
        return $ver[$d['group']] ?? null;
    }

    /** Quita de una lista los permisos cuya pantalla no se puede ver (al guardar los permisos de un perfil). */
    public static function conDependencias(array $permisos): array {
        // 2026-12-28: se repite hasta que no cambie (una acción puede pedir otra que pide el "Ver": Activar y contraseñas → Su equipo → Ver)
        do {
            $antes = count($permisos);
            $permisos = array_values(array_filter($permisos, static fn($p) => ($r = self::permisoRequerido((string)$p)) === null || in_array($r, $permisos, true)));
        } while (count($permisos) !== $antes);
        return $permisos;
    }

    public static function permissionCatalog(): array {
        static $catalogo = null;
        return $catalogo ??= [
            self::PERM_SUPERVISION_VIEW => ['group'=>'Supervisiones','label'=>'Ver el módulo de supervisiones','action'=>'ver'],
            self::PERM_SUPERVISION_VIEW_ALL => ['boton'=>'Ver de todos','group'=>'Supervisiones','label'=>'Global: ver registros de todos los usuarios'],
            self::PERM_SUPERVISION_CREATE => ['boton'=>'Registrar','group'=>'Supervisiones','label'=>'Editar: registrar y completar supervisiones','action'=>'editar'],
            self::PERM_SUPERVISION_ASSIGN => ['boton'=>'Asignar pendientes','group'=>'Supervisiones','label'=>'Asignar pendientes a responsables','action'=>'editar'],
            self::PERM_SUPERVISION_FILTERS => ['boton'=>'Filtros','group'=>'Supervisiones','label'=>'Usar filtros y configuración de columnas'],
            self::PERM_SUPERVISION_FILTER_DATE => ['boton'=>'Fechas','group'=>'Supervisiones','label'=>'Rango de fechas'],
            self::PERM_SUPERVISION_FILTER_STATUS => ['boton'=>'Estados','group'=>'Supervisiones','label'=>'Estados de supervisión'],
            self::PERM_SUPERVISION_FILTER_COLUMNS => ['boton'=>'Columnas','group'=>'Supervisiones','label'=>'Columnas visibles'],
            self::PERM_SUPERVISION_MAP => ['boton'=>'Mapa y rutas','group'=>'Supervisiones','label'=>'Ver mapa y rutas de pendientes'],
            self::PERM_FORM_FINDINGS => ['boton'=>'Hallazgos','group'=>'Supervisiones','label'=>'Abrir formulario de hallazgos'],
            self::PERM_FORM_CHECKLIST => ['boton'=>'Checklist','group'=>'Supervisiones','label'=>'Abrir checklist técnico'],
            self::PERM_OBSERVATION_VIEW => ['group'=>'Observaciones','label'=>'Ver observaciones','action'=>'ver'],
            self::PERM_OBSERVATION_RESPOND => ['boton'=>'Responder','group'=>'Observaciones','label'=>'Responder observaciones del partner (levantamiento con fotos)','action'=>'editar'],
            self::PERM_OBSERVATION_FILTER_DATE => ['boton'=>'Fechas','group'=>'Observaciones','label'=>'Rango de fechas'],
            self::PERM_OBSERVATION_FILTER_ADVANCED => ['boton'=>'Filtros','group'=>'Observaciones','label'=>'Partner, técnico, zona y estado'],
            self::PERM_OBSERVATION_REVIEW => ['group'=>'Control y recurrencia','label'=>'Ver Control y recurrencia: observaciones repetidas por técnico, partner y zona','action'=>'ver'],
            self::PERM_OBSERVATION_DELETE => ['group'=>'Observaciones','label'=>'Eliminar observaciones y penalidades (definitivo), ver las anuladas y restaurarlas','action'=>'eliminar'],
            self::PERM_OBSERVATION_VOID => ['boton'=>'Anular','group'=>'Observaciones','label'=>'Anular observaciones y penalidades de su bandeja: desaparecen para él y el partner (solo personal de WIN)','action'=>'editar'],
            self::PERM_OBSERVATION_REOPEN => ['boton'=>'Reabrir','group'=>'Observaciones','label'=>'Reabrir una observación penalizada para dar un nuevo plazo de regularización (líder técnico; el supervisor no)','action'=>'editar'],
            self::PERM_OBSERVATION_PENALTY => ['boton'=>'Quitar penalización','group'=>'Observaciones','label'=>'Cambiar una observación penalizada a No penalizado (líder técnico; el supervisor no)','action'=>'editar'],
            self::PERM_OBSERVATION_EXTEND => ['boton'=>'Ampliar plazo','group'=>'Observaciones','label'=>'Ampliar el plazo de regularización, incluso vencido o más de 72 h (líderes y administrador)','action'=>'editar'],
            self::PERM_OBSERVATION_EVALUATE => ['boton'=>'Evaluar de otros','group'=>'Observaciones','label'=>'Aprobar o rechazar el levantamiento del partner en observaciones que no son suyas (líderes)','action'=>'editar'],
            self::PERM_USERS_VIEW => ['group'=>'Usuarios y perfiles','label'=>'Ver usuarios (solo consulta; el partner ve solo a su partner y sus zonas)','action'=>'ver'],
            self::PERM_STAFF_MANAGE => ['boton'=>'Datos personales','group'=>'Usuarios y perfiles','label'=>'Agregar y editar personal (solo datos personales; sin acceso, rol ni activar)','action'=>'editar'],
            self::PERM_USERS_TEAM => ['boton'=>'Su equipo','group'=>'Usuarios y perfiles','label'=>'Registrar, editar, desbloquear y dar de baja a sus supervisores (directos o de partner; sus zonas, su área y sus permisos)','action'=>'editar'],
            self::PERM_USERS_TEAM_ACCESS => ['boton'=>'Activar y contraseñas','group'=>'Usuarios y perfiles','label'=>'Volver a activar y restablecer la contraseña de su equipo (a los nuevos «Por activar» los activa la cuenta principal)','action'=>'editar','requiere'=>self::PERM_USERS_TEAM],
            self::PERM_USERS_VER_COMO => ['boton'=>'Ver como su equipo','group'=>'Usuarios y perfiles','label'=>'Ver el sistema como uno de su equipo, solo para mirar: no se guarda nada y queda registrado. Nunca como administradores, gerentes ni otros líderes','requiere'=>self::PERM_USERS_TEAM], // sin 'action' => 'ver': si no, pasaría a ser el «Ver» de Usuarios
            self::PERM_DASHBOARD_VIEW => ['group'=>'Dashboard de supervisiones','label'=>'Ver Dashboard de supervisiones','action'=>'ver'],
            self::PERM_PARTNERS_DASHBOARD => ['group'=>'Dashboard de partners','label'=>'Ver Dashboard de partners','action'=>'ver'],
            self::PERM_PENDIENTES_VIEW => ['group'=>'Pendientes y rescates','label'=>'Ver Pendientes y rescates','action'=>'ver'],
            self::PERM_ASISTENCIA_MATRIZ_VIEW => ['group'=>'Matriz de asistencia','label'=>'Ver la matriz de asistencia mensual','action'=>'ver'],
            self::PERM_ASISTENCIA_MATRIZ_EDIT => ['group'=>'Matriz de asistencia','label'=>'Editar: corregir el código de un día','action'=>'editar'],
            self::PERM_CLIMA_VIEW => ['group'=>'Clima','label'=>'Ver: indicador de clima y lluvias','action'=>'ver'],
            self::PERM_CLIMA_DELETE => ['group'=>'Clima','label'=>'Eliminar registros de lluvia','action'=>'eliminar'],
            self::PERM_EXAMENES_VIEW => ['group'=>'Exámenes','label'=>'Ver: resultados y links de examen','action'=>'ver'],
            self::PERM_EXAMENES_DELETE => ['boton'=>'Cerrar links','group'=>'Exámenes','requiere'=>false,'label'=>'Cerrar links de examen, desde Exámenes o desde Técnicos y cuadrillas (sirve con cualquiera de las dos)','action'=>'eliminar'],
            self::PERM_EXAMENES_PURGE => ['boton'=>'Borrar exámenes','group'=>'Exámenes','label'=>'Eliminar: borrar exámenes y sus resultados (por ejemplo, los de prueba)','action'=>'eliminar'],
            self::PERM_CUADRILLAS_VIEW => ['group'=>'Técnicos y cuadrillas','label'=>'Ver: técnicos, cuadrillas y vencimientos','action'=>'ver'],
            self::PERM_CUADRILLAS_EDIT => ['group'=>'Técnicos y cuadrillas','label'=>'Editar: cuadrillas y fechas de vencimiento','action'=>'editar'],
            self::PERM_CUADRILLAS_IMPORT => ['boton'=>'Cargar Excel y agregar T1','group'=>'Técnicos y cuadrillas','label'=>'Cargar y descargar técnicos líderes (Excel) y agregar un técnico líder (T1)','action'=>'editar'],
            // 2026-11-08: cada acción va en la pantalla donde se hace, no en la del indicador: quien la registra no necesita ver el indicador.
            self::PERM_CUADRILLAS_MERGE => ['boton'=>'Unir y cambiar T1/T2','group'=>'Técnicos y cuadrillas','label'=>'Unir a una persona registrada dos veces (como T1 y como T2) y pasar un técnico líder a técnico de apoyo','action'=>'eliminar'],
            self::PERM_EXAMENES_EDIT => ['boton'=>'Generar links de examen','group'=>'Técnicos y cuadrillas','label'=>'Generar links de examen (no necesita ver los resultados de Exámenes)','action'=>'editar'],
            self::PERM_CUADRILLAS_CREATE_T2 => ['boton'=>'Agregar T2','group'=>'Técnicos y cuadrillas','label'=>'Agregar técnicos de apoyo (T2) (con zona propia, solo en su zona)','action'=>'editar'],
            self::PERM_VACACIONES_VIEW => ['group'=>'Vacaciones y licencias','label'=>'Ver: vacaciones, descansos médicos y licencias','action'=>'ver'],
            self::PERM_VACACIONES_REQUEST => ['boton'=>'Solicitar','group'=>'Vacaciones y licencias','label'=>'Solicitar sus vacaciones, descansos médicos y licencias (supervisor directo)','action'=>'editar'],
            self::PERM_VACACIONES_APPROVE => ['boton'=>'Aprobar','group'=>'Vacaciones y licencias','label'=>'Aprobar, rechazar o anular las de los supervisores (con "Sus zonas a cargo", solo las de sus zonas)','action'=>'editar'],
            self::PERM_CUADRILLAS_DELETE => ['group'=>'Técnicos y cuadrillas','label'=>'Eliminar cuadrillas y técnicos de apoyo (T2); si ya tienen supervisiones o exámenes quedan Inhabilitados','action'=>'eliminar'],
            self::PERM_PARTNERS_VIEW => ['group'=>'Partners','label'=>'Ver partners','action'=>'ver'],
            self::PERM_PARTNERS_EDIT => ['group'=>'Partners','label'=>'Editar: crear, renombrar, activar y desactivar partners','action'=>'editar'],
            self::PERM_PARTNERS_DELETE => ['group'=>'Partners','label'=>'Eliminar partners (solo sin historial)','action'=>'eliminar'],
            self::PERM_TIMELINE_VIEW => ['group'=>'Línea de tiempo','label'=>'Ver línea de tiempo','action'=>'ver'],
            self::PERM_ATTENDANCE_SELF => ['boton'=>'Registrar turno','group'=>'Mi turno','label'=>'Registrar el propio turno','action'=>'editar'],
            self::PERM_CLIMA_EDIT => ['boton'=>'Avisar y cerrar lluvias','group'=>'Registro de lluvias','requiere'=>self::PERM_ATTENDANCE_SELF,'label'=>'Avisar y cerrar lluvias de su zona desde Mi turno, con el turno iniciado (no necesita ver el indicador Clima)','action'=>'editar'],
            self::PERM_TURNOS_MONITOR => ['group'=>'Monitor de turnos','label'=>'Ver el Monitor de turnos: estado de los turnos del personal directo en tiempo real','action'=>'ver'],
            self::PERM_TURNOS_REOPEN => ['boton'=>'Reabrir turnos','group'=>'Monitor de turnos','requiere'=>false,'label'=>'Reabrir el turno finalizado de un supervisor, desde el Monitor de turnos o la Línea de tiempo (sirve con cualquiera de las dos)','action'=>'editar'],
            self::PERM_SUPERVISION_CORRECT => ['boton'=>'Corregir supervisiones','group'=>'Supervisiones','label'=>'Corregir y reabrir supervisiones de otros, incluso finalizadas (con su ubicación)','action'=>'editar'],
            self::PERM_RESCATES_MANAGE => ['boton'=>'Rescates de otros','group'=>'Supervisiones','label'=>'Validar la atención del partner por otro supervisor, registrar avances, cerrar y reasignar rescates de otros','action'=>'editar'],
            self::PERM_SUPERVISION_FILTER_PEOPLE => ['boton'=>'Departamento y supervisor','group'=>'Supervisiones','label'=>'Filtrar por departamento y por supervisor'],
            self::PERM_OBSERVATION_MANAGE => ['boton'=>'Observaciones de otros','group'=>'Observaciones','label'=>'Responder por el partner, evaluar y reabrir levantamientos de otros y ampliar plazos vencidos','action'=>'editar'],
            self::PERM_CLIMA_TEAMS => ['boton'=>'Enviar corte a Teams','group'=>'Clima','label'=>'Enviar ya el corte de lluvias al grupo de Teams','action'=>'editar'],
            self::PERM_ORDENES_CERCANAS => ['boton'=>'Órdenes cercanas','group'=>'Supervisiones','label'=>'Ver las órdenes de Winbo cercanas a su ubicación (solo personal de WIN)'],
            self::PERM_VALIDAR_CTO => ['boton'=>'Validar CTO','group'=>'Supervisiones','label'=>'Validar una CTO preguntándole al bot de Telegram por n8n; las consultas salen con la cuenta de Telegram vinculada en el VPS (solo personal de WIN de provincia: Lima, Callao y Norte Chico no lo ven)'],
            self::PERM_VINCULOS => ['boton'=>'Clave para n8n','group'=>'Supervisiones','requiere'=>false,'label'=>'Ver si Phoenix está conectado (arriba a la derecha) y crear en Mi información la clave con la que n8n entrega las órdenes de Phoenix (solo personal de WIN; un perfil administrador también necesita marcarlo)','action'=>'editar'],
            self::PERM_CASOS_VT_VIEW => ['group'=>'Casos de visita técnica','label'=>'Ver sus casos de visita técnica (solo Lima por ahora): los que registró o tiene a su cargo','action'=>'ver'],
            self::PERM_CASOS_VT_TODOS => ['boton'=>'Ver de todos','group'=>'Casos de visita técnica','label'=>'Ver los casos de todos según su alcance (todo el país o sus zonas): para líderes'],
            self::PERM_CASOS_VT_SOLICITUD => ['boton'=>'Registrar solicitudes','group'=>'Casos de visita técnica','label'=>'Back Office: registrar solicitudes y corregir las suyas mientras sigan «Por revisar»','action'=>'editar'],
            self::PERM_CASOS_VT_GESTIONAR => ['boton'=>'Gestionar casos','group'=>'Casos de visita técnica','label'=>'Escritorio: registrar casos de Avería, Post venta y Back Office, darles el estado de escritorio, derivarlos a campo (también en el tablero) y validar el estado de campo','action'=>'editar'],
            self::PERM_CASOS_VT_ATENDER => ['boton'=>'Atender casos','group'=>'Casos de visita técnica','label'=>'Campo: atender los casos que le derivan y dar su estado y detalle (aparece en el tablero de escritorio)','action'=>'editar'],
            self::PERM_CASOS_VT_MAPA => ['boton'=>'Mapa de supervisores','group'=>'Casos de visita técnica','label'=>'Escritorio: ver en un mapa dónde está cada supervisor de campo en turno, con su foto y su estado (en supervisión, disponible, en almuerzo…). Su ubicación llega cada 3 minutos mientras tiene el SGS abierto','requiere'=>self::PERM_CASOS_VT_GESTIONAR], // sin 'action' => 'ver': el «Ver» de la pantalla es casos_vt.view
            self::PERM_CASOS_VT_BANDEJA => ['boton'=>'Elegir quién recibe Back Office','group'=>'Casos de visita técnica','label'=>'Líder: elegir qué supervisores de escritorio reciben la bandeja (las solicitudes de Back Office y los casos que quedan sin escritorio); los demás de escritorio ven solo sus casos. Si no elige a nadie, la ven todos','requiere'=>self::PERM_CASOS_VT_TODOS],
            self::PERM_CASOS_VT_POSTVENTA => ['boton'=>'Ver Post venta','group'=>'Casos de visita técnica','label'=>'Ver todos los casos de Post venta (según su alcance) para seguir su estado y su avance: para el perfil «Vista Post venta», que solo mira'],
            self::PERM_CASOS_VT_DELETE => ['boton'=>'Borrar casos','group'=>'Casos de visita técnica','label'=>'Borrar casos registrados por error, entre los que puede ver, con su historial: pide el motivo, avisa a quien lo registró y a los supervisores a cargo y deja una copia en el registro de auditoría (para el líder técnico y escritorio)','action'=>'eliminar'],
            // 2026-11-01: antes "reservados" (fijos del tipo Administrador); ahora se dan por perfil como los demás
            self::PERM_SUPERVISION_IMPORT => ['boton'=>'Subir pendientes','group'=>'Supervisiones','label'=>'Subir pendientes (Excel de cancelaciones), corregirlas y marcarlas con prioridad alta (con "Sus zonas y su área", solo las suyas)','action'=>'editar'],
            self::PERM_SUPERVISION_DELETE => ['group'=>'Supervisiones','label'=>'Eliminar supervisiones','action'=>'eliminar'],
            self::PERM_USERS_MANAGE => ['boton'=>'Administrar a todos','group'=>'Usuarios y perfiles','label'=>'Administrar a todos los usuarios (sin límite de equipo): accesos, contraseñas y desbloqueos','action'=>'editar'],
            self::PERM_SYSTEM_MANAGE => ['group'=>'Guía de diseño','label'=>'Ver la guía de diseño del sistema','action'=>'ver'],
        ];
    }

    public static function roleDefaultPermissions(string $role): array {
        return self::ROLE_PERMISSIONS[$role] ?? [];
    }

    public static function isLoggedIn(): bool {
        if (empty($_SESSION['user_id'])) return false;
        // La sesión dura hasta la medianoche del día en que se ingresó (2026-11-13, pedido del usuario; antes se cerraba a las
        // 4 horas sin uso): al cambiar el día se cierra y se vuelve a ingresar. La pantalla también vuelve al ingreso (main.js).
        if (PHP_SAPI !== 'cli') {
            $hoy = date('Y-m-d');
            $_SESSION['sgs_dia'] ??= $hoy; // sesión abierta antes de este cambio: vale hasta la medianoche de hoy
            if ($_SESSION['sgs_dia'] !== $hoy) {
                win_log_error('session_midnight', 'Sesión cerrada a la medianoche', ['user_id' => (int)$_SESSION['user_id']]);
                self::logout();
                if (session_status() !== PHP_SESSION_ACTIVE) @session_start();
                $_SESSION['sgs_motivo_salida'] = 'medianoche';
                return false;
            }
        }
        // Una cuenta desactivada o eliminada pierde el acceso aunque su sesión siga abierta.
        // Se revalida contra la BD como máximo una vez por minuto para no consultar en cada llamada.
        if (PHP_SAPI !== 'cli' && time() - (int)($_SESSION['sgs_revalidated_at'] ?? 0) >= 60) {
            $stmt = Database::getConnection()->prepare('SELECT activo, rol FROM usuarios WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => (int)$_SESSION['user_id']]);
            $row = $stmt->fetch();
            if (!$row || empty($row['activo']) || $row['rol'] !== ($_SESSION['user_rol'] ?? null)) {
                win_log_error('session_revoked', 'Sesión cerrada: la cuenta fue desactivada, eliminada o cambió de rol.', ['user_id' => (int)$_SESSION['user_id']]);
                self::logout();
                if (session_status() !== PHP_SESSION_ACTIVE) @session_start();
                return false;
            }
            $_SESSION['sgs_revalidated_at'] = time();
        }
        return true;
    }

    public static function getLoggedInUser(): ?array {
        if (!self::isLoggedIn()) return null;
        $partnerNombre = $_SESSION['user_partner_nombre'] ?? '';
        // Nombre exacto (2026-10-13): con "contiene WIN", un partner llamado p. ej. "NETWIN" habría visto todo como personal directo.
        $isWinDirecto = (trim($partnerNombre) === '' || in_array(mb_strtoupper(trim($partnerNombre), 'UTF-8'), ['WIN', 'WIN DIRECTO'], true))
            && ($_SESSION['user_rol'] !== self::ROLE_JEFE_OPERACIONES);

        return [
            'id' => $_SESSION['user_id'],
            'dni' => $_SESSION['user_dni'] ?? '',
            'nombres' => $_SESSION['user_nombres'] ?? '',
            'apellidos' => $_SESSION['user_apellidos'] ?? '',
            'usuario' => $_SESSION['user_usuario'] ?? '',
            'nombre' => $_SESSION['user_nombre'] ?? '',
            'email' => $_SESSION['user_email'] ?? '',
            'rol' => $_SESSION['user_rol'] ?? '',
            'partner_id' => $_SESSION['user_partner_id'] ?? null,
            'partner_nombre' => $partnerNombre,
            'area_trabajo' => $_SESSION['user_area_trabajo'] ?? '',
            'zona' => $_SESSION['user_zona'] ?? 'Provincias',
            'departamento' => $_SESSION['user_departamento'] ?? '',
            'procesos_copiados' => $_SESSION['user_procesos_copiados'] ?? '',
            'observacion' => $_SESSION['user_observacion'] ?? '',
            'avatar' => $_SESSION['user_avatar'] ?? 'assets/img/default-avatar.png',
            'is_win_directo' => $isWinDirecto
        ];
    }

    // ---------- Bloqueo de cuenta por intentos fallidos (tabla login_attempts, clave por usuario) ----------
    public const MAX_LOGIN_FAILURES = 3;
    public const LOCKED_MESSAGE = 'Superaste los 3 intentos permitidos y tu usuario quedó bloqueado. Comunícate con el administrador del sistema para recuperar tu acceso.';
    private const LOCK_UNTIL = '2099-12-31 23:59:59'; // indefinido: solo el administrador lo libera

    /** Cuentas protegidas (2026-10-26): nadie más puede verlas en detalle ni modificarlas (datos, rol, permisos, contraseña,
     * estado, desbloqueo); solo su titular. Para que no las pueda tomar otra cuenta. Como nadie más puede desbloquearlas,
     * sus intentos fallidos las bloquean 30 minutos, no de forma indefinida. */
    public const USUARIOS_PROTEGIDOS = ['eplasencia'];
    private const LOCK_PROTEGIDA_MINUTOS = 30;

    /** Cuenta principal (2026-10-26): la primera cuenta protegida activa. Es la única que activa usuarios; si no existe, cualquier administrador. */
    public static function cuentaPrincipalId(): ?int {
        static $id = false;
        if ($id === false) {
            $in = implode(',', array_fill(0, count(self::USUARIOS_PROTEGIDOS), '?'));
            $st = Database::getConnection()->prepare("SELECT id FROM usuarios WHERE activo = 1 AND usuario IN ($in) ORDER BY id LIMIT 1");
            $st->execute(self::USUARIOS_PROTEGIDOS);
            $id = ($v = $st->fetchColumn()) ? (int)$v : null;
        }
        return $id;
    }

    /** La cuenta principal (o cualquiera, si no existe): activa usuarios y programa los envíos del corte de lluvias. */
    public static function esCuentaPrincipal(int $actorId): bool {
        $principal = self::cuentaPrincipalId();
        return $principal === null || $principal === $actorId;
    }

    public static function esProtegido(int $userId): bool {
        static $cache = [];
        if (!array_key_exists($userId, $cache)) {
            $st = Database::getConnection()->prepare('SELECT usuario FROM usuarios WHERE id = :id');
            $st->execute([':id' => $userId]);
            $cache[$userId] = in_array((string)$st->fetchColumn(), self::USUARIOS_PROTEGIDOS, true);
        }
        return $cache[$userId];
    }

    private static function accountKey(int $userId): string { return hash('sha256', 'sgs-cuenta|' . $userId); }

    public static function accountLocked(int $userId): bool {
        $st = Database::getConnection()->prepare('SELECT 1 FROM login_attempts WHERE fingerprint = :f AND blocked_until > NOW() LIMIT 1');
        $st->execute([':f' => self::accountKey($userId)]);
        return (bool)$st->fetchColumn();
    }

    /** Suma un intento fallido y devuelve cuántos quedan (0 = quedó bloqueado). */
    private static function registerFailedLogin(int $userId, bool $protegida = false): int {
        $pdo = Database::getConnection(); $key = self::accountKey($userId);
        $pdo->prepare('INSERT INTO login_attempts (fingerprint, attempts, first_attempt_at, last_attempt_at, blocked_until) VALUES (:f, 1, NOW(), NOW(), NULL)
            ON DUPLICATE KEY UPDATE attempts = attempts + 1, last_attempt_at = NOW()')->execute([':f' => $key]);
        $st = $pdo->prepare('SELECT attempts FROM login_attempts WHERE fingerprint = :f'); $st->execute([':f' => $key]);
        $intentos = (int)$st->fetchColumn();
        if ($intentos >= self::MAX_LOGIN_FAILURES) {
            $hasta = $protegida ? date('Y-m-d H:i:s', time() + self::LOCK_PROTEGIDA_MINUTOS * 60) : self::LOCK_UNTIL;
            $pdo->prepare('UPDATE login_attempts SET blocked_until = :hasta WHERE fingerprint = :f')->execute([':hasta' => $hasta, ':f' => $key]);
            return 0;
        }
        return self::MAX_LOGIN_FAILURES - $intentos;
    }

    private static function clearFailedLogins(int $userId): void {
        Database::getConnection()->prepare('DELETE FROM login_attempts WHERE fingerprint = :f')->execute([':f' => self::accountKey($userId)]);
    }

    /** El administrador libera la cuenta (también al restablecer la contraseña). */
    public static function unlockAccount(int $userId): void { self::clearFailedLogins($userId); }

    /** IDs bloqueados, para mostrarlos en Usuarios y perfiles. */
    public static function lockedAccountIds(array $userIds): array {
        if (!$userIds) return [];
        $keys = []; foreach ($userIds as $id) $keys[self::accountKey((int)$id)] = (int)$id;
        $in = implode(',', array_fill(0, count($keys), '?'));
        $st = Database::getConnection()->prepare("SELECT fingerprint FROM login_attempts WHERE blocked_until > NOW() AND fingerprint IN ($in)");
        $st->execute(array_keys($keys));
        return array_values(array_map(fn($f) => $keys[$f], $st->fetchAll(PDO::FETCH_COLUMN)));
    }

    public static function login(string $credential, string $password): array {

        $pdo = Database::getConnection();
        
        $term = trim($credential);
        $stmt = $pdo->prepare("
            SELECT u.*, p.nombre_partner 
            FROM usuarios u
            LEFT JOIN partners p ON u.partner_id = p.id
            WHERE (u.usuario = :u OR (u.dni IS NOT NULL AND u.dni = :d) OR u.email = :e) AND u.activo = 1
            LIMIT 1
        ");
        $stmt->execute([':u' => $term, ':d' => $term, ':e' => $term]);
        $user = $stmt->fetch();

        if (!$user) {
            return ['status' => 'error', 'message' => 'Usuario o contraseña incorrectos.'];
        }

        // Bloqueo por cuenta: 3 intentos fallidos seguidos bloquean el usuario hasta que el administrador lo libere
        // (una cuenta protegida, 30 minutos: nadie más puede liberarla).
        $protegida = in_array((string)$user['usuario'], self::USUARIOS_PROTEGIDOS, true);
        $mensajeBloqueo = $protegida ? 'Superaste los ' . self::MAX_LOGIN_FAILURES . ' intentos permitidos. Por seguridad, la cuenta quedó bloqueada ' . self::LOCK_PROTEGIDA_MINUTOS . ' minutos.' : self::LOCKED_MESSAGE;
        if (self::accountLocked((int)$user['id'])) {
            return ['status' => 'error', 'locked' => true, 'cuenta' => true, 'message' => $mensajeBloqueo];
        }
        if (!password_verify($password, $user['password_hash'])) {
            $restantes = self::registerFailedLogin((int)$user['id'], $protegida);
            if ($restantes <= 0) {
                win_log_error('audit_account_locked', 'Usuario bloqueado por ' . self::MAX_LOGIN_FAILURES . ' intentos fallidos', ['target_id' => (int)$user['id'], 'protegida' => $protegida]);
                return ['status' => 'error', 'locked' => true, 'cuenta' => true, 'message' => $mensajeBloqueo];
            }
            return ['status' => 'error', 'cuenta' => true, 'message' => 'Usuario o contraseña incorrectos. ' . ($restantes === 1 ? 'Te queda 1 intento.' : "Te quedan {$restantes} intentos.")];
        }
        self::clearFailedLogins((int)$user['id']);
        // Último ingreso (2026-10-15), para la lista de usuarios.
        $pdo->prepare('UPDATE usuarios SET ultimo_acceso = NOW() WHERE id = :id')->execute([':id' => (int)$user['id']]);

        // Crear Sesión segura únicamente después de completar la autenticación.
        session_regenerate_id(true);
        $_SESSION['sgs_dia'] = date('Y-m-d'); // la sesión vale hasta la medianoche de hoy
        self::cargarSesionDe($user);
        // Reiniciar el control visual de flyers en cada autenticación. De esta
        // manera el flyer vigente aparece una vez por ingreso al sistema.
        $_SESSION['flyers_mostrados_ingreso'] = [];
        $_SESSION['novedades_al_ingresar'] = true; // recorrido "El sistema se actualizó" (config/novedades.php)
        // Contraseña puesta por el administrador: hasta cambiarla solo puede ver la pantalla de cambio (requireLogin).
        if (!empty($user['debe_cambiar_password'])) $_SESSION['debe_cambiar_password'] = true;
        else unset($_SESSION['debe_cambiar_password']);

        return [
            'status' => 'success',
            'debe_cambiar_password' => !empty($user['debe_cambiar_password']),
            'message' => 'Inicio de sesión exitoso.',
            'user' => self::getLoggedInUser()
        ];
    }

    /** Datos del usuario en la sesión (los usan el inicio de sesión y "Ver como"). Fila de usuarios con nombre_partner. */
    private const CLAVES_SESION = ['user_id', 'user_dni', 'user_nombres', 'user_apellidos', 'user_usuario', 'user_nombre', 'user_email', 'user_rol',
        'user_partner_id', 'user_partner_nombre', 'user_area_trabajo', 'user_zona', 'user_departamento', 'user_procesos_copiados',
        'user_observacion', 'user_avatar', 'debe_cambiar_password', 'sgs_revalidated_at'];

    private static function cargarSesionDe(array $user): void {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_dni'] = (string)($user['dni'] ?? '');
        $_SESSION['user_nombres'] = $user['nombres'] ?? '';
        $_SESSION['user_apellidos'] = $user['apellidos'] ?? '';
        $_SESSION['user_usuario'] = $user['usuario'] ?? '';
        $_SESSION['user_nombre'] = !empty($user['nombre_completo']) ? $user['nombre_completo'] : trim(($user['nombres'] ?? '') . ' ' . ($user['apellidos'] ?? ''));
        $_SESSION['user_email'] = $user['email'];
        $_SESSION['user_rol'] = $user['rol'];
        $_SESSION['user_partner_id'] = $user['partner_id'];
        $_SESSION['user_partner_nombre'] = $user['nombre_partner'] ?? '';
        $_SESSION['user_area_trabajo'] = $user['area_trabajo'] ?? '';
        $_SESSION['user_zona'] = !empty($user['zona']) ? $user['zona'] : 'Provincias';
        $_SESSION['user_departamento'] = $user['departamento'] ?? operationalDepartmentFromSite((string)($user['sede'] ?? $user['zona'] ?? ''));
        $_SESSION['user_procesos_copiados'] = $user['procesos_copiados'] ?? '';
        $_SESSION['user_observacion'] = $user['observacion'] ?? '';
        $_SESSION['user_avatar'] = !empty($user['avatar']) ? $user['avatar'] : 'assets/img/default-avatar.png';
    }

    // ---------- "Ver como" (2026-10-28) ----------
    // La cuenta principal (administrador) puede ver el sistema como otro usuario activo, para revisar lo que ve. Desde 2026-12-28
    // también el líder con «Ver como su equipo», solo como los suyos (la regla de «Su equipo»). Es solo
    // mirar: requireLogin rechaza todo lo que guarda (POST) salvo salir. Sus datos se guardan en la sesión y se recuperan al
    // salir. Queda en la auditoría (audit_ver_como); al usuario no le llega aviso. Nadie puede ver como una cuenta protegida.

    /** Datos de "Ver como" en curso: ['admin' => sesión original, 'admin_id', 'objetivo_id', 'objetivo'] o null. */
    public static function verComoActivo(): ?array {
        return $_SESSION['ver_como'] ?? null;
    }

    public static function verComo(int $id): void {
        $actual = self::verComoActivo();
        $actorId = (int)($actual['admin_id'] ?? $_SESSION['user_id'] ?? 0);
        $actorRol = (string)($actual['admin']['user_rol'] ?? $_SESSION['user_rol'] ?? '');
        if ($id === $actorId || self::esProtegido($id)) throw new RuntimeException('Esa cuenta no se puede ver como otro usuario.');
        if ($actorRol !== self::ROLE_ADMINISTRADOR || !self::esCuentaPrincipal($actorId)) self::verificarVerComoDeLider($actorId, $actorRol, $id);
        $st = Database::getConnection()->prepare("SELECT u.*, p.nombre_partner FROM usuarios u LEFT JOIN partners p ON p.id = u.partner_id
            WHERE u.id = :id AND u.activo = 1 AND COALESCE(u.usuario, '') <> '' LIMIT 1");
        $st->execute([':id' => $id]);
        $user = $st->fetch(PDO::FETCH_ASSOC);
        if (!$user) throw new RuntimeException('El usuario no está activo o no tiene acceso al sistema.');
        if (!$actual) $actual = ['admin' => array_intersect_key($_SESSION, array_flip(self::CLAVES_SESION)), 'admin_id' => $actorId];
        foreach (self::CLAVES_SESION as $clave) unset($_SESSION[$clave]);
        self::cargarSesionDe($user);
        $_SESSION['ver_como'] = ['objetivo_id' => (int)$user['id'], 'objetivo' => $_SESSION['user_nombre']] + $actual;
        win_log_error('audit_ver_como', 'Inicio de "Ver como"', ['actor_id' => $actorId, 'target_id' => (int)$user['id']]);
    }

    /**
     * 2026-12-28 (pedido del usuario): el líder con «Ver como su equipo» solo mira como los suyos, con la misma regla de «Su equipo»
     * (perfiles que puede asignar, sus zonas y su área): nunca administradores, gerentes ni otros líderes. Quien administra todos
     * los usuarios no tiene equipo con límites, así que tampoco entra por aquí (solo la cuenta principal ve como cualquiera).
     */
    private static function verificarVerComoDeLider(int $actorId, string $actorRol, int $id): void {
        $actor = ['id' => $actorId, 'rol' => $actorRol];
        if (!self::can(self::PERM_USERS_VER_COMO, $actor)) throw new RuntimeException('Solo el administrador general, o un líder con «Ver como su equipo», puede ver como otro usuario.');
        require_once BACKEND_PATH . '/services/UsuarioService.php';
        $usuarios = new UsuarioService(Database::getConnection());
        if (!$usuarios->equipo($actor)) throw new RuntimeException('«Ver como su equipo» es solo para líderes con «Su equipo».');
        $usuarios->verificarEquipo($id, $actor); // «Este usuario no está a su cargo.»
    }

    public static function salirDeVerComo(): void {
        $actual = self::verComoActivo();
        if (!$actual) return;
        foreach (self::CLAVES_SESION as $clave) unset($_SESSION[$clave]);
        $_SESSION = array_merge($_SESSION, $actual['admin']);
        unset($_SESSION['ver_como']);
        win_log_error('audit_ver_como', 'Fin de "Ver como"', ['actor_id' => (int)$actual['admin_id'], 'target_id' => (int)($actual['objetivo_id'] ?? 0)]);
    }

    public static function logout(): void {
        $_SESSION = [];
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }
        session_destroy();
    }

    public static function hasRole(array $allowedRoles): bool {
        if (!self::isLoggedIn()) return false;
        return in_array($_SESSION['user_rol'], $allowedRoles, true);
    }

    public static function csrfToken(): string {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    public static function requireCsrf(): void {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if (!in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return;
        }

        $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['_csrf'] ?? '');
        $expected = $_SESSION['csrf_token'] ?? '';
        if ($expected === '' || !is_string($provided) || !hash_equals($expected, $provided)) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => 'error', 'message' => 'Solicitud rechazada: token CSRF inválido.']);
            exit;
        }
    }

    /** Personal de WIN (administrativo o supervisor directo). Los módulos de gestión exigen esto además del permiso. */
    public static function esPersonalWin(?array $user = null): bool {
        $user ??= self::getLoggedInUser();
        return in_array($user['rol'] ?? '', [self::ROLE_ADMINISTRADOR, self::ROLE_GERENTE, self::ROLE_COORDINADOR], true)
            || (($user['rol'] ?? '') === self::ROLE_SUPERVISOR && !empty($user['is_win_directo']));
    }

    /** Permiso de un módulo de gestión: tener el permiso y ser personal de WIN. */
    public static function puede(string $permission, ?array $user = null): bool {
        $user ??= self::getLoggedInUser();
        return self::esPersonalWin($user) && self::can($permission, $user);
    }

    /**
     * Registra su propio turno (Mi turno) y necesita tenerlo iniciado para trabajar supervisiones (2026-11-05): supervisor
     * directo de WIN con el permiso "Registrar turno" de su perfil. Sin el permiso no ve Mi turno ni se le pide turno.
     */
    public static function registraTurno(?array $user = null): bool {
        $user ??= self::getLoggedInUser();
        return ($user['rol'] ?? '') === self::ROLE_SUPERVISOR && !empty($user['is_win_directo']) && self::can(self::PERM_ATTENDANCE_SELF, $user);
    }

    /** Órdenes cercanas (2026-11-08): trae órdenes de todos los partners, así que solo WIN (administración y supervisor directo). */
    public static function puedeOrdenesCercanas(array $u): bool {
        return self::puede(self::PERM_ORDENES_CERCANAS, $u); // 2026-11-10: según Permisos; nunca el personal de partners
    }

    /** Validar una CTO preguntándole al bot de Telegram, por n8n (2026-12-23). Regla del usuario (2026-12-23): es para los
     *  supervisores de última milla de provincia, así que Lima, Callao y Norte Chico no lo ven (el mismo grupo de la meta,
     *  sgsGrupoMeta). El perfil se elige en Permisos; la cuenta principal siempre lo tiene, para probarlo. */
    public static function puedeValidarCto(array $u): bool {
        return self::puede(self::PERM_VALIDAR_CTO, $u)
            && (self::cuentaPrincipalId() === (int)($u['id'] ?? 0) || sgsGrupoMeta((int)($u['id'] ?? 0)) === 'Provincia');
    }

    /** Phoenix por n8n (2026-11-13; 2026-12-23): ver su estado en la barra y crear la clave para n8n en Mi información. */
    public static function puedeVincularPhoenix(array $u): bool {
        return self::puedeOrdenesCercanas($u) && self::puedeVincularLaptop($u);
    }

    /**
     * Conectar desde una laptop (2026-11-21, pedido del usuario: "a veces lo voy a usar en otra laptop"): la cuenta principal y quien
     * tenga el permiso «Clave para n8n» en su perfil. Desde 2026-12-23 sirve para Phoenix por n8n (Wincore y cobertura se quitaron).
     */
    public static function puedeVincularLaptop(array $u): bool {
        return self::cuentaPrincipalId() === (int)($u['id'] ?? 0) || self::puede(self::PERM_VINCULOS, $u);
    }

    /** Inicio de órdenes (2026-11-19): sigue siendo solo de la cuenta principal (no se abre con el permiso de conectar). */
    public static function puedeInicioOrdenes(array $u): bool {
        return self::puedeOrdenesCercanas($u) && self::cuentaPrincipalId() === (int)($u['id'] ?? 0);
    }

    public static function isAdministrative(): bool {
        return self::hasRole([
            self::ROLE_ADMINISTRADOR,
            self::ROLE_GERENTE,
            self::ROLE_COORDINADOR,
        ]);
    }

    public static function mustChangePassword(): bool { return !empty($_SESSION['debe_cambiar_password']); }

    public static function requireLogin(): void {
        if (!self::isLoggedIn()) {
            // Las APIs responden 401 en JSON; las pantallas vuelven al login.
            if (defined('WIN_JSON_RESPONSE') || str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/')) {
                if (ob_get_level() > 0) ob_clean();
                http_response_code(401);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['status' => 'error', 'message' => 'Su sesión expiró. Vuelva a iniciar sesión.', 'session_expired' => true]);
                exit;
            }
            header('Location: index.php?page=login');
            exit;
        }
        // "Ver como" (2026-10-28): solo mirar. Se rechaza todo lo que guarda; solo se puede salir o cerrar sesión.
        if (self::verComoActivo() && !in_array(strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'), ['GET', 'HEAD'], true)
            && !preg_match('#/api/(auth|ver_como)\.php$#', $_SERVER['SCRIPT_NAME'] ?? '')) {
            if (ob_get_level() > 0) ob_clean();
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => 'error', 'message' => 'Estás viendo como otro usuario: solo puedes mirar. Sal de "Ver como" para hacer cambios.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        // Cambio de contraseña obligatorio (2026-10-15): las APIs solo atienden el cambio propio; las pantallas
        // (index.php) muestran únicamente el formulario de cambio. Cerrar sesión no pasa por aquí.
        if (self::mustChangePassword() && str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/')
            && !(str_ends_with($_SERVER['SCRIPT_NAME'] ?? '', '/api/usuarios.php') && ($_GET['action'] ?? '') === 'cambiar_password_propia')) {
            if (ob_get_level() > 0) ob_clean();
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => 'error', 'message' => 'Antes de continuar debe cambiar su contraseña.', 'debe_cambiar_password' => true]);
            exit;
        }
        // Rendimiento con muchos usuarios: PHP bloquea la sesión durante toda la petición, y las consultas
        // simultáneas del mismo usuario (una pantalla dispara varias) se ponían en fila. Las lecturas (GET) de
        // la API no escriben en la sesión después de este punto, así que se libera de inmediato.
        if (PHP_SAPI !== 'cli' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'
            && str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/') && session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }
}
