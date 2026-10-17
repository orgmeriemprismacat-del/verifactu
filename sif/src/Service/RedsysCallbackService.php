<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\PaymentActionEventWriter;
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
        private IncidentRepository $incidents,
        private ?PaymentActionEventWriter $auditEvents = null,
        private ?string $auditEnvironment = null
    ) {
        $this->auditEvents ??= new PaymentActionEventRepository(new UuidGenerator());
        $this->auditEnvironment ??= (string) (getenv('SIF_ENV') ?: 'local');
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
        $context = (new PaymentAuditContextFactory())->build(
            ['env' => $this->auditEnvironment],
            ['request_id' => (new UuidGenerator())->generate(), 'actor_id' => 'REDSYS_CALLBACK', 'roles' => []],
            ['correlation_id' => 'REDSYS:' . hash('sha256', is_string($signedData['ds_order'] ?? null) ? $signedData['ds_order'] : '')],
            'REDSYS_CALLBACK', 'REDSYS_CALLBACK'
        );
        return (new PaymentActionGateway($db, new TransactionRunner($db), $this->auditEvents))->runService(
            $context, function (TransactionRunner $transactions) use ($db, $signedData): array {
                $payload = $this->validatePayload($signedData);
                try {
                    return $transactions->run(function (\PDO $db) use ($payload, $signedData): array {
                        $intent = $this->intents->findByDsOrder($db, $payload['ds_order'], true);
                        if ($intent === null) {
                            throw SifException::validation('Unknown Redsys payment intent');
                        }

                        $this->assertMatchesIntent($intent, $payload);
                        $status = $this->statusForResponseCode($payload['response_code']);
                        $existing = $this->notifications->findByDsOrder($db, $payload['ds_order'], true);
                        // Expiry and the intent's state govern the FIRST authorization.
                        // A pre-existing REVIEW/non-PENDING intent cannot become VALIDATED
                        // merely because it has not received a notification yet. Already
                        // validated notifications still preserve their settled replay.
                        $review = $status === 'VALIDATED'
                            && (($existing['STATUS'] ?? null) === 'REVIEW'
                                || ($existing === null && (
                                    strtoupper(trim((string) ($intent['STATUS'] ?? ''))) !== 'PENDING'
                                    || $this->intentExpired($intent)
                                )));
                        $record = $this->notifications->recordReceived(
                            $db,
                            $payload['ds_order'],
                            $intent['IDPAG'] === null ? null : (int) $intent['IDPAG'],
                            $payload['amount'],
                            $payload['response_code'],
                            true,
                            $signedData,
                            $review ? 'REVIEW' : $status
                        );

                        $job = null;
                        if ($review) {
                            $this->intents->markReviewByDsOrder($db, $payload['ds_order']);
                            $details = json_encode([
                                'ds_order' => $payload['ds_order'],
                                'uuid_intent' => (string) $intent['UUID_INTENT'],
                                'source_type' => (string) $intent['SOURCE_TYPE'],
                                'source_id' => (string) $intent['SOURCE_ID'],
                                'expires_at' => $intent['EXPIRES_AT'],
                                'message' => 'Authorized callback requires reconciliation for non-pending or expired intent',
                            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
                            $this->incidents->openDetailedWithJournal($db, [
                                'source_type' => (string) $intent['SOURCE_TYPE'],
                                'source_id' => (string) $intent['SOURCE_ID'],
                                'type' => 'REDSYS_CALLBACK_LATE_AUTHORIZED',
                                'message' => $details,
                                'severity' => 'HIGH',
                                'correlation_id' => 'REDSYS_LATE_AUTHORIZED:' . $payload['ds_order'],
                                'idempotency_key' => 'INCIDENT|REDSYS_LATE_AUTHORIZED|ORDER:' . $payload['ds_order'],
                                'reason_code' => 'REDSYS_LATE_AUTHORIZED',
                            ]);
                        } elseif ($record['duplicate']) {
                            // Read the existing job; do not recreate a missing job on replay.
                            $job = $this->queue->findByNotificationId($db, (int) $record['notification_id']);
                        } elseif ($status === 'VALIDATED') {
                            $job = $this->queue->enqueue(
                                $db,
                                (int) $record['notification_id'],
                                (string) $intent['UUID_INTENT']
                            );
                        }

                        return [
                            'ok' => true,
                            'duplicate' => (bool) $record['duplicate'],
                            'ds_order' => $record['ds_order'],
                            'status' => $review ? 'REVIEW' : $record['status'],
                            'queue_status' => $job['STATUS'] ?? null,
                            'uuid_job' => $job['UUID_JOB'] ?? null,
                        ];
                    });
                } catch (\Throwable $exception) {
                    if ($exception instanceof SifException && $exception->getCode() === 409) {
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

                    throw $exception;
                }
            }
        );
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
        // DS_ORDER is an exact signed identifier. A case-insensitive DB
        // lookup is not proof that the callback belongs to the stored order.
        $matches = (string) ($intent['DS_ORDER'] ?? '') === $payload['ds_order']
            && $this->decimalCents($intent['EXPECTED_AMOUNT'], 'Invalid Redsys intent amount')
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
            // Existing legacy NULL expiry has no declared deadline.
            return false;
        }
        $utc = new \DateTimeZone('UTC');
        $expiry = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $raw, $utc);
        if (!$expiry || $expiry->format('Y-m-d H:i:s') !== $raw) {
            return true;
        }
        return $expiry <= new \DateTimeImmutable('now', $utc);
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
