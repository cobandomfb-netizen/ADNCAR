<?php
/** Clientes & Autos: crear/editar (hasta 5 vehículos por cliente), historial, archivar/activar. */
if (!defined('ADNCAR_APP')) {
    http_response_code(403);
    exit('Acceso denegado.');
}

$isAdmin = adncar_is_admin();
$pdo = adncar_pdo();
$flash = '';
$flashType = 'success';

/** Busca un vehículo por placa considerando formato con o sin guión. */
function adncar_find_vehiculo_placa(PDO $pdo, string $placaFormatted): ?array
{
    $noHyphen = str_replace('-', '', $placaFormatted);
    $stmt = $pdo->prepare('SELECT * FROM vehiculos WHERE UPPER(placa) = ? OR UPPER(REPLACE(placa, "-", "")) = ? LIMIT 1');
    $stmt->execute([$placaFormatted, $noHyphen]);
    $row = $stmt->fetch();
    return $row !== false ? $row : null;
}

/** Extrae y valida el listado de vehículos enviado desde el formulario (1 a 5). */
function adncar_parse_vehiculos_post(array $post, array &$errors): array
{
    $ids     = is_array($post['veh_id'] ?? null) ? $post['veh_id'] : [];
    $marcas  = is_array($post['veh_marca'] ?? null) ? $post['veh_marca'] : [];
    $modelos = is_array($post['veh_modelo'] ?? null) ? $post['veh_modelo'] : [];
    $placas  = is_array($post['veh_placa'] ?? null) ? $post['veh_placa'] : [];

    $count = max(count($marcas), count($modelos), count($placas));
    if ($count < 1) {
        $errors[] = 'Debes registrar al menos un vehículo.';
        return [];
    }
    if ($count > 5) {
        $errors[] = 'Máximo 5 vehículos por cliente.';
        return [];
    }

    $rows = [];
    $seenPlates = [];
    for ($i = 0; $i < $count; $i++) {
        $n = $i + 1;
        $vid    = (int)($ids[$i] ?? 0);
        $marca  = trim((string)($marcas[$i] ?? ''));
        $modelo = trim((string)($modelos[$i] ?? ''));
        $placa  = adncar_format_placa((string)($placas[$i] ?? ''));

        if ($marca === '') {
            $errors[] = "Vehículo #{$n}: la marca es obligatoria.";
        }
        if ($modelo === '') {
            $errors[] = "Vehículo #{$n}: el modelo es obligatorio.";
        }
        if (!preg_match('/^[A-Z0-9]{3}-[A-Z0-9]{3}$/', $placa)) {
            $errors[] = "Vehículo #{$n}: la placa debe tener 6 caracteres (ej. ABC-123).";
        } elseif (isset($seenPlates[$placa])) {
            $errors[] = "La placa {$placa} está repetida en el formulario.";
        } else {
            $seenPlates[$placa] = true;
        }

        $rows[] = [
            'id'     => $vid,
            'marca'  => $marca,
            'modelo' => $modelo,
            'placa'  => $placa,
        ];
    }
    return $rows;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    adncar_require_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create_client') {
        $nombre = trim((string)($_POST['nombre'] ?? ''));
        $documento = strtoupper(trim((string)($_POST['documento'] ?? '')));
        $telefono = preg_replace('/\D+/', '', (string)($_POST['telefono'] ?? ''));

        $errors = [];
        if ($documento !== '' && !preg_match('/^[A-Z0-9]{1,11}$/', $documento)) {
            $errors[] = 'Documento: máximo 11 caracteres (letras y números).';
        }
        if ($nombre === '' || !preg_match('/^[A-Za-zÁÉÍÓÚáéíóúÑñÜü\s\.\-\']{1,100}$/', $nombre)) {
            $errors[] = 'Cliente: obligatorio, solo letras (máx. 100).';
        }
        if (!preg_match('/^\d{1,11}$/', $telefono)) {
            $errors[] = 'Teléfono: obligatorio, solo números (máx. 11).';
        }
        $vehRows = adncar_parse_vehiculos_post($_POST, $errors);

        if (!$errors) {
            $idCliente = adncar_insert('clientes', [
                'documento' => $documento,
                'nombre'    => $nombre,
                'telefono'  => $telefono,
                'creado_en' => adncar_now(),
                'activo'    => '1',
            ]);
            foreach ($vehRows as $vr) {
                $veh = adncar_find_vehiculo_placa($pdo, $vr['placa']);
                if (!$veh) {
                    $idVeh = adncar_insert('vehiculos', [
                        'marca'     => $vr['marca'],
                        'modelo'    => $vr['modelo'],
                        'placa'     => $vr['placa'],
                        'creado_en' => adncar_now(),
                        'activo'    => '1',
                    ]);
                } else {
                    $idVeh = (int)$veh['id'];
                    adncar_update('vehiculos', $idVeh, [
                        'marca'  => $vr['marca'],
                        'modelo' => $vr['modelo'],
                        'placa'  => $vr['placa'],
                        'activo' => '1',
                    ]);
                }
                $chkRel = $pdo->prepare('SELECT id FROM vehiculos_clientes WHERE id_vehiculo = ? AND id_cliente = ? LIMIT 1');
                $chkRel->execute([$idVeh, $idCliente]);
                $relRow = $chkRel->fetch();
                if ($relRow) {
                    adncar_update('vehiculos_clientes', (int)$relRow['id'], ['activo' => '1']);
                } else {
                    adncar_insert('vehiculos_clientes', [
                        'id_vehiculo' => $idVeh,
                        'id_cliente'  => $idCliente,
                        'rol'         => 'dueño',
                        'creado_en'   => adncar_now(),
                        'activo'      => '1',
                    ]);
                }
            }
            adncar_redirect('index.php?page=clientes&ok=1');
        } else {
            $flash = implode(' ', $errors);
            $flashType = 'danger';
        }
    }

    if ($action === 'edit_client') {
        $id = (int)($_POST['id'] ?? 0);
        $nombre = trim((string)($_POST['nombre'] ?? ''));
        $documento = strtoupper(trim((string)($_POST['documento'] ?? '')));
        $telefono = preg_replace('/\D+/', '', (string)($_POST['telefono'] ?? ''));

        $errors = [];
        if (!$id || !adncar_find('clientes', $id)) {
            $errors[] = 'No se encontró el cliente.';
        }
        if ($documento !== '' && !preg_match('/^[A-Z0-9]{1,11}$/', $documento)) {
            $errors[] = 'Documento: máximo 11 caracteres (letras y números).';
        }
        if ($nombre === '' || !preg_match('/^[A-Za-zÁÉÍÓÚáéíóúÑñÜü\s\.\-\']{1,100}$/', $nombre)) {
            $errors[] = 'Cliente: obligatorio, solo letras (máx. 100).';
        }
        if (!preg_match('/^\d{1,11}$/', $telefono)) {
            $errors[] = 'Teléfono: obligatorio, solo números (máx. 11).';
        }
        $vehRows = adncar_parse_vehiculos_post($_POST, $errors);

        // Verificar vehículos existentes del cliente y posibles eliminaciones / conflictos de placa
        $currentVehs = $id ? adncar_vehiculos_of($id) : [];
        $currentById = [];
        foreach ($currentVehs as $cv) {
            $currentById[(int)$cv['id']] = $cv;
        }
        $submittedIds = [];
        foreach ($vehRows as $vr) {
            if ($vr['id'] > 0 && isset($currentById[$vr['id']])) {
                $submittedIds[$vr['id']] = true;
                // Verificar que la placa no pertenezca a otro vehículo distinto
                $other = adncar_find_vehiculo_placa($pdo, $vr['placa']);
                if ($other && (int)$other['id'] !== $vr['id']) {
                    $errors[] = "La placa {$vr['placa']} ya está registrada en otro vehículo.";
                }
            }
        }

        $toRemove = [];
        foreach ($currentById as $vid => $cv) {
            if (!isset($submittedIds[$vid])) {
                if (!$isAdmin) {
                    $errors[] = 'Solo el Administrador puede eliminar vehículos registrados.';
                } else {
                    $cntVis = $pdo->prepare('SELECT COUNT(*) FROM visitas WHERE id_vehiculo = ?');
                    $cntVis->execute([$vid]);
                    if ((int)$cntVis->fetchColumn() > 0) {
                        $errors[] = 'No se puede eliminar el vehículo ' . $cv['placa'] . ' porque tiene visitas registradas.';
                    } else {
                        $toRemove[] = $vid;
                    }
                }
            }
        }

        if (!$errors) {
            adncar_update('clientes', $id, [
                'documento' => $documento,
                'nombre'    => $nombre,
                'telefono'  => $telefono,
            ]);

            // Eliminar vehículos removidos (solo admin y sin visitas)
            foreach ($toRemove as $vid) {
                $pdo->prepare('DELETE FROM vehiculos_clientes WHERE id_cliente = ? AND id_vehiculo = ?')->execute([$id, $vid]);
                $otherRel = $pdo->prepare('SELECT COUNT(*) FROM vehiculos_clientes WHERE id_vehiculo = ? AND activo = 1');
                $otherRel->execute([$vid]);
                if ((int)$otherRel->fetchColumn() === 0) {
                    adncar_delete('vehiculos', $vid);
                }
            }

            // Actualizar existentes o crear nuevos vehículos
            foreach ($vehRows as $vr) {
                if ($vr['id'] > 0 && isset($currentById[$vr['id']])) {
                    adncar_update('vehiculos', $vr['id'], [
                        'marca'  => $vr['marca'],
                        'modelo' => $vr['modelo'],
                        'placa'  => $vr['placa'],
                    ]);
                } else {
                    $veh = adncar_find_vehiculo_placa($pdo, $vr['placa']);
                    if (!$veh) {
                        $idVeh = adncar_insert('vehiculos', [
                            'marca'     => $vr['marca'],
                            'modelo'    => $vr['modelo'],
                            'placa'     => $vr['placa'],
                            'creado_en' => adncar_now(),
                            'activo'    => '1',
                        ]);
                    } else {
                        $idVeh = (int)$veh['id'];
                        adncar_update('vehiculos', $idVeh, [
                            'marca'  => $vr['marca'],
                            'modelo' => $vr['modelo'],
                            'placa'  => $vr['placa'],
                            'activo' => '1',
                        ]);
                    }
                    $chkRel = $pdo->prepare('SELECT id FROM vehiculos_clientes WHERE id_vehiculo = ? AND id_cliente = ? LIMIT 1');
                    $chkRel->execute([$idVeh, $id]);
                    $relRow = $chkRel->fetch();
                    if ($relRow) {
                        adncar_update('vehiculos_clientes', (int)$relRow['id'], ['activo' => '1']);
                    } else {
                        adncar_insert('vehiculos_clientes', [
                            'id_vehiculo' => $idVeh,
                            'id_cliente'  => $id,
                            'rol'         => 'dueño',
                            'creado_en'   => adncar_now(),
                            'activo'      => '1',
                        ]);
                    }
                }
            }
            adncar_redirect('index.php?page=clientes&ok=1');
        } else {
            $flash = implode(' ', $errors);
            $flashType = 'danger';
        }
    }

    if ($action === 'toggle_client') {
        adncar_require_admin();
        $id = (int)($_POST['id'] ?? 0);
        $state = (int)($_POST['state'] ?? 1);
        adncar_toggle('clientes', $id, $state === 1);
        adncar_redirect('index.php?page=clientes');
    }

    if ($action === 'toggle_vehiculo') {
        adncar_require_admin();
        $id = (int)($_POST['id'] ?? 0);
        $state = (int)($_POST['state'] ?? 1);
        adncar_toggle('vehiculos', $id, $state === 1);
        adncar_redirect('index.php?page=clientes');
    }
}

