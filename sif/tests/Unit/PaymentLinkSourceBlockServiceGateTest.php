<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use PDO;
use PDOStatement;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PaymentLinkSourceBlockService;
use Prisma\Sif\Tests\Support\Assert;

final class PaymentLinkSourceBlockServiceGateTest
{
    private function payload(): array
    {
        return [
            'source_type' => 'CURS', 'source_id' => '501',
            'idpag' => 950, 'reason_code' => 'WITHDRAWAL',
            'actor_id' => 'INTRANET:FINANCE-1',
        ];
    }

    public function testDevBlockChecksIdentityEvenWithLegacyToggleOff(): void
    {
        $this->withConfig('dev', '0', function (): void {
            // Reaching the fake legacy query proves the old feature toggle
            // is not an authorization gate anymore; real SQL is tested E2E.
            Assert::throws(\RuntimeException::class, fn () =>
                (new PaymentLinkSourceBlockService())->block(
                    new LinkSourceGatePdo('sif_dev'), new LinkSourceGatePdo('web_dev'),
                    $this->payload()
                ));
        });
    }

    public function testProductionDbCannotInvalidatePaymentLinks(): void
    {
        $this->withConfig('production', '1', function (): void {
            Assert::throws(SifException::class, fn () =>
                (new PaymentLinkSourceBlockService())->block(
                    new LinkSourceGatePdo('factures'), new LinkSourceGatePdo('web'),
                    $this->payload()
                ), 409);
        });
    }

    public function testPreprodDbCannotBeSpoofedAsTest(): void
    {
        $this->withConfig('test', '1', function (): void {
            Assert::throws(SifException::class, fn () =>
                (new PaymentLinkSourceBlockService())->block(
                    new LinkSourceGatePdo('sif_pre'), new LinkSourceGatePdo('web_pre'),
                    $this->payload()
                ), 409);
        });
    }

    public function testPayerTransferRequiresAtomicGroupBoundary(): void
    {
        $this->withConfig('dev', '1', function (): void {
            $payload = $this->payload();
            $payload['reason_code'] = 'PAYER_TRANSFER';
            Assert::throws(SifException::class, fn () =>
                (new PaymentLinkSourceBlockService())->block(
                    new LinkSourceGatePdo('sif_dev'), new LinkSourceGatePdo('web_dev'),
                    $payload
                ), 409);
        });
    }

    public function testRejectsNonCanonicalOriginalEnrollmentIdentity(): void
    {
        $this->withConfig('dev', '1', function (): void {
            $payload = $this->payload();
            $payload['source_id'] = '0501';
            Assert::throws(SifException::class, fn () =>
                (new PaymentLinkSourceBlockService())->block(
                    new LinkSourceGatePdo('sif_dev'), new LinkSourceGatePdo('web_dev'),
                    $payload
                ), 422);
        });
    }

    private function withConfig(string $env, string $flag, callable $call): void
    {
        $oldEnv = getenv('SIF_ENV');
        $oldFlag = getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED');
        try {
            putenv('SIF_ENV=' . $env);
            putenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED=' . $flag);
            $call();
        } finally {
            $oldEnv === false ? putenv('SIF_ENV') : putenv('SIF_ENV=' . $oldEnv);
            $oldFlag === false
                ? putenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED')
                : putenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED=' . $oldFlag);
        }
    }
}

final class LinkSourceGatePdo extends PDO
{
    public function __construct(private string $database)
    {
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if ($query !== 'SELECT DATABASE()') {
            throw new \RuntimeException('Unexpected query in fail-closed policy');
        }
        return new LinkSourceGateStatement($this->database);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        throw new \RuntimeException('Unexpected SQL before authentication/policy gates');
    }
}

final class LinkSourceGateStatement extends PDOStatement
{
    public function __construct(private string $database)
    {
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->database;
    }
}
