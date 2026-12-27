<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualWorkspaceIndependentIssueService;

function check(bool $valid,string $label):void{
    if(!$valid)throw new RuntimeException('FAIL '.$label);
}
function reject(callable $fn,int $code,string $label):void{
    try{$fn();}catch(SifException $e){check($e->getCode()===$code,$label);return;}
    throw new RuntimeException('FAIL expected rejection: '.$label);
}
function fixture(string $name):PDO{
    $db=class_exists(\Pdo\Sqlite::class)
        ? new \Pdo\Sqlite('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION])
        : new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    if (method_exists($db,'createFunction')) $db->createFunction('DATABASE',static fn()=>$name,0);
    else $db->sqliteCreateFunction('DATABASE',static fn()=>$name,0);
    $db->exec('CREATE TABLE factura (UUID_FACTURA TEXT, NUM_VISIBLE TEXT, CREATED_BY TEXT,
        ESTAT_AEAT TEXT, TIPUS_SERIE TEXT, TIPUS_FACTURA TEXT, SOURCE_CHANNEL TEXT,
        BILLING_EMAIL TEXT, TOTAL TEXT, EMESA_ABANS_COBRAMENT INTEGER, ESTAT_COBRAMENT TEXT,
        IDEMPOTENCY_KEY TEXT)');
    return $db;
}
putenv('SIF_ENV=development');
putenv('SIF_MANUAL_INVOICE_OPTIONAL_MAIL_DEV_ENABLED=0');
$sif=fixture('sif_dev');
$service=new ManualWorkspaceIndependentIssueService();
$config=['env'=>'development','invoice_issue'=>['write_roles'=>['1']]];
$actor=['actor_id'=>'qa','roles'=>['1']];
$id='18b4ada1-1111-4111-8111-111111111111';
$status=['action'=>'STATUS','command_id'=>$id];
check(!ManualWorkspaceIndependentIssueService::requiresEntityConnection($status),'status has no entity dependency');
$r=$service->handle($sif,null,$config,$actor,$status);
check($r['status']==='NOT_ISSUED'&&$r['command_id']===$id&&$r['can_repeat_issue']===false,'real SIF lookup without INTRA');
$ins=$sif->prepare('INSERT INTO factura (UUID_FACTURA,CREATED_BY,IDEMPOTENCY_KEY) VALUES (?,?,?)');
$ins->execute(['test-invoice','another-actor','INTRANET|INDEPENDENT|'.$id]);
reject(fn()=>$service->handle($sif,null,$config,$actor,$status),403,'status cannot reveal another operator invoice');
reject(fn()=>$service->handle($sif,null,$config,['actor_id'=>'qa','roles'=>['2']],$status),403,'authenticated role still required');
reject(fn()=>$service->handle(fixture('sif_pre'),null,$config,$actor,$status),503,'wrong SIF schema');
reject(fn()=>$service->handle($sif,null,$config,$actor,['action'=>'STATUS','command_id'=>'invalid']),422,'invalid command');
$send=['action'=>'SEND_OPTIONAL','command_id'=>$id,'destination'=>'GESTIO'];
check(!ManualWorkspaceIndependentIssueService::requiresEntityConnection($send),'mail consumes frozen SIF record');
reject(fn()=>$service->handle($sif,null,$config,$actor,$send),403,'mail gate remains off');
foreach([
    ['action'=>'PREVIEW','command_id'=>$id,'draft'=>[]],
    ['action'=>'ISSUE','command_id'=>$id,'draft'=>[],'expected_fingerprint'=>'','confirmed_fiscal_snapshot'=>true,'bank_reviewed'=>true],
    ['action'=>'LOOKUP_RECEIPT','command_id'=>$id,'entity_id'=>1,'term'=>'fixture'],
] as $command){
    check(ManualWorkspaceIndependentIssueService::requiresEntityConnection($command),'entity source required for '.$command['action']);
    reject(fn()=>$service->handle($sif,null,$config,$actor,$command),503,'missing entity source');
    reject(fn()=>$service->handle($sif,fixture('intra_pre'),$config,$actor,$command),503,'wrong entity schema');
}
putenv('SIF_ENV=preproduction');
reject(fn()=>$service->handle($sif,null,$config,$actor,$status),503,'DEV isolation unchanged');
check((int)$sif->query('SELECT COUNT(*) FROM factura')->fetchColumn()===1,'no fiscal mutation');
echo "Manual independent recovery entity isolation (SQLite): PASS\n";
