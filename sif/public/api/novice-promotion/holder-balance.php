<?php
declare(strict_types=1);
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Content-Type: application/json; charset=utf-8');
if(($_SERVER['REQUEST_METHOD']??null)!=='POST'){
    header('Allow: POST');http_response_code(405);echo '{"ok":false}';return;
}
if(getenv('SIF_NOVICE_HOLDER_BALANCE_ENABLED')!=='1'){
    http_response_code(503);echo '{"ok":false}';return;
}
require dirname(__DIR__,3).'/src/autoload.php';
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\NovicePromotionVerifiedHolderSummary;
try {
    $contentLength=$_SERVER['CONTENT_LENGTH']??null;
    if(!is_string($contentLength)||!ctype_digit($contentLength)
        ||(int)$contentLength<1||(int)$contentLength>1024)throw new RuntimeException('INVALID_BODY');
    $raw=file_get_contents('php://input',false,null,0,1025);
    if(!is_string($raw)||strlen($raw)!==(int)$contentLength)throw new RuntimeException('INVALID_BODY');
    $config=require dirname(__DIR__,3).'/config/sif.php';
    $sif=ConnectionFactory::make($config);
    $conf=$config['internal_api']??[];
    $actor=(new InternalApiAuthenticator($sif,new InternalApiRequestRepository(),
        (string)($conf['key_id']??''),(string)($conf['secret']??''),
        (int)($conf['max_clock_skew_seconds']??300)))
        ->authenticate($_SERVER,$raw,'POST','/api/novice-promotion/holder-balance.php');
    if(($actor['actor_id']??null)!=='web-novice-holder-balance'
        || !in_array('NOVICE_HOLDER_READ_CHANNEL',(array)($actor['roles']??[]),true)
        || !in_array('NOVICE_HOLDER_READ_CHANNEL',array_map('trim',explode(',',
            (string)getenv('SIF_NOVICE_HOLDER_BALANCE_ROLES'))),true)) {
        throw new RuntimeException('FORBIDDEN');
    }
    $payload=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
    if(!is_array($payload)||array_keys($payload)!==['action','id_insc']
        ||$payload['action']!=='holder_balance'||!is_int($payload['id_insc'])
        ||$payload['id_insc']<1)throw new RuntimeException('INVALID_BODY');
    $legacy=ConnectionFactory::makeLegacy($config);
    $balance=(new NovicePromotionVerifiedHolderSummary())->byEnrollment($sif,$legacy,$payload['id_insc']);
    echo json_encode(['ok'=>true,'balance'=>$balance],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
}catch(Throwable $ignored){http_response_code(503);echo '{"ok":false}';}
