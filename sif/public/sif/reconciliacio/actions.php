<?php
declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Content-Type: application/json; charset=utf-8');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405); echo '{"ok":false,"error":"METHOD_NOT_ALLOWED"}'; return;
}
if (getenv('SIF_UC082_ENABLED') !== '1') {
    http_response_code(503); echo '{"ok":false,"error":"UC082_UNAVAILABLE"}'; return;
}

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Http\IncidentPanelSession;
use Prisma\Sif\Http\LegacyReconciliationReadController;
use Prisma\Sif\Repository\LegacyReconciliationRunRepository;
use Prisma\Sif\Service\LegacyReconciliationQueryService;

try {
    if(!is_file(dirname(__DIR__,3).'/src/autoload.php') || !is_file(dirname(__DIR__,3).'/config/sif.php')) {
        throw new RuntimeException('Incomplete bootstrap');
    }
    require dirname(__DIR__,3) . '/src/autoload.php';
    $config=require dirname(__DIR__,3) . '/config/sif.php';
    $session=new IncidentPanelSession((string)($config['panel']['session_name']??'SIFPANELSESSID'));
    $session->start();
    $authenticated=$session->actor();
    $session->assertCsrf((string)($_SERVER['HTTP_X_CSRF_TOKEN']??''));
    $environment=(string)($config['env']??'');
    $actor=LegacyReconciliationReadController::actor($authenticated,
        explode(',',(string)getenv('SIF_UC082_READ_ROLES')),$environment,'SIF_PANEL',(new UuidGenerator())->generate());
    session_write_close();
    $raw=file_get_contents('php://input',false,null,0,4097);
    if(!is_string($raw)||strlen($raw)>4096)throw new InvalidArgumentException('Body limit');
    $payload=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if(!is_array($payload)||array_is_list($payload))throw new InvalidArgumentException('Invalid JSON');
    $db=ConnectionFactory::make($config);
    $expected=['development'=>'sif_dev','preproduction'=>'sif_pre'][$environment]??null;
    if($expected===null||$db->query('SELECT DATABASE()')->fetchColumn()!==$expected)throw new DomainException('Database mismatch');
    $queries=new LegacyReconciliationQueryService(new LegacyReconciliationRunRepository($db,new UuidGenerator()));
    echo json_encode((new LegacyReconciliationReadController($queries))->handle($payload,$actor),JSON_THROW_ON_ERROR);
}catch(Throwable $e){
    $code=(int)$e->getCode();
    http_response_code(in_array($code,[401,403,409],true)?$code:
        ($e instanceof DomainException?403:($e instanceof InvalidArgumentException||$e instanceof JsonException?422:503)));
    echo '{"ok":false,"error":"UC082_REQUEST_FAILED"}';
}
