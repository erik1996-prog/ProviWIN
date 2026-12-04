<?php
// 02_BACKEND/src/config/tecnicos_lideres.php - Carga de técnicos líderes (T1) por Excel (2026-10-15).
// El archivo trae dos columnas: técnico líder (con su nomenclatura, p. ej. "P 4 DOMINION SGI JUAN PEREZ") y partner.
//   - Ya existe con el mismo nombre        → sin cambios (si estaba inhabilitado, se reactiva; si cambió de partner, se actualiza).
//   - Misma persona con otra nomenclatura  → se actualiza el nombre (la nomenclatura cambia al inicio, la persona no).
//   - No existe                            → se agrega como técnico líder habilitado.
//   - Habilitado en el sistema y ausente del archivo → se inhabilita (no se borra: conserva su historial).
// Lista negra no se toca. Primero se muestra la vista previa; se aplica solo cuando el administrador confirma.
// Zona (2026-10-15): tercera columna opcional PROVINCIA. Se busca su departamento (config/zonas_peru.php) y se guardan los
// dos; si el técnico ya tenía otra zona, se actualiza (los técnicos cambian de zona). Sin provincia, la zona no se toca.
require_once __DIR__ . '/excel_lector.php';
require_once __DIR__ . '/zonas_peru.php';

/** Nombre tal como se guarda: mayúsculas y un solo espacio. */
function sgsNombreLider(string $nombre): string {
    return mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $nombre)), 'UTF-8');
}

/**
 * Registra un técnico nuevo (2026-10-29): líder (T1, $tipo 1) o de apoyo (T2, $tipo 2). La usan el formulario de supervisión
 * (T2 nuevo), el editor de cuadrillas (T2 nuevo) y "Nuevo técnico" de Técnicos y cuadrillas, con las mismas reglas: nombre,
 * DNI de 8 dígitos y único, celular de 9 dígitos (opcional), partner activo y que la persona no esté ya registrada.
 * Devuelve su id; si algo no cumple, lanza Exception con el motivo.
 */
