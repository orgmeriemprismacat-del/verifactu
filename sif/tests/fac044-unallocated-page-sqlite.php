<?php
declare(strict_types=1);
use Prisma\Sif\Service\PendingRefundCases;
require dirname(__DIR__).'/src/autoload.php';
if (!in_array('sqlite',PDO::getAvailableDrivers(),true)) {echo "SKIP PDO SQLite\n";return;}
$db=new Pdo\Sqlite('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->createFunction('DATEDIFF',static fn($today,$created)=>2,2);
$db->exec('CREATE TABLE pending_refund_case(case_id TEXT PRIMARY KEY,created_at TEXT,display_json TEXT,state TEXT,
    version INTEGER,requested_cents INTEGER,authorized_cents INTEGER,confirmed_cents INTEGER,reserved_cents INTEGER)');
$db->exec('CREATE TABLE pending_refund_access(case_id TEXT,actor_id TEXT,can_manage INTEGER,can_decide INTEGER)');
$db->exec('CREATE TABLE pending_refund_event(case_id TEXT,version INTEGER,action_name TEXT,created_at TEXT,actor_name TEXT,reason TEXT)');
$ordinary='00000000-0000-4000-8000-000000000001';$review='00000000-0000-4000-8000-000000000002';
$q=$db->prepare('INSERT INTO pending_refund_case VALUES (?,CURRENT_DATE,?,?,1,?,?,0,?)');
$q->execute([$ordinary,json_encode(['reference'=>'R1','dni'=>'TEST','enrollment_ids'=>[1]]),'AUTHORIZED',500,500,500]);
$q->execute([$review,json_encode(['reference'=>'1234A','dni'=>'','enrollment_ids'=>[],'unallocated_receipt'=>true]),'REVIEW',7200,0,0]);
$q=$db->prepare("INSERT INTO pending_refund_access VALUES (?,'operator',?,?)");
$q->execute([$ordinary,1,0]);
$q->execute([$review,1,1]); // even a broadened grant does not expose actions
$q=$db->prepare("INSERT INTO pending_refund_event VALUES (?,1,?,CURRENT_DATE,'Gestió','')");
$q->execute([$ordinary,'authorized']);$q->execute([$review,'unallocated_review']);
$service=new PendingRefundCases($db);
$summary=$service->page('operator','',true);
if (count($summary['cases'])!==1 || $summary['cases'][0]['case_id']!==$ordinary) throw new LogicException('Unallocated receipt leaked to enrollment summary');
$detail=$service->page('operator','',false)['cases'];
$case=$detail[1];
if (count($detail)!==2 || $case['case_id']!==$review || $case['manage'] || $case['decide'] || $case['can_resolve']
    || $case['reserved_cents']!==0 || $case['authorized_cents']!==0 || $case['requested_cents']!==7200
    || $case['history'][0]['action']!=='unallocated_review' || $service->page('other','',false)['cases']!==[])
    throw new LogicException('Unallocated detail ACL or balance mismatch');
echo "PASS SQLite actual FAC044 detail/summary, read-only even with broadened case grant\n";
