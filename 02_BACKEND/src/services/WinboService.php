<?php
// 02_BACKEND/src/services/WinboService.php - Consultas a Phoenix (Winbo): Órdenes cercanas (2026-11-08), número de orden en Nueva
// supervisión (2026-11-26), cuadrillas técnicas (2026-11-30) y estado por ticket de los casos VT (2026-12-29).
// 2026-12-05 (pedido del usuario): el sistema ya no se conecta a Phoenix ni usa la sesión de la laptop. Todo se le pregunta al flujo
// «Phoenix SGS» de n8n en el VPS (webhook), que tiene su propia sesión de Phoenix. Dirección y clave: 09_CONFIG/phoenix_n8n.json
// {"url": "https://…/webhook/phoenix-sgs", "clave": "…"} o las variables N8N_PHOENIX_URL / N8N_PHOENIX_CLAVE.
// Liviano: las páginas de órdenes se guardan 2 minutos para todos los usuarios (n8n guarda las casas todo el día).
// Grupos (2026-11-10): elegir empresa en Winbo no filtra la grilla, así que el grupo de cada usuario se aplica con las columnas
// Provincia y Tipo trabajo de cada orden (lo hace n8n con el «grupo» que se le pasa).

class WinboService {
    private const SEGUNDOS_N8N = 50;          // después de mandar la página (Phoenix tarda; n8n además puede iniciar sesión)
    /** true en las tareas que corren después de mandar la página; en una visita se espera solo SGS_ESPERA_EN_VISITA. */
    public static bool $trasLaVisita = false;
    private const SEGUNDOS_CACHE = 120;
    private const CONFIG = BASE_PATH . '/09_CONFIG/phoenix_n8n.json';
    /** Grupos: GP = provincia (instalaciones y visitas técnicas) · SGI = Lima instalaciones · SGA = Lima visitas técnicas. */
    public const GRUPOS = ['GP', 'SGI', 'SGA'];
    public const SIN_SESION = 'Phoenix no está conectado: falta configurar n8n en el sistema (09_CONFIG/phoenix_n8n.json).';
    public const SIN_DATOS = 'Phoenix no devolvió datos en este momento. Intenta de nuevo en unos minutos.';
    /** Órdenes por consulta de casas (cada una pesa en Phoenix). */
    public const CASAS_POR_PEDIDO = 6;
    /** Tickets por consulta de estados (Casos VT): Phoenix atiende una búsqueda a la vez (~7 s cada ticket con su historial, medido
     *  el 2026-12-29), así que 4 caben con holgura en los 50 s de espera. */
    public const TICKETS_POR_PEDIDO = 4;
    /** Empresas de Phoenix que se pueden actualizar (Cuadrillas técnicas): id => nombre. */
    public const EMPRESAS_CUADRILLAS = [34 => 'Gestión provincia', 22 => 'WI-NET TELECOM SGI (Lima)', 2 => 'WI-NET TELECOM SGA (Lima)', 35 => 'Postventa (Lima)'];

    private string $dir;

    public function __construct() {
        $this->dir = BASE_PATH . '/08_LOGS/runtime/winbo';
        if (!is_dir($this->dir)) @mkdir($this->dir, 0775, true);
    }

    /**
     * Grupos que puede consultar un usuario (2026-11-10). Provincia → GP. Lima (con Callao y Norte Chico) → por su área:
     * Instalaciones = SGI, VT = SGA; si su área tiene las dos (o no tiene), ve ambas. Administración elige entre los tres.
     */
    public static function gruposDe(array $u): array {
        if (in_array($u['rol'] ?? '', [Auth::ROLE_ADMINISTRADOR, Auth::ROLE_GERENTE, Auth::ROLE_COORDINADOR], true)) return self::GRUPOS;
        if (sgsGrupoMeta((int)($u['id'] ?? 0)) !== 'Lima') return ['GP'];
        $area = mb_strtolower((string)sgsUserArea((int)$u['id']), 'UTF-8');
        $instalaciones = str_contains($area, 'instal');
        $vt = (bool)preg_match('/\bvt\b|visita|aver/u', $area);
        if ($instalaciones && !$vt) return ['SGI'];
        if ($vt && !$instalaciones) return ['SGA'];
        return ['SGI', 'SGA'];
    }

