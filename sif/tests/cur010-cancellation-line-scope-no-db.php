<?php
declare(strict_types=1);
// Read-only unit contract: no DEV connection, fiscal or economic mutation.
require_once __DIR__.'/../src/autoload.php';
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Service\EnrollmentCancellationSnapshotService;

final class LineScopeStatement extends PDOStatement {
    private array $rows=[];
    public function __construct(private Closure $query) {}
    public function execute(?array $params=null):bool {$this->rows=($this->query)($params??[]);return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {
        return $mode===PDO::FETCH_COLUMN?array_map(static fn(array $r)=>array_values($r)[0],$this->rows):$this->rows;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed {return array_shift($this->rows)??false;}
    public function fetchColumn(int $column=0):mixed {return array_values(array_shift($this->rows)??[])[$column]??false;}
}
final class LineScopeDb extends PDO {
    private const UUID='11111111-1111-4111-a111-111111111111';
    public function __construct(private bool $shared=false) {}
    public function prepare(string $sql,array $options=[]):PDOStatement|false {
        return new LineScopeStatement(function(array $p)use($sql):array {
            if (str_contains($sql,'UNION SELECT UUID_FACTURA FROM factura_linia')) {
                if ($p===[101,101]) return [['UUID_FACTURA'=>self::UUID]];
                return [];
            }
            if (str_contains($sql,'FROM fact_rels')&&!str_contains($sql,'UNION')) return []; // old origin row absent
            if (str_contains($sql,'FROM factura_rectificacio')) return [];
            if (str_contains($sql,'FROM factura f')) {
                return $p===[self::UUID]?[['UUID_FACTURA'=>self::UUID,'NUM_VISIBLE'=>'A2026/1','TOTAL'=>'160.00',
                    'ESTAT_FACTURA'=>'ISSUED','ESTAT_COBRAMENT'=>'PAID','ESTAT_AEAT'=>'NO_VERIFACTU']]:[];
            }
            if (str_contains($sql,'FROM payment_allocation')) return [['IMPORT_ASSIGNAT'=>'160.00','TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED']];
            if (str_contains($sql,'COUNT(DISTINCT SOURCE_ID)')) return [[$this->shared?2:1]];
            if (str_contains($sql,'FROM factura_linia')&&str_contains($sql,'COUNT(*)')) return [[1]];
            if (str_contains($sql,'FROM enrollment_fund_movement')) return [[0]];
            throw new LogicException('Unexpected read: '.$sql);
        });
    }
}
function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
$reader=static fn(PDO $db)=>new EnrollmentCancellationSnapshotService($db,new InvoiceReadRepository(),new EnrollmentFundMovementRepository(new UuidGenerator()));
$r=$reader(new LineScopeDb())->resolve(101);
check($r['invoice_count']===1&&$r['related_invoice_count']===1,'direct fiscal line visible despite missing redundant origin relation');
check($r['fiscal_roots'][0]['enrollment_attribution']==='EXCLUSIVE_OR_SINGLE_ENROLLMENT'&&$r['available_funds']==='160.00','actual allocation visible; no manufactured receipt');
$r=$reader(new LineScopeDb(true))->resolve(101);
check($r['invoice_count']===1&&$r['fund_attribution_review_required']===true&&$r['available_funds']==='0.00','shared fiscal line does not confer ownership');
$r=$reader(new LineScopeDb())->resolve(102);
check($r['invoice_count']===0&&$r['available_funds']==='0.00','never inherit another enrollment by legacy group or payment ID');
