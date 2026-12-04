<?php
// 02_BACKEND/src/services/WinboService.php - Lectura de órdenes de Winbo para "Órdenes cercanas" (2026-11-08).
// Sesión (2026-11-21): solo la que inicia el programa «Vínculo Wincore» de la laptop (config/phoenix_sesion.php), hasta las 23:59.
// El servidor no guarda la contraseña: si Phoenix cierra la sesión, se borra y el programa vuelve a entrar solo en unos minutos.
// Liviano: cada visita lee una sola página de Winbo y el resultado se guarda 2 minutos para todos los usuarios.
// Grupos (2026-11-10): elegir empresa en Winbo no filtra la grilla (las tres empresas devuelven las mismas órdenes), así que
// el grupo de cada usuario se aplica aquí con las columnas Provincia y Tipo trabajo de cada orden.
require_once __DIR__ . '/../config/phoenix_sesion.php';

class WinboService {
    private const BASE = 'https://winbo-phx.azurewebsites.net';
    private const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36';
    private const URL_GRILLA = '/Paginas/OrdenTrabajo/grilla.aspx?to=1&nombre=Ordenes+de+Trabajo&id=5&icono=&edit=S';
    private const PATRONES_ID = ['/abrirModal5_Formu\s*\(\s*[\'"]?\s*(\d+)/', '/abrirModal5\s*\(\s*[\'"]?\s*(\d+)/', '/resultadoSeleccciona5\s*\(\s*[\'"]?\s*(\d+)/'];
    private const SEGUNDOS_WINBO = 25;
    private const SEGUNDOS_CACHE = 120;
    /** Grupos: GP = provincia (instalaciones y visitas técnicas) · SGI = Lima instalaciones · SGA = Lima visitas técnicas. */
    public const GRUPOS = ['GP', 'SGI', 'SGA'];
    private const PROVINCIAS_LIMA = ['lima', 'callao'];

    private string $dir, $cookie, $cols;
    public const SIN_SESION = 'Phoenix no está conectado. Se conecta solo con el programa «Vínculo Wincore» de la laptop (de 05:55 a 21:00).';
    private const SESION_CERRADA = 'Phoenix cerró la sesión. El programa de la laptop la vuelve a conectar sola en unos minutos.';

    public function __construct() {
        $this->dir = BASE_PATH . '/08_LOGS/runtime/winbo';
        if (!is_dir($this->dir)) @mkdir($this->dir, 0775, true);
        $this->cols = $this->dir . '/columnas.json';
        $this->cookie = sgsPhoenixSesionCookie();
    }

    /**
     * El programa de la laptop (api/puertos_agente.php → phoenix_iniciar) entra a Phoenix con el usuario y la contraseña guardados
     * cifrados en la laptop; aquí se guardan solo las cookies, hasta las 23:59:59. Empresa y área: las del .env si están; si no, GESTIÓN PROVINCIA
     * y la primera área. Devuelve la hora de vencimiento.
     */
    public static function iniciarSesionAqui(string $usuario, #[\SensitiveParameter] string $clave, int $usuarioId): int {
        sgsPhoenixSesionCerrar();
        $s = new self();
        try {
            $s->entrar($usuario, $clave, getenv('WINBO_EMPRESA') ?: 'GESTIÓN PROVINCIA', (string)getenv('WINBO_AREA'));
        } catch (Throwable $e) {
            @unlink($s->cookie);
            throw $e;
        }
        return sgsPhoenixSesionGuardar($usuario, $usuarioId);
    }

    /**
     * Grupos que puede consultar un usuario (2026-11-10). Provincia (Piura, Lambayeque, La Libertad, Áncash, Junín, Cusco,
     * Arequipa) → GP (Gestión provincia: instalaciones y visitas técnicas). Lima → SGI (instalaciones) o SGA (visitas técnicas)
     * según su área de trabajo; si tiene las dos, elige en la ventana. Administración elige entre los tres.
     */
    public static function gruposDe(array $u): array {
        if (in_array($u['rol'] ?? '', [Auth::ROLE_ADMINISTRADOR, Auth::ROLE_GERENTE, Auth::ROLE_COORDINADOR], true)) return self::GRUPOS;
        // 2026-11-26 (pedido del usuario): un solo grupo según a dónde pertenece. Provincia → GP. Lima (con Callao y Norte Chico)
        // → por su área: Instalaciones = SGI, VT = SGA; solo si su área tiene las dos (o no tiene), ve ambas.
        if (sgsGrupoMeta((int)($u['id'] ?? 0)) !== 'Lima') return ['GP'];
        $area = mb_strtolower((string)sgsUserArea((int)$u['id']), 'UTF-8');
        $instalaciones = str_contains($area, 'instal');
        $vt = (bool)preg_match('/\bvt\b|visita|aver/u', $area);
        if ($instalaciones && !$vt) return ['SGI'];
        if ($vt && !$instalaciones) return ['SGA'];
        return ['SGI', 'SGA'];
    }

    /** ¿Hay sesión de Phoenix para leer? (la inicia el programa de la laptop). */
    public static function conectado(): bool {
        return sgsPhoenixSesion()['activa'];
    }

    /**
     * Señal de vida (2026-11-20, pedido del usuario: "la sesión de Phoenix se cierra sola al rato"): Phoenix cierra la sesión que no
     * se usa. Cada 10 min (sgsMantenerPhoenix en config/runtime.php, que despierta el programa de la laptop) se abre su página principal
     * con la sesión iniciada en el SGS y se guarda la llave renovada. Si Phoenix ya la había cerrado (lleva al ingreso), se borra
     * para que el indicador diga "sin conexión" y el programa vuelva a entrar.
     */
    public static function mantenerViva(): void {
        if (!self::conectado()) return;
        if (self::sesionAquiViva() === false) { sgsPhoenixSesionCerrar(); win_log_error('phoenix_sesion', 'Phoenix cerró la sesión iniciada en el SGS (señal de vida)'); }
    }

