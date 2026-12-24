#!/usr/bin/env bash
# Rebuilds woo-offers/lib: mPDF, trimmed and moved under the WooOffersLib namespace so that it can
# never clash with another plugin that ships its own copy. Needs php + composer.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
TMP="$(mktemp -d)"; trap 'rm -rf "$TMP"' EXIT
LIB="$ROOT/woo-offers/lib"
composer init -q -n --name=build/lib --working-dir="$TMP"
composer require -q -n --no-scripts --working-dir="$TMP" mpdf/mpdf:8.3.2 psr/log:^3
V="$TMP/vendor"
rm -rf "$LIB"; mkdir -p "$LIB/fonts" "$LIB/mpdf"
cp -r "$V/mpdf/mpdf/src" "$V/mpdf/mpdf/data" "$V/mpdf/mpdf/LICENSE.txt" "$LIB/mpdf/"
# Not needed for A4 Greek/Latin documents: Asian line breaking, form collations, hyphenation, ICC.
rm -rf "$LIB"/mpdf/data/{linebrdict*.dat,collations,patterns,iccprofiles}
cp "$V/mpdf/mpdf/ttfonts/DejaVuSans.ttf" "$V/mpdf/mpdf/ttfonts/DejaVuSans-Bold.ttf" "$LIB/fonts/"
cp "$ROOT"/tools/fonts/* "$LIB/fonts/"
mkdir -p "$LIB"/{fpdi,psr-log,psr-http-message,deep-copy,log-trait,http-shim}
cp -r "$V/setasign/fpdi/src/." "$LIB/fpdi/"
cp -r "$V/psr/log/src/." "$LIB/psr-log/"
cp -r "$V/psr/http-message/src/." "$LIB/psr-http-message/"
cp -r "$V/myclabs/deep-copy/src/DeepCopy/." "$LIB/deep-copy/"
cp -r "$V/mpdf/psr-log-aware-trait/src/." "$LIB/log-trait/"
cp -r "$V/mpdf/psr-http-message-shim/src/." "$LIB/http-shim/"
php "$ROOT/tools/prefix.php" "$LIB"
cat > "$LIB/autoload.php" <<'PHP'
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
PHP
du -sh "$LIB"
