<?php
require __DIR__ . '/lib/config.php';
require __DIR__ . '/lib/db.php';
require __DIR__ . '/lib/auth.php';
require __DIR__ . '/lib/helpers.php';

adncar_bootstrap();
adncar_session_start();

if (adncar_logged_in()) {
    adncar_redirect('index.php');
}

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    adncar_require_csrf();
    $u = trim((string)($_POST['user'] ?? ''));
    $p = (string)($_POST['pass'] ?? '');
    if ($u === '' || $p === '') {
        $error = 'Ingresa usuario y contraseña.';
    } elseif (adncar_attempt_login($u, $p, $error)) {
        adncar_redirect('index.php?page=' . adncar_home_page());
    }
}
?>
<?php $businessName = adncar_business_name(); ?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Acceso · <?= e($businessName) ?></title>
<link rel="stylesheet" href="styles.css">
</head>
<body class="login-body">
<div class="login-card">
    <div class="login-brand">
        <?php $logo = adncar_logo_url(); ?>
        <?php if ($logo): ?>
            <img class="login-logo" src="<?php echo e($logo); ?>" alt="<?php echo e($businessName); ?>">
        <?php else: ?>
            <div class="login-logo login-logo-fallback"><?php echo e($businessName); ?></div>
        <?php endif; ?>
        <h1><?php echo e($businessName); ?></h1>
        <p class="muted">Inicia sesión para continuar</p>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?php echo e($error); ?></div>
    <?php endif; ?>

    <form method="post" class="login-form" autocomplete="off">
        <?php echo adncar_csrf_field(); ?>
        <div class="field">
            <label for="user">Usuario</label>
            <input type="text" id="user" name="user" required maxlength="50">
        </div>
        <div class="field">
            <label for="pass">Contraseña</label>
            <input type="password" id="pass" name="pass" required maxlength="50">
        </div>
        <button type="submit" class="btn btn-primary btn-block">Entrar</button>
    </form>
</div>
</body>
</html>