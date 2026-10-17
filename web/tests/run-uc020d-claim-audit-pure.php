<?php
declare(strict_types=1);

require dirname(__DIR__) . '/inc/CoursePromotionClaimAudit.php';

$base = [
    'USED' => '0', 'snapshot_count' => '0', 'missing_enrollment_count' => '0',
    'idpag_mismatch_count' => '0', 'net_mismatch_count' => '0',
    'code_mismatch_count' => '0', 'legacy_unpaid_count' => '0',
    'legacy_positive_payment_count' => '0', 'legacy_invalid_payment_count' => '0',
];
$cases = [
    ['available', [], 'NO_NEW_APPLICATION', false],
    ['legacy used without snapshot', ['USED'=>'1'], 'REVIEW_USED_WITHOUT_NEW_SNAPSHOT', true],
    ['used and unpaid', ['USED'=>'1','snapshot_count'=>'1','legacy_unpaid_count'=>'1'], 'REVIEW_ENROLLED_UNPAID_NO_AUTO_RELEASE', true],
    ['legacy payment positive', ['USED'=>'1','snapshot_count'=>'1','legacy_positive_payment_count'=>'1'], 'REVIEW_LEGACY_PAYMENT_NOT_SIF_CONFIRMED', true],
    ['snapshot without claim', ['snapshot_count'=>'1','legacy_unpaid_count'=>'1'], 'REVIEW_SNAPSHOT_WITHOUT_USED_CLAIM', true],
    ['multiple applications', ['USED'=>'1','snapshot_count'=>'2','legacy_unpaid_count'=>'2'], 'REVIEW_MULTIPLE_SNAPSHOTS', true],
    ['missing enrollment', ['USED'=>'1','snapshot_count'=>'1','missing_enrollment_count'=>'1'], 'REVIEW_MISSING_ENROLLMENT', true],
    ['IDPAG mismatch', ['USED'=>'1','snapshot_count'=>'1','idpag_mismatch_count'=>'1'], 'REVIEW_INCONSISTENT_SNAPSHOT', true],
    ['net mismatch', ['USED'=>'1','snapshot_count'=>'1','net_mismatch_count'=>'1'], 'REVIEW_INCONSISTENT_SNAPSHOT', true],
    ['changed code', ['USED'=>'1','snapshot_count'=>'1','code_mismatch_count'=>'1'], 'REVIEW_INCONSISTENT_SNAPSHOT', true],
    ['NULL payment', ['USED'=>'1','snapshot_count'=>'1','legacy_invalid_payment_count'=>'1'], 'REVIEW_LEGACY_PAYMENT_UNCLEAR', true],
    ['unknown USED', ['USED'=>'2'], 'REVIEW_UNKNOWN_USED_STATE', true],
    ['missing evidence', ['idpag_mismatch_count'=>null], 'REVIEW_INCOMPLETE_EVIDENCE', true],
    ['inconsistent counts', ['USED'=>'1','snapshot_count'=>'1'], 'REVIEW_LEGACY_PAYMENT_UNCLEAR', true],
];
$checks = 0;
foreach ($cases as [$name,$diff,$status,$review]) {
    $result = CoursePromotionClaimAudit::classify(array_replace($base,$diff));
    if ($result !== ['status'=>$status,'requires_review'=>$review]) {
        throw new RuntimeException('FAIL ' . $name . ': ' . json_encode($result));
    }
    ++$checks;
}
$rows = [$base, array_replace($base, ['USED'=>'1']), array_replace($base, ['USED'=>'1','snapshot_count'=>'1','legacy_unpaid_count'=>'1'])];
$summary = CoursePromotionClaimAudit::summarize($rows);
if ($summary['total'] !== 3 || $summary['requires_review'] !== 2
    || ($summary['by_status']['NO_NEW_APPLICATION'] ?? 0) !== 1
    || ($summary['by_status']['REVIEW_USED_WITHOUT_NEW_SNAPSHOT'] ?? 0) !== 1
    || ($summary['by_status']['REVIEW_ENROLLED_UNPAID_NO_AUTO_RELEASE'] ?? 0) !== 1) {
    throw new RuntimeException('FAIL aggregate result');
}
++$checks;
// Global integrity: separate aggregate from per-promotion classifications.
$healthy = CoursePromotionClaimAudit::summarizeIntegrity([
    'orphan_unique_snapshot_count' => '0', 'duplicate_promotion_code_groups' => '0',
]);
if ($healthy !== [
    'counts' => ['orphan_unique_snapshot_count'=>0, 'duplicate_promotion_code_groups'=>0],
    'requires_review' => false,
]) throw new RuntimeException('FAIL no integrity anomalies');
++$checks;
foreach ([
    ['orphan_unique_snapshot_count'=>'1','duplicate_promotion_code_groups'=>'0'],
    ['orphan_unique_snapshot_count'=>'0','duplicate_promotion_code_groups'=>'2'],
] as $anomaly) {
    $result = CoursePromotionClaimAudit::summarizeIntegrity($anomaly);
    if (!$result['requires_review']) throw new RuntimeException('FAIL integrity anomaly not flagged');
    ++$checks;
}
foreach ([
    ['orphan_unique_snapshot_count'=>null,'duplicate_promotion_code_groups'=>'0'],
    ['orphan_unique_snapshot_count'=>'-1','duplicate_promotion_code_groups'=>'0'],
] as $invalid) {
    try {
        CoursePromotionClaimAudit::summarizeIntegrity($invalid);
        throw new LogicException('FAIL invalid integrity accepted');
    } catch (RuntimeException $e) {
        if ($e instanceof LogicException) throw $e;
        if ($e->getMessage() !== 'COURSE_PROMOTION_AUDIT_INTEGRITY_INVALID') throw $e;
    }
    ++$checks;
}
// Guard execution contract without any network or DB credentials.
$script = file_get_contents(dirname(__DIR__) . '/scripts/audit-course-promotion-claims.php');
if (!str_contains($script, "START TRANSACTION READ ONLY")
    || !str_contains($script, 'SIF_ENV')
    || !str_contains($script, '--read-only')
    || !str_contains($script, "PDO::ATTR_EMULATE_PREPARES => false")
    || !str_contains($script, "s.DISCOUNT_KIND = 'UNIQUE'")
    || !str_contains($script, "HAVING COUNT(*) > 1")
    || preg_match('/\b(?:INSERT|UPDATE|DELETE|ALTER|DROP)\s+(?:INTO\s+|TABLE\s+)?(?:promocions|inscripcions)\b/i', $script)) {
    throw new RuntimeException('FAIL read-only script contract');
}
++$checks;
echo "UC020dClaimAuditPure: {$checks} PASS\n";
