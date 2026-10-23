<?php
declare(strict_types=1);

// UC-002 private CLI: inspect or print a DRAFT candidate. Never write a file,
// alter the shared manifest, deploy, activate payment flags or issue a payment.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
if (count($argv) > 2 || !in_array($argv[1] ?? '--summary', ['--summary', '--candidate'], true)) {
    fwrite(STDERR, "Usage: php scripts/inspect-uc002-pay-manifest-candidate.php [--summary|--candidate]\n");
    exit(2);
}

require dirname(__DIR__) . '/src/Service/Uc002PayRuntimeInventory.php';
require dirname(__DIR__) . '/src/Service/Uc002PayManifestCandidate.php';

use Prisma\Sif\Service\Uc002PayRuntimeInventory;
use Prisma\Sif\Service\Uc002PayManifestCandidate;

$root = dirname(__DIR__);
$raw = @file_get_contents($root . '/config/pay-domain-deployment.json');
if (!is_string($raw) || $raw === '' || strlen($raw) > 2 * 1024 * 1024) {
    fwrite(STDERR, "UC002 manifest missing or outside bounded size\n");
    exit(3);
}
try {
    $manifest = json_decode($raw, true, 128, JSON_THROW_ON_ERROR);
} catch (JsonException) {
    $manifest = null;
}
if (!is_array($manifest)) {
    fwrite(STDERR, "UC002 shared manifest is invalid JSON\n");
    exit(3);
}
$prefix = (string) realpath($root) . DIRECTORY_SEPARATOR;
$report = Uc002PayManifestCandidate::compose(
    $manifest,
    Uc002PayRuntimeInventory::PATHS,
    static function (string $path) use ($root, $prefix): bool {
        $source = $root . '/' . $path;
        $actual = realpath($source);
        return is_string($actual)
            && str_starts_with($actual, $prefix)
            && is_file($source) && !is_link($source);
    }
);
$report['source_manifest_sha256'] = hash('sha256', $raw);
$report['inspection'] = 'static_candidate_read_only';
$report['verified_at_runtime'] = false;
if (($argv[1] ?? '--summary') !== '--candidate') {
    unset($report['candidate_manifest']);
}
echo json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
exit(($report['status'] ?? '') === 'CANDIDATE_ONLY' ? 0 : 3);
