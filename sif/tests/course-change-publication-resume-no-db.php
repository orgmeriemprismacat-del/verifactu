<?php
declare(strict_types=1);
// Ephemeral independent TEST keys and isolated copied classes only.
// No repository private store, application configuration or database touched.
use Prisma\Sif\Service\TransitionalCourseChangeOriginalApproval as Approval;
function demand(bool $ok):void {if(!$ok)throw new RuntimeException('Partial publication fixture failed');}
function refuses(callable $fn):void {
    try {$fn();} catch (DomainException) {return;}
    throw new RuntimeException('Unsafe publication accepted');
}
$root=realpath(sys_get_temp_dir()).'/uc071-publication-'.bin2hex(random_bytes(12));
$service=$root.'/src/Service';$dir=$root.'/private/course-change-evidence';
demand(mkdir($service,0700,true)&&mkdir($dir,0700,true));
try {
    foreach (['TransitionalCourseChangeOriginalApproval','TransitionalCourseChangeEvidenceFile'] as $name) {
        $path=$service.'/'.$name.'.php';
        demand(copy(dirname(__DIR__).'/src/Service/'.$name.'.php',$path));
        require $path;
    }
    putenv('SIF_ENV=development');
    $keys=[];
    foreach(['COMMERCIAL','OWNERSHIP'] as $role){
        $k=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048]);
        demand($k!==false);$keys[$role]=$k;
        putenv('SIF_DEV_COURSE_CHANGE_'.$role.'_PUBLIC_KEY='.openssl_pkey_get_details($k)['key']);
    }
    $key='cc2007:'.str_repeat('a',48);$actor='QA';
    $a=['origin_kind'=>'COURSE_CHANGE','operation_key'=>$key,'actor'=>$actor,'approved'=>true,
        'uuid_operation'=>'00000000-0000-4000-8000-000000000001','amounts'=>['paid'=>3000]];
    $record=static function(array $approval,int $issued,int $expires)use($keys):array {
        $json=json_encode(['schema'=>'UC071_ORIGINAL_APPROVAL_V1','issued'=>$issued,'expires'=>$expires,'approval'=>$approval],JSON_THROW_ON_ERROR);
        $r=['json'=>$json];
        foreach($keys as $role=>$private){
            demand(openssl_sign("SIF/DEV/COURSE_CHANGE/ORIGINAL/1/$role\n".$json,$sig,$private,OPENSSL_ALGO_SHA256));
            $r[strtolower($role)]=base64_encode($sig);
        }
        return $r;
    };
    demand(Approval::historicalForPublication($key,$actor)===null);
    $now=time();$r=$record($a,$now-1,$now+600);
    $digest=Approval::publish($key,$actor,$r);
    $original=Approval::historicalForPublication($key,$actor);
    demand($original['approval']===$a&&$original['record']===$r);
    demand(Approval::publish($key,$actor,$original['record'])===$digest);
    refuses(static fn()=>Approval::publish($key,$actor,$record(array_replace($a,['uuid_operation'=>'another']),$now,$now+700)));
    refuses(static fn()=>Approval::historicalForPublication($key,'different-actor'));
    $base=$dir.'/'.hash('sha256',$key);
    $lock=fopen($base.'.lock','rb');demand($lock!==false&&flock($lock,LOCK_EX|LOCK_NB));
    try {refuses(static fn()=>Approval::historicalForPublication($key,$actor));}
    finally {fclose($lock);}
    // Simulate a first-store record that expired before the second publish.
    $expired=$record($a,$now-800,$now-200);
    demand(file_put_contents($base.'.json',json_encode($expired,JSON_THROW_ON_ERROR))!==false);
    demand(Approval::historicalForPublication($key,$actor)['record']===$expired);
    refuses(static fn()=>Approval::withCurrent($key,$actor,static fn()=>throw new RuntimeException('Expired execution entered')));
    $renewed=$record($a,$now,$now+700);
    demand(Approval::publish($key,$actor,$renewed)===$digest);
    Approval::withdraw($key);
    refuses(static fn()=>Approval::historicalForPublication($key,$actor));
    refuses(static fn()=>Approval::publish($key,$actor,$renewed));
    $new='cc2007:'.str_repeat('b',48);$orphan=$dir.'/'.hash('sha256',$new).'.json';
    demand(file_put_contents($orphan,'orphan')!==false);
    refuses(static fn()=>Approval::historicalForPublication($new,$actor));
    echo "PASS UC071 partial publication, exact bytes, expiry, withdrawal and incomplete store\n";
} finally {
    $items=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($items as $item){if($item->isDir())rmdir($item->getPathname());else unlink($item->getPathname());}
    rmdir($root);
}
