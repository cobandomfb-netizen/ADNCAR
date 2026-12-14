<?php
/**
 * ADNCAR - Sirve el logo desde MySQL (con respaldo en data/) de forma segura.
 */
declare(strict_types=1);

require __DIR__ . '/lib/config.php';
require __DIR__ . '/lib/db.php';
require __DIR__ . '/lib/helpers.php';

adncar_ensure_schema();
$logo = adncar_logo_binary();
if (!$logo) {
    http_response_code(404);
    exit;
}

header('Content-Type: ' . $logo['mime']);
header('Content-Length: ' . (string)strlen($logo['data']));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=86400');
echo $logo['data'];
