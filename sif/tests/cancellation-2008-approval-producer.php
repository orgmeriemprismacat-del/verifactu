<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\{EnrollmentCancellationApprovalProducer as Producer,TransitionalEnrollmentSignedEvidence};

function check(bool $ok):void {if (!$ok) throw new RuntimeException('Producer regression');}
function rejected(Closure $f):void {
    try {$f();} catch (DomainException|\Prisma\Sif\Exception\SifException) {return;}
    throw new RuntimeException('Expected REVIEW');
}
if (!extension_loaded('openssl')) exit(1);
$ssl=tempnam(sys_get_temp_dir(),'cancel-producer-');
if ($ssl===false) throw new RuntimeException('OpenSSL config');
file_put_contents($ssl,"[req]\ndistinguished_name=dn\n[dn]\n");
$previous=['SIF_ENV'=>getenv('SIF_ENV')];$keys=[];
try {
    putenv('SIF_ENV=development');
    foreach (['OBLIGATION','OWNERSHIP','APPROVAL'] as $role) {
        $var='SIF_DEV_ENROLLMENT_'.$role.'_PUBLIC_KEY';$previous[$var]=getenv($var);
        $keys[$role]=openssl_pkey_new(['config'=>$ssl,'private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048]);
        check($keys[$role]!==false);
        putenv($var.'='.openssl_pkey_get_details($keys[$role])['key']);
    }
    $sign=static function(string $role,array $ctx,array $proof)use($keys):array {
        $json=json_encode(['context'=>$ctx,'proof'=>$proof,'issued'=>time()-1,'expires'=>time()+300],JSON_THROW_ON_ERROR);
        check(openssl_sign("SIF/DEV/CANCELLATION/1/$role\n".$json,$sig,$keys[$role],OPENSSL_ALGO_SHA256));
        return [$json,base64_encode($sig)];
    };
    $id=5;$lot='11111111-1111-4111-8111-111111111111';$payment='22222222-2222-4222-8222-222222222222';
    $original='33333333-3333-4333-8333-333333333333';$rect='44444444-4444-4444-8444-444444444444';
    $ctx=['request_id'=>'CANCEL-'.str_repeat('a',32),'actor_id'=>'fixture','input_hash'=>str_repeat('b',64),
        'source_hash'=>str_repeat('c',64),'snapshot_hash'=>str_repeat('d',64),'enrollment_id'=>$id,
        'idpag'=>12,'state'=>'1','price_cents'=>12000,'payment_cents'=>9000];
    $quote=['approved'=>true,'basis'=>'VERIFIED_ACTIVE_OBLIGATION','evidence_ref'=>'quote:fixture','protected_cents'=>12000,
        'enrollment_id'=>$id,'idpag'=>12,'state'=>'1'];
    $scope=['evidence_source'=>'ACCOUNTING_APPROVED','evidence_ref'=>'receipt:fixture','owner_key'=>str_repeat('e',64),
        'lot_uuid'=>$lot,'root_movement_uuid'=>$lot,'uuid_payment'=>$payment,'uuid_factura'=>$original,
        'line_id'=>1,'root_enrollment_id'=>$id,'current_enrollment_id'=>$id,'current_idpag'=>12,'remaining_cents'=>9000,
        'confirmed_charge_cents'=>9000,'original_lot_cents'=>9000,'original_idpag'=>12,'receipt_reference'=>'DEMO1',
        'uuid_operation'=>'55555555-5555-4555-8555-555555555555','certificate_fingerprint'=>str_repeat('f',64),
        'coverage_fingerprint'=>str_repeat('0',64)];
    $makePair=static function(array $ctx,array $ownerProof)use($sign,$quote):array {
        [$q,$qs]=$sign('OBLIGATION',$ctx,$quote);[$o,$os]=$sign('OWNERSHIP',$ctx,$ownerProof);
        return ['quote'=>$q,'quote_signature'=>$qs,'owners'=>$o,'owners_signature'=>$os];
    };
    $pair=$makePair($ctx,[$lot=>$scope+['verified'=>true]]);
    $decision=array_intersect_key($ctx,array_flip(['request_id','enrollment_id','input_hash','source_hash','snapshot_hash']))+
        ['choice'=>'REFUND_PARTIAL','paid'=>9000,'refund'=>2000,'keep'=>7000,'hold'=>0,'reason'=>'Baixa QA','skip'=>false,'tutor_hash'=>null];
    $packet=['schema'=>'CANCELLATION_APPROVAL_CONTEXT/1','status'=>'INDEPENDENT_APPROVAL_REQUIRED',
        'context'=>$ctx,'draft_decision'=>$decision,'documents'=>[['uuid_factura'=>$original],['uuid_factura'=>$rect]],
        'candidate_receipt_scopes'=>[$lot=>$scope],'unresolved_lots'=>[],'requires_no_funds_attestation'=>false];
    $fiscal=['request_id'=>$ctx['request_id'],'fiscal_action'=>'RECTIFICATION_COMPLETED','uuid_original'=>$original,
        'uuid_rectifying_invoice'=>$rect,'classification_event_uuid'=>'fiscal-qa'];
    $selection=['context'=>$ctx,'accredited_by'=>'gestio-fixture','fiscal'=>$fiscal,
        'disposition'=>['basis'=>'APPROVED_CANCELLATION_RETENTION','evidence_ref'=>'release:fixture','obligation_ref'=>'quote:fixture',
            'released_cents'=>7000,'protected_cents'=>5000],
        'parts'=>[$lot=>2000],'grants'=>[['actor_id'=>'gestio-fixture','manage'=>true,'decide'=>false]]];
    $display=static fn()=>['student'=>'Synthetic QA'];
    $authority=static fn(array $p):bool=>in_array($p['accredited_by'],['gestio-fixture','secretaria-fixture'],true);
    $produce=static fn(array $p,array $pair,array $s)=>Producer::assemble($p,$pair,$s,'Fixture actor',$authority,$display);
    foreach (['gestio-fixture','secretaria-fixture'] as $actor) {
        $sel=array_replace($selection,['accredited_by'=>$actor]);
        $candidate=$produce($packet,$pair,$sel);
        check(count($candidate)===5 && !isset($candidate['approval_signature']));
        $a=json_decode($candidate['approval'],true,16,JSON_THROW_ON_ERROR);
        check($a['proof']['plan']['accredited_by']===$actor && $a['proof']['plan']['decision']===$decision);
        // Only the distinct, independently held key turns this into a bundle.
        check(openssl_sign("SIF/DEV/CANCELLATION/1/APPROVAL\n".$candidate['approval'],$sig,$keys['APPROVAL'],OPENSSL_ALGO_SHA256));
        $verified=TransitionalEnrollmentSignedEvidence::forCancellation($pair['quote'],$pair['quote_signature'],$pair['owners'],$pair['owners_signature']);
        check($verified->readApproval($candidate['approval'],base64_encode($sig))['plan']['parts']===[$lot=>2000]);
    }
    foreach ([
        array_replace($selection,['accredited_by'=>'unpermitted']),
        array_replace($selection,['parts'=>[$lot=>2001]]),
        array_replace($selection,['grants'=>[]]),
        array_replace($selection,['context'=>array_replace($ctx,['idpag'=>99])]),
        array_replace($selection,['disposition'=>array_replace($selection['disposition'],['protected_cents'=>8000,'released_cents'=>4000])]),
    ] as $bad) rejected(fn()=>$produce($packet,$pair,$bad));
    rejected(fn()=>$produce(array_replace($packet,['unresolved_lots'=>[$lot]]),$pair,$selection));
    rejected(fn()=>$produce($packet,$makePair($ctx,[$lot=>array_replace($scope,['owner_key'=>str_repeat('9',64)])+['verified'=>true]]),$selection));
    rejected(fn()=>$produce($packet,array_replace($pair,['owners_signature'=>$pair['quote_signature']]),$selection));
    $zero=array_replace($ctx,['payment_cents'=>0]);
    $zeroDecision=array_replace($decision,['choice'=>'NO_PAYMENT','paid'=>0,'refund'=>0,'keep'=>0]);
    $zeroPacket=array_replace($packet,['context'=>$zero,'draft_decision'=>$zeroDecision,'candidate_receipt_scopes'=>[],
        'requires_no_funds_attestation'=>true]);
    $zeroSelection=array_replace($selection,['context'=>$zero,'parts'=>[],'grants'=>[],'disposition'=>null]);
    $zeroPair=$makePair($zero,['no_funds'=>true,'evidence_ref'=>'no-funds:fixture']);
    $candidate=$produce($zeroPacket,$zeroPair,$zeroSelection);
    check(json_decode($candidate['approval'],true)['proof']['plan']['no_funds_ref']==='no-funds:fixture');
    rejected(fn()=>$produce($zeroPacket,$makePair($zero,['no_funds'=>false,'evidence_ref'=>'no-funds:fixture']),$zeroSelection));
    // Exercise the standalone authority CLI using synthetic keys and
    // mode-0600 files. The process receives only the explicitly attested
    // source, then signs the exact candidate (never a live enrollment).
    if (!function_exists('proc_open')) throw new RuntimeException('proc_open required for signer integration fixture');
    $dir=sys_get_temp_dir().'/cancel-producer-'.bin2hex(random_bytes(16));
    check(mkdir($dir,0700));
    try {
        $script=dirname(__DIR__,2).'/intranet/scripts/sign-cancellation-2008-approval.php';
        $invoke=static function(array $args,array $data,string $role)use($dir,$keys,$script):array {
            $input=$dir.'/in.json';$out=$dir.'/out.json';$key=$dir.'/sign.pem';
            check(openssl_pkey_export($keys[$role],$pem));
            foreach ([$input=>json_encode($data,JSON_THROW_ON_ERROR),$out=>'', $key=>$pem] as $path=>$bytes) {
                check(file_put_contents($path,$bytes)!==false && chmod($path,0600));
            }
            $p=proc_open([PHP_BINARY,$script,...$args,$key],[0=>['file',$input,'r'],1=>['file',$out,'w'],2=>['pipe','w']],$pipes);
            check(is_resource($p));
            $err=stream_get_contents($pipes[2]);fclose($pipes[2]);
            $exit=proc_close($p);
            if ($exit!==0) throw new DomainException('Independent signer rejected fixture');
            return json_decode(file_get_contents($out),true,16,JSON_THROW_ON_ERROR);
        };
        $q=$invoke(['--attest-obligation',$ctx['request_id']],['context'=>$ctx,'proof'=>$quote],'OBLIGATION');
        $o=$invoke(['--attest-ownership',$ctx['request_id']],['context'=>$ctx,'proof'=>[$lot=>$scope+['verified'=>true]]],'OWNERSHIP');
        $unsigned=$produce($packet,$q+$o,$selection);
        rejected(fn()=>$invoke(['--approve',$ctx['request_id'],'wrong-accreditor'],$unsigned,'APPROVAL'));
        $bundle=$invoke(['--approve',$ctx['request_id'],'gestio-fixture'],$unsigned,'APPROVAL');
        $current=TransitionalEnrollmentSignedEvidence::forCancellation($bundle['quote'],$bundle['quote_signature'],$bundle['owners'],$bundle['owners_signature']);
        check($current->readApproval($bundle['approval'],$bundle['approval_signature'])['plan']['accredited_by']==='gestio-fixture');
    } finally {foreach (glob($dir.'/*') as $f) unlink($f);rmdir($dir);}
    echo "OK cancellation producer: exact independent receipts, split, two alternative accreditor identities, unpaid, signed handoff\n";
} finally {
    unlink($ssl);
    foreach ($previous as $name=>$value) putenv($value===false?$name:$name.'='.$value);
}
