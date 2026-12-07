<?php

declare(strict_types=1);
require dirname(__DIR__) . '/NoviceSecretaryCutoverGuard.php';

$pass = 0;
$claim = ['_http_status' => 200, 'ok' => true, 'journal' => [
    'request_id' => 'req-111', 'state' => 'REQUESTED', 'idempotency_reused' => false,
]];
$completed = ['_http_status' => 200, 'ok' => true,
    'journal' => ['request_id' => 'req-111', 'state' => 'OUTBOX_QUEUED'],
    'decision' => ['decision' => 'VALIDATED'],
    'notification_outbox_queued' => true,
];
$good = static function (callable $test) use (&$pass): void { $test(); ++$pass; };
$bad = static function (callable $test) use (&$pass): void {
    try { $test(); } catch (DomainException $ex) {
        if ($ex->getCode() !== 409) throw $ex;
        ++$pass;
        return;
    }
    throw new RuntimeException('Expected fail-closed DomainException');
};
$good(static fn () => NoviceSecretaryCutoverGuard::requirePreclaim($claim, 'req-111', 0, 1));
$good(static fn () => NoviceSecretaryCutoverGuard::requirePreclaim($claim, 'req-111', 0, 2));
$bad(static fn () => NoviceSecretaryCutoverGuard::requirePreclaim($claim, 'wrong', 0, 1));
$bad(static fn () => NoviceSecretaryCutoverGuard::requirePreclaim(array_replace($claim, ['_http_status' => 409]), 'req-111', 0, 1));
$bad(static fn () => NoviceSecretaryCutoverGuard::requirePreclaim(array_replace($claim, ['ok' => false]), 'req-111', 0, 1));
$bad(static fn () => NoviceSecretaryCutoverGuard::requirePreclaim(array_replace($claim, ['journal' => ['request_id' => 'req-111', 'state' => 'REVIEW_REQUIRED']]), 'req-111', 0, 1));
$bad(static fn () => NoviceSecretaryCutoverGuard::requirePreclaim($claim, 'req-111', 2, 1));
$bad(static fn () => NoviceSecretaryCutoverGuard::requirePreclaim($claim, 'req-111', 1, 1));
$replay = $claim;
$replay['journal']['idempotency_reused'] = true;
$good(static fn () => NoviceSecretaryCutoverGuard::requirePreclaim($replay, 'req-111', 1, 1));
// Standalone callers cannot use boolean/coerced or unknown legacy statuses
// to manufacture an approved or rejected durable journal checkpoint.
foreach ([-1, 0, 3, 255] as $invalidDesired) {
    $bad(static fn () => NoviceSecretaryCutoverGuard::requirePreclaim(
        $claim, 'req-111', 0, $invalidDesired
    ));
    $bad(static fn () => NoviceSecretaryCutoverGuard::requireCompleted(
        array_replace($completed, ['decision'=>['decision'=>'REJECTED']]),
        'req-111', $invalidDesired
    ));
}
$replayZero = $claim;
$replayZero['journal']['idempotency_reused'] = true;
$bad(static fn () => NoviceSecretaryCutoverGuard::requirePreclaim(
    $replayZero, 'req-111', 0, 0
));
$bad(static fn () => NoviceSecretaryCutoverGuard::requirePreclaim(
    $replayZero, 'req-111', 3, 2
));
$bad(static fn () => NoviceSecretaryCutoverGuard::requirePreclaim(
    $replayZero, 'req-111', -1, 1
));
// The SIF API returns the boolean outbox proof and the idempotency
// marker. Neither may be omitted or altered in a signed reply.
foreach ([null, 0, false, 'true', 1] as $unsafeOutbox) {
    $reply=$completed;
    if ($unsafeOutbox === null) unset($reply['notification_outbox_queued']);
    else $reply['notification_outbox_queued']=$unsafeOutbox;
    $bad(static fn() => NoviceSecretaryCutoverGuard::requireCompleted($reply,'req-111',1));
}
foreach ([null, 'true', 1, 0] as $unsafeReuse) {
    $reply=$claim;
    if ($unsafeReuse === null) unset($reply['journal']['idempotency_reused']);
    else $reply['journal']['idempotency_reused']=$unsafeReuse;
    $bad(static fn() => NoviceSecretaryCutoverGuard::requirePreclaim($reply,'req-111',0,1));
}
$advanced=$claim;
$advanced['journal']['state']='LEGACY_COMMITTED';
$bad(static fn() => NoviceSecretaryCutoverGuard::requirePreclaim($advanced,'req-111',0,1));
$advanced['journal']['idempotency_reused']=true;
// A progressed journal paired with legacy VALIDAT=0 is inconsistent, even
// on a replay. The operator must reconcile rather than write again.
foreach (['LEGACY_COMMITTED', 'SIF_PROJECTED', 'OUTBOX_QUEUED'] as $advancedState) {
    $advanced['journal']['state']=$advancedState;
    $bad(static fn() => NoviceSecretaryCutoverGuard::requirePreclaim($advanced,'req-111',0,1));
    $good(static fn() => NoviceSecretaryCutoverGuard::requirePreclaim($advanced,'req-111',1,1));
}
$good(static fn () => NoviceSecretaryCutoverGuard::requireCompleted($completed, 'req-111', 1));
$bad(static fn () => NoviceSecretaryCutoverGuard::requireCompleted($claim, 'req-111', 1));
$bad(static fn () => NoviceSecretaryCutoverGuard::requireCompleted(array_replace($completed, ['journal' => ['request_id' => 'req-111', 'state' => 'SIF_PROJECTED']]), 'req-111', 1));
$bad(static fn () => NoviceSecretaryCutoverGuard::requireCompleted(array_replace($completed, ['decision' => ['decision' => 'REJECTED']]), 'req-111', 1));
$good(static fn () => NoviceSecretaryCutoverGuard::requireCompleted(array_replace($completed, ['decision' => ['decision' => 'REJECTED']]), 'req-111', 2));
$bad(static fn () => NoviceSecretaryCutoverGuard::requireCompleted(array_replace($completed, ['_http_status' => 503]), 'req-111', 1));
echo "UC111 two-phase guard: {$pass} PASS / 0 FAIL (pure, no DB/SMTP)\n";
