<?php
declare(strict_types=1);

use Prisma\Sif\Service\PendingRefundIncidentNotice as Notice;
require dirname(__DIR__).'/src/autoload.php';
if (!in_array('sqlite',PDO::getAvailableDrivers(),true)) { echo "SKIP PDO SQLite\n"; return; }
$db=new Pdo\Sqlite('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE pending_refund_case(case_id TEXT PRIMARY KEY)');
$db->exec('CREATE TABLE pending_refund_event(case_id TEXT,version INTEGER,created_at TEXT,action_name TEXT)');
$id='11111111-1111-4111-8111-111111111111';
$db->prepare('INSERT INTO pending_refund_case VALUES(?)')->execute([$id]);
$insert=$db->prepare('INSERT INTO pending_refund_event VALUES(?,?,CURRENT_TIMESTAMP,?)');
$insert->execute([$id,1,'decision']);
$insert->execute([$id,2,'incident']);
$insert->execute([$id,3,'resolve']);
$insert->execute([$id,4,'transfer_pending']);
$insert->execute([$id,5,'transfer_confirmed']);
function envelope(string $id,int $v,string $code,string $target='intranet'):array {
    return ['TEMPLATE_CODE'=>$code,'TEMPLATE_VERSION'=>Notice::VERSION,'RECIPIENT_TYPE'=>'REFUND_OPERATOR',
        'CORRELATION_ID'=>$id,'IDEMPOTENCY_KEY'=>hash('sha256',"FAC044|$id|$v|$target"),
        'RECIPIENT_HASH'=>hash('sha256','FAC044_AUTHORIZED_OPERATORS'),
        'PAYLOAD_JSON'=>json_encode(['case_id'=>$id,'version'=>$v,'target'=>$target],JSON_THROW_ON_ERROR)];
}
function rejectNotice(Closure $fn):void {
    try { $fn(); } catch (DomainException) { return; }
    throw new RuntimeException('Invalid notice accepted');
}
$case=envelope($id,1,Notice::CASE_INTERNAL);
$resolution=envelope($id,3,Notice::RESOLUTION_INTERNAL);
$transfer=envelope($id,4,Notice::TRANSFER_INTERNAL);
$closed=envelope($id,5,Notice::TRANSFER_INTERNAL);
foreach ([[$case,'decision'],[$resolution,'resolve'],[$transfer,'transfer_pending'],[$closed,'transfer_confirmed']] as [$row,$kind]) {
    [$event,$target]=Notice::source($db,$row,true);
    if ($event['action_name']!==$kind || $target!=='intranet' || count($event)!==4)
        throw new RuntimeException('Unexpected event or excessive disclosure');
    rejectNotice(fn()=>Notice::source($db,$row,false));
    rejectNotice(fn()=>Notice::source($db,array_replace($row,['RECIPIENT_HASH'=>str_repeat('a',64)]),true));
    rejectNotice(fn()=>Notice::source($db,array_replace($row,['IDEMPOTENCY_KEY'=>str_repeat('a',64)]),true));
    rejectNotice(fn()=>Notice::source($db,array_replace($row,['UUID_PAYMENT'=>$id]),true));
}
rejectNotice(fn()=>Notice::source($db,envelope($id,3,Notice::CASE_INTERNAL),true));
rejectNotice(fn()=>Notice::source($db,envelope($id,3,Notice::TRANSFER_INTERNAL),true));
rejectNotice(fn()=>Notice::source($db,envelope($id,4,Notice::RESOLUTION_INTERNAL),true));
rejectNotice(fn()=>Notice::source($db,envelope($id,2,Notice::RESOLUTION_INTERNAL),true));
rejectNotice(fn()=>Notice::source($db,envelope($id,1,Notice::RESOLUTION_INTERNAL),true));
rejectNotice(fn()=>Notice::source($db,envelope($id,1,Notice::CASE_INTERNAL,'gestio'),true));
$db->exec('DELETE FROM pending_refund_case');
rejectNotice(fn()=>Notice::source($db,$case,true));
echo "PASS FAC044 private case and resolution notification envelopes\n";
