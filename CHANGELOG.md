# CHANGELOG — SGS

Formato: [versión] — fecha. Tipos: Añadido, Cambiado, Seguridad, Eliminado.

## [0.10.1] — 2026-10-08 — Preparación para hosting (Linux)

### Borrar casos de visita técnica (2026-12-30, pedido del usuario: «que el perfil del líder técnico y de los supervisores de escritorio puedan borrar los casos de repente mal subidos»)
- **Nuevo permiso «Casos de visita técnica → Borrar casos»** (`casos_vt.delete`, pide «Ver»): en la ventana de un caso que ve sale «Borrar caso» (en celular, solo la papelera, con su nombre para lectores de pantalla). El motivo (5 a 500 caracteres) se pide en otra ventana, como «Eliminar observación»; «Cancelar» vuelve al caso.
- **Qué hace:** borra el caso con su historial y su atención de campo (ON DELETE CASCADE) y los avisos que lo abrían; avisa una vez a quien lo registró y a los supervisores de escritorio y de campo a cargo (no a quien borra), con el motivo; deja una copia completa del caso y de su historial en el registro de auditoría (`audit_caso_vt_deleted`). Si otra persona lo cambió mientras se veía, no se borra (409). Solo los casos que el usuario ve (los demás: 404).
- **Base:** el cambio 2026-12-30_03 da el permiso a Líder técnico (LT) y Supervisor de escritorio (SESC); el administrador lo puede dar o quitar a cualquier perfil en Usuarios y perfiles. Novedad 57 para quien lo tiene.
- **Pruebas:** `casos_vt_borrar_test.php` (17 revisiones) y prueba de punta a punta de la pantalla en Edge oculto (15 pasos; encontró y quedó corregido que tocar «Borrar caso» mientras la ventana del caso aún se abría no hacía nada y dejaba la confirmación pendiente); catálogo de permisos y pruebas de Casos VT, permisos y novedades sin error.

### Auditoría del sistema y de la base (2026-12-30, pedido del usuario: «revisame todo el sistema y valida errores… actúa como un profesional»)
- **Corregido — Avisos con el nombre vacío** («Te lo asignó .»): Casos VT, Asistencia y Usuarios usaban `nombre_completo`, que la sesión no trae; ahora `nombre` (26 avisos de PHP desde el 28/12).
- **Corregido — Indicadores de Usuarios:** pedían la lista con filtros viejos (`rol`) y PHP avisaba 19 veces; ahora `UsuarioService::SIN_FILTROS`.
- **Corregido — Hasta 2 supervisiones en curso también al guardar:** dos caminos del guardado seguían con el límite viejo de 1; los cuatro usan `sgsSupervisionesEnCurso()` y el mismo mensaje.
- **Corregido — Validar CTO sin error 504:** el hosting corta cada visita a los 30 s (medido); la consulta al bot sigue después de contestar (`pendiente`, HTTP 202) y la pantalla vuelve a preguntar hasta tener el resultado.
- **Corregido — Esperas a n8n / Phoenix dentro de una visita:** como máximo 25 s (`SGS_ESPERA_EN_VISITA`); los 50 s quedan para lo que corre después de mandar la página o por consola.
- **Corregido — Enlace de examen en Windows** (`dirname('/api')` da «\»), botón «Refresh» de Asistencia → «Actualizar» con clases válidas.
- **Corregido — Descargas de observaciones (Excel y PDF):** ahora exigen «Ver observaciones», como la pantalla (antes bastaba ser personal WIN).
- **Añadido — Aviso de respaldos atrasados:** si el último respaldo de la base tiene más de 30 h, la cuenta principal recibe una notificación al día (solo en el hosting). La limpieza de respaldos borra también los incompletos (`.parcial`, `.tar`) de más de 1 h.
- **Añadido — Content-Security-Policy básica** (`base-uri`, `object-src`, `frame-ancestors`, `form-action`).
- **Base de datos — Cambios 2026-12-30_01** (anota en `sgs_migracion` seis cambios ya aplicados en el hosting) **y 2026-12-30_02** (quita dos índices que repetían la primera columna de otro): aplicados en la PC.
- **Pruebas — 12 pruebas al día** con perfiles propios (`05_TEST/integration/fixtures/perfil_prueba.php`, que avisa si un permiso se descarta por faltar su «Ver»): 52 de 60 sin error (688 revisiones). **Corrección del mismo día:** las otras 8 no llegaron a correr (correccion_admin, foto_perfil, importar_cancelaciones, pendientes_bolsa_zona, permisos_modulos, rescate_pendientes, supervision_remota y usuarios_service): se caen al empezar porque sus DNI de prueba chocan con cuentas de prueba copiadas del hosting, y salen con código 0, así que el corredor las contó como buenas. Arreglo pendiente, aparte.
- **Hosting — Borradas 9 copias viejas o incompletas** de `10_RESPALDOS/base` (copia en la PC).
- **Novedad** 56 (cuenta principal).

### Supervisiones más ordenada (2026-12-30, pedido del usuario: «siento que esta parte del diseño se ve muy desordenado»)
- **Cambiado — Las acciones de la pantalla** (Órdenes cercanas, Validar CTO, Ver rutas, Columnas, Cancelaciones, Nueva supervisión) salieron de la tarjeta: van arriba a la derecha, en la misma línea que el contador «Mostrando… registros», que pasa a la izquierda. Se quitó el encabezado heredado `masthead-bitacora`, que solo mostraba ese contador, con sus reglas en `sgs-theme.css` y `supervision_lista.css`.
- **Cambiado — La tarjeta queda para estados y filtros:** fila 1 = estados; fila 2 = filtros en columnas iguales (hasta 4, de 200 px como mínimo; 2 en celular), sin cajas estiradas ni textos cortados, y «Limpiar» a la derecha de la última fila (así no baja de línea a 1366 px por lo que miden los 7 estados). «Buscar por» y «Código» son una sola caja «Buscar» (Pedido o ticket / N.° de orden + el código; en celular, una debajo de la otra). Fechas lleva ícono de calendario y se ve como los demás campos (antes, gris por ser de solo lectura); Cuadrilla bloqueada va en gris cálido suave. Textos cortos en los desplegables («Todos», «Todas», «Elige partner»), porque la etiqueta ya dice qué es.
- **Añadido — Sección 91 de `sgs-theme.css`:** `.sgs-lista-cabecera`, `.sgs-filtros--rejilla`, `.sgs-filtro-buscar` y los campos de solo lectura o bloqueados dentro de los filtros. Por ahora solo en Supervisiones: en las otras 9 pantallas con filtros, «Limpiar» va dentro de los filtros y la rejilla les sumaba una fila (Casos VT, Cuadrillas, Pendientes y rescates, Exámenes); se ordenan en la reestructura general.
- **Novedad** 55 (quien ve Supervisiones).

### «Instalar app» descarga la app Android (2026-12-30, pedido del usuario: «el instalar app debería salir del APK que nosotros tenemos… ese APK debería descargar»)
- **Cambiado — «Instalar app»** (menú de la cuenta) descarga la app SGS WIN para Android: el APK vigente que dice `sgs-app/version.json`, la misma carpeta con que la app se actualiza sola, por el enlace `api/descargar_app.php` (público como el APK, sin sesión ni base de datos; si no hay APK, avisa que no está disponible). Al publicar otra versión de la app no hay que tocar el sistema. No se ofrece dentro de la app ni en iPhone o iPad (`sgsPuedeInstalarApk()`). El enlace también sirve para mandarlo por WhatsApp.
- **Eliminado — Instalar la versión web (PWA) desde el menú:** los pasos por navegador y la ventana «Instalar la app»; `app-instalable.js` queda con la página «Sin conexión» y calla el aviso automático del navegador para instalar la versión web, para que no compita con la app.
- **Novedad** 54 (web, en PC y celular Android).

### Buscador y cuenta en la barra superior; el menú se abre al pasar el mouse (2026-12-30, pedido del usuario: el buscador «debería ir en esa barra superior que está a nivel general de todo el sistema»; la cuenta «en toda la esquina superior derecha… el icono y… una flecha… de tipo Google»; el menú «mientras yo voy pasando… se vaya desplegando, y cuando le hago clic que se quede… estático»)
- **Cambiado — El buscador de pantallas pasó del panel del menú a la barra superior** (`layouts/topbar.php`): busca todas las pantallas del menú y «Mi información», sin tildes, por su nombre o el de su sección (primero las que empiezan con lo escrito); se maneja con flechas, Enter y Esc, y Ctrl+K o «/» lo enfocan. En celular es una lupa que abre el campo sobre la barra.
- **Cambiado — La cuenta pasó a la esquina superior derecha:** foto o iniciales con el punto de turno y una flecha; despliega el nombre, el perfil, «Mi información», «Instalar app» (solo si se puede), «Cerrar sesión» y la versión. Se quitaron del menú lateral la cuenta, el buscador y el usuario al pie.
- **Añadido — Menú al pasar el mouse:** pasar por una sección muestra sus pantallas en el panel (encima de la página si no está fijo) y al salir del menú vuelve lo de antes; un clic deja el panel fijo con esa sección y se recuerda en el equipo (cookie `sgs_panel` con la sección; «Ocultar panel» sigue guardando «oculto»).
- **Cambiado — La campana va dentro de la barra superior** (ya no flota encima) y sus estilos en línea pasaron a clases; la fecha se ve desde 1400 px. En celular, Phoenix queda solo con su ícono y la cuenta solo con la foto, para que el título tenga espacio.
- **Corregido — Menús desplegables:** su animación de entrada usaba `transform` y pisaba la posición que les da Bootstrap; por eso aparecían un instante encima de su botón (o salidos de la pantalla) antes de ubicarse. Ahora usa `translate` y `scale`.
- **App Android sin cambios:** la web reconoce la app (`sgsEsAppAndroid()`, `body.es-app`) y no le muestra el buscador ni la cuenta, que la app tiene propios; se comprobó que la app sigue leyendo el mismo menú y el mismo perfil (5 perfiles y pantallas).
- Programa en `assets/js/sgs-menu.js`; estilos en las secciones 89 y 90 de `sgs-theme.css`. **Novedad** 53 (solo en la web) y la 52 al día. Guía de diseño (`sgs-diseno` v3.2) y `GUIA_VISUAL.md` al día. Sin cambios de base de datos.

### Menú en dos niveles, con más espacio (2026-12-30, pedido del usuario: «un estilo de menú y distribución para tener más espacio… un poco más formal… sin cambiar los colores», «solo… el web, ya aplicativo no»)
- **Cambiado — El menú lateral pasó de una columna naranja de 228 px con acordeón a dos niveles** (`layouts/sidebar.php`): una **barra naranja de 88 px** con el logo y una ficha por sección (ícono y nombre; la actual en blanco) y abajo «Mi información», «Instalar app» y «Cerrar sesión»; y un **panel blanco de 236 px** con el buscador «Buscar pantalla», el título y la descripción de la sección, sus pantallas con ícono (la actual en naranja suave) y el usuario al pie (foto o iniciales, punto de turno, perfil y versión). Mismos colores de la empresa, mismas secciones, el mismo orden y los mismos permisos.
- **Añadido — Más espacio para la página:** el panel queda fijo desde 1200 px solo si la pantalla actual está en una sección con 2 o más pantallas; con «Ocultar panel» queda solo la barra (se recuerda en el equipo con la cookie `sgs_panel`, que `sidebar.php` lee para no parpadear) y el panel se abre encima al tocar una sección (se cierra al tocar fuera, con Esc o con la ×; «Dejar el panel fijo» lo vuelve a fijar). Con solo la barra, la página gana 140 px frente al menú anterior; en pantallas de menos de 1200 px y en las secciones de una sola pantalla queda solo la barra.
- **Añadido — Buscador de pantallas** en el panel: encuentra cualquier pantalla del menú (también «Mi información») sin importar tildes ni mayúsculas, por su nombre o el de su sección; Enter abre la primera.
- **Cambiado — Celular:** barra y panel juntos en el menú deslizable de siempre (botón ☰ de la barra superior); si el usuario no tiene secciones de varias pantallas, el panel lista sus enlaces. El menú cerrado ya no recibe el foco del teclado.
- **Cambiado — Programa en archivo aparte** `assets/js/sgs-menu.js` (secciones, panel, buscador y cierre de sesión), en lugar de los dos scripts incrustados en `sidebar.php`. Estilos en la sección 89 de `sgs-theme.css`; se quitaron 522 líneas del menú anterior (capas heredadas, el modo contraído que ya no se usaba, las secciones 3, 21, 42, 42b, 42c y la parte del menú de la 64).
- **Sin cambios en la app Android:** la app oculta el menú web y arma el suyo leyendo los grupos del panel; se comprobó que lee exactamente lo mismo que antes (5 perfiles y pantallas). La barra superior no cambia.
- **Novedad** 52 (todos, solo en la web). Guía de diseño (`sgs-diseno` v3.1) y `GUIA_VISUAL.md` al día.

### Excel de lluvias por mes o por fechas (2026-12-30, pedido del usuario: «descargarlo en automático siempre, el mismo Excel que me mandaste, pero de acuerdo a las fechas o el mes que yo quiero… el cuadro y el de detalles»)
- **Cambiado — «Descargar Excel» de Clima abre una ventana** para elegir **un mes** o **un rango de fechas** (hasta 93 días) y la zona; propone el mes y la zona del filtro de la pantalla. Si algo está mal (fechas al revés, más de 93 días) lo dice en la misma ventana.
- **Añadido — El Excel sale en dos hojas** (`config/lluvias_excel.php`, sin ZipArchive, con `sgsEmpaquetarZip`): «Matriz», igual a la que se armó a mano el 2026-12-29 (zonas a la izquierda, días arriba con su día de la semana, horas:minutos de cada día con los tres tonos de la pantalla, TOTAL por zona con fórmula, leyenda, encabezado y zona fijos, lista para imprimir en A4 horizontal); y «Detalle», con las mismas columnas de siempre (fecha, ciudad, supervisor, inicio, final, observaciones, minutos, tramo horario y mes), con filtros. Cada lluvia cuenta en el día en que empezó; la que sigue abierta cuenta hasta la hora de la descarga y lo dice debajo del título.
- **Cambiado — API** `api/dashboard_lluvias.php?action=excel`: acepta `mes=AAAA-MM` o `desde`/`hasta` (AAAA-MM-DD); con un rango inválido responde 422 con el motivo. Mismas zonas que la pantalla (las del usuario o todas). `sgsDescargarXlsx` (config/dashboard.php) manda cualquier .xlsx ya armado; `sgsEnviarXlsx` la usa.
- **Novedad** 51 (quien ve Clima). Prueba nueva `05_TEST/integration/lluvias_excel_test.php`.

### Casos VT: cuadro de 6 columnas que entra completo (2026-12-30, pedido del usuario: «ordenar para que alcance todo en un cuadro bien ordenadito»)
- **Cambiado — El cuadro pasó de 8 a 6 columnas**, con encabezados cortos: Caso (ticket, partner y cuadrilla, y quién lo registró y cuándo), Tipo y motivo, Cliente, Escritorio, Campo (supervisor y estado de campo juntos) y Estado OT. Los tres estados (escritorio, campo y Phoenix) quedan seguidos al final. Quien solo ve Back Office tiene 5 (sin Estado OT).
- **Cambiado — Anchos fijos en porcentaje** (sección 88 de `sgs-theme.css`): ocupa el ancho de la pantalla sin moverse de lado; los textos y las insignias se parten en líneas y todo arranca arriba. En el cuadro, el último registro del supervisor muestra solo el lugar y hace cuánto (la dirección completa sigue en la ventana del caso y en «Ver mapa»).
- **Celular**: sigue en tarjetas; cada celda es un solo bloque, con la etiqueta a la izquierda y el contenido a la derecha, línea por línea.
- Medido con las filas que dibuja el programa real (`casos_vt.js`), en Edge sin ventana: a 1366 y 1100 px entra completo, sin moverse de lado ni textos que se salgan; a 375 px, tarjetas sin moverse de lado.

### Estado de Phoenix por ticket en Casos VT (2026-12-29, pedido del usuario: «implementa el estado de los tickets, de las órdenes que tienen ticket… que actualice cada hora… cuando buscas ese ticket vas a encontrar muchas órdenes: tiene que irse a la última orden para validar el estado, si está iniciado, finalizado, cancelado, anulado»)
- **Añadido — Estado de Phoenix en cada caso con ticket** (Avería y Post venta; Back Office no tiene ticket): el estado de la **última orden del ticket** (la de número más alto), desde cuándo lo tiene, qué orden es y cuántas tiene el ticket. En la lista es una **columna propia, «Estado OT»**, después de «Caso» (pedido del usuario: «que parezca una columna más como estado OT»): el estado (verde Finalizada, naranja Iniciada, amarillo Agendada o pendiente, rojo Cancelada o Anulada, siempre con su texto), desde cuándo y la OT; quien solo ve Back Office no la tiene. En la ventana del caso, en «Datos de la orden», con «Actualizar».
- **Añadido — Se actualiza solo**: cada 10 minutos como mucho, después de mandar una pantalla a cualquier usuario (`win_run_periodic_task('casos-vt-phoenix', 600)`, sin hacer esperar a nadie), de a 4 tickets por vuelta: Phoenix atiende una búsqueda a la vez (unos 7 s por ticket con su historial, medido el 2026-12-29) y así cabe en los 50 s de espera sin tener ocupado a Phoenix mucho rato. Primero los nunca intentados, luego los que llevan más tiempo sin intentar; los abiertos cada 50 minutos (cada caso abierto se revisa más o menos cada hora) y los finalizados o anulados una vez al día; solo casos de los últimos 30 días. Va por el último intento: un ticket por el que Phoenix no responde espera su turno y no traba la cola.
- **Añadido — Al registrar o cambiar el ticket** se borra lo anterior (en el mismo guardado) y se consulta el nuevo después de responder; sin ticket queda sin estado. «Actualizar» consulta al momento (no repite dentro de 60 s; 502 con aviso si Phoenix no responde). No cambia la versión del caso: no choca con quien lo está editando.
- **n8n — Acción `por_tickets`** en el flujo «Reportes Phoenix» (webhook «Mi web pregunta», ruta phoenix-sgs; nodo «Responder a mi web»), publicada el 2026-12-29 como versión «SGS: estado por ticket (por_tickets)»: busca cada ticket en la grilla de órdenes por Código de seguimiento, devuelve sus órdenes y, de la más nueva, su estado y desde cuándo lo tiene (historial). Solo se agregó código; las demás acciones siguen igual (probadas después de publicar). Respaldo del código anterior en el historial de versiones de n8n y en el navegador (`sgs-respaldo-responder-a-mi-web-2026-12-29`). El sistema la llama con `WinboService::estadosPorTicket()`. Probado con Phoenix real: VTEXT-51148000 → orden 3727113, Finalizada desde el 29/12/2026 12:54:29.
- **Base — Cambio `2026-12-29_03`**: 6 columnas en `casos_vt` (`phoenix_orden`, `phoenix_estado`, `phoenix_desde`, `phoenix_ordenes`, `phoenix_revisado`, `phoenix_intento`). Reversión probada (primero se vuelve al código anterior).
- **Novedad** 50 (escritorio, líder, campo y Vista Post venta). Prueba nueva `05_TEST/integration/casos_vt_phoenix_test.php` (36 comprobaciones; levanta su propio servidor y un n8n de prueba en `05_TEST/integration/fixtures/`, no consulta el Phoenix real). Estilos: sección 87.

### Perfil «Vista Post venta» (2026-12-29, pedido del usuario: «créame un perfil nuevo, vista postventa o algo así, porque van a crear un usuario que solo va a tener vista de ver los casos que son exclusivamente de postventa, para ver cómo va el proceso, en qué estado va»)
- **Añadido — Perfil «Vista Post venta»** (código VPV, tipo Coordinador, «Sus zonas a cargo»): en Casos VT ve todos los casos de Post venta de sus zonas, aunque no los registró ni los tenga a cargo, con todo su avance (estado de escritorio y de campo, quién lo atiende y desde cuándo, historial). No ve Avería ni Back Office y no cambia nada: sin registrar, guardar, iniciar, tablero ni mapa. Su pantalla no trae pestañas de tipo, el filtro de estado trae los de Post venta y al entrar empieza en Casos VT. Lo asignan el líder técnico, el subgerente, el gerente general y el administrador.
- **Añadido — Permiso «Ver Post venta»** (`casos_vt.postventa`, en Casos de visita técnica; depende de «Ver»): suma a lo que ya ve el usuario todos los casos de Post venta de su alcance; con solo ese permiso (el perfil nuevo) ve únicamente esos. Lógica en `sgsCasosVtPermisos` y `sgsCasosVtAlcanceSql` (config/casos_vt.php).
- **Base — Cambio `2026-12-29_02`**: el perfil, sus dos permisos y quién lo asigna (`perfiles`, `perfil_permisos`, `perfil_asignables`). Reversión probada (borra el perfil si no tiene usuarios y el permiso de todos los perfiles).
- **Novedad** 49 (administrador y líderes que pueden asignar el perfil). Prueba nueva `05_TEST/integration/casos_vt_postventa_test.php` (29 comprobaciones) y dos más en `catalogo_permisos_test.php`.

### El supervisor de campo inicia el caso, filtros de varias opciones y desplegables con buscador (2026-12-29, pedido del usuario: «ese supervisor tiene que tener la opción, cuando se le asigna algún caso, de iniciar ese caso para que pueda aparecer en la línea de tiempo. Y ver cómo va el proceso… dame la opción para seleccionar más de uno… todos los filtros o búsquedas no deben depender de buscar o filtrar… donde haya muchas opciones en el desplegable que nos permita buscar»)
- **Añadido — «Iniciar caso»** (Casos VT, supervisor de campo): en la lista y en la ventana del caso. Reglas:
  - Para dar el estado primero inicia el caso. Se inicia con el turno de hoy abierto (como las supervisiones) y uno a la vez.
  - Al dar su estado, la atención termina con ese estado. «Dejar de atender» la termina sin estado: el caso sigue a su cargo y lo puede iniciar otra vez (también tras una devolución de escritorio).
  - Si escritorio pasa el caso a otro supervisor (o lo deja por asignar), o da el estado por él, la atención termina sola.
  - No cierra su turno con un caso iniciado (le ofrece ir al caso). El cierre automático de las 23:59 sí lo termina («Sin estado: el turno se cerró solo»).
- **Añadido — Escritorio ve el avance**: en la lista y en la tarjeta del caso, «En atención desde las HH:MM»; en el tablero, el estado «En caso VT» (morado) con el caso, la hora y el distrito, y su filtro; en el mapa, el caso que atiende. Back Office no lo ve.
- **Añadido — Línea de tiempo**: cada caso atendido es un bloque morado (de cuando lo inició a cuando terminó; en curso con borde punteado), con su ventana (tipo, distrito, resultado y «Abrir caso» si se puede ver Casos VT), en la lista desplegada y en el resumen («Casos VT», «En casos VT»). El traslado ahora se cuenta entre supervisiones y casos, y el caso cuenta como primera acción del turno. Leyenda «Caso VT».
- **Añadido — Filtros de varias opciones en Casos VT**: Estado, Supervisor de campo y Registrado por permiten marcar varios (sin marcar = todos). Estado nuevo «En atención en campo».
- **Añadido — Desplegables con buscador en todo el sistema** (`assets/js/sgs-opciones.js`, cargado en todas las pantallas): todo desplegable con 10 opciones o más abre una lista con buscador (sin tildes ni mayúsculas, con teclado). El desplegable sigue siendo el mismo para cada pantalla. Para dejar uno sin buscador: `data-sin-buscar`. Para elegir varias: `multiple data-sgs-multiple`.
- **Cambiado — Filtros que se aplican solos**: Cuadrillas (al elegir o al dejar de escribir; sin botón «Filtrar») y las fechas de Registro de observaciones (al completar el rango o elegir el mes; sin «Aplicar»). La orden de Casos VT se busca al salir del campo.
- **Corregido**: Registro de observaciones sumaba una escucha de clics por cada filtrado (las fechas se aplicaban varias veces).
- **Base — Cambio `2026-12-29_01`**: tabla `casos_vt_atenciones` (quién atendió cada caso, de cuándo a cuándo y con qué resultado). Reversión probada.
- **Novedades** 46 (campo: inicia el caso), 47 (Línea de tiempo y escritorio: qué caso atiende cada supervisor) y 48 (todos: filtros más rápidos). Prueba nueva `05_TEST/integration/casos_vt_atencion_test.php` (27 comprobaciones). Estilos: sección 86 de `sgs-theme.css`.
- En el hosting (2026-12-29): aplicado solo `2026-12-29_01` (respaldo previo `hosting_antes_de_2026-12-29_01_20261229_161535.json`), anotado en `sgs_migracion`, sin migrar.php; después se subieron los 19 archivos de código y la carpeta del cambio (los del hosting eran iguales a la versión anterior). Probado con los datos del hosting, solo leyendo: Casos VT (lista, filtros de varias opciones y tablero). Instalación, diccionario, esquema y diagrama regenerados desde la base del hosting (42 tablas).

### Casos de otro escritorio en el tablero y quién recibe Back Office (2026-12-28, pedidos del usuario: «si hay dos supervisores de escritorio y uno ya asignó a un supervisor un caso, al otro debe salirle que ese supervisor ya tiene un caso» y «los supervisores de escritorio ven solo sus casos, y el líder técnico pone qué usuario de escritorio va a ver también los casos de Back Office»)
- **Corregido — El supervisor de campo ya ocupado se ve**: antes, si otro supervisor de escritorio le había derivado un caso, su tarjeta decía «Sin casos pendientes» con una nota chica abajo. Ahora:
  - En el Tablero de supervisores sale en su tarjeta, en amarillo con candado: cuál es el caso, quién se lo derivó y cuándo. No se puede abrir ni mover, y no trae dirección ni detalle.
  - «Mover a…» dice cuántos casos tiene cada supervisor de campo.
  - Si le derivas un caso a quien ya tiene casos de otro escritorio, el sistema te avisa antes y tú decides. Al elegir el supervisor en la ventana del caso también sale la nota.
- **Añadido — «Quién recibe Back Office»** (permiso nuevo «Elegir quién recibe Back Office», `casos_vt.bandeja`, pide «Ver de todos»; lo tiene el Líder técnico, y el administrador sin marcarlo): el líder marca qué supervisores de escritorio reciben la bandeja (las solicitudes de Back Office y los casos que quedan sin supervisor de escritorio). Los demás de escritorio ven solo sus casos (los que registraron, tomaron o les derivaron): ni la lista, ni el detalle, ni moverlos.
  - Si no marca a nadie (o los marcados dejan de ser de escritorio o se dan de baja), la bandeja les llega a todos los de escritorio, como antes; así nunca queda sin nadie que la vea.
  - En la lista no salen los líderes, porque ya lo ven todo.
- **Base — Cambio `2026-12-28_05`**: tabla `casos_vt_receptores` (quién recibe la bandeja y quién lo eligió) y el permiso nuevo para los perfiles que tienen «Ver de todos» (en el hosting, solo el Líder técnico). Reversión probada; aplicarlo dos veces no cambia nada.
- **Novedades** 43 (escritorio: ve si el supervisor de campo ya está ocupado) y 44 (líder: elige quién recibe Back Office). Prueba nueva `05_TEST/integration/casos_vt_bandeja_test.php` (15 comprobaciones).
- En el hosting (2026-12-28, junto con «Ver como su equipo»): aplicados solo `2026-12-28_05` y `_06` (respaldo previo `hosting_antes_de_2026-12-28_05_y_2026-12-28_06_20261228_183540.json`), anotados en `sgs_migracion`, sin migrar.php; después se subieron los 11 archivos de código y las 2 carpetas de cambios (los del hosting eran iguales a la versión anterior). Instalación, diccionario, esquema y diagrama regenerados desde la base del hosting (41 tablas).

### Ver como su equipo (2026-12-28, pedido del usuario: «el líder técnico quiere también ver, así como yo veo… modo vista de algunos usuarios… en los permisos yo no puedo hacer eso»)
- **Añadido — Permiso «Ver como su equipo»** (`users.ver_como`, pide «Su equipo»): el líder ve el sistema como uno de su equipo, con la misma regla de «Su equipo» (perfiles que puede asignar, sus zonas y su área). Nunca como administradores, gerentes ni otros líderes. Igual que el de la cuenta principal: solo mirar (no se guarda nada), franja arriba con «Volver a mi cuenta» y queda en la auditoría (`audit_ver_como`); a la persona no le llega aviso.
  - La cuenta principal sigue viendo como cualquiera sin marcarlo. Los demás administradores no lo tienen (`Auth::PERMISOS_EXPLICITOS`) y, aunque se les marque, no tienen un equipo con límites: no pueden.
  - En Usuarios y perfiles el ojo sale junto a cada persona de su equipo (su lista ya trae solo a los suyos), y `Auth::verComo` lo vuelve a revisar.
- **Base — Cambio `2026-12-28_06`**: el permiso para el perfil Líder técnico (solo si tiene «Su equipo»). Reversión probada.
- **Novedad** 45 (líder). Prueba `05_TEST/api/ver_como_test.php`: 16 comprobaciones (6 nuevas del líder).

### Mapa de supervisores más claro (2026-12-28, el usuario: «no se ve claro»)
- **Corregido**: con el mapa de calles a todo color y las ubicaciones de más de 15 minutos al 55 % de opacidad, las fotos salían lavadas (a media tarde casi todas las ubicaciones eran del inicio de turno). Ahora:
  - El fondo de este mapa va en gris claro (los otros mapas del sistema no cambian), así resaltan las fotos y los colores de estado.
  - Las fotos salen siempre nítidas, un poco más grandes y con borde blanco. La ubicación de más de 15 minutos lleva el aro punteado (antes se aclaraba) y queda debajo de las recientes.
  - Debajo de cada foto va su nombre corto («Nombre Apellido1», la regla del mapa del Dashboard), solo si no tapa otra foto u otro nombre; al acercar el mapa aparecen los demás.

### Mapa de supervisores para escritorio (2026-12-28, pedido del usuario: «el supervisor que hace el tema de escritorio tiene que ver una pantalla para ver qué supervisores están en una supervisión y en qué zona están… un mapa… en qué estado está… y que salga su foto»)
- **Añadido — Estado de cada supervisor en el tablero** (Casos VT → Tablero de supervisores): en supervisión (desde qué hora y en qué distrito), disponible, en almuerzo, en break, en reunión, en capacitación o en remoto, con su foto (o sus iniciales) y un anillo del color de su estado.
  - Resumen arriba («N en turno hoy: X en supervisión, Y disponibles, Z en pausa…») y filtros Todos / Disponibles / En supervisión / En pausa y por distrito.
  - **Corregido**: quien terminó su turno ya no sale «en turno»; pasa a «ya terminaron su turno» (y sus casos pendientes salen en el aviso de casos que nadie atiende hoy).
- **Añadido — «Ver mapa»** (permiso nuevo «Mapa de supervisores», `casos_vt.mapa`, pide «Gestionar casos»): mapa de Lima con la foto de cada supervisor de campo en turno en su última ubicación y sus casos pendientes (con «Ver caso»). Al costado, la leyenda de estados (con conteo; un clic filtra) y la lista de nombres (un clic centra el mapa en él). Se actualiza con el tablero (cada 60 s, solo con la pantalla a la vista). Funciona también en celular (mapa arriba y lista debajo).
  - La ubicación es la más reciente de: el GPS del celular, su última supervisión con ubicación o su inicio de turno. Si tiene más de 15 minutos, la foto sale más clara.
- **Añadido — Ubicación durante el turno**: el celular del supervisor de campo («Atender casos» y registra turno) manda su ubicación cada 3 minutos mientras tiene el SGS abierto y su turno sigue abierto (`api/asistencia.php?action=ubicacion`, como mucho una vez por minuto; usa la misma lectura del aviso de GPS, sin pedir permisos nuevos). Solo se guarda la última del día; al terminar el turno deja de guardarse.
  - Límite: si cierra el SGS o apaga la pantalla, el mapa muestra la última que llegó. Para ubicación con la app cerrada haría falta ubicación en segundo plano en la app de Android (proyecto aparte).
- **Base — Cambio `2026-12-28_04`**: columnas `latitud_actual`, `longitud_actual`, `precision_actual` y `ubicacion_actualizada` en `asistencia_supervisores`, y «Mapa de supervisores» para los perfiles que ya gestionan casos (Líder técnico y Supervisor de escritorio). Reversión probada.
  - En el hosting: aplicado el 2026-12-28 solo `2026-12-28_04` (respaldo previo de perfiles, perfil_permisos, perfil_asignables y sgs_migracion) y anotado en `sgs_migracion`, sin migrar.php; después se subieron los 12 archivos (el código espera a la base: sin las columnas, Casos VT fallaría). Instalación, diccionario, esquema y diagrama regenerados desde la base del hosting.
- **Novedades** 41 (escritorio y líder: el mapa) y 42 (supervisores de campo: su ubicación en el turno). Prueba nueva `05_TEST/integration/casos_vt_mapa_test.php` (12 comprobaciones).

### Revisión de permisos y jerarquía de perfiles (2026-12-28, pedido del usuario: «los permisos tienen que estar ligados a todo tipo de ventana y opciones… el líder técnico va a poder crear usuarios en base a los que están abajo… pero no puede crear un usuario para gerente, subgerente»)
- **Cambiado — Perfiles que puede asignar, por rango** (cambio de base `2026-12-28_01`; solo se agregan filas). El de más rango asigna también lo que asignan los de abajo, y nadie asigna perfiles de más rango que el suyo (ya era así):
  - Líder técnico: también Back Office y Supervisor de escritorio (ya tenía Supervisor UM - LIMA, de SGI, de SGA y de partner). Nunca Gerente, Subgerente, Coordinador ni Administrador.
  - Subgerente: también Supervisor de SGI, de SGA, Supervisor UM - LIMA, Back Office y Supervisor de escritorio.
  - Gerente general y Administrador: también Supervisor UM - LIMA, Back Office y Supervisor de escritorio. El gerente sigue solo viendo usuarios (no tiene «Su equipo»).
  - El coordinador no cambia (Jefe de operaciones, Gestor y Supervisor de partner). Todo se puede ajustar en Perfiles → «Perfiles que puede asignar» (solo la cuenta principal).
- **Cambiado — Observaciones: evaluar y ampliar plazo de otros, por permiso** (antes bastaba ser de tipo Gerente o Coordinador, sin forma de quitarlo):
  - Permiso nuevo «Evaluar de otros» (`observation.evaluate`): aprobar o rechazar el levantamiento del partner en observaciones que no son suyas. El botón solo sale a quien puede usarlo (dueño, quien asignó, «Evaluar de otros» u «Observaciones de otros»). Cambio de base `2026-12-28_02`: lo reciben los perfiles de tipo Gerente y Coordinador que ven Observaciones (Gerente general, Subgerente, Coordinador y Líder técnico), así nadie pierde lo que hacía.
  - Ampliar el plazo de una observación ajena pide «Ampliar plazo» u «Observaciones de otros» (la pantalla ya lo pedía así).
  - Evaluar el checklist: el botón sale con el mismo permiso que pide el servidor («Observaciones de otros»), ya no por tipo de usuario.
