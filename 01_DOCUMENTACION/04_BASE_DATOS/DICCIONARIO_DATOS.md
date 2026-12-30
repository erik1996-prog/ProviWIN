# Diccionario de datos — SGS

Generado por `07_SCRIPTS/generar_instalacion.php` el 2026-12-30 desde la base. **No editar a mano**: la descripción de cada tabla es su comentario en la base.
Diagrama de relaciones: `04_DATABASE/03_ESTRUCTURA/diagrama_relaciones.svg`.

| # | Tabla | Para qué sirve | En la instalación |
|---|---|---|---|
| 1 | [`catalogo_trabajos`](#catalogo_trabajos) | Listas que se eligen en las pantallas: trabajos de Postventa, solución aplicada / cierre técnico y listas de Casos de visita técnica | 119 registros |
| 2 | [`categorias_observacion`](#categorias_observacion) | Categorías de observación | 6 registros |
| 3 | [`empresas`](#empresas) | Empresas que se supervisan (WIN, Ultra, Perú Fibra); WIN = 1 | 3 registros |
| 4 | [`login_attempts`](#login_attempts) | Intentos de ingreso (bloqueo a los 3 fallidos) | vacía |
| 5 | [`partners`](#partners) | Contratas; WIN DIRECTO = personal propio | 24 registros |
| 6 | [`perfiles`](#perfiles) | Perfiles de acceso: tipo base, alcance y permisos (2026-10-31) | 15 registros |
| 7 | [`sgs_migracion`](#sgs_migracion) | Cambios de base de datos ya aplicados (los registra 07_SCRIPTS/migrar.php) | vacía |
| 8 | [`tipificaciones_cancelacion`](#tipificaciones_cancelacion) | Motivos de cancelación (los del Excel de pendientes se agregan solos) | 35 registros |
| 9 | [`ubigeo`](#ubigeo) | Departamentos, provincias y distritos de operación | 120 registros |
| 10 | [`vehiculos`](#vehiculos) | Vehículos de las cuadrillas | 430 registros |
| 11 | [`partner_empresas`](#partner_empresas) | Empresas para las que trabaja cada contrata (muchos a muchos) | 24 registros |
| 12 | [`perfil_asignables`](#perfil_asignables) | Perfiles que puede asignar quien tiene el perfil | 50 registros |
| 13 | [`perfil_permisos`](#perfil_permisos) | Permisos de cada perfil (Auth::permissionCatalog) | 319 registros |
| 14 | [`subopciones_observacion`](#subopciones_observacion) | Tipificaciones de observación con gravedad y penalidad | 84 registros |
| 15 | [`usuarios`](#usuarios) | Usuarios del sistema (personal WIN y de partners) | 31 registros |
| 16 | [`asistencia_ajustes`](#asistencia_ajustes) | Correcciones del administrador en la matriz de asistencia | vacía |
| 17 | [`asistencia_supervisores`](#asistencia_supervisores) | Turnos de los supervisores: inicio, fin y horas | vacía |
| 18 | [`ausencias_supervisores`](#ausencias_supervisores) | Vacaciones, descansos médicos y licencias de los supervisores (Mi turno) | vacía |
| 19 | [`casos_vt`](#casos_vt) | Casos de visita técnica: Avería, Post venta y Back Office (2026-12-24, por ahora solo Lima) | vacía |
| 20 | [`casos_vt_receptores`](#casos_vt_receptores) | Casos VT: supervisores de escritorio que reciben la bandeja; vacía = la ven todos (2026-12-28) | vacía |
| 21 | [`examen_convocatorias`](#examen_convocatorias) | Links generales de examen (un link para un grupo de técnicos) | vacía |
| 22 | [`lluvias_cortes_programados`](#lluvias_cortes_programados) | Horarios del corte de lluvias en Teams (Clima) | 2 registros |
| 23 | [`lluvias_zona`](#lluvias_zona) | Lluvia avisada por los supervisores en su zona (línea de tiempo) | vacía |
| 24 | [`tecnicos`](#tecnicos) | Técnicos por partner: líderes (T1) y de apoyo (T2) | 888 registros |
| 25 | [`usuario_departamentos_acceso`](#usuario_departamentos_acceso) | Zonas adicionales que puede ver cada usuario | 17 registros |
| 26 | [`usuario_empresas`](#usuario_empresas) | Empresas que puede supervisar cada usuario (por defecto WIN) | 31 registros |
| 27 | [`asistencia_eventos`](#asistencia_eventos) | Pausas dentro del turno (almuerzo, reunión, capacitación) | vacía |
| 28 | [`casos_vt_atenciones`](#casos_vt_atenciones) | Casos VT: cuándo el supervisor de campo atendió cada caso, para la línea de tiempo (2026-12-29) | vacía |
| 29 | [`casos_vt_historial`](#casos_vt_historial) | Historial de cada caso de visita técnica: quién, qué y cuándo (2026-12-24) | vacía |
| 30 | [`examen_convocatoria_tecnicos`](#examen_convocatoria_tecnicos) | Técnicos de cada link general de examen | vacía |
| 31 | [`examen_enlaces`](#examen_enlaces) | Links de examen enviados a los técnicos | vacía |
| 32 | [`supervisiones`](#supervisiones) | Supervisiones de campo y órdenes pendientes asignadas | vacía |
| 33 | [`checklist_vigente`](#checklist_vigente) | Último estado de cada ítem del checklist técnico por cuadrilla (técnico líder) | vacía |
| 34 | [`checklists_tecnicos`](#checklists_tecnicos) | Checklist de cuadrilla por supervisión | vacía |
| 35 | [`documentos_vencimiento`](#documentos_vencimiento) | Vencimientos de la cuadrilla: SOAT, revisión técnica, extintor (vehículo) y brevete (técnico líder), con historial | vacía |
| 36 | [`examen_respuestas`](#examen_respuestas) | Resultado de cada pregunta de los exámenes rendidos | vacía |
| 37 | [`observaciones_supervision`](#observaciones_supervision) | Observaciones en campo, descargos del partner y plazos | vacía |
| 38 | [`rescate_seguimientos`](#rescate_seguimientos) | Historial del rescate de cada pendiente (inicio, avances, reasignación y cierre) | vacía |
| 39 | [`supervision_coordenadas_historial`](#supervision_coordenadas_historial) | Cambios de ubicación GPS de cada supervisión | vacía |
| 40 | [`supervision_estado_historial`](#supervision_estado_historial) | Cambios de estado de cada supervisión (horas reales de inicio y fin) | vacía |
| 41 | [`checklist_respuestas`](#checklist_respuestas) | Criterios evaluados en cada checklist | vacía |
| 42 | [`notificaciones`](#notificaciones) | Avisos a los usuarios | vacía |

### `catalogo_trabajos`
Listas que se eligen en las pantallas: trabajos de Postventa, solución aplicada / cierre técnico y listas de Casos de visita técnica

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `id` | int(11) | no | PK |  |
| `lista` | varchar(30) | no |  | postventa / cierre_tecnico / vt_solicitud / vt_motivo / vt_autorizacion |
| `nombre` | varchar(150) | no |  |  |
| `activo` | tinyint(1) | no |  |  |
| `orden` | int(11) | no |  |  |
| `fecha_creacion` | timestamp | no |  |  |

### `categorias_observacion`
Categorías de observación

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `id` | int(11) | no | PK |  |
| `nombre_categoria` | varchar(100) | no |  |  |

### `empresas`
Empresas que se supervisan (WIN, Ultra, Perú Fibra); WIN = 1

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `id` | int(11) | no | PK |  |
| `nombre` | varchar(60) | no | Única |  |
| `estado` | tinyint(1) | no |  |  |
| `orden` | tinyint(3) unsigned | no |  |  |

### `login_attempts`
Intentos de ingreso (bloqueo a los 3 fallidos)

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `fingerprint` | char(64) | no | PK |  |
| `attempts` | smallint(5) unsigned | no |  |  |
| `first_attempt_at` | datetime | no |  |  |
| `last_attempt_at` | datetime | no |  |  |
| `blocked_until` | datetime | sí |  |  |

### `partners`
Contratas; WIN DIRECTO = personal propio

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `id` | int(11) | no | PK |  |
| `nombre_partner` | varchar(150) | no |  |  |
| `ruc` | varchar(11) | sí |  |  |
| `estado` | tinyint(1) | sí |  |  |
| `fecha_registro` | datetime | sí |  |  |

### `perfiles`
Perfiles de acceso: tipo base, alcance y permisos (2026-10-31)

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `id` | int(11) | no | PK |  |
| `nombre` | varchar(60) | no | Única |  |
| `codigo` | varchar(10) | no | Única |  |
| `descripcion` | varchar(255) | sí |  |  |
| `rol_base` | varchar(30) | no |  | Tipo base: Administrador, Gerente, Coordinador, Jefe de operaciones o Supervisor |
| `alcance` | enum('todo','zonas','propio') | no |  | Qué datos ve: todo el país, sus zonas y su área, o solo lo suyo |
| `fecha_registro` | datetime | no |  |  |
| `fecha_actualizacion` | datetime | no |  |  |

### `sgs_migracion`
Cambios de base de datos ya aplicados (los registra 07_SCRIPTS/migrar.php)

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `archivo` | varchar(120) | no | PK | Carpeta del cambio en 04_DATABASE/02_CAMBIOS |
| `fecha_aplicacion` | datetime | no |  |  |

### `tipificaciones_cancelacion`
Motivos de cancelación (los del Excel de pendientes se agregan solos)

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `id` | int(11) | no | PK |  |
| `descripcion` | varchar(200) | no | Única |  |
| `estado` | tinyint(1) | no |  |  |
| `fecha_registro` | datetime | no |  |  |

### `ubigeo`
Departamentos, provincias y distritos de operación

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `id` | int(11) | no | PK |  |
| `departamento` | varchar(100) | no |  |  |
| `provincia` | varchar(100) | no |  |  |
| `distrito` | varchar(100) | no |  |  |
| `segmento_servicio` | enum('Regular','ZAV') | no |  | Segmento del servicio del distrito: ZAV (Zona de Alto Valor) o Regular |

### `vehiculos`
Vehículos de las cuadrillas

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `id` | int(11) | no | PK |  |
| `placa` | varchar(10) | no | Única |  |
| `tipo` | enum('Minivan','Auto','Moto','Otro') | sí |  |  |
| `estado_conservacion` | enum('Mal estado','Regular','Buen estado') | sí |  | Último estado registrado del vehículo (sale por defecto en la siguiente supervisión) |
| `marca` | varchar(100) | sí |  |  |
| `modelo` | varchar(100) | sí |  |  |
| `anio` | smallint(5) unsigned | sí |  |  |
| `soat` | enum('Vigente','No vigente') | sí |  |  |
| `soat_vencimiento` | date | sí |  |  |
| `revision_tecnica` | enum('Vigente','No vigente') | sí |  |  |
| `revision_tecnica_vencimiento` | date | sí |  |  |
| `extintor_vencimiento` | date | sí |  |  |
| `fecha_registro` | datetime | no |  |  |
| `fecha_actualizacion` | datetime | sí |  |  |

### `partner_empresas`
Empresas para las que trabaja cada contrata (muchos a muchos) · Depende de: `empresas`, `partners`

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `partner_id` | int(11) | no | PK |  |
| `empresa_id` | int(11) | no | PK |  |

### `perfil_asignables`
Perfiles que puede asignar quien tiene el perfil · Depende de: `perfiles`

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `perfil_id` | int(11) | no | PK |  |
| `asignable_id` | int(11) | no | PK |  |

### `perfil_permisos`
Permisos de cada perfil (Auth::permissionCatalog) · Depende de: `perfiles`

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `perfil_id` | int(11) | no | PK |  |
| `permiso` | varchar(100) | no | PK |  |

### `subopciones_observacion`
Tipificaciones de observación con gravedad y penalidad · Depende de: `categorias_observacion`

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `id` | int(11) | no | PK |  |
| `categoria_id` | int(11) | no | FK → `categorias_observacion` |  |
| `descripcion_subopcion` | varchar(200) | no |  |  |
| `gravedad` | enum('Media','Grave','Muy Grave') | no |  |  |
| `penalidad_monto` | decimal(10,2) | no |  |  |
| `accion_adicional` | varchar(255) | sí |  |  |

### `usuarios`
Usuarios del sistema (personal WIN y de partners) · Depende de: `partners`, `perfiles`

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `id` | int(11) | no | PK |  |
| `dni` | varchar(11) | sí | Única | DNI (8 dígitos), RUC del partner (11 dígitos) o NULL en cuentas de partner sin documento |
| `nombres` | varchar(100) | sí |  |  |
| `apellidos` | varchar(100) | sí |  |  |
| `usuario` | varchar(50) | sí | Única |  |
| `nombre_completo` | varchar(200) | no |  |  |
| `email` | varchar(150) | no | Única |  |
| `telefono_personal` | varchar(20) | sí |  |  |
| `telefono_corporativo` | varchar(20) | sí |  |  |
| `turno` | varchar(30) | sí |  |  |
| `modalidad` | varchar(30) | sí |  |  |
| `sede` | varchar(100) | sí |  |  |
| `password_hash` | varchar(255) | no |  |  |
| `password_admin_encrypted` | text | sí |  |  |
| `rol` | enum('Administrador','Gerente','Coordinador','Supervisor','SGA','SGI','Jefe de operaciones') | no |  |  |
| `perfil_id` | int(11) | sí | FK → `perfiles` | Perfil de acceso (perfiles.id); rol = su tipo base |
| `area_trabajo` | varchar(100) | sí |  |  |
| `zona` | varchar(100) | sí |  |  |
| `procesos_copiados` | text | sí |  |  |
| `observacion` | text | sí |  |  |
| `partner_id` | int(11) | sí | FK → `partners` |  |
| `activo` | tinyint(1) | sí |  |  |
| `por_activar` | tinyint(1) | no |  | Espera que la cuenta principal lo active (no puede ingresar) |
| `fecha_cese` | date | sí |  | Día en que se desactivó al usuario (Matriz de asistencia: C = cesado desde ese día) |
| `ultimo_acceso` | datetime | sí |  | Último inicio de sesión correcto en SGS |
| `debe_cambiar_password` | tinyint(1) | no |  | 1 = al ingresar debe cambiar su contraseña (temporal) |
| `fecha_creacion` | datetime | sí |  |  |
| `avatar` | varchar(255) | sí |  |  |
| `novedad_vista` | int(11) | no |  | Última novedad del sistema que el usuario ya vio (config/novedades.php) |

### `asistencia_ajustes`
Correcciones del administrador en la matriz de asistencia · Depende de: `usuarios`

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `id` | int(11) | no | PK |  |
| `supervisor_id` | int(11) | no | FK → `usuarios` |  |
| `fecha` | date | no |  |  |
| `codigo` | enum('A','V','LSG','LG','DM','SUB','LPF','LP','D','FT','C') | no |  |  |
| `comentario` | varchar(200) | sí |  |  |
| `usuario_id` | int(11) | sí | FK → `usuarios` | Quién hizo la corrección |
| `actualizado_en` | datetime | no |  |  |

### `asistencia_supervisores`
Turnos de los supervisores: inicio, fin y horas · Depende de: `usuarios`

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `id` | int(11) | no | PK |  |
| `supervisor_id` | int(11) | no | FK → `usuarios` |  |
| `fecha` | date | no |  |  |
| `inicio_turno` | datetime | no |  |  |
| `fin_turno` | datetime | sí |  |  |
| `horas_trabajadas` | decimal(5,2) | sí |  |  |
| `horas_almuerzo` | decimal(4,2) | sí |  |  |
| `horas_extras` | decimal(5,2) | sí |  |  |
| `en_capacitacion` | tinyint(1) | sí |  |  |
| `estado_turno` | enum('En turno','Fuera de turno','En break','En capacitación','En almuerzo','En reunión','Vacaciones','Descanso Médico','Licencia Paternidad','Permiso Fallecimiento','En remoto') | sí |  |  |
| `fecha_registro` | datetime | sí |  |  |
| `latitud_inicio` | varchar(50) | sí |  |  |
| `longitud_inicio` | varchar(50) | sí |  |  |
| `latitud_fin` | varchar(50) | sí |  |  |
| `longitud_fin` | varchar(50) | sí |  |  |
| `latitud_actual` | varchar(50) | sí |  | Última ubicación del día enviada por el celular en turno (mapa de escritorio) |
| `longitud_actual` | varchar(50) | sí |  | Última ubicación del día enviada por el celular en turno (mapa de escritorio) |
| `precision_actual` | smallint(5) unsigned | sí |  | Precisión en metros de esa ubicación |
| `ubicacion_actualizada` | datetime | sí |  | Cuándo llegó esa ubicación |
| `observaciones` | text | sí |  |  |

### `ausencias_supervisores`
Vacaciones, descansos médicos y licencias de los supervisores (Mi turno) · Depende de: `usuarios`

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `id` | int(11) | no | PK |  |
| `supervisor_id` | int(11) | no | FK → `usuarios` |  |
| `tipo` | enum('Vacaciones','Descanso médico','Licencia por paternidad','Licencia por fallecimiento','Licencia sin goce de haber','Licencia con goce de haber','Subsidio') | no |  |  |
| `fecha_inicio` | date | no |  |  |
| `fecha_fin` | date | no |  |  |
| `comentario` | varchar(300) | sí |  |  |
| `sustento` | varchar(120) | sí |  | Archivo en 11_PRIVADO/ausencias (privado) |
| `estado` | enum('Pendiente','Aprobada','Rechazada','Anulada') | no |  |  |
| `revisado_por` | int(11) | sí | FK → `usuarios` |  |
| `revisado_en` | datetime | sí |  |  |
| `motivo_revision` | varchar(300) | sí |  | Motivo del rechazo o de la anulación |
| `creado_en` | datetime | no |  |  |

### `casos_vt`
Casos de visita técnica: Avería, Post venta y Back Office (2026-12-24, por ahora solo Lima) · Depende de: `usuarios`

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `id` | int(11) | no | PK |  |
| `tipo` | enum('Avería','Post venta','Back Office') | no |  | Tipo de VT |
| `registrado_por` | int(11) | no | FK → `usuarios` | Usuario que registró el caso |
| `escritorio_id` | int(11) | sí | FK → `usuarios` | Supervisor de escritorio a cargo; NULL = en la bandeja de escritorio |
| `departamento` | varchar(100) | no |  | Ubicación del cliente, validada contra ubigeo (por ahora solo Lima) |
| `provincia` | varchar(100) | no |  |  |
| `distrito` | varchar(100) | no |  |  |
| `direccion` | varchar(250) | no |  |  |
| `latitud` | decimal(10,7) | sí |  | Coordenada del cliente (Avería y Post venta) |
| `longitud` | decimal(10,7) | sí |  |  |
| `orden_id` | varchar(20) | sí |  | Avería y Post venta: OrdenId de Phoenix |
| `tipo_trabajo` | varchar(120) | sí |  |  |
| `ticket` | varchar(60) | sí |  | Ticket cliente (Phoenix) |
| `phoenix_orden` | varchar(20) | sí |  | Última orden del ticket en Phoenix (la de número más alto) |
| `phoenix_estado` | varchar(60) | sí |  | Estado de esa orden en Phoenix (Agendada, Iniciada, Finalizada, Cancelada, Anulada…) |
| `phoenix_desde` | datetime | sí |  | Desde cuándo tiene ese estado, según el historial de Phoenix |
| `phoenix_ordenes` | smallint(6) | sí |  | Cuántas órdenes tiene el ticket en Phoenix (0 = no está en Phoenix) |
| `phoenix_revisado` | datetime | sí |  | Última consulta a Phoenix (vacío = aún no se consulta) |
| `phoenix_intento` | datetime | sí |  | Último intento de consulta, aunque Phoenix no respondiera: ordena la vuelta para que ningún ticket la trabe |
| `partner` | varchar(120) | sí |  |  |
| `cuadrilla` | varchar(150) | sí |  |  |
| `detalle_cuadrilla` | text | sí |  | Lo que reporta el técnico |
| `motivo_cancelacion` | varchar(150) | sí |  | catalogo_trabajos, lista vt_motivo |
| `solicitante_nombre` | varchar(120) | sí |  | Back Office: nombre de quien hace la solicitud (dato personal) |
| `solicitante_dni` | char(8) | sí |  | Back Office: DNI de quien hace la solicitud (dato personal) |
| `es_cliente_win` | tinyint(1) | sí |  | Back Office: 1 = es cliente WIN |
| `solicitud` | varchar(150) | sí |  | Back Office: tipo de solicitud (catalogo_trabajos, lista vt_solicitud) |
| `detalle_solicitud` | text | sí |  | Back Office: todo lo que indica el solicitante |
| `compete_win` | enum('Sí','No','No determinado') | sí |  | Back Office: lo define escritorio |
| `estado_escritorio` | varchar(60) | sí |  | Estado del supervisor de escritorio; NULL = Por revisar |
| `detalle_escritorio` | text | sí |  |  |
| `fecha_visita` | date | sí |  | Fecha programada de visita que da escritorio |
| `autorizacion` | varchar(150) | sí |  | Autorización a brindar que da escritorio (lista vt_autorizacion) |
| `supervisor_id` | int(11) | sí | FK → `usuarios` | Supervisor de campo a cargo: solo con «Derivado a supervisor de campo» |
| `asignado_en` | datetime | sí |  |  |
| `estado_campo` | varchar(60) | sí |  | Estado del supervisor de campo; NULL = Pendiente de atención |
| `detalle_campo` | text | sí |  |  |
| `fecha_visita_campo` | date | sí |  |  |
| `autorizacion_campo` | varchar(150) | sí |  |  |
| `validacion_campo` | enum('Por validar','Confirmado') | sí |  | Validación de escritorio o del líder técnico del estado de campo |
| `motivo_devolucion` | text | sí |  | Último motivo con que escritorio devolvió el estado de campo |
| `validado_por` | int(11) | sí | FK → `usuarios` |  |
| `validado_en` | datetime | sí |  |  |
| `version` | int(11) | no |  | Sube con cada cambio: así no se pisa el cambio de otra persona |
| `fecha_registro` | datetime | no |  | Fecha de asignación: cuando se registró |
| `fecha_actualizacion` | datetime | no |  |  |

### `casos_vt_receptores`
Casos VT: supervisores de escritorio que reciben la bandeja; vacía = la ven todos (2026-12-28) · Depende de: `usuarios`

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `usuario_id` | int(11) | no | PK | Supervisor de escritorio que recibe la bandeja (Back Office y casos sin escritorio) |
| `asignado_por` | int(11) | sí | FK → `usuarios` | Quién lo eligió (líder técnico) |
| `fecha_registro` | datetime | no |  |  |

### `examen_convocatorias`
Links generales de examen (un link para un grupo de técnicos) · Depende de: `usuarios`

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `id` | int(11) | no | PK |  |
| `token_hash` | char(64) | no | Única | SHA-256 del código del link general (el código no se guarda) |
| `titulo` | varchar(150) | no |  |  |
| `examen` | varchar(40) | no |  | Examen que trae el link (banco de preguntas) |
| `filtro` | varchar(255) | sí |  | Filtros de Cuadrillas con los que se armó el grupo |
| `generado_por` | int(11) | sí | FK → `usuarios` | Usuario que generó el link |
| `creado_en` | datetime | no |  |  |
| `vence_en` | datetime | no |  |  |
| `anulado_en` | datetime | sí |  |  |
| `anulado_por` | int(11) | sí | FK → `usuarios` |  |

### `lluvias_cortes_programados`
Horarios del corte de lluvias en Teams (Clima) · Depende de: `usuarios`

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `id` | int(11) | no | PK |  |
| `hora` | time | no | Única | Hora de Lima en que se envía cada día |
| `activo` | tinyint(1) | no |  |  |
| `ultimo_envio` | datetime | sí |  | Último envío hecho (no se repite el mismo día) |
| `creado_por` | int(11) | sí | FK → `usuarios` |  |
| `creado_en` | datetime | no |  |  |

### `lluvias_zona`
Lluvia avisada por los supervisores en su zona (línea de tiempo) · Depende de: `usuarios`

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `id` | int(11) | no | PK |  |
| `departamento` | varchar(100) | no |  | Zona donde llueve |
| `inicio` | datetime | no |  |  |
| `fin` | datetime | sí |  | NULL = sigue lloviendo |
| `reportado_por` | int(11) | no | FK → `usuarios` |  |
| `comentario_inicio` | varchar(150) | sí |  | Qué hacía quien avisó la lluvia |
| `observacion` | varchar(200) | sí |  | Comentario que escribió el supervisor al avisar la lluvia |
| `cerrado_por` | int(11) | sí | FK → `usuarios` |  |
| `comentario_fin` | varchar(150) | sí |  | Qué hacía quien la cerró |

### `tecnicos`
Técnicos por partner: líderes (T1) y de apoyo (T2) · Depende de: `empresas`, `partners`, `usuarios`, `vehiculos`

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `id` | int(11) | no | PK |  |
| `nombre_tecnico` | varchar(255) | no | Única |  |
| `dni` | varchar(20) | sí | Única |  |
| `tipo_tecnico` | tinyint(1) | sí |  |  |
| `celular` | varchar(15) | sí |  |  |
| `observacion` | text | sí |  |  |
| `estado_operativo` | enum('Habilitado','Inhabilitado','Blacklist') | no |  |  |
| `fecha_registro` | datetime | sí |  |  |
| `fecha_actualizacion` | datetime | sí |  |  |
| `partner_id` | int(11) | sí | FK → `partners` |  |
| `empresa_id` | int(11) | no | FK → `empresas` | Operadora de la cuadrilla (empresas): WIN=1 viene de Phoenix; Ultra=2 y Perú Fibra=3 son manuales |
| `provincia` | varchar(100) | sí |  | Provincia de trabajo (tal como viene en el Excel de técnicos líderes) |
| `departamento` | varchar(100) | sí |  | Zona: departamento de la provincia; filtra los técnicos en el formulario de supervisión |
| `usuario_id` | int(11) | sí | FK → `usuarios` |  |
| `vehiculo_id` | int(11) | sí | FK → `vehiculos` |  |
| `apoyo_id` | int(11) | sí | FK → `tecnicos` | Técnico de apoyo (T2) habitual del líder: sale por defecto en la siguiente supervisión |

### `usuario_departamentos_acceso`
Zonas adicionales que puede ver cada usuario · Depende de: `usuarios`

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `id` | int(10) unsigned | no | PK |  |
| `usuario_id` | int(11) | no | FK → `usuarios` |  |
| `departamento` | varchar(100) | no |  |  |
| `activo` | tinyint(1) | no |  |  |
| `otorgado_por` | int(11) | sí | FK → `usuarios` |  |
| `fecha_registro` | datetime | no |  |  |
| `fecha_actualizacion` | datetime | no |  |  |

### `usuario_empresas`
Empresas que puede supervisar cada usuario (por defecto WIN) · Depende de: `empresas`, `usuarios`

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `usuario_id` | int(11) | no | PK |  |
| `empresa_id` | int(11) | no | PK |  |

### `asistencia_eventos`
Pausas dentro del turno (almuerzo, reunión, capacitación) · Depende de: `asistencia_supervisores`

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `id` | int(11) | no | PK |  |
| `asistencia_id` | int(11) | no | FK → `asistencia_supervisores` |  |
| `tipo_evento` | enum('almuerzo','reunion','capacitacion','campo','remoto') | no |  |  |
| `inicio_evento` | datetime | no |  |  |
| `fin_evento` | datetime | sí |  |  |
| `duracion_minutos` | int(11) | sí |  |  |
| `nota` | varchar(255) | sí |  |  |
| `latitud` | varchar(50) | sí |  |  |
| `longitud` | varchar(50) | sí |  |  |
| `created_at` | datetime | sí |  |  |

### `casos_vt_atenciones`
Casos VT: cuándo el supervisor de campo atendió cada caso, para la línea de tiempo (2026-12-29) · Depende de: `casos_vt`, `usuarios`

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `id` | int(11) | no | PK |  |
| `caso_id` | int(11) | no | FK → `casos_vt` | Caso VT atendido |
| `supervisor_id` | int(11) | no | FK → `usuarios` | Supervisor de campo que lo atendió |
| `inicio` | datetime | no |  | Cuándo inició el caso (botón «Iniciar caso») |
| `fin` | datetime | sí |  | Cuándo terminó; NULL = lo sigue atendiendo |
| `resultado` | varchar(80) | sí |  | Estado de campo con que terminó, o por qué se cerró sin estado |

### `casos_vt_historial`
Historial de cada caso de visita técnica: quién, qué y cuándo (2026-12-24) · Depende de: `casos_vt`, `usuarios`

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `id` | int(11) | no | PK |  |
| `caso_id` | int(11) | no | FK → `casos_vt` |  |
| `usuario_id` | int(11) | no | FK → `usuarios` |  |
| `accion` | varchar(1000) | no |  | Qué hizo, en una frase |
| `interno` | tinyint(1) | no |  | 1 = no se muestra a Back Office (estados de campo sin confirmar, devoluciones) |
| `fecha_registro` | datetime | no |  |  |

### `examen_convocatoria_tecnicos`
Técnicos de cada link general de examen · Depende de: `examen_convocatorias`, `tecnicos`

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `id` | int(11) | no | PK |  |
| `convocatoria_id` | int(11) | no | FK → `examen_convocatorias` |  |
| `tecnico_id` | int(11) | no | FK → `tecnicos` |  |
| `tipo` | tinyint(1) | no |  | 1 = técnico líder (T1), 2 = técnico de apoyo (T2) |
| `ingreso_en` | datetime | sí |  | Primera vez que entró con su DNI |
| `sesion_hash` | char(64) | sí |  | Huella de la llave del equipo con el que rinde |
| `inicio_en` | datetime | sí |  | Cuándo empezó a responder (corre el tiempo) |
| `preguntas` | longtext | sí |  | Preguntas que le tocaron y orden de alternativas (JSON) |
| `respuestas` | longtext | sí |  | Respuestas guardadas mientras rinde (JSON) |
| `usado_en` | datetime | sí |  | Examen rendido: ya no puede volver a entrar |
| `correctas` | tinyint(3) unsigned | sí |  |  |
| `total_preguntas` | tinyint(3) unsigned | sí |  |  |
| `nota` | decimal(5,2) | sí |  | Porcentaje de aciertos (0 a 100) |
| `aprobado` | tinyint(1) | sí |  |  |
| `segundos` | smallint(5) unsigned | sí |  | Tiempo que usó |

### `examen_enlaces`
Links de examen enviados a los técnicos · Depende de: `usuarios`, `tecnicos`

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `id` | int(11) | no | PK |  |
| `tecnico_id` | int(11) | no | FK → `tecnicos` | Técnico que rinde el examen (T1 o T2) |
| `token_hash` | char(64) | no | Única | SHA-256 del código del link (el código no se guarda) |
| `titulo` | varchar(150) | no |  |  |
| `generado_por` | int(11) | sí | FK → `usuarios` | Usuario que generó el link |
| `creado_en` | datetime | no |  |  |
| `vence_en` | datetime | no |  |  |
| `abierto_en` | datetime | sí |  | Primera vez que el técnico abrió el link |
| `usado_en` | datetime | sí |  | Examen rendido: el link ya no sirve |
| `anulado_en` | datetime | sí |  |  |
| `anulado_por` | int(11) | sí | FK → `usuarios` |  |

### `supervisiones`
Supervisiones de campo y órdenes pendientes asignadas · Depende de: `usuarios`, `empresas`, `partners`, `tecnicos`, `tipificaciones_cancelacion`, `vehiculos`

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `id` | int(11) | no | PK |  |
| `codigo_supervision` | varchar(30) | no | Única |  |
| `fecha_registro` | datetime | sí |  |  |
| `fecha_carga` | datetime | sí |  | Cuándo se subió la pendiente por Excel (solo órdenes importadas) |
| `supervisor_id` | int(11) | no | FK → `usuarios` |  |
| `asignado_por` | int(11) | sí | FK → `usuarios` |  |
| `fecha_asignacion` | datetime | sí |  |  |
| `estado_atencion_partner` | enum('Pendiente','Atendida') | no |  |  |
| `observacion_atencion_partner` | text | sí |  |  |
| `partner_cancelacion_incorrecta` | tinyint(1) | sí |  | Resultado del supervisor del partner al atender: cancelación incorrecta (1) o correcta (0) |
| `fecha_atencion_partner` | datetime | sí |  |  |
| `zona_asignacion` | varchar(100) | sí |  |  |
| `derivacion_orden` | enum('Autogestión','Mesa de supervisión','Líder','Coordinador','Gerente') | no |  |  |
| `tipo_servicio` | enum('Regular','ZAV') | no |  |  |
| `departamento` | varchar(100) | no |  |  |
| `provincia` | varchar(100) | no |  |  |
| `distrito` | varchar(100) | no |  |  |
| `direccion` | varchar(255) | sí |  | Dirección del cliente (carga de cancelaciones o Phoenix) |
| `cliente_nombre` | varchar(200) | sí |  |  |
| `cliente_dni` | varchar(12) | sí |  |  |
| `ticket_codigo` | varchar(50) | sí |  |  |
| `pedido_codigo` | varchar(50) | sí |  |  |
| `numero_orden` | varchar(30) | sí |  |  |
| `fecha_cancelacion` | date | sí |  |  |
| `tipo_supervision_inicial` | enum('En caliente','En frío','Remota') | no |  |  |
| `partner_id` | int(11) | sí | FK → `partners` |  |
| `empresa_id` | int(11) | no | FK → `empresas` |  |
| `tecnico1_nombre` | varchar(200) | sí |  |  |
| `tecnico1_dni` | varchar(8) | sí |  |  |
| `tecnico2_nombre` | varchar(200) | sí |  |  |
| `tecnico2_dni` | varchar(8) | sí |  |  |
| `brevete_poseedor` | enum('Tecnico 1','Tecnico 2','Ninguno') | sí |  |  |
| `unidad_tipo` | enum('Minivan','Auto','Moto','Otro') | sí |  |  |
| `unidad_placa` | varchar(10) | sí |  |  |
| `unidad_soat` | enum('Vigente','No vigente') | sí |  |  |
| `unidad_revision_tecnica` | enum('Vigente','No vigente') | sí |  |  |
| `unidad_estado_conservacion` | enum('Mal estado','Regular','Buen estado') | sí |  |  |
| `clasificacion_supervision` | varchar(100) | no |  |  |
| `area_servicio` | varchar(100) | no |  |  |
| `sub_tipo_atencion` | varchar(150) | sí |  |  |
| `observacion_servicio` | text | sí |  |  |
| `estado_servicio_caliente` | enum('Finalizada','Cancelada') | sí |  |  |
| `es_cancelacion` | tinyint(1) | sí |  |  |
| `origen_importacion` | tinyint(1) | no |  |  |
| `observacion_previa` | text | sí |  |  |
| `estado_cancelacion` | varchar(60) | sí |  |  |
| `rescate_estado` | enum('En rescate','Rescatado','No rescatado') | sí |  | Rescate de la pendiente: en curso o su resultado |
| `rescate_responsable_id` | int(11) | sí | FK → `usuarios` | Supervisor directo a cargo del rescate |
| `rescate_inicio` | datetime | sí |  | Cuándo se tomó como rescate |
| `rescate_fin` | datetime | sí |  | Cuándo se cerró el rescate |
| `tipificacion_cancelacion` | varchar(200) | sí | FK → `tipificaciones_cancelacion` |  |
| `tipificacion_tecnico_correcta` | tinyint(1) | sí |  |  |
| `tipificacion_corregida_supervisor` | varchar(200) | sí | FK → `tipificaciones_cancelacion` |  |
| `estado_supervision` | enum('Pendiente','Iniciada','En proceso','Finalizada') | no |  |  |
| `prioridad_alta` | tinyint(1) | no |  | Pendiente marcada como prioridad alta (sale primero en Pendientes de los supervisores directos) |
| `latitud` | varchar(50) | sí |  |  |
| `longitud` | varchar(50) | sí |  |  |
| `foto_servicio_1` | varchar(255) | sí |  |  |
| `foto_servicio_comentario_1` | varchar(500) | sí |  |  |
| `foto_servicio_2` | varchar(255) | sí |  |  |
| `foto_servicio_comentario_2` | varchar(500) | sí |  |  |
| `foto_servicio_3` | varchar(255) | sí |  |  |
| `foto_servicio_comentario_3` | varchar(500) | sí |  |  |
| `tecnico1_id` | int(11) | sí | FK → `tecnicos` |  |
| `tecnico2_id` | int(11) | sí | FK → `tecnicos` |  |
| `vehiculo_id` | int(11) | sí | FK → `vehiculos` |  |
| `datos_pendiente` | longtext | sí |  | Copia (JSON) de la pendiente al iniciarla: si se cancela, vuelve a este estado. Se borra al finalizar. |

### `checklist_vigente`
Último estado de cada ítem del checklist técnico por cuadrilla (técnico líder) · Depende de: `usuarios`, `supervisiones`, `tecnicos`

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `tecnico_id` | int(11) | no | PK |  |
| `criterio` | varchar(255) | no | PK |  |
| `estado` | enum('Bueno','Regular','Malo','No tiene','Sí','No','Para cambio','No revisado','Mal estado','No amerita') | no |  |  |
| `observacion` | varchar(500) | sí |  |  |
| `foto_evidencia` | varchar(255) | sí |  |  |
| `supervision_id` | int(11) | sí | FK → `supervisiones` |  |
| `actualizado_por` | int(11) | sí | FK → `usuarios` |  |
| `fecha_creacion` | datetime | no |  |  |
| `fecha_actualizacion` | datetime | no |  |  |

### `checklists_tecnicos`
Checklist de cuadrilla por supervisión · Depende de: `supervisiones`, `usuarios`

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `id` | int(11) | no | PK |  |
| `supervision_id` | int(11) | sí | FK → `supervisiones` |  |
| `supervisor_id` | int(11) | no | FK → `usuarios` |  |
| `tecnico_nombre` | varchar(200) | no |  |  |
| `tecnico_dni` | varchar(12) | no |  |  |
| `unidad_tipo` | varchar(30) | no |  |  |
| `unidad_placa` | varchar(15) | no |  |  |
| `brevete_poseedor` | varchar(200) | sí |  |  |
| `observacion_general` | text | sí |  |  |
| `firma_supervisor` | varchar(255) | sí |  |  |
| `respuesta_general_partner` | text | sí |  |  |
| `fecha_respuesta_partner` | datetime | sí |  |  |
| `respondido_por_partner` | int(11) | sí |  |  |
| `estado_respuesta` | enum('Pendiente','En revisión','Validado','Penalizado','Reabierto') | no |  |  |
| `anulado` | tinyint(1) | no |  |  |
| `anulado_motivo` | varchar(500) | sí |  |  |
| `anulado_por` | int(11) | sí |  |  |
| `anulado_en` | datetime | sí |  |  |
| `sustentacion_evaluacion` | text | sí |  |  |
| `fecha_evaluacion` | datetime | sí |  |  |
| `evaluado_por` | int(11) | sí |  |  |
| `fecha_registro` | datetime | sí |  |  |
| `fecha_limite_respuesta` | datetime | sí |  |  |

### `documentos_vencimiento`
Vencimientos de la cuadrilla: SOAT, revisión técnica, extintor (vehículo) y brevete (técnico líder), con historial · Depende de: `tecnicos`, `usuarios`, `supervisiones`, `vehiculos`

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `id` | int(11) | no | PK |  |
| `tipo` | enum('SOAT','Revisión técnica','Extintor','Brevete') | no |  |  |
| `vehiculo_id` | int(11) | sí | FK → `vehiculos` | SOAT, revisión técnica y extintor |
| `tecnico_id` | int(11) | sí | FK → `tecnicos` | Brevete (técnico líder) |
| `fecha_inicio` | date | no |  | Emisión del documento o última recarga del extintor |
| `fecha_vencimiento` | date | no |  |  |
| `foto` | varchar(255) | no |  | Foto del documento (evidencia) |
| `origen` | enum('Supervisión','Cuadrillas') | no |  |  |
| `supervision_id` | int(11) | sí | FK → `supervisiones` | Supervisión en la que se actualizó (si fue desde el checklist) |
| `aplicado` | tinyint(1) | no |  | 0 = registrado en una supervisión en proceso: se asigna a la cuadrilla al finalizarla |
| `lider_id` | int(11) | sí | FK → `tecnicos` | Cuadrilla (técnico líder) en ese momento |
| `departamento` | varchar(100) | sí |  | Zona en ese momento |
| `registrado_por` | int(11) | sí | FK → `usuarios` |  |
| `registrado_en` | datetime | no |  |  |

### `examen_respuestas`
Resultado de cada pregunta de los exámenes rendidos · Depende de: `examen_convocatoria_tecnicos`

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `id` | int(11) | no | PK |  |
| `participacion_id` | int(11) | no | FK → `examen_convocatoria_tecnicos` | examen_convocatoria_tecnicos.id |
| `pregunta` | varchar(20) | no |  | Código de la pregunta en el banco |
| `tema` | varchar(60) | no |  |  |
| `correcta` | tinyint(1) | no |  |  |
| `respondida` | tinyint(1) | no |  |  |

### `observaciones_supervision`
Observaciones en campo, descargos del partner y plazos · Depende de: `categorias_observacion`, `usuarios`, `subopciones_observacion`, `supervisiones`

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `id` | int(11) | no | PK |  |
| `supervision_id` | int(11) | no | FK → `supervisiones` |  |
| `creado_por` | int(11) | sí | FK → `usuarios` |  |
| `gravedad` | enum('Leve','Media','Grave','Muy Grave') | no |  |  |
| `categoria_id` | int(11) | no | FK → `categorias_observacion` |  |
| `subopcion_id` | int(11) | no | FK → `subopciones_observacion` |  |
| `detalle_observacion` | text | no |  |  |
| `foto_1` | varchar(255) | sí |  |  |
| `foto_comentario_1` | varchar(500) | sí |  |  |
| `foto_2` | varchar(255) | sí |  |  |
| `foto_comentario_2` | varchar(500) | sí |  |  |
| `foto_3` | varchar(255) | sí |  |  |
| `foto_comentario_3` | varchar(500) | sí |  |  |
| `fecha_registro` | datetime | sí |  |  |
| `fecha_limite_respuesta` | datetime | no |  |  |
| `plazo_subsanacion_dias` | tinyint(3) unsigned | no |  |  |
| `subsanacion_inmediata` | tinyint(1) | no |  |  |
| `estado_respuesta` | enum('Pendiente','Respondido','En revisión','Penalidad Directa','Apelación Aprobada','Apelación Rechazada','Levantamiento validado','Levantamiento rechazado') | sí |  |  |
| `penalidad_motivo` | varchar(20) | sí |  |  |
| `anulado` | tinyint(1) | no |  |  |
| `anulado_motivo` | varchar(500) | sí |  |  |
| `anulado_por` | int(11) | sí |  |  |
| `anulado_en` | datetime | sí |  |  |
| `respuesta_partner` | text | sí |  |  |
| `descargo_foto_1` | varchar(255) | sí |  |  |
| `descargo_comentario_1` | varchar(500) | sí |  |  |
| `descargo_foto_2` | varchar(255) | sí |  |  |
| `descargo_comentario_2` | varchar(500) | sí |  |  |
| `descargo_foto_3` | varchar(255) | sí |  |  |
| `descargo_comentario_3` | varchar(500) | sí |  |  |
| `fecha_respuesta_partner` | datetime | sí |  |  |
| `respondido_por_partner` | int(11) | sí |  |  |
| `evaluacion_supervisor` | varchar(50) | sí |  |  |
| `sustentacion_evaluacion` | text | sí |  |  |
| `fecha_evaluacion` | datetime | sí |  |  |
| `evaluado_por` | int(11) | sí |  |  |

### `rescate_seguimientos`
Historial del rescate de cada pendiente (inicio, avances, reasignación y cierre) · Depende de: `supervisiones`, `usuarios`

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `id` | int(11) | no | PK |  |
| `supervision_id` | int(11) | no | FK → `supervisiones` |  |
| `usuario_id` | int(11) | sí | FK → `usuarios` |  |
| `tipo` | enum('Atención del partner','Validación','Inicio','Avance','Reasignación','Cierre') | no |  |  |
| `comentario` | text | sí |  |  |
| `foto` | varchar(255) | sí |  |  |
| `fecha` | datetime | no |  |  |

### `supervision_coordenadas_historial`
Cambios de ubicación GPS de cada supervisión · Depende de: `usuarios`, `supervisiones`

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `id` | bigint(20) unsigned | no | PK |  |
| `supervision_id` | int(11) | no | FK → `supervisiones` |  |
| `latitud_anterior` | varchar(50) | sí |  |  |
| `longitud_anterior` | varchar(50) | sí |  |  |
| `latitud_nueva` | varchar(50) | sí |  |  |
| `longitud_nueva` | varchar(50) | sí |  |  |
| `cambiado_por` | int(11) | sí | FK → `usuarios` |  |
| `fecha_registro` | datetime | no |  |  |

### `supervision_estado_historial`
Cambios de estado de cada supervisión (horas reales de inicio y fin) · Depende de: `usuarios`, `supervisiones`

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `id` | bigint(20) unsigned | no | PK |  |
| `supervision_id` | int(11) | no | FK → `supervisiones` |  |
| `estado_anterior` | varchar(40) | sí |  |  |
| `estado_nuevo` | varchar(40) | no |  |  |
| `cambiado_por` | int(11) | sí | FK → `usuarios` |  |
| `comentario` | varchar(500) | sí |  |  |
| `fecha_cambio` | datetime | no |  |  |

### `checklist_respuestas`
Criterios evaluados en cada checklist · Depende de: `checklists_tecnicos`

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `id` | int(11) | no | PK |  |
| `checklist_id` | int(11) | no | FK → `checklists_tecnicos` |  |
| `criterio` | varchar(255) | no |  |  |
| `estado` | enum('Bueno','Regular','Malo','No tiene','Sí','No','Para cambio','No revisado','Mal estado','No amerita') | no |  |  |
| `observacion` | varchar(500) | sí |  |  |
| `foto_evidencia` | varchar(255) | sí |  |  |
| `descargo_foto` | varchar(255) | sí |  |  |
| `descargo_comentario` | varchar(500) | sí |  |  |

### `notificaciones`
Avisos a los usuarios · Depende de: `observaciones_supervision`, `usuarios`

| Columna | Tipo | Nulo | Clave | Descripción |
|---|---|---|---|---|
| `id` | int(11) | no | PK |  |
| `usuario_id` | int(11) | no | FK → `usuarios` |  |
| `observacion_id` | int(11) | sí | FK → `observaciones_supervision` |  |
| `titulo` | varchar(160) | no |  |  |
| `mensaje` | varchar(500) | no |  |  |
| `url_destino` | varchar(255) | sí |  |  |
| `leida` | tinyint(1) | no |  |  |
| `fecha_registro` | datetime | no |  |  |
| `fecha_lectura` | datetime | sí |  |  |
