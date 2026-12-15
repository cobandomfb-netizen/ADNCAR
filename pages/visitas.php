<?php
/** Visitas: agregar/editar, autocompletado de auto y cliente, archivar, WhatsApp. */
if (!defined('ADNCAR_APP')) {
    http_response_code(403);
    exit('Acceso denegado.');
}

$isAdmin = adncar_is_admin();
$flash = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    adncar_require_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create_visita' || $action === 'edit_visita') {
        $id = (int)($_POST['id'] ?? 0);
        $fecha = trim((string)($_POST['fecha'] ?? ''));
        $idVehiculo = (int)($_POST['id_vehiculo'] ?? 0);
        $idCliente = (int)($_POST['id_cliente'] ?? 0);
        $kmRaw = preg_replace('/\D+/', '', (string)($_POST['kilometraje'] ?? ''));
        $kmStr = $kmRaw === '' ? '0' : $kmRaw;
        $atencion = trim((string)($_POST['atencion'] ?? ''));
        $recomendaciones = trim((string)($_POST['recomendaciones'] ?? ''));
        $gastoRaw = $isAdmin ? preg_replace('/[^\d.]/', '', (string)($_POST['monto_gastado'] ?? '')) : '0';
        $gastoStr = $gastoRaw === '' ? '0' : $gastoRaw;
        $monto = $isAdmin ? preg_replace('/[^\d.]/', '', (string)($_POST['monto'] ?? '')) : '0';

        $errors = [];
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            $errors[] = 'Fecha de visita obligatoria.';
        }
        if (!$idVehiculo || !adncar_find('vehiculos', $idVehiculo)) {
            $errors[] = 'Selecciona un auto válido.';
        }
        if (!$idCliente || !adncar_find('clientes', $idCliente)) {
            $errors[] = 'Selecciona un cliente válido.';
        }
        if (!preg_match('/^\d{1,9}$/', $kmStr)) {
            $errors[] = 'Kilometraje: solo números enteros (máx. 9 dígitos).';
        }
        if ($atencion === '' || mb_strlen($atencion) > 255) {
            $errors[] = 'Atención: obligatoria (máx. 255).';
        }
        if ($recomendaciones === '' || mb_strlen($recomendaciones) > 255) {
            $errors[] = 'Recomendaciones: obligatorias (máx. 255).';
        }
        if ($isAdmin && !preg_match('/^\d{1,6}(\.\d{1,2})?$/', $gastoStr)) {
            $errors[] = 'Monto gastado: solo números (máx. 6 dígitos).';
        }
        if ($isAdmin && !preg_match('/^\d{1,6}(\.\d{1,2})?$/', $monto)) {
            $errors[] = 'Monto cobrado: solo números (máx. 6 dígitos).';
        }

        if (!$errors) {
            $data = [
                'fecha' => $fecha,
                'id_vehiculo' => $idVehiculo,
                'id_cliente' => $idCliente,
                'kilometraje' => (int)$kmStr,
                'atencion' => $atencion,
                'recomendaciones' => $recomendaciones,
            ];
            if ($action === 'create_visita') {
                $data['monto_gastado'] = $isAdmin ? (float)$gastoStr : 0.0;
                $data['monto'] = $isAdmin ? (float)$monto : 0.0;
                $data['creado_en'] = adncar_now();
                $data['activo'] = '1';
                adncar_insert('visitas', $data);
            } else {
                if ($isAdmin) {
                    $data['monto_gastado'] = (float)$gastoStr;
                    $data['monto'] = (float)$monto;
                }
                if (adncar_find('visitas', $id)) {
                    adncar_update('visitas', $id, $data);
                }
            }
            adncar_redirect('index.php?page=visitas&ok=1');
        } else {
            $flash = implode(' ', $errors);
        }
    }

    if ($action === 'toggle_visita') {
        adncar_require_admin();
        $id = (int)($_POST['id'] ?? 0);
        $state = (int)($_POST['state'] ?? 1);
        adncar_toggle('visitas', $id, $state === 1);
        adncar_redirect('index.php?page=visitas');
    }
}

if (isset($_GET['ok'])) {
    $flash = 'Cambios guardados correctamente.';
}

$visitas = adncar_read('visitas');
usort($visitas, fn($a, $b) => strcmp($b['fecha'], $a['fecha']) ?: ((int)$b['id'] - (int)$a['id']));

$visitasJson = [];
foreach ($visitas as $v) {
    $item = [
        'id' => (int)$v['id'],
        'fecha' => adncar_date($v['fecha']),
        'fecha_iso' => date('Y-m-d', strtotime($v['fecha'])),
        'id_vehiculo' => (int)$v['id_vehiculo'],
        'id_cliente' => (int)$v['id_cliente'],
        'kilometraje' => (int)($v['kilometraje'] ?? 0),
        'atencion' => $v['atencion'],
        'recomendaciones' => $v['recomendaciones'],
    ];
    if ($isAdmin) {
        $item['monto_gastado'] = $v['monto_gastado'] ?? '0.00';
        $item['monto'] = $v['monto'];
        $item['pdf_url'] = adncar_visita_public_url((int)$v['id']);
    }
    $visitasJson[] = $item;
}

