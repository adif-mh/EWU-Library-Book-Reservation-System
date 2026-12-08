<?php
declare(strict_types=1);

require_once __DIR__ . '/database.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function escape_html(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function get_csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_hidden_field(): string
{
    return '<input type="hidden" name="csrf" value="' . escape_html(get_csrf_token()) . '">';
}

function verify_csrf_token(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(419);
        exit('CSRF token mismatch. Reload the page and try again.');
    }
}

function authenticate_user(string $username, string $password): ?array
{
    $stmt = db()->prepare(
        'SELECT user_id, username, full_name, role, is_active, password_hash
           FROM Users WHERE username = ?'
    );
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($user === null || (int) $user['is_active'] !== 1) {
        return null;
    }
    if (!password_verify($password, $user['password_hash'])) {
        return null;
    }

    unset($user['password_hash']);
    session_regenerate_id(true);
    $_SESSION['user'] = $user;
    return $user;
}

function authenticated_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function require_authenticated_user(): array
{
    $user = authenticated_user();
    if ($user !== null) {
        // re-read on every request so deactivation takes effect at once
        $row = db_one('SELECT role, is_active FROM Users WHERE user_id = ?', [(int) $user['user_id']]);
        if ($row === null || (int) $row['is_active'] !== 1) {
            log_out();
            $user = null;
        } else {
            $user['role'] = $_SESSION['user']['role'] = $row['role'];
        }
    }
    if ($user === null) {
        header('Location: index.php');
        exit;
    }
    return $user;
}

function require_role(string $role): array
{
    $user = require_authenticated_user();
    if ($user['role'] !== $role) {
        http_response_code(403);
        exit('403 - this page is for ' . escape_html($role) . ' accounts only.');
    }
    return $user;
}

function log_out(): void
{
    $_SESSION = [];
    session_destroy();
}
