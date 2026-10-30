<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/CourseCheckoutToken.php';
require_once dirname(__DIR__) . '/app/CourseCheckoutPostGuard.php';

$oldSecret = getenv('UC014_COURSE_CHECKOUT_HMAC_SECRET');
putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET=local-test-only-uc014-token-secret-strong-enough');
$passed = 0;

function checkGuard(string $name, callable $check): void
{
    global $passed;
    $check();
    $passed++;
    echo "PASS {$name}\n";
}
function guardReject(callable $check): void
{
    try {
        $check();
    } catch (RuntimeException $e) {
        return;
    }
    throw new RuntimeException('Unsafe checkout was accepted');
}
function rejectBeforeDatabase(string $method, array $post): void
{
    $called = false;
    guardReject(static function () use ($method, $post, &$called): void {
        CourseCheckoutPostGuard::authorize($method, $post, static function () use (&$called): array {
            $called = true;
            return approvedFor();
        });
    });
    if ($called) {
        throw new RuntimeException('Database gate was called before rejecting invalid input');
    }
}
function formFor(string $token): array
{
    return ['checkout_token' => $token, 'idPag' => '777', 'importPagare' => '70.00'];
}
function approvedFor(): array
{
    return ['idpag' => '777', 'enrollment_id' => 88, 'payment_amount' => '70.00'];
}

try {
    $token = CourseCheckoutToken::issue(777, 88);
    checkGuard('valid post returns ONLY authorized DB result', static function () use ($token): void {
        $calls = 0;
        $approved = CourseCheckoutPostGuard::authorize('POST', formFor($token), static function () use (&$calls): array {
            $calls++;
            return approvedFor();
        });
        if ($calls !== 1 || $approved !== approvedFor()) {
            throw new RuntimeException('Approved result or call count incorrect');
        }
    });
    checkGuard('GET and PUT rejected before DB', static function () use ($token): void {
        foreach (['GET', 'PUT', 'post'] as $method) {
            rejectBeforeDatabase($method, formFor($token));
        }
    });
    checkGuard('missing and array token rejected before DB', static function (): void {
        foreach ([[], ['checkout_token' => []]] as $post) {
            rejectBeforeDatabase('POST', $post);
        }
    });
    checkGuard('tampered ID, aliases and overflow rejected before DB', static function () use ($token): void {
        foreach (['778', '0777', '777 ', '99999999999999999999999999', [], -777] as $invalidId) {
            $post = formFor($token);
            $post['idPag'] = $invalidId;
            rejectBeforeDatabase('POST', $post);
        }
    });
    checkGuard('tampered token rejected before DB', static function () use ($token): void {
        $post = formFor($token);
        $parts = explode('.', $token);
        $parts[2] = '89';
        $post['checkout_token'] = implode('.', $parts);
        rejectBeforeDatabase('POST', $post);
    });
    checkGuard('DB idpag mismatch rejected', static function () use ($token): void {
        guardReject(static fn () => CourseCheckoutPostGuard::authorize('POST', formFor($token), static fn (): array =>
            array_replace(approvedFor(), ['idpag' => '778'])));
    });
    checkGuard('DB enrollment mismatch rejected', static function () use ($token): void {
        guardReject(static fn () => CourseCheckoutPostGuard::authorize('POST', formFor($token), static fn (): array =>
            array_replace(approvedFor(), ['enrollment_id' => 89])));
    });
    checkGuard('DB amount missing, zero, array and malformed rejected', static function () use ($token): void {
        foreach ([null, '0.00', '1e3', [], '5.0', '999999999999.00'] as $amount) {
            guardReject(static fn () => CourseCheckoutPostGuard::authorize('POST', formFor($token), static fn (): array =>
                array_replace(approvedFor(), ['payment_amount' => $amount])));
        }
    });
    checkGuard('real UC-111 gate pure policy output accepted', static function () use ($token): void {
        require_once dirname(__DIR__, 2) . '/codi-drive/pay-prisma-cat-canvis-verifactu/inc/JasomNovicePaymentGate.php';
        $post = formFor($token);
        $authorized = CourseCheckoutPostGuard::authorize('POST', $post, static fn (array $input): array =>
            JasomNovicePaymentGate::authorizeEnrollment([
                'enrollment_id' => 88, 'course_code' => 'CURS', 'course_title' => 'Curs verificat',
                'course_price' => '120.00', 'already_paid' => '50.00',
                'fractional' => 1, 'discount_type' => 0, 'discount_status' => 1,
                'novice_row_present' => false,
            ], $input));
        if ($authorized['payment_amount'] !== '70.00' || $authorized['enrollment_id'] !== 88) {
            throw new RuntimeException('UC-111 gate result mismatch');
        }
    });
    echo "TOTAL {$passed}/9 PASS\n";
} finally {
    if ($oldSecret === false) {
        putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET');
    } else {
        putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET=' . $oldSecret);
    }
}
