<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\VerifiedSharedIntentRetirementService;
use Prisma\Sif\Tests\Support\Assert;

/** Complete shared coverage reader and service, PDO row simulation; not MySQL. */
final class Uc112VerifiedSharedIntentRetirementTest
{
    public function testFirstGroupAttemptRetiresWithoutCreatingAnInvoice(): void
    {
        $db = $this->database('GRUP');
        $this->apply($db);
        Assert::same('CANCELLED', $db->intent['STATUS']);
        Assert::same(null, $db->operation['UUID_INTENT']);
        Assert::same('READY_FOR_INVOICE', $db->operation['STATUS']);
        Assert::same(null, $db->operation['UUID_FACTURA']);
        Assert::same([], $db->locks);
    }

    public function testFirstPackAttemptRetiresWithoutChangingItsSnapshot(): void
    {
        $db = $this->database('PACK'); $old = $db->intent['SNAPSHOT_JSON'];
        $this->apply($db);
        Assert::same($old, $db->intent['SNAPSHOT_JSON']);
        Assert::same('INTENT_CREATED', $db->operation['STATUS']);
    }

    public function testLaterGroupFractionPreservesPreviousInvoiceAndCharge(): void
    {
        $db = $this->database('GRUP', true);
        $before = [$db->operation, $db->payments, $db->fiscal];
        $this->apply($db);
        Assert::same($before, [$db->operation, $db->payments, $db->fiscal]);
        Assert::same(2, $db->writes); // ledger + old intent only, historical pointer unchanged
    }

    public function testLaterPackFractionPreservesPreviousInvoiceAndCharge(): void
    {
        $db = $this->database('PACK', true); $before = $db->operation;
        $this->apply($db);
        Assert::same($before, $db->operation);
        Assert::same('50.00', $db->payments[0]['IMPORT_ASSIGNAT']);
    }

    public function testPreissuedButUnpaidInvoiceIsPreserved(): void
    {
        $db = $this->database('GRUP', true);
        $db->payments = [];
        $db->operation['UUID_INTENT'] = $db->intent['UUID_INTENT'];
        $this->changeSnapshot($db, function (array $s): array {
            $s['payment']['paid_before'] = '0.00'; return $s;
        });
        $db->intent['SOURCE_ID'] = 'IDPAG:42|PAID_BEFORE:0';
        $invoice = $db->operation['UUID_FACTURA'];
        $this->apply($db);
        Assert::same($invoice, $db->operation['UUID_FACTURA']);
        Assert::same(null, $db->operation['UUID_INTENT']);
        Assert::same('INVOICED', $db->operation['STATUS']);
    }

    public function testPreviewHasNoMoneyOrCommercialWrites(): void
    {
        $db = $this->database('PACK', true); $before = $db->state();
        $r = (new VerifiedSharedIntentRetirementService())->retire($db, $this->proof(), 'finance-test');
        Assert::same(true, $r['dry_run']); Assert::same($before, $db->state());
        Assert::same(0, $db->writes);
    }

    public function testGroupFiscalPaymentChangedAfterSnapshotIsRejected(): void
    {
        $db = $this->database('GRUP', true); $db->payments[0]['IMPORT_ASSIGNAT'] = '60.00';
        $this->rejects($db);
    }

    public function testPackFiscalPaymentChangedAfterSnapshotIsRejected(): void
    {
        $db = $this->database('PACK', true); $db->payments[0]['IMPORT_ASSIGNAT'] = '60.00';
        $this->rejects($db);
    }

    public function testUnknownSnapshotOperationCannotBeRetired(): void
    {
        $db = $this->database('GRUP');
        $this->changeSnapshot($db, function (array $s): array { $s['operation']['uuid'] = 'invalid'; return $s; });
        $this->rejects($db);
    }

    public function testForeignIdpagInFrozenSnapshotIsRejected(): void
    {
        $db = $this->database('GRUP');
        $this->changeSnapshot($db, function (array $s): array { $s['payment']['idpag'] = 99; return $s; });
        $this->rejects($db);
    }

