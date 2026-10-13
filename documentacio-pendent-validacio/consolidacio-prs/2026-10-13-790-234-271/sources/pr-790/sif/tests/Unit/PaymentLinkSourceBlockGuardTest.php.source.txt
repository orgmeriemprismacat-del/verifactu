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

    public function testOffFeatureDoesNotQueryUnmigratedDatabase(): void
    {
        $this->withFeature('0', function (): void {
            $db = new LinkBlockGuardFakePdo(true);
            (new PaymentLinkSourceBlockGuard())->assertCourseLinkUsable($db, 501, 950);
            Assert::same([], $db->params);
        });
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
        if (trim($query) !== 'SELECT DATABASE()') {
            throw new \RuntimeException('Unexpected school takeover database probe');
        }
        // Generic legacy tests run against a simulated non-DEV schema; no
        // optional school assumption migration exists in this fixture.
        return new LinkBlockGuardFakeScalarStatement('factures');
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_contains($query, 'FROM payment_link_source_block')) {
            throw new \RuntimeException('Unexpected guard query');
        }
        return new LinkBlockGuardFakeStatement($this, $this->revoked);
    }
}

final class LinkBlockGuardFakeStatement extends PDOStatement
{
    public function __construct(private LinkBlockGuardFakePdo $db, private bool $revoked)
    {
    }

    public function execute(?array $params = null): bool
    {
        $this->db->params = $params ?? [];
        return true;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->revoked ? 1 : false;
    }
}

final class LinkBlockGuardFakeScalarStatement extends PDOStatement
{
    public function __construct(private mixed $value)
    {
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->value;
    }
}
