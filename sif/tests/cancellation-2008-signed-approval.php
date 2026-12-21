<?php
declare(strict_types=1);

require_once __DIR__.'/../src/Service/TransitionalEnrollmentSignedEvidence.php';
require_once __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\TransitionalEnrollmentSignedEvidence;
use Prisma\Sif\Service\EnrollmentCancellationEvidenceCustody;

function expect(bool $ok): void { if (!$ok) throw new RuntimeException('check failed'); }
function rejected(Closure $f): void {
    try { $f(); } catch (DomainException) { return; }
    throw new RuntimeException('Expected REVIEW');
}
if (!extension_loaded('openssl')) { fwrite(STDERR,"OpenSSL required\n"); exit(1); }
$configFile=tempnam(sys_get_temp_dir(),'cancel-ssl-');
if ($configFile===false || file_put_contents($configFile,"[req]\ndistinguished_name=dn\n[dn]\n")===false) throw new RuntimeException('SSL fixture config');
$roles=['OBLIGATION','OWNERSHIP','APPROVAL'];
$old=['SIF_ENV'=>getenv('SIF_ENV'),'SIF_CANCELLATION_2008_PAID'=>getenv('SIF_CANCELLATION_2008_PAID'),'SIF_CANCELLATION_2008_SIGNED_APPROVAL'=>getenv('SIF_CANCELLATION_2008_SIGNED_APPROVAL')]; $keys=[]; $public=[];
putenv('SIF_ENV=development');
try {
    foreach ($roles as $role) {
        $var='SIF_DEV_ENROLLMENT_'.$role.'_PUBLIC_KEY';
        $old[$var]=getenv($var);
        $key=openssl_pkey_new(['config'=>$configFile,'private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048]);
        expect($key!==false);
        $keys[$role]=$key;
        $pem=openssl_pkey_get_details($key)['key'];
        $public[$role]='base64:'.preg_replace('/-----[^-]+-----|\s+/','',$pem);
        putenv($var.'='.$public[$role]);
    }
    $context=['request_id'=>'CANCEL-'.str_repeat('1',32),'actor_id'=>'fixture',
        'input_hash'=>str_repeat('2',64),'source_hash'=>str_repeat('3',64),'snapshot_hash'=>str_repeat('4',64),
        'enrollment_id'=>42,'idpag'=>91,'state'=>'1','price_cents'=>9000,'payment_cents'=>9000];
    $sign=static function(string $role,array $ctx,array $proof,?int $expires=null) use($keys):array {
        $json=json_encode(['context'=>$ctx,'proof'=>$proof,'issued'=>time()-1,'expires'=>$expires??time()+300],JSON_THROW_ON_ERROR);
        expect(openssl_sign("SIF/DEV/CANCELLATION/1/$role\n".$json,$sig,$keys[$role],OPENSSL_ALGO_SHA256));
        return [$json,base64_encode($sig)];
    };
    [$q,$qs]=$sign('OBLIGATION',$context,['fixture'=>'quote']);
    [$o,$os]=$sign('OWNERSHIP',$context,['fixture'=>'owner']);
    $e=TransitionalEnrollmentSignedEvidence::forCancellation($q,$qs,$o,$os);
    $plan=['approved'=>true,'actor_id'=>'fixture','accredited_by'=>'gestio-fixture','grants'=>[],
        'idpag'=>91,'state'=>'1','price_cents'=>9000,
        'decision'=>array_intersect_key($context,array_flip(['request_id','enrollment_id','input_hash','source_hash','snapshot_hash']))+['paid'=>9000]];
    $proof=['actor_name'=>'Fixture operator','evidence_pair_sha256'=>hash('sha256',$q."\0".$o),'plan'=>$plan];
    [$a,$as]=$sign('APPROVAL',$context,$proof);
    expect($e->readApproval($a,$as)['plan']===$plan);
    // Either single authorized staff identity may be signed. No requirement
    // for a second person; the live route reader checks the actual identity.
    $other=$plan; $other['accredited_by']='secretaria-fixture';
    expect($e->readApproval(...$sign('APPROVAL',$context,array_replace($proof,['plan'=>$other])))['plan']===$other);
    $same=$plan; $same['accredited_by']=$plan['actor_id'];
    expect($e->readApproval(...$sign('APPROVAL',$context,array_replace($proof,['plan'=>$same])))['plan']===$same);
    $missing=$plan; unset($missing['accredited_by']);
    rejected(fn()=>$e->readApproval(...$sign('APPROVAL',$context,array_replace($proof,['plan'=>$missing]))));
    $invalid=$plan; $invalid['accredited_by']=['gestio-fixture','secretaria-fixture'];
    rejected(fn()=>$e->readApproval(...$sign('APPROVAL',$context,array_replace($proof,['plan'=>$invalid]))));
    $tampered=json_decode($a,true,16,JSON_THROW_ON_ERROR);
    $tampered['proof']['plan']['accredited_by']='secretaria-fixture';
    rejected(fn()=>$e->readApproval(json_encode($tampered,JSON_THROW_ON_ERROR),$as));
    rejected(fn()=>$e->readApproval($a.' ',$as));
    rejected(fn()=>$e->readApproval(...$sign('OWNERSHIP',$context,$proof)));
    rejected(fn()=>$e->readApproval(...$sign('APPROVAL',$context,$proof,time()-10)));
    rejected(fn()=>$e->readApproval(...$sign('APPROVAL',array_replace($context,['source_hash'=>str_repeat('5',64)]),$proof)));
    rejected(fn()=>$e->readApproval(...$sign('APPROVAL',$context,array_replace($proof,['evidence_pair_sha256'=>str_repeat('a',64)]))));
    $wrong=$plan; $wrong['decision']['paid']=8000;
    rejected(fn()=>$e->readApproval(...$sign('APPROVAL',$context,array_replace($proof,['plan'=>$wrong]))));
    $wrong=$plan; $wrong['actor_id']='other';
    rejected(fn()=>$e->readApproval(...$sign('APPROVAL',$context,array_replace($proof,['plan'=>$wrong]))));
    putenv('SIF_DEV_ENROLLMENT_APPROVAL_PUBLIC_KEY='.$public['OWNERSHIP']);
    rejected(fn()=>$e->readApproval($a,$as));
    putenv('SIF_DEV_ENROLLMENT_APPROVAL_PUBLIC_KEY='.$public['APPROVAL']);
    $zc=array_replace($context,['payment_cents'=>0]);
    [$zq,$zqs]=$sign('OBLIGATION',$zc,['fixture'=>'zero quote']);
    [$zo,$zos]=$sign('OWNERSHIP',$zc,['no_funds'=>true,'evidence_ref'=>'accounting-zero']);
    $ze=TransitionalEnrollmentSignedEvidence::forCancellation($zq,$zqs,$zo,$zos);
    $zp=$plan;$zp['decision']['paid']=0;$zp['no_funds_ref']='accounting-zero';
    $zproof=['actor_name'=>'Fixture operator','evidence_pair_sha256'=>hash('sha256',$zq."\0".$zo),'plan'=>$zp];
    expect($ze->readApproval(...$sign('APPROVAL',$zc,$zproof))['plan']===$zp);
    $zp['no_funds_ref']='different';
    rejected(fn()=>$ze->readApproval(...$sign('APPROVAL',$zc,array_replace($zproof,['plan'=>$zp]))));
    putenv('SIF_CANCELLATION_2008_PAID=1');
    putenv('SIF_CANCELLATION_2008_SIGNED_APPROVAL=1');
    $dir=sys_get_temp_dir().'/cancel-custody-'.bin2hex(random_bytes(16));
    expect(mkdir($dir,0700));
    $request=$context['request_id'];
    $base=$dir.'/'.hash('sha256',$request);
    try {
        $custody=new EnrollmentCancellationEvidenceCustody($dir);
        $bundle=['quote'=>$q,'quote_signature'=>$qs,'owners'=>$o,'owners_signature'=>$os,
            'approval'=>$a,'approval_signature'=>$as];
        $raw=json_encode($bundle,JSON_THROW_ON_ERROR);
        $sha=hash('sha256',$raw);
        rejected(fn()=>$custody->publish($request,'other',42,$raw));
        rejected(fn()=>$custody->publish($request,'fixture',42,json_encode(array_replace($bundle,['approval_signature'=>$os]))));
        expect($custody->publish($request,'fixture',42,$raw)===['state'=>'PUBLISHED','sha256'=>$sha,'reused'=>false]);
        expect($custody->publish($request,'fixture',42,$raw)['reused']===true);
        expect($custody->consume($request,fn(string $bytes)=>$bytes)===$raw);
        clearstatcache();
        expect((fileperms($base.'.json')&0777)===0600);
        [$renewal,$renewalSig]=$sign('APPROVAL',$context,array_replace($proof,['actor_name'=>'Renewed operator']));
        $new=json_encode(array_replace($bundle,['approval'=>$renewal,'approval_signature'=>$renewalSig]),JSON_THROW_ON_ERROR);
        rejected(fn()=>$custody->publish($request,'fixture',42,$new,str_repeat('0',64)));
        $custody->consume($request,function(string $bytes) use($custody,$request,$new,$sha,$raw):void {
            expect($bytes===$raw);
            rejected(fn()=>$custody->publish($request,'fixture',42,$new,$sha));
            rejected(fn()=>$custody->withdraw($request,$sha));
        });
        expect($custody->publish($request,'fixture',42,$new,$sha)['reused']===false);
        rejected(fn()=>$custody->withdraw($request,$sha));
        $newSha=hash('sha256',$new);
        expect($custody->withdraw($request,$newSha)===['state'=>'WITHDRAWN','reused'=>false]);
        expect($custody->withdraw($request,$newSha)['reused']===true);
        rejected(fn()=>$custody->consume($request,fn(string $bytes)=>EnrollmentCancellationEvidenceCustody::approvedBundle($bytes,$request,'fixture',42)));
        rejected(fn()=>$custody->publish($request,'fixture',42,$new));
    } finally {
        if (is_file($base.'.json')) unlink($base.'.json');
        if (is_file($base.'.lock')) unlink($base.'.lock');
        rmdir($dir);
    }
    putenv('SIF_ENV=production');
    rejected(fn()=>$e->readApproval($a,$as));
    echo "OK independent cancellation approval signature and private custody\n";
} finally {
    unlink($configFile);
    foreach ($old as $name=>$value) putenv($value===false?$name:$name.'='.$value);
}
