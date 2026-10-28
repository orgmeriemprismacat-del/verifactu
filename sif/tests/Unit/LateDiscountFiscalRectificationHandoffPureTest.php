<?php

declare(strict_types=1);

namespace Prisma\Sif\Service {
    final class InternalRectificationScopeResolver {
        public function resolve(array $actor):array {
            ++$GLOBALS['uc090_fiscal_scope_calls'];
            if (($actor['actor_id']??'')!=='fiscal-secretaria' || !in_array('FISCAL',$actor['roles']??[],true)) {
                throw new \DomainException('Fiscal role unavailable');
            }
            $actor['rectification_scope']=['preview'=>true,'issue'=>true]; return $actor;
        }
    }
    final class RectificationCommandService {
        public array $last=[];
        public bool $deny=false;
        public mixed $effect='-20.00';
        public string $hash;
        public int $confirms=0;
        public function __construct(){$this->hash=str_repeat('a',64);}
        public function preview(array $actor,string $uuid,array $input,array $classification,array $context=[]):array {
            $this->last=['action'=>'preview','actor'=>$actor,'invoice'=>$uuid,
                'correction'=>$input,'classification'=>$classification,'context'=>$context];
            return ['ok'=>!$this->deny,'fingerprint'=>$this->hash,'action'=>'preview',
                'uuid_factura_rectificada'=>$uuid,'classification'=>$classification,
                'fiscal_effect'=>['amount'=>$this->effect,'source'=>'RECTIFICATION_DELTA','refund_amount'=>null]];
        }
        public function confirm(array $actor,string $uuid,array $input,array $classification,
            string $fingerprint,array $context=[]):array {
            ++$this->confirms;
            $this->last=['action'=>'confirm','actor'=>$actor,'invoice'=>$uuid,
                'correction'=>$input,'classification'=>$classification,'fingerprint'=>$fingerprint,'context'=>$context];
            return ['ok'=>!$this->deny,'action'=>'confirm','uuid_factura'=>'33333333-3333-4333-8333-333333333333',
                'uuid_factura_rectificada'=>$uuid,'fingerprint'=>$fingerprint,'fingerprint_verified'=>true];
        }
    }
}
namespace {
require_once __DIR__.'/../../src/Service/LateDiscountFiscalRectificationHandoff.php';
use Prisma\Sif\Service\LateDiscountFiscalRectificationHandoff;
use Prisma\Sif\Service\RectificationCommandService;
use Prisma\Sif\Service\InternalRectificationScopeResolver;
$pass=0;
$ok=static function(bool $v,string $name)use(&$pass):void{if(!$v)throw new RuntimeException('FAIL '.$name);++$pass;};
$deny=static function(callable $call,string $name)use($ok):void{
    try{$call();}catch(DomainException|InvalidArgumentException){$ok(true,$name);return;}
    throw new RuntimeException('Expected rejection '.$name);
};
$invoice='11111111-1111-4111-8111-111111111111';$case='UC090-APPROVAL-42';
$source=['status'=>'HUMAN_FISCAL_CLASSIFICATION_APPROVED','case_id'=>$case,'invoice_uuid'=>$invoice,
    'commercial_grant_status'=>'COMMERCIAL_APPROVAL_RECORDED_FISCAL_REVIEW','approved_reduction_cents'=>2000,
    'grant_fingerprint'=>str_repeat('a',64),'fiscal_approval_fingerprint'=>str_repeat('b',64),
    'human_fiscal_approval_verified'=>true,'fiscal_effect_authorized'=>true,'financial_effect_authorized'=>false,
    'correction'=>['mode'=>'DIFERENCIES','amount'=>'-20.00'],
    'classification'=>['source_uc'=>'UC-74','decision'=>'RECTIFICATION','invoice_type'=>'R1',
        'rectification_mode'=>'DIFERENCIES','reason_code'=>'LATE_DISCOUNT','policy_version'=>'UC074_APPROVED_V1',
        'decision_event_uuid'=>'22222222-2222-4222-8222-222222222222']];
$reads=0;
$reader=static function(string $case,string $invoice)use(&$source,&$reads):array{++$reads;return $source;};
$command=new RectificationCommandService();$GLOBALS['uc090_fiscal_scope_calls']=0;
$bridge=new LateDiscountFiscalRectificationHandoff($command,new InternalRectificationScopeResolver(),$reader);
$actor=['actor_id'=>'fiscal-secretaria','roles'=>['FISCAL'],'request_id'=>'TRANSPORT-REQUEST-1'];
$run=static fn()=>$bridge->preview($actor,$case,$invoice);
$ack=$run();
$ok($ack['action']==='preview','native preview used');
$ok($ack['uc090_followup_status']==='FISCAL_PREVIEW_PENDING_REVIEW','fiscal state separate');
$ok($ack['financial_effect_authorized']===false&&$ack['bank_refund_authorized']===false&&$ack['credit_balance_authorized']===false,'no money authority');
$ok($command->last['classification']['decision_event_uuid']===$source['classification']['decision_event_uuid'],'human event unchanged');
$ok($command->last['correction']['amount']==='-20.00','approved input unchanged');
$ok($GLOBALS['uc090_fiscal_scope_calls']===1,'independent fiscal role');
$ok($command->last['actor']['request_id']==='TRANSPORT-REQUEST-1','authenticated transport identity preserved');
$ok(strlen($ack['uc090_binding_fingerprint'])===64,'commercial/fiscal preview binding');
$r=$bridge->confirm($actor,$case,$invoice,$ack['fingerprint'],$ack['uc090_binding_fingerprint']);
$ok($r['action']==='confirm'&&$r['financial_effect_authorized']===false,'confirm delegates without refund');
$ok($command->last['context']['reject_previously_rectified_original']===true,'duplicate original blocked');
$ok($reads===2,'source read again before actual confirm');
$ok($command->confirms===1,'exactly one execution');
$deny(fn()=>$bridge->confirm($actor,$case,$invoice,'bad'),'malformed preview fingerprint');
$deny(fn()=>$bridge->confirm($actor,$case,$invoice,str_repeat('f',64)),'stale preview fingerprint');
$deny(fn()=>$bridge->confirm($actor,$case,$invoice,$ack['fingerprint'],str_repeat('f',64)),'wrong grant binding');
foreach (['human_fiscal_approval_verified'=>false,'commercial_grant_status'=>'PENDING','financial_effect_authorized'=>true,
    'fiscal_approval_fingerprint'=>'weak','invoice_uuid'=>'44444444-4444-4444-8444-444444444444'] as $key=>$value) {
    $saved=$source;$source[$key]=$value;$deny($run,'invalid fiscal source '.$key);$source=$saved;
}
foreach (['source_uc'=>'UC-090','invoice_type'=>'R2','rectification_mode'=>'SUBSTITUCIO','decision_event_uuid'=>'bad'] as $key=>$value) {
    $saved=$source;$source['classification'][$key]=$value;$deny($run,'invalid classification '.$key);$source=$saved;
}
foreach (['-19.99','-20.01','20.00','0.00','-0.00',-20.0,null,'-2e1','-20.000'] as $bad) {
    $command->effect=$bad;$deny($run,'wrong fiscal effect cannot be previewed');
    $deny(fn()=>$bridge->confirm($actor,$case,$invoice,$ack['fingerprint']),'wrong fiscal effect cannot execute');
}
$command->effect='-20.00';$command->deny=true;$deny($run,'canonical error not success');$command->deny=false;
$deny(fn()=>$bridge->preview(['actor_id'=>'secretaria','roles'=>['PUBLIC']],$case,$invoice),'no fiscal role');
$ok($command->confirms===1,'all negative tests prevented fiscal writes');
$old=$source;$source['grant_fingerprint']=str_repeat('d',64);
$ok($run()['uc090_binding_fingerprint']!==$ack['uc090_binding_fingerprint'],'new grant cannot reuse displayed binding');$source=$old;
echo "$pass PASS / 0 FAIL\n";
}