    public function testForeignPackOrGroupCommercialScopeIsRejected(): void
    {
        foreach (['GRUP', 'PACK'] as $type) {
            $db = $this->database($type); $db->operation['SOURCE_ID'] = 'IDPAG:99';
            $this->rejects($db);
        }
    }

    public function testSnapshotGroupReceiptStateMustMatchSourceKey(): void
    {
        $db = $this->database('GRUP', true); $db->intent['SOURCE_ID'] = 'IDPAG:42|PAID_BEFORE:0';
        $this->rejects($db);
    }

    public function testAnotherPendingReceiptForSameIdpagBlocksRetirement(): void
    {
        $db = $this->database('GRUP'); $db->ambiguous = true;
        $this->rejects($db);
    }

    public function testAnyTargetCallbackBlocksSharedRetirement(): void
    {
        $db = $this->database('PACK'); $db->blocked = 'redsys_notifications'; $this->rejects($db);
    }

    public function testTargetChargeCannotBeRetiredAsUnpaid(): void
    {
        $db = $this->database('GRUP', true); $db->blocked = 'payment_transaction'; $this->rejects($db);
    }

    public function testRectifiedOrUnissuedCoverageBlocksRetirement(): void
    {
        $db = $this->database('PACK', true); $db->fiscal['HAS_RECTIFICATION'] = 1; $this->rejects($db);
        $db = $this->database('GRUP', true); $db->fiscal['ESTAT_FACTURA'] = 'CANCELLED'; $this->rejects($db);
    }

    public function testRefundOrOverallocatedHistoricalLedgerRequiresReview(): void
    {
        $db = $this->database('GRUP', true); $db->payments[0]['TIPUS_MOVIMENT'] = 'REFUND'; $this->rejects($db);
        $db = $this->database('PACK', true); $db->payments[0]['IMPORT_ASSIGNAT'] = '201.00'; $this->rejects($db);
    }

    public function testCommercialAndFiscalLineTotalsMustReconcile(): void
    {
        $db = $this->database('GRUP', true); $db->operation['NET_AMOUNT'] = '201.00'; $this->rejects($db);
        $db = $this->database('PACK', true); $db->links[0]['LINKED_AMOUNT'] = '101.00'; $this->rejects($db);
    }

    public function testCancelledCommercialOperationDoesNotReopen(): void
    {
        $db = $this->database('GRUP'); $db->operation['STATUS'] = 'CANCELLED'; $this->rejects($db);
    }

    public function testSameProofReplaysAndChangedEvidenceCannotMutateIt(): void
    {
        $db = $this->database('PACK', true); $this->apply($db); $before = $db->state();
        Assert::same(true, $this->apply($db)['idempotency_reused']);
        Assert::same($before, $db->state());
        $proof = $this->proof(); $proof['bank_reference'] = 'changed';
        Assert::throws(SifException::class, fn () => (new VerifiedSharedIntentRetirementService())->retire($db, $proof, 'finance-test', true), 409);
    }

    public function testSharedReplayRefusesLateBankEvidenceWithoutChangingHistoricalInvoices(): void
    {
        foreach (['GRUP', 'PACK'] as $source) {
            foreach ([
                'redsys_signed_callback_evidence',
                'redsys_notifications',
                'payment_transaction',
                'payment_external_receipt_claim',
                'redsys_callback_queue',
            ] as $table) {
                $db = $this->database($source, true);
                $this->apply($db);
                $before = $db->state();
                $db->blocked = $table;
                Assert::throws(SifException::class, fn () => $this->apply($db), 409);
                Assert::same($before, $db->state());
                Assert::same(2, $db->writes);
                Assert::same([], $db->locks);
            }
        }
    }

