<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CourseIntentSnapshotValidator;
use Prisma\Sif\Service\CourseLegacyPaymentSyncService;
use Prisma\Sif\Service\LegacyCourseInvoicePayloadBuilder;
use Prisma\Sif\Tests\Support\Assert;

final class Uc130CourseFiscalProjectionTest
{
    public function testConfirmedAgreedPriceMarksPaidWithoutRewritingHistoricalPrice(): void
    {
        [$sif, $web] = $this->databases();
        $result = $this->sync($sif, $web);
        Assert::same('75.01', $result['projected_payment']);
        Assert::same('PAID', $result['status']);
        Assert::same('80.00', $web->historicalPrice);
        Assert::same('75.01', $web->paid);
        Assert::same(false, $web->inTransaction());
        Assert::same(['owner:lock', 'web:begin', 'web:lock', 'owner:proof',
            'owner:receipts', 'web:update', 'web:commit', 'owner:unlock'], $sif->trace->events);
    }

    public function testReceiptBelowFrozenCommercialTotalRemainsPartiallyPaid(): void
    {
        [$sif, $web] = $this->databases('40.00');
        $result = $this->sync($sif, $web);
        Assert::same('PARTIALLY_PAID', $result['status']);
        Assert::same('40.00', $web->paid);
    }

    public function testConfirmedCommercialIncreaseIsNotCappedAtHistoricalPrice(): void
    {
        [$sif, $web] = $this->databases('125.02', 12502);
        Assert::same('125.02', $this->sync($sif, $web)['projected_payment']);
        Assert::same('80.00', $web->historicalPrice);
    }

    public function testProjectionRejectsOriginalIdpagMismatch(): void
    {
        [$sif, $web] = $this->databases();
        $this->mutateSnapshot($sif, static function (array &$snapshot): void {
            $snapshot['uc130_commercial_snapshot']['lines'][0]['origin_idpag_reference'] = '701';
        });
        $this->assertNoWrite($sif, $web);
    }

    public function testProjectionRejectsUnsettledOrUnallocatedReceipt(): void
    {
        foreach (['PAYMENT_STATUS'=>'PENDING', 'IMPORT_ASSIGNAT'=>null,
            'PAYMENT_IDPAG'=>701, 'SOURCE_ID'=>'711', 'TIPUS_MOVIMENT'=>'REFUND'] as $field=>$value) {
            [$sif, $web] = $this->databases();
            $sif->proof[$field] = $value;
            $this->assertNoWrite($sif, $web);
        }
    }

    public function testProjectionRejectsChangedHistoricalWebPrice(): void
    {
        [$sif, $web] = $this->databases();
        $web->historicalPrice = '81.00';
        $this->assertNoWrite($sif, $web);
    }

    public function testProjectionRejectsExistingDifferentFrozenSifObligation(): void
    {
        [$sif, $web] = $this->databases();
        $sif->proof['CONTRACT_TOTAL'] = '80.00';
        $this->assertNoWrite($sif, $web);
    }

    public function testProjectionRejectsUnprovenSharedReceipt(): void
    {
        [$sif, $web] = $this->databases();
        $sif->receipts[] = array_replace($sif->receipts[0], ['SOURCE_ID'=>'999']);
        $this->assertNoWrite($sif, $web);
    }

    public function testSharedIdpagCountsOnlyExactFundedCurrentEnrollment(): void
    {
        [$sif, $web] = $this->databases();
        $this->addSibling($sif);
        $result = $this->sync($sif, $web);
        Assert::same('75.01', $result['confirmed_amount']);
        Assert::same('75.01', $web->paid);
        Assert::same('80.00', $web->historicalPrice);
    }

    public function testProjectionRejectsSiblingFromAnotherGroupVersionOrRecipient(): void
    {
        foreach (['group','version','recipient'] as $change) {
            [$sif, $web] = $this->databases();$this->addSibling($sif);
            $snapshot=json_decode($sif->siblingProof['SNAPSHOT_JSON'],true,64,JSON_THROW_ON_ERROR);
            if ($change==='group') $snapshot['uc130_commercial_snapshot']['group_id']='bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
            elseif ($change==='version') $snapshot['uc130_commercial_snapshot']['commercial_version']=2;
            else $snapshot['confirmed_billing']['nif']='B00000002';
            $sif->siblingProof['SNAPSHOT_JSON']=json_encode($snapshot,JSON_THROW_ON_ERROR);
            $this->assertNoWrite($sif,$web);
        }
    }