    /**
     * ¿Sigue abierta en Phoenix la sesión del SGS? Abre su página principal (y guarda la llave renovada): true = abierta,
     * false = Phoenix lleva al ingreso (cerrada de verdad), null = Phoenix no respondió (no se sabe: no se borra nada).
     * 2026-11-20: antes, una sola respuesta vacía o lenta de Phoenix bastaba para dar la sesión por cerrada y borrarla.
     */
    private static function sesionAquiViva(): ?bool {
        $cookie = sgsPhoenixSesionCookie();
        if (!is_file($cookie)) return false;
        $ch = curl_init(self::BASE . '/default.aspx');
        curl_setopt_array($ch, sgsCurlCa() + [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_USERAGENT => self::UA, CURLOPT_COOKIEFILE => $cookie, CURLOPT_COOKIEJAR => $cookie,
            CURLOPT_HTTPHEADER => ['Referer: ' . self::BASE . '/default.aspx']]);
        $r = curl_exec($ch);
        $codigo = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $final = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        unset($ch);
        if ($r === false || $codigo >= 500 || $codigo === 0) return null;
        // Sin sesión, Phoenix responde 200 con un script que manda al ingreso (window.top.location='…/login.aspx').
        if (stripos($final, 'login.aspx') !== false || preg_match('/location\s*=\s*["\'][^"\']*login\.aspx/i', (string)$r)) return false;
        return true;
    }

    /** Cookies de la sesión para leer (Inicio de órdenes). $renovar: Phoenix no respondió bien; se confirma si la sesión sigue. */
    public static function cookieLectura(bool $renovar = false): string {
        if (!self::conectado()) throw new RuntimeException(self::SIN_SESION);
        $s = new self();
        if ($renovar || !is_file($s->cookie)) $s->conectar();
        return $s->cookie;
    }

    /**
     * Fecha de hoy en Perú (UTC-5), leída de la cabecera Date de un sitio de internet; null si no hay conexión.
     * 2026-11-10 (sistema liviano): la hora de internet se guarda 10 minutos para todos; mientras tanto se le suma el tiempo
     * pasado, así que la fecha cambia bien a medianoche aunque venga de lo guardado.
     */
    public static function fechaInternet(): ?string {
        $archivo = BASE_PATH . '/08_LOGS/runtime/winbo/fecha.json';
        $guardada = json_decode((string)@file_get_contents($archivo), true);
        if (is_array($guardada) && time() - (int)$guardada['local'] < 600) return gmdate('d/m/Y', (int)$guardada['internet'] + time() - (int)$guardada['local'] - 5 * 3600);
        foreach (['https://www.google.com', 'https://www.cloudflare.com'] as $url) {
            $ch = curl_init($url);
            curl_setopt_array($ch, sgsCurlCa() + [CURLOPT_NOBODY => true, CURLOPT_HEADER => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 4, CURLOPT_CONNECTTIMEOUT => 3]);
            $r = curl_exec($ch);
            curl_close($ch);
            if ($r && preg_match('/^date:\s*(.+)$/mi', (string)$r, $m) && ($t = strtotime(trim($m[1])))) {
                if (is_dir(dirname($archivo)) || @mkdir(dirname($archivo), 0775, true)) @file_put_contents($archivo, json_encode(['internet' => $t, 'local' => time()]), LOCK_EX);
                return gmdate('d/m/Y', $t - 5 * 3600);
            }
        }
        return null;
    }


    // ── Página de órdenes con caché compartida ──────────────
    /** Primera página del día, solo con las órdenes del grupo: total, páginas y puntos. */
    public function inicio(string $estadoNombre, string $fecha, string $grupo): array {
        $p = $this->conCache($this->clave($estadoNombre, $fecha, 1), function () use ($estadoNombre, $fecha) {
            $codigo = $this->codigoEstado($estadoNombre);
            $p = $this->leerPagina($codigo, $fecha, 1);
            foreach (glob($this->dir . '/orden_*.json') ?: [] as $viejo) if (time() - (int)@filemtime($viejo) > 3600) @unlink($viejo);
            foreach (glob($this->dir . '/tiempos-*.log') ?: [] as $viejo) if (time() - (int)@filemtime($viejo) > 7 * 86400) @unlink($viejo);
            return ['fecha' => $fecha, 'codigo' => $codigo, 'total' => $p['total'], 'paginas' => (int)ceil($p['total'] / max($p['filas'], 1)), 'puntos' => $p['puntos']];
        });
        return ['puntos' => self::delGrupo($p['puntos'], $grupo)] + $p;
    }

    /** Una página siguiente (solo existe si antes se abrió la primera de ese día), con las órdenes del grupo. */
    public function pagina(string $estadoNombre, string $fecha, int $n, string $grupo): array {
        $base = json_decode((string)@file_get_contents($this->ruta($this->clave($estadoNombre, $fecha, 1))), true);
        if (!is_array($base) || $n < 2 || $n > (int)$base['paginas']) throw new InvalidArgumentException('Vuelve a escanear las órdenes.');
        $p = $this->conCache($this->clave($estadoNombre, $fecha, $n), fn() => ['puntos' => $this->leerPagina((string)$base['codigo'], $fecha, $n)['puntos']]);
        return ['puntos' => self::delGrupo($p['puntos'], $grupo)];
    }

