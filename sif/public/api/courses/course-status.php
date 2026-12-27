<?php
declare(strict_types=1);

require dirname(__DIR__,3).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\PaymentLinkIntranetAcl;
use Prisma\Sif\Service\Cur010PayCourseStatusOwner;
use Prisma\Sif\Service\Cur010PayCallbackProof;
use Prisma\Sif\Service\Cur010PayRelease;

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

$stage='REQUEST';
try {
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST'||!in_array($_SERVER['HTTP_HOST']??'',['pay-dev.prisma.cat','pay-dev.prisma.cat:443'],true))
        throw new RuntimeException('CUR010_PAY_REQUEST',403);
    $raw=file_get_contents('php://input',false,null,0,16385);
    if (!is_string($raw)||strlen($raw)>16384) throw new RuntimeException('CUR010_PAY_REQUEST',413);
    $stage='CONNECTION';
    $sifSharedDevOwner='CUR010';
    $config=require dirname(__DIR__,3).'/config/sif.php';
    $stage='GATE';Cur010PayCourseStatusOwner::gate();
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
    $stage='RELEASE';Cur010PayRelease::load();
    $action=$payload['action']??null;
    if ($action==='callback_proof') {
        $stage='PROOF';
        if (count($payload)!==3||!is_bool($payload['claim']??null)||!is_array($payload['meta']??null))
            throw new RuntimeException('CUR010_PAY_REQUEST',422);
        JsonResponse::send(Cur010PayCallbackProof::check($sif,$identity,$payload['meta'],$payload['claim'],$internal));return;
    }
    $stage='CONNECTION';$web=ConnectionFactory::makeLegacy($config);
    if ($web->query('SELECT DATABASE()')->fetchColumn()!=='web_dev') throw new RuntimeException('CUR010_PAY_CONNECTION',503);
    if ($action==='readiness'&&count($payload)===1) {
        JsonResponse::send(['ok'=>true,'ready'=>true]);return;
    }
    $stage='REQUEST';
    if ($action!=='execute'||count($payload)!==2||!is_array($payload['command']??null)) throw new RuntimeException('CUR010_PAY_REQUEST',422);
    $p=IntranetCourseStateCommand::parse(json_encode($payload['command'],JSON_THROW_ON_ERROR));
    if ($p['action']==='preview_cancellation') throw new RuntimeException('CUR010_PAY_REQUEST',422);
    $stage='ACL';
    $q=$intra->prepare('SELECT USUARI,ROLS,NOM,COGNOMS,DEPARTAMENT FROM usuaris WHERE BINARY USUARI=BINARY ? LIMIT 2');
    $q->execute([$actor]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
    if (count($rows)!==1||$rows[0]['USUARI']!==$actor) throw new RuntimeException('CUR010_PAY_ACL',403);
    $row=$rows[0];$operator=new Usuari();$operator->setUsuari($row['USUARI']);$operator->setRols($row['ROLS']);
    $operator->setNom($row['NOM']);$operator->setCognom($row['COGNOMS']);$operator->setDepartament($row['DEPARTAMENT']);
    $stage='EXECUTE';$result=Cur010PayCourseStatusOwner::run($sif,$web,$operator,$p,$internal,$config);
    JsonResponse::send(['ok'=>true,'result'=>$result],($result['http_status']??null)===409||($result['status']??null)==='STALE_EDITION'?409:200);
} catch (Throwable $e) {
    $code=$e instanceof JsonException?422:(int)$e->getCode();
    $status=in_array($code,[401,403,409,413,422,503],true)?$code:503;
    $special=in_array($e->getMessage(),['CUR010_SPECIALIST_EXECUTOR_UNAVAILABLE','CUR010_CHILD_OWNER_UNAVAILABLE'],true);
    $safe=$special?$e->getMessage():match($stage) {
        'GATE'=>'CUR010_PAY_GATE','ACL'=>'CUR010_PAY_ACL','CONNECTION'=>'CUR010_PAY_CONNECTION',
        'RELEASE'=>'CUR010_PAY_RELEASE','REQUEST'=>'CUR010_PAY_REQUEST',default=>'CUR010_PAY_UNAVAILABLE'};
    error_log('CUR010_PAY_FAIL stage='.$stage.' http='.$status.' class='.get_class($e));
    JsonResponse::send(['ok'=>false,'code'=>$safe],$status);
}