if (isset($_GET['ok']) && $flash === '') {
    $flash = 'Cambios guardados correctamente.';
}

$clientes = adncar_read('clientes');
$marcas = adncar_brands_map();

$clientesJson = [];
$vehiculosJson = [];
$relacionesJson = [];
$vehiculosConVisitas = [];

foreach ($clientes as $c) {
    $clientesJson[] = ['id' => (int)$c['id'], 'nombre' => $c['nombre'], 'documento' => $c['documento'], 'telefono' => $c['telefono']];
}
foreach (adncar_read('vehiculos') as $v) {
    if ((int)($v['activo'] ?? 1) === 1) {
        $vehiculosJson[] = ['id' => (int)$v['id'], 'marca' => $v['marca'], 'modelo' => $v['modelo'], 'placa' => $v['placa']];
    }
}
foreach (adncar_read('vehiculos_clientes') as $r) {
    if ((int)($r['activo'] ?? 1) === 1) {
        $relacionesJson[] = ['id_vehiculo' => (int)$r['id_vehiculo'], 'id_cliente' => (int)$r['id_cliente'], 'rol' => $r['rol']];
    }
}
$visitasJson = [];
foreach (adncar_read('visitas') as $v) {
    $vehiculosConVisitas[(int)$v['id_vehiculo']] = true;
    $item = [
        'id'          => (int)$v['id'],
        'fecha'       => adncar_date($v['fecha']),
        'id_vehiculo' => (int)$v['id_vehiculo'],
        'id_cliente'  => (int)$v['id_cliente'],
        'atencion'    => $v['atencion'],
    ];
    if ($isAdmin) {
        $item['monto'] = adncar_money($v['monto']);
    }
    $visitasJson[] = $item;
}
?>
<script>
window.ADATA = {
    is_admin: <?php echo $isAdmin ? 'true' : 'false'; ?>,
    clientes: <?php echo json_encode($clientesJson, JSON_UNESCAPED_UNICODE); ?>,
    vehiculos: <?php echo json_encode($vehiculosJson, JSON_UNESCAPED_UNICODE); ?>,
    relaciones: <?php echo json_encode($relacionesJson, JSON_UNESCAPED_UNICODE); ?>,
    visitas: <?php echo json_encode($visitasJson, JSON_UNESCAPED_UNICODE); ?>,
    vehiculos_con_visitas: <?php echo json_encode(array_keys($vehiculosConVisitas)); ?>,
    marcas: <?php echo json_encode($marcas, JSON_UNESCAPED_UNICODE); ?>
};
</script>

