<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/Uc130GroupProposalPreview.php';

$passed = 0;
function uc130Assert(bool $condition, string $message): void {
    global $passed;
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
    $passed++;
}
function uc130Reject(callable $action, string $code): void {
    $rejected = false;
    try { $action(); } catch (InvalidArgumentException $e) { $rejected = $e->getMessage() === $code; }
    uc130Assert($rejected, 'expected ' . $code);
}
function member(int $id, string $course, int $current, ?int $candidate,
                string $basis = 'tariff', string $fiscal = 'none'): array {
    return [
        'id_insc' => $id, 'course_edition' => $course,
        'current_cents' => $current, 'candidate_cents' => $candidate,
        'price_basis' => $basis, 'source_reference' => 'catalogue-revision-abc',
        'fiscal_coverage' => $fiscal,
    ];
}

$case = Uc130GroupProposalPreview::build([
    member(10, 'CURS-A/2026', 10501, 10000),
    member(11, 'CURS-B/2026', 8000, 7200, 'agreed'),
    member(12, 'CURS-A/2026', 0, 1, 'tariff', 'existing'),
], 'price-snapshot-v2');
uc130Assert(count($case['entries']) === 3, 'three enrolled people');
uc130Assert($case['current_total_cents'] === 18501, 'integer before total');
uc130Assert($case['candidate_total_cents'] === 17201, 'integer proposal total');
uc130Assert($case['difference_total_cents'] === -1300, 'negative difference exact');
uc130Assert($case['effective_total_cents'] === 18501, 'effective total unchanged');
uc130Assert($case['entries'][1]['effective_cents'] === 8000, 'negotiated price retained');
uc130Assert($case['entries'][1]['candidate_cents'] === 7200, 'alternative visible');
uc130Assert($case['entries'][2]['difference_cents'] === 1, 'one-cent exact');
uc130Assert($case['has_agreed_prices'] === true, 'agreed price flagged');
uc130Assert($case['requires_fiscal_review'] === true, 'existing fiscal coverage flagged');
uc130Assert($case['can_apply'] === false && $case['writes_performed'] === false, 'pure preview');
uc130Assert($case['authoritative_fiscal_balance'] === null, 'no invented SIF balance');
uc130Assert($case['source_version'] === 'price-snapshot-v2', 'snapshot lineage');

$incomplete = Uc130GroupProposalPreview::build([member(13, 'CURS-A/2026', 505, null)], 'v3');
uc130Assert($incomplete['complete'] === false, 'unknown proposal incomplete');
uc130Assert($incomplete['candidate_total_cents'] === null, 'no partial total disguised as final');
uc130Assert($incomplete['effective_total_cents'] === 505, 'original intact when no proposal');
uc130Assert($incomplete['requires_fiscal_review'] === false, 'separate confirmed no-coverage flag');
uc130Assert(Uc130GroupProposalPreview::build([member(14, 'A', 10, 10, 'tariff', 'unknown')], 'v4')['requires_fiscal_review'], 'unknown SIF state fail closed');

uc130Reject(fn() => Uc130GroupProposalPreview::build([], 'v1'), 'UC130_MEMBERS_INVALID');
uc130Reject(fn() => Uc130GroupProposalPreview::build([member(1, 'A', 1, 1)], ''), 'UC130_VERSION_REQUIRED');
uc130Reject(fn() => Uc130GroupProposalPreview::build([member(1, 'A', 1, 1), member(1, 'B', 1, 1)], 'v1'), 'UC130_MEMBER_SOURCE_INVALID');
uc130Reject(function () { $row = member(1, 'A', 1, 1); $row['candidate_cents'] = 1.50; Uc130GroupProposalPreview::build([$row], 'v1'); }, 'UC130_INVALID_CENTS');
uc130Reject(fn() => Uc130GroupProposalPreview::build([member(1, 'A', -1, 1)], 'v1'), 'UC130_INVALID_CENTS');
uc130Reject(function () { $row = member(1, 'A', 1, 1); $row['price_basis'] = 'unapproved-tier'; Uc130GroupProposalPreview::build([$row], 'v1'); }, 'UC130_MEMBER_SOURCE_INVALID');
uc130Reject(function () { $row = member(1, 'A', 1, 1); $row['source_reference'] = ''; Uc130GroupProposalPreview::build([$row], 'v1'); }, 'UC130_MEMBER_SOURCE_INVALID');
uc130Reject(function () { $row = member(1, 'A', 1, 1); $row['fiscal_coverage'] = 'assume-paid'; Uc130GroupProposalPreview::build([$row], 'v1'); }, 'UC130_MEMBER_SOURCE_INVALID');
uc130Reject(fn() => Uc130GroupProposalPreview::build([member(1, 'A', 1, 100000000001)], 'v1'), 'UC130_INVALID_CENTS');
uc130Reject(fn() => Uc130GroupProposalPreview::build(array_fill(0, 201, member(1, 'A', 1, 1)), 'v1'), 'UC130_MEMBERS_INVALID');

echo 'UC130: ' . $passed . ' PASS, 0 FAIL (pure PHP, no SQL/HTTP/payment)' . PHP_EOL;
