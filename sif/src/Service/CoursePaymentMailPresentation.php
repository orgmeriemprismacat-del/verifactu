<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Private, read-only mail presentation. The payment itself and every fiscal
 * field are immutable in the SIF outbox; campus status and a continuation URL
 * are resolved transiently for each SMTP preparation from trusted evidence.
 */
final class CoursePaymentMailPresentation
{
    public function __construct(private ?CoursePaymentContinuationLink $links = null)
    {
        $this->links ??= new CoursePaymentContinuationLink();
    }

    /** @return array<string,mixed> */
    public function enrich(
        \PDO $sif,
        \PDO $web,
        array $payload,
        string $environment,
        ?string $verifiedRecipientHash = null
    ): array {
        $date = $payload['payment_datetime'] ?? null;
        $hours = $payload['mail_course_hours'] ?? null;

        $daysOpen = null;
        if (is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $date)
            && (is_string($hours) || is_int($hours))
            && preg_match('/^[0-9]{1,3}$/D', (string) $hours)
        ) {
            // Historical WEB.params intervals reflect the original
            // dies-inscriu-cursos rule that applied when Redsys accepted
            // this receipt. A row missing today must not be invented.
            $daysOpen = self::historicOpenDays($web, (string) $hours, $date);
        }
        $payload['campus_context'] = CourseCampusMailPolicy::classify($payload, $daysOpen);

        // Never preserve a bearer URL from an older outbox payload.
        unset($payload['payment_continue_url']);
        $url = $this->links->issue($sif, $web, $payload, $environment, $verifiedRecipientHash);
        if ($url !== null) {
            $payload['payment_continue_url'] = $url;
        }
        return $payload;
    }

    /**
     * Legacy WEB may be temporarily unavailable in PRE/PROD. The bank
     * receipt/PDF should still be delivered using conservative campus text
     * and with NO bearer link; a missing optional WEB policy is not an
     * authorization to invent the course's registration window.
     */
    public static function withoutWeb(array $payload): array
    {
        $payload['campus_context'] = CourseCampusMailPolicy::classify($payload, null);
        unset($payload['payment_continue_url']);
        return $payload;
    }

    /** Null means the original enrollment-open window could not be proved. */
    public static function historicOpenDays(\PDO $web, string $hours, string $paidAt): ?int
    {
        if (preg_match('/^[0-9]{1,3}$/D', $hours) !== 1
            || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $paidAt) !== 1) {
            return null;
        }
        try {
            $stmt = $web->prepare(
                'SELECT VALOR FROM params
                 WHERE TIPUS = ? AND DATAI <= ?
                   AND (DATAF IS NULL OR DATAF >= ?)
                   AND VALOR LIKE ?
                 LIMIT 10'
            );
            if (!$stmt instanceof \PDOStatement
                || $stmt->execute(['dies-inscriu-cursos', $paidAt, $paidAt, $hours . '|%']) !== true) {
                return null;
            }
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($rows) || !in_array($stmt->errorCode(),
                [null, '00000', '02000'], true)) {
                return null;
            }
            $values = [];
            foreach ($rows as $row) {
                $raw = $row['VALOR'] ?? null;
                if (!is_string($raw)
                    || preg_match('/^([0-9]{1,3})\|([0-9]{1,3})$/D', $raw, $m) !== 1) {
                    return null;
                }
                if ($m[1] !== $hours || (int) $m[2] > 365) {
                    return null;
                }
                $values[] = (int) $m[2];
            }
            // Ambiguous overlapping policies do not authorize a promise
            // about when the learner's campus access becomes active.
            return count($values) === 1 ? $values[0] : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
