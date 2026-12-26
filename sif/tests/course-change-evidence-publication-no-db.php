<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Service/TransitionalCourseChangeEvidenceFile.php';
require_once __DIR__.'/../src/Service/TransitionalCourseChangeOriginalApproval.php';
require_once dirname(__DIR__,2).'/intranet/app/IntranetCourseChangePreparationEvidence.php';

use Prisma\Sif\Service\TransitionalCourseChangeEvidenceFile as SifFile;
use Prisma\Sif\Service\TransitionalCourseChangeOriginalApproval as SifApproval;
use IntranetCourseChangeEvidenceFile as WebFile;
use IntranetCourseChangePreparationEvidence as WebApproval;

$old=getenv('SIF_ENV');putenv('SIF_ENV=development');
$root=sys_get_temp_dir().'/uc071-evidence-'.bin2hex(random_bytes(12));
if (!mkdir($root,0700)) throw new RuntimeException('Private test directory unavailable');
$root=realpath($root);
$n=0;$check=static function(bool $v)use(&$n):void{if(!$v)throw new RuntimeException('Assertion '.($n+1));++$n;};
$reject=static function(Closure $f)use($check):void{
    try{$f();}catch(DomainException|JsonException){$check(true);return;}throw new RuntimeException('Unsafe publication accepted');
};
$keys=[];$pems=[];
try {
    foreach (['COMMERCIAL','OWNERSHIP','PREPARATION'] as $role) {
        $keys[$role]=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048]);
        if ($keys[$role]===false) throw new RuntimeException('OpenSSL test key unavailable');
        $pems[$role]=openssl_pkey_get_details($keys[$role])['key'];
    }
    $op='cc2007:'.str_repeat('a',48);$actor='secretaria';$hash=str_repeat('b',64);
    $r=['source_id'=>11,'source_idpag'=>101,'actor'=>$actor,'operation_key'=>$op,'input_hash'=>$hash];
    $base=['origin'=>11,'source_idpag'=>101,'actor'=>$actor,'operation_key'=>$op,'request_input_hash'=>$hash,'origin_kind'=>'COURSE_CHANGE'];
    foreach ([WebFile::class,SifFile::class] as $i=>$cls) {
        $dir=$root.'/'.$i;
        $check(mkdir($dir,0700));$path=$dir.'/'.hash('sha256',$op);
        $record=static function(array $a,int $at,int $expiry)use($i,$keys):array {
            $json=json_encode(['schema'=>$i?'UC071_ORIGINAL_APPROVAL_V1':'UC071_PREPARATION_APPROVAL_V1',
                'issued'=>$at,'expires'=>$expiry,'approval'=>$a],JSON_THROW_ON_ERROR);
            $out=['json'=>$json];
            foreach ($i?['COMMERCIAL','OWNERSHIP']:['PREPARATION'] as $role) {
                $domain=$i?"SIF/DEV/COURSE_CHANGE/ORIGINAL/1/$role\n":"PRISMA/DEV/COURSE_CHANGE/PREPARATION/1\n";
                if (!openssl_sign($domain.$json,$sig,$keys[$role],OPENSSL_ALGO_SHA256))
                    throw new RuntimeException('Synthetic signature unavailable');
                $out[$i?strtolower($role):'signature']=base64_encode($sig);
            }
            return $out;
        };
        $verify=static fn(array $p,int $now):array=>$i
            ?SifApproval::verify($p['json'],$p['commercial'],$p['ownership'],$pems['COMMERCIAL'],$pems['OWNERSHIP'],$op,$actor,$now)
            :WebApproval::verify($r,$p['json'],$p['signature'],$pems['PREPARATION'],$now);
        $now=time();$first=$record($base,$now-20,$now+60);
        $digest=$cls::publish($dir,$op,$first,$verify,131072);
        $check($cls::publish($dir,$op,$first,$verify,131072)===$digest);
        $check((fileperms($path.'.json')&0077)===0&&(fileperms($path.'.lock')&0077)===0);
        $inode=fileinode($path.'.lock');$h=fopen($path.'.lock','rb');
        if (!$h||!flock($h,LOCK_SH)) throw new RuntimeException('Reader lock unavailable');
        $renew=$record($base,$now-10,$now+120);
        try {$reject(fn()=>$cls::publish($dir,$op,$renew,$verify,131072));}finally{fclose($h);}
        $check($cls::publish($dir,$op,$renew,$verify,131072)===$digest&&fileinode($path.'.lock')===$inode);
        $reject(fn()=>$cls::publish($dir,$op,$first,$verify,131072));
        $changed=$record(['source_idpag'=>102]+$base,$now,$now+180);
        $reject(fn()=>$cls::publish($dir,$op,$changed,$verify,131072));
        $forged=$renew;$forged['json'].=' ';
        $reject(fn()=>$cls::publish($dir,$op,$forged,$verify,131072));
        putenv('SIF_ENV=production');
        $reject(fn()=>$cls::publish($dir,$op,$renew,$verify,131072));
        putenv('SIF_ENV=development');
        // A past signature may establish the immutable scope for renewal,
        // never current execution authority. No sleep or real credentials.
        $expired=$record($base,$now-180,$now-60);
        $reject(fn()=>$verify($expired,$now));
        $check($verify($expired,$now-180)===$base);
        $reject(fn()=>$verify($expired,$now-60));
        $reject(fn()=>$cls::publish($dir,$op,$expired,$verify,131072));
        $cls::withdraw($dir,$op);$cls::withdraw($dir,$op);
        $check(!is_file($path.'.json')&&is_file($path.'.withdrawn')&&fileinode($path.'.lock')===$inode);
        $reject(fn()=>$cls::publish($dir,$op,$renew,$verify,131072));
    }
} finally {
    foreach (glob($root.'/*') as $dir) {
        foreach (glob($dir.'/*') as $p) unlink($p);
        rmdir($dir);
    }
    rmdir($root);putenv($old===false?'SIF_ENV':'SIF_ENV='.$old);
}
echo "PASS $n private evidence publication assertions\n";
