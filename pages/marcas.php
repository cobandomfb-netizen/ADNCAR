<?php
/** Marcas & Modelos: CRUD separado de marcas y modelos (solo Administrador). */
if (!defined('ADNCAR_APP')) {
    http_response_code(403);
    exit('Acceso denegado.');
}
adncar_require_admin();

$flash = '';
$flashType = 'success';
$pdo = adncar_pdo();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    adncar_require_csrf();
    $action = (string)($_POST['action'] ?? '');

    // --- CREAR MARCA (con o sin modelos iniciales) ---
    if ($action === 'create_brand') {
        $marca = trim((string)($_POST['marca'] ?? ''));
        $modelosRaw = trim((string)($_POST['modelos_iniciales'] ?? ''));

        $errors = [];
        if ($marca === '' || mb_strlen($marca) > 100) {
            $errors[] = 'Nombre de la marca: obligatorio (máx. 100 caracteres).';
        }
        if (!$errors) {
            $chk = $pdo->prepare('SELECT COUNT(*) FROM marcas_modelos WHERE LOWER(marca) = LOWER(?)');
            $chk->execute([$marca]);
            if ((int)$chk->fetchColumn() > 0) {
                $errors[] = 'La marca "' . $marca . '" ya existe.';
            }
        }

        if (!$errors) {
            $modelos = array_values(array_unique(array_filter(
                array_map('trim', explode(',', $modelosRaw)),
                fn($m) => $m !== '' && mb_strlen($m) <= 100
            )));
            if ($modelos) {
                $ins = $pdo->prepare('INSERT INTO marcas_modelos (marca, modelo) VALUES (?, ?)');
                foreach ($modelos as $mo) {
                    $ins->execute([$marca, $mo]);
                }
            } else {
                $pdo->prepare('INSERT INTO marcas_modelos (marca, modelo) VALUES (?, ?)')->execute([$marca, '']);
            }
            adncar_redirect('index.php?page=marcas&ok=1');
        } else {
            $flash = implode(' ', $errors);
            $flashType = 'danger';
        }
    }

    // --- RENOMBRAR MARCA ---
    if ($action === 'rename_brand') {
        $oldMarca = trim((string)($_POST['old_marca'] ?? ''));
        $newMarca = trim((string)($_POST['marca'] ?? ''));

        $errors = [];
        if ($oldMarca === '' || $newMarca === '' || mb_strlen($newMarca) > 100) {
            $errors[] = 'Nombre de marca inválido.';
        }
        if (!$errors && mb_strtolower($oldMarca) !== mb_strtolower($newMarca)) {
            $chk = $pdo->prepare('SELECT COUNT(*) FROM marcas_modelos WHERE LOWER(marca) = LOWER(?)');
            $chk->execute([$newMarca]);
            if ((int)$chk->fetchColumn() > 0) {
                $errors[] = 'Ya existe otra marca con el nombre "' . $newMarca . '".';
            }
        }
        if (!$errors) {
            $pdo->prepare('UPDATE marcas_modelos SET marca = ? WHERE LOWER(marca) = LOWER(?)')->execute([$newMarca, $oldMarca]);
            adncar_redirect('index.php?page=marcas&ok=1');
        } else {
            $flash = implode(' ', $errors);
            $flashType = 'danger';
        }
    }

    // --- ELIMINAR MARCA COMPLETA ---
    if ($action === 'delete_brand') {
        $marca = trim((string)($_POST['marca'] ?? ''));
        if ($marca !== '') {
            $pdo->prepare('DELETE FROM marcas_modelos WHERE LOWER(marca) = LOWER(?)')->execute([$marca]);
        }
        adncar_redirect('index.php?page=marcas&ok=1');
    }

    // --- CREAR / EDITAR MODELO ---
    if ($action === 'create_model' || $action === 'edit_model') {
        $id     = (int)($_POST['id'] ?? 0);
        $marca  = trim((string)($_POST['marca'] ?? ''));
        $modelo = trim((string)($_POST['modelo'] ?? ''));

        $errors = [];
        if ($marca === '' || mb_strlen($marca) > 100) {
            $errors[] = 'Selecciona una marca válida.';
        }
        if ($modelo === '' || mb_strlen($modelo) > 100) {
            $errors[] = 'Modelo: obligatorio (máx. 100 caracteres).';
        }

        if (!$errors) {
            $stmt = $pdo->prepare('SELECT id FROM marcas_modelos WHERE LOWER(marca) = LOWER(?) AND LOWER(modelo) = LOWER(?) LIMIT 1');
            $stmt->execute([$marca, $modelo]);
            $dup = $stmt->fetch();
            if ($dup && ($action === 'create_model' || (int)$dup['id'] !== $id)) {
                $errors[] = 'Ese modelo ya existe para la marca seleccionada.';
            }
        }

        if (!$errors) {
            if ($action === 'create_model') {
                // Si la marca tenía una fila vacía (recién creada sin modelos), la eliminamos
                $pdo->prepare("DELETE FROM marcas_modelos WHERE LOWER(marca) = LOWER(?) AND modelo = ''")->execute([$marca]);
                adncar_insert('marcas_modelos', [
                    'marca'  => $marca,
                    'modelo' => $modelo,
                ]);
            } else {
                if (adncar_find('marcas_modelos', $id)) {
                    adncar_update('marcas_modelos', $id, [
                        'marca'  => $marca,
                        'modelo' => $modelo,
                    ]);
                }
            }
            adncar_redirect('index.php?page=marcas&ok=1');
        } else {
            $flash = implode(' ', $errors);
            $flashType = 'danger';
        }
    }

    // --- ELIMINAR MODELO INDIVIDUAL ---
    if ($action === 'delete_model') {
        $id = (int)($_POST['id'] ?? 0);
        $row = $id > 0 ? adncar_find('marcas_modelos', $id) : null;
        if ($row) {
            $marca = (string)$row['marca'];
            adncar_delete('marcas_modelos', $id);
            // Si era el último modelo de la marca, conservamos la marca sin modelos
            $cnt = $pdo->prepare('SELECT COUNT(*) FROM marcas_modelos WHERE LOWER(marca) = LOWER(?)');
            $cnt->execute([$marca]);
            if ((int)$cnt->fetchColumn() === 0) {
                $pdo->prepare('INSERT INTO marcas_modelos (marca, modelo) VALUES (?, ?)')->execute([$marca, '']);
            }
        }
        adncar_redirect('index.php?page=marcas&ok=1');
    }
}

