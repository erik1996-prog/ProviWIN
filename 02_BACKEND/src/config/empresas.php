<?php
// 02_BACKEND/src/config/empresas.php - Multiempresa (2026-11-26, pedido del usuario): WIN, Ultra y Perú Fibra.
// Empresa → contratas (partners) → técnicos. Una contrata puede trabajar para varias empresas (partner_empresas) y a cada
// usuario se le marcan las empresas que puede supervisar (usuario_empresas; sin marcas = WIN). Cada supervisión guarda la suya.
// Cambio de base: 04_DATABASE/02_CAMBIOS/2026-11-26_02_multiempresa_win_ultra_y_peru_fibra.
require_once __DIR__ . '/database.php';

const SGS_EMPRESA_WIN = 1;

/** Asegura las tablas y columnas multiempresa en la BD si faltan (auto-reparación segura). */
function sgsAsegurarEsquemaEmpresas(?PDO $pdo = null): void
{
    static $asegurado = false;
    if ($asegurado) return;
    $asegurado = true;
    try {
        $pdo ??= Database::getConnection();
        $pdo->exec("CREATE TABLE IF NOT EXISTS `empresas` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `nombre` varchar(60) NOT NULL,
            `estado` tinyint(1) NOT NULL DEFAULT 1,
            `orden` tinyint(3) unsigned NOT NULL DEFAULT 1,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_empresas_nombre` (`nombre`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("INSERT IGNORE INTO `empresas` (`id`, `nombre`, `orden`) VALUES (1, 'WIN', 1), (2, 'Ultra', 2), (3, 'Perú Fibra', 3)");
        $pdo->exec("CREATE TABLE IF NOT EXISTS `partner_empresas` (
            `partner_id` int(11) NOT NULL,
            `empresa_id` int(11) NOT NULL,
            PRIMARY KEY (`partner_id`, `empresa_id`),
            KEY `idx_partner_empresas_empresa_id` (`empresa_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS `usuario_empresas` (
            `usuario_id` int(11) NOT NULL,
            `empresa_id` int(11) NOT NULL,
            PRIMARY KEY (`usuario_id`, `empresa_id`),
            KEY `idx_usuario_empresas_empresa_id` (`empresa_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable) {
        // Silencioso: no interrumpe la ejecución si el usuario de BD no tiene permisos DDL
    }
}

/** Empresas activas [['id' => 1, 'nombre' => 'WIN'], …] (una lectura por petición). */
function sgsEmpresas(): array
{
    static $lista = null;
    if ($lista === null) {
        try {
            $lista = array_map(static fn($e) => ['id' => (int)$e['id'], 'nombre' => $e['nombre']],
                Database::getConnection()->query('SELECT id, nombre FROM empresas WHERE estado = 1 ORDER BY orden, nombre')->fetchAll(PDO::FETCH_ASSOC));
        } catch (Throwable) {
            $lista = [
                ['id' => SGS_EMPRESA_WIN, 'nombre' => 'WIN'],
                ['id' => 2, 'nombre' => 'Ultra'],
                ['id' => 3, 'nombre' => 'Perú Fibra'],
            ];
        }
        if (empty($lista)) {
            $lista = [['id' => SGS_EMPRESA_WIN, 'nombre' => 'WIN']];
        }
    }
    return $lista;
}

/** Ids de las empresas marcadas al usuario (activas); sin marcas, WIN. */
function sgsUserEmpresas(int $userId): array
{
    static $cache = [];
    if (!isset($cache[$userId])) {
        try {
            $st = Database::getConnection()->prepare('SELECT e.id FROM usuario_empresas ue JOIN empresas e ON e.id = ue.empresa_id AND e.estado = 1
                WHERE ue.usuario_id = :u ORDER BY e.orden');
            $st->execute([':u' => $userId]);
            $cache[$userId] = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)) ?: [SGS_EMPRESA_WIN];
        } catch (Throwable) {
            $cache[$userId] = [SGS_EMPRESA_WIN];
        }
    }
    return $cache[$userId] ?: [SGS_EMPRESA_WIN];
}

/** Empresas que el usuario puede elegir al supervisar: el administrador, todas; el resto, las suyas. */
function sgsEmpresasDelUsuario(array $user): array
{
    $ids = ($user['rol'] ?? '') === Auth::ROLE_ADMINISTRADOR ? array_column(sgsEmpresas(), 'id') : sgsUserEmpresas((int)($user['id'] ?? 0));
    $filtradas = array_values(array_filter(sgsEmpresas(), static fn($e) => in_array($e['id'], $ids, true)));
    return $filtradas ?: [['id' => SGS_EMPRESA_WIN, 'nombre' => 'WIN']];
}

/** Nombre de una empresa (o «WIN» si no existe). */
function sgsEmpresaNombre(int $id): string
{
    foreach (sgsEmpresas() as $e) if ($e['id'] === $id) return $e['nombre'];
    return 'WIN';
}

/** Deja solo ids de empresas activas, sin repetir. */
function sgsEmpresasValidas($ids): array
{
    $activas = array_column(sgsEmpresas(), 'id');
    return array_values(array_unique(array_filter(array_map('intval', (array)$ids), static fn($id) => in_array($id, $activas, true))));
}

/** Reemplaza las empresas de un partner o de un usuario. $tabla: 'partner_empresas' o 'usuario_empresas'. */
function sgsGuardarEmpresas(PDO $pdo, string $tabla, int $id, array $empresas): void
{
    $columna = ['partner_empresas' => 'partner_id', 'usuario_empresas' => 'usuario_id'][$tabla] ?? throw new InvalidArgumentException('Tabla no válida');
    try {
        $pdo->prepare("DELETE FROM {$tabla} WHERE {$columna} = :id")->execute([':id' => $id]);
        $ins = $pdo->prepare("INSERT INTO {$tabla} ({$columna}, empresa_id) VALUES (:id, :e)");
        foreach ($empresas as $e) $ins->execute([':id' => $id, ':e' => (int)$e]);
    } catch (Throwable) {
        // En caso de tabla pendiente de migración
    }
}

/** ¿El partner trabaja para esa empresa? */
function sgsPartnerTrabajaPara(int $partnerId, int $empresaId): bool
{
    try {
        $st = Database::getConnection()->prepare('SELECT 1 FROM partner_empresas WHERE partner_id = :p AND empresa_id = :e');
        $st->execute([':p' => $partnerId, ':e' => $empresaId]);
        return (bool)$st->fetchColumn();
    } catch (Throwable) {
        return $empresaId === SGS_EMPRESA_WIN;
    }
}
