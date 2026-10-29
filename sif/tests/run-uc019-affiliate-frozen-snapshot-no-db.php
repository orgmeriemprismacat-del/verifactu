<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Exception/SifException.php';
require_once dirname(__DIR__) . '/src/Domain/DecimalAmount.php';
require_once dirname(__DIR__) . '/src/Repository/UsocAffiliateDiscountSnapshotReader.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\UsocAffiliateDiscountSnapshotReader;

final class Uc019FrozenAffiliatePdo extends PDO
{
    public array $queries = [];
    public array $binds = [];
    public function __construct(public array $rows, public bool $unavailable = false) {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($this->unavailable) throw new PDOException('Synthetic missing WEB snapshot schema');
        if (!str_starts_with($query, 'SELECT ') || !str_contains($query, 'usoc_affiliate_enrollment_price_snapshot')
            || preg_match('/\b(?:preu|descomptes|INSERT|UPDATE|DELETE)\b/i', $query)) {
            throw new RuntimeException('Affiliate SIF reader queried an untrusted mutable table or wrote');
        }
        $this->queries[] = $query;
        return new Uc019FrozenAffiliateStmt($this);
    }
}
final class Uc019FrozenAffiliateStmt extends PDOStatement
{
    public function __construct(private Uc019FrozenAffiliatePdo $db) {}
    public function execute(?array $params = null): bool
    {
        $this->db->binds[] = $params;
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->db->rows;
    }
}

$reader = new UsocAffiliateDiscountSnapshotReader();
$insc = ['ID'=>101,'IDPAG'=>201,'ANY'=>2026,'MES'=>'10','CURS'=>'EX',
         'TIPUS_DESC'=>4,'VALID_DESC'=>1,'USOC_PAYMENT_MODEL'=>'AFFILIATE_DISCOUNT','A_PAGAR'=>'80.00'];
$course = ['ID_PREU'=>42,'HORES'=>20];
$quote = ['ID_INSC'=>'101','IDPAG'=>'201','ID_PREU'=>'42','COURSE_YEAR'=>'2026',
          'COURSE_MONTH'=>'10','COURSE_CODE'=>'EX','COURSE_HOURS'=>'20','DISCOUNT_REF_ID'=>'77',
          'BASE_AMOUNT'=>'100.00','DISCOUNT_AMOUNT'=>'20.00','NET_AMOUNT'=>'80.00'];
$pass=0;
$eq=static function(mixed $x,mixed $y,string $label)use(&$pass):void{
    if($x!==$y)throw new RuntimeException("$label expected ".var_export($x,true).' got '.var_export($y,true));
    ++$pass;
};
$reject=static function(callable $fn,string $label,int $code=409)use(&$pass):void{
    try{$fn();}catch(SifException $e){if($e->getCode()!==$code)throw new RuntimeException("$label: {$e->getCode()}");++$pass;return;}
    throw new RuntimeException("$label: missing rejection");
};
$db=new Uc019FrozenAffiliatePdo([$quote]);
$price=$reader->load($db,$insc,$course);
foreach (['base_amount'=>'100.00','discount_amount'=>'20.00','net_amount'=>'80.00',
          'origin'=>'AFILIACIO_USOC','price_id'=>42] as $key=>$expected) $eq($expected,$price[$key],$key);
$eq([[101]],$db->binds,'one enrollment ID');
$eq(1,count($db->queries),'one readonly query');
$eq(true,str_contains($db->queries[0],'LIMIT 2'),'missing or duplicate rows detected');

foreach ([[],[$quote,$quote]] as $rows){
    $reject(static fn()=>$reader->load(new Uc019FrozenAffiliatePdo($rows),$insc,$course),'missing or duplicate frozen rows');
}
$reject(static fn()=>$reader->load(new Uc019FrozenAffiliatePdo([],true),$insc,$course),'missing schema fail closed',503);
foreach ([
 ['ID_INSC','102'],['IDPAG','202'],['ID_PREU','43'],['COURSE_YEAR','2027'],
 ['COURSE_MONTH','11'],['COURSE_CODE','OTHER'],['COURSE_HOURS','19'],
 ['DISCOUNT_REF_ID','0'],['BASE_AMOUNT','99.00'],['DISCOUNT_AMOUNT','21.00'],
 ['NET_AMOUNT','79.00'],['BASE_AMOUNT','100.001'],['NET_AMOUNT',80.0],
 ['IDPAG','201.0'],['ID_INSC','101junk'],['ID_INSC',(string)PHP_INT_MAX.'1'],
] as [$key,$value]){
    $bad=$quote;$bad[$key]=$value;
    $reject(static fn()=>$reader->load(new Uc019FrozenAffiliatePdo([$bad]),$insc,$course),"tampered $key");
}
foreach ([
 ['TIPUS_DESC',0],['TIPUS_DESC','4broken'],['TIPUS_DESC',4.0],
 ['VALID_DESC',0],['VALID_DESC',2],['VALID_DESC','1.0'],
 ['USOC_PAYMENT_MODEL','ENTITY_FINANCING'],['A_PAGAR','90.00'],
 ['ID',102],['IDPAG',202],['ID',(string)PHP_INT_MAX.'1'],
 ['ANY',2025],['MES','11'],['CURS','OTHER'],
] as [$key,$value]){
    $bad=$insc;$bad[$key]=$value;
    $reject(static fn()=>$reader->load(new Uc019FrozenAffiliatePdo([$quote]),$bad,$course),"modified enrollment $key");
}
foreach ([['ID_PREU','43'],['HORES',19],['ID_PREU',42.0],['ID_PREU',(string)PHP_INT_MAX.'1']] as [$key,$value]){
    $bad=$course;$bad[$key]=$value;
    $reject(static fn()=>$reader->load(new Uc019FrozenAffiliatePdo([$quote]),$insc,$bad),"modified course $key");
}
$zero=$quote;$zero['IDPAG']='000201';
$eq('80.00',$reader->load(new Uc019FrozenAffiliatePdo([$zero]),$insc,$course)['net_amount'],'zero padded SQL identity allowed');
$zero=$insc;$zero['TIPUS_DESC']='04';$zero['VALID_DESC']='01';
$eq('80.00',$reader->load(new Uc019FrozenAffiliatePdo([$quote]),$zero,$course)['net_amount'],'zero padded SQL status allowed');
// Even if catalog prices change after INSERT, the SIF reader makes no
// reference to the mutable price catalog and returns the original 100/20/80.
$eq('100.00',$reader->load(new Uc019FrozenAffiliatePdo([$quote]),$insc,$course)['base_amount'],'original base never reconstructed');

echo "UC019 frozen affiliate: {$pass} PASS / 0 FAIL (real reader + simulated PDO)\n";
