<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\TransitionalEnrollmentInvoiceScopePlan as Plan;
use Prisma\Sif\Tests\Support\Assert;

final class TransitionalEnrollmentInvoiceScopePlanTest
{
    private static function id(int $n): string
    {
        return sprintf('00000000-0000-4000-8000-%012d', $n);
    }

    public function testProposalKeepsCurrentAndOriginalInvoiceDistinct(): void
    {
        $lot = self::id(1);
        $a = self::id(2);
        $b = self::id(3);
        $c = self::id(4);
        $proof = [$lot => [
            'root_movement_uuid' => self::id(5), 'uuid_payment' => self::id(6),
            'uuid_factura' => $a, 'line_id' => 9, 'root_enrollment_id' => 11,
            'remaining_cents' => 4000, 'current_invoice_uuid' => $b,
        ]];
        $p = Plan::prepare(12, 13, $b, $c, 'test-operation', 3000, [$lot => 3000], $proof);
        Assert::same('REVIEW', $p['status']);
        Assert::same($a, $p['manifest']['lots'][$lot]['original_invoice_uuid']);
        Assert::same($b, $p['manifest']['source_invoice']);
        Assert::same($c, $p['manifest']['destination_invoice']);
        Assert::same(3000, $p['manifest']['amount_cents']);
        Assert::same(64, strlen($p['manifest_sha256']));
        $proof[$lot]['remaining_cents'] = 3500;
        $changed = Plan::prepare(12, 13, $b, $c, 'test-operation', 3000, [$lot => 3000], $proof);
        Assert::same(false, $p['manifest_sha256'] === $changed['manifest_sha256']);
    }

    public function testOrderingIsCanonicalAndInvalidScopesFailClosed(): void
    {
        $x = self::id(1);
        $y = self::id(2);
        $source = self::id(3);
        $target = self::id(4);
        $a = [
            'root_movement_uuid' => self::id(5), 'uuid_payment' => self::id(6),
            'uuid_factura' => self::id(7), 'line_id' => 9, 'root_enrollment_id' => 11,
            'remaining_cents' => 4000, 'current_invoice_uuid' => $source,
        ];
        $b = $a;
        $b['root_movement_uuid'] = self::id(8);
        $p = Plan::prepare(12, 13, $source, $target, 'op', 5000,
            [$x => 2000, $y => 3000], [$x => $a, $y => $b]);
        $q = Plan::prepare(12, 13, $source, $target, 'op', 5000,
            [$y => 3000, $x => 2000], [$y => $b, $x => $a]);
        Assert::same($p, $q);
        foreach ([
            [$source, $target, 5000, [$x => 2000, $y => 3000], [$x => $a]],
            [$source, $target, 5000, [$x => 5000], [$x => $a]],
            [$source, $target, 5001, [$x => 2000, $y => 3000], [$x => $a, $y => $b]],
            [$source, $source, 2000, [$x => 2000], [$x => $a]],
            [$source, $target, 2000, [$x => 2000], [$x => ['current_invoice_uuid' => null] + $a]],
            [$source, $target, 2000, [$x => 2000], [$x => ['current_invoice_uuid' => $a['uuid_factura']] + $a]],
            [$source, $target, 2000, [$x => 2000], [$x => ['remaining_cents' => '4000'] + $a]],
            [$source, $target, 5000, [$x => 2000, $y => 3000],
                [$x => $a, $y => ['uuid_payment' => self::id(9)] + $a]],
        ] as [$s, $d, $total, $parts, $proof]) {
            $failed = false;
            try { Plan::prepare(12, 13, $s, $d, 'op', $total, $parts, $proof); }
            catch (\DomainException) { $failed = true; }
            Assert::same(true, $failed);
        }
    }

