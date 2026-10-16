<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Repository\LegacySyncRepository;
use Prisma\Sif\Service\LegacySyncService;
use Prisma\Sif\Tests\Support\Assert;

final class GiftLegacySyncProjectionTest
{
    public function testGiftSyncAppendsOperationalMarkerWithoutInventingLegacyInvoice(): void
    {
        $db = new GiftLegacySyncSpyPdo();

        (new LegacySyncService(new LegacySyncRepository()))->syncAfterSifSuccess(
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
                '11111111-1111-4111-8111-111111111111',
                "\nSIF A2026/77 PAID 11111111-1111-4111-8111-111111111111",
                77,
            ],
            $db->executedParams[2]
        );
    }

    public function testCandidatePaymentPageRecognisesSifPaidProjection(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 3)
            . '/codi-drive/pay-prisma-cat-canvis-verifactu/PagamentRegalAutomatic.php'
        );
        if ($source === false) {
            Assert::fail('Could not read candidate gift payment page.');
        }

        Assert::stringContainsString('OBSERVACIONS FROM regal WHERE ID=?', $source);
        Assert::stringContainsString('private $sifPaid = false', $source);
        Assert::stringContainsString('SIF\\\\s+\\\\S+\\\\s+PAID', $source);
        Assert::stringContainsString('private function estaPagat()', $source);
        Assert::stringContainsString('if (!$this->estaPagat())', $source);
    }

    /** Tests the candidate's actual PHP regex literal, not the WEB constructor/checkout. */
    public function testCandidateRegexLiteralMatchesOnlyPaidSummary(): void
    {
        $source = file_get_contents(dirname(__DIR__, 3)
            . '/codi-drive/pay-prisma-cat-canvis-verifactu/PagamentRegalAutomatic.php');
        if (!is_string($source)) Assert::fail('Missing candidate gift payment source.');
        $patterns = [];
        foreach (token_get_all($source) as $token) {
            if (!is_array($token) || $token[0] !== T_CONSTANT_ENCAPSED_STRING
                || !str_starts_with($token[1], "'/") || !str_contains($token[1], 'PAID')) continue;
            // Single-quoted PHP strings interpret only escaped backslash and quote.
            $patterns[] = str_replace([chr(92) . chr(92), chr(92) . chr(39)],
                [chr(92), chr(39)], substr($token[1], 1, -1));
        }
        Assert::same(1, count($patterns));
        $uuid = '11111111-1111-4111-8111-111111111111';
        Assert::same(1, preg_match($patterns[0], "\nSIF A2026/7 PAID {$uuid}"));
        foreach (['', "\nSIF A2026/7 PENDING {$uuid}", "\nSIF A2026/7 PARTIALLY_PAID {$uuid}"] as $note) {
            Assert::same(0, preg_match($patterns[0], $note));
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
