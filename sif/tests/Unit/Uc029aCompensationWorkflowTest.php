<?php
declare(strict_types=1);
namespace Prisma\Sif\Tests\Unit;
use Prisma\Sif\Tests\Support\Assert;
require_once dirname(__DIR__, 3) . '/intranet/Uc029aCompensationWorkflow.php';
final class Uc029aCompensationWorkflowTest
{
    private function input(): array { return ['uuid_credit' => '11111111-1111-4111-8111-111111111111', 'uuid_factura' => '22222222-2222-4222-8222-222222222222', 'amount' => '20.01', 'movement_date' => '2026-10-26', 'target_enrollment_id' => '20', 'notes' => 'original']; }
    public function testPrepareConfirmAndNewOrderHaveServerOwnedIdentity(): void
    {
        $state=[]; $client=new Uc029aFakeClient(); $saved=[];
        $w=new \Uc029aCompensationWorkflow($client,'actor',['FACTURACIO'],$state, function(array $s) use (&$saved): void {$saved[]=$s['status'];});
        $draft=$w->prepare($this->input()+['actor_id'=>'attacker','idempotency_key'=>'forged']);
        Assert::same(0,count($client->calls)); Assert::same('PREPARED',$draft['draft']['status']);
        $id=$draft['draft']['id']; Assert::same('actor',$state['actor_id']);
        $result=$w->confirm($id,true);
        Assert::same('CONFIRMED',$result['draft']['status']);
        Assert::same(['UNCERTAIN','CONFIRMED'],$saved);
        Assert::same('INTRANET|COMPENSACIO|COMMAND:'.$id,$client->calls[0]['idempotency_key']);
        Assert::same(str_repeat('a',64),$client->calls[0]['expected_context_hash']);
        $w->confirm($id,true); Assert::same(1,count($client->calls));
        $w->reset(); $next=$w->prepare($this->input()); Assert::notSame($id,$next['draft']['id']);
    }
    public function testTimeoutBlocksNewOrderAndResumesIdenticalPayload(): void
    {
        $state=[]; $client=new Uc029aFakeClient(); $client->mode='timeout';
        $w=new \Uc029aCompensationWorkflow($client,'actor',['FACTURACIO'],$state);
        $id=$w->prepare($this->input())['draft']['id']; $w->confirm($id,true);
        Assert::same('UNCERTAIN',$w->current()['draft']['status']);
        Assert::throws(\RuntimeException::class,fn()=>$w->reset(),409);
        Assert::throws(\RuntimeException::class,fn()=>$w->prepare($this->input()),409);
        $client->mode='reject'; $w->confirm($id,false);
        Assert::same('UNCERTAIN',$w->current()['draft']['status']);
        $client->mode='ok'; $reloaded=new \Uc029aCompensationWorkflow($client,'actor',['FACTURACIO'],$state);
        $reloaded->confirm($id,false);
        Assert::same('CONFIRMED',$state['status']);
        Assert::same($client->calls[0],$client->calls[1]); Assert::same($client->calls[0],$client->calls[2]);
    }
    public function testDueReviewAndExpiredOrForeignDraftNeverDispatch(): void
    {
        $state=[]; $client=new Uc029aFakeClient(); $client->due=true;
        $w=new \Uc029aCompensationWorkflow($client,'actor',['FACTURACIO'],$state);
        $id=$w->prepare($this->input())['draft']['id'];
        Assert::throws(\RuntimeException::class,fn()=>$w->confirm($id,false),422);
        Assert::throws(\RuntimeException::class,fn()=>$w->confirm('another',true),409);
        $foreign=new \Uc029aCompensationWorkflow($client,'other',['FACTURACIO'],$state);
        Assert::throws(\RuntimeException::class,fn()=>$foreign->confirm($id,true),403);
        Assert::throws(\RuntimeException::class,fn()=>$foreign->prepare($this->input()),403);
        $state['prepared_at']=time()-901;
        Assert::throws(\RuntimeException::class,fn()=>$w->confirm($id,true),409);
        Assert::same([], $client->calls);
    }
    public function testRejectsContradictoryPreviewAndAcknowledgement(): void
    {
        $state=[]; $client=new Uc029aFakeClient(); $client->wrongPreview=true;
        $w=new \Uc029aCompensationWorkflow($client,'actor',['FACTURACIO'],$state);
        Assert::throws(\RuntimeException::class,fn()=>$w->prepare($this->input()),422); Assert::same([],$state);
        $client->wrongPreview=false; $client->mode='wrong'; $id=$w->prepare($this->input())['draft']['id'];
        $w->confirm($id,true); Assert::same('UNCERTAIN',$state['status']);
    }
    public function testFirstAttemptTypedRejectionPermitsCorrection(): void
    {
        $state=[]; $client=new Uc029aFakeClient(); $client->mode='reject';
        $w=new \Uc029aCompensationWorkflow($client,'actor',['FACTURACIO'],$state);
        $id=$w->prepare($this->input())['draft']['id']; $w->confirm($id,true);
        Assert::same('REJECTED',$state['status']); $w->reset(); Assert::same([],$state);
    }
}
final class Uc029aFakeClient
{
    public array $calls=[]; public string $mode='ok'; public bool $due=false; public bool $wrongPreview=false;
    public function previewCredit(string $actor,array $roles,string $credit,string $invoice,array $payment): array
    { return ['_http_status'=>200,'ok'=>true,'mutation_performed'=>false,'uuid_credit'=>$credit,'uuid_factura'=>$invoice,
        'amount'=>$this->wrongPreview?'99.00':$payment['amount'],'movement_date'=>strlen($payment['movement_date'])===10?$payment['movement_date'].' 00:00:00':$payment['movement_date'],'notes'=>trim($payment['notes']??''),'review_required'=>$this->due,'context_hash'=>str_repeat('a',64),
        'holder_name'=>'Client Exemple','source_type'=>'BAIXA','num_visible'=>'A2026/1','import_disponible'=>'80.00','invoice_outstanding'=>'120.00',
        'target_enrollment_id'=>$payment['target_enrollment_id']??null]; }
    public function applyCredit(string $actor,array $roles,string $credit,string $invoice,array $payment): array
    {
        $this->calls[]=$payment;
        if($this->mode==='timeout')throw new \RuntimeException('timeout');
        if($this->mode==='reject')return ['_http_status'=>409,'ok'=>false,'command_rejected'=>true,'mutation_performed'=>false,'payment_idempotency_key'=>$payment['idempotency_key']];
        return ['_http_status'=>200,'ok'=>true,'uuid_credit'=>$credit,'uuid_factura'=>$invoice,
            'payment_idempotency_key'=>$this->mode==='wrong'?'wrong':$payment['idempotency_key'],
            'uuid_payment'=>'33333333-3333-4333-8333-333333333333','idempotency_reused'=>count($this->calls)>1,'import_disponible'=>'59.99'];
    }
}
