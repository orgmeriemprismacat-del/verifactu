<?php

declare(strict_types=1);

/**
 * UC-088 / PACK / GRUP: static contract for MySQL DATETIME postcommit writes.
 * This test does not access WEB, SIF, Redsys, SMTP or a live payment.
 * Execute real SQL against an isolated MySQL 8 test schema before release.
 */
$root = dirname(__DIR__, 2);

$read = static function (string $path) use ($root): string {
    $content = file_get_contents($root . '/' . $path);
    if (!is_string($content) || $content === '') {
        throw new RuntimeException('Missing expected source fixture: ' . $path);
    }
    return $content;
};

$shared = $read('sif/src/Service/SharedReceiptLegacyProjectionService.php');
$legacy = $read('sif/src/Repository/LegacySyncRepository.php');
$webDev = $read('web/database/schema-next/web_dev_greenfield_2026-10-10.sql');
$webPre = $read('web/database/schema-candidates/web_pre_separated_candidate_2026-10-11.sql');
$settlement = $read('sif/src/Service/RecipientScopedReceiptSettlementService.php');

$passed = 0;
$assert = static function (bool $condition, string $label) use (&$passed): void {
    if (!$condition) {
        throw new RuntimeException('FAIL UC088 DATE 1525: ' . $label);
    }
    $passed++;
    echo "[PASS] {$label}\n";
};

$schemaDate = '/`DATA PAG`\\s+datetime\\s+DEFAULT NULL/i';
$assert(preg_match($schemaDate, $webDev) === 1, 'WEB DEV DATA PAG uses nullable DATETIME');
$assert(preg_match($schemaDate, $webPre) === 1, 'WEB PRE DATA PAG uses nullable DATETIME');
$assert(
    str_contains($shared, 'THEN COALESCE(`DATA PAG`, ?)'),
    'scoped PACK/GRUP postcommit preserves existing payment date or stores confirmed receipt date'
);
$assert(
    str_contains($shared, '`DATA PAG` = CASE WHEN ? >= A_PAGAR'),
    'scoped PACK/GRUP assigns date only after full payment'
);
$assert(
    str_contains($legacy, 'AND `DATA PAG` IS NULL'),
    'legacy GRUP checks NULL instead of comparing DATETIME with empty string'
);
$assert(
    str_contains($legacy, '`DATA PAG` = CASE WHEN `DATA PAG` IS NULL'),
    'legacy PACK checks NULL instead of comparing DATETIME with empty string'
);
$forbidden = "/NULLIF\\(\\s*`DATA PAG`\\s*,\\s*''\\s*\\)|`DATA PAG`\\s*(?:=|<>|!=)\\s*''/";
$assert(
    preg_match($forbidden, $shared . "\n" . $legacy) === 0,
    'no date-to-empty-string comparison in SIF shared or legacy WEB projection'
);
$assert(
    str_contains($shared, "'recipient_scoped_protocol'"),
    'scoped postcommit still checks the original recipient protocol'
);
$assert(
    str_contains($settlement, "if ((\$request['STATUS'] ?? null) === 'SETTLED')"),
    'SETTLED recipient receipt replays the existing payment instead of reissuing'
);
echo "UC088 WEB DATETIME: {$passed} static checks passed (no MySQL E2E).\n";
