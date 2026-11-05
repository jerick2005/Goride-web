<?php

declare(strict_types=1);

// Update these values to match your environment.
const DB_HOST = '127.0.0.1';
const DB_NAME = 'goride';
const DB_USER = 'root';
const DB_PASS = '';

/**
 * Return a shared PDO connection for the application.
 */
function db(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER,
            DB_PASS
        );
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    return $pdo;
}
