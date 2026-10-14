<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\StrictMoneyCents;
use Prisma\Sif\Exception\SifException;

final class DebtClaimPolicy
{
    public function __construct(
        private string $version = 'UC012-2026-10-V1',
        private int $defaulterRepeatDays = 30
    ) {
        $this->version = trim($this->version);
        if ($this->version === '' || strlen($this->version) > 40) {
            throw new \InvalidArgumentException(
                'Invalid debt claim policy version'
            );
        }
        $this->defaulterRepeatDays = max(
            1,
            min(365, $this->defaulterRepeatDays)
        );
    }

    public function version(): string
    {
        return $this->version;
    }

    /**
     * Mirrors the legacy eligibility windows observed in Intranet.php:
     * FIRST      -> DATEDIFF(CURRENT_DATE, DATAI) > 6 and
     *               DATEDIFF(CURRENT_DATE, DATA_INSC) > 3.
     * COURSE_END -> -3 <= DATEDIFF(CURRENT_DATE, DATAF) <= 7.
     * FINAL      -> DATEDIFF(CURRENT_DATE, DATAF) > 7.
     * DEFAULTER  -> at least N days since the latest claim.
     *
     * The dates are supplied by a trusted server adapter, never by browser
     * controls. Extension policy remains an independent veto.
     */
    public function evaluate(
        string $stage,
        ?\DateTimeImmutable $lastNoticeAt,
        bool $extensionActive,
        \DateTimeImmutable $now,
        array $context = []
    ): array {
        $stage = strtoupper(trim($stage));
        if (!in_array(
            $stage,
            ['FIRST', 'COURSE_END', 'FINAL', 'DEFAULTER'],
            true
        )) {
            throw SifException::validation(
                'Invalid debt claim stage'
            );
        }

        $tz = new \DateTimeZone('Europe/Madrid');
        $now = $now->setTimezone($tz);

        if ($extensionActive) {
            return $this->decision(
                false,
                'EXTENSION_ACTIVE',
                null
            );
        }

        // Unknown debt must never authorize a notice. This is not an invoice
        // requirement: a trusted snapshot may describe uninvoiced debt too.
        if (!array_key_exists('pending_amount', $context)
            || $context['pending_amount'] === null
        ) {
            return $this->decision(
                false,
                'POLICY_CONTEXT_MISSING',
                null
            );
        }

        $pendingCents = $this->moneyCents(
            $context['pending_amount'],
            'pending amount'
        );
        if ($pendingCents <= 0) {
            return $this->decision(
                false,
                'NO_OUTSTANDING_DEBT',
                null
            );
        }

        if (in_array(
            $stage,
            ['FIRST', 'COURSE_END', 'FINAL'],
            true
        )) {
            $state = strtoupper(trim((string) (
                $context['enrollment_state'] ?? ''
            )));
            if ($state === '') {
                return $this->decision(
                    false,
                    'POLICY_CONTEXT_MISSING',
                    null
                );
            }
            if ($state !== '1') {
                return $this->decision(
                    false,
                    'ENROLLMENT_NOT_ACTIVE',
                    null
                );
            }
        }

        if ($stage === 'FIRST') {
            $paidAmount = $context['paid_amount'] ?? null;
            $hasPreviousClaim = $context['has_previous_claim'] ?? null;
            if ($paidAmount === null || !is_bool($hasPreviousClaim)) {
                return $this->decision(
                    false,
                    'POLICY_CONTEXT_MISSING',
                    null
                );
            }
            if ($this->moneyCents($paidAmount, 'paid amount') !== 0) {
                return $this->decision(
                    false,
                    'FIRST_REQUIRES_ZERO_PAYMENT',
                    null
                );
            }
            if ($hasPreviousClaim) {
                return $this->decision(
                    false,
                    'FIRST_ALREADY_CLAIMED',
                    null
                );
            }

            $courseStart = $this->contextDate(
                $context['course_start_at'] ?? null,
                'course start'
            );
            $enrollmentAt = $this->contextDate(
                $context['enrollment_at'] ?? null,
                'enrollment date'
            );
            if ($courseStart === null || $enrollmentAt === null) {
                return $this->decision(
                    false,
                    'POLICY_CONTEXT_MISSING',
                    null
                );
            }

            $next = $this->maxDate(
                $this->dateOnly($courseStart, $tz)->modify('+7 days'),
                $this->dateOnly($enrollmentAt, $tz)->modify('+4 days')
            );
            $today = $this->dateOnly($now, $tz);

            return $this->decision(
                $today >= $next,
                $today >= $next
                    ? 'FIRST_WINDOW_REACHED'
                    : 'FIRST_WINDOW_NOT_REACHED',
                $next
            );
        }

        if ($stage === 'COURSE_END') {
            $courseEndClaimed = $context['course_end_claimed'] ?? null;
            if (!is_bool($courseEndClaimed)) {
                return $this->decision(
                    false,
                    'POLICY_CONTEXT_MISSING',
                    null
                );
            }
            if ($courseEndClaimed) {
                return $this->decision(
                    false,
                    'COURSE_END_ALREADY_CLAIMED',
                    null
                );
            }

            $courseEnd = $this->contextDate(
                $context['course_end_at'] ?? null,
                'course end'
            );
            if ($courseEnd === null) {
                return $this->decision(
                    false,
                    'POLICY_CONTEXT_MISSING',
                    null
                );
            }

            $endDate = $this->dateOnly($courseEnd, $tz);
            $windowStart = $endDate->modify('-3 days');
            $windowEnd = $endDate->modify('+7 days');
            $today = $this->dateOnly($now, $tz);

            if ($today < $windowStart) {
                return $this->decision(
                    false,
                    'COURSE_END_WINDOW_NOT_OPEN',
                    $windowStart
                );
            }
            if ($today > $windowEnd) {
                return $this->decision(
                    false,
                    'COURSE_END_WINDOW_EXPIRED',
                    null
                );
            }

            return $this->decision(
                true,
                'COURSE_END_WINDOW_OPEN',
                null
            );
        }

        if ($stage === 'FINAL') {
            $courseEnd = $this->contextDate(
                $context['course_end_at'] ?? null,
                'course end'
            );
            if ($courseEnd === null) {
                return $this->decision(
                    false,
                    'POLICY_CONTEXT_MISSING',
                    null
                );
            }

            $next = $this->dateOnly(
                $courseEnd,
                $tz
            )->modify('+8 days');
            $today = $this->dateOnly($now, $tz);

            return $this->decision(
                $today >= $next,
                $today >= $next
                    ? 'FINAL_WINDOW_REACHED'
                    : 'FINAL_WINDOW_NOT_REACHED',
                $next
            );
        }

        $state = strtoupper(trim((string) (
            $context['enrollment_state'] ?? ''
        )));
        if ($state === '') {
            return $this->decision(
                false,
                'POLICY_CONTEXT_MISSING',
                null
            );
        }
        if ($state !== 'M') {
            return $this->decision(
                false,
                'DEFAULTER_STATE_REQUIRED',
                null
            );
        }

        $reasonCode = strtoupper(trim((string) (
            $context['reason_code'] ?? ''
        )));
        $payerType = strtoupper(trim((string) (
            $context['payer_type'] ?? ''
        )));
        $certificatePresent = $context['certificate_present'] ?? null;

        if ($reasonCode === 'DEFAULTER_ENTITY'
            && $payerType !== 'ENTITY'
        ) {
            return $this->decision(
                false,
                'DEFAULTER_ENTITY_REQUIRED',
                null
            );
        }

        if (in_array(
            $reasonCode,
            ['DEFAULTER_STUDENT_NO_CERT', 'DEFAULTER_STUDENT_CERT'],
            true
        )) {
            if ($payerType === '' || $payerType === 'ENTITY'
                || !is_bool($certificatePresent)
            ) {
                return $this->decision(
                    false,
                    'POLICY_CONTEXT_MISSING',
                    null
                );
            }

            if ($reasonCode === 'DEFAULTER_STUDENT_NO_CERT'
                && $certificatePresent
            ) {
                return $this->decision(
                    false,
                    'DEFAULTER_NO_CERT_REQUIRED',
                    null
                );
            }

            if ($reasonCode === 'DEFAULTER_STUDENT_CERT'
                && !$certificatePresent
            ) {
                return $this->decision(
                    false,
                    'DEFAULTER_CERT_REQUIRED',
                    null
                );
            }
        }

        if ($lastNoticeAt === null) {
            return $this->decision(
                false,
                'PREVIOUS_NOTICE_REQUIRED',
                null
            );
        }

        $lastNoticeAt = $lastNoticeAt->setTimezone($tz);
        $next = $lastNoticeAt->modify(
            '+' . $this->defaulterRepeatDays . ' days'
        );

        return $this->decision(
            $now >= $next,
            $now >= $next
                ? 'REPEAT_WINDOW_REACHED'
                : 'REPEAT_WINDOW_NOT_REACHED',
            $next
        );
    }

    private function decision(
        bool $allowed,
        string $reason,
        ?\DateTimeImmutable $nextActionAt
    ): array {
        return [
            'allowed' => $allowed,
            'reason' => $reason,
            'policy_version' => $this->version,
            'next_action_at' => $nextActionAt?->format(
                'Y-m-d H:i:s.u'
            ),
        ];
    }

    private function moneyCents(
        mixed $value,
        string $label
    ): int {
        // Do not coerce booleans, binary floats or objects into money. Reuse
        // the bounded, exact parser already used by ClaimPaymentBalanceGuard.
        if (!is_string($value) && !is_int($value)) {
            throw SifException::validation(
                'Invalid debt claim ' . $label
            );
        }

        try {
            return StrictMoneyCents::parse((string) $value);
        } catch (SifException) {
            throw SifException::validation(
                'Invalid debt claim ' . $label
            );
        }
    }

    private function contextDate(
        mixed $value,
        string $label
    ): ?\DateTimeImmutable {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof \DateTimeImmutable) {
            return $value;
        }
        if ($value instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($value);
        }

        try {
            return new \DateTimeImmutable(
                trim((string) $value),
                new \DateTimeZone('Europe/Madrid')
            );
        } catch (\Throwable) {
            throw SifException::validation(
                'Invalid debt claim ' . $label
            );
        }
    }

    private function dateOnly(
        \DateTimeImmutable $value,
        \DateTimeZone $tz
    ): \DateTimeImmutable {
        return new \DateTimeImmutable(
            $value->setTimezone($tz)->format('Y-m-d') . ' 00:00:00',
            $tz
        );
    }

    private function maxDate(
        \DateTimeImmutable $a,
        \DateTimeImmutable $b
    ): \DateTimeImmutable {
        return $a >= $b ? $a : $b;
    }
}
