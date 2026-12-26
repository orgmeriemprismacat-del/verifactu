<?php

declare(strict_types=1);

require_once __DIR__ . '/../NoviceValidationRequestMemo.php';

$passed = 0;
function check(bool $value, string $name): void {
    global $passed;
    if (!$value) {
        throw new RuntimeException('FAIL: ' . $name);
    }
    $passed++;
}
function conflict(callable $action, string $name): void {
    global $passed;
    try {
        $action();
    } catch (DomainException $error) {
        check($error->getCode() === 409, $name);
        return;
    }
    throw new RuntimeException('FAIL (expected conflict): ' . $name);
}

$memo = [];
check(NoviceValidationRequestMemo::cachedResponse($memo, 'request-a', 10, 1, 'sec-a') === null, 'unknown request is not cached');
NoviceValidationRequestMemo::rememberSuccess($memo, 'request-a', 10, 1, 'sec-a', 'validated');
check(NoviceValidationRequestMemo::cachedResponse($memo, 'request-a', 10, 1, 'sec-a') === 'validated', 'identical replay reuses success');
conflict(static fn () => NoviceValidationRequestMemo::cachedResponse($memo, 'request-a', 11, 1, 'sec-a'), 'different enrollment');
conflict(static fn () => NoviceValidationRequestMemo::cachedResponse($memo, 'request-a', 10, 0, 'sec-a'), 'different decision');
conflict(static fn () => NoviceValidationRequestMemo::cachedResponse($memo, 'request-a', 10, 1, 'sec-b'), 'different actor');
conflict(static fn () => NoviceValidationRequestMemo::rememberSuccess($memo, 'request-a', 10, 1, 'sec-a', 'different'), 'different response cannot replace confirmed success');
conflict(static fn () => NoviceValidationRequestMemo::cachedResponse(['request-old' => 'legacy-response'], 'request-old', 10, 1, 'sec-a'), 'old unbound session record fails closed');

for ($n = 0; $n < 53; $n++) {
    NoviceValidationRequestMemo::rememberSuccess($memo, 'new-' . $n, 100 + $n, 1, 'sec-a', 'ok');
}
check(count($memo) === 50, 'bounded memo');
check(!array_key_exists('request-a', $memo), 'old entries evicted');

$handler = file_get_contents(__DIR__ . '/../app/ajax/alumnes/sendMsgValidatProfessorNovell.php');
check(is_string($handler) && str_contains($handler, 'NoviceValidationRequestMemo::cachedResponse'), 'candidate handler checks memo');
check(is_string($handler) && str_contains($handler, 'NoviceValidationRequestMemo::rememberSuccess'), 'candidate handler persists only after projection');
check(strpos($handler, 'SifAuthenticatedActor::fromUser') < strpos($handler, 'NoviceValidationRequestMemo::cachedResponse'), 'authenticated actor is resolved before replay');
$completedCheckpoint = strpos($handler, 'NoviceSecretaryCutoverGuard::requireCompleted');
$memoSuccess = strpos($handler, 'NoviceValidationRequestMemo::rememberSuccess');
check($completedCheckpoint !== false && $memoSuccess !== false
    && $memoSuccess > $completedCheckpoint, 'success cached after current SIF journal/outbox checkpoint');
$rawIdGuard = strpos($handler, 'NoviceValidationRequestMemo::canonicalRequestId($_POST');
$memoLookup = strpos($handler, 'NoviceValidationRequestMemo::cachedResponse');
check($rawIdGuard !== false && $memoLookup !== false && $rawIdGuard < $memoLookup,
    'request ID checked before session memo access');

echo "UC-111 session idempotency: {$passed} checks passed, 0 failed\n";
