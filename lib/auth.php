<?php
/**
 * ADNCAR - Autenticación (sesión PHP), RBAC, CSRF y protección de login.
 */
declare(strict_types=1);

function adncar_is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
        return true;
    }
    return (int)($_SERVER['SERVER_PORT'] ?? 80) === 443;
}

function adncar_security_headers(): void
{
    if (headers_sent()) {
        return;
    }
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
}

function adncar_client_ip(): string
{
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    return substr($ip, 0, 45);
}

function adncar_session_start(): void
{
    adncar_security_headers();
    if (session_status() === PHP_SESSION_NONE) {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_set_cookie_params([
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => adncar_is_https(),
        ]);
        session_start();
    }
}

/* ==================== CSRF ==================== */

function adncar_csrf_token(): string
{
    adncar_session_start();
    if (empty($_SESSION['adncar_csrf']) || !is_string($_SESSION['adncar_csrf'])) {
        $_SESSION['adncar_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['adncar_csrf'];
}

function adncar_csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . htmlspecialchars(adncar_csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function adncar_verify_csrf(): bool
{
    adncar_session_start();
    $token = (string)($_POST['_csrf'] ?? '');
    $expected = (string)($_SESSION['adncar_csrf'] ?? '');
    return $token !== '' && $expected !== '' && hash_equals($expected, $token);
}

function adncar_require_csrf(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !adncar_verify_csrf()) {
        http_response_code(403);
        echo 'Solicitud rechazada: token de seguridad inválido o expirado. Recarga la página e intenta nuevamente.';
        exit;
    }
}

/* ==================== RATE LIMIT LOGIN ==================== */

function adncar_login_rate_limited(string $ip): bool
{
    $pdo = adncar_pdo();
    // Limpiar intentos antiguos (> 1 día)
    $pdo->exec("DELETE FROM login_intentos WHERE intento_en < (NOW() - INTERVAL 1 DAY)");
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM login_intentos WHERE ip = ? AND intento_en >= (NOW() - INTERVAL 10 MINUTE)");
    $stmt->execute([$ip]);
    return (int)$stmt->fetchColumn() >= 5;
}

function adncar_record_login_failure(string $ip, string $user): void
{
    adncar_insert('login_intentos', [
        'ip'         => $ip,
        'usuario'    => substr($user, 0, 50),
        'intento_en' => date('Y-m-d H:i:s'),
    ]);
}

function adncar_clear_login_failures(string $ip): void
{
    $stmt = adncar_pdo()->prepare('DELETE FROM login_intentos WHERE ip = ?');
    $stmt->execute([$ip]);
}

/* ==================== AUTENTICACIÓN Y ROLES ==================== */

function adncar_logged_in(): bool
{
    return !empty($_SESSION['adncar_user_id']) && !empty($_SESSION['adncar_user']);
}

function adncar_current_user(): ?array
{
    if (!adncar_logged_in()) {
        return null;
    }
    return [
        'id'      => (int)$_SESSION['adncar_user_id'],
        'usuario' => (string)$_SESSION['adncar_user'],
        'nombre'  => (string)($_SESSION['adncar_nombre'] ?? $_SESSION['adncar_user']),
        'rol'     => (string)($_SESSION['adncar_rol'] ?? 'mecanico'),
    ];
}

function adncar_role(): string
{
    return (string)($_SESSION['adncar_rol'] ?? '');
}

function adncar_is_admin(): bool
{
    return adncar_logged_in() && adncar_role() === 'admin';
}

function adncar_home_page(): string
{
    return adncar_is_admin() ? 'dashboard' : 'visitas';
}

function adncar_attempt_login(string $user, string $pass, ?string &$errorMsg = null): bool
{
    $ip = adncar_client_ip();
    $uNorm = strtolower(trim($user));

    if (adncar_login_rate_limited($ip)) {
        $errorMsg = 'Demasiados intentos fallidos. Espera 10 minutos e intenta nuevamente.';
        return false;
    }

    $row = adncar_find_by('usuarios', 'usuario', $uNorm);
    if (!$row || (int)($row['activo'] ?? 0) !== 1 || !password_verify($pass, (string)$row['password_hash'])) {
        adncar_record_login_failure($ip, $uNorm);
        $errorMsg = 'Credenciales incorrectas o usuario inactivo.';
        return false;
    }

    if (password_needs_rehash((string)$row['password_hash'], PASSWORD_DEFAULT)) {
        adncar_update('usuarios', (int)$row['id'], [
            'password_hash' => password_hash($pass, PASSWORD_DEFAULT),
        ]);
    }

    adncar_clear_login_failures($ip);
    session_regenerate_id(true);
    $_SESSION['adncar_user_id'] = (int)$row['id'];
    $_SESSION['adncar_user']    = (string)$row['usuario'];
    $_SESSION['adncar_nombre']  = (string)$row['nombre'];
    $_SESSION['adncar_rol']     = (string)$row['rol'];
    $_SESSION['login_time']     = time();
    $_SESSION['adncar_csrf']    = bin2hex(random_bytes(32));
    return true;
}

function adncar_logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

function adncar_require_login(string $redirect = 'login.php'): void
{
    adncar_session_start();
    if (!adncar_logged_in()) {
        header('Location: ' . $redirect);
        exit;
    }
    // Sincronizar estado y rol contra la BD en cada petición
    $row = adncar_find('usuarios', (int)$_SESSION['adncar_user_id']);
    if (!$row || (int)($row['activo'] ?? 0) !== 1) {
        adncar_logout();
        header('Location: ' . $redirect);
        exit;
    }
    $_SESSION['adncar_user']   = (string)$row['usuario'];
    $_SESSION['adncar_nombre'] = (string)$row['nombre'];
    $_SESSION['adncar_rol']    = (string)$row['rol'];
}

function adncar_require_admin(): void
{
    adncar_require_login();
    if (!adncar_is_admin()) {
        http_response_code(403);
        echo 'Acceso denegado: esta acción requiere rol de Administrador.';
        exit;
    }
}
