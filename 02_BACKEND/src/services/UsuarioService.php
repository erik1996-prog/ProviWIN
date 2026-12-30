<?php
// 02_BACKEND/src/services/UsuarioService.php - Reglas de negocio de usuarios y permisos.
//
// Reglas:
//  - Nunca queda el sistema sin un administrador activo (no se puede desactivar ni bajar de rol al último).
//  - Un administrador no puede desactivarse a sí mismo.
//  - Personal directo WIN = partner WIN DIRECTO (o sin partner). El partner se elige solo para contratas.
//  - Perfil (2026-10-31, services/PerfilService.php): define los permisos, qué datos ve y qué perfiles asigna. Su tipo base
//    es el rol del usuario (usuarios.rol), que se guarda solo al elegir el perfil. Ya no hay permisos por usuario.
//  - Quién ve a quién (2026-10-12): el administrador y el personal directo WIN ven a todos; el personal de un partner,
//    solo a los de su partner y dentro de sus zonas habilitadas.
//  - Equipo del líder (2026-10-27, permiso "Su equipo", que el perfil Gestión trae por defecto, sin "Administrar
//    usuarios"): ve, registra, edita y da de baja solo a su gente dentro de sus zonas y de su área: los perfiles que su perfil
//    puede asignar (2026-10-31; antes, Supervisor y Partner fijos) y, sin acceso, Asistente, Asesor, Almacenero y Analista.
//    Asigna solo esos perfiles, sus zonas y su área. No se modifica a sí mismo. Lo que registra entra de inmediato.
//    2026-12-28: con «Activar y contraseñas» también vuelve a activar y restablece la contraseña de los suyos. Los perfiles
//    los crea solo la cuenta principal (decisión del usuario): el líder solo elige entre los que su perfil asigna.
//  - El cargo es el perfil (2026-10-31): ya no hay campo "Cargo" aparte.
//    Un líder (Coordinador) con zonas o área propias que solo consulta, también ve solo a su equipo.
//  - "Agregar y editar personal": solo datos personales. El trabajador nuevo queda "Sin acceso" (sin usuario e inactivo)
//    hasta que el administrador le asigne usuario, contraseña, rol y zonas.

require_once BACKEND_PATH . '/validators/UsuarioValidator.php';
require_once BACKEND_PATH . '/repositories/UsuarioRepository.php';
require_once BACKEND_PATH . '/services/PerfilService.php';
require_once BACKEND_PATH . '/config/empresas.php';

final class UsuarioService
{
    private UsuarioRepository $usuarios;
    private PerfilService $perfiles;

    public function __construct(private PDO $pdo)
    {
        $this->usuarios = new UsuarioRepository($pdo);
        $this->perfiles = new PerfilService($pdo);
    }

    /** Sección del menú de cada pantalla (2026-10-26): el editor de permisos y la matriz las ordenan igual que el menú. */
    public const SECCION_PANTALLA = [
        'Dashboard de supervisiones' => 'Indicadores', 'Dashboard de partners' => 'Indicadores', 'Pendientes y rescates' => 'Indicadores', 'Matriz de asistencia' => 'Asistencia', 'Vacaciones y licencias' => 'Asistencia',
        'Clima' => 'Indicadores', 'Exámenes' => 'Indicadores', 'Supervisiones' => 'Supervisiones', 'Casos de visita técnica' => 'Supervisiones', 'Línea de tiempo' => 'Seguimiento',
        'Mi turno' => 'Inicio', 'Registro de lluvias' => 'Inicio', 'Monitor de turnos' => 'Seguimiento', 'Observaciones' => 'Observaciones',
        'Control y recurrencia' => 'Observaciones', 'Usuarios y perfiles' => 'Personal', 'Técnicos y cuadrillas' => 'Personal',
        'Partners' => 'Personal', 'Guía de diseño' => 'Otros',
    ];
    /** Qué es cada pantalla (2026-11-10): en Permisos se ve si es para registrar, para consultar indicadores o para administrar. */
    public const TIPO_PANTALLA = [
        'Mi turno' => 'Registro', 'Registro de lluvias' => 'Registro', 'Supervisiones' => 'Registro', 'Casos de visita técnica' => 'Registro', 'Observaciones' => 'Registro', 'Vacaciones y licencias' => 'Registro',
        'Línea de tiempo' => 'Indicador', 'Monitor de turnos' => 'Indicador', 'Control y recurrencia' => 'Indicador', 'Dashboard de supervisiones' => 'Indicador',
        'Dashboard de partners' => 'Indicador', 'Pendientes y rescates' => 'Indicador', 'Clima' => 'Indicador', 'Exámenes' => 'Indicador', 'Matriz de asistencia' => 'Indicador',
        'Usuarios y perfiles' => 'Gestión', 'Técnicos y cuadrillas' => 'Gestión', 'Partners' => 'Gestión', 'Guía de diseño' => 'Gestión',
    ];

