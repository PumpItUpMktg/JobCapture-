<?php
/**
 * Minimal autoloader for the JobCapture\Plugin namespace — maps class names to WordPress-style class-*.php files
 * under includes/.
 *
 * @package JobCapture\Plugin
 */

namespace JobCapture\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

spl_autoload_register(static function (string $class): void {
    $prefix = __NAMESPACE__ . '\\';
    if (! str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    // ClassName -> class-class-name.php
    $file = 'class-' . strtolower(preg_replace('/(?<!^)[A-Z]/', '-$0', $relative)) . '.php';
    $path = JOBCAPTURE_DIR . 'includes/' . $file;

    if (is_readable($path)) {
        require_once $path;
    }
});
