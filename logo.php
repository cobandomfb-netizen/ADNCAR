<?php
/**
 * ADNCAR - Sirve el logo almacenado en data/ de forma segura
 * sin exponer el resto del directorio data/.
 */
declare(strict_types=1);

require __DIR__ . '/lib/config.php';
require __DIR__ . '/lib/db.php';
require __DIR__ . '/lib/helpers.php';

$rel = adncar_meta('logo');
if (!$rel) {
    http_response_code(404);
    exit;
}

$filename = basename($rel);
$abs = DATA_DIR . DIRECTORY_SEPARATOR . $filename;
if (!is_file($abs)) {
    http_response_code(404);
    exit;
}

$ext = strtolower(pathinfo($abs, PATHINFO_EXTENSION));
$mime = ALLOWED_LOGO_EXT[$ext] ?? null;
if (!$mime) {
    http_response_code(403);
    exit;
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string)filesize($abs));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=86400');
readfile($abs);