    // ── Ubicación de la casa: foto de la fachada (2026-11-20, pedido del usuario) ──────────────────────────────────────────
    // Para cada orden se busca su tarea de foto de la casa ("FACHADA DEL DOMICILIO" en instalaciones, "FOTO DOMICILIO" en
    // visitas técnicas) y se toman SOLO las coordenadas del botón "Ver Mapa" de su primera foto (dónde se tomó). Si la orden no
    // tiene esa tarea o aún no tiene foto, se usan las coordenadas de la orden (las de la grilla, como antes).
    // Camino en Phoenix (3 pasos, varias órdenes a la vez): CargarVisitasGrilla → CargarVisitasTareasGrilla (su campo "map" trae
    // cada tarea con su id) → ConsultarTareaDeta (abrirModalUbicacionFoto5_Formu("lat","lon")). Pesa (~1,7 MB por orden: las
    // tareas traen sus fotos), así que se piden pocas a la vez, solo las que se muestran, y se guardan todo el día para todos
    // (las que aún no tienen foto se vuelven a buscar a los 30 min).
    public const CASAS_POR_PEDIDO = 6;

    // ── Cuadrillas técnicas (2026-11-30, pedido del usuario): Configuración → Cuadrillas técnicas de Phoenix ─────────────────
    /** Empresas de Phoenix que se pueden actualizar: id => nombre. */
    public const EMPRESAS_CUADRILLAS = [34 => 'Gestión provincia', 22 => 'WI-NET TELECOM SGI (Lima)', 2 => 'WI-NET TELECOM SGA (Lima)', 35 => 'Postventa (Lima)'];
    /** Ciudad del sector operativo («TRUJILLO - NORTE 1») → provincia del sistema. Chiclayo y Lambayeque son la misma zona. */
    private const CIUDAD_PROVINCIA = ['LAMBAYEQUE' => 'CHICLAYO'];

    /**
     * Una página (30) de cuadrillas ACTIVAS de esa empresa: ['total' => n (solo en la 1), 'filas' => [['nombre', 'partner',
     * 'provincia', 'estado', 'refrigerio'], …]]. La provincia sale de la ciudad más repetida en sus sectores operativos.
     */
    public function cuadrillas(int $empresa, int $pagina): array {
        if (!isset(self::EMPRESAS_CUADRILLAS[$empresa])) throw new InvalidArgumentException('Empresa no válida.');
        if (!is_file($this->cookie)) $this->conectar();
        $pasos = $pagina === 1 ? [['ruta' => '/Paginas/Cuadrillas/grilla.aspx?tc=1&id=12&edit=S', 'json' => null]] : [];
        $pasos[] = ['ruta' => '/Paginas/Cuadrillas/Grilla.aspx/cargarGrilla', 'json' => ['Nombre' => '', 'tipoCuadri' => 1, 'sectorOpeId' => null,
            'tipoProducId' => null, 'dia' => '0', 'CodigoPersonalizado' => '', 'CodiEsta' => '1', 'Empresa' => (string)$empresa, 'Pais' => null,
            'pagiActu' => max(1, $pagina), 'idPage' => 12, 'enRefrigerio' => '0', 'CodiTiposCosto' => '']];
        $textos = $this->pedir($pasos);
        $d = self::decodificar((string)end($textos));
        if (empty($d['html']) && $pagina === 1 && (string)($d['registros'] ?? '') !== '0') $this->conectar(); // la sesión pudo caer
        $filas = [];
        foreach (self::tablaPrincipal((string)($d['html'] ?? '')) ?? [] as $f) {
            $c = $f['celdas'];
            if (!empty($f['th']) || count($c) < 19) continue;
            // Columnas: 1 nombre (con el círculo «P1» delante), 4 proveedor, 14 estado, 15 personalizado (nombre limpio), 17 en refrigerio, 18 sectores.
            $nombre = trim($c[15] ?? '') !== '' ? trim($c[15]) : trim(preg_replace('/^[A-Z]\d+(?=[A-Z]\s*\d)/u', '', (string)$c[1]));
            $ciudades = [];
            foreach (array_filter(array_map('trim', explode(',', (string)($c[18] ?? '')))) as $s) {
                $ciudad = mb_strtoupper(trim(preg_replace('/\s*-.*$|\s+(NORTE|SUR|ESTE|OESTE|CENTRO)\s*\d*$/iu', '', $s)), 'UTF-8');
                if ($ciudad !== '') $ciudades[self::CIUDAD_PROVINCIA[$ciudad] ?? $ciudad] = ($ciudades[self::CIUDAD_PROVINCIA[$ciudad] ?? $ciudad] ?? 0) + 1;
            }
            arsort($ciudades);
            $filas[] = ['nombre' => $nombre, 'partner' => trim((string)($c[4] ?? '')), 'provincia' => (string)(array_key_first($ciudades) ?? ''),
                'estado' => trim((string)($c[14] ?? '')), 'refrigerio' => trim((string)($c[17] ?? ''))];
        }
        return ['total' => (int)($d['registros'] ?? 0), 'filas' => $filas];
    }
    public const TAREA_CASA ='/FACHADA|FOTO\s+(DEL\s+)?DOMICILIO/i';
    private const CASA_REINTENTO = 1800;

