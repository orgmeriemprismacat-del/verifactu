<?php

declare(strict_types=1);

/**
 * UC-009 source-integrity check; local read-only, no DB/network/config secrets.
 *
 * Usage: php documentacio/05-proves-i-evidencies/UC-009/check-integrated-manifest.php
 *
 * Git blob SHA-1 uses "blob <byte-length>\0<bytes>", not plain SHA-1.
 */
$repo = realpath(dirname(__DIR__, 3));
if ($repo === false) {
    fwrite(STDERR, "[FAIL] UC009 repository root unavailable\n");
    exit(1);
}
$manifestPath = $repo . '/documentacio/04-casos-us/UC-009/2026-10-18-manifest-integracio-selectiva.json';
$raw = @file_get_contents($manifestPath);
$manifest = is_string($raw) ? json_decode($raw, true) : null;
if (!is_array($manifest) || !is_array($manifest['files'] ?? null)) {
    fwrite(STDERR, "[FAIL] UC009 provenance manifest missing or invalid\n");
    exit(1);
}

$failures = [];
$verified = 0;
$exact = 0;
$adapted = 0;
$paths = [];
$check = static function (string $path, string $expected) use (
    $repo, &$failures, &$verified, &$paths
): void {
    if ($path === '' || str_contains($path, "\0")
        || str_contains($path, '\\') || preg_match('~(?:^|/)\.\.(?:/|$)~', $path) === 1
        || isset($paths[$path])
        || preg_match('/^[a-f0-9]{40}$/D', $expected) !== 1
    ) {
        $failures[] = 'Invalid or duplicate file entry';
        return;
    }
    $paths[$path] = true;
    if (str_starts_with($path, 'original/') || str_starts_with($path, 'codi-drive/')) {
        $failures[] = 'Historical source was staged for deployment: ' . $path;
        return;
    }
    $file = realpath($repo . '/' . $path);
    if ($file === false || !str_starts_with($file, $repo . DIRECTORY_SEPARATOR)
        || !is_file($file) || !is_readable($file)
    ) {
        $failures[] = 'Missing or unsafe source: ' . $path;
        return;
    }
    $bytes = file_get_contents($file);
    if (!is_string($bytes)) {
        $failures[] = 'Could not read source: ' . $path;
        return;
    }
    $actual = sha1('blob ' . strlen($bytes) . "\0" . $bytes);
    if (!hash_equals($expected, $actual)) {
        $failures[] = 'Source blob changed: ' . $path;
        return;
    }
    ++$verified;
};

foreach ($manifest['files'] as $item) {
    if (!is_array($item)) {
        $failures[] = 'Malformed provenance row';
        continue;
    }
    $path = (string) ($item['path'] ?? '');
    $candidate = (string) ($item['candidate_blob_sha'] ?? '');
    $origin = (string) ($item['source_blob_sha'] ?? '');
    $classification = (string) ($item['classification'] ?? '');
    if ($classification === 'EXACT_SOURCE') {
        ++$exact;
        if ($candidate !== $origin) {
            $failures[] = 'Exact provenance differs: ' . $path;
        }
    } elseif (str_starts_with($classification, 'ADAPTED')) {
        ++$adapted;
        if ($candidate === $origin || !is_string($item['adaptation_reason'] ?? null)
            || trim($item['adaptation_reason']) === ''
        ) {
            $failures[] = 'Unjustified source adaptation: ' . $path;
        }
    } else {
        $failures[] = 'Unknown provenance classification: ' . $path;
    }
    $check($path, $candidate);
}

$extra = $manifest['additional_integration_file_blobs'] ?? [];
if (!is_array($extra)) {
    $failures[] = 'Missing integration-file manifest';
} else {
    foreach ($extra as $path => $sha) {
        $check((string) $path, (string) $sha);
    }
}
$expectedCounts = $manifest['file_counts'] ?? [];
if (!is_array($expectedCounts)
    || count($manifest['files']) !== 72 || $exact !== 65 || $adapted !== 7
    || ($expectedCounts['source_files'] ?? null) !== 72
    || ($expectedCounts['exact_git_blobs'] ?? null) !== 65
    || ($expectedCounts['adapted'] ?? null) !== 7
    || count($extra) !== 5
) {
    $failures[] = 'UC009 provenance count drift';
}

