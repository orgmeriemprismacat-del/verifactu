<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\TransitionalEnrollmentInvoiceScopeJournal as Journal;
use Prisma\Sif\Service\TransitionalEnrollmentInvoiceScopePlan as Plan;
use Prisma\Sif\Tests\Support\Assert;

final class TransitionalEnrollmentInvoiceScopeJournalTest
{
    private static function id(int $n):string
    {
        return sprintf('00000000-0000-4000-8000-%012d',$n);
    }

    private function fixture():array
    {
        $lot=self::id(1);$src=self::id(2);$dst=self::id(3);
        $proof=[$lot=>['root_movement_uuid'=>$lot,'uuid_payment'=>self::id(4),
            'uuid_factura'=>$src,'line_id'=>9,'root_enrollment_id'=>12,
            'remaining_cents'=>4000,'current_invoice_uuid'=>$src]];
        $proposal=Plan::prepare(12,13,$src,$dst,'scope:journal-1',3000,[$lot=>3000],$proof);
        $payload=['idempotency_key'=>'scope:journal-1','order'=>1,'id_insc_origin'=>12,'id_insc_destination'=>13,
            'amount'=>'30.00','currency'=>'EUR','uuid_operation'=>self::id(5),'correlation_id'=>'scope','notes'=>null];
        $verified=['status'=>'REVIEW','executable'=>false,'scope_manifest_sha256'=>$proposal['manifest_sha256'],
            'movement_uuids'=>[self::id(6)]];
        return [$proposal,$payload,$verified,self::id(7),str_repeat('a',64)];
    }

    private static function row(array $event):array
    {
        return ['UUID_EVENT'=>self::id(8),'RESOURCE_TYPE'=>$event['resource_type'],
            'RESOURCE_ID'=>$event['resource_id'],'CORRELATION_ID'=>$event['correlation_id'],
            'CAUSATION_ID'=>$event['causation_id'],'ACTION'=>$event['action'],'RESULT'=>$event['result'],
            'BEFORE_HASH'=>$event['before_hash'],'AFTER_HASH'=>$event['after_hash'],
            'CHANGESET_JSON'=>json_encode(array_reverse($event['changeset'],true),JSON_THROW_ON_ERROR)];
    }

    public function testOriginalManifestSurvivesAuditJsonKeyReordering():void
    {
        [$p,$payload,$v,$decision,$digest]=$this->fixture();
        $event=Journal::auditCandidate($p,$payload,$v,$decision,$digest);
        $result=Journal::decodeEvent(self::row($event),$payload['idempotency_key']);
        Assert::same('REVIEW',$result['status']);
        Assert::same(false,$result['executable']);
        Assert::same($p,$result['manifest']['proposal']);
        Assert::same($payload,$result['manifest']['payload']);
        Assert::same($v['movement_uuids'],$result['manifest']['movement_uuids']);
        Assert::same($decision,$result['manifest']['decision_event_uuid']);
        Assert::same($digest,$result['manifest']['decision_sha256']);
        Assert::same($event['after_hash'],$result['sha256']);
        Assert::same($event,Journal::auditCandidate($p,array_reverse($payload,true),$v,$decision,$digest));
        Assert::same(Journal::correlation('Scope:Journal-1'),Journal::correlation('scope:journal-1'));
    }

    public function testRejectTamperingOrUntrustedEventMetadata():void
    {
        [$p,$payload,$v,$decision,$digest]=$this->fixture();
        $event=Journal::auditCandidate($p,$payload,$v,$decision,$digest);
        $row=self::row($event);
        foreach ([
            ['RESOURCE_ID'=>self::id(99)],['CAUSATION_ID'=>null],['RESULT'=>'APPLIED'],
            ['AFTER_HASH'=>str_repeat('0',64)],['BEFORE_HASH'=>str_repeat('0',64)],
            ['CORRELATION_ID'=>str_repeat('0',64)],['ACTION'=>'FUND_PROJECTION_ACK'],
            ['UUID_EVENT'=>'invalid'],['RESOURCE_TYPE'=>'TRANSITIONAL_FUND_PROJECTION'],
        ] as $change) {
            Assert::throws(\DomainException::class,fn()=>Journal::decodeEvent($change+$row,$payload['idempotency_key']));
        }
        $changes=$event['changeset'];
        $changes['canonical_json']=str_replace('30.00','31.00',$changes['canonical_json']);
        Assert::throws(\DomainException::class,fn()=>Journal::decodeEvent(
            ['CHANGESET_JSON'=>json_encode($changes,JSON_THROW_ON_ERROR)]+$row,$payload['idempotency_key']));
        Assert::throws(\DomainException::class,fn()=>Journal::decodeEvent($row,'Scope:Journal-1'));
    }

    public function testCandidateIsNotAuthorizationAndRequiresExactPrivateEvidence():void
    {
        [$p,$payload,$v,$decision,$digest]=$this->fixture();
        foreach ([
            [$payload,['executable'=>true]+$v,$decision,$digest],
            [$payload,['movement_uuids'=>[]]+$v,$decision,$digest],
            [$payload,['scope_manifest_sha256'=>str_repeat('0',64)]+$v,$decision,$digest],
            [['notes'=>'arbitrary free text']+$payload,$v,$decision,$digest],
            [['correlation_id'=>'arbitrary free text']+$payload,$v,$decision,$digest],
            [$payload,$v,'invalid',$digest],
            [$payload,$v,$decision,'invalid'],
        ] as [$input,$verified,$d,$h]) {
            Assert::throws(\DomainException::class,fn()=>Journal::auditCandidate($p,$input,$verified,$d,$h));
        }
        foreach (['123','scope key','',str_repeat('x',161)] as $key)
            Assert::throws(\DomainException::class,fn()=>Journal::correlation($key));
    }
}