    /**
     * Una orden por su número (columna «Nº» de Phoenix; 2026-11-26, ventana de Nueva supervisión). Solo por OrdenId, sin fecha
     * ni estado. Devuelve ticket (Código de seguimiento) y pedido (Código de seguimiento cliente), o null si no existe.
     */
    public function buscarOrden(string $numero): ?array {
        $id = ltrim((string)preg_replace('/\D/', '', $numero), '0');
        if ($id === '' || strlen($id) > 10) return null;
        if (!is_file($this->cookie)) $this->conectar();
        $p = $this->consulta('', '', 1, ['OrdenId' => $id, 'fechaVisiDesde' => '', 'fechaVisiHasta' => '']);
        if (empty($p['html']) && (string)($p['registros'] ?? '') !== '0') $this->conectar(); // sin respuesta: la sesión pudo caer (lo confirma y avisa)
        $tabla = self::tablaPrincipal((string)($p['html'] ?? '')) ?? [];
        if (count($tabla) < 2 || !$tabla[0]['th']) return null;
        $cab = array_map([self::class, 'norm'], $tabla[0]['celdas']);
        foreach (array_slice($tabla, 1) as $f) {
            if ((string)$f['id'] !== $id) continue;
            $v = static function (string $nombre) use ($cab, $f): string { $i = array_search($nombre, $cab, true); return $i === false ? '' : trim((string)($f['celdas'][$i] ?? '')); };
            return ['numero' => $id, 'ticket' => $v('codigo de seguimiento'), 'pedido' => $v('codigo de seguimiento cliente'),
                'direccion' => trim(explode('||', $v('direccion'))[0]), 'estado' => $v('estado ot'), 'cuadrilla' => $v('cuadrilla')];
        }
        return null;
    }

    /**
     * Último cambio de estado de cada orden (2026-11-26, Órdenes cercanas): ['id' => ['estado' => 'Iniciada', 'desde' =>
     * 'dd/mm/aaaa hh:mm:ss']]. Lee el historial de estados de Phoenix (el mismo del bot) solo de esas pocas órdenes.
     */
    public function ultimosEstados(array $ids): array {
        $ids = array_slice(array_values(array_unique(array_filter(array_map('strval', $ids), static fn($i) => preg_match('/^\d{5,10}$/', $i)))), 0, self::CASAS_POR_PEDIDO);
        if (!$ids || !self::conectado()) return [];
        $res = [];
        $pets = array_map(static fn($id) => ['/Paginas/OrdenTrabajo/Formulario.aspx/CargarHistoEstaGrilla', ['OrdenId' => $id, 'IdPage' => '_Formu']], $ids);
        foreach ($this->multi($pets, self::BASE . '/Paginas/OrdenTrabajo/grilla.aspx') as $i => $t) {
            if ($t === false) continue;
            // Phoenix lo muestra del más nuevo al más viejo: la primera fila con fecha es el último cambio.
            foreach (self::tablaPrincipal((string)(self::decodificar((string)$t)['html'] ?? '')) ?? [] as $fila) {
                $c = $fila['celdas'];
                $at = count($c) >= 2 ? self::fechaHistorial(trim($c[0])) : null;
                if ($at) { $res[$ids[$i]] = ['estado' => trim($c[1]), 'desde' => $at]; break; }
            }
        }
        return $res;
    }