    public static function catalogoSgs(): array
    {
        $out = [];
        foreach (Auth::permissionCatalog() as $clave => $def) {
                // boton (2026-10-31): texto corto de la pantalla Permisos (Ver, Registrar, Editar, Eliminar o el de su opción)
            $out[] = ['clave' => $clave, 'grupo' => $def['group'], 'etiqueta' => $def['label'], 'accion' => $def['action'] ?? null,
                'boton' => $def['boton'] ?? (['ver' => 'Ver', 'editar' => 'Editar', 'eliminar' => 'Eliminar'][$def['action'] ?? ''] ?? $def['label']),
                'requiere' => Auth::permisoRequerido($clave), 'seccion' => self::SECCION_PANTALLA[$def['group']] ?? 'Otros',
                'tipo' => self::TIPO_PANTALLA[$def['group']] ?? ''];
        }
        return $out;
    }

    /** Partners (contratas) activos, sin WIN ni WIN DIRECTO. */
    public function partnersOperativos(): array
    {
        return array_values(array_filter($this->usuarios->partners(), static fn($p) => !in_array(mb_strtoupper(trim($p['nombre_partner'])), ['WIN', 'WIN DIRECTO'], true)));
    }

    public function catalogos(?array $actor = null): array
    {
        $eq = $actor ? $this->equipo($actor) : null;
        // Perfiles (2026-10-31): el líder solo recibe los que su perfil puede asignar (sin sus permisos).
        $perfiles = $this->perfiles->listar();
        if ($eq) $perfiles = array_values(array_map(static fn($p) => array_diff_key($p, ['permisos' => 1, 'asignables' => 1]),
            array_filter($perfiles, static fn($p) => in_array($p['id'], $eq['asignables'], true))));
        $departamentos = $eq['zonas'] ?? sgsOperationalDepartments();
        return [
            'equipo' => (bool)$eq,
            'perfiles' => $perfiles,
            'de_campo' => Auth::PERMISOS_DE_CAMPO, // un perfil administrador tiene todo menos esto (2026-11-01)
            'partners' => array_values(array_filter($this->usuarios->partners(), static fn($p) => !in_array(mb_strtoupper(trim($p['nombre_partner'])), ['WIN', 'WIN DIRECTO'], true))),
            'departamentos' => $departamentos,
            'permisos' => $eq ? [] : self::catalogoSgs(),
            'areas' => $eq && isset(SGS_AREAS_TRABAJO[$eq['area']]) ? [$eq['area']] : UsuarioValidator::AREAS,
            'procesos' => UsuarioValidator::PROCESOS,
            // Multiempresa (2026-11-26): las que se pueden marcar; el líder, solo las suyas.
            'empresas' => $eq ? array_values(array_filter(sgsEmpresas(), static fn($e) => in_array($e['id'], sgsUserEmpresas((int)$actor['id']), true))) : sgsEmpresas(),
        ];
    }

    /**
     * Líder que gestiona a su equipo: límites (perfiles que puede asignar, sus zonas —null = todas— y su área), o null si
     * administra todo o no tiene el permiso. Con $soloVer también cuenta el líder con zonas o área propias que solo consulta.
     */
    public function equipo(array $actor, bool $soloVer = false): ?array
    {
        if (Auth::can(Auth::PERM_USERS_MANAGE, $actor)) return null;
        if (!Auth::can(Auth::PERM_USERS_TEAM, $actor) && !($soloVer && sgsAlcanceLimitado($actor))) return null;
        $id = (int)$actor['id'];
        $perfil = (int)($this->usuarios->obtener($id)['perfil_id'] ?? 0);
        return ['id' => $id, 'zonas' => sgsUserZones($id) ?: null, 'area' => sgsUserArea($id),
            'asignables' => $perfil ? $this->perfiles->repositorio()->asignablesDe($perfil) : []];
    }

    /** ¿El usuario (fila con zonas, todas_zonas, perfil y área) está en el equipo del líder? */
    private function enEquipo(array $u, array $eq): bool
    {
        if ((int)$u['id'] === $eq['id'] || !in_array((int)($u['perfil_id'] ?? 0), $eq['asignables'], true)) return false;
        if ($eq['zonas'] !== null && (!empty($u['todas_zonas']) || !$u['zonas'] || array_diff($u['zonas'], $eq['zonas']))) return false;
        $area = trim((string)($u['area_trabajo'] ?? ''));
        return !(isset(SGS_AREAS_TRABAJO[$eq['area']]) && isset(SGS_AREAS_TRABAJO[$area]) && $area !== $eq['area']);
    }

    /** El usuario debe ser del equipo del líder (si quien actúa es un líder). */
    public function verificarEquipo(int $id, array $actor): void
    {
        $eq = $this->equipo($actor);
        if (!$eq) return;
        $u = $this->usuarios->obtener($id) ?? throw new ValidationException('Usuario no encontrado.');
        if (!$this->enEquipo($this->filaConZonas($u), $eq)) throw new ValidationException('Este usuario no está a su cargo.');
    }

