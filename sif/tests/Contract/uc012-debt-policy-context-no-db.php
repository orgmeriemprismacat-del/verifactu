<?php

declare(strict_types=1);

// Offline only: no DB, HTTP, email, fiscal write or flag activation.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

// Executes the production policy through the canonical autoloader.
require_once dirname(__DIR__, 2) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\DebtClaimPolicy;

$policy = new DebtClaimPolicy();
$tz = new DateTimeZone('Europe/Madrid');
$now = new DateTimeImmutable('2026-10-14 09:00:00', $tz);
$last = new DateTimeImmutable('2026-09-01 09:00:00', $tz);
$contexts = [
    'FIRST' => [
        'pending_amount' => '25.00', 'paid_amount' => '0.00',
        'enrollment_state' => '1', 'has_previous_claim' => false,
        'course_start_at' => '2026-10-01', 'enrollment_at' => '2026-10-02',
    ],
    'COURSE_END' => [
        'pending_amount' => '25.00', 'enrollment_state' => '1',
        'course_end_at' => '2026-10-14', 'course_end_claimed' => false,
    ],
    'FINAL' => [
        'pending_amount' => '25.00', 'enrollment_state' => '1',
        'course_end_at' => '2026-10-01',
    ],
    'DEFAULTER' => [
        'pending_amount' => '25.00', 'enrollment_state' => 'M',
        'reason_code' => 'DEFAULTER_REPEAT',
    ],
];
$passed = 0;
$failed = 0;
$check = static function (string $name, callable $test) use (&$passed, &$failed): void {
    try {
        if ($test() !== true) {
            throw new RuntimeException('unexpected policy result');
        }
        ++$passed;
        echo 'PASS ' . $name . PHP_EOL;
    } catch (Throwable $exception) {
        ++$failed;
        echo 'FAIL ' . $name . ': ' . get_class($exception) . ' ' . $exception->getMessage() . PHP_EOL;
    }
};
$denies = static fn (array $result, string $reason): bool =>
    $result['allowed'] === false && $result['reason'] === $reason
    && $result['next_action_at'] === null;
$invalid = static function (callable $operation): bool {
    try {
        $operation();
    } catch (SifException $exception) {
        return $exception->getCode() === 422;
    }
    return false;
};

foreach ($contexts as $stage => $base) {
    // No UUID_FACTURA is required: outstanding debt can precede fiscal coverage.
    $check($stage . ' allows known positive debt without invoice', static fn (): bool =>
        $policy->evaluate($stage, $last, false, $now, $base)['allowed'] === true);

    $missing = $base;
    unset($missing['pending_amount']);
    $check($stage . ' denies absent debt', static fn (): bool =>
        $denies($policy->evaluate($stage, $last, false, $now, $missing), 'POLICY_CONTEXT_MISSING'));
    $check($stage . ' denies null debt', static fn (): bool =>
        $denies($policy->evaluate($stage, $last, false, $now, array_replace($base, ['pending_amount' => null])), 'POLICY_CONTEXT_MISSING'));

    foreach (['0', '0.00', '-0.00', '-0.01'] as $amount) {
        $check($stage . ' denies nonpositive ' . $amount, static fn (): bool =>
            $denies($policy->evaluate($stage, $last, false, $now, array_replace($base, ['pending_amount' => $amount])), 'NO_OUTSTANDING_DEBT'));
    }
    foreach (['0.01', '25,50', 25, '999999999999999.99'] as $amount) {
        $check($stage . ' preserves exact positive ' . (string) $amount, static fn (): bool =>
            $policy->evaluate($stage, $last, false, $now, array_replace($base, ['pending_amount' => $amount]))['allowed'] === true);
    }
    foreach (['', '1e2', '0.001', '1000000000000000', '99999999999999999999999999', true, false, 25.5, [], new stdClass()] as $index => $amount) {
        $check($stage . ' rejects malformed money #' . $index, static fn (): bool =>
            $invalid(static fn (): array => $policy->evaluate($stage, $last, false, $now, array_replace($base, ['pending_amount' => $amount]))));
    }
    $check($stage . ' extension remains first veto', static fn (): bool =>
        $denies($policy->evaluate($stage, $last, true, $now, []), 'EXTENSION_ACTIVE'));
}

foreach ([false, true, 0.0, [], new stdClass(), '99999999999999999999999999'] as $index => $amount) {
    $check('FIRST rejects malformed paid amount #' . $index, static fn (): bool =>
        $invalid(static fn (): array => $policy->evaluate('FIRST', $last, false, $now, array_replace($contexts['FIRST'], ['paid_amount' => $amount]))));
}
$check('FIRST retains partial-payment exclusion', static fn (): bool =>
    $denies($policy->evaluate('FIRST', $last, false, $now, array_replace($contexts['FIRST'], ['paid_amount' => '1.00'])), 'FIRST_REQUIRES_ZERO_PAYMENT'));
$check('FINAL does not authorize inactive enrollment', static fn (): bool =>
    $denies($policy->evaluate('FINAL', $last, false, $now, array_replace($contexts['FINAL'], ['enrollment_state' => '0'])), 'ENROLLMENT_NOT_ACTIVE'));
$check('unknown stage rejected', static fn (): bool =>
    $invalid(static fn (): array => $policy->evaluate('UNKNOWN', $last, false, $now, $contexts['FINAL'])));

echo sprintf("UC-012 debt policy context: %d passed, %d failed\n", $passed, $failed);
exit($passed === 97 && $failed === 0 ? 0 : 1);
