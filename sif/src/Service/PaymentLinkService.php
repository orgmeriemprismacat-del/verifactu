<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialOperationRepository;
use Prisma\Sif\Repository\PaymentLinkRepository;

final class PaymentLinkService
{
    private \Closure $tokenFactory;

    public function __construct(
        private TransactionRunner $transactions,
        private CommercialOperationRepository $operations,
        private PaymentLinkRepository $links,
        private UuidGenerator $uuidGenerator,
        ?\Closure $tokenFactory = null
    ) {
        $this->tokenFactory = $tokenFactory
            ?? static fn (): string => rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public function issue(array $input): array
    {
        $uuidOperation = $this->requiredString($input['uuid_operation'] ?? null, 'uuid_operation');
        $expectedAmount = $this->amount($input['expected_amount'] ?? null);
        $currency = strtoupper($this->requiredString($input['currency'] ?? 'EUR', 'currency'));
        if (strlen($currency) !== 3) {
            throw SifException::validation('Payment link currency must have three characters');
        }

        $expiresAt = $this->requiredString($input['expires_at'] ?? null, 'expires_at');
        if (strtotime($expiresAt) === false) {
            throw SifException::validation('Payment link expires_at must be a valid date/time');
        }

        $plainToken = ($this->tokenFactory)();
        if (!is_string($plainToken) || trim($plainToken) === '') {
            throw new \RuntimeException('Payment link token factory returned an empty token');
        }
        $plainToken = trim($plainToken);
        $tokenHash = hash('sha256', $plainToken);

        return $this->transactions->run(function (\PDO $db) use (
            $input,
            $uuidOperation,
            $expectedAmount,
            $currency,
            $expiresAt,
            $plainToken,
            $tokenHash
        ): array {
            $operation = (new LateDiscountPaymentLinkReviewBoundary())
                ->lockAndAssert($db, $this->operations, $uuidOperation);
            $this->assertSchoolTakeoverNotCommitted($db, $operation);
            $this->assertPayableOperation($operation);

            $operationExpiry = $operation['EXPIRES_AT'] ?? null;
            if (
                is_string($operationExpiry)
                && $operationExpiry !== ''
                && strtotime($expiresAt) > strtotime($operationExpiry)
            ) {
                throw SifException::validation(
                    'Payment link cannot expire after the commercial operation'
                );
            }

            $operationCurrency = strtoupper((string) $operation['CURRENCY']);
            if ($currency !== $operationCurrency) {
                throw SifException::conflict(
                    'Payment link currency must match commercial operation currency'
                );
            }

            $netAmount = $this->canonicalAmount($operation['NET_AMOUNT'], false);
            if ($this->cents($expectedAmount) > $this->cents($netAmount)) {
                throw SifException::conflict(
                    'Payment link expected amount cannot exceed commercial operation net amount'
                );
            }

            $uuidPaymentLink = $this->uuidGenerator->generate();
            $this->links->insert($db, [
                'uuid_payment_link' => $uuidPaymentLink,
                'uuid_operation' => $uuidOperation,
                'token_hash' => $tokenHash,
                'status' => 'ACTIVE',
                'payer_party_key' => $this->nullableString($input['payer_party_key'] ?? null),
                'expected_amount' => $expectedAmount,
                'currency' => $currency,
                'expires_at' => $expiresAt,
                'revoked_at' => null,
                'revoked_by' => null,
                'revoke_reason' => null,
                'replaced_by_uuid' => null,
                'last_accessed_at' => null,
                'created_by' => $this->nullableString($input['created_by'] ?? null),
            ]);

            return [
                'uuid_payment_link' => $uuidPaymentLink,
                'uuid_operation' => $uuidOperation,
                'status' => 'ACTIVE',
                'expected_amount' => $expectedAmount,
                'currency' => $currency,
                'expires_at' => $expiresAt,
                'token' => $plainToken,
            ];
        });
    }

    public function resolve(string $plainToken, ?string $accessedAt = null): array
    {
        $plainToken = trim($plainToken);
        if ($plainToken === '') {
            throw SifException::validation('Payment link token is required');
        }

        $accessedAt ??= date('Y-m-d H:i:s');
        $tokenHash = hash('sha256', $plainToken);

        return $this->transactions->run(function (\PDO $db) use ($tokenHash, $accessedAt): array {
            // Do NOT lock the bearer link first: enrollment/payment writers
            // lock FLOW -> OPERATION -> LINK. Discover only the operation ID,
            // then acquire the enrollment mutex and recheck the locked link.
            $prior = $this->links->findByTokenHash($db, $tokenHash, false);
            if ($prior === null) {
                throw SifException::notFound('Payment link not found');
            }
            $operation = (new LateDiscountPaymentLinkReviewBoundary())
                ->lockAndAssert($db, $this->operations,
                    (string)($prior['UUID_OPERATION'] ?? ''));
            $link = $this->links->findByTokenHash($db, $tokenHash, true);
            if ($link === null
                || ($link['UUID_PAYMENT_LINK'] ?? null) !== ($prior['UUID_PAYMENT_LINK'] ?? null)
                || ($link['UUID_OPERATION'] ?? null) !== ($prior['UUID_OPERATION'] ?? null)) {
                throw SifException::conflict('UC090 payment link changed after enrollment review lock');
            }
            if ((string) $link['STATUS'] !== 'ACTIVE') {
                throw SifException::forbidden('Payment link is not active');
            }

            $expiresAt = (string) $link['EXPIRES_AT'];
            if (strtotime($expiresAt) < strtotime($accessedAt)) {
                throw SifException::forbidden('Payment link has expired');
            }

            // The commercial operation and all relevant review sources
            // have already been re-read under the enrollment-first lock.
            $this->assertSchoolTakeoverNotCommitted($db, $operation);
            $this->assertPayableOperation($operation);

            $operationExpiry = $operation['EXPIRES_AT'] ?? null;
            if (
                is_string($operationExpiry)
                && $operationExpiry !== ''
                && strtotime($operationExpiry) < strtotime($accessedAt)
            ) {
                throw SifException::forbidden('Commercial operation has expired');
            }

            $operationCurrency = strtoupper((string) $operation['CURRENCY']);
            if ((string) $link['CURRENCY'] !== $operationCurrency) {
                throw SifException::conflict(
                    'Payment link currency no longer matches commercial operation currency'
                );
            }

            $linkAmount = $this->amount($link['EXPECTED_AMOUNT']);
            $operationNetAmount = $this->canonicalAmount($operation['NET_AMOUNT'], false);
            if ($this->cents($linkAmount) > $this->cents($operationNetAmount)) {
                throw SifException::conflict(
                    'Payment link amount no longer matches commercial operation'
                );
            }

            $this->links->markAccessed($db, (string) $link['UUID_PAYMENT_LINK'], $accessedAt);

            return [
                'uuid_payment_link' => (string) $link['UUID_PAYMENT_LINK'],
                'uuid_operation' => (string) $link['UUID_OPERATION'],
                'status' => (string) $link['STATUS'],
                'expected_amount' => $linkAmount,
                'currency' => (string) $link['CURRENCY'],
                'expires_at' => $expiresAt,
                'operation_status' => (string) $operation['STATUS'],
                'operation_net_amount' => $operationNetAmount,
            ];
        });
    }

    public function revoke(
        string $uuidPaymentLink,
        string $reason,
        ?string $revokedBy = null,
        ?string $replacedByUuid = null,
        ?string $revokedAt = null
    ): array {
        $uuidPaymentLink = $this->requiredString($uuidPaymentLink, 'uuid_payment_link');
        $reason = $this->requiredString($reason, 'revoke_reason');
        $revokedAt ??= date('Y-m-d H:i:s');

        return $this->transactions->run(function (\PDO $db) use (
            $uuidPaymentLink,
            $reason,
            $revokedBy,
            $replacedByUuid,
            $revokedAt
        ): array {
            $current = $this->links->findByUuid($db, $uuidPaymentLink, true);
            if ($current === null) {
                throw SifException::notFound('Payment link not found');
            }
            if ((string) $current['STATUS'] === 'REVOKED') {
                return [
                    'uuid_payment_link' => $uuidPaymentLink,
                    'status' => 'REVOKED',
                    'idempotency_reused' => true,
                ];
            }

            $changed = $this->links->revoke(
                $db,
                $uuidPaymentLink,
                $revokedAt,
                $this->nullableString($revokedBy),
                $reason,
                $this->nullableString($replacedByUuid)
            );
            if (!$changed) {
                throw SifException::conflict('Payment link state changed concurrently');
            }

            return [
                'uuid_payment_link' => $uuidPaymentLink,
                'status' => 'REVOKED',
                'idempotency_reused' => false,
            ];
        });
    }

    /**
     * Original GRUP bearer links cannot be issued or resolved after the
     * school assumed its outstanding balance. This also applies when the
     * optional source-link feature flag has subsequently been disabled.
     */
    private function assertSchoolTakeoverNotCommitted(\PDO $db, array $operation): void
    {
        if ((string) ($operation['SOURCE_TYPE'] ?? '') !== 'GRUP_INVOICE') {
            return;
        }
        $sourceId = (string) ($operation['SOURCE_ID'] ?? '');
        if (preg_match('/^IDPAG:([1-9][0-9]{0,9})$/D', $sourceId, $matches) !== 1
            || (int) $matches[1] < 1
            || (string) (int) $matches[1] !== $matches[1]) {
            throw SifException::conflict('Original group bearer link has inconsistent identity');
        }
        (new GroupSchoolPayerTakeoverGuard())
            ->assertOriginalGroupCheckoutAllowed($db, (int) $matches[1]);
    }

    private function assertPayableOperation(array $operation): void
    {
        $classification = strtoupper(trim((string) ($operation['CLASSIFICATION'] ?? '')));
        $status = strtoupper(trim((string) ($operation['STATUS'] ?? '')));

        if ($classification !== 'BILLABLE') {
            throw SifException::conflict('Payment link commercial operation is not billable');
        }
        if (!in_array($status, ['READY_FOR_PAYMENT', 'PAYMENT_PENDING'], true)) {
            throw SifException::conflict('Payment link commercial operation is not payable');
        }
    }

    private function amount(mixed $value): string
    {
        return $this->canonicalAmount($value, true);
    }

    /**
     * Accept exact decimal monetary values only. Never round a float or
     * silently accept precision beyond cents from checkout/API/DB.
     * Handles max 12 integer digits to fit safely into signed PHP cents.
     */
    private function canonicalAmount(mixed $value, bool $requirePositive): string
    {
        if (!is_string($value) && !is_int($value)) {
            throw SifException::validation('Payment link amount requires an exact decimal string');
        }
        $raw = (string) $value;
        if (preg_match('/^(0|[1-9][0-9]{0,11})(?:\.([0-9]{1,2}))?$/D', $raw, $matches) !== 1) {
            throw SifException::validation('Payment link amount has invalid monetary precision');
        }
        $fraction = str_pad($matches[2] ?? '', 2, '0');
        $canonical = $matches[1] . '.' . $fraction;
        if ($requirePositive && $this->cents($canonical) <= 0) {
            throw SifException::validation('Payment link expected amount must be positive');
        }
        return $canonical;
    }

    private function cents(string $amount): int
    {
        // Input was already normalized by canonicalAmount().
        [$whole, $fraction] = explode('.', $amount, 2);
        return (int) $whole * 100 + (int) $fraction;
    }

    private function requiredString(mixed $value, string $field): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            throw SifException::validation('Missing payment link field: ' . $field);
        }

        return $value;
    }

    private function nullableString(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : trim((string) $value);
    }
}
