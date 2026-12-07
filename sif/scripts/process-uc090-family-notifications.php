<?php

declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\LateDiscountFamilyNotificationWorker;
use Prisma\Sif\Service\LateDiscountPayerRuntime;
use Prisma\Sif\Service\NotificationPhpMailerTransport;

try{
    require dirname(__DIR__).'/config/load-runtime-secrets.php';
    if(!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
        ||getenv('SIF_UC090_FAMILY_NOTIFICATION_WORKER_DEV_ENABLED')!=='1'){
        throw new LogicException('UC090 family notification worker disabled.');
    }
    $args=array_slice($argv,1);
    $send=false;$case=null;$batch=false;$limit=0;
    foreach($args as $arg){
        if($arg==='--send')$send=true;
        elseif($arg==='--batch')$batch=true;
        elseif(preg_match('/^--case=(UC090\.FAMILY\.[a-f0-9]{64})$/D',$arg,$m)===1)$case=$m[1];
        elseif(preg_match('/^--limit=([1-9][0-9]?)$/D',$arg,$m)===1)$limit=(int)$m[1];
        else throw new InvalidArgumentException('UC090 notification arguments invalid.');
    }
    if(($batch&&($case!==null||$limit<1||$limit>20))
        ||(!$batch&&($case===null||$limit!==0))){
        throw new InvalidArgumentException('UC090 bounded case/batch scope required.');
    }
    if($send&&getenv('SIF_UC090_FAMILY_NOTIFICATION_REAL_SEND_ENABLED')!=='1'){
        throw new LogicException('UC090 family real SMTP disabled.');
    }
    $cfg=require dirname(__DIR__).'/config/sif.php';
    $db=ConnectionFactory::make($cfg);
    if(!in_array(($cfg['env']??null), ['development', 'preproduction'], true)
        ||$db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
        ||$db->query('SELECT DATABASE()')->fetchColumn()!==(getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev')){
        throw new LogicException('UC090 family SMTP requires SIF DEV.');
    }
    $transport=null;
    if($send){
        $transport=new NotificationPhpMailerTransport([
            'env'=>(string)getenv('SIF_ENV'),
            'host'=>(string)(getenv('SIF_SMTP_HOST')?:''),
            'username'=>(string)(getenv('SIF_SMTP_USERNAME')?:''),
            'password'=>(string)(getenv('SIF_SMTP_PASSWORD')?:''),
            'from_email'=>(string)(getenv('SIF_SMTP_FROM_EMAIL')?:''),
            'from_name'=>(string)(getenv('SIF_SMTP_FROM_NAME')?:'PrisMa'),
            'dev_test_recipient'=>(string)(getenv('SIF_DEV_SMTP_TEST_RECIPIENT')?:''),
            'security'=>(string)(getenv('SIF_SMTP_ENCRYPTION')?:'tls'),
            'port'=>(int)(getenv('SIF_SMTP_PORT')?:587)
        ]);
    }
    $worker=new LateDiscountFamilyNotificationWorker(
        $db,LateDiscountPayerRuntime::storage(),$transport);
    $cases=[$case];
    if($batch){
        $sql="SELECT CASE_ID FROM uc090_family_notification_outbox "
            ."WHERE STATUS='PENDING' ORDER BY CREATED_AT,EVENT_KEY LIMIT ".$limit;
        $stmt=$db->query($sql);
        if(!$stmt instanceof PDOStatement)throw new RuntimeException('UC090 batch read failed.');
        $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
        if(!is_array($rows)||count($rows)>$limit)throw new RuntimeException('UC090 batch out of bounds.');
        $cases=array_column($rows,'CASE_ID');
    }
    $result=[];
    foreach($cases as $c)$result[]=$worker->process($c,$send);
    echo json_encode(['ok'=>true,'result'=>$result],
        JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)."\n";
}catch(Throwable){
    fwrite(STDERR,"UC090_FAMILY_NOTIFICATION_REVIEW_REQUIRED\n");
    exit(1);
}