    public function testSharedRetirementReplayRejectsForeignLedgerIdentity(): void
    {
        foreach (['GRUP', 'PACK'] as $source) {
            foreach ([
                'DS_ORDER' => '9999Other',
                'UUID_OPERATION' => '33333333-3333-4333-8333-333333333333',
                'IDPAG' => 99,
                'SOURCE_TYPE' => 'OTHER',
                'SOURCE_ID' => 'UNKNOWN',
            ] as $column => $bad) {
                $db = $this->database($source, true);
                $this->apply($db);
                $db->retired[$column] = $bad;
                $this->rejects($db);
                Assert::same(2, $db->writes);
            }
        }
    }

    public function testPointerReleaseFailureRollsBackRetirementAndIntent(): void
    {
        $db = $this->database('GRUP'); $db->failRelease = true; $this->rejects($db);
        Assert::same(null, $db->retired); Assert::same('PENDING', $db->intent['STATUS']);
    }

    public function testPackRecoveryLookupIsScopedToItsPurchasersIdpag(): void
    {
        $db = $this->database('PACK'); $repo = new RedsysPaymentIntentRepository();
        Assert::same([], $repo->findUnnotifiedBySource($db, 'PACK', '77', true, 99, true));
        Assert::same(1, count($repo->findUnnotifiedBySource($db, 'PACK', '77', true, 42, true)));
        $this->apply($db);
        Assert::same([], $repo->findUnnotifiedBySource($db, 'PACK', '77', true, 42, true));
    }

    public function testFractionalIdpagCannotBeCoercedIntoThePayerScope(): void
    {
        $db = $this->database('GRUP');
        $this->changeSnapshot($db, function (array $s): array { $s['payment']['idpag'] = '42.9'; return $s; });
        $this->rejects($db);
    }

    public function testMissingFiscalEngineOrCompetingInitialPointerBlocksRecovery(): void
    {
        $db = $this->database('PACK'); $db->missingEngineTable = 'payment_allocation'; $this->rejects($db);
        $db = $this->database('GRUP'); $db->operation['UUID_INTENT'] = 'competing'; $this->rejects($db);
    }

    public function testOriginalFullPackProducerShapeCanRecoverWithoutInventingPaymentBlock(): void
    {
        $db = $this->legacyPack(); $snapshot = $db->intent['SNAPSHOT_JSON'];
        $this->apply($db);
        Assert::same('CANCELLED', $db->intent['STATUS']);
        Assert::same($snapshot, $db->intent['SNAPSHOT_JSON']);
        Assert::same(null, $db->operation['UUID_INTENT']);
    }

    public function testMissingPaymentBlockCannotHideFractionForeignPayerOrAlteredItems(): void
    {
        $db = $this->legacyPack(); $db->intent['EXPECTED_AMOUNT'] = '150.00'; $this->rejects($db);
        foreach (['IDPAG', 'TOTAL', 'ID', 'operation_line_uuid'] as $field) {
            $db = $this->legacyPack();
            $this->changeSnapshot($db, function (array $s) use ($field): array {
                if ($field === 'operation_line_uuid') $s['items'][1][$field] = $s['items'][0][$field];
                else $s['items'][1]['inscription'][$field] = $field === 'ID' ? 1 : '99';
                return $s;
            });
            $this->rejects($db);
        }
        $db = $this->database('PACK', true);
        $this->changeSnapshot($db, function (array $s): array { unset($s['payment']); return $s; });
        $this->rejects($db);
    }

    /**
     * Shared receipts must not permit a changed bank amount, currency,
     * terminal or expiry after the first read, even when a previous F1
     * and confirmed allocations must otherwise remain untouched.
     */
    public function testFrozenSharedTermsDriftingBeforeLockedReadFailClosed(): void
    {
        foreach (['GRUP', 'PACK'] as $channel) {
            $initial = $this->database($channel, true);
            $snapshot = json_decode($initial->intent['SNAPSHOT_JSON'], true);
            $snapshot['price_revision'] = 'changed-after-checkout';
            foreach ([
                ['SNAPSHOT_JSON' => json_encode($snapshot, JSON_THROW_ON_ERROR)],
                ['EXPIRES_AT' => '2000-01-02 00:00:00'],
                ['EXPECTED_AMOUNT' => '140.00'],
                ['CURRENCY' => 'USD'],
                ['TERMINAL' => '2'],
            ] as $change) {
                $db = $this->database($channel, true);
                $db->intent['CURRENCY'] = 'EUR';
                $db->intent['TERMINAL'] = '1';
                $db->concurrentIntentChangeOnSourceLock = $change;
                Assert::throws(SifException::class, fn () => $this->apply($db), 409);
                Assert::same(0, $db->writes);
                Assert::same(null, $db->retired);
                Assert::same([], $db->locks);
                Assert::same(false, $db->inTransaction());
            }
        }
    }