    /** Alcance de quien consulta: null = todos; si no, su partner y sus zonas (null = todas sus zonas). */
    public function alcance(array $actor): ?array
    {
        if (Auth::can(Auth::PERM_USERS_MANAGE, $actor) || !empty($actor['is_win_directo'])) return null;
        // El jefe de operaciones ve a todo su partner; el resto del personal del partner, solo sus zonas.
        $zonas = ($actor['rol'] ?? '') === Auth::ROLE_JEFE_OPERACIONES ? null : sgsUserZones((int)($actor['id'] ?? 0));
        return ['partner_id' => (int)($actor['partner_id'] ?? 0), 'zonas' => $zonas];
    }

    /** $fila debe traer 'partner_id', 'zonas' y 'todas_zonas' ya calculados. */
    private function dentroDelAlcance(array $fila, ?array $alcance): bool
    {
        if ($alcance === null) return true;
        if ($alcance['partner_id'] < 1 || (int)($fila['partner_id'] ?? 0) !== $alcance['partner_id']) return false;
        if ($alcance['zonas'] === null || !empty($fila['todas_zonas'])) return true;
        return (bool)array_intersect($fila['zonas'] ?? [], $alcance['zonas']);
    }

    /** Varias filas con sus zonas: las adicionales de todas se leen en una sola consulta (2026-10-27, sistema liviano). */
    private function filasConZonas(array $filas): array
    {
        $adicionales = $this->usuarios->zonasAdicionalesDe(array_column($filas, 'id'));
        return array_map(fn($u) => $this->filaConZonas($u, $adicionales[(int)$u['id']] ?? []), $filas);
    }

    /** $adicionales: zonas adicionales ya leídas (null = leerlas ahora). */
    private function filaConZonas(array $u, ?array $adicionales = null): array
    {
        $u['zonas'] = $this->zonasDe($u, $adicionales);
        $u['todas_zonas'] = $this->esTodasZonas($u);
        return $u;
    }

    /** Usuario dentro del alcance de quien consulta, o error. */
    private function usuarioVisible(int $id, array $actor): array
    {
        $u = $this->usuarios->obtener($id) ?? throw new ValidationException('Usuario no encontrado.');
        if (!$this->dentroDelAlcance($this->filaConZonas($u), $this->alcance($actor))) throw new ValidationException('Este usuario no pertenece a su partner o a sus zonas.');
        return $u;
    }

    /** Estados de acceso para los contadores de Usuarios y perfiles (2026-10-15). */
    public const ESTADOS_ACCESO = ['con_acceso', 'por_ingresar', 'por_activar', 'sin_acceso', 'desactivados', 'bloqueados'];
    private const SIN_FILTROS = ['q' => '', 'perfil' => 0, 'estado' => '', 'organizacion' => '']; // todo el personal, para los indicadores

    public function listar(array $filtros, ?array $actor = null): array
    {
        $alcance = $actor ? $this->alcance($actor) : null;
        $eq = $actor ? $this->equipo($actor, true) : null; // líder: solo su equipo (2026-10-27)
        $f = [
            'q' => mb_substr(trim((string)($filtros['q'] ?? '')), 0, 80),
            'perfil' => max(0, (int)($filtros['perfil'] ?? 0)),
            'estado' => in_array($filtros['estado'] ?? '', ['activos', 'inactivos'], true) ? $filtros['estado'] : '',
            'organizacion' => (string)($filtros['organizacion'] ?? ''),
        ];
        // Estado de acceso (2026-10-15): cada persona está en uno; "bloqueados" se cuenta aparte (se superpone).
        $estadoAcceso = in_array($filtros['estado'] ?? '', self::ESTADOS_ACCESO, true) ? $filtros['estado'] : '';
        $conteos = array_fill_keys(array_merge(['todos'], self::ESTADOS_ACCESO), 0);
        $lista = $this->usuarios->listar($f);
        $bloqueados = array_flip(Auth::lockedAccountIds(array_column($lista, 'id')));
        $visibles = [];
        foreach ($this->filasConZonas($lista) as $fila) {
            if (!$this->dentroDelAlcance($fila, $alcance) || ($eq && !$this->enEquipo($fila, $eq))) continue;
            $fila['bloqueado'] = isset($bloqueados[(int)$fila['id']]);
            $fila['protegido'] = in_array((string)($fila['usuario'] ?? ''), Auth::USUARIOS_PROTEGIDOS, true);
            $fila['sin_acceso'] = trim((string)($fila['usuario'] ?? '')) === '';
            $fila['estado_acceso'] = $fila['sin_acceso'] ? 'sin_acceso'
                : ((int)$fila['activo'] !== 1 ? (!empty($fila['por_activar']) ? 'por_activar' : 'desactivados') : ($fila['ultimo_acceso'] ? 'con_acceso' : 'por_ingresar'));
            $fila['debe_cambiar_password'] = (int)($fila['debe_cambiar_password'] ?? 0) === 1;
            $conteos['todos']++;
            $conteos[$fila['estado_acceso']]++;
            if ($fila['bloqueado']) $conteos['bloqueados']++;
            if ($estadoAcceso === 'bloqueados' ? !$fila['bloqueado'] : ($estadoAcceso !== '' && $fila['estado_acceso'] !== $estadoAcceso)) continue;
            unset($fila['sede'], $fila['zona']);
            $visibles[] = $fila;
        }
        if ($eq) {
            $suyos = array_filter($this->filasConZonas($this->usuarios->listar(self::SIN_FILTROS)), fn($u) => $this->enEquipo($u, $eq));
            $activos = array_filter($suyos, fn($u) => (int)$u['activo'] === 1);
            $resumen = ['total' => count($suyos), 'activos' => count($activos), 'partners' => count(array_filter($activos, fn($u) => !in_array(mb_strtoupper(trim((string)$u['nombre_partner'])), ['', 'WIN', 'WIN DIRECTO'], true))),
                'administradores' => 0];
            $resumen['directos'] = $resumen['activos'] - $resumen['partners'];
        } elseif ($alcance === null) $resumen = array_map('intval', $this->usuarios->resumen());
        else {
            // Indicadores solo con el personal que esta persona puede ver.
            $todos = array_filter($this->filasConZonas($this->usuarios->listar(self::SIN_FILTROS)),
                fn($u) => $this->dentroDelAlcance($u, $alcance));
            $activos = array_filter($todos, fn($u) => (int)$u['activo'] === 1);
            $resumen = ['total' => count($todos), 'activos' => count($activos), 'directos' => 0, 'partners' => count($activos),
                'administradores' => 0];
        }
        return ['usuarios' => $visibles, 'resumen' => $resumen, 'conteos' => $conteos];
    }

