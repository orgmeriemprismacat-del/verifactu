<?php
declare(strict_types=1);
namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\TransitionalEnrollmentMultiInvoiceScopePlan as Multi;
use Prisma\Sif\Tests\Support\Assert;

final class TransitionalEnrollmentMultiInvoiceScopePlanTest
{
    private static function uuid(int $n):string {return sprintf('00000000-0000-4000-8000-%012d',$n);}

    private static function fixture():array
    {
        $lot1=self::uuid(1);$lot2=self::uuid(2);$lot3=self::uuid(3);
        $p=['idempotency_key'=>'UC006|SCOPE|42','order'=>1,'id_insc_origin'=>17,'id_insc_destination'=>18,
            'amount'=>'60.00','currency'=>'EUR','uuid_operation'=>self::uuid(99),'correlation_id'=>'scope-test','notes'=>null];
        $parts=[$lot1=>1000,$lot2=>2000,$lot3=>3000];
        $dest=[$lot1=>self::uuid(22),$lot2=>self::uuid(23),$lot3=>self::uuid(22)];
        $base=['root_movement_uuid'=>self::uuid(10),'uuid_payment'=>self::uuid(11),'uuid_factura'=>self::uuid(12),
            'line_id'=>100,'root_enrollment_id'=>15,'remaining_cents'=>4000];
        $attrs=[$lot1=>$base+['current_invoice_uuid'=>self::uuid(20)],
            $lot2=>$base+['current_invoice_uuid'=>self::uuid(21)],
            $lot3=>array_replace($base,['root_movement_uuid'=>self::uuid(13),'uuid_payment'=>self::uuid(14),
                'current_invoice_uuid'=>self::uuid(20)])];
        return [$p,$parts,$dest,$attrs];
    }

    private static function records(array $manifest):array
    {
        $groups=[];$i=100;
        foreach (Multi::contracts($manifest) as $key=>$contract) {
            foreach ($contract['children'] as $childKey=>$child) {
                $p=$child['input'];$uuid=self::uuid(++$i);$consumed=[];
                foreach ($child['parts'] as $lot=>$n) $consumed[]=['UUID_MOVEMENT'=>$uuid,'UUID_SOURCE_MOVEMENT'=>$lot,
                    'IMPORT'=>intdiv($n,100).'.'.str_pad((string)($n%100),2,'0',STR_PAD_LEFT),'RELATION_TYPE'=>'CONSUMES'];
                $groups[$key][]=['movement'=>['UUID_MOVEMENT'=>$uuid,'MOVEMENT_TYPE'=>'INTERNAL_TRANSFER','IDEMPOTENCY_KEY'=>$childKey,
                    'CORRELATION_ID'=>$p['correlation_id'],'ORDRE'=>$p['order'],'ID_INSC_ORIGEN'=>$p['source_enrollment_id'],
                    'ID_INSC_DESTI'=>$p['target_enrollment_id'],'IMPORT'=>$p['amount'],'CURRENCY'=>'EUR',
                    'SOURCE_UUID_FACTURA'=>$p['source_invoice'],'DESTINATION_UUID_FACTURA'=>$p['destination_invoice'],
                    'UUID_OPERATION'=>$p['uuid_operation'],'UUID_PAYMENT'=>null,'UUID_CREDIT'=>null,'UUID_FACTURA'=>null,'ID_FACTURA_LINIA'=>null],
                    'reversed'=>false,'consumes'=>$consumed];
            }
        }
        return $groups;
    }

    public function testPartitionsByCurrentInvoiceAndExplicitDestinationNotPhysicalRoot():void
    {
        [$p,$parts,$dest,$attrs]=self::fixture();$m=Multi::prepare($p,$parts,$dest,$attrs);
        Assert::same('REVIEW',$m['status']);Assert::same(false,$m['executable']);
        $prefix=Multi::prefix($p['idempotency_key']);
        Assert::same([$prefix.'1',$prefix.'2'],array_keys($m['manifest']['groups']));
        $a=$m['manifest']['groups'][$prefix.'1']['proposal']['manifest'];
        $b=$m['manifest']['groups'][$prefix.'2']['proposal']['manifest'];
        Assert::same(self::uuid(20),$a['source_invoice']);Assert::same(self::uuid(12),$a['lots'][self::uuid(1)]['original_invoice_uuid']);
        Assert::same(4000,$a['amount_cents']);Assert::same(2000,$b['amount_cents']);
        Assert::same([2,1],array_map('count',array_column(Multi::contracts($m),'children')));
    }