    public function testWriterContractBindsScopesAndExactChildren():void
    {
        $x=self::id(1);$y=self::id(2);$source=self::id(3);$target=self::id(4);
        $a=['root_movement_uuid'=>self::id(5),'uuid_payment'=>self::id(6),
            'uuid_factura'=>self::id(7),'line_id'=>9,'root_enrollment_id'=>11,
            'remaining_cents'=>4000,'current_invoice_uuid'=>$source];
        $b=['root_movement_uuid'=>self::id(8)]+$a;
        $proposal=Plan::prepare(12,13,$source,$target,'scope-op',5000,[$x=>2000,$y=>3000],[$x=>$a,$y=>$b]);
        $payload=['idempotency_key'=>'scope-op','order'=>1,'id_insc_origin'=>12,'id_insc_destination'=>13,
            'amount'=>'50.00','currency'=>'EUR','uuid_operation'=>self::id(10),'correlation_id'=>'scope-test','notes'=>null];
        $contract=Plan::writerContract($proposal,$payload);
        Assert::same('REVIEW',$contract['status']);
        Assert::same(false,$contract['executable']);
        Assert::same(2,count($contract['children']));
        Assert::same($contract,Plan::writerContract($proposal,array_reverse($payload,true)));
        $child=$contract['children']['scope-op'];
        Assert::same([$x=>2000],$child['parts']);
        Assert::same($source,$child['input']['source_invoice']);
        Assert::same($target,$child['input']['destination_invoice']);
        Assert::same('20.00',$child['input']['amount']);
        $changed=Plan::writerContract($proposal,['order'=>2]+$payload);
        Assert::same(false,$child['input']['correlation_id']===$changed['children']['scope-op']['input']['correlation_id']);
        foreach ([
            ['idempotency_key'=>'other']+$payload,
            ['amount'=>'50.01']+$payload,
            ['uuid_operation'=>null]+$payload,
            ['source_invoice'=>$source]+$payload,
            ['id_insc_destination'=>14]+$payload,
        ] as $invalid) {
            $failed=false;
            try {Plan::writerContract($proposal,$invalid);} catch (\DomainException) {$failed=true;}
            Assert::same(true,$failed);
        }
        $tampered=$proposal;
        $tampered['manifest']['lots'][$x]['remaining_cents']=3999;
        $failed=false;
        try {Plan::writerContract($tampered,$payload);} catch (\DomainException) {$failed=true;}
        Assert::same(true,$failed);
        $row=['UUID_MOVEMENT'=>self::id(20),'MOVEMENT_TYPE'=>'INTERNAL_TRANSFER','IDEMPOTENCY_KEY'=>'scope-op',
            'CORRELATION_ID'=>$child['input']['correlation_id'],'ORDRE'=>'1','ID_INSC_ORIGEN'=>'12','ID_INSC_DESTI'=>'13',
            'IMPORT'=>'20.00','CURRENCY'=>'EUR','SOURCE_UUID_FACTURA'=>$source,'DESTINATION_UUID_FACTURA'=>$target,
            'UUID_OPERATION'=>self::id(10),'UUID_PAYMENT'=>null,'UUID_CREDIT'=>null,'UUID_FACTURA'=>null,'ID_FACTURA_LINIA'=>null];
        Plan::assertPersistedChild($child,$row,[$x=>2000]);
        Assert::same(true,true);
        foreach ([
            [['SOURCE_UUID_FACTURA'=>$a['uuid_factura']]+$row,[$x=>2000]],
            [['DESTINATION_UUID_FACTURA'=>null]+$row,[$x=>2000]],
            [['UUID_PAYMENT'=>self::id(6)]+$row,[$x=>2000]],
            [['CORRELATION_ID'=>'other']+$row,[$x=>2000]],
            [$row,[$y=>2000]],[$row,[$x=>1999]],
        ] as [$actual,$consumed]) {
            $failed=false;
            try {Plan::assertPersistedChild($child,$actual,$consumed);} catch (\DomainException) {$failed=true;}
            Assert::same(true,$failed);
        }
    }

