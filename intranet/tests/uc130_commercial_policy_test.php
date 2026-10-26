<?php
declare(strict_types=1);
require_once __DIR__ . '/../Uc130CommercialEditPolicy.php';
require_once __DIR__ . '/../Uc130MembershipProposalPreview.php';
$checks = 0;
$check = static function (bool $condition, string $name) use (&$checks): void {
    ++$checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $name);
};
$decide = static fn(array $rows, bool $complete = true, bool $locked = false): array =>
    Uc130CommercialEditPolicy::evaluate([1, 2], $rows, $complete, $locked);
$none = [['id_insc'=>1,'state'=>'NONE'],['id_insc'=>2,'state'=>'NONE']];
$check($decide($none)['can_edit'], 'complete unpaid scope');
$pending = $none; $pending[0]['state'] = 'PENDING';
$pendingDecision = $decide($pending);
$check($pendingDecision['state'] === 'REVIEW' && $pendingDecision['can_edit'] === false, 'pending blocks commercial editor preventively');
$check($pendingDecision['reason'] === 'PAYMENT_ATTEMPT_PENDING', 'pending is not reported as a paid receipt');
try { Uc130CommercialEditPolicy::assertEditable($pendingDecision); $check(false, 'pending POST must not mutate'); }
catch (RuntimeException $e) { $check($e->getCode() === 503, 'pending mutation returns review'); }
foreach ([0, 1] as $index) {
    $paid = $none; $paid[$index]['state'] = 'CONFIRMED';
    $result = $decide($paid);
    $check($result['state'] === 'LOCKED', 'any member blocks all edits');
    try { Uc130CommercialEditPolicy::assertEditable($result); $check(false, 'forced mutation'); }
    catch (RuntimeException $e) { $check($e->getCode() === 409, 'backend conflict'); }
}
$paidAndPending = [['id_insc'=>1,'state'=>'CONFIRMED'],['id_insc'=>2,'state'=>'PENDING']];
$check($decide($paidAndPending)['state'] === 'LOCKED', 'confirmed takes precedence over pending');
$pendingAndUncertain = [['id_insc'=>1,'state'=>'PENDING'],['id_insc'=>2,'state'=>'UNCERTAIN']];
$check($decide($pendingAndUncertain)['state'] === 'REVIEW', 'pending plus uncertain blocks');
$check($decide($none, true, true)['state'] === 'LOCKED', 'refund never unlocks');
$check($decide($none, false)['state'] === 'REVIEW', 'unavailable reader');
$check($decide([$none[0]])['state'] === 'REVIEW', 'missing member coverage');
$check($decide([$none[0], $none[0]])['state'] === 'REVIEW', 'duplicated observation');
$check($decide([['id_insc'=>3,'state'=>'NONE']])['state'] === 'REVIEW', 'wrong scope');
$check($decide([['id_insc'=>1,'state'=>'UNCERTAIN'], $none[1]])['state'] === 'REVIEW', 'late callback');
$check($decide([['id_insc'=>1,'state'=>'PAID'], $none[1]])['state'] === 'REVIEW', 'unknown adapter enum');
$check(Uc130CommercialEditPolicy::evaluate([], [], true, false)['state'] === 'REVIEW', 'empty coverage');
$check(Uc130CommercialEditPolicy::evaluate([1,1], $none, true, false)['state'] === 'REVIEW', 'bad scope');
try { Uc130CommercialEditPolicy::assertEditable([]); $check(false, 'malformed decision'); }
catch (RuntimeException $e) { $check($e->getCode() === 503, 'review mutation denied'); }
$line = static fn(int $id, int $cents, string $course = 'A'): array => [
    'id_insc'=>$id,'course_edition'=>$course,'price_basis'=>'tariff',
    'source_reference'=>'synthetic','fiscal_coverage'=>'none',
    'current_cents'=>$cents,'candidate_cents'=>$cents,
];
$before = [$line(1,8000),$line(2,8000),$line(3,12000,'B')];
$after = [$line(1,7500),$line(3,12000,'B'),$line(4,7500)];
$p = Uc130MembershipProposalPreview::build($before, $after, 'v1');
$check(array_column($p['changes'],'membership') === ['RETAINED','REMOVED','RETAINED','ADDED'], 'complete before/after composition');
$check($p['before_total_cents'] === 28000 && $p['after_total_cents'] === 27000, 'exact group totals');
$check($p['effective_members'] === [1,2,3] && $p['effective_total_cents'] === 28000, 'no composition or price application');
$check($p['writes_performed'] === false && $p['can_apply'] === false, 'inert proposal');
$after[0]['candidate_cents'] = null;
$check(Uc130MembershipProposalPreview::build($before, $after, 'v1')['after_total_cents'] === null, 'no fabricated tariff total');
$before[1]['fiscal_coverage'] = 'existing';
$check(Uc130MembershipProposalPreview::build($before, $after, 'v1')['requires_fiscal_review'], 'removed member coverage retained');
$created = Uc130MembershipProposalPreview::build([], [$line(4,7500)], 'new');
$check($created['before_total_cents'] === 0 && $created['effective_members'] === [], 'one-member creation stays proposed');
echo $checks . " PASS\n";