    public function testCanonicalSelectionSurvivesInputOrderingAndBindsAllScopes():void
    {
        [$p,$parts,$dest,$attrs]=self::fixture();$a=Multi::prepare($p,$parts,$dest,$attrs);
        Assert::same($a,Multi::prepare(array_reverse($p,true),array_reverse($parts,true),array_reverse($dest,true),array_reverse($attrs,true)));
        $dest[self::uuid(2)]=self::uuid(24);$b=Multi::prepare($p,$parts,$dest,$attrs);
        Assert::notSame($a['sha256'],$b['sha256']);
        $a['manifest']['groups'][array_key_first($a['manifest']['groups'])]['payload']['amount']='10.00';
        Assert::throws(\DomainException::class,fn()=>Multi::contracts($a));
    }

    public function testRejectsMissingOrExtraDestinationAndMixedPhysicalIdentity():void
    {
        [$p,$parts,$dest,$attrs]=self::fixture();
        Assert::throws(\DomainException::class,fn()=>Multi::prepare($p,$parts,array_slice($dest,1,null,true),$attrs));
        Assert::throws(\DomainException::class,fn()=>Multi::prepare($p,$parts,$dest+[self::uuid(90)=>self::uuid(22)],$attrs));
        $bad=$dest;$bad[self::uuid(1)]=self::uuid(20);
        Assert::throws(\DomainException::class,fn()=>Multi::prepare($p,$parts,$bad,$attrs));
        $bad=$attrs;$bad[self::uuid(2)]['uuid_payment']=self::uuid(80);
        Assert::throws(\DomainException::class,fn()=>Multi::prepare($p,$parts,$dest,$bad));
        $bad=$attrs;$bad[self::uuid(2)]['current_invoice_uuid']=null;
        Assert::throws(\DomainException::class,fn()=>Multi::prepare($p,$parts,$dest,$bad));
    }

    public function testReadbackRequiresAllGroupsExactMovementAndProvenance():void
    {
        [$p,$parts,$dest,$attrs]=self::fixture();$m=Multi::prepare($p,$parts,$dest,$attrs);
        $records=self::records($m);$keys=array_keys($records);
        $verified=Multi::verifyPersisted($m,array_reverse($records,true));
        Assert::same([self::uuid(101),self::uuid(102),self::uuid(103)],$verified['movement_uuids']);
        Assert::same(false,$verified['executable']);
        Assert::throws(\DomainException::class,fn()=>Multi::verifyPersisted($m,[$keys[0]=>$records[$keys[0]]]));
        $bad=$records;$bad[$keys[1]][0]['movement']['SOURCE_UUID_FACTURA']=self::uuid(20);
        Assert::throws(\DomainException::class,fn()=>Multi::verifyPersisted($m,$bad));
        $bad=$records;$bad[$keys[1]][0]['consumes'][0]['IMPORT']='29.99';
        Assert::throws(\DomainException::class,fn()=>Multi::verifyPersisted($m,$bad));
        $bad=$records;$bad[$keys[1]][0]['reversed']=true;
        Assert::throws(\DomainException::class,fn()=>Multi::verifyPersisted($m,$bad));
    }

    public function testCrossScopeDuplicateMovementCannotBeReused():void
    {
        [$p,$parts,$dest,$attrs]=self::fixture();$m=Multi::prepare($p,$parts,$dest,$attrs);
        $records=self::records($m);$keys=array_keys($records);
        $reuse=$records[$keys[0]][0]['movement']['UUID_MOVEMENT'];
        $records[$keys[1]][0]['movement']['UUID_MOVEMENT']=$reuse;
        $records[$keys[1]][0]['consumes'][0]['UUID_MOVEMENT']=$reuse;
        Assert::throws(\DomainException::class,fn()=>Multi::verifyPersisted($m,$records));
        Assert::throws(\DomainException::class,fn()=>Multi::prefix(Multi::prefix($p['idempotency_key']).'1'));
    }
    public function testSealsMustShareExactDecisionAndOriginalProposal():void
    {
        [$p,$parts,$dest,$attrs]=self::fixture();$m=Multi::prepare($p,$parts,$dest,$attrs);
        $records=self::records($m);$seals=[];
        foreach ($m['manifest']['groups'] as $key=>$group) {
            $seals[$key]=['manifest'=>$group+['decision_event_uuid'=>self::uuid(90),
                'decision_sha256'=>str_repeat('a',64),'movement_uuids'=>array_column(array_column($records[$key],'movement'),'UUID_MOVEMENT')]];
        }
        Assert::same(false,Multi::verifySeals($m,$seals)['executable']);
        $keys=array_keys($seals);
        $bad=$seals;$bad[$keys[1]]['manifest']['decision_sha256']=str_repeat('b',64);
        Assert::throws(\DomainException::class,fn()=>Multi::verifySeals($m,$bad));
        $bad=$seals;$bad[$keys[0]]['manifest']['payload']['amount']='1.00';
        Assert::throws(\DomainException::class,fn()=>Multi::verifySeals($m,$bad));
    }
}
