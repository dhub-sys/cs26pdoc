<?php
defined('ABSPATH') || exit;
spl_autoload_register(static function ($class) {
    if (strncmp($class, 'WooOffersLib\\', 13) !== 0) return;
    static $map = [
        'Mpdf\\PsrLogAwareTrait\\' => 'log-trait', 'Mpdf\\PsrHttpMessageShim\\' => 'http-shim', 'Mpdf\\' => 'mpdf/src',
        'setasign\\Fpdi\\' => 'fpdi', 'Psr\\Log\\' => 'psr-log', 'Psr\\Http\\Message\\' => 'psr-http-message', 'DeepCopy\\' => 'deep-copy',
    ];
    $class = substr($class, 13);
    foreach ($map as $ns => $dir) {
        if (strncmp($class, $ns, strlen($ns)) === 0) {
            $file = __DIR__ . '/' . $dir . '/' . str_replace('\\', '/', substr($class, strlen($ns))) . '.php';
            if (is_file($file)) require $file;
            return;
        }
    }
});
require_once __DIR__ . '/mpdf/src/functions.php';
