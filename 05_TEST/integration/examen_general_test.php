<?php
// 05_TEST/integration/examen_general_test.php - (2026-10-20) Link GENERAL de examen y edición de cuadrillas por el supervisor directo.
//   - el link se arma con las cuadrillas filtradas: T1 y su T2; solo las de la zona del supervisor;
//   - si algún técnico no tiene DNI, NO se genera (y se dice quién);
//   - el supervisor directo edita cuadrillas solo de su zona y solo hacia sus zonas;
//   - el técnico entra con su DNI: solo los del grupo; DNI ajeno rechazado; 5 errores bloquean; anulado ya no entra.
// Crea el usuario DNI 99999931 y técnicos DNI 9999996x / PRUEBAEXG; BORRA todo al final.
// Uso (solo CLI): php 05_TEST/integration/examen_general_test.php [url_base=http://localhost/ProviWIN]
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$base = rtrim($argv[1] ?? 'http://localhost/ProviWIN', '/');
$_SESSION = [];
require dirname(__DIR__, 2) . '/02_BACKEND/src/config/config.php';
require BACKEND_PATH . '/config/auth.php';
require BACKEND_PATH . '/services/UsuarioService.php';
require __DIR__ . '/fixtures/perfil_prueba.php';
require BACKEND_PATH . '/config/examen_motor.php';
$pdo = Database::getConnection();

$clave = 'ExgPrueba' . random_int(1000, 9999);
$u = 'exg.sup';
$jar = tempnam(sys_get_temp_dir(), 'sgsc');
$cleanup = function () use ($pdo, $jar, $u) {
    $id = (int)$pdo->query("SELECT id FROM usuarios WHERE dni = '99999931'")->fetchColumn();
    if ($id) {
        foreach ($pdo->query("SELECT id FROM examen_convocatorias WHERE generado_por = $id")->fetchAll(PDO::FETCH_COLUMN) as $c) {
            foreach (['::1', '127.0.0.1'] as $ip) $pdo->prepare('DELETE FROM login_attempts WHERE fingerprint = :f')->execute([':f' => hash('sha256', "sgs-examen|{$c}|{$ip}")]);
            $pdo->prepare('DELETE FROM login_attempts WHERE fingerprint = :f')->execute([':f' => hash('sha256', "sgs-examen|{$c}")]);
        }
        $pdo->exec("DELETE FROM examen_convocatorias WHERE generado_por = $id");
    }
    $pdo->exec("UPDATE tecnicos SET apoyo_id = NULL WHERE nombre_tecnico LIKE '%PRUEBAEXG%'");
    $pdo->exec("DELETE FROM tecnicos WHERE nombre_tecnico LIKE '%PRUEBAEXG%'");
    $pdo->exec("DELETE FROM usuarios WHERE dni = '99999931'");
    $pdo->exec("DELETE FROM perfiles WHERE nombre = 'Prueba borrar examenes' OR codigo = 'PRUEBAEXG'");
    foreach (['::1', '127.0.0.1'] as $ip) $pdo->prepare('DELETE FROM login_attempts WHERE fingerprint = :f')->execute([':f' => hash('sha256', "$ip|$u")]);
    @unlink($jar);
};
$cleanup();
$ok = 0; $fail = 0;
$jarsTec = [];
$check = function (string $name, bool $cond, $got = null) use (&$ok, &$fail) { echo ($cond ? '  ✓ ' : '  ✗ ') . $name . ($cond ? '' : ' → ' . json_encode($got, JSON_UNESCAPED_UNICODE)) . "\n"; $cond ? $ok++ : $fail++; };

