<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Repository\LegacySyncRepository;
use Prisma\Sif\Service\LegacySyncService;
use Prisma\Sif\Service\LegacySyncPostCommitVerifier;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Tests\Support\Assert;

final class GiftLegacySyncProjectionTest
{
    public function testLowLevelVerifierAppendsOperationalMarkerWithoutInventingLegacyInvoice(): void
    {
        $db = new GiftLegacySyncSpyPdo();

        (new LegacySyncPostCommitVerifier(new LegacySyncRepository()))->sync(
            $db,
            [
                [
                    'source_type' => 'REGAL',
                    'source_id' => 77,
                    'factura_relacionada' => 0,
                ],
            ],
            '11111111-1111-4111-8111-111111111111',
            'A2026/77',
            'PAID'
        );

        Assert::same(4, count($db->preparedSql));
        Assert::stringContainsString('information_schema.TABLES', $db->preparedSql[0]);
        Assert::stringContainsString('FOR UPDATE', $db->preparedSql[1]);
        Assert::stringContainsString('UPDATE regal', $db->preparedSql[2]);
        Assert::stringContainsString('OBSERVACIONS', $db->preparedSql[2]);

        if (str_contains($db->preparedSql[2], 'FACT_REL')) {
            Assert::fail('Gift SIF projection must not invent or overwrite legacy FACT_REL.');
        }

        Assert::same(
            [
                "\nSIF A2026/77 PAID 11111111-1111-4111-8111-111111111111",
                "\nSIF A2026/77 PAID 11111111-1111-4111-8111-111111111111",
                77,
            ],
            $db->executedParams[2]
        );
    }

    public function testOperationalSummaryRequiresSifContextBeforeWebAccess(): void
    {
        $db = new GiftLegacySyncSpyPdo();
        $old = getenv('SIF_UC047_WEB_WRITE_ENABLED');
        putenv('SIF_UC047_WEB_WRITE_ENABLED=1');
        try {
            Assert::throws(SifException::class, static function () use ($db): void {
                (new LegacySyncService(new LegacySyncRepository()))->syncAfterSifSuccess(
                    $db, [['source_type' => 'REGAL', 'source_id' => 77]],
                    '11111111-1111-4111-8111-111111111111', 'A2026/77', 'PAID'
                );
            }, 409);
        } finally {
            if ($old === false) putenv('SIF_UC047_WEB_WRITE_ENABLED');
            else putenv('SIF_UC047_WEB_WRITE_ENABLED=' . $old);
        }
        Assert::same([], $db->preparedSql);
        Assert::same('', $db->observations);
    }

    public function testCanonicalPaymentPageReadsStructuredStateNotCodiDriveRegex(): void
    {
        $page = file_get_contents(dirname(__DIR__, 3) . '/web/app/PagamentRegalAutomatic.php');
        if (!is_string($page)) Assert::fail('Missing canonical gift WEB page');
        Assert::stringContainsString('SifLegacySummaryReader::read(', $page);
        Assert::stringContainsString('SifLegacySummaryReader::paid(', $page);
        Assert::stringContainsString('if ($this->sifSummary !== null || $factura != -1)', $page);
        Assert::same(false, str_contains($page, 'OBSERVACIONS FROM regal'));
    }

    public function testCanonicalPaidPredicateNeverPromotesPartialOrRefunded(): void
    {
        require_once dirname(__DIR__, 3) . '/web/app/inc/SifLegacySummaryReader.php';
        foreach (['PAID', 'OVERPAID'] as $state) {
            Assert::same(true, \SifLegacySummaryReader::paid(['estat_cobrament' => $state]));
        }
        foreach (['PENDING', 'PARTIAL', 'REFUNDED', 'PARTIALLY_REFUNDED'] as $state) {
            Assert::same(false, \SifLegacySummaryReader::paid(['estat_cobrament' => $state]));
        }
    }

}

final class GiftLegacySyncSpyPdo extends \PDO
{
    public array $preparedSql = [];
    public array $executedParams = [];
    public string $observations = '';
    private bool $active = false;
    private string $before = '';

    public function __construct()
    {
    }

    public function inTransaction(): bool
    {
        return $this->active;
    }

    public function beginTransaction(): bool
    {
        $this->before = $this->observations;
        $this->active = true;
        return true;
    }

    public function commit(): bool
    {
        $this->active = false;
        return true;
    }

    public function rollBack(): bool
    {
        $this->observations = $this->before;
        $this->active = false;
        return true;
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $this->preparedSql[] = $query;
        return new GiftLegacySyncSpyStatement($this, $query);
    }

    public function recordParams(string $sql, ?array $params): void
    {
        $params ??= [];
        $this->executedParams[] = $params;
        if (str_starts_with($sql, 'UPDATE regal')
            && !str_contains($this->observations, (string) $params[0])) {
            $this->observations .= (string) $params[1];
        }
    }
}

final class GiftLegacySyncSpyStatement extends \PDOStatement
{
    public function __construct(
        private GiftLegacySyncSpyPdo $db,
        private string $sql
    ) {
    }

    public function execute(?array $params = null): bool
    {
        $this->db->recordParams($this->sql, $params);
        return true;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return 'InnoDB';
    }

    public function fetch(
        int $mode = \PDO::FETCH_DEFAULT,
        int $cursorOrientation = \PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        return ['OBSERVACIONS' => $this->db->observations];
    }
}
