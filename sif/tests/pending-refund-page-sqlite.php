<?php
declare(strict_types=1);
use Prisma\Sif\Service\PendingRefundCases;
require dirname(__DIR__).'/src/autoload.php';

if (!in_array('sqlite',PDO::getAvailableDrivers(),true)) { echo "SKIP PDO SQLite\n"; return; }
$db=new Pdo\Sqlite('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->createFunction('DATEDIFF',static fn($today,$created)=>2,2);
$db->exec('CREATE TABLE pending_refund_case(case_id TEXT PRIMARY KEY,created_at TEXT,display_json TEXT,state TEXT,
    version INTEGER,requested_cents INTEGER,authorized_cents INTEGER,confirmed_cents INTEGER,reserved_cents INTEGER)');
$db->exec('CREATE TABLE pending_refund_access(case_id TEXT,actor_id TEXT,can_manage INTEGER,can_decide INTEGER)');
$insert=$db->prepare("INSERT INTO pending_refund_case VALUES (?,CURRENT_DATE,?,'AUTHORIZED',1,500,500,0,500)");
$grant=$db->prepare("INSERT INTO pending_refund_access VALUES (?,?,1,0)");
for ($i=1;$i<=52;$i++) {
    $id=sprintf('00000000-0000-4000-8000-%012d',$i);
    $insert->execute([$id,json_encode(['reference'=>'R'.$i,'dni'=>'TEST','enrollment_ids'=>[$i],
        'notes'=>'private','charges'=>[['reference'=>'secret']]],JSON_THROW_ON_ERROR)]);
    $grant->execute([$id,$i===10?'other':'operator']);
}
// No event or lot table exists. A summary must not read them.
$service=new PendingRefundCases($db);
$page=$service->page('operator','',true);
$last=$service->page('operator',$page['next_cursor'],true);
$all=array_merge($page['cases'],$last['cases']);
if (count($page['cases'])!==50 || count($all)!==51 || $last['next_cursor']!==null
    || count(array_unique(array_column($all,'case_id')))!==51 || in_array('R10',array_column($all,'reference'),true)
    || str_contains(json_encode($all,JSON_THROW_ON_ERROR),'secret') || $service->page('none','',true)['cases']!==[]) {
    throw new RuntimeException('Unexpected paginated summary');
}
$db->exec('CREATE TABLE pending_refund_event(case_id TEXT,version INTEGER,action_name TEXT,created_at TEXT,actor_name TEXT,reason TEXT)');
$db->exec("INSERT INTO pending_refund_event SELECT case_id,1,'authorized',CURRENT_DATE,'Gestió','' FROM pending_refund_case");
$detail=$service->page('other','')['cases'];
if (count($detail)!==1 || $detail[0]['reference']!=='R10' || $detail[0]['history'][0]['actor']!=='Gestió'
    || ($detail[0]['retention_preview_only']??null)!==true
    || $detail[0]['charges'][0]['reference']!=='secret') throw new RuntimeException('V5 detail lost');
echo "PASS SQLite FAC044 ACL, pagination, summary and detail\n";
