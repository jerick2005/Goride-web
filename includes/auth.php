<?php

declare(strict_types=1);

function current_user_type(): ?string
{
    return $_SESSION['user_type'] ?? null;
}

function is_logged_in(): bool
{
    return isset($_SESSION['user_type']);
}

function require_login(): void
{
    if (!is_logged_in()) {
        redirect('index.php');
    }
}

function require_passenger(): void
{
    require_login();

    if (current_user_type() !== 'passenger' || !isset($_SESSION['user_id'])) {
        redirect('index.php');
    }
}

function require_driver(): void
{
    require_login();

    if (current_user_type() !== 'driver' || !isset($_SESSION['user_id'])) {
        redirect('index.php');
    }
}

function require_admin(): void
{
    if (!isset($_SESSION['admin_id'], $_SESSION['admin_name'])) {
        redirect('index.php');
    }
}

/**
 * Fetch an admin record for the authenticated admin.
 */
function getAdminData(PDO $pdo, $adminId): array|false
{
    $stmt = $pdo->prepare('SELECT * FROM admins WHERE admin_id = ?');
    $stmt->execute([$adminId]);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}
