<?php
declare(strict_types=1);

require_once __DIR__.'/../src/Service/TransitionalEnrollmentSignedEvidence.php';
use Prisma\Sif\Service\TransitionalEnrollmentSignedEvidence;

function expect(bool $ok): void { if (!$ok) throw new RuntimeException('check failed'); }
function rejected(Closure $f): void {
    try { $f(); } catch (DomainException) { return; }
    throw new RuntimeException('Expected REVIEW');
}
if (!extension_loaded('openssl')) { fwrite(STDERR,"OpenSSL required\n"); exit(1); }
$configFile=tempnam(sys_get_temp_dir(),'cancel-ssl-');
if ($configFile===false || file_put_contents($configFile,"[req]\ndistinguished_name=dn\n[dn]\n")===false) throw new RuntimeException('SSL fixture config');
$roles=['OBLIGATION','OWNERSHIP','APPROVAL'];
$old=['SIF_ENV'=>getenv('SIF_ENV')]; $keys=[]; $public=[];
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
    $plan=['approved'=>true,'actor_id'=>'fixture','idpag'=>91,'state'=>'1','price_cents'=>9000,
        'decision'=>array_intersect_key($context,array_flip(['request_id','enrollment_id','input_hash','source_hash','snapshot_hash']))+['paid'=>9000]];
    $proof=['actor_name'=>'Fixture operator','evidence_pair_sha256'=>hash('sha256',$q."\0".$o),'plan'=>$plan];
    [$a,$as]=$sign('APPROVAL',$context,$proof);
    expect($e->readApproval($a,$as)['plan']===$plan);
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
    putenv('SIF_ENV=production');
    rejected(fn()=>$e->readApproval($a,$as));
    echo "OK independent cancellation approval signature (10 checks)\n";
} finally {
    unlink($configFile);
    foreach ($old as $name=>$value) putenv($value===false?$name:$name.'='.$value);
}
