<?php
declare(strict_types=1);

// Isolated fixture: ephemeral test key, temporary private store, no DB.
require_once dirname(__DIR__).'/src/autoload.php';
function uc071TestCheck(bool $ok):void {
    if (!$ok) throw new RuntimeException('Unexpected publication result');
}
function uc071TestRefused(Closure $run):void {
    try {$run();} catch (LogicException|RuntimeException $e) {return;}
    throw new RuntimeException('Invalid intake was accepted');
}
$root=realpath(sys_get_temp_dir()).'/uc071-publisher-'.bin2hex(random_bytes(12));
mkdir($root,0700);mkdir($root.'/app',0700);mkdir($root.'/private',0700);
mkdir($root.'/private/course-change-evidence',0700);
try {
    foreach (['IntranetCourseChangePreparationEvidence.php','IntranetCourseChangeEvidenceFile.php'] as $name) {
        uc071TestCheck(copy(dirname(__DIR__,2).'/intranet/app/'.$name,$root.'/app/'.$name));
        chmod($root.'/app/'.$name,0600);
    }
    putenv('SIF_ENV=development');
    putenv('SIF_DEV_UC071_INTRA_APP_ROOT='.$root.'/app');
    $key=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048]);
    uc071TestCheck($key!==false);
    $pem=openssl_pkey_get_details($key)['key'];
    putenv('SIF_DEV_COURSE_CHANGE_PREPARATION_PUBLIC_KEY='.$pem);
    putenv('INTRA_COURSE_CHANGE_PREPARATION_PUBLIC_KEY='.$pem);
    $publish=require dirname(__DIR__).'/private/config/course-change-preparation-publisher.php';
    $request=['source_id'=>101,'source_idpag'=>201,'actor'=>'test-operator',
        'operation_key'=>'cc2007:'.str_repeat('a',48),'input_hash'=>str_repeat('b',64)];
    $approval=['origin'=>101,'source_idpag'=>201,'actor'=>'test-operator',
        'operation_key'=>$request['operation_key'],'request_input_hash'=>$request['input_hash']];
    $sign=static function(array $a)use($key):array {
        $json=json_encode(['schema'=>'UC071_PREPARATION_APPROVAL_V1','issued'=>time(),
            'expires'=>time()+600,'approval'=>$a],JSON_THROW_ON_ERROR);
        uc071TestCheck(openssl_sign("PRISMA/DEV/COURSE_CHANGE/PREPARATION/1\n".$json,$sig,$key,OPENSSL_ALGO_SHA256));
        return ['json'=>$json,'signature'=>base64_encode($sig)];
    };
    $intake=['request'=>$request,'record'=>$sign($approval)];
    $path=$root.'/private/course-change-evidence/'.hash('sha256',$request['operation_key']).'.json';
    $fake=$intake;$fake['record']['signature']=base64_encode('invalid');
    uc071TestRefused(fn()=>$publish($fake));uc071TestCheck(!file_exists($path));
    $other=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048]);
    uc071TestCheck($other!==false);
    putenv('INTRA_COURSE_CHANGE_PREPARATION_PUBLIC_KEY='.openssl_pkey_get_details($other)['key']);
    uc071TestRefused(fn()=>$publish($intake));uc071TestCheck(!file_exists($path));
    putenv('INTRA_COURSE_CHANGE_PREPARATION_PUBLIC_KEY='.$pem);
    $expected=Prisma\Sif\Service\TransitionalCourseChangeEventBinding::digest($approval);
    uc071TestCheck($publish($intake)===$expected&&is_file($path));
    $original=file_get_contents($path);
    uc071TestCheck($publish($intake)===$expected);
    $fake=$intake;$fake['request']['actor']='other';
    uc071TestRefused(fn()=>$publish($fake));
    $fake=$intake;$fake['record']=$sign($approval+['event'=>'not-a-preparation']);
    uc071TestRefused(fn()=>$publish($fake));
    $fake=$intake;$fake['record']=$sign($approval+['unrelated'=>'changed']);
    uc071TestRefused(fn()=>$publish($fake));
    uc071TestCheck(file_get_contents($path)===$original);
    echo "PASS UC071 native signed publication (isolated no DB)\n";
} finally {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST) as $item) {
        if ($item->isDir()) rmdir($item->getPathname()); else unlink($item->getPathname());
    }
    rmdir($root);
}