<section class="page-head">
    <div>
        <h2>Clientes & Autos</h2>
        <p class="muted">Registra clientes y hasta 5 vehículos por cliente.</p>
    </div>
    <button type="button" class="btn btn-primary" id="btnNuevoCliente">+ Crear Cliente</button>
</section>

<?php if ($flash): ?>
    <div class="alert alert-<?php echo $flashType === 'danger' ? 'danger' : 'success'; ?>" id="flash"><?php echo e($flash); ?></div>
<?php endif; ?>

<div class="card">
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr><th>Documento</th><th>Cliente</th><th>Teléfono</th><th>Autos</th><th class="actions-col">Acciones</th></tr>
            </thead>
            <tbody>
                <?php foreach ($clientes as $c): ?>
                    <?php
                    $archived = (int)($c['activo'] ?? 1) !== 1;
                    $vehiculos = adncar_vehiculos_of((int)$c['id']);
                    ?>
                    <tr class="<?php echo $archived ? 'archived' : ''; ?>">
                        <td><?php echo e($c['documento'] ?: '—'); ?></td>
                        <td><strong><?php echo e($c['nombre']); ?></strong></td>
                        <td><?php echo e($c['telefono'] ?: '—'); ?></td>
                        <td>
                            <?php foreach ($vehiculos as $veh): ?>
                                <span class="badge"><?php echo e($veh['marca'] . ' ' . $veh['modelo']); ?> · <?php echo e($veh['placa']); ?></span>
                            <?php endforeach; ?>
                            <?php if (!$vehiculos): ?><span class="muted">—</span><?php endif; ?>
                        </td>
                        <td class="row-actions">
                            <button class="btn btn-icon" data-edit-cliente="<?php echo (int)$c['id']; ?>" title="Editar" aria-label="Editar cliente">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
                            </button>
                            <button class="btn btn-sm btn-outline" data-historial="<?php echo (int)$c['id']; ?>">Historial</button>
                            <?php if ($isAdmin): ?>
                            <form method="post" class="inline-form">
                                <?php echo adncar_csrf_field(); ?>
                                <input type="hidden" name="action" value="toggle_client">
                                <input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>">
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
                <?php if (!$clientes): ?>
                    <tr><td colspan="5" class="empty">Aún no hay clientes registrados.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Crear/Editar Cliente -->
