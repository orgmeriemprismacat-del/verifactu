<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\PdoLegacySharedEnrollmentEconomicSource;
use Prisma\Sif\Service\LegacySharedEnrollmentEconomicVerifier;

class Uc082Rows extends PDOStatement {
    private array $rows=[];
    public function __construct(private Closure $provider) {}
    public function execute(?array $params=null):bool { $this->rows=($this->provider)($params??[]);return true; }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT, mixed ...$args):array {return $this->rows;}
    public function fetchColumn(int $column=0):mixed {return array_values($this->rows[0]??[])[$column]??false;}
}
class Uc082SourceFakePDO extends PDO {
    public bool $tx=false;
    public bool $readOnly=false;
    public bool $commitCalled=false;
    public bool $rolledBack=false;
    public array $sql=[];
    public ?string $failOn=null;
    public bool $hasLifecycle=false;
    public bool $foreignInvoice=false;
    public bool $wrongDb=false;
    public bool $badEngine=false;
    public bool $extraPayment=false;
    public function __construct(public string $database) {}
    public function setAttribute(int $attribute,mixed $value):bool {return true;}
    public function inTransaction():bool {return $this->tx;}
    public function beginTransaction():bool {if($this->tx)throw new RuntimeException('Nested transaction');$this->tx=true;return true;}
    public function commit():bool {if(!$this->tx)throw new RuntimeException('Commit outside transaction');$this->tx=false;$this->commitCalled=true;return true;}
    public function rollBack():bool {if(!$this->tx)throw new RuntimeException('Rollback outside transaction');$this->tx=false;$this->rolledBack=true;return true;}
    public function exec(string $statement):int|false {
        $this->sql[]=$statement;
        if(!str_starts_with($statement,'SET TRANSACTION '))throw new RuntimeException('Forbidden read-only SQL');
        if($statement==='SET TRANSACTION READ ONLY')$this->readOnly=true;
        return 0;
    }
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false {
        if($query!=='SELECT DATABASE()')throw new RuntimeException('Unexpected query');
        $r=new Uc082Rows(fn()=>[['database'=>$this->wrongDb?'factures':$this->database]]);$r->execute();return $r;
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        $this->sql[]=$query;
        if(!str_starts_with(ltrim($query),'SELECT'))throw new RuntimeException('Mutation SQL forbidden');
        if($this->failOn!==null&&str_contains($query,$this->failOn))throw new RuntimeException('Synthetic source failure');
        return new Uc082Rows(function(array $params)use($query){
            if(str_contains($query,'information_schema.TABLES'))return array_map(fn($t)=>['TABLE_NAME'=>$t,'ENGINE'=>$this->badEngine?'MYISAM':'InnoDB'],$params);
            if(str_contains($query,'FROM commercial_operation WHERE'))return [['SOURCE_TYPE'=>'GRUP_INVOICE','SOURCE_ID'=>'IDPAG:777','NET_AMOUNT'=>'200.00','CURRENCY'=>'EUR']];
            if(str_contains($query,'FROM inscripcions WHERE'))return [
                ['ID'=>'101','IDPAG'=>'777','TIPUS_INSC'=>'G','A_PAGAR'=>'80.00','PAGAMENT'=>'80.00','INSC_STATUS'=>'1'],
                ['ID'=>'102','IDPAG'=>'777','TIPUS_INSC'=>'G','A_PAGAR'=>'70.00','PAGAMENT'=>'30.00','INSC_STATUS'=>'M'],
                ['ID'=>'103','IDPAG'=>'777','TIPUS_INSC'=>'G','A_PAGAR'=>'50.00','PAGAMENT'=>null,'INSC_STATUS'=>'0']];
            if(str_contains($query,'FROM commercial_operation_line')&&str_contains($query,'SNAPSHOT_JSON'))return [
                ['UUID_LINE'=>'l101','SNAPSHOT_JSON'=>'{"source_type":"INSCRIPCIO","source_id":101}','NET_AMOUNT'=>'80.00'],
                ['UUID_LINE'=>'l102','SNAPSHOT_JSON'=>'{"source_type":"INSCRIPCIO","source_id":102}','NET_AMOUNT'=>'70.00'],
                ['UUID_LINE'=>'l103','SNAPSHOT_JSON'=>'{"source_type":"INSCRIPCIO","source_id":103}','NET_AMOUNT'=>'50.00']];
            if(str_contains($query,'FROM enrollment_fund_movement WHERE'))return $this->hasLifecycle?[['ID'=>1]]:[];
            if(str_contains($query,'SELECT DISTINCT fl.UUID_FACTURA, f.ESTAT_FACTURA'))return [[
                'UUID_FACTURA'=>'cccccccc-cccc-4ccc-8ccc-cccccccccccc','ESTAT_FACTURA'=>'ISSUED','TIPUS_FACTURA'=>'F1']];
            if(str_contains($query,'FROM factura_rectificacio'))return [];
            if(str_contains($query,'FROM factura_linia fl JOIN factura f'))return $this->foreignInvoice?[['ID'=>901]]:[];
            if(str_contains($query,'FROM payment_allocation pa JOIN payment_transaction pt'))return [[
                'UUID_PAYMENT'=>'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
                'UUID_FACTURA'=>'cccccccc-cccc-4ccc-8ccc-cccccccccccc',
                'AMOUNT'=>'110.00','RECEIPT_AMOUNT'=>'110.00','PAYMENT_STATUS'=>'CONFIRMED',
                'PAYMENT_TYPE'=>'CHARGE','GLOBAL_ALLOCATED'=>'110.00']];
            if(str_contains($query,'FROM payment_transaction')&&str_contains($query,'IDPAG=?')){
                $rows=[['UUID_PAYMENT'=>'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb','TIPUS_MOVIMENT'=>'CHARGE']];
                if($this->extraPayment)$rows[]=['UUID_PAYMENT'=>'dddddddd-dddd-4ddd-8ddd-dddddddddddd','TIPUS_MOVIMENT'=>'CHARGE'];
                return $rows;
            }
            if(str_contains($query,'FROM enrollment_fund_movement fm'))return [
                ['UUID_PAYMENT'=>'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb','UUID_FACTURA'=>'cccccccc-cccc-4ccc-8ccc-cccccccccccc',
                  'ID_FACTURA_LINIA'=>11,'ID_INSC_DESTI'=>101,'IMPORT'=>'80.00','MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION',
                  'CURRENCY'=>'EUR','OWNER_EVIDENCE'=>'lot1','OWNER_SOURCE_TYPE'=>'GRUP','FISCAL_SOURCE_TYPE'=>'INSCRIPCIO',
                  'FISCAL_SOURCE_ID'=>101,'LINE_OPERATION'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa','LINK_TYPE'=>'MATERIALISED_AS'],
                ['UUID_PAYMENT'=>'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb','UUID_FACTURA'=>'cccccccc-cccc-4ccc-8ccc-cccccccccccc',
                  'ID_FACTURA_LINIA'=>12,'ID_INSC_DESTI'=>102,'IMPORT'=>'30.00','MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION',
                  'CURRENCY'=>'EUR','OWNER_EVIDENCE'=>'lot2','OWNER_SOURCE_TYPE'=>'GRUP','FISCAL_SOURCE_TYPE'=>'INSCRIPCIO',
                  'FISCAL_SOURCE_ID'=>102,'LINE_OPERATION'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa','LINK_TYPE'=>'MATERIALISED_AS']];
            throw new RuntimeException('No fake SQL mapping: '.substr(trim($query),0,100));
        });
    }
}
function sourceRun(Uc082SourceFakePDO $sif,Uc082SourceFakePDO $web):array {
    return (new PdoLegacySharedEnrollmentEconomicSource($sif,$web))->read([
      'idpag'=>777,'source_type'=>'GRUP',
      'uuid_operation'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
      'required_uuid_payment'=>'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'
    ],'development');
}
$pass=$fail=0;
$tests=[
 'two separate readonly transactions feed real verifier'=>function(){
    $sif=new Uc082SourceFakePDO('sif_dev');$web=new Uc082SourceFakePDO('web_dev');
    $read=sourceRun($sif,$web);
    if(!isset($read['capture'])||!$sif->readOnly||!$web->readOnly||!$sif->commitCalled||!$web->commitCalled)
        throw new RuntimeException('Readonly boundaries failed');
    $result=(new LegacySharedEnrollmentEconomicVerifier())->inspect($read['capture']);
    if(($result['status']??null)!=='EVIDENCE_CONSISTENT'||$result['paid_total']!=='110.00'||$read['cross_host_atomicity_verified']!==false)
        throw new RuntimeException('Captured finance did not reconcile');
 },
 'unexpected source database forbidden before starting transactions'=>function(){
    $sif=new Uc082SourceFakePDO('sif_dev');$web=new Uc082SourceFakePDO('web_dev');$web->wrongDb=true;
    try{sourceRun($sif,$web);throw new RuntimeException('No denial');}catch(\Prisma\Sif\Exception\SifException $ex){}
    if($sif->tx||$web->tx||$sif->readOnly||$web->readOnly)throw new RuntimeException('Physical DB check too late');
 },
 'non-InnoDB source forbidden'=>function(){
    $sif=new Uc082SourceFakePDO('sif_dev');$web=new Uc082SourceFakePDO('web_dev');$sif->badEngine=true;
    try{sourceRun($sif,$web);throw new RuntimeException('No denial');}catch(\Prisma\Sif\Exception\SifException $ex){}
    if($sif->tx||$web->tx)throw new RuntimeException('Engine check too late');
 },
 'WEB read error rolls back both sources'=>function(){
    $sif=new Uc082SourceFakePDO('sif_dev');$web=new Uc082SourceFakePDO('web_dev');$web->failOn='FROM inscripcions WHERE';
    try{sourceRun($sif,$web);throw new RuntimeException('No denial');}catch(RuntimeException $ex){if($ex->getMessage()==='No denial')throw $ex;}
    if($sif->tx||$web->tx||!$sif->rolledBack||!$web->rolledBack)throw new RuntimeException('Partial snapshot not rolled back');
 },
 'unsupported lifecycle returns REVIEW_REQUIRED without data writes'=>function(){
    $sif=new Uc082SourceFakePDO('sif_dev');$web=new Uc082SourceFakePDO('web_dev');$sif->hasLifecycle=true;
    $o=sourceRun($sif,$web);
    if(($o['source_code']??null)!=='UC082_SHARED_LIFECYCLE_REVIEW_REQUIRED'||!$sif->commitCalled||!$web->commitCalled)
       throw new RuntimeException('Lifecycle guard missing');
 },
 'foreign issued invoice returns explicit review'=>function(){
    $sif=new Uc082SourceFakePDO('sif_dev');$web=new Uc082SourceFakePDO('web_dev');$sif->foreignInvoice=true;
    if((sourceRun($sif,$web)['source_code']??null)!=='UC082_SHARED_OTHER_INVOICE_HISTORY_REVIEW')throw new RuntimeException('Foreign invoice not blocked');
 },
 'extra confirmed payment cannot vanish from snapshot'=>function(){
    $sif=new Uc082SourceFakePDO('sif_dev');$web=new Uc082SourceFakePDO('web_dev');$sif->extraPayment=true;
    if((sourceRun($sif,$web)['source_code']??null)!=='UC082_SHARED_CONFIRMED_PAYMENT_SCOPE_INCOMPLETE')throw new RuntimeException('Missing receipt invisible');
 },
];
foreach($tests as $name=>$test){try{$test();echo "PASS $name\n";$pass++;}catch(Throwable $e){echo "FAIL $name: {$e->getMessage()}\n";$fail++;}}
echo "UC053_SHARED_SOURCE_READONLY: $pass PASS / $fail FAIL (PDO doubles, no live DB)\n";
exit($fail===0&&$pass===count($tests)?0:1);
