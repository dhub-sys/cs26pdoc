<?php
/** Prefixes the namespaces of the bundled libraries with WooOffersLib\. Usage: php prefix.php <dir> */
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($argv[1], FilesystemIterator::SKIP_DOTS));
$ns = '(?:Mpdf|setasign\\\\{1,2}Fpdi|Psr\\\\{1,2}Log|Psr\\\\{1,2}Http\\\\{1,2}Message|DeepCopy)';
foreach ($it as $f) {
    if ($f->getExtension() !== 'php') continue;
    $src = file_get_contents($f->getPathname());
    $out = preg_replace('/(?<![\w\\\\])(\\\\{0,2})(' . $ns . ')(?=\\\\)/', '$1WooOffersLib\\\\$2', $src);
    $out = preg_replace('/^(\s*namespace\s+)(' . $ns . ')(?=\s*[;{])/m', '$1WooOffersLib\\\\$2', $out);
    // Namespaces that are not followed by a backslash, e.g. "use Psr\Log;".
    if ($out !== $src) file_put_contents($f->getPathname(), $out);
}
