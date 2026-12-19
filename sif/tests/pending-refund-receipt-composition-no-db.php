<?php
declare(strict_types=1);

// Isolated FAC044 composition contract. #2179/#2182 own verification;
// these explicit doubles do not certify receipt ownership or availability.
namespace Prisma\Sif\Service {
    final class CourseTermsFundEvidence {
        public static array $calls=[];
        public static array $result=['web_cents'=>5000,'protected_cents'=>0,'verified_lots'=>['lot'=>false],
            'verified_destination_enrollment_id'=>null];
        public static bool $loseTransaction=false;
        public static function commercialEvidence(\PDO $web,array $providers):\Closure {
            self::$calls[]=[$web,$providers];
            return static function(\PDO $db,int $id,array $roots,?int $destination) use($web):array {
                if ($id!==123||$roots!==['lot'=>['remaining_cents'=>5000]]||$destination!==null)
                    throw new \LogicException('Scope changed');
                if (self::$loseTransaction) $web->active=false;
                return self::$result;
            };
        }
    }
}
namespace {
    use Prisma\Sif\Service\PendingRefundCases as Cases;
    use Prisma\Sif\Service\CourseTermsFundEvidence as Terms;
    require dirname(__DIR__).'/src/Service/PendingRefundCases.php';
    final class ReceiptCompositionPdo extends PDO {
        public bool $active=true;
        public int $mode=PDO::ERRMODE_EXCEPTION;
        public function __construct() {}
        public function inTransaction():bool { return $this->active; }
        public function getAttribute(int $attribute):mixed { return $this->mode; }
    }
    function receiptCheck(bool $ok):void { if (!$ok) throw new LogicException('Unexpected FAC044 composition'); }
    function receiptReject(callable $fn):void {
        try { $fn(); } catch (LogicException|DomainException) { return; }
        throw new RuntimeException('Unsafe composition accepted');
    }
    $previous=getenv('SIF_ENV');
    putenv('SIF_ENV=development');
    try {
        $sif=new ReceiptCompositionPdo();$web=new ReceiptCompositionPdo();$other=new ReceiptCompositionPdo();
        $cases=new Cases($sif);$protection=static fn()=>[];$approval=static fn()=>false;
        $roots=['lot'=>['remaining_cents'=>5000]];
        $make=fn()=>$cases->receiptCommercialEvidence($web,$protection,$approval);
        $count=0;
        $evidence=$make();receiptCheck(Terms::$calls===[]);++$count;
        // An unverified owner remains false. No synthetic consent or zeroing.
        receiptCheck($evidence($sif,123,$roots)===Terms::$result);++$count;
        receiptCheck(Terms::$calls===[[$web,['protection'=>$protection,
            'ownership_receipt_only'=>true,'ownership_receipt_approval'=>$approval]]]);++$count;
        Terms::$result['verified_lots']['lot']=true;
        receiptCheck($evidence($sif,123,$roots)===Terms::$result);++$count;
        $calls=count(Terms::$calls);
        foreach ([
            fn()=>$evidence($other,123,$roots),fn()=>$evidence($sif,123,$roots,456),
            fn()=>$evidence($sif,0,$roots),fn()=>$cases->receiptCommercialEvidence($sif,$protection,$approval),
        ] as $invalid) { receiptReject($invalid);++$count; }
        receiptCheck(count(Terms::$calls)===$calls);
        $web->active=false;
        receiptReject($make);receiptReject(fn()=>$evidence($sif,123,$roots));$count+=2;
        $web->active=true;$sif->active=false;
        receiptReject($make);receiptReject(fn()=>$evidence($sif,123,$roots));$count+=2;
        $sif->active=true;$web->mode=PDO::ERRMODE_SILENT;
        receiptReject($make);++$count;$web->mode=PDO::ERRMODE_EXCEPTION;
        putenv('SIF_ENV=production');receiptReject($make);++$count;putenv('SIF_ENV=development');
        Terms::$loseTransaction=true;
        receiptReject(fn()=>$evidence($sif,123,$roots));++$count;
        echo "PASS FAC044 receipt-only evidence composition: $count scenarios\n";
    } finally { putenv($previous===false?'SIF_ENV':'SIF_ENV='.$previous); }
}
