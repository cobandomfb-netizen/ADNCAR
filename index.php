<?php
define('ADNCAR_APP', true);

require __DIR__ . '/lib/config.php';
require __DIR__ . '/lib/db.php';
require __DIR__ . '/lib/auth.php';
require __DIR__ . '/lib/helpers.php';

adncar_bootstrap();
adncar_require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['logout'])) {
    adncar_require_csrf();
    adncar_logout();
    adncar_redirect('login.php');
}

$isAdmin = adncar_is_admin();
$currentUser = adncar_current_user();
$allowed = $isAdmin
    ? ['dashboard', 'clientes', 'visitas', 'marcas', 'usuarios']
    : ['clientes', 'visitas'];

$defaultPage = adncar_home_page();
$page = (string)($_GET['page'] ?? $defaultPage);
if (!in_array($page, $allowed, true)) {
    adncar_redirect('index.php?page=' . $defaultPage);
}

$pageFile = __DIR__ . '/pages/' . $page . '.php';
if (!is_file($pageFile)) {
    $page = $defaultPage;
    $pageFile = __DIR__ . '/pages/' . $page . '.php';
}

$titles = [
    'dashboard' => 'Inicio',
    'clientes'  => 'Clientes & Autos',
    'visitas'   => 'Visitas',
    'marcas'    => 'Marcas & Modelos',
    'usuarios'  => 'Usuarios',
];
$pageTitle = $titles[$page] ?? APP_NAME;

ob_start();
require $pageFile;
$content = ob_get_clean();
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo e($pageTitle); ?> · <?php echo e(APP_NAME); ?></title>
<link rel="stylesheet" href="styles.css">
<script src="app.js" defer></script>
</head>
<body>
<header class="app-header">
    <div class="header-inner">
        <?php $logo = adncar_logo_url(); ?>
        <a class="brand" href="index.php?page=<?php echo e($defaultPage); ?>">
            <?php if ($logo): ?>
                <img class="brand-logo" src="<?php echo e($logo); ?>" alt="<?php echo e(APP_NAME); ?>">
            <?php else: ?>
                <span class="brand-logo brand-fallback"><?php echo e(APP_NAME); ?></span>
            <?php endif; ?>
        </a>
        <button class="nav-toggle" id="navToggle" aria-label="Menú">☰</button>
        <nav class="app-nav" id="appNav">
            <?php if ($isAdmin): ?>
                <a href="index.php?page=dashboard" class="<?php echo $page === 'dashboard' ? 'active' : ''; ?>">Inicio</a>
            <?php endif; ?>
            <a href="index.php?page=clientes" class="<?php echo $page === 'clientes' ? 'active' : ''; ?>">Clientes & Autos</a>
            <a href="index.php?page=visitas" class="<?php echo $page === 'visitas' ? 'active' : ''; ?>">Visitas</a>
            <?php if ($isAdmin): ?>
                <a href="index.php?page=marcas" class="<?php echo $page === 'marcas' ? 'active' : ''; ?>">Marcas & Modelos</a>
                <a href="index.php?page=usuarios" class="<?php echo $page === 'usuarios' ? 'active' : ''; ?>">Usuarios</a>
            <?php endif; ?>
            <div class="nav-spacer"></div>
            <?php if ($isAdmin): ?>
                <button class="btn btn-ghost" data-upload-logo>Subir logo</button>
            <?php endif; ?>
            <span class="user-pill" title="<?php echo e($currentUser['usuario']); ?>">
                <?php echo e($currentUser['nombre']); ?>
                <small><?php echo e(ADNCAR_ROLES[$currentUser['rol']] ?? $currentUser['rol']); ?></small>
            </span>
            <form method="post" action="index.php" class="inline-form">
                <?php echo adncar_csrf_field(); ?>
                <input type="hidden" name="logout" value="1">
                <button type="submit" class="btn btn-danger-link">Salir</button>
            </form>
        </nav>
    </div>
</header>

<main class="app-main">
    <?php echo $content; ?>
</main>

<footer class="app-footer">
    <span><?php echo e(APP_NAME); ?> · Taller Mecánico</span>
    <span class="muted"><?php echo date('Y'); ?></span>
</footer>

<?php if ($isAdmin): ?>
<div class="modal-overlay" id="uploadModal" hidden>
    <div class="modal">
        <div class="modal-head">
            <h3>Subir logo</h3>
            <button type="button" class="modal-close" data-close-modal>&times;</button>
        </div>
        <form action="upload.php" method="post" enctype="multipart/form-data" id="uploadForm">
            <?php echo adncar_csrf_field(); ?>
            <div class="field">
                <label>Imagen (PNG, JPG o WEBP · máx 2 MB)</label>
                <input type="file" name="logo" accept=".png,.jpg,.jpeg,.webp" required>
            </div>
            <div class="modal-actions">
                <button type="submit" class="btn btn-primary">Guardar</button>
                <button type="button" class="btn" data-close-modal>Cancelar</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
</body>
</html>