    /** '11/19/2026 8:03:05 AM' o '19/11/2026 08:03:05' → '19/11/2026 08:03:05'. */
    public static function fechaHistorial(string $s): ?string {
        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4}) (\d{1,2}):(\d{1,2}):(\d{1,2}) ?([AP])\.? ?M\.?$/i', $s, $m)) {
            $h = (int)$m[4] % 12 + (strtoupper($m[7]) === 'P' ? 12 : 0);
            if ((int)$m[4] < 1 || (int)$m[4] > 12) return null;
            return sprintf('%02d/%02d/%04d %02d:%02d:%02d', $m[2], $m[1], $m[3], $h, $m[5], $m[6]);
        }
        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4}) (\d{1,2}):(\d{1,2}):(\d{1,2})$/', $s, $m))
            return sprintf('%02d/%02d/%04d %02d:%02d:%02d', $m[1], $m[2], $m[3], $m[4], $m[5], $m[6]);
        return null;
    }

    /** Coordenadas de la foto de la fachada de cada orden: [id => ['lat' => …, 'lon' => …] o null (usar las de la orden)]. */
    public function casas(array $ids): array {
        $ids = array_slice(array_values(array_unique(array_filter(array_map('strval', $ids), static fn($i) => preg_match('/^\d{5,10}$/', $i)))), 0, self::CASAS_POR_PEDIDO);
        $archivo = $this->dir . '/casas_' . date('Ymd') . '.json';
        $guardadas = json_decode((string)@file_get_contents($archivo), true) ?: [];
        $res = []; $buscar = [];
        foreach ($ids as $id) {
            $g = $guardadas[$id] ?? null;
            if (isset($g['lat'])) $res[$id] = ['lat' => $g['lat'], 'lon' => $g['lon']];
            elseif ($g && time() - (int)$g['sin'] < self::CASA_REINTENTO) $res[$id] = null;
            else $buscar[] = $id;
        }
        if (!$buscar || !self::conectado()) return $res + array_fill_keys($buscar, null);
        $ref = self::BASE . '/Paginas/OrdenTrabajo/grilla.aspx';
        $form = '/Paginas/OrdenTrabajo/Formulario.aspx/';
        // 1) Visitas de cada orden
        $visitas = []; $respondio = [];   // solo se anota "sin foto" de las que Phoenix sí respondió (si la sesión cayó, se reintenta)
        foreach ($this->multi(array_map(static fn($id) => [$form . 'CargarVisitasGrilla', ['OrdenId' => $id, 'IdPage' => '5_Formu', 'pagiActu' => 1]], $buscar), $ref) as $i => $t) {
            $d = self::decodificar($t);
            if (array_key_exists('html', $d)) $respondio[$buscar[$i]] = true;
            preg_match_all('/seleccionarVisita5_Formu\(\s*(?:&quot;|["\'])\s*(\d+)/', html_entity_decode((string)($d['html'] ?? '')), $m);
            foreach (array_unique($m[1]) as $v) $visitas[] = [$buscar[$i], $v];
        }
        // 2) Tareas de cada visita: la de la casa (la de la visita más reciente gana)
        $tarea = [];
        foreach ($this->multi(array_map(static fn($x) => [$form . 'CargarVisitasTareasGrilla', ['OrdeVisiId' => $x[1], 'IdPage' => '5_Formu', 'EsSeguimiento' => '', 'EsCliente' => '']], $visitas), $ref) as $i => $t) {
            $mapa = json_decode((string)(self::decodificar($t)['map'] ?? ''), true);
            foreach (is_array($mapa) ? $mapa : [] as $tt) {
                if (preg_match(self::TAREA_CASA, (string)($tt['tarea'] ?? '')) && preg_match('/^\d+$/', (string)($tt['id'] ?? ''))) $tarea[$visitas[$i][0]] = (string)$tt['id'];
            }
        }
        // 3) Detalle de esa tarea: coordenadas de "Ver Mapa" de su primera foto
        $conTarea = array_keys($tarea);
        $hallado = [];
        foreach ($this->multi(array_map(static fn($id) => [$form . 'ConsultarTareaDeta', ['OrdeTrabaTareId' => (int)$tarea[$id], 'TipoHora' => '0', 'Index' => 0, 'IdPage' => '5_Formu', 'EsSeguimiento' => '', 'EsCliente' => '']], $conTarea), $ref) as $i => $t) {
            $h = html_entity_decode((string)(self::decodificar($t)['html'] ?? ''));
            if (preg_match('/abrirModalUbicacionFoto5_Formu\(\s*\\\\?["\']\s*(-?\d{1,3}\.\d+)\s*\\\\?["\']\s*,\s*\\\\?["\']\s*(-?\d{1,3}\.\d+)/', $h, $m)
                && abs((float)$m[1]) > 0.0001 && abs((float)$m[2]) > 0.0001 && abs((float)$m[1]) <= 90 && abs((float)$m[2]) <= 180) {
                $hallado[$conTarea[$i]] = ['lat' => (float)$m[1], 'lon' => (float)$m[2]];
            }
        }
        // Se guardan para todos (con candado: varios supervisores pueden pedir a la vez)
        $f = fopen($archivo, 'c+');
        if ($f && flock($f, LOCK_EX)) {
            $actual = json_decode((string)stream_get_contents($f), true) ?: [];
            foreach ($buscar as $id) if (isset($hallado[$id]) || isset($respondio[$id])) $actual[$id] = $hallado[$id] ?? ['sin' => time()];
            ftruncate($f, 0); rewind($f); fwrite($f, json_encode($actual)); fflush($f); flock($f, LOCK_UN);
        }
        if ($f) fclose($f);
        foreach (glob($this->dir . '/casas_*.json') ?: [] as $viejo) if ($viejo !== $archivo) @unlink($viejo);
        foreach ($buscar as $id) $res[$id] = $hallado[$id] ?? null;
        return $res;
    }

    /** Varias consultas POST a Phoenix a la vez (cada una: [ruta, json]) con las cookies de la sesión. Texto de cada una ('' si falló). */
    private function multi(array $pets, string $referer): array {
        if (!$pets) return [];
        $mh = curl_multi_init(); $hs = [];
        foreach ($pets as $i => [$ruta, $json]) {
            $ch = curl_init(self::BASE . $ruta);
            curl_setopt_array($ch, sgsCurlCa() + [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($json),
                CURLOPT_TIMEOUT => self::SEGUNDOS_WINBO, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_USERAGENT => self::UA, CURLOPT_COOKIEFILE => $this->cookie, CURLOPT_COOKIEJAR => $this->cookie,
                CURLOPT_ENCODING => '', CURLOPT_HTTPHEADER => ['Referer: ' . $referer, 'Origin: ' . self::BASE, 'Content-Type: application/json; charset=UTF-8',
                    'X-Requested-With: XMLHttpRequest', 'Accept: application/json, text/javascript, */*; q=0.01']]);
            curl_multi_add_handle($mh, $ch); $hs[$i] = $ch;
        }
        do { $st = curl_multi_exec($mh, $activos); if ($activos) curl_multi_select($mh, 1.0); } while ($activos && $st === CURLM_OK);
        $res = [];
        foreach ($hs as $i => $ch) { $res[$i] = (string)curl_multi_getcontent($ch); curl_multi_remove_handle($mh, $ch); curl_close($ch); }
        curl_multi_close($mh);
        return $res;
    }

    /** GP = fuera de Lima · SGI = Lima e instalación · SGA = Lima y visita técnica (todo lo que no es instalación). */
    private static function delGrupo(array $puntos, string $grupo): array {
        if (!in_array($grupo, self::GRUPOS, true)) throw new InvalidArgumentException('Grupo no válido.');
        $quedan = array_filter($puntos, static fn($p) => $grupo === 'GP' ? !$p['lima'] : ($p['lima'] && $p['inst'] === ($grupo === 'SGI')));
        return array_values(array_map(static fn($p) => array_diff_key($p, ['lima' => 0, 'inst' => 0]), $quedan));
    }

    private function clave(string $estado, string $fecha, int $n): string {
        return 'orden_' . strtolower($estado) . '_' . str_replace('/', '', $fecha) . '_' . $n;
    }
    private function ruta(string $clave): string { return $this->dir . '/' . $clave . '.json'; }

    /** Si varios usuarios piden lo mismo a la vez, solo uno consulta a Winbo y los demás reciben ese resultado. */
    private function conCache(string $clave, callable $leer): array {
        $archivo = $this->ruta($clave);
        $fresco = static fn() => is_file($archivo) && time() - (int)filemtime($archivo) < self::SEGUNDOS_CACHE;
        if ($fresco()) return json_decode((string)file_get_contents($archivo), true);
        $candado = fopen($archivo . '.lock', 'c');
        flock($candado, LOCK_EX);
        try {
            if ($fresco()) return json_decode((string)file_get_contents($archivo), true);
            $datos = $leer();
            file_put_contents($archivo, json_encode($datos, JSON_UNESCAPED_UNICODE), LOCK_EX);
            return $datos;
        } finally {
            flock($candado, LOCK_UN); fclose($candado); @unlink($archivo . '.lock');
        }
    }

    // ── HTTP ─────────────────────────────────────────────────
    private function http(string $ruta, ?array $json, string $referer): string {
        $ch = curl_init(self::BASE . $ruta);
        $cab = ['Referer: ' . $referer];
        $op = sgsCurlCa() + [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => self::SEGUNDOS_WINBO,
               CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_USERAGENT => self::UA, CURLOPT_COOKIEFILE => $this->cookie];
        // 2026-11-20: Phoenix renueva la llave de la sesión (cookies) en cada consulta. Antes solo se guardaban al iniciar sesión y la
        // sesión caducaba sola al rato aunque se usara; ahora cada respuesta deja guardada la llave nueva.
        $op[CURLOPT_COOKIEJAR] = $this->cookie;
        if ($json !== null) {
            $op[CURLOPT_POST] = true;
            $op[CURLOPT_POSTFIELDS] = json_encode($json, JSON_UNESCAPED_UNICODE);
            array_push($cab, 'Content-Type: application/json; charset=UTF-8', 'X-Requested-With: XMLHttpRequest', 'Accept: application/json, text/javascript, */*; q=0.01', 'Origin: ' . self::BASE);
        }
        $op[CURLOPT_HTTPHEADER] = $cab;
        curl_setopt_array($ch, $op);
        $inicio = microtime(true);
        $r = curl_exec($ch);
        if ($r === false) { usleep(700000); $r = curl_exec($ch); }   // Winbo a veces corta la conexión: un reintento
        curl_close($ch);
        // Medición (2026-11-10): cuánto tarda Winbo en el hosting, para fijar su tiempo máximo con datos. Un archivo por día;
        // los de más de 7 días se borran al escanear (inicio).
        @file_put_contents($this->dir . '/tiempos-' . date('Y-m-d') . '.log', date('H:i:s') . ' ' . number_format(microtime(true) - $inicio, 2, '.', '')
            . ' ' . ($r === false ? 'FALLO' : 'ok') . ' ' . strtok($ruta, '?') . "\n", FILE_APPEND | LOCK_EX);
        if ($r === false) throw new RuntimeException('No se pudo conectar con Winbo. Inténtalo en unos minutos.');
        return (string)$r;
    }
    /** Varias peticiones seguidas a Phoenix (cada paso: ruta y json, o null si es GET). */
    private function pedir(array $pasos): array {
        return array_map(fn($p) => $this->http($p['ruta'], $p['json'], self::BASE . (str_starts_with($p['ruta'], '/Paginas/OrdenTrabajo/Grilla.aspx/') ? self::URL_GRILLA : '/default.aspx')), $pasos);
    }
    private function post(string $ruta, array $json): string {
        return $this->http($ruta, $json, self::BASE . '/default.aspx');
    }

    // Winbo responde {"d": base64(JSON con campos en base64)}.
    private static function b64($s): ?string {
        if (!is_string($s) || strlen($s) < 2 || !preg_match('/^[A-Za-z0-9+\/=\r\n]+$/', $s)) return null;
        $limpio = rtrim((string)preg_replace('/\s+/', '', $s), '=');
        $pad = (4 - strlen($limpio) % 4) % 4;
        if ($pad === 3) return null;
        $t = base64_decode($limpio . str_repeat('=', $pad), true);
        if ($t === false || !mb_check_encoding($t, 'UTF-8')) return null;
        $raros = (int)preg_match_all('/[^\P{C}\r\n\t]/u', $t);
        return ((mb_strlen($t, 'UTF-8') - $raros) / max(mb_strlen($t, 'UTF-8'), 1)) > 0.85 ? $t : null;
    }
    private static function decodificar(string $http): array {
        $e = json_decode($http, true);
        if (!is_array($e) || !array_key_exists('d', $e)) return is_array($e) ? $e : [];
        $texto = is_string($e['d']) ? $e['d'] : '';
        $i = json_decode(self::b64($texto) ?? $texto, true);
        if (!is_array($i)) return [];
        foreach ($i as $k => $v) { $s = self::b64($v); if ($s !== null) $i[$k] = $s; }
        return $i;
    }
    private static function opciones(string $html): array {
        preg_match_all('/<option\s+value=[\'"](\d+)[\'"][^>]*>([^<]+)<\/option>/i', $html, $m, PREG_SET_ORDER);
        return array_map(static fn($x) => [$x[1], trim(html_entity_decode($x[2], ENT_QUOTES, 'UTF-8'))], $m);
    }
    private static function norm(string $s): string {
        $s = strtr(mb_strtolower($s, 'UTF-8'), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        return trim((string)preg_replace('/\s+/u', ' ', $s));
    }
    private static function elegir(array $ops, string $nombre, string $que): string {
        $n = self::norm($nombre);
        foreach ($ops as [$v, $t]) if (self::norm($t) === $n) return $v;
        foreach ($ops as [$v, $t]) if (str_contains(self::norm($t), $n)) return $v;
        throw new RuntimeException("Winbo no tiene {$que} configurado para este módulo.");
    }

    // ── Sesión ───────────────────────────────────────────────
    /**
     * Phoenix no respondió como con sesión. Sin la contraseña el servidor no puede volver a entrar: se confirma con Phoenix y, si la
     * cerró de verdad, se borra (el programa de la laptop vuelve a entrar solo). Si sigue abierta o no respondió, fue algo de un
     * momento: no se borra y se reintenta luego (2026-11-20).
     */
    private function conectar(): void {
        if (!self::conectado()) throw new RuntimeException(self::SIN_SESION);
        if (self::sesionAquiViva() !== false) throw new RuntimeException('Phoenix no respondió bien esta vez. Se reintenta en unos minutos (la sesión sigue conectada).');
        sgsPhoenixSesionCerrar();
        win_log_error('phoenix_sesion', 'Phoenix cerró la sesión del SGS (confirmado al consultar)');
        throw new RuntimeException(self::SESION_CERRADA);
    }

    /** Pasos de ingreso a Phoenix. Área vacía = la primera. */
    private function entrar(string $usuario, #[\SensitiveParameter] string $clave, string $empresa, string $area): void {
        @unlink($this->cookie);
        $login = self::BASE . '/login.aspx';
        $this->http('/login.aspx', null, $login);
        $r = $this->http('/login.aspx/IniciarSesion', ['CodiUsua' => $usuario, 'Contraseña' => $clave,
            'CodiSuscrip' => getenv('WINBO_SUSCRIP') ?: 'WIN', 'Navegador' => 'Navegador Chrome version:152.0 sobre Windows', 'Query' => '', 'AutenDoblePasoCodi' => '', 'LoginInterno' => 'N'], $login);
        $clave = '';
        if ((string)(self::decodificar($r)['codigo'] ?? '') !== '99') {
            @unlink($this->cookie);
            throw new RuntimeException('Phoenix no aceptó el usuario o la contraseña.');
        }
        @chmod($this->cookie, 0600);
        $this->http('/login.aspx/VerificarTermiCondi', [], $login);
        $this->post('/default.aspx/ObtenerDatosUsua', []);
        $this->http('/default.aspx', null, self::BASE . '/default.aspx');
        $emp = self::opciones((string)(self::decodificar($this->post('/default.aspx/cargarEmpresas', ['PaisId' => 0, 'lstEmpresa' => '']))['resul'] ?? ''));
        $this->post('/default.aspx/modificarUsuarioAE', ['CodiArea' => 0, 'EmpresaId' => self::elegir($emp, $empresa, 'la empresa'), 'Tipo' => 'E']);
        $this->post('/default.aspx/cargarIdiomas', []);
        $are = self::opciones((string)(self::decodificar($this->post('/default.aspx/cargarAreas', ['DepartamentoId' => 0, 'lstAreas' => '']))['resul'] ?? ''));
        $idArea = $area === '' ? ($are[0][0] ?? null) : self::elegir($are, $area, 'el área');
        if ($idArea === null) throw new RuntimeException('Phoenix no devolvió áreas para este usuario.');
        $this->post('/default.aspx/modificarUsuarioAE', ['CodiArea' => $idArea, 'EmpresaId' => 0, 'Tipo' => 'A']);
        $this->http(self::URL_GRILLA, null, self::BASE . '/default.aspx');
    }

    // ── Lectura de Winbo ─────────────────────────────────────
    private function codigoEstado(string $nombre): string {
        if (!is_file($this->cookie)) $this->conectar();
        for ($i = 0; $i < 2; $i++) {
            $d = json_decode($this->pedir([['ruta' => '/default.aspx/CargarComboJsonX', 'json' => ['parametro' => '', 'combo' => 'EstadoOrden', 'valor' => '', 'filtro' => '', 'minFiltroChar' => 0, 'todos' => true]]])[0], true)['d'] ?? null;
            if (is_string($d)) $d = json_decode(self::b64($d) ?? $d, true);
            $ops = [];
            foreach (is_array($d) ? $d : [] as $it) if (isset($it['id'], $it['text'])) $ops[] = [(string)$it['id'], (string)$it['text']];
            if ($ops) return self::elegir($ops, $nombre, 'el estado');
            if ($i === 0) $this->conectar();             // sin opciones: la sesión cayó
        }
        throw new RuntimeException('Winbo no devolvió los estados de orden.');
    }

    private function consulta(string $estado, string $fecha, int $pagina, array $extra = []): array {
        $p = array_replace(['tipoOrden' => 1, 'tipoTraba' => '', 'estado' => $estado, 'OrdenId' => '', 'NumeDocu' => '', 'Nombre' => '', 'suscrip' => '',
              'fechaEstaDesde' => '', 'fechaEstaHasta' => '', 'fechaVisiDesde' => $fecha, 'fechaVisiHasta' => $fecha, 'fechaSoliDesde' => '', 'fechaSoliHasta' => '',
              'conexion' => '0', 'cuadrilla' => null, 'provincia' => null, 'localidad' => null, 'region' => null, 'zona' => null, 'tipoProduc' => null, 'producto' => null,
              'Empresa' => null, 'Pais' => null, 'Oportunidad' => '', 'ubi' => '', 'tipoUbi' => '', 'CodiSeguiClien' => '', 'CodiSegui' => '', 'ClienteFinal' => '', 'Link' => '',
              'EstaCapi' => '0', 'EstaConta' => '0', 'Usuasign' => '0', 'CodiTipoInpu' => '', 'Motivo' => null, 'MotivosReproId' => null, 'IdProyec' => '', 'NumeDanfe' => '', 'EstaDanfe' => '',
              'pagiActu' => $pagina, 'idPage' => 5], $extra);
        // La primera página abre antes la pantalla de la grilla (Phoenix la exige para responder)
        $pasos = $pagina === 1 ? [['ruta' => self::URL_GRILLA, 'json' => null]] : [];
        $pasos[] = ['ruta' => '/Paginas/OrdenTrabajo/Grilla.aspx/cargarGrilla', 'json' => $p];
        $textos = $this->pedir($pasos);
        return self::decodificar((string)end($textos));
    }

    private function leerPagina(string $estado, string $fecha, int $n): array {
        if (!is_file($this->cookie)) $this->conectar();
        $d = $this->consulta($estado, $fecha, $n);
        $vacia = static fn($x) => empty($x['html']) && (string)($x['registros'] ?? '') !== '0';
        if ($vacia($d)) $this->conectar();             // sin órdenes ni "0 registros": la sesión pudo caer (conectar() lo confirma y avisa)
        return $this->interpretar((string)($d['html'] ?? ''), (int)($d['registros'] ?? 0));
    }

    private function interpretar(string $html, int $total): array {
        $tabla = self::tablaPrincipal($html);
        $puntos = []; $filas = 0;
        if ($tabla) {
            if ($tabla[0]['th']) {
                $cols = self::columnas($tabla[0]['celdas']);
                array_shift($tabla);
                if ($cols['geo'] !== null) @file_put_contents($this->cols, json_encode($cols), LOCK_EX);
            } else {
                $cols = json_decode((string)@file_get_contents($this->cols), true);
            }
            if (!is_array($cols) || in_array(null, $cols, true) || count($cols) < 6) throw new RuntimeException('Winbo cambió el formato de sus órdenes.');
            foreach ($tabla as $f) {
                $c = $f['celdas'];
                if (count($c) <= $cols['geo']) continue;
                $filas++;
                $xy = self::coords($c[$cols['geo']]);
                if ($xy) $puntos[] = ['id' => $f['id'], 'tipo' => $c[$cols['tipo']] ?? '', 'cuadrilla' => $c[$cols['cuad']] ?? '',
                    'fecha' => $c[$cols['fecha']] ?? '', 'direccion' => $c[$cols['dir']] ?? '', 'lat' => $xy[0], 'lon' => $xy[1],
                    'lima' => in_array(self::norm($c[$cols['prov']] ?? ''), self::PROVINCIAS_LIMA, true),
                    'inst' => str_starts_with(self::norm($c[$cols['tipo']] ?? ''), 'instalacion')];
            }
        }
        return ['total' => $total, 'filas' => $filas, 'puntos' => $puntos];
    }

    private static function columnas(array $h): array {
        $n = array_map([self::class, 'norm'], $h);
        $buscar = static function (callable $f) use ($n) { foreach ($n as $i => $x) if ($f($x)) return $i; return null; };
        return ['cuad' => $buscar(static fn($x) => str_starts_with($x, 'cuadrilla')),
                'fecha' => $buscar(static fn($x) => str_starts_with($x, 'fecha visita')),
                'dir' => $buscar(static fn($x) => str_starts_with($x, 'direccion')),
                'geo' => $buscar(static fn($x) => str_starts_with($x, 'georeferencia') || str_starts_with($x, 'georreferencia')),
                'prov' => $buscar(static fn($x) => $x === 'provincia'),
                'tipo' => $buscar(static fn($x) => str_starts_with($x, 'tipo trabajo') || str_starts_with($x, 'tipo de trabajo'))];
    }

    private static function coords(string $t): ?array {
        if (!preg_match('/(-?\d{1,3}(?:[.,]\d+)?)\s*[,;]\s*(-?\d{1,3}(?:[.,]\d+)?)/', $t, $m)) return null;
        $lat = (float)str_replace(',', '.', $m[1]); $lon = (float)str_replace(',', '.', $m[2]);
        if (abs($lat) > 90 || abs($lon) > 180 || ($lat == 0 && $lon == 0)) return null;
        return [round($lat, 7), round($lon, 7)];
    }

    private static function tablaPrincipal(string $html): ?array {
        if ($html === '') return null;
        if (stripos($html, '<tr') !== false && stripos($html, '<table') === false) $html = "<table>{$html}</table>";
        $dom = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?><html><body>' . preg_replace('/<br\s*\/?>/i', ' ', $html) . '</body></html>', LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_COMPACT);
        libxml_clear_errors(); libxml_use_internal_errors($prev);
        $mejor = null; $mejorTh = false;
        foreach ($dom->getElementsByTagName('table') as $t) {
            $filas = self::filasDe($t);
            if (!$filas) continue;
            $th = $filas[0]['th'];
            if (($th && !$mejorTh) || ($th === $mejorTh && count($filas) > count($mejor ?? []))) { $mejor = $filas; $mejorTh = $th; }
        }
        return $mejor;
    }

    private static function filasDe(DOMElement $t): array {
        $filas = [];
        foreach ($t->getElementsByTagName('tr') as $tr) {
            for ($p = $tr->parentNode; $p && $p->nodeName !== 'table'; $p = $p->parentNode);
            if ($p !== $t) continue;                     // fila de una tabla anidada
            $celdas = []; $th = false;
            foreach ($tr->childNodes as $c) {
                if ($c->nodeName !== 'td' && $c->nodeName !== 'th') continue;
                $th = $th || $c->nodeName === 'th';
                $celdas[] = trim((string)preg_replace('/[\s\x{00A0}]+/u', ' ', $c->textContent));
            }
            if ($celdas) $filas[] = ['th' => $th, 'celdas' => $celdas, 'id' => self::idFila($tr, $celdas)];
        }
        return $filas;
    }

    private static function idFila(DOMElement $tr, array $celdas): string {
        $attrs = '';
        foreach ([$tr, ...iterator_to_array($tr->getElementsByTagName('*'))] as $e)
            foreach ($e->attributes as $a)
                if (in_array($a->name, ['onclick', 'href', 'ondblclick'], true) || str_starts_with($a->name, 'data-')) $attrs .= ' ' . $a->value;
        foreach (self::PATRONES_ID as $p) if (preg_match($p, $attrs, $m)) return $m[1];
        foreach ($celdas as $c) if (preg_match('/^\d{6,10}$/', $c)) return $c;
        return '';
    }
}
