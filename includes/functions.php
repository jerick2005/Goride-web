<?php

declare(strict_types=1);

/**
 * Absolute filesystem path inside the project.
 */
function base_path(string $path = ''): string
{
    $root = dirname(__DIR__);

    return $path === '' ? $root : $root . '/' . ltrim(str_replace('\\', '/', $path), '/');
}

/**
 * Base URL of the project (for example "/Goride").
 * Returns an empty string when the project is the document root.
 */
function app_base_url(): string
{
    static $base = null;

    if ($base !== null) {
        return $base;
    }

    $documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
    $appRoot = realpath(dirname(__DIR__));

    if ($documentRoot !== false && $appRoot !== false) {
        $documentRoot = rtrim(str_replace('\\', '/', $documentRoot), '/');
        $appRoot = rtrim(str_replace('\\', '/', $appRoot), '/');

        if (str_starts_with($appRoot, $documentRoot)) {
            $base = substr($appRoot, strlen($documentRoot));

            return $base === '/' ? '' : rtrim($base, '/');
        }
    }

    return $base = '';
}

/**
 * Build an absolute application URL.
 */
function app_url(string $path = ''): string
{
    return app_base_url() . '/' . ltrim(str_replace('\\', '/', $path), '/');
}

/**
 * Build a URL for a file path stored in the database.
 */
function media_url(?string $path): string
{
    if ($path === null || trim($path) === '') {
        return '';
    }

    return app_url($path);
}

/**
 * Redirect to an application path and stop execution.
 */
function redirect(string $path): void
{
    header('Location: ' . app_url($path));
    exit;
}

/**
 * Escape a value for HTML output.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
