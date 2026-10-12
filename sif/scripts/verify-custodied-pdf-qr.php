<?php
declare(strict_types=1);

// Local read-only verification of exact PDF bytes downloaded from SIF custody.
// Expected values must come from SIF metadata, never from the decoded QR.
require dirname(__DIR__) . '/src/autoload.php';
use Prisma\Sif\Service\PdfQrReadbackVerifier;

if (PHP_SAPI !== 'cli' || $argc !== 2) {
    fwrite(STDERR, "Usage: php verify-custodied-pdf-qr.php manifest.json\n");
    exit(2);
}
try {
    $manifestPath = realpath($argv[1]);
    if ($manifestPath === false || filesize($manifestPath) > 1048576) {
        throw new RuntimeException('Missing or oversized manifest');
    }
    $manifest = json_decode(file_get_contents($manifestPath), true, 32, JSON_THROW_ON_ERROR);
    $entries = $manifest['documents'] ?? null;
    if (!is_array($entries) || !array_is_list($entries) || count($entries) < 1 || count($entries) > 20) {
        throw new RuntimeException('Manifest requires 1-20 documents');
    }
    $reader = new PdfQrReadbackVerifier();
    $results = [];
    $failed = false;
    foreach ($entries as $entry) {
        try {
            $name = $entry['file'] ?? '';
            if (!is_string($name) || $name === '' || basename($name) !== $name
                || str_contains($name, '\\') || str_contains($name, ':')) {
                throw new RuntimeException('PDF filename must be local to the manifest directory');
            }
            $path = dirname($manifestPath) . DIRECTORY_SEPARATOR . $name;
            $expectedHash = $entry['sha256'] ?? '';
            $expectedBytes = $entry['bytes'] ?? null;
            if (!is_string($expectedHash) || preg_match('/^[a-f0-9]{64}$/D', $expectedHash) !== 1
                || !is_int($expectedBytes) || $expectedBytes < 1 || $expectedBytes > 20971520) {
                throw new RuntimeException('SIF SHA-256 and byte size are required');
            }
            if (!is_file($path) || is_link($path) || filesize($path) !== $expectedBytes) {
                throw new RuntimeException('Downloaded PDF is missing or differs from SIF byte size');
            }
            $bytes = file_get_contents($path);
            if (!is_string($bytes) || strlen($bytes) !== $expectedBytes
                || !hash_equals($expectedHash, hash('sha256', $bytes))) {
                throw new RuntimeException('Downloaded PDF SHA-256 differs from SIF custody metadata');
            }
            $url = $entry['expected_url'] ?? null;
            $mm = $entry['qr_size_mm'] ?? null;
            if (!is_string($url) || !is_int($mm)) {
                throw new RuntimeException('Immutable expected URL and integer QR size are required');
            }
            $readback = $reader->verify($bytes, $url, $mm);
            $results[] = ['file' => $name, 'ok' => true, 'custody_sha256_matches' => true,
                'custody_bytes_match' => true, 'readback' => $readback];
        } catch (Throwable $error) {
            $failed = true;
            $results[] = ['file' => $entry['file'] ?? null, 'ok' => false, 'error' => $error->getMessage()];
        }
    }
    echo json_encode(['status' => $failed ? 'FAIL' : 'PASS',
        'scope' => 'LOCAL_READBACK_OF_DOWNLOADED_CUSTODIED_BYTES',
        'expected_metadata_source' => 'user-supplied SIF custody metadata; not independently authenticated',
        'checked_at_utc' => gmdate('c'), 'documents' => $results],
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
    exit($failed ? 1 : 0);
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(2);
}