$vehiculosJson = [];
foreach (adncar_read('vehiculos') as $v) {
    if ((int)($v['activo'] ?? 1) === 1) {
        $vehiculosJson[] = ['id' => (int)$v['id'], 'marca' => $v['marca'], 'modelo' => $v['modelo'], 'placa' => $v['placa']];
    }
}

$clientesJson = [];
foreach (adncar_read('clientes') as $c) {
    if ((int)($c['activo'] ?? 1) === 1) {
        $clientesJson[] = ['id' => (int)$c['id'], 'nombre' => $c['nombre'], 'documento' => $c['documento'], 'telefono' => $c['telefono']];
    }
}
$clientesVehiculosJson = [];
foreach ($clientesJson as $c) {
    $clientesVehiculosJson[$c['id']] = array_map(function ($v) {
        return ['id' => (int)$v['id'], 'marca' => $v['marca'], 'modelo' => $v['modelo'], 'placa' => $v['placa']];
    }, adncar_vehiculos_of($c['id']));
}
?>
<script>
window.ADATA = {
    is_admin: <?php echo $isAdmin ? 'true' : 'false'; ?>,
    business_name: <?php echo json_encode(adncar_business_name(), JSON_UNESCAPED_UNICODE); ?>,
    vehiculos: <?php echo json_encode($vehiculosJson, JSON_UNESCAPED_UNICODE); ?>,
    clientes: <?php echo json_encode($clientesJson, JSON_UNESCAPED_UNICODE); ?>,
    clientes_vehiculos: <?php echo json_encode($clientesVehiculosJson, JSON_UNESCAPED_UNICODE); ?>,
    visitas: <?php echo json_encode($visitasJson, JSON_UNESCAPED_UNICODE); ?>
};
</script>

<section class="page-head">
    <div>
        <h2>Visitas</h2>
        <p class="muted">Registra las atenciones del taller.</p>
    </div>
    <button type="button" class="btn btn-primary" id="btnNuevaVisita">+ Agregar Visita</button>
</section>

<?php if ($flash): ?>
    <div class="alert alert-success" id="flash"><?php echo e($flash); ?></div>
<?php endif; ?>

<div class="card">
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr><th>Fecha</th><th>Auto</th><th>Cliente</th><th>Atención</th><th>Recomendaciones</th><?php if ($isAdmin): ?><th>Costo</th><th>Monto</th><?php endif; ?><th class="actions-col">Acciones</th></tr>
            </thead>
            <tbody>
                <?php foreach ($visitas as $v): ?>
                    <?php
                    $archived = (int)($v['activo'] ?? 1) !== 1;
                    $veh = adncar_vehiculo((int)$v['id_vehiculo']);
                    $cli = adncar_cliente((int)$v['id_cliente']);
                    ?>
                    <tr class="<?php echo $archived ? 'archived' : ''; ?>">
                        <td><?php echo adncar_date($v['fecha']); ?></td>
                        <td><?php echo e(($veh['marca'] ?? '') . ' ' . ($veh['modelo'] ?? '') . ' · ' . ($veh['placa'] ?? '')); ?></td>
                        <td><?php echo e($cli['nombre'] ?? '—'); ?></td>
                        <td class="cell-truncate" title="<?php echo e($v['atencion']); ?>"><?php echo e($v['atencion']); ?></td>
                        <td class="cell-truncate" title="<?php echo e($v['recomendaciones']); ?>"><?php echo e($v['recomendaciones']); ?></td>
                        <?php if ($isAdmin): ?>
                        <td><?php echo adncar_money($v['monto_gastado'] ?? 0); ?></td>
                        <td><?php echo adncar_money($v['monto']); ?></td>
                        <?php endif; ?>
                        <td class="row-actions">
                            <button class="btn btn-icon" data-edit-visita="<?php echo (int)$v['id']; ?>" title="Editar" aria-label="Editar visita">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
                            </button>
                            <?php if ($isAdmin): ?>
                            <button class="btn btn-icon btn-whatsapp-icon" data-whatsapp="<?php echo (int)$v['id']; ?>" title="Enviar PDF por WhatsApp" aria-label="Enviar PDF por WhatsApp">
                                <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M19.05 4.91A9.92 9.92 0 0 0 12.04 2c-5.46 0-9.91 4.45-9.91 9.91 0 1.75.46 3.45 1.32 4.95L2 22l5.25-1.38a9.9 9.9 0 0 0 4.79 1.22h.01c5.46 0 9.91-4.45 9.91-9.91 0-2.65-1.03-5.14-2.91-7.02zM12.04 20.15h-.01a8.2 8.2 0 0 1-4.18-1.15l-.3-.18-3.12.82.83-3.04-.2-.31a8.26 8.26 0 0 1-1.26-4.38c0-4.54 3.7-8.23 8.24-8.23 2.2 0 4.27.86 5.82 2.42a8.19 8.19 0 0 1 2.41 5.82c0 4.54-3.7 8.24-8.23 8.24zM16.9 13.3c-.27-.14-1.6-.79-1.85-.88-.25-.09-.43-.14-.61.13-.18.27-.7.88-.86 1.06-.16.18-.32.2-.59.07-.27-.14-1.14-.42-2.16-1.33-.8-.72-1.34-1.6-1.5-1.87-.16-.27-.02-.41.12-.55.12-.12.27-.32.4-.48.13-.16.18-.27.27-.46.09-.18.05-.34-.02-.48-.07-.14-.61-1.46-.83-2-.22-.52-.44-.45-.61-.46h-.52c-.18 0-.47.07-.72.34-.25.27-.95.93-.95 2.27s.97 2.64 1.11 2.82c.14.18 1.92 2.93 4.65 4.11.65.28 1.16.45 1.55.58.65.21 1.25.18 1.72.11.53-.08 1.6-.65 1.83-1.28.22-.63.22-1.17.16-1.28-.07-.11-.25-.18-.52-.32z"/></svg>
                            </button>
                            <a class="btn btn-icon btn-pdf-icon" href="pdf_visita.php?id=<?php echo (int)$v['id']; ?>&download=1" title="Descargar PDF" aria-label="Descargar PDF">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M16 13H8M16 17H8M10 9H8"/></svg>
                            </a>
                            <form method="post" class="inline-form">
                                <?php echo adncar_csrf_field(); ?>
                                <input type="hidden" name="action" value="toggle_visita">
                                <input type="hidden" name="id" value="<?php echo (int)$v['id']; ?>">
                                <input type="hidden" name="state" value="<?php echo $archived ? 1 : 0; ?>">
                                <button class="btn btn-icon <?php echo $archived ? 'btn-ghost-icon' : 'btn-danger-soft-icon'; ?>" title="<?php echo $archived ? 'Reactivar' : 'Archivar'; ?>" aria-label="<?php echo $archived ? 'Reactivar' : 'Archivar'; ?>">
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
                <?php if (!$visitas): ?>
                    <tr><td colspan="<?php echo $isAdmin ? 8 : 6; ?>" class="empty">Aún no hay visitas registradas.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Agregar/Editar Visita -->
