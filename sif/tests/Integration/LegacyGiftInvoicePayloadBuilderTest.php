<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Service\FiscalYearResolver;
use Prisma\Sif\Service\GiftCheckoutFiscalEvidence;
use Prisma\Sif\Service\InvoicePayloadValidator;
use Prisma\Sif\Service\LegacyGiftInvoicePayloadBuilder;
use Prisma\Sif\Service\RedsysInvoicePayloadBuilder;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class LegacyGiftInvoicePayloadBuilderTest
{
    public function testBuildsBasePayloadFromLegacyGiftSnapshot(): void
    {
        $payload = (new LegacyGiftInvoicePayloadBuilder())->build($this->giftSnapshot());

        (new InvoicePayloadValidator())->validate($payload);

        Assert::same('LEGACY|REGAL|ID:77', $payload['idempotency_key']);
        Assert::same('REGAL', $payload['source_type']);
        Assert::same('REDSYS', $payload['source_channel']);
        Assert::same('legacy-gift', $payload['created_by']);
        Assert::same('Compradora Regal', $payload['billing']['name']);
        Assert::same('55555555R', $payload['billing']['nif']);
        Assert::same('compradora@example.test', $payload['billing']['email']);
        Assert::same('120.00', $payload['totals']['import_base']);
        Assert::same('120.00', $payload['totals']['total']);

        Assert::same(1, count($payload['lines']));
        Assert::same('Curs regal Comunicacio assertiva', $payload['lines'][0]['concept']);
        Assert::same('Val regal', $payload['lines'][0]['detail']);
        if (str_contains((string) $payload['lines'][0]['detail'], 'REGAL-77')) {
            Assert::fail('Gift invoice line must not expose the redeemable gift code.');
        }
        Assert::same('120.00', $payload['lines'][0]['import_base']);
        Assert::same('120.00', $payload['lines'][0]['total']);
        Assert::same('REGAL', $payload['lines'][0]['source_type']);
        Assert::same(77, $payload['lines'][0]['source_id']);

        Assert::same(1, count($payload['relations']));
        Assert::same('REGAL', $payload['relations'][0]['source_type']);
        Assert::same(77, $payload['relations'][0]['source_id']);
        Assert::same(false, array_key_exists('factura_relacionada', $payload['relations'][0]));
        Assert::same(false, array_key_exists('id_insc', $payload['relations'][0]));
        Assert::same(0, $payload['relations'][0]['visible_alumne']);

        Assert::same('REGAL-77', $payload['gift']['code']);
        Assert::same('Compradora Regal', $payload['gift']['buyer_name']);
        Assert::same('Destinatari Regal', $payload['gift']['recipient_name']);
    }

    public function testRelationPreservesOnlyRealHistoricalInvoiceReference(): void
    {
        $snapshot = $this->giftSnapshot();
        $snapshot['gift']['FACT_REL'] = 987;
        $payload = (new LegacyGiftInvoicePayloadBuilder())->build($snapshot);
        Assert::same('REGAL', $payload['relations'][0]['source_type']);
        Assert::same(77, $payload['relations'][0]['source_id']);
        Assert::same(987, $payload['relations'][0]['factura_relacionada']);

        foreach (['-1', 'not-a-number', '12.5'] as $invalid) {
            $snapshot['gift']['FACT_REL'] = $invalid;
            Assert::throws(SifException::class, function () use ($snapshot): void {
                (new LegacyGiftInvoicePayloadBuilder())->build($snapshot);
            }, 422);
        }
    }

    public function testImmutableConfirmedGiftInvoiceRecipientIsNotPayer(): void
    {
        $snapshot = $this->giftSnapshot();
        $snapshot['confirmed_billing'] = [
            'name' => 'Entitat Facturable',
            'nif' => 'B12345678',
            'address' => 'Carrer Nou 17',
            'cp' => '08017',
            'city' => 'Barcelona',
            'province' => 'Barcelona',
            'country' => 'ES',
            'email' => 'entitat@example.org',
        ];
        $payload = (new LegacyGiftInvoicePayloadBuilder())->build($snapshot);
        Assert::same('Entitat Facturable', $payload['billing']['name']);
        Assert::same('B12345678', $payload['billing']['nif']);
        Assert::same('Compradora Regal', $snapshot['gift']['NOMC']);
    }

    public function testFrozenOnlineFiscalScopeSeparatesIdentitiesAndSurvivesCheckoutExpiry(): void
    {
        $snapshot = $this->giftSnapshot();
        $snapshot['gift']['NIFC'] = 'AB/123';
        $snapshot['gift']['TIPUS_DOCUMENT_COMPRADOR'] = 'PASSAPORT';
        $snapshot['gift']['PAIS_EMISSOR_DOCUMENT_COMPRADOR'] = 'FR';
        $snapshot['confirmed_billing'] = [
            'name' => 'Entitat Facturable', 'nif' => 'B12345678',
            'address' => 'Carrer Nou 17', 'cp' => '08017', 'city' => 'Barcelona',
            'province' => 'Barcelona', 'country' => 'ES', 'email' => 'entitat@example.org',
        ];
        $snapshot['declared_payer'] = [
            'name' => 'Persona Pagadora', 'document' => 'XY/987', 'source' => 'PAY_CHECKOUT_DECLARED',
        ];
        $snapshot['billing_confirmed_at'] = '2026-01-01T10:00:00Z';
        $snapshot['confirmed_gift_scope'] = [
            'gift_id' => 77, 'code_sha256' => hash('sha256', 'REGAL-77'), 'amount' => '120.00',
        ];
        $builder = new LegacyGiftInvoicePayloadBuilder();
        $payload = $builder->build($snapshot);
        Assert::same($snapshot['confirmed_billing'], $payload['billing']);
        Assert::same('Compradora Regal', $payload['gift']['buyer_name']);
        Assert::same('Destinatari Regal', $payload['gift']['recipient_name']);
        Assert::same($payload, $builder->build($snapshot));
        foreach (['gift_id' => 78, 'amount' => '120.01', 'code_sha256' => hash('sha256', 'OTHER')] as $key => $value) {
            $changed = $snapshot;
            $changed['confirmed_gift_scope'][$key] = $value;
            Assert::throws(SifException::class, fn() => $builder->build($changed), 409);
        }
        foreach (['declared_payer', 'confirmed_gift_scope', 'billing_confirmed_at'] as $key) {
            $changed = $snapshot;
            unset($changed[$key]);
            Assert::throws(SifException::class, fn() => $builder->build($changed), 409);
        }
        $changed = $snapshot;
        $changed['fiscal_checkout_evidence'] = null;
        Assert::throws(SifException::class, fn() => $builder->build($changed), 409);

        // New intents also freeze a hash of the confirmation; later delivery
        // checks journal provenance separately. No fresh checkout is required.
        $snapshot['fiscal_checkout_evidence'] = [
            'policy' => GiftCheckoutFiscalEvidence::POLICY,
            'hmac_request_uuid' => '11111111-1111-4111-8111-111111111111',
            'signed_path' => '/api/redsys/gift-intent.php',
            'body_sha256' => hash('sha256', 'synthetic body'),
            'actor_sha256' => hash('sha256', 'synthetic actor'),
            'confirmation_sha256' => GiftCheckoutFiscalEvidence::confirmationHash($snapshot),
        ];
        Assert::same($payload, $builder->build($snapshot));
        $reordered = $snapshot;
        $reordered['confirmed_gift_scope'] = array_reverse($snapshot['confirmed_gift_scope'], true);
        $reordered['confirmed_billing'] = array_reverse($snapshot['confirmed_billing'], true);
        Assert::same($snapshot['confirmed_billing'], array_replace($snapshot['confirmed_billing'], $builder->build($reordered)['billing']));
        foreach ([
            ['confirmed_billing', 'nif', '12345678Z'],
            ['confirmed_billing', 'email', 'other@example.test'],
            ['declared_payer', 'document', 'XY987'],
            ['fiscal_checkout_evidence', 'confirmation_sha256', str_repeat('0', 64)],
        ] as [$block, $key, $value]) {
            $changed = $snapshot;
            $changed[$block][$key] = $value;
            Assert::throws(SifException::class, fn() => $builder->build($changed), 409);
        }
        $changed = $snapshot;
        $changed['billing_confirmed_at'] = '2026-01-02T10:00:00Z';
        Assert::throws(SifException::class, fn() => $builder->build($changed), 409);
    }

    public function testPartialFiscalConfirmationCannotFallBackToBuyer(): void
    {
        $builder = new LegacyGiftInvoicePayloadBuilder();
        foreach (['declared_payer', 'billing_confirmed_at', 'confirmed_gift_scope', 'fiscal_checkout_evidence'] as $field) {
            $snapshot = $this->giftSnapshot();
            $snapshot[$field] = null;
            Assert::throws(SifException::class, fn() => $builder->build($snapshot), 409);
        }
        foreach ([null, [], 'invalid'] as $invalid) {
            $snapshot = $this->giftSnapshot();
            $snapshot['confirmed_billing'] = $invalid;
            Assert::throws(SifException::class, fn() => $builder->build($snapshot), 422);
        }
        Assert::same('55555555R', $builder->build($this->giftSnapshot())['billing']['nif']);
    }

    public function testTypedOrPartialBuyerDoesNotAuthorizeFiscalFallback(): void
    {
        $builder = new LegacyGiftInvoicePayloadBuilder();
        foreach ([
            ['TIPUS_DOCUMENT_COMPRADOR' => 'DNI', 'PAIS_EMISSOR_DOCUMENT_COMPRADOR' => 'ES'],
            ['TIPUS_DOCUMENT_COMPRADOR' => 'PASSAPORT', 'PAIS_EMISSOR_DOCUMENT_COMPRADOR' => 'FR'],
            ['TIPUS_DOCUMENT_COMPRADOR' => null, 'PAIS_EMISSOR_DOCUMENT_COMPRADOR' => 'FR'],
        ] as $classification) {
            $snapshot = $this->giftSnapshot();
            $snapshot['gift'] = array_replace($snapshot['gift'], $classification);
            Assert::throws(SifException::class, fn() => $builder->build($snapshot), 409);
        }
        $snapshot = $this->giftSnapshot();
        $snapshot['gift']['TIPUS_DOCUMENT_COMPRADOR'] = null;
        $snapshot['gift']['PAIS_EMISSOR_DOCUMENT_COMPRADOR'] = null;
        Assert::same($builder->build($this->giftSnapshot()), $builder->build($snapshot));
    }

    public function testCarriesGiftCommercialOperationAndLineReferences(): void
    {
        $snapshot = $this->giftSnapshot();
        $snapshot['operation'] = [
            'uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            'line_uuid' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
        ];

        $payload = (new LegacyGiftInvoicePayloadBuilder())->build($snapshot);

        Assert::same(
            'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            $payload['uuid_operation']
        );
        Assert::same(
            'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
            $payload['lines'][0]['uuid_operation_line']
        );
        Assert::same(77, $payload['lines'][0]['source_id']);
    }

    public function testComposesWithValidatedRedsysNotificationAndIssueInvoicePayment(): void
    {
        $db = TestDatabase::fresh();
        $notifications = new RedsysNotificationRepository();

        $notifications->recordReceived(
            $db,
            'ORDERGIFT77',
            null,
            '120.00',
            '0000',
            true,
            ['source' => 'gift-test'],
            'VALIDATED'
        );

        $basePayload = (new LegacyGiftInvoicePayloadBuilder())->build($this->giftSnapshot());
        $payload = (new RedsysInvoicePayloadBuilder($notifications))
            ->buildFromValidatedNotification($db, 'ORDERGIFT77', $basePayload);

        $result = IssueInvoiceTest::serviceFor($db)->issueInvoice($payload);

        Assert::same(true, $result['ok']);
        Assert::same('LEGACY|REGAL|ID:77', $payload['idempotency_key']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_linia')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());

        $line = $db->query('SELECT CONCEPTE, DETALL, TOTAL, SOURCE_TYPE, SOURCE_ID FROM factura_linia')
            ->fetch(\PDO::FETCH_ASSOC);
        $relation = $db->query('SELECT SOURCE_TYPE, SOURCE_ID, DS_ORDER, IDPAG FROM fact_rels')
            ->fetch(\PDO::FETCH_ASSOC);
        $payment = $db->query('SELECT METODE, IMPORT, DS_ORDER, IDPAG FROM payment_transaction')
            ->fetch(\PDO::FETCH_ASSOC);

        Assert::same('Curs regal Comunicacio assertiva', $line['CONCEPTE']);
        Assert::same('Val regal', $line['DETALL']);
        Assert::same('120.00', $line['TOTAL']);
        Assert::same('REGAL', $line['SOURCE_TYPE']);
        Assert::same(77, (int) $line['SOURCE_ID']);
        Assert::same('REGAL', $relation['SOURCE_TYPE']);
        Assert::same(77, (int) $relation['SOURCE_ID']);
        Assert::same('ORDERGIFT77', $relation['DS_ORDER']);
        Assert::same(null, $relation['IDPAG']);
        Assert::same('REDSYS', $payment['METODE']);
        Assert::same('120.00', $payment['IMPORT']);
        Assert::same('ORDERGIFT77', $payment['DS_ORDER']);
        Assert::same(null, $payment['IDPAG']);
    }

    public function testDistinctRedsysOrderCannotCreateSecondGiftInvoiceOrCharge(): void
    {
        $db = TestDatabase::fresh();
        $notifications = new RedsysNotificationRepository();
        $builder = new RedsysInvoicePayloadBuilder($notifications);

        foreach (['770000000021', '770000000022'] as $order) {
            $notifications->recordReceived(
                $db,
                $order,
                null,
                '120.00',
                '0000',
                true,
                ['source' => 'gift-double-charge-boundary'],
                'VALIDATED'
            );
        }

        $basePayload = (new LegacyGiftInvoicePayloadBuilder())->build($this->giftSnapshot());
        $firstPayload = $builder->buildFromValidatedNotification(
            $db,
            '770000000021',
            $basePayload
        );
        $first = IssueInvoiceTest::serviceFor($db)->issueInvoice($firstPayload);
        Assert::same(true, $first['ok']);

        $secondPayload = $builder->buildFromValidatedNotification(
            $db,
            '770000000022',
            (new LegacyGiftInvoicePayloadBuilder())->build($this->giftSnapshot())
        );

        Assert::throws(SifException::class, function () use ($db, $secondPayload): void {
            IssueInvoiceTest::serviceFor($db)->issueInvoice($secondPayload);
        }, 409);

        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
    }

    public function testRequiresGiftIdentifier(): void
    {
        $snapshot = $this->giftSnapshot();
        unset($snapshot['gift']['ID']);

        Assert::throws(SifException::class, function () use ($snapshot): void {
            (new LegacyGiftInvoicePayloadBuilder())->build($snapshot);
        }, 422);
    }

    public function testRequiresBuyerNif(): void
    {
        $snapshot = $this->giftSnapshot();
        unset($snapshot['gift']['NIFC']);

        Assert::throws(SifException::class, function () use ($snapshot): void {
            (new LegacyGiftInvoicePayloadBuilder())->build($snapshot);
        }, 422);
    }

    public function testGiftAcademicYearCannotSelectFiscalSequenceYear(): void
    {
        $snapshot = $this->giftSnapshot();
        $snapshot['gift']['ANY'] = 2025;

        $builder = new LegacyGiftInvoicePayloadBuilder(
            null,
            new FiscalYearResolver(new \DateTimeImmutable('2027-04-01T09:00:00+02:00'))
        );
        $payload = $builder->build($snapshot);

        Assert::same(2027, $payload['year']);
    }

    private function giftSnapshot(): array
    {
        return [
            'gift' => [
                'ID' => 77,
                'NOM_CURS' => 'Comunicacio assertiva',
                'CCURS' => 'COM',
                'NOMC' => 'Compradora Regal',
                'NIFC' => '55555555R',
                'MAILC' => 'compradora@example.test',
                'ADRECAC' => 'Carrer Regal 5',
                'POBLEC' => 'Barcelona',
                'CPC' => '08005',
                'CODI' => 'REGAL-77',
                'IMPORT' => '120.00',
                'FACT_REL' => 0,
                'ORIGEN' => 'Compradora Regal',
                'DESTI' => 'Destinatari Regal',
                'OBSERVACIONS' => 'Dedicatoria comercial',
            ],
        ];
    }
}