try {
    $admin = (int)$pdo->query("SELECT id FROM usuarios WHERE rol='Administrador' AND activo=1 ORDER BY id LIMIT 1")->fetchColumn();
    // Permisos por perfil (2026-12-28): genera y cierra links, registra el DNI de sus cuadrillas y ve los exámenes de su zona.
    (new UsuarioService($pdo))->guardar(['dni' => '99999931', 'nombres' => 'Exg', 'apellidos' => 'Sup Prueba', 'email' => 'exg.sup@proviwin.test', 'usuario' => $u,
        'perfil_id' => sgsPerfilPrueba($pdo, 'PRUEBAEXG', 'propio', ['attendance.self', 'examenes.view', 'examenes.edit', 'examenes.delete', 'cuadrillas.view', 'cuadrillas.edit']), 'organizacion' => 'directo', 'zonas' => ['PIURA'], 'password' => $clave], 0, $admin);
    $partner = (int)$pdo->query("SELECT id FROM partners WHERE estado = 1 AND UPPER(nombre_partner) NOT LIKE 'WIN%' ORDER BY id LIMIT 1")->fetchColumn();
    $ins = $pdo->prepare("INSERT INTO tecnicos (nombre_tecnico, dni, tipo_tecnico, estado_operativo, partner_id, provincia, departamento, apoyo_id, fecha_registro)
        VALUES (:n, :d, :t, 'Habilitado', :p, :prov, :dep, :a, NOW())");
    $nuevo = function (string $n, ?string $d, int $t, ?string $prov, ?string $dep, ?int $a = null) use ($ins, $pdo, $partner): int {
        $ins->execute([':n' => $n, ':d' => $d, ':t' => $t, ':p' => $partner, ':prov' => $prov, ':dep' => $dep, ':a' => $a]);
        return (int)$pdo->lastInsertId();
    };
    $t2B = $nuevo('APOYO B PRUEBAEXG', '99999962', 2, null, null);
    $t1A = $nuevo('P 1 PRUEBAEXG SGI LIDER A', '99999961', 1, 'PIURA', 'PIURA', $t2B);
    $t1C = $nuevo('P 1 PRUEBAEXG SGI LIDER C', null, 1, 'PIURA', 'PIURA');
    $t1D = $nuevo('P 1 PRUEBAEXG SGI LIDER D', '99999963', 1, 'TRUJILLO', 'LA LIBERTAD');
    $t2E = $nuevo('APOYO E PRUEBAEXG', null, 2, null, null);
    $t1F = $nuevo('P 1 PRUEBAEXG SGI LIDER F', '99999965', 1, 'PIURA', 'PIURA', $t2E);

    $csrf = '';
    $http = function (string $url, ?array $post = null, bool $sesion = true) use ($jar, &$csrf): array {
        $ch = curl_init($url);
        $op = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60];
        if ($sesion) $op += [CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar];
        if ($post !== null) $op += [CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['X-CSRF-Token: ' . $csrf], CURLOPT_POSTFIELDS => http_build_query($post)];
        curl_setopt_array($ch, $op);
        $b = (string)curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        unset($ch);
        return [$b, (json_decode($b, true) ?? []) + ['_http' => $code]];
    };
    $ch = curl_init("$base/api/auth.php?action=login");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode(['usuario' => $u, 'password' => $clave])]);
    curl_exec($ch); unset($ch);
    [$pagina] = $http("$base/index.php?page=cuadrillas");
    preg_match('/<meta name="csrf-token" content="([^"]+)"/', $pagina, $m);
    $csrf = $m[1] ?? '';
    $api = "$base/api/examenes.php";

    echo "Pantalla Cuadrillas — $base\n";
    $check('el supervisor directo ve el botón del link general y el lápiz para editar', str_contains($pagina, 'id="btnLinkExamen"') && str_contains($pagina, 'data-editar=') && !str_contains($pagina, 'data-examen='), null);
    $check('no ve la carga de técnicos líderes (solo administración)', !str_contains($pagina, 'id="btnCargarLideres"'), null);
    $check('cada cuadrilla tiene su botón de link de examen', str_contains($pagina, 'data-link-examen='), null);

    echo "Preparar el link\n";
    [, $j] = $http("$api?action=grupo_preparar", ['lider_ids' => [$t1A, $t1C, $t1D]]);
    $sinDni = array_column($j['data']['sin_dni'] ?? [], 'id');
    $check('entran el T1 y su T2; la cuadrilla de otra zona no', ($j['status'] ?? '') === 'success' && ($j['data']['total'] ?? 0) === 3 && ($j['data']['t2'] ?? 0) === 1, $j);
    $check('avisa quién no tiene DNI', $sinDni === [$t1C], $j['data']['sin_dni'] ?? null);
    [, $j] = $http("$api?action=grupo_preparar", ['lider_ids' => [$t1A]]);
    $check('link de una sola cuadrilla: su T1 y su T2', ($j['data']['total'] ?? 0) === 2 && ($j['data']['cuadrillas'] ?? 0) === 1, $j);
    [, $j] = $http("$api?action=grupo_preparar", ['lider_ids' => [$t1F]]);
    $check('el T2 sin DNI no bloquea: queda fuera del examen con aviso', ($j['data']['total'] ?? 0) === 1 && !($j['data']['sin_dni'] ?? [1])
        && ($j['data']['excluidos'][0]['id'] ?? 0) === $t2E && str_contains($j['data']['excluidos'][0]['motivo'] ?? '', 'Sin DNI'), $j['data'] ?? $j);
    [, $j] = $http("$api?action=grupo_generar", ['lider_ids' => [$t1A, $t1C], 'titulo' => 'Examen de prueba', 'horas' => 24]);
    $check('con un T1 sin DNI NO se genera el link y dice quién es', ($j['status'] ?? '') === 'error' && str_contains($j['message'] ?? '', 'LIDER C') && count($j['sin_dni'] ?? []) === 1, $j);

    echo "Editar cuadrillas (supervisor directo)\n";
    $editar = fn(int $id, array $extra) => $http("$base/api/tecnicos.php?action=cuadrilla_guardar", $extra + ['id' => $id, 'apoyo_id' => 0, 'placa' => '', 'vehiculo_tipo' => '', 'vehiculo_estado' => '', 'estado_operativo' => 'Habilitado']);
    [, $j] = $editar($t1C, ['provincia' => 'PIURA', 't1_dni' => '99999964', 't1_celular' => '']);
    $check('registra el DNI de una cuadrilla de su zona', ($j['status'] ?? '') === 'success' && $pdo->query("SELECT dni FROM tecnicos WHERE id = $t1C")->fetchColumn() === '99999964', $j);
    [, $j] = $editar($t1D, ['provincia' => 'TRUJILLO', 't1_dni' => '99999963']);
    $check('no puede editar una cuadrilla de otra zona', ($j['status'] ?? '') === 'error' && ($j['_http'] ?? 0) === 403, $j);
    [, $j] = $editar($t1A, ['provincia' => 'TRUJILLO', 'apoyo_id' => $t2B, 't1_dni' => '99999961', 't2_dni' => '99999962']);
    $check('no puede mover una cuadrilla a otra zona', ($j['status'] ?? '') === 'error' && str_contains($j['message'] ?? '', 'otra zona')
        && $pdo->query("SELECT departamento FROM tecnicos WHERE id = $t1A")->fetchColumn() === 'PIURA', $j);

    echo "Generar el link\n";
    [, $j] = $http("$api?action=grupo_generar", ['lider_ids' => [$t1A, $t1C, $t1D], 'titulo' => 'Escrito a mano', 'horas' => 24, 'filtro' => 'Prueba']);
    $check('sin marcar un referente no se genera', ($j['status'] ?? '') === 'error' && str_contains($j['message'] ?? '', 'referente'), $j);
    [, $j] = $http("$api?action=grupo_generar", ['lider_ids' => [$t1A, $t1C, $t1D], 'referentes' => ['altura'], 'filtro' => 'Prueba']);
    $url = (string)($j['data']['url'] ?? '');
    $check('con todos con DNI se genera un solo link para el grupo', ($j['status'] ?? '') === 'success' && str_contains($url, '/examen.php?g=') && ($j['data']['total'] ?? 0) === 3, $j);
    [, $jm] = $http("$api?action=grupo_preparar", ['lider_ids' => [$t1A]]);
    $check('al generar se eligen los referentes (altura y manejo)', count(array_intersect(['altura', 'manejo'], array_column($jm['data']['referentes'] ?? [], 'codigo'))) === 2
        && ($jm['data']['reglas']['preguntas'] ?? 0) === 10, $jm['data']['referentes'] ?? $jm);
    $check('el link es corto y limpio (12 letras y números)', (bool)preg_match('#/examen\.php\?g=[a-z0-9]{12}$#', $url), $url);
    $minutosVigencia = (int)round((strtotime((string)$pdo->query("SELECT vence_en FROM examen_convocatorias WHERE id = " . (int)($j['data']['id'] ?? 0))->fetchColumn()) - time()) / 60);
    $check('por defecto el link se cierra a los 30 minutos', $minutosVigencia >= 29 && $minutosVigencia <= 30, $minutosVigencia);
    $conv = (int)($j['data']['id'] ?? 0);
    $check('el link guarda el examen elegido, la huella del código y a los 3 técnicos', $conv
        && (int)$pdo->query("SELECT COUNT(*) FROM examen_convocatoria_tecnicos WHERE convocatoria_id = $conv")->fetchColumn() === 3
        && $pdo->query("SELECT CONCAT(examen, '|', titulo) FROM examen_convocatorias WHERE id = $conv")->fetchColumn() === 'altura|Seguridad: trabajo en altura'
        && !str_contains((string)$pdo->query("SELECT token_hash FROM examen_convocatorias WHERE id = $conv")->fetchColumn(), substr($url, -12)), null);

    // Cada técnico con su propio navegador (cookies) y siguiendo la redirección después del DNI.
    $tec = function (string $quien, string $url, ?array $post = null) use (&$jarsTec): array {
        $jarsTec[$quien] ??= tempnam(sys_get_temp_dir(), 'sgst');
        $ch = curl_init($url);
        $op = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_FOLLOWLOCATION => true, CURLOPT_COOKIEJAR => $jarsTec[$quien], CURLOPT_COOKIEFILE => $jarsTec[$quien]];
        if ($post !== null) $op += [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)];
        curl_setopt_array($ch, $op);
        $b = (string)curl_exec($ch);
        unset($ch);
        return [$b, json_decode($b, true) ?? []];
    };
    $bancoAltura = require BACKEND_PATH . '/config/examenes/altura.php';
    $pregunta = fn(string $id) => array_values(array_filter($bancoAltura['preguntas'], fn($p) => $p['id'] === $id))[0];
    $armadoDe = fn(int $tecnicoId) => json_decode((string)$pdo->query("SELECT preguntas FROM examen_convocatoria_tecnicos WHERE convocatoria_id = $conv AND tecnico_id = $tecnicoId")->fetchColumn(), true) ?: [];

    echo "Entrada del técnico con su DNI\n";
    [$b] = $tec('nadie', $url);
    $check('el link pide el DNI', str_contains($b, 'Ingresa con tu DNI') && str_contains($b, 'name="dni"'), substr(strip_tags($b), 0, 200));
    [$b] = $tec('nadie', $url, ['dni' => '99999963']);
    $check('un DNI que no es del grupo no entra', str_contains($b, 'no está en esta convocatoria'), substr(strip_tags($b), 0, 300));
    [$b] = $tec('B', $url, ['dni' => '99999962']);
    $check('el T2 del grupo entra con su DNI y ve las instrucciones', str_contains($b, 'data-vista="instrucciones"')
        && $pdo->query("SELECT ingreso_en FROM examen_convocatoria_tecnicos WHERE convocatoria_id = $conv AND tecnico_id = $t2B")->fetchColumn() !== null, substr(strip_tags($b), 0, 300));
    [, $j] = $tec('nadie', "$url&accion=empezar", []);
    $check('sin haber entrado con su DNI no puede empezar', ($j['codigo'] ?? '') === 'sin_llave', $j);

    echo "Examen: aprobado con todo correcto\n";
    [, $j] = $tec('B', "$url&accion=empezar", []);
    $claves = [];
    array_walk_recursive($j['preguntas'], function ($v, $k) use (&$claves) { $claves[$k] = true; });
    $check('al empezar recibe 10 preguntas y 10 minutos, sin las respuestas correctas', ($j['status'] ?? '') === 'success' && count($j['preguntas'] ?? []) === 10
        && ($j['segundos'] ?? 0) > 590 && !isset($claves['correcta']), ['status' => $j['status'] ?? null, 'campos' => array_keys($claves)]);
    $ids = array_column($armadoDe($t2B), 'id');
    $check('al menos 2 preguntas con imagen', count(array_filter($ids, fn($id) => in_array($id, ['ALT51', 'ALT53', 'ALT54', 'ALT55'], true))) >= 2, $ids);
    $conFoto = array_values(array_filter($j['preguntas'] ?? [], fn($q) => $q['imagen'] || array_filter(array_column($q['opciones'], 'imagen'))));
    $check('llegan las fotos de la pregunta o de las alternativas', count($conFoto) >= 2
        && str_contains((string)($conFoto[0]['imagen'] ?? $conFoto[0]['opciones'][0]['imagen'] ?? ''), 'img/examenes/'), array_column($conFoto, 'imagen'));
    foreach ($armadoDe($t2B) as $n => $a) {
        $p = $pregunta($a['id']);
        $tec('B', "$url&accion=responder", ['n' => $n, 'r' => $p['tipo'] === 'orden' ? array_keys($p['opciones']) : $p['correcta']]);
    }
    [, $j] = $tec('B', "$url&accion=terminar", []);
    $check('todo correcto: 100 % y aprobado', ($j['status'] ?? '') === 'terminado' && (float)($j['resultado']['nota'] ?? 0) === 100.0 && !empty($j['resultado']['aprobado']), $j);
    $check('se guardó una fila por pregunta para el dashboard', (int)$pdo->query("SELECT COUNT(*) FROM examen_respuestas r JOIN examen_convocatoria_tecnicos ct ON ct.id = r.participacion_id
        WHERE ct.convocatoria_id = $conv AND ct.tecnico_id = $t2B AND r.correcta = 1")->fetchColumn() === 10, null);
    [, $j] = $tec('B', "$url&accion=empezar", []);
    [$b] = $tec('B', $url);
    $check('una sola oportunidad: ya no puede volver a rendirlo; al entrar ve su resultado', ($j['status'] ?? '') === 'terminado' && str_contains($b, 'data-vista="resultado"'), $j);
    [$b] = $tec('B-otro-equipo', $url, ['dni' => '99999962']);
    $check('si vuelve a poner su DNI: "Usted ya rindió este examen"', str_contains($b, 'Usted ya rindió este examen') && str_contains($b, 'name="dni"'), substr(strip_tags($b), 0, 300));

    echo "Examen: no aprobado y tiempo vencido\n";
    $tec('A', $url, ['dni' => '99999961']);
    $tec('A', "$url&accion=empezar", []);
    $primera = $armadoDe($t1A)[0];
    $p = $pregunta($primera['id']);
    $tec('A', "$url&accion=responder", ['n' => 0, 'r' => $p['tipo'] === 'orden' ? array_keys($p['opciones']) : $p['correcta']]);
    [, $j] = $http("$api?action=grupo&id=$conv");
    $vivo = array_column($j['data']['tecnicos'] ?? [], null, 'dni');
    $check('seguimiento en vivo: A en curso (1 de 10, con tiempo), B terminado, C falta', ($vivo['99999961']['estado'] ?? '') === 'en_curso'
        && ($vivo['99999961']['respondidas'] ?? 0) === 1 && ($vivo['99999961']['preguntas'] ?? 0) === 10 && ($vivo['99999961']['restan'] ?? 0) > 500
        && ($vivo['99999962']['estado'] ?? '') === 'terminado' && ($vivo['99999964']['estado'] ?? '') === 'falta' && ($j['data']['estado'] ?? '') === 'activo', $vivo);
    [, $j] = $tec('A', "$url&accion=terminar", []);
    $check('con 1 de 10: 10 % y no aprobado, con temas para reforzar', ($j['status'] ?? '') === 'terminado' && (float)($j['resultado']['nota'] ?? -1) === 10.0
        && empty($j['resultado']['aprobado']) && count($j['resultado']['reforzar'] ?? []) > 0, $j);

    for ($i = 0; $i < 5; $i++) $tec('intruso', $url, ['dni' => '1111111' . $i]);
    [$b] = $tec('intruso', $url, ['dni' => '99999961']);
    $check('tras 5 DNI equivocados se bloquea por 15 minutos (aunque luego sea correcto)', str_contains($b, 'Espera 15 minutos'), substr(strip_tags($b), 0, 300));
    // Se quita el bloqueo (mismo equipo) para que entre C.
    foreach (["sgs-examen|{$conv}|::1", "sgs-examen|{$conv}|127.0.0.1", "sgs-examen|{$conv}"] as $huella) $pdo->prepare('DELETE FROM login_attempts WHERE fingerprint = :f')->execute([':f' => hash('sha256', $huella)]);
    $tec('C', $url, ['dni' => '99999964']);
    $tec('C', "$url&accion=empezar", []);
    $pdo->exec("UPDATE examen_convocatoria_tecnicos SET inicio_en = NOW() - INTERVAL 11 MINUTE WHERE convocatoria_id = $conv AND tecnico_id = $t1C");
    [, $j] = $tec('C', "$url&accion=responder", ['n' => 0, 'r' => [0]]);
    $check('pasado el tiempo ya no acepta respuestas: se califica lo que había', ($j['status'] ?? '') === 'terminado' && (float)($j['resultado']['nota'] ?? -1) === 0.0, $j);
    [$b] = $tec('nuevo-equipo', $url);
    $check('cuando todos rindieron, el link queda cerrado', str_contains($b, 'Examen cerrado') && !str_contains($b, 'name="dni"'), substr(strip_tags($b), 0, 300));


    echo "Seguimiento y anulación\n";
    [, $j] = $http("$api?action=grupos");
    $fila = array_values(array_filter($j['data'] ?? [], fn($c) => (int)$c['id'] === $conv))[0] ?? [];
    $check('el historial muestra cuántos rindieron y aprobaron, y "Todos rindieron"', (int)($fila['total'] ?? 0) === 3 && (int)($fila['rindieron'] ?? 0) === 3
        && (int)($fila['aprobados'] ?? 0) === 1 && ($fila['estado'] ?? '') === 'completo', $fila);
    [, $j] = $http("$api?action=grupo&id=$conv");
    $check('el detalle lista a los técnicos con su nota', count($j['data']['tecnicos'] ?? []) === 3 && count(array_filter($j['data']['tecnicos'] ?? [], fn($t) => $t['nota'] !== null)) === 3, $j);

    echo "Examen rendido de un técnico (para reforzar)\n";
    $partA = (int)$pdo->query("SELECT id FROM examen_convocatoria_tecnicos WHERE convocatoria_id = $conv AND tecnico_id = $t1A")->fetchColumn();
    [, $j] = $http("$api?action=examen_tecnico&id=$partA");
    $pregs = $j['data']['preguntas'] ?? [];
    $falladas = array_values(array_filter($pregs, fn($p) => !$p['acierto']));
    $check('el supervisor ve las 10 preguntas, primero las 9 falladas', count($pregs) === 10 && count($falladas) === 9 && !empty($pregs[9]['acierto']), count($falladas));
    $conCorrecta = array_filter($pregs, fn($p) => $p['tipo'] === 'orden' || array_filter(array_column($p['opciones'], 'correcta')));
    $check('cada pregunta muestra cuál era la correcta y qué marcó', count($conCorrecta) === 10 && count(array_filter(array_column($pregs[9]['opciones'], 'marcada'))) > 0
        && count($j['data']['resultado']['reforzar'] ?? []) > 0, $pregs[9] ?? null);
    [, $j] = $http("$api?action=examen_tecnico&id=999999999");
    $check('un examen que no existe no se muestra', ($j['status'] ?? '') === 'error', $j);

    echo "Referentes: trabajo en altura + manejo defensivo\n";
    [, $j] = $http("$api?action=grupo_generar", ['lider_ids' => [$t1F], 'referentes' => ['manejo', 'altura']]);
    $convMix = (int)($j['data']['id'] ?? 0);
    $check('el link guarda los dos referentes y su título', $pdo->query("SELECT CONCAT(examen, '|', titulo) FROM examen_convocatorias WHERE id = $convMix")->fetchColumn()
        === 'altura+manejo|Seguridad: trabajo en altura y manejo defensivo', $j);
    $bancoMix = sgsExamenBanco('altura+manejo');
    $armadoMix = sgsArmarExamen($bancoMix);
    $refs = array_count_values(array_map(fn($a) => sgsPreguntaDelBanco($bancoMix, $a['id'])['referente'], $armadoMix));
    $check('el examen mezclado reparte 5 y 5', ($refs['altura'] ?? 0) === 5 && ($refs['manejo'] ?? 0) === 5, $refs);
    [, $j] = $http("$api?action=dashboard_tabla&examen=manejo");
    $check('el dashboard filtra por referente (links que lo incluyen)', ($j['data']['total'] ?? -1) === 1, $j['data']['total'] ?? $j);
    $pdo->exec("DELETE FROM examen_convocatorias WHERE id = $convMix");

    echo "Borrar exámenes\n";
    $partB = (int)$pdo->query("SELECT id FROM examen_convocatoria_tecnicos WHERE convocatoria_id = $conv AND tecnico_id = $t2B")->fetchColumn();
    [, $j] = $http("$api?action=resultado_borrar", ['id' => $partB]);
    $check('sin el permiso "Borrar exámenes" no puede borrar', ($j['status'] ?? '') === 'error' && ($j['_http'] ?? 0) === 403, $j);
    // Perfil de prueba igual al del supervisor, más "Borrar exámenes".
    $supId = (int)$pdo->query("SELECT id FROM usuarios WHERE dni = '99999931'")->fetchColumn();
    $perfilSup = (int)$pdo->query("SELECT COALESCE(u.perfil_id, (SELECT b.id FROM perfiles b WHERE b.rol_base = u.rol ORDER BY b.id LIMIT 1)) FROM usuarios u WHERE u.id = $supId")->fetchColumn();
    $pdo->exec("INSERT INTO perfiles (nombre, codigo, descripcion, rol_base, alcance, fecha_registro) VALUES ('Prueba borrar examenes', 'PBEXAM', 'Prueba', 'Supervisor', 'zonas', NOW())");
    $perfilBorrar = (int)$pdo->lastInsertId();
    $pdo->exec("INSERT INTO perfil_permisos (perfil_id, permiso) SELECT $perfilBorrar, permiso FROM perfil_permisos WHERE perfil_id = $perfilSup");
    $pdo->exec("INSERT IGNORE INTO perfil_permisos (perfil_id, permiso) VALUES ($perfilBorrar, 'examenes.purge')");
    $pdo->exec("UPDATE usuarios SET perfil_id = $perfilBorrar WHERE id = $supId");
    [, $j] = $http("$api?action=resultado_borrar", ['id' => $partB]);
    $check('con el permiso borra el examen de un técnico (y sus respuestas)', ($j['status'] ?? '') === 'success'
        && !(int)$pdo->query("SELECT COUNT(*) FROM examen_convocatoria_tecnicos WHERE id = $partB")->fetchColumn()
        && !(int)$pdo->query("SELECT COUNT(*) FROM examen_respuestas WHERE participacion_id = $partB")->fetchColumn(), $j);
    [, $j] = $http("$api?action=grupo_generar", ['lider_ids' => [$t1C], 'referentes' => ['altura']]);
    $convPrueba = (int)($j['data']['id'] ?? 0);
    [, $j] = $http("$api?action=grupo_borrar", ['id' => $convPrueba]);
    $check('borra un link completo con sus técnicos', ($j['status'] ?? '') === 'success' && $convPrueba
        && !(int)$pdo->query("SELECT COUNT(*) FROM examen_convocatorias WHERE id = $convPrueba")->fetchColumn()
        && !(int)$pdo->query("SELECT COUNT(*) FROM examen_convocatoria_tecnicos WHERE convocatoria_id = $convPrueba")->fetchColumn(), $j);
    $pdo->exec("UPDATE usuarios SET perfil_id = $perfilSup WHERE id = $supId");
    echo "Dashboard de exámenes\n";
    [, $j] = $http("$api?action=dashboard&zona=PIURA&examen=altura");
    $k = $j['data']['kpis'] ?? [];
    $check('indicadores (sin el examen borrado): 2 convocados, 2 rindieron, 0 aprobados', ($k['convocados'] ?? 0) === 2 && ($k['rindieron'] ?? 0) === 2 && ($k['aprobados'] ?? -1) === 0, $k);
    $check('temas con más errores y notas por rango', count($j['data']['temas'] ?? []) > 0 && array_sum(array_column($j['data']['notas'] ?? [], 'cantidad')) === 2, $j['data']['notas'] ?? null);
    [, $j] = $http("$api?action=dashboard&zona=LA%20LIBERTAD");
    $check('el supervisor no ve técnicos de otra zona', ($j['data']['kpis']['convocados'] ?? -1) === 0, $j['data']['kpis'] ?? $j);
    [, $j] = $http("$api?action=dashboard_tabla&zona=PIURA&examen=altura");
    [, $j2] = $http("$api?action=dashboard_tabla&zona=PIURA&estado=aprobado");
    [, $j3] = $http("$api?action=dashboard_tabla&zona=PIURA&q=" . rawurlencode('APOYO B'));
    $check('la tabla llega por páginas y la filtra el servidor (resultado y búsqueda)', ($j['data']['total'] ?? 0) === 2 && count($j['data']['filas'] ?? []) === 2 && !empty($j['data']['filas'][0]['id'])
        && ($j2['data']['total'] ?? -1) === 0 && ($j3['data']['total'] ?? -1) === 0, [$j['data']['total'] ?? null, $j2['data']['total'] ?? null, $j3['data']['total'] ?? null]);
    [, $j] = $http("$api?action=dashboard&zona=PIURA");
    $check('el dashboard ya no envía la tabla completa (solo totales y gráficos)', !isset($j['data']['filas']) && ($j['data']['cuentas']['desaprobado'] ?? -1) === 2, $j['data']['cuentas'] ?? null);
    [$b] = $http("$api?action=dashboard_excel&zona=PIURA");
    $check('descarga el Excel de resultados', str_starts_with($b, 'PK'), substr($b, 0, 80));
    [$pg] = $http("$base/index.php?page=examenes");
    $check('la pantalla Exámenes abre para el supervisor directo', str_contains($pg, 'id="exd"') && str_contains($pg, 'examenes.js'), null);

    [, $j] = $http("$api?action=grupo_anular", ['id' => $conv]);
    [$b] = $tec('nuevo', $url);
    $check('cerrado por el supervisor: el link ya no deja entrar', ($j['status'] ?? '') === 'success' && str_contains($b, 'Tu supervisor cerró este link'), $j);
    // Otro link de una cuadrilla: el supervisor lo cierra sin que nadie rinda → "No rindió".
    [, $j] = $http("$api?action=grupo_generar", ['lider_ids' => [$t1C], 'referentes' => ['altura']]);
    $conv2 = (int)($j['data']['id'] ?? 0);
    [, $j] = $http("$api?action=grupo_generar", ['lider_ids' => [$t1C, $t1F], 'referentes' => ['altura']]);
    $conv3 = (int)($j['data']['id'] ?? 0);
    $check('el link nuevo cierra el anterior de los mismos técnicos (y avisa)', str_contains($j['message'] ?? '', 'Se cerró el link anterior')
        && $pdo->query("SELECT anulado_en IS NOT NULL FROM examen_convocatorias WHERE id = $conv2")->fetchColumn() == 1, $j['message'] ?? $j);
    [, $j] = $http("$api?action=grupo_generar", ['lider_ids' => [$t1C], 'referentes' => ['altura']]);
    $check('un link más grande no se cierra al generar el de una sola cuadrilla', !str_contains($j['message'] ?? '', 'Se cerró')
        && $pdo->query("SELECT anulado_en IS NULL FROM examen_convocatorias WHERE id = $conv3")->fetchColumn() == 1, $j['message'] ?? $j);
    $conv2 = (int)($j['data']['id'] ?? 0);
    $http("$api?action=grupo_anular", ['id' => $conv2]);
    [, $j] = $http("$api?action=grupo&id=$conv2");
    [, $j2] = $http("$api?action=dashboard_tabla&zona=PIURA&estado=no_rindio");
    $check('link cerrado: quien no entró queda como "No rindió"', ($j['data']['estado'] ?? '') === 'anulado' && ($j['data']['tecnicos'][0]['estado'] ?? '') === 'falta'
        && ($j2['data']['total'] ?? 0) === 2 && ($j2['data']['filas'][0]['estado'] ?? '') === 'no_rindio', [$j['data']['estado'] ?? null, $j2['data']['total'] ?? null]);
} catch (Throwable $e) {
    $check('sin excepciones', false, $e->getMessage() . ' @' . $e->getLine());
} finally {
    $cleanup();
    foreach ($jarsTec as $j) @unlink($j);
}
echo "\n{$ok} correctas, {$fail} con error. Usuario, técnicos y links de prueba eliminados.\n";
exit($fail ? 1 : 0);
