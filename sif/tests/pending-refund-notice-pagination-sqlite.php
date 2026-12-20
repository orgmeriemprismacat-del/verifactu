<?php
declare(strict_types=1);

use Prisma\Sif\Service\PendingRefundInboxSync as Sync;
use Prisma\Sif\Service\PendingRefundIncidentNotice as Notice;
require dirname(__DIR__).'/src/autoload.php';
if (!in_array('sqlite',PDO::getAvailableDrivers(),true)) { echo "SKIP PDO SQLite\n"; return; }

// Only adapt MySQL's timestamp precision syntax. Real SQL, envelope parsing,
// visibility and cursor code are executed against an isolated in-memory DB.
final class NoticePageDb extends PDO {
    public function __construct() {parent::__construct('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);}
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        return parent::prepare(str_replace('CURRENT_TIMESTAMP(6)','CURRENT_TIMESTAMP',$query),$options);
    }
}
function checkNoticePage(bool $ok):void {if (!$ok) throw new RuntimeException('Unexpected FAC044 sync page');}
function rejectNoticePage(Closure $fn):void {
    try {$fn();} catch (DomainException) {return;} throw new RuntimeException('Invalid sync request accepted');
}
$db=new NoticePageDb();
$db->exec('CREATE TABLE pending_refund_case(case_id TEXT PRIMARY KEY,state TEXT,version INTEGER)');
$db->exec('CREATE TABLE pending_refund_event(case_id TEXT,version INTEGER,created_at TEXT,action_name TEXT)');
$db->exec('CREATE TABLE pending_refund_access(case_id TEXT,actor_id TEXT)');
$db->exec('CREATE TABLE notification_outbox(ID INTEGER PRIMARY KEY,UUID_NOTIFICATION TEXT,RECIPIENT_TYPE TEXT,
    RECIPIENT_HASH TEXT,IDEMPOTENCY_KEY TEXT,TEMPLATE_VERSION TEXT,TEMPLATE_CODE TEXT,CORRELATION_ID TEXT,
    PAYLOAD_JSON TEXT,STATUS TEXT,NEXT_ATTEMPT_AT TEXT)');
for ($i=1;$i<=27;$i++) {
    $id=sprintf('11111111-1111-4111-8111-%012d',$i);
    $uuid=sprintf('22222222-2222-4222-8222-%012d',$i);
    $db->prepare("INSERT INTO pending_refund_case VALUES(?,'DECISION_REQUIRED',1)")->execute([$id]);
    $db->prepare("INSERT INTO pending_refund_event VALUES(?,1,CURRENT_TIMESTAMP,'decision')")->execute([$id]);
    if ($i>25) $db->prepare("INSERT INTO pending_refund_access VALUES(?,'authorized')")->execute([$id]);
    $db->prepare("INSERT INTO notification_outbox VALUES(?,?,'REFUND_OPERATOR',?,?,?,?,?,?, 'PENDING',NULL)")
        ->execute([$i,$uuid,hash('sha256','FAC044_AUTHORIZED_OPERATORS'),hash('sha256',"FAC044|$id|1|intranet"),
            Notice::VERSION,Notice::CASE_INTERNAL,$id,json_encode(['case_id'=>$id,'version'=>1,'target'=>'intranet'],JSON_THROW_ON_ERROR)]);
}
putenv('SIF_INTERNAL_SYNC_ACTOR=fixture-sync');
putenv('SIF_PENDING_REFUNDS_NOTICE_SYNC_DEV=1');
$identity=['actor_id'=>'fixture-sync','roles'=>['FAC044_SYNC']];
$run=static fn(array $cmd)=>Sync::run($db,$identity,$cmd);
$first=$run(['action'=>'notice_list']);
checkNoticePage($first['events']===[] && $first['review_count']===25
    && $first['next_after']===25 && $first['through_id']===27);
$next=$run(['action'=>'notice_list','after_id'=>25,'through_id'=>27]);
checkNoticePage(count($next['events'])===2 && $next['review_count']===0 && $next['next_after']===null);
checkNoticePage($next['events'][0]['accounts']===['authorized'] && count($next['events'][0])===6);
checkNoticePage((int)$db->query("SELECT COUNT(*) FROM notification_outbox WHERE STATUS='PENDING'")->fetchColumn()===27);
$id=sprintf('11111111-1111-4111-8111-%012d',27);
foreach (['transfer_pending','transfer_confirmed'] as $i=>$action) {
    $version=3+$i;$outbox=28+$i;
    $db->prepare('INSERT INTO pending_refund_event VALUES(?,?,CURRENT_TIMESTAMP,?)')->execute([$id,$version,$action]);
    $db->prepare("INSERT INTO notification_outbox VALUES(?,?,'REFUND_OPERATOR',?,?,?,?,?,?, 'PENDING',NULL)")
        ->execute([$outbox,sprintf('22222222-2222-4222-8222-%012d',$outbox),
            hash('sha256','FAC044_AUTHORIZED_OPERATORS'),hash('sha256',"FAC044|$id|$version|intranet"),
            Notice::VERSION,Notice::TRANSFER_INTERNAL,$id,json_encode(['case_id'=>$id,'version'=>$version,'target'=>'intranet'],JSON_THROW_ON_ERROR)]);
}
$transfers=$run(['action'=>'notice_list','after_id'=>27,'through_id'=>29]);
checkNoticePage(array_column($transfers['events'],'kind')===['transfer_pending','transfer_confirmed']
    && $transfers['events'][0]['accounts']===['authorized'] && count($transfers['events'][0])===6
    && $transfers['next_after']===null && $transfers['review_count']===0);

foreach ([
    ['action'=>'notice_list','after_id'=>0,'through_id'=>27],
    ['action'=>'notice_list','after_id'=>25,'through_id'=>25],
    ['action'=>'notice_list','after_id'=>'25','through_id'=>27],
    ['action'=>'notice_list','after_id'=>25,'through_id'=>27,'extra'=>true],
    ['action'=>'notice_unknown'],
] as $bad) rejectNoticePage(fn()=>$run($bad));
rejectNoticePage(fn()=>Sync::run($db,['actor_id'=>'other','roles'=>['FAC044_SYNC']],['action'=>'notice_list']));
echo "PASS FAC044 private sync pagination, inaccessible batch, cursor and actor guard\n";
