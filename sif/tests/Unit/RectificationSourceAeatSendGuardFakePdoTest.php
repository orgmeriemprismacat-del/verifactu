<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use PDO;
use PDOStatement;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FiscalCorrectionSourceFingerprint;
use Prisma\Sif\Service\RectificationSourceAeatSendGuard;
use Prisma\Sif\Tests\Support\Assert;

/**
 * DB-driver-independent tests of the REAL UC-005 send guard.
 *
 * Fake PDO only models SELECT return values. It does not prove MySQL
 * transactions, locks, collations, or queue transport.
 */
final class RectificationSourceAeatSendGuardFakePdoTest
{
    private const R_UUID = '11111111-1111-4111-8111-111111111111';
    private const F_UUID = '22222222-2222-4222-8222-222222222222';

    private function invoice(string $status = 'ACCEPTED'): array
    {
        return [
            'UUID_FACTURA' => self::F_UUID,
            'ESTAT_FACTURA' => 'RECTIFIED',
            'ESTAT_AEAT' => $status,
            'TIPUS_FACTURA' => 'F1',
            'TIPUS_SERIE' => 'A',
            'BILLING_NOM_RAO' => 'Original',
            'TOTAL' => '100.00',
        ];
    }

    private function record(string $status = 'ACCEPTED'): array
    {
        return [
            'UUID_FACTURA' => self::F_UUID,
            'TIPUS_REGISTRE' => 'ALTA',
            'ESTAT_AEAT' => $status,
            'HASH_FACT' => str_repeat('a', 64),
            'PAYLOAD_JSON' => '{"aeat":{"type":"F1"}}',
            'FISCAL_ORDER' => 1,
        ];
    }

    private function db(
        ?array $invoice = null,
        ?array $record = null,
        mixed $linkedUuid = self::F_UUID,
        mixed $changeset = null
    ): Uc005FakePdo {
        $invoice ??= $this->invoice();
        $record ??= $this->record();
        if ($changeset === null) {
            $hash = (new FiscalCorrectionSourceFingerprint())->calculate($invoice, $record);
            $changeset = json_encode([
                'classification' => ['source_fingerprint' => $hash],
            ], JSON_THROW_ON_ERROR);
        }

        return new Uc005FakePdo($invoice, $record, $linkedUuid, $changeset);
    }

    public function testAcceptedOriginalCanPassTheSendGuard(): void
    {
        (new RectificationSourceAeatSendGuard())->assertSendable(
            $this->db(),
            self::R_UUID
        );
    }

    public function testAcceptedWithErrorsCanPassTheSendGuard(): void
    {
        $db = $this->db($this->invoice('ACCEPTED_WITH_ERRORS'), $this->record('ACCEPTED_WITH_ERRORS'));
        (new RectificationSourceAeatSendGuard())->assertSendable($db, self::R_UUID);
    }

    public function testUnrelatedQueueItemDoesNotRequireUc005Confirmation(): void
    {
        $db = $this->db(linkedUuid: false);
        (new RectificationSourceAeatSendGuard())->assertSendable($db, self::R_UUID);
        Assert::same(2, count($db->queries));
    }

    public function testUnlinkedR1CannotBypassUc005SourceEvidence(): void
    {
        $db = $this->db(linkedUuid: false);
        $db->invoice['TIPUS_FACTURA'] = 'R1';
        Assert::throws(
            SifException::class,
            fn () => (new RectificationSourceAeatSendGuard())->assertSendable($db, self::R_UUID),
            409
        );
    }

    public function testUnlinkedR4CannotBypassUc005SourceEvidence(): void
    {
        $db = $this->db(linkedUuid: false);
        $db->invoice['TIPUS_FACTURA'] = 'R4';
        Assert::throws(
            SifException::class,
            fn () => (new RectificationSourceAeatSendGuard())->assertSendable($db, self::R_UUID),
            409
        );
    }

    public function testUnlinkedOrdinaryF2DoesNotRequireUc005Confirmation(): void
    {
        $db = $this->db(linkedUuid: false);
        $db->invoice['TIPUS_FACTURA'] = 'F2';
        (new RectificationSourceAeatSendGuard())->assertSendable($db, self::R_UUID);
        Assert::same(2, count($db->queries));
    }

    public function testUnlinkedOutOfScopeF3FailsClosedBeforeAeat(): void
    {
        $db = $this->db(linkedUuid: false);
        $db->invoice['TIPUS_FACTURA'] = 'F3';
        Assert::throws(
            SifException::class,
            fn () => (new RectificationSourceAeatSendGuard())->assertSendable($db, self::R_UUID),
            409
        );
        Assert::same(2, count($db->queries));
    }

    public function testUnlinkedUnknownInvoiceTypeFailsClosed(): void
    {
        $db = $this->db(linkedUuid: false);
        $db->invoice['TIPUS_FACTURA'] = 'UNKNOWN';
        Assert::throws(
            SifException::class,
            fn () => (new RectificationSourceAeatSendGuard())->assertSendable($db, self::R_UUID),
            409
        );
    }

