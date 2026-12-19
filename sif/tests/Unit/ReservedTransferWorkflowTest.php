<?php
declare(strict_types=1);
namespace Prisma\Sif\Tests\Unit;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Service\ReservedTransferWorkflow as Workflow;

final class ReservedTransferWorkflowTest
{
    private const LOT='00000000-0000-4000-8000-000000000001';
    private const CASE_ID='00000000-0000-4000-8000-000000000002';
    public function testCommandRejectsClientAuthorityAndIncompleteConfirmation():void
    {
        $p=['action'=>'transfer_preview','origin'=>17,'destination'=>18,'case_id'=>self::CASE_ID];
        Workflow::validate($p);
        foreach (['roles','amount','approval_ref','version','actor_id','parts','digest','fiscal_resolved'] as $field)
            Assert::throws(\DomainException::class,fn()=>Workflow::validate($p+[$field=>1]));
        Assert::throws(\DomainException::class,fn()=>Workflow::validate(array_replace($p,['destination'=>17])));
        $p['action']='transfer_confirm';
        Assert::throws(\DomainException::class,fn()=>Workflow::validate($p));
        Workflow::validate($p+['version'=>2,'digest'=>str_repeat('a',64)]);
    }
    private static function fixture():array
    {
        return [['origin'=>17,'case_id'=>self::CASE_ID,'version'=>2,'actor_id'=>'actor','own'=>[self::LOT=>3000]],
            [17=>['idpag'=>1,'before_cents'=>5000],18=>['idpag'=>2,'before_cents'=>0]],
            ['ledger_cents'=>5000,'web_cents'=>5000,'protected_cents'=>1000,'receipts_verified'=>true,
                'owner_verified'=>true,'eligible_lots'=>[self::LOT=>5000],'receipt_roots_by_lot'=>[self::LOT=>self::LOT]],
            [self::LOT=>4000],['parts'=>[self::LOT=>2250],'approval_ref'=>'approval-1'],18];
    }
    public function testPreviewBindsActorVersionApprovalAmountsAndIdpag():void
    {
        $args=self::fixture();$p=Workflow::proposal(...$args)['preview'];
        Assert::same(2250,$p['amount']);Assert::same(750,$p['remaining']);
        foreach ([[0,'actor_id','another'],[0,'version',3],[4,'approval_ref','new'],[4,'parts',[self::LOT=>2000]],
            [1,18,['idpag'=>3,'before_cents'=>0]]] as [$i,$key,$value]) {
            $changed=$args;$changed[$i][$key]=$value;
            Assert::notSame($p['digest'],Workflow::proposal(...$changed)['preview']['digest']);
        }
    }
    public function testUnverifiedAndOverdrawnPreviewRejected():void
    {
        foreach ([[2,'owner_verified',false],[2,'protected_cents',1001],[2,'receipts_verified',false],
            [2,'ownership_review_only',true],[2,'web_cents',4999],[4,'parts',[self::LOT=>3001]]] as [$i,$key,$value]) {
            $args=self::fixture();$args[$i][$key]=$value;
            Assert::throws(\DomainException::class,fn()=>Workflow::proposal(...$args));
        }
    }
}
