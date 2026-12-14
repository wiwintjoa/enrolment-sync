<?php

declare(strict_types=1);

/**
 * Shared bootstrap for the CLI and HTTP entry points. Prefers Composer's autoloader
 * when present; otherwise falls back to a minimal PSR-4 loader so the application
 * still boots for review without `composer install`.
 */

$root = dirname(__DIR__);

if (is_file($root . '/vendor/autoload.php')) {
    require $root . '/vendor/autoload.php';
} else {
    spl_autoload_register(static function (string $class) use ($root): void {
        $prefix = 'EnrolmentSync\\';
        if (!str_starts_with($class, $prefix)) {
            return;
        }
        $relative = substr($class, strlen($prefix));
        $file = $root . '/src/' . str_replace('\\', '/', $relative) . '.php';
        if (is_file($file)) {
            require $file;
        }
    });
}