    public function testPersistedBatchReplayRejectsIncompleteDuplicateOrReversedEffects():void
    {
        $x=self::id(1);$y=self::id(2);$source=self::id(3);$target=self::id(4);
        $a=['root_movement_uuid'=>self::id(5),'uuid_payment'=>self::id(6),
            'uuid_factura'=>self::id(7),'line_id'=>9,'root_enrollment_id'=>11,
            'remaining_cents'=>4000,'current_invoice_uuid'=>$source];
        $b=['root_movement_uuid'=>self::id(8)]+$a;
        $proposal=Plan::prepare(12,13,$source,$target,'scope-replay',5000,[$x=>2000,$y=>3000],[$x=>$a,$y=>$b]);
        $payload=['idempotency_key'=>'scope-replay','order'=>1,'id_insc_origin'=>12,'id_insc_destination'=>13,
            'amount'=>'50.00','currency'=>'EUR','uuid_operation'=>self::id(10),'correlation_id'=>'scope-test','notes'=>null];
        $contract=Plan::writerContract($proposal,$payload);
        $records=[];$ids=[];
        foreach ($contract['children'] as $key=>$child) {
            $p=$child['input'];$uuid=self::id(20+count($records));$ids[]=$uuid;
            $row=['UUID_MOVEMENT'=>$uuid,'MOVEMENT_TYPE'=>'INTERNAL_TRANSFER','IDEMPOTENCY_KEY'=>$key,
                'CORRELATION_ID'=>$p['correlation_id'],'ORDRE'=>'1','ID_INSC_ORIGEN'=>'12','ID_INSC_DESTI'=>'13',
                'IMPORT'=>$p['amount'],'CURRENCY'=>'EUR','SOURCE_UUID_FACTURA'=>$source,'DESTINATION_UUID_FACTURA'=>$target,
                'UUID_OPERATION'=>self::id(10),'UUID_PAYMENT'=>null,'UUID_CREDIT'=>null,'UUID_FACTURA'=>null,'ID_FACTURA_LINIA'=>null];
            $edges=[];
            foreach ($child['parts'] as $lot=>$n) $edges[]=['UUID_MOVEMENT'=>$uuid,'UUID_SOURCE_MOVEMENT'=>$lot,
                'RELATION_TYPE'=>'CONSUMES','IMPORT'=>intdiv($n,100).'.'.str_pad((string)($n%100),2,'0',STR_PAD_LEFT)];
            $records[]=['movement'=>$row,'consumes'=>$edges,'reversed'=>false];
        }
        $result=Plan::verifyPersistedBatch($proposal,$payload,$records);
        Assert::same('REVIEW',$result['status']);
        Assert::same(false,$result['executable']);
        Assert::same($ids,$result['movement_uuids']);
        Assert::same($result,Plan::verifyPersistedBatch($proposal,$payload,array_reverse($records)));
        $first=$records[0];$second=$records[1];$edge=$first['consumes'][0];
        $duplicateUuid=$second;
        $duplicateUuid['movement']['UUID_MOVEMENT']=$first['movement']['UUID_MOVEMENT'];
        $duplicateUuid['consumes'][0]['UUID_MOVEMENT']=$first['movement']['UUID_MOVEMENT'];
        foreach ([
            [$first],[$first,$second,$second],[$first,$first],[$first,$duplicateUuid],
            [['reversed'=>true]+$first,$second],
            [['reversed'=>null]+$first,$second],
            [['consumes'=>[$edge,$edge]]+$first,$second],
            [['consumes'=>[]]+$first,$second],
            [['consumes'=>[['UUID_MOVEMENT'=>self::id(99)]+$edge]]+$first,$second],
            [['consumes'=>[['IMPORT'=>'20.0']+$edge]]+$first,$second],
            [['consumes'=>[['IMPORT'=>'19.99']+$edge]]+$first,$second],
            [['consumes'=>[['RELATION_TYPE'=>'REVERSES']+$edge]]+$first,$second],
            [['movement'=>['IDEMPOTENCY_KEY'=>'other']+$first['movement']]+$first,$second],
            [['movement'=>['SOURCE_UUID_FACTURA'=>null]+$first['movement']]+$first,$second],
        ] as $invalid) {
            $failed=false;
            try {Plan::verifyPersistedBatch($proposal,$payload,$invalid);} catch (\DomainException) {$failed=true;}
            Assert::same(true,$failed);
        }
    }
}
