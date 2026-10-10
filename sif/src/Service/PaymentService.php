<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\PayloadIdempotencyValidatorInterface;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Repository\PaymentRepository;

final class PaymentService
{
    public function __construct(
        private TransactionRunner $transactions,
        private PaymentPayloadValidator $validator,
        private PaymentRepository $payments,
        private ?PayloadIdempotencyValidatorInterface $idempotency = null
    ) {
        $this->idempotency ??= new PayloadIdempotencyValidator();
    }

    public function registerPayment(array $payload, ?callable $afterPersist = null): array
    {
        $idempotencyKey = $this->validator->validateIdempotencyKey($payload);
        $payload['idempotency_key'] = $idempotencyKey;

        try {
            return $this->createOrReusePayment($payload, $idempotencyKey, $afterPersist);
        } catch (\PDOException $exception) {
            if (!$this->isDuplicateKeyException($exception)) {
                throw $exception;
            }

            return $this->reusePaymentAfterDuplicateConstraint(
                $payload,
                $idempotencyKey,
                $exception,
                $afterPersist
            );
        }
    }


    public function registerPaymentInTransaction(
        \PDO $db,
        array $payload,
        ?callable $afterPersist = null
    ): array {
        if (!$db->inTransaction()) {
            throw new \RuntimeException(
                'registerPaymentInTransaction requires an active transaction'
            );
        }

        $idempotencyKey = $this->validator->validateIdempotencyKey($payload);
        $payload['idempotency_key'] = $idempotencyKey;
        $existing = $this->payments->findByIdempotencyKey($db, $idempotencyKey, true);
        if ($existing !== null) {
            return $this->reuseSameIdempotencyPayment(
                $db,
                $payload,
                $existing,
                $afterPersist
            );
        }

        $payload = $this->validator->validate($payload);

        $external = $this->payments->findByExternalReceipt($db, $payload, true);
        if ($external !== null) {
            return $this->reuseVerifiedExternalReceipt(
                $db,
                $payload,
                $external,
                $afterPersist
            );
        }

        $savepoint = 'sif_payment_create_' . bin2hex(random_bytes(8));
        $db->exec('SAVEPOINT ' . $savepoint);

        try {
            $created = $this->payments->createPayment($db, $payload);
            $result = $this->finalizeResult($db, $payload, [
                'ok' => true,
                'idempotency_reused' => false,
                'uuid_payment' => $created['uuid_payment'],
            ], $afterPersist);
            // A failed audit callback must not leave a created payment if an
            // outer caller catches the failure and commits unrelated work.
            $db->exec('RELEASE SAVEPOINT ' . $savepoint);
            return $result;
        } catch (\Throwable $exception) {
            $this->rollbackCreateAttempt($db, $savepoint);

            if (!$exception instanceof \PDOException
                || !$this->isDuplicateKeyException($exception)
            ) {
                throw $exception;
            }

            $existing = $this->payments->findByIdempotencyKey(
                $db,
                $payload['idempotency_key'],
                true
            );
            if ($existing !== null) {
                return $this->reuseSameIdempotencyPayment(
                    $db,
                    $payload,
                    $existing,
                    $afterPersist
                );
            }

            $external = $this->payments->findByExternalReceipt(
                $db,
                $payload,
                true
            );
            if ($external !== null) {
                return $this->reuseVerifiedExternalReceipt(
                    $db,
                    $payload,
                    $external,
                    $afterPersist
                );
            }

            throw $exception;
        }


    }

    private function createOrReusePayment(
        array $payload,
        string $idempotencyKey,
        ?callable $afterPersist
    ): array {
        return $this->transactions->run(
            function (\PDO $db) use ($payload, $idempotencyKey, $afterPersist): array {
                $existing = $this->payments->findByIdempotencyKey($db, $idempotencyKey, true);
                if ($existing !== null) {
                    return $this->reuseSameIdempotencyPayment(
                        $db,
                        $payload,
                        $existing,
                        $afterPersist
                    );
                }

                $validatedPayload = $this->validator->validate($payload);

                $external = $this->payments->findByExternalReceipt($db, $validatedPayload, true);
                if ($external !== null) {
                    return $this->reuseVerifiedExternalReceipt(
                        $db,
                        $validatedPayload,
                        $external,
                        $afterPersist
                    );
                }

                $created = $this->payments->createPayment($db, $validatedPayload);

                return $this->finalizeResult($db, $validatedPayload, [
                    'ok' => true,
                    'idempotency_reused' => false,
                    'uuid_payment' => $created['uuid_payment'],
                ], $afterPersist);
            }
        );
    }

