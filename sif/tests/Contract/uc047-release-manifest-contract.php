<?php

declare(strict_types=1);

// Read-only release preflight: no database, network, flags or environment access.
$path = dirname(__DIR__, 2) . '/config/pay-domain-deployment.json';
$raw = file_get_contents($path);
$manifest = json_decode((string) $raw, true, 512, JSON_THROW_ON_ERROR);
if (!is_array($manifest) || !is_array($manifest['sifFiles'] ?? null)
    || !is_array($manifest['webFiles'] ?? null)) {
    fwrite(STDERR, "UC047_RELEASE_MANIFEST_INVALID\n");
    exit(1);
}
$requiredSif = [
    'src/Database/Uc047LegacyWebWriterConnection.php',
    'src/Repository/LegacySummaryProjectionJournal.php',
    'src/Repository/LegacySummaryRevisionRepository.php',
    'src/Repository/VersionedLegacySummaryRepository.php',
    'src/Service/LegacySummaryRecoveryService.php',
    'src/Service/Cur010ProjectionScope.php',
    'src/Service/Cur010SummaryWriteScope.php',
    'src/Service/Cur010PdoEditionLease.php',
    'src/Service/LegacySyncPostCommitVerifier.php',
    'scripts/recover-legacy-summary.php',
    'scripts/refresh-legacy-summaries.php',
];
$requiredWeb = ['PagamentRegalAutomatic.php', 'inc/SifLegacySummaryReader.php', 'inc/Cur010PdoEditionLease.php'];
$missing = [];
foreach ($requiredSif as $item) {
    if (!in_array($item, $manifest['sifFiles'], true)) {
        $missing[] = 'sif/' . $item;
    }
}
foreach ($requiredWeb as $item) {
    if (!in_array($item, $manifest['webFiles'], true)) {
        $missing[] = 'web/' . $item;
    }
}
if ($missing !== []) {
    sort($missing, SORT_STRING);
    fwrite(STDERR, 'UC047_RELEASE_MANIFEST_INCOMPLETE: ' . implode(', ', $missing) . "\n");
    exit(1);
}
echo "[PASS] UC047 release manifest declares all required SIF and WEB runtime paths\n";
