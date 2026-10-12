<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use PDO;
use PDOStatement;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualSharedReceiptPreviewService;
use Prisma\Sif\Tests\Support\Assert;

/** Pure read-only previews; cannot mutate even synthetic payment rows. */
final class ManualSharedReceiptPreviewServiceTest
{
    public function testReadOnlyPreviewShowsCurrentUnpaidInvoiceBalances(): void
    {
        $this->withEnv('test', static function (): void {
            $db = new ManualSharedPreviewReadOnlyPdo('sif_test');
            $result = (new ManualSharedReceiptPreviewService())->preview(
                $db, ManualSharedPreviewReadOnlyPdo::INVOICE_A
            );
            Assert::same(true, $result['ok']);
            Assert::same(true, $result['preview_only']);
            Assert::same(getenv('SIF_MANUAL_SHARED_RECEIPT_ENABLED') === '1', $result['posting_enabled']);
            Assert::same('GRUP', $result['source_type']);
            Assert::same(950, $result['idpag']);
            Assert::same(2, count($result['invoices']));
            Assert::same('20.00', $result['invoices'][0]['outstanding']);
            Assert::same('100.00', $result['invoices'][1]['outstanding']);
            Assert::same(100, $result['invoices'][0]['first_id_insc']);
            Assert::same(110, $result['invoices'][1]['first_id_insc']);
            Assert::same(0, $db->mutations);
        });
    }

    public function testPreviewRejectsMalformedInvoiceBeforeSqlWrites(): void
    {
        $this->withEnv('test', static function (): void {
            $db = new ManualSharedPreviewReadOnlyPdo('sif_test');
            Assert::throws(SifException::class, static fn () =>
                (new ManualSharedReceiptPreviewService())->preview($db, 'legacy-invoice')
            , 422);
            Assert::same(0, $db->mutations);
        });
    }

    public function testPreviewCannotReadPreproductionOrProduction(): void
    {
        $this->withEnv('test', static function (): void {
            $db = new ManualSharedPreviewReadOnlyPdo('sif_pre');
            Assert::throws(SifException::class, static fn () =>
                (new ManualSharedReceiptPreviewService())->preview($db, ManualSharedPreviewReadOnlyPdo::INVOICE_A)
            , 409);
        });
        $this->withEnv('production', static function (): void {
            $db = new ManualSharedPreviewReadOnlyPdo('factures');
            Assert::throws(SifException::class, static fn () =>
                (new ManualSharedReceiptPreviewService())->preview($db, ManualSharedPreviewReadOnlyPdo::INVOICE_A)
            , 409);
        });
    }

    public function testPreviewBoundaryUsesHmacAuthorizationCsrfAndNoAllocationPayload(): void
    {
        $root = dirname(__DIR__, 2);
        $api = (string) file_get_contents($root . '/public/api/payments/shared-receipt-preview.php');
        $html = (string) file_get_contents(dirname($root) . '/intranet/alumnes-pagaments-compartits.php');
        $ajax = (string) file_get_contents(dirname($root) . '/intranet/ajax/alumnes/sifCobramentCompartitContext.php');
        $script = (string) file_get_contents(dirname($root) . '/intranet/js/alumnes-pagaments-compartits.js');
        foreach (['InternalApiAuthenticator', 'reconcile_roles', 'ManualSharedReceiptPreviewService'] as $token) {
            Assert::stringContainsString($token, $api);
        }
        foreach (["IntranetMutationCsrf::token('shared_receipt')", 'LegacyInvoiceMutationAuthorization::assertCanEdit'] as $token) {
            Assert::stringContainsString($token, $html);
        }
        foreach (["IntranetMutationCsrf::assertValid('shared_receipt'", 'previewOrderedSharedReceipt'] as $token) {
            Assert::stringContainsString($token, $ajax);
        }
        foreach (['validatedDraft', 'suggestInvoices', 'idempotency_reused', 'X-CSRF-Token'] as $token) {
            Assert::stringContainsString($token, $script);
        }
        if (str_contains($script, 'allocations:') || str_contains($script, 'ownership_basis:')) {
            Assert::fail('Browser must not dictate shared allocation amounts or fund ownership');
        }
    }

    private function withEnv(string $env, callable $fn): void
    {
        $before = getenv('SIF_ENV');
        putenv('SIF_ENV=' . $env);
        try {
            $fn();
        } finally {
            if ($before === false) {
                putenv('SIF_ENV');
            } else {
                putenv('SIF_ENV=' . $before);
            }
        }
    }
}

final class ManualSharedPreviewReadOnlyPdo extends PDO
{
    public const INVOICE_A = '11111111-1111-4111-8111-111111111111';
    public const INVOICE_B = '33333333-3333-4333-8333-333333333333';
    public const OPERATION = '22222222-2222-4222-8222-222222222222';
    public int $mutations = 0;

    public function __construct(private string $database) {}

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if ($query !== 'SELECT DATABASE()') {
            $this->mutations++;
            throw new \LogicException('Preview attempted non-allowlisted SQL');
        }
        return new ManualSharedPreviewReadOnlyStatement($query, $this->database);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_starts_with(ltrim($query), 'SELECT ')) {
            $this->mutations++;
            throw new \LogicException('Preview attempted to write');
        }
        if (str_contains($query, 'FOR UPDATE')) {
            $this->mutations++;
            throw new \LogicException('Preview attempted to lock fiscal data');
        }
        return new ManualSharedPreviewReadOnlyStatement($query, $this->database);
    }
}

final class ManualSharedPreviewReadOnlyStatement extends PDOStatement
{
    private array $params = [];

    public function __construct(private string $sql, private string $database) {}

    public function execute(?array $params = null): bool
    {
        $this->params = $params ?? [];
        return true;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->database;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if (str_contains($this->sql, 'SELECT DISTINCT co.UUID_OPERATION')) {
            return [[
                'UUID_OPERATION' => ManualSharedPreviewReadOnlyPdo::OPERATION,
                'SOURCE_TYPE' => 'GRUP_INVOICE',
                'SOURCE_ID' => 'IDPAG:950',
                'PRODUCT_TYPE' => 'GRUP',
            ]];
        }
        if (str_contains($this->sql, 'SELECT f.UUID_FACTURA')) {
            return [
                $this->line(ManualSharedPreviewReadOnlyPdo::INVOICE_B, 102, '110'),
                $this->line(ManualSharedPreviewReadOnlyPdo::INVOICE_A, 101, '100'),
            ];
        }
        if (str_contains($this->sql, 'FROM payment_allocation')) {
            return ($this->params[0] ?? '') === ManualSharedPreviewReadOnlyPdo::INVOICE_A
                ? [['ESTAT' => 'CONFIRMED', 'TIPUS_MOVIMENT' => 'CHARGE', 'IMPORT_ASSIGNAT' => '80.00']]
                : [];
        }
        throw new \LogicException('Unexpected SELECT in read-only fake');
    }

    private function line(string $uuid, int $line, string $inscription): array
    {
        return [
            'UUID_FACTURA' => $uuid,
            'NUM_VISIBLE' => 'DEV-' . $line,
            'ESTAT_FACTURA' => 'ISSUED',
            'TIPUS_FACTURA' => 'F1',
            'TIPUS_SERIE' => 'F',
            'TOTAL' => '100.00',
            'LINE_ID' => $line,
            'LINE_SOURCE_TYPE' => 'INSCRIPCIO',
            'ID_INSC' => $inscription,
            'LINKED_AMOUNT' => '100.00',
        ];
    }
}
