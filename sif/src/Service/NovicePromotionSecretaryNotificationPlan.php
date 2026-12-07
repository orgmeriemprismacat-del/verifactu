<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Pure notification-intent builder for a COMMITTED secretary decision.
 * This class does NOT verify authorization or persistence: callers must
 * re-read and lock SIF/legacy state before calling it. No SMTP is sent here.
 */
final class NovicePromotionSecretaryNotificationPlan
{
    public function build(
        string $uuidOperation,
        int $enrollmentId,
        string $decision,
        string $studentEmail,
        string $secretaryEmail,
        string $courseCode = 'JASOM'
    ): array {
        $uuidOperation = strtolower(trim($uuidOperation));
        $decision = strtoupper(trim($decision));
        $courseCode = NoviceSecretaryOperationPolicy::course($courseCode);
        if (!preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuidOperation)
            || $enrollmentId < 1
            || !in_array($decision, ['VALIDATED', 'REJECTED'], true)
        ) {
            throw new \InvalidArgumentException('Invalid committed JASOM decision context.');
        }

        $studentEmail = $this->normalizeEmail($studentEmail);
        $secretaryEmail = $this->normalizeEmail($secretaryEmail);
        $correlationId = 'NOVICE|DECISION|' . $uuidOperation;
        $messages = [];

        foreach ([
            ['ALUMNE', $studentEmail, NoviceSecretaryOperationPolicy::recipientResolution($courseCode, 'ALUMNE')],
            ['SECRETARIA', $secretaryEmail, 'CONFIGURED_SECRETARY_EMAIL_HASH'],
        ] as [$recipientType, $email, $resolution]) {
            $template = 'NOVICE_DECISION_' . $decision . '_' . $recipientType;
            $messages[] = [
                'idempotency_key' => 'NOTIFY|UC111|DECISION|' . $uuidOperation . '|' . $recipientType,
                'template_code' => $template,
                'template_version' => 'v1',
                'recipient_type' => $recipientType,
                'recipient_hash' => hash('sha256', $email),
                'correlation_id' => $correlationId,
                'payload' => [
                    'source_type' => 'CURS',
                    'course_code' => $courseCode,
                    'inscription_id' => $enrollmentId,
                    'decision' => $decision,
                    'recipient_resolution' => $resolution,
                    'contains_secret_or_code' => false,
                ],
            ];
        }

        return $messages;
    }

    private function normalizeEmail(string $email): string
    {
        $email = strtolower(trim($email));
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new \InvalidArgumentException('A verified server-side notification recipient is required.');
        }

        return $email;
    }
}
