<?php
declare(strict_types=1);

use Prisma\Sif\Service\PendingRefundCases;
require dirname(__DIR__).'/src/autoload.php';
if (!in_array('sqlite',PDO::getAvailableDrivers(),true)) exit(77);

// Execute the real FLOW, movement and existing-case selection SQL on an
// isolated fixture, translating only MySQL locking syntax. This demonstrates
// selectors/ACL and the occupied origin, NOT InnoDB concurrency.
final class DirectReuseSqlite extends PDO
{
    public function prepare(string $query,array $options=[]):PDOStatement|false
    {
        return parent::prepare(str_replace(['INSERT IGNORE',' FOR UPDATE'],['INSERT OR IGNORE',''],$query),$options);
    }
}
function check(bool $ok):void { if (!$ok) throw new RuntimeException('Unexpected FAC044 original case result'); }
function reject(Closure $work):void {
    try { $work(); } catch (DomainException) { return; }
    throw new RuntimeException('Foreign or ambiguous FAC044 case accepted');
}
foreach (['SIF_ENV=development','SIF_PENDING_REFUNDS_DEV=1','SIF_PENDING_REFUNDS_WRITE_DEV=1'] as $entry) putenv($entry);
$db=new DirectReuseSqlite('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE enrollment_payment_flow_lock(SOURCE_TYPE TEXT,SOURCE_ID INTEGER,PRIMARY KEY(SOURCE_TYPE,SOURCE_ID))');
$db->exec('CREATE TABLE enrollment_fund_movement(ID INTEGER PRIMARY KEY,UUID_MOVEMENT TEXT,IDEMPOTENCY_KEY TEXT,
    MOVEMENT_TYPE TEXT,ORDRE TEXT,UUID_PAYMENT TEXT,UUID_FACTURA TEXT,ID_FACTURA_LINIA INTEGER,
    ID_INSC_DESTI INTEGER,IMPORT TEXT,CURRENCY TEXT,CORRELATION_ID TEXT)');
$db->exec('CREATE TABLE pending_refund_case(case_id TEXT PRIMARY KEY,state TEXT)');
$db->exec('CREATE TABLE pending_refund_lot(case_id TEXT,enrollment_id INTEGER,lot_uuid TEXT,reserved_cents INTEGER)');
$db->exec('CREATE TABLE pending_refund_access(case_id TEXT,actor_id TEXT,can_manage INTEGER,can_decide INTEGER)');
$id='11111111-1111-4111-8111-111111111111';
$payment='22222222-2222-4222-8222-222222222222';
$lot='33333333-3333-4333-8333-333333333333';
$spent='44444444-4444-4444-8444-444444444444';
$invoice='55555555-5555-4555-8555-555555555555';
$otherCase='66666666-6666-4666-8666-666666666666';
$request=['request_verified'=>true,'request_id'=>'77777777-7777-4777-8777-777777777777',
    'kind'=>'EXCESS','intent'=>'RETURN_REQUESTED','case_id'=>$id,'enrollment_id'=>42,'uuid_payment'=>$payment,
    'uuid_factura'=>$invoice,'line_id'=>1,'requested_cents'=>3500,'eligible_cents'=>3500,
    'display'=>['reason'=>'Fixture','charges'=>[['reference'=>'TEST']]],
    'lots'=>[$lot=>['enrollment_id'=>42,'cents'=>3500]],
    'grants'=>[['actor_id'=>'editor-a','manage'=>true,'decide'=>true],
        ['actor_id'=>'editor-b','manage'=>true,'decide'=>true]]];
$move=$db->prepare("INSERT INTO enrollment_fund_movement(UUID_MOVEMENT,MOVEMENT_TYPE,UUID_PAYMENT,UUID_FACTURA,
    ID_FACTURA_LINIA,ID_INSC_DESTI,IMPORT,CURRENCY) VALUES (?,'EXTERNAL_ALLOCATION',?,?,1,42,'50.00','EUR')");
$move->execute([$lot,$payment,$invoice]);$move->execute([$spent,$payment,$invoice]);
$service=new PendingRefundCases($db);
$review=fn(string $actor)=>$service->existingDirectReceiptCase($request+['actor_id'=>$actor],$actor);
$db->beginTransaction();
check($review('editor-a')===null && $review('editor-b')===null);
// Case created by one editor on a DIFFERENT lot of the original receipt.
// The second editor must review it even after its reservation is zero.
$db->prepare("INSERT INTO pending_refund_case VALUES (?,'COMPLETED')")->execute([$otherCase]);
$db->prepare('INSERT INTO pending_refund_lot VALUES (?,42,?,0)')->execute([$otherCase,$spent]);
$grant=$db->prepare('INSERT INTO pending_refund_access VALUES (?,?,1,1)');
$grant->execute([$otherCase,'editor-a']);$grant->execute([$otherCase,'editor-b']);
check($review('editor-a')===$otherCase && $review('editor-b')===$otherCase);
$db->prepare('DELETE FROM pending_refund_access WHERE case_id=? AND actor_id=?')->execute([$otherCase,'editor-b']);
reject(fn()=>$review('editor-b'));
reject(fn()=>$review('unlisted'));
check($review('editor-a')===$otherCase);
$db->prepare("INSERT INTO pending_refund_case VALUES (?,'DECISION_REQUIRED')")->execute([$id]);
$db->prepare('INSERT INTO pending_refund_lot VALUES (?,42,?,3500)')->execute([$id,$lot]);
reject(fn()=>$review('editor-a')); // Ambiguous historical receipt, never select one.
$db->rollBack();
echo "PASS FAC044 original receipt reuse, closed cases and distinct current editors (SQLite selector; no MySQL concurrency)\n";
