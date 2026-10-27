<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Service\ExternalDocumentGrantAdministrationService;

final class Uc080AdminPdo extends PDO {
    public bool $inTxn=false;
    public bool $failAudit=false;
    public bool $failIdentity=false;
    public bool $failCommit=false;
    public int $affected=1;
    public array $pending=[];
    public array $persisted=[];
    public function __construct(){}
    public function getAttribute(int $attribute): mixed {
        return $attribute===PDO::ATTR_ERRMODE ? PDO::ERRMODE_EXCEPTION : null;
    }
    public function inTransaction(): bool {return $this->inTxn;}
    public function beginTransaction(): bool {$this->inTxn=true;return true;}
    public function commit(): bool {
        if($this->failCommit)return false;
        array_push($this->persisted,...$this->pending);
        $this->pending=[];$this->inTxn=false;return true;
    }
    public function rollBack(): bool {$this->pending=[];$this->inTxn=false;return true;}
    public function prepare(string $sql,array $options=[]): PDOStatement|false {
        return new Uc080AdminStmt($this,$sql);
    }
}
final class Uc080AdminStmt extends PDOStatement {
    public function __construct(private Uc080AdminPdo $db,private string $sql){}
    public function execute(?array $params=null): bool {
        if(str_contains($this->sql,'sif_audit_event') && $this->db->failAudit)return false;
        if(str_contains($this->sql,'fiscal_document_identity_binding') && $this->db->failIdentity)return false;
        $this->db->pending[]=[str_contains($this->sql,'sif_audit_event')?'AUDIT':'MUTATION',$params];
        return true;
    }
    public function rowCount(): int {return $this->db->affected;}
}
putenv('SIF_UC080_CAMPUS_ORIGIN=https://campus.example.test');
$db=new Uc080AdminPdo();
$svc=new ExternalDocumentGrantAdministrationService(
    $db,new SifAuditEventRepository(),new UuidGenerator(),['FACTURACIO'],'TEST'
);
$actor=['source_channel'=>'INTERNAL_API','actor_id'=>'staff-1','roles'=>['FACTURACIO']];
$data=[
    'provider'=>'MOODLE','provider_user_id'=>'17','origin'=>'https://campus.example.test',
    'subject_type'=>'PERSON','subject_id'=>'person-17','recipient_nif'=>'12345678Z',
    'evidence_id'=>'human-reviewed-77',
    'valid_until'=>(new DateTimeImmutable('+2 days',new DateTimeZone('UTC')))->format('Y-m-d H:i:s')
];
$n=0;
$check=static function(bool $ok,string $msg)use(&$n):void{
    if(!$ok)throw new RuntimeException('[FAIL] '.$msg);
    $n++;echo '[PASS] '.$msg.PHP_EOL;
};
$expect=static function(callable $fn,int $code,string $msg)use($check):void {
    try {$fn();}catch(SifException $e){$check($e->getCode()===$code,$msg);return;}
    throw new RuntimeException('[FAIL] Expected denial '.$msg);
};
$expect(static fn()=>$svc->verifyBinding(array_replace($actor,['roles'=>['ALUMNE']]),$data),403,
    'nonstaff cannot approve fiscal identities');
$id=$svc->verifyBinding($actor,$data);
$check(strlen($id)===36 && count($db->persisted)===2,
    'approved binding and audit committed in one transaction');
$check($db->persisted[0][0]==='MUTATION' && $db->persisted[1][0]==='AUDIT',
    'audit exists alongside durable binding');
$db->persisted=[];
$check($svc->revokeBinding($actor,$id)===true && count($db->persisted)===2,
    'binding revocation and audit committed together');
$db->persisted=[];
$check($svc->revokeGrant($actor,$id)===true && count($db->persisted)===2,
    'grant revocation and audit committed together');
$db->persisted=[];
$db->affected=0;
$check($svc->revokeGrant($actor,$id)===false && $db->persisted===[],
    'idempotent revocation produces no duplicate audit');
$db->affected=1;$db->failIdentity=true;
$expect(static fn()=>$svc->verifyBinding($actor,$data),503,
    'identity INSERT failure rolls back');
$check(!$db->inTxn && $db->pending===[], 'failed identity write leaves no pending audit');
$db->failIdentity=false;$db->failAudit=true;
$expect(static fn()=>$svc->verifyBinding($actor,$data),503,
    'audit INSERT failure rolls back identity');
$check(!$db->inTxn && $db->pending===[], 'audit failure leaves no pending identity');
$db->failAudit=false;$db->failCommit=true;
$expect(static fn()=>$svc->verifyBinding($actor,$data),503,
    'failed commit never acknowledges binding');
$check(!$db->inTxn && $db->pending===[], 'commit failure rolled back');
echo "UC-080 fiscal grant admin transactional regressions: {$n} PASS (fake PDO)\n";
