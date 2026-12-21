<?php
declare(strict_types=1);

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CourseTermsSharedChecks;

require dirname(__DIR__).'/src/autoload.php';

final class ObligationRows extends PDOStatement
{
    public function __construct(private array $rows) {}
    public function execute(?array $params=null): bool { return true; }
    public function errorCode(): ?string { return '00000'; }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array { return $this->rows; }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,
        int $cursorOffset=0): mixed { return array_shift($this->rows)??false; }
}

final class ObligationDb extends PDO
{
    public function __construct(private bool $claim,private ?string $total) {}
    public function inTransaction(): bool { return true; }
    public function prepare(string $query,array $options=[]): PDOStatement|false
    {
        if (!str_starts_with(trim($query),'SELECT') || !str_contains($query,'FOR UPDATE')) {
            throw new RuntimeException('Unexpected write or unlocked read');
        }
        return new ObligationRows(match (true) {
            str_contains($query,'FROM invoice_before_payment_coverage') => $this->claim?[['SOURCE_ID'=>42]]:[],
            str_contains($query,'SELECT ID_INSC FROM redsys_course_balance_lock') => $this->total===null?[]:[42],
            str_contains($query,'SELECT IDPAG, CONTRACT_TOTAL') => [['IDPAG'=>55,'CONTRACT_TOTAL'=>$this->total]],
            str_contains($query,'FROM redsys_payment_intent'), str_contains($query,'FROM enrollment_fund_movement') => [],
            default => throw new RuntimeException('Unexpected lookup')
        });
    }
}
$check=new ReflectionMethod(CourseTermsSharedChecks::class,'checkExistingObligation');
foreach ([[false,null,8000,true],[true,null,8000,false],[false,'90.00',8000,false],
          [false,'90.00',9000,true],[false,'89.00',9000,false]] as [$claim,$total,$next,$ok]) {
    try {
        $check->invoke(null,new ObligationDb($claim,$total),42,55,0,9000,$next);
        if (!$ok) throw new RuntimeException('Unexpected acceptance');
    } catch (DomainException|SifException $e) {
        if ($ok || ($e instanceof SifException && $e->getCode()!==409)) throw $e;
    }
}
echo "PASS #2179 existing obligations\n";