    /** Dirección y clave del webhook de n8n, o null si falta configurarlo. */
    private static function config(): ?array {
        static $c = false;
        if ($c !== false) return $c;
        $d = json_decode((string)@file_get_contents(self::CONFIG), true);
        $url = trim((string)(getenv('N8N_PHOENIX_URL') ?: ($d['url'] ?? '')));
        $clave = trim((string)(getenv('N8N_PHOENIX_CLAVE') ?: ($d['clave'] ?? '')));
        return $c = (preg_match('#^https?://#i', $url) && $clave !== '') ? ['url' => $url, 'clave' => $clave] : null;
    }

    /** ¿Está configurado n8n? (solo lee la configuración; no consulta nada). */
    public static function conectado(): bool {
        return self::config() !== null;
    }

    /** Una consulta al flujo de n8n. Devuelve su respuesta (status success) o lanza RuntimeException con el motivo. */
    private static function n8n(array $consulta): array {
        $c = self::config();
        if (!$c) throw new RuntimeException(self::SIN_SESION);
        $ch = curl_init($c['url']);
        curl_setopt_array($ch, sgsCurlCa() + [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($consulta + ['clave' => $c['clave']], JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT => self::$trasLaVisita || PHP_SAPI === 'cli' ? self::SEGUNDOS_N8N : SGS_ESPERA_EN_VISITA, CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-SGS-Clave: ' . $c['clave']]]);
        $r = curl_exec($ch);
        $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        unset($ch);
        if ($r === false) throw new RuntimeException('n8n no respondió: ' . $err);
        $j = json_decode((string)$r, true);
        if (!is_array($j)) throw new RuntimeException("n8n respondió algo inesperado (HTTP $http). Revisa que el flujo «Phoenix SGS» esté activo.");
        if (($j['status'] ?? '') !== 'success') {
            $mensaje = (string)($j['message'] ?? 'n8n no pudo consultar Phoenix.');
            // 2026-12-23: así responde n8n cuando su flujo termina sin datos de Phoenix; antes el supervisor veía ese texto en inglés.
            throw new RuntimeException(stripos($mensaje, 'No item to return') !== false ? self::SIN_DATOS : $mensaje);
        }
        return $j;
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

    // ── Órdenes cercanas: páginas de órdenes con caché compartida ──────────────
    /** Primera página del día, solo con las órdenes del grupo: total, páginas y puntos. */
    public function inicio(string $estadoNombre, string $fecha, string $grupo): array {
        if (!in_array($grupo, self::GRUPOS, true)) throw new InvalidArgumentException('Grupo no válido.');
        foreach (glob($this->dir . '/orden_*.json') ?: [] as $viejo) if (time() - (int)@filemtime($viejo) > 3600) @unlink($viejo);
        $p = $this->conCache($this->clave($estadoNombre, $fecha, 1, $grupo), static function () use ($estadoNombre, $fecha, $grupo) {
            $r = self::n8n(['accion' => 'ordenes', 'estado' => $estadoNombre, 'fecha' => $fecha, 'pagina' => 1, 'grupo' => $grupo]);
            return ['fecha' => $fecha, 'total' => (int)($r['total'] ?? 0), 'paginas' => (int)($r['paginas'] ?? 1), 'puntos' => (array)($r['puntos'] ?? [])];
        });
        return $p;
    }

    /** Una página siguiente (solo existe si antes se abrió la primera de ese día), con las órdenes del grupo. */
    public function pagina(string $estadoNombre, string $fecha, int $n, string $grupo): array {
        if (!in_array($grupo, self::GRUPOS, true)) throw new InvalidArgumentException('Grupo no válido.');
        $base = json_decode((string)@file_get_contents($this->ruta($this->clave($estadoNombre, $fecha, 1, $grupo))), true);
        if (!is_array($base) || $n < 2 || $n > (int)$base['paginas']) throw new InvalidArgumentException('Vuelve a escanear las órdenes.');
        return $this->conCache($this->clave($estadoNombre, $fecha, $n, $grupo), static fn() => ['puntos' => (array)(self::n8n(
            ['accion' => 'ordenes', 'estado' => $estadoNombre, 'fecha' => $fecha, 'pagina' => $n, 'grupo' => $grupo])['puntos'] ?? [])]);
    }

    /**
     * Ubicación de la casa (coordenadas de la foto de la fachada; null = usar las de la orden) y último cambio de estado de pocas
     * órdenes: ['casas' => [id => ['lat','lon'] | null], 'estados' => [id => ['estado', 'desde' => 'dd/mm/aaaa hh:mm:ss']]].
     * n8n guarda las casas halladas todo el día; las que aún no tienen foto las vuelve a buscar a los 30 min.
     */
    public function casasYEstados(array $ids): array {
        $ids = array_slice(array_values(array_unique(array_filter(array_map('strval', $ids), static fn($i) => preg_match('/^\d{5,10}$/', $i)))), 0, self::CASAS_POR_PEDIDO);
        if (!$ids) return ['casas' => [], 'estados' => []];
        $r = self::n8n(['accion' => 'casas', 'ids' => $ids]);
        $casas = [];
        foreach ($ids as $id) {
            $c = $r['casas'][$id] ?? null;
            $casas[$id] = is_array($c) && isset($c['lat'], $c['lon']) ? ['lat' => (float)$c['lat'], 'lon' => (float)$c['lon']] : null;
        }
        return ['casas' => $casas, 'estados' => is_array($r['estados'] ?? null) ? $r['estados'] : []];
    }

    /**
     * Una orden por su número (columna «Nº» de Phoenix; ventana de Nueva supervisión). Devuelve ticket (Código de seguimiento),
     * pedido (Código de seguimiento cliente), dirección, estado y cuadrilla, o null si no existe.
     */
    public function buscarOrden(string $numero): ?array {
        $id = ltrim((string)preg_replace('/\D/', '', $numero), '0');
        if ($id === '' || strlen($id) > 10) return null;
        try {
            $r = self::n8n(['accion' => 'orden', 'numero' => $id]);
        } catch (RuntimeException $e) {
            if (str_starts_with($e->getMessage(), 'No se encontró')) return null;
            throw $e;
        }
        if (!is_array($r['data'] ?? null)) return null;
        $r['data']['ticket'] = sgsPrimerTicket($r['data']['ticket'] ?? ''); // la orden puede traer varios: solo el primero
        return $r['data'];
    }

    /**
     * Estado de Phoenix por ticket (2026-12-29, Casos VT; pedido del usuario: «cuando buscas ese ticket vas a encontrar muchas
     * órdenes: tiene que irse a la última orden para validar el estado»). n8n (acción por_tickets) trae las órdenes del ticket
     * (Código de seguimiento) y, de la más nueva, desde cuándo tiene su estado. La última es la de número más alto.
     * Devuelve [TICKET => ['orden', 'estado', 'desde' (dd/mm/aaaa hh:mm:ss o vacío), 'ordenes' => cuántas] | null si Phoenix no
     * lo tiene]. Los tickets por los que Phoenix no respondió no vienen: se vuelven a consultar en la siguiente vuelta.
     */
    public function estadosPorTicket(array $tickets): array {
        $tickets = array_slice(array_values(array_unique(array_filter(array_map(static fn($t): string => strtoupper(trim((string)$t)), $tickets),
            static fn(string $t): bool => (bool)preg_match('/^[\w.\-\/]{3,40}$/', $t)))), 0, self::TICKETS_POR_PEDIDO);
        if (!$tickets) return [];
        $r = (array)(self::n8n(['accion' => 'por_tickets', 'tickets' => $tickets])['tickets'] ?? []);
        $salida = [];
        foreach ($tickets as $t) {
            if (!array_key_exists($t, $r)) continue;
            $x = $r[$t];
            if (is_array($x) && isset($x['error'])) continue;
            $ordenes = array_values(array_filter((array)(is_array($x) ? ($x['ordenes'] ?? []) : []),
                static fn($o): bool => is_array($o) && (bool)preg_match('/^\d{1,12}$/', (string)($o['ordenId'] ?? ''))));
            if (!$ordenes) { $salida[$t] = null; continue; }
            usort($ordenes, static fn(array $a, array $b): int => (int)$b['ordenId'] <=> (int)$a['ordenId']);
            $salida[$t] = ['orden' => (string)$ordenes[0]['ordenId'], 'estado' => trim((string)($ordenes[0]['estado'] ?? '')),
                'desde' => trim((string)($ordenes[0]['desde'] ?? '')), 'ordenes' => count($ordenes)];
        }
        return $salida;
    }

    /**
     * Una página (30) de cuadrillas ACTIVAS de esa empresa (Configuración → Cuadrillas técnicas): ['total' => n, 'filas' =>
     * [['nombre', 'partner', 'provincia', 'estado', 'refrigerio'], …]]. La provincia sale de la ciudad más repetida en sus sectores.
     */
    public function cuadrillas(int $empresa, int $pagina): array {
        if (!isset(self::EMPRESAS_CUADRILLAS[$empresa])) throw new InvalidArgumentException('Empresa no válida.');
        $r = self::n8n(['accion' => 'cuadrillas', 'empresa' => $empresa, 'pagina' => max(1, $pagina)]);
        return ['total' => (int)($r['total'] ?? 0), 'filas' => (array)($r['filas'] ?? [])];
    }

    // ── DNI y cliente de las órdenes (Excel de penalidades, 2026-12-08) ──────────────────────────────────────────────────
    private const CLIENTES_POR_PEDIDO = 20;
    private const CLIENTES_DIAS = 60;        // lo hallado se guarda 60 días (el cliente de una orden no cambia)

    private function archivoClientes(): string { return $this->dir . '/clientes.json'; }

    /** Guardados: [numero => ['dni', 'cliente', 't']]. Lo vencido se descarta al leer. */
    public function clientesGuardados(): array {
        $d = json_decode((string)@file_get_contents($this->archivoClientes()), true);
        $limite = time() - self::CLIENTES_DIAS * 86400;
        return array_filter(is_array($d) ? $d : [], static fn($x) => is_array($x) && (int)($x['t'] ?? 0) >= $limite);
    }

    /** Busca en Phoenix (por n8n) el DNI y el cliente de hasta 20 órdenes y los guarda. Devuelve cuántas se hallaron. */
    public function buscarClientes(array $numeros): int {
        $numeros = array_slice(array_values(array_unique(array_filter(array_map(static fn($n) => ltrim((string)preg_replace('/\D/', '', (string)$n), '0'), $numeros),
            static fn($n) => $n !== '' && strlen($n) <= 10))), 0, self::CLIENTES_POR_PEDIDO);
        if (!$numeros) return 0;
        $r = self::n8n(['accion' => 'clientes', 'numeros' => $numeros]);
        $f = fopen($this->archivoClientes(), 'c+');
        if (!$f || !flock($f, LOCK_EX)) { if ($f) fclose($f); throw new RuntimeException('No se pudo guardar lo hallado.'); }
        $hallados = 0;
        try {
            $actual = json_decode((string)stream_get_contents($f), true) ?: [];
            foreach ($numeros as $n) {
                $x = $r['datos'][$n] ?? null;
                // Sin datos también se anota (vacío) para no volver a buscarla en cada descarga.
                $actual[$n] = ['dni' => trim((string)($x['dni'] ?? '')), 'cliente' => trim((string)($x['cliente'] ?? '')), 't' => time()];
                if ($x) $hallados++;
            }
            ftruncate($f, 0); rewind($f); fwrite($f, json_encode($actual, JSON_UNESCAPED_UNICODE)); fflush($f);
        } finally {
            flock($f, LOCK_UN); fclose($f);
        }
        return $hallados;
    }

    private function clave(string $estado, string $fecha, int $n, string $grupo): string {
        return 'orden_' . strtolower(preg_replace('/\W+/u', '', $estado)) . '_' . str_replace('/', '', $fecha) . '_' . $grupo . '_' . $n;
    }
    private function ruta(string $clave): string { return $this->dir . '/' . $clave . '.json'; }

    /** Si varios usuarios piden lo mismo a la vez, solo uno consulta a n8n y los demás reciben ese resultado. */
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
}
