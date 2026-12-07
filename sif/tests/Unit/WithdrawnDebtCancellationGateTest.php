<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use PDO;
use PDOStatement;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\WithdrawnDebtPaymentLinkService;
use Prisma\Sif\Tests\Support\Assert;

final class WithdrawnDebtCancellationGateTest
{
    public function testNewLinkCancellationCanReachLedgerAfterIssuanceIsPaused(): void
    {
        $this->withEnv('development', '0', static function (): void {
            $db = new LinkCancellationGatePdo('sif_dev');
            $error = Assert::throws(\RuntimeException::class, static fn () =>
                (new WithdrawnDebtPaymentLinkService())->cancel(
                    $db, 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 501, 'staff'
                )
            );
            Assert::same('REACHED_SCOPE_READ', $error->getMessage());
            Assert::same(true, $db->databaseChecked);
        });
    }

    public function testProductionCannotCancelViaDevBackoffice(): void
    {
        $this->withEnv('production', '0', static function (): void {
            $db = new LinkCancellationGatePdo('factures');
            Assert::throws(SifException::class, static fn () =>
                (new WithdrawnDebtPaymentLinkService())->cancel(
                    $db, 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 501, 'staff'
                ), 409);
            Assert::same(false, $db->databaseChecked);
        });
    }

    private function withEnv(string $env, string $publicationFlag, callable $run): void
    {
        $oldEnv = getenv('SIF_ENV');
        $oldFlag = getenv('SIF_WITHDRAWAL_DEBT_LINK_ISSUANCE_ENABLED');
        try {
            putenv('SIF_ENV='.$env);
            putenv('SIF_WITHDRAWAL_DEBT_LINK_ISSUANCE_ENABLED='.$publicationFlag);
            $run();
        } finally {
            $oldEnv === false ? putenv('SIF_ENV') : putenv('SIF_ENV='.$oldEnv);
            $oldFlag === false ? putenv('SIF_WITHDRAWAL_DEBT_LINK_ISSUANCE_ENABLED')
                : putenv('SIF_WITHDRAWAL_DEBT_LINK_ISSUANCE_ENABLED='.$oldFlag);
        }
    }
}

final class LinkCancellationGatePdo extends PDO
{
    public bool $databaseChecked = false;
    public function __construct(private string $database) {}

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if ($query !== 'SELECT DATABASE()') {
            throw new \RuntimeException('Unexpected database query');
        }
        $this->databaseChecked = true;
        return new LinkCancellationGateStatement($this->database);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        throw new \RuntimeException('REACHED_SCOPE_READ');
    }
}

final class LinkCancellationGateStatement extends PDOStatement
{
    public function __construct(private string $database) {}
    public function fetchColumn(int $column = 0): mixed { return $this->database; }
}
