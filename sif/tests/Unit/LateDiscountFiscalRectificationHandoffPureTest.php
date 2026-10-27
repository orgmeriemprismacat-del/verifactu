<?php

declare(strict_types=1);

namespace Prisma\Sif\Service {
    final class InternalRectificationScopeResolver {
        public function resolve(array $actor):array {
            ++$GLOBALS['uc090_fiscal_scope_calls'];
            if (($actor['actor_id']??'')!=='fiscal-secretaria'
                || !in_array('FISCAL', $actor['roles']??[], true)) {
                throw new \DomainException('Fiscal role unavailable');
            }
            $actor['rectification_scope']=['preview'=>true,'issue'=>true];
            return $actor;
        }
    }
    final class RectificationCommandService {
        public array $last=[];
        public bool $deny=false;
        public function preview(array $actor,string $uuid,array $input,array $classification,array $context=[]):array {
            $this->last=['action'=>'preview','actor'=>$actor,'invoice'=>$uuid,
                'correction'=>$input,'classification'=>$classification,'context'=>$context];
            return ['ok'=>!$this->deny,'fingerprint'=>str_repeat('a',64),'action'=>'preview'];
        }
        public function confirm(array $actor,string $uuid,array $input,array $classification,
            string $fingerprint,array $context=[]):array {
            $this->last=['action'=>'confirm','actor'=>$actor,'invoice'=>$uuid,
                'correction'=>$input,'classification'=>$classification,
                'fingerprint'=>$fingerprint,'context'=>$context];
            return ['ok'=>!$this->deny,'action'=>'confirm','uuid_factura_rectificativa'=>'id-only'];
        }
    }
}
namespace {
require_once __DIR__.'/../../src/Service/LateDiscountFiscalRectificationHandoff.php';
use Prisma\Sif\Service\LateDiscountFiscalRectificationHandoff;
use Prisma\Sif\Service\RectificationCommandService;
use Prisma\Sif\Service\InternalRectificationScopeResolver;
$pass=0;
$ok=static function(bool $v,string $description)use(&$pass):void{
    if(!$v)throw new RuntimeException('UC090 fiscal bridge '.$description);++$pass;
};
$deny=static function(callable $job,string $description)use($ok):void{
    try{$job();}catch(DomainException|InvalidArgumentException $e){$ok(true,$description);return;}
    throw new RuntimeException('Expected UC090 fiscal denial '.$description);
};
$invoice='11111111-1111-4111-8111-111111111111';
$decision='22222222-2222-4222-8222-222222222222';
$case='UC090-APPROVAL-42';
$source=[
    'status'=>'HUMAN_FISCAL_CLASSIFICATION_APPROVED','case_id'=>$case,
    'invoice_uuid'=>$invoice,'commercial_grant_status'=>'COMMERCIAL_APPROVAL_RECORDED_FISCAL_REVIEW',
    'approved_reduction_cents'=>2000,
    'grant_fingerprint'=>str_repeat('a',64),
    'fiscal_approval_fingerprint'=>str_repeat('b',64),
    'human_fiscal_approval_verified'=>true,
    'fiscal_effect_authorized'=>true,'financial_effect_authorized'=>false,
    'correction'=>['mode'=>'DIFERENCIES','amount'=>'-20.00'],
    'classification'=>[
       'source_uc'=>'UC-74','decision'=>'RECTIFICATION',
       'invoice_type'=>'R1','rectification_mode'=>'DIFERENCIES',
       'reason_code'=>'LATE_DISCOUNT','policy_version'=>'UC074_APPROVED_V1',
       'decision_event_uuid'=>$decision,
    ],
];
$readCount=0;
$reader=static function(string $id,string $fiscal)use(&$source,&$readCount):array{
    ++$readCount;
    if ($fiscal!==$source['invoice_uuid']) throw new DomainException('Wrong invoice');
    return $source;
};
$command=new RectificationCommandService();
$bridge=new LateDiscountFiscalRectificationHandoff(
    $command,new InternalRectificationScopeResolver(),$reader
);
$actor=['actor_id'=>'fiscal-secretaria','roles'=>['FISCAL']];
$GLOBALS['uc090_fiscal_scope_calls']=0;
$run=static fn()=>$bridge->preview($actor,$case,$invoice);
$ack=$run();
$ok(($ack['action']??null)==='preview','reuses existing UC005 preview');
$ok(($ack['uc090_followup_status']??null)==='FISCAL_PREVIEW_PENDING_REVIEW',
    'commercial work remains separate from fiscal');
$ok(($ack['financial_effect_authorized']??null)===false
    && ($ack['bank_refund_authorized']??null)===false
    && ($ack['credit_balance_authorized']??null)===false,'no bank or credit authority');
$ok(($command->last['classification']['decision_event_uuid']??null)===$decision,
    'human UC074 event passed unchanged');
$ok(($command->last['correction']['amount']??null)==='-20.00',
    'fiscal amount comes from human fiscal source');
$ok(($GLOBALS['uc090_fiscal_scope_calls']??0)===1,'fiscal authorization independent');
$confirmed=$bridge->confirm($actor,$case,$invoice,str_repeat('a',64));
$ok(($confirmed['action']??null)==='confirm'
    && ($confirmed['financial_effect_authorized']??null)===false,'UC005 confirm no refund');
$ok(($command->last['context']['reject_previously_rectified_original']??null)===true,
    'original cannot be rectified twice silently');
$ok($readCount===2,'source reread on actual confirm');
$deny(fn()=>$bridge->confirm($actor,$case,$invoice,'bad'),'unknown preview hash');
$stored=$source;$source['human_fiscal_approval_verified']=false;
$deny($run,'cannot guess fiscal approval from commercial discount');$source=$stored;
$stored=$source;$source['commercial_grant_status']='PENDING';
$deny($run,'commercial grant incomplete');$source=$stored;
$stored=$source;$source['invoice_uuid']='33333333-3333-4333-8333-333333333333';
$deny($run,'human fiscal decision for another invoice');$source=$stored;
$stored=$source;$source['classification']['source_uc']='UC-090';
$deny($run,'UC090 cannot self-classify taxes');$source=$stored;
$stored=$source;$source['classification']['invoice_type']='R2';
$deny($run,'only legitimate rectification types');$source=$stored;
$stored=$source;$source['classification']['rectification_mode']='SUBSTITUCIO';
$deny($run,'classified mode must match fiscal input');$source=$stored;
$stored=$source;$source['financial_effect_authorized']=true;
$deny($run,'fiscal decision cannot authorize refund');$source=$stored;
$stored=$source;$source['fiscal_approval_fingerprint']='weak';
$deny($run,'fiscal decision hash required');$source=$stored;
$stored=$source;$source['classification']['decision_event_uuid']='bad';
$deny($run,'canonical UC074 event required');$source=$stored;
$command->deny=true;
$deny($run,'native command failure cannot be claimed success');
$command->deny=false;
$deny(fn()=>$bridge->preview(['actor_id'=>'secretaria','roles'=>['PUBLIC']],$case,$invoice),
    'lack of fiscal role denied');
$ok($pass===21,'all human fiscal command boundary assertions');
echo "$pass PASS / 0 FAIL\n";
}
