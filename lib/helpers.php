<?php
/**
 * ADNCAR - Funciones auxiliares (salida segura, fechas, formato, relaciones).
 */
declare(strict_types=1);

/** Escapa salida para HTML (anti-XSS). */
function e($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function adncar_redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function adncar_money($v): string
{
    return 'S/ ' . number_format((float)($v ?? 0), 2, '.', ',');
}

function adncar_money_js($v): string
{
    return number_format((float)($v ?? 0), 2, '.', ',');
}

/** Formatea kilometraje entero con separador de miles. */
function adncar_km($v): string
{
    return number_format((int)($v ?? 0), 0, '.', ',') . ' km';
}

/** Normaliza una placa de 6 caracteres a mayúsculas con guión: XXX-XXX. */
function adncar_format_placa(string $raw): string
{
    $clean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim($raw)));
    if (strlen($clean) > 6) {
        $clean = substr($clean, 0, 6);
    }
    if (strlen($clean) > 3) {
        return substr($clean, 0, 3) . '-' . substr($clean, 3);
    }
    return $clean;
}

/** Fecha en formato legible (d/m/Y). */
function adncar_date($v): string
{
    $t = strtotime((string)$v);
    return $t ? date('d/m/Y', $t) : '';
}

function adncar_now(): string
{
    return date('Y-m-d H:i:s');
}

/** Rango del mes actual: [inicio, fin] en formato Y-m-d. */
function adncar_current_month_range(): array
{
    return [date('Y-m-01'), date('Y-m-t')];
}

/**
 * Rango de periodo desde GET (p1, p2) o por defecto el mes actual.
 * Devuelve [desde, hasta] como timestamps Unix.
 */
function adncar_period_from_request(array $get): array
{
    [$from, $to] = adncar_current_month_range();
    if (!empty($get['p1']) && strtotime((string)$get['p1'])) {
        $from = date('Y-m-d', strtotime((string)$get['p1']));
    }
    if (!empty($get['p2']) && strtotime((string)$get['p2'])) {
        $to = date('Y-m-d', strtotime((string)$get['p2']));
    }
    $fromTs = strtotime($from . ' 00:00:00');
    $toTs = strtotime($to . ' 23:59:59');
    if ($fromTs > $toTs) {
        [$fromTs, $toTs] = [$toTs, $fromTs];
    }
    return [$fromTs, $toTs, $from, $to];
}

function adncar_in_period(string $fecha, int $fromTs, int $toTs): bool
{
    $t = strtotime($fecha);
    return $t !== false && $t >= $fromTs && $t <= $toTs;
}

/** Agrupa marcas_modelos en un mapa marca => modelos (solo modelos no vacíos). */
function adncar_brands_map(): array
{
    $map = [];
    foreach (adncar_read('marcas_modelos') as $row) {
        $marca = trim((string)$row['marca']);
        $modelo = trim((string)$row['modelo']);
        if ($marca !== '') {
            if (!isset($map[$marca])) {
                $map[$marca] = [];
            }
            if ($modelo !== '' && !in_array($modelo, $map[$marca], true)) {
                $map[$marca][] = $modelo;
            }
        }
    }
    ksort($map, SORT_NATURAL | SORT_FLAG_CASE);
    return $map;
}

/** Devuelve el vehículo por id (o null). */
function adncar_vehiculo(int $id): ?array
{
    return adncar_find('vehiculos', $id);
}

function adncar_cliente(int $id): ?array
{
    return adncar_find('clientes', $id);
}

/** Vehículos de un cliente (a través de vehiculos_clientes). */
function adncar_vehiculos_of(int $idCliente): array
{
    $ids = [];
    foreach (adncar_read('vehiculos_clientes') as $rel) {
        if ((int)$rel['id_cliente'] === $idCliente && (int)($rel['activo'] ?? 1) === 1) {
            $ids[(int)$rel['id_vehiculo']] = true;
        }
    }
    $out = [];
    foreach ($ids as $vid => $_) {
        $v = adncar_find('vehiculos', $vid);
        if ($v && (int)($v['activo'] ?? 1) === 1) {
            $out[] = $v;
        }
    }
    return $out;
}

/** Dueños (clientes) de un vehículo. */
function adncar_clientes_of(int $idVehiculo): array
{
    $out = [];
    foreach (adncar_read('vehiculos_clientes') as $rel) {
        if ((int)$rel['id_vehiculo'] === $idVehiculo && (int)($rel['activo'] ?? 1) === 1) {
            $c = adncar_find('clientes', (int)$rel['id_cliente']);
            if ($c && (int)($c['activo'] ?? 1) === 1) {
                $out[] = $c;
            }
        }
    }
    return $out;
}

