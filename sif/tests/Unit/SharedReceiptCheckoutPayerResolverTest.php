<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SharedReceiptCheckoutPayerResolver;
use Prisma\Sif\Tests\Support\Assert;

final class SharedReceiptCheckoutPayerResolverTest
{
    private const OPERATION = '11111111-1111-4111-8111-111111111111';

    private function fixture(string $source = 'GRUP', string $document = '12345678Z'): array
    {
        $snapshot = [
            'operation' => ['uuid' => self::OPERATION],
            'payment' => ['idpag' => 940, 'amount' => '80.00'],
            'items' => [
                ['inscription' => ['ID' => 702]],
                ['inscription' => ['ID' => 701]],
            ],
            'confirmed_billing' => ['name' => 'Receptor fiscal', 'nif' => 'B12345678'],
            'declared_payer' => [
                'name' => 'Pagador del checkout',
                'document' => $document,
                'source' => 'PAY_CHECKOUT_DECLARED',
            ],
            'billing_confirmed_at' => '2026-10-12T15:00:00Z',
        ];
        $scope = ['idpag' => 940, 'amount' => '80.00', 'inscription_ids' => [701, 702]];
        if ($source === 'PACK') {
            $snapshot['pack'] = ['ID_PACK' => 25];
            $snapshot['confirmed_pack_scope'] = $scope + ['pack_id' => 25];
        } else {
            $snapshot['confirmed_group_scope'] = $scope;
        }
        $intent = [
            'DS_ORDER' => 'ORDER-00001',
            'SOURCE_TYPE' => $source,
            'IDPAG' => 940,
            'EXPECTED_AMOUNT' => '80.00',
            'SNAPSHOT_JSON' => json_encode($snapshot, JSON_THROW_ON_ERROR),
        ];
        $route = [
            'receipt_reference' => 'ORDER-00001',
            'source_type' => $source,
            'idpag' => 940,
            'uuid_operation' => self::OPERATION,
            'receipt_amount' => '80.00',
        ];
        $coverage = [['id_insc' => 701], ['id_insc' => 702]];
        return [$intent, $route, $coverage];
    }

    public function testGroupReadsOneDeclaredCheckoutPayerWithoutBankVerification(): void
    {
        [$intent, $route, $coverage] = $this->fixture();
        $result = (new SharedReceiptCheckoutPayerResolver())->fromFrozenIntent($intent, $route, $coverage);
        Assert::same('PERSON', $result['payer']['type']);
        Assert::same('DOC-SHA256:' . hash('sha256', '12345678Z'), $result['payer']['ref']);
        Assert::same([701, 702], array_keys($result['owners']));
        Assert::same('DIRECT', $result['owners'][701]['ownership_basis']);
        Assert::same($result['payer']['ref'], $result['owners'][702]['ref']);
        Assert::matchesRegularExpression(
            '/^PAY_CHECKOUT_DECLARED\|SHA256:[a-f0-9]{64}$/D',
            $result['owners'][701]['evidence_ref']
        );
    }

    public function testPackFractionCanHaveOnlyFirstEnrollmentInFiscalCoverage(): void
    {
        [$intent, $route, $coverage] = $this->fixture('PACK');
        $result = (new SharedReceiptCheckoutPayerResolver())->fromFrozenIntent(
            $intent, $route, [$coverage[0]]
        );
        Assert::same([701, 702], array_keys($result['owners']));
    }

    public function testEntityPayerStaysDifferentFromFiscalRecipient(): void
    {
        [$intent, $route, $coverage] = $this->fixture('GRUP', 'B12345678');
        $result = (new SharedReceiptCheckoutPayerResolver())->fromFrozenIntent($intent, $route, $coverage);
        Assert::same('ENTITY', $result['payer']['type']);
        Assert::same('DOC-SHA256:' . hash('sha256', 'B12345678'), $result['owners'][701]['ref']);
    }

    public function testChangedConfirmedScopeOrReceiptFailsClosed(): void
    {
        [$intent, $route, $coverage] = $this->fixture();
        $route['receipt_amount'] = '79.00';
        Assert::throws(SifException::class, fn () =>
            (new SharedReceiptCheckoutPayerResolver())->fromFrozenIntent($intent, $route, $coverage));
        [$intent, $route, $coverage] = $this->fixture();
        $snapshot = json_decode($intent['SNAPSHOT_JSON'], true);
        $snapshot['confirmed_group_scope']['inscription_ids'] = [702];
        $intent['SNAPSHOT_JSON'] = json_encode($snapshot, JSON_THROW_ON_ERROR);
        Assert::throws(SifException::class, fn () =>
            (new SharedReceiptCheckoutPayerResolver())->fromFrozenIntent($intent, $route, $coverage));
    }