    private function legacyPack(): Uc112SharedRetirementPdo
    {
        $db = $this->database('PACK'); $db->intent['EXPECTED_AMOUNT'] = '200.00';
        $s = json_decode($db->intent['SNAPSHOT_JSON'], true);
        unset($s['payment'], $s['legacy_paid_before'], $s['legacy_pending_amount']);
        foreach ($db->lines as $index => $line) {
            $s['items'][] = ['ordinal' => $index + 1, 'operation_line_uuid' => $line['UUID_LINE'],
                'inscription' => ['ID' => $index + 1, 'IDPAG' => 42, 'TOTAL' => '100.00']];
        }
        $db->intent['SNAPSHOT_JSON'] = json_encode($s);
        return $db;
    }

    private function proof(): array
    {
        return ['ds_order' => '1120Retired', 'bank_verified_unpaid' => true, 'bank_final_closed' => true,
            'evidence_sha256' => str_repeat('a', 64), 'bank_reference' => 'SYNTHETIC-SHARED-CLOSURE',
            'verified_at' => '2001-01-01 00:00:00'];
    }
    private function apply(Uc112SharedRetirementPdo $db): array
    {
        return (new VerifiedSharedIntentRetirementService())->retire($db, $this->proof(), 'finance-test', true);
    }
    private function rejects(Uc112SharedRetirementPdo $db): void
    {
        $before = $db->state();
        Assert::throws(SifException::class, fn () => $this->apply($db), 409);
        Assert::same($before, $db->state()); Assert::same([], $db->locks);
    }
    private function changeSnapshot(Uc112SharedRetirementPdo $db, callable $change): void
    {
        $db->intent['SNAPSHOT_JSON'] = json_encode($change(json_decode($db->intent['SNAPSHOT_JSON'], true)));
    }
    private function database(string $type, bool $prior = false): Uc112SharedRetirementPdo
    {
        $db = new Uc112SharedRetirementPdo();
        $db->intent['SOURCE_TYPE'] = $type;
        $paid = $prior ? '50.00' : '0.00';
        $db->intent['SOURCE_ID'] = $type === 'PACK' ? '77' : 'IDPAG:42|PAID_BEFORE:' . ($prior ? '5000' : '0');
        $db->intent['EXPECTED_AMOUNT'] = '150.00';
        $db->operation['SOURCE_TYPE'] = $type === 'PACK' ? 'PACK_PAYMENT' : 'GRUP_INVOICE';
        $db->operation['SOURCE_ID'] = $type === 'PACK' ? 'IDPAG:42|PACK:77' : 'IDPAG:42';
        $db->operation['NET_AMOUNT'] = '200.00';
        $db->operation['STATUS'] = $prior ? 'INVOICED' : ($type === 'PACK' ? 'INTENT_CREATED' : 'READY_FOR_INVOICE');
        $snapshot = ['operation' => ['uuid' => $db->operation['UUID_OPERATION']],
            'payment' => ['idpag' => 42, 'amount' => '150.00', 'total' => '200.00', 'paid_before' => $paid],
            'pack' => ['ID_PACK' => 77], 'legacy_paid_before' => $paid,
            'legacy_pending_amount' => $prior ? '150.00' : '200.00'];
        $db->intent['SNAPSHOT_JSON'] = json_encode($snapshot);
        if ($prior) {
            $uuid = '33333333-3333-4333-8333-333333333333';
            $db->operation['UUID_FACTURA'] = $uuid;
            $db->operation['UUID_INTENT'] = 'historical-first-intent';
            foreach ($db->lines as $k => $line) {
                $db->links[] = ['UUID_LINE' => $line['UUID_LINE'], 'FACTURA_LINE_ID' => $k + 1,
                    'LINK_TYPE' => 'MATERIALISED_AS', 'LINKED_AMOUNT' => '100.00',
                    'UUID_FACTURA' => $uuid, 'FISCAL_LINE_TOTAL' => '100.00',
                    'FISCAL_SOURCE_TYPE' => 'INSCRIPCIO', 'FISCAL_SOURCE_ID' => $k + 1];
            }
            $db->payments = [['TIPUS_MOVIMENT' => 'CHARGE', 'ESTAT' => 'CONFIRMED', 'IMPORT_ASSIGNAT' => '50.00']];
        }
        return $db;
    }
}