    /** Ficha con datos personales (para quien solo ve o gestiona personal). */
    public function detallePersonal(int $id, array $actor): array
    {
        $u = $this->usuarioVisible($id, $actor);
        return ['id' => (int)$u['id'], 'dni' => $u['dni'], 'nombres' => $u['nombres'], 'apellidos' => $u['apellidos'], 'email' => $u['email'],
            'telefono_personal' => $u['telefono_personal'], 'telefono_corporativo' => $u['telefono_corporativo'], 'area_trabajo' => $u['area_trabajo'],
            'rol' => $u['rol'], 'perfil_nombre' => $u['perfil_nombre'], 'nombre_partner' => $u['nombre_partner'], 'zonas' => $this->zonasDe($u)];
    }

    /**
     * Agregar o editar personal: SOLO datos personales. Al crear, el trabajador queda "Sin acceso" (sin usuario, inactivo)
     * y se avisa a los administradores para que completen usuario, contraseña, rol y zonas.
     */
    public function guardarPersonal(array $in, int $id, array $actor): array
    {
        $d = UsuarioValidator::personal($in);
        $alcance = $this->alcance($actor);
        $previo = $id > 0 ? $this->usuarios->obtener($id) : null;
        $d['area_trabajo'] = UsuarioValidator::deLista($d['area_trabajo'], UsuarioValidator::AREAS, $previo['area_trabajo'] ?? null, 'area_trabajo', 'área de trabajo');
        if ($id > 0) {
            $u = $this->usuarioVisible($id, $actor);
            if ($u['rol'] === Auth::ROLE_ADMINISTRADOR && !Auth::can(Auth::PERM_USERS_MANAGE, $actor)) {
                throw new ValidationException('Los datos de un administrador solo los cambia otro administrador.');
            }
            if ($dup = $this->usuarios->existeDuplicado($d['dni'], $d['email'], (string)($u['usuario'] ?? ''), $id)) {
                throw new ValidationException("Ya existe otro usuario con el mismo $dup.", $dup === 'correo' ? 'email' : 'dni');
            }
            $this->usuarios->actualizarPersonal($id, $d);
            return ['id' => $id, 'nombre' => $d['nombres'] . ' ' . $d['apellidos'], 'nuevo' => false];
        }

        // Organización y zona del trabajador nuevo
        $zona = mb_strtoupper(trim((string)($in['zona'] ?? '')), 'UTF-8');
        if ($alcance !== null) {
            $d['partner_id'] = $alcance['partner_id'];
            $permitidas = $alcance['zonas'] ?? sgsOperationalDepartments();
            if (!in_array($zona, $permitidas, true)) throw new ValidationException('Elija una de sus zonas de trabajo.', 'zona');
        } else {
            $organizacion = ($in['organizacion'] ?? 'directo') === 'partner' ? 'partner' : 'directo';
            $d['partner_id'] = $organizacion === 'partner' ? (int)($in['partner_id'] ?? 0) : (int)($this->usuarios->partnerWinDirectoId() ?? 0);
            if ($organizacion === 'partner' && $d['partner_id'] < 1) throw new ValidationException('Seleccione el partner del trabajador.', 'partner_id');
            if ($zona !== '' && !in_array($zona, sgsOperationalDepartments(), true)) throw new ValidationException('Zona de trabajo no válida.', 'zona');
        }
        $d['sede'] = $zona !== '' ? sgsSiteFromDepartment($zona) : '';
        if ($dup = $this->usuarios->existeDuplicado($d['dni'], $d['email'], '', 0)) {
            throw new ValidationException("Ya existe otro usuario con el mismo $dup.", $dup === 'correo' ? 'email' : 'dni');
        }
        $this->pdo->beginTransaction();
        try {
            $nuevoId = $this->usuarios->crearPersonal($d, password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT));
            $nombre = $d['nombres'] . ' ' . $d['apellidos'];
            $this->usuarios->notificarAdministradores('Nuevo personal por completar',
                $nombre . ' fue registrado por ' . (($actor['nombre'] ?? '') ?: 'un usuario') . '. Asígnale usuario, contraseña, rol y zonas para darle acceso.',
                'index.php?page=usuarios');
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
        return ['id' => $nuevoId, 'nombre' => $nombre, 'nuevo' => true];
    }

