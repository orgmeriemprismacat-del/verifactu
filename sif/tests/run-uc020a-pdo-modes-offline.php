<?php
require __DIR__.'/../src/Exception/SifException.php';
require __DIR__.'/../src/Repository/LegacyPrismaStudentHistoryRepository.php';
require __DIR__.'/../src/Service/LegacyPrismaStudentPriceSnapshotResolver.php';
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyPrismaStudentHistoryRepository;
use Prisma\Sif\Service\LegacyPrismaStudentPriceSnapshotResolver;
class UcStmt extends PDOStatement {
    public array $params=[];
    public function __construct(private array $settings) {}
    public function execute(?array $params=null): bool {
        $this->params=$params??[];
        if (($this->settings['execThrow']??false)) throw new PDOException('secret exception execute');
        return !($this->settings['execFalse']??false);
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array|false {
        if (($this->settings['fetchThrow']??false)) throw new PDOException('secret exception fetch');
        return ($this->settings['fetchFalse']??false) ? false : ($this->settings['rows']??[]);
    }
}
class UcDb extends PDO {
    private int $idx=0;
    public array $statements=[];
    public function __construct(private array $steps) {}
    public function prepare(string $sql,array $options=[]): PDOStatement|false {
        if (!isset($this->steps[$this->idx])) throw new LogicException('Unexpected extra SQL query');
        $step=$this->steps[$this->idx++];
        if (($step['prepThrow']??false)) throw new PDOException('secret exception prepare');
        if (($step['prepFalse']??false)) return false;
        return $this->statements[]=new UcStmt($step);
    }
}
function context(bool $denied=false):array{
    $ins=['ID'=>200,'IDPAG'=>900,'ANY'=>2026,'MES'=>'10','CURS'=>'ABC','DATA_INSC'=>'2026-09-30 10:00:00','A_PAGAR'=>'90.00'];
    if($denied){$ins['TIPUS_DESC']=1;$ins['VALID_DESC']=2;}
    return ['inscription'=>$ins,'course'=>['ID_PREU'=>5,'HORES'=>30,'NOM_CURS'=>'Curs de prova']];
}
function checkException(callable $fn,int $code):bool {
    try{$fn();return false;}catch(Throwable $e){return $e instanceof SifException && $e->getCode()===$code && !str_contains($e->getMessage(),'secret exception');}
}
$pass=0;$fail=0;
function one(string $name, bool $ok):void{global $pass,$fail;echo ($ok?'PASS ':'FAIL ').$name."\n"; $ok?$pass++:$fail++;}
$modes=['prepFalse','execFalse','fetchFalse','prepThrow','execThrow','fetchThrow'];
$regular=[['rows'=>[['IMPORT'=>'120.00']]],['rows'=>[['PREU'=>'90.00']]]];
foreach($modes as $mode){
    $steps=[[$mode=>true]];
    one('history_'.$mode,checkException(fn()=> (new LegacyPrismaStudentHistoryRepository())->findByDocument(new UcDb($steps),'X'),503));
    one('tariff_base_'.$mode,checkException(fn()=> (new LegacyPrismaStudentPriceSnapshotResolver())->resolve(new UcDb($steps),context()),503));
    $steps=[$regular[0],[$mode=>true]];
    one('tariff_discount_'.$mode,checkException(fn()=> (new LegacyPrismaStudentPriceSnapshotResolver())->resolve(new UcDb($steps),context()),503));
    $steps=[[$mode=>true]];
    one('denied_'.$mode,checkException(fn()=> (new LegacyPrismaStudentPriceSnapshotResolver())->resolve(new UcDb($steps),context(true)),503));
}
$db=new UcDb([['rows'=>[['ID'=>41]]]]);
$got=(new LegacyPrismaStudentHistoryRepository())->findByDocument($db,' DNI ',200,'2026-09-30 10:00:00');
one('history_valid_filtered',$got===[['ID'=>41]] && $db->statements[0]->params===['DNI',200,'2026-09-30 10:00:00']);
$got=(new LegacyPrismaStudentHistoryRepository())->findByDocument(new UcDb([['rows'=>[]]]),'X');
one('history_empty_legitimate',$got===[]);
$price=(new LegacyPrismaStudentPriceSnapshotResolver())->resolve(new UcDb($regular),context());
one('tariff_valid',$price['gross_amount']==='120.00' && $price['net_amount']==='90.00' && $price['discount_amount']==='30.00');
one('tariff_missing_base_409',checkException(fn()=> (new LegacyPrismaStudentPriceSnapshotResolver())->resolve(new UcDb([['rows'=>[]]]),context()),409));
one('tariff_missing_discount_409',checkException(fn()=> (new LegacyPrismaStudentPriceSnapshotResolver())->resolve(new UcDb([$regular[0],['rows'=>[]]]),context()),409));
one('denied_missing_409',checkException(fn()=> (new LegacyPrismaStudentPriceSnapshotResolver())->resolve(new UcDb([['rows'=>[]]]),context(true)),409));
$c=context();$c['inscription']['A_PAGAR']='89.00';
one('tariff_changed_409',checkException(fn()=> (new LegacyPrismaStudentPriceSnapshotResolver())->resolve(new UcDb($regular),$c),409));
$c=context();unset($c['course']['ID_PREU']);
one('missing_field_422',checkException(fn()=> (new LegacyPrismaStudentPriceSnapshotResolver())->resolve(new UcDb([]),$c),422));
echo "TOTAL $pass PASS / $fail FAIL\n";exit($fail>0?1:0);