final class Uc112SharedRetirementPdo extends Uc112RetirementPdo
{
    public array $lines = [
        ['UUID_LINE' => '44444444-4444-4444-8444-444444444444', 'NET_AMOUNT' => '100.00'],
        ['UUID_LINE' => '55555555-5555-4555-8555-555555555555', 'NET_AMOUNT' => '100.00'],
    ];
    public array $links = [], $payments = [];
    public array $fiscal = ['TOTAL' => '200.00', 'ESTAT_FACTURA' => 'ISSUED', 'TIPUS_FACTURA' => 'F1',
        'BILLING_NIF_CIF' => 'SYNTHETIC', 'ISSUE_ORDER' => 1, 'HAS_RECTIFICATION' => 0];
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $this->queries[] = $query; return new Uc112SharedRetirementStatement($this, $query);
    }
}

final class Uc112SharedRetirementStatement extends \PDOStatement
{
    private Uc112RetirementStatement $base;
    private array $params = [];
    public function __construct(private Uc112SharedRetirementPdo $db, private string $sql)
    {
        $this->base = new Uc112RetirementStatement($db, $sql);
    }
    public function execute(?array $params = null): bool
    {
        $this->params = $params ?? []; $status = $this->db->operation['STATUS'];
        $result = $this->base->execute($params);
        if (str_starts_with($this->sql, 'UPDATE commercial_operation') && !str_contains($this->sql, 'SET UUID_INTENT = NULL, STATUS')) {
            $this->db->operation['STATUS'] = $status;
        }
        return $result;
    }
    public function fetchColumn(int $column = 0): mixed { return $this->base->fetchColumn($column); }
    public function rowCount(): int { return $this->base->rowCount(); }
    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (str_contains($this->sql, 'FROM factura f')) return $this->db->fiscal;
        return $this->base->fetch($mode, $cursorOrientation, $cursorOffset);
    }
    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if (str_contains($this->sql, 'FROM commercial_operation_line col')) return $this->db->links;
        if (str_contains($this->sql, 'FROM commercial_operation_line')) return $this->db->lines;
        if (str_contains($this->sql, 'FROM payment_allocation')) return $this->db->payments;
        if (str_contains($this->sql, 'FROM redsys_payment_intent')) {
            $i = $this->db->intent;
            if ($this->params[0] !== $i['SOURCE_TYPE']) return [];
            if (str_contains($this->sql, 'i.SOURCE_ID = ?') && $this->params[1] !== $i['SOURCE_ID']) return [];
            if (str_contains($this->sql, 'i.IDPAG = ?') && end($this->params) !== (int) $i['IDPAG']) return [];
            $r = $this->db->retired;
            if (str_contains($this->sql, 'NOT EXISTS') && $i['STATUS'] === 'CANCELLED' && $r
                && $r['SNAPSHOT_SHA256'] === hash('sha256', $i['SNAPSHOT_JSON'])) return [];
            return $this->db->ambiguous ? [$i, array_replace($i, ['UUID_INTENT' => 'other'])] : [$i];
        }
        return $this->base->fetchAll($mode, ...$args);
    }
}
