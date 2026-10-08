<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

final class RedsysCallbackService
{
    public function __construct(
        private RedsysPaymentIntentRepository $intents,
        private RedsysNotificationRepository $notifications,
        private RedsysCallbackQueueRepository $queue,
        private IncidentRepository $incidents
    ) {
    }

    public function receiveCallback(\PDO $db, array $payload, bool $signatureValid = false): array
    {
        if (!$signatureValid) {
            throw SifException::validation('Invalid Redsys signature');
        }

        return $this->receiveAuthorizedCallback($db, $payload);
    }

    public function receiveAuthorizedCallback(\PDO $db, array $signedData): array
    {
        $payload = $this->validatePayload($signedData);
        $intent = null;
        $db->beginTransaction();

        try {
            $intent = $this->intents->findByDsOrder($db, $payload['ds_order'], true);
            if ($intent === null) {
                throw SifException::validation('Unknown Redsys payment intent');
            }

            $this->assertMatchesIntent($intent, $payload);
            $status = $this->statusForResponseCode($payload['response_code']);
            $existingNotification = $this->notifications->findByDsOrder(
                $db,
                $payload['ds_order'],
                true
            );
            $existingNotificationStatus = strtoupper(
                trim((string) ($existingNotification['STATUS'] ?? ''))
            );
            $lateAuthorizedCourse = $status === 'VALIDATED'
                && (string) ($intent['SOURCE_TYPE'] ?? '') === 'CURS'
                && $this->intentExpired($intent)
                && ($existingNotification === null || $existingNotificationStatus === 'REVIEW');

            $notificationStatus = $lateAuthorizedCourse ? 'REVIEW' : $status;
            $record = $this->notifications->recordReceived(
                $db,
                $payload['ds_order'],
                $intent['IDPAG'] === null ? null : (int) $intent['IDPAG'],
                $payload['amount'],
                $payload['response_code'],
                true,
                $signedData,
                $notificationStatus
            );

            $job = null;
            if ($lateAuthorizedCourse) {
                $this->intents->markReviewByDsOrder($db, $payload['ds_order']);
                $details = json_encode([
                    'ds_order' => $payload['ds_order'],
                    'uuid_intent' => (string) ($intent['UUID_INTENT'] ?? ''),
                    'source_type' => (string) ($intent['SOURCE_TYPE'] ?? ''),
                    'source_id' => (string) ($intent['SOURCE_ID'] ?? ''),
                    'message' => 'Authorized callback arrived for an expired Redsys course intent',
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

                $this->incidents->openDetailed($db, [
                    'source_type' => 'CURS',
                    'source_id' => (string) ($intent['SOURCE_ID'] ?? ''),
                    'type' => 'REDSYS_CALLBACK_LATE_AUTHORIZED',
                    'message' => $details === false
                        ? 'Authorized callback arrived for an expired Redsys course intent'
                        : $details,
                    'severity' => 'HIGH',
                    'correlation_id' => 'REDSYS_LATE_AUTHORIZED:' . $payload['ds_order'],
                    'idempotency_key' => 'INCIDENT|REDSYS_LATE_AUTHORIZED|ORDER:' . $payload['ds_order'],
                    'reason_code' => 'REDSYS_LATE_AUTHORIZED',
                ]);
            } elseif ($status === 'VALIDATED') {
                $job = $this->queue->enqueue(
                    $db,
                    (int) $record['notification_id'],
                    (string) $intent['UUID_INTENT']
                );
            }

            $db->commit();

            return [
                'ok' => true,
                'duplicate' => (bool) $record['duplicate'],
                'ds_order' => $record['ds_order'],
                'status' => $lateAuthorizedCourse ? 'REVIEW' : $record['status'],
                'queue_status' => $job['STATUS'] ?? null,
                'uuid_job' => $job['UUID_JOB'] ?? null,
            ];
        } catch (\Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }

            if ($exception instanceof SifException
                && in_array($exception->getCode(), [409, 422], true)
            ) {
                if (is_array($intent)
                    && (string) ($intent['SOURCE_TYPE'] ?? '') === 'CURS'
                ) {
                    $this->recordCourseCallbackReview(
                        $db,
                        $intent,
                        $payload['ds_order'],
                        $exception
                    );
                } elseif ($exception->getCode() === 409) {
                    $details = json_encode([
                        'ds_order' => $payload['ds_order'],
                        'message' => $exception->getMessage(),
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    $this->incidents->open(
                        $db,
                        null,
                        'REDSYS_CALLBACK',
                        $details === false ? $exception->getMessage() : $details
                    );
                }
            }

            throw $exception;
        }
    }

    private function recordCourseCallbackReview(
        \PDO $db,
        array $intent,
        string $dsOrder,
        SifException $exception
    ): void {
        $ownsTransaction = !$db->inTransaction();
        if ($ownsTransaction) {
            $db->beginTransaction();
        }

        try {
            $this->intents->markReviewByDsOrder($db, $dsOrder);

            $reasonCode = $exception->getCode() === 422
                ? 'REDSYS_CALLBACK_INTENT_MISMATCH'
                : 'REDSYS_CALLBACK_CONFLICT';
            $message = json_encode([
                'ds_order' => $dsOrder,
                'source_type' => 'CURS',
                'source_id' => (string) ($intent['SOURCE_ID'] ?? ''),
                'reason_code' => $reasonCode,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            $this->incidents->openDetailed($db, [
                'source_type' => 'CURS',
                'source_id' => (string) ($intent['SOURCE_ID'] ?? ''),
                'type' => 'REDSYS_CALLBACK_REVIEW',
                'message' => $message === false ? $reasonCode : $message,
                'severity' => 'HIGH',
                'correlation_id' => 'REDSYS_CALLBACK_REVIEW:' . $dsOrder,
                'idempotency_key' => 'INCIDENT|REDSYS_CALLBACK_REVIEW|ORDER:' . $dsOrder . '|REASON:' . $reasonCode,
                'reason_code' => $reasonCode,
            ]);

            if ($ownsTransaction) {
                $db->commit();
            }
        } catch (\Throwable $reviewFailure) {
            if ($ownsTransaction && $db->inTransaction()) {
                $db->rollBack();
            }

            throw $reviewFailure;
        }
    }

    private function validatePayload(array $payload): array
    {
        $decoded = $payload['redsys']['decoded'] ?? [];
        if (!array_key_exists('currency', $payload) && is_array($decoded)) {
            $currencyCode = $decoded['Ds_Currency'] ?? null;
            $payload['currency'] = $currencyCode === '978' ? 'EUR' : $currencyCode;
        }
        if (!array_key_exists('terminal', $payload) && is_array($decoded)) {
            $payload['terminal'] = $decoded['Ds_Terminal'] ?? null;
        }

        foreach (['ds_order', 'amount', 'response_code', 'currency', 'terminal'] as $field) {
            if (!array_key_exists($field, $payload) || $payload[$field] === '' || $payload[$field] === null) {
                throw SifException::validation("Missing Redsys field {$field}");
            }
        }

        $dsOrder = (string) $payload['ds_order'];
        if (strlen($dsOrder) > 40) {
            throw SifException::validation('Invalid Redsys DS_ORDER');
        }

        $amountCents = $this->decimalCents($payload['amount'], 'Invalid Redsys amount');

        $responseCode = trim((string) $payload['response_code']);
        if ($responseCode === '' || !ctype_digit($responseCode) || strlen($responseCode) > 4) {
            throw SifException::validation('Invalid Redsys response code');
        }

        return [
            'ds_order' => $dsOrder,
            'amount' => $this->amount($amountCents),
            'response_code' => $responseCode,
            'currency' => strtoupper(trim((string) $payload['currency'])),
            'terminal' => trim((string) $payload['terminal']),
        ];
    }

    private function assertMatchesIntent(array $intent, array $payload): void
    {
        $matches = $this->decimalCents($intent['EXPECTED_AMOUNT'], 'Invalid Redsys intent amount')
                === $this->decimalCents($payload['amount'], 'Invalid Redsys callback amount')
            && (string) $intent['CURRENCY'] === $payload['currency']
            && (string) $intent['TERMINAL'] === $payload['terminal'];

        if (!$matches) {
            throw SifException::validation('Redsys callback does not match payment intent');
        }
    }

    private function intentExpired(array $intent): bool
    {
        $raw = trim((string) ($intent['EXPIRES_AT'] ?? ''));
        if ($raw === '') {
            return false;
        }

        try {
            $expiresAt = new \DateTimeImmutable($raw, new \DateTimeZone('UTC'));
        } catch (\Throwable) {
            return true;
        }

        return $expiresAt <= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    private function decimalCents(mixed $value, string $message): int
    {
        $raw = trim(str_replace(',', '.', (string) $value));
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw)) {
            throw SifException::validation($message);
        }

        [$euros, $decimals] = array_pad(explode('.', $raw, 2), 2, '');

        return (int) $euros * 100 + (int) str_pad($decimals, 2, '0');
    }

    private function amount(int $cents): string
    {
        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function statusForResponseCode(string $responseCode): string
    {
        if (ctype_digit($responseCode) && (int) $responseCode >= 0 && (int) $responseCode <= 99) {
            return 'VALIDATED';
        }

        return 'ERROR';
    }
}
