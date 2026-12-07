<?php

declare(strict_types=1);

namespace Prisma\Sif\Exception {
    final class SifException extends \RuntimeException {
        public static function conflict(string $s): self {return new self($s,409);}
        public static function validation(string $s): self {return new self($s,422);}
        public static function unavailable(string $s): self {return new self($s,503);}
    }
}
namespace Prisma\Sif\Repository {
    final class InvoiceDocumentSnapshotRepository {
        public static array $frozen=[];
        public static int $loads=0;
        public function loadFrozen(\PDO $db,string $uuid):array {
            ++self::$loads;
            return self::$frozen;
        }
    }
}
namespace {
    require dirname(__DIR__) . '/src/Service/Uc049FiscalContactEvidenceReader.php';
    require dirname(__DIR__) . '/src/Service/Uc049FiscalAttachmentRecipientGuard.php';
    use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository as Snapshot;
    use Prisma\Sif\Service\Uc049FiscalAttachmentRecipientGuard as Guard;
    use Prisma\Sif\Exception\SifException;
    final class Uc049FakeInvoiceDb extends PDO {
        public bool $transaction=false;
        public bool $executeOk=true;
        public bool $stmtAvailable=true;
        public int $mode=PDO::ERRMODE_EXCEPTION;
        public ?array $record=[];
        public function __construct(){}
        public function inTransaction():bool{return $this->transaction;}
        public function getAttribute(int $attribute):mixed{return $attribute===PDO::ATTR_ERRMODE?$this->mode:null;}
        public function prepare(string $sql,array $options=[]):PDOStatement|false {
            if(!$this->stmtAvailable)return false;
            if(!str_contains($sql,'SELECT UUID_FACTURA, ESTAT_FACTURA, BILLING_NOM_RAO, BILLING_NIF_CIF, BILLING_EMAIL')
                ||!str_contains($sql,'WHERE UUID_FACTURA = ? LIMIT 1'))throw new RuntimeException('Unexpected SQL');
            return new Uc049FakeInvoiceStatement($this);
        }
    }
    final class Uc049FakeInvoiceStatement extends PDOStatement {
        public function __construct(private Uc049FakeInvoiceDb $db){}
        public function execute(?array $params=null):bool {
            if(count($params??[])!==1||!is_string($params[0]))throw new RuntimeException('Unsafe PDO params');
            return $this->db->executeOk;
        }
        public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed {
            if($mode!==PDO::FETCH_ASSOC)throw new RuntimeException('Unexpected PDO mode');
            return $this->db->record===null?false:$this->db->record;
        }
    }
    $uuid='11111111-2222-4333-8444-555555555555';
    $email='billing@example.test';
    $row=['UUID_FACTURA'=>$uuid,'ESTAT_FACTURA'=>'ISSUED','BILLING_EMAIL'=>$email,
        'BILLING_NOM_RAO'=>'Rao Social','BILLING_NIF_CIF'=>'B12345678'];
    Snapshot::$frozen=['invoice'=>['uuid_factura'=>$uuid,'invoice_status'=>'ISSUED'],
        'record'=>['record_type'=>'ALTA','hash'=>str_repeat('a',64)],
        'payload'=>['billing'=>['name'=>'Rao Social','nif'=>'B12345678','email'=>$email]]];
    $db=new Uc049FakeInvoiceDb();$db->record=$row;
    $guard=new Guard();
    $ok=0;$fail=0;
    $check=static function(callable $fn,int $expect,string $label)use(&$ok,&$fail):void{
        try{$fn();$actual=200;}catch(SifException $e){$actual=$e->getCode();}
        catch(Throwable $e){$actual=0;}
        if($actual===$expect){++$ok;echo "PASS $label\n";}
        else{++$fail;echo "FAIL $label: actual=$actual expected=$expect\n";}
    };
    $send=static fn()=> $guard->assertCanAttach($db,$uuid,$email);
    $check($send,200,'read persisted invoice and ALTA before attachment');
    $check(static fn()=> $guard->assertCanAttach($db,$uuid,'other@example.test'),409,'wrong recipient denied');
    $loads=Snapshot::$loads;
    $db->transaction=true;$check($send,409,'transaction boundary denied');
    $db->transaction=false;$db->mode=PDO::ERRMODE_SILENT;$check($send,409,'silent PDO errors denied');
    $db->mode=PDO::ERRMODE_EXCEPTION;
    $check(static fn()=> $guard->assertCanAttach($db,'invalid',$email),422,'invalid uuid denied');
    $check(static function()use($loads){if(Snapshot::$loads!==$loads)throw new SifException('');},200,'preflight failures did not query frozen fiscal ALTA');
    $db->stmtAvailable=false;$check($send,503,'missing SQL statement denied');
    $db->stmtAvailable=true;$db->executeOk=false;$check($send,503,'unconfirmed SQL execute denied');
    $db->executeOk=true;$db->record=null;$check($send,409,'missing invoice row denied');
    $db->record=array_replace($row,['BILLING_NIF_CIF'=>'B00000000']);$check($send,409,'current fiscal NIF drift denied');
    $db->record=$row;$check($send,200,'recovers only on valid frozen invoice');
    echo "UC049 attachment PDO boundary: $ok PASS / $fail FAIL (fake PDO, no MySQL/SMTP)\n";
    exit($fail?1:0);
}