function sgsRegistrarTecnico(PDO $pdo, int $tipo, string $nombre, string $dni, int $partnerId, ?string $departamento, ?string $provincia, ?string $celular = null, int $empresaId = 1): int {
    // 2026-11-30 (pedido del usuario): un T1 con un DNI que ya es de otro T1 es la misma persona que cambió de nomenclatura (pasó
    // de SGA a SGI, a Postventa…): se actualiza ese registro (nombre, partner, zona y queda habilitado) y conserva su historial.
    // 2026-12-03: $empresaId = operadora de la cuadrilla (WIN=1, Ultra=2, Perú Fibra=3); solo aplica a los líderes (T1).
    if ($tipo === 1 && preg_match('/^\d{8}$/', trim($dni))) {
        $st = $pdo->prepare("SELECT id FROM tecnicos WHERE dni = :dni AND COALESCE(tipo_tecnico, 1) = 1 AND estado_operativo <> 'Blacklist' LIMIT 1");
        $st->execute([':dni' => trim($dni)]);
        if ($mismo = (int)$st->fetchColumn()) {
            [$nombre, $dni, $celular] = sgsValidarDatosTecnico($pdo, 1, $nombre, $dni, $partnerId, $celular, $mismo);
            $pdo->prepare("UPDATE tecnicos SET nombre_tecnico = :n, partner_id = :p, empresa_id = :emp, departamento = COALESCE(:dep, departamento), provincia = COALESCE(:prov, provincia),
                    celular = COALESCE(:cel, celular), estado_operativo = 'Habilitado' WHERE id = :id")
                ->execute([':n' => $nombre, ':p' => $partnerId, ':emp' => $empresaId, ':dep' => $departamento ?: null, ':prov' => $provincia ?: null, ':cel' => $celular ?: null, ':id' => $mismo]);
            return $mismo;
        }
    }
    [$nombre, $dni, $celular] = sgsValidarDatosTecnico($pdo, $tipo, $nombre, $dni, $partnerId, $celular);
    $pdo->prepare("INSERT INTO tecnicos (nombre_tecnico, dni, celular, tipo_tecnico, estado_operativo, partner_id, empresa_id, departamento, provincia, fecha_registro)
            VALUES (:n, :dni, :cel, :tipo, 'Habilitado', :p, :emp, :dep, :prov, NOW())")
        ->execute([':n' => $nombre, ':dni' => $dni, ':cel' => $celular ?: null, ':tipo' => $tipo === 1 ? 1 : 2, ':p' => $partnerId, ':emp' => $tipo === 1 ? $empresaId : 1, ':dep' => $departamento ?: null, ':prov' => $provincia ?: null]);
    return (int)$pdo->lastInsertId();
}

/** Operadora (empresa) válida y activa para una cuadrilla (2026-12-03): WIN=1, Ultra=2, Perú Fibra=3. Devuelve su id; si no, lanza Exception. */
function sgsOperadoraValida(PDO $pdo, int $empresaId): int {
    $st = $pdo->prepare('SELECT id FROM empresas WHERE id = :id AND estado = 1');
    $st->execute([':id' => $empresaId]);
    $id = (int)$st->fetchColumn();
    if (!$id) throw new Exception('Elija una operadora válida (WIN, Ultra o Perú Fibra).');
    return $id;
}

/**
 * Técnico de apoyo (T2) que pasa a técnico líder (T1) (2026-11-11): se usa el mismo registro, así conserva su DNI y su
 * historial (supervisiones y exámenes). Toma la nomenclatura, el partner y la zona nuevos, queda Habilitado (aunque lo
 * hubieran "eliminado": con historial quedaba Inhabilitado) y sale de la cuadrilla donde era T2. Devuelve su id.
 */
function sgsPromoverT2aT1(PDO $pdo, int $id, string $nombre, int $partnerId, ?string $departamento, ?string $provincia, ?string $celular = null): int {
    $st = $pdo->prepare('SELECT dni, celular FROM tecnicos WHERE id = :id AND tipo_tecnico = 2');
    $st->execute([':id' => $id]);
    $t2 = $st->fetch(PDO::FETCH_ASSOC);
    if (!$t2) throw new Exception('Ese técnico de apoyo ya no existe.');
    [$nombre, , $celular] = sgsValidarDatosTecnico($pdo, 1, $nombre, (string)$t2['dni'], $partnerId, $celular, $id);
    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE tecnicos SET apoyo_id = NULL WHERE apoyo_id = :id')->execute([':id' => $id]);
        $pdo->prepare("UPDATE tecnicos SET tipo_tecnico = 1, nombre_tecnico = :n, partner_id = :p, departamento = :dep, provincia = :prov,
                celular = COALESCE(:cel, celular), estado_operativo = 'Habilitado', fecha_actualizacion = NOW() WHERE id = :id")
            ->execute([':n' => $nombre, ':p' => $partnerId, ':dep' => $departamento ?: null, ':prov' => $provincia ?: null, ':cel' => $celular ?: null, ':id' => $id]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    return $id;
}

/**
 * Une a una persona registrada dos veces, como T1 (con nomenclatura) y como T2 (2026-11-11). Queda un solo registro: el del
 * T1 si $quedaT1, o el del T2. Recibe el historial del otro (supervisiones, exámenes y documentos) y su celular si le falta,
 * queda Habilitado (salvo lista negra) y el otro registro se borra. Si queda como T2, la cuadrilla que tenía como líder se
 * deshace (su T2 y su vehículo quedan libres). DNI: si los dos tienen y son distintos, el usuario elige con cuál se queda
 * ($dniDe 't1' o 't2', 2026-11-11); si solo uno tiene, queda ese. Devuelve el id que queda.
 */
function sgsUnirTecnicos(PDO $pdo, int $t1Id, int $t2Id, bool $quedaT1, ?string $dniDe = null): int {
    $st = $pdo->prepare('SELECT id, tipo_tecnico, dni, celular, estado_operativo FROM tecnicos WHERE id IN (:a, :b)');
    $st->execute([':a' => $t1Id, ':b' => $t2Id]);
    $filas = array_column($st->fetchAll(PDO::FETCH_ASSOC), null, 'id');
    if ($t1Id === $t2Id || !isset($filas[$t1Id], $filas[$t2Id]) || (int)$filas[$t1Id]['tipo_tecnico'] === 2 || (int)$filas[$t2Id]['tipo_tecnico'] !== 2) {
        throw new Exception('Elija un técnico líder (T1) y un técnico de apoyo (T2) distintos.');
    }
    [$queda, $sale] = $quedaT1 ? [$filas[$t1Id], $filas[$t2Id]] : [$filas[$t2Id], $filas[$t1Id]];
    $q = (int)$queda['id']; $s = (int)$sale['id'];
    $dniT1 = trim((string)$filas[$t1Id]['dni']); $dniT2 = trim((string)$filas[$t2Id]['dni']);
    if ($dniT1 !== '' && $dniT2 !== '' && $dniT1 !== $dniT2 && !in_array($dniDe, ['t1', 't2'], true)) throw new Exception("Tienen DNI distintos ({$dniT1} y {$dniT2}): elija con cuál se queda.");
    $dni = ($dniDe === 't2' ? $dniT2 : ($dniDe === 't1' ? $dniT1 : '')) ?: ($dniT1 ?: $dniT2);
    $listaNegra = in_array('Blacklist', [$queda['estado_operativo'], $sale['estado_operativo']], true);
    $pdo->beginTransaction();
    try {
        foreach (['supervisiones' => ['tecnico1_id', 'tecnico2_id'], 'examen_convocatoria_tecnicos' => ['tecnico_id'], 'examen_enlaces' => ['tecnico_id'],
                  'documentos_vencimiento' => ['tecnico_id', 'lider_id']] as $tabla => $columnas) {
            foreach ($columnas as $c) $pdo->prepare("UPDATE `$tabla` SET `$c` = :q WHERE `$c` = :s")->execute([':q' => $q, ':s' => $s]);
        }
        // Si queda como T2, sigue en la cuadrilla donde el otro registro era T2; si queda como T1, nadie lo tiene de apoyo.
        $pdo->prepare('UPDATE tecnicos SET apoyo_id = ' . ($quedaT1 ? 'NULL' : ':q') . ' WHERE apoyo_id = :s')->execute($quedaT1 ? [':s' => $s] : [':q' => $q, ':s' => $s]);
        $pdo->prepare('DELETE FROM tecnicos WHERE id = :s')->execute([':s' => $s]);
        $pdo->prepare('UPDATE tecnicos SET dni = :dni, celular = COALESCE(NULLIF(celular, \'\'), :cel), estado_operativo = :e, fecha_actualizacion = NOW() WHERE id = :q')
            ->execute([':dni' => $dni ?: null, ':cel' => $sale['celular'] ?: null, ':e' => $listaNegra ? 'Blacklist' : 'Habilitado', ':q' => $q]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    return $q;
}

/**
 * Técnico líder (T1) que pasa a técnico de apoyo (T2) (2026-11-11): mismo registro (conserva su historial), con el nombre de la
 * persona sin la nomenclatura; su cuadrilla se deshace (su T2 y su vehículo quedan libres).
 */
function sgsPasarT1aT2(PDO $pdo, int $id): string {
    $st = $pdo->prepare('SELECT nombre_tecnico FROM tecnicos WHERE id = :id AND COALESCE(tipo_tecnico, 1) = 1');
    $st->execute([':id' => $id]);
    $nombre = $st->fetchColumn();
    if ($nombre === false) throw new Exception('Ese técnico líder ya no existe.');
    $persona = sgsPersonaLider((string)$nombre);
    $st = $pdo->prepare('SELECT 1 FROM tecnicos WHERE nombre_tecnico = :n AND id <> :id');
    $st->execute([':n' => $persona, ':id' => $id]);
    if ($st->fetchColumn()) throw new Exception("Ya hay un técnico registrado como {$persona}: es la misma persona; únalos desde la ventana de ese técnico de apoyo.");
    $pdo->prepare('UPDATE tecnicos SET tipo_tecnico = 2, nombre_tecnico = :n, apoyo_id = NULL, vehiculo_id = NULL, fecha_actualizacion = NOW() WHERE id = :id')
        ->execute([':n' => $persona, ':id' => $id]);
    return $persona;
}

/**
 * Reglas comunes para registrar o pasar a T1 un técnico: nombre, DNI de 8 dígitos y único, celular de 9 dígitos (opcional),
 * partner activo y que la persona no esté ya registrada. $propioId: el registro que se está cambiando (no cuenta como otro).
 * Devuelve [nombre, dni, celular] limpios; si algo no cumple, lanza Exception con el motivo.
 */
function sgsValidarDatosTecnico(PDO $pdo, int $tipo, string $nombre, string $dni, int $partnerId, ?string $celular, int $propioId = 0): array {
    $nombre = sgsNombreLider($nombre);
    $quien = $tipo === 1 ? 'técnico líder' : 'técnico de apoyo';
    // El líder lleva su nomenclatura (p. ej. "P 1 KAJOMI SGI JUAN PEREZ"): admite números; el de apoyo, solo letras.
    if (mb_strlen($nombre) < 5 || mb_strlen($nombre) > 120 || !preg_match($tipo === 1 ? '/^[\p{L}\d .\'-]+$/u' : '/^[\p{L} .\'-]+$/u', $nombre)) {
        throw new Exception("Escriba los nombres y apellidos del {$quien} (de 5 a 120 caracteres" . ($tipo === 1 ? ').' : ', solo letras).'));
    }
    $dni = trim($dni);
    if (!preg_match('/^\d{8}$/', $dni)) throw new Exception("El DNI del {$quien} debe tener 8 dígitos.");
    $celular = preg_replace('/\D/', '', (string)$celular);
    if ($celular !== '' && !preg_match('/^9\d{8}$/', $celular)) throw new Exception("El celular del {$quien} debe tener 9 dígitos y empezar con 9.");
    $st = $pdo->prepare("SELECT nombre_partner FROM partners WHERE id = :id AND estado = 1 AND UPPER(TRIM(nombre_partner)) NOT IN ('WIN', 'WIN DIRECTO')");
    $st->execute([':id' => $partnerId]);
    if (!$st->fetchColumn()) throw new Exception('Elija un partner activo.');
    $st = $pdo->prepare('SELECT t.nombre_tecnico, t.tipo_tecnico, p.nombre_partner FROM tecnicos t LEFT JOIN partners p ON p.id = t.partner_id WHERE t.dni = :dni AND t.id <> :propio LIMIT 1');
    $st->execute([':dni' => $dni, ':propio' => $propioId]);
    if ($otro = $st->fetch(PDO::FETCH_ASSOC)) {
        if ($tipo === 2 && (int)$otro['tipo_tecnico'] !== 2) { // 2026-11-11
            throw new Exception("Ese DNI es del técnico líder (T1) {$otro['nombre_tecnico']}. Pida al administrador que lo pase a técnico de apoyo (T2) en Técnicos y cuadrillas.");
        }
        $rol = (int)$otro['tipo_tecnico'] === 2 ? 'técnico de apoyo' : 'técnico líder';
        throw new Exception("El DNI ya está registrado como {$rol}: {$otro['nombre_tecnico']}" . ($otro['nombre_partner'] ? " ({$otro['nombre_partner']})" : '') . '.');
    }
    $st = $pdo->prepare('SELECT nombre_tecnico FROM tecnicos WHERE nombre_tecnico = :n AND id <> :propio LIMIT 1');
    $st->execute([':n' => $nombre, ':propio' => $propioId]);
    if ($st->fetchColumn()) throw new Exception('Ya existe un técnico con ese nombre. Búsquelo en la lista.');
    if ($tipo === 1) { // la misma persona con otra nomenclatura ("P 4 DOMINION SGI JUAN PEREZ" = "P 12 OLMA SGA JUAN PEREZ")
        $st = $pdo->prepare('SELECT nombre_tecnico FROM tecnicos WHERE COALESCE(tipo_tecnico, 1) = 1 AND id <> :propio');
        $st->execute([':propio' => $propioId]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $existente) {
            if (sgsPersonaLider($existente) === sgsPersonaLider($nombre)) throw new Exception("Esa persona ya está registrada como técnico líder: {$existente}. Corríjala con el lápiz de su fila.");
        }
    }
    return [$nombre, $dni, $celular];
}
/**
 * La persona detrás de la nomenclatura, para reconocerla aunque cambie el inicio:
 * "P 4 DOMINION SGI JUAN PEREZ" y "P 12 OLMA SGA JUAN PEREZ" → "JUAN PEREZ".
 */
// 2026-11-30: también las nomenclaturas de Lima (K 4…, D 2…, O 1…) y las que no dicen SGI/SGA (Postventa: «K 1 TRASLADO BMP
// MARCOS CUELLAR CAMPOS» = «K 7 BMP SGA MARCOS CUELLAR CAMPOS» → «MARCOS CUELLAR CAMPOS»). Se quitan, desde el inicio, las
// palabras de la nomenclatura: tipo de trabajo, nombres de partners y SGI/SGA.
function sgsPersonaLider(string $nombre): string {
    static $palabras = null;
    if ($palabras === null) {
        $palabras = array_flip(['TRASLADO', 'MOTOWIN', 'POSTVENTA', 'M&D', 'D&M', 'SGI', 'SGA', 'INSTALACION', 'INSTALACIONES', 'AVERIA', 'AVERIAS']);
        try {
            if (class_exists('Database')) foreach (Database::getConnection()->query('SELECT nombre_partner FROM partners')->fetchAll(PDO::FETCH_COLUMN) as $p)
                foreach (preg_split('/\s+/u', normalizeImportText((string)$p)) as $w) if ($w !== '') $palabras[$w] = 1;
        } catch (Throwable $e) { /* sin la lista de partners, igual se quitan las palabras fijas */ }
    }
    $n = normalizeImportText($nombre);
    $sin = trim((string)preg_replace('/^[A-Z]\s*\d+\s+/u', '', $n));
    if (preg_match('/^(?:.*\s)?SG[IA]\s+(.+)$/u', $sin, $m)) $sin = $m[1];   // con SGI/SGA: la persona va después
    $t = preg_split('/\s+/u', $sin);
    while (count($t) > 1 && isset($palabras[$t[0]])) array_shift($t);
    $persona = trim(implode(' ', $t));
    return $persona !== '' ? $persona : $n;
}

/** Filas del Excel → [['fila' => n, 'nombre' => …, 'partner' => …, 'provincia' => …]]. Reconoce encabezados o toma las tres primeras columnas. */
function sgsLeerExcelLideres(string $ruta): array {
    $filas = readXlsxRows($ruta);
    $colNombre = 0; $colPartner = 1; $colZona = 2; $inicio = null;
    foreach (array_slice($filas, 0, 10, true) as $num => $valores) {
        $nombre = $partner = $zona = null;
        foreach ($valores as $c => $v) {
            $t = normalizeImportText((string)$v);
            if ($t === '') continue;
            if ($partner === null && preg_match('/PARTNER|PROVEEDOR|PROVEEDEOR|EMPRESA|CONTRATA/', $t)) $partner = $c;
            elseif ($zona === null && preg_match('/PROVINCIA|ZONA|DEPARTAMENTO|SEDE|CIUDAD|UBICACION/', $t)) $zona = $c;
            elseif ($nombre === null && preg_match('/TECNICO|CUADRILLA|NOMBRE|LIDER|T1/', $t)) $nombre = $c;
        }
        if ($nombre !== null && $partner !== null) { $colNombre = $nombre; $colPartner = $partner; $colZona = $zona; $inicio = $num; break; }
    }
    $resultado = [];
    foreach ($filas as $num => $valores) {
        if ($inicio !== null && $num <= $inicio) continue;
        $a = trim((string)($valores[$colNombre] ?? '')); $b = trim((string)($valores[$colPartner] ?? ''));
        if ($a === '' && $b === '') continue;
        // Sin encabezados y con las columnas al revés: la nomenclatura ("P 3 …") identifica al técnico.
        if ($inicio === null && preg_match('/^P\s*\d+\s/i', $b) && !preg_match('/^P\s*\d+\s/i', $a)) [$a, $b] = [$b, $a];
        // Una primera fila de títulos que no se reconoció.
        if ($inicio === null && !$resultado && preg_match('/TECNICO|CUADRILLA|NOMBRE|LIDER/', normalizeImportText($a))) continue;
        $z = $colZona !== null ? trim((string)($valores[$colZona] ?? '')) : '';
        $resultado[] = ['fila' => (int)$num, 'nombre' => sgsNombreLider($a), 'partner' => trim($b), 'provincia' => $z];
    }
    return $resultado;
}

/** Busca el partner por nombre: exacto o, si no, el único que coincide en parte ("DATANTENNA" ↔ "DATANTENNA SGI"). */
function sgsPartnerPorNombre(array $partners, string $texto): ?array {
    $t = normalizeImportText($texto);
    if ($t === '') return null;
    foreach ($partners as $p) if (normalizeImportText($p['nombre_partner']) === $t) return $p;
    $parecidos = array_values(array_filter($partners, static function ($p) use ($t) {
        $n = normalizeImportText($p['nombre_partner']);
        return str_contains($n, $t) || str_contains($t, $n);
    }));
    return count($parecidos) === 1 ? $parecidos[0] : null;
}

/** "TRUJILLO · LA LIBERTAD" (solo el departamento si la provincia se llama igual o falta; — si no tiene zona). */
function sgsTextoZona(?string $provincia, ?string $departamento): string {
    $p = trim((string)$provincia); $d = trim((string)$departamento);
    if ($d === '') return '—';
    return $p !== '' && normalizeImportText($p) !== normalizeImportText($d) ? "$p · $d" : $d;
}

/** Calcula (y si $aplicar, ejecuta) los cambios. Devuelve el resumen para la vista previa. */
// $alcance (2026-11-30): si se pasa, solo se inhabilitan los líderes que cumplen esa condición (Phoenix actualiza una empresa a la vez).
function sgsImportarLideres(PDO $pdo, array $filas, bool $aplicar, int $actorId, ?callable $alcance = null): array {
    $partners = $pdo->query("SELECT id, nombre_partner FROM partners WHERE estado = 1")->fetchAll(PDO::FETCH_ASSOC);
    // 2026-12-03: la carga (Excel o Phoenix) solo mira y toca las cuadrillas de WIN (empresa_id = 1); las de Ultra y Perú Fibra
    // son manuales y nunca se crean, renombran ni inhabilitan por una sincronización.
    $lideres = $pdo->query("SELECT t.id, t.nombre_tecnico, t.partner_id, t.estado_operativo, t.provincia, t.departamento, p.nombre_partner
        FROM tecnicos t LEFT JOIN partners p ON p.id = t.partner_id WHERE COALESCE(t.tipo_tecnico, 1) = 1 AND COALESCE(t.empresa_id, 1) = 1")->fetchAll(PDO::FETCH_ASSOC);
    $otrosNombres = array_flip(array_map('sgsNombreLider', $pdo->query("SELECT nombre_tecnico FROM tecnicos WHERE tipo_tecnico = 2")->fetchAll(PDO::FETCH_COLUMN)));
    $porNombre = []; $porPersona = [];
    foreach ($lideres as $l) {
        $porNombre[sgsNombreLider($l['nombre_tecnico'])] = $l;
        $porPersona[sgsPersonaLider($l['nombre_tecnico'])][] = $l;
    }

    $r = ['nuevos' => [], 'actualizados' => [], 'reactivados' => [], 'desactivar' => [], 'lista_negra' => [], 'observadas' => [], 'sin_cambios' => 0, 'validas' => 0,
        'cambios_zona' => [], 'zona_no_reconocida' => [], 'por_departamento' => [], 'sin_zona' => 0];
    $zonas = []; // provincia normalizada => zona (o null), para no buscar dos veces
    $usados = []; $vistos = []; $acciones = [];
    $enArchivo = array_flip(array_column($filas, 'nombre'));
    foreach ($filas as $f) {
        $nombre = $f['nombre'];
        if ($nombre === '' || mb_strlen($nombre) < 5) { $r['observadas'][] = ['fila' => $f['fila'], 'nombre' => $nombre ?: '—', 'motivo' => 'Falta el nombre del técnico.']; continue; }
        if (mb_strlen($nombre) > 255) { $r['observadas'][] = ['fila' => $f['fila'], 'nombre' => mb_substr($nombre, 0, 60) . '…', 'motivo' => 'El nombre es demasiado largo.']; continue; }
        $partner = sgsPartnerPorNombre($partners, $f['partner']);
        // Sin partner en el archivo, pero el técnico ya existe con ese nombre: conserva el suyo (p. ej. uno sin partner).
        if (!$partner && $f['partner'] === '' && isset($porNombre[$nombre])) {
            $partner = ['id' => $porNombre[$nombre]['partner_id'], 'nombre_partner' => $porNombre[$nombre]['nombre_partner'] ?? '—'];
        }
        if (!$partner) { $r['observadas'][] = ['fila' => $f['fila'], 'nombre' => $nombre, 'motivo' => $f['partner'] === '' ? 'Falta el partner.' : "El partner \"{$f['partner']}\" no está registrado."]; continue; }
        if (isset($vistos[$nombre])) { $r['observadas'][] = ['fila' => $f['fila'], 'nombre' => $nombre, 'motivo' => "Repetido en el archivo (fila {$vistos[$nombre]})."]; continue; }
        $vistos[$nombre] = $f['fila'];
        // Zona de la fila: null = no trae provincia o no se reconoce (la zona del técnico no se toca).
        $zona = null; $prov = trim((string)($f['provincia'] ?? ''));
        if ($prov !== '') {
            $clave = normalizeImportText($prov);
            if (!array_key_exists($clave, $zonas)) $zonas[$clave] = sgsZonaDesdeProvincia($prov, $pdo);
            $zona = $zonas[$clave];
            if (!$zona) $r['zona_no_reconocida'][] = ['fila' => $f['fila'], 'nombre' => $nombre, 'provincia' => $prov];
        }
        if ($zona) $r['por_departamento'][$zona['departamento']] = ($r['por_departamento'][$zona['departamento']] ?? 0) + 1;
        else $r['sin_zona']++;

        $existente = $porNombre[$nombre] ?? null;
        if (!$existente) {
            // Misma persona con otra nomenclatura: si hay varias, se prefiere la del mismo partner.
            // No se toma a un técnico que viene en el archivo con su propio nombre (ese se reconoce en su fila).
            $libre = static fn($l) => !isset($usados[$l['id']]) && !isset($enArchivo[sgsNombreLider($l['nombre_tecnico'])]);
            $persona = sgsPersonaLider($nombre);
            $candidatos = array_values(array_filter($porPersona[$persona] ?? [], $libre));
            // Nomenclatura sin "SGI/SGA" (p. ej. "P 1 TRASLADO VISUAL DANY …"): la persona es el final del nombre.
            if (!$candidatos && substr_count($persona, ' ') >= 2) { // al menos 3 palabras, para no confundir nombres cortos
                foreach ($porPersona as $clave => $lista) {
                    if ($clave !== $persona && (str_ends_with(' ' . $clave, ' ' . $persona) || str_ends_with(' ' . $persona, ' ' . $clave)) && substr_count($clave, ' ') >= 2) {
                        foreach ($lista as $l) if ($libre($l)) $candidatos[] = $l;
                    }
                }
            }
            if (count($candidatos) > 1) $candidatos = array_values(array_filter($candidatos, static fn($l) => (int)$l['partner_id'] === (int)$partner['id'])) ?: $candidatos;
            if (count($candidatos) > 1) { $r['observadas'][] = ['fila' => $f['fila'], 'nombre' => $nombre, 'motivo' => 'Hay más de un técnico con ese nombre en el sistema; corríjalo a mano en Cuadrillas.']; continue; }
            $existente = $candidatos[0] ?? null;
        }
        if ($existente && isset($usados[$existente['id']])) { $r['observadas'][] = ['fila' => $f['fila'], 'nombre' => $nombre, 'motivo' => 'Corresponde al mismo técnico que otra fila del archivo.']; continue; }
        if (!$existente) {
            if (isset($otrosNombres[$nombre])) { $r['observadas'][] = ['fila' => $f['fila'], 'nombre' => $nombre, 'motivo' => 'Ese nombre ya está registrado como técnico de apoyo (T2).']; continue; }
            $r['nuevos'][] = ['fila' => $f['fila'], 'nombre' => $nombre, 'partner' => $partner['nombre_partner'], 'zona' => $zona ? sgsTextoZona($zona['provincia'], $zona['departamento']) : null];
            $acciones[] = ['insertar', $nombre, (int)$partner['id'], $zona];
            $r['validas']++;
            continue;
        }
        $usados[$existente['id']] = true;
        if ($existente['estado_operativo'] === 'Blacklist') {
            $r['lista_negra'][] = ['fila' => $f['fila'], 'nombre' => $existente['nombre_tecnico']];
            $r['validas']++;
            continue;
        }
        $renombrar = sgsNombreLider($existente['nombre_tecnico']) !== $nombre;
        $cambiaPartner = (int)$existente['partner_id'] !== (int)$partner['id'];
        $cambiaZona = $zona && (sgsDepartamentoOficial((string)$existente['departamento']) !== $zona['departamento']
            || normalizeImportText((string)$existente['provincia']) !== normalizeImportText((string)$zona['provincia']));
        if ($cambiaZona) $r['cambios_zona'][] = ['fila' => $f['fila'], 'nombre' => $nombre,
            'antes' => sgsTextoZona($existente['provincia'], $existente['departamento']), 'zona' => sgsTextoZona($zona['provincia'], $zona['departamento'])];
        if ($renombrar && isset($porNombre[$nombre])) { $r['observadas'][] = ['fila' => $f['fila'], 'nombre' => $nombre, 'motivo' => 'Ya existe otro técnico con ese nombre.']; continue; }
        $r['validas']++;
        if ($renombrar || $cambiaPartner) {
            $r['actualizados'][] = ['fila' => $f['fila'], 'antes' => $existente['nombre_tecnico'], 'nombre' => $nombre,
                'partner_antes' => $existente['nombre_partner'] ?? '—', 'partner' => $partner['nombre_partner']];
        }
        if ($existente['estado_operativo'] === 'Inhabilitado') $r['reactivados'][] = ['fila' => $f['fila'], 'nombre' => $nombre];
        if (!$renombrar && !$cambiaPartner && !$cambiaZona && $existente['estado_operativo'] === 'Habilitado') $r['sin_cambios']++;
        else $acciones[] = ['actualizar', (int)$existente['id'], $nombre, $partner['id'] ? (int)$partner['id'] : null, $zona];
    }
    foreach ($lideres as $l) {
        if (!isset($usados[$l['id']]) && $l['estado_operativo'] === 'Habilitado' && (!$alcance || $alcance($l))) {
            $r['desactivar'][] = ['nombre' => $l['nombre_tecnico'], 'partner' => $l['nombre_partner'] ?? '—'];
            $acciones[] = ['inhabilitar', (int)$l['id']];
        }
    }
    $habilitados = count(array_filter($lideres, static fn($l) => $l['estado_operativo'] === 'Habilitado'));
    $r['aviso'] = $habilitados > 10 && count($r['desactivar']) > $habilitados / 2
        ? 'Se inhabilitaría más de la mitad de los técnicos líderes habilitados. Revise que el archivo esté completo antes de aplicar.' : null;

    if ($aplicar) {
        if ($r['validas'] === 0) throw new RuntimeException('El archivo no tiene técnicos válidos: no se aplicó ningún cambio.');
        $propia = !$pdo->inTransaction(); // las pruebas la llaman dentro de una transacción que luego deshacen
        if ($propia) $pdo->beginTransaction();
        try {
            $ins = $pdo->prepare("INSERT INTO tecnicos (nombre_tecnico, tipo_tecnico, estado_operativo, partner_id, empresa_id, provincia, departamento, fecha_registro) VALUES (:n, 1, 'Habilitado', :p, 1, :prov, :dep, NOW())");
            // Sin zona en la fila (:dep NULL) se conserva la que tenía.
            $upd = $pdo->prepare("UPDATE tecnicos SET nombre_tecnico = :n, partner_id = :p, estado_operativo = 'Habilitado',
                provincia = IF(:dep1 IS NULL, provincia, :prov), departamento = COALESCE(:dep2, departamento), fecha_actualizacion = NOW() WHERE id = :id");
            $off = $pdo->prepare("UPDATE tecnicos SET estado_operativo = 'Inhabilitado', fecha_actualizacion = NOW() WHERE id = :id AND estado_operativo = 'Habilitado'");
            foreach ($acciones as $a) {
                if ($a[0] === 'insertar') $ins->execute([':n' => $a[1], ':p' => $a[2], ':prov' => $a[3]['provincia'] ?? null, ':dep' => $a[3]['departamento'] ?? null]);
                elseif ($a[0] === 'actualizar') $upd->execute([':n' => $a[2], ':p' => $a[3], ':id' => $a[1],
                    ':prov' => $a[4]['provincia'] ?? null, ':dep1' => $a[4]['departamento'] ?? null, ':dep2' => $a[4]['departamento'] ?? null]);
                else $off->execute([':id' => $a[1]]);
            }
            if ($propia) $pdo->commit();
        } catch (Throwable $e) {
            if ($propia && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
        win_log_error('audit_leaders_import', 'Carga de técnicos líderes por Excel', ['actor_id' => $actorId,
            'nuevos' => count($r['nuevos']), 'actualizados' => count($r['actualizados']), 'reactivados' => count($r['reactivados']), 'inhabilitados' => count($r['desactivar']),
            'cambios_zona' => count($r['cambios_zona'])]);
    }
    return $r;
}

/** Libro .xlsx de una hoja con texto (encabezado en negrita). Devuelve el contenido binario.
 *  $colorWin (2026-11-03): encabezado naranja WIN con letras blancas, bordes finos y el ancho de cada columna según su texto. */
function sgsEscribirXlsx(array $filas, string $hoja = 'Hoja1', bool $colorWin = false): string {
    $col = static function (int $n): string { $s = ''; for ($n++; $n > 0; $n = intdiv($n - 1, 26)) $s = chr(65 + ($n - 1) % 26) . $s; return $s; };
    $x = static fn($v) => htmlspecialchars((string)$v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $datos = '';
    foreach (array_values($filas) as $i => $fila) {
        $datos .= '<row r="' . ($i + 1) . '">';
        foreach (array_values($fila) as $j => $v) {
            $estilo = $colorWin ? ($i === 0 ? 2 : 3) : ($i === 0 ? 1 : 0);
            $datos .= '<c r="' . $col($j) . ($i + 1) . '" t="inlineStr"' . ($estilo ? ' s="' . $estilo . '"' : '') . '><is><t xml:space="preserve">' . $x($v) . '</t></is></c>';
        }
        $datos .= '</row>';
    }
    $anchos = '<col min="1" max="1" width="60" customWidth="1"/><col min="2" max="2" width="24" customWidth="1"/><col min="3" max="3" width="22" customWidth="1"/>';
    if ($colorWin && $filas) {
        $anchos = '';
        foreach (array_keys(array_values($filas)[0]) as $j) {
            $largo = max(array_map(static fn($f) => mb_strlen((string)(array_values($f)[$j] ?? '')), $filas));
            $anchos .= '<col min="' . ($j + 1) . '" max="' . ($j + 1) . '" width="' . min(60, max(10, (int)ceil($largo * 1.15) + 3)) . '" customWidth="1"/>';
        }
    }
    $archivos = [
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . $x(mb_substr($hoja, 0, 31)) . '" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
        'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="3"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFFF5A0A"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="2"><border/><border><left style="thin"><color rgb="FFBFBFBF"/></left><right style="thin"><color rgb="FFBFBFBF"/></right><top style="thin"><color rgb="FFBFBFBF"/></top><bottom style="thin"><color rgb="FFBFBFBF"/></bottom></border></borders>'
            . '<cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="4"><xf/><xf fontId="1" applyFont="1"/>'
            . '<xf fontId="2" fillId="2" borderId="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf><xf borderId="1" applyBorder="1"/></cellXfs></styleSheet>',
        'xl/worksheets/sheet1.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>' . $anchos . '</cols><sheetData>' . $datos . '</sheetData></worksheet>',
    ];
    return sgsEmpaquetarZip($archivos); // zip propio: ZipArchive puede faltar y PharData genera archivos que Excel no abre
}

/**
 * Líderes que pertenecen a una empresa de Phoenix (2026-11-30): 34 Gestión provincia = fuera de Lima, Callao y Norte Chico;
 * 22 SGI y 2 SGA = de esas zonas y con esa nomenclatura; 35 Postventa (2026-11-30) = de esas zonas y SIN SGI ni SGA en el nombre
 * (p. ej. «K 1 TRASLADO BMP …»). Solo estos se inhabilitan si ya no vienen activos en Phoenix.
 */
function sgsAlcanceEmpresaPhoenix(int $empresa): callable {
    require_once __DIR__ . '/territorial.php';
    return static function (array $l) use ($empresa): bool {
        if (trim((string)($l['departamento'] ?? '')) === '') return false;   // sin zona: no se toca
        $zona = mb_strtoupper(sgsZonaDeUbicacion($l['departamento'], $l['provincia'] ?? ''), 'UTF-8');
        $lima = in_array($zona, SGS_ZONAS_CUADRILLA_POR_AREA, true);
        if ($empresa === 34) return !$lima;
        if ($empresa === 35) return $lima && sgsAreaCuadrilla($zona, $l['nombre_tecnico']) === null && !preg_match('/(?<![A-Z0-9])SG[IA](?![A-Z0-9])/', mb_strtoupper($l['nombre_tecnico'], 'UTF-8'));
        return $lima && sgsAreaCuadrilla($zona, $l['nombre_tecnico']) === ($empresa === 22 ? 'SGI' : 'SGA');
    };
}
/**
 * El DNI ya lo tiene OTRO técnico líder que es la misma persona con otra nomenclatura (2026-11-30, pedido del usuario: pasó de
 * SGI a SGA, a Postventa…). Ese registro viejo cede el DNI y queda inhabilitado (conserva su historial); así el que se edita
 * puede guardarlo. Si el DNI es de otra persona o de un técnico de apoyo, no hace nada (sigue el aviso de DNI repetido).
 */
function sgsCederDniMismaPersona(PDO $pdo, ?string $dni, int $propioId, string $nombre): void {
    $dni = trim((string)$dni);
    if (!preg_match('/^\d{8}$/', $dni) || trim($nombre) === '') return;
    $st = $pdo->prepare('SELECT id, nombre_tecnico, estado_operativo FROM tecnicos WHERE dni = :dni AND id <> :id AND COALESCE(tipo_tecnico, 1) = 1 LIMIT 1');
    $st->execute([':dni' => $dni, ':id' => $propioId]);
    $otro = $st->fetch(PDO::FETCH_ASSOC);
    if (!$otro || sgsPersonaLider($otro['nombre_tecnico']) !== sgsPersonaLider($nombre)) return;
    $pdo->prepare("UPDATE tecnicos SET dni = NULL, estado_operativo = IF(estado_operativo = 'Blacklist', 'Blacklist', 'Inhabilitado') WHERE id = :id")
        ->execute([':id' => (int)$otro['id']]);
    if (function_exists('win_log_error')) win_log_error('audit_tecnico_dni_movido', "DNI {$dni} pasó de «{$otro['nombre_tecnico']}» a «{$nombre}» (misma persona)",
        ['desde_id' => (int)$otro['id'], 'hacia_id' => $propioId]);
}