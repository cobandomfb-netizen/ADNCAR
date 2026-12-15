<?php
require __DIR__ . '/lib/config.php';
require __DIR__ . '/lib/db.php';
require __DIR__ . '/lib/auth.php';
require __DIR__ . '/lib/helpers.php';
require __DIR__ . '/lib/pdf.php';

adncar_bootstrap();
adncar_require_admin();

$id = (int)($_GET['id'] ?? 0);
$visita = adncar_find('visitas', $id);
if (!$visita) {
    http_response_code(404);
    echo 'Visita no encontrada.';
    exit;
}
$veh = adncar_vehiculo((int)$visita['id_vehiculo']);
$cli = adncar_cliente((int)$visita['id_cliente']);
$biz = adncar_business();
$businessName = adncar_business_name();
$fechaTxt = date('d/m/Y', strtotime($visita['fecha']));

// --- entrega del PDF binario real (descarga o en línea) ---
if (isset($_GET['download']) || isset($_GET['raw'])) {
    $pdf = adncar_pdf_visita($visita, $veh ?? [], $cli ?? []);
    $disposition = isset($_GET['download']) ? 'attachment' : 'inline';
    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . $disposition . '; filename="Visita_' . $id . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    header('Cache-Control: no-store');
    echo $pdf;
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Visita #<?php echo (int)$visita['id']; ?> · <?php echo e($businessName); ?></title>
<link rel="stylesheet" href="styles.css">
</head>
<body class="print-body">
<header class="print-actions no-print">
    <button class="btn btn-primary" onclick="window.print()">⬇ Guardar como PDF (impresión)</button>
    <button class="btn btn-whatsapp" id="btnWhatsapp">⬇ Enviar por WhatsApp</button>
    <a class="btn" href="index.php?page=visitas">&larr; Volver</a>
</header>

<div class="print-sheet">
    <div class="print-head">
        <div>
            <?php $logo = adncar_logo_url(); ?>
            <?php if ($logo): ?>
                <img class="print-logo" src="<?php echo e($logo); ?>" alt="<?php echo e($businessName); ?>">
            <?php endif; ?>
            <h1 class="print-brand"><?php echo e($businessName); ?></h1>
            <p class="muted">Orden de Servicio</p>
            <?php
            $contactParts = [];
            if (!empty(trim((string)($biz['direccion'] ?? '')))) {
                $contactParts[] = trim((string)$biz['direccion']);
            }
            if (!empty(trim((string)($biz['telefono'] ?? '')))) {
                $contactParts[] = 'Tel: ' . trim((string)$biz['telefono']);
            }
            if ($contactParts): ?>
                <p class="muted" style="font-size:.85rem"><?php echo e(implode(' · ', $contactParts)); ?></p>
            <?php endif; ?>
        </div>
        <div class="print-ticket">
            <strong>Visita #<?php echo (int)$visita['id']; ?></strong>
            <span><?php echo $fechaTxt; ?></span>
        </div>
    </div>

    <div class="print-grid">
        <div class="print-block">
            <h4>Cliente</h4>
            <p><strong><?php echo e($cli['nombre'] ?? '—'); ?></strong></p>
            <p><?php echo e($cli['documento'] ? 'Doc: ' . $cli['documento'] : ''); ?></p>
            <p><?php echo e($cli['telefono'] ? 'Tel: ' . $cli['telefono'] : ''); ?></p>
        </div>
        <div class="print-block">
            <h4>Vehículo</h4>
            <p><strong><?php echo e(($veh['marca'] ?? '') . ' ' . ($veh['modelo'] ?? '')); ?></strong></p>
            <p>Placa: <?php echo e($veh['placa'] ?? '—'); ?></p>
            <p>Kilometraje: <?php echo e(adncar_km($visita['kilometraje'] ?? 0)); ?></p>
        </div>
        <div class="print-block">
            <h4>Monto Cobrado</h4>
            <p class="print-total"><?php echo adncar_money($visita['monto']); ?></p>
        </div>
    </div>

    <div class="print-block print-block-full">
        <h4>Atención</h4>
        <p><?php echo e($visita['atencion']); ?></p>
    </div>
    <div class="print-block print-block-full">
        <h4>Recomendaciones</h4>
        <p><?php echo e($visita['recomendaciones']); ?></p>
    </div>

    <div class="print-sign">
        <div><div class="sign-line"></div><span>Firma del cliente</span></div>
        <div><div class="sign-line"></div><span>Firma del taller</span></div>
    </div>
</div>

<script>
(function () {
    var visita = <?php echo json_encode([
        'id' => (int)$visita['id'],
        'fecha' => adncar_date($visita['fecha']),
        'auto' => (($veh['marca'] ?? '') . ' ' . ($veh['modelo'] ?? '') . ' · ' . ($veh['placa'] ?? '')),
        'cliente' => $cli['nombre'] ?? '',
        'telefono' => $cli['telefono'] ?? '',
        'atencion' => $visita['atencion'],
        'recomendaciones' => $visita['recomendaciones'],
        'monto' => adncar_money_js($visita['monto']),
        'pdf_url' => adncar_visita_public_url((int)$visita['id']),
    ], JSON_UNESCAPED_UNICODE); ?>;

    var texto = '*<?php echo e($businessName); ?> · Visita #' + visita.id + '*\n'
        + 'Fecha: ' + visita.fecha + '\n'
        + 'Auto: ' + visita.auto + '\n'
        + 'Cliente: ' + visita.cliente
        + (visita.pdf_url ? '\n\nVer / Descargar PDF:\n' + visita.pdf_url : '');

    function openWhatsApp() {
        var isMobile = /Android|iPhone|iPad|iPod|Opera Mini|Mobile/i.test(navigator.userAgent);
        var phone = (visita.telefono || '').replace(/\D/g, '');
        var query = 'text=' + encodeURIComponent(texto) + (phone ? '&phone=' + encodeURIComponent(phone) : '');
        if (isMobile) {
            window.location.href = 'https://api.whatsapp.com/send?' + query;
            return;
        }
        var opened = false;
        var onBlur = function () { opened = true; cleanup(); };
        var onVis = function () { if (document.hidden) { opened = true; cleanup(); } };
        function cleanup() {
            window.removeEventListener('blur', onBlur);
            document.removeEventListener('visibilitychange', onVis);
        }
        window.addEventListener('blur', onBlur);
        document.addEventListener('visibilitychange', onVis);

        window.location.href = 'whatsapp://send?' + query;

        setTimeout(function () {
            cleanup();
            if (!opened && !document.hidden) {
                window.open('https://web.whatsapp.com/send?' + query, '_blank');
            }
        }, 1800);
    }

    function downloadPdf() {
        var a = document.createElement('a');
        a.href = 'pdf_visita.php?id=' + visita.id + '&download=1';
        a.download = 'Visita_' + visita.id + '.pdf';
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
    }

    document.getElementById('btnWhatsapp').addEventListener('click', function () {
        // 1) Móvil con soporte de Web Share: adjunta el PDF directamente
        if (navigator.canShare && navigator.share) {
            fetch('pdf_visita.php?id=' + visita.id + '&raw=1')
                .then(function (r) { return r.blob(); })
                .then(function (blob) {
                    var file = new File([blob], 'Visita_' + visita.id + '.pdf', { type: 'application/pdf' });
                    if (!navigator.canShare({ files: [file] })) throw new Error('share-files-no');
                    return navigator.share({ files: [file], title: 'Visita #' + visita.id, text: texto });
                })
                .catch(function (err) {
                    if (err && err.name === 'AbortError') return; // el usuario canceló la hoja de compartir
                    openWhatsApp();
                });
            return;
        }
        openWhatsApp();
    });
})();
</script>
</body>
</html>