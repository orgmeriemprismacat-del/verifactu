<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Pure, receipt-time campus wording decision for an ordinary course.
 *
 * Mirrors the old realitzaPagamentAutomatic.php conditionals, but avoids
 * predicting future access when the course already started/finished. The
 * optional enrollment window is the WEB.params policy active at the
 * actual signed bank-payment time, not the time the mail cron happens to run.
 */
final class CourseCampusMailPolicy
{
    /**
     * @return array{state:string,enrollment_state:string}
     */
    public static function classify(array $payload, ?int $registrationDays): array
    {
        $academic = $payload['mail_details'] ?? null;
        $start = is_array($academic) ? ($academic['start_date'] ?? null) : null;
        $end = is_array($academic) ? ($academic['end_date'] ?? null) : null;
        $paid = $payload['payment_datetime'] ?? null;
        $inscription = $payload['mail_enrollment_state'] ?? '';
        $inscription = is_string($inscription) && in_array($inscription, ['0', '1', 'M'], true)
            ? $inscription : '';

        if (!is_string($start) || !is_string($end) || !is_string($paid)
            || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $start) !== 1
            || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $end) !== 1
            || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $paid) !== 1
        ) {
            return ['state' => 'UNKNOWN', 'enrollment_state' => $inscription];
        }
        $date = substr($paid, 0, 10);
        $tz = new \DateTimeZone('Europe/Madrid');
        $begin = \DateTimeImmutable::createFromFormat('!Y-m-d', $start, $tz);
        $finish = \DateTimeImmutable::createFromFormat('!Y-m-d', $end, $tz);
        $paidDay = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, $tz);
        if (!$begin || !$finish || !$paidDay
            || $begin->format('Y-m-d') !== $start
            || $finish->format('Y-m-d') !== $end
            || $paidDay->format('Y-m-d') !== $date
            || $begin > $finish) {
            return ['state' => 'UNKNOWN', 'enrollment_state' => $inscription];
        }

        if ($paidDay < $begin) {
            $state = 'BEFORE_START';
        } elseif ($paidDay > $finish) {
            $state = 'FINISHED';
        } elseif ($registrationDays === null || $registrationDays < 0
            || $registrationDays > 365) {
            $state = 'STARTED_WINDOW_UNKNOWN';
        } else {
            $daysSinceStart = (int) $begin->diff($paidDay)->format('%r%a');
            // The original conditional is $diffInici > 0 - $diesOberts:
            // at start date daysSinceStart = 0; at day N, open iff N < days.
            $state = $daysSinceStart < $registrationDays
                ? 'STARTED_OPEN' : 'STARTED_CLOSED';
        }

        return ['state' => $state, 'enrollment_state' => $inscription];
    }
}
