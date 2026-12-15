<?php
/** Dashboard: logo, filtro de periodo, gráfica pastel, visitas y monto. */
if (!defined('ADNCAR_APP')) {
    http_response_code(403);
    exit('Acceso denegado.');
}
adncar_require_admin();

[$fromTs, $toTs, $from, $to] = adncar_period_from_request($_GET);

$allVisitas = adncar_read('visitas');

$visitasPeriodo = array_values(array_filter(
    $allVisitas,
    fn($v) => adncar_in_period($v['fecha'], $fromTs, $toTs) && (int)($v['activo'] ?? 1) === 1
));

$montoTotal = array_sum(array_map(fn($v) => (float)$v['monto'], $visitasPeriodo));
$montoGastado = array_sum(array_map(fn($v) => (float)($v['monto_gastado'] ?? 0), $visitasPeriodo));
$utilidad = $montoTotal - $montoGastado;

$clientesTodos = adncar_read('clientes');
$recurrentes = 0;
$nuevos = 0;
foreach ($clientesTodos as $c) {
    if ((int)($c['activo'] ?? 1) !== 1) {
        continue;
    }
    $cid = (int)$c['id'];
    $hadVisitBefore = false;
    $visitInPeriod = false;
    foreach ($allVisitas as $v) {
        if ((int)$v['id_cliente'] !== $cid) {
            continue;
        }
        if (adncar_in_period($v['fecha'], $fromTs, $toTs)) {
            $visitInPeriod = true;
        } else {
            $hadVisitBefore = true;
        }
    }
    if ($hadVisitBefore) {
        if ($visitInPeriod) {
            $recurrentes++; // volvió en el periodo
        }
    } elseif ($visitInPeriod) {
        $nuevos++; // primera visita en el periodo
    } elseif (!empty($c['creado_en']) && adncar_in_period($c['creado_en'], $fromTs, $toTs)) {
        $nuevos++; // registrado en el periodo
    }
}
$totalClientes = $nuevos + $recurrentes;

function pie_slice(float $cx, float $cy, float $r, float $a1, float $a2): string
{
    $r1 = deg2rad($a1);
    $r2 = deg2rad($a2);
    $x1 = $cx + $r * sin($r1);
    $y1 = $cy - $r * cos($r1);
    $x2 = $cx + $r * sin($r2);
    $y2 = $cy - $r * cos($r2);
    $large = (($a2 - $a1) % 360) > 180 ? 1 : 0;
    return "M{$cx},{$cy} L{$x1},{$y1} A{$r},{$r} 0 {$large} 1 {$x2},{$y2} Z";
}

function pie_arc_path(float $cx, float $cy, float $r, float $a1, float $a2): string
{
    $a1 = (float)($a1 % 360);
    $a2 = (float)($a2 % 360);
    if ($a2 <= $a1) {
        $a2 += 360;
    }
    return pie_slice($cx, $cy, $r, $a1, $a2);
}

$P = [
    ['color' => '#2563eb', 'label' => 'Nuevos', 'value' => $nuevos],
    ['color' => '#93c5fd', 'label' => 'Recurrentes', 'value' => $recurrentes],
];
$svg = '';
$start = -90.0;
$cx = 110.0;
$cy = 110.0;
$r = 95.0;
if ($totalClientes > 0) {
    foreach ($P as $seg) {
        $frac = $seg['value'] / $totalClientes;
        $end = $start + $frac * 360;
        if ($frac >= 0.9999) {
            $svg .= '<circle cx="' . $cx . '" cy="' . $cy . '" r="' . $r . '" fill="' . $seg['color'] . '"/>';
        } elseif ($frac > 0) {
            $svg .= '<path d="' . pie_arc_path($cx, $cy, $r, $start, $end) . '" fill="' . $seg['color'] . '"/>';
        }
        $start = $end;
    }
}
?>
<section class="dash-head">
    <div>
        <h2>Panel de control</h2>
        <p class="muted">Resumen del taller para el periodo seleccionado.</p>
    </div>
</section>

<form class="card period-filter" method="get" action="index.php">
    <input type="hidden" name="page" value="dashboard">
    <div class="period-group">
        <div class="field">
            <label for="p1">Desde</label>
            <input type="date" id="p1" name="p1" value="<?php echo e($from); ?>">
        </div>
        <div class="field">
            <label for="p2">Hasta</label>
            <input type="date" id="p2" name="p2" value="<?php echo e($to); ?>">
        </div>
        <button type="submit" class="btn btn-primary">Filtrar</button>
        <a href="index.php?page=dashboard" class="btn">Mes actual</a>
    </div>
