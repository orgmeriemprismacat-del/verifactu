<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Repository\PaymentActionEventWriter;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Service\InstallmentPaymentAuditTrail;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Uc023RecordingPdo;

final class InstallmentPaymentAuditTrailTest
{
    public function testContextAcceptsTheSameAliasesAsThePaymentBuilder(): void
    {
        [$audit] = $this->audit();
        foreach (['id_insc', 'id_inscripcio', 'inscription_id'] as $id) {
            foreach (['amount', 'import', 'pagament'] as $amount) {
                $context = $audit->context($this->actor(), [$id => '77', $amount => '40.00']);
                Assert::same(77, $context['inscription_id']);
                Assert::same('40.00', $context['amount']);
            }
        }
        foreach (['operation_id', 'installment_id', 'external_event_id', 'receipt_id'] as $operation) {
            Assert::same('BANK-001', $audit->context($this->actor(), [$operation => 'BANK-001'])['correlation_id']);
        }
        foreach (['ds_order', 'dsOrder', 'reference', 'referencia', 'referencia_bancaria'] as $receipt) {
            Assert::same(hash('sha256', 'BANK-001'), $audit->context($this->actor(), [$receipt => ' BANK-001 '])['external_receipt_hash']);
        }
        Assert::same(hash('sha256', 'BANK-001'), $audit->context($this->actor(), ['ds_order' => '', 'reference' => 'BANK-001'])['external_receipt_hash']);
    }

    public function testInvalidOrShadowedInscriptionIsNeverCoercedToAnotherIdentity(): void
    {
        [$audit] = $this->audit();
        foreach (['7.8', 7.8, '1e2', '007', '-7', 0, true, [], (string) PHP_INT_MAX . '0', null] as $invalid) {
            Assert::same(null, $audit->context($this->actor(), ['id_insc' => $invalid, 'inscription_id' => 77])['inscription_id']);
        }
        Assert::same(PHP_INT_MAX, $audit->context($this->actor(), ['inscription_id' => (string) PHP_INT_MAX])['inscription_id']);
        $context = $audit->context($this->actor(), ['amount' => [], 'operation_id' => [], 'reference' => []]);
        Assert::same('', $context['amount']);
        Assert::same($this->actor()['request_id'], $context['correlation_id']);
        Assert::same(null, $context['external_receipt_hash']);
    }

    public function testSuccessfulAndReusedTerminalsUseCanonicalLedgerIdentity(): void
    {
        foreach ([false, true] as $reused) {
            [$audit, $writer] = $this->audit();
            $context = $audit->context($this->actor(), ['id_insc' => 12, 'amount' => '999.00']);
            $db = new Uc023RecordingPdo();
            $audit->succeeded($db, $context, [
                'inscription_id' => 77, 'amount' => '40.00', 'idempotency_key' => 'MANUAL|FRACCIO|EVENT:BANK-001',
            ], [
                'uuid_payment' => '22222222-2222-4222-8222-222222222222',
                'uuid_factura' => '11111111-1111-4111-8111-111111111111',
                'idempotency_reused' => $reused,
                'fund_attribution_status' => $reused ? 'REVIEW_REQUIRED' : null,
            ]);
            Assert::same($reused, $writer->events[0]['changeset']['fund_attribution_review_required']);
            Assert::same(77, $writer->events[0]['changeset']['inscription_id']);
            Assert::same('40.00', $writer->events[0]['changeset']['amount']);
            Assert::same($reused ? 'REUSED' : 'SUCCEEDED', $writer->events[0]['result']);
            Assert::same(2, count($db->executions));
            $operation = $db->executions[0]['params'];
            Assert::same('77', $operation[3]);
            Assert::same($reused ? 'NONE' : 'PAYMENT', $operation[7]);
            $snapshot = json_decode($operation[11], true, 512, JSON_THROW_ON_ERROR);
            Assert::same('40.00', $snapshot['amount']);
            Assert::same($reused, $snapshot['fund_attribution_review_required']);
            $sifChanges = json_decode($db->executions[1]['params'][16], true, 512, JSON_THROW_ON_ERROR);
            Assert::same(77, $sifChanges['inscription_id']);
            Assert::same($reused, $sifChanges['fund_attribution_review_required']);
        }
    }

    public function testIncompleteTerminalWritesNoSuccessEvents(): void
    {
        foreach ([['amount' => '40.00'], ['inscription_id' => '7.8', 'amount' => '40.00'], ['inscription_id' => 77, 'amount' => '0.00']] as $payload) {
            [$audit, $writer] = $this->audit();
            $db = new Uc023RecordingPdo();
            Assert::throws(SifException::class, fn () => $audit->succeeded(
                $db, $audit->context($this->actor(), []), $payload + ['idempotency_key' => 'EVENT-001'],
                ['uuid_payment' => 'payment', 'uuid_factura' => 'invoice']
            ), 422);
            Assert::same([], $writer->events);
            Assert::same([], $db->executions);
        }
    }

    private function actor(): array
    {
        return ['actor_id' => 'adam', 'roles' => ['FACTURACIO'], 'request_id' => '33333333-3333-4333-8333-333333333333'];
    }

    private function audit(): array
    {
        $writer = new class implements PaymentActionEventWriter {
            public array $events = [];
            public function append(\PDO $db, array $event): string
            {
                $this->events[] = $event;
                return '44444444-4444-4444-8444-444444444444';
            }
        };
        return [new InstallmentPaymentAuditTrail(
            $writer, new OperationalEventRepository(new UuidGenerator()), new SifAuditEventRepository(), 'test'
        ), $writer];
    }
}
