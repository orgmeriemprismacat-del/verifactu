<?php
declare(strict_types=1);

/**
 * PHP parser regression for the complete UC020b projection and nearby UC116
 * documentary circuit. No network, DB, SMTP, filesystem mutation or requests.
 *
 * TOKEN_PARSE uses the actual PHP grammar (unlike bracket/regex heuristics).
 * Covers the endpoints and their implementation classes before deployment.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = dirname(__DIR__, 2);
$paths = [
    'intranet/app/ajax/alumnes/projectSensitiveDiscountPrice.php',
    'intranet/public/ajax/alumnes/projectSensitiveDiscountPrice.php',
    'intranet/app/SifInternalUC020bProjectionClient.php',
    'intranet/app/UC020bSecretaryProjectionGate.php',
    'intranet/app/UC020bSecretaryEvidenceGate.php',
    'intranet/app/IntranetDiscountSectionAccess.php',
    'intranet/app/IntranetSensitiveDiscountProjectionDiagnostic.php',
    'sif/public/api/discount-sensitive/projection.php',
    'sif/public/api/discount-evidence/manage.php',
    'sif/src/Http/JsonResponse.php',
    'sif/src/Http/Uc020bProjectionFailureDiagnostic.php',
    'sif/config/uc020b-projection.php',
    'sif/config/discount-evidence.php',
    'sif/config/uc020b-projection-hooks.example.php',
];
foreach ([
    'sif/src/Service/SensitiveDiscount*.php',
    'sif/src/Service/DiscountEvidence*.php',
    'sif/src/Service/DiscountSectionIntranetAcl.php',
] as $pattern) {
    $matches = glob($root . '/' . $pattern);
    if (!is_array($matches) || $matches === []) {
        throw new RuntimeException('No PHP files matched required regression pattern: ' . $pattern);
    }
    foreach ($matches as $file) {
        $paths[] = substr($file, strlen($root) + 1);
    }
}
$paths = array_values(array_unique($paths));
sort($paths, SORT_STRING);
$passed = 0;
foreach ($paths as $path) {
    $full = $root . '/' . $path;
    if (!is_file($full) || is_link($full) || !is_readable($full)) {
        throw new RuntimeException('Missing/read-protected projection PHP file: ' . $path);
    }
    $source = file_get_contents($full);
    if (!is_string($source) || !str_starts_with(ltrim($source), '<?php')) {
        throw new RuntimeException('Projection PHP source unavailable or missing opening tag: ' . $path);
    }
    try {
        token_get_all($source, TOKEN_PARSE);
    } catch (ParseError $error) {
        throw new RuntimeException('PHP syntax error in ' . $path . ': line ' . $error->getLine(), 0, $error);
    }
    ++$passed;
}
echo 'UC020b/UC116 projection PHP parser: ' . $passed . " files PASS / 0 FAIL (PHP grammar; no IO).\n";