    public function testSiblingFromAnotherSubsetOfSameFrozenGroupDoesNotInflatePayment(): void
    {
        [$sif,$web]=$this->databases();$this->addSibling($sif);
        $snapshot=json_decode($sif->siblingProof['SNAPSHOT_JSON'],true,64,JSON_THROW_ON_ERROR);
        $snapshot['uc130_handoff']['handoff_id']='cccccccc-cccc-4ccc-8ccc-cccccccccccc';
        $snapshot['uc130_handoff']['payload_hash']=str_repeat('d',64);
        $snapshot['uc130_handoff']['enrollment_ids']=[720];
        $sif->siblingProof['SNAPSHOT_JSON']=json_encode($snapshot,JSON_THROW_ON_ERROR);
        Assert::same('75.01',$this->sync($sif,$web)['projected_payment']);
    }

    public function testProjectionRejectsSiblingWithoutExclusiveFullEnrollmentFunding(): void
    {
        [$sif,$web]=$this->databases();$this->addSibling($sif);
        $sif->siblingFunds[0]['IMPORT']='59.99';
        $this->assertNoWrite($sif,$web);
    }

    public function testProjectionRejectsUnattributedCurrentEnrollmentReceipt(): void
    {
        [$sif,$web]=$this->databases();$sif->receipts[0]['ALLOCATED']='75.00';
        $this->assertNoWrite($sif,$web);
    }

    public function testProjectionRejectsCorruptOrMissingOwnerSnapshot(): void
    {
        foreach (['{', '{}'] as $json) {
            [$sif, $web] = $this->databases();
            $sif->proof['SNAPSHOT_JSON'] = $json;
            $this->assertNoWrite($sif, $web);
        }
    }

    public function testProjectionRejectsReceiptDifferentFromImmutableIntent(): void
    {
        [$sif, $web] = $this->databases();
        $sif->proof['PAYMENT_AMOUNT'] = '80.00';
        $this->assertNoWrite($sif, $web);
    }

    public function testGroupEnrollmentCallbackBuildsInvoiceFromFrozenCommercialPrice(): void
    {
        $snapshot = $this->snapshot('75.01', 7501);
        (new CourseIntentSnapshotValidator())->validate($snapshot, 700, '710', '75.01');
        $payload = (new LegacyCourseInvoicePayloadBuilder())->build($snapshot);
        Assert::same('75.01', $payload['totals']['total']);
        Assert::same('75.01', $payload['lines'][0]['total']);
        Assert::same(710, $payload['lines'][0]['source_id']);
        Assert::same('00000000T', $payload['billing']['nif']);
        Assert::same('80.00', $snapshot['uc130_handoff']['legacy_contract_total']);
    }

    public function testCanonicalInvoiceWorkerProjectionRemainsAConfirmedReceipt(): void
    {
        $status=['pdf'=>'PENDING','aeat'=>'PENDING','invoice'=>'ISSUED','payment'=>'PAID',
            'document'=>null,'fiscal_queue'=>'PENDING','document_type'=>null];
        Assert::same(true,$this->completedWorkerProjection($status));
        $status['payment']='PARTIALLY_PAID';
        Assert::same(true,$this->completedWorkerProjection($status));
    }

    public function testDamagedWorkerProjectionCannotBecomeConfirmed(): void
    {
        $valid=['pdf'=>'PENDING','aeat'=>'PENDING','invoice'=>'ISSUED','payment'=>'PAID',
            'document'=>null,'fiscal_queue'=>'PENDING','document_type'=>null];
        $missing=$valid;unset($missing['payment']);
        foreach([$missing,array_replace($valid,['invoice'=>'DRAFT']),array_replace($valid,['payment'=>'PENDING']),
            $valid+['unknown'=>'CONFIRMED'],array_replace($valid,['pdf'=>['PENDING']]),['CONFIRMED']] as $status) {
            Assert::same(false,$this->completedWorkerProjection($status));
        }
    }

    private function completedWorkerProjection(mixed $status): bool
    {
        $class=new \ReflectionClass(\Prisma\Sif\Service\RedsysCoursePaymentStatusService::class);
        return $class->getMethod('completedWorkerStatus')->invoke($class->newInstanceWithoutConstructor(),$status);
    }

