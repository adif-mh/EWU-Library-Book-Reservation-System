<?php
declare(strict_types=1);

function post_value(string $key, string $default = ''): string
{
    return trim((string) ($_POST[$key] ?? $default));
}

function get_value(string $key, string $default = ''): string
{
    return trim((string) ($_GET[$key] ?? $default));
}

function int_or_null(string $key): ?int
{
    $value = get_value($key);
    return $value !== '' && ctype_digit($value) ? (int) $value : null;
}

// ids[] from a multi-select field, deduped.
function post_int_array(string $key): array
{
    $values = $_POST[$key] ?? [];
    if (!is_array($values)) {
        return [];
    }
    $ids = array_map('intval', $values);
    return array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
}

function initials(string $name): string
{
    $initials = '';
    foreach (preg_split('/\s+/', trim($name)) ?: [] as $part) {
        $initials .= mb_strtoupper(mb_substr($part, 0, 1));
        if (mb_strlen($initials) >= 2) {
            break;
        }
    }
    return $initials;
}

function money(mixed $amount): string
{
    $formatted = rtrim(rtrim(number_format((float) $amount, 2, '.', ''), '0'), '.');
    return ($formatted === '' ? '0' : $formatted) . ' BDT';
}

function status_badge(string $status): string
{
    $class = match (strtolower($status)) {
        'paid', 'returned', 'active', 'approved', 'completed', 'insert' => 'ok',
        'unpaid', 'overdue', 'cancelled', 'inactive', 'delete' => 'bad',
        'pending', 'update' => 'warn',
        default => 'neutral',
    };
    return '<span class="badge badge-dot ' . $class . '">' . escape_html($status) . '</span>';
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flashes;
}