- **Cambiado — Casos VT: cambio de perfil sin casos trabados** (pedido del usuario: «tengo un usuario que es supervisor, pero hoy ya va a ser escritorio y simplemente cambio el tipo de perfil»):
  - Si un supervisor de escritorio deja de gestionar casos (otro perfil o dado de baja), sus casos vuelven a la bandeja de escritorio y otro los toma al guardarlos.
  - Si un supervisor de campo deja de atender casos, el tablero avisa «Casos pendientes que nadie atiende hoy» con su nombre («ya no atiende casos») y «Ver casos» los filtra para reasignarlos.
  - Al cambiar el perfil, el usuario ve las pantallas del nuevo; si cambia de tipo (p. ej. Supervisor → Coordinador) el sistema le pide ingresar otra vez en menos de un minuto. Ojo: los de tipo Coordinador no registran turno ni tienen la matriz de asistencia.
- **Novedad** para los líderes con «Su equipo» que ahora asignan Back Office y Supervisor de escritorio.
- **Nuevo — El líder reactiva y restablece contraseñas de su equipo** (cambio de base `2026-12-28_03`): permiso nuevo «Activar y contraseñas» (`users.team.access`, pide «Su equipo»). En Usuarios y perfiles el líder vuelve a activar a los suyos que dio de baja y les restablece la contraseña (una temporal que se muestra una sola vez y que se cambia al ingresar). A los usuarios nuevos «Por activar» los sigue activando la cuenta principal. Se dio solo al Líder técnico; se quita o se da en Permisos.
  - Los perfiles los crea solo la cuenta principal (decisión del usuario: «el perfil lo voy a crear definitivamente yo como administrador general»): el líder solo elige entre los que su perfil asigna.
- **Cambiado — Permisos: «Registrar turno» solo en perfiles «Solo lo suyo»**: en los perfiles «Sus zonas a cargo» (líderes) ya no se puede marcar, porque el turno lo registra el supervisor y no el líder (si estaba marcado, se puede quitar). Así tampoco se marca «Avisar lluvias», que lo pide.
- **Cambiado — Al quitar un permiso se quita en cadena lo que depende de él** (en la pantalla y al guardar): p. ej. sin «Ver» usuarios no queda «Su equipo» ni «Activar y contraseñas».
- **Novedad** para los líderes con «Activar y contraseñas».

### Casos de visita técnica, paso 2: módulo completo (2026-12-28, pedido del usuario: «implementa todo… exclusivamente por ahora para Lima»)
- **Añadido — Pantalla «Casos de visita técnica»** (menú Supervisiones → Casos VT; `pages/casos_vt.php`, `assets/js/casos_vt.js`, `api/casos_vt.php`, `config/casos_vt.php`), aparte de las pendientes de cancelaciones. Sigue el prototipo del equipo VT.
  - Tipos: Avería, Post venta y Back Office. Solo Lima Metropolitana por ahora (distritos de ubigeo; para sumar Callao basta agregarlo en `SGS_CASOS_VT_UBICACIONES`).
  - **Escritorio** («Gestionar casos»): registra Avería y Post venta con el OrdenId (trae de Phoenix ticket, cuadrilla, su partner y dirección; avisa si la orden ya tiene un caso abierto; si Phoenix no responde, se llena a mano) y atiende las solicitudes de Back Office. Da el estado de escritorio (con fecha de visita y autorización cuando corresponde) o deriva a un supervisor de campo. Puede llenar la parte de campo si campo le informa por teléfono.
  - **Tablero de supervisores**: supervisores de campo con turno hoy, «Turno desde», su último registro de hoy (última supervisión con ubicación o inicio de turno) con Ver mapa, Libres / Ocupados y la bandeja «Por asignar». Se arrastra la tarjeta (en celular, desde el asa) o se usa «Mover a». Avisa de casos pendientes con supervisores sin turno. Se actualiza cada 60 s solo si está a la vista.
  - **Campo** («Atender casos»): ve solo sus casos derivados y da su estado y detalle; queda «Por validar». Escritorio o el líder lo **confirma** (definitivo) o lo **devuelve** con motivo (vuelve pendiente al mismo supervisor, que ve el motivo). Cambiar de supervisor reinicia la parte de campo.
  - **Back Office** («Registrar solicitudes»): registra solicitudes y las corrige mientras sigan «Por revisar». Ve el estado de campo solo cuando escritorio lo confirma, y no ve el historial interno.
  - **Quién ve qué** (regla del usuario): cada trabajador ve lo que registró o tiene a su cargo. Las solicitudes nuevas quedan en la bandeja de escritorio (la ven todos los de escritorio) hasta que alguien las trabaja y pasan a su cargo; lo que registró y pasó a otro, solo lo consulta. Los líderes («Ver de todos») ven según su alcance y eligen el supervisor de escritorio a cargo.
  - Avisos en la campana: caso asignado o devuelto (campo), estado por validar (escritorio a cargo), solicitud atendida o con estado de escritorio (Back Office), caso que el líder pasa a otro escritorio. El aviso abre el caso.
  - Historial de cada cambio con quién y cuándo; «version» evita pisar el cambio de otra persona. Lista de 50 en 50, pestañas por tipo con totales, filtros (buscar, estado, supervisor de campo, registrado por) y aviso de estados por validar.
- **Base — Cambio `2026-12-24_02`**: tablas `casos_vt` y `casos_vt_historial`; listas `vt_solicitud` (8), `vt_motivo` (12) y `vt_autorizacion` (7) en `catalogo_trabajos`; permisos por perfil: Back Office (ver y registrar solicitudes), Supervisor de escritorio (ver y gestionar), Líder técnico (ver, ver los de todos y gestionar), Supervisor UM - LIMA (ver y atender).
  - En el hosting: aplicados el 2026-12-28 solo `2026-12-24_01` y `_02` (respaldo previo de perfiles, perfil_permisos, catalogo_trabajos y sgs_migracion) y anotados a mano en `sgs_migracion`, sin migrar.php. Instalación, diccionario y diagrama regenerados desde la base del hosting.
- **Permisos**: pantalla «Casos de visita técnica» (sección Supervisiones, tipo Registro): Ver, Ver de todos, Registrar solicitudes, Gestionar casos y Atender casos («Atender casos» es de campo: el administrador no lo recibe solo). Novedades 36 (Back Office), 37 (escritorio) y 38 (campo). Estilos: sección 83.
  - Quien solo tiene esta pantalla entra directo a ella.

### Casos de visita técnica, paso 1: perfiles Back Office y Supervisor de escritorio (2026-12-24, pedido del usuario)
- **Añadido — Perfiles «Back Office» (BO) y «Supervisor de escritorio» (SESC)**, sin pantallas todavía (el usuario pidió no asignarles ninguna ventana aún). Cambio de base `2026-12-24_01`.
  - Los dos con «¿Qué datos puede ver?» = Sus zonas a cargo (tipo Coordinador): no registran turno ni reciben los avisos de pendientes (que son del tipo Supervisor).
  - Por ahora solo los asigna el administrador general.
  - Son el primer paso de la propuesta «Casos de visita técnica» (prototipo del equipo VT): Back Office registra solicitudes; escritorio registra, asigna y valida.
- **Añadido — Pantalla «Casos de visita técnica» con las solicitudes de Back Office** (Supervisiones → Casos VT; pedido del usuario: «realiza solo lo de Back Office»). Cambio de base `2026-12-24_02`.
  - Tablas nuevas `casos_vt` y `casos_vt_historial`. Los 8 tipos de solicitud están en `catalogo_trabajos` (lista `vt_solicitud`): ahí se agregan o se quitan.
  - Back Office registra: nombre y DNI del solicitante (8 dígitos), ¿es cliente WIN?, distrito (Lima, Callao y Norte Chico, validado contra ubigeo), dirección, solicitud y detalle. La fecha de asignación se pone sola.
  - Ve todas las solicitudes de Back Office (o solo las de sus zonas si las tiene marcadas), con filtros y de 50 en 50. Corrige solo las suyas y mientras sigan «Por revisar»; después solo las consulta.
  - Ya muestra lo que hará el supervisor de escritorio: ¿compete a WIN?, su estado y el supervisor de campo (solo el nombre). El estado de campo sale «En validación» hasta que escritorio lo confirme. El historial no muestra lo interno.
  - Permisos nuevos en «Casos de visita técnica»: Ver y Registrar solicitudes (los dos para el perfil Back Office). Quien solo tiene esta pantalla entra directo a ella.
  - Novedad 36. La pantalla de escritorio, la de campo y los tipos Avería y Post venta vienen después.

### Los 14 puntos del usuario (2026-11-26)
- **Añadido — Multiempresa (WIN, Ultra, Perú Fibra)**:
  - Tablas `empresas`, `partner_empresas` (una contrata, varias empresas) y `usuario_empresas`, más la columna `supervisiones.empresa_id`. Cambio de base `2026-11-26_02`; todo lo existente queda como WIN.
  - En Partners y Usuarios se marcan las empresas; un usuario nuevo empieza con WIN.
  - En la supervisión se elige la empresa (solo si el usuario tiene más de una) y solo salen sus partners.
  - Lista: filtro «Empresa». El personal de WIN ve solo sus empresas; el administrador y el lado partner ven todas.
  - Funciones en `config/empresas.php`.
- **Añadido — Número de orden**: columna `supervisiones.numero_orden` (cambio `2026-11-26_01`), obligatoria en las supervisiones nuevas que llevan pedido, aparte del «Código de pedido o ticket».
- **Añadido — Filtros de Supervisiones**:
  - «Buscar por» número de orden o código de pedido.
  - Partner → cuadrilla (el supervisor ve solo los partners de sus zonas).
  - Fechas en un solo campo con calendario: hasta 31 días, salvo el administrador (`SGS_RANGO_MAX_DIAS`).
- **Añadido — Mapa del Dashboard por supervisor**:
  - Color fijo por supervisor y leyenda plegable; pulsar un nombre lo aísla.
  - El supervisor aparece en la ventana del punto.
  - Interruptor «Áreas por supervisor» (contorno de sus puntos).
- **Añadido — Órdenes cercanas**:
  - Radio de hasta 5 km y «Ver mapa» (Leaflet, se carga al abrirlo).
  - Descarga en KMZ.
  - Un escaneo cada 10 minutos por usuario (`SGS_ESCANEO_CADA`, el servidor responde 429 con lo que falta).
- **Añadido — Observaciones**:
  - Hora de carga arriba de cada foto (`sgsFotoCargada`).
  - El PDF ahora es una página para imprimir o guardar como PDF (`config/imprimir.php`; el hosting no permite Python ni `exec`). Se eliminó `07_SCRIPTS/render_observaciones_lista.py`.
- **Cambiado — Supervisiones**:
  - En frío y Remota llevan la cuadrilla: T1 obligatorio, T2 opcional, DNI opcional si no está registrado. No llevan vehículo (`sgsSinVehiculo`).
  - Hasta 2 supervisiones en curso a la vez (`SGS_MAX_EN_CURSO`).
  - En Lima, los tipos según el área del usuario: Instalaciones (Instalación y Garantía) y VT (Avería, Postventa, Reiterada y Garantía).
- **Cambiado — Indicadores**:
  - Cada supervisor ve solo los suyos.
  - En la meta de productividad ve a su grupo: Lima (con Callao y Norte Chico) o Provincia (`sgsGrupoMeta`).
  - Se validó que los días de trabajo remoto no cuentan en la meta.
- **Cambiado**: el perfil «Supervisor UM» pasa a «Supervisor UM - Provincia» (cambio `2026-11-25_02`).
- **Corregido**: la barra superior ya no deja avisos al leer archivos del vínculo de la laptop que aún no existen.

### Anular observaciones y penalidades; reportes sin nadie no se envían (2026-11-25, pedido del usuario)
- **Añadido**: permiso «Anular» (`observation.void`). El supervisor de WIN anula lo que está en su bandeja y le desaparece a él y al partner. El partner no anula ni elimina. El administrador anula, elimina, ve las anuladas (filtro «Anuladas») y las restaura (`observation.delete`). Cambio de base `2026-11-21_01` (columnas `anulado*` e índices; permiso para los perfiles de supervisor de WIN).
- **Corregido**: el checklist se busca solo por su supervisión (antes podía tomar otro). Las anuladas no cuentan en el Dashboard de partners ni pasan solas a «Penalidad Directa». Se quitó el `ALTER TABLE` que corría en las visitas.
- **Cambiado**: si un reporte de Telegram no tiene a nadie para un grupo, a ese grupo no se le manda nada (antes iba un «✅»). Certificados de curl en una sola función (`sgsCurlCa`), que solo mira el archivo de XAMPP en Windows (en el hosting llenaba el registro de avisos).

### Limpieza: todo por el programa de la laptop (2026-11-21, pedido del usuario: "que no quede código que no se use")
- **Eliminado** (unas 1300 líneas):
  - El favorito y la ventana del vínculo con Wincore: `puente_wincore.php`, `puente_favorito.js`, `puente_wincore.js`, `puente_reloj.js`, `sgsFavoritoPuente`, `sgsWincoreOrigen`, la CORS de `puertos_agente.php` y las acciones `vincular`, `tomar` y `responder` de `api/puertos_cto.php`.
  - El favorito de Phoenix con su cola de pedidos y el reintento «consultando» de Órdenes cercanas: `puente_phoenix.php`, `phoenix_favorito.js`, `puente_phoenix.js`, `SgsPhoenixEnCurso`.
  - La ventanita «Iniciar sesión en Phoenix» y su API: `phoenix_sesion.php`, `phoenix_sesion.js`, `phoenix_estado.js`, `api/puente_phoenix.php`.
  - La entrada a Phoenix con `WINBO_USUARIO`/`WINBO_CLAVE` del `.env`.
  - El despertar de los reportes por cualquier pantalla (`index.php`, campanita). Ahora lo despierta solo el programa de la laptop.
- **Cambiado**:
  - `config/puente_phoenix.php` pasa a `config/phoenix_sesion.php` (solo la sesión hasta las 23:59). `WinboService::conectado()` reemplaza a `configurado()` y `sesionLectura()`.
  - Los tres indicadores de la barra superior (Phoenix, Bot, Wincore) salen de un solo bloque y un solo estilo, y solo informan.
  - Consultar puertos muestra solo «Programa «Vínculo Wincore»»: crear o anular la clave y desactivar.
  - Se quitaron las novedades 13 y 16 (del favorito).

### Vínculos desde varias laptops e indicadores Phoenix · Bot · Wincore (2026-11-21, pedido del usuario)
- **Añadido**:
  - Permiso **«Conectar desde su laptop»** (`vinculos.laptop`, Supervisiones). Un perfil administrador también tiene que marcarlo (`PERMISOS_EXPLICITOS`).
  - Quien tenga el permiso crea **su propia clave** del programa (`agente_<id>.json`; la clave anterior se migra sola) y conecta Wincore, Phoenix y el bot con sus cuentas.
  - Inicio de órdenes sigue siendo solo de la cuenta principal (`Auth::puedeInicioOrdenes`).
- **Varias laptops**: solo una atiende Wincore a la vez.
  - La otra recibe 409 y espera sin entrar a Wincore (`otra_laptop`); reintenta cada minuto.
  - Cada uno apaga solo su vínculo; la cuenta principal puede apagar cualquiera.
- **Barra superior**: junto a Phoenix aparecen los indicadores **Bot** (token del día) y **Wincore** (vínculo activo). Solo informan; en celular se ve solo el ícono.

### Token del bot de Telegram entregado por la laptop (2026-11-21, pedido del usuario)
- El programa «Vínculo Wincore» guarda el token **cifrado en la laptop**.
- El vigilante lo entrega cada día de 05:55 a 21:00 (`telegram_estado` / `telegram_token`).
- El SGS lo comprueba con `getMe` y lo guarda hasta las 23:59 (`config/telegram_token.php`). Si no lo tiene, usa `TELEGRAM_TOKEN` del hosting.
- Las llamadas del programa también despiertan la lectura de Inicio de órdenes y sus reportes: salen a su hora aunque nadie tenga el SGS abierto.

### Reporte «Sin foto de fachada» (2026-11-20/21, pedido del usuario; APAGADO)
- Cada hora, de 08:30 a 20:30, lista las órdenes Iniciadas hace 5 min o más cuya tarea de fachada aún no tiene foto. La foto se detecta porque la tarea aparece en el `map` de `CargarVisitasTareasGrilla`.
- Una orden que ya tiene su foto no se vuelve a revisar en el día.
- Solo sale a los grupos con `"fachada": true` en `09_CONFIG/inicio_ordenes_telegram.json`. Hoy no hay ninguno: no se envía hasta que el usuario lo pida.

### Inicio de órdenes: reporte general por WhatsApp, aparte de Telegram (2026-11-20, pedido del usuario)
- **Añadido**: al número del usuario (holainge, `INERCIA_TOKEN` en el `.env`) llegan reportes **generales** con todos los partners de GESTIÓN PROVINCIA, agrupados por partner, sin saludo ni cierre: a las **08:06** *Reporte general de primera atención* (una línea por cuadrilla que no cumple, por partner, sin resumen ni colores: «Aún en camino desde las HH:MM, no inicia» (solo las que pusieron En camino) o «Inició fuera de horario HH:MM» (desde las 08:06); las que cumplieron no salen) y a las **10:30, 12:30, 15:30 y 17:30** (los cortes de Telegram) *Reporte general de alertas* (iniciadas hace 2 h o más: 🔴 3 h o más · 🟡 2 a 3 h). Formato WhatsApp (*negrita*), partido en mensajes de menos de 4096 caracteres, solo texto. Una vez por corte (marca `08_LOGS/runtime/inicio_ordenes/whatsapp.json`), con datos leídos después de la hora del corte; un error de WhatsApp no afecta a Telegram.
- Configuración propia: `09_CONFIG/inicio_ordenes_whatsapp.json` (números, cortes, activo). Archivos: `config/inicio_ordenes_whatsapp.php` (nuevo), `services/InicioOrdenesService.php` (`whatsappCortes`), `.env.example`. Telegram no cambia. Pruebas 41/41.

### Inicio de órdenes: grupo de Telegram de ALFITELL (2026-11-20, pedido del usuario)
- `09_CONFIG/inicio_ordenes_telegram.json`: nuevo grupo **«Grupo de alertas ALFITELL · SGI»**, que recibe solo las órdenes SGI de ALFITELL (primera orden 08:06 y cortes de demora 10:30, 12:30, 15:30 y 17:30) y etiqueta a sus 4 encargados. El grupo de pruebas sigue recibiendo todo.
- Reporte de primera orden: si ninguna cuadrilla del grupo salió todavía, dice «🕗 Aún no hay cuadrillas en camino: las órdenes del día se encuentran agendadas.» en vez de «todas iniciaron» (`sgsIoArmarPrimera`, `sgsIoMensajes`). Si la lectura cierra después de las 08:05 y alguna ya inició, el encabezado dice «…que aún no inician su primera orden o la iniciaron después de las 08:05.» y el resumen separa «N en camino sin iniciar · N inició después de las 08:05». Pruebas en `05_TEST/integration/inicio_ordenes_test.php` (38/38).

### Phoenix también se conecta solo desde el programa de la laptop (2026-11-20, pedido del usuario)
- El mismo programa «Vínculo Wincore» (sin instalar nada más): al abrirlo pregunta una vez si también conecta Phoenix y guarda su usuario y contraseña **cifrados solo en la laptop**. El vigilante, cada 2 min de 05:55 a 21:00, pregunta al SGS si la sesión de Phoenix está activa (`api/puertos_agente.php?action=phoenix_estado`) y, si no, la inicia (`phoenix_iniciar` → `WinboService::iniciarSesionAqui`): la contraseña solo viaja por https para entrar; el SGS guarda solo la sesión. Phoenix no necesita la VPN. Si Phoenix rechaza la contraseña (422), deja de intentar y la vuelve a pedir al abrir el programa.

### Programa «Vínculo Wincore» siempre conectado (2026-11-20, pedido del usuario)
- Nuevo `vigilante.ps1`: corre oculto, arranca el programa con el usuario y la contraseña de Wincore guardados **cifrados solo en la laptop** (cifrado de Windows del usuario: `%APPDATA%\SGS\vinculo_wincore_acceso.json`; se descifran solo en memoria y pasan por la entrada estándar) y lo vuelve a arrancar solo según su código de salida: 0 detenido por el usuario, 2 clave anulada, 3 contraseña rechazada (termina); 4 sesión de Wincore cerrada o vínculo vencido (vuelve en 15 s), 5 sin VPN/red/SGS (cada minuto). Más de 10 caídas en 10 min: espera 5 min.
- `vinculo_wincore.php`: sale con esos códigos; señal de vida a Wincore cada 8 min (consulta mínima) que además detecta la sesión cerrada; el hosting ocupado (5xx) ya no detiene el programa, solo lo hace reintentar.
- SGS: «Desactivar» (en Consultar puertos, en la ventanita o al detener el programa) deja la marca `desactivado.json` y el agente la informa en `tomar`, para que el programa no vuelva a entrar solo; si el vínculo solo venció, sí vuelve (`sgsPuenteDesactivar($porUsuario)`).
- La clave del programa llega en la cabecera `X-SGS-Clave` y también en el cuerpo de la petición (siempre POST): algunos hostings o Cloudflare quitan esa cabecera y la clave correcta salía «no válida».
- Instalador: arranca solo al encender la laptop (acceso en la carpeta de inicio de Windows, oculto, sin preguntas). Probado con un Wincore simulado: entra con la contraseña guardada, al cerrarse la sesión vuelve a entrar solo en ~18 s, al desactivar en el SGS se queda apagado y con contraseña equivocada se detiene sin insistir.

### Phoenix: no se borra la sesión por una respuesta lenta (2026-11-20, pedido del usuario)
- Antes, una sola respuesta vacía o lenta de Phoenix (Órdenes cercanas) o dos seguidas (Inicio de órdenes) bastaban para dar por cerrada la sesión iniciada en el SGS y borrarla. Ahora, antes de borrarla se confirma con Phoenix (`WinboService::sesionAquiViva`): si sigue abierta o Phoenix no respondió, no se borra y se reintenta. Sin sesión, Phoenix no redirige: responde 200 con un script a `login.aspx`; la señal de vida ahora lo reconoce (antes no lo detectaba).

### Phoenix y Wincore ya no se desconectan solos (2026-11-20, pedido del usuario)
- **Phoenix**: Phoenix renueva la llave de la sesión (cookies) en cada consulta y antes solo se guardaba la del inicio de sesión, así que la sesión caducaba sola al rato. Ahora cada respuesta guarda la llave nueva (`WinboService::http`, `casas` y `InicioOrdenesService::multi`). Además, cada 10 min el servidor le da una señal de vida (`WinboService::mantenerViva`, `sgsMantenerPhoenix` en `config/runtime.php`, despertada por cualquier pantalla abierta), aunque la laptop esté apagada. Si Phoenix igual la cerró, se borra y el indicador dice «sin conexión». Sigue cerrándose a las 23:59.
- **Wincore**: la ventanita «Vínculo Wincore» vuelve a pedir la página de Wincore cada 10 min para que no cierre la sesión por no usarla; si ya la cerró, avisa. También mantiene al día la llave «ticked» (Wincore la cambia al recargar o volver a entrar en la otra ventana): la toma de la ventana donde se pulsó el favorito o de la página que pide y, si una consulta falla, la renueva e intenta una vez más. Hay que crear otra vez el favorito para tenerlo.

### El supervisor no cambia el nombre del técnico líder (2026-11-20, pedido del usuario)
- Los perfiles de tipo Supervisor editan los datos del T1 (DNI, celular, estado, observación, partner, zona, T2 y vehículo) salvo su **nombre / nomenclatura**: en Técnicos y cuadrillas (Editar cuadrilla) y en Supervisiones (Editar técnico) el campo queda de solo lectura con el aviso, y el servidor lo respeta (`api/tecnicos.php`, acciones `update` y `cuadrilla_guardar`). El nombre del T2 sigue editable.

### Reportes desde cualquier pantalla y ubicación al día (2026-11-20, pedido del usuario)
- **Inicio de órdenes**: la lectura de Phoenix y los reportes de Telegram y WhatsApp ya no dependen de que alguien cambie de pantalla: también los despierta la consulta de la campanita que cada pantalla visible del sistema hace cada minuto, de cualquier usuario (`sgsDespertarInicioOrdenes` en `config/runtime.php`, llamada desde `index.php` y `api/notificaciones.php`). Una vez por minuto para todo el servidor y después de responder. La sesión de Phoenix sigue cerrándose a las 23:59.
- **Órdenes cercanas**: para quien la usa, mientras tiene abierta cualquier pantalla del SGS a la vista, `main.js` guarda su última ubicación buena (sessionStorage, por usuario; solo con el permiso ya dado; se pausa con la pestaña oculta). Al abrir Órdenes cercanas, si es de menos de 2 min y precisa, se usa al instante y el GPS sigue afinando por detrás; la fecha y el GPS se buscan a la vez.

### Inicio de órdenes: nuevas horas de las alertas de tiempo (2026-11-20, pedido del usuario)
- Telegram y WhatsApp: alertas a las **10:30, 12:30, 14:30, 16:30 y 18:30** (antes 10:30, 12:30, 15:30 y 17:30). La primera orden sigue a las 08:06. `InicioOrdenesService::CORTES` y `09_CONFIG/inicio_ordenes_whatsapp.json`.

### Vínculo con Wincore: ventanita propia y revisión de la VPN (2026-11-20, pedido del usuario)
- El favorito «Vincular SGS» ahora abre una **ventanita propia de Wincore** («Vínculo Wincore») y el trabajo pasa a ella: la pestaña donde se pulsó queda libre (se puede recargar, navegar o usar Wincore sin cortar el vínculo, que antes se perdía). Ya no se abre la ventana del SGS: la ventanita llama directo a `api/puertos_agente.php` con la clave del programa (cabecera `X-SGS-Clave`; el SGS permite CORS solo al origen de Wincore y descarta la sesión PHP de esas llamadas). Pregunta cada 8 s con un reloj en Worker (sigue minimizada) y se apaga sola si Wincore cierra la sesión.
- El favorito lleva la clave, así que se arma al pulsar **Crear mi favorito** (solo se muestra esa vez; crear otro o **Anular favorito** deja sin efecto el anterior). La misma clave sirve para el programa Vínculo Wincore.
- Consultar puertos → Vínculo con Wincore en 3 pasos: **VPN** (revisa si Wincore responde desde la laptop; Chrome puede pedir permiso para la red local), **Abrir Wincore** y el **favorito**. Archivos: `assets/js/puente_favorito.js`, `config/puertos_cto.php` (`sgsFavoritoPuente` con clave), `routes/api/puertos_agente.php`, `routes/api/puertos_cto.php`, `layouts/puertos_cto_modal.php`, `assets/js/puertos_cto.js`. Probado con un Wincore simulado: vincula, atiende la consulta (sin datos de clientes) y se desactiva. La ventana del vínculo del SGS (`puente_wincore.php`) queda solo para favoritos antiguos.

### Órdenes cercanas: ubicación de la foto de la fachada (2026-11-20, pedido del usuario)
- Para las órdenes que se muestran (las 18 más cercanas del radio, de a 6) se buscan en Phoenix las coordenadas del botón **Ver Mapa** de la primera foto de la tarea «FACHADA DEL DOMICILIO» (instalaciones) o «FOTO DOMICILIO» (visitas técnicas). Con foto, la distancia y la ruta usan esa ubicación (casa verde); sin esa tarea o sin foto, la de la orden (punto rojo). La leyenda va arriba, en «Ten en cuenta». Camino: `CargarVisitasGrilla` → `CargarVisitasTareasGrilla` (campo `map`) → `ConsultarTareaDeta`, varias órdenes a la vez (`WinboService::casas`, acción `casas` de `api/ordenes_cercanas.php`). Pesa ~1,7 MB por orden, por eso pocas y guardadas todo el día para todos (`08_LOGS/runtime/winbo/casas_aaaammdd.json`; sin foto se reintenta a los 30 min). Solo con la sesión de Phoenix iniciada en el SGS; con el favorito, la de la orden.

### Inicio de órdenes: «Actualizar» termina pronto (2026-11-20, pedido del usuario)
- Automático de 06:00 a 21:00 como antes; después, solo con **Actualizar**. Mientras hay una lectura en curso (Actualizar o la primera del día, que lee el historial de cada orden), la pantalla pregunta cada 5 s en vez de cada 60 s y cada pregunta hace seguir la lectura en el servidor sin esperar el minuto (`InicioOrdenesService::leyendo()`, lee solo `pulso.json`). La lectura automática también: con una lectura a medias, las visitas la despiertan cada 15 s en vez de cada 60 s (`index.php` lo sabe leyendo solo `pulso.json`, sin cargar el servicio). Los historiales se piden de 12 en 12 (antes 6), como el sistema Python. Un turno a la vez (candado). Archivos: `services/InicioOrdenesService.php`, `routes/api/inicio_ordenes.php`, `assets/js/inicio_ordenes.js`, `index.php`.

### Indicador «Phoenix» en la barra superior: un solo lugar para conectar la sesión (2026-11-19)
- **Añadido**: la cuenta principal ve arriba, en todas las pantallas, **Phoenix: conectado hasta las 23:59** (verde) o **Phoenix: sin conexión** (rojo suave). Sin conexión, al pulsarlo se abre la ventanita de siempre (`phoenix_sesion.php`); conectado, pregunta si cerrar la sesión. Al entrar al sistema avisa una vez si está sin conexión. En celular se ve solo «Phoenix» con su color.
- **Cambiado**: la misma sesión la usan Órdenes cercanas e Inicio de órdenes; por eso se quitaron sus botones propios de iniciar y cerrar (Órdenes cercanas → Vínculo con Phoenix ahora remite al indicador; el favorito sigue igual). Los avisos de "sin sesión" y "la sesión se cerró" dicen que se conecte arriba.
- Liviano: el estado llega con la página (lee dos archivos chicos, sin llamar a Phoenix); solo se vuelve a consultar al volver a la pestaña o al cerrar la ventanita.
- Archivos: `layouts/topbar.php`, `assets/js/phoenix_estado.js` (nuevo), `index.php`, `sgs-theme.css` (sección 74), `layouts/ordenes_cercanas_modal.php`, `assets/js/ordenes_cercanas.js`, `assets/js/inicio_ordenes.js`, `services/WinboService.php`, `services/InicioOrdenesService.php`; comentarios en `pages/phoenix_sesion.php` y `assets/js/phoenix_sesion.js`. Prueba: `phoenix_sesion_test` (14) con el texto nuevo del aviso.