/** Visitas de un cliente (las que él trajo). */
function adncar_visitas_of_cliente(int $idCliente): array
{
    return array_values(array_filter(
        adncar_read('visitas'),
        fn($v) => (int)($v['id_cliente'] ?? 0) === $idCliente
    ));
}

/** Visitas de un vehículo. */
function adncar_visitas_of_vehiculo(int $idVehiculo): array
{
    return array_values(array_filter(
        adncar_read('visitas'),
        fn($v) => (int)($v['id_vehiculo'] ?? 0) === $idVehiculo
    ));
}

/** Datos del negocio (sin el blob del logo para mantener liviana la consulta). */
function adncar_business(bool $fresh = false): array
{
    static $cache = null;
    if ($cache !== null && !$fresh) {
        return $cache;
    }
    $row = adncar_pdo()->query(
        'SELECT id, ruc, razon_social, nombre_comercial, nombre_tienda, direccion, telefono, logo_mime, logo_updated_at, creado_en FROM negocio ORDER BY id ASC LIMIT 1'
    )->fetch();
    $cache = $row ?: [
        'id'               => 0,
        'ruc'              => '',
        'razon_social'     => '',
        'nombre_comercial' => APP_NAME,
        'nombre_tienda'    => '',
        'direccion'        => '',
        'telefono'         => '',
        'logo_mime'        => null,
        'logo_updated_at'  => null,
        'creado_en'        => null,
    ];
    return $cache;
}

/** Nombre comercial del negocio (con respaldo a APP_NAME). */
function adncar_business_name(): string
{
    $b = adncar_business();
    $name = trim((string)($b['nombre_comercial'] ?? ''));
    return $name !== '' ? $name : APP_NAME;
}

/** URL pública del logo a través de logo.php (desde MySQL o respaldo en disco). */
function adncar_logo_url(): ?string
{
    $b = adncar_business();
    if (!empty($b['logo_mime']) && !empty($b['logo_updated_at'])) {
        return 'logo.php?v=' . (int)$b['logo_updated_at'];
    }
    $rel = adncar_meta('logo');
    if (!$rel) {
        return null;
    }
    $abs = DATA_DIR . DIRECTORY_SEPARATOR . basename($rel);
    if (is_file($abs)) {
        return 'logo.php?v=' . filemtime($abs);
    }
    return null;
}

/** Devuelve el binario y MIME del logo (MySQL primero, luego disco). */
function adncar_logo_binary(): ?array
{
    $row = adncar_pdo()->query('SELECT logo_mime, logo_data FROM negocio ORDER BY id ASC LIMIT 1')->fetch();
    if ($row && !empty($row['logo_mime']) && !empty($row['logo_data'])) {
        return ['mime' => (string)$row['logo_mime'], 'data' => (string)$row['logo_data']];
    }
    $rel = adncar_meta('logo');
    if ($rel) {
        $abs = DATA_DIR . DIRECTORY_SEPARATOR . basename($rel);
        if (is_file($abs)) {
            $ext = strtolower(pathinfo($abs, PATHINFO_EXTENSION));
            $mime = ALLOWED_LOGO_EXT[$ext] ?? null;
            if ($mime) {
                return ['mime' => $mime, 'data' => (string)file_get_contents($abs)];
            }
        }
    }
    return null;
}

/** Da nombre amigable a una ruta relativa para mostrar en listas. */
function adncar_logo_rel(): ?string
{
    return adncar_meta('logo');
}

/** Clave secreta persistente (en tabla meta) para firmar enlaces públicos de PDF. */
function adncar_pdf_secret(): string
{
    $secret = adncar_meta('pdf_secret');
    if (!$secret || strlen($secret) < 32) {
        $secret = bin2hex(random_bytes(32));
        adncar_meta('pdf_secret', $secret);
    }
    return $secret;
}

/** Token HMAC-SHA256 único para acceder al PDF público de una visita. */
function adncar_visita_token(int $visitaId): string
{
    return substr(hash_hmac('sha256', 'visita:' . $visitaId, adncar_pdf_secret()), 0, 24);
}

/** URL absoluta pública (firmada) del PDF de una visita. */
function adncar_visita_public_url(int $visitaId): string
{
    $scheme = function_exists('adncar_is_https') && adncar_is_https() ? 'https' : 'http';
    $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    $dir = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/index.php'))), '/');
    return $scheme . '://' . $host . $dir . '/orden.php?id=' . $visitaId . '&t=' . adncar_visita_token($visitaId);
}
