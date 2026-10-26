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

$candidateLayer = null;
if ($argc > 2 || ($argc === 2 && $argv[1] !== '--uc077-candidate')) {
    fwrite(STDERR, "Usage: php check-integrated-manifest.php [--uc077-candidate]\n");
    exit(2);
}
if (($argv[1] ?? null) === '--uc077-candidate') {
    try {
        $load = require $repo . '/documentacio/05-proves-i-evidencies/UC-077/load-candidate-provenance.php';
        $candidateLayer = $load($repo, $raw, $manifest);
    } catch (Throwable $error) {
        fwrite(STDERR, '[FAIL] UC077 candidate provenance: ' . $error->getMessage() . PHP_EOL);
        exit(1);
    }
}

$failures = [];
$verified = 0;
$exact = 0;
$adapted = 0;
$paths = [];
$check = static function (string $path, string $expected) use (
    $repo, &$failures, &$verified, &$paths, $candidateLayer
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
    if ($candidateLayer !== null) {
        $expected = $candidateLayer['historical_files'][$path]['candidate_blob_sha'];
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
    || count($manifest['files']) !== 73 || $exact !== 47 || $adapted !== 26
    || ($expectedCounts['source_files'] ?? null) !== 73
    || ($expectedCounts['exact_git_blobs'] ?? null) !== 47
    || ($expectedCounts['adapted'] ?? null) !== 26
    || count($extra) !== 117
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
    'src/Service/AeatQueueIdInput.php',
    'src/Service/AeatQueueHeadJsonProjection.php',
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
    'src/Service/DocumentDownloadId.php',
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


$includedWeb = is_array($payManifestData)
    && is_array($payManifestData['webFiles'] ?? null)
    ? $payManifestData['webFiles'] : [];
$includedWebRuntime = is_array($payManifestData)
    && is_array($payManifestData['webRuntimeFiles'] ?? null)
    ? $payManifestData['webRuntimeFiles'] : [];
foreach ([
    'inc/FiscalRecipientIdentification.php',
    'inc/uc087/AeatRecipientCountryCatalog.php',
    'inc/uc087/FiscalRecipientIdentificationBoundary.php',
    'inc/uc087/SifException.php',
] as $requiredWebRuntimePath) {
    if (!in_array($requiredWebRuntimePath, $includedWebRuntime, true)) {
        $failures[] = 'Missing UC087 WEB runtime dependency: ' . $requiredWebRuntimePath;
    }
}
// #1166 deliberately keeps PrismaPayUrls in webFiles ONLY. Duplicating a path
// across webFiles/webRuntimeFiles fails the real PAY/WEB release builder.
if (!in_array('inc/PrismaPayUrls.php', $includedWeb, true)
    || in_array('inc/PrismaPayUrls.php', $includedWebRuntime, true)
) {
    $failures[] = 'PrismaPayUrls must ship only via webFiles';
}
if (count(array_intersect($includedWeb, $includedWebRuntime)) !== 0) {
    $failures[] = 'WEB and WEB runtime inventories overlap';
}
$webDependencyJson = @file_get_contents($repo . '/sif/config/pay-web-dependencies.json');
$webDependencies = is_string($webDependencyJson) ? json_decode($webDependencyJson, true) : null;
if (!is_array($webDependencies) || count($webDependencies) !== count(array_unique($webDependencies))) {
    $failures[] = 'Private PAY/WEB dependency inventory missing or duplicated';
    $webDependencies = [];
}
foreach ([
    'inc/FiscalRecipientIdentification.php',
    'inc/uc087/AeatRecipientCountryCatalog.php',
    'inc/uc087/FiscalRecipientIdentificationBoundary.php',
    'inc/uc087/SifException.php',
] as $reviewedUc087Dependency) {
    if (!in_array($reviewedUc087Dependency, $webDependencies, true)) {
        $failures[] = 'Reviewed UC087 dependency absent from private PAY include inventory: ' . $reviewedUc087Dependency;
    }
    if (!is_file($repo . '/web/' . $reviewedUc087Dependency)) {
        $failures[] = 'Reviewed UC087 runtime source absent from candidate tree: ' . $reviewedUc087Dependency;
    }
}
if (count($includedWeb) !== count(array_unique($includedWeb))
    || count($includedWebRuntime) !== count(array_unique($includedWebRuntime))
) {
    $failures[] = 'Duplicate WEB release inventory entry';
}
// Exact counts are pinned to a reviewed main snapshot in the companion
// provenance manifest. Do not silently keep 21/10 counts after main advances.
$inventorySnapshot = $candidateLayer !== null
    ? $candidateLayer['inventory']
    : ($manifest['release_inventory_snapshot_2026_10_26'] ?? null);
if (!is_array($inventorySnapshot)
    || ($inventorySnapshot['main_sha'] ?? null) !== ($candidateLayer === null ? 'c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45' : $candidateLayer['base_main_sha'])
    || count($includedPayFiles) !== ($inventorySnapshot['sifFiles'] ?? null)
    || count($includedWeb) !== ($inventorySnapshot['webFiles'] ?? null)
    || count($includedWebRuntime) !== ($inventorySnapshot['webRuntimeFiles'] ?? null)
) {
    $failures[] = 'PAY/WEB release inventory differs from reviewed main snapshot; revalidate all main paths';
}


// Verify the physical closure of the entire release, not just the new AEAT
// classes. A correct JSON inventory with one missing PHP runtime still builds
// a broken PAY/WEB application. No files are executed or published here.
foreach ([
    'sifFiles' => 'sif',
    'webFiles' => 'web',
    'webRuntimeFiles' => 'web',
] as $section => $channel) {
    $entries = is_array($payManifestData)
        && is_array($payManifestData[$section] ?? null)
        ? $payManifestData[$section] : [];
    if ($entries === []) {
        $failures[] = 'Empty or unavailable release inventory: ' . $section;
        continue;
    }
    $rootChannel = realpath($repo . '/' . $channel);
    if ($rootChannel === false) {
        $failures[] = 'Missing channel root: ' . $channel;
        continue;
    }
    foreach ($entries as $relative) {
        if (!is_string($relative) || $relative === ''
            || str_starts_with($relative, '/')
            || str_contains($relative, '\\')
            || str_contains($relative, "\0")
            || preg_match('~(?:^|/)\.\.(?:/|$)~', $relative) === 1
        ) {
            $failures[] = 'Unsafe release file declaration: ' . $section;
            continue;
        }
        $physical = realpath($rootChannel . '/' . $relative);
        if ($physical === false
            || !str_starts_with($physical, $rootChannel . DIRECTORY_SEPARATOR)
            || !is_file($physical)
        ) {
            $failures[] = 'Declared release source missing or outside root: '
                . $channel . '/' . $relative;
        }
    }
}

// Preserve current main's 11 additional SIF entries without claiming UC130 is tested.
foreach ([
    'public/uc130-checkout.php',
    'src/Service/Uc130BillingConsentService.php',
    'src/Service/Uc130CheckoutLaunch.php',
    'src/Service/Uc130CourseCheckoutConsumer.php',
    'src/Service/Uc130CourseCheckoutContext.php',
    'src/Service/Uc130CourseReceiptScope.php',
    'src/Service/Uc130LegacyCheckoutOwnershipGuard.php',
    'src/Database/WebInvoiceRelationOutboxMigrationGuard.php',
    'src/Service/Uc130CheckoutWaitLimits.php',
    'database/migrations/2026_10_14_000000_prepare_web_invoice_relation_uuid_compat.sql',
    'src/Service/Uc130ReceiptFence.php',
] as $mainRuntime) {
    if (!in_array($mainRuntime, $includedPayFiles, true)) {
        $failures[] = 'Current main PAY runtime missing: ' . $mainRuntime;
    }
}
foreach (['inc/PayPackReturnContext.php', 'inc/PayPackStatusClient.php'] as $mainWebRuntime) {
    if (!in_array($mainWebRuntime, $includedWebRuntime, true)) {
        $failures[] = 'Current main WEB-runtime missing: ' . $mainWebRuntime;
    }
}

// Audit physical SIF runtime closure, including sources NEVER declared in a
// manifest. A list-to-tree comparison alone misses omissions such as the
// fifteen runtime files recovered in the original UC-009 reconciliation.
// This is read-only and never follows directory symlinks.
$declaredSifRuntime = array_fill_keys($includedPayFiles, true);
$sifRoot = $repo . '/sif';
$physicalCriticalCount = 0;
foreach ([
    'src' => 'php',
    'public/api' => 'php',
    'database/migrations' => 'sql',
] as $relativeRoot => $requiredExtension) {
    $physicalRoot = $sifRoot . '/' . $relativeRoot;
    if (!is_dir($physicalRoot)) {
        $failures[] = 'Missing critical SIF source directory: ' . $relativeRoot;
        continue;
    }
    $scanner = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($physicalRoot, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($scanner as $source) {
        if (!$source->isFile() && !$source->isLink()) {
            continue;
        }
        if (strtolower((string) pathinfo($source->getFilename(), PATHINFO_EXTENSION)) !== $requiredExtension) {
            continue;
        }
        ++$physicalCriticalCount;
        $relativeSource = str_replace('\\', '/', substr($source->getPathname(), strlen($sifRoot) + 1));
        if ($source->isLink() || !isset($declaredSifRuntime[$relativeSource])) {
            $failures[] = 'Critical SIF source undeclared or symbolic-linked: ' . $relativeSource;
        }
    }
}
if ($physicalCriticalCount !== ($inventorySnapshot['candidate_php_sql_runtime_source_count'] ?? null)) {
    $failures[] = 'Critical SIF PHP/SQL source count differs from reviewed snapshot';
}

// Preserve already-merged read-only PACK return entrypoints in the exact
// PAY/WEB release. This is packaging verification only: the flag remains OFF.
foreach ([
    'public/api/redsys/pack-status.php',
    'src/Service/PackReturnFiscalProjectionPolicy.php',
    'src/Service/PackReturnReceiptStatusPolicy.php',
    'src/Service/RedsysPackPaymentStatusService.php',
] as $packSource) {
    if (!in_array($packSource, $includedPayFiles, true)) {
        $failures[] = 'Merged PACK status dependency not packaged: ' . $packSource;
    }
}
foreach ([
    'ajax/consultar_estat_pagament_pack.php',
    'js1619773569/pay-pack-return.js',
    'respostaPagamentPack.php',
] as $packWebSource) {
    if (!in_array($packWebSource, $includedWeb, true)) {
        $failures[] = 'Merged PACK return route missing from WEB release: ' . $packWebSource;
    }
}
foreach ([
    'inc/PayPackReturnContext.php',
    'inc/PayPackStatusClient.php',
    'ajax/consultar_estat_pagament_pack.php',
    'js1619773569/pay-pack-return.js',
    'respostaPagamentPack.php',
    // Revalidated against integrated UC015 main7bfe070; exact private sources.
    'inc/PackIntentResponseGuard.php',
    'inc/PackPaymentConfirmationPost.php',
] as $packPrivateDependency) {
    if (!in_array($packPrivateDependency, $webDependencies, true)) {
        $failures[] = 'Merged PACK return dependency missing from private PAY: ' . $packPrivateDependency;
    }
}
// Revalidated after UC087 integration in main9755: retain each reviewed
// private source, and preserve the exact cardinality guard (83 -> 89).
foreach ([
    'inc/GroupEnrollmentConfirmation.php',
    'inc/Uc087EnrollmentDocumentInput.php',
    'inc/Uc087EnrollmentSchemaGuard.php',
    'inc/Uc087GroupStudentDocument.php',
    'inc/Uc087LegacyStudentAccount.php',
    'inc/Uc087StudentDocument.php',
] as $main9755PrivateDependency) {
    if (!in_array($main9755PrivateDependency, $webDependencies, true)
        || !is_file($repo . '/web/' . $main9755PrivateDependency)) {
        $failures[] = 'Integrated UC087 private source missing from PAY: ' . $main9755PrivateDependency;
    }
}
if (count($webDependencies) !== 89) {
    $failures[] = 'PAY private dependency inventory changed; revalidate current main';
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
echo "[PASS] UC009 source blobs: {$verified}; historical lineage {$exact} exact, {$adapted} adapted\n";
echo "[PASS] UC009 503 entry barriers and disabled PROD reference\n";
exit(0);
