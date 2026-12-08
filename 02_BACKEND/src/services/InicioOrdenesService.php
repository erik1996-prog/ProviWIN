<?php
// 02_BACKEND/src/services/InicioOrdenesService.php - "Inicio de órdenes" (2026-11-19). Desde 2026-12-05 (pedido del usuario) Phoenix
// lo lee n8n en el VPS (flujo «Phoenix SGS», cada 15 min de 06:00 a 20:59): lee la grilla de HOY de GESTIÓN PROVINCIA con su
// historial de estados y la entrega aquí (api/inicio_ordenes_n8n.php → recibirLectura). El sistema ya no se conecta a Phoenix.
// Telegram: los cortes automáticos (primera orden, alertas y fachada) los manda n8n; aquí solo queda el envío a mano de la pantalla.
// WhatsApp: sigue saliendo de aquí, en sus cortes, al llegar una lectura hecha desde la hora del corte.
// Tiempo real, nada permanente: el trabajo del día vive en 08_LOGS/runtime/inicio_ordenes/ y se borra al cambiar de día.
require_once __DIR__ . '/../config/inicio_ordenes.php';
require_once __DIR__ . '/../config/inicio_ordenes_telegram.php';
require_once __DIR__ . '/../config/inicio_ordenes_whatsapp.php';   // 2026-11-20: WhatsApp aparte (reporte general a un número)

class InicioOrdenesService {
    public const LECTURA_DESDE = 6, LECTURA_HASTA = 21;       // horario de lectura de n8n (06:00 a 20:59)
    public const VUELTA = 900;                                 // n8n entrega una lectura cada 15 min
    private const ATRASO = 2400;                               // sin lectura nueva en 40 min (en horario): se avisa en la pantalla
    // Cortes de Telegram que manda n8n (solo para mostrarlos en la pantalla; deben coincidir con el flujo).
    public const CORTES = ['08:06' => 'primera', '10:30' => 'alertas', '12:30' => 'alertas', '14:30' => 'alertas', '16:30' => 'alertas', '18:30' => 'alertas'];
    private const VENTANA_CORTE = 3600;    // un corte de WhatsApp sale con la primera lectura de la hora siguiente

    private string $dir;
    private array $e = [];       // estado del día (estado.json)

    public function __construct() {
        $this->dir = STORAGE_PATH . '/inicio_ordenes';
        if (!is_dir($this->dir)) @mkdir($this->dir, 0700, true);
    }

    private static function ahora(): DateTimeImmutable { return new DateTimeImmutable('now', new DateTimeZone('America/Lima')); }

    // ── Estado del día ───────────────────────────────────────
    private function archivo(): string { return $this->dir . '/estado.json'; }

    private function cargar(): void {
        $dia = self::ahora()->format('Y-m-d');
        $e = json_decode((string)@file_get_contents($this->archivo()), true);
        // Día nuevo: se empieza de cero (no queda nada de días pasados).
        $this->e = (is_array($e) && ($e['dia'] ?? '') === $dia) ? $e : ['dia' => $dia, 'ordenes' => [], 'actualizado' => null, 'aviso' => null];
    }

    private function guardar(): void {
        $tmp = $this->archivo() . '.' . getmypid() . '.tmp';
        if (@file_put_contents($tmp, json_encode($this->e, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)) !== false) @rename($tmp, $this->archivo());
        else @unlink($tmp);
        @file_put_contents($this->dir . '/pulso.json', json_encode(['dia' => $this->e['dia'], 'actualizado' => $this->e['actualizado']]), LOCK_EX);
    }

