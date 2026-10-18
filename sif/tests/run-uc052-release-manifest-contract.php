<?php

declare(strict_types=1);

/**
 * UC-052 release contract: read only. The PAY code-only overlay explicitly
 * enumerates its runtime sources in sifFiles; a file existing in Git is not
 * evidence that it will exist on the PAY host.
 *
 * Optional argv[1]: manifest path from a different candidate (e.g. #976).
 * This check has NO database, network, deploy or flag side effects.
 */
if (PHP_SAPI !== 'cli' || count($argv) > 2) {
    fwrite(STDERR, "Usage: php sif/tests/run-uc052-release-manifest-contract.php [manifest.json]\n");
    exit(2);
}

$required = [
    // The worker always joins the revocation table before any fiscal effect.
    // Its migration must travel with the private PAY release sources.
    'database/migrations/2026_10_12_000010_add_redsys_intent_revocation.sql',
    'scripts/process-redsys-callback-queue.php',
    'scripts/preflight-redsys-callback-queue.php',
    'scripts/verify-redsys-callback-queue-health.php',
    'scripts/inspect-redsys-callback-queue.php',
];
$path = $argv[1] ?? dirname(__DIR__) . '/config/pay-domain-deployment.json';

try {
    $raw = file_get_contents($path);
    $manifest = is_string($raw) ? json_decode($raw, true, 512, JSON_THROW_ON_ERROR) : null;
    if (!is_array($manifest) || !isset($manifest['sifFiles'])
        || !is_array($manifest['sifFiles'])
        || array_filter($manifest['sifFiles'], static fn (mixed $item): bool => !is_string($item)) !== []
    ) {
        throw new RuntimeException('INVALID_MANIFEST');
    }
    $declared = $manifest['sifFiles'];
    // The PAY builder also rejects duplicate path entries; this isolated
    // release contract must not label an invalid manifest as structurally OK.
    if (count(array_unique($declared)) !== count($declared)) {
        throw new RuntimeException('DUPLICATE_MANIFEST_ENTRY');
    }
    $missing = array_values(array_diff($required, $declared));
    $ok = $missing === [];
    echo json_encode([
        'uc' => 'UC-052',
        'ok' => $ok,
        'read_only' => true,
        'required' => $required,
        'missing' => $missing,
        'manifest_sha256' => hash('sha256', $raw),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit($ok ? 0 : 1);
} catch (Throwable $exception) {
    echo json_encode([
        'uc' => 'UC-052', 'ok' => false, 'read_only' => true,
        'error' => 'UC052_RELEASE_MANIFEST_CONTRACT_UNAVAILABLE',
    ]), PHP_EOL;
    exit(1);
}
