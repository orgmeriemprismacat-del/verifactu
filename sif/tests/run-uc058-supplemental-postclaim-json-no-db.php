<?php

declare(strict_types=1);

/**
 * UC-058: source + real PHP method test, no DB/SMTP/HTTP or payment writes.
 * Test semantic postclaim JSON identity, exact list/scalar types and HTML guard.
 */
if (PHP_SAPI !== 'cli' || count($argv) !== 1) {
    fwrite(STDERR, "UC-058 offline postclaim JSON contract only\n");
    exit(2);
}
$sourceFile = dirname(__DIR__) . '/src/Service/PrivatePaymentNotificationWorker.php';
$source = file_get_contents($sourceFile);
if (!is_string($source)) {
    fwrite(STDERR, "UC-058 source not readable\n");
    exit(2);
}
token_get_all($source, TOKEN_PARSE);
require_once $sourceFile;

$method = new ReflectionMethod(
    \Prisma\Sif\Service\PrivatePaymentNotificationWorker::class,
    'samePayloadJson'
);
if (!$method->isStatic()) {
    throw new RuntimeException('UC-058 postclaim JSON checker must be static');
}

$cases = [
    ['same object', '{"a":1,"b":"x"}', '{"a":1,"b":"x"}', true],
    ['root key reordering', '{"a":1,"b":"x"}', '{"b":"x","a":1}', true],
    ['nested object reordering', '{"a":{"x":1,"y":2},"b":3}', '{"b":3,"a":{"y":2,"x":1}}', true],
    ['array item object key reordering', '{"a":[{"x":1,"y":2},{"m":true}]}', '{"a":[{"y":2,"x":1},{"m":true}]}', true],
    ['empty object normalized', '{"a":{},"b":[]}', '{"b":[],"a":{}}', true],
    ['array order is material', '{"a":[1,2]}', '{"a":[2,1]}', false],
    ['array order nested is material', '{"a":[{"i":1},{"i":2}]}', '{"a":[{"i":2},{"i":1}]}', false],
    ['new field is material', '{"a":1}', '{"a":1,"b":null}', false],
    ['missing field is material', '{"a":1,"b":null}', '{"a":1}', false],
    ['integer vs decimal is material', '{"a":1}', '{"a":1.0}', false],
    ['decimal amount differs', '{"a":1.01}', '{"a":1.02}', false],
    ['numeric string differs', '{"a":"1.00"}', '{"a":1.0}', false],
    ['boolean vs number differs', '{"a":true}', '{"a":1}', false],
    ['null vs boolean differs', '{"a":null}', '{"a":false}', false],
    ['empty object vs list differs', '{"a":{}}', '{"a":[]}', false],
    ['invalid JSON fails closed', '{"a":1}', '{"a":', false],
    ['invalid JSON both sides fails', '{broken}', '{broken}', false],
    ['top-level array not an outbox object', '[1,2]', '[1,2]', false],
    ['top-level null not an outbox object', 'null', 'null', false],
    ['top-level scalar not an outbox object', '"text"', '"text"', false],
    ['payload changed inside list', '{"a":[{"x":1}]}', '{"a":[{"x":2}]}', false],
];
$assertions = 0;
foreach ($cases as [$label, $first, $second, $expected]) {
    $actual = $method->invoke(null, $first, $second);
    if ($actual !== $expected) {
        throw new RuntimeException('UC-058 postclaim JSON contract failed: ' . $label);
    }
    ++$assertions;
}
// The postclaim SMTP gate is tested as real PHP logic, not just a marker.
$claimedState = new ReflectionMethod(
    \Prisma\Sif\Service\PrivatePaymentNotificationWorker::class,
    'stillClaimedForDispatch'
);
if (!$claimedState->isStatic()) {
    throw new RuntimeException('UC-058 postclaim state predicate must be static');
}
foreach ([
    ['active claim', ['STATUS' => 'SENDING'], true],
    ['sent by reconciler', ['STATUS' => 'SENT'], false],
    ['cancelled by operator', ['STATUS' => 'CANCELLED'], false],
    ['definitive failure', ['STATUS' => 'FAILED'], false],
    ['old pending row', ['STATUS' => 'PENDING'], false],
    ['unknown terminal', ['STATUS' => 'REVIEW'], false],
    ['missing status', [], false],
    ['nullable status', ['STATUS' => null], false],
    ['noncanonical lowercase', ['STATUS' => 'sending'], false],
] as [$label, $row, $expected]) {
    if ($claimedState->invoke(null, $row) !== $expected) {
        throw new RuntimeException('UC-058 claimed status not respected: ' . $label);
    }
    ++$assertions;
}

$claim = strpos($source, '$claim = $this->delivery->claim(');
$refresh = strpos($source, '$current = $refresh->fetch(');
$statusCheck = strpos($source, 'if (!self::stillClaimedForDispatch($current))', $refresh);
$semantic = strpos($source, 'if (!self::samePayloadJson(', $refresh);
$render = strpos($source, '$latest = $this->composer->prepare(', $semantic);
$html = strpos($source, "\$latest['html'] !== \$prepared['html']", $render);
$send = strpos($source, '$this->transport->send(', $html);
if ($claim === false || $refresh === false || $statusCheck === false
    || $semantic === false || $render === false || $html === false || $send === false
    || !($claim < $refresh && $refresh < $statusCheck
        && $statusCheck < $semantic && $semantic < $render
        && $render < $html && $html < $send)) {
    throw new RuntimeException('UC-058 postclaim status, JSON and HTML must be revalidated before transport');
}
++$assertions;

// An externally changed terminal row must be observed, not completed as
// FAILED_PRE_SEND by this sender. Verify the early return in the exact
// postclaim branch, before re-rendering or any SMTP invocation.
$stateEnd = $statusCheck === false ? false
    : strpos($source, "\n            }", $statusCheck);
$stateBranch = ($statusCheck !== false && $stateEnd !== false)
    ? substr($source, $statusCheck, $stateEnd - $statusCheck) : '';
if ($stateBranch === ''
    || !str_contains($stateBranch, "return [")
    || !str_contains($stateBranch, "'status' => 'REVIEW_REQUIRED'")
    || !str_contains($stateBranch, "'reason' => 'POSTCLAIM_STATUS_CHANGED'")
    || str_contains($stateBranch, '->complete(')
    || str_contains($stateBranch, '->send(')) {
    throw new RuntimeException('UC-058 terminal postclaim state must remain untouched for review');
}
++$assertions;

$identityStart = strpos($source, "foreach ([", $refresh);
$identityEnd = $identityStart === false
    ? false : strpos($source, "] as \$field)", $identityStart);
if ($identityStart === false || $identityEnd === false) {
    throw new RuntimeException('UC-058 immutable identity guard missing');
}
$identity = substr($source, $identityStart, $identityEnd - $identityStart);
if (str_contains($identity, "'PAYLOAD_JSON'")
    || !str_contains($identity, "'IDEMPOTENCY_KEY'")
    || !str_contains($identity, "'RECIPIENT_HASH'")) {
    throw new RuntimeException('UC-058 JSON object identity must not be byte-comparison');
}
++$assertions;

echo "UC-058 shared postclaim JSON/HTML: {$assertions} PASS / 0 FAIL (PHP, no DB or SMTP)\n";
