<?php
// 02_BACKEND/src/config/novedades.php - Recorrido "El sistema se actualizó" (2026-11-08, pedido del usuario).
// CADA IMPLEMENTACIÓN NUEVA agrega aquí una entrada al final, con el siguiente id:
//   id (creciente), fecha (aaaa-mm-dd), icono (Bootstrap Icons), titulo, texto ("Ahora puedes…"), url y puede: solo la ve
//   quien puede usarla.
// Sale al iniciar sesión, a pantalla completa, hasta que el usuario lo termina u omite (usuarios.novedad_vista). No se avisa
// lo anterior a la creación del usuario ni lo que tenga más de SGS_NOVEDADES_DIAS. Sistema liviano: una consulta por ingreso.
// Pantalla: layouts/novedades.php + assets/js/novedades.js. Se marca como visto con api/novedades.php.
const SGS_NOVEDADES_DIAS = 30;

function sgsNovedades(): array {
    return [
        ['id' => 1, 'fecha' => '2026-11-05', 'icono' => 'bi-ui-checks', 'titulo' => 'Exámenes de 10 preguntas y por tema',
         'texto' => 'Ahora el examen tiene 10 preguntas y, al generar el link, eliges los temas: trabajo en altura o manejo defensivo. También puedes generar el link de una sola cuadrilla.',
         'url' => 'index.php?page=cuadrillas', 'puede' => static fn(array $u): bool => Auth::puede(Auth::PERM_EXAMENES_EDIT, $u)],
        ['id' => 2, 'fecha' => '2026-11-05', 'icono' => 'bi-broadcast', 'titulo' => 'Seguimiento en vivo de los exámenes',
         'texto' => 'Ahora puedes ver quién está rindiendo, quién terminó y quién falta, y en qué preguntas falló cada técnico para reforzarlo.',
         'url' => 'index.php?page=examenes', 'puede' => static fn(array $u): bool => Auth::puede(Auth::PERM_EXAMENES_VIEW, $u)],
        ['id' => 3, 'fecha' => '2026-11-08', 'icono' => 'bi-geo-alt', 'titulo' => 'Órdenes cercanas',
         'texto' => 'Ahora, en Supervisiones, puedes ver las órdenes iniciadas hoy más cerca de ti, con la ruta en Google Maps.',
         'url' => 'index.php?page=supervision_lista', 'puede' => static fn(array $u): bool => Auth::puedeOrdenesCercanas($u) && getenv('WINBO_USUARIO')],
        ['id' => 4, 'fecha' => '2026-11-08', 'icono' => 'bi-shield-check', 'titulo' => 'Permisos separados de los indicadores',
         'texto' => 'Ahora puedes dar "Avisar lluvias" (en Mi turno) y "Generar links de examen" (en Técnicos y cuadrillas) sin dar acceso a los indicadores de Clima y Exámenes.',
         'url' => 'index.php?page=usuarios', 'puede' => static fn(array $u): bool => Auth::puede(Auth::PERM_USERS_MANAGE, $u)],
        ['id' => 5, 'fecha' => '2026-11-10', 'icono' => 'bi-people-fill', 'titulo' => 'Corregir y eliminar cuadrillas',
         'texto' => 'Ahora, en Técnicos y cuadrillas, puedes corregir la nomenclatura y el partner del técnico líder y, si tienes el permiso, eliminar una cuadrilla.',
         'url' => 'index.php?page=cuadrillas', 'puede' => static fn(array $u): bool => Auth::puede(Auth::PERM_CUADRILLAS_EDIT, $u)],
        ['id' => 6, 'fecha' => '2026-11-10', 'icono' => 'bi-ui-checks-grid', 'titulo' => 'Cada pantalla con su permiso',
         'texto' => 'Ahora en Permisos cada pantalla va por separado y dice si es de Registro, Indicador o Gestión: por ejemplo, Registro de lluvias aparte del indicador Clima, y Monitor de turnos, Control y recurrencia y Órdenes cercanas con su propio permiso.',
         'url' => 'index.php?page=usuarios', 'puede' => static fn(array $u): bool => Auth::puede(Auth::PERM_USERS_MANAGE, $u)],
        ['id' => 7, 'fecha' => '2026-11-11', 'icono' => 'bi-person-check', 'titulo' => 'Acciones de administrador en Permisos',
         'texto' => 'Ahora puedes dar por perfil lo que antes era solo del administrador: corregir supervisiones, rescates de otros, filtrar por supervisor, observaciones de otros, reabrir turnos y enviar el corte de lluvias a Teams.',
         'url' => 'index.php?page=usuarios', 'puede' => static fn(array $u): bool => Auth::puede(Auth::PERM_USERS_MANAGE, $u)],
        ['id' => 8, 'fecha' => '2026-11-11', 'icono' => 'bi-arrow-up-circle', 'titulo' => 'Pasar un T2 a técnico líder',
         'texto' => 'Ahora, al registrar un técnico líder (T1) con el DNI de un técnico de apoyo (T2), el sistema te ofrece pasarlo a T1 con su mismo registro e historial, aunque lo hayas eliminado.',
         'url' => 'index.php?page=cuadrillas', 'puede' => static fn(array $u): bool => Auth::puede(Auth::PERM_CUADRILLAS_IMPORT, $u)],
        ['id' => 9, 'fecha' => '2026-11-11', 'icono' => 'bi-intersect', 'titulo' => 'Unir técnicos duplicados',
         'texto' => 'Ahora, si una persona quedó registrada como T1 y como T2, puedes unirla en un solo registro con todo su historial desde la ventana del T2, y pasar un T1 a T2.',
         'url' => 'index.php?page=cuadrillas&vista=apoyo', 'puede' => static fn(array $u): bool => Auth::puede(Auth::PERM_CUADRILLAS_MERGE, $u)],
        ['id' => 11, 'fecha' => '2026-11-13', 'icono' => 'bi-moon-stars', 'titulo' => 'Tu sesión dura todo el día',
         'texto' => 'Ahora tu sesión ya no se cierra a las 4 horas sin uso: queda abierta durante todo el día y se cierra a la medianoche. Al día siguiente vuelves a ingresar.',
         'url' => 'index.php', 'puede' => static fn(array $u): bool => true],
        ['id' => 12, 'fecha' => '2026-11-13', 'icono' => 'bi-bullseye', 'titulo' => 'Meta justa: sin días remotos ni vacaciones',
         'texto' => 'Ahora, en la meta de productividad, los días de trabajo remoto (y sus supervisiones) y las vacaciones o licencias aprobadas ya no cuentan ni bajan el avance del supervisor.',
         'url' => 'index.php?page=admin_dashboard', 'puede' => static fn(array $u): bool => Auth::can(Auth::PERM_DASHBOARD_VIEW, $u)],
        ['id' => 15, 'fecha' => '2026-11-20', 'icono' => 'bi-house-check', 'titulo' => 'Órdenes cercanas con la ubicación de la casa',
         'texto' => 'Ahora, en Órdenes cercanas, la distancia y la ruta usan la ubicación de la foto de la fachada del domicilio (casa verde); si la orden aún no tiene esa foto, se usa la ubicación de la orden (punto rojo).',
         'url' => 'index.php?page=supervision_lista', 'puede' => static fn(array $u): bool => Auth::puedeOrdenesCercanas($u)],
        ['id' => 18, 'fecha' => '2026-11-25', 'icono' => 'bi-slash-circle', 'titulo' => 'Anular observaciones y penalidades',
         'texto' => 'Ahora puedes anular una observación o penalidad desde Observaciones: abre su detalle, pulsa Anular y escribe el motivo. Desaparece de tu bandeja y de la del partner.',
         'url' => 'index.php?page=registro_observaciones', 'puede' => static fn(array $u): bool => Auth::puede(Auth::PERM_OBSERVATION_VOID, $u)],
        ['id' => 19, 'fecha' => '2026-11-26', 'icono' => 'bi-funnel', 'titulo' => 'Supervisiones: número de orden y filtros nuevos',
         'texto' => 'Ahora registras el número de orden aparte del código de pedido; en las supervisiones En frío y Remota eliges la cuadrilla (sin vehículo); puedes tener hasta 2 supervisiones en curso, y filtrar por partner, cuadrilla y un rango de fechas de hasta 31 días.',
         'url' => 'index.php?page=supervision_lista', 'puede' => static fn(array $u): bool => Auth::can(Auth::PERM_SUPERVISION_VIEW, $u)],
        ['id' => 20, 'fecha' => '2026-11-26', 'icono' => 'bi-printer', 'titulo' => 'Observaciones: hora de cada foto y PDF para imprimir',
         'texto' => 'Arriba de cada foto de evidencia ves cuándo se cargó. El botón PDF abre una página lista para imprimir o guardar como PDF.',
         'url' => 'index.php?page=registro_observaciones', 'puede' => static fn(array $u): bool => Auth::puede(Auth::PERM_OBSERVATION_VIEW, $u)],
        ['id' => 21, 'fecha' => '2026-11-26', 'icono' => 'bi-map', 'titulo' => 'Mapa del Dashboard por supervisor',
         'texto' => 'Cada supervisor tiene su color en el mapa. En la leyenda, pulsa un nombre para ver solo sus puntos; también puedes ver el área que cubre cada uno.',
         'url' => 'index.php?page=admin_dashboard', 'puede' => static fn(array $u): bool => Auth::puede(Auth::PERM_DASHBOARD_VIEW, $u)],
        ['id' => 22, 'fecha' => '2026-11-26', 'icono' => 'bi-radar', 'titulo' => 'Órdenes cercanas: mapa y KMZ',
         'texto' => 'Busca en un radio de hasta 5 km, mira las órdenes en un mapa y descárgalas en KMZ para Google Earth. Puedes escanear una vez cada 10 minutos.',
         'url' => 'index.php?page=supervision_lista', 'puede' => static fn(array $u): bool => Auth::puedeOrdenesCercanas($u)],
        ['id' => 23, 'fecha' => '2026-11-26', 'icono' => 'bi-buildings', 'titulo' => 'Varias empresas: WIN, Ultra y Perú Fibra',
         'texto' => 'Cada partner indica para qué empresas trabaja y cada usuario, qué empresas supervisa. Al registrar una supervisión eliges la empresa y solo salen sus partners.',
         'url' => 'index.php?page=partners', 'puede' => static fn(array $u): bool => Auth::puede(Auth::PERM_PARTNERS_EDIT, $u) || Auth::puede(Auth::PERM_USERS_MANAGE, $u)],
        ['id' => 24, 'fecha' => '2026-11-30', 'icono' => 'bi-cloud-download', 'titulo' => 'Cuadrillas desde Phoenix',
         'texto' => 'En Cargar técnicos líderes ahora puedes traer las cuadrillas activas de Phoenix (Gestión provincia, SGI o SGA): ves los nuevos, los que cambiaron de nombre, partner o zona y los que ya no están activos, y aplicas.',
         'url' => 'index.php?page=cuadrillas', 'puede' => static fn(array $u): bool => Auth::puede(Auth::PERM_CUADRILLAS_IMPORT, $u)],
        ['id' => 25, 'fecha' => '2026-12-03', 'icono' => 'bi-shield-exclamation', 'titulo' => 'Observaciones: penalizaciones y plazos',
         'texto' => 'Ahora se distingue la penalización por Silencio administrativo (el partner no respondió) de la de No aprobado (el supervisor no aprobó). El supervisor puede fijar una regularización inmediata con fecha y hora, y los líderes técnicos pueden reabrir, quitar penalizaciones y ampliar el plazo.',
         'url' => 'index.php?page=registro_observaciones', 'puede' => static fn(array $u): bool => Auth::puede(Auth::PERM_OBSERVATION_VIEW, $u)],
        ['id' => 26, 'fecha' => '2026-12-03', 'icono' => 'bi-building', 'titulo' => 'Operadora de cada cuadrilla',
         'texto' => 'Ahora cada cuadrilla indica su operadora (WIN, Ultra o Perú Fibra). Las de WIN se actualizan desde Phoenix; las de Ultra y Perú Fibra se cargan a mano y la sincronización ya no las toca. Puedes filtrarlas por operadora.',
         'url' => 'index.php?page=cuadrillas', 'puede' => static fn(array $u): bool => Auth::puede(Auth::PERM_CUADRILLAS_EDIT, $u)],
        ['id' => 27, 'fecha' => '2026-12-05', 'icono' => 'bi-plug', 'titulo' => 'Phoenix ahora por n8n',
         'texto' => 'Phoenix ya no se conecta desde la laptop: lo consulta n8n en el servidor. Inicio de órdenes, Órdenes cercanas, el número de orden y las cuadrillas funcionan sin encender el programa de la laptop. El indicador Phoenix de arriba muestra la hora de la última lectura.',
         'url' => 'index.php?page=inicio_ordenes', 'puede' => static fn(array $u): bool => Auth::puedeInicioOrdenes($u)],
        ['id' => 28, 'fecha' => '2026-12-08', 'icono' => 'bi-file-earmark-excel', 'titulo' => 'Excel de penalidades',
         'texto' => 'En Registro de observaciones: un solo filtro de fechas (rango o mes) y «Descargar Excel» con lo que ves en el cuadro, incluido el DNI y el cliente tomados de Phoenix.',
         'url' => 'index.php?page=registro_observaciones', 'puede' => static fn(array $u): bool => !empty($u['is_win_directo'])],
        ['id' => 29, 'fecha' => '2026-12-08', 'icono' => 'bi-scooter', 'titulo' => 'Checklist: «No amerita»',
         'texto' => 'Cada criterio del checklist tiene la opción «No amerita» para implementos que el técnico no necesita. Si el vehículo es Moto, las escaleras, conos, barras, taladro y extensión se marcan solos (puedes cambiarlos). No cuenta como falla.',
         'url' => 'index.php?page=supervision_lista', 'puede' => static fn(array $u): bool => !empty($u['is_win_directo'])],
        ['id' => 31, 'fecha' => '2026-12-17', 'icono' => 'bi-arrow-repeat', 'titulo' => 'Checklist que se actualiza',
         'texto' => 'Ahora, al elegir el técnico líder, el checklist sale marcado con lo último registrado de esa cuadrilla: cambia solo lo que encuentres distinto. Las fallas siguen pasando a Observaciones y, cuando validas el sustento, el ítem queda corregido.',
         'url' => 'index.php?page=supervision_lista', 'puede' => static fn(array $u): bool => Auth::puede(Auth::PERM_FORM_CHECKLIST, $u)],
        ['id' => 32, 'fecha' => '2026-12-22', 'icono' => 'bi-camera', 'titulo' => 'Checklist: falla con detalle y foto',
         'texto' => 'Si marcas un ítem del checklist como malo, que no tiene o para cambio, ahora debes escribir qué detectaste y subir la foto. Así el líder sabe exactamente qué corregir, y en Observaciones cada ítem muestra su estado, el detalle y la foto.',
         'url' => 'index.php?page=supervision_lista', 'puede' => static fn(array $u): bool => Auth::puede(Auth::PERM_FORM_CHECKLIST, $u)],
        ['id' => 33, 'fecha' => '2026-12-23', 'icono' => 'bi-crosshair', 'titulo' => 'Órdenes cercanas: tu ubicación más exacta',
         'texto' => 'Al abrir Órdenes cercanas, tu ubicación se sigue afinando hasta un minuto y la lista se reordena sola. El color te dice qué tan exacta es: verde (hasta 50 m), amarillo (aproximada) o rojo (poco precisa). En el celular, activa la ubicación precisa para el mejor resultado.',
         'url' => 'index.php?page=supervision_lista', 'puede' => static fn(array $u): bool => Auth::puedeOrdenesCercanas($u)],
        ['id' => 34, 'fecha' => '2026-12-23', 'icono' => 'bi-telegram', 'titulo' => 'Validar CTO',
         'texto' => 'En Supervisiones, «Validar CTO»: escribe el código de la CTO y el sistema se lo pregunta al bot de Telegram. En unos segundos ves sus puertos en filas (libres, ocupados, servicio y potencias) y dónde está la CTO, con su enlace a Google Maps.',
         'url' => 'index.php?page=supervision_lista', 'puede' => static fn(array $u): bool => Auth::puedeValidarCto($u)],
        ['id' => 35, 'fecha' => '2026-12-23', 'icono' => 'bi-key', 'titulo' => 'Clave para n8n en Mi información',
         'texto' => 'La clave con la que n8n entrega las órdenes de Phoenix ahora está en Mi información → Clave para n8n: ahí ves cuándo la usó n8n por última vez y puedes crear otra o anularla. Consultar puertos y Validar cobertura se quitaron.',
         'url' => 'index.php?page=mi_informacion', 'puede' => static fn(array $u): bool => Auth::puedeVincularPhoenix($u)],
        // 2026-12-28: Casos de visita técnica (por ahora solo Lima); una novedad por perfil para que nadie la vea repetida
        ['id' => 36, 'fecha' => '2026-12-28', 'icono' => 'bi-house-gear', 'titulo' => 'Casos de visita técnica: solicitudes de Back Office',
         'texto' => 'En Supervisiones → Casos VT registra las solicitudes de visita técnica de Lima con los datos del solicitante, el distrito, la dirección y el detalle. Quedan «Por revisar» y puedes corregirlas hasta que el supervisor de escritorio las tome. Solo ves las tuyas, y el estado de campo aparece cuando escritorio lo confirma.',
         'url' => 'index.php?page=casos_vt', 'puede' => static fn(array $u): bool => Auth::puede(Auth::PERM_CASOS_VT_SOLICITUD, $u) && !Auth::puede(Auth::PERM_CASOS_VT_GESTIONAR, $u)],
        ['id' => 37, 'fecha' => '2026-12-28', 'icono' => 'bi-kanban', 'titulo' => 'Casos de visita técnica: escritorio y tablero',
         'texto' => 'En Supervisiones → Casos VT registra casos de Avería y Post venta (con el OrdenId se traen los datos de Phoenix) y atiende las solicitudes de Back Office: dales su estado o derívalas a un supervisor de campo. En Tablero de supervisores ves quién está en turno, su último registro y sus casos, y asignas arrastrando la tarjeta. Tú validas lo que informa campo: Confirmado o Devuelto con motivo. Por ahora solo Lima.',
         'url' => 'index.php?page=casos_vt', 'puede' => static fn(array $u): bool => Auth::puede(Auth::PERM_CASOS_VT_GESTIONAR, $u)],
        ['id' => 38, 'fecha' => '2026-12-28', 'icono' => 'bi-house-check', 'titulo' => 'Casos de visita técnica asignados',
         'texto' => 'En Supervisiones → Casos VT ves los casos de visita técnica que escritorio te deriva (te llega un aviso en la campana). Da tu estado y el detalle de lo que encontraste: queda «Por validar» hasta que escritorio lo confirme. Si te lo devuelve, verás el motivo.',
         'url' => 'index.php?page=casos_vt', 'puede' => static fn(array $u): bool => Auth::puede(Auth::PERM_CASOS_VT_ATENDER, $u) && !Auth::puede(Auth::PERM_CASOS_VT_GESTIONAR, $u)],
        ['id' => 39, 'fecha' => '2026-12-28', 'icono' => 'bi-person-plus', 'titulo' => 'Tu equipo: Back Office y Supervisor de escritorio',
         'texto' => 'En Usuarios y perfiles ya puedes registrar usuarios con perfil Back Office o Supervisor de escritorio. Si a alguien de tu equipo le cambias el perfil (por ejemplo, de Supervisor UM - LIMA a Supervisor de escritorio), el sistema le pide ingresar otra vez y ya ve las pantallas de su nuevo perfil; sus casos pendientes no se pierden.',
         // Solo líderes con «Su equipo» cuyo perfil asigna esos perfiles (se calcula una vez, al iniciar sesión)
         'url' => 'index.php?page=usuarios', 'puede' => static function (array $u): bool {
             if (!Auth::puede(Auth::PERM_USERS_TEAM, $u) || Auth::puede(Auth::PERM_USERS_MANAGE, $u)) return false;
             $st = Database::getConnection()->prepare("SELECT 1 FROM usuarios us JOIN perfil_asignables pa ON pa.perfil_id = us.perfil_id JOIN perfiles a ON a.id = pa.asignable_id WHERE us.id = :id AND a.codigo IN ('BO', 'SESC') LIMIT 1");
             $st->execute([':id' => (int)($u['id'] ?? 0)]);
             return (bool)$st->fetchColumn();
         }],
        // 2026-12-28: el líder vuelve a activar y restablece la contraseña de los suyos («Activar y contraseñas»)
        ['id' => 40, 'fecha' => '2026-12-28', 'icono' => 'bi-key', 'titulo' => 'Tu equipo: activar y restablecer contraseñas',
         'texto' => 'En Usuarios y perfiles ya puedes volver a activar a alguien de tu equipo que diste de baja y restablecerle la contraseña con el botón de la llave: el sistema te muestra una contraseña temporal una sola vez y le pide crear la suya al ingresar. A los usuarios nuevos «Por activar» los sigue activando el administrador general.',
         'url' => 'index.php?page=usuarios', 'puede' => static fn(array $u): bool => Auth::puede(Auth::PERM_USERS_TEAM, $u) && !Auth::puede(Auth::PERM_USERS_MANAGE, $u)
             && Auth::puede(Auth::PERM_USERS_TEAM_ACCESS, $u)],
        // 2026-12-28: mapa de supervisores (escritorio) y aviso al supervisor de campo de que su ubicación en turno se comparte
        ['id' => 41, 'fecha' => '2026-12-28', 'icono' => 'bi-map', 'titulo' => 'Mapa de supervisores',
         'texto' => 'En Casos VT → Tablero de supervisores ahora ves el estado de cada supervisor de campo (en supervisión, disponible, en almuerzo, en reunión…) y puedes filtrar por estado y distrito. Con «Ver mapa» ves dónde está cada uno, con su foto y el color de su estado; al costado tienes la leyenda y la lista: pulsa un nombre para ubicarlo. La ubicación llega cada 3 minutos mientras el supervisor tiene el SGS abierto.',
         'url' => 'index.php?page=casos_vt#tablero', 'puede' => static fn(array $u): bool => Auth::puede(Auth::PERM_CASOS_VT_GESTIONAR, $u) && Auth::puede(Auth::PERM_CASOS_VT_MAPA, $u)],
        ['id' => 42, 'fecha' => '2026-12-28', 'icono' => 'bi-geo-alt', 'titulo' => 'Tu ubicación durante el turno',
         'texto' => 'Mientras estás en turno y tienes el SGS abierto, escritorio ve en su mapa dónde estás para derivarte los casos más cercanos. Se actualiza cada 3 minutos y solo se guarda la última ubicación del día, no tu recorrido. Al terminar tu turno deja de enviarse.',
         'url' => 'index.php?page=casos_vt', 'puede' => static fn(array $u): bool => Auth::registraTurno($u) && Auth::puede(Auth::PERM_CASOS_VT_ATENDER, $u)],
        // 2026-12-28: escritorio ve los casos de otro escritorio en el tablero; el líder elige quién recibe Back Office
        ['id' => 43, 'fecha' => '2026-12-28', 'icono' => 'bi-lock', 'titulo' => 'Ves si el supervisor de campo ya está ocupado',
         'texto' => 'En el Tablero de supervisores, si otro supervisor de escritorio ya le derivó un caso a un supervisor de campo, lo ves en su tarjeta en amarillo: cuál es, quién se lo derivó y cuándo (no lo puedes abrir). Si le derivas otro, el sistema te avisa antes. Las solicitudes de Back Office te llegan si el líder técnico te eligió para recibirlas.',
         'url' => 'index.php?page=casos_vt#tablero', 'puede' => static fn(array $u): bool => Auth::puede(Auth::PERM_CASOS_VT_GESTIONAR, $u) && !Auth::puede(Auth::PERM_CASOS_VT_TODOS, $u)],
        ['id' => 44, 'fecha' => '2026-12-28', 'icono' => 'bi-inbox', 'titulo' => 'Elige quién recibe Back Office',
         'texto' => 'En Casos VT, con «Quién recibe Back Office» marcas qué supervisores de escritorio reciben las solicitudes de Back Office (y los casos que quedan sin supervisor de escritorio). Los demás de escritorio ven solo sus casos. Mientras no marques a nadie, les llegan a todos.',
         'url' => 'index.php?page=casos_vt', 'puede' => static fn(array $u): bool => Auth::puede(Auth::PERM_CASOS_VT_BANDEJA, $u)],
        // 2026-12-28: el líder ve el sistema como uno de su equipo (solo mirar)
        ['id' => 45, 'fecha' => '2026-12-28', 'icono' => 'bi-eye', 'titulo' => 'Ver como su equipo',
         'texto' => 'En Usuarios y perfiles, el ojo junto a cada persona de tu equipo te muestra el sistema como lo ve ella, solo para mirar: no se guarda nada y queda registrado. Para volver, toca «Volver a mi cuenta» en la franja de arriba.',
         'url' => 'index.php?page=usuarios', 'puede' => static fn(array $u): bool => Auth::puede(Auth::PERM_USERS_VER_COMO, $u)],
        // 2026-12-29: el supervisor de campo inicia el caso (Línea de tiempo); filtros de varias opciones y desplegables con buscador
        ['id' => 46, 'fecha' => '2026-12-29', 'icono' => 'bi-play-circle', 'titulo' => 'Inicia el caso al atenderlo',
         'texto' => 'En Casos VT, cuando vayas a atender un caso toca «Iniciar caso»: queda en tu Línea de tiempo y escritorio ve que lo estás atendiendo. Al terminar das su estado y el caso se cierra. Es uno a la vez y con tu turno iniciado; para cerrar tu turno, primero da su estado o deja de atenderlo.',
         'url' => 'index.php?page=casos_vt', 'puede' => static fn(array $u): bool => Auth::puede(Auth::PERM_CASOS_VT_ATENDER, $u) && !Auth::puede(Auth::PERM_CASOS_VT_GESTIONAR, $u)],
        ['id' => 47, 'fecha' => '2026-12-29', 'icono' => 'bi-house-door', 'titulo' => 'Ves qué caso atiende cada supervisor',
         'texto' => 'Cuando el supervisor de campo inicia un caso, en el Tablero de supervisores sale «En caso VT» con el caso y desde qué hora, y en la Línea de tiempo el caso es un bloque morado, de cuando lo inició a cuando dio su estado. El traslado se cuenta entre supervisiones y casos.',
         'url' => 'index.php?page=timeline_supervisores', 'puede' => static fn(array $u): bool => Auth::puede(Auth::PERM_TIMELINE_VIEW, $u)
             || Auth::puede(Auth::PERM_CASOS_VT_GESTIONAR, $u)],
        ['id' => 48, 'fecha' => '2026-12-29', 'icono' => 'bi-funnel', 'titulo' => 'Filtros más rápidos',
         'texto' => 'Los filtros se aplican solos al elegir o al dejar de escribir, sin botón «Filtrar». Los desplegables con muchas opciones traen un buscador, y en Casos VT eliges varios estados, supervisores o personas a la vez.',
         'url' => 'index.php', 'puede' => static fn(array $u): bool => true],
        // 2026-12-29: perfil «Vista Post venta» (cambio de base 2026-12-29_02). Lo ven el administrador y los líderes que lo pueden asignar
        ['id' => 49, 'fecha' => '2026-12-29', 'icono' => 'bi-eye', 'titulo' => 'Nuevo perfil: Vista Post venta',
         'texto' => 'Para quien solo sigue los casos de Post venta: en Casos VT ve todos los de Post venta (estado de escritorio y de campo, quién lo atiende y su historial) sin registrar ni cambiar nada. Se elige al registrar el usuario en Usuarios y perfiles.',
         'url' => 'index.php?page=usuarios', 'puede' => static function (array $u): bool {
             if (Auth::puede(Auth::PERM_USERS_MANAGE, $u)) return true;
             if (!Auth::puede(Auth::PERM_USERS_TEAM, $u)) return false;
             $st = Database::getConnection()->prepare("SELECT 1 FROM usuarios us JOIN perfil_asignables pa ON pa.perfil_id = us.perfil_id JOIN perfiles a ON a.id = pa.asignable_id WHERE us.id = :id AND a.codigo = 'VPV' LIMIT 1");
             $st->execute([':id' => (int)($u['id'] ?? 0)]);
             return (bool)$st->fetchColumn();
         }],
        // 2026-12-29: estado de Phoenix por ticket en Casos VT (cambio de base 2026-12-29_03). Lo ven quienes ven casos con ticket
        // (escritorio, líder, campo y Vista Post venta); Back Office no (sus casos no tienen ticket)
        ['id' => 50, 'fecha' => '2026-12-29', 'icono' => 'bi-arrow-repeat', 'titulo' => 'Estado de Phoenix en cada caso',
         'texto' => 'En Casos VT, la nueva columna «Estado OT» muestra, para los casos de Avería y Post venta con ticket, el estado en Phoenix de la última orden del ticket (Agendada, Iniciada, Finalizada, Cancelada, Anulada…) y desde cuándo. Se actualiza solo cada hora; dentro del caso, «Actualizar» lo consulta al momento.',
         'url' => 'index.php?page=casos_vt', 'puede' => static fn(array $u): bool => Auth::puede(Auth::PERM_CASOS_VT_VIEW, $u)
             && (Auth::puede(Auth::PERM_CASOS_VT_GESTIONAR, $u) || Auth::puede(Auth::PERM_CASOS_VT_TODOS, $u) || Auth::puede(Auth::PERM_CASOS_VT_ATENDER, $u) || Auth::puede(Auth::PERM_CASOS_VT_POSTVENTA, $u))],
        ['id' => 51, 'fecha' => '2026-12-30', 'icono' => 'bi-file-earmark-excel', 'titulo' => 'Excel de lluvias por mes o por fechas',
         'texto' => 'En Clima, «Descargar Excel» ahora te deja elegir un mes o un rango de fechas (hasta 93 días). Sale en dos hojas: la matriz de lluvias (zonas a la izquierda, días arriba y las horas de lluvia de cada día, con el total por zona) y el detalle de cada lluvia.',
         'url' => 'index.php?page=dashboard_lluvias', 'puede' => static fn(array $u): bool => Auth::puede(Auth::PERM_CLIMA_VIEW, $u)],
        // 2026-12-30: menú en dos niveles, para todos en la web; en la app Android el menú es el de la app (no cambia), así que allí no se avisa
        ['id' => 52, 'fecha' => '2026-12-30', 'icono' => 'bi-layout-sidebar-inset', 'titulo' => 'Menú nuevo, con más espacio',
         'texto' => 'El menú lateral ahora tiene dos partes: una barra naranja con las secciones y un panel blanco con las pantallas de la sección. Si quieres más espacio, toca «Ocultar panel»: queda solo la barra y se recuerda en tu equipo.',
         'url' => 'index.php', 'puede' => static fn(array $u): bool => !sgsEsAppAndroid()],
        // 2026-12-30: buscador y cuenta en la barra superior; el panel se abre al pasar el mouse (solo en la web, como la 52)
        ['id' => 53, 'fecha' => '2026-12-30', 'icono' => 'bi-search', 'titulo' => 'Buscador y tu cuenta, arriba',
         'texto' => 'El buscador de pantallas está en la barra de arriba (atajo: Ctrl + K) y tu cuenta, en la esquina superior derecha: toca tu foto para abrir Mi información, Instalar app o Cerrar sesión. En el menú, al pasar el mouse por una sección se ven sus pantallas; con un clic, el panel se queda fijo con esa sección.',
         'url' => 'index.php', 'puede' => static fn(array $u): bool => !sgsEsAppAndroid()],
        // 2026-12-30: «Instalar app» descarga la app Android (APK); no dentro de la app ni en iPhone o iPad
        ['id' => 54, 'fecha' => '2026-12-30', 'icono' => 'bi-android2', 'titulo' => 'La app SGS WIN, desde tu cuenta',
         'texto' => 'Toca tu foto (arriba a la derecha) y elige «Instalar app»: se descarga la app SGS WIN para celular Android. Al terminar, ábrela para instalarla; si el celular lo pide, permite instalar desde el navegador.',
         'url' => 'index.php', 'puede' => static fn(array $u): bool => sgsPuedeInstalarApk()],
        // 2026-12-30: Supervisiones más ordenada: botones arriba con el contador, filtros en columnas iguales, «Buscar» en una caja
        ['id' => 55, 'fecha' => '2026-12-30', 'icono' => 'bi-funnel', 'titulo' => 'Supervisiones, más ordenada',
         'texto' => 'Los botones de la pantalla ahora están arriba, junto al contador de registros. Los filtros quedan en columnas parejas y «Buscar» es una sola caja: eliges si buscas por pedido o por orden y escribes el código. «Limpiar» queda al final de los filtros.',
         'url' => 'index.php?page=supervision_lista', 'puede' => static fn(array $u): bool => Auth::can(Auth::PERM_SUPERVISION_VIEW, $u)],
        // 2026-12-30 (auditoría): aviso a la cuenta principal si el último respaldo de la base tiene más de 30 horas
        ['id' => 56, 'fecha' => '2026-12-30', 'icono' => 'bi-shield-check', 'titulo' => 'Aviso de respaldos atrasados',
         'texto' => 'Si el último respaldo de la base tiene más de 30 horas, el sistema te avisa una vez al día en tus notificaciones. Así sabrás a tiempo si la tarea programada de respaldos dejó de correr.',
         'url' => 'index.php?page=mi_informacion', 'puede' => static fn(array $u): bool => Auth::esCuentaPrincipal((int)($u['id'] ?? 0))],
        // 2026-12-30: borrar casos de visita técnica registrados por error (líder técnico y escritorio)
        ['id' => 57, 'fecha' => '2026-12-30', 'icono' => 'bi-trash3', 'titulo' => 'Borrar casos de visita técnica',
         'texto' => 'Si un caso se registró por error, ábrelo en Casos VT y toca «Borrar caso». Te pide el motivo, avisa a quien lo registró y a los supervisores a cargo, y deja una copia en el registro de auditoría.',
         'url' => 'index.php?page=casos_vt', 'puede' => static fn(array $u): bool => Auth::puede(Auth::PERM_CASOS_VT_DELETE, $u)],
    ];
}

