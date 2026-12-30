# Guía visual de SGS — sistema de diseño v1.0 (2026-10-07)

Identidad: **profesional, sencilla y moderna**. Fondo neutro cálido, tarjetas blancas, acento naranja WIN solo para acciones y lo activo, menú lateral en dos niveles: barra naranja con logo blanco y panel blanco con las pantallas.

- Estilos: `03_FRONTEND/src/assets/css/sgs-theme.css`, la única hoja del sistema desde v0.7.2. Partes A y B: capas heredadas, no se agregan reglas ahí. Parte C: sistema de diseño (sección 1 = tokens, secciones 17 a 20 = componentes v1.0).
- Regresión visual: `05_TEST/frontend/visual_snapshot.js` (comparar el estilo final de cada elemento antes y después de reorganizar CSS).
- Guía en vivo: `index.php?page=guia_estilo` (administrador). Muestra colores, tipografía y componentes con las clases reales.
- Reglas para crear pantallas: skill del proyecto `.claude/skills/sgs-diseno/SKILL.md`.
- Revisor automático: `php 05_TEST/frontend/design_lint.php`.

## Paleta (tokens)

| Token | Valor | Uso |
|---|---|---|
| `--sgs-orange` | `#FF5A0A` | Botón principal, ítem activo, foco |
| `--sgs-orange-dark` | `#D8450B` | Hover, enlaces, texto naranja |
| `--sgs-orange-soft` | `#FFEFE6` | Fondo de ícono o insignia de marca |
| `--sgs-ink` | `#141414` | Títulos y cifras |
| `--sgs-brown` | `#301D19` | Texto de lectura |
| `--sgs-muted` | `#6B6D70` | Texto secundario, etiquetas |
| `--sgs-surface` / `--sgs-surface-alt` | `#FFFFFF` / `#FAF9F7` | Tarjetas / encabezados de tabla y zonas suaves |
| `--sgs-border` | `#EDE4DE` | Bordes |
| `--sgs-bg` | `#F6F4F2` | Fondo de la aplicación |
| `--sgs-success` | `#12A150` | Correcto, activo, a tiempo |
| `--sgs-warning` | `#FFC200` | En plazo, atención (texto con `--sgs-warning-dark`) |
| `--sgs-danger` | `#E03131` | Vencido, bloqueado, error, eliminar |
| `--sgs-info` | `#4A4D52` | Neutro / informativo |

Bootstrap está alineado a esta paleta: `btn-*`, `badge bg-*`, `alert-*` y `text-*` ya usan estos colores.

## Tipografía
- **Texto:** Nunito (`--sgs-font`), 15 px. Alternativa libre a MADE Tommy Soft.
- **Títulos y cifras:** desde 2026-10-15 la misma letra, Nunito (peso 700; nunca 800/900). Montserrat se eliminó porque se veía tosca. Detalle en la skill `sgs-diseno` v2.0, sección Tipografía.
- **Estilo de oración** en títulos, botones y etiquetas ("Matriz mensual de supervisiones"). Solo las etiquetas de indicadores y los encabezados de tabla van en mayúsculas pequeñas.

## Componentes

| Componente | Cómo se escribe | Aspecto |
|---|---|---|
| Título de pantalla | `title` en `index.php` (barra superior) | Uno solo por pantalla, estilo de oración |
| Acciones de pantalla | `.sgs-page-actions` | Fila alineada a la derecha |
| Contador | `.sgs-counter` | Píldora blanca neutra (informativa, no es botón) |
| Indicador (KPI) | `.sgs-kpi` + `.sgs-kpi-label` + `.sgs-kpi-value` (+ `.sgs-kpi-icon` opcional) | Tarjeta neutra; `sgs-kpi--success/warning/danger/info` agrega un punto de estado solo si el dato lo tiene |
| Botón principal | `.btn-win` | Naranja (uno por zona) |
| Botón secundario | `.btn-outline-secondary` | Blanco con borde |
| Botón de peligro | `.btn-outline-danger` | Borde rojo |
| Insignia de estado | `badge bg-success / bg-warning / bg-danger / bg-secondary` | Fondo suave y texto del mismo tono |
| Insignia de rol | `badge bg-primary` (Supervisor) · `bg-dark` (Administrador) | Suave |
| Leyenda de gráfico | contenedor `.sgs-legend` | Insignias sólidas, del color del elemento |
| Tabla | `.table.table-hover` | Encabezado neutro en mayúsculas pequeñas; hover gris muy claro |
| Modal | `.modal` | Encabezado blanco con línea naranja de 2 px; el visor de fotos sigue oscuro |
| Menú lateral (2026-12-30, dos niveles) | `layouts/sidebar.php` → `$menuGroups` · `sgs-menu.js` · sección 89 | Barra naranja de 88 px con las secciones (ícono y nombre; la actual en blanco); panel blanco de 236 px con las pantallas de la sección (la actual en naranja suave). Con el mouse, pasar por una sección la muestra y un clic deja el panel fijo con ella (se recuerda). Fijo desde 1200 px; «Ocultar panel» lo deja solo con la barra (se recuerda). En celular, barra y panel en el menú deslizable |
| Barra superior (2026-12-30) | `layouts/topbar.php` · `sgs-menu.js` · sección 90 | Título de la pantalla a la izquierda; a la derecha el buscador de pantallas (Ctrl+K; en celular, lupa), Phoenix, la fecha (desde 1400 px), la campana y la cuenta (foto con flecha: Mi información, Instalar app —descarga la app Android— y Cerrar sesión). La app Android no muestra el buscador ni la cuenta |
| Barra de Supervisiones (2026-12-30) | `pages/supervision_lista.php` · sección 91 | Arriba, el contador a la izquierda y las acciones de la pantalla a la derecha; en la tarjeta, los estados y debajo los filtros en columnas iguales (`.sgs-filtros--rejilla`, hasta 4; 2 en celular) con «Limpiar» a la derecha de la última fila (`.sgs-filtros-fila`). «Buscar» es una sola caja: qué se busca + el código (`.sgs-filtro-buscar`). Modelo para ordenar las demás pantallas |
| Desplegable largo (2026-12-29) | cualquier `select` con 10 opciones o más (`sgs-opciones.js`); sin buscador: `data-sin-buscar` | Lista con buscador, sin tildes ni mayúsculas |
| Filtro de varias opciones | `select.form-select[multiple][data-sgs-multiple][data-plural]` | Desplegable con casillas; sin marcar = «Todos» |
| Caso VT en atención | `badge sgs-badge-caso`, bloque `.sgs-gantt-blk.is-caso` (tokens `--sgs-caso*`) | Morado suave con ícono de casa |

## Reglas
1. Nunca escribir `#hex` ni `style="..."` nuevos en una pantalla: usar `var(--sgs-*)` y clases.
2. El color comunica el estado, no decora: verde = bien, amarillo = en plazo, rojo = vencido o error.
3. Solo Bootstrap Icons. Prohibidos los emojis.
4. Sin dato: "—". Opciones vacías: "Todos los…" o "Seleccione…", nunca "-- … --".
5. No reescribir textos que son datos (estados guardados, `<option>` sin `value`).
6. Antes de publicar: `design_lint.php`, `smoke_pages.php`, `check_inline_js.php` y revisión a 1366 px y 375 px.
7. Los filtros se aplican solos al elegir o al dejar de escribir: no se agrega un botón «Filtrar» ni «Aplicar».
