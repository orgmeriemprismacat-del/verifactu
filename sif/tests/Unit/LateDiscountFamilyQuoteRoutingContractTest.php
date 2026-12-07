<?php

declare(strict_types=1);
namespace Prisma\Sif\Service {
    final class LateDiscountFamilyContractScopeJournal {
        public static int $calls=0;public static bool $fail=false;public static ?array $quote=null;
        public function findCurrentQuote(\PDO $db,array $intake):?array{++self::$calls;if(self::$fail)throw new \DomainException('sealed scope changed');return self::$quote;}
    }
    require_once __DIR__.'/../../src/Service/LateDiscountPostpaymentOriginalInvoiceQuoteReader.php';
}
namespace {
    use Prisma\Sif\Service\LateDiscountFamilyContractScopeJournal as Journal;
    use Prisma\Sif\Service\LateDiscountPostpaymentOriginalInvoiceQuoteReader as Reader;
    final class QuoteRouteDb extends PDO {public bool $active=true;public function __construct(){}public function inTransaction():bool{return $this->active;}}
    $n=0;$ok=static function(bool $c,string $m)use(&$n):void{if(!$c)throw new RuntimeException('UC090 family route '.$m);++$n;};
    $deny=static function(Closure $job,string $m)use($ok):void{try{$job();}catch(DomainException|LogicException $e){$ok(true,$m);return;}throw new RuntimeException('Expected deny '.$m);};
    $db=new QuoteRouteDb();$reader=new Reader();$intake=['status'=>'PENDING_COMMERCIAL_REVIEW','id_insc'=>71,'source_fingerprint'=>str_repeat('a',64),
        'snapshot'=>['funds'=>[['uuid_factura'=>'11111111-1111-4111-8111-111111111111','invoice_line_id'=>1],['uuid_factura'=>'22222222-2222-4222-8222-222222222222','invoice_line_id'=>2]]]];
    $quote=['status'=>'ORIGINAL_PRICE_FROZEN_ONLY','id_insc'=>71,'before_net_cents'=>10000,'after_net_cents'=>null,'line_ref'=>'UC090.FAMILY.PREVIEW',
        'invoice_uuid'=>null,'fiscal_effect_authorized'=>false,'financial_effect_authorized'=>false];
    Journal::$quote=$quote;
    putenv('SIF_ENV=development');putenv('SIF_UC090_FAMILY_SCOPE_DEV_ENABLED=0');
    $deny(fn()=>$reader->inspect($db,$intake),'flag off preserves original multi-invoice guard');
    $ok(Journal::$calls===0,'flag off does not depend on family tables');
    putenv('SIF_UC090_FAMILY_SCOPE_DEV_ENABLED=1');
    $ok($reader->inspect($db,$intake)===$quote,'existing commercial price consumers receive sealed family quote');
    $ok(Journal::$calls===1,'one fresh sealed source check');
    Journal::$fail=true;$deny(fn()=>$reader->inspect($db,$intake),'changed family may not fall back to a partial invoice');Journal::$fail=false;
    Journal::$quote=null;$deny(fn()=>$reader->inspect($db,$intake),'missing capture retains conservative original guard');
    Journal::$quote=$quote;putenv('SIF_ENV=production');$before=Journal::$calls;
    $deny(fn()=>$reader->inspect($db,$intake),'not enabled in production');$ok(Journal::$calls===$before,'production no family table read');
    putenv('SIF_ENV=development');$db->active=false;
    $deny(fn()=>$reader->inspect($db,$intake),'cannot use untransactional family quote');$db->active=true;
    $bad=$intake;$bad['id_insc']='71';$deny(fn()=>$reader->inspect($db,$bad),'intake type not bypassed by family path');
    $bad=$intake;$bad['source_fingerprint']='invalid';$deny(fn()=>$reader->inspect($db,$bad),'intake fingerprint mandatory');
    $bad=$intake;$bad['snapshot']['funds']=[];$deny(fn()=>$reader->inspect($db,$bad),'anchor lots required');
    echo "$n PASS / 0 FAIL\n";
}
