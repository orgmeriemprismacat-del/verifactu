<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use PDO;
use PDOStatement;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PaymentLinkIntranetAcl;
use Prisma\Sif\Tests\Support\Assert;

final class PaymentLinkIntranetAclTest
{
    public function testExplicitViewAndEditPermissionsAllow(): void
    {
        $this->withDev(static function (): void {
            $db = new LinkIntraAclFakePdo('intra_dev', [['ROLS'=>'2|4']], [
                ['ROLS_VISUALITZAR'=>'1|2|4', 'ROLS_EDITAR'=>'4']
            ]);
            (new PaymentLinkIntranetAcl())->assertAllowed($db, 'staff');
            Assert::same(
                ['SELECT DATABASE()', 'user:staff',
                    'route:/facturacio-sif-bloquejar-enllac.php'],
                $db->requests
            );
        });
    }

    public function testReadOnlyRoleCannotRevoke(): void
    {
        $this->withDev(static function (): void {
            $db = new LinkIntraAclFakePdo('intra_dev', [['ROLS'=>'2']], [
                ['ROLS_VISUALITZAR'=>'2', 'ROLS_EDITAR'=>'4']
            ]);
            Assert::throws(SifException::class,
                static fn () => (new PaymentLinkIntranetAcl())->assertAllowed($db, 'staff'), 403);
        });
    }

    public function testExactRoleTokenNotSubstring(): void
    {
        $this->withDev(static function (): void {
            $db = new LinkIntraAclFakePdo('intra_dev', [['ROLS'=>'4']], [
                ['ROLS_VISUALITZAR'=>'14', 'ROLS_EDITAR'=>'4']
            ]);
            Assert::throws(SifException::class,
                static fn () => (new PaymentLinkIntranetAcl())->assertAllowed($db, 'staff'), 403);
        });
    }

    public function testUnknownOrDuplicateActorFailsClosed(): void
    {
        $this->withDev(static function (): void {
            foreach ([[], [['ROLS'=>'4'], ['ROLS'=>'4']]] as $users) {
                $db = new LinkIntraAclFakePdo('intra_dev', $users, [
                    ['ROLS_VISUALITZAR'=>'4', 'ROLS_EDITAR'=>'4']
                ]);
                Assert::throws(SifException::class,
                    static fn () => (new PaymentLinkIntranetAcl())->assertAllowed($db, 'staff'), 403);
            }
        });
    }

    public function testWrongDatabaseIsNotAuthorized(): void
    {
        $this->withDev(static function (): void {
            $db = new LinkIntraAclFakePdo('intranet_prisma', [['ROLS'=>'4']], [
                ['ROLS_VISUALITZAR'=>'4', 'ROLS_EDITAR'=>'4']
            ]);
            Assert::throws(SifException::class,
                static fn () => (new PaymentLinkIntranetAcl())->assertAllowed($db, 'staff'), 403);
            Assert::same(['SELECT DATABASE()'], $db->requests);
        });
    }

    public function testAmbiguousApartatFailsClosed(): void
    {
        $this->withDev(static function (): void {
            $db = new LinkIntraAclFakePdo('intra_dev', [['ROLS'=>'78']], [
                ['ROLS_VISUALITZAR'=>'78', 'ROLS_EDITAR'=>'78'],
                ['ROLS_VISUALITZAR'=>'78', 'ROLS_EDITAR'=>'78']
            ]);
            Assert::throws(SifException::class,
                static fn () => (new PaymentLinkIntranetAcl())->assertAllowed($db, 'staff'), 403);
        });
    }

    private function withDev(callable $run): void
    {
        $prior = getenv('SIF_ENV');
        try {
            putenv('SIF_ENV=development');
            $run();
        } finally {
            $prior === false ? putenv('SIF_ENV') : putenv('SIF_ENV='.$prior);
        }
    }
}

final class LinkIntraAclFakePdo extends PDO
{
    public array $requests = [];
    public function __construct(
        private string $database,
        private array $users,
        private array $routes
    ) {}

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if ($query !== 'SELECT DATABASE()') {
            throw new \RuntimeException('Unexpected query');
        }
        $this->requests[] = $query;
        return new LinkIntraAclFakeStatement([['schema' => $this->database]]);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_contains($query, 'FROM usuaris')) {
            return new LinkIntraAclFakeStatement($this->users, $this, 'user');
        }
        if (str_contains($query, 'FROM apartats')) {
            return new LinkIntraAclFakeStatement($this->routes, $this, 'route');
        }
        throw new \RuntimeException('Unexpected ACL query');
    }

    public function record(string $kind, array $params): void
    {
        $this->requests[] = $kind.':'.implode(',',array_map('strval',$params));
    }
}

final class LinkIntraAclFakeStatement extends PDOStatement
{
    public function __construct(
        private array $rows,
        private ?LinkIntraAclFakePdo $db = null,
        private string $kind = ''
    ) {}

    public function execute(?array $params = null): bool
    {
        if ($this->db !== null) $this->db->record($this->kind, $params ?? []);
        return true;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if ($mode === PDO::FETCH_COLUMN) {
            return array_map(static fn (array $row): mixed => reset($row), $this->rows);
        }
        return $this->rows;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->rows === [] ? false : array_values($this->rows[0])[$column] ?? false;
    }
}
