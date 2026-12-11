<?php
/**
 * ADNCAR - Acceso público firmado al PDF de una Orden de Servicio.
 * Requiere un token HMAC válido (?id=X&t=TOKEN) para evitar acceso no autorizado.
 */
declare(strict_types=1);

require __DIR__ . '/lib/config.php';
require __DIR__ . '/lib/db.php';
require __DIR__ . '/lib/auth.php';
require __DIR__ . '/lib/helpers.php';
require __DIR__ . '/lib/pdf.php';

adncar_security_headers();
header('X-Robots-Tag: noindex, nofollow');

$id = (int)($_GET['id'] ?? 0);
$token = trim((string)($_GET['t'] ?? ''));

if ($id <= 0 || $token === '' || !hash_equals(adncar_visita_token($id), $token)) {
    http_response_code(403);
    echo 'Enlace inválido o no autorizado.';
    exit;
}

$visita = adncar_find('visitas', $id);
if (!$visita || (int)($visita['activo'] ?? 1) !== 1) {
    http_response_code(404);
    echo 'Orden de servicio no encontrada.';
    exit;
}

$veh = adncar_vehiculo((int)$visita['id_vehiculo']);
$cli = adncar_cliente((int)$visita['id_cliente']);
$pdf = adncar_pdf_visita($visita, $veh ?? [], $cli ?? []);

$disposition = isset($_GET['download']) ? 'attachment' : 'inline';
header('Content-Type: application/pdf');
header('Content-Disposition: ' . $disposition . '; filename="Orden_Visita_' . $id . '.pdf"');
header('Content-Length: ' . (string)strlen($pdf));
header('Cache-Control: private, max-age=3600');
echo $pdf;
