<?php
/** Usuarios: CRUD de cuentas y roles (solo Administrador). */
if (!defined('ADNCAR_APP')) {
    http_response_code(403);
    exit('Acceso denegado.');
}
adncar_require_admin();

$flash = '';
$flashType = 'success';
$meId = (int)(adncar_current_user()['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    adncar_require_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create_user' || $action === 'edit_user') {
        $id       = (int)($_POST['id'] ?? 0);
        $usuario  = strtolower(trim((string)($_POST['usuario'] ?? '')));
        $nombre   = trim((string)($_POST['nombre'] ?? ''));
        $rol      = (string)($_POST['rol'] ?? 'mecanico');
        $password = (string)($_POST['password'] ?? '');

        $errors = [];
        if (!preg_match('/^[a-z0-9._-]{3,50}$/', $usuario)) {
            $errors[] = 'Usuario: 3 a 50 caracteres (letras minúsculas, números, punto, guion o guion bajo).';
        }
        if ($nombre === '' || mb_strlen($nombre) > 100) {
            $errors[] = 'Nombre: obligatorio (máx. 100 caracteres).';
        }
        if (!array_key_exists($rol, ADNCAR_ROLES)) {
            $errors[] = 'Rol inválido.';
        }
        if ($action === 'create_user' && mb_strlen($password) < 6) {
            $errors[] = 'Contraseña: obligatoria (mínimo 6 caracteres).';
        }
        if ($action === 'edit_user' && $password !== '' && mb_strlen($password) < 6) {
            $errors[] = 'La nueva contraseña debe tener al menos 6 caracteres.';
        }

        $existing = adncar_find_by('usuarios', 'usuario', $usuario);
        if ($existing && ($action === 'create_user' || (int)$existing['id'] !== $id)) {
            $errors[] = 'Ya existe un usuario con ese nombre de acceso.';
        }

        if ($action === 'edit_user' && !$errors) {
            $target = adncar_find('usuarios', $id);
            if (!$target) {
                $errors[] = 'Usuario no encontrado.';
            } elseif ($id === $meId && $rol !== 'admin') {
                $errors[] = 'No puedes quitarte a ti mismo el rol de Administrador.';
            }
        }

        if (!$errors) {
            if ($action === 'create_user') {
                adncar_insert('usuarios', [
                    'usuario'       => $usuario,
                    'nombre'        => $nombre,
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    'rol'           => $rol,
                    'creado_en'     => adncar_now(),
                    'activo'        => '1',
                ]);
            } else {
                $data = [
                    'usuario' => $usuario,
                    'nombre'  => $nombre,
                    'rol'     => $rol,
                ];
                if ($password !== '') {
                    $data['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
                }
                adncar_update('usuarios', $id, $data);
            }
            adncar_redirect('index.php?page=usuarios&ok=1');
        } else {
            $flash = implode(' ', $errors);
            $flashType = 'danger';
        }
    }

    if ($action === 'toggle_user') {
        $id = (int)($_POST['id'] ?? 0);
        $state = (int)($_POST['state'] ?? 1);
        if ($id === $meId && $state === 0) {
            $flash = 'No puedes desactivar tu propia cuenta.';
            $flashType = 'danger';
        } else {
            adncar_toggle('usuarios', $id, $state === 1);
            adncar_redirect('index.php?page=usuarios&ok=1');
        }
    }
}

if (isset($_GET['ok']) && $flash === '') {
    $flash = 'Cambios guardados correctamente.';
}

$usuarios = adncar_read('usuarios');
$usuariosJson = array_map(fn($u) => [
    'id'      => (int)$u['id'],
    'usuario' => $u['usuario'],
    'nombre'  => $u['nombre'],
    'rol'     => $u['rol'],
], $usuarios);
?>
<script>
window.ADATA = {
    usuarios: <?php echo json_encode($usuariosJson, JSON_UNESCAPED_UNICODE); ?>
};
</script>

<section class="page-head">
    <div>
        <h2>Usuarios</h2>
        <p class="muted">Administra las cuentas de acceso y sus permisos en el taller.</p>
    </div>
    <button type="button" class="btn btn-primary" id="btnNuevoUsuario">+ Crear Usuario</button>
</section>

<?php if ($flash): ?>
    <div class="alert alert-<?php echo $flashType === 'danger' ? 'danger' : 'success'; ?>" id="flash"><?php echo e($flash); ?></div>
<?php endif; ?>

<div class="card">
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr><th>Usuario</th><th>Nombre</th><th>Rol</th><th>Estado</th><th class="actions-col">Acciones</th></tr>
            </thead>
            <tbody>
                <?php foreach ($usuarios as $u): ?>
                    <?php
                    $archived = (int)($u['activo'] ?? 1) !== 1;
                    $isMe = (int)$u['id'] === $meId;
                    $rolLabel = ADNCAR_ROLES[$u['rol']] ?? $u['rol'];
                    ?>
                    <tr class="<?php echo $archived ? 'archived' : ''; ?>">
                        <td><strong><?php echo e($u['usuario']); ?></strong><?php if ($isMe): ?> <span class="badge">Tú</span><?php endif; ?></td>
                        <td><?php echo e($u['nombre']); ?></td>
                        <td><span class="badge <?php echo $u['rol'] === 'admin' ? 'badge-admin' : ''; ?>"><?php echo e($rolLabel); ?></span></td>
                        <td><?php echo $archived ? 'Inactivo' : 'Activo'; ?></td>
                        <td class="row-actions">
                            <button class="btn btn-icon" data-edit-usuario="<?php echo (int)$u['id']; ?>" title="Editar" aria-label="Editar usuario">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
                            </button>
                            <?php if (!$isMe): ?>
                                <form method="post" class="inline-form">
                                    <?php echo adncar_csrf_field(); ?>
                                    <input type="hidden" name="action" value="toggle_user">
                                    <input type="hidden" name="id" value="<?php echo (int)$u['id']; ?>">
                                    <input type="hidden" name="state" value="<?php echo $archived ? 1 : 0; ?>">
                                    <button class="btn btn-icon <?php echo $archived ? 'btn-ghost-icon' : 'btn-danger-soft-icon'; ?>" title="<?php echo $archived ? 'Reactivar' : 'Desactivar'; ?>" aria-label="<?php echo $archived ? 'Reactivar' : 'Desactivar'; ?>">
                                        <?php if ($archived): ?>
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M1 4v6h6"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg>
                                        <?php else: ?>
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                                        <?php endif; ?>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Crear/Editar Usuario -->
<div class="modal-overlay" id="usuarioModal" hidden>
    <div class="modal">
        <div class="modal-head">
            <h3 id="usuarioModalTitle">Crear Usuario</h3>
            <button type="button" class="modal-close" data-close-modal>&times;</button>
        </div>
        <form method="post" id="usuarioForm" autocomplete="off">
            <?php echo adncar_csrf_field(); ?>
            <input type="hidden" name="action" id="usuarioAction" value="create_user">
            <input type="hidden" name="id" id="usuarioId" value="">
            <div class="field">
                <label for="u_usuario">Usuario *</label>
                <input type="text" id="u_usuario" name="usuario" maxlength="50" pattern="[A-Za-z0-9._-]{3,50}" required placeholder="ej. jperez">
            </div>
            <div class="field">
                <label for="u_nombre">Nombre completo *</label>
                <input type="text" id="u_nombre" name="nombre" maxlength="100" required placeholder="ej. Juan Pérez">
            </div>
            <div class="field">
                <label for="u_rol">Rol *</label>
                <select id="u_rol" name="rol" required>
                    <?php foreach (ADNCAR_ROLES as $code => $label): ?>
                        <option value="<?php echo e($code); ?>"><?php echo e($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="u_password">Contraseña <span id="u_pass_hint" class="req-optional">(mín. 6 caracteres)</span></label>
                <input type="password" id="u_password" name="password" minlength="6" maxlength="100" required>
            </div>
            <div class="modal-actions">
                <button type="submit" class="btn btn-primary">Guardar</button>
                <button type="button" class="btn" data-close-modal>Cancelar</button>
            </div>
        </form>
    </div>
</div>
