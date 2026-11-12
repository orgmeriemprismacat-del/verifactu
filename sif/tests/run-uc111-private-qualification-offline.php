<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
require __DIR__.'/support/Uc111FaultPdo.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\NoviceSecretaryReviewEvidence;

const VALIDATION='11111111-1111-4111-8111-111111111111';
const EVIDENCE='22222222-2222-4222-8222-222222222222';
$passed=0;
function verify(bool $ok,string $why):void{global $passed;if(!$ok)throw new RuntimeException($why);++$passed;}
function refuses(callable $run,int $code=409):void{
    try{$run();}catch(SifException $error){verify($error->getCode()===$code,'expected private-read refusal');return;}
    throw new RuntimeException('Unverified qualification bytes were returned');
}
function plans(array $case,array $proof):array{return [
    ['sql'=>'FROM discount_validation v','rows'=>[$case]],
    ['sql'=>'FROM discount_evidence_access_grant g','rows'=>[['UUID_VALIDATION'=>VALIDATION]]],
    ['sql'=>'FROM discount_evidence_access_grant','rows'=>[['UUID_VALIDATION'=>VALIDATION]]],
    ['sql'=>'FROM discount_evidence','rows'=>[$proof]],
    ['sql'=>'FROM discount_evidence_access_grant g','rows'=>[['UUID_VALIDATION'=>VALIDATION]]],
    ['sql'=>'FROM discount_evidence_access_grant','rows'=>[['UUID_VALIDATION'=>VALIDATION]]],
];}
$root=sys_get_temp_dir().'/uc111-private-proof-'.bin2hex(random_bytes(8));
mkdir($root,0700);mkdir($root.'/private',0700);mkdir($root.'/private/novice-evidence',0700);mkdir($root.'/public',0700);
$path=$root.'/private/novice-evidence/'.EVIDENCE.'.bin';
$bytes="%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";
file_put_contents($path,$bytes);chmod($path,0600);
$case=['UUID_VALIDATION'=>VALIDATION,'UUID_OPERATION'=>'33333333-3333-4333-8333-333333333333',
    'SUBJECT_PARTY_KEY'=>'person:synthetic','PARTY_KEY'=>'person:synthetic','NIF_CIF'=>'TEST0001',
    'PRODUCT_CODE'=>'ALTRE','STATUS'=>'PENDING'];
$proof=['UUID_EVIDENCE'=>EVIDENCE,'STORAGE_REF'=>'novice-evidence/'.EVIDENCE.'.bin',
    'CONTENT_HASH'=>hash('sha256',$bytes),'SIZE_BYTES'=>strlen($bytes),'MIME_TYPE'=>'application/pdf',
    'STORAGE_STATUS'=>'READY','ACCESS_CLASSIFICATION'=>'RESTRICTED','EVIDENCE_TYPE'=>'ACADEMIC_QUALIFICATION',
    'PURPOSE_CODE'=>'NOVICE_ACADEMIC_QUALIFICATION','RETENTION_POLICY_CODE'=>'SYNTHETIC_POLICY',
    'STORED_AT'=>'2026-11-12 00:00:00','DELETED_AT'=>null,
    'DELETE_AFTER'=>(new DateTimeImmutable('now',new DateTimeZone('UTC')))->modify('+1 day')->format('Y-m-d H:i:s')];
$webPlan=[['sql'=>'FROM inscripcions','rows'=>[['CURS'=>'ALTRE','DNI'=>'TEST0001','VALIDAT'=>0]]]];
$reader=new NoviceSecretaryReviewEvidence();
$run=static function(Uc111FaultPdo $sif,array $roles=['SECRETARY_READ'])use($reader,$webPlan,$root):array{
    return $reader->read($sif,new Uc111FaultPdo($webPlan),77,'synthetic-secretary',$roles,
        ['READ_EVIDENCE'=>['SECRETARY_READ']],$root.'/private','SYNTHETIC_POLICY',$root.'/public');
};
try{
    $sif=new Uc111FaultPdo(plans($case,$proof));$result=$run($sif);
    verify(base64_decode($result['content_base64'],true)===$bytes&&$result['content_hash']===$proof['CONTENT_HASH'],
        'private custody returns only verified exact bytes');
    verify($result['id_insc']===77&&$result['uuid_evidence']===EVIDENCE&&$result['size_bytes']===strlen($bytes),
        'reader is bound to requested enrollment and evidence');
    verify($sif->plans===[]&&$sif->commits===1&&$sif->rollbacks===0,'both live grant checks complete before response');
    verify(str_contains($sif->queries[2],'FOR UPDATE')&&str_contains($sif->queries[5],'FOR UPDATE'),
        'current locking reads serialize revocation even under repeatable read');
    foreach([1,2,4,5] as $grantIndex){
        $p=plans($case,$proof);$p[$grantIndex]['rows']=[];$sif=new Uc111FaultPdo($p);
        refuses(fn()=>$run($sif),403);
        verify($sif->commits===0&&$sif->rollbacks===1,'missing/revoked/expired grant returns no bytes');
    }
    $sif=new Uc111FaultPdo(plans($case,$proof));refuses(fn()=>$run($sif,['WRITE_ONLY']),403);
    verify(count($sif->queries)===1,'write permission alone does not reveal a qualification');
    foreach(['NIF_CIF'=>'OTHER-PERSON','PRODUCT_CODE'=>'OTHER-COURSE'] as $key=>$value){
        $altered=$case;$altered[$key]=$value;$sif=new Uc111FaultPdo(plans($altered,$proof));
        refuses(fn()=>$run($sif));verify(count($sif->queries)===1,'foreign enrollment cannot reach evidence lookup');
    }
    foreach(['STORAGE_STATUS'=>'DELETED','RETENTION_POLICY_CODE'=>'OTHER_POLICY','DELETE_AFTER'=>'2000-01-01 00:00:00',
        'PURPOSE_CODE'=>'OTHER_PURPOSE','CONTENT_HASH'=>str_repeat('a',64),'SIZE_BYTES'=>strlen($bytes)+1,'MIME_TYPE'=>'image/png',
        'STORAGE_REF'=>'../public/document.pdf'] as $key=>$value){
        $altered=$proof;$altered[$key]=$value;$sif=new Uc111FaultPdo(plans($case,$altered));
        refuses(fn()=>$run($sif));verify($sif->commits===0,'custody mismatch cannot return bytes');
    }
    chmod($path,0644);refuses(fn()=>NoviceSecretaryReviewEvidence::readVerified($root.'/private',$proof,$root.'/public'),503);
    chmod($path,0600);
    refuses(fn()=>NoviceSecretaryReviewEvidence::readVerified($root.'/private',$proof,$root));
    rename($path,$path.'.private');symlink($path.'.private',$path);
    refuses(fn()=>NoviceSecretaryReviewEvidence::readVerified($root.'/private',$proof,$root.'/public'),503);
    unlink($path);rename($path.'.private',$path);
    $p=plans($case,$proof);$p[0]['sql_state']='HY000';$sif=new Uc111FaultPdo($p);
    refuses(fn()=>$run($sif),503);verify($sif->commits===0,'silent source error cannot authorize private bytes');
    echo "UC111 private qualification custody and live grants: {$passed} PASS / 0 FAIL (synthetic files/PDO).\n";
}finally{
    foreach([$path,$path.'.private'] as $file)if(is_file($file)||is_link($file))unlink($file);
    rmdir($root.'/private/novice-evidence');rmdir($root.'/private');rmdir($root.'/public');rmdir($root);
}
