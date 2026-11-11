<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use PDO;
use PDOStatement;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PaymentLinkSourceBlockService;
use Prisma\Sif\Tests\Support\Assert;

final class PaymentLinkSourcePreviewTest
{
    public function testPreviewVerifiesOriginalEnrollmentAndIdpagWithoutWrites(): void
    {
        $this->withDev(static function (): void {
            $sif = new LinkPreviewFakePdo('sif_dev', false);
            $web = new LinkPreviewFakePdo('web_dev', false, ['ID'=>501,'IDPAG'=>950]);
            $result = (new PaymentLinkSourceBlockService())->preview(
                $sif, $web, ['source_type'=>'CURS','source_id'=>'501','idpag'=>950]
            );
            Assert::same(true, $result['read_only']);
            Assert::same(false, $result['link_blocked']);
            Assert::same(501, $result['anchor_enrollment_id']);
            Assert::same(950, $result['idpag']);
            Assert::same(0, $sif->mutations + $web->mutations);
        });
    }

    public function testPreviewReportsAlreadyBlockedLink(): void
    {
        $this->withDev(static function (): void {
            $sif = new LinkPreviewFakePdo('sif_dev', true);
            $web = new LinkPreviewFakePdo('web_dev', false, ['ID'=>501,'IDPAG'=>950]);
            $result = (new PaymentLinkSourceBlockService())->preview(
                $sif, $web, ['source_type'=>'CURS','source_id'=>'501','idpag'=>950]
            );
            Assert::same(true, $result['link_blocked']);
            Assert::same(0, $sif->mutations);
        });
    }

    public function testMismatchCannotAuthorizePreview(): void
    {
        $this->withDev(static function (): void {
            $sif = new LinkPreviewFakePdo('sif_dev', false);
            $web = new LinkPreviewFakePdo('web_dev', false, ['ID'=>501,'IDPAG'=>951]);
            Assert::throws(SifException::class, static fn () =>
                (new PaymentLinkSourceBlockService())->preview(
                    $sif, $web, ['source_type'=>'CURS','source_id'=>'501','idpag'=>950]
                ), 409);
            Assert::same(0, $sif->mutations + $web->mutations);
        });
    }

    private function withDev(callable $callback): void
    {
        $env = getenv('SIF_ENV');
        try {
            putenv('SIF_ENV=development');
            $callback();
        } finally {
            $env === false ? putenv('SIF_ENV') : putenv('SIF_ENV='.$env);
        }
    }
}

final class LinkPreviewFakePdo extends PDO
{
    public int $mutations = 0;
    public function __construct(
        private string $database,
        private bool $blocked,
        private ?array $enrollment = null
    ) {}

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if ($query !== 'SELECT DATABASE()') throw new \RuntimeException('Unexpected SIF preview query');
        return new LinkPreviewFakeStatement([['db'=>$this->database]]);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!preg_match('/^\s*SELECT\b/i', $query)) {
            ++$this->mutations;
            throw new \RuntimeException('Unexpected write from SIF preview');
        }
        if (str_contains($query, 'FROM inscripcions')) {
            return new LinkPreviewFakeStatement($this->enrollment === null ? [] : [$this->enrollment]);
        }
        if (str_contains($query, 'FROM payment_link_source_block')) {
            return new LinkPreviewFakeStatement($this->blocked ? [['found'=>1]] : []);
        }
        throw new \RuntimeException('Unexpected SIF preview read');
    }
}

final class LinkPreviewFakeStatement extends PDOStatement
{
    public function __construct(private array $rows) {}

    public function execute(?array $params = null): bool { return true; }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->rows[0] ?? false;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->rows === [] ? false : array_values($this->rows[0])[$column] ?? false;
    }

    public function closeCursor(): bool { return true; }
}
