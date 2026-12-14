<?php
require __DIR__ . '/lib/config.php';
require __DIR__ . '/lib/db.php';
require __DIR__ . '/lib/auth.php';
require __DIR__ . '/lib/helpers.php';

adncar_bootstrap();
adncar_require_admin();
adncar_require_csrf();

$back = (!empty($_POST['return_to']) && $_POST['return_to'] === 'negocio')
    ? 'index.php?page=negocio'
    : 'index.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_FILES['logo']['name'])) {
    adncar_redirect($back);
}

if ($_FILES['logo']['error'] !== UPLOAD_ERR_OK || $_FILES['logo']['size'] > UPLOAD_LIMIT) {
    adncar_redirect($back . (str_contains($back, '?') ? '&' : '?') . 'err=2');
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($_FILES['logo']['tmp_name']) ?: '';

$ext = array_search($mime, ALLOWED_LOGO_EXT, true);
if ($ext === false || @getimagesize($_FILES['logo']['tmp_name']) === false) {
    adncar_redirect($back . (str_contains($back, '?') ? '&' : '?') . 'err=1');
}

$binary = file_get_contents($_FILES['logo']['tmp_name']);
if ($binary === false || $binary === '') {
    adncar_redirect($back . (str_contains($back, '?') ? '&' : '?') . 'err=3');
}

// Persistir en MySQL (tabla negocio) para que no se pierda al redesplegar en Railway
$neg = adncar_business(true);
$pdo = adncar_pdo();
$nowTs = time();
if (!empty($neg['id'])) {
    $stmt = $pdo->prepare('UPDATE negocio SET logo_mime = ?, logo_data = ?, logo_updated_at = ? WHERE id = ?');
    $stmt->execute([$mime, $binary, $nowTs, (int)$neg['id']]);
} else {
    $stmt = $pdo->prepare('INSERT INTO negocio (nombre_comercial, logo_mime, logo_data, logo_updated_at, creado_en) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([APP_NAME, $mime, $binary, $nowTs, adncar_now()]);
}

// También guardar copia en disco si data/ es escribible (respaldo local)
$rel = 'data/logo.' . $ext;
$dest = DATA_DIR . DIRECTORY_SEPARATOR . 'logo.' . $ext;
if (@file_put_contents($dest, $binary) !== false) {
    adncar_meta('logo', $rel);
}

adncar_redirect($back . (str_contains($back, '?') ? '&' : '?') . 'ok=1');