/** Novedades que corresponden: recientes, posteriores a la creación del usuario, aún no vistas y que él puede usar. */
function sgsNovedadesPara(array $catalogo, array $usuario, int $vista, string $creado, string $hoy): array {
    $desde = date('Y-m-d', strtotime($hoy . ' -' . SGS_NOVEDADES_DIAS . ' days'));
    $alta = substr($creado, 0, 10);
    return array_values(array_filter($catalogo, static fn($n) => $n['id'] > $vista && $n['fecha'] >= $desde && $n['fecha'] >= $alta && ($n['puede'])($usuario)));
}

/** Pendientes del usuario. Si algo falla (p. ej. la base aún sin la columna) no se avisa nada: nunca rompe la página. */
function sgsNovedadesPendientes(PDO $pdo, array $usuario): array {
    try {
        $st = $pdo->prepare('SELECT novedad_vista, fecha_creacion FROM usuarios WHERE id = :id');
        $st->execute([':id' => (int)$usuario['id']]);
        $fila = $st->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return [];
    }
    if (!$fila) return [];
    return sgsNovedadesPara(sgsNovedades(), $usuario, (int)$fila['novedad_vista'], (string)$fila['fecha_creacion'], date('Y-m-d'));
}

function sgsNovedadesMarcarVistas(PDO $pdo, int $usuarioId): void {
    $ultima = (int)max(array_column(sgsNovedades(), 'id'));
    $pdo->prepare('UPDATE usuarios SET novedad_vista = GREATEST(novedad_vista, :n) WHERE id = :id')->execute([':n' => $ultima, ':id' => $usuarioId]);
}