    public function detalle(int $id): array
    {
        $u = $this->usuarios->obtener($id) ?? throw new ValidationException('Usuario no encontrado.');
        $esDirecto = empty($u['nombre_partner']) || in_array(mb_strtoupper(trim($u['nombre_partner'])), ['WIN', 'WIN DIRECTO'], true);
        return [
            'id' => (int)$u['id'], 'dni' => $u['dni'], 'nombres' => $u['nombres'], 'apellidos' => $u['apellidos'], 'usuario' => $u['usuario'],
            'email' => $u['email'], 'telefono_personal' => $u['telefono_personal'], 'telefono_corporativo' => $u['telefono_corporativo'],
            'rol' => $u['rol'], 'perfil_id' => (int)$u['perfil_id'], 'organizacion' => $esDirecto ? 'directo' : 'partner',
            'partner_id' => $esDirecto ? 0 : (int)$u['partner_id'],
            'cuenta_partner' => !$esDirecto && trim((string)($u['apellidos'] ?? '')) === '',
            'area_trabajo' => $u['area_trabajo'],
            'procesos' => array_values(array_filter(array_map('trim', explode(',', (string)($u['procesos_copiados'] ?? ''))))),
            'modalidad' => $u['modalidad'], 'turno' => $u['turno'], 'activo' => (int)$u['activo'],
            'zonas' => $this->zonasDe($u), 'todas_zonas' => $this->esTodasZonas($u),
            'empresas' => sgsUserEmpresas((int)$u['id']),
        ];
    }