    public function testUnlinkedMissingInvoiceFailsClosed(): void
    {
        $db = $this->db(linkedUuid: false);
        $db->invoice = null;
        Assert::throws(
            SifException::class,
            fn () => (new RectificationSourceAeatSendGuard())->assertSendable($db, self::R_UUID),
            409
        );
    }

    public function testSelfReferentialRectificationSourceIsBlockedBeforeAeat(): void
    {
        // A corrupted factura_rectificacio relation R -> R must never pass,
        // even if the mocked source carries an otherwise accepted AEAT state.
        $db = $this->db(linkedUuid: self::R_UUID);
        Assert::throws(
            SifException::class,
            fn () => (new RectificationSourceAeatSendGuard())->assertSendable($db, self::R_UUID),
            409
        );
        Assert::same(1, count($db->queries));
    }

    public function testCaseVariantSelfReferenceIsBlocked(): void
    {
        $db = $this->db(linkedUuid: strtoupper(self::R_UUID));
        Assert::throws(
            SifException::class,
            fn () => (new RectificationSourceAeatSendGuard())->assertSendable($db, self::R_UUID),
            409
        );
        Assert::same(1, count($db->queries));
    }

    public function testPendingOriginalIsBlocked(): void
    {
        $db = $this->db($this->invoice('PENDING'), $this->record('PENDING'));
        Assert::throws(SifException::class, fn () =>
            (new RectificationSourceAeatSendGuard())->assertSendable($db, self::R_UUID), 409);
    }

    public function testRejectedOriginalIsBlocked(): void
    {
        $db = $this->db($this->invoice('REJECTED'), $this->record('REJECTED'));
        Assert::throws(SifException::class, fn () =>
            (new RectificationSourceAeatSendGuard())->assertSendable($db, self::R_UUID), 409);
    }

    public function testDivergentAeatStateIsBlocked(): void
    {
        $db = $this->db($this->invoice('ACCEPTED'), $this->record('PENDING'));
        Assert::throws(SifException::class, fn () =>
            (new RectificationSourceAeatSendGuard())->assertSendable($db, self::R_UUID), 409);
    }

    public function testNonAltaRecordIsBlocked(): void
    {
        $record = $this->record();
        $record['TIPUS_REGISTRE'] = 'ANULACION';
        $db = $this->db($this->invoice(), $record);
        Assert::throws(SifException::class, fn () =>
            (new RectificationSourceAeatSendGuard())->assertSendable($db, self::R_UUID), 409);
    }

    public function testMissingSourceInvoiceIsBlocked(): void
    {
        $db = $this->db();
        $db->invoice = null;
        Assert::throws(SifException::class, fn () =>
            (new RectificationSourceAeatSendGuard())->assertSendable($db, self::R_UUID), 409);
    }

    public function testMissingConfirmationEvidenceIsBlocked(): void
    {
        $db = $this->db(changeset: false);
        Assert::throws(SifException::class, fn () =>
            (new RectificationSourceAeatSendGuard())->assertSendable($db, self::R_UUID), 409);
    }

    public function testMalformedConfirmationEvidenceIsBlocked(): void
    {
        $db = $this->db(changeset: '{invalid json');
        Assert::throws(SifException::class, fn () =>
            (new RectificationSourceAeatSendGuard())->assertSendable($db, self::R_UUID), 409);
    }

    public function testMissingSourceFingerprintIsBlocked(): void
    {
        $db = $this->db(changeset: '{"classification":{}}');
        Assert::throws(SifException::class, fn () =>
            (new RectificationSourceAeatSendGuard())->assertSendable($db, self::R_UUID), 409);
    }

    public function testPostConfirmationBillingMutationIsBlocked(): void
    {
        $db = $this->db();
        $db->invoice['BILLING_NOM_RAO'] = 'Altered after approval';
        Assert::throws(SifException::class, fn () =>
            (new RectificationSourceAeatSendGuard())->assertSendable($db, self::R_UUID), 409);
    }

    public function testRectificationUuidIsRequired(): void
    {
        Assert::throws(SifException::class, fn () =>
            (new RectificationSourceAeatSendGuard())->assertSendable($this->db(), '  '), 422);
    }
}

final class Uc005FakePdo extends PDO
{
    /** @var list<string> */
    public array $queries = [];

    public function __construct(
        public ?array $invoice,
        public ?array $record,
        public mixed $linkedUuid,
        public mixed $changeset
    ) {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->queries[] = $query;

        if (str_contains($query, 'FROM factura_rectificacio')) {
            return new Uc005FakeStatement($this->linkedUuid, false);
        }
        if (str_contains($query, 'FROM factura_registres')) {
            return new Uc005FakeStatement(false, $this->record);
        }
        if (str_contains($query, 'FROM sif_audit_event')) {
            return new Uc005FakeStatement($this->changeset, false);
        }
        if (str_contains($query, 'FROM factura ')) {
            return new Uc005FakeStatement(false, $this->invoice);
        }

        throw new \RuntimeException('Unexpected UC-005 SQL: ' . $query);
    }
}

final class Uc005FakeStatement extends PDOStatement
{
    public function __construct(private mixed $column, private mixed $row)
    {
    }

    public function execute(?array $params = null): bool
    {
        return true;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->column;
    }

    public function fetch(
        int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        return $this->row ?? false;
    }
}
