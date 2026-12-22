<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Repository\PaymentActionEventWriter;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Service\InstallmentPaymentAuditTrail;
use Prisma\Sif\Service\InternalInstallmentPaymentGateway;
use Prisma\Sif\Service\ManualInstallmentPaymentPayloadBuilder;
use Prisma\Sif\Service\ManualInstallmentPaymentService;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Service\PaymentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Uc023RecordingPdo;

final class InternalInstallmentPaymentGatewayBoundaryTest
{
    public function testUnauthorizedRoleProducesRequestAndDenialAudit(): void
    {
        [$gateway, $db, $writer] = $this->gateway();
        $actor = $this->actor();
        $actor['roles'] = ['CONSULTA'];
        Assert::throws(SifException::class, fn () => $gateway->register($db, $actor, []), 403);
        // The existing owner persists REQUESTED before authorization.
        Assert::same(['REQUESTED','REJECTED'],array_column($writer->events,'result'));
        Assert::same('ACCESS_DENIED',$writer->events[1]['action']);
        $this->assertAuditOnly($db);
    }

    public function testAmbiguousInvoiceIdentityAuditsRejectionBeforeReadingMoney(): void
    {
        [$gateway, $db, $writer] = $this->gateway();
        Assert::throws(SifException::class, fn () => $gateway->register($db, $this->actor(), [
            'uuid_factura' => 'invoice', 'num_visible' => 'F-1',
            'input' => ['inscription_id' => '77', 'pagament' => '40.00'],
        ]), 422);
        Assert::same(['REQUESTED', 'REJECTED'], array_column($writer->events, 'result'));
        Assert::same(77, $writer->events[1]['changeset']['inscription_id']);
        Assert::same('40.00', $writer->events[1]['changeset']['amount']);
        $this->assertAuditOnly($db);
    }

    public function testMalformedInputIsRejectedAndAudited(): void
    {
        [$gateway, $db, $writer] = $this->gateway();
        Assert::throws(SifException::class, fn () => $gateway->register($db, $this->actor(), [
            'uuid_factura' => 'invoice', 'input' => 'not-an-object',
        ]), 422);
        Assert::same(['REQUESTED', 'REJECTED'], array_column($writer->events, 'result'));
        $this->assertAuditOnly($db);
    }

    public function testMissingAuthenticatedRequestNeverReachesAnyWriter(): void
    {
        [$gateway, $db, $writer] = $this->gateway();
        $actor = $this->actor();
        unset($actor['request_id']);
        Assert::throws(SifException::class, fn () => $gateway->register($db, $actor, []), 401);
        Assert::same([], $writer->events);
        Assert::same([], $db->executions);
    }

    public function testWorkspaceEnvelopeFailsClosedBeforeAnyMoneyRead(): void
    {
        $payment = WorkspaceInstallmentPayloadTest::payload();
        $base = ['uuid_factura' => WorkspaceInstallmentPayloadTest::invoice(), 'payment_payload' => $payment];
        foreach ([
            $base,
            $base + ['contract_version' => 'old'],
            $base + ['contract_version' => 'UC023-WORKSPACE-V1', 'input' => []],
            ['uuid_factura' => WorkspaceInstallmentPayloadTest::invoice(), 'payment_payload' => false, 'contract_version' => 'UC023-WORKSPACE-V1'],
        ] as $input) {
            [$gateway, $db, $writer] = $this->gateway();
            Assert::throws(SifException::class, fn () => $gateway->register($db, $this->actor(), $input), 422);
            Assert::same(['REQUESTED', 'REJECTED'], array_column($writer->events, 'result'));
            $this->assertAuditOnly($db);
        }
        [$gateway, $db, $writer] = $this->gateway();
        $base['payment_payload']['idempotency_key'] = 'changed-command';
        $base['contract_version'] = 'UC023-WORKSPACE-V1';
        Assert::throws(SifException::class, fn () => $gateway->register($db, $this->actor(), $base), 422);
        $this->assertAuditOnly($db);
    }

    public function testDevGuardNeverRunsBeforeAuthorizationOrWorkspaceValidation(): void
    {
        $never=static fn()=>throw new \LogicException('Scope or postcommit must not execute');
        [$gateway,$db,$writer]=$this->gateway();
        $actor=$this->actor();$actor['roles']=['CONSULTA'];
        Assert::throws(SifException::class,fn()=>$gateway->register($db,$actor,[], $never,$never),403);
        Assert::same(['REQUESTED','REJECTED'],array_column($writer->events,'result'));
        $this->assertAuditOnly($db);

        [$gateway,$db,$writer]=$this->gateway();
        Assert::throws(SifException::class,fn()=>$gateway->register($db,$this->actor(),[
            'uuid_factura'=>WorkspaceInstallmentPayloadTest::invoice(),
            'payment_payload'=>WorkspaceInstallmentPayloadTest::payload(),
            'contract_version'=>'old',
        ],$never,$never),422);
        Assert::same(['REQUESTED','REJECTED'],array_column($writer->events,'result'));
        $this->assertAuditOnly($db);
    }

    public function testDevGuardReceivesCanonicalInvoiceBeforeMoneyWriter(): void
    {
        foreach ([['uuid_factura'=>'original'],['num_visible'=>'F-1']] as $selector) {
            [$gateway,$db,$writer]=$this->gateway();
            $db->invoiceRow=['UUID_FACTURA'=>'original','NUM_VISIBLE'=>'F-1'];
            $seen=[];
            $guard=static function(string $invoice,callable $run)use(&$seen):never {
                $seen[]=$invoice;
                throw SifException::conflict('Edition cancellation pending');
            };
            Assert::throws(SifException::class,fn()=>$gateway->register($db,$this->actor(),$selector+[
                'input'=>['inscription_id'=>'999','pagament'=>'40.00'],
            ],$guard,static fn()=>throw new \LogicException('Postcommit not permitted')),409);
            Assert::same(['original'],$seen);
            Assert::same(['REQUESTED','REJECTED'],array_column($writer->events,'result'));
            foreach($db->executions as $execution) {
                Assert::same(1,preg_match('/^\s*(INSERT INTO sif_audit_event|SELECT \* FROM factura WHERE)/i',$execution['sql']));
            }
        }
    }

    private function assertAuditOnly(Uc023RecordingPdo $db): void
    {
        foreach ($db->executions as $execution) {
            Assert::same(1, preg_match('/^\s*INSERT INTO sif_audit_event\b/i', $execution['sql']));
        }
    }

    private function actor(): array
    {
        return ['actor_id' => 'adam', 'roles' => ['FACTURACIO'], 'request_id' => '33333333-3333-4333-8333-333333333333'];
    }

    private function gateway(): array
    {
        $db = new Uc023RecordingPdo();
        $writer = new class implements PaymentActionEventWriter {
            public array $events = [];
            public function append(\PDO $db, array $event): string
            {
                $this->events[] = $event;
                return '44444444-4444-4444-8444-444444444444';
            }
        };
        $gateway = new InternalInstallmentPaymentGateway(
            new ManualInstallmentPaymentService(
                new ManualPaymentInvoiceRepository(), new ManualInstallmentPaymentPayloadBuilder(),
                new PaymentService(new TransactionRunner($db), new PaymentPayloadValidator(),
                    new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator()))
            ),
            ['FACTURACIO'],
            new InstallmentPaymentAuditTrail($writer, new OperationalEventRepository(new UuidGenerator()), new SifAuditEventRepository(), 'test')
        );
        return [$gateway, $db, $writer];
    }
}