    private function assertNoWrite(Uc130ProjectionSifPdo $sif, Uc130ProjectionWebPdo $web): void
    {
        Assert::throws(SifException::class, fn () => $this->sync($sif, $web));
        Assert::same('0.00', $web->paid);
        Assert::same(false, $web->inTransaction());
        Assert::same(false, in_array('web:update', $sif->trace->events, true));
        Assert::same('owner:unlock', end($sif->trace->events));
    }

    private function mutateSnapshot(Uc130ProjectionSifPdo $sif, callable $mutate): void
    {
        $snapshot = json_decode($sif->proof['SNAPSHOT_JSON'], true, 64, JSON_THROW_ON_ERROR);
        $mutate($snapshot);
        $sif->proof['SNAPSHOT_JSON'] = json_encode($snapshot, JSON_THROW_ON_ERROR);
    }

    private function addSibling(Uc130ProjectionSifPdo $sif): void
    {
        $snapshot=$this->snapshot('60.00',6000);
        $snapshot['inscription']['ID']=720;
        $snapshot['uc130_commercial_snapshot']['enrollment_ids']=[720];
        $snapshot['uc130_commercial_snapshot']['lines'][0]['id_insc']=720;
        $sif->siblingProof=['IDPAG'=>700,'SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'720',
            'EXPECTED_AMOUNT'=>'60.00','CURRENCY'=>'EUR','SNAPSHOT_JSON'=>json_encode($snapshot,JSON_THROW_ON_ERROR)];
        $sif->receipts[]=array_replace($sif->receipts[0],['UUID_PAYMENT'=>'sibling-payment',
            'DS_ORDER'=>'700000000098','SOURCE_ID'=>'720','IMPORT'=>'60.00','ALLOCATED'=>'0.00']);
        $sif->siblingFunds=[['ID_INSC_ORIGEN'=>null,'ID_INSC_DESTI'=>720,
            'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','IMPORT'=>'60.00']];
    }

    private function sync(Uc130ProjectionSifPdo $sif, Uc130ProjectionWebPdo $web): array
    {
        return (new CourseLegacyPaymentSyncService())->sync(
            $sif, $web, 700, 710, 'uuid-frozen-invoice', 'A2026/30', '700000000099'
        );
    }

    private function databases(string $receipt = '75.01', int $total = 7501): array
    {
        $trace = new Uc130ProjectionTrace();
        $snapshot = $this->snapshot($receipt, $total);
        $proof = ['SOURCE_TYPE'=>'CURS', 'SOURCE_ID'=>'710', 'IDPAG'=>700, 'CURRENCY'=>'EUR',
            'EXPECTED_AMOUNT'=>$receipt, 'SNAPSHOT_JSON'=>json_encode($snapshot, JSON_THROW_ON_ERROR),
            'BALANCE_IDPAG'=>700, 'CONTRACT_TOTAL'=>$snapshot['payment']['contract_total'],
            'PAYMENT_IDPAG'=>700, 'PAYMENT_AMOUNT'=>$receipt, 'PAYMENT_STATUS'=>'CONFIRMED',
            'TIPUS_MOVIMENT'=>'CHARGE', 'METODE'=>'REDSYS', 'IMPORT_ASSIGNAT'=>$receipt];
        return [new Uc130ProjectionSifPdo($proof, $receipt, $trace), new Uc130ProjectionWebPdo($trace)];
    }

    private function snapshot(string $receipt, int $total): array
    {
        $amount = intdiv($total, 100).'.'.str_pad((string) ($total % 100), 2, '0', STR_PAD_LEFT);
        return ['inscription'=>['ID'=>710, 'IDPAG'=>700, 'ANY'=>2026, 'MES'=>'10', 'CURS'=>'TEST',
                'NOM'=>'Persona', 'COGNOMS'=>'Sintetica', 'DNI'=>'12345678Z', 'CORREU'=>'test@example.test',
                'A_PAGAR'=>$amount, 'PAGAMENT'=>'0.00', 'TIPUS_INSC'=>'G', 'FRACCIONAT'=>1],
            'course'=>['ID_CURS'=>12, 'NOM_CURS'=>'Curs sintetic'],
            'confirmed_billing'=>['name'=>'Receptor sintetic', 'nif'=>'00000000T', 'address'=>'Carrer 1',
                'cp'=>'08001', 'city'=>'Barcelona', 'country'=>'ES', 'email'=>'fiscal@example.test'],
            'payment'=>['idpag'=>700, 'amount'=>$receipt, 'contract_total'=>$amount, 'paid_before'=>'0.00'],
            'uc130_handoff'=>['handoff_id'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
                'payload_hash'=>str_repeat('a',64), 'enrollment_ids'=>[710,720], 'legacy_contract_total'=>'80.00'],
            'uc130_commercial_snapshot'=>['contract_version'=>'UC130-PAYMENT-SNAPSHOT-V1',
                'group_id'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa','commercial_version'=>1,'company_reference'=>'COMPANY:1',
                'recipient'=>['recipient_reference'=>'SIF:NIF-SHA256:'.hash('sha256','00000000T'),
                    'identity_hash'=>hash('sha256','00000000T'),'recipient_version'=>str_repeat('c',64)],
                'enrollment_ids'=>[710], 'total_cents'=>$total,
                'lines'=>[['id_insc'=>710, 'commercial_cents'=>$total, 'origin_idpag_reference'=>'700']]]];
    }
}

