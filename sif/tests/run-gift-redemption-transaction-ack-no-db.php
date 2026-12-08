<?php
declare(strict_types=1);

require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Service\LegacyGiftUsageReconciler;

final class GiftDb extends PDO {
    public bool $active=false;
    public int $begins=0,$commits=0,$rollbacks=0,$writes=0,$reads=0;
    public function __construct(public string $mode='ok', public mixed $used=null,public bool $rollbackFails=false){}
    public function inTransaction():bool {return $this->active;}
    public function beginTransaction():bool {++$this->begins;if($this->mode==='begin_false')return false;$this->active=true;return true;}
    public function commit():bool {++$this->commits;if($this->mode==='commit_false')return false;if($this->mode==='commit_lost'){$this->active=false;return false;}if($this->mode==='commit_throw')throw new RuntimeException('commit timeout');$this->active=false;return true;}
    public function rollBack():bool {++$this->rollbacks;if($this->rollbackFails)throw new RuntimeException('rollback failure');$this->active=false;return true;}
    public function prepare(string $query,array $options=[]):PDOStatement|false {return new GiftStmt($this,$query);}
}
final class GiftStmt extends PDOStatement {
    public function __construct(private GiftDb $db,private string $sql){}
    public function execute(?array $params=null):bool {if(str_starts_with($this->sql,'UPDATE'))++$this->db->writes;else ++$this->db->reads;return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {return $this->db->mode==='duplicate'?[['ID'=>7,'USAT'=>null],['ID'=>8,'USAT'=>null]]:[['ID'=>7,'USAT'=>$this->db->used]];}
    public function rowCount():int {return $this->db->mode==='changed'?0:1;}
    public function fetchColumn(int $column=0):mixed {return 999;}
}
$count=0;
function check(bool $ok,string $label):void {global $count;if(!$ok)throw new RuntimeException($label);++$count;echo "PASS $label\n";}
function reject(GiftDb $db,int $code,string $label):void {try{(new LegacyGiftUsageReconciler())->reconcile($db,'SYNTHETIC',501);}catch(Throwable $e){check($e->getCode()===$code,$label);return;}throw new RuntimeException('Unexpected ACK: '.$label);}
$s=new LegacyGiftUsageReconciler();
$db=new GiftDb();$r=$s->reconcile($db,'SYNTHETIC',501);check($r['status']==='RECONCILED'&&$r['gift_id']===7&&$r['enrollment_id']===501&&!$r['idempotency_reused']&&$db->writes===1&&$db->commits===1&&!$db->active,'normal reconciliation');
$db=new GiftDb('ok',501);$r=$s->reconcile($db,'SYNTHETIC',501);check($r['idempotency_reused']&&$db->writes===0&&$db->commits===1,'same enrollment replay');
$db=new GiftDb('begin_false');reject($db,503,'BEGIN false blocks ACK');check($db->writes===0&&$db->reads===0&&$db->commits===0,'no writes on failed BEGIN');
foreach([null,501] as $used){foreach(['commit_false','commit_lost','commit_throw'] as $mode){$db=new GiftDb($mode,$used);reject($db,$mode==='commit_throw'?0:503,$mode.' no ACK '.($used===null?'new':'replay'));check($db->commits===1&&$db->rollbacks===($mode==='commit_lost'?0:1),'no commit retry '.$mode.' '.($used===null?'new':'replay'));}}
$db=new GiftDb('commit_false',null,true);reject($db,503,'rollback error preserves original uncertain commit');
$db=new GiftDb('ok',999);reject($db,409,'different enrollment conflict');check($db->writes===0&&$db->commits===0,'conflict no write');
$db=new GiftDb('duplicate');reject($db,409,'duplicate gift rows rejected');
$db=new GiftDb('changed');reject($db,409,'changed usage rejected');
$db=new GiftDb();$db->active=true;reject($db,0,'existing transaction rejected');check($db->begins===0&&$db->writes===0,'no nested transaction');
echo "TOTAL $count PASS\n";