    private function reusePaymentAfterDuplicateConstraint(
        array $payload,
        string $idempotencyKey,
        \PDOException $original,
        ?callable $afterPersist
    ): array {
        return $this->transactions->run(
            function (\PDO $db) use ($payload, $idempotencyKey, $original, $afterPersist): array {
                $existing = $this->payments->findByIdempotencyKey(
                    $db,
                    $idempotencyKey,
                    true
                );

                if ($existing !== null) {
                    return $this->reuseSameIdempotencyPayment(
                        $db,
                        $payload,
                        $existing,
                        $afterPersist
                    );
                }

                $validatedPayload = $this->validator->validate($payload);
                $external = $this->payments->findByExternalReceipt($db, $validatedPayload, true);
                if ($external !== null) {
                    return $this->reuseVerifiedExternalReceipt(
                        $db,
                        $validatedPayload,
                        $external,
                        $afterPersist
                    );
                }

                throw $original;
            }
        );
    }

    /**
     * Guard post-persist callbacks for an already-registered idempotency key.
     * A caller may catch a callback exception and commit unrelated work;
     * it must not preserve partial writes made by the callback.
     */
    private function reuseSameIdempotencyPayment(
        \PDO $db,
        array $payload,
        array $existing,
        ?callable $afterPersist
    ): array {
        $savepoint = 'sif_idempotent_reuse_' . bin2hex(random_bytes(8));
        $db->exec('SAVEPOINT ' . $savepoint);
        try {
            $this->assertSamePayload($payload, $existing);
            $result = $this->finalizeResult(
                $db,
                $payload,
                $this->existingResult($existing),
                $afterPersist
            );
            $db->exec('RELEASE SAVEPOINT ' . $savepoint);
            return $result;
        } catch (\Throwable $exception) {
            try {
                $db->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
                $db->exec('RELEASE SAVEPOINT ' . $savepoint);
            } catch (\Throwable $rollbackException) {
                throw new \RuntimeException(
                    'Could not rollback idempotent payment reuse',
                    0,
                    $rollbackException
                );
            }
            throw $exception;
        }
    }

    /**
     * The external receipt match, new aliases and the audit hook must be one
     * savepoint-atomic step when used inside an existing transaction.
     */
    private function reuseVerifiedExternalReceipt(
        \PDO $db,
        array $payload,
        array $existing,
        ?callable $afterPersist
    ): array {
        $savepoint = 'sif_external_reuse_' . bin2hex(random_bytes(8));
        $db->exec('SAVEPOINT ' . $savepoint);
        try {
            $this->assertSameEconomicReceipt($db, $payload, $existing);
            $result = $this->finalizeResult(
                $db,
                $payload,
                $this->existingResult($existing, true),
                $afterPersist
            );
            $db->exec('RELEASE SAVEPOINT ' . $savepoint);
            return $result;
        } catch (\Throwable $exception) {
            try {
                $db->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
                $db->exec('RELEASE SAVEPOINT ' . $savepoint);
            } catch (\Throwable $rollbackException) {
                throw new \RuntimeException(
                    'Could not rollback external receipt reuse',
                    0,
                    $rollbackException
                );
            }
            throw $exception;
        }
    }

    private function rollbackCreateAttempt(
        \PDO $db,
        string $savepoint
    ): void {
        try {
            $db->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
            $db->exec('RELEASE SAVEPOINT ' . $savepoint);
        } catch (\Throwable $rollbackException) {
            throw new \RuntimeException(
                'Could not rollback partial payment create attempt',
                0,
                $rollbackException
            );
        }
    }

    private function finalizeResult(
        \PDO $db,
        array $payload,
        array $result,
        ?callable $afterPersist
    ): array {
        if ($afterPersist !== null) {
            $afterPersist($db, $payload, $result);
        }

        return $result;
    }

    private function assertSamePayload(array $payload, array $existing): void
    {
        $hash = (string) ($existing['PAYLOAD_HASH'] ?? '');
        if ((int) ($existing['PAYLOAD_HASH_VERSION'] ?? 1) === 1) {
            // Legacy rows were hashed with json_encode in incoming key order.
            // Never compare a legacy fingerprint as if it were canonical v2.
            try {
                $legacy = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
            } catch (\JsonException $exception) {
                throw \Prisma\Sif\Exception\SifException::validation('Invalid payment payload encoding');
            }
            $this->idempotency->assertMatches($legacy, $hash);
            return;
        }
        if ((int) $existing['PAYLOAD_HASH_VERSION'] !== 2) {
            throw \Prisma\Sif\Exception\SifException::conflict('Unknown payment idempotency hash version');
        }
        $this->idempotency->assertMatches($payload, $hash);
    }

