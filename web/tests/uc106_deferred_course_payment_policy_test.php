<?php

declare(strict_types=1);

/**
 * UC-106: payment may be initiated later for the original unpaid enrollment.
 * No WEB/SIF/MySQL, SMTP, bank or fiscal side effects are invoked. The
 * production pure authorization policy is the only dependency.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/inc/JasomNovicePaymentGate.php';

function uc106Enrollment(array $overrides = []): array
{
    return array_replace([
        'enrollment_id' => 710,
        'course_code' => 'ABC',
        'course_title' => 'Curs de prova',
        'course_price' => '120.00',
        'already_paid' => '0.00',
        'fractional' => 0,
        'discount_type' => 0,
        'discount_status' => 1,
        'novice_row_present' => false,
        'novice_decision' => null,
        // No policy may infer academic expiry from the historical date.
        'enrolled_at' => '2018-01-01 09:00:00',
    ], $overrides);
}

function uc106PaymentRequest(array $overrides = []): array
{
    return array_replace([
        'idPag' => '700',
        'codiCurs' => 'ABC',
        'importPagare' => '120.00',
    ], $overrides);
}

function uc106MustReject(callable $callback, string $reason): void
{
    try {
        $callback();
    } catch (RuntimeException $error) {
        if (in_array($error->getMessage(), ['PAYMENT_NOT_AVAILABLE', 'NOVICE_REVIEW_PENDING'], true)) {
            return;
        }
        throw new RuntimeException($reason . ': unexpected error ' . $error->getMessage());
    }
    throw new RuntimeException($reason . ': must reject invalid checkout');
}

$tests = [
    'unpaid_years_old_keeps_original_enrollment' => static function (): void {
        $result = JasomNovicePaymentGate::authorizeEnrollment(uc106Enrollment(), uc106PaymentRequest());
        if ($result['idpag'] !== '700' || $result['enrollment_id'] !== 710
            || $result['payment_amount'] !== '120.00' || $result['already_paid_amount'] !== '0.00'
            || $result['total_amount'] !== '120.00') {
            throw new RuntimeException('Original unpaid enrollment was not preserved');
        }
        if (array_key_exists('expires_at', $result)
            || array_key_exists('uuid_capacity_reservation', $result)
            || array_key_exists('uuid_factura', $result)) {
            throw new RuntimeException('A read-only checkout inferred academic expiry, a seat or a fiscal document');
        }
    },
    'repeat_preview_keeps_same_enrollment_and_data' => static function (): void {
        $source = uc106Enrollment();
        $post = uc106PaymentRequest();
        $first = JasomNovicePaymentGate::authorizeEnrollment($source, $post);
        $second = JasomNovicePaymentGate::authorizeEnrollment($source, $post);
        if ($first !== $second || $source['enrollment_id'] !== 710 || $source['already_paid'] !== '0.00') {
            throw new RuntimeException('Repeated authorization mutated the original enrollment');
        }
    },
    'unapproved_partial_charge_rejected' => static function (): void {
        uc106MustReject(
            static fn (): array => JasomNovicePaymentGate::authorizeEnrollment(uc106Enrollment(), uc106PaymentRequest(['importPagare' => '50.00'])),
            'Non-fractional partial payment'
        );
    },
    'authorized_fractional_charge_uses_current_debt' => static function (): void {
        $result = JasomNovicePaymentGate::authorizeEnrollment(
            uc106Enrollment(['fractional' => 1, 'already_paid' => '20.00']),
            uc106PaymentRequest(['importPagare' => '50.00'])
        );
        if ($result['enrollment_id'] !== 710 || $result['payment_amount'] !== '50.00'
            || $result['already_paid_amount'] !== '20.00' || $result['fractional'] !== true) {
            throw new RuntimeException('Fractional checkout lost its enrollment identity or debt');
        }
    },
    'fully_paid_cannot_generate_another_payment' => static function (): void {
        uc106MustReject(
            static fn (): array => JasomNovicePaymentGate::authorizeEnrollment(uc106Enrollment(['already_paid' => '120.00']), uc106PaymentRequest()),
            'Fully paid course'
        );
    },
    'wrong_course_and_noncanonical_idpag_rejected' => static function (): void {
        uc106MustReject(
            static fn (): array => JasomNovicePaymentGate::authorizeEnrollment(uc106Enrollment(), uc106PaymentRequest(['codiCurs' => 'DIFFERENT'])),
            'Different course'
        );
        uc106MustReject(
            static fn (): array => JasomNovicePaymentGate::authorizeEnrollment(uc106Enrollment(), uc106PaymentRequest(['idPag' => '7e2'])),
            'Scientific-notation IDPAG'
        );
    },
    'pending_novice_validation_not_bypassed_by_later_payment' => static function (): void {
        uc106MustReject(
            static fn (): array => JasomNovicePaymentGate::authorizeEnrollment(
                uc106Enrollment(['course_code' => 'JASOM', 'novice_row_present' => true, 'novice_decision' => 0]),
                uc106PaymentRequest(['codiCurs' => 'JASOM'])
            ),
            'Unvalidated novice enrollment'
        );
    },
    'unvalidated_prisma_student_discount_not_bypassed' => static function (): void {
        uc106MustReject(
            static fn (): array => JasomNovicePaymentGate::authorizeEnrollment(
                uc106Enrollment(['discount_type' => 1, 'discount_status' => 0]),
                uc106PaymentRequest()
            ),
            'Unvalidated student discount'
        );
    },
];

$passed = 0;
$failed = 0;
foreach ($tests as $label => $callback) {
    try {
        $callback();
        echo '[PASS] ' . $label . PHP_EOL;
        ++$passed;
    } catch (Throwable $error) {
        echo '[FAIL] ' . $label . ': ' . $error->getMessage() . PHP_EOL;
        ++$failed;
    }
}
echo $passed . ' passed, ' . $failed . ' failed' . PHP_EOL;
exit($failed === 0 ? 0 : 1);
