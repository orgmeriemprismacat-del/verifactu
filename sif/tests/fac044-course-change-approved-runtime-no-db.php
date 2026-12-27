<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';

use Prisma\Sif\Service\TransitionalCourseChangeApprovedRuntime as Runtime;
use Prisma\Sif\Service\TransitionalCourseChangeEventBinding as Binding;
use Prisma\Sif\Service\TransitionalCourseChangeAcademicClosure as Academic;

function need(bool $valid):void{if(!$valid)throw new RuntimeException('Unexpected result');}
function reject(callable $f):void{try{$f();}catch(DomainException|JsonException){return;}throw new RuntimeException('Expected rejection');}
$env=getenv('SIF_ENV');putenv('SIF_ENV=development');
$keys=[];$roles=['APPROVAL','OBLIGATION','OWNERSHIP'];
$conf=tempnam(sys_get_temp_dir(),'uc071-test');
try{
    file_put_contents($conf,"[ req ]\ndistinguished_name=dn\n[ dn ]\n");
    foreach($roles as $role){
        $key=openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA,'config'=>$conf]);
        need($key!==false);$keys[$role]=$key;
        $pem=openssl_pkey_get_details($key)['key'];putenv('SIF_DEV_ENROLLMENT_'.$role.'_PUBLIC_KEY='.$pem);
    }
    $a=['operation_key'=>'TEST-UC071','approved'=>true,'origin_kind'=>'COURSE_CHANGE','actor'=>'qa',
        'actor_role'=>'QA','approval_ref'=>'approval-1','origin'=>11,'destination'=>12];
    $channel=['evidence_ref'=>'test-proof','destination_staged'=>true,'destination_checkout_blocked'=>true,
        'origin_sessions_safe'=>true,'destination_sessions_safe'=>true,'bank_outcomes_reconciled'=>true,
        'manual_and_bank_writers_excluded'=>true,'late_callback_writers_excluded'=>true];
    $proofs=['APPROVAL'=>$a,'OBLIGATION'=>['protection_by_scope'=>[],'channel_new'=>$channel,'channel_recovery'=>$channel],
        'OWNERSHIP'=>['receipt_scope_hashes'=>[str_repeat('a',64)],'accounting_scope_hashes'=>[]]];
    $raw=[];foreach($roles as $role)$raw[$role]=['operation_key'=>'TEST-UC071','approval_sha256'=>Binding::digest($a),
        'issued'=>time()-1,'expires'=>time()+300,'proof'=>$proofs[$role]];
    $sign=static function(array $docs,string $domain='SIF/DEV/UC071/1')use($keys):array{
        $packet=[];
        foreach($docs as $role=>$doc){
            $json=json_encode($doc,JSON_THROW_ON_ERROR);
            need(openssl_sign("$domain/$role\n".$json,$sig,$keys[$role],OPENSSL_ALGO_SHA256));
            $packet[$role]=['json'=>$json,'signature'=>base64_encode($sig)];
        }
        return $packet;
    };
    $packet=$sign($raw);
    need(Runtime::verify(json_encode($packet),'TEST-UC071')===$raw);
    reject(fn()=>Runtime::verify(json_encode($packet),'OTHER'));
    $x=$packet;$x['APPROVAL']['json']=str_replace('"origin":11','"origin":13',$x['APPROVAL']['json']);
    reject(fn()=>Runtime::verify(json_encode($x),'TEST-UC071'));
    $x=$raw;$x['OBLIGATION']['proof']['channel_new']['origin_sessions_safe']=false;
    reject(fn()=>Runtime::verify(json_encode($sign($x)),'TEST-UC071'));
    $x=$raw;$x['OWNERSHIP']['approval_sha256']=str_repeat('b',64);
    reject(fn()=>Runtime::verify(json_encode($sign($x)),'TEST-UC071'));
    $x=$raw;$x['OWNERSHIP']['expires']=time()-1;
    reject(fn()=>Runtime::verify(json_encode($sign($x)),'TEST-UC071'));
    $prep=$a;unset($prep['destination']);$prep['source_identity_sha256']=str_repeat('c',64);
    $pd=Binding::digest($prep);
    $newProof=['APPROVAL'=>$prep,
        'OBLIGATION'=>['scope_sha256'=>$pd,'evidence_ref'=>'test-preparation','bank_outcomes_reconciled'=>true,
            'manual_and_bank_writers_excluded'=>true,'late_callback_writers_excluded'=>true,'origin_sessions_safe'=>true,
            'destination_admission_fenced'=>true],
        'OWNERSHIP'=>['scope_sha256'=>$pd,'evidence_ref'=>'test-receipts','original_receipts_verified'=>true,'payer_verified'=>true]];
    $pdocs=$raw;
    foreach($roles as $role){$pdocs[$role]['approval_sha256']=$pd;$pdocs[$role]['proof']=$newProof[$role];}
    $prePacket=$sign($pdocs,'SIF/DEV/UC071/PREPARE/1');
    need(Runtime::verify(json_encode($prePacket),'TEST-UC071',true)===$pdocs);
    reject(fn()=>Runtime::verify(json_encode($prePacket),'TEST-UC071'));
    reject(fn()=>Runtime::verify(json_encode($packet),'TEST-UC071',true));
    $bad=$pdocs;$bad['OBLIGATION']['proof']['destination_admission_fenced']=false;
    reject(fn()=>Runtime::verify(json_encode($sign($bad,'SIF/DEV/UC071/PREPARE/1')),'TEST-UC071',true));
    $bad=$pdocs;$bad['OWNERSHIP']['proof']['scope_sha256']=str_repeat('d',64);
    reject(fn()=>Runtime::verify(json_encode($sign($bad,'SIF/DEV/UC071/PREPARE/1')),'TEST-UC071',true));
    $staged=[['source_id'=>11,'target_id'=>12]];
    \Prisma\Sif\Service\CrossChannelEnrollmentLease::assertStagedAdmission($staged,[11,12]);
    foreach([null,[12,11],[11,13]] as $pair){
        try{
            \Prisma\Sif\Service\CrossChannelEnrollmentLease::assertStagedAdmission($staged,$pair);
            throw new RuntimeException('Unexpected staged admission');
        }catch(\Prisma\Sif\Exception\SifException){}
    }
    need(\Prisma\Sif\Service\TransitionalCourseChangeOwner::resumeMode('COMMUNICATION_PENDING','PAID_MOODLE_ACKNOWLEDGED')==='ACK_ACADEMIC');
    need(\Prisma\Sif\Service\TransitionalCourseChangeOwner::resumeMode('COMMUNICATION_PENDING','COMPLETE')==='ACK_ACADEMIC');
    reject(fn()=>\Prisma\Sif\Service\TransitionalCourseChangeOwner::resumeMode('ACADEMIC_PENDING','COMPLETE'));
    putenv('SIF_DEV_ENROLLMENT_OWNERSHIP_PUBLIC_KEY='.openssl_pkey_get_details($keys['APPROVAL'])['key']);
    reject(fn()=>Runtime::verify(json_encode($packet),'TEST-UC071'));
    need(Runtime::scopeHash(['event'=>'a'])!==Runtime::scopeHash(['event'=>'b']));
    $a+=['fiscal_issue_plan'=>[],'fiscal_action'=>'RECTIFY_AND_REISSUE','requires_invoice_scope'=>true,
        'source_edition'=>[2027,'01','A'],'target_edition'=>[2027,'02','B'],'fiscal_evidence_ref'=>'case-ref',
        'baseline'=>[11=>['idpag'=>31],12=>['idpag'=>32]],'amounts'=>['paid'=>5000,'price'=>6000]];
    $scope=['schema'=>'PAID_COURSE_CHANGE_PREPARATION_V2','origin'=>11,'actor'=>'qa','operation_key'=>'TEST-UC071',
        'fiscal_evidence_ref'=>'case-ref','source_edition'=>$a['source_edition'],'target_edition'=>$a['target_edition'],
        'source_idpag'=>31,'paid_cents'=>5000,'destination_price_cents'=>6000,'source_price_cents'=>5000,
        'approval_ref'=>'approval-1','fiscal_action'=>'RECTIFY_AND_REISSUE','requires_invoice_scope'=>true];
    $job=static fn(array $s):array=>['paid_preparation'=>json_encode(['scope'=>$s,'reserved_idpag'=>32]),'request_hash'=>Binding::digest($s)];
    need(Academic::preparedScope($a,$job($scope))===$scope);
    $x=$scope;$x['approval_ref']='other';reject(fn()=>Academic::preparedScope($a,$job($x)));
    $x=$scope;$x['schema']='PAID_COURSE_CHANGE_PREPARATION_V1';unset($x['fiscal_action'],$x['requires_invoice_scope']);
    reject(fn()=>Academic::preparedScope($a,$job($x)));
    $b=$a;$b['requires_invoice_scope']=false;reject(fn()=>Academic::preparedScope($b,$job($scope)));
    echo "UC071 signed approval, domains, expiry, scope and V2 preparation: OK\n";
}finally{
    unlink($conf);
    foreach($roles as $role)putenv('SIF_DEV_ENROLLMENT_'.$role.'_PUBLIC_KEY');
    if($env===false)putenv('SIF_ENV');else putenv('SIF_ENV='.$env);
}