<div class="modal-overlay" id="visitaModal" hidden>
    <div class="modal modal-lg">
        <div class="modal-head">
            <h3 id="visitaModalTitle">Agregar Visita</h3>
            <button type="button" class="modal-close" data-close-modal>&times;</button>
        </div>
        <form method="post" id="visitaForm">
            <?php echo adncar_csrf_field(); ?>
            <input type="hidden" name="action" id="visitaAction" value="create_visita">
            <input type="hidden" name="id" id="visitaId" value="">
            <div class="form-grid">
                <div class="field">
                    <label for="v_fecha">Fecha de Visita *</label>
                    <input type="date" id="v_fecha" name="fecha" required>
                </div>
                <div class="field">
                    <label for="v_cliente">Cliente *</label>
                    <input type="text" id="v_cliente" class="autocomplete-input" autocomplete="off" placeholder="Escribe mínimo 3 letras para buscar, o elige de la lista…" required>
                    <input type="hidden" name="id_cliente" id="v_cliente_hidden">
                    <div class="autocomplete-list" id="v_cliente_list"></div>
                    <p class="autocomplete-hint muted" id="v_cliente_hint">Se muestran los últimos 15 clientes.</p>
                </div>
                <div class="field">
                    <label for="v_vehiculo">Auto del cliente *</label>
                    <select id="v_vehiculo" name="id_vehiculo" disabled required>
                        <option value="">Selecciona primero un cliente…</option>
                    </select>
                </div>
                <div class="field">
                    <label for="v_kilometraje">Kilometraje <span class="req-optional">(km)</span></label>
                    <input type="text" id="v_kilometraje" name="kilometraje" maxlength="9" inputmode="numeric" pattern="[0-9]{0,9}" placeholder="0" value="0">
                </div>
                <div class="field field-full">
                    <label for="v_atencion">Atención *</label>
                    <textarea id="v_atencion" name="atencion" rows="2" maxlength="255" required></textarea>
                </div>
                <div class="field field-full">
                    <label for="v_recomendaciones">Recomendaciones *</label>
                    <textarea id="v_recomendaciones" name="recomendaciones" rows="2" maxlength="255" required></textarea>
                </div>
                <?php if ($isAdmin): ?>
                <div class="field">
                    <label for="v_monto_gastado">Monto Gastado <span class="req-optional">(opcional)</span></label>
                    <input type="text" id="v_monto_gastado" name="monto_gastado" maxlength="8" inputmode="decimal" placeholder="0.00">
                </div>
                <div class="field">
                    <label for="v_monto">Monto Cobrado *</label>
                    <input type="text" id="v_monto" name="monto" maxlength="8" inputmode="decimal" placeholder="0.00" required>
                </div>
                <?php endif; ?>
            </div>
            <div class="modal-actions">
                <button type="submit" class="btn btn-primary">Guardar</button>
                <button type="button" class="btn" data-close-modal>Cancelar</button>
            </div>
        </form>
    </div>
</div>