foreach (['intranet/sif-registres-aeat.php', 'intranet/ajax/sif/sifAeat.php'] as $entry) {
    $contents = @file_get_contents($repo . '/' . $entry);
    $gate = is_string($contents) ? strpos($contents, 'http_response_code(503);') : false;
    $return = is_string($contents) ? strpos($contents, "return;\n", $gate === false ? 0 : $gate) : false;
    $session = is_string($contents) ? strpos($contents, 'SifAeatAccess::open()') : false;
    if ($gate === false || $return === false || $session === false
        || $gate >= $return || $return >= $session
        || !str_contains($contents, 'UC009_PANEL_PENDING_CUTOVER')
    ) {
        $failures[] = 'Unconditional UC009 cutover barrier missing: ' . $entry;
    }
}


$payManifest = @file_get_contents($repo . '/sif/config/pay-domain-deployment.json');
$payManifestData = is_string($payManifest) ? json_decode($payManifest, true) : null;
$includedPayFiles = is_array($payManifestData)
    && is_array($payManifestData['sifFiles'] ?? null)
    ? $payManifestData['sifFiles'] : [];
$requiredAeatRuntime = [
    'src/Service/AeatQueueOperationalAlerts.php',
    'src/Service/AeatTerminalResponseConsistency.php',
    'src/Service/AeatReconciliationRecordGuard.php',
    'src/Service/AeatLatestSubmissionAttemptGuard.php',
];
foreach ($requiredAeatRuntime as $requiredRuntimeFile) {
    if (!in_array($requiredRuntimeFile, $includedPayFiles, true)) {
        $failures[] = 'Required AEAT runtime missing from PAY release: ' . $requiredRuntimeFile;
    }
}
if (count($includedPayFiles) !== count(array_unique($includedPayFiles))) {
    $failures[] = 'Duplicate PAY release runtime entry';
}
// The latest main release graph gained seven unrelated files; preserving them
// avoids silently rolling back concurrent payment and fiscal work.
foreach ([
    'src/Service/RedsysSignedCallbackReviewService.php',
    'src/Repository/InvoiceBeforePaymentFiscalConfirmationRepository.php',
    'src/Service/InvoiceBeforePaymentEvidenceSchemaPreflight.php',
    'src/Service/InvoiceBeforePaymentFiscalConfirmation.php',
    'src/Service/InvoiceBeforePaymentFiscalConsentGate.php',
    'src/Service/InvoiceBeforePaymentProvinceInput.php',
    'src/Service/InvoiceBeforePaymentRecipientInput.php',
] as $preservedPath) {
    if (!in_array($preservedPath, $includedPayFiles, true)) {
        $failures[] = 'Later main PAY release dependency missing: ' . $preservedPath;
    }
}


$includedWebRuntime = is_array($payManifestData)
    && is_array($payManifestData['webRuntimeFiles'] ?? null)
    ? $payManifestData['webRuntimeFiles'] : [];
foreach ([
    'inc/PrismaPayUrls.php',
    'inc/FiscalRecipientIdentification.php',
    'inc/uc087/AeatRecipientCountryCatalog.php',
    'inc/uc087/FiscalRecipientIdentificationBoundary.php',
    'inc/uc087/SifException.php',
] as $requiredWebPath) {
    if (!in_array($requiredWebPath, $includedWebRuntime, true)) {
        $failures[] = 'Missing WEB/PAY boundary dependency from release: ' . $requiredWebPath;
    }
}
if (count($includedWebRuntime) !== count(array_unique($includedWebRuntime))) {
    $failures[] = 'Duplicate WEB runtime release entry';
}
if (count($includedPayFiles) !== 967 || count($includedWebRuntime) !== 677) {
    $failures[] = 'PAY/WEB runtime release inventory unexpectedly changed: revalidate current main deltas';
}

$prod = @file_get_contents($repo . '/sif/config/environments/production.runtime-secrets.example.ini');
if (!is_string($prod) || !str_contains($prod, 'SIF_AEAT_PRODUCTION_ENABLED="0"')) {
    $failures[] = 'PROD reference no longer explicitly disabled';
}
if ($failures !== []) {
    foreach ($failures as $failure) {
        fwrite(STDERR, '[FAIL] UC009 ' . $failure . PHP_EOL);
    }
    exit(1);
}
echo "[PASS] UC009 source blobs: {$verified}; {$exact} exact, {$adapted} adapted\n";
echo "[PASS] UC009 503 entry barriers and disabled PROD reference\n";
exit(0);
