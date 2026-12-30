<?php
// 05_TEST/integration/fixtures/perfil_prueba.php - Perfil de prueba con solo los permisos que se prueban (2026-12-30).
// Desde el 2026-12-28 los permisos salen del perfil de cada persona: así la prueba no depende de cómo estén configurados los
// perfiles reales de la base. $datos: 'todo' (Gerente), 'zonas' (Coordinador), 'partner' (Jefe de operaciones) o 'propio'
// (Supervisor). Se borra con DELETE FROM perfiles WHERE codigo = '…', después de borrar a sus usuarios.
// Necesita UsuarioService.php (trae PerfilService).

function sgsPerfilPrueba(PDO $pdo, string $codigo, string $datos, array $permisos): int
{
    $perfiles = new PerfilService($pdo);
    $id = (int)$perfiles->guardar(['nombre' => "Prueba $codigo", 'codigo' => $codigo, 'datos' => $datos], 0)['id'];
    $perfiles->guardarPermisos($id, $permisos, 0);
    // Un permiso de acción sin el «Ver» de su pantalla se descarta al guardar (Auth::conDependencias): avisar en vez de seguir.
    $st = $pdo->prepare('SELECT permiso FROM perfil_permisos WHERE perfil_id = :id');
    $st->execute([':id' => $id]);
    if ($faltan = array_diff($permisos, $st->fetchAll(PDO::FETCH_COLUMN))) {
        throw new RuntimeException("El perfil de prueba $codigo no guardó " . implode(', ', $faltan) . ' (¿falta el permiso de ver de su pantalla?).');
    }
    return $id;
}