</form>

<div class="dash-grid">
    <div class="card dash-pie-card">
        <h3 class="card-title">Clientes por tipo</h3>
        <p class="muted">Nuevos vs. recurrentes en el periodo</p>
        <?php if ($totalClientes > 0): ?>
            <svg viewBox="0 0 220 220" class="pie-chart" role="img" aria-label="Gráfica de clientes">
                <?php echo $svg; ?>
                <circle cx="<?php echo $cx; ?>" cy="<?php echo $cy; ?>" r="<?php echo $r * 0.62; ?>" fill="#fff"/>
            </svg>
            <div class="pie-center">
                <strong><?php echo $totalClientes; ?></strong>
                <span>clientes</span>
            </div>
            <ul class="pie-legend">
                <?php foreach ($P as $seg): ?>
                    <li>
                        <span class="dot" style="background:<?php echo $seg['color']; ?>"></span>
                        <?php echo e($seg['label']); ?> · <strong><?php echo $seg['value']; ?></strong>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="empty">Sin clientes en el periodo seleccionado.</p>
        <?php endif; ?>
    </div>

    <div class="dash-groups">
        <div class="card stat-group">
            <h4 class="stat-group-title">Resumen financiero</h4>
            <div class="stat-group-grid">
                <div class="stat-item">
                    <span class="stat-icon stat-green">💰</span>
                    <div>
                        <p class="stat-label">Ingresos</p>
                        <p class="stat-value"><?php echo adncar_money($montoTotal); ?></p>
                    </div>
                </div>
                <div class="stat-item">
                    <span class="stat-icon stat-red">🧾</span>
                    <div>
                        <p class="stat-label">Costos</p>
                        <p class="stat-value"><?php echo adncar_money($montoGastado); ?></p>
                    </div>
                </div>
                <div class="stat-item">
                    <span class="stat-icon <?php echo $utilidad >= 0 ? 'stat-green' : 'stat-red'; ?>">📈</span>
                    <div>
                        <p class="stat-label">Utilidad</p>
                        <p class="stat-value <?php echo $utilidad >= 0 ? 'text-success' : 'text-danger'; ?>"><?php echo adncar_money($utilidad); ?></p>
                    </div>
                </div>
            </div>
        </div>

        <div class="card stat-group">
            <h4 class="stat-group-title">Actividad del periodo</h4>
            <div class="stat-group-grid">
                <div class="stat-item">
                    <span class="stat-icon stat-blue">🛠️</span>
                    <div>
                        <p class="stat-label">Visitas</p>
                        <p class="stat-value"><?php echo count($visitasPeriodo); ?></p>
                    </div>
                </div>
                <div class="stat-item">
                    <span class="stat-icon stat-amber">🚗</span>
                    <div>
                        <p class="stat-label">Nuevos clientes</p>
                        <p class="stat-value"><?php echo $nuevos; ?></p>
                    </div>
                </div>
                <div class="stat-item">
                    <span class="stat-icon stat-slate">🔄</span>
                    <div>
                        <p class="stat-label">Clientes recurrentes</p>
                        <p class="stat-value"><?php echo $recurrentes; ?></p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card dash-latest">
    <h3 class="card-title">Últimas visitas del periodo</h3>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr><th>Fecha</th><th>Auto</th><th>Cliente</th><th>Atención</th><th>Monto</th></tr>
            </thead>
            <tbody>
                <?php
                usort($visitasPeriodo, fn($a, $b) => strcmp($b['fecha'], $a['fecha']));
                $recent = array_slice($visitasPeriodo, 0, 8);
                ?>
                <?php foreach ($recent as $v): ?>
                    <?php
                    $veh = adncar_vehiculo((int)$v['id_vehiculo']);
                    $cli = adncar_cliente((int)$v['id_cliente']);
                    ?>
                    <tr>
                        <td><?php echo adncar_date($v['fecha']); ?></td>
                        <td><?php echo e(($veh['marca'] ?? '') . ' ' . ($veh['modelo'] ?? '') . ' · ' . ($veh['placa'] ?? '')); ?></td>
                        <td><?php echo e($cli['nombre'] ?? '—'); ?></td>
                        <td class="cell-truncate" title="<?php echo e($v['atencion']); ?>"><?php echo e($v['atencion']); ?></td>
                        <td><?php echo adncar_money($v['monto']); ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$recent): ?>
                    <tr><td colspan="5" class="empty">No hay visitas registradas en este periodo.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
