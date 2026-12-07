<?php

declare(strict_types=1);

namespace Prisma\Sif\Service {
    final class LateDiscountPostpaymentOriginalInvoiceQuoteReader
    {
        public static int $calls=0;
        public function inspect(\PDO $db,array $intake):array {++self::$calls;return ['status'=>'LEGACY_SAFE_SINGLE_F1'];}
    }
    final class LateDiscountFamilyContractScopeJournal
    {
        public static int $calls=0;
        public static ?array $quote=null;
        public function findCurrentQuote(\PDO $db,array $intake):?array{++self::$calls;return self::$quote;}
    }
    require_once __DIR__.'/../../src/Service/LateDiscountFamilyData.php';
    require_once __DIR__.'/../../src/Service/LateDiscountOriginalQuoteAuthority.php';
}
namespace {
    use Prisma\Sif\Service\LateDiscountOriginalQuoteAuthority as Authority;
    use Prisma\Sif\Service\LateDiscountPostpaymentOriginalInvoiceQuoteReader as Legacy;
    use Prisma\Sif\Service\LateDiscountFamilyContractScopeJournal as Family;

    final class FenceResult extends \PDOStatement
    {
        public function __construct(private array $rows,private bool $ok=true){}
        public function execute(?array $params=null):bool{return $this->ok;}
        public function fetchAll(int $mode=\PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    }
    final class FenceDb extends \PDO
    {
        public bool $transaction=true;
        public bool $tableExists=false;
        public bool $metadataWorks=true;
        public array $captures=[];
        public array $queries=[];
        public function __construct(){}
        public function inTransaction():bool{return $this->transaction;}
        public function prepare(string $query,array $options=[]):\PDOStatement|false
        {
            $this->queries[]=$query;
            if(str_contains($query,'information_schema.TABLES')){
                return new FenceResult($this->tableExists?[['TABLE_NAME'=>'uc090_family_contract_scope']]:[],
                    $this->metadataWorks);
            }
            if(str_contains($query,'FROM uc090_family_contract_scope')){
                if(!$this->tableExists)throw new \RuntimeException('family table not created');
                return new FenceResult($this->captures);
            }
            throw new \LogicException('unexpected SQL '.$query);
        }
    }
    $ok=0;
    $assert=static function(bool $pass,string $case)use(&$ok):void{
        if(!$pass)throw new \RuntimeException('UC090 disabled-family fence FAIL '.$case);
        ++$ok;
    };
    $reject=static function(\Closure $run,string $case)use($assert):void{
        try{$run();}catch(\DomainException|\RuntimeException|\LogicException){$assert(true,$case);return;}
        throw new \RuntimeException('UC090 expected fail-closed '.$case);
    };
    $request='11111111-1111-4111-8111-111111111111';
    $intake=['request_id'=>$request,'source_fingerprint'=>str_repeat('a',64)];
    $db=new FenceDb();putenv('SIF_ENV=development');putenv('SIF_UC090_FAMILY_SCOPE_DEV_ENABLED=0');
    $assert(Authority::inspect($db,$intake)['status']==='LEGACY_SAFE_SINGLE_F1','DDL absent uses legacy');
    $assert(count($db->queries)===1,'DDL absent never queries missing family table');
    $db->tableExists=true;$db->queries=[];
    $assert(Authority::inspect($db,$intake)['status']==='LEGACY_SAFE_SINGLE_F1','present table without capture');
    $assert(count($db->queries)===2,'present empty table checked under lock');
    $calls=Legacy::$calls;$db->captures=[['REQUEST_ID'=>$request]];
    $reject(fn()=>Authority::inspect($db,$intake),'captured scope cannot downgrade');
    $assert(Legacy::$calls===$calls,'captured scope never invokes legacy source');
    putenv('SIF_ENV=production');
    $reject(fn()=>Authority::inspect($db,$intake),'captured scope cannot downgrade in prod');
    $db->metadataWorks=false;$calls=Legacy::$calls;
    $reject(fn()=>Authority::inspect($db,$intake),'metadata outage fails closed');
    $assert(Legacy::$calls===$calls,'outage cannot invoke legacy');
    $db->metadataWorks=true;$db->captures=[];$db->tableExists=false;
    $assert(Authority::inspect($db,$intake)['status']==='LEGACY_SAFE_SINGLE_F1','production DDL absent allowed');
    putenv('SIF_ENV=development');putenv('SIF_UC090_FAMILY_SCOPE_DEV_ENABLED=1');
    $db->tableExists=true;$db->captures=[['REQUEST_ID'=>$request]];
    Family::$quote=['status'=>'ORIGINAL_PRICE_FROZEN_ONLY','intake_source_hash'=>str_repeat('a',64),
        'before_net_cents'=>5000,'after_net_cents'=>null,
        'financial_effect_authorized'=>false,'fiscal_effect_authorized'=>false,
        'family_source'=>['invoices'=>[]]];
    $assert(Authority::inspect($db,$intake)==Family::$quote,'enabled captured family route');
    $assert(Family::$calls===1,'enabled route reads frozen scope exactly once');
    $db->transaction=false;
    $reject(fn()=>Authority::inspect($db,$intake),'no unprotected case query');
    echo "$ok PASS / 0 FAIL\n";
}