<div class="modal-overlay" id="clienteModal" hidden>
    <div class="modal modal-lg">
        <div class="modal-head">
            <h3 id="clienteModalTitle">Crear Cliente</h3>
            <button type="button" class="modal-close" data-close-modal>&times;</button>
        </div>
        <form method="post" id="clienteForm">
            <?php echo adncar_csrf_field(); ?>
            <input type="hidden" name="action" id="clienteAction" value="create_client">
            <input type="hidden" name="id" id="clienteId" value="">
            <div class="form-grid">
                <div class="field">
                    <label for="c_documento"># Documento <span class="req-optional">(opcional)</span></label>
                    <input type="text" id="c_documento" name="documento" maxlength="11" pattern="[A-Za-z0-9]*" placeholder="11 caracteres: letras y números">
                </div>
                <div class="field">
                    <label for="c_nombre">Cliente *</label>
                    <input type="text" id="c_nombre" name="nombre" maxlength="100" required>
                </div>
                <div class="field">
                    <label for="c_telefono">Teléfono *</label>
                    <input type="tel" id="c_telefono" name="telefono" maxlength="11" inputmode="numeric" pattern="[0-9]*" required>
                </div>
            </div>

            <div class="veh-section-head">
                <h4>Vehículos del cliente <span class="req-optional">(mín. 1, máx. 5)</span></h4>
                <button type="button" class="btn btn-sm btn-outline" id="btnAddVehiculo">+ Agregar vehículo</button>
            </div>
            <div id="vehiculosList"></div>

            <div class="modal-actions">
                <button type="submit" class="btn btn-primary">Guardar</button>
                <button type="button" class="btn" data-close-modal>Cancelar</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Historial -->
<div class="modal-overlay" id="historialModal" hidden>
    <div class="modal modal-lg">
        <div class="modal-head">
            <h3 id="historialTitle">Historial de visitas</h3>
            <button type="button" class="modal-close" data-close-modal>&times;</button>
        </div>
        <div class="table-wrap">
            <table class="table" id="historialTable">
                <thead><tr><th>Fecha</th><th>Auto</th><th>Atención</th><?php if ($isAdmin): ?><th>Monto</th><th class="actions-col">PDF</th><?php endif; ?></tr></thead>
                <tbody></tbody>
            </table>
        </div>
        <div class="modal-actions">
            <button type="button" class="btn" data-close-modal>Cerrar</button>
        </div>
    </div>
</div>