    /**
     * Lectura que entrega n8n: llega ya armada (mismo formato de estado.json) y reemplaza la anterior. Devuelve cuántas órdenes
     * quedaron, o null si no es de hoy. Con candado, por si llegan dos a la vez.
     */
    public function recibirLectura(array $d): ?int {
        $candado = @fopen($this->dir . '/lectura.lock', 'c');
        if (!$candado || !flock($candado, LOCK_EX)) { if ($candado) fclose($candado); throw new RuntimeException('No se pudo guardar la lectura.'); }
        try {
            $this->cargar();
            if (($d['dia'] ?? '') !== $this->e['dia']) return null;
            $ordenes = [];
            foreach ((array)($d['ordenes'] ?? []) as $o) {
                if (is_array($o) && ($id = trim((string)($o['ordenId'] ?? ''))) !== '') $ordenes[$id] = $o;
            }
            $leido = min((int)($d['leido'] ?? 0) ?: time(), time());
            $this->e = ['dia' => $this->e['dia'], 'ordenes' => $ordenes, 'actualizado' => $leido,
                        'aviso' => ($d['aviso'] ?? null) ? (string)$d['aviso'] : null];
            $this->guardar();
            return count($ordenes);
        } finally {
            flock($candado, LOCK_UN); fclose($candado);
        }
    }

    public function tablero(): array {
        $this->cargar();
        $ahora = self::ahora();
        return sgsIoArmarTablero(array_values($this->e['ordenes']), $this->e['dia'], $ahora->format('Y-m-d H:i:s'));
    }

    /** Cómo va la lectura: última entrega de n8n, si se atrasó y el aviso de la lectura. */
    public function estado(): array {
        if (!$this->e) $this->cargar();
        $h = (int)self::ahora()->format('G');
        $enHorario = $h >= self::LECTURA_DESDE && $h < self::LECTURA_HASTA;
        $t = $this->e['actualizado'] ? (int)$this->e['actualizado'] : null;
        return ['actualizado' => $t ? date('H:i:s', $t) : null,
                'atrasado' => $enHorario && $t !== null && time() - $t > self::ATRASO,
                'aviso' => $this->e['aviso'], 'ordenes' => count($this->e['ordenes']), 'enHorario' => $enHorario,
                'horario' => sprintf('%02d:00 a %02d:00', self::LECTURA_DESDE, self::LECTURA_HASTA),
                'telegramCortes' => array_keys(self::CORTES)];
    }

    /**
     * WhatsApp (2026-11-20, aparte de Telegram): reportes generales (todos los partners) a los números de 09_CONFIG/inicio_ordenes_whatsapp.json
     * en sus cortes. Una vez por corte (marca en whatsapp.json), con una lectura hecha después de la hora del corte y solo dentro de la
     * hora siguiente. Lo llama api/inicio_ordenes_n8n.php DESPUÉS de responder a n8n. Un error aquí no afecta a la lectura.
     */
    public function whatsappCortes(): void {
        try {
            if (!sgsIoWhatsappConfigurado()) return;
            $this->cargar();
            $ahora = self::ahora();
            $archivo = $this->dir . '/whatsapp.json';
            foreach (sgsIoWhatsappConfig()['cortes'] as $c => $reporte) {
                $t = (new DateTimeImmutable($ahora->format('Y-m-d') . " $c:00", new DateTimeZone('America/Lima')))->getTimestamp();
                if ($ahora->getTimestamp() < $t || $ahora->getTimestamp() >= $t + self::VENTANA_CORTE) continue;
                $hora = $ahora->format('Y-m-d ') . $c;
                $marca = json_decode((string)@file_get_contents($archivo), true);
                if (($marca['hora'] ?? '') === $hora) return;                     // ya salió
                if ((int)($this->e['actualizado'] ?? 0) < $t) return;             // falta una lectura hecha desde el corte
                @file_put_contents($archivo, json_encode(['hora' => $hora, 'enviado' => null], JSON_UNESCAPED_UNICODE), LOCK_EX);   // primero la marca
                $res = sgsIoWhatsappEnviarReporte($this->tablero(), $reporte, $ahora->format('Ymd') . '-' . str_replace(':', '', $c), $ahora);
                @file_put_contents($archivo, json_encode(['hora' => $hora, 'enviado' => $ahora->format('H:i'), 'resultados' => $res], JSON_UNESCAPED_UNICODE), LOCK_EX);
                foreach ($res as $r) if (!$r['ok']) win_log_error('inicio_ordenes_whatsapp', 'No se envió el reporte por WhatsApp', $r);
                return;
            }
        } catch (Throwable $ex) {
            win_log_error('inicio_ordenes_whatsapp', $ex->getMessage());
        }
    }
}
