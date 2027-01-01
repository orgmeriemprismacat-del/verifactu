<?php
declare(strict_types=1);

use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Service\Fac044UsocEntityTransfer as Transfer;
use Prisma\Sif\Service\TransitionalCourseChangeEventBinding as Binding;

require dirname(__DIR__).'/src/autoload.php';

if(PHP_SAPI!=='cli'||getenv('GITHUB_ACTIONS')!=='true')throw new LogicException('Isolated CI runner required');
$connect=static fn()=>new PDO('mysql:host=127.0.0.1;dbname=fac044_usoc_test;charset=utf8mb4','root','root',
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$db=$connect();$observer=$connect();
$ddl=file_get_contents(dirname(__DIR__).'/database/migrations/2026_09_15_000003_add_functional_audit_control.sql');
$db->exec(explode(';',$ddl,2)[0]);
$check=static function(bool $ok):void{if(!$ok)throw new RuntimeException('Unexpected USOC journal state');};
$source='11111111-1111-4111-8111-111111111111';
$target='22222222-2222-4222-8222-222222222222';
$request='33333333-3333-4333-8333-333333333333';
$body=compact('source','target','request')+['actor'=>'test-operator','cents'=>500,
    'payment'=>'44444444-4444-4444-8444-444444444444','approval_sha256'=>str_repeat('a',64),'approval_ref'=>'test-only'];
$event=['resource_type'=>'FAC044_USOC_ENTITY_TRANSFER','action'=>'ENTITY_REALLOCATED','result'=>'SUCCEEDED',
    'request_id'=>$request,'correlation_id'=>'FAC044|ENTITY|'.$request,'actor_id'=>$body['actor'],
    'actor_type'=>'HUMAN','source_channel'=>'INTRANET','source_environment'=>'TEST',
    'after_hash'=>Binding::digest($body),'changeset'=>$body];
$repo=new SifAuditEventRepository();
$db->beginTransaction();
try{
    $check(!Transfer::hasEvents($db,$source));
    foreach([$source,$target] as $invoice){
        $repo->append($db,['resource_id'=>$invoice]+$event);
        $check(Transfer::hasEvents($db,$invoice));
    }
    $check((int)$observer->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn()===0);
    $observer->beginTransaction();
    try{
        $observer->query('SELECT ID FROM sif_audit_event FOR UPDATE NOWAIT');
        throw new RuntimeException('Concurrent lock was accepted');
    }catch(PDOException $e){
        $check((int)$e->errorInfo[1]===3572);
    }finally{$observer->rollBack();}
    $db->exec('SAVEPOINT duplicate_check');
    $repo->append($db,['resource_id'=>$source]+$event);
    try{
        Transfer::hasEvents($db,$source);
        throw new RuntimeException('Duplicate journal entry accepted');
    }catch(DomainException){}
    $db->exec('ROLLBACK TO SAVEPOINT duplicate_check');
    $check(Transfer::hasEvents($db,$source));
    $check((int)$db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn()===2);
}finally{$db->rollBack();}
$observer->beginTransaction();
try{
    $check(!Transfer::hasEvents($observer,$source)&&!Transfer::hasEvents($observer,$target));
}finally{$observer->rollBack();}
echo "USOC MySQL journal isolation, locking, duplicate detection and rollback PASS\n";