if (isset($_GET['ok']) && $flash === '') {
    $flash = 'Cambios guardados correctamente.';
}

$allRows = adncar_read('marcas_modelos');
$grupos = [];
foreach ($allRows as $r) {
    $m = trim((string)$r['marca']);
    $mo = trim((string)$r['modelo']);
    if ($m === '') continue;
    if (!isset($grupos[$m])) {
        $grupos[$m] = [];
    }
    if ($mo !== '') {
        $grupos[$m][] = ['id' => (int)$r['id'], 'marca' => $m, 'modelo' => $mo];
    }
}
ksort($grupos, SORT_NATURAL | SORT_FLAG_CASE);
foreach ($grupos as &$lista) {
    usort($lista, fn($a, $b) => strcasecmp($a['modelo'], $b['modelo']));
}
unset($lista);

$marcasUnicas = array_keys($grupos);
$modelosJson = [];
foreach ($grupos as $lista) {
    foreach ($lista as $item) {
        $modelosJson[] = $item;
    }
}
?>
<script>
window.ADATA = {
    marcas_rows: <?php echo json_encode($modelosJson, JSON_UNESCAPED_UNICODE); ?>
};
</script>

<section class="page-head">
    <div>
        <h2>Marcas & Modelos</h2>
        <p class="muted">Crea marcas de vehículos y administra sus modelos disponibles.</p>
    </div>
    <div style="display:flex;gap:.5rem;flex-wrap:wrap">
        <button type="button" class="btn btn-outline" id="btnNuevaBrand">+ Nueva Marca</button>
        <button type="button" class="btn btn-primary" id="btnNuevaMarca">+ Nuevo Modelo</button>
    </div>
</section>

<?php if ($flash): ?>
    <div class="alert alert-<?php echo $flashType === 'danger' ? 'danger' : 'success'; ?>" id="flash"><?php echo e($flash); ?></div>
<?php endif; ?>