    public function testForeignEnrollmentAndMissingCheckoutIdentityFailClosed(): void
    {
        [$intent, $route, $coverage] = $this->fixture();
        Assert::throws(SifException::class, fn () =>
            (new SharedReceiptCheckoutPayerResolver())->fromFrozenIntent(
                $intent, $route, [['id_insc' => 999]]
            ));
        $snapshot = json_decode($intent['SNAPSHOT_JSON'], true);
        unset($snapshot['declared_payer']);
        $intent['SNAPSHOT_JSON'] = json_encode($snapshot, JSON_THROW_ON_ERROR);
        Assert::throws(SifException::class, fn () =>
            (new SharedReceiptCheckoutPayerResolver())->fromFrozenIntent($intent, $route, $coverage));
    }

    public function testUnsupportedDocumentDoesNotGetInventedEntityType(): void
    {
        [$intent, $route, $coverage] = $this->fixture('GRUP', 'FOREIGN123');
        Assert::throws(SifException::class, fn () =>
            (new SharedReceiptCheckoutPayerResolver())->fromFrozenIntent($intent, $route, $coverage));
    }

    public function testConfirmedPayerCannotFallBackWhenFiscalConfirmationMissing(): void
    {
        [$intent, $route, $coverage] = $this->fixture('PACK');
        $snapshot = json_decode($intent['SNAPSHOT_JSON'], true);
        unset($snapshot['confirmed_billing']);
        $intent['SNAPSHOT_JSON'] = json_encode($snapshot, JSON_THROW_ON_ERROR);
        Assert::throws(SifException::class, fn () =>
            (new SharedReceiptCheckoutPayerResolver())->fromFrozenIntent(
                $intent, $route, $coverage
            ));
    }

    public function testWrongOperationAndSourceAreNotAccepted(): void
    {
        [$intent, $route, $coverage] = $this->fixture('GRUP');
        $route['uuid_operation'] = '22222222-2222-4222-8222-222222222222';
        Assert::throws(SifException::class, fn () =>
            (new SharedReceiptCheckoutPayerResolver())->fromFrozenIntent(
                $intent, $route, $coverage
            ));
        [$intent, $route, $coverage] = $this->fixture('GRUP');
        $intent['SOURCE_TYPE'] = 'PACK';
        Assert::throws(SifException::class, fn () =>
            (new SharedReceiptCheckoutPayerResolver())->fromFrozenIntent(
                $intent, $route, $coverage
            ));
    }

    public function testTwoPackInstallmentsKeepDifferentPayersByOriginalOrder(): void
    {
        [$firstIntent, $firstRoute, $coverage] = $this->fixture('PACK');
        $resolver = new SharedReceiptCheckoutPayerResolver();
        $first = $resolver->fromFrozenIntent($firstIntent, $firstRoute, $coverage);

        // Same fiscal operation and enrollment set, but a different Redsys
        // receipt with a separately declared online payer.
        $secondIntent = $firstIntent;
        $secondRoute = $firstRoute;
        $secondIntent['DS_ORDER'] = 'ORDER-00002';
        $secondRoute['receipt_reference'] = 'ORDER-00002';
        $snapshot = json_decode($secondIntent['SNAPSHOT_JSON'], true);
        $snapshot['declared_payer']['name'] = 'Escola Pagadora';
        $snapshot['declared_payer']['document'] = 'B12345678';
        $secondIntent['SNAPSHOT_JSON'] = json_encode($snapshot, JSON_THROW_ON_ERROR);
        $second = $resolver->fromFrozenIntent($secondIntent, $secondRoute, $coverage);

        Assert::same('PERSON', $first['payer']['type']);
        Assert::same('ENTITY', $second['payer']['type']);
        Assert::notSame($first['payer']['ref'], $second['payer']['ref']);
        Assert::notSame($first['owners'][701]['evidence_ref'], $second['owners'][701]['evidence_ref']);
        Assert::same($first, $resolver->fromFrozenIntent($firstIntent, $firstRoute, $coverage));
    }

