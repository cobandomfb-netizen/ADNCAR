<?php
/** Negocio: configuración de datos de la empresa y logo (solo Administrador). */
if (!defined('ADNCAR_APP')) {
    http_response_code(403);
    exit('Acceso denegado.');
}
adncar_require_admin();

$flash = '';
$flashType = 'success';
$neg = adncar_business(true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    adncar_require_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save_business') {
        $ruc             = preg_replace('/[^A-Za-z0-9\-]/', '', trim((string)($_POST['ruc'] ?? '')));
        $razonSocial     = trim((string)($_POST['razon_social'] ?? ''));
        $nombreComercial = trim((string)($_POST['nombre_comercial'] ?? ''));
        $nombreTienda    = trim((string)($_POST['nombre_tienda'] ?? ''));
        $direccion       = trim((string)($_POST['direccion'] ?? ''));
        $telefono        = trim((string)($_POST['telefono'] ?? ''));

        $errors = [];
        if ($ruc !== '' && mb_strlen($ruc) > 20) {
            $errors[] = 'RUC: máximo 20 caracteres.';
        }
        if (mb_strlen($razonSocial) > 150) {
            $errors[] = 'Razón Social: máximo 150 caracteres.';
        }
        if ($nombreComercial === '' || mb_strlen($nombreComercial) > 150) {
            $errors[] = 'Nombre Comercial: obligatorio (máx. 150 caracteres).';
        }
        if (mb_strlen($nombreTienda) > 150) {
            $errors[] = 'Nombre de la Tienda: máximo 150 caracteres.';
        }
        if (mb_strlen($direccion) > 255) {
            $errors[] = 'Dirección: máximo 255 caracteres.';
        }
        if (mb_strlen($telefono) > 30) {
            $errors[] = 'Teléfono: máximo 30 caracteres.';
        }

        if (!$errors) {
            $data = [
                'ruc'              => $ruc,
                'razon_social'     => $razonSocial,
                'nombre_comercial' => $nombreComercial,
                'nombre_tienda'    => $nombreTienda,
                'direccion'        => $direccion,
                'telefono'         => $telefono,
            ];
            if (!empty($neg['id'])) {
                adncar_update('negocio', (int)$neg['id'], $data);
            } else {
                $data['creado_en'] = adncar_now();
                adncar_insert('negocio', $data);
            }
            adncar_redirect('index.php?page=negocio&ok=1');
        } else {
            $flash = implode(' ', $errors);
            $flashType = 'danger';
        }
    }
}

if (isset($_GET['ok']) && $flash === '') {
    $flash = 'Datos del negocio guardados correctamente.';
}
if (isset($_GET['err']) && $flash === '') {
    $errCode = (int)$_GET['err'];
    $flash = $errCode === 1
        ? 'Formato de logo no válido. Usa PNG, JPG o WEBP.'
        : ($errCode === 2 ? 'El archivo supera el límite de 2 MB.' : 'No se pudo guardar el logo.');
    $flashType = 'danger';
}

$neg = adncar_business(true);
$logo = adncar_logo_url();
?>
<section class="page-head">
    <div>
        <h2>Datos del Negocio</h2>
        <p class="muted">Personaliza la identidad de la empresa. El Nombre Comercial, dirección, teléfono y logo se reflejan en el acceso y en los PDFs.</p>
    </div>
</section>

<?php if ($flash): ?>
    <div class="alert alert-<?php echo $flashType === 'danger' ? 'danger' : 'success'; ?>" id="flash"><?php echo e($flash); ?></div>
<?php endif; ?>

<div class="card">
    <h3 class="card-title">Información de la Empresa</h3>
    <p class="muted">Completa los datos comerciales que verán tus clientes.</p>
    <form method="post" autocomplete="off">
        <?php echo adncar_csrf_field(); ?>
        <input type="hidden" name="action" value="save_business">
        <div class="form-grid">
            <div class="field">
                <label for="n_ruc">RUC</label>
                <input type="text" id="n_ruc" name="ruc" maxlength="20" value="<?php echo e($neg['ruc'] ?? ''); ?>" placeholder="ej. 20601234567">
            </div>
            <div class="field">
                <label for="n_razon">Razón Social</label>
                <input type="text" id="n_razon" name="razon_social" maxlength="150" value="<?php echo e($neg['razon_social'] ?? ''); ?>" placeholder="ej. Ova Motor's S.A.C.">
            </div>
            <div class="field">
                <label for="n_comercial">Nombre Comercial *</label>
                <input type="text" id="n_comercial" name="nombre_comercial" maxlength="150" required value="<?php echo e($neg['nombre_comercial'] ?? APP_NAME); ?>" placeholder="ej. Ova Motor's Mecánica Automotriz">
            </div>
            <div class="field">
                <label for="n_tienda">Nombre de la Tienda / Sede</label>
                <input type="text" id="n_tienda" name="nombre_tienda" maxlength="150" value="<?php echo e($neg['nombre_tienda'] ?? ''); ?>" placeholder="ej. Sede Principal">
            </div>
            <div class="field">
                <label for="n_direccion">Dirección <span class="req-optional">(aparece en el PDF)</span></label>
                <input type="text" id="n_direccion" name="direccion" maxlength="255" value="<?php echo e($neg['direccion'] ?? ''); ?>" placeholder="ej. Av. Principal 123, Lima">
            </div>
            <div class="field">
                <label for="n_telefono">Teléfono <span class="req-optional">(aparece en el PDF)</span></label>
                <input type="text" id="n_telefono" name="telefono" maxlength="30" value="<?php echo e($neg['telefono'] ?? ''); ?>" placeholder="ej. 999 888 777">
            </div>
        </div>
        <?php if (!empty($neg['creado_en'])): ?>
            <p class="muted" style="font-size:.82rem;margin:.2rem 0 1rem">Fecha de creación del registro: <?php echo e(adncar_date($neg['creado_en'])); ?></p>
        <?php endif; ?>
        <div class="modal-actions" style="justify-content:flex-start">
            <button type="submit" class="btn btn-primary">Guardar Datos del Negocio</button>
        </div>
    </form>
</div>

<div class="card">
    <h3 class="card-title">Logo de la Empresa</h3>
    <p class="muted">Se guarda en la base de datos para mantenerse siempre disponible en la nube y en los PDFs.</p>
    <div style="display:flex;align-items:center;gap:1.5rem;flex-wrap:wrap">
        <div>
            <?php if ($logo): ?>
                <img src="<?php echo e($logo); ?>" alt="<?php echo e(adncar_business_name()); ?>" style="max-height:72px;max-width:220px;border:1px solid var(--border);border-radius:8px;padding:.4rem;background:#fff">
            <?php else: ?>
                <span class="muted">Aún no se ha subido un logo.</span>
            <?php endif; ?>
        </div>
        <form action="upload.php" method="post" enctype="multipart/form-data" style="display:flex;align-items:center;gap:.75rem;flex-wrap:wrap">
            <?php echo adncar_csrf_field(); ?>
            <input type="hidden" name="return_to" value="negocio">
            <input type="file" name="logo" accept=".png,.jpg,.jpeg,.webp" required>
            <button type="submit" class="btn btn-outline">Actualizar Logo</button>
        </form>
    </div>
</div>
