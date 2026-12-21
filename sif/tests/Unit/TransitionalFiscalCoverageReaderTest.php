<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use PDO;
use PDOStatement;
use Prisma\Sif\Service\TransitionalEnrollmentFundSnapshot;
use Prisma\Sif\Tests\Support\Assert;

/** Scripted queries, not a MySQL or concurrency integration test. */
final class TransitionalFiscalCoverageReaderTest
{
    private const A='00000000-0000-4000-8000-000000000001';
    private const B='00000000-0000-4000-8000-000000000002';

    private static function fixture():array
    {
        $base=['SOURCE_CHANNEL'=>'INTRANET','EMESA_ABANS_COBRAMENT'=>1];
        $docs=[
            self::A=>['UUID_FACTURA'=>self::A,'TIPUS_FACTURA'=>'F1','ESTAT_FACTURA'=>'RECTIFIED','TOTAL'=>'100.00']+$base,
            self::B=>['UUID_FACTURA'=>self::B,'TIPUS_FACTURA'=>'R1','ESTAT_FACTURA'=>'ISSUED','TOTAL'=>'-30.00']+$base,
        ];
        $lines=[
            self::A=>[['ID'=>1,'ORDRE'=>1,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>21,'TOTAL'=>'100.00']],
            self::B=>[['ID'=>2,'ORDRE'=>1,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>21,'TOTAL'=>'-30.00']],
        ];
        $link=['UUID_FACTURA_RECTIFICADA'=>self::A,'UUID_FACTURA_RECTIFICATIVA'=>self::B,'MODE_RECTIFICACIO'=>'I'];
        return [$docs,$lines,$link];
    }

    public function testReaderFollowsBothDirectionsAndSeparatesUninspectedReceipts():void
    {
        [$docs,$lines,$link]=self::fixture();
        foreach ([self::A,self::B] as $seed) {
            $other=$seed===self::A?self::B:self::A;
            $db=new FiscalCoverageReaderPdo($docs,$lines,[$seed], [self::A=>[$link],self::B=>[$link]]);
            $result=(new TransitionalEnrollmentFundSnapshot())->inspectFiscalCoverage($db,21);
            Assert::same('REVIEW_FISCAL_COVERAGE',$result['status']);
            Assert::same(false,$result['executable']);
            Assert::same(7000,$result['families'][0]['document_arithmetic_cents']);
            Assert::same(null,$result['effective_fiscal_coverage_cents']);
            Assert::same('NOT_INSPECTED',$result['documents'][$other]['receipt_status']);
            Assert::same(null,$result['documents'][$other]['attributed_original_charge_cents']);
            Assert::same([$seed,$other],$db->documentReads);
            Assert::same([$seed,$other],$db->adjacencyReads);
            Assert::same([21],$db->flowLocks);
        }
    }

    public function testReaderRejectsIncompleteDuplicateChangedAndMalformedLinks():void
    {
        [$docs,$lines,$link]=self::fixture();
        foreach ([
            [[self::A=>$docs[self::A]],[self::A=>[$link],self::B=>[$link]]],
            [$docs,[self::A=>[$link],self::B=>[]]],
            [$docs,[self::A=>[$link,$link],self::B=>[$link]]],
            [$docs,[self::A=>[$link],self::B=>[['MODE_RECTIFICACIO'=>'S']+$link]]],
            [$docs,[self::A=>[['UUID_FACTURA_RECTIFICATIVA'=>null]+$link]]],
        ] as [$rows,$links]) {
            $db=new FiscalCoverageReaderPdo($rows,$lines,[self::A],$links);
            Assert::throws(\DomainException::class,fn()=>(new TransitionalEnrollmentFundSnapshot())->inspectFiscalCoverage($db,21));
        }
        $db=new FiscalCoverageReaderPdo($docs,$lines,[self::A],[self::A=>[$link],self::B=>[$link]]);
        $db->active=false;
        Assert::throws(\LogicException::class,fn()=>(new TransitionalEnrollmentFundSnapshot())->inspectFiscalCoverage($db,21));
        Assert::same([],$db->documentReads);
    }
}

final class FiscalCoverageReaderPdo extends PDO
{
    public bool $active=true;
    public array $flowLocks=[];
    public array $documentReads=[];
    public array $adjacencyReads=[];

    public function __construct(private array $docs,private array $lines,private array $seeds,private array $links) {}
    public function inTransaction():bool {return $this->active;}
    public function getAttribute(int $attribute):mixed {return PDO::ERRMODE_EXCEPTION;}

    public function prepare(string $query,array $options=[]):PDOStatement|false
    {
        return new FiscalCoverageReaderStatement(function(array $args) use ($query):array {
            if (str_contains($query,'FROM commercial_operation')) return [];
            if (str_contains($query,'INSERT IGNORE INTO enrollment_payment_flow_lock')) {
                $this->flowLocks[]=(int)$args[1];return [];
            }
            if (str_contains($query,'FROM enrollment_payment_flow_lock')) return [['SOURCE_ID'=>$args[1]]];
            if ($this->flowLocks!==[21]||!str_contains($query,'FOR UPDATE'))
                throw new \RuntimeException('Expected FLOW and locked fiscal read');
            if (str_contains($query,'FROM factura f WHERE EXISTS'))
                return array_values(array_intersect_key($this->docs,array_fill_keys($this->seeds,true)));
            if (str_contains($query,'FROM payment_allocation a')) return [];
            if (str_contains($query,'FROM factura_linia')) return $this->lines[$args[0]]??[];
            if (str_contains($query,'FROM factura WHERE UUID_FACTURA=')) {
                $this->documentReads[]=$args[0];
                return isset($this->docs[$args[0]])?[$this->docs[$args[0]]]:[];
            }
            if (str_contains($query,'FROM factura_rectificacio')) {
                if ($args!==[$args[0],$args[0]]) throw new \RuntimeException('Expected both directions');
                $this->adjacencyReads[]=$args[0];return $this->links[$args[0]]??[];
            }
            throw new \RuntimeException('Unexpected SQL: '.$query);
        });
    }
}

final class FiscalCoverageReaderStatement extends PDOStatement
{
    private array $rows=[];
    public function __construct(private \Closure $read) {}
    public function execute(?array $params=null):bool {$this->rows=($this->read)($params??[]);return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {return $this->rows;}
    public function fetchColumn(int $column=0):mixed {return array_values($this->rows[0]??[])[$column]??false;}
    public function errorCode():?string {return '00000';}
}
