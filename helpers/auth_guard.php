<?php

declare(strict_types=1);

function auth_start_session(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
}

function auth_wants_json(): bool
{
    $accept = (string)($_SERVER['HTTP_ACCEPT'] ?? '');
    $xrw = (string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '');
    return (stripos($accept, 'application/json') !== false) || (strcasecmp($xrw, 'XMLHttpRequest') === 0);
}

/**
 * Returns relative paths appropriate for the current script location.
 * Keys: login, admin_home, user_home
 */
function auth_paths(): array
{
    $script = (string)($_SERVER['SCRIPT_NAME'] ?? '');

    if (strpos($script, '/screen/admin/') !== false) {
        return [
            'login' => '../../auth/login.php',
            'admin_home' => 'dashboard.php',
            'user_home' => '../users/katalog.php',
        ];
    }

    if (strpos($script, '/screen/users/') !== false) {
        return [
            'login' => '../../auth/login.php',
            'admin_home' => '../admin/dashboard.php',
            'user_home' => 'katalog.php',
        ];
    }

    return [
        'login' => 'auth/login.php',
        'admin_home' => 'screen/admin/dashboard.php',
        'user_home' => 'screen/users/katalog.php',
    ];
}

function auth_abort_json(int $statusCode, string $message): never
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

function auth_redirect(string $location): never
{
    header('Location: ' . $location);
    exit;
}

function auth_require_login(): void
{
    auth_start_session();

    if (!isset($_SESSION['user_id'])) {
        $paths = auth_paths();
        if (auth_wants_json()) {
            auth_abort_json(401, 'Unauthenticated');
        }
        auth_redirect($paths['login']);
    }
}

function auth_require_role(string $requiredRole): void
{
    auth_require_login();

    $role = (string)($_SESSION['role'] ?? '');
    if ($role === $requiredRole) {
        return;
    }

    if (auth_wants_json()) {
        auth_abort_json(403, 'Forbidden');
    }

    $paths = auth_paths();

    if ($role === 'admin') {
        auth_redirect($paths['admin_home']);
    }

    if ($role === 'user') {
        auth_redirect($paths['user_home']);
    }

    auth_redirect($paths['login']);
}

function auth_require_admin(): void
{
    auth_require_role('admin');
}

function auth_require_user(): void
{
    auth_require_role('user');
}