final class Uc130ProjectionTrace { public array $events = []; }

final class Uc130ProjectionSifPdo extends \PDO
{
    public array $receipts;
    public array $siblingProof=[];
    public array $siblingFunds=[];
    public function __construct(public array $proof, public string $paid, public Uc130ProjectionTrace $trace)
    {
        $this->receipts=[['UUID_PAYMENT'=>'current-payment','DS_ORDER'=>'700000000099',
            'IMPORT'=>$paid,'IDPAG'=>700,'TIPUS_MOVIMENT'=>'CHARGE','METODE'=>'REDSYS',
            'ESTAT'=>'CONFIRMED','SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'710','ALLOCATED'=>$paid]];
    }
    public function inTransaction(): bool { return false; }
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $step=match(true) {
            str_contains($query,'GET_LOCK')=>'owner:lock', str_contains($query,'RELEASE_LOCK')=>'owner:unlock',
            str_contains($query,'FROM redsys_payment_intent i')=>'owner:proof',
            str_contains($query,'FROM redsys_payment_intent WHERE')=>'owner:sibling',
            str_contains($query,'FROM payment_transaction p')=>'owner:receipts',
            str_contains($query,'FROM enrollment_fund_movement WHERE')=>'owner:sibling-funds',
            default=>'owner:balance'};
        return new Uc130ProjectionStatement($step, $this->trace, $this);
    }
}

final class Uc130ProjectionWebPdo extends \PDO
{
    public string $historicalPrice = '80.00';
    public string $paid = '0.00';
    private bool $active = false;
    public function __construct(public Uc130ProjectionTrace $trace) {}
    public function inTransaction(): bool { return $this->active; }
    public function beginTransaction(): bool { $this->trace->events[]='web:begin'; $this->active=true; return true; }
    public function commit(): bool { $this->trace->events[]='web:commit'; $this->active=false; return true; }
    public function rollBack(): bool { $this->trace->events[]='web:rollback'; $this->active=false; return true; }
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $step = str_starts_with(ltrim($query), 'UPDATE') ? 'web:update'
            : (str_contains($query, 'SELECT ID FROM') ? 'web:identity' : 'web:lock');
        if ($step === 'web:update' && preg_match('/SET\s+A_PAGAR\b/i', $query)) {
            throw new \RuntimeException('Historical WEB price must never be rewritten');
        }
        return new Uc130ProjectionStatement($step, $this->trace, $this);
    }
}

final class Uc130ProjectionStatement extends \PDOStatement
{
    public function __construct(private string $step, private Uc130ProjectionTrace $trace, private \PDO $db) {}
    public function execute(?array $params = null): bool
    {
        $this->trace->events[]=$this->step;
        if ($this->step === 'web:update') $this->db->paid = $params[0];
        if ($this->step === 'owner:proof') Assert::same([710,'uuid-frozen-invoice','700000000099'], $params);
        return true;
    }
    public function fetchColumn(int $column = 0): mixed
    { return in_array($this->step,['owner:lock','owner:unlock'],true) ? '1' : $this->db->paid; }
    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    { return ['A_PAGAR'=>$this->db->historicalPrice, 'PAGAMENT'=>$this->db->paid, 'FRACCIO'=>'', 'INSC CURS'=>'M']; }
    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    { return match($this->step) {
        'owner:proof'=>[$this->db->proof], 'owner:receipts'=>$this->db->receipts,
        'owner:sibling'=>$this->db->siblingProof===[]?[]:[$this->db->siblingProof], 'owner:sibling-funds'=>$this->db->siblingFunds,
        default=>[]}; }
    public function rowCount(): int { return 1; }
}
