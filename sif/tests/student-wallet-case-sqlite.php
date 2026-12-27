<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') {http_response_code(404);exit(2);}
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\PendingRefundCases as Cases;
if (!in_array('sqlite',PDO::getAvailableDrivers(),true)) exit(77);
// Real SELECT/joins and case aggregation; SQLite substitutes only row locks.
final class WalletCaseFixture extends PDO {
    public function prepare(string $sql,array $options=[]):PDOStatement|false {
        return parent::prepare(str_replace(' FOR UPDATE','',$sql),$options);
    }
}
$db=new WalletCaseFixture('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE pending_refund_case(case_id TEXT PRIMARY KEY, display_json TEXT,state TEXT,version INTEGER,requested_cents INTEGER,authorized_cents INTEGER,confirmed_cents INTEGER,reserved_cents INTEGER)');
$db->exec('CREATE TABLE pending_refund_lot(case_id TEXT,enrollment_id INTEGER,lot_uuid TEXT,reserved_cents INTEGER)');
$db->exec('CREATE TABLE pending_refund_access(case_id TEXT,actor_id TEXT,PRIMARY KEY(case_id,actor_id))');
$db->beginTransaction();
$cases=new Cases($db);
$n=0;
function checkCase(bool $ok):void {global $n;if (!$ok) throw new RuntimeException("Wallet case ".($n+1));++$n;}
$zero=['reserved'=>0,'confirmed'=>0,'committed'=>0,'undecided'=>0,'confirmed_verified'=>true];
checkCase($cases->walletCaseAmounts(42,'editor','TEST',0)===$zero);
$create=$db->prepare('INSERT INTO pending_refund_case VALUES(?,?,?,?,?,?,?,?)');
$create->execute(['case-a',json_encode(['dni'=>'TEST','enrollment_ids'=>[42]]),'AUTHORIZED',1,2500,1000,0,2500]);
$db->exec("INSERT INTO pending_refund_lot VALUES('case-a',42,'a',1500),('case-a',42,'b',1000)");
$db->exec("INSERT INTO pending_refund_access VALUES('case-a','editor')");
checkCase($cases->walletCaseAmounts(42,'editor','TEST',2500)===['reserved'=>2500,'confirmed'=>0,'committed'=>1000,'undecided'=>1500,'confirmed_verified'=>true]);
checkCase($cases->walletCaseAmounts(42,'other','TEST',2500)===null);
checkCase($cases->walletCaseAmounts(42,'editor','OTHER',2500)===null);
checkCase($cases->walletCaseAmounts(42,'editor','TEST',2501)===null);
checkCase($cases->walletCaseAmounts(43,'editor','TEST',0)===$zero);
$db->exec("INSERT INTO pending_refund_lot VALUES('case-a',43,'c',0)");
checkCase($cases->walletCaseAmounts(42,'editor','TEST',2500)===null);
$db->exec("DELETE FROM pending_refund_lot WHERE enrollment_id=43");
$db->exec("UPDATE pending_refund_case SET authorized_cents=2600 WHERE case_id='case-a'");
checkCase($cases->walletCaseAmounts(42,'editor','TEST',2500)===null);
$db->exec("UPDATE pending_refund_case SET authorized_cents=1000 WHERE case_id='case-a'");
$db->exec("UPDATE pending_refund_case SET state='FISCAL_REVIEW' WHERE case_id='case-a'");
checkCase($cases->walletCaseAmounts(42,'editor','TEST',2500)===null);
$db->rollBack();
checkCase((int)$db->query('SELECT COUNT(*) FROM pending_refund_case')->fetchColumn()===0);
echo "Wallet case SQL: $n assertions PASS (SQLite; MySQL locking not tested)\n";