<div class="card">
    <div class="field" style="max-width:360px">
        <input type="search" id="filtroMarcas" placeholder="Filtrar por marca o modelo…" autocomplete="off">
    </div>
    <div class="table-wrap">
        <table class="table" id="marcasTable">
            <thead>
                <tr><th>Marca</th><th>Modelos</th><th class="actions-col">Acciones Marca</th></tr>
            </thead>
            <tbody>
                <?php foreach ($grupos as $marcaNombre => $modelos): ?>
                    <?php
                    $searchTxt = mb_strtolower($marcaNombre . ' ' . implode(' ', array_column($modelos, 'modelo')));
                    ?>
                    <tr data-marca-row="<?php echo e($searchTxt); ?>">
                        <td style="white-space:nowrap">
                            <strong><?php echo e($marcaNombre); ?></strong>
                            <span class="muted" style="font-size:.8rem">(<?php echo count($modelos); ?>)</span>
                        </td>
                        <td>
                            <div class="model-chips">
                                <?php foreach ($modelos as $mo): ?>
                                    <span class="model-chip">
                                        <span><?php echo e($mo['modelo']); ?></span>
                                        <button type="button" class="chip-btn" data-edit-marca="<?php echo (int)$mo['id']; ?>" title="Editar modelo" aria-label="Editar modelo">✎</button>
                                        <form method="post" class="inline-form" onsubmit="return confirm('¿Eliminar el modelo <?php echo e($mo['modelo']); ?>?');">
                                            <?php echo adncar_csrf_field(); ?>
                                            <input type="hidden" name="action" value="delete_model">
                                            <input type="hidden" name="id" value="<?php echo (int)$mo['id']; ?>">
                                            <button type="submit" class="chip-btn chip-btn-del" title="Eliminar modelo" aria-label="Eliminar modelo">&times;</button>
                                        </form>
                                    </span>
                                <?php endforeach; ?>
                                <?php if (!$modelos): ?>
                                    <span class="muted">Sin modelos aún</span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td class="row-actions">
                            <button type="button" class="btn btn-sm btn-outline" data-add-model-for="<?php echo e($marcaNombre); ?>" title="Agregar modelo a esta marca">+ Modelo</button>
                            <button type="button" class="btn btn-icon" data-rename-brand="<?php echo e($marcaNombre); ?>" title="Renombrar marca" aria-label="Renombrar marca">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
                            </button>
                            <form method="post" class="inline-form" onsubmit="return confirm('¿Eliminar la marca <?php echo e($marcaNombre); ?> y todos sus modelos?');">
                                <?php echo adncar_csrf_field(); ?>
                                <input type="hidden" name="action" value="delete_brand">
                                <input type="hidden" name="marca" value="<?php echo e($marcaNombre); ?>">
                                <button class="btn btn-icon btn-danger-soft-icon" title="Eliminar marca" aria-label="Eliminar marca">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$grupos): ?>
                    <tr><td colspan="3" class="empty">No hay marcas registradas.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Crear / Renombrar Marca -->
<div class="modal-overlay" id="brandModal" hidden>
    <div class="modal">
        <div class="modal-head">
            <h3 id="brandModalTitle">Nueva Marca</h3>
            <button type="button" class="modal-close" data-close-modal>&times;</button>
        </div>
        <form method="post" id="brandForm" autocomplete="off">
            <?php echo adncar_csrf_field(); ?>
            <input type="hidden" name="action" id="brandAction" value="create_brand">
            <input type="hidden" name="old_marca" id="brandOld" value="">
            <div class="field">
                <label for="b_marca">Nombre de la Marca *</label>
                <input type="text" id="b_marca" name="marca" maxlength="100" required placeholder="ej. Subaru">
            </div>
            <div class="field" id="b_modelos_wrap">
                <label for="b_modelos">Modelos iniciales <span class="req-optional">(opcional, separados por coma)</span></label>
                <input type="text" id="b_modelos" name="modelos_iniciales" placeholder="ej. Impreza, Forester, XV">
            </div>
            <div class="modal-actions">
                <button type="submit" class="btn btn-primary">Guardar</button>
                <button type="button" class="btn" data-close-modal>Cancelar</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Crear / Editar Modelo -->
<div class="modal-overlay" id="marcaModal" hidden>
    <div class="modal">
        <div class="modal-head">
            <h3 id="marcaModalTitle">Nuevo Modelo</h3>
            <button type="button" class="modal-close" data-close-modal>&times;</button>
        </div>
        <form method="post" id="marcaForm" autocomplete="off">
            <?php echo adncar_csrf_field(); ?>
            <input type="hidden" name="action" id="marcaAction" value="create_model">
            <input type="hidden" name="id" id="marcaId" value="">
            <div class="field">
                <label for="m_marca">Marca *</label>
                <select id="m_marca" name="marca" required>
                    <option value="">Selecciona una marca…</option>
                    <?php foreach ($marcasUnicas as $mu): ?>
                        <option value="<?php echo e($mu); ?>"><?php echo e($mu); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="m_modelo">Modelo *</label>
                <input type="text" id="m_modelo" name="modelo" maxlength="100" required placeholder="ej. Corolla Cross">
            </div>
            <div class="modal-actions">
                <button type="submit" class="btn btn-primary">Guardar</button>
                <button type="button" class="btn" data-close-modal>Cancelar</button>
            </div>
        </form>
    </div>
</div>
