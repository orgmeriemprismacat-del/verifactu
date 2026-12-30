<?php
declare(strict_types=1);

require dirname(__DIR__,3).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\PaymentLinkIntranetAcl;
use Prisma\Sif\Service\Cur010HmacEconomics;

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

$stage='REQUEST';$payload=[];
try {
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST'||!in_array($_SERVER['HTTP_HOST']??'',['pay-dev.prisma.cat','pay-dev.prisma.cat:443'],true))
        throw new RuntimeException('CUR010_PAY_REQUEST',403);
    $raw=file_get_contents('php://input',false,null,0,1048577);
    if (!is_string($raw)||strlen($raw)>1048576) throw new RuntimeException('CUR010_PAY_REQUEST',413);
    $stage='CONNECTION';
    $sifSharedDevOwner='CUR010';
    $config=require dirname(__DIR__,3).'/config/sif.php';
    $stage='GATE';Cur010HmacEconomics::gate();
    $stage='CONNECTION';$sif=ConnectionFactory::make($config);
    if ($sif->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev') throw new RuntimeException('CUR010_PAY_CONNECTION',503);
    $stage='ACL';$internal=$config['internal_api']??[];
    $identity=(new InternalApiAuthenticator($sif,new InternalApiRequestRepository(),
        (string)($internal['key_id']??''),(string)($internal['secret']??''),(int)($internal['max_clock_skew_seconds']??300)))
        ->authenticate($_SERVER,$raw,'POST','/api/courses/course-status.php');
    if (in_array('PAYMENT_CHANNEL',(array)($identity['roles']??[]),true)) throw new RuntimeException('CUR010_PAY_ACL',403);
    $actor=(string)$identity['actor_id'];
    $intra=ConnectionFactory::makeLegacyIntranet($config);
    (new PaymentLinkIntranetAcl())->assertCourseStateAllowed($intra,$actor);
    $stage='REQUEST';$payload=json_decode($raw,true,24,JSON_THROW_ON_ERROR);
    if (!is_array($payload)) throw new RuntimeException('CUR010_PAY_REQUEST',422);
    $stage='CONNECTION';$web=ConnectionFactory::makeLegacy($config);
    if ($web->query('SELECT DATABASE()')->fetchColumn()!=='web_dev') throw new RuntimeException('CUR010_PAY_CONNECTION',503);
    $stage='ECONOMIC';
    $result=(new Cur010HmacEconomics($sif,$web,$actor,(array)$identity['roles'],static fn()=>ConnectionFactory::makeLegacyHistory($config)))->run($payload);
    JsonResponse::send(['ok'=>true,'result'=>$result]);
} catch (Throwable $e) {
    $code=$e instanceof JsonException?422:(int)$e->getCode();
    $status=in_array($code,[401,403,409,413,422,503],true)?$code:503;
    $special=in_array($e->getMessage(),['CUR010_SPECIALIST_EXECUTOR_UNAVAILABLE','CUR010_CHILD_OWNER_UNAVAILABLE','CUR010_OWNER_PAY_FAC044_ACL','CUR010_OWNER_PAY_FAC044_DISABLED','CUR010_OWNER_PAY_SPECIALIST_SCHEMA','CUR010_OWNER_WEB_CHILD_SCHEMA','CUR010_LEASE_LOST','CUR010_ADMISSION_LOST','CUR010_ADMISSION_BUSY','CUR010_EDITION_IDENTITY_UNVERIFIED','CUR010_ROOT_IDENTITY_UNVERIFIED','CUR010_ROOT_PREVIOUS_STATE_MISMATCH','CUR010_ORIGINAL_ROOT_MISSING','CUR010_ROSTER_CHANGED','CUR010_ECONOMIC_SCOPE','CUR010_FAC044_EVIDENCE_REVIEW','CUR010_FAC044_READ_UNAVAILABLE','CUR010_SPECIALIST_LEASE_LOST','CUR010_NATIVE_SOURCE_REVIEW','CUR010_NATIVE_APPROVAL_REVIEW','CUR010_NATIVE_ACADEMIC_REVIEW','CUR010_NATIVE_SCOPE_REVIEW','CUR010_NATIVE_ACK_REVIEW','CUR010_NATIVE_PAYMENT_REVIEW','CUR010_NATIVE_STEP_REVIEW','CUR010_NATIVE_JOURNAL_UNAVAILABLE','CUR010_CHILD_BINDING_UNVERIFIED','CUR010_RECOVERY_DEVELOPER_ONLY','CUR010_ORIGINAL_RECOVERY_REQUIRED'],true);
    $safe=$special?$e->getMessage():match($stage) {
        'GATE'=>'CUR010_PAY_GATE','ACL'=>'CUR010_PAY_ACL','CONNECTION'=>'CUR010_PAY_CONNECTION',
        'RELEASE'=>'CUR010_PAY_RELEASE','REQUEST'=>'CUR010_PAY_REQUEST',default=>'CUR010_PAY_UNAVAILABLE'};
    $errno=$e instanceof PDOException?(int)($e->errorInfo[1]??0):0;
    $sqlstate=$e instanceof PDOException?(string)($e->errorInfo[0]??$e->getCode()):'';
    $sqlstate=preg_match('/^[A-Z0-9]{5}$/D',$sqlstate)?$sqlstate:'-';
    if ($stage==='ECONOMIC'&&in_array($errno,[1054,1146,1305],true)) $safe='CUR010_PAY_SCHEMA_UNAVAILABLE';
    $request=$payload['scope']['request_id']??null;
    $request=is_string($request)&&preg_match('/^[a-f0-9]{32}$/D',$request)?$request:'-';
    $action=$payload['action']??null;
    $action=is_string($action)&&preg_match('/^[a-z_]{1,48}$/D',$action)?$action:'-';
    $origin=$e->getTrace()[0]??[];
    $caller=basename((string)($origin['file']??'-'));
    if (!preg_match('/^[A-Za-z0-9_.-]{1,100}$/D',$caller)) $caller='-';
    error_log('CUR010_PAY_FAIL stage='.$stage.' http='.$status.' class='.get_class($e)
        .' request='.$request.' action='.$action.' source='.basename($e->getFile()).':'.$e->getLine()
        .' release=CUR010_20261230_SCOPED_FACTS_V2 reason='.$safe.' origin='.$caller.':'.(int)($origin['line']??0).' sqlstate='.$sqlstate.' mysql_errno='.$errno);
    $failure=['ok'=>false,'code'=>$safe];
    if (($actor??null)==='meriem_developer'&&$stage==='ECONOMIC') {
        $cause=$e;
        while ($cause->getPrevious()!==null) $cause=$cause->getPrevious();
        $source=basename($cause->getFile()).':'.$cause->getLine();
        if (basename($cause->getFile())==='Cur010NativeEconomics.php' && ($cause->getTrace()[0]['function']??null)==='need') {
            $site=$cause->getTrace()[0];$source=basename((string)($site['file']??'-')).':'.(int)($site['line']??0);
        }
        if (preg_match('/^[A-Za-z0-9_.-]{1,100}:[0-9]+$/D',$source)) $failure['source']=$source;
    }
    JsonResponse::send($failure,$status);
}