    private function assertSameEconomicReceipt(\PDO $db, array $payload, array $existing): void
    {
        if ((string) ($existing['TIPUS_MOVIMENT'] ?? '') !== (string) ($payload['movement_type'] ?? '')) {
            throw \Prisma\Sif\Exception\SifException::conflict(
                'External receipt already exists with a different movement type'
            );
        }

        if ($this->toCents((string) ($existing['IMPORT'] ?? '0'))
            !== $this->toCents((string) ($payload['amount'] ?? '0'))
        ) {
            throw \Prisma\Sif\Exception\SifException::conflict(
                'External receipt already exists with a different amount'
            );
        }

        $existingAllocations = $this->payments->findAllocations(
            $db,
            (string) ($existing['UUID_PAYMENT'] ?? '')
        );

        $expected = [];
        foreach ((array) ($payload['allocations'] ?? []) as $allocation) {
            if (!is_array($allocation)) {
                continue;
            }
            $expected[] = [
                'uuid_factura' => trim((string) ($allocation['uuid_factura'] ?? '')),
                'amount_cents' => $this->toCents((string) ($allocation['amount'] ?? '0')),
                'allocation_type' => strtoupper(
                    trim((string) ($allocation['allocation_type'] ?? ''))
                ),
            ];
        }

        $actual = [];
        foreach ($existingAllocations as $allocation) {
            $actual[] = [
                'uuid_factura' => trim((string) ($allocation['UUID_FACTURA'] ?? '')),
                'amount_cents' => $this->toCents((string) ($allocation['IMPORT_ASSIGNAT'] ?? '0')),
                'allocation_type' => strtoupper(
                    trim((string) ($allocation['TIPUS_ASSIGNACIO'] ?? ''))
                ),
            ];
        }

        usort(
            $expected,
            static fn (array $a, array $b): int =>
                ($a['uuid_factura'] <=> $b['uuid_factura'])
                ?: ($a['amount_cents'] <=> $b['amount_cents'])
                ?: ($a['allocation_type'] <=> $b['allocation_type'])
        );
        usort(
            $actual,
            static fn (array $a, array $b): int =>
                ($a['uuid_factura'] <=> $b['uuid_factura'])
                ?: ($a['amount_cents'] <=> $b['amount_cents'])
                ?: ($a['allocation_type'] <=> $b['allocation_type'])
        );

        if ($expected !== $actual) {
            throw \Prisma\Sif\Exception\SifException::conflict(
                'External receipt already exists with different invoice allocation semantics'
            );
        }

        // Persist aliases only after the original economic movement is verified.
        $this->payments->claimVerifiedExternalReceipts(
            $db,
            $payload,
            (string) ($existing['UUID_PAYMENT'] ?? '')
        );
    }

    private function toCents(string $amount): int
    {
        $normalized = str_replace(',', '.', trim($amount));
        $negative = str_starts_with($normalized, '-');
        if ($negative) {
            $normalized = substr($normalized, 1);
        }

        [$whole, $decimal] = array_pad(explode('.', $normalized, 2), 2, '0');
        $decimal = substr(str_pad($decimal, 2, '0'), 0, 2);
        $cents = ((int) $whole * 100) + (int) $decimal;

        return $negative ? -$cents : $cents;
    }

    private function existingResult(array $existing, bool $reconciledExternal = false): array
    {
        return [
            'ok' => true,
            'idempotency_reused' => true,
            'reconciled_existing' => $reconciledExternal,
            'uuid_payment' => $existing['UUID_PAYMENT'],
        ];
    }

    private function isDuplicateKeyException(\PDOException $exception): bool
    {
        if ((string) $exception->getCode() !== '23000') {
            return false;
        }

        $driverCode = (int) ($exception->errorInfo[1] ?? 0);
        if ($driverCode !== 1062) {
            return false;
        }

        $message = strtoupper((string) ($exception->errorInfo[2] ?? $exception->getMessage()));

        if (str_contains($message, 'IDEMPOTENCY_KEY')
            || str_contains($message, 'UQ_PAYMENT_EXTERNAL_RECEIPT_TYPE_VALUE')
        ) {
            return true;
        }

        // Do not treat a duplicate PRIMARY in an unrelated table, including
        // one raised by afterPersist, as a safe payment-idempotency retry.
        if (preg_match(
            "/KEY '(?:PRIMARY|PAYMENT_EXTERNAL_RECEIPT_CLAIM\\.PRIMARY)'/",
            $message
        ) !== 1) {
            return false;
        }

        return preg_match(
            "/DUPLICATE ENTRY '(?:DS_ORDER|PROVIDER_REF|BANK_REFERENCE|BANK_REF)\\|/",
            $message
        ) === 1;
    }
}