    /** $quedaActivo = false (2026-10-26): un usuario nuevo, o al que se le da acceso, queda "Por activar" hasta que la
     *  cuenta principal lo active (UsuarioController decide según quién lo crea). */
    public function guardar(array $in, int $id, int $actorId, bool $quedaActivo = true, ?array $eq = null): array
    {
        $d = UsuarioValidator::usuario($in, $id === 0);
        // Perfil (2026-10-31): su tipo base es el rol del usuario. Sin perfil elegido: el perfil base del rol indicado.
        $d['perfil_id'] = $d['perfil_id'] ?: (in_array($d['rol'], UsuarioValidator::ROLES, true) ? (int)$this->perfiles->repositorio()->baseDeRol($d['rol']) : 0);
        $perfil = $d['perfil_id'] ? $this->perfiles->repositorio()->obtener($d['perfil_id']) : null;
        if (!$perfil) throw new ValidationException('Seleccione el perfil del usuario.', 'perfil_id');
        $d['rol'] = $perfil['rol_base'];
        // La cuenta principal (eplasencia) es siempre el máximo: solo un perfil de tipo Administrador (2026-10-31)
        if ($id > 0 && Auth::esProtegido($id) && $d['rol'] !== Auth::ROLE_ADMINISTRADOR) throw new ValidationException('La cuenta principal solo puede tener un perfil de tipo Administrador.', 'perfil_id');
        $organizacion = ($in['organizacion'] ?? 'directo') === 'partner' ? 'partner' : 'directo';
        if ($organizacion === 'partner') {
            if ($d['partner_id'] < 1) throw new ValidationException('Seleccione el partner (contrata) del usuario.', 'partner_id');
        } else {
            $d['partner_id'] = (int)($this->usuarios->partnerWinDirectoId() ?? 0);
        }


        // El jefe de operaciones ve todo su partner: no lleva zonas. Un perfil con "Sus zonas y su área" puede llevarlas: sin zonas ve todo.
        $operativo = $d['rol'] === Auth::ROLE_SUPERVISOR || $perfil['alcance'] === 'zonas';
        if ($d['rol'] === Auth::ROLE_SUPERVISOR && !$d['todas_zonas'] && !$d['zonas']) throw new ValidationException('Marque al menos una zona de trabajo (o "Todas las zonas"): define qué puede ver el usuario.', 'zonas');
        // La primera zona es la base; se guarda como sede porque el sistema de origen la usa. Las demás, como accesos adicionales.
        $d['sede'] = $d['todas_zonas'] ? 'PROVINCIAS' : ($d['zonas'] ? sgsSiteFromDepartment($d['zonas'][0]) : '');
        $zonasAdicionales = $d['todas_zonas'] ? [] : array_slice($d['zonas'], 1);
        if ($organizacion === 'partner' && !in_array($d['rol'], [Auth::ROLE_SUPERVISOR, Auth::ROLE_JEFE_OPERACIONES], true)) {
            throw new ValidationException('El personal de un partner solo puede tener un perfil de tipo Supervisor o Partner.', 'perfil_id');
        }
        if ($organizacion === 'directo' && $d['rol'] === Auth::ROLE_JEFE_OPERACIONES) {
            throw new ValidationException('Un perfil de tipo Partner es solo para personal de un partner.', 'perfil_id');
        }

        // Empresas que puede supervisar (2026-11-26, multiempresa): al menos una; el líder solo asigna las suyas.
        // Sin el campo (scripts y pruebas): un usuario nuevo queda con WIN y uno existente conserva las suyas.
        $empresas = array_key_exists('empresas', $in) ? sgsEmpresasValidas($in['empresas']) : ($id > 0 ? sgsUserEmpresas($id) : [SGS_EMPRESA_WIN]);
        if ($eq) $empresas = array_values(array_intersect($empresas, sgsUserEmpresas($actorId)));
        if (!$empresas) throw new ValidationException('Marque al menos una empresa que el usuario puede supervisar.', 'empresas');
        // Las empresas que el líder no ve se conservan (no las puede quitar).
        if ($eq && $id > 0) $empresas = array_values(array_unique(array_merge($empresas, array_diff(sgsUserEmpresas($id), sgsUserEmpresas($actorId)))));

        $completaAcceso = false;
        $previo = $id > 0 ? $this->usuarios->obtener($id) : null;
        $d['area_trabajo'] = UsuarioValidator::deLista($d['area_trabajo'], UsuarioValidator::AREAS, $previo['area_trabajo'] ?? null, 'area_trabajo', 'área de trabajo');
        if ($eq) $this->validarEquipo($d, $id, $eq);
        if ($id > 0) {
            $actual = $this->usuarios->obtener($id) ?? throw new ValidationException('Usuario no encontrado.');
            // Personal registrado "Sin acceso": al completarlo el administrador debe darle una contraseña; queda activo.
            $completaAcceso = trim((string)($actual['usuario'] ?? '')) === '';
            if ($completaAcceso && $d['password'] === '') throw new ValidationException('Asigne una contraseña para darle acceso al sistema.', 'password');
            if ($actual['rol'] === Auth::ROLE_ADMINISTRADOR && $d['rol'] !== Auth::ROLE_ADMINISTRADOR && $actual['activo'] && $this->usuarios->administradoresActivos($id) === 0) {
                throw new ValidationException('Es el único administrador activo: asigne primero otro administrador antes de cambiarle el perfil.', 'perfil_id');
            }
        }

        if ($d['usuario'] === '') {
            if (!empty($d['cuenta_partner']) || $d['apellidos'] === '') {
                $base = substr((string)preg_replace('/[^a-z0-9]/', '', mb_strtolower((string)(iconv('UTF-8', 'ASCII//TRANSLIT', $d['nombres']) ?: $d['nombres']))), 0, 18);
            } else {
                $base = mb_strtolower(mb_substr(iconv('UTF-8', 'ASCII//TRANSLIT', $d['nombres']) ?: $d['nombres'], 0, 1) . preg_replace('/[^a-z]/', '', mb_strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', explode(' ', $d['apellidos'])[0]) ?: '')));
            }
            $d['usuario'] = $this->usuarios->usuarioDisponible($base !== '' ? $base : 'usuario');
        }

        if ($dup = $this->usuarios->existeDuplicado($d['dni'], $d['email'], $d['usuario'], $id)) {
            throw new ValidationException("Ya existe otro usuario con el mismo $dup.", $dup === 'correo' ? 'email' : (in_array($dup, ['DNI', 'RUC'], true) ? 'dni' : 'usuario'));
        }

        $this->pdo->beginTransaction();
        try {
            if ($id > 0) {
                $this->usuarios->actualizar($id, $d);
                if ($d['password'] !== '') $this->usuarios->cambiarPassword($id, password_hash($d['password'], PASSWORD_DEFAULT), $d['pedir_cambio']);
                if ($completaAcceso) $quedaActivo ? $this->usuarios->activar($id) : $this->usuarios->dejarPorActivar($id);
            } else {
                $hash = password_hash($d['password'], PASSWORD_DEFAULT);
                $id = $this->usuarios->crear($d, $hash, $quedaActivo);
                if ($d['pedir_cambio']) $this->usuarios->cambiarPassword($id, $hash, true);
            }
            $this->usuarios->guardarZonas($id, $operativo ? $zonasAdicionales : [], $actorId);
            sgsGuardarEmpresas($this->pdo, 'usuario_empresas', $id, $empresas);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
        return ['id' => $id, 'usuario' => $d['usuario'], 'por_activar' => !$quedaActivo && ($previo === null || $completaAcceso),
            'nombre' => trim($d['nombres'] . ' ' . $d['apellidos'])];
    }

    /** Lo que registra o edita un líder debe quedar dentro de su equipo: perfiles que puede asignar, sus zonas y su área. */
    private function validarEquipo(array $d, int $id, array $eq): void
    {
        if ($id === $eq['id']) throw new ValidationException('Su propio perfil, zonas y área solo los cambia el administrador.');
        if ($id > 0) {
            $u = $this->usuarios->obtener($id) ?? throw new ValidationException('Usuario no encontrado.');
            if (!$this->enEquipo($this->filaConZonas($u), $eq)) throw new ValidationException('Este usuario no está a su cargo.');
        }
        // Personal sin acceso (sin perfil): solo se revisan zonas y área
        if ($d['perfil_id'] !== null && !in_array($d['perfil_id'], $eq['asignables'], true)) throw new ValidationException('Solo puede asignar los perfiles que su perfil permite.', 'perfil_id');
        if ($eq['zonas'] !== null) {
            if ($d['todas_zonas'] || !$d['zonas'] || array_diff($d['zonas'], $eq['zonas'])) {
                throw new ValidationException('Solo puede asignar sus zonas: ' . implode(', ', $eq['zonas']) . '.', 'zonas');
            }
        }
        if (isset(SGS_AREAS_TRABAJO[$eq['area']]) && $d['area_trabajo'] !== $eq['area']) {
            throw new ValidationException("Solo puede asignar su área de trabajo: {$eq['area']}.", 'area_trabajo');
        }
    }

    /**
     * Líder: registra o actualiza a alguien sin acceso al sistema (2026-10-27; p. ej. asistentes o analistas: casilla "Solo
     * registrar sus datos"). Solo guarda sus datos, su área, su organización y su zona (dentro de los límites del líder).
     */
    public function guardarSinAcceso(array $in, int $id, array $actor): array
    {
        $eq = $this->equipo($actor) ?? throw new ValidationException('No tiene permiso para registrar personal.');
        $d = UsuarioValidator::personal($in);
        $previo = $id > 0 ? $this->usuarios->obtener($id) : null;
        $d['area_trabajo'] = UsuarioValidator::deLista($d['area_trabajo'], UsuarioValidator::AREAS, $previo['area_trabajo'] ?? null, 'area_trabajo', 'área de trabajo');
        $zonas = array_values(array_filter(array_map(static fn($z) => mb_strtoupper(trim((string)$z), 'UTF-8'), (array)($in['zonas'] ?? []))));
        $this->validarEquipo(['perfil_id' => null, 'rol' => Auth::ROLE_SUPERVISOR, 'todas_zonas' => false, 'zonas' => $zonas,
            'area_trabajo' => $d['area_trabajo']], $id, $eq);
        if ($previo && trim((string)($previo['usuario'] ?? '')) !== '') throw new ValidationException('Esta persona tiene acceso al sistema: edítela con su perfil, no como personal sin acceso.');
        if ($dup = $this->usuarios->existeDuplicado($d['dni'], $d['email'], '', $id)) {
            throw new ValidationException("Ya existe otro usuario con el mismo $dup.", $dup === 'correo' ? 'email' : 'dni');
        }
        $nombre = $d['nombres'] . ' ' . $d['apellidos'];
        if ($id > 0) {
            $this->usuarios->actualizarPersonal($id, $d);
            return ['id' => $id, 'usuario' => '', 'nombre' => $nombre, 'por_activar' => false];
        }
        $partner = ($in['organizacion'] ?? 'directo') === 'partner';
        $d['partner_id'] = $partner ? (int)($in['partner_id'] ?? 0) : (int)($this->usuarios->partnerWinDirectoId() ?? 0);
        if ($partner && $d['partner_id'] < 1) throw new ValidationException('Seleccione el partner del trabajador.', 'partner_id');
        $d['sede'] = $zonas ? sgsSiteFromDepartment($zonas[0]) : '';
        $nuevo = $this->usuarios->crearPersonal($d, password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT));
        return ['id' => $nuevo, 'usuario' => '', 'nombre' => $nombre, 'por_activar' => false];
    }

    /** Aviso en la campana de la cuenta principal (si existe). */
    public function avisarCuentaPrincipal(string $titulo, string $mensaje): void
    {
        $principal = Auth::cuentaPrincipalId();
        if ($principal) $this->pdo->prepare('INSERT INTO notificaciones (usuario_id, titulo, mensaje, url_destino) VALUES (:u, :t, :m, :url)')
            ->execute([':u' => $principal, ':t' => $titulo, ':m' => $mensaje, ':url' => 'index.php?page=usuarios']);
    }

    public function cambiarEstado(int $id, bool $activo, int $actorId): void
    {
        $u = $this->usuarios->obtener($id) ?? throw new ValidationException('Usuario no encontrado.');
        if (!$activo && $id === $actorId) throw new ValidationException('No puede desactivar su propia cuenta.');
        if (!$activo && $u['rol'] === Auth::ROLE_ADMINISTRADOR && $this->usuarios->administradoresActivos($id) === 0) {
            throw new ValidationException('Es el único administrador activo: el sistema quedaría sin administrador.');
        }
        $this->usuarios->cambiarEstado($id, $activo);
    }

    /** ¿Es un usuario nuevo que espera que la cuenta principal lo active? (el líder no lo activa, 2026-12-28) */
    public function esPorActivar(int $id): bool
    {
        return (int)($this->usuarios->obtener($id)['por_activar'] ?? 0) === 1;
    }

    /** Restablece la contraseña. Si no se envía una, genera una temporal segura y la devuelve una sola vez. */
    public function restablecerPassword(int $id, string $nueva = '', bool $pedirCambio = true): string
    {
        $this->usuarios->obtener($id) ?? throw new ValidationException('Usuario no encontrado.');
        if ($nueva === '') $nueva = self::passwordTemporal();
        UsuarioValidator::password($nueva);
        $this->usuarios->cambiarPassword($id, password_hash($nueva, PASSWORD_DEFAULT), $pedirCambio);
        Auth::unlockAccount($id); // una contraseña nueva también libera el bloqueo por intentos
        return $nueva;
    }

    public function cambiarPasswordPropia(int $id, string $actual, string $nueva): void
    {
        $hash = $this->usuarios->passwordHash($id);
        if ($hash === null || !password_verify($actual, $hash)) throw new ValidationException('La contraseña actual no es correcta.', 'actual');
        if ($actual === $nueva) throw new ValidationException('La nueva contraseña debe ser distinta de la actual.', 'nueva');
        UsuarioValidator::password($nueva);
        $this->usuarios->cambiarPassword($id, password_hash($nueva, PASSWORD_DEFAULT)); // quita el cambio obligatorio
        if (session_status() === PHP_SESSION_ACTIVE && (int)($_SESSION['user_id'] ?? 0) === $id) unset($_SESSION['debe_cambiar_password']);
    }

    /**
     * Foto de perfil propia. Se guarda en la carpeta compartida con el sistema de origen
     * (uploads/avatars, columna usuarios.avatar) para que ambos muestren la misma foto.
     */
    public function cambiarFotoPropia(int $id, array $file): string
    {
        require_once BACKEND_PATH . '/config/uploads.php';
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) throw new ValidationException('Seleccione una imagen.', 'foto');
        try {
            $ok = validateUploadedFile($file, ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'], 3 * 1024 * 1024);
        } catch (RuntimeException $e) {
            throw new ValidationException('La foto debe ser JPG, PNG o WEBP de hasta 3 MB.', 'foto');
        }
        $dim = @getimagesize($file['tmp_name']);
        if (!$dim || $dim[0] < 32 || $dim[1] < 32 || $dim[0] > 6000 || $dim[1] > 6000) throw new ValidationException('La imagen no es válida.', 'foto');
        $dir = SHARED_FILES_PATH . '/uploads/avatars/';
        if (!is_dir($dir) && !@mkdir($dir, 0750, true)) throw new RuntimeException('No existe la carpeta de fotos.');
        $name = randomUploadName('avatar_user_' . $id . '_', $ok['extension']);
        if (!move_uploaded_file($file['tmp_name'], $dir . $name)) throw new RuntimeException('No se pudo guardar la foto.');
        $anterior = $this->usuarios->avatar($id);
        $this->usuarios->cambiarAvatar($id, 'uploads/avatars/' . $name);
        $this->borrarFotoAnterior($id, $anterior);
        return 'uploads/avatars/' . $name;
    }

    public function quitarFotoPropia(int $id): void
    {
        $anterior = $this->usuarios->avatar($id);
        $this->usuarios->cambiarAvatar($id, null);
        $this->borrarFotoAnterior($id, $anterior);
    }

    /** Solo borra archivos propios del usuario dentro de uploads/avatars (nunca otra ruta). */
    private function borrarFotoAnterior(int $id, ?string $ruta): void
    {
        if (!$ruta || !preg_match('#^uploads/avatars/(avatar_user_' . $id . '_[A-Za-z0-9]+\.(?:jpe?g|png|webp))$#', $ruta, $m)) return;
        $path = SHARED_FILES_PATH . '/uploads/avatars/' . $m[1];
        if (is_file($path)) @unlink($path);
    }

    /** Zonas de trabajo efectivas: departamento de la sede + accesos adicionales (sin repetir). */
    private function zonasDe(array $u, ?array $adicionales = null): array
    {
        if ($this->esTodasZonas($u)) return [];
        $base = mb_strtoupper(operationalDepartmentFromSite((string)(($u['sede'] ?? '') ?: ($u['zona'] ?? ''))), 'UTF-8');
        $zonas = $base !== '' && $base !== 'PROVINCIAS' ? [$base] : [];
        foreach ($adicionales ?? $this->usuarios->zonasAdicionales((int)$u['id']) as $z) if (!in_array($z, $zonas, true)) $zonas[] = $z;
        return $zonas;
    }

    private function esTodasZonas(array $u): bool
    {
        return operationalDepartmentFromSite((string)(($u['sede'] ?? '') ?: ($u['zona'] ?? ''))) === 'PROVINCIAS';
    }

    public static function passwordTemporal(): string
    {
        $a = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz'; $n = '23456789'; $s = '#$%&*?';
        $p = '';
        for ($i = 0; $i < 9; $i++) $p .= $a[random_int(0, strlen($a) - 1)];
        for ($i = 0; $i < 3; $i++) $p .= $n[random_int(0, strlen($n) - 1)];
        return $p . $s[random_int(0, strlen($s) - 1)];
    }
}
