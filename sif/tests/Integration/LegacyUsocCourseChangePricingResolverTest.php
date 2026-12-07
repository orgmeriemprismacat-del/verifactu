<?php
namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\UsocCourseChangePricingReader;
use Prisma\Sif\Tests\Support\Assert;

/** The current canonical reader supersedes the absent, affiliate-price legacy resolver. */
final class LegacyUsocCourseChangePricingResolverTest
{
    private function selector(int $change=0): array {return ['year'=>'2027','month'=>'01','course'=>'DEST','change_number'=>$change];}
    private function db(array $override=[],array $source=[]): Uc013PricingPdo
    {
        return new Uc013PricingPdo([
            [array_replace(['ID'=>88,'IDPAG'=>188,'ANY'=>2026,'MES'=>'10','CURS'=>'SOURCE','TIPUS_DESC'=>4,'VALID_DESC'=>1,'USOC_PAYMENT_MODEL'=>'ENTITY_FINANCING'],$source)],
            [['NOM_CURS'=>'Destination','HORES'=>45,'ID_PREU'=>2]],
            [array_replace(['BASE_AMOUNT'=>'120.00','CONTRACT_AMOUNT'=>'90.00','TARIFF_ID'=>7,'USOC_CONTRACT_REF'=>'contract','USOC_APPROVAL_REF'=>'approved','USOC_APPROVED_BY'=>'operator','APPROVAL_FROM'=>1577836800,'APPROVAL_UNTIL'=>null],$override)]
        ]);
    }
    public function testResolvesContractualDiscountAndTenEuroStudentContribution(): void
    {
        $db=$this->db();$result=(new UsocCourseChangePricingReader())->load($db,null,88,188,$this->selector());
        Assert::same('10.00',$result['target_student_course_amount']);
        Assert::same('90.00',$result['target_standard_course_amount']);
        Assert::same('30.00',$result['contract_quote']['discount_amount']);
        Assert::same('80.00',$result['contract_quote']['entity_amount']);
        Assert::same('descomptes:7|approved',$result['contract_quote']['approval_ref']);
        Assert::same('0.00',$result['management_fee']);
    }
    public function testUsesSourceHoursForManagementFeeAndCurrentContractTariff(): void
    {
        $db=$this->db();$db->rows[]=[['HORES'=>30]];$intra=new Uc013PricingPdo([[['VALOR'=>'8.00']]]);
        $result=(new UsocCourseChangePricingReader())->load($db,$intra,88,188,$this->selector(4));
        Assert::same('8.00',$result['management_fee']);Assert::same(['30'],$intra->args[0]);
        Assert::stringContainsString("d.TIPUS = 0",$db->sql[2]);
        Assert::stringContainsString('CURRENT_TIMESTAMP',$db->sql[2]);
    }
    public function testRejectsSubcentAndFloatingContractPrices(): void
    {
        foreach(['90.005',90.0] as $bad)Assert::throws(SifException::class,fn()=>(new UsocCourseChangePricingReader())->load($this->db(['CONTRACT_AMOUNT'=>$bad]),null,88,188,$this->selector()),409);
    }
    public function testAmbiguousOrMissingContractNeverFallsBackToAffiliatePrice(): void
    {
        foreach([[],[['bad'=>1],['bad'=>2]]] as $rows){$db=$this->db();$db->rows[2]=$rows;
            Assert::throws(SifException::class,fn()=>(new UsocCourseChangePricingReader())->load($db,null,88,188,$this->selector()),409);}
    }
    public function testRejectsUnvalidatedOrOrdinaryAffiliateSource(): void
    {
        foreach([['VALID_DESC'=>0],['USOC_PAYMENT_MODEL'=>'AFFILIATE_DISCOUNT']] as $source)
            Assert::throws(SifException::class,fn()=>(new UsocCourseChangePricingReader())->load($this->db([],$source),null,88,188,$this->selector()),409);
    }
    public function testRejectsZeroEntityAndMissingApprovalEvidence(): void
    {
        foreach([['CONTRACT_AMOUNT'=>'10.00'],['USOC_APPROVAL_REF'=>'']] as $tariff)
            Assert::throws(SifException::class,fn()=>(new UsocCourseChangePricingReader())->load($this->db($tariff),null,88,188,$this->selector()),409);
    }
    public function testClientCannotSupplyPricesOrManagementFee(): void
    {
        $db=$this->db();Assert::throws(SifException::class,fn()=>(new UsocCourseChangePricingReader())->load($db,null,88,188,$this->selector()+['management_fee'=>'0.01']),422);
        Assert::same([],$db->sql);
    }
}
final class Uc013PricingPdo extends \PDO
{
    public array $sql=[];public array $args=[];
    public function __construct(public array $rows){}
    public function prepare(string $query,array $options=[]): \PDOStatement|false{$this->sql[]=$query;return new Uc013PricingStatement($this,array_shift($this->rows)??[]);}
}
final class Uc013PricingStatement extends \PDOStatement
{
    public function __construct(private Uc013PricingPdo $db,private array $rows){}
    public function execute(?array $params=null):bool{$this->db->args[]=$params;return true;}
    public function fetchAll(int $mode=\PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
}
