<?php
require __DIR__ . '/lib/config.php';
require __DIR__ . '/lib/db.php';
require __DIR__ . '/lib/auth.php';
require __DIR__ . '/lib/helpers.php';

adncar_bootstrap();
adncar_require_admin();
adncar_require_csrf();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_FILES['logo']['name'])) {
    adncar_redirect('index.php');
}

if ($_FILES['logo']['error'] !== UPLOAD_ERR_OK || $_FILES['logo']['size'] > UPLOAD_LIMIT) {
    adncar_redirect('index.php?err=2');
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($_FILES['logo']['tmp_name']) ?: '';

$ext = array_search($mime, ALLOWED_LOGO_EXT, true);
if ($ext === false || @getimagesize($_FILES['logo']['tmp_name']) === false) {
    adncar_redirect('index.php?err=1');
}

$rel = 'data/logo.' . $ext;
$dest = APP_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, 'data') . DIRECTORY_SEPARATOR . 'logo.' . $ext;

if (!move_uploaded_file($_FILES['logo']['tmp_name'], $dest)) {
    adncar_redirect('index.php?err=3');
}
adncar_meta('logo', $rel);

adncar_redirect('index.php?ok=1');