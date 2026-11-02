<?php
declare(strict_types=1);

// REAL WEB -> SIF repository + frozen dual-proof policy under a PDO spy.
// All data are synthetic. No MySQL, HTTP, payment, invoice or mutation.
require_once dirname(__DIR__,2) . '/src/Exception/SifException.php';
require_once dirname(__DIR__,2) . '/src/Domain/DecimalAmount.php';
require_once dirname(__DIR__,2) . '/src/Repository/TemporalCourseSnapshotPolicy.php';
require_once dirname(__DIR__,2) . '/src/Repository/TemporalCourseSnapshotReader.php';
require_once dirname(__DIR__,2) . '/src/Repository/TemporalCourseStackedSnapshotPolicy.php';
require_once dirname(__DIR__,2) . '/src/Repository/TemporalCourseStackedSnapshotReader.php';
require_once dirname(__DIR__,2) . '/src/Repository/LegacyCourseSnapshotRepository.php';
require_once dirname(__DIR__,3) . '/web/app/inc/CourseTemporalPromotionProof.php';
require_once dirname(__DIR__,3) . '/web/app/inc/CoursePromotionSequentialQuote.php';
require_once dirname(__DIR__,3) . '/web/app/inc/CourseTemporalStackedEvidence.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyCourseSnapshotRepository;

final class Uc020cFrozenDb extends PDO
{
    public array $sql = [];
    public bool $missingStackedSchema = false;
    public function __construct(
        public array $inscription,
        public array $course,
        public array $temporal,
        public array $stackedRows
    ) {}
    public function prepare(string $query, array $options=[]): PDOStatement|false
    {
        $this->sql[] = $query;
        if (str_contains($query, 'FROM course_enrollment_stacked_coupon_snapshot')
            && $this->missingStackedSchema) {
            throw new PDOException('table missing');
        }
        if (str_contains($query, 'FROM course_enrollment_temporal_snapshot')) {
            $rows = [$this->temporal];
        } elseif (str_contains($query, 'FROM course_enrollment_stacked_coupon_snapshot')) {
            $rows = $this->stackedRows;
        } elseif (str_contains($query, 'FROM inscripcions')) {
            $rows = [$this->inscription];
        } elseif (str_contains($query, 'FROM curs')) {
            $rows = [$this->course];
        } else {
            throw new LogicException('Unexpected SELECT: '.$query);
        }
        return new Uc020cFrozenStmt($rows);
    }
}
final class Uc020cFrozenStmt extends PDOStatement
{
    public array $parameters = [];
    public function __construct(private array $rows) {}
    public function execute(?array $params=null): bool
    {
        $this->parameters = $params ?? [];
        return true;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,
        int $orientation=PDO::FETCH_ORI_NEXT, int $offset=0): mixed
    {
        return array_shift($this->rows) ?? false;
    }
}
$n=0;
$assert = static function (bool $condition,string $name) use (&$n):void {
    if (!$condition) throw new LogicException('FAIL '.$name);
    ++$n;
};
$reject = static function(callable $fn,string $name) use (&$n):void {
    try { $fn(); }
    catch (SifException $error) {
        if ($error->getCode() !== 409) throw new LogicException('Wrong refusal '.$name,0,$error);
        ++$n;
        return;
    }
    throw new LogicException('FAIL accepted '.$name);
};

$catalogue=[
    'ID'=>'33','ID_PREU'=>'4','TIPUS'=>'20','CURS'=>'ABC','MES'=>'OCT',
    'PERCENTATGE'=>'20','PREU'=>'80.00','START_EPOCH'=>'100','END_EPOCH'=>'300'
];
$proof=CourseTemporalPromotionProof::fromSelectedRow(
    $catalogue,4,'ABC','30','OCT','100.00',200
);
$discountCode=[
    'ID'=>'42','CODI_DESCOMPTE'=>'AUTUMN10','ACUM'=>'1',
    'TIPUS_CALC'=>'0','PERCENTATGE'=>'10','PREU'=>'0.00',
    'PREU_FIX'=>'0.00','USED'=>'0','VALID_NOW'=>'1'
];
$quote=CoursePromotionSequentialQuote::calculate(10000,8000,$discountCode);
$stack=CourseTemporalStackedEvidence::freeze($proof,$quote,str_repeat('a',64),91,8123);
$temporal=[
    'IDPAG'=>'8123','ID_PREU'=>'4','TIPUS'=>'20','DESCOMPTE_ID'=>'33',
    'CURS_SCOPE'=>'ABC','MES_SCOPE'=>'OCT',
    'ENROLLMENT_COURSE_CODE'=>'ABC','ENROLLMENT_HOURS'=>'30',
    'ENROLLMENT_EDITION'=>'OCT','RULE_VALID_FROM_EPOCH'=>'100',
    'RULE_VALID_TO_EPOCH'=>'300','RULE_EVALUATED_AT_EPOCH'=>'200',
    'PERCENTATGE'=>'20','BASE_AMOUNT'=>'100.00',
    'DISCOUNT_AMOUNT'=>'20.00','NET_AMOUNT'=>'80.00',
    'RULE_FINGERPRINT'=>$proof['rule_fingerprint']
];
$inscription=[
    'ID'=>91,'ANY'=>2026,'MES'=>'OCT','CURS'=>'ABC',
    'TIPUS_DESC'=>20,'A_PAGAR'=>'72.00','NOM'=>'Prova',
    'COGNOMS'=>'Alumna','DNI'=>'12345678Z',
    'CORREU'=>'test@example.invalid','ADRECA'=>'Carrer de Prova 1',
    'Codi_Postal'=>'08001','Poblacio'=>'Barcelona'
];
$course=['ID_PREU'=>4,'HORES'=>'30','NOM_CURS'=>'Prova'];
$create=static fn(array $s, array $items)=>
    new Uc020cFrozenDb($s,$course,$temporal,$items);
$repo=new LegacyCourseSnapshotRepository();
$old=[
    getenv('SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED'),
    getenv('SIF_COURSE_TEMPORAL_SNAPSHOT_READ_ENABLED'),
    getenv('SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED')
];
try {
    putenv('SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED=1');
    putenv('SIF_COURSE_TEMPORAL_SNAPSHOT_READ_ENABLED=1');
    putenv('SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED=0');
    $reject(static fn()=>$repo->loadByIdpag($create($inscription,[$stack]),8123,'72.00'),
        'stacked enrollment not silently billed as first temporal net when flag OFF');
    putenv('SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED=1');
    $db=$create($inscription,[$stack]);
    $snapshot=$repo->loadByIdpag($db,8123,'72.00');
    $disc=$snapshot['discount'];
    $assert($disc['base']==='100.00' && $disc['amount']==='28.00',
        'frozen source carries 100 gross and 28 total discount');
    $assert(count($disc['components'])===2 && $disc['components'][0]['amount']==='20.00'
        && $disc['components'][1]['amount']==='8.00',
        'two distinct 20 + 8 reductions preserved');
    $assert($disc['stacked_composite_fingerprint']===$stack['COMPOSITE_FINGERPRINT'],
        'composite proof verified, not recalculated from current catalogue');
    $assert(count($db->sql)===4
        && str_contains($db->sql[2],'course_enrollment_temporal_snapshot')
        && str_contains($db->sql[3],'course_enrollment_stacked_coupon_snapshot'),
        'inscription + curs + original + stacked WEB SELECTs');
    $assert(!str_contains(implode(' ', $db->sql),'FROM promocions')
        && !str_contains(implode(' ', $db->sql),'FROM descomptes'),
        'neither mutable promotional catalogue queried by PAY/SIF');

    $reject(static fn()=>$repo->loadByIdpag($create($inscription,[]),8123,'72.00'),
        'missing second snapshot cannot allow final 72 with first 80');
    $reject(static fn()=>$repo->loadByIdpag($create($inscription,[$stack,$stack]),8123,'72.00'),
        'duplicate second snapshot refuses');
    $db=$create($inscription,[$stack]);
    $db->missingStackedSchema=true;
    $reject(static fn()=>$repo->loadByIdpag($db,8123,'72.00'),
        'missing second-snapshot migration refuses');

    $altered=$stack;
    $altered['COUPON_DISCOUNT_AMOUNT']='9.00';
    $reject(static fn()=>$repo->loadByIdpag($create($inscription,[$altered]),8123,'72.00'),
        'tampered second discount refuses');
    $noStack= $inscription;
    $noStack['A_PAGAR']='80.00';
    $single=$repo->loadByIdpag($create($noStack,[]),8123,'80.00');
    $assert($single['discount']['amount']==='20.00'
        && !array_key_exists('components',$single['discount']),
        'temporal-only enrollment still uses original immutable proof');
    putenv('SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED=0');
    $single=$repo->loadByIdpag($create($noStack,[]),8123,'80.00');
    $assert($single['discount']['amount']==='20.00',
        'stacked flag OFF keeps normal temporal-only flow');
} finally {
    foreach ([
        'SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED',
        'SIF_COURSE_TEMPORAL_SNAPSHOT_READ_ENABLED',
        'SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED'
    ] as $index=>$key) {
        putenv($key . ($old[$index]===false ? '' : '='.$old[$index]));
    }
}
echo "UC020cStackedRepositoryRoutingOfflineTest: {$n} PASS; no MySQL/HTTP/Redsys/SIF writes\n";
