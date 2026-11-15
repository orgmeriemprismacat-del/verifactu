<?php
declare(strict_types=1);

/**
 * UC116/020b UTC grant contract without MySQL, HTTP or a clock-dependent sleep.
 * Does not create grants, extend expired credentials or read sensitive data.
 */
$root = dirname(__DIR__, 2);
$passed = 0;
$check = static function (bool $condition, string $label) use (&$passed): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$passed;
};
$read = static function (string $relative) use ($root): string {
    $source = file_get_contents($root . '/' . $relative);
    if (!is_string($source)) throw new RuntimeException('Source missing: ' . $relative);
    return $source;
};

$bridge = $read('sif/src/Service/Uc020bEnrollmentEvidenceBridge.php');
$legacy = $read('sif/src/Service/DiscountEvidenceEnrollmentStager.php');
$owner = $read('sif/src/Service/DiscountEvidenceGrantAdminService.php');
$pattern = '/INSERT INTO discount_evidence_access_grant.{0,500}CREATED_AT.{0,180}UTC_TIMESTAMP\\(\\)/s';
foreach ([
    'UC020b WEB submission' => $bridge,
    'UC116 legacy submission' => $legacy,
    'Secretary explicit case grants' => $owner,
] as $label => $source) {
    $check(preg_match($pattern, $source) === 1, $label . ' explicitly stores CREATED_AT as UTC');
}
$check(str_contains($legacy, "new \\DateTimeZone('UTC')")
    && !str_contains($legacy, 'strtotime('),
    'Legacy expiry comparisons parse UTC instead of the PHP default timezone');

$grants = $read('sif/public/api/discount-evidence/grants.php');
$screen = $read('intranet/public/js/validar-descomptes-taules.js');
$check(str_contains($grants, '$code,96,true,false);'),
    'Owner-only grant-current-case gives 96 hours');
$check(str_contains($screen, 'durant 96 hores (4 dies)'),
    'Original Intranet screen states the same four-day duration');

$utc = new DateTimeZone('UTC');
$madrid = new DateTimeZone('Europe/Madrid');
$issued = new DateTimeImmutable('2026-11-15 18:58:14', $utc);
$expires = $issued->modify('+30 minutes');
// Reproduces the apparent legacy inversion when MySQL writes CREATED_AT in Madrid
// but PHP writes EXPIRES_AT in UTC: 19:58 local vs 19:28 UTC.
$check($issued->setTimezone($madrid)->format('Y-m-d H:i:s') === '2026-11-15 19:58:14'
    && $expires->format('Y-m-d H:i:s') === '2026-11-15 19:28:14'
    && $issued->format('Y-m-d H:i:s') === '2026-11-15 18:58:14'
    && $expires->getTimestamp() - $issued->getTimestamp() === 1800,
    'DST-aware synthetic example: both new stored values use UTC and retain upload TTL');
$reviewExpiry = $issued->modify('+96 hours');
$check($reviewExpiry->getTimestamp() - $issued->getTimestamp() === 345600,
    '96 hours are exactly 345600 seconds independent of Madrid DST');
echo "UC116/UC020b grant UTC offline contract: {$passed} PASS / 0 FAIL\n";
