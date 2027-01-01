<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use PDO;
use PDOStatement;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PaymentLinkSourceBlockGuard;
use Prisma\Sif\Tests\Support\Assert;

final class PaymentLinkSourceBlockGuardTest
{
    public function testRevokedOriginalEnrollmentPreventsNewDsOrder(): void
    {
        $this->withFeature('1', function (): void {
            $db = new LinkBlockGuardFakePdo(true);
            Assert::throws(SifException::class, static fn () =>
                (new PaymentLinkSourceBlockGuard())->assertCourseLinkUsable($db, 501, 950)
            , 409);
            Assert::same(['501', 950], $db->params);
        });
    }

    public function testNonrevokedEnrollmentIsNotBlocked(): void
    {
        $this->withFeature('1', function (): void {
            $db = new LinkBlockGuardFakePdo(false);
            (new PaymentLinkSourceBlockGuard())->assertCourseLinkUsable($db, 501, 950);
            Assert::same(['501', 950], $db->params);
        });
    }

    public function testRevokedDevLinkIsBlockedEvenWithOldToggleOff(): void
    {
        $before = getenv('SIF_ENV');
        try {
            putenv('SIF_ENV=development');
            $this->withFeature('0', function (): void {
                $db = new LinkBlockGuardFakePdo(true);
                Assert::throws(SifException::class, static fn () =>
                    (new PaymentLinkSourceBlockGuard())->assertCourseLinkUsable($db, 501, 950)
                , 409);
                Assert::same(['501', 950], $db->params);
            });
        } finally {
            $before === false ? putenv('SIF_ENV') : putenv('SIF_ENV=' . $before);
        }
    }

    public function testProductionWithOldFeatureOffDoesNotQueryUnmigratedTable(): void
    {
        $envBefore = getenv('SIF_ENV');
        try {
            putenv('SIF_ENV=production');
            $this->withFeature('0', function (): void {
                $db = new LinkBlockGuardFakePdo(true);
                (new PaymentLinkSourceBlockGuard())->assertCourseLinkUsable($db, 501, 950);
                Assert::same([], $db->params);
            });
        } finally {
            $envBefore === false ? putenv('SIF_ENV')
                : putenv('SIF_ENV=' . $envBefore);
        }
    }

    public function testInvalidOriginalCourseScopeIsAlwaysRejected(): void
    {
        $this->withFeature('0', function (): void {
            Assert::throws(SifException::class, static fn () =>
                (new PaymentLinkSourceBlockGuard())->assertCourseLinkUsable(
                    new LinkBlockGuardFakePdo(false), 0, 950
                )
            , 422);
        });
    }

    private function withFeature(string $flag, callable $callback): void
    {
        $before = getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED');
        try {
            putenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED=' . $flag);
            $callback();
        } finally {
            $before === false
                ? putenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED')
                : putenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED=' . $before);
        }
    }
}

final class LinkBlockGuardFakePdo extends PDO
{
    public array $params = [];

    public function __construct(private bool $revoked)
    {
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if ($query !== 'SELECT DATABASE()') {
            throw new \RuntimeException('Unexpected identity query');
        }
        // The optional school-takeover ledger is not loaded in this pure test.
        return new LinkBlockGuardFakeStatement($this, 'factures');
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_contains($query, 'FROM usoc_lifecycle_execution')) {
            return new LinkBlockGuardFakeStatement($this, false);
        }
        if (!str_contains($query, 'FROM payment_link_source_block')) {
            throw new \RuntimeException('Unexpected guard query');
        }
        return new LinkBlockGuardFakeStatement($this, $this->revoked ? 1 : false);
    }
}

final class LinkBlockGuardFakeStatement extends PDOStatement
{
    public function __construct(private LinkBlockGuardFakePdo $db, private mixed $result)
    {
    }

    public function execute(?array $params = null): bool
    {
        $this->db->params = $params ?? [];
        return true;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->result;
    }

    public function errorCode(): ?string { return '00000'; }
}