    private function persistedLot(array $resolution, array $route, int $enrollment): array
    {
        $payer = $resolution['payer'];
        $owner = $resolution['owners'][$enrollment];
        return [
            'ID_INSC_DESTI' => (string) $enrollment,
            'UUID_OPERATION' => $route['uuid_operation'],
            'CORRELATION_ID' => 'REDSYS|' . $route['receipt_reference'],
            'SOURCE_TYPE' => $route['source_type'],
            'PAYER_TYPE' => $payer['type'],
            'PAYER_REF' => $payer['ref'],
            'FUND_OWNER_TYPE' => $owner['type'],
            'FUND_OWNER_REF' => $owner['ref'],
            'OWNERSHIP_BASIS' => $owner['ownership_basis'],
            'EVIDENCE_REF' => $owner['evidence_ref'],
        ];
    }

    public function testConfirmedReplayChecksAllOriginalLotsEvenAcrossInvoices(): void
    {
        [$intent, $route, $coverage] = $this->fixture('PACK');
        $resolver = new SharedReceiptCheckoutPayerResolver();
        $expected = $resolver->fromFrozenIntent($intent, $route, $coverage);
        $rows = [
            $this->persistedLot($expected, $route, 701),
            $this->persistedLot($expected, $route, 701),
            $this->persistedLot($expected, $route, 702),
        ];
        $resolver->assertFrozenReplayOwners($intent, $route, $rows);
    }

    public function testReplayRejectsPayerChangedInExistingFundLot(): void
    {
        [$intent, $route, $coverage] = $this->fixture('PACK');
        $resolver = new SharedReceiptCheckoutPayerResolver();
        $original = $resolver->fromFrozenIntent($intent, $route, $coverage);
        $rows = [
            $this->persistedLot($original, $route, 701),
            $this->persistedLot($original, $route, 702),
        ];
        $rows[1]['PAYER_REF'] = 'DOC-SHA256:' . hash('sha256', 'B12345678');
        Assert::throws(SifException::class, fn () =>
            $resolver->assertFrozenReplayOwners($intent, $route, $rows), 409);
    }

    public function testReplayCannotClaimFundsFromAnotherOrderOrInscription(): void
    {
        [$intent, $route, $coverage] = $this->fixture('GRUP');
        $resolver = new SharedReceiptCheckoutPayerResolver();
        $original = $resolver->fromFrozenIntent($intent, $route, $coverage);
        $one = $this->persistedLot($original, $route, 701);
        $otherOrder = $one;
        $otherOrder['CORRELATION_ID'] = 'REDSYS|ORDER-FOREIGN';
        Assert::throws(SifException::class, fn () =>
            $resolver->assertFrozenReplayOwners($intent, $route, [$otherOrder]), 409);
        $foreign = $one;
        $foreign['ID_INSC_DESTI'] = '999';
        Assert::throws(SifException::class, fn () =>
            $resolver->assertFrozenReplayOwners($intent, $route, [$foreign]), 409);
        $foreignOwner = $one;
        $foreignOwner['FUND_OWNER_REF'] = 'PERSON-FOREIGN';
        Assert::throws(SifException::class, fn () =>
            $resolver->assertFrozenReplayOwners($intent, $route, [$foreignOwner]), 409);
    }

    public function testReplayNeverRepairsMissingOrChangedOriginEvidence(): void
    {
        [$intent, $route, $coverage] = $this->fixture('PACK');
        $resolver = new SharedReceiptCheckoutPayerResolver();
        $original = $resolver->fromFrozenIntent($intent, $route, $coverage);
        $row = $this->persistedLot($original, $route, 701);
        Assert::throws(SifException::class, fn () =>
            $resolver->assertFrozenReplayOwners($intent, $route, []), 409);
        $row['EVIDENCE_REF'] = null;
        Assert::throws(SifException::class, fn () =>
            $resolver->assertFrozenReplayOwners($intent, $route, [$row]), 409);
    }

    public function testOriginalFrozenPayerEvidenceIsDeterministic(): void
    {
        [$intent, $route, $coverage] = $this->fixture();
        $resolver = new SharedReceiptCheckoutPayerResolver();
        $first = $resolver->fromFrozenIntent($intent, $route, $coverage);
        $replay = $resolver->fromFrozenIntent($intent, $route, $coverage);
        Assert::same($first, $replay);
    }
}
