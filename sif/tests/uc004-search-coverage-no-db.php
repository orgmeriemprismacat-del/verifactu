<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\Uc004SearchCoverage as Coverage;
use Prisma\Sif\Exception\SifException;
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function reject(string $raw):void{
    try{Coverage::ids($raw,json_decode($raw,true));}catch(SifException $e){check($e->getCode()===422,'invalid signed input rejected');return;}
    throw new RuntimeException('Unexpected valid search');
}
$raw='{"action":"search_coverage","inscription_ids":[12,24,7]}';
$body=json_decode($raw,true);
check(Coverage::ids($raw,$body)===[12,24,7],'exact candidate order preserved');
foreach(['{"action":"search_coverage","inscription_ids":[]}',
'{"action":"search_coverage","inscription_ids":{"0":12}}',
'{"action":"search_coverage","inscription_ids":[12,12]}',
'{"action":"search_coverage","inscription_ids":["12"]}',
'{"action":"search_coverage","inscription_ids":[0]}',
'{"action":"search_coverage","inscription_ids":[2147483648]}',
'{"action":"search_coverage","inscription_ids":[12],"name":"private"}'] as $bad)reject($bad);
reject(json_encode(['action'=>'search_coverage','inscription_ids'=>range(1,501)]));
final class FixtureStatement extends PDOStatement {
    public function __construct(private array $rows,private bool $success,private ?array $expected=null){}
    public function execute(?array $params=null):bool{check($params===($this->expected??['INSCRIPCIO',12,24,7]),'only bound candidate IDs');return $this->success;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function closeCursor():bool{return true;}
}
final class FixtureDb extends PDO {
    public function __construct(private array $rows,private bool $success=true,private array $origins=[],private ?array $originIds=null){}
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        if(str_contains($query,'FROM fact_rels')){
            check(str_contains($query,'BINARY f.UUID_FACTURA=BINARY r.UUID_FACTURA')&&!str_contains($query,'FOR UPDATE'),'conservative exact fiscal origin read');
            return new FixtureStatement($this->origins,$this->success,$this->originIds??['12','24','7']);
        }
        check(str_contains($query,'FROM invoice_before_payment_coverage')&&!str_contains($query,'FOR UPDATE'),'authoritative read-only claims');
        return new FixtureStatement($this->rows,$this->success);
    }
}
check(Coverage::read(new FixtureDb([['SOURCE_ID'=>'7'],['SOURCE_ID'=>12]],true,[],['24']),$raw,$body)===[
    'ok'=>true,'inscription_ids'=>[12,24,7],'covered_ids'=>[12,7]],'only candidate IDs with coverage; preserve input order');
check(Coverage::read(new FixtureDb([]),$raw,$body)['covered_ids']===[],'verified empty result');
check(Coverage::read(new FixtureDb([],true,[['SOURCE_ID'=>'24','IDEMPOTENCY_KEY'=>'INTRANET|FACTURA_ABANS_COBRAR|SEL:fixture']],['12','24','7']),$raw,$body)['covered_ids']===[24],
    'surviving direct fiscal origin prevents duplicate selection even without claim');

foreach([new FixtureDb([],false),new FixtureDb([['SOURCE_ID'=>'900']]),new FixtureDb([['SOURCE_ID'=>12],['SOURCE_ID'=>12]])] as $db){
    try{Coverage::read($db,$raw,$body);}catch(SifException $e){check($e->getCode()===503,'unverified coverage fails closed');continue;}
    throw new RuntimeException('Unexpected coverage success');
}
echo "UC004 search coverage: PASS\n";
