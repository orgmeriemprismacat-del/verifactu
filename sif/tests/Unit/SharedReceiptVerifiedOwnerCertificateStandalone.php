<?php
declare(strict_types=1);

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SharedReceiptVerifiedOwnerResolver;

require_once __DIR__.'/../../src/Exception/SifException.php';
require_once __DIR__.'/../../src/Service/CourseReceiptOwnershipJournal.php';
require_once __DIR__.'/../../src/Service/SharedReceiptVerifiedOwnerResolver.php';

final class OwnerCertificateDb extends PDO
{
    public bool $active=true;
    public bool $prepareOk=true;
    public bool $executeOk=true;
    public array $rows=[];
    public function __construct() {}
    public function inTransaction():bool {return $this->active;}
    public function prepare(string $query,array $options=[]):PDOStatement|false
    {
        if (!str_contains($query,'shared_receipt_verified_owner')||!str_contains($query,'FOR UPDATE')) {
            throw new LogicException('Expected locked canonical certificate read');
        }
        return $this->prepareOk?new OwnerCertificateStmt($this):false;
    }
}
final class OwnerCertificateStmt extends PDOStatement
{
    public function __construct(private OwnerCertificateDb $db) {}
    public function execute(?array $params=null):bool
    {
        if ($params!==['RDS123456']) throw new LogicException('Wrong receipt lookup');
        return $this->db->executeOk;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array
    {return $this->db->rows;}
}

$db=new OwnerCertificateDb();
$operation='22222222-2222-2222-2222-222222222222';
$route=['receipt_reference'=>'RDS123456','uuid_operation'=>$operation,'idpag'=>27];
$coverage=[['id_insc'=>42]];
$row=['DS_ORDER'=>'RDS123456','UUID_OPERATION'=>$operation,'IDPAG'=>'27','ID_INSC'=>'42',
    'PAYER_TYPE'=>'ENTITY','PAYER_REF'=>'school-123','OWNER_TYPE'=>'PERSON','OWNER_REF'=>'owner-42',
    'OWNERSHIP_BASIS'=>'THIRD_PARTY','EVIDENCE_SOURCE'=>'ACCOUNTING_APPROVED','EVIDENCE_REF'=>'proof-42',
    'VERIFIED_BY'=>'reviewer-1','VERIFIED_AT'=>'2026-12-16 20:30:00.000000'];
$db->rows=[$row];
$service=new SharedReceiptVerifiedOwnerResolver();
$run=static fn(bool $private=true)=>$service->resolve($db,$route,$coverage,$private);
$count=0;
$ok=static function(bool $v)use(&$count):void {
    if (!$v) throw new RuntimeException('Owner certificate assertion '.($count+1));
    ++$count;
};
$deny=static function(Closure $f,int $code)use($ok):void {
    try {$f();} catch (SifException $e) {$ok($e->getCode()===$code);return;}
    throw new RuntimeException('Expected certificate rejection');
};

$legacy=$run(false);
$ok($legacy===['payer'=>['type'=>'ENTITY','ref'=>'school-123'],
    'owners'=>[42=>['type'=>'PERSON','ref'=>'owner-42','ownership_basis'=>'THIRD_PARTY',
        'evidence_ref'=>'proof-42']]]);
$private=$run();
$fp=$private['owners'][42]['certificate_fingerprint'];
$ok(preg_match('/^[a-f0-9]{64}$/D',$fp)===1);
$ok($private['owners'][42]['evidence_source']==='ACCOUNTING_APPROVED');
$ok(!isset($private['owners'][42]['VERIFIED_BY'],$private['owners'][42]['VERIFIED_AT']));
$ok($run()['owners'][42]['certificate_fingerprint']===$fp);
$db->rows=[['IDPAG'=>27,'ID_INSC'=>42]+$row];
$ok($run()['owners'][42]['certificate_fingerprint']===$fp);

foreach (['VERIFIED_BY'=>'reviewer-2','VERIFIED_AT'=>'2026-12-16 20:30:01.000000',
    'OWNER_REF'=>'owner-43','EVIDENCE_REF'=>'proof-43','EVIDENCE_SOURCE'=>'PROVIDER_VERIFIED',
    'OWNERSHIP_BASIS'=>'ASSIGNMENT'] as $field=>$value) {
    $db->rows=[[$field=>$value]+$row];
    $ok($run()['owners'][42]['certificate_fingerprint']!==$fp);
}
foreach (['DS_ORDER'=>'rds123456','PAYER_REF'=>'school-123 ','OWNER_REF'=>' owner-42',
    'EVIDENCE_REF'=>'proof-42 ','IDPAG'=>'027','ID_INSC'=>'042','UUID_OPERATION'=>'33333333-3333-3333-3333-333333333333',
    'EVIDENCE_SOURCE'=>'OTP','VERIFIED_BY'=>'','VERIFIED_AT'=>''] as $field=>$value) {
    $db->rows=[[$field=>$value]+$row];
    $deny($run,409);
}
$db->rows=[$row,$row];$deny($run,409);
$db->rows=[];$deny($run,409);
$db->rows=[$row];$db->active=false;$deny($run,409);$db->active=true;
foreach (['prepareOk','executeOk'] as $field) {
    $db->$field=false;
    try {$run();throw new LogicException('Expected infrastructure failure');}
    catch (RuntimeException $e) {$ok(!$e instanceof SifException);}
    $db->$field=true;
}
echo "Shared receipt certificate: $count assertions PASS\n";
