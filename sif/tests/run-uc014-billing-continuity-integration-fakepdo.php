<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\CourseInstallmentBillingContinuityGuard as Guard;
use Prisma\Sif\Exception\SifException;
final class InvoiceFixtureDb extends PDO {
    public function __construct(public array $invoices=[], public array $records=[], public bool $funded=false){}
    public function inTransaction(): bool {return true;}
    public function prepare(string $query, array $options=[]): PDOStatement|false {return new InvoiceFixtureStatement($this,$query);}
}
final class InvoiceFixtureStatement extends PDOStatement {
    private string $uuid='';
    public function __construct(private InvoiceFixtureDb $db,private string $query){}
    public function execute(?array $params=null): bool {$this->uuid=(string)($params[0]??'');return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array {return $this->db->invoices;}
    public function fetchColumn(int $column=0):mixed {
        if(str_contains($this->query,'FROM factura_registres')) return $this->db->records[$this->uuid]??false;
        if(str_contains($this->query,'FROM enrollment_fund_movement')) return $this->db->funded?1:false;
        throw new RuntimeException('Unexpected query '.$this->query);
    }
}
$first=['name'=>'Person Recipient','nif'=>'12345678Z','address'=>'Carrer A 1','cp'=>'08001','city'=>'Barcelona','province'=>'Barcelona','country'=>'ES','email'=>'first@example.test'];
$second=$first; $second['nif']='87654321X';
$uuid='aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
$issued=['UUID_FACTURA'=>$uuid,'BILLING_NIF_CIF'=>$first['nif'],'TIPUS_SERIE'=>'A','TIPUS_FACTURA'=>'F1','ESTAT_FACTURA'=>'ISSUED','HAS_RECTIFICATION'=>0,'HAS_OTHER_RELATIONS'=>0];
$record=json_encode(['billing'=>$first],JSON_THROW_ON_ERROR);
$guard=new Guard(); $passed=0;
$expect=function(string $label, callable $test,?int $error=null) use(&$passed){try{$result=$test();if($error!==null)throw new RuntimeException('Unexpected OK '.$label);}catch(SifException $e){if($error===null||$e->getCode()!==$error)throw $e;}$passed++;echo "PASS $label\n";};
$expect('first checkout without previous fiscal document',fn()=> $guard->check(new InvoiceFixtureDb(),125374,2000074,$first));
$expect('identical recipient on second fraction',fn()=> $guard->check(new InvoiceFixtureDb([$issued],[$uuid=>$record]),125374,2000074,$first));
$expect('different receiver on second fraction',fn()=> $guard->check(new InvoiceFixtureDb([$issued],[$uuid=>$record]),125374,2000074,$second),409);
$expect('missing fiscal ALTA',fn()=> $guard->check(new InvoiceFixtureDb([$issued]),125374,2000074,$first),409);
$expect('funded enrollment with missing invoice family',fn()=> $guard->check(new InvoiceFixtureDb([],[],true),125374,2000074,$first),409);
$bad=$issued;$bad['HAS_RECTIFICATION']=1;
$expect('rectified invoice requires review',fn()=> $guard->check(new InvoiceFixtureDb([$bad],[$uuid=>$record]),125374,2000074,$first),409);
$bad=$issued;$bad['BILLING_NIF_CIF']='87654321X';
$expect('header diverges from original ALTA',fn()=> $guard->check(new InvoiceFixtureDb([$bad],[$uuid=>$record]),125374,2000074,$first),409);
$bad=$issued;$bad['HAS_OTHER_RELATIONS']=1;
$expect('foreign enrollment relation requires review',fn()=> $guard->check(new InvoiceFixtureDb([$bad],[$uuid=>$record]),125374,2000074,$first),409);
$expect('malformed original ALTA requires review',fn()=> $guard->check(new InvoiceFixtureDb([$issued],[$uuid=>'{']),125374,2000074,$first),409);
echo "PASS $passed full fake-PDO billing continuity tests\n";
