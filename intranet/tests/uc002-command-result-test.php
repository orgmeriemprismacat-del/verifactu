<?php

declare(strict_types=1);
require dirname(__DIR__) . '/SifPaymentCommandResult.php';

$passed = 0;
$check = static function (string $label, bool $ok) use (&$passed): void {
    if (!$ok) { throw new RuntimeException('FAIL ' . $label); }
    ++$passed;
    echo 'PASS ' . $label . PHP_EOL;
};
$receipt = ['_http_status' => 200, 'ok' => true,
    'uuid_payment' => '11111111-1111-4111-8111-111111111111',
    'idempotency_reused' => false];

foreach ([
    'missing HTTP status' => ['_http_status' => null],
    'string HTTP status' => ['_http_status' => '200'],
    'redirect' => ['_http_status' => 302],
    'HTTP 202 accepted but not settled' => ['_http_status' => 202],
    'HTTP 204 no content' => ['_http_status' => 204],
    'HTTP 206 partial response' => ['_http_status' => 206],
    'HTTP 299 nonstandard success' => ['_http_status' => 299],
    'server failure' => ['_http_status' => 500],
    'logical refusal' => ['ok' => false],
    'truthy nonboolean ok' => ['ok' => 1],
    'missing ok' => ['ok' => null],
    'missing receipt' => ['uuid_payment' => null],
    'invalid receipt' => ['uuid_payment' => 'not-a-uuid'],
    'missing reuse status' => ['idempotency_reused' => null],
    'string reuse status' => ['idempotency_reused' => 'false'],
    'explicit unconfirmed receipt' => ['command_confirmed' => false],
    'nonboolean confirmed receipt' => ['command_confirmed' => 1],
    'explicit recovery required' => ['recovery_required' => true],
    'nonboolean recovery bit' => ['recovery_required' => 'false'],
    'new receipt but no mutation declared' => ['mutation_performed' => false],
    'nonboolean mutation bit' => ['mutation_performed' => 1],
] as $label => $changes) {
    $reads = 0;
    $calls = 0;
    $result = SifPaymentCommandResult::execute(
        static function () use ($receipt, $changes, &$calls): array { ++$calls; return array_replace($receipt, $changes); },
        static function () use (&$reads): array { ++$reads; return ['read_integrity' => true]; }
    );
    $check($label . ' never fabricates confirmation/rollback or retries',
        $result['ok'] === false && $result['command_confirmed'] === false
        && $result['mutation_performed'] === null && $result['recovery_required'] === true
        && $reads === 0 && $calls === 1);
}
foreach ([null, 'invalid JSON', []] as $bad) {
    $result = SifPaymentCommandResult::execute(static fn () => $bad);
    $check('non-acknowledgement remains unknown', $result['_http_status'] === 502 && $result['mutation_performed'] === null);
}
$calls = 0;
$result = SifPaymentCommandResult::execute(static function () use (&$calls): array {
    ++$calls;
    throw new RuntimeException('secret transport details');
});
$check('transport failure cannot prove rollback and is never retried', $calls === 1
    && $result['mutation_performed'] === null && $result['recovery_required'] === true
    && !str_contains(json_encode($result), 'secret'));

$created = SifPaymentCommandResult::execute(
    static fn (): array => array_replace($receipt, ['_http_status' => 201])
);
$check('HTTP 201 with full typed receipt remains a definitive acknowledgement',
    $created['ok'] === true && $created['command_confirmed'] === true
    && $created['recovery_required'] === false
    && $created['uuid_payment'] === $receipt['uuid_payment']);

foreach ([false, true] as $reused) {
    $result = SifPaymentCommandResult::execute(static fn (): array => array_replace($receipt, ['idempotency_reused' => $reused]));
    $check($reused ? 'reused UUID confirmed without new mutation' : 'created UUID confirmed',
        $result['ok'] === true && $result['command_confirmed'] === true
        && $result['uuid_payment'] === $receipt['uuid_payment']
        && $result['mutation_performed'] === !$reused && $result['recovery_required'] === false);
}
foreach ([false, true] as $reused) {
    $ack = array_replace($receipt, [
        'idempotency_reused' => $reused,
        'command_confirmed' => true,
        'recovery_required' => false,
        'mutation_performed' => !$reused,
    ]);
    $result = SifPaymentCommandResult::execute(static fn (): array => $ack);
    $check('consistent optional SIF verdict flags remain accepted: reused=' . ($reused ? 'yes' : 'no'),
        $result['ok'] === true && $result['command_confirmed'] === true
        && $result['mutation_performed'] === !$reused && $result['recovery_required'] === false);
}
foreach ([false, true] as $reused) {
    $invalid = array_replace($receipt, [
        'idempotency_reused' => $reused,
        'mutation_performed' => $reused,
    ]);
    $result = SifPaymentCommandResult::execute(static fn (): array => $invalid);
    $check('inconsistent mutation status remains uncertain: reused=' . ($reused ? 'yes' : 'no'),
        $result['ok'] === false && $result['command_confirmed'] === false
        && $result['mutation_performed'] === null && $result['recovery_required'] === true);
}

foreach (['throw', 'null', 'untrusted', 'valid'] as $mode) {
    $commands = 0;
    $result = SifPaymentCommandResult::execute(
        static function () use ($receipt, &$commands): array { ++$commands; return $receipt; },
        static function () use ($mode): mixed {
            if ($mode === 'throw') { throw new RuntimeException('secret read failure'); }
            return match ($mode) {
                'null' => null, 'untrusted' => ['read_integrity' => false],
                default => ['read_integrity' => true, 'financial' => ['outstanding' => '0.00']],
            };
        }
    );
    $check('post-COMMIT refresh ' . $mode . ' preserves receipt and never repeats command',
        $commands === 1 && $result['ok'] === true && $result['uuid_payment'] === $receipt['uuid_payment']
        && $result['mutation_performed'] === true && $result['recovery_required'] === false
        && $result['workspace_refresh_required'] === ($mode !== 'valid')
        && ($mode === 'valid' || $result['workspace'] === null));
}
echo "UC002 command result: $passed passed, 0 failed\n";
