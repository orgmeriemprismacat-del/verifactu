<?php
declare(strict_types=1);
require __DIR__.'/run-uc020b-canonical-backend-fakepdo.php';
use Prisma\Sif\Service\DiscountEvidenceReviewRecord as Review;
use Prisma\Sif\Service\DiscountEvidenceNoticeDeliverySource as Delivery;

foreach([false,true] as $legacy){
foreach(['5','6','7','8'] as $type){
    foreach([['APPROVED',false,'80.00',false],['REJECTED',false,'100.00',false],['REJECTED',true,'90.00',false],
        ['REJECTED',false,'100.00',true],['REJECTED',true,'90.00',true]] as [$decision,$ap,$net,$without]){
        $f=fixture($decision,$ap);[$sif,$web]=$f;
        $sif->data['case']['DISCOUNT_TYPE']=$type;
        $rule=json_decode($sif->data['case']['RULE_SNAPSHOT_JSON'],true);$rule['discount_type']=$type;
        $sif->data['case']['RULE_SNAPSHOT_JSON']=json_encode($rule,JSON_THROW_ON_ERROR);
        $web->data['web']['TIPUS_DESC']=(int)$type;
        $web->data['pending']['QUOTE_FINGERPRINT']=hash('sha256',json_encode([
            'academic_lock'=>$web->data['pending']['ACADEMIC_KEY'],'request_hash'=>str_repeat('b',64),
            'course'=>'CF01','year'=>2026,'edition'=>'O1','type'=>(int)$type,'gross'=>'100.00','net'=>'80.00','idpag'=>901
        ],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
        if($legacy){
            $origin=['schema'=>\Prisma\Sif\Service\SensitiveDiscountLegacyPendingOrigin::SCHEMA,'source_id'=>712,'idpag'=>901,
                'discount_type'=>$type,'gross'=>'100.00','net'=>'80.00','payment_enabled'=>false,'fiscal_authorized'=>false,
                'legacy_binding_sha256'=>\Prisma\Sif\Service\SensitiveDiscountLegacyPendingOrigin::digest($web->data['web'],$type,'100.00','80.00')];
            $sif->data['operation']['PRICE_SNAPSHOT_JSON']=json_encode($origin,JSON_THROW_ON_ERROR);
            $web->data['pending']=null;
        }
        if($without){
            $sif->data['case']['REJECTION_REASON']='NOT_PROVIDED';
            $p=json_decode($sif->data['review']['PAYLOAD_JSON'],true);
            $p['content_hash']=null;$p['mode']=Review::WITHOUT_EVIDENCE;$p['reason']='NOT_PROVIDED';
            $p['evidence_state_sha256']=Review::stateDigest([]);
            $raw=Review::canonical($p);
            $sif->data['review']['UUID_EVIDENCE']=null;$sif->data['review']['PAYLOAD_JSON']=$raw;
            $sif->data['review']['PAYLOAD_HASH']=hash('sha256',$raw);$sif->data['evidence']=null;
        }
        if($decision==='APPROVED')action($f,'bind-approved-amount');
        ok(action($f,'inspect')['proposed_net']===$net,"type $type $decision AP=".($ap?'yes':'no').' no-proof='.($without?'yes':'no').' exact quote');
        action($f,'prepare');action($f,'complete');
        ok($web->data['web']['A_PAGAR']===$net,"type $type canonical WEB price committed");
        action($f,'reconcile-notification');
        ok(count($sif->data['outbox'])===2,"type $type two independent outbox recipients");
        $seen=[];
        foreach($sif->data['outbox'] as $notice){
            $loaded=(new Delivery())->load($sif,$web,$notice['UUID_NOTIFICATION']);
            $seen[$loaded['plan']['recipient_type']]=$loaded['email'];
        }
        ok($seen===['ALUMNE'=>'synthetic@example.test','SECRETARIA'=>'resguard.secretaria@formacio.prisma.cat'],
            "type $type both source-verified recipients");
        $first=array_key_first($sif->data['outbox']);$sif->data['outbox'][$first]['STATUS']='SENT';
        action($f,'reconcile-notification');
        ok(count($sif->data['outbox'])===2&&$sif->data['outbox'][$first]['STATUS']==='SENT',
            "type $type replay preserves sent student and pending secretary");
        if($without){
            $sif->data['evidence']=['UUID_EVIDENCE'=>Uc020bProjectionFlowPdo::EVIDENCE,'UUID_VALIDATION'=>Uc020bProjectionFlowPdo::CASE_ID,
                'STORAGE_STATUS'=>'READY','CONTENT_HASH'=>str_repeat('a',64)];
            $secretary=array_values($sif->data['outbox'])[1];
            blocked(409,fn()=>(new Delivery())->load($sif,$web,$secretary['UUID_NOTIFICATION']),
                "type $type later evidence cannot rewrite administrative denial");
        }
    }
}
}
echo "Documentary completion, types 5–8: $pass PASS / 0 FAIL (synthetic PDO, no SMTP).\n";
