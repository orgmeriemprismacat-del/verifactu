<?php
declare(strict_types=1);
/** Static, read-only gate. Do not confuse this with HTTP or logged-in verification. */
$root = dirname(__DIR__);
$public = $root . '/public/ajax';
$private = $root . '/app/ajax';
if (!is_dir($public) || !is_dir($private)) {fwrite(STDERR, "MISSING_AJAX_TREES\n"); exit(2);}
$ok = 0;
$problems = [];
$iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($public, FilesystemIterator::SKIP_DOTS));
foreach ($iter as $file) {
    if (!$file->isFile() || $file->getExtension() !== 'php') continue;
    $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($public) + 1));
    $name = 'app/ajax/' . $rel;
    $source = file_get_contents($file->getPathname());
    // Accept two equivalent fixed, verified private includes:
    // require $intranetRoot . '/app/ajax/...'; or
    // $privateFile = $intranetRoot . '/app/ajax/...'; require $privateFile;
    // The latter MUST bind the exact expected file path, not any input.
    $directRequire = is_string($source)
        && str_contains($source, "require " . '$intranetRoot' . " . '/" . $name . "';");
    $checkedAt = is_string($source) ? strpos($source, 'is_link($privateFile)') : false;
    $requiredAt = is_string($source) ? strpos($source, 'require $privateFile;') : false;
    $guardedVariableRequire = is_string($source)
        && str_contains($source, '$privateFile = $intranetRoot' . " . '/" . $name . "';")
        && $checkedAt !== false && $requiredAt !== false
        && $checkedAt < $requiredAt;
    if (!is_file($root . '/' . $name) || !is_string($source)
        || !($directRequire || $guardedVariableRequire)
        || !str_contains($source, 'is_link($privateFile)')
        || !str_contains($source, "require_once \$intranetRoot . '/app/IntranetPublicBoundary.php';")
        || !str_contains($source, 'IntranetPublicBoundary::enforce(__FILE__);')
        || str_contains($source, "require " . '$intranetRoot' . " . '/ajax/")) {
        $problems[] = $rel;
    } else { ++$ok; }
}
// Main currently contains 91 public AJAX entrypoints. A newly added one must
// be included in this audit and the expected count reviewed explicitly.
if ($problems || $ok !== 91) {
    fwrite(STDERR, 'GATEWAY_AUDIT_FAILED ' . json_encode(['passed' => $ok, 'bad' => $problems]) . "\n");
    exit(2);
}
echo "PASS 91 direct public AJAX gateways -> app/ajax\n";