### Inicio de órdenes: primera atención y órdenes en curso de Phoenix, en vivo (2026-11-19)
- **Cambiado**: el reporte de alertas dice «Se envía el reporte del **tiempo de atención** de las cuadrillas SGI para la alerta correspondiente.» y sus líneas van sin ⏱, con el mismo aspecto que el de primera orden.
- **Cambiado**: en los tres reportes el número de OT va como hashtag (#OT3290004): Telegram no permite colores pero pinta de azul los hashtags, y al tocarlo muestra los mensajes con esa OT. Los envíos a Telegram usan IPv4 y, si no hay conexión, reintentan una vez y avisan «No se pudo conectar con Telegram». En el de primera orden, el 🚚 queda solo en el resumen.
- **Añadido (pedido del usuario)**: reporte diario de las **08:06**, «Primera orden sin iniciar (08:05)»: por partner (SGI y SGA aparte) y agrupado por zona, las cuadrillas que a las 08:05 seguían **En camino** a su primera orden del día sin iniciarla (universo: agendadas hasta las 07:30; fuera de regla no entra). Mira cómo estaban a las 08:05 aunque salga después (si iniciaron más tarde, se indica la hora). Igual que los demás cortes: lectura nueva antes de enviar, una sola vez y hasta las 09:05. También en el botón Enviar reporte. Cierra con «Para su seguimiento correspondiente.».
- **Cambiado (pedido del usuario)**: en los reportes a Telegram la cuadrilla va **sin el nombre del partner** ni SGI/SGA ("P 7 ANTONIO…") y, en el grupo propio de un partner, el encabezado tampoco lo repite ("las cuadrillas SGI"). El reporte de alertas va **agrupado por zona** (📍 solo la provincia como título, p. ej. Chiclayo) dentro de 🔴 CRÍTICO y 🟡 EN ALERTA.
- **Cambiado (pedido del usuario)**: Inicio de órdenes consulta Phoenix **cada 30 minutos** (antes cada 3) y, al llegar cada corte de Telegram, hace una lectura nueva y **recién al terminarla envía** el reporte: nunca sale con datos leídos antes de la hora del corte. Con un corte pendiente el turno puede durar hasta 45 s (4 veces al día). Las órdenes abiertas sin cambios se releen cada 2 h (las que cambiaron y las En camino / Iniciadas, en cada vuelta). Órdenes cercanas no cambia.
- **Liviano**: las visitas ya no abren el estado del día (≈750 KB) para saber si hay trabajo: miran `pulso.json` (unos bytes). Con error (sin sesión, columnas) se reintenta cada 5 min, o al momento si se acaba de conectar Phoenix.
- **Seguridad de la sesión**: si Winbo devuelve la grilla vacía, se espera 2 s y se repite antes de dar la sesión por cerrada (antes se borraba al primer vacío).
- **Añadido**: pantalla **Inicio de órdenes** (Seguimiento → Inicio de órdenes), solo para la cuenta principal (`Auth::puedeVincularPhoenix`). Pasa a PHP el sistema Python `C:\xampp\htdocs\inicio-ordenes` (queda en la PC como respaldo, sin cambios). Dos vistas:
  - **Primera atención**: por cuadrilla, su primera atención del día con la regla del dashboard de recableados (primer En camino ≤ 08:00; agenda del día anterior o ≤ 07:30; inicio ≤ 08:05:59 Cumple, 08:06–08:10:59 Seguimiento, ≥ 08:11 Incumple; universo = cuadrillas con órdenes de hoy agendadas hasta 07:30). Indicadores, barra de avance, inicios cada 15 min y tabla.
  - **Órdenes en curso**: En camino o Iniciadas ahora, con su duración en vivo (Iniciada 2 h–3 h amarillo, 3 h o más rojo; En camino más de 40 min rojo; la 1ra atención se alerta si pasa las 08:10 sin iniciar).
  - Filtros: partner, departamento (HUANCAYO = JUNÍN), cuadrilla, SGI/SGA (SGA incluye TRASLADO) y estado.
- **Solo GESTIÓN PROVINCIA**: la grilla se pide con el filtro `Empresa` (id buscado por nombre en la lista de empresas del usuario). Órdenes cercanas no cambia.
- **Lectura liviana, sin cron**: cada visita a ProviWIN (como mucho una vez por minuto, `index.php`) y la propia pantalla despiertan un turno de máximo 18 s **después de mandar la página** y con candado. El turno sigue por partes: grilla (4 páginas a la vez, repaso en orden si faltaron órdenes) e historial de estados (`Formulario.aspx/CargarHistoEstaGrilla`, 6 a la vez) solo para órdenes nuevas o que cambiaron, las que están En camino / Iniciada / Revisión y las abiertas cada 15 min. Vuelta completa cada 3 min, de 06:00 a 21:00 (fuera de ese horario solo con **Actualizar**). La pantalla consulta cada 60 s y solo con la pestaña a la vista.
- **Nada permanente**: el trabajo del día vive en `08_LOGS/runtime/inicio_ordenes/` y se reemplaza al cambiar de día.
- **Sesión**: usa la sesión de Phoenix iniciada aquí (Órdenes cercanas → Vínculo con Phoenix → Iniciar sesión en Phoenix) o la del `.env`; el favorito no sirve (solo lee la grilla). Sin sesión, la pantalla lo dice claro. Si la grilla no trae las columnas necesarias, avisa cuáles y dónde marcarlas.
- **Telegram**: el reporte de alertas (iniciadas hace 2 h o más) sale solo en los **cortes de 10:30, 12:30, 15:30 y 17:30**, una sola vez por corte aunque haya varios usuarios (marca en `telegram.json`) y solo con datos de hace menos de 10 min; sale con la primera visita desde la hora del corte y, si nadie entra en la hora siguiente, ese corte se salta. **Un mensaje por partner** y por SGI/SGA ("OLMA SGI", "OLMA SGA"…), solo de los partners con alertas; si ninguno tiene, un solo mensaje ✅ por grupo. Cada partner puede tener sus propias menciones (`partners` en el archivo de grupos), que se suman a las del grupo. Botón **Enviar reporte** para mandar ahora "Alertas de iniciadas (2 h o más)" o "Facilidades técnicas del día" (lista fija de motivos). Textos iguales a los aprobados en Python. Token: `TELEGRAM_TOKEN` en el `.env`; grupos: `09_CONFIG/inicio_ordenes_telegram.json`.
- **Cambiado**: `WinboService` suma `sesionLectura()` y `cookieLectura()` (entregan la sesión iniciada aquí o la del `.env`); `sgs-dashboard.js` exporta `ayuda` (la ayuda flotante de los gráficos).
- Archivos: `config/inicio_ordenes.php`, `config/inicio_ordenes_telegram.php`, `services/InicioOrdenesService.php`, `routes/api/inicio_ordenes.php` + `api/inicio_ordenes.php`, `pages/inicio_ordenes.php`, `assets/js/inicio_ordenes.js`, `sgs-theme.css` (sección 73), `09_CONFIG/inicio_ordenes_telegram.json`, `index.php`, `layouts/sidebar.php`, `config/runtime.php`, `.env.example`. Prueba: `05_TEST/integration/inicio_ordenes_test.php` (24); además, comparada con la versión Python sobre el Excel real de Winbo: 0 diferencias en 5 días (tablero, órdenes en curso, cancelaciones y textos de Telegram).

### Programa «Vínculo Wincore» en la laptop para Consultar puertos (2026-11-19)
- Otra forma del vínculo con Wincore, sin Chrome ni favorito: `07_SCRIPTS/vinculo_wincore/` (acceso directo «Vínculo Wincore» del escritorio → `Vinculo Wincore.cmd` → `Vinculo Wincore.ps1` → `vinculo_wincore.php`). Con la VPN, pide usuario y contraseña de Wincore sin mostrarlos, entra como la pantalla de ingreso de Wincore (`loglogin.createtickedtodevice` → `loglogin.login` → `dataTables.php`), borra la contraseña y atiende la misma cola de consultas (misma lógica de estados y potencia que el favorito; al SGS solo llega el estado de la CTO y los puertos, nunca datos de clientes ni MAC).
- Para la laptop sin XAMPP: `armar_paquete.ps1` arma `VinculoWincore.zip` (7,7 MB) con el programa, un PHP mínimo propio (curl, openssl y mbstring, con sus bibliotecas, la ejecución de Visual C++ y los certificados) y `Instalar.cmd`, que lo copia a `%LOCALAPPDATA%\VinculoWincore` y crea los accesos directos del escritorio, sin permisos de administrador.
- Certificado de Wincore (2026-11-20): el programa arma su propia lista de entidades confiables (la del paquete + la cadena que Windows ya validó, que guarda el lanzador + el almacén de Windows + los emisores intermedios que falten, descargados de su «CA Issuers», como Chrome). La verificación nunca se apaga.
- El programa se identifica con una **clave** que genera la cuenta principal en Consultar puertos → Vínculo con Wincore (se muestra una sola vez; el servidor guarda solo su huella sha256; generar otra o «Anular clave» invalida la anterior). Entrada sin sesión del navegador: `api/puertos_agente.php` (cabecera `X-SGS-Clave`), que además exige que su dueño siga siendo la cuenta principal activa con el permiso.
- Funciona en segundo plano, sin ventana: el lanzador pide los datos, arranca el programa oculto, espera a que diga «Vinculado» y se cierra solo. Lo que hace queda en `%LOCALAPPDATA%\SGS\vinculo_wincore.log` (nunca la contraseña). Se detiene con el acceso directo «Detener Vínculo Wincore» (o con Desactivar en el SGS), si se cae la VPN (3 fallos seguidos) o la sesión de Wincore, o al desactivar o vencer el vínculo (10 h). La configuración (dirección del SGS y clave) queda en `%APPDATA%\SGS\vinculo_wincore.json` de la laptop; la contraseña no se guarda en ningún archivo.

### Iniciar la sesión de Phoenix aquí, activa hasta la medianoche (2026-11-19)
- **Añadido**: en Órdenes cercanas → "Vínculo con Phoenix (solo tú)", el botón **Iniciar sesión en Phoenix** abre una ventanita (`phoenix_sesion.php`): la cuenta principal escribe una vez su usuario y contraseña de Phoenix, el servidor entra y la ventanita se cierra sola. Muestra "Sesión de Phoenix activa hasta las 23:59" y **Cerrar sesión**. Ya no hace falta dejar la laptop abierta.
- **Seguridad**: la contraseña solo se usa para entrar; no se guarda en archivos, base de datos ni logs. Solo quedan las cookies de la sesión en `08_LOGS/runtime/phoenix/sesion_aqui.cookie` (y `sesion_aqui.json` con usuario y hora), que se borran a las 23:59:59 hora de Perú o con Cerrar sesión.
- **Cambiado**: `WinboService` usa, en este orden, el vínculo del favorito (si está activo), la sesión iniciada aquí o el `.env`. Si Phoenix cierra la sesión antes de la medianoche, se borra y Órdenes cercanas avisa que hay que iniciarla de nuevo. Los pasos de ingreso pasaron de `conectar()` a `entrar()` (los mismos para el `.env` y la ventanita). La lectura de órdenes, los grupos y la caché no cambian; el favorito sigue igual.
- Archivos: `config/puente_phoenix.php`, `services/WinboService.php`, `routes/api/puente_phoenix.php` (acciones `sesion_estado`, `sesion_iniciar`, `sesion_cerrar`), `phoenix_sesion.php` + `pages/phoenix_sesion.php` + `assets/js/phoenix_sesion.js`, `layouts/ordenes_cercanas_modal.php`, `assets/js/ordenes_cercanas.js`. Prueba: `05_TEST/integration/phoenix_sesion_test.php`.

### Sesión hasta la medianoche y meta sin días remotos ni ausencias (2026-11-13)
- La sesión ya no se cierra a las 4 horas sin uso: dura hasta la medianoche del día en que se ingresó (`Auth::isLoggedIn` guarda `sgs_dia`; la pantalla vuelve al ingreso con la meta `sgs-cierre` en `main.js`; el ingreso avisa "Tu sesión se cerró a la medianoche"). `SGS_SESION_INACTIVA` (config.php) queda solo como vida del archivo de sesión: 26 horas.
- Meta de productividad (Dashboard): los días con trabajo remoto no cuentan (ni el día ni sus supervisiones finalizadas) y las vacaciones y licencias aprobadas se descuentan de la meta a la fecha. La tabla muestra cuántos días remotos y de vacaciones o licencias tuvo cada supervisor. Prueba: `05_TEST/integration/productividad_test.php`.

### Sistema más liviano: Órdenes cercanas sin procesos esperando (2026-11-13)
- Con el vínculo con Phoenix, el servidor ya no espera la respuesta (antes hasta 35 s con un proceso del hosting ocupado, y con varios supervisores el hosting se saturaba y salía "Conexión interrumpida"). Deja el pedido, responde "consultando" al instante y el navegador repite la misma petición cada 2 s (máximo 90 s); cada petición ocupa el servidor unos milisegundos. Si varios piden lo mismo comparten un solo pedido (`sgsPhoenixPedir`, `SgsPhoenixEnCurso`).
- Las ventanas de vínculo (Wincore y Phoenix) preguntan cada 5 s en vez de 3 (`SGS_PUENTE_SONDEO`): de 40 a 24 consultas por minuto con las dos abiertas.

### Órdenes cercanas con el vínculo con Phoenix (2026-11-13)
- Igual que el vínculo con Wincore: la cuenta principal inicia sesión en Phoenix, pulsa el favorito **Vincular SGS – Phoenix** (está en Órdenes cercanas → "Vínculo con Phoenix") y queda abierta la ventana del vínculo (`puente_phoenix.php`) por 10 horas. Mientras está activo, `WinboService` ya no entra a Phoenix con usuario y contraseña: pide cada lectura (estados de orden, pantalla de la grilla y página de órdenes) a esa pestaña, que la trae con su sesión. Solo cambió la conexión; la lectura, los grupos y la caché de 2 minutos compartida siguen igual.
- El favorito solo atiende las tres rutas de lectura de la grilla. Si el vínculo no está activo y el `.env` no tiene `WINBO_*`, Órdenes cercanas avisa "La consulta de órdenes no está activa en este momento". Con el vínculo funcionando se pueden borrar `WINBO_USUARIO` y `WINBO_CLAVE` del hosting.
- Archivos: `config/puente_phoenix.php`, `routes/api/puente_phoenix.php` (+ `api/puente_phoenix.php`), `pages/puente_phoenix.php` (+ `puente_phoenix.php`), `assets/js/puente_phoenix.js`, `assets/js/phoenix_favorito.js`; permiso `Auth::puedeVincularPhoenix`.

### Consultar puertos: estados como en la supervisión en vivo de Wincore (2026-11-13)
- El favorito **Vincular SGS** (`puente_favorito.js`) corrige lo que `getpuertos` trae desactualizado: un puerto OCUPADO sin MAC de activación (marca del ordenamiento, no ocupación física) se muestra **Disponible**, y activo o suspendido sale del estado en vivo de la potencia (`estado_red` active / inactive; si no llegó, del `estado_unifilar`). Los conteos de libres y ocupados salen de la lista corregida. Hay que volver a arrastrar el favorito.

### Consultar puertos de una CTO con el vínculo con Wincore (2026-11-11)
- Supervisiones tiene el botón **Consultar puertos** (permiso "Consultar puertos" del grupo Supervisiones; por ahora solo los perfiles administradores): se escribe la CTO y se ven sus puertos disponibles u ocupados, el estado del servicio, la potencia de cada puerto ocupado (dBm; "sin señal" si el equipo está apagado; se pide por la MAC, que no sale de la laptop), la dirección, las coordenadas y los botones "Ver en mapa" y "Cómo llegar".
- Wincore solo se alcanza con la VPN, así que el servidor no lo llama: la cuenta principal pulsa en Wincore el favorito **Vincular SGS**, que abre la ventana del vínculo (`puente_wincore.php`). Las dos ventanas se hablan con postMessage y la pestaña de Wincore hace las consultas con su propia sesión; la cookie y el token no salen de la laptop y al SGS solo llega el estado de los puertos (nunca datos de clientes).
- El vínculo dura 10 horas; se apaga antes con "Desactivar" (en la ventana del vínculo o en Consultar puertos) o a los 20 s si la ventana deja de preguntar. Wincore atiende una consulta a la vez y en orden de llegada; el supervisor ve cuántas hay antes que la suya (máximo 15 en espera). Sin base de datos: archivos en `08_LOGS/runtime/puertos` que se borran a los 10 minutos. Lógica en `config/puertos_cto.php`, API `api/puertos_cto.php`, prueba `05_TEST/integration/puertos_cto_test.php`.

### Unir técnicos duplicados y pasar un T1 a T2 (2026-11-11)
- **Añadido**: permiso **Unir y cambiar T1/T2** (Técnicos y cuadrillas; los administradores lo tienen sin marcarlo).
  - En la ventana del T2, **¿Es la misma persona que un técnico líder?**: se busca el T1 y se unen en un solo registro, que queda como T1 o como T2. Recibe el historial del otro (supervisiones, exámenes y documentos) y su DNI y celular si le faltan; el otro registro se borra. No hace falta ponerle antes el DNI al T1: si los dos tienen DNI distintos, se elige con cuál se queda.
  - En la ventana del T1, **Pasar a T2**: mismo registro sin la nomenclatura; su cuadrilla queda libre.
- **Cambiado**: si alguien registra como T2 a un técnico que figura como T1, el mensaje le pide hablar con el administrador para que lo pase a T2.
- Prueba: `nuevo_tecnico_test` (34).

### Pasar un T2 a técnico líder (2026-11-11)
- **Corregido**: al registrar un T1 con el DNI de un técnico de apoyo (T2) salía "el DNI ya existe", aunque se hubiera eliminado: con supervisiones, eliminar solo lo deja Inhabilitado para no perder el historial. Ahora **Nuevo técnico** pregunta si pasarlo a técnico líder y usa el **mismo registro**: toma la nomenclatura, el partner y la zona, queda Habilitado, sale de su cuadrilla de T2 y conserva su DNI y su historial.
- Reglas comunes en `sgsValidarDatosTecnico` (registrar y pasar a T1). Prueba: `nuevo_tecnico_test` (28).

### Acciones de administrador en Permisos (2026-11-11)
- **Cambiado**: lo que era solo del Administrador (o del personal administrativo) ahora se da por perfil:
  - Supervisiones: **Corregir supervisiones** (incluso finalizadas, con su ubicación), **Rescates de otros** (validar por otro supervisor, avances, cerrar y reasignar) y el filtro **Departamento y supervisor**;
  - Observaciones: **Observaciones de otros** (responder por el partner, evaluar y reabrir levantamientos, ampliar plazos vencidos). Los **Filtros** avanzados ya no piden ser administrativo;
  - Monitor de turnos: **Reabrir turnos**; Clima: **Enviar corte a Teams**.
- **Cambiado**: **Reabrir turnos** y **Cerrar links** salen en dos pantallas: ya no dependen del "Ver" de ninguna, así sirven en las dos.
- Registrar observaciones pide "Hallazgos"; evaluar apelaciones y cambiar plazos piden "Ver" de Observaciones (antes, el tipo de usuario).
- Cambio de base `2026-11-11_01_acciones_de_administrador_pasan_a_permisos` (Gerente y Coordinador conservan el filtro y el corte a Teams). Prueba: `permisos_pantallas_test` (18).

### Cada pantalla con su permiso (2026-11-10)
- **Cambiado**: en Permisos cada pantalla va aparte y dice si es **Registro**, **Indicador** o **Gestión**. Registro de lluvias queda separado del indicador Clima; Monitor de turnos, Control y recurrencia y Órdenes cercanas tienen su propio permiso; Dashboard, Línea de tiempo y Control ya no piden ser de tipo administrativo. La Línea de tiempo carga sin el permiso del Dashboard. Guía de diseño usa su permiso.
- Cambio de base `2026-11-10_01_cada_pantalla_con_su_propio_permiso`: nadie gana ni pierde acceso. Prueba: `permisos_pantallas_test` (13).
- **Cambiado**: Órdenes cercanas guarda 10 minutos la fecha de internet y anota cuánto tarda Winbo (`08_LOGS/runtime/winbo/tiempos-*.log`).

### Corregir el T1 y eliminar cuadrillas (2026-11-10)
- **Añadido**: en **Editar cuadrilla** se corrigen la **nomenclatura** y el **partner** del técnico líder (T1). El T2 de la cuadrilla pasa al mismo partner. No acepta una nomenclatura que ya sea de otro técnico.
- **Añadido**: botón **Eliminar cuadrilla** (permiso "Eliminar" de Técnicos y cuadrillas). El T2 y el vehículo quedan libres. Si el T1 ya tiene supervisiones o exámenes, no se borra: queda Inhabilitado para no perder el historial.
- Novedad id 5 en el recorrido de inicio de sesión. Prueba: `nuevo_tecnico_test` (25 verificaciones).

### Aviso "El sistema se actualizó" y permisos separados de los indicadores (2026-11-08)
- **Añadido**: al **iniciar sesión**, un recorrido a pantalla completa **"El sistema se actualizó"**, con el fondo de la bienvenida. Cuenta lo nuevo paso a paso ("Ahora puedes…"), con enlace para ir a verlo; se avanza con botones, puntos, flechas del teclado o deslizando en el celular.
  - Cada usuario ve solo lo que puede usar según sus permisos.
  - No interrumpe mientras se trabaja. Sale en cada ingreso hasta que se termine u omita, y luego no vuelve.
  - No avisa lo anterior a la creación del usuario ni lo de más de 30 días, y no sale durante "Ver como".
  - Cada implementación nueva agrega su entrada en `config/novedades.php`.
- **Cambiado**: una acción ya no depende de ver el indicador cuando se hace en otra pantalla:
  - **Avisar lluvias** pasa a **Mi turno** y pide "Registrar turno", no "Ver" de Clima;
  - **Generar links de examen** pasa a **Técnicos y cuadrillas** y pide "Ver" de esa pantalla, no los resultados de Exámenes. Quien solo genera links ve y sigue los suyos.
- En Permisos, un botón se desactiva según lo que realmente necesita. Los perfiles conservan lo que tenían marcado.
- Cambio de base `2026-11-08_01_ultima_novedad_del_sistema_vista_por_cada_usuario` (columna `usuarios.novedad_vista`).
- Pruebas: `novedades_test` (17 verificaciones) y `catalogo_permisos_test`.

### Órdenes cercanas (2026-11-08)
- **Añadido**: en Supervisiones, botón **Órdenes cercanas** (solo administración y supervisores WIN directos). Toma la fecha de internet y la ubicación, y lista las órdenes **iniciadas hoy** en Winbo por distancia, con la ruta en Google Maps.
- **Corregido**: si Winbo falla o falta su configuración, la ventana muestra el motivo; ya no sale la franja roja de "Conexión temporalmente interrumpida", que hacía parecer caído todo el sistema.
- Acceso a Winbo en `.env` (`WINBO_*`), nunca en el navegador; la sesión se renueva sola. Resultado guardado 2 minutos para todos los usuarios y una sola página de Winbo por petición.
- **Cambiado (2026-11-10)**: cada usuario ve su grupo de órdenes: provincia (Gestión provincia: instalaciones y visitas técnicas), Lima instalaciones (SGI) o Lima visitas técnicas (SGA), según su zona y área; administración elige. Elegir empresa en Winbo no filtra la grilla, así que se filtra por las columnas Provincia y Tipo trabajo. Reintento automático cuando Winbo corta la conexión.
- **Cambiado (2026-11-10)**: filtro **Estado** (iniciadas, agendadas, finalizadas o canceladas). Cada orden cercana muestra tipo de trabajo, ubicación (distancia y ruta en Google Maps), N° de orden, cuadrilla, fecha y dirección; ya no se muestran los códigos de seguimiento.

### Examen de 10 preguntas y referentes a elegir (2026-11-05)
- **Cambiado**: el examen tiene **10 preguntas** al azar (antes 20), con 10 minutos y nota mínima de 90 %. Trae **al menos 2 con foto** cuando el referente tiene fotos. Las 5 preguntas del tendido de cable ya no salen siempre: entran al azar como las demás.
- **Añadido**: **referentes** del examen. Al generar el link se marcan con casillas uno o varios:
  - **Trabajo en altura**: las 55 preguntas de antes;
  - **Manejo defensivo**: banco nuevo de 30 preguntas para los accidentes al movilizarse entre zonas (inspección de la unidad, velocidad, celular y fatiga, alcohol, lluvia y neblina, escaleras en la camioneta, choques, moto y viajes a otras zonas).
- Con varios referentes, las 10 preguntas se reparten entre ellos (5 y 5). El título dice cuáles son, por ejemplo "Seguridad: trabajo en altura y manejo defensivo".
- Se guarda en `examen_convocatorias.examen` como "altura+manejo", sin cambio de base. Los links anteriores siguen sirviendo.
- **Cambiado**: el filtro "Examen" del tablero pasa a **Referente**: muestra los links que lo incluyen.
- Las reglas del examen (cantidad, minutos, nota y fotos) están en un solo lugar: `config/examen_motor.php`. Para otro referente basta otro archivo en `config/examenes/`.
- Prueba: `examen_general_test` (55 verificaciones).

### Examen: responder para avanzar y fotos ampliables (2026-11-05)
- **Cambiado**: el técnico no puede seguir sin responder; "Siguiente" se activa solo con la respuesta completa:
  - "elige una": una opción;
  - "marcar varias": dice **"Marca N opciones"** y pide exactamente esas, sin dejar marcar más (el servidor también lo respeta);
  - "ordenar": todos los pasos.
- El mapa de preguntas solo deja volver a las ya respondidas, y "Terminar" se activa con todas respondidas. Si se acaba el tiempo, se califica lo que haya.
- Se quitó "Marca todas las correctas" del texto de las 7 preguntas de marcar varias: ahora la etiqueta dice cuántas.
- **Añadido**: las fotos se **amplían** a pantalla completa y se pueden acercar con los dedos:
  - la foto de la pregunta, tocándola;
  - la de cada alternativa, con su lupa (tocar el resto de la tarjeta elige la opción).

### Seguimiento de exámenes a la vista (2026-11-05)
- **Añadido**: en Indicadores → Exámenes, arriba, la sección **Links de examen y seguimiento en vivo**. Muestra los links generados con su estado y cuántos rindieron, más los botones **Seguimiento**, **Cerrar link** y borrar. Antes solo se llegaba desde la ventana del link en Técnicos y cuadrillas, y el usuario no lo encontraba.
- La lista y el seguimiento pasaron a un archivo común, `assets/js/examen_links.js`, con la ventana en `layouts/examen_seguimiento.php`. Lo usan las dos pantallas, sin código repetido.

### Link de examen: el T2 sin DNI ya no bloquea (2026-11-05)
- **Cambiado**: el **T1 sin DNI** sigue bloqueando el link. Se avisa quién es y el mensaje de error lo nombra.
- **Cambiado**: el **T2 sin DNI** (es opcional) ya no bloquea. Queda fuera del examen con el aviso "Sin DNI: no rinde el examen" y el link se genera para los demás.
- **Añadido**: corregir un DNI desde la ventana del link:
  - "Registrar DNI" abre el editor de la cuadrilla, también para el T2 sin DNI;
  - si la cuadrilla está en otra página del listado, sale **Ir a la cuadrilla** (antes no salía ninguna opción);
  - al guardar, la ventana del link se vuelve a abrir sola con las mismas cuadrillas.
- **Añadido**: con varias cuadrillas filtradas y alguna con el T1 sin DNI, el botón **Generar sin esa(s) cuadrilla(s)** arma el link con las demás.
- **Cambiado**: al generar un link, se cierran solos los links vigentes del mismo examen cuyos técnicos están todos en el nuevo, por ejemplo al volver a generar el de una cuadrilla. Se avisa "Se cerró el link anterior". Un link más grande, de varias cuadrillas, sigue abierto.
- Prueba: `examen_general_test` (51 verificaciones).

### Exámenes: ver qué falló el técnico y borrar exámenes de prueba (2026-11-05)
- **Añadido**: en Indicadores → Exámenes, el ojo de cada fila abre el **examen rendido** pregunta por pregunta:
  - nota y temas a reforzar;
  - primero las preguntas falladas, luego las acertadas;
  - en cada una, la respuesta del técnico y la correcta. En "ordenar pasos", el orden correcto y la posición que le dio el técnico.
- Lo ven quienes ven Exámenes, solo los técnicos de sus zonas, para reforzar. El técnico nunca ve las respuestas correctas.
- **Añadido**: permiso **Borrar exámenes** (Exámenes, en Permisos). Los perfiles administradores lo tienen sin marcarlo; nadie más, salvo que se marque. Permite:
  - el tacho de cada fila en Exámenes: borra el examen de ese técnico con sus respuestas;
  - el tacho de cada link en Cuadrillas → Links generados: borra el link con todos sus resultados.
- Si un link se queda sin técnicos, también se borra. Todo queda en el registro de auditoría.
- **Corregido** antes de publicarse: el tablero de Exámenes usaba Bootstrap antes de que cargara.
- Sin cambio de base. Prueba: `examen_general_test` (48 verificaciones).

### "Registrar turno" en Permisos ahora sí decide el turno (2026-11-05)
- **Corregido**: el permiso "Registrar turno" (sección Mi turno) existía en Permisos pero el sistema no lo usaba. Todo dependía de una regla fija: ser supervisor directo. Ahora lo decide el permiso del perfil (`Auth::registraTurno`).
- **Con el permiso**:
  - ve "Mi turno" en el menú;
  - registra inicio, fin y pausas;
  - sin turno iniciado no puede empezar supervisiones; le sale la ventana "Inicia tu turno".
- **Sin el permiso**:
  - no ve "Mi turno" (si abre la dirección, va a Supervisiones);
  - la API no le deja registrar turno;
  - no se le pide turno para trabajar supervisiones;
  - en Mi información no sale "Ir a mi turno".
- Sin cambio de base: los perfiles que ya lo tenían marcado siguen igual. Prueba nueva: `turno_permiso_test` (8 verificaciones).

### Examen: preguntas con imagen, link corto, link por cuadrilla y seguimiento en vivo (2026-11-05)
- **Añadido**: 5 preguntas nuevas en "Seguridad: trabajo en altura" (ALT51 a ALT55). Salen en **todos** los exámenes (`'siempre' => true`); las otras 15 siguen al azar:
  - ¿Quién es el primer responsable de tu seguridad?, con una foto por alternativa;
  - ordenar los pasos del tendido de un cable que cruza la calle;
  - tres casos con foto: quién puede accidentarse, la causa raíz del motociclista y los errores en el balcón.
- Las fotos son las originales que envió el usuario, pasadas a JPEG (23 a 109 KB cada una). Están en `03_FRONTEND/src/assets/img/examenes/`. Para cambiar una basta reemplazar el archivo con el mismo nombre: llevan `?v=` con su fecha, así que Cloudflare toma la nueva.
- **Cambiado**: el link de examen es corto y limpio: `examen.php?g=` + 12 letras y números (antes 48 caracteres). Los links ya enviados siguen sirviendo.
- **Cambiado**: el botón **Copiar link** copia solo el link. El mensaje completo va por WhatsApp u Otras apps.
- **Añadido**: botón de link de examen en cada cuadrilla (T1 y su T2), además del link de las cuadrillas filtradas.
- **Añadido**: quien ya rindió y vuelve a poner su DNI ve "Usted ya rindió este examen".
- **Añadido**: cuando todos los técnicos del link terminaron, el link se cierra solo ("Examen cerrado"). En el historial aparece "Todos rindieron".
- **Añadido**: **Seguimiento** en vivo de cada link, que se actualiza cada 30 s con la ventana abierta y la pestaña visible:
  - indicadores En curso, Terminaron, Aprobados y Faltan;
  - Examen en curso, con las preguntas respondidas y el tiempo que queda;
  - Examen terminado, con la nota;
  - Faltan: no entró, o entró pero no empezó.
- **Cambiado**: el link se cierra solo a los **30 minutos** (por defecto). En "Se cierra en" también se puede elegir 1 hora, 2 horas o 24 horas.
- **Cambiado**: "Anular" pasa a ser **Cerrar link**, en el historial y en Seguimiento; el permiso se llama "Cerrar links". Al cerrarse el link:
  - nadie más entra;
  - quien está rindiendo termina su examen;
  - el técnico que abre el link ve "Link cerrado".
- **Cambiado**: con el link cerrado o vencido, quien no rindió aparece como **No rindió el examen**, en Seguimiento y en el dashboard de Exámenes (antes "Link anulado").
- Sin cambio de base. Prueba: `examen_general_test` (42 verificaciones).

### Vacaciones y licencias y "Agregar T2" en los permisos (2026-11-04)
- **Añadido**: "Vacaciones y licencias" (sección Asistencia) en la pestaña Permisos, con tres permisos:
  - **Ver**;
  - **Solicitar**: el supervisor directo pide las suyas. Es de campo: el perfil administrador no lo tiene sin marcarlo;
  - **Aprobar**: aprobar, rechazar o anular. Con "Sus zonas a cargo", solo las de los supervisores de sus zonas y su área.
- Antes todo esto era fijo por rol. El aviso de cada solicitud llega a quien la puede aprobar y lleva a Vacaciones y licencias (antes decía "Monitor de turnos").
- **Añadido**: en Técnicos y cuadrillas, el permiso **Agregar T2** (técnicos de apoyo, en su zona). "Cargar Excel" pasa a ser **Cargar Excel y agregar T1**: el T1 solo lo agrega quien carga el Excel. En "Nuevo técnico" cada uno ve solo los tipos que puede agregar.
- Cambio de base `2026-11-04_01_permisos_vacaciones_y_agregar_t2`, para que nadie pierda lo que tenía:
  - Gerente y Coordinador: Ver y Aprobar;
  - perfiles de tipo Supervisor: Ver y Solicitar;
  - quienes editaban cuadrillas: Agregar T2.
- Prueba: `nuevo_tecnico_test` (el supervisor agrega un T2, pero no un T1).

### Foto de la lluvia: tomarla o subirla (2026-11-03)
- **Cambiado**: al avisar una lluvia (Mi turno), la foto ya no obliga a usar la cámara. Hay dos botones:
  - **Tomar foto**: abre la cámara;
  - **Subir foto**: elige una de la galería.
- Vale la última foto elegida y se reduce igual que antes (1600 px) antes de enviarse.

### Excel de lluvias (2026-11-03)
- **Añadido**: en Indicadores → Clima, el botón **Descargar Excel** baja las lluvias del mes y la zona elegidos, de la más antigua a la más nueva. Usa el formato que mostró el usuario:
  - FECHA, CIUDAD, SUPERVISOR (quien avisó);
  - INICIO y FINAL con segundos (o "Sigue lloviendo");
  - OBSERVACIONES: el comentario que escribió el supervisor al avisar la lluvia, o "Sin observaciones";
  - MINUTOS como "01h 37m 21s";
  - TRAMO HORARIO: la hora en que empezó (p. ej. 9);
  - MES en letras (OCTUBRE).
- El encabezado sale naranja WIN con letras blancas, con bordes finos y columnas a la medida. `sgsEscribirXlsx` / `sgsEnviarXlsx` tienen la opción `$colorWin`; los demás Excel no cambian.
- Ve las mismas zonas que el indicador (`api/dashboard_lluvias.php?action=excel`).
- **Cambiado**: el comentario del aviso de lluvia (Mi turno) antes solo iba a Teams. Ahora además se guarda: cambio de base `2026-11-03_03_observacion_del_supervisor_en_la_lluvia` (columna `lluvias_zona.observacion`). Las lluvias anteriores salen "Sin observaciones".

### Segmento del servicio (ZAV / Regular) según el distrito (2026-11-03)
- **Cambiado**: en "Nueva supervisión", el "Segmento del servicio" va después de Departamento, Provincia y Distrito, y se pone solo al elegir el distrito. Ya no se elige a mano.
  - **ZAV**: Barranco, Jesús María, La Molina, Lince, Magdalena del Mar, Miraflores, Pueblo Libre, San Borja, San Isidro, San Miguel, Santiago de Surco y Surquillo (Lima).
  - **Regular**: todos los demás distritos de todos los departamentos.
- El servidor también lo calcula del distrito al guardar una supervisión, al cargar el Excel de cancelaciones y al corregir una pendiente. En la edición de una supervisión el segmento se muestra bloqueado.
- Cambio de base `2026-11-03_02_segmento_zav_por_distrito`:
  - columna nueva `ubigeo.segmento_servicio`, con los 12 distritos ZAV;
  - las pendientes sin iniciar toman el segmento de su distrito;
  - las supervisiones ya registradas no se tocan.
- Prueba nueva: `segmento_zav_test`.

### Editar y eliminar técnicos de apoyo (T2) (2026-11-03)
- **Corregido**: en Técnicos y cuadrillas → Técnicos de apoyo (T2) solo se podía cambiar de partner. Ahora cada T2 tiene:
  - **Editar** (como el T1): nombre, DNI, celular, estado, observación, **zona (provincia)** y **partner** (permiso "Editar" de la pantalla). Si cambia de partner, o pasa a otra zona que la de su líder, deja su cuadrilla. Quien tiene zona propia solo edita los T2 de su zona y solo los pasa a su zona. Reemplaza al botón aparte "Cambiar de partner" (`cambiar_partner_t2` → `editar_t2`);
  - **Eliminar**: sale de su cuadrilla y se borra. Si ya está en supervisiones no se borra, para no perder ese historial: queda Inhabilitado y deja de verse en la lista.
- **Añadido**: el permiso "Eliminar técnicos de apoyo (T2)". El cambio de base `2026-11-03_01_permiso_eliminar_tecnicos_de_apoyo` lo da a los perfiles que cargan técnicos con el Excel (Gerente general, Subgerente, Coordinador, Líder técnico). Los perfiles administradores lo tienen sin marcarlo.
- **Corregido**: corregir un técnico (`api/tecnicos.php?action=update`) no pedía ningún permiso. Ahora exige registrar supervisiones o editar cuadrillas.
- Prueba: `nuevo_tecnico_test` (editar, sin permiso no elimina, con supervisiones queda Inhabilitado, sin supervisiones se borra).

### El supervisor elige el departamento entre sus zonas (2026-11-03)
- **Cambiado**: en "Nueva supervisión", el supervisor ya no queda fijo en su zona base. Puede elegir el departamento entre todas las zonas que tiene habilitadas en su usuario, y en cada uno ve solo las provincias de esas zonas (p. ej. en Lima, solo Norte Chico).
  - Con una sola zona, el departamento queda fijo, como antes.
  - Con "Todas las zonas", elige cualquiera.
  - El servidor ya aceptaba todas sus zonas: no cambia.

### Supervisor de SGI y de SGA separados en el hosting (2026-11-01)
- **Corregido**: en el hosting seguía apareciendo "Supervisor SGI/SGA" porque quedó aplicada la primera versión de `2026-11-01_02`. El cambio `2026-11-01_04_separar_supervisor_de_sgi_y_de_sga_en_el_hosting`:
  - los vuelve a separar en Supervisor de SGI (SSGI) y Supervisor de SGA (SSGA), con los mismos permisos y asignables;
  - pasa a SSGA a los usuarios con área "VT (visitas técnicas)".
  - Donde ya estaban separados, no cambia nada.

### Ventana del perfil como la referencia (2026-11-01)
- **Cambiado**: "Registrar / Editar perfil" se arma como en la referencia que mostró el usuario:
  - sin "Tipo base";
  - interruptor **Perfil administrador**: acceso total a todas las pantallas y acciones sin marcarlas. No tiene lo de campo: registrar supervisiones, su turno, avisar lluvias y responder observaciones como partner;
  - **¿Qué datos puede ver?** en 4 tarjetas: Todo el país · Sus zonas a cargo · Su partner · Solo lo suyo. El tipo del sistema sale de esas respuestas;
  - **Perfiles que puede asignar** en tarjetas con casilla y código. El perfil administrador "no se delega".
- **Cambiado**: el **código** del perfil es opcional; si falta, se arma con las iniciales (p. ej. "Jefe técnico" → JT).
- **Cambiado**: la tabla de perfiles muestra "Tipo de acceso" (Acceso total o N acciones). En Permisos, un perfil administrador se ve todo marcado y sin "Guardar permisos".
- **Cambiado**: el administrador general puede cambiar "Perfil administrador" y "¿Qué datos puede ver?" aunque el perfil tenga usuarios. Todos sus usuarios cambian con él. No se permite si choca:
  - el perfil de la cuenta principal sigue siendo administrador;
  - el personal de un partner solo puede ser "Su partner" o "Solo lo suyo";
  - "Su partner" no es para WIN Directo.
- Sin cambio de base. Prueba: `usuarios_service_test` (acceso total, código automático, cambio de tipo con usuarios y sus límites).

### Todo se maneja desde Permisos (2026-11-01)
- **Cambiado**: ya no hay permisos "reservados" fijos del Administrador. Ahora se dan por perfil en la pestaña Permisos:
  - **Subir pendientes**: el Excel de cancelaciones, corregirlas y marcar prioridad alta;
  - **Eliminar** supervisiones;
  - **Administrar a todos** los usuarios;
  - **Guía de diseño**.
  - Cambio de base `2026-11-01_03_permisos_antes_reservados_en_los_perfiles`: el Administrador conserva los 4 y el **Líder técnico** recibe "Subir pendientes".
- **Cambiado**: en Supervisiones, Subir pendientes, Eliminar y **Asignar pendientes a un partner** dependen del permiso del perfil, ya no del rol. Asignar es solo para personal de WIN.
- **Añadido**: quien tiene "Sus zonas y su área" solo **sube, corrige, prioriza y asigna** pendientes de sus zonas y su área. Las filas de otra zona se rechazan y se dice por qué.
- **Corregido**: el menú "Cancelaciones" le aparecía a Consulta y Gestión, pero la ventana para subir el archivo solo existía para el Administrador: el botón no hacía nada.
- Prueba: `importar_cancelaciones_test` (un líder de Arequipa no sube una pendiente de Piura).

### Perfiles por tipo de trabajador (2026-11-01)
- **Cambiado** (cambio de base `2026-11-01_02_perfiles_por_tipo_de_trabajador`): la zona y el área se eligen al crear el usuario, así que los perfiles ya no las repiten en el nombre. Quedan 11:
  - Administrador · Gerente general · **Subgerente** · **Coordinador** · **Líder técnico**;
  - Supervisor UM · **Supervisor de SGI** · **Supervisor de SGA** · **Gestor**;
  - Jefe de operaciones (partner) · Supervisor de partner.
  - Los perfiles "de Lima", "de provincia", "de instalaciones", "de visitas técnicas", "SGI" y "SGA" se juntaron, y sus usuarios pasaron solos.
- Qué hace cada equipo (aclarado por el usuario):
  - **Supervisor de SGI** y **Supervisor de SGA** (separados): los equipos remotos que hacen seguimiento a los gestores (SGI en instalaciones, SGA en visitas técnicas).
  - **Supervisor UM**: hace seguimiento a los técnicos en campo.
  - El área de trabajo sigue siendo Instalaciones, VT (visitas técnicas), las dos o Almacén. Las áreas que en realidad eran cargos (por ejemplo, "LIDER TÉCNICO PROVINCIAS") quedaron vacías.

### Descargar el respaldo de la base (2026-11-01)
- **Añadido**: en **Mi información**, la tarjeta **"Respaldo de la base de datos"**, solo para el administrador general. Muestra los últimos 10 respaldos (los automáticos de cada 6 horas y los manuales), con **"Crear respaldo ahora"** y **"Descargar"**.
  - El archivo es un `.sql.gz` y se restaura en phpMyAdmin → Importar.
  - Para no cargar el hosting, solo se puede crear un respaldo cada 10 minutos, y solo de la base: sin fotos ni sistema.
  - Ningún otro usuario puede listar ni descargar respaldos, y la descarga no deja bajar otros archivos del servidor. Cada descarga queda registrada.
- **Cambiado**: Mi información muestra el **Perfil** de la persona en vez del rol.

### Solo los perfiles del organigrama (2026-11-01)
- **Eliminado** (cambio de base `2026-11-01_01_solo_perfiles_del_organigrama`): el perfil "Gestión" y todos los "(permisos anteriores N)". Cada persona pasa a su perfil real:
  - supervisores → Supervisor UM, o Supervisor de partner si son de un partner;
  - Gestión (el líder técnico de antes) → el Líder técnico de su área y zona: VT → de visitas técnicas; Instalaciones o Lima → de instalaciones; si no → de provincia;
  - administrador, gerente o jefe de partner → su perfil real.

### Perfiles del organigrama; el cargo es el perfil (2026-10-31)
- **Añadido** (cambio de base `2026-10-31_04_perfiles_del_organigrama_y_cargo_como_perfil`): los perfiles son los cargos del organigrama de WIN, ordenados por jerarquía:
  - Gerente general · Subgerente Lima · Subgerente Provincia;
  - Coordinador y Líder técnico de instalaciones, de visitas técnicas (DBT) y de provincia;
  - Supervisor SGI · Supervisor SGA · Supervisor UM · Gestor SGI · Gestor SGA;
  - del partner: Jefe de operaciones (partner) y Supervisor de partner;
  - Administrador.
  - Cada uno trae sus permisos de partida, qué datos ve y a quién puede asignar según el organigrama. Por ejemplo, el Coordinador de instalaciones asigna Supervisor SGI y Gestor SGI, y los Líderes técnicos asignan Supervisor UM.
  - "Consulta" pasó a ser "Gerente general" y "Supervisor" pasó a ser "Supervisor UM". Los supervisores de un partner pasaron a "Supervisor de partner".
  - "Gestión" queda solo para quien ya lo tenía: el administrador general pasa a esas personas a su perfil del organigrama y luego lo elimina.
- **Eliminado**: el campo **Cargo**, una lista fija que repetía lo mismo que el perfil, y la columna `usuarios.cargo`.
  - El líder registra a las personas sin acceso al sistema (asistentes, analistas…) con la casilla **"Solo registrar sus datos"**.
  - El área "SUPERVISOR UM" que algunos tenían por error se borró: era su cargo y ahora lo da el perfil.

### Diseño más limpio, v3 (2026-10-31)
- **Cambiado**: letra **más chica y más liviana** en todo el sistema, como el sistema de referencia que mostró el usuario. Misma letra (Nunito) y mismos colores de WIN:
  - texto 13 px y celdas 12,5 px (antes 14 y 13,5), con peso normal;
  - títulos de pantalla 18 px (antes 20) y títulos de tarjeta 14,5 px;
  - menú 13,5 px sin negrita.
- **Cambiado**: en el menú queda **solo el logo de WIN arriba**.
  - Nuevo orden: Inicio (Mi turno) → Supervisiones → Seguimiento → Observaciones → **Indicadores** → Asistencia → Personal → Mi información → Instalar app → Cerrar sesión.
  - El **usuario va al final de todo**, con su nombre y solo el nombre de su perfil (por ejemplo, "Administrador").
  - **Un solo menú**: Mi información, Instalar app y Cerrar sesión siguen a las secciones, sin líneas que lo dividan.
- **Cambiado**: "Usuarios y roles" pasa a llamarse **"Usuarios y perfiles"**, y "Organización y rol" pasa a **"Organización y perfil"**.
- **Cambiado** (cambio de base `2026-10-31_03_cuenta_principal_en_perfil_administrador`): la cuenta principal (eplasencia) queda siempre en el perfil **Administrador**, y el sistema no deja ponerle otro tipo de perfil. Se borran los perfiles antiguos que quedaron sin usuarios.
- **Añadido**: en Permisos, cada pantalla tiene su **casilla** para marcar o quitar todas sus acciones y su **ícono**, como en el sistema de referencia.
- Skill `sgs-diseno` pasa a la v3.0 con la nueva escala (sección 64 de `sgs-theme.css`).

### Perfiles de acceso (2026-10-31)
- **Añadido**: **perfiles** en Usuarios y roles, al estilo del sistema de referencia que pasó el usuario. Hay tres pestañas: **Usuarios · Perfiles · Permisos**.
  - **Perfiles**: lista con nombre, código, descripción, tipo base, **datos que ve** y número de trabajadores. "Registrar perfil" abre una ventana con:
    - nombre, código y descripción;
    - **tipo base**: uno de los 5 roles, que define lo fijo del sistema (turno, partner…);
    - **"¿Qué datos puede ver?"**: Todo el país, Sus zonas y su área, o Solo lo suyo;
    - **"Perfiles que puede asignar"** a su equipo.
  - **Permisos**: los perfiles a la izquierda y, a la derecha, cada sección del menú con sus pantallas y un botón por acción (**Ver · Registrar · Editar · Eliminar** u opción, por ejemplo "Asignar pendientes" o "Cargar Excel"), con un contador por sección y una casilla para marcar o quitar todo.
    - Sin "Ver", los demás botones de esa pantalla se apagan.
  - Solo el **administrador general** crea, edita y elimina perfiles. Los demás administradores solo los consultan.
  - Un perfil con usuarios no se elimina ni cambia de tipo base. Tampoco se elimina el único perfil de su tipo base.
- **Cambiado**: al crear o editar un usuario se elige su **perfil**, ya no un rol. El rol se guarda solo: es el tipo base del perfil. Las zonas las llevan el supervisor y todo perfil con "Sus zonas y su área".
- **Cambiado**: "Sus zonas y su área" vale para cualquier perfil que lo tenga. Antes solo limitaba al rol Gestión.
- **Cambiado**: el líder registra a su equipo solo con los perfiles que el suyo puede asignar. Antes eran Supervisor y Partner fijos.
- **Eliminado**: los permisos personalizados por usuario ("Personalizar"): ahora todo va por perfil.
- **Base de datos** (`2026-10-31_01_perfiles_con_permisos_alcance_y_perfiles_que_puede_asignar`):
  - tablas nuevas `perfiles`, `perfil_permisos` y `perfil_asignables`, y columna nueva `usuarios.perfil_id`;
  - se crean 5 perfiles iguales a los roles de hoy y cada usuario queda en el suyo;
  - quien tenía permisos personalizados recibe un perfil propio ("Supervisor · usuario") con exactamente esos permisos;
  - después se elimina `usuario_permisos`.
- Pruebas actualizadas: `usuarios_service_test`, `permisos_modulos_test`, `usuarios_activacion_permisos_test`, `lider_equipo_test`, `jefe_operaciones_test`.
- **Corregido** (cambio de base `2026-10-31_02_unir_perfiles_personalizados_iguales`): en el hosting salió un perfil propio por cada usuario que alguna vez tuvo "Personalizar", porque el editor anterior guardaba todos sus permisos aunque fueran los de su rol.
  - Los perfiles propios **iguales** al perfil base se eliminan y sus usuarios vuelven al base.
  - Los que de verdad eran distintos se juntan en uno por cada combinación de permisos, "Supervisor (permisos anteriores N)", para revisarlos.

### Técnico de apoyo que cambia de partner (2026-10-31)
- **Añadido**: en **Técnicos y cuadrillas → Técnicos de apoyo (T2)**, cada T2 tiene el botón **"Cambiar de partner"**, para los T2 que migran a otro partner.
  - Al cambiarlo, deja la cuadrilla que tenía, porque era del partner anterior. Después se le agrega a su nueva cuadrilla en "Editar cuadrilla" o al registrar una supervisión.
  - Solo quien puede editar cuadrillas, y con zona propia, solo los T2 de su zona.
- **Corregido**: en la supervisión, el T2 que migró de partner o de zona no salía en la lista, y al intentar registrarlo de nuevo su DNI ya existía.
  - Ahora, al escribir 3 letras del nombre o el DNI, también salen **"Otros técnicos de apoyo"**: todos los T2 que existen, de cualquier partner, zona o área, con su partner y zona actuales.
  - Al elegir uno y **finalizar** la supervisión, pasa al partner, la zona y la cuadrilla de esa supervisión.
  - Si el DNI escrito ya es de un T2, no se ofrece registrarlo de nuevo.
- Sigue como antes: en "Editar cuadrilla" se puede elegir un T2 de otro partner y, al guardar, pasa al partner de esa cuadrilla.
- Prueba: `nuevo_tecnico_test` (14 revisiones).

### Cuadrillas SGI / SGA en Lima, Callao y Norte Chico (2026-10-31)
- **Añadido**: en **LIMA, CALLAO y NORTE CHICO** cada cuadrilla es de **SGI** (instalaciones) o de **SGA** (visitas técnicas). El área se lee de la nomenclatura de su técnico líder ("P 1 KAJOMI **SGI** JUAN PEREZ"); el T2 sigue a su líder. **En provincia no hay división**: la cuadrilla atiende todo, aunque su nomenclatura diga SGI o SGA.
  - En el formulario de supervisión, una **Instalación** solo ofrece cuadrillas SGI y una **Avería, Postventa o Reiterada** solo SGA. La **Garantía** la atienden las dos. Los demás tipos (incidencias, proyectos, capacitación) aceptan cualquiera. La lista cambia sola al cambiar el tipo de supervisión.
  - Al guardar, el sistema rechaza una cuadrilla de la otra área y dice por qué. La que ya estaba guardada se respeta.
  - En **Técnicos y cuadrillas**, el partner sale con su área ("VISUAL · SGI"). Quien tiene área de trabajo (Instalaciones o VT) ve solo las cuadrillas de su área en esas zonas.
- Sin cambios en la base ni en el Excel de carga: basta con que la nomenclatura del líder lleve SGI o SGA.
- Prueba nueva: `cuadrillas_area_test` (13 revisiones).

### Cada supervisor ve solo lo suyo (2026-10-31)
- **Cambiado**: un supervisor solo se ve a sí mismo en la Matriz de asistencia, el Monitor de turnos, la Línea de tiempo y los dashboards, aunque le hayan dado permiso para ver esas pantallas. Antes veía a todos los supervisores.
  - La regla está en un solo lugar (`sgsSupervisoresVisibles`), así que vale para todas esas pantallas.
- Sin cambios para los demás roles: Gestión ve a los de sus zonas y su área; el Administrador y Consulta ven a todos.
- Prueba: `matriz_asistencia_test` (22 revisiones).

### Revisión en celular (2026-10-29)
- **Corregido**: en Supervisiones, la tarjeta del celular no mostraba **"Prioridad alta"**, el estado del partner ni "Por validar". Ahora usa las mismas etiquetas que la tabla de la computadora (se arman una sola vez).
- **Cambiado**: en celular, el **Monitor de turnos** y la **Meta de productividad** del Dashboard se ven como tarjetas, como los demás listados. Antes eran tablas anchas que había que deslizar de lado.
- **Corregido**: en Supervisiones, las columnas opcionales que se activan con el botón "Columnas" (Partner, Técnico líder, Placa) ahora también salen en la tarjeta del celular. Antes solo cambiaban la tabla de la computadora.
- **Corregido**: en Observaciones, las pestañas (Todas, Checklist, Observaciones en campo) quedaban cortadas en celular. Ahora bajan a otra fila.
- Revisado a 375 px, sin desplazamiento lateral, con los tres perfiles (administrador, supervisor directo y partner): Supervisiones, Mi turno, Vacaciones y licencias, Técnicos y cuadrillas, Usuarios, Matriz de asistencia, dashboards, Línea de tiempo, Observaciones y Mi información.
  - Las matrices y la línea de tiempo se deslizan dentro de su recuadro, a propósito.

### Sección Asistencia y orden del menú (2026-10-29)
- **Añadido**: sección **Asistencia** en el menú, con **Vacaciones y licencias** (pantalla nueva) y **Matriz de asistencia**, que sale de Indicadores.
  - En Vacaciones y licencias, el supervisor registra las suyas y los jefes las aprueban o rechazan. Antes estaba repartido entre Mi turno y el Monitor de turnos.
- **Cambiado**: orden del menú: Inicio (Mi turno) → Supervisiones → Seguimiento → Observaciones → Asistencia → Personal → **Indicadores al final**.

### Vacaciones sin dejar zonas vacías (2026-10-29)
- **Añadido**: al pedir **vacaciones**, el sistema revisa a los demás supervisores. Las pendientes y aprobadas ya ocupan sus días, así que el primero que pide se queda con ellos.
  - Dos supervisores de la **misma zona** no pueden coincidir.
  - En un mismo día, a lo más **una zona** puede quedarse sin supervisor. Dos zonas con un solo supervisor cada una (por ejemplo Arequipa y Cusco) no salen a la vez. Uno de una zona con dos supervisores (por ejemplo Lima) sí puede salir junto con otra zona, porque la suya sigue cubierta.
  - Si choca, no se registra, y se le dice con quién y en qué día.
  - El descanso médico, la paternidad y el fallecimiento no se bloquean, porque no se planifican.
- **Cambiado**: el supervisor solo registra vacaciones, descanso médico, licencia por paternidad y licencia por fallecimiento. La licencia con goce, la sin goce y el subsidio salen del formulario, pero siguen en la Matriz de asistencia para que el administrador los marque.
- Prueba nueva: `vacaciones_zonas_test` (9 revisiones).

### Nuevo técnico y zona del T2 (2026-10-29)
- **Añadido**: botón **"Nuevo técnico"** en Técnicos y cuadrillas para registrar un técnico líder (T1) o de apoyo (T2) suelto, sin el Excel. Pide tipo, partner, nombres, DNI, celular (opcional) y provincia; el departamento se busca solo.
  - Quien tiene zona propia solo registra en su zona. Sin provincia (sin zona), solo el administrador general.
- **Cambiado**: los tres lugares que registran técnicos (el T2 desde el formulario, el T2 nuevo del editor de cuadrillas y "Nuevo técnico") usan las mismas reglas (`sgsRegistrarTecnico`):
  - DNI de 8 dígitos y único; no se puede registrar dos veces a la misma persona aunque cambie su nomenclatura.
  - El celular, si se pone, de 9 dígitos.
  - El partner debe estar activo.
- **Cambiado**: un técnico sin zona toma la zona de la supervisión donde se usa **desde que se guarda**, no solo al cerrarla. Al cerrar, el T2 pasa a la zona de esa supervisión, porque rota.
- **Cambiado**: en el editor de cuadrillas, la lista de T2 ya no muestra a los que no tienen zona (salvo al administrador general), y solo el administrador general puede dejar una cuadrilla sin provincia.
- Prueba nueva: `nuevo_tecnico_test` (10 revisiones).

### T2 sin zona propia (2026-10-29)
- **Corregido**: al elegir el técnico líder, su técnico de apoyo (T2) salía con DNI pero sin nombre. El T2 no tenía zona propia y, con la regla de "técnicos sin zona solo para el administrador general", quedaba fuera de la lista. Ahora el T2 sin zona propia toma la zona de su líder, como ya hacía Técnicos y cuadrillas, en el servidor y en el formulario. Se agregó el caso a `tecnicos_sin_zona_test`.

### Técnicos sin zona: solo el administrador general (2026-10-28)
- **Cambiado**: los técnicos sin zona solo los ve el administrador general (cuenta principal). Antes salían a todos y en todas las zonas.
  - Nadie más los recibe del servidor: ni en las listas del formulario de supervisión, ni en Técnicos y cuadrillas (tampoco el filtro "Sin zona"), ni en Exámenes.
  - Regla común: `sgsVeTecnicosSinZona`.
- Si una supervisión ya tenía guardado un técnico sin zona, se conserva al abrirla y guardarla, aunque quien la abre no lo vea en la lista.
- Prueba nueva: `tecnicos_sin_zona_test`. Se actualizaron `cuadrillas_zona_test` y `cuadrillas_carga_test` a la regla nueva.

### Supervisión: partners y cuadrillas solo de la zona (2026-10-28)
- **Corregido**: en una supervisión de Lima salían cuadrillas y partners de provincia.
  - **La zona del técnico** se calcula con su departamento y su provincia. Uno de Huaura es NORTE CHICO, no LIMA; antes se mezclaba con Lima.
  - **La lista de partners** muestra solo los que trabajan en esa zona, es decir, los que tienen técnicos registrados ahí. Uno que solo está en provincia no sale en Lima; uno de Lima y provincia sale en ambas.
  - **Los técnicos sin zona** solo salen si su partner trabaja en esa zona. Antes salían en todas.
  - Un partner sin ningún técnico con zona sigue saliendo, porque no se sabe dónde trabaja.

### Observaciones: solo de su zona y su área (2026-10-28)
- **Corregido**: **Control y recurrencia** no aplicaba ningún filtro. Cualquier jefe o líder veía las observaciones de todo el país y de las dos áreas. Ahora cada líder ve solo las de su zona y su área, filtradas en la base, y no trae todas las observaciones en cada visita. La lista de zonas del filtro también se limita a las suyas.
- **Corregido**: en **Observaciones**, las listas de los filtros (cuadrillas, partners y zonas) mostraban las de todo el país al líder. Ahora siguen su zona y su área, y en el partner también su área.
- La prueba `entorno_zona_area_test` revisa también Control y recurrencia (21 revisiones).

### Ver como otro usuario (2026-10-28)
- **Añadido**: en Usuarios y roles, un **ojito** en cada usuario activo para ver el sistema como él: su menú, sus pantallas, su zona y su área. Arriba aparece una franja: "Estás viendo como … · solo mirar" con el botón **Volver a mi cuenta**.
- Solo lo puede usar el **administrador general** (la cuenta principal). Nadie puede ver como una cuenta protegida.
- **Solo mirar**: mientras se ve como otro, el servidor rechaza todo lo que guarda (iniciar turno, finalizar, validar, editar, marcar avisos como leídos…); solo se puede salir.
- Queda en la auditoría (`audit_ver_como`: quién, a quién, inicio y fin); al usuario no le llega aviso.
- El inicio de sesión y "Ver como" cargan la sesión con la misma función (`Auth::cargarSesionDe`). Prueba: `05_TEST/api/ver_como_test.php`.

### Cada usuario ve solo su zona y su área; cuadrillas por zona; todo obligatorio salvo el T2 (2026-10-28)
- **Corregido**: un usuario creado para una zona y un área de trabajo veía más de su entorno en varias pantallas:
  - Pendientes y rescates mostraba también las de la otra área. Ahora el filtro común de los dashboards aplica el área.
  - El líder veía todo el país y las dos áreas en: los indicadores, la matriz mensual y la productividad del Dashboard de supervisiones; Observaciones; y el Dashboard de partners. Ahora todas usan su alcance (zona y área).
  - El supervisor del partner veía en Observaciones también la otra área.
  - Prueba nueva: `entorno_zona_area_test` (18 revisiones).
- **Corregido**: en una supervisión en Lima, sin provincia elegida, salían técnicos (T1) de todas las provincias. Ahora salen solo los de las zonas de ese departamento (LIMA y NORTE CHICO). El T2 también se filtra por la zona de la supervisión. Los técnicos sin zona siguen saliendo, marcados.
- **Corregido**: todo lo que el formulario muestra es obligatorio para finalizar, salvo el técnico de apoyo (T2).
  - En el detalle no se exigía el técnico líder (su lista queda oculta detrás del buscador).
  - El brevete nunca se pedía.
  - El Checklist siempre lleva cuadrilla, sea cual sea la modalidad.
  - El servidor exige técnico líder y vehículo siempre que hay cuadrilla (función `sgsSinCuadrilla`).

### Matriz de asistencia (2026-10-28)
- **Añadido**: pantalla **Matriz de asistencia** (Indicadores). Una fila por supervisor directo y una columna por día del mes, con el código y los colores de la tabla de asistencia de WIN, y los totales por código. Filtros de mes, zona y supervisor, y descarga en Excel.
- Cómo se llena sola, en este orden:
  1. La corrección del administrador.
  2. **C** desde la fecha de cese.
  3. La licencia aprobada: **V, LSG, LG, DM, SUB, LPF, LP**.
  4. **A** si inició turno.
  5. **D** los domingos.
  6. **FT** en un día pasado sin turno ni licencia.

  Los días antes de que el usuario existiera en el sistema quedan vacíos.
- **Añadido**: el administrador corrige un día con un clic, por ejemplo un domingo trabajado o una falta justificada. Puede dejar un comentario, el día queda marcado y se puede volver a lo calculado.
- **Añadido**: en Vacaciones y licencias, los tipos **Licencia sin goce de haber**, **Licencia con goce de haber** y **Subsidio**. "Otra licencia" se quita, y las que ya existían pasan a "Licencia con goce de haber".
- **Añadido**: al desactivar a un usuario se anota su **fecha de cese**, y al reactivarlo se borra.
- Permisos nuevos en Roles y permisos: "Ver la matriz de asistencia" (por defecto Administrador, Consulta y Gestión) y "Corregir el código de un día" (por defecto Administrador).
- Cambio de base `2026-10-28_03_matriz_de_asistencia`: tipos de licencia, `usuarios.fecha_cese` y tabla `asistencia_ajustes`.

### Prioridad alta en pendientes (2026-10-28)
- **Añadido**: botón **"Marcar prioridad alta"** / "Quitar prioridad alta" en el detalle de una pendiente. Lo usa quien carga las cancelaciones (administrador; el permiso se puede delegar en Roles y permisos).
- En la pestaña **Pendientes**, las de prioridad salen primero, con la etiqueta **"Prioridad alta"**. Solo la ven los supervisores directos y quien la marca; al partner no se le envía.
- Cambio de base `2026-10-28_02_prioridad_alta_en_pendientes`: columna `supervisiones.prioridad_alta`.
- **Corregido**: al cerrar un rescate o validar una atención, la lista se pedía dos veces y podía salir el aviso "No fue posible conectar con el sistema".

### Cancelaciones transferidas a un partner: correcta o incorrecta, y la valida el directo (2026-10-28)
- **Cambiado**: el supervisor del partner ya no responde "¿Se puede rescatar?". Ahora elige **Cancelación correcta** o **Cancelación incorrecta**, con su observación. Con "incorrecta" sube al menos una foto; con "correcta", las fotos son opcionales.
- **Añadido**: el supervisor directo que le transfirió la orden recibe el aviso "Validar atención del partner". Ve lo que respondió el partner (resultado, observación y fotos) y valida con **Cancelación correcta** (se finaliza), **En proceso de rescate** (pasa a rescate a su cargo) o **Rescatado** (se finaliza como rescatada), con un comentario obligatorio. El administrador también puede validar. El supervisor del partner no cambia, así que su cumplimiento de 24 horas sigue igual.
- **Cambiado**: el resultado "Rescate" ahora se llama **"Rescatado"**, en el formulario y en el cierre del rescate.
- **Cambiado**: en Pendientes y rescates, "Atendidas por partner" pasa a ser **"Partner: por validar"**. En la lista de Supervisiones, esas órdenes muestran "Por validar".
- **Corregido**: el directo que transfirió una orden puede abrirla cuando ya está finalizada. Al transferir de nuevo una orden, se borra el resultado anterior del partner.
- **Añadido**: pestaña **Finalizadas** en "Mi agenda" del partner, con las órdenes que el directo ya validó (cerradas o pasadas a rescate). "En proceso" ya no incluye las validadas. El partner sigue viendo sus órdenes finalizadas, solo para consulta.
- **Añadido**: pestañas **Asignadas a partner** (transferidas que el partner aún no atiende) y **Por validar** (el partner ya respondió) en Supervisiones del directo.
- **Corregido**: las pestañas de "Mi agenda" del partner (Pendientes, En proceso, No revisados) no se veían: una regla de estilo de la primera versión las ocultaba.
- **Eliminado**: "Tomar como rescate" desde la bolsa, que ya no aparecía en pantalla. Se entra a rescate con el "Resultado de la validación".
- Cambio de base `2026-10-28_01_partner_cancelacion_correcta_y_validacion_del_directo`: renombra la columna `partner_rescatable` a `partner_cancelacion_incorrecta` (conserva los datos), agrega el tipo "Validación" al historial ("Propuesta del partner" pasa a ser "Atención del partner") y cambia "Rescate" por "Rescatado" en las cancelaciones ya cerradas.

### Sistema más liviano (2026-10-27)
- **Cambiado**: Técnicos y cuadrillas muestra 50 filas por página (Anterior / Siguiente). La página pasó de 383 KB a 130 KB por visita. Los totales, los filtros y el link general de examen siguen tomando a todos los técnicos del filtro.
- **Cambiado**: el programa de 7 pantallas pasó de la página a archivos `.js` que el navegador y Cloudflare guardan: Dashboard, Línea de tiempo, Usuarios, Observaciones, Cuadrillas, Mi información y Partners (unos 140 KB que ya no se descargan en cada visita).
- **Cambiado**: el rol, el área y las zonas de una lista de usuarios se leen en 2 consultas en total y no en 3 por usuario: filtros del Dashboard y la Línea de tiempo, Usuarios y roles, supervisores visibles para el líder y el corte de lluvias.
- **Eliminado**: código sin uso: 3 funciones de Supervisiones, los roles antiguos SGA, SGI y el alias ROLE_ADMIN, y unos 18 KB de estilos de pantallas que ya no existen.
- Regla del proyecto: skill `sgs-liviano` (`.claude/skills/sgs-liviano`) con las reglas de rendimiento y cómo medirlas.

### Qué registra el líder y con qué acceso (2026-10-27)
- Supervisor de campo, Supervisor de calidad y Supervisor UM: rol **Supervisor**, con acceso (directo o de partner).
- Jefe de operaciones de un partner: rol **Partner**, con acceso a las órdenes de su contrata. Al elegir el cargo, la pantalla pone el rol Partner y la organización Partner.
- Asistente, Asesor, Almacenero y Analista: **sin acceso**, solo sus datos. Se ocultan el usuario, la contraseña y los permisos.
- Todos con la zona y el área del líder. El líder ve en Usuarios solo a su gente.

### Cargos por debajo del líder (2026-10-27)
- **Cambiado**: se quita el cargo "Jefe". Si alguien ya lo tiene, se le muestra como "anterior".
- El líder (coordinador o líder técnico) solo asigna y ve estos cargos: Supervisor de campo, Supervisor de calidad, Supervisor UM, Jefe de operaciones, Asistente, Asesor, Almacenero y Analista. Gerente, Subgerente, Coordinador y Líder técnico están por encima: no los ve ni los asigna.

### El líder registra a sus supervisores sin configurar nada más (2026-10-27)
- **Corregido**: el rol Gestión no traía el permiso para registrar a su equipo (había que marcarlo a mano) y al líder no le aparecía "Nuevo usuario". Ahora lo trae por defecto.
- **Cambiado**: el líder solo registra, edita y da de baja **Supervisores** (directos o de partner), siempre con su zona, su área y sus permisos. Antes también podía crear Jefes de operaciones.

### Área de trabajo: VT en lugar de Averías (2026-10-27)
- **Cambiado**: en WIN a las averías se les dice VT. El área de trabajo ahora es "Instalaciones", "VT (visitas técnicas)", "Instalaciones y VT" o "Almacén". Cambio de base `2026-10-27_02_area_vt_visitas_tecnicas`: renombra a los usuarios que ya tenían "Averías" o "Instalaciones y averías". El tipo de supervisión "Avería" no cambia.

### Fin de lluvia con su duración (2026-10-27)
- **Añadido**: el aviso de "Fin de lluvia" en Teams dice cuánto duró y de qué hora a qué hora, quién la inició (el primero que la reportó) y quién la finalizó (el que avisa que paró). Por ejemplo: "Duró 1 h 25 min (de 14:05 a 15:30) · Inició: … · Finalizó: …".

### Líder técnico: su equipo, sus zonas y su área (2026-10-27)
- **Añadido**: cargo **"Líder técnico"**.
- **Añadido**: permiso **"Registrar, editar y dar de baja a su equipo"** (Usuarios y roles), que el administrador da a un líder. Con él, el líder:
  - ve en Usuarios solo a quienes tienen un rol por debajo del suyo, dentro de sus zonas y de su área (no a sus pares, superiores ni a los de "todas las zonas");
  - al registrar o editar, solo le aparecen esos roles, sus zonas, su área y sus propios permisos;
  - no puede modificarse a sí mismo;
  - lo que registra entra de inmediato;
  - puede dar de baja a los suyos; reactivar sigue siendo de la cuenta principal.
- **Cambiado**: un **Coordinador (Gestión)** con zonas o área marcadas ve solo eso: supervisiones, pendientes, supervisores (línea de tiempo, monitor y dashboard), observaciones, técnicos, exámenes, vencimientos y clima. Sin zonas y con ambas áreas ve todo, como antes. El Coordinador ahora puede llevar zonas (sin zonas = todo).
- **Cambiado**: los roles se muestran por lo que hacen: Coordinador → **Gestión**, Gerente → **Consulta**, Jefe de operaciones → **Partner** (el valor guardado no cambia). SGA y SGI ya no aparecían en la lista.
- Prueba nueva: `05_TEST/integration/lider_equipo_test.php`.

### El partner revisa sin saber quién canceló (2026-10-27)
- **Corregido**: cuando se asigna una orden a un supervisor de partner, él (y el jefe de operaciones del partner) veía qué partner la canceló y qué cuadrilla la atendió (técnicos, DNI y placa). Ahora el servidor no le envía esos datos, ni en la lista ni en el detalle, y en su pantalla no aparecen esas columnas ni esa sección. Así revisa la orden sin sesgo. WIN y el administrador siguen viéndolo todo.

### Zonas de Lima, Callao y Norte Chico, y área de trabajo (2026-10-27)
- **Añadido**: zonas de trabajo **LIMA**, **CALLAO** y **NORTE CHICO**. El catálogo de ubicaciones suma los distritos oficiales de la provincia de Lima (43), del Callao (7) y de Huaura, Huaral y Barranca (29). Cambio de base `2026-10-27_01_zonas_lima_callao_y_norte_chico`.
- La zona la calcula el sistema a partir de la ubicación oficial: es el departamento, salvo LIMA / HUAURA, HUARAL o BARRANCA, que son NORTE CHICO (`SGS_ZONAS_POR_PROVINCIA` en `config/territorial.php`). Las direcciones se siguen guardando con su departamento, provincia y distrito reales. Se aplica en la bolsa de pendientes, la carga y la corrección de pendientes, la asignación a partners, los rescates, las observaciones, los dashboards (supervisiones, pendientes y partners) y la zona de los técnicos (Huacho → NORTE CHICO). El supervisor del Norte Chico ve LIMA como departamento, pero solo las provincias Barranca, Huaral y Huaura.
- **Cambiado**: el **área de trabajo** del usuario (ya existía) ahora filtra la bolsa de pendientes. "Instalaciones" solo ve instalaciones; "Averías" solo averías, postventa, reiteradas y garantías. Con ambas, o con otro valor, ve todo, así que provincias no cambia. La carga de pendientes las asigna y avisa por zona y área.
- El corte de lluvias solo muestra las zonas con supervisores o con lluvias, así Lima, Callao y el Norte Chico no salen como "sin lluvia" mientras no tengan supervisores.
- Prueba nueva: `05_TEST/integration/zonas_lima_areas_test.php`.

### Instalar la app en Huawei y otros celulares (2026-10-27)
- **Corregido**: en el navegador de Huawei (y en Safari del iPhone, Firefox o los navegadores dentro de WhatsApp o Teams) no aparecía "Instalar app". Solo Chrome, Edge y Samsung avisan que se puede instalar. Ahora, en el celular, el botón aparece igual y muestra los pasos de ese navegador ("Añadir a la pantalla de inicio").

### Corregir pendientes cargadas (2026-10-27)
- **Añadido**: en el detalle de una cancelación pendiente (cargada por Excel, sin iniciar y sin rescate), quien carga las cancelaciones (el administrador) tiene el botón **"Corregir datos"**. Corrige ticket, gestión o actividad, partner, cuadrilla, departamento, provincia y distrito, dirección, fecha y motivo de cancelación, coordenadas y observación previa.
- La pendiente sigue sin iniciar. Se valida igual que en la carga: la ubicación contra el catálogo, el ticket que no esté en otra supervisión y el partner activo. Si cambia el departamento, pasa a la bolsa de la nueva zona y se avisa a sus supervisores. Si está asignada a un supervisor de partner, no se cambian su partner ni su zona.
- Para los demás usuarios no cambia nada. En Roles y permisos, "Importar cancelaciones" ahora dice "Importar cancelaciones y corregir las pendientes cargadas".

### Ubicaciones: Huancayo corregido y validación al cargar datos (2026-10-26)
- **Corregido**: "HUANCAYO" figuraba como departamento en el catálogo de ubicaciones, repitiendo los distritos de JUNÍN › HUANCAYO. Se quitó la repetición y los datos guardados con ese departamento pasan a JUNÍN. Cambio de base `2026-10-26_05_huancayo_no_es_departamento`. Se retiraron los arreglos que lo trataban como alias.
- **Añadido**: la carga de cancelaciones (Excel) revisa departamento, provincia y distrito contra el catálogo. La fila que no existe no se carga y va a "Filas con problemas" con el motivo y, si es de otro lugar, dónde está. Ejemplos: "HUANCAYO no es un departamento: es una provincia de JUNÍN", "La provincia CHICLAYO no es de AREQUIPA: es de LAMBAYEQUE", "El distrito X no existe en…". Se guardan los nombres del catálogo, con tildes. Igual al registrar un técnico de apoyo con provincia (`sgsValidarUbicacion` en `zonas_peru.php`).

### Foto de la lluvia nítida y programación del corte (2026-10-26)
- Se probó un visor de fotos (`foto.php`) para el celular y se retiró el mismo día (2026-10-27) a pedido del usuario: tocar la imagen en el celular abre directo su enlace.
- **Corregido**: los envíos programados del corte no salían si no había una tarea programada (cron) en cPanel. Ahora salen también con el uso del sistema: cualquier pantalla revisa, como mucho cada 5 minutos, si ya toca un horario y lo envía después de mostrar la página. Cada horario se aparta antes de enviarlo, para que nunca salga dos veces. El cron sigue sirviendo para la hora exacta.
- **Cambiado**: solo la cuenta principal programa las horas de envío del corte. A los demás administradores no les sale "Programar envíos" y el servicio les responde 403.
- **Corregido**: la foto del aviso de lluvia se veía borrosa en Teams, porque el celular la reducía a 400 px y menos de 19 KB. Ahora se envía como archivo a 1600 px (JPEG 82 %). En el servidor (https) se guarda con nombre al azar en `uploads/lluvias_teams/` y se borra sola a los 90 días; Teams recibe el enlace. La foto se ve directo en el mensaje: en el celular, al tocarla se abre en el navegador para ampliarla; en la PC se amplía dentro de Teams (sin botones extra). Sin https (PC local), el servidor la reduce para que entre en el mensaje.

### Corte de lluvias legible en el celular (2026-10-26)
- **Cambiado**: el corte muestra solo los **últimos 7 días**: los envíos antes de las 12:00 llegan hasta ayer y los de las 12:00 en adelante incluyen el día (corte temprano = días anteriores; corte de la tarde = cómo fue el día) (antes, el mes completo: ancho e ilegible en el celular). Columnas más anchas con la fecha (dd/mm, cruza de un mes a otro sin problema) y letra más grande; el título y el resumen por zona son de esos 7 días.
- Se quita la opción "Incluye hoy" de los envíos programados: lo decide la hora de cada envío. Cambio de base `2026-10-26_04_corte_de_lluvias_siempre_hasta_ayer` (quita la columna `lluvias_cortes_programados.incluye_hoy`; los horarios se conservan).
- **Corregido**: en Teams del celular la matriz no se podía ampliar (allowExpand solo funciona en la PC). Ahora, con el corte enviado desde el servidor, en el celular, tocar la imagen la abre en el navegador, donde se amplía con los dedos; en la PC se amplía dentro de Teams. El mensaje ya no lleva botones ni enlace al SGS.
- **Añadido**: resumen por zona en texto dentro del mensaje (horas del mes y días con lluvia, de mayor a menor; las zonas sin lluvia en una línea), que se lee en el celular sin abrir la imagen.
- La línea "… used a Workflow template to send this card" la agrega Teams a los mensajes de flujos de trabajo: no se puede quitar.

### App instalable en el celular (PWA, 2026-10-26)
- **Añadido**: el sistema se instala como app desde Chrome (ícono WIN y nombre "SGS WIN" en la pantalla del celular, abre a pantalla completa con la barra en naranja). Botón "Instalar app" en el menú, que aparece solo cuando el equipo lo permite.
- `manifest.webmanifest`, íconos en `03_FRONTEND/src/assets/img/app/`, `app-instalable.js` (en index.php y login.php) y `sw.js`. Liviano: el trabajador de fondo no guarda páginas, datos ni la API; solo muestra `offline.html` ("Sin conexión") cuando una pantalla no carga por falta de señal. `.htaccess`: tipo del manifiesto y `sw.js` sin caché.
- Necesita HTTPS (el hosting ya lo tiene). Base para generar después una APK (TWA) si se quiere.
- **Bienvenida al abrir la app** desde el ícono (`start_url` con `?origen=app`): la misma animación del ingreso; con sesión saluda por nombre, sin sesión muestra "SGS WIN" y luego el ingreso. Se quita `?origen=app` para que recargar no la repita. La bienvenida pasa a ser un componente (`layouts/bienvenida.php`, `sgs-bienvenida.css`, `bienvenida.js`) que usan el ingreso y la apertura de la app.
- **Una sola pantalla al abrir**: Android muestra primero su pantalla propia (naranja + logo, no se puede quitar). La bienvenida de la app ahora arranca igual —naranja plano y el logo solo al centro— y desde ahí sube el logo, aparecen las fibras, el saludo y la barra (2,4 s): se ve como una sola animación.
- **Corregido**: al abrir la app salía siempre "Activa tu ubicación / Verificando ubicación…" (el GPS se revisaba por sesión y cada apertura es una sesión nueva) y tapaba la bienvenida. Ahora la última ubicación sobrevive entre aperturas (localStorage, 15 min), la primera verificación es silenciosa y la pantalla del GPS aparece solo si falla, falta el permiso o tarda más de 6 s. La bienvenida va por encima de todo mientras dura.

### Roles y permisos por pantalla y usuarios por activar (2026-10-26)
- **Corregido**: quitar "Ver" de una pantalla dejaba marcados Editar, Eliminar o Agregar. Ahora el catálogo es por pantalla (una por cada pantalla del menú) y todo lo de una pantalla depende de su "Ver": en el editor se desmarca y bloquea, al guardar se descarta (`Auth::conDependencias`) y en el servidor no vale aunque hubiera quedado de antes (`Auth::can` exige el "Ver", `Auth::permisoRequerido`).
- **Rediseño del editor de permisos**: una fila por pantalla, agrupadas como el menú (Indicadores, Supervisiones, Seguimiento, Observaciones, Personal), con columnas Ver / Editar / Eliminar / Opciones. La matriz "Qué puede hacer cada rol" usa las mismas pantallas y secciones.
- **Usuarios por activar**: si un usuario lo crea (o le da acceso) un administrador que no es la cuenta principal, queda "Por activar": no ingresa hasta que la cuenta principal lo active; ella recibe el aviso en la campana. Solo la cuenta principal activa usuarios; los demás administradores pueden desactivar. Estado nuevo "Por activar" en Usuarios y roles. Cambio de base `2026-10-26_03_usuarios_por_activar_por_la_cuenta_principal` (columna `usuarios.por_activar`).
- **Roles al día en cada actualización**: prueba nueva `05_TEST/api/catalogo_permisos_test.php` falla si una pantalla pide un permiso que no está en Roles y permisos, si un permiso no tiene pantalla y sección, o si un rol trae editar sin ver. Prueba nueva `05_TEST/integration/usuarios_activacion_permisos_test.php`.

### Seguridad: cuenta protegida y cierre por inactividad (2026-10-26)
- **Cuenta protegida** (`Auth::USUARIOS_PROTEGIDOS = ['eplasencia']`): ningún otro usuario, ni otro administrador, puede verla en detalle, editarla (datos, rol, permisos), desactivarla, cambiarle la contraseña ni desbloquearla; solo su titular. En Usuarios aparece como "Cuenta protegida" sin botones. Cada intento queda en el registro de auditoría.
- Como nadie más puede desbloquearla, 3 contraseñas incorrectas la bloquean **30 minutos** (no de forma indefinida), para que nadie la deje fuera a propósito.
- **Cierre por inactividad: 4 horas** (`SGS_SESION_INACTIVA`). El servidor cierra la sesión sin peticiones en 4 h; la pantalla la cierra si nadie toca, escribe ni mueve nada en 4 h aunque quede abierta (todas las pestañas comparten la hora). El ingreso avisa el motivo.
- Las sesiones se guardan en una carpeta propia (`08_LOGS/runtime/sesiones`, bloqueada a la web) con su propia limpieza: en un hosting compartido la carpeta común las borraba a los 24 minutos. Al subir este cambio, todos vuelven a ingresar una vez.
- Prueba nueva `05_TEST/integration/seguridad_sesion_test.php`; las pruebas que fabrican sesiones usan la carpeta nueva.

### Bienvenida al ingresar (2026-10-26)
- **Añadido**: al iniciar sesión, unos 2 segundos de bienvenida antes de entrar: fondo naranja WIN, pulsos de luz por fibra óptica, el logo, "¡Hola, Nombre!" y una barra de avance. Solo CSS y un SVG en línea (`sgs-login.css`, `login.php`); con "reducir movimiento" se muestra quieta y más corta.

### Vacaciones, descansos médicos y licencias (2026-10-26)
- **Añadido**: en Mi turno, el supervisor directo registra vacaciones, descanso médico o licencias (paternidad, fallecimiento, otra) con fechas, comentario y sustento (foto o PDF; obligatorio en descanso médico). Hasta 60 días por solicitud, hasta 30 días hacia atrás, sin cruzar fechas con otra suya. Puede anular las pendientes.
- En el Monitor de turnos, administración, gerencia y coordinación aprueban o rechazan (con motivo) y pueden anular una aprobada. Avisos en la campana a los jefes al pedir y al supervisor al decidir.
- Con una ausencia aprobada ese día **no se inicia turno**, y el Monitor muestra al supervisor con su ausencia (no como "Sin iniciar").
- El sustento es un dato personal: se guarda en `11_PRIVADO/ausencias` (bloqueada a la web y fuera de Git) y solo se abre por el sistema para el dueño y los jefes; entra en el respaldo de fotos.
- Cambio de base `2026-10-26_02_vacaciones_descanso_medico_y_licencias_de_supervisores` (tabla nueva `ausencias_supervisores`). Prueba nueva `05_TEST/integration/ausencias_test.php`.

### Revisión de rendimiento para ~2000 usuarios (2026-10-26)
- **Campana de notificaciones**: con la pestaña oculta ya no consulta cada minuto (al volver se actualiza). Era la consulta automática más repetida: corre en todas las pantallas de todos los usuarios. Igual en la Línea de tiempo de supervisores.
- **Lista de supervisiones**: el número de observaciones se cuenta solo para las filas de la página (por índice); antes se agrupaba toda la tabla de observaciones en cada carga.
- **Logo**: `win-logo-blanco.png` de 23 KB (416 px) reemplaza a `win-wordmark-white.png` de 440 KB (1935 px); se carga en todas las pantallas y en celular con datos se notaba.
- **Base**: cambio `2026-10-26_01_quitar_indices_duplicados` quita dos índices repetidos (supervisiones.partner_id y asistencia_eventos.asistencia_id), que hacían más lento cada guardado sin acelerar consultas.
- **Código sin uso eliminado**: acción `asistencia_calendario` (sin pantalla y con un error: contaba estados que no existen, siempre daba 0) y `registrar_permiso`/`registrar_vacaciones` (sin pantalla; un supervisor podía marcarse vacaciones llamándola directo). Funciones `Auth::isAdministrator`, `Auth::requirePermission`, `Auth::requireRoles` y `nombreCortoSupervisor`, que nadie llamaba.
- `Auth::permissionCatalog()` se arma una sola vez por petición.

### Cerrar turno solo sin supervisiones abiertas (2026-10-26)
- **Cambiado**: "Finalizar turno" no cierra el turno si el supervisor tiene una supervisión Iniciada o En proceso: avisa cuál (código y pedido) y ofrece ir a terminarla. Los rescates (Pendientes) no bloquean, y el cierre automático de las 23:59 sigue igual.
- Prueba nueva `05_TEST/integration/cierre_turno_supervision_abierta_test.php`.

### Corrección: técnicos de apoyo "Sin zona" (2026-10-24)
- **Corregido**: el T2 registrado desde la supervisión ("Registrar … como técnico de apoyo") quedaba sin zona. Ahora toma el departamento y la provincia de la supervisión.
- Al finalizar una supervisión, el T2 queda en el departamento y provincia donde trabajó (rota entre cuadrillas: muestra su última zona); el T1 la toma solo si no tenía.

### Corrección: T1 que se perdía y T2 que depende del T1 (2026-10-24)
- **Corregido**: al reabrir una supervisión en proceso (por ejemplo, cuando el celular recarga la página al apagar la ubicación), la lista de técnicos líderes no se volvía a armar con el partner de esa supervisión: el T1 quedaba vacío y solo quedaban el T2 y el vehículo, y sin T1 el T2 no pasaba a la cuadrilla. Ahora la lista se arma con el partner y el T1 guardados.
- **Cambiado**: el T2 (y su DNI) se habilitan recién al elegir el T1. Al elegir otro T1 el T2 pasa a su técnico de apoyo habitual (o queda vacío); al quitar el T1 se quitan el T2 y el vehículo. Al abrir una supervisión guardada se conserva el T2 que registró el supervisor.

### Corte diario de lluvias en Teams (2026-10-23)
- **Añadido**: `07_SCRIPTS/corte_lluvias.php` publica cada mañana (cron 08:00) la matriz mensual de lluvias: zonas × días del mes hasta ayer, con el total y la leyenda de tonos.
- La imagen la dibuja el servidor (`02_BACKEND/src/config/lluvias_corte.php`, extensión GD) al doble de resolución, con la letra Nunito (`02_BACKEND/recursos/fuentes`, licencia OFL) y los colores de Clima. Se guarda en `uploads/cortes_lluvia/` con nombre al azar (90 días) y el mensaje lleva su enlace, así no tiene el límite de ~28 KB de Teams y se puede ampliar. Botón "Ver en el SGS".
- **Botón "Enviar corte a Teams"** en Clima, junto a "Pantalla completa" (solo personal administrativo): publica ya el mismo corte, para probarlo o reenviarlo. En un servidor sin https la imagen va dentro del mensaje, con menor resolución.
- **Programar envíos** en Clima (solo personal administrativo): horas del día en que el corte sale solo (hasta 8), cada una "hasta ayer" o "incluye hoy", con activar/pausar y eliminar. Queda programado el de las 08:00 (hasta ayer). Una sola tarea de cPanel cada 15 minutos (`corte_lluvias.php --programados`) envía lo que toque y no repite el mismo día. Cambio de base `2026-10-23_01_envios_programados_del_corte_de_lluvias` (tabla `lluvias_cortes_programados`).
- `sgsEnviarTeamsLluvias()` separa el envío de la tarjeta; los avisos de lluvia lo usan.

### Corrección: el T2 guardado no salía en la siguiente supervisión (2026-10-23)
- **Corregido**: al finalizar una supervisión, la cuadrilla del técnico líder se actualiza (T2 y vehículo), pero la pantalla seguía usando la lista de técnicos que cargó al abrirse. Si el supervisor iniciaba otra supervisión sin recargar la página, el T2 no se completaba solo. Ahora, después de finalizar, la lista se vuelve a pedir al abrir la siguiente.

### Aviso de lluvias en Teams (2026-10-23)
- **Añadido**: cuando un supervisor avisa que empezó a llover o que paró, se publica un mensaje en un grupo de Teams: solo la zona, la hora, quién la reportó primero y quién la finalizó.
- **Configuración**: la dirección del flujo de Teams va en `09_CONFIG/teams_lluvias.local.txt` (bloqueado a la web y fuera de Git) o en la variable `SGS_TEAMS_LLUVIAS_URL`. Sin ella no se envía nada y el sistema sigue igual. Si Teams falla, el aviso de lluvia se guarda igual y el error queda en el log.
- **Foto y comentario**: "Está lloviendo" abre una ventana que pide una foto y un comentario corto (obligatorios). El celular reduce la foto a 400 px y baja la calidad hasta que pese 19 KB o menos (Teams acepta mensajes de unos 28 KB); la foto y el comentario van solo al mensaje de Teams, no se guardan en el sistema.
- **Anular un aviso por error**: al eliminar desde Clima una lluvia de hoy, se publica "Aviso de lluvia anulado" en el grupo, con la hora del inicio y quién lo anuló.

### Roles y permisos: ver, editar y eliminar por módulo (2026-10-23)
- **Añadido**: permisos propios para los módulos nuevos, que hasta ahora dependían de reglas fijas en el código y no salían en Roles y permisos: Dashboard de partners, Pendientes y rescates, Clima (ver, avisar lluvias, eliminar), Exámenes (ver, generar links, anular), Técnicos y cuadrillas (ver, editar, cargar Excel), Partners (ver, editar, eliminar) y eliminar observaciones. Todos se pueden personalizar por usuario.
- **Sin cambios de acceso**: los permisos por defecto copian lo que cada rol veía. El supervisor de partner sigue sin entrar a estos módulos aunque se le dé el permiso (`Auth::puede` exige personal de WIN).
- **Matriz** en Usuarios › Roles y permisos: por módulo y rol, qué puede ver, editar y eliminar.
- **Clima**: quien tenga "Eliminar registros de lluvia" puede borrar un aviso hecho por error desde la bitácora.
- Prueba nueva `05_TEST/integration/permisos_modulos_test.php`.

### Clima en vivo: línea de tiempo por zona y matriz (2026-10-23)
- **Añadido**: línea de tiempo de lluvias por zona (solo lluvias, hora por hora, con la línea de "ahora"); se elige el día y también al tocar un día del calendario. Cada lluvia se ve como intervalo: hora de inicio a la izquierda y de fin a la derecha ("sigue" si no paró). Bajo cada zona, una barra proporcional con el total de horas de lluvia del día. Al pasar el cursor: quién avisó, quién cerró y qué hacían.
- **En vivo**: la pantalla Clima se actualiza cada 30 s mientras está a la vista (indicador "En vivo · actualizado a las hh:mm"); la matriz tiene botón de pantalla completa y va debajo de la bitácora, con la nube en cada celda con lluvia.

### Matriz mensual de lluvias (2026-10-23)
- **Añadido** en Indicadores › Clima: matriz de zonas × días del mes con las horas de lluvia (h:mm) y el total por zona, como la matriz mensual de supervisiones. Se arma en el navegador con los datos que ya trae la pantalla (sin consultas nuevas). Celdas en los tonos de la lluvia según las horas (sección 59).

### Manuales para gerencia y dos arreglos de pantalla (2026-10-22)
- **Añadido**: `01_DOCUMENTACION/09_MANUALES/Manual_Supervisor_SGS.pdf` (7 páginas, celular) y `Manual_Administrador_SGS.pdf` (11 páginas, escritorio), con capturas actuales en `img_manuales/` y estilo común `manual.css`. Las capturas usan datos de ejemplo, que se borraron después.
- **Corregido**: en Observaciones, en el celular, las tarjetas cortaban los textos por la derecha (cuadrilla, partner, supervisor, estado) y dejaban huecos. Ahora la etiqueta va a la izquierda y el valor a la derecha, con salto de línea.
- **Corregido**: en el Dashboard de partners, los 6 indicadores en una fila partían las etiquetas a mitad de palabra; en pantallas medianas van en dos filas de 3.

### Cambiar el T2 o registrar uno nuevo en la supervisión (2026-10-21)
- **Corregido**: con un técnico ya elegido, el campo quedaba fijo y solo se liberaba con la X pequeña de la derecha; al tocar el campo no pasaba nada, y los supervisores reportaban que no podían cambiar el T2 ni registrar uno nuevo. Ahora, al **tocar el campo**, se abre la lista completa con el nombre seleccionado: se elige otro técnico o se escribe uno nuevo (sale "Registrar … como técnico de apoyo"). Si sale sin elegir, queda el que estaba. La X sigue quitándolo. Aplica al T1 y al T2, en la supervisión nueva y en la edición.
- El servidor ya permitía cambiar y registrar el T2: se comprobó en la supervisión y en Técnicos y cuadrillas.

### Coordenadas a mano para todos los supervisores (2026-10-20)
- **Cambiado**: en cualquier modalidad (presencial o remota) el supervisor puede escribir o pegar las coordenadas a mano; antes solo en la remota o siendo administrador. El GPS se sigue tomando solo al iniciar y con "Actualizar ubicación". Si el GPS seguía buscando cuando el supervisor escribe, se detiene para no borrar lo escrito. Cada cambio de coordenadas sigue quedando en el historial (`supervision_coordenadas_historial`).
- **Eliminado**: la regla que volvía a tomar el GPS al pasar de remota a presencial y las marcas internas de origen y precisión, que ya no se usan.

### Dashboard de partners, lluvia por zona y error "Data truncated for column 'estado'" (2026-10-20)
- **Corregido**: al registrar una supervisión salía "Data truncated for column 'estado'". En la base, la opción "Sí" del checklist (EPP, indumentaria, materiales) estaba guardada con la tilde mal codificada y la rechazaba. Cambio de BD `2026-10-20_03`: corrige la lista y recupera como "Sí" las respuestas que quedaron vacías por ese error.
- **Dashboard de partners** (Indicadores, solo administración): lo que antes era la vista "Partners" del Dashboard de supervisiones, ahora en su propia pantalla y con las piezas comunes (`api/dashboard_partners.php`, `dashboard_partners.js`). Trae el cumplimiento en 24 h (por partner, por supervisor del partner y las órdenes bloqueadas) y las observaciones y descargos. Filtros: fechas, partner y zona.
- **Sin información repetida**:
  - el Dashboard de supervisiones ya no tiene las pestañas Supervisión/Partners;
  - Pendientes y rescates ya no tiene la tabla "Por supervisor de partner", porque es la misma que la del Dashboard de partners, que además cuenta todas las órdenes transferidas;
  - se quitaron del API de dashboard las acciones `cumplimiento_partners` y `observaciones_partners`.
- **Lluvia por zona** (cambios de BD `2026-10-20_04`, tabla `lluvias_zona`, y `2026-10-20_05`, comentarios de inicio y fin):
  - En Mi turno, el supervisor directo marca "Está lloviendo" y "Ya paró la lluvia" en su zona, tocando la nube animada (nube clara con sol; con lluvia, azul con gotas que caen) o el botón.
  - La lluvia **no cambia su actividad**, porque puede llover hasta en plena supervisión. Al avisar y al cerrar, el sistema anota solo qué hacía cada uno: "Supervisando TCK-123", "En almuerzo", "En trabajo remoto", "En turno"…
  - Hay una sola lluvia abierta por zona: inicio = el primero que la avisó, fin = el que la cerró. Si nadie la cierra, se cierra sola cuando quien la avisó termina su turno, o al final del día.
  - **Línea de tiempo**: un bloque azul con gotas, de su inicio a su fin, detrás de los demás bloques. Al tocarlo muestra quién avisó, quién cerró, qué hacía cada uno y qué hizo ese supervisor mientras llovía. La nube junto al nombre sale **solo mientras llueve**.
  - **Indicador "Clima"** (Indicadores; administración, y supervisor directo con sus zonas). En Mi turno la sección se llama "Clima en su zona":
    - días con lluvia, lluvias, horas, duración promedio y zona con más lluvia;
    - horas por zona;
    - **calendario del mes**, con los días de lluvia en tres tonos según las horas;
    - **bitácora**: fecha, zona, inicio (quién avisó y qué hacía) y fin (quién cerró y qué hacía). Al tocar un día del calendario, la bitácora muestra solo ese día.
  - Color propio de la lluvia, azul acero sobrio (`--sgs-lluvia`, sección 57), siempre con ícono y texto.
  - Iniciar y terminar una actividad del turno quedó en funciones comunes (`sgsIniciarActividad`, `sgsTerminarActividad`, `sgsTurnoAbiertoHoy`, `sgsActividadAbierta` en `config/turnos.php`).
  - Una actividad a la vez: con almuerzo, reunión, remoto… abierto, primero se termina ("Reanudar turno") antes de iniciar otra. Antes se cerraba en silencio.
  - Se descartó el "trabajo remoto por lluvia", que se probó primero; no quedó código de esa versión.
- **Línea de tiempo: tiempo hasta la primera actividad**: el tramo desde el inicio del turno hasta su primera actividad no se dibujaba ni se sumaba (solo se contaban los traslados entre supervisiones). Ahora aparece como "Hasta la 1.ª actividad", y si todavía no hace nada sigue corriendo. Su detalle muestra cuánto fue.

### Buscador de listas que no filtraba y aviso claro en los dashboards (2026-10-20)
- **Corregido**: en "Solución aplicada o cierre técnico" (Avería, Reiterada, Garantía) y "Trabajo programado" (Postventa), al escribir no se filtraba la lista y había que bajar. Al escribir la primera letra se vaciaba la opción elegida y ese cambio borraba lo escrito. Ahora:
  - el texto se mantiene y la lista se filtra;
  - **Enter** elige la primera coincidencia y **Escape** cierra;
  - al salir sin elegir, la caja muestra lo que realmente quedó elegido.
  - Es el buscador genérico (`activarBuscadorSelect`): aplica en el formulario nuevo y en el de detalle. Los buscadores de técnicos y de observaciones no tenían la falla.
- **Dashboards**: si el servidor no responde con datos (por ejemplo, falta subir un archivo), se muestra "No se encontró el servicio de datos en el servidor…" en vez de un error técnico ("Unexpected token… not valid JSON").

### Dashboard "Pendientes y rescates" y menú por Indicadores y Personal (2026-10-20)
- **Pendientes y rescates** (Indicadores), sobre las cancelaciones cargadas por Excel. Filtros: fechas de carga, partner y zona. La administración ve todo; el supervisor directo, su zona.
  - Indicadores: cargadas, pendientes sin tomar, en validación, en rescate, rescatadas, cancelación correcta, **% de rescate** (de las cerradas) y **tiempo de atención** (de la carga al cierre).
  - Gráficos: embudo, antigüedad de las pendientes sin tomar (menos de 24 h, 1 a 3 días, más de 3 días), cargadas por zona, % de rescate por partner, motivos de cancelación, rescates por supervisor y cargas por día.
  - Tabla de órdenes de 50 en 50, con filtro por estado, búsqueda y Excel.
- **Menú**: "Indicadores" junta los dashboards (Dashboard de supervisiones, Pendientes y rescates, Exámenes); "Personal" reemplaza a "Administración" (Usuarios y roles, **Técnicos y cuadrillas**, Partners). "Dashboard" pasa a llamarse **Dashboard de supervisiones** y "Cuadrillas", **Técnicos y cuadrillas**.
- **Una sola fuente para las pendientes**: se quitó la sección "Pendientes cargadas" del Dashboard de supervisiones (repetía la misma información); ahora todo está en Pendientes y rescates.
- **Pendientes y rescates, por supervisor**: filtro por supervisor directo; estados nuevos "En partner" y "Atendidas por partner" (con vencidas a más de 24 h); tabla **Por supervisor directo** (tomadas, atendió él, en validación, en rescate, rescatadas, transferidas, atendió el partner, vencidas en partner, tiempo y % de atención) y tabla **Por supervisor de partner** (asignadas, atendidas, en plazo, vencidas, tiempo de respuesta y % a tiempo). En la tabla de órdenes, debajo del responsable, se ve quién la atiende en el partner.
- **Código común de dashboards, sin repetir**:
  - `config/dashboard.php`: filtros, consultas agregadas, tabla por páginas y Excel;
  - `assets/js/sgs-dashboard.js`: gráficos, ayuda flotante, tabla y filtros;
  - clases `.dsh-*`.
  - El dashboard de Exámenes ya usa estas piezas.
- **Código que ya no se usaba, eliminado**: acciones y funciones del link individual de examen (generar, anular, historial) y sus estilos. Los links individuales ya enviados siguen abriendo hasta vencer.
- Pruebas: `dashboard_pendientes_test.php` (10/10); `examen_enlaces_test.php` reescrita para los links ya enviados.

### Examen de seguridad "Trabajo en altura", dashboard de exámenes y técnicos por separado (2026-10-20)
- **Examen real "Seguridad: trabajo en altura"** (telecomunicaciones): banco de 50 preguntas en 11 temas (postes, escaleras telescópicas, arnés y su inspección, anclaje y línea de vida, riesgo eléctrico, clima, señalización, permiso y ATS, rescate y trauma por suspensión). A cada técnico le tocan **20 al azar** (al menos una por tema) con las alternativas mezcladas.
  - Formatos: casos de campo, una correcta, marcar todas las correctas, verdadero o falso y ordenar pasos.
  - **10 minutos**, aprueba con **90 %**, **una sola oportunidad**. Si se corta, vuelve a entrar con su DNI y sigue donde quedó (el tiempo sigue corriendo); al vencer el tiempo se califica lo respondido.
  - Una pregunta por pantalla (pensado para celular), con avance, reloj y mapa de preguntas; cada respuesta se guarda al momento.
  - Al terminar ve su nota, si aprobó y los **temas para reforzar**, nunca las respuestas correctas (se califica en el servidor).
  - Banco en `config/examenes/altura.php`; motor en `config/examen_motor.php`; pantalla `assets/js/examen.js`. Para agregar otro examen basta otro archivo en esa carpeta.
- **Al generar el link se elige el examen de una lista** (antes se escribía un nombre).
- **Dashboard "Exámenes"** (menú Supervisiones), con filtros de fecha del link, examen, partner y zona:
  - indicadores: convocados, rindieron, % de aprobación, nota promedio y por rendir;
  - gráficos: aprobación por partner y por zona, temas con más errores, notas por rango y exámenes por día;
  - tabla de resultados por técnico, con descarga a Excel.
  - Gráficos sin librerías, de una sola serie y con su texto; verde/rojo solo en etiquetas con su palabra (validado: no se distinguen con daltonismo).
  - La administración ve todo; el supervisor directo, su zona.
- **Cuadrillas por vistas**: Cuadrillas | Técnicos líderes (T1) | Técnicos de apoyo (T2), con los mismos filtros, DNI y celular, a quién apoya cada T2 y el **último examen** de cada técnico.
- Base de datos: cambio `2026-10-20_02` (examen del link, avance y nota de cada técnico, tabla `examen_respuestas`).
- **Más liviano** (mismo día):
  - el dashboard calcula indicadores y gráficos **en la base de datos** (una sola base de filtros compartida por dashboard, tabla y Excel) y envía solo los totales (unos 2 KB);
  - la tabla llega **de 50 en 50**, con el filtro por resultado y la búsqueda resueltos en el servidor (antes viajaban hasta 3 000 filas);
  - Cuadrillas **cuenta** los T2 para su pestaña en vez de traer la lista, y busca el último examen solo en las vistas que lo muestran.
  - Corregido de paso: agrupar por el alias "estado" agrupaba por la columna `estado` de partners (ahora por posición).
- Pruebas: `examen_general_test.php` (32/32); `acceso_y_cuadrillas_test.php` ajustada.

### Link general de examen y edición de cuadrillas para supervisores directos (2026-10-20)
- **Un link para un grupo**: en Cuadrillas se filtra (partner, zona, documentos, búsqueda) y el botón **"Link de examen (N cuadrillas)"** genera **un solo link** para todos los técnicos de esas cuadrillas: cada **T1 y su T2**. Antes era un link por técnico, desde cada fila (ese botón se quitó; los links individuales ya enviados siguen sirviendo hasta vencer).
- Antes de generar se ve el resumen (cuadrillas, T1, T2) y la lista de **técnicos sin DNI**, con "Registrar DNI" (abre el editor de esa cuadrilla). **Si alguno no tiene DNI, el link no se genera.** Los de lista negra no entran.
- **El técnico entra con su DNI** (`examen.php?g=…`): solo los del grupo; un DNI ajeno se rechaza; cada uno rinde una vez. 5 DNI equivocados desde un equipo (o 40 en total) bloquean ese link por 15 minutos.
- **Links generados**: quién lo generó, con qué filtro, cuántos técnicos ya entraron ("Ver técnicos": entró / falta) y "Anular". El supervisor ve los suyos; la administración, todos.
- **Supervisores directos editan cuadrillas** (T1 y T2 con DNI y celular, vehículo, estado y zona), **solo las de su zona** y solo hacia provincias de su zona. La carga y descarga de técnicos líderes sigue siendo solo de la administración.
- Base de datos: tablas `examen_convocatorias` y `examen_convocatoria_tecnicos` (cambio `2026-10-20_01`).
- Prueba nueva `examen_general_test.php` (17/17); `examen_enlaces_test.php` ajustada.

### DNI del T1/T2 con aviso y fotos de observación: al menos una (2026-10-19)
- **DNI del técnico líder (T1) y de apoyo (T2)**: antes, si el DNI estaba vacío o mal (o la ficha no tenía DNI y salía "0"), el guardado automático guardaba la supervisión **sin el T2 y sin avisar**; al retomarla, el T2 aparecía vacío. Ahora:
  - el campo se marca en rojo con el motivo ("Escriba el DNI del técnico de apoyo" / "El DNI debe tener 8 dígitos") y abajo dice "Guardado HH:MM · Revise el DNI del T2";
  - lo demás se sigue guardando y **el T2 ya guardado no se borra** (el servidor lo conserva hasta que el DNI esté bien). "Sin técnico de apoyo" elegido a propósito sí lo quita;
  - un T2 sin DNI en su ficha deja el campo vacío para escribirlo (antes "0");
  - al finalizar, el DNI del T2 aparece en la lista de lo que falta. Igual en el formulario de detalle.
- **Fotos de la observación**: basta **una** (hasta 3). Antes eran 3 obligatorias. Aplica a la observación dentro de la supervisión, a la observación del partner y al levantamiento (descargo) del partner.
- Pruebas: `autoguardado_supervision_test.php` (19/19) con el T2; `jefe_operaciones_test.php` ajustada al nuevo mensaje.

### Aviso de mayúsculas y tabla de Supervisiones desplazable (2026-10-16)
- **"Mayúsculas activadas"**: al escribir la contraseña con Bloq Mayús activo aparece un aviso debajo del campo (ingreso, cambio de contraseña y Mi información). También con la contraseña visible ("Ver"); se oculta al salir del campo. En celular el teclado no informa el Bloq Mayús, así que ahí no aparece. Archivo `assets/js/aviso-mayusculas.js`.
- `sgs-login.css` ahora lleva en su enlace la fecha del archivo: sus cambios llegan sin limpiar la caché.
- **Tabla de Supervisiones**: con muchas columnas ya no se corta. Se recorre arrastrando con la mano, como las demás tablas.

### Pendientes "Aún no gestionado" y GPS estable en celulares Huawei (2026-10-16)
- **Pendientes sin tomar**: en "Responsable" dicen **"Aún no gestionado"**. Antes se listaban todos los supervisores de la zona ("Nombre / Nombre") y parecía que estaba asignada a uno. Cuando un supervisor la inicia, sale su nombre; si la cancela, vuelve a "Aún no gestionado". Solo cuenta como asignada si se asignó a un partner o está en rescate (la carga del Excel llena `fecha_asignacion` y deja la orden a nombre de un supervisor de la zona solo como orden interno: eso no es una asignación). El listado ya no consulta los supervisores de cada zona (una consulta menos).
- **GPS en Huawei/Honor**: el sistema se bloqueaba cada rato con "Enciende el GPS" aunque estuviera encendido. Los Huawei sin servicios de Google ubican solo con el chip GPS; bajo techo o con el ahorro de batería, la lectura de máxima precisión tarda o falla, y **una sola falla bloqueaba todo**. Ahora:
  - si falla, se intenta con precisión normal;
  - una falla pasajera no bloquea si hay una ubicación de los últimos 15 minutos (reintenta cada minuto);
  - solo el permiso denegado bloquea de inmediato;
  - no consulta con la pestaña en segundo plano;
  - el aviso explica cómo quitar el ahorro de batería al navegador en Huawei.

### Carga más liviana (2026-10-16)
- **Supervisiones**: su programa (247 KB) y sus estilos (24 KB) iban escritos dentro de la página y se descargaban completos en cada visita. Ahora están en `assets/js/supervision_lista.js` y `assets/css/supervision_lista.css`, que el navegador guarda. La página baja de 406 KB a 136 KB por visita (sin comprimir); lo que ve el usuario no cambia. Los datos del servidor llegan en `window.SGS_SUPERVISION`.
- La letra Nunito ya no pide el grosor 800, que no se usa en ninguna parte.
- El **Monitor de turnos** no consulta al servidor con la pestaña en segundo plano; al volver a ella se actualiza.
- Cancelar una supervisión que ya se canceló en otro equipo: avisa y cierra la pantalla (antes decía "Solo quien trabaja la supervisión puede cancelarla").

### Supervisión que se guarda sola: solo "Cancelar" y "Finalizar" (2026-10-16)
- **"Nueva supervisión" la crea al instante En proceso**, con su código interno (SUP-…, no es el ticket) y toma el GPS. Ya no hay que llenar la sección 1 para empezar.
- **Todo se guarda solo** mientras se llena: abajo se ve "Guardando…" / "Guardado HH:MM". También al volver al listado o si el celular pasa a segundo plano. Sin señal, avisa y reintenta cuando vuelve.
- **Las fotos del servicio se suben apenas se eligen.** El checklist, la firma y la observación quedan guardados en el celular hasta finalizar (si se cierra la pantalla, se recuperan al retomarla).
- Abajo quedan **solo dos botones**. Desaparecen "Guardar supervisión" y "Guardar avance".
  - **Finalizar**: si falta algo, muestra la **lista de lo que falta** y lleva al primer campo.
  - **Cancelar** (solo pide confirmar): una supervisión nueva **se elimina** con sus fotos; una **pendiente iniciada vuelve a Pendientes con sus datos originales** (se descarta lo avanzado, sus fotos y observaciones).
- **Una a la vez**: el botón del listado dice "Continuar supervisión" y abre la que está en proceso. Sigue siendo obligatorio tener el turno iniciado.
- **Pendientes**: después de "Iniciar supervisión" funcionan igual (se guardan solas, Cancelar y Finalizar). Su ticket y su partner de la carga no cambian.
- **Corregido**: una supervisión sin ubicación se mostraba y se guardaba como "LIMA".
- Base de datos: columna `supervisiones.datos_pendiente` (copia de la pendiente al iniciarla), cambio `2026-10-16_01`.
- Prueba nueva `autoguardado_supervision_test.php` (15/15).

### Respaldos fuera de las visitas: corrige el error 504 en el hosting (2026-10-16)
- **Causa probable del 504 (Cloudflare)**: cada 24 h, una visita de un usuario comprimía el sistema completo **con todas las fotos** dentro de la petición web. Eso tardaba minutos, ocupaba procesos del hosting y, si el hosting lo cortaba, se volvía a empezar en la siguiente visita. Con varios usuarios conectados, el servidor dejaba de responder.
- **Ahora las visitas no hacen respaldos.** Los hace una **tarea programada (cron) de cPanel** cada 6 h con `php 07_SCRIPTS/respaldar.php automatico`:
  - la base, en cada corrida;
  - el sistema **sin fotos**, una vez al día y solo de madrugada;
  - las **fotos aparte**, una vez por semana y de madrugada (`10_RESPALDOS/fotos`).
- Desde la web solo queda el respaldo liviano de la **base** cuando vuelve después de una caída.
- Se conservan solo los recientes, para no llenar el disco: base 7 días (mínimo 5), sistema 3, fotos 2.
- En esta PC, el respaldo del sistema pasó de 36 MB a 4 MB; las fotos (32 MB) van aparte.
- `respaldar.php` admite `automatico | todo | base | sistema | fotos`. Guía actualizada en `10_RESPALDOS/LEEME.md`. `10_RESPALDOS/fotos` queda fuera de git.
- **Hay que crear la tarea programada en cPanel**; sin ella no se crean respaldos nuevos (el sistema funciona igual).

### Pendientes: solo lectura hasta iniciar, y su cuadrilla desde el Excel (2026-10-16)
- **Pendiente sin iniciar** (cancelación cargada, en frío): todo queda en solo lectura y solo funciona **"Iniciar supervisión"**. Antes se podían llenar el resultado de la validación, el resumen, las fotos, la ubicación y las observaciones sin haberla iniciado.
- **Al iniciar** pasa a En proceso, el formulario se reabre solo y se habilitan **exactamente** esos campos. Los datos de la orden que vienen del Excel (gestión, derivación, tipo de servicio, ticket y partner) siguen bloqueados; se envían al guardar, pero no se pueden cambiar.
- **Cuadrilla de la carga**: la columna **CUADRILLA** del Excel de cancelaciones (antes se ignoraba) se toma como el **técnico líder** que atendió la orden. Se reconoce al registrado en Cuadrillas aunque cambie la nomenclatura; si hay varios, el del mismo partner.
  - Se muestra bloqueado en la sección 3 de la pendiente.
  - Toda observación de esa cancelación queda **vinculada a esa cuadrilla** (registro de observaciones y Control y recurrencia).
  - Si no está registrado, se carga con el nombre tal cual y el resultado de la carga lo lista en **"Técnicos no registrados"**.
- **Corregido**: al guardar una cancelación cargada se vaciaba el técnico; ahora se conserva.
- Prueba `importar_cancelaciones_test.php` ampliada (18/18).

### GPS más preciso en las supervisiones (2026-10-16)
- La precisión del celular es un radio con **95 % de confianza** ("±8 m" = 95 % de probabilidad de estar a menos de 8 m). Para acercarlo al máximo:
  - se escucha el GPS hasta **45 s** (antes 25 s);
  - se descartan las lecturas de red o wifi (peor que ±100 m) y las que se alejan del resto;
  - se **promedian las lecturas buenas**, y pesa más la más precisa: así se quita el "salto" del GPS.
- Termina antes solo cuando junta **5 lecturas de ±10 m o mejor**.
- Avisa si queda peor que **±30 m** (antes ±50 m), con el consejo de salir a un lugar abierto. Muestra cuántas lecturas promedió.
- En una prueba simulada, con lecturas finas de 6 a 8 m de error, el resultado quedó a 0,4 m del punto real.

### Cuadrilla automática al finalizar y checklist sin datos repetidos (2026-10-16)
- **Se quitó la casilla "Guardar el T2 y el vehículo…"**: al **finalizar** la supervisión, la cuadrilla del técnico líder se actualiza sola. Si el T2 o el vehículo cambiaron, queda lo nuevo; si son los mismos, no cambia nada. Cuando el administrador corrige una supervisión ya finalizada, la cuadrilla actual no se toca.
- **"Estado del vehículo" del checklist**: sale marcado con el estado ya registrado en la sección 3 (el de la cuadrilla); si se cambia en uno, se cambia en el otro.
- **Corregido (venía desde v0.10.0)**: al ocultar el checklist, el formulario de una supervisión nueva borraba los campos ocultos con el **nombre de cada ítem**, así que el checklist podía guardarse sin nombres. Ahora no se borran (la firma sí se limpia aparte) y el servidor rechaza un checklist con ítems sin nombre.

### Vencimientos de la cuadrilla: SOAT, revisión técnica, extintor y brevete (2026-10-15)
- **Qué se controla**:
  - SOAT, revisión técnica y extintor, pegados al **vehículo** (placa).
  - Brevete, pegado al **técnico líder**.
  - Si el vehículo pasa a otra cuadrilla o zona, sus fechas lo acompañan. Su zona es la de la cuadrilla donde está hoy y el historial guarda dónde estaba.
- **Estado**:
  - **Vigente**.
  - **Por vencer**: últimos 30 días (SOAT y revisión técnica), 60 días (brevete) o pasada la mitad de su vigencia (extintor).
  - **Vencido**: desde el día siguiente al vencimiento.
  - **Sin registrar**: si faltan las fechas.
- **Registrar fechas** (inicio y vencimiento) con **foto del documento obligatoria** (imagen o PDF):
  - desde Cuadrillas (botón de calendario o la insignia de la fila);
  - desde el dashboard;
  - desde el checklist de la supervisión.
  - Lo hacen la administración y los supervisores directos (estos, en su zona). Cada actualización queda en el historial: fechas, foto, quién, cuándo, desde dónde, cuadrilla y zona.
- **Checklist**:
  - se agregan **Extintor** y **Brevete** a la sección Vehículo;
  - los cuatro documentos ya no se marcan a mano: se muestran con su estado y su vencimiento, y con el botón "Actualizar fechas";
  - el servidor recalcula el estado al guardar.
- **Observación automática**:
  - si al guardar el checklist algún documento está vencido, la supervisión recibe la observación con la falta del catálogo (una por documento, sin repetirse) y se avisa al partner como con cualquier observación;
  - SOAT → "Vehículo no tiene SOAT"; brevete → "No portar la licencia de conducir vigente" (las dos Muy graves: penalidad directa); extintor → "No contar con kit de emergencias extintor…" (Media);
  - revisión técnica → falta nueva **"Vehículo con revisión técnica vencida"** (Grave, penalidad 0; el monto se puede ajustar en el catálogo).
- **En Cuadrillas**, dentro de la columna **Vehículo**: SOAT, revisión técnica, extintor y brevete, cada uno con su color (verde vigente, amarillo por vencer, rojo vencido, gris sin registrar). Al tocarlos se abre su historial y se actualizan las fechas.
  - Filtro de documentos con contadores: Todas · Con alerta · Vencidos · Por vencer · Sin registrar.
  - El indicador "Avance" pasa a **"Con documentos vencidos"**; al tocarlo, filtra esas cuadrillas.
  - El supervisor ve las de su zona, como en el resto de Cuadrillas.
  - Se retiró la pantalla aparte "Vencimientos" (quedaba duplicada); su dirección antigua lleva a Cuadrillas con "Con alerta".
- Cambio de base `2026-10-15_06_vencimientos_de_documentos_de_la_cuadrilla`: tabla nueva `documentos_vencimiento` y la falta nueva.
- Archivos: API `api/vencimientos.php`; lógica en `config/vencimientos.php`; ventana compartida `assets/js/vencimientos.js`; estilos en la sección 51 de `sgs-theme.css`.
- **Fechas registradas en el propio checklist**: en cada documento (SOAT, revisión técnica, extintor, brevete), "Registrar fechas" despliega ahí mismo inicio, vence y foto (ya no abre una ventana aparte).
  - Las fechas viajan con la supervisión, con su técnico líder y su placa, aunque la placa sea nueva.
  - Mientras la supervisión está en proceso quedan **pendientes**: no cambian la cuadrilla.
  - **Al finalizar** se asignan al vehículo y al técnico líder, y en la siguiente supervisión ya salen solas.
  - El estado se ve al momento con las fechas escritas. El estado del checklist y la observación automática toman en cuenta lo registrado en la visita: si renovó el documento, ya no se marca vencido.
  - Cambio de base `2026-10-15_07_fechas_de_documentos_pendientes_hasta_finalizar_la_supervisi` (columna `documentos_vencimiento.aplicado`).
- Prueba `vencimientos_test.php` ampliada: incluye el flujo real por HTTP (registrar en el checklist con placa nueva y finalizar) (29/29).
- **Corregido**: en el formulario de una supervisión nueva, los documentos del checklist se quedaban en "Elija el técnico líder y la placa" y el botón "Actualizar fechas" no respondía. El script del formulario se ejecuta antes que `vencimientos.js` y la parte de vencimientos se apagaba; ahora espera a que cargue. En la corrección de una supervisión ya funcionaba.

### Editor de cuadrillas con T1 y T2, y links de examen (2026-10-15)
- **Editar cuadrilla, por secciones**: Técnico líder (T1), Técnico de apoyo (T2), Vehículo, Zona y estado.
  - DNI y celular del T1 y del T2.
  - Cambiar de T2 o **registrar uno nuevo** ahí mismo: queda en el partner y la zona del líder.
  - El T2 elegido también pasa a la zona del líder.
  - Se rechazan un DNI ya registrado en otro técnico y un celular inválido (9 dígitos, empieza con 9).
- **Link de examen** (botón de enlace en cada fila de Cuadrillas):
  - Para el T1 o el T2 de la cuadrilla. Lo usan el personal administrativo y los supervisores directos (estos solo con técnicos de su zona).
  - El link lleva el **nombre del técnico** (`examen.php?tecnico=juan-perez&t=…`) y un código aleatorio. En la base solo se guarda su huella SHA-256.
  - Se elige el nombre del examen y la vigencia (2 h, 24 h o 3 días).
  - Para enviarlo: **WhatsApp** (abre el chat del técnico si tiene celular, o deja elegir el contacto), **Copiar** u otras apps del celular.
  - Uno vigente por técnico: al generar otro, el anterior se anula. Se puede anular a mano. Vence solo y sirve una sola vez.
  - **Historial** de links por técnico: vigente, abierto por el técnico, rendido, vencido o anulado.
  - El técnico lo abre sin usuario ni contraseña y ve su nombre. Por ahora el examen figura "en preparación": las preguntas se agregarán en un cambio posterior y se verán en ese mismo link.
- **Corregido**: la ventana "Editar cuadrilla" se veía cortada y no se podía bajar, y el botón Guardar quedaba fuera de la pantalla. El `<form>` que envuelve la ventana rompía el desplazamiento. Ahora el contenido se desplaza y el pie queda siempre visible; vale para todas las ventanas con formulario (Partners, importar cancelaciones…). Sección 50 de `sgs-theme.css`.
- Cambio de base `2026-10-15_05_enlaces_de_examen_para_los_tecnicos` (tabla nueva `examen_enlaces`). API `api/examenes.php`. Página pública `examen.php`. Estilos: sección 49 de `sgs-theme.css` y `sgs-login.css`. Prueba nueva `examen_enlaces_test.php` (19/19).

### Zona de los técnicos líderes (2026-10-15)
- **Cada técnico líder tiene su zona** (provincia y departamento). Cambio de base `2026-10-15_04_zona_del_tecnico_provincia_y_departamento`: columnas nuevas `tecnicos.provincia` y `tecnicos.departamento`.
- **Carga por Excel con PROVINCIA**: el Excel de técnicos líderes acepta una tercera columna **PROVINCIA**, en cualquier orden si trae encabezados.
  - El sistema busca a qué departamento pertenece con la lista oficial de las 196 provincias del Perú (`config/zonas_peru.php`). También reconoce ciudades como CHIMBOTE, letras sin tildes y "Provincia de …".
  - Si el técnico se movió, la nueva carga cambia su zona. Sin provincia, la zona no se toca.
  - La vista previa muestra las zonas del archivo, quién **cambia de zona** y las provincias que no se reconocen (esas filas no cambian de zona).
  - "Descargar lista (Excel)" ya trae la columna PROVINCIA.
- **Formulario de supervisión**: en el técnico líder (T1) solo aparecen los del **departamento elegido**. Los que aún no tienen zona salen al final, marcados "· sin zona", hasta que se les asigne. En una corrección, el T1 ya elegido se conserva aunque sea de otra zona.
- **Cuadrillas**:
  - filtro **Zona** (incluye "Sin zona"); la zona se muestra bajo el partner;
  - aviso con cuántos técnicos líderes no tienen zona;
  - en el lápiz se escribe la **provincia** (con sugerencias) y el departamento se pone solo;
  - barra de filtros pasada al patrón de la sección 38 (una sola fila).
- Prueba `cuadrillas_carga_test.php` ampliada (34/34).
- **Cuadrillas según la zona del usuario**: el supervisor ve solo las cuadrillas de sus departamentos (los asignados en Usuarios), más las que aún no tienen zona. La pantalla le indica qué zona se muestra y el filtro Zona solo ofrece las suyas. El personal administrativo y la sede "Provincias" ven todas. Misma regla en `api/tecnicos.php?action=cuadrillas`. Prueba nueva `cuadrillas_zona_test.php` (7/7).
- **Cuadro de Cuadrillas ordenado**: pasa de 8 a 6 columnas.
  - El vehículo muestra placa, tipo y estado en una sola celda.
  - "Supervisiones" lleva la fecha de la última debajo.
  - El técnico líder tiene más espacio y su nombre ya no se parte en 3 líneas.
- **Tablas anchas que se arrastran (todo el sistema)**: si una tabla no entra a lo ancho, en la PC aparece la **mano** y se mueve hacia los lados arrastrando con el mouse, sin bajar a buscar la barra.
  - En celular se desliza con el dedo.
  - El borde se desvanece del lado donde hay más columnas.
  - Los clics en botones, enlaces y filas siguen funcionando igual (un arrastre no abre nada).
  - `main.js` y sección 48 de `sgs-theme.css`.

### Pantalla de partners, manual del supervisor directo y ajuste en celular (2026-10-15)
- **Nueva pantalla Partners** (Administración → Partners, solo administrador): registrar contratas con nombre (se guarda en mayúsculas) y RUC opcional (11 dígitos, empieza en 10, 15, 17 o 20). El nombre y el RUC no se pueden repetir.
  - Muestra por partner cuántos técnicos líderes, técnicos de apoyo, supervisores y supervisiones tiene.
  - Se puede **editar**, **desactivar** (deja de aparecer para elegir, pero conserva su historial) y **eliminar** (solo si no tiene nada registrado).
  - WIN DIRECTO (personal propio) no se puede renombrar ni desactivar.
  - API `api/partners.php` (auditoría `audit_partner_*`). Prueba nueva `partners_test.php` (13/13). Revisada a 1366 px, 1100 px y 375 px.
- **Manual del supervisor directo** en PDF (`01_DOCUMENTACION/09_MANUALES/Manual_Supervisor_Directo_SGS.pdf`), con capturas en modo celular.
- **Corregido en celular**: el cuadro de validación de cancelaciones se salía de la pantalla. Estilos: sección 46 de `sgs-theme.css`.
- **Dashboard: indicadores destacados más livianos**: partner, distrito y cuadrilla destacados salían a 24 px y cortados con "…" (una regla de la tipografía v2 pisaba el tamaño de los textos). Ahora el nombre va a 15.5 px en hasta 2 líneas y debajo, en gris, el detalle: cantidad de supervisiones, departamento o partner. "Departamento / distrito principal" pasa a "Distrito principal". Estilos: sección 47 de `sgs-theme.css`.

### Cuadrillas editables, carga de técnicos líderes y dirección en cancelaciones (2026-10-15)
- **La cuadrilla se actualiza al cerrar la supervisión**: el T2, el vehículo y su tipo y estado pasan a la ficha del técnico líder solo cuando la supervisión se **finaliza** (con "Guardar el T2 y el vehículo" marcada). Así, un vehículo reparado queda en "Buen estado" y un cambio de vehículo se registra. Mientras está en proceso, la ficha no cambia.
- **Los T2 rotan**: en el formulario se puede buscar y elegir a cualquier técnico de apoyo, también de otra cuadrilla o partner (se indica de dónde viene). Si no existe, se registra ahí mismo como antes. Al cerrar, el T2 sale de su cuadrilla anterior y pasa a la del líder y a su partner. Lo mismo con el vehículo: es de una sola cuadrilla.
- **Pantalla Cuadrillas**: el personal administrativo puede **editar** cada cuadrilla (T2, placa, tipo y estado del vehículo, y estado del técnico líder) para emergencias. Nuevo filtro por estado del técnico líder (habilitados por defecto).
- **Carga de técnicos líderes por Excel** (Cuadrillas → "Cargar técnicos líderes"): dos columnas, técnico líder y partner. Primero muestra una **vista previa** y solo cambia algo al pulsar "Aplicar cambios":
  - el técnico que ya está queda igual;
  - si es la misma persona con **otra nomenclatura** (cambia el inicio, p. ej. "P 4 DOMINION SGI …" → "P 9 OLMA SGA …"), se actualiza su nombre y partner y conserva su historial y cuadrilla;
  - los que no están se agregan;
  - los habilitados que no vienen en el archivo se **inhabilitan** (no se borran) y se reactivan si vuelven en otra carga;
  - la lista negra no se toca;
  - las filas con partner desconocido o repetidas se informan y no se aplican.
  - "Descargar lista (Excel)" baja la lista actual en el mismo formato.
- **Cancelaciones con dirección**: la carga por Excel lee la columna **DIRECCIÓN** (opcional). Se ve en el detalle, en los formularios y en el mapa de pendientes. Plantilla nueva `plantilla_cancelaciones_v5.xlsx` (se llamó v4 unas horas; se renombró porque Cloudflare guardaba en caché la v4 dañada) (DIRECCIÓN después de DISTRITO); se retiró la v3.
- **Corregido el mismo día**: la plantilla v4 y "Descargar lista (Excel)" no abrían en Excel (se armaban con PharData porque el PHP local no trae ZipArchive). Ahora se empaquetan con un ZIP estándar propio (`sgsEmpaquetarZip`); verificado abriéndolos con Excel.
- El enlace "Descargar modelo (Excel)" lleva la fecha del archivo (`?v=`): Cloudflare seguía entregando la plantilla dañada que tenía guardada en caché.
- **Corregido**: "Resultado de la validación" salía bloqueado para el supervisor mientras la cancelación seguía pendiente (faltaba en la lista de campos editables); el administrador no lo notaba porque a él no se le bloquea.
- **Barra de Supervisiones ordenada**: fila 1 = estados + acciones (Ver rutas, Columnas como ícono, Cancelaciones, Nueva supervisión); fila 2 = solo filtros, a todo el ancho, con buscador con lupa; todo de 40 px y alineado. Revisada a 1366 px, 1100 px y en celular. Estilos: sección 38 de `sgs-theme.css`; patrón actualizado en la skill sgs-diseno.
- **Corregido**: una cancelación cargada que ya estaba "En proceso" se abría en el formulario de registro nuevo: no mostraba la validación (tipificación y resultado), el distrito del Excel quedaba vacío si no coincidía letra por letra con el catálogo y la sección 1 no dejaba continuar. Ahora las cancelaciones cargadas se abren siempre en su formulario de validación. Además, la ubicación se compara sin tildes y, si no está en el catálogo, se conserva tal cual.
- **"Resultado de la validación" obligatorio y resaltado**: empieza en "Seleccione el resultado de la validación" (ya no viene "Cancelación correcta" por defecto). Mientras está vacío se ve resaltado con la marca "Pendiente". Se puede iniciar y guardar avance, pero no finalizar: con lo demás completo, el botón dice "Seleccione el resultado de la validación" y lleva al campo, que pasa a rojo. El servidor también lo exige. Estilos: sección 39 de `sgs-theme.css`.
- **Vista de una supervisión finalizada ordenada**: ficha de datos en 4 columnas sin cajas; los textos largos (dirección, resumen, observación previa) van a lo ancho al final de su sección, sin huecos en blanco. Muestra también el resultado de la validación, la fecha en dd/mm/aaaa, la ubicación GPS con enlace al mapa y las evidencias en rejilla pareja. Estilos: sección 40 de `sgs-theme.css`.
- **Corregir supervisiones (administrador)**: botón "Corregir supervisión" en la vista de una finalizada. Abre el formulario completo y guarda con "Guardar corrección" sin reabrirla. La opción existía, pero el botón nunca aparecía.
- **Corrección por el administrador en el servidor**: el guardado rechazaba al administrador ("solo un supervisor directo…"). Ahora el rol Administrador puede guardar sobre una supervisión FINALIZADA: sigue finalizada, a nombre del supervisor y con su fecha, y queda en la auditoría (`audit_supervision_corrected`). Registrar supervisiones nuevas sigue siendo solo del supervisor directo. Prueba nueva `correccion_admin_test.php` (7/7).
- **GPS más preciso**: antes se guardaba la primera lectura del celular (suele venir de la red o el wifi, con errores de cientos de metros). Ahora se escucha el GPS hasta 25 s y se queda la lectura más precisa (termina antes si llega a ±15 m), mostrando "Afinando ubicación… ±X m". Si la precisión final pasa de ±50 m, avisa en amarillo que conviene salir a un lugar abierto. Se guardan 7 decimales. Estilo: sección 41 de `sgs-theme.css`.
- **Coordenadas: remota editable**: la remota también toma el GPS al iniciar y tiene "Actualizar ubicación", igual que la presencial; la única diferencia es que en la remota las coordenadas se pueden editar a mano (o pegar las del cliente). En las presenciales quedan solo por GPS (solo lectura); el administrador siempre puede corregirlas. En cualquier modalidad se pueden pegar juntas ("-8.139075, -79.055686") y se separan solas. El servidor valida: números, rangos y las dos juntas; acepta la coma decimal.
- **Fotos comprimidas antes de subir**: en el propio celular se reducen a 2048 px en el lado mayor y JPEG al 85 % (de ~3–6 MB a ~0,3–0,9 MB), sin pérdida visible; se leen las marcas de agua. Aplica a todos los campos de fotos (`main.js`); no toca archivos de menos de 400 KB, formatos que el navegador no lee ni la foto de perfil (tiene su propio recorte; `data-sin-comprimir`). Las fotos no van dentro de la base: se guardan como archivos en `uploads` y la base solo guarda la ruta.
- **Corregido "Data truncated for column unidad_soat"**: al guardar una supervisión presencial sin SOAT (o revisión técnica) registrado, el formulario lo mandaba vacío y el MySQL estricto del hosting lo rechazaba. Ahora los campos de lista fija (SOAT, revisión técnica, tipo y estado del vehículo, brevete) guardan "sin dato" si llegan vacíos o fuera de la lista, o conservan el valor anterior. Caso agregado a `correccion_admin_test.php` (8/8).
- **Menú lateral más limpio, por secciones**: letra más liviana y más aire, mismos colores. Secciones según la tarea: Inicio (Dashboard / Mi turno), Supervisiones (Supervisiones, Cuadrillas), Seguimiento (Línea de tiempo, Monitor de turnos), Observaciones (Registro, Control y recurrencia) y Administración (Usuarios y roles). Se despliegan en acordeón (al abrir una se cierra la otra; la de la pantalla actual empieza abierta) y una sección con una sola opción para ese usuario sale como enlace directo. El menú pasa de 248 a 228 px de ancho (como el ejemplo del usuario); las pantallas dentro de una sección van sin ícono (vuelve en el menú contraído) para que los nombres no se corten. Logo WIN y subtítulo centrados en el menú. Estilos: secciones 42, 42b y 42c de `sgs-theme.css`.
- **Mapa del Dashboard → supervisión**: la ventana de cada punto muestra el ticket, lugar, partner, técnico, cliente y fecha, con el botón **"Ver supervisión"**, que abre Supervisiones y despliega esa supervisión (`?highlight=ID&abrir=1`). El punto trae ahora también el ticket. Estilos: sección 44 de `sgs-theme.css`. Probado: el enlace abre la supervisión. Sin técnico registrado, esa fila no se muestra (antes decía "Técnico: Técnico").
- **Usuarios y roles sin desplazamiento lateral**: la tabla pasa de 7 a 5 columnas ("Rol y organización"; "Estado" con el último ingreso debajo). Entra completa a 1100 y 1366 px; en celular se ve como tarjetas. Sección 45 de `sgs-theme.css`.
- **Tipografía v2 en todo el sistema**: una sola letra (Nunito) en todas las pantallas, el ingreso y el cambio de contraseña; se eliminó Montserrat (títulos en peso 800, se veían toscos) y los nombres de fuentes que nunca existieron. Ningún texto pasa de peso 700: título de pantalla 20/700, títulos de tarjeta 15.5/700, etiquetas y botones 600, cifras de indicadores 24/700. Medido en las 9 pantallas. Sección 43 de `sgs-theme.css`.
- **Rediseños**: Monitor de turnos (encabezado de tabla claro en vez de oscuro, iniciales pequeñas sin recortarse, columna de supervisor más ancha); Mi información (sin la franja con degradado ni el círculo gigante); pestañas de Observaciones como control compacto (antes, barra naranja a todo el ancho). Sección 43b.
- **Guía de diseño (skill sgs-diseno) rehecha desde cero, versión 2.0**: tipografía única, menú por secciones, barra de listados, ficha de consulta, campo pendiente, tablas, prohibiciones y verificación. Página `guia_estilo` y `GUIA_VISUAL.md` actualizadas.
- **Pendientes de la bolsa común**: en "Responsable" aparecen todos los supervisores directos de la zona ("Roger Vasquez / Yelsin Ruiz"); al tomarla, solo quien la inició.
- Código: lector de Excel compartido en `config/excel_lector.php`; carga de líderes en `config/tecnicos_lideres.php`.
- Base: cambio `2026-10-15_03_direccion_del_cliente_en_las_cancelaciones` (`supervisiones.direccion`). Probado aplicar, revertir y volver a aplicar; instalación, diccionario y diagrama regenerados.
- Pruebas: nueva `cuadrillas_carga_test.php` (23/23); `importar_cancelaciones_test.php` cubre la dirección (16/16). Todas las pruebas de integración y de pantallas pasan.

### Cuadrillas, acceso de usuarios y contraseñas (2026-10-15)
- **Cuadrillas que se llenan solas**: en el formulario de supervisión, la casilla **"Guardar el T2 y el vehículo"** (marcada por defecto) deja al técnico de apoyo y al vehículo como cuadrilla del técnico líder. La próxima vez que se elige a ese líder salen su T2, placa, tipo y estado del vehículo; se pueden cambiar. Si se desmarca, la supervisión los registra igual pero la ficha del líder no cambia.
- **Pantalla Cuadrillas** (menú Supervisión; administración y supervisores directos): cada técnico líder con su T2, vehículo, estado del vehículo, supervisiones y última supervisión. Indicadores de completas / por completar y filtros por partner, búsqueda y estado. Solo consulta.
- **Cambio de contraseña obligatorio**: al crear un usuario o ponerle contraseña, la opción **"Pedir que la cambie al ingresar"** (marcada por defecto). La contraseña temporal de "Restablecer contraseña" siempre lo pide. Al ingresar, la persona solo ve la pantalla **"Crea tu contraseña"** hasta cambiarla; las demás APIs responden 403 mientras tanto.
- **Usuarios y roles**: contadores que filtran al hacer clic: **Todos, Con acceso, Por ingresar, Sin acceso, Desactivados, Bloqueados**; columna **Último ingreso** e insignia "Cambiará su contraseña". "Por ingresar" = activo que aún no entra desde que se registra el último ingreso (al inicio estarán todos ahí y se irán moviendo a "Con acceso").
- **Indicador de seguridad de contraseña** (Débil / Aceptable / Buena / Fuerte, con la lista de requisitos) en Usuarios, Mi información y la pantalla de cambio obligatorio (`assets/js/password-meter.js`).
- **Botones del formulario**: los botones de guardar quedaban abajo porque la animación de entrada de la página impedía que quedaran fijos; corregido, ahora flotan siempre a la vista (también en celular).
- Estilos: sección 37 de `sgs-theme.css` (tabla que en celular se vuelve tarjetas).
- Base: cambios `2026-10-15_01_cuadrilla_del_tecnico_lider` (`tecnicos.apoyo_id`, llenado con el último T2 de cada líder) y `2026-10-15_02_ultimo_ingreso_y_cambio_de_contrasena_obligatorio` (`usuarios.ultimo_acceso`, `usuarios.debe_cambiar_password`). Instalación y diagrama regenerados.
- Prueba nueva `acceso_y_cuadrillas_test.php` (23/23). Todas las pruebas de integración, `design_lint`, `smoke_pages` y `check_inline_js` pasan.

### Ajustes a pedido: remota, vehículo, rescate y botones flotantes (2026-10-13)
- **Supervisión remota simplificada**: basta elegir la modalidad "Remota". Se quitaron el medio y las horas de la videollamada. En la sección 3 solo se pide el **partner** (sin técnicos ni vehículo); tampoco GPS. Para finalizar sigue exigiendo la **captura** como foto de evidencia. (El cambio de base `2026-10-13_02` se simplificó antes de subirlo al hosting: solo agrega la opción "Remota".)
- **Vehículo por defecto**: al registrar una supervisión, el tipo, la placa y ahora también el **estado del vehículo** quedan en la ficha del técnico líder y salen solos la próxima vez que se le elige. Si se cambia de vehículo, tipo o estado, se edita y queda guardado lo último. Base: cambio `2026-10-13_05_estado_del_vehiculo_por_defecto` (columna `vehiculos.estado_conservacion`).
- **Rescate en el formulario**: en una cancelación cargada, el campo **"Resultado de la validación"** con las opciones **Cancelación correcta** (por defecto), **En proceso de rescate** y **Rescate**:
  - Cancelación correcta: se valida y se finaliza como hasta ahora.
  - En proceso de rescate: el botón pasa a **"Pasar a rescate"**; la orden queda a cargo del supervisor, en la pestaña "En rescate", con seguimiento hasta cerrarla (no ocupa su supervisión en proceso).
  - Rescate: al finalizar queda como rescatada.
  - Se quitó la tarjeta aparte "¿La va a rescatar?". El cierre de un rescate usa los mismos nombres: **Rescate** o **Cancelación correcta**, y se anota en el estado de la cancelación.
- **Botones siempre a la vista**: "Iniciar supervisión", "Guardar avance" / finalizar (y "Registrar atención" del partner) quedan fijos abajo mientras se baja por el formulario.
- **Monitor de turnos**: se mantiene en el menú.
- Pruebas: `supervision_remota_test.php` (10/10, incluye el vehículo por defecto) y `rescate_pendientes_test.php` (40/40, incluye el resultado de la validación).

### Rescate propuesto por el partner (2026-10-13)
- Al atender una orden asignada, el supervisor del partner responde **"¿Se puede rescatar el servicio?"**. Si marca **Sí**, debe subir al menos una foto de evidencia (hasta 3). El partner **solo propone**: no puede pasarla a rescate ni registrar avances.
- Se avisa al **supervisor directo que la asignó**. En su lista la orden muestra **"Se puede rescatar"** y en el detalle ve la observación y las evidencias del partner con el botón **Pasar a rescate** (solo él; los demás ven quién decide). Desde ahí sigue el mismo rescate: avances, reasignación por el administrador y cierre.
- El rescate tiene su **propio responsable** (`rescate_responsable_id`): en una orden de partner el supervisor asignado no cambia, así **el cumplimiento de 24 horas del partner se mantiene** (sigue contando como atendida a tiempo). En el Dashboard el responsable de un rescate es su supervisor directo.
- **Corregido** (venía de antes): **asignar una pendiente a un partner fallaba con un error de SQL** (faltaba un paréntesis en la consulta que valida al supervisor del partner). La prueba de rescate ahora lo cubre.
- Base: cambio `02_CAMBIOS/2026-10-13_04_rescate_propuesto_por_el_partner` (columnas `partner_rescatable` y `rescate_responsable_id`; tipo "Propuesta del partner" en el historial). Probado aplicar, revertir y volver a aplicar; instalación y diagrama regenerados.
- `rescate_pendientes_test.php` amplía con el flujo del partner (35/35).

### Rescate de pendientes (2026-10-13)
- En el detalle de una pendiente libre de su zona, el supervisor directo puede **Tomar como rescate** (con comentario opcional). La pendiente queda a su nombre en estado **"En rescate"**, sale de la bolsa común (los demás ya no la ven ni la pueden tomar) y **no ocupa su "supervisión en proceso"**: puede seguir trabajando en paralelo.
- **Seguimiento sin plazo**: registra avances (comentario y foto opcional) las veces que necesite. **Cierre**: "Se rescató" o "No se rescató", con comentario obligatorio; la pendiente queda **Finalizada** con su resultado.
- **Reasignación** solo por el administrador (casos puntuales), a otro supervisor directo activo que trabaje esa zona; se le avisa por notificación.
- Todo queda en un **historial** (inicio, avances, reasignación, cierre) que se ve en el detalle. Mientras dura el rescate no se puede iniciar como supervisión normal ni asignar a un partner (también en la API).
- Supervisiones: pestaña **"En rescate"** con su contador; en la lista se ve "En rescate" o "Finalizada · Rescatado / No rescatado".
- Dashboard → Pendientes cargadas: indicadores **En rescate** y **Rescatadas** (con las no rescatadas); en el detalle, situación "En rescate", "Rescatada" o "No rescatada".
- Reemplaza el rescate que había quedado a medias (mensajes en el servidor sin botón en la pantalla).
- Base: cambio `02_CAMBIOS/2026-10-13_03_rescate_de_pendientes_con_seguimiento` (columnas `rescate_estado`, `rescate_inicio`, `rescate_fin` y tabla nueva `rescate_seguimientos`; 22 tablas). Probado aplicar, revertir y volver a aplicar; instalación (se agregó la tabla a `generar_instalacion.php`), diccionario y diagrama regenerados. Estilos: sección 35 de `sgs-theme.css`.
- Prueba nueva `rescate_pendientes_test.php` (21/21).

### Supervisión remota por videollamada (2026-10-13)
- Nueva modalidad **"Remota (videollamada)"** para todos los tipos de supervisión que piden modalidad. Funciona como "En caliente" (técnico líder y resultado), pero **no exige GPS ni datos del vehículo**.
- Para finalizarla exige la **captura de la videollamada** (foto de evidencia), el **medio** (WhatsApp, Google Meet, Microsoft Teams, Zoom u otro) y la **hora de inicio y fin** de la llamada (el fin no puede ser antes que el inicio). Se piden al finalizar, no al iniciar. *(Simplificado el mismo día: ver "Ajustes a pedido" arriba; ya no pide medio ni horas.)*
- **Cuenta para la meta de productividad** igual que una presencial. El gráfico de **modalidad** del Dashboard pasa a tres partes (caliente, frío, remota; el tercer color se validó por contraste y daltonismo). En la **línea de tiempo** la supervisión remota se ve con borde punteado y su ventana indica la modalidad. El detalle muestra el medio y la hora de la llamada.
- Base: cambio `02_CAMBIOS/2026-10-13_02_supervision_remota_por_videollamada` (opción "Remota" en `tipo_supervision_inicial`; columnas `remota_medio`, `remota_hora_inicio`, `remota_hora_fin`). Probado aplicar, revertir y volver a aplicar. Estilos: sección 34 de `sgs-theme.css`.
- Prueba nueva `supervision_remota_test.php` (9/9).

### Línea de tiempo por horas con ventana flotante (2026-10-13)
- La **Línea de tiempo** pasa a ser un diagrama por horas: regla de horas arriba (se ajusta sola a la jornada del día, mínimo 8 horas) y una fila por supervisor. Cada actividad se dibuja de la hora en que empezó a la hora en que terminó: franja del turno, supervisiones (finalizadas / en curso), traslados, almuerzo, reunión o capacitación y trabajo remoto. **Flecha verde de inicio de turno** y **flecha oscura de fin de turno**, cada una con su hora (sin flecha de fin mientras el turno sigue abierto). Línea roja de **Ahora** en el día actual. Antes los bloques iban uno tras otro, sin escala de tiempo.
- **Ventana flotante** al tocar: un bloque de supervisión muestra código, pedido/ticket, estado, inicio, fin, duración, técnico y partner, con el botón **Abrir supervisión**; una pausa o traslado, desde/hasta y duración; el nombre o la franja del turno, el resumen de la jornada (inicio y fin de turno, duración, tiempo en supervisiones, traslados, pausas y remoto, 1.ª acción) y, para el administrador, **Reabrir turno** (hoy). Se cierra con la X, Esc o clic afuera. En celular sale como hoja inferior y la columna de nombres se angosta.
- **Menos amontonado**: escala de horas **Día / ×2 / ×4** (se recuerda en el navegador) para ver supervisiones de pocos minutos; el traslado es una línea punteada fina en vez de una franja; las supervisiones tienen un ancho mínimo visible.
- **Lo que fue atendiendo, debajo**: el botón de flecha junto al nombre despliega la lista de la jornada en orden de hora (inicio de turno, supervisiones con código, técnico y partner, traslados, pausas, remoto, fin de turno), con su duración y un botón para abrir cada supervisión.
- Filtros: fecha, búsqueda por nombre y "Solo con actividad". Se actualiza cada minuto (no mientras hay una ventana abierta).
- API `asistencia.php?action=timeline_diaria`: cada bloque envía además `ts_inicio`/`ts_fin` (y el ticket en supervisiones); cada supervisor, `turno_ts`; la respuesta, `ahora`, `es_hoy` y `puede_reabrir`. No se quitó nada de lo anterior (el Dashboard sigue usando los mismos campos).
- Estilos: sección 33 de `sgs-theme.css` (`sgs-gantt-*`, `sgs-tl-pop`). Prueba nueva `timeline_horas_test.php`.

### Dashboard: pendientes cargadas y su atención por supervisor directo (2026-10-13)
- Nueva tarjeta **Pendientes cargadas** en la vista Supervisión (API `dashboard.php?action=pendientes_directos`): cancelaciones subidas por Excel en el período; sin tomar, en proceso, atendidas por directos, transferidas a partner, atendidas por partner, en el partner en plazo y vencidas, % atendidas del total y tiempo promedio desde la carga hasta la atención.
- **Por supervisor directo**: tomadas, las que atendió él, en proceso, transferidas, las que atendió el partner, vencidas en el partner, total atendidas y % de atención. Una pendiente transferida a un partner **sigue siendo del supervisor directo que la asignó**.
- **Detalle de las pendientes** (últimas 200): código, departamento, fecha de carga, situación, supervisor responsable, **atendida por** (si se transfirió: el supervisor del partner y su partner) y fecha de atención.
- Responde a todos los filtros generales (período por fecha de carga, partner, departamento y supervisor).
- Base: cambio `02_CAMBIOS/2026-10-13_01_fecha_de_carga_de_las_pendientes` (columna `supervisiones.fecha_carga`; antes no quedaba la fecha de carga porque `fecha_registro` cambia al tomar la pendiente). Las pendientes ya cargadas reciben la fecha más temprana conocida. La carga por Excel la guarda desde ahora. Probado aplicar, revertir y volver a aplicar; instalación, diccionario y diagrama regenerados.
- Estilo: nueva clase `sgs-tabla-alta` (tabla con alto máximo y encabezado fijo), sección 32 de `sgs-theme.css`.
- Prueba nueva `pendientes_directos_test.php` (12/12); `importar_cancelaciones_test.php` comprueba la fecha de carga (14/14).

### Dashboard, vista Partners: indicadores propios del partner (2026-10-13)
- "Partners y cuadrillas más supervisados" pasa a la vista **Supervisión**: sale de las supervisiones que hacen los supervisores directos, no de la gestión del partner.
- **Cumplimiento de partners**: nueva tabla **Por supervisor del partner** (asignadas, a tiempo, en plazo, bloqueadas, respuesta promedio y cumplimiento de cada uno).
- Nueva tarjeta **Observaciones y descargos** (API `dashboard.php?action=observaciones_partners`): observaciones de campo y de checklist hechas a los partners en el período, respondidas a tiempo, sin respuesta vencidas, pendientes en plazo, descargos por revisar, respuesta promedio, validadas, penalizadas, % de respuesta a tiempo y % de penalidad sobre lo evaluado; tabla por partner, motivos más observados y reparto por gravedad. Cuenta igual que la pantalla Observaciones (cada hallazgo de campo y cada ítem de checklist con comentario o foto). Usa los filtros generales (período, partner, departamento).
- Prueba nueva `dashboard_partners_test.php` (12/12).

### Revisión de seguridad (2026-10-13)
- **Seguridad — eliminar supervisiones solo por POST con token.** La acción `delete` aceptaba GET, donde no se revisa el token CSRF: si el administrador abría un enlace preparado (`api/supervisiones.php?action=delete&id=…`) con su sesión iniciada, se borraba la supervisión. Ahora responde 405 a GET y el id solo se lee del cuerpo POST.
- **Seguridad — "personal directo WIN" por nombre exacto.** Se consideraba directo a cualquier usuario cuyo partner *contuviera* "WIN" en el nombre: un partner futuro como "NETWIN" habría visto todo. Ahora solo "WIN" o "WIN DIRECTO", igual que en las consultas a la base.
- **Seguridad — HSTS**: con HTTPS, el navegador recuerda por 180 días que debe entrar siempre por https://.
- Revisado sin cambios: login (contraseñas cifradas, bloqueo por intentos, sesión nueva al entrar, se cierra si se desactiva la cuenta o cambia el rol), CSRF en todas las acciones, consultas preparadas (sin inyección SQL), escape de textos en pantalla (XSS), subida de archivos (contenido real, solo JPG/PNG/WEBP, nombres aleatorios, sin ejecución en uploads), permisos por registro (orden, partner y zona), exportaciones, enrutado por lista cerrada, sin CORS, sin claves en git; en el hosting, carpetas internas 403/404 y http → https.
- `importar_cancelaciones_test.php`: 3 casos nuevos de eliminación (13/13).

### No duplicar una orden que está en Pendientes (2026-10-13)
- Si un supervisor registra una supervisión nueva con un código de pedido / ticket que ya fue cargado como **pendiente**, no se guarda y se le avisa: "El código … se encuentra en Pendientes (departamento). No se guardó para evitar duplicarla: búsquela en Pendientes y atiéndala desde ahí." El código se compara sin espacios y sin importar mayúsculas.
- Atender la propia pendiente (iniciarla desde Pendientes) funciona igual que antes.
- `pendientes_bolsa_zona_test.php`: caso nuevo (10/10).

### Mapa de pendientes: órdenes en la misma ubicación (2026-10-13)
- **Corregido**: si dos pendientes tenían la misma ubicación GPS (o a pocos metros), sus marcadores quedaban uno encima del otro y parecía que faltaba una (3 pendientes, 2 puntos). Ahora se agrupan en un solo marcador con sus números ("1 · 2"); al tocarlo se abre una lista para elegir la orden.
- **Cambiado (mismo día)**: en vez de juntarlas en un marcador, cada pendiente tiene **su propio marcador**, abiertos en abanico alrededor del punto real (un punto gris y una línea punteada fina los unen a él). La separación es en pantalla, así que se mantiene al acercar o alejar el mapa; cada marcador abre su orden.

### Área de trabajo, cargo y procesos en correos (2026-10-12)
- Se separan tres datos que antes se confundían: **rol del sistema** (lo que puede hacer en SGS; da permisos), **área de trabajo** (su equipo) y **cargo** (su puesto). Área y cargo no dan permisos.
- **Área de trabajo** pasa a lista fija: Instalaciones, Averías, Instalaciones y averías, Almacén.
- **Cargo** (nuevo): Supervisor de campo, Supervisor de calidad, Coordinador, Jefe de operaciones, Jefe, Gerente, Subgerente, Asistente, Asesor, Almacenero, Analista.
- Un valor guardado antes que no está en la lista (por ejemplo "SUPERVISOR UM") se conserva y se muestra como "(anterior)" hasta que se cambie.
- Nueva sección **"Procesos en los que se le copia en los correos"**: Liquidaciones, Penalidades, Gestión Phoenix, con la casilla "Todos". Se guarda en la columna existente `procesos_copiados`.
- El formulario "Personal" (partners) también usa las listas de área y cargo. La lista de usuarios muestra cargo y área debajo del nombre. En "Roles y permisos" cada rol muestra para qué sirve.
- Base: cambio `02_CAMBIOS/2026-10-12_03_cargo_de_los_usuarios` (columna `cargo`). Probado aplicar, revertir y volver a aplicar. Instalación y diagrama regenerados.
- `usuarios_service_test.php`: 5 casos nuevos (32/32).

### Formulario de usuario en otro orden (2026-10-12)
- Nuevo orden: Datos personales → **Organización y rol** (organización y partner, área de trabajo, cargo, rol del sistema, modalidad, turno) → Procesos en correos → Zonas de trabajo → **Acceso** (usuario y contraseña) → Permisos.

### Rol "Jefe de operaciones" en lugar de "Partner" (2026-10-12)
- El rol **"Partner"** (heredado del sistema anterior) se elimina. El personal de un partner que atiende órdenes es **Supervisor** con organización Partner; por eso los usuarios que tenían rol Partner pasan a Supervisor (así aparecen al asignar órdenes).
- Nuevo rol **"Jefe de operaciones"**, solo para personal de un partner y **solo de consulta**: ve todas las órdenes asignadas a su partner (cualquier zona y estado, con el supervisor asignado), las observaciones de su partner y su personal ("Personal", como directorio). No atiende órdenes ni responde observaciones (tampoco por la API). Su menú dice "Órdenes del partner". Recibe los avisos de observaciones que antes recibía el rol Partner. No lleva zonas.
- El rol no se puede dar a personal directo WIN; el personal de un partner solo puede ser Supervisor o Jefe de operaciones.
- Base: cambio `02_CAMBIOS/2026-10-12_02_rol_jefe_de_operaciones_en_lugar_de_partner` (agrega el rol, pasa Partner → Supervisor, quita Partner). Probado aplicar, revertir y volver a aplicar. Instalación, diccionario y diagrama regenerados.
- **Permiso "Responder observaciones del partner"** (nuevo, delegable): lo trae el Supervisor (el del partner responde como siempre); el Jefe de operaciones no, pero el administrador se lo puede activar en Usuarios → Personalizar. Aplica a observaciones y checklists, en pantalla y en la API.
- Prueba nueva `jefe_operaciones_test.php` (9/9).

### Carga de cancelaciones: fallaba en el hosting (2026-10-12)
- **Corregido**: la carga guardaba `estado_servicio_caliente = 'Cancelado'`, pero la columna solo acepta 'Finalizada' o 'Cancelada'. En el PC no se notaba (MySQL permisivo deja el campo vacío con un aviso); en el hosting, con MySQL en modo estricto, la carga fallaba con "Data truncated". Ahora guarda 'Cancelada'.
- Todas las pruebas se corrieron también con MySQL en modo estricto (como el hosting) y pasan. Dos pruebas tenían datos de prueba que el modo estricto rechazaba ('Cancelado' y columnas obligatorias sin llenar): corregidas.

### Carga de cancelaciones: códigos ya existentes y Excel más robusto (2026-10-12)
- **No se vuelve a ingresar un código que ya está en Supervisiones**: cada "Código de seguimiento / ticket" se compara con el "Código pedido / ticket" de todas las supervisiones, sin importar espacios, mayúsculas ni el ".0" de Excel. Se lista aparte en "Códigos no ingresados: ya están en Supervisiones", con la supervisión, su estado (Finalizada o Pendiente) y la fecha. Ya no cuenta como error.
- Un código repetido dentro del mismo archivo se carga una sola vez y se avisa.
- **Lectura del Excel**: se leen hasta 200 columnas (antes solo de la A a la T: en exportaciones con más columnas no se encontraban los encabezados); se usa la primera hoja del libro aunque internamente no se llame `sheet1`; se aceptan archivos sin numeración de filas o celdas; los tickets numéricos se guardan sin ".0".
- **Errores claros**: los avisos de PHP ya no se mezclan con la respuesta (la pantalla mostraba "No se pudo procesar el archivo"); un error inesperado se registra y se muestra con su código de seguimiento, sin el texto técnico.
- El resultado muestra: pendientes creadas, ya existentes, repetidos del archivo y filas con problemas.
- **Corregido: la plantilla oficial no se podía leer.** La plantilla que descarga el sistema guarda su XML con prefijo (`<x:row>`, `<x:c>`) y el lector solo entendía el formato sin prefijo que usa Excel al guardar: no encontraba encabezados ni filas, y el aviso de PHP que se generaba se mezclaba con la respuesta ("No se pudo procesar el archivo"). Ahora se leen ambos formatos.
- **Corregido: "No se pudo procesar el archivo" aunque la carga sí se hacía.** Al terminar con éxito, la pantalla limpiaba el formulario con `event.currentTarget`, que después de esperar al servidor ya es `null`; el error resultante reemplazaba el mensaje de éxito por el de fallo. Ahora el formulario se guarda antes de esperar.
- Si el servidor responde algo inesperado (error del hosting, archivo muy grande, bloqueo), la ventana muestra el código HTTP y el código de seguimiento en lugar de un mensaje genérico.
- Eliminar una supervisión ahora deja registro (`audit_supervision_deleted`, con una copia completa); antes no quedaba rastro.
- **Errores de la carga traducidos**: en lugar de "error interno", la ventana dice qué pasó, en qué fila del Excel y qué hacer (falta una columna o tabla en la base → aplicar cambios pendientes; valor no válido; dato muy largo; dato que no existe en el catálogo; código duplicado; base saturada; servidor sin la extensión ZIP; archivo demasiado grande). Debajo, el código de seguimiento y el detalle técnico (la carga es solo del administrador).
- Prueba nueva `importar_cancelaciones_test.php` (10/10, incluye la plantilla oficial).

### Cierre técnico: opción "CANCELADA" (2026-10-12)
- "Solución aplicada o cierre técnico" (Avería, Reiterada, Garantía) tiene la opción **CANCELADA**.
- **Corregido**: al editar una supervisión, el campo se armaba primero con otra lista corta y antigua; si la supervisión tenía guardada una opción de la lista real, se perdía al abrirla. Ahora crear y editar usan la misma lista y se conserva lo guardado.

### Dashboard: vistas Supervisión / Partners y modalidad (2026-10-12)
- **Dos vistas** debajo de los filtros (que aplican a ambas): "Supervisión" (indicadores, mapa, distritos, modalidad, meta de productividad y matriz mensual) y "Partners" (partners y cuadrillas más supervisados y cumplimiento de partners en 24 h). La vista elegida se recuerda en el navegador.
- **Gráfico de modalidad**: anillo con el porcentaje y la cantidad en caliente / en frío; cambia con cualquier filtro (período, partner, departamento, supervisor). No cuenta checklist ni visitas de capacitación (no tienen modalidad). Colores validados para daltonismo (naranja = caliente, azul = frío), en `sgs-theme.css` sección 30.
- **Supervisión en frío**: la ficha de una supervisión ya registrada ya no muestra técnicos, brevete ni vehículo (el formulario ya no los pedía).

### Ubicación automática al hacer una supervisión (2026-10-12)
- Al abrir "Nueva supervisión" la ubicación GPS se toma sola. También al abrir una orden pendiente que no tiene coordenadas; si ya las trae (por ejemplo, una cancelación importada con la dirección del cliente), se respetan.
- El botón pasa a "Actualizar ubicación" para volver a tomarla si el supervisor cambia de lugar. El aviso muestra la hora (24 h) y la precisión; si el celular no da permiso, explica qué hacer.

### Turno finalizado por error (2026-10-12)
- **Caso real**: un supervisor inició capacitación y, con un toque doble en el celular, terminó en "Finalizar turno" (07:04). Como solo se permite un turno al día, ya no podía seguir trabajando.
- **Reabrir turno**: el supervisor puede reabrirlo durante 15 minutos ("¿Lo finalizaste por error? Reabrir turno"); el administrador puede hacerlo el mismo día desde el Monitor de turnos (botón "Reabrir"). La pausa que el cierre cortó (capacitación, reunión, almuerzo o remoto) sigue abierta y el turno vuelve a ese estado. Queda anotado en el turno y en el registro (`audit_shift_reopened`). No aplica al cierre automático de las 23:59.
- **Finalizar turno** ahora usa una ventana propia con el botón "Sí, finalizar mi turno" (antes era el aviso del navegador) y se ignora si llega en los 2,5 segundos siguientes a otra acción del turno.
- **Monitor de turnos para el administrador**: antes solo lo veían Gerente y Coordinador. El administrador (dueño del sistema) ve todas las pantallas. Administración, gerencia y coordinación abren directo el monitor (sin la pestaña "Mi turno", que es solo del supervisor directo).
- Prueba nueva `reabrir_turno_test.php` (7/7).

### Permisos de usuarios y personal (2026-10-12)
- **Permisos nuevos** (se habilitan por usuario con "Personalizar"):
  - "Ver usuarios": solo consulta. El personal directo WIN ve a todos; el personal de un partner ve solo a su partner y dentro de sus zonas.
  - "Agregar y editar personal": solo datos personales (DNI, nombres, correo, teléfonos). No crea usuario ni contraseña, no asigna rol ni zonas, no activa, desactiva ni elimina, y no toca a administradores.
- **Trabajador "Sin acceso"**: el registrado así queda sin usuario e inactivo; a los administradores les llega el aviso "Nuevo personal por completar". El administrador lo abre con "Completar acceso" (usuario, contraseña, rol, zonas) y al guardar con contraseña queda activo. El filtro "Activos y sin acceso" los muestra.
- Quien no es administrador ve la pantalla como "Personal", un directorio: sin pestaña de roles, sin indicadores, sin filtros de rol u organización y sin estados (activo, inactivo, sin acceso).
- Al agregar personal solo se llenan DNI, nombres, apellidos, correo, teléfonos, área de trabajo y zona. El partner y la organización salen de quien registra; turno Día y modalidad Presencial quedan por defecto.
- **Limpieza de permisos**: se quitaron los que no hacían nada ("Ver recursos y archivos", "Ver examen técnico" y los 4 filtros de usuarios). "Ver usuarios" deja de venir por defecto para Supervisor y Partner. El rol Administrador sigue siendo solo para personal directo WIN.
- **Correo libre otra vez**: obligatorio y válido, pero sin forzar `@win.pe` ni `@partner.pe` (se deshace la regla de esta misma fecha).
- Observaciones: se quitó el aviso "Vista restringida al partner".
- Pruebas: `usuarios_service_test.php` 27/27 (personal sin acceso, alcance del partner, completar acceso); las demás pruebas usan correos completos.

### Observaciones: el partner ve las fotos como WIN y un solo comentario general (2026-10-12)
- **Corregido**: el partner no podía abrir las fotos de una observación (su ventana mostraba imágenes fijas). Ahora usa el mismo "Ver detalle" que WIN: datos de la orden, hallazgo, fotos que se abren en el visor con zoom y seguimiento. Si le toca responder, tiene "Responder" en la fila y dentro del detalle.
- **Un solo comentario general**: al registrar una observación ya no se pide comentario por cada foto; queda "Comentario de la observación" + hasta 3 fotos. Al responder, el partner sube sus 3 fotos y un "Comentario del levantamiento". El servidor ya no exige comentarios por foto (las columnas se conservan para los registros anteriores, que se siguen mostrando).
- Las fotos del levantamiento dentro del detalle ahora también se abren en el visor. Ya no aparece "Sin comentario" bajo cada foto.

### Filtros que se aplican solos y vista del partner (2026-10-12)
- **Filtros sin botón "Filtrar"**: en Observaciones, Dashboard y Control y recurrencia cada filtro se aplica apenas cambia (lo escrito espera a que se deje de teclear, sin perder el cursor). Queda solo "Limpiar".
- **Observaciones**: el filtro de estado (Pendientes, En revisión, Aceptados, Penalizados, Reabiertos) ahora lo tienen todos, también el partner.
- **Mi agenda (partner)**: pestañas Pendientes (asignadas y dentro de las 24 h), En proceso (ya registró su atención; falta que WIN la cierre) y No revisados (pasaron las 24 h sin atención), con sus contadores. Sin cambios en la base.
- Menú del partner: "De mi partner" pasa a "Registro", igual que para el resto.
- Prueba nueva `agenda_partner_test.php` (5/5).

### Usuarios: sin perfiles de acceso, correo con dominio y turno día o noche (2026-10-12)
- **Eliminado**: los "perfiles de acceso" (nunca se usaron; sus 2 tablas estaban vacías). Quedan el rol con sus permisos por defecto y, si hace falta, permisos personalizados por usuario ("Personalizar"). La pestaña pasa a llamarse "Roles y permisos". Se borró `PerfilRepository.php`.
- **Correo opcional y con dominio fijo**: si no se escribe, se arma con el usuario. Siempre termina en `@win.pe` (personal directo) o `@partner.pe` (personal de partner); en el formulario solo se escribe lo de antes de la @ y el dominio cambia solo según la organización. Si pegan un correo completo, se conserva solo lo de antes de la @.
- **Turno**: solo Día o Noche. Los turnos anteriores (Mañana, Tarde, Rotativo) se guardan como Día.
- Base: cambio `02_CAMBIOS/2026-10-12_01_quitar_perfiles_de_acceso_y_dejar_turnos_dia_y_noche` (borra `sgs_perfil` y `sgs_usuario_perfil`; pasa los turnos a Día). Quedan 21 tablas. Probado aplicar, revertir y volver a aplicar. Instalación, diccionario y diagrama regenerados.
- Pruebas: `usuarios_service_test.php` cambia los casos de perfiles por los de correo y turno (23/23); las demás pruebas usan correos sin dominio.

### Foto que congelaba la pantalla y búsqueda por pedido o ticket (2026-10-12)
- **Corregido**: al ver una foto desde el detalle de una observación y cerrarla, la pantalla quedaba gris y no respondía. Al cerrar una ventana que estaba encima de otra se perdía el estado "ventana abierta" y la animación de la página dejaba la ventana de abajo detrás del fondo. Se corrigió en el manejo general de ventanas (`main.js`), así que vale para todas las pantallas.
- **Corregido**: el navegador no descargaba los cambios de JavaScript (la versión de los archivos solo miraba el CSS). Ahora también mira los `.js`, así que basta con subir el archivo.
- **Buscador "Pedido o ticket"** en Observaciones y en Supervisiones, para todos los roles (cada uno sigue viendo solo lo suyo). También encuentra por código de supervisión. En Observaciones se mantiene al exportar a Excel o PDF.
- El detalle y la tabla del partner dicen "Pedido o ticket" (es el mismo dato).

### Observaciones, Dashboard y pendientes (2026-10-11)
- **Detalle de la observación rediseñado** (vista del partner y de todos): fecha de ingreso, fecha plazo (en rojo si venció), código de pedido, cuadrilla, partner, departamento, hallazgo con gravedad y fotos, y seguimiento por pasos.
- **Administrador**: puede ampliar el plazo (también en penalidad directa; si la nueva fecha es futura vuelve a Pendiente) y **eliminar** la observación con motivo obligatorio; se guarda una copia completa en el registro (`audit_observation_deleted`).
- **Dashboard**: el filtro de partners no cargaba (la lista no se enviaba). Nuevo filtro por **departamento**; la lista de supervisores se ajusta al departamento elegido (zona base o adicional) y la matriz, la productividad y el cumplimiento se filtran por él.
- **Pendientes como bolsa común de la zona**: las ve cada supervisor directo de esa zona (base o adicional); quien la inicia se queda con ella (también si la finaliza directamente) y desaparece de la lista de los demás. Si otro intenta iniciarla después, se le avisa que "ya fue tomada". Al importar se avisa a todos los supervisores de la zona con un resumen, en lugar de a uno solo.
- Prueba nueva `pendientes_bolsa_zona_test.php` (9/9).

### Corregido (2026-10-11)
- Menú "Columnas" de Supervisiones cortado: la tarjeta de la barra recortaba lo que sobresalía (overflow heredado). Ahora el menú se ve completo y por encima de la tabla.
- Al abrir otra supervisión quedaban restos de la anterior en el formulario: sección de observación abierta con sus fotos, tipificación marcada como elegida y buscadores de T1/T2 bloqueados. El formulario ahora queda en blanco.

### Trabajo remoto y primera acción del turno
- **Trabajo remoto**: botón nuevo en Mi turno (con nota opcional), estado "En remoto", bloque propio en la línea de tiempo (borde punteado), tarjeta y filtro en el monitor. Cuenta como tiempo trabajado y puede repetirse en el turno.
- **Primera acción del turno**: la línea de tiempo y el monitor muestran la primera supervisión, reunión, capacitación o trabajo remoto y cuántos minutos después del inicio ocurrió ("Sin acciones aún" si todavía no hay).
- Base: cambio `02_CAMBIOS/2026-10-08_01_agregar_trabajo_remoto_a_los_turnos` (agrega la opción a las listas; no toca datos).
- Corregido: las tarjetas de la línea de tiempo contaban mal (almuerzo, reunión y capacitación salían como "Fuera de turno"); los bloques de pausa salían invisibles (color inexistente) y sin tilde ("Reunion").
- Prueba nueva `trabajo_remoto_test.php` (8/8).

### Base de datos ordenada (punto de partida para el hosting)
- Las 3 tablas propias (`sgs_perfil`, `sgs_usuario_perfil`, `sgs_migracion`, vacías) se recrearon con nombres en minúsculas y `id` como clave, igual que el resto.
- Un solo estilo de nombres para índices y relaciones: `idx_tabla_columna`, `uq_tabla_columna`, `fk_tabla_columna` (57 índices y 32 relaciones renombrados; ningún dato ni columna tocados).
- Cada tabla tiene su descripción en la base (visible en phpMyAdmin); el generador la exige.
- `00_instalacion_completa.sql` con índice de contenido al inicio.
- `DICCIONARIO_DATOS.md` se genera solo desde la base (el anterior estaba desactualizado).

### Instalación en un archivo y cambios por carpeta con fecha
- `01_INSTALACION/00_instalacion_completa.sql`: toda la base (23 tablas + datos actuales) en un solo archivo para subirla de una vez. Probado en una base vacía.
- Desde ahora cada cambio de base va en `02_CAMBIOS/AAAA-MM-DD_NN_descripcion/` con `cambio.sql` y `reversion.sql`; se crea con `07_SCRIPTS/nuevo_cambio.php` y se aplica con `migrar.php` (`--estado`, `--revertir`). Probado: crear, aplicar, no repetir y revertir.

### Respaldos automáticos
- **Base de datos cada 6 horas y sistema completo (código, .env, fotos) cada 24 horas**, solos mientras el sistema se usa, sin depender de mysqldump (`02_BACKEND/src/config/respaldos.php`). **Apenas la base vuelve después de una caída**, se respaldan ambos al instante (motivo `tras-caida`).
- Nueva carpeta `10_RESPALDOS/` (`base/` .sql.gz, `sistema/` .tar.gz), bloqueada por web y fuera de git; se conservan 30 días de la base (mínimo 5) y los 5 últimos del sistema. Guía de restauración en `10_RESPALDOS/LEEME.md`.
- `07_SCRIPTS/respaldar.php [todo|base|sistema]` reemplaza a `respaldar_bd.php`. Probado: el respaldo de la base se restauró en una base temporal con las 23 tablas y los mismos registros; el simulacro de caída generó ambos respaldos.
- Los scripts de cambios de la base no se crean hasta que el sistema esté subido: se quitaron `001` y `002` (la instalación ya los incluye) y se vació `sgs_migracion`.

### Base de datos limpia
- **Tipificaciones enlazadas**: migración `002_vincular_tipificaciones.sql`. Las pendientes importadas y la corrección del supervisor quedan vinculadas al catálogo `tipificaciones_cancelacion` (antes era texto suelto y la tabla no tenía relaciones). La importación registra sola las tipificaciones nuevas del Excel; renombrar en el catálogo actualiza las órdenes; la base rechaza tipificaciones que no estén en la lista. Nueva prueba `importar_tipificacion_test.php` (5/5).
- Prueba `registrar_apoyo_test.php` (5/5): el T2 registrado desde la supervisión queda como técnico de apoyo del partner elegido en esa supervisión.
- **Código sin uso eliminado**: páginas `supervision_registro.php` y `observaciones_partner.php` (ninguna ruta las abría) con `supervision.js` y `observaciones.js`, 4 logos sin uso, 8 carpetas vacías y `06_DEPLOY` (su script pasó a `07_SCRIPTS/actualizar_servidor.sh`).
- **Base local limpia**: se vaciaron supervisiones, observaciones, checklists, historiales, notificaciones e inicios de turno de prueba; se conservan usuarios, permisos, partners, técnicos, vehículos, catálogos y penalidades (respaldo previo).
- **Solo tablas en uso**: migración `001_eliminar_tablas_sin_uso.sql` quita 13 tablas del sistema original (exámenes, chat, flyers, recursos, tickets de error, catálogos de tipos…). Quedan 23, todas usadas por SGS. Reversión en `rollback/`.
- **Carpeta `04_DATABASE` reorganizada**: `01_INSTALACION` (un script por tabla), `02_CAMBIOS` (cambios + rollback), `03_ESTRUCTURA` (esquema y diagrama), `04_RESPALDOS`. Se quitaron 6 carpetas vacías y el diagrama viejo de 36 tablas; `generar_diagrama.php` lo regenera. README reescrito.
- Los `.sql` de instalación llevan datos reales: excluidos de git. Eliminado el código heredado que creaba tablas al conectar (~350 líneas).
- **MySQL se caía** con consultas que unen tablas de `information_schema` (MariaDB 10.4): los scripts de mantenimiento ya no las usan. Se sacó de la carpeta de datos de MySQL una copia rota de septiembre (`repair-backup-20260907-1853`, movida a `C:
mpp\mysqlespaldo-fuera-de-data`).

### Corregido
- **Nombres de tabla en minúsculas** (`sgs_perfil`, `sgs_usuario_perfil`, `sgs_migracion`): el código usaba `SGS_PERFIL`; en Linux MySQL distingue mayúsculas y Usuarios y roles habría fallado. Nueva prueba `05_TEST/api/nombres_tablas_test.php` que lo detecta. El estándar ahora exige minúsculas en nombres de tabla.
- `.env`: un valor vacío seguido de un comentario (`CLAVE=   # nota`) se leía como "# nota".

### Cambiado
- **Fotos sin el sistema de origen**: si `../SISTEMA-WIN-PROVINCIA` no existe, se guardan y sirven desde `ProviWIN/uploads/` (se crean las carpetas solas). En `uploads/` nunca se ejecuta código (403).
- Python para PDF centralizado (`SGS_PYTHON_BIN`): `python3` en Linux si no se define `PYTHON_BIN`.
- HTTPS detectado también detrás de proxy (`X-Forwarded-Proto`); `display_errors` apagado en producción.
- Scripts de instalación sin `USE`: se importan en la base seleccionada, con cualquier nombre.
- Técnicos de apoyo (T2), campos fijos al elegir y tipificación con búsqueda (ver 0.10.0).

### Añadido
- `01_DOCUMENTACION/08_DESPLIEGUE/SUBIR_A_HOSTING.md`: lista de control para hosting compartido (cPanel/phpMyAdmin), cron de cierre de turnos y respaldo, limitaciones (PDF).

## [0.10.0] — 2026-10-08 — Bloqueo de ingreso, cierre de turnos y relación de observaciones

### Seguridad
- **Ingreso: 3 intentos.** Tres contraseñas incorrectas seguidas bloquean el usuario con el mensaje "Comunícate con el administrador del sistema para recuperar tu acceso". El aviso muestra los intentos restantes. El bloqueo se mantiene aunque luego se escriba la contraseña correcta.
- Usuarios y roles muestra la etiqueta "Bloqueado" y el botón **Desbloquear** (queda en auditoría); restablecer la contraseña también desbloquea.
- El límite por equipo (5 intentos en 15 min) ahora aplica solo a usuarios inexistentes, para que el desbloqueo del administrador surta efecto de inmediato.

### Añadido
- **Cierre automático del turno a las 23:59** (`02_BACKEND/src/config/turnos.php`): el turno olvidado se cierra a las 23:59 de su día con "Fuera de turno", horas trabajadas, almuerzo y extras calculados igual que el cierre manual, pausas abiertas cerradas y una nota. Corre cada 5 min mientras se usa el sistema y desde `07_SCRIPTS/cerrar_turnos.php` (programable a las 23:59).
- **Relación de observaciones en Excel y PDF** (`api/observaciones_export.php`): botón **Descargar** en Registro de observaciones con los filtros aplicados (por ejemplo, Estado = Penalizados). El Excel trae 19 columnas, encabezado fijo y autofiltro; el PDF es A4 horizontal con los filtros aplicados y totales por resultado. El PDF de checklist con evidencias sigue en el mismo menú.
- `02_BACKEND/src/utils/XlsxWriter.php`: genera .xlsx sin la extensión zip de PHP.
- **Tipificación de observación en un solo campo con búsqueda**: se escribe (sin importar tildes), se elige de la lista y la categoría y la gravedad se completan solas desde el catálogo; si es Muy Grave avisa que pasa directo a penalidad. Reemplaza los 3 combos en cascada (registro y edición de supervisión). El servidor ya tomaba la gravedad del catálogo; no cambia la BD.
- **Opción elegida = campo fijo**: en Tipificación, T1 y T2, una vez elegida la opción no se puede escribir encima; un botón de quitar la libera para buscar otra.
- **Técnicos de apoyo (T2)**: son un grupo distinto de los T1 (sin nomenclatura "P n …"), pertenecen a un partner y rotan entre cuadrillas. La lista del T2 muestra solo técnicos de apoyo del partner y nunca al mismo T1. Si el técnico no aparece, desde el mismo campo se registra con nombre y DNI (`api/tecnicos.php?action=crear_apoyo`, valida DNI y nombre únicos; queda en auditoría). El servidor rechaza un líder como T2 o un apoyo como T1 con un mensaje claro. "Sin técnico de apoyo (T2)" reemplaza a "La cuadrilla no cuenta con T2".
- **Visor de fotos con zoom** (`window.sgsVerFoto` en `main.js`, sección 26 del tema): la foto se ve completa sin cortes, con acercar y alejar, porcentaje, Ajustar, rueda del mouse, doble clic, pellizco y arrastre. Lo usan Supervisiones y Registro de observaciones; reemplaza el visor oscuro anterior.
- Pruebas: `login_bloqueo_test.php` (7), `cierre_turnos_test.php` (8), `observaciones_export_test.php` (9).

### Corregido
- Al descargar un archivo, la pantalla ya no queda atenuada y bloqueada.

### Base de datos y organización
- `04_DATABASE/01_INSTALACION`: `01_crear_base.sql` y un script por tabla en orden de dependencias, con los catálogos. Lo genera `07_SCRIPTS/generar_instalacion.php`, que también reescribe `03_ESTRUCTURA`.
- Migración `002_INDICES_LIMPIEZA.sql` aplicada (respaldo previo); `07_SCRIPTS/auditar_bd.php` (solo lectura) y `crear_administrador.php`.
- Eliminadas las copias repetidas `02_TABLES/` y `08_SEEDS/01_catalogos.sql`.
- El proyecto queda en git (rama `main`).

## [0.9.2] — 2026-10-08 — Esquema de la base de datos

### Añadido
- `04_DATABASE/03_ESTRUCTURA/esquema_completo.sql`: esquema completo de `win_telecom_db`, solo estructura (36 tablas, 44 relaciones, sin datos ni `DROP`). Verificado cargándolo en una base temporal que luego se eliminó.
- `04_DATABASE/02_TABLES/`: un archivo `.sql` por tabla.

## [0.9.1] — 2026-10-08 — Filtro general del Dashboard

### Cambiado
- **Un solo filtro arriba del Dashboard** que mueve todas las secciones: período **Por mes** (mes y año, se aplica al cambiar) o **Rango de fechas** (Desde y Hasta), más Partner y Supervisor, con "Filtrar" y "Limpiar" (vuelve al mes actual). Muestra el período activo.
- Indicadores operativos, mapa, Cumplimiento de partners, **Meta de productividad** y **Matriz** usan ese período; la Meta y la Matriz ya no tienen selector propio.
- La Matriz acepta rangos que cruzan meses (columnas por fecha, por ejemplo "Lun 28/09") hasta 62 días; con un rango mayor muestra un aviso.
- La Meta calcula los días hábiles del rango elegido.
- El filtro de supervisor también aplica a la Matriz y a la Meta. El de partner aplica a indicadores y cumplimiento (la Matriz y la Meta son del personal directo).
- API: `dashboard.php` acepta `fecha_inicio`/`fecha_fin` (o `mes`/`anio`) y `supervisor_id` en `matriz_mensual` y `productividad_mensual`.
- La Línea de tiempo del día mantiene su propia fecha (es una vista de un solo día).

## [0.9.0] — 2026-10-08 — Meta de productividad

### Añadido
- **Tarjeta "Meta de productividad" en el Dashboard** (personal directo), con selector de mes y año:
  - Indicadores: meta diaria (4.5), promedio del equipo (con punto de estado), supervisores que cumplen y días hábiles transcurridos.
  - Por supervisor: días trabajados (con los domingos marcados), supervisiones finalizadas, **promedio por día trabajado** frente a la meta y **avance del mes**: finalizadas frente a la meta a la fecha, con barra y estado (Cumple, Cerca de la meta, Bajo la meta, Sin turnos).
- **Reglas:**
  - Días trabajados = días con turno iniciado.
  - Meta a la fecha = 4.5 × (lunes a sábado transcurridos + domingos en que el supervisor trabajó).
  - Solo cuentan las supervisiones **finalizadas**, el mismo criterio que la matriz mensual.
  - Estado: Cumple ≥ 4.5; Cerca ≥ 80 % de la meta; Bajo, por debajo de eso.
- La meta se configura en `SGS_META_SUPERVISIONES_DIA` (`.env`); por defecto, 4.5.
- API: `dashboard.php?action=productividad_mensual&mes=&anio=`. Prueba: `05_TEST/integration/productividad_test.php` (9/9, incluido el domingo trabajado).

## [0.8.2] — 2026-10-07 — Importación de cancelaciones

### Corregido
- **"No se pudieron identificar las columnas requeridas" al subir la plantilla de cancelaciones.** La función que quitaba tildes (`iconv` ASCII//TRANSLIT) en Windows convierte "Ó" en "'O", así que no reconocía "CÓDIGO DE SEGUIMIENTO", "GESTIÓN O ACTIVIDAD SUPERVISADA" ni las zonas ÁNCASH o JUNÍN. Ahora se quitan las tildes sin `iconv`.
- **Columnas mal asignadas:** la búsqueda por parecido podía tomar "FECHA CANCELACIÓN" como motivo o "DISTRITO" como provincia. Ahora primero se buscan los encabezados exactos y la ubicación se resuelve según el formato (plantilla: DEPARTAMENTO/PROVINCIA/DISTRITO; exportación antigua: PROVINCIA/LOCALIDAD/ZONA). La búsqueda parcial queda solo como respaldo, sin repetir columnas. Verificado con el archivo del usuario: las 11 columnas, correctas.
- **"OBSERVACIÓN PREVIA"** de la plantilla se guarda (antes se descartaba).
- **Asignación automática:** también considera las zonas de trabajo adicionales de cada supervisor, no solo su zona base.

## [0.8.1] — 2026-10-07 — Línea de tiempo más clara

### Cambiado
- Colores definidos por el usuario: **iniciada (en curso) = verde**, **finalizada = gris oscuro**. La leyenda dice "Supervisión iniciada" y "Supervisión finalizada".
- Supervisión SUP-20261007-8010 (Angelo Palomino), la única finalizada antes de que existiera el historial: se registró su hora de fin, **01:07:28**, reconstruida del registro del servidor web (guardado de cierre y subida de las 3 fotos de evidencia en ese segundo). El dato queda anotado con su origen en `supervision_estado_historial.comentario`.
- El texto del bloque usa etiquetas explícitas: "Inicio 00:18 · Fin 00:57 · 39 min" y "Inicio 01:16 · En curso · 12 min". La leyenda se actualizó.

## [0.8.0] — 2026-10-07 — Horas reales, guardado de avances, GPS y turno obligatorios

### Corregido
- **"Guardar avance" perdía datos.** Probado con una supervisión real de prueba: se perdían el técnico de apoyo (nombre y DNI), el tipo de vehículo, el SOAT y la revisión técnica. Había dos causas: (1) al reabrir la supervisión, el autocompletado de la cuadrilla desde el catálogo pisaba lo registrado por el supervisor; (2) el formulario de trabajo no envía SOAT ni revisión técnica y el servidor los borraba. Ahora se respeta lo guardado y, en la misma prueba, se conservan todos los campos.

### Añadido
- **Historial de estados:** cada cambio de estado de una supervisión (inicio, avance, finalización) queda registrado con su hora en `supervision_estado_historial`.
- **Línea de tiempo con horas reales:** cada supervisión muestra la hora de inicio y la de fin (antes se asumían 35 minutos fijos). **En curso:** borde naranja con el tiempo transcurrido. **Finalizada:** verde. Las finalizadas antes de este cambio muestran "sin hora de fin". Lo mismo en el Dashboard.
- **Turno obligatorio antes de supervisar:** al pulsar "Nueva supervisión" o retomar una en proceso, si el supervisor directo no inició turno aparece el aviso "Inicia tu turno" con el botón para iniciarlo; si su turno ya terminó, se le informa. Antes recién se enteraba al guardar.
- **GPS obligatorio para el personal de campo** (supervisores directos y de partner): sin ubicación, una pantalla bloquea el sistema y explica cómo activarla según el caso (permiso bloqueado, GPS apagado o sin señal). Se vuelve a comprobar cada 3 minutos y cuando cambia el permiso (`layouts/gps_gate.php`). Requiere conexión segura (https) en producción.

## [0.7.4] — 2026-10-07 — Barras de desplazamiento

### Cambiado
- **Una sola barra de desplazamiento en todo el sistema** (`sgs-theme.css`, sección 22): delgada, gris cálido translúcido, sin flechas ni fondo; en el menú lateral, blanca translúcida. Reemplaza la barra ancha de Windows y las heredadas (naranja gruesa en tablas, matriz y línea de tiempo; gris azulado en modales).

## [0.7.3] — 2026-10-07 — Menú por secciones

### Cambiado
- **Menú por secciones desplegables** (Panel, Supervisión, Observaciones, Administración): un clic en el nombre de la sección la abre o la cierra, con una flecha que lo indica y una animación suave. La sección de la pantalla actual siempre aparece abierta. Las demás se recuerdan como las dejó cada usuario en su navegador. Con el menú contraído (solo íconos) se ven todas las opciones.
- **La barra del título queda fija al bajar.** Antes desaparecía y la campana quedaba flotando sobre el contenido; la causa era `#content{overflow-x:hidden}` (heredado), reemplazado por `overflow-x:clip`.
- Dashboard, "Cumplimiento de partners": las 6 tarjetas pasan a 3 por fila en laptops (antes eran de 113 px y cortaban las palabras).

## [0.7.2] — 2026-10-07 — Limpieza de código sobrescrito y muerto

### Cambiado
- **Una sola hoja de estilos.** `win-theme.css` + `win-executive.css` + `sgs-theme.css` se unieron en `sgs-theme.css`, en el mismo orden de carga, así que la cascada es idéntica. Se quitaron 276 selectores de elementos que no existen y 500 declaraciones que otra posterior siempre anulaba. `!important` pasa de 934 a 623; el tamaño, de 134 KB en 3 archivos a 95 KB en 1, y el navegador hace 2 descargas menos.
- **Verificación:** se comparó el estilo final de cada elemento (unos 8.000) en 24 vistas: 12 pantallas, administrador y supervisor, escritorio y celular. Resultado: **0 diferencias**. La herramienta queda en `05_TEST/frontend/visual_snapshot.js`.

### Eliminado
- **Restos de la Vista provisional** en 10 archivos: index, menú, Mi información, Mi turno, Observaciones, Supervisiones, APIs de turnos y de supervisiones, auth y config. Eran ramas que nunca se ejecutaban porque la sesión siempre estaba en modo normal. Se conservó la lógica real; por ejemplo, el administrador sigue viendo todo.
- **Captcha:** `middlewares/captcha.php`, `routes/api/captcha.php` y `api/captcha.php` (ahora 404). También variables sin uso en `index.php`.

## [0.7.1] — 2026-10-07 — Orden de paneles y formularios

### Cambiado
- **Supervisiones, panel de control rehecho.** Fila 1: estados (Todas, En proceso, Finalizadas, Pendientes) en un control segmentado con contadores, y las acciones a la derecha. Fila 2: filtros con etiqueta arriba y un botón nuevo, "Limpiar". "Descargar modelo" y "Subir cancelaciones" van en un solo menú, "Cancelaciones". En celular, "Nueva supervisión" queda primero. Se conservan todos los id que usa el JS.
- **Mi turno:** el cronómetro pasa de bloque negro con círculos decorativos a bloque claro. "Fuera de turno" sale en gris (antes en rojo, como un error). El título ya no repite el de la página. "Fin de Turno" pasa a "Finalizar turno" y las pausas usan botones neutros.
- **Estados de turno con una sola definición** (`sgs-theme.css`, sección 19). Antes había una regla con degradado e `!important` en `win-theme.css` que anulaba la de la página.
- **Formularios heredados** (`.field-bitacora`): borde gris estándar y la misma flecha en los selectores. El token `--win-border-strong` apuntaba al naranja.
- **Selectores en todo el sistema:** el texto ya no pasa por debajo de la flecha ni se parte en dos renglones.
- **Subir archivos:** botón del sistema y zona punteada en lugar del control nativo del navegador.
- Skill `sgs-diseno`: nuevos patrones (barra de herramientas, estados de turno, archivos) y regla para trabajar sobre código heredado.

## [0.7.0] — 2026-10-07 — Sistema de diseño v1.0

### Añadido
- **Skill del proyecto `sgs-diseno`** (`.claude/skills/sgs-diseno/SKILL.md`): reglas de colores, tipografía, componentes, textos y verificación para que toda sección nueva salga igual al resto.
- **Guía de diseño en vivo** (`index.php?page=guia_estilo`, solo administración): colores, tipografía, indicadores, botones, insignias, formularios y tabla con las clases reales.
- **Revisor automático** `05_TEST/frontend/design_lint.php`. Marca como error los emojis, las opciones "-- … --", las fuentes ajenas y las clases fuera de la paleta. La deuda heredada (#hex y `style=` en pantallas) queda medida y no puede crecer.

### Cambiado (auditoría de diseño)
- Fondo neutro y plano. Títulos de pantalla en estilo de oración, sin mayúsculas forzadas.
- Indicadores unificados en todas las pantallas: tarjeta neutra con punto de estado solo cuando el dato lo tiene. Se quitaron colores decorativos (por ejemplo, "Administradores" en rojo). La Línea de tiempo y el Monitor de turnos usan el mismo componente, con ícono.
- Tablas con encabezado neutro. Insignias en tono suave. Roles: Supervisor en naranja suave y Administrador en gris.
- Contadores como píldora neutra (antes parecían botones). Las pestañas de Observaciones ya no usan colores distintos.
- 38 emojis reemplazados por Bootstrap Icons. 96 etiquetas pasadas a estilo de oración, sin tocar valores de datos. 45 opciones "-- Seleccione --" limpiadas. "Pausa" pasa de morado a marrón de marca; "-" pasa a "—".
- Corregida la mancha borrosa sobre el título de cada pantalla (era la sombra del enlace oculto "Ir al contenido").
- La versión de estáticos incluye la fecha de `sgs-theme.css`: el navegador toma los estilos nuevos sin Ctrl+F5.

## [0.6.3] — 2026-10-07

### Añadido
- **Editor de foto de perfil ("Ajustar foto")**: al elegir una imagen se abre una ventana para encuadrarla: arrastrar para mover, zoom (botones, barra, rueda del mouse o dos dedos), girar 90°, vista previa circular y "Otra imagen". Guarda un cuadrado de 512 px. Funciona en celular. Corregido: la vista previa se veía borrosa y estirada (el lienzo quedaba en 300×150); ahora se dibuja a la resolución real de la pantalla, y el zoom mantiene enfocada la zona encuadrada.

### Cambiado
- **Menú lateral ordenado por grupos:** Panel (Dashboard) → Supervisión (Mi turno, Supervisiones, Línea de tiempo, Monitor de turnos) → Observaciones (Registro, Control y recurrencia) → Administración (Usuarios y roles). "Mi información" y "Cerrar sesión" quedan fijos abajo. Cada grupo aparece solo si el rol tiene opciones en él.

### Eliminado
- **Captcha del login**, a pedido del usuario. Sigue el bloqueo de 15 minutos tras 5 intentos fallidos. `api/captcha.php` responde 410.

## [0.6.2] — 2026-10-07

### Añadido
- **Foto de perfil propia** en Mi información: botón de cámara sobre la foto y opción "Quitar foto". La imagen se recorta en cuadrado de 512 px (JPEG) en el navegador, lo que también quita datos ocultos como el GPS. El servidor solo acepta JPG, PNG o WEBP reales de hasta 3 MB. Se guarda en `uploads/avatars` y en `usuarios.avatar`, igual que el sistema original, así que los dos muestran la misma foto. Al reemplazarla se borra la anterior. La tarjeta y el menú lateral se actualizan sin recargar.
- Prueba `05_TEST/integration/foto_perfil_test.php` (subir, servir, reemplazar, rechazar no-imagen, CSRF, quitar): 6/6.

### Eliminado
- Usuarios inactivos `supervisor.comfica.prueba` (id 52) y `codex_audit` (id 53), con respaldo JSON en `10_RESPALDOS/base/`.

## [0.6.1] — 2026-10-06

### Cambiado
- **Usuarios y roles: un solo campo "Zonas de trabajo".** Se quitaron "Sede" y "Zonas adicionales": se marcan los departamentos que ve el usuario o "Todas las zonas" (obligatorio para Supervisor y Partner). La tabla muestra la columna *Zonas*; Mi información ya no muestra Departamento ni Sede, solo las zonas. Los usuarios existentes conservan su zona (la sede anterior se convierte en su zona base). Sin cambios en la base de datos.
- **Zonas = departamentos de Supervisiones.** La lista sale de la tabla `ubigeo` (la misma del formulario de supervisión): ÁNCASH, AREQUIPA, CUSCO, JUNÍN, LA LIBERTAD, LAMBAYEQUE, PIURA. Se quitaron CAJAMARCA, ICA y TACNA, que no se usan. El formulario de supervisión ya no muestra "HUANCAYO" como departamento (era un duplicado de JUNÍN → HUANCAYO).

### Eliminado
- Usuario partner de prueba `supervisor.mallausa.prueba` (id 51), respaldo en `10_RESPALDOS/base/`.

### Pruebas
- `usuarios_service_test.php` cubre zonas y "Todas las zonas" (20/20). `permission_matrix.php` omite con aviso un tipo de usuario que no exista (hoy no hay partners).

## [0.6.0] — 2026-10-06

### Eliminado
- **Vista provisional** (el administrador cambiaba a "Supervisor directo" o "Supervisor partner"): se retiró el panel y el servidor la anula en cada petición, también si se intenta por la dirección web. Cada usuario trabaja con su propia cuenta y rol.

### Rendimiento y capacidad (100 usuarios)
- Las consultas de solo lectura de la API liberan la sesión de inmediato; antes las consultas simultáneas de un mismo usuario se ponían en fila. La lista de supervisiones pasó de 510 a 613 pet/s con 100 usuarios.
- Prueba de carga `05_TEST/integration/carga_100_usuarios.php`: 100 usuarios con sesiones distintas, 0 errores, p95 < 0,24 s.
- Prueba de volumen `05_TEST/integration/volumen_bd_prueba.php`: un año de datos en una BD de prueba aparte (se borra al terminar); ninguna consulta pasa de 0,41 s.
- Configuración de producción en `09_CONFIG/`: `php-produccion.ini` (OPcache), `mysql-produccion.cnf` (memoria de datos y consultas lentas) y `apache-sgs.conf.example` (HTTPS, PHP-FPM, mpm_event).

## [0.5.8] — 2026-10-06

### Añadido
- Guía `01_DOCUMENTACION/08_DESPLIEGUE/PUBLICAR_Y_ACTUALIZAR.md`: publicar en internet y actualizar el código (Git) y la base de datos (migraciones) sin perder datos.
- `06_DEPLOY/production/actualizar.sh`: actualización en el servidor (respaldo → git pull → migraciones → comprobación).
- `07_SCRIPTS/respaldar.php`: respaldo comprimido de la BD (Windows y Linux) con retención de 30 días.

### Cambiado
- `08_LOGS/errores` registra solo fallos vividos por usuarios; lo ejecutado por consola queda en `backend/` con `origin=cli`.

### Revisión
- Uso real del 05 y 06/10: sin errores registrados. Todas las pruebas pasan.

## [0.5.7] — 2026-10-04

### Corregido (control del turno)
- Un administrador en *Vista provisional* como un supervisor podía pulsar "Iniciar turno", y el turno se guardaba **a nombre del administrador**, no del supervisor. Por eso no aparecía en la Línea de tiempo (caso Enzo Ayllón). Ahora el inicio, las pausas y el fin de turno solo los registra el propio supervisor directo desde su cuenta (403 en cualquier otro caso).
- En Vista provisional, *Mi turno* muestra el estado real del supervisor representado, con un aviso de "solo consulta" y los botones desactivados.
- En Vista provisional tampoco se pueden registrar supervisiones a nombre del supervisor representado (inflaban su productividad).
- Se eliminó el turno registrado por error a nombre del administrador (id 116).

### Pruebas
- `05_TEST/api/turno_control_test.php`: verifica quién puede registrar el turno, sin crear datos.

## [0.5.6] — 2026-10-04

### Añadido
- Ícono de WIN en la pestaña del navegador (favicon) en todas las pantallas y en el login: cuadrado naranja con "win" en blanco, en vector (`03_FRONTEND/src/assets/img/favicon.svg`). Se redibujó porque la "w" del vector del sistema de origen está deformada.
- `theme-color` naranja: en Android, la barra del navegador toma el color de WIN.

## [0.5.5] — 2026-10-04

### Corregido (celular)
- En ventanas de menos de 320 px la página no se encogía y se cortaba a la derecha (heredado: `html{min-width:320px}` en win-executive.css). Ahora todo el sistema se ve completo desde 240 px.
- El panel *Vista provisional* usaba en celular la posición guardada en escritorio y quedaba en medio de la pantalla; ahora en celular siempre va abajo.
- Observaciones: las pestañas (Todas, Checklist y En campo) iban apiladas; ahora son una fila deslizable. El botón del PDF parte su texto en vez de salirse.
- El título de la barra superior se recorta con "…" en vez de quedar debajo de la campana.
- Los indicadores pasan a una columna por debajo de 360 px (antes se cortaban las etiquetas).
- El espaciado de algunas filas desbordaba 2 px en pantallas pequeñas.

## [0.5.2] — 2026-10-04

### Corregido
- Al pasar a modo celular sin recargar, el panel *Vista provisional* del administrador seguía desplegado y tapaba el contenido. Antes solo se evaluaba al cargar la página; ahora se pliega y se reubica al cambiar el tamaño de pantalla.
- *Usuarios y roles* en celular: la tabla obligaba a deslizar de lado; ahora cada usuario se muestra como una tarjeta.

## [0.5.0] — 2026-10-04

### Añadido
- **Usuarios y roles** (solo administrador, menú *Administración*). Es el primer módulo construido con la estructura por capas de la guía: `routes/api/usuarios.php` → `UsuarioController` → `UsuarioService` → `UsuarioRepository` / `PerfilRepository`, con validación en `UsuarioValidator`.
  - Usuarios: buscar y filtrar; crear y editar (datos, acceso, rol, organización WIN o partner, sede, zonas adicionales); activar o desactivar; restablecer contraseña con una temporal que se muestra una sola vez.
  - Permisos: los del rol por defecto, o personalizados por usuario.
  - **Perfiles de acceso** (roles personalizados): nombre, rol base y permisos. Al asignarlo, el usuario recibe el rol base y los permisos; si se edita el perfil, sus usuarios se actualizan al instante.
  - Protecciones: el sistema nunca queda sin administrador activo, nadie puede desactivarse a sí mismo y el personal de partner no puede ser Administrador, Gerente ni Coordinador.
  - Auditoría en `08_LOGS` (`audit_*`) de cada alta, edición, cambio de estado y restablecimiento de contraseña.
- **Cambiar contraseña** en *Mi información*: pide la contraseña actual.
- Migraciones: `04_DATABASE/02_CAMBIOS/001_SGS_PERFIL.sql` (tablas nuevas `SGS_PERFIL` y `SGS_USUARIO_PERFIL`, sin modificar las existentes) y el ejecutor `07_SCRIPTS/migrar.php`.
- `07_SCRIPTS/restablecer_contrasena.php`: recuperación de acceso desde el servidor.
- `05_TEST/integration/usuarios_service_test.php`: 19 pruebas del módulo, que limpian sus datos al terminar.

### Datos
- Se eliminaron todas las supervisiones (66) y sus notificaciones (66) a pedido del usuario. Hay respaldo completo en `10_RESPALDOS/base/win_telecom_db_completo_*.sql`.

### Corregido
- Supervisiones: en pantallas medianas los filtros se montaban sobre las fechas.
- El panel de vista provisional tapaba los botones de los modales.

## [0.4.3] — 2026-10-04

### Cambiado
- **Observaciones para el partner**: ve las observaciones y checklists de **su partner y de su zona de trabajo** (departamento base según su sede más los departamentos con acceso adicional). Antes veía solo las de las órdenes asignadas a su propio usuario.
- Sus respuestas (descargos) se validan con la misma regla: si la observación no es de su partner o de su zona, se rechaza con 403.
- Los filtros de la pantalla (cuadrillas y departamentos) usan la misma regla.
- Nuevas funciones `sgsUserZones()`, `sgsZoneSql()` y `sgsUserInZone()` en `02_BACKEND/src/config/territorial.php`: una sola definición de “zona de trabajo”.

## [0.4.2] — 2026-10-04

Verificación integral del sistema.

### Seguridad
- La línea de tiempo y sus filtros (`asistencia?action=timeline_diaria|list_filters`) podían ser leídos por cualquier usuario con sesión, incluido un supervisor de partner. Ahora exigen permiso de línea de tiempo o dashboard (403).
- Una cuenta desactivada, eliminada o con rol cambiado conservaba el acceso mientras su sesión siguiera abierta. Ahora la sesión se revalida contra la BD cada minuto y se cierra (`session_revoked` en el log).
- El PDF de observaciones mostraba al usuario la salida técnica del script si fallaba. Ahora muestra solo el código de seguimiento y el detalle va a `08_LOGS`.
- `admin_summary` respondía 200 al rechazar el acceso; ahora responde 403.

### Cambiado
- Retención automática de `08_LOGS` (`SGS_LOG_RETENTION_DAYS`, 90 días por defecto).
- Límite de 30 reportes de error por minuto por sesión desde el navegador.
- Intérprete de Python del PDF configurable (`PYTHON_BIN`); antes estaba fijo en una carpeta de usuario.

### Pruebas
- `05_TEST/api/permission_matrix.php`: 19 acciones de la API × 3 roles, comparadas con las reglas del negocio.
- `05_TEST/frontend/check_inline_js.php`: valida con Node.js el JavaScript incrustado en cada pantalla.

## [0.4.1] — 2026-10-04

### Cambiado
- **Mi información** rediseñada: tarjeta de perfil con franja naranja WIN (rol, organización, estado, correo y teléfono como enlaces), datos agrupados en personales, contacto y laborales, y zonas de trabajo.
- Bloque de actividad según el rol. Supervisor directo: turno de hoy y supervisiones del día, del mes y finalizadas. Supervisor de partner: órdenes en plazo, atendidas a tiempo, bloqueadas y % de cumplimiento del mes.
- El texto ya no ofrece "actualizar tu foto" (esa función no está en SGS).

## [0.4.0] — 2026-10-04

Proceso y roles alineados al negocio, y revisión profesional del diseño.

### Añadido
- **Mi turno** (inicio, pausas y fin de jornada) para el supervisor directo WIN: es su pantalla de inicio. **Monitor de turnos** para Gerente y Coordinador.
- **Cumplimiento de partners** en el Dashboard: asignadas, atendidas a tiempo, bloqueadas (plazo de 24 h vencido), en plazo, respuesta promedio, % de cumplimiento por partner y lista de órdenes bloqueadas (`api/dashboard.php?action=cumplimiento_partners`).
- Menú y títulos por rol: el partner ve *Mi agenda*. El supervisor directo ve *Mi turno*.
- `sgsDirectStaffSql()`: una sola definición de “personal directo WIN”.
- `05_TEST/api/call_api.php` y roles `Supervisor:directo` / `Supervisor:partner` en `smoke_pages.php`.

### Corregido
- **El supervisor directo no podía registrar supervisiones en SGS**: la API exige turno iniciado y la pantalla de turno no existía.
- La Línea de tiempo, el monitor de turnos y la matriz mensual contaban a los supervisores de partner, que no deben tener seguimiento.
- Celular: franja vacía de 54px sobre la barra superior y botón de menú invisible.
- Variante de transición de página omitida (`InvalidStateError`) registrada como error.

### Cambiado (diseño)
- Menú lateral naranja WIN con el logo blanco. Logo del login sin el lema.
- Un solo título por pantalla, en la barra superior y con descripción. Se quitaron los títulos duplicados (hasta tres seguidos en el Dashboard).
- Panel de Supervisiones en cuadrícula ordenada: acciones, filtros, fechas y estados; controles a la misma altura y un solo color de íconos.
- Acciones por fila con botones de ícono (se quitó el emoji 🗑️); filas de 104 a 59 px.
- Escala de alturas: 36 px para controles pequeños y 40 px para normales, de modo que todas las filas de filtros quedan alineadas.
- Indicadores con la misma altura y escala de cifras. Pestañas de Observaciones del mismo ancho.

## [0.2.3] — 2026-10-04

Unificación de colores y formatos en todo el sistema, a partir del login.

### Cambiado
- `sgs-theme.css` es ahora la fuente única de colores: tokens `--sgs-*`, Bootstrap alineado a la paleta (text-*, bg-*, btn-*, alert-*, badge) y variables heredadas apuntando a los tokens.
- Fondo claro del login en todas las pantallas. Menú lateral claro con el logo oficial de WIN.
- Encabezados, indicadores (KPI), cabeceras de tabla, modales y cabeceras de checklist pasan de oscuro a claro con acentos naranja.
- Componente común `sgs-kpi` para los indicadores del Dashboard, la Línea de tiempo y Control de observaciones.
- Unos 200 colores fijos de las pantallas reemplazados por tokens.
- Botones "Filtrar" en naranja en todas las pantallas; pestañas de Observaciones con un solo estilo.
- Cabecera del perfil (Mi información) en naranja WIN.
- Documentación: `01_DOCUMENTACION/03_ARQUITECTURA/GUIA_VISUAL.md`.

### Corregido
- Observaciones no abría (`SGS-OBS`): la página buscaba `observation_records.php` en una ruta antigua.
- El aviso flotante vacío de Supervisiones se veía siempre como una pastilla negra (heredado: la animación de entrada forzaba opacidad 1).
- El panel "Vista provisional" guardaba una posición al redimensionar la ventana y quedaba encima de los filtros.
- El ícono de la campana de notificaciones era invisible.
- Las columnas de la tabla de Observaciones no ocupaban todo el ancho.
- Las transiciones de página omitidas se registraban como errores en `08_LOGS/frontend`.

### Pruebas
- `smoke_pages.php` ahora incluye Observaciones.

## [0.1.2] — 2026-10-04

### Cambiado
- Login más compacto y ajustable (tamaños fluidos según el ancho y alto de la pantalla) con sombras en la tarjeta, los campos y el botón.

## [0.1.1] — 2026-10-04

### Cambiado
- Login con fondo claro, Bootstrap 5 y usuario, contraseña y captcha en una sola pantalla.
- Logo original de WIN (copiado del sistema de origen) en el login y en el menú lateral.
- Sin sesión, la API responde 401 en JSON en lugar de redirigir a una ruta inexistente.

### Añadido
- `07_SCRIPTS/crear_usuario_prueba.php`: crea, renueva o elimina un usuario de prueba. Las credenciales quedan en `09_CONFIG/usuario_prueba.local.txt`.

## [0.1.0] — 2026-10-04

Primera versión. Fase 1: el módulo de supervisión se trae del sistema de origen sin cambiar sus reglas de negocio.

### Añadido
- Estructura de carpetas según la *Guía de estructura y nomenclatura* (01_DOCUMENTACION … 09_CONFIG).
- Login en dos pasos (usuario → contraseña + captcha) con el diseño WIN.
- Captcha generado en el servidor (SVG dibujado con trazos, un solo uso, caduca a los 5 minutos).
- Registro de errores por canal en `08_LOGS/` (backend, frontend, database, errores), con Request ID, usuario, módulo y endpoint.
- Código de seguimiento visible para el usuario: `SGS-<MÓDULO>-<ID>`.
- Errores del navegador guardados en `08_LOGS/frontend` (`api/error_tickets.php`).
- Capa visual `sgs-theme.css`: tipografías Nunito/Montserrat (equivalentes libres de MADE Tommy Soft y Panton), naranja #FF5A0A y radios de 10, 20 y 30 px.
- Menú lateral y barra superior nuevos, solo con las secciones de supervisión.
- Carga de variables desde `.env`.
- Documentación: mapa del sistema, trazabilidad, diccionario de datos, endpoints e instalación.
- Prueba de humo `05_TEST/frontend/smoke_pages.php`.

### Cambiado
- Sesión propia `SGS_SESSID`, separada de la del sistema de origen.
- Archivos compartidos (`uploads/`) leídos desde el sistema de origen.
- `api/asistencia.php` solo responde `timeline_diaria` y `list_filters`.

### Seguridad
- Se eliminó la creación automática de la BD (`setup.sql`) y las migraciones por petición.
- El login ya no indica si falló el usuario o la contraseña.
- `.htaccess` bloquea todas las carpetas internas, los archivos ocultos y la documentación.
