# Instalación de la base de datos desde cero

**Lo más simple: `00_instalacion_completa.sql`** trae todas las tablas y sus datos en un solo archivo: seleccionar la base en phpMyAdmin → Importar ese archivo, y listo.

O, si se prefiere por partes, ejecutar **en orden de número**, uno por uno: phpMyAdmin → seleccionar la base → pestaña **Importar**, o por consola:
`mysql -u usuario -p NOMBRE_BASE < 02_tabla_xxx.sql`

Los scripts **no fijan el nombre de la base**. `01_crear_base.sql` solo hace falta si la base no existe; en un hosting la base se crea desde el panel y ese paso se omite.
Cada tabla va después de las tablas de las que depende, por eso el orden importa. Cada archivo indica en su cabecera de cuáles depende.

Se instalan **42 tablas**: con sus datos actuales (usuarios, permisos, partners, técnicos, vehículos, catálogos y penalidades) y **vacías** las de ingresos (supervisiones, observaciones, checklists, turnos, notificaciones).

| Archivo | Tabla | Datos |
|---|---|---|
| `01_crear_base.sql` | base vacía | — |
| `02_tabla_catalogo_trabajos.sql` | `catalogo_trabajos`: Listas que se eligen en las pantallas: trabajos de Postventa, solución aplicada / cierre técnico y listas de Casos de visita técnica | 119 registros |
| `03_tabla_categorias_observacion.sql` | `categorias_observacion`: Categorías de observación | 6 registros |
| `04_tabla_empresas.sql` | `empresas`: Empresas que se supervisan (WIN, Ultra, Perú Fibra); WIN = 1 | 3 registros |
| `05_tabla_login_attempts.sql` | `login_attempts`: Intentos de ingreso (bloqueo a los 3 fallidos) | vacía |
| `06_tabla_partners.sql` | `partners`: Contratas; WIN DIRECTO = personal propio | 24 registros |
| `07_tabla_perfiles.sql` | `perfiles`: Perfiles de acceso: tipo base, alcance y permisos (2026-10-31) | 15 registros |
| `08_tabla_sgs_migracion.sql` | `sgs_migracion`: Cambios de base de datos ya aplicados (los registra 07_SCRIPTS/migrar.php) | vacía |
| `09_tabla_tipificaciones_cancelacion.sql` | `tipificaciones_cancelacion`: Motivos de cancelación (los del Excel de pendientes se agregan solos) | 35 registros |
| `10_tabla_ubigeo.sql` | `ubigeo`: Departamentos, provincias y distritos de operación | 120 registros |
| `11_tabla_vehiculos.sql` | `vehiculos`: Vehículos de las cuadrillas | 435 registros |
| `12_tabla_partner_empresas.sql` | `partner_empresas`: Empresas para las que trabaja cada contrata (muchos a muchos) | 24 registros |
| `13_tabla_perfil_asignables.sql` | `perfil_asignables`: Perfiles que puede asignar quien tiene el perfil | 50 registros |
| `14_tabla_perfil_permisos.sql` | `perfil_permisos`: Permisos de cada perfil (Auth::permissionCatalog) | 321 registros |
| `15_tabla_subopciones_observacion.sql` | `subopciones_observacion`: Tipificaciones de observación con gravedad y penalidad | 84 registros |
| `16_tabla_usuarios.sql` | `usuarios`: Usuarios del sistema (personal WIN y de partners) | 32 registros |
| `17_tabla_asistencia_ajustes.sql` | `asistencia_ajustes`: Correcciones del administrador en la matriz de asistencia | vacía |
| `18_tabla_asistencia_supervisores.sql` | `asistencia_supervisores`: Turnos de los supervisores: inicio, fin y horas | vacía |
| `19_tabla_ausencias_supervisores.sql` | `ausencias_supervisores`: Vacaciones, descansos médicos y licencias de los supervisores (Mi turno) | vacía |
| `20_tabla_casos_vt.sql` | `casos_vt`: Casos de visita técnica: Avería, Post venta y Back Office (2026-12-24, por ahora solo Lima) | vacía |
| `21_tabla_casos_vt_receptores.sql` | `casos_vt_receptores`: Casos VT: supervisores de escritorio que reciben la bandeja; vacía = la ven todos (2026-12-28) | vacía |
| `22_tabla_examen_convocatorias.sql` | `examen_convocatorias`: Links generales de examen (un link para un grupo de técnicos) | vacía |
| `23_tabla_lluvias_cortes_programados.sql` | `lluvias_cortes_programados`: Horarios del corte de lluvias en Teams (Clima) | 2 registros |
| `24_tabla_lluvias_zona.sql` | `lluvias_zona`: Lluvia avisada por los supervisores en su zona (línea de tiempo) | vacía |
| `25_tabla_tecnicos.sql` | `tecnicos`: Técnicos por partner: líderes (T1) y de apoyo (T2) | 908 registros |
| `26_tabla_usuario_departamentos_acceso.sql` | `usuario_departamentos_acceso`: Zonas adicionales que puede ver cada usuario | 19 registros |
| `27_tabla_usuario_empresas.sql` | `usuario_empresas`: Empresas que puede supervisar cada usuario (por defecto WIN) | 32 registros |
| `28_tabla_asistencia_eventos.sql` | `asistencia_eventos`: Pausas dentro del turno (almuerzo, reunión, capacitación) | vacía |
| `29_tabla_casos_vt_atenciones.sql` | `casos_vt_atenciones`: Casos VT: cuándo el supervisor de campo atendió cada caso, para la línea de tiempo (2026-12-29) | vacía |
| `30_tabla_casos_vt_historial.sql` | `casos_vt_historial`: Historial de cada caso de visita técnica: quién, qué y cuándo (2026-12-24) | vacía |
| `31_tabla_examen_convocatoria_tecnicos.sql` | `examen_convocatoria_tecnicos`: Técnicos de cada link general de examen | vacía |
| `32_tabla_examen_enlaces.sql` | `examen_enlaces`: Links de examen enviados a los técnicos | vacía |
| `33_tabla_supervisiones.sql` | `supervisiones`: Supervisiones de campo y órdenes pendientes asignadas | vacía |
| `34_tabla_checklist_vigente.sql` | `checklist_vigente`: Último estado de cada ítem del checklist técnico por cuadrilla (técnico líder) | vacía |
| `35_tabla_checklists_tecnicos.sql` | `checklists_tecnicos`: Checklist de cuadrilla por supervisión | vacía |
| `36_tabla_documentos_vencimiento.sql` | `documentos_vencimiento`: Vencimientos de la cuadrilla: SOAT, revisión técnica, extintor (vehículo) y brevete (técnico líder), con historial | vacía |
| `37_tabla_examen_respuestas.sql` | `examen_respuestas`: Resultado de cada pregunta de los exámenes rendidos | vacía |
| `38_tabla_observaciones_supervision.sql` | `observaciones_supervision`: Observaciones en campo, descargos del partner y plazos | vacía |
| `39_tabla_rescate_seguimientos.sql` | `rescate_seguimientos`: Historial del rescate de cada pendiente (inicio, avances, reasignación y cierre) | vacía |
| `40_tabla_supervision_coordenadas_historial.sql` | `supervision_coordenadas_historial`: Cambios de ubicación GPS de cada supervisión | vacía |
| `41_tabla_supervision_estado_historial.sql` | `supervision_estado_historial`: Cambios de estado de cada supervisión (horas reales de inicio y fin) | vacía |
| `42_tabla_checklist_respuestas.sql` | `checklist_respuestas`: Criterios evaluados en cada checklist | vacía |
| `43_tabla_notificaciones.sql` | `notificaciones`: Avisos a los usuarios | vacía |

Si la base no trae ningún administrador, crear el primero (no es SQL), desde la carpeta del sistema:
`php 07_SCRIPTS/crear_administrador.php <DNI> <usuario> <correo> "<Nombres>" "<Apellidos>"`

**Verificar:** `php 07_SCRIPTS/auditar_bd.php` → 42 tablas y ALTO: 0.

**Importante:** solo para una base **nueva**. En una base con datos, los cambios se aplican con `php 07_SCRIPTS/migrar.php`.
Los `.sql` de esta carpeta llevan datos reales (usuarios, DNI) y no se suben a git. Se regeneran con `php 07_SCRIPTS/generar_instalacion.php`.
