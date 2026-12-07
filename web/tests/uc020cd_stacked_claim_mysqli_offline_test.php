<?php
declare(strict_types=1);

// REAL CourseRegistrationPromotionGuard + REAL CoursePromotionSequentialQuote.
// Synthetic mysqli only. php -n is required (no ext/mysqli).
// Does not connect, reserve IDPAG, update WEB, issue invoices or send mail.
if (extension_loaded('mysqli')) {
    fwrite(STDERR, "Use php -n to disable mysqli for the fake DB.\n");
    exit(2);
}
class mysqli
{
    public array $sql = [];
    public array $writes = [];
    public array $coupon = [
        42,'AUTUMN10',null,'TOTS','TOTS',10,0,
        '2026-10-01 00:00:00','2026-11-01 23:59:59',
        0,'0.00','0.00',1,1,
    ];
    public bool $duplicate = false;
    public bool $baseChanged = false;
    public string $isolation = 'REPEATABLE-READ';
    public function prepare(string $sql): mysqli_stmt|false
    {
        $this->sql[] = $sql;
        if (str_contains($sql,'information_schema.TABLES')) {
            return new mysqli_stmt($this,$sql,[
                ['inscripcions','InnoDB'],['promocions','InnoDB'],
                ['course_enrollment_pricing_snapshot','InnoDB'],
                ['preu','InnoDB'],['trobades','InnoDB'],
            ]);
        }
        if (str_contains($sql,'@@session.transaction_isolation')) {
            return new mysqli_stmt($this,$sql,[[$this->isolation]]);
        }
        if (str_contains($sql,'FROM promocions WHERE CODI_DESCOMPTE = ?')) {
            return new mysqli_stmt($this,$sql,
                $this->duplicate ? [$this->coupon,$this->coupon] : [$this->coupon]
            );
        }
        if (str_contains($sql,'FROM preu WHERE ID = ? FOR SHARE')) {
            return new mysqli_stmt($this,$sql,[[
                $this->baseChanged ? '101.00' : '100.00',
                '2026-10-01 00:00:00','2026-11-01 23:59:59',1
            ]]);
        }
        if (str_contains($sql,'UPDATE promocions SET USED = 1')) {
            return new mysqli_stmt($this,$sql,[]);
        }
        throw new LogicException('Unexpected SQL in synthetic test: ' . $sql);
    }
}
class mysqli_stmt
{
    public int $num_rows;
    public int $affected_rows=0;
    private int $index=0;
    private array $resultRefs=[];
    private array $parameters=[];
    public function __construct(private mysqli $db,private string $sql,private array $rows)
    {
        $this->num_rows=count($rows);
    }
    public function bind_param(string $types,mixed &...$values): bool
    {
        if (strlen($types)!==count($values)) {
            throw new LogicException('Wrong bind type count');
        }
        $this->parameters=[$types,...$values];
        return true;
    }
    public function execute(): bool
    {
        if (str_contains($this->sql,'UPDATE promocions SET USED = 1')) {
            $this->affected_rows=1;
            $this->db->writes[]=$this->parameters;
            $this->db->coupon[6]=1;
        }
        return true;
    }
    public function store_result(): bool { return true; }
    public function bind_result(mixed &...$vars): bool
    {
        foreach ($vars as $i=>&$value) $this->resultRefs[$i] =& $value;
        return true;
    }
    public function fetch(): bool
    {
        if (!array_key_exists($this->index,$this->rows)) return false;
        foreach ($this->rows[$this->index++] as $i=>$v) $this->resultRefs[$i]=$v;
        return true;
    }
    public function close(): bool { return true; }
}

require_once dirname(__DIR__).'/app/inc/CourseRegistrationPromotionGuard.php';
$count=0;
$check=static function(bool $pass,string $reason)use(&$count):void {
    if (!$pass) throw new LogicException('FAIL '.$reason);
    ++$count;
};
$reject=static function(callable $call,string $error)use(&$count):void {
    try { $call(); }
    catch (RuntimeException $ex) {
        if ($ex instanceof LogicException || $ex->getMessage()!==$error) {
            throw new LogicException('Unexpected refusal for '.$error.': '.$ex->getMessage(),0,$ex);
        }
        ++$count;
        return;
    }
    throw new LogicException('Accepted forbidden '.$error);
};
$new=static function(mysqli $db) {
    return CourseRegistrationPromotionGuard::validateStackedUnique(
        $db,'AUTUMN10|99|0','',10000,8000,'ABC','30','OCT','12345678Z',20
    );
};
$bind=static function(array $p) : array {
    $p['base_price_id']=4;
    $p['base_price_cents']=10000;
    $p['base_price_proof']=CourseRegistrationPriceGuard::baseTariffProof(
        4,'100.00','2026-10-01 00:00:00','2026-11-01 23:59:59'
    );
    return $p;
};

// The legacy WEB selector allows TYPE15 when no documentary benefit is
// selected; PriceGuard owns that entitlement check before this calculation.
// With a verified TYPE15 net, approved ACUM=1 still quotes on the first net.
$db = new mysqli();
$type15 = CourseRegistrationPromotionGuard::validateStackedUnique(
    $db,'AUTUMN10|99|0','',10000,8000,'ABC','30','OCT','12345678Z',15
);
$check($type15['net_cents'] === 7200 && $type15['acum'] === 1
    && $type15['stacked_quote']['promotion_reduction_cents'] === 800,
    'legacy eligible TYPE15 participates in approved ACUM1 sequential pricing');
$check($db->writes === [] && count($db->sql) > 0,
    'TYPE15 quote only reads the code; real claim remains separate and atomic');

$db=new mysqli();
$p=$bind($new($db));
$check($p['net_cents']===7200 && $p['temporal_net_cents']===8000,
    'coupon 10 percent applied after temporal 80, not original 100');
$check($p['stacked_quote']['promotion_reduction_cents']===800
    && $p['stacked_quote']['existing_reduction_cents']===2000
    && $p['stacked_quote']['total_reduction_cents']===2800,
    'two independent reductions add to 28');
$check($p['stacked_quote']['quote_fingerprint']!==''
    && strlen($p['row_fingerprint'])===64,
    'independently retained row and quote fingerprints');
$check(str_contains($p['observation_note'],'8.00'),
    'note displays actual second reduction');
$check(!isset($p['coupon_rule']),'raw coupon rule is not sent forward');
CourseRegistrationPromotionGuard::claimUnique($db,$p);
$check(count($db->writes)===1
    && $db->writes[0][0]==='isi'
    && $db->writes[0][3]===1,
    'one conditional atomic UPDATE scoped to ACUM1');
$check($db->coupon[6]===1,'fake one-use coupon consumed exactly once');
$reject(static fn()=>CourseRegistrationPromotionGuard::claimUnique($db,$p),
    'COURSE_PROMOTION_ALREADY_CLAIMED');

$db=new mysqli();
$p=$bind($new($db));
$db->coupon[5]=11;
$reject(static fn()=>CourseRegistrationPromotionGuard::claimUnique($db,$p),
    'COURSE_PROMOTION_CHANGED_RECONFIRM');
$check($db->writes===[],'edited coupon did not mutate USED');

$db=new mysqli();
$p=$bind($new($db));
$db->coupon[12]=0;
$reject(static fn()=>CourseRegistrationPromotionGuard::claimUnique($db,$p),
    'COURSE_PROMOTION_CHANGED_RECONFIRM');
$check($db->writes===[],'changed ACUM did not mutate USED');

$db=new mysqli();
$p=$bind($new($db));
$db->baseChanged=true;
$reject(static fn()=>CourseRegistrationPromotionGuard::claimUnique($db,$p),
    'COURSE_BASE_PRICE_CHANGED_RECONFIRM');
$check($db->writes===[],'changed base tariff did not mutate USED');

$db=new mysqli();
$db->coupon[12]=0;
$reject(static fn()=>$new($db),'COURSE_STACKED_REQUIRES_ACUM_1');
$db=new mysqli();
$db->duplicate=true;
$reject(static fn()=>$new($db),'COURSE_UNIQUE_PROMOTION_NOT_UNIQUE');
$db=new mysqli();
$db->isolation='READ-COMMITTED';
$reject(static fn()=>$new($db),'COURSE_PROMOTION_REQUIRES_REPEATABLE_READ');

$db=new mysqli();
$db->coupon[9]=1;
$db->coupon[10]='5.00';
$p=$new($db);
$check($p['net_cents']===7500 && $p['stacked_quote']['promotion_reduction_cents']===500,
    'absolute 5-euro coupon acts on existing 80');
$db=new mysqli();
$db->coupon[9]=2;
$db->coupon[11]='50.00';
$p=$new($db);
$check($p['net_cents']===5000 && $p['stacked_quote']['promotion_reduction_cents']===3000,
    'FIXED mode means final 50, not subtracting 50 twice');
$db=new mysqli();
$db->coupon[9]=2;
$db->coupon[11]='90.00';
$reject(static fn()=>$new($db),'COURSE_PROMOTION_NET_NOT_PAYABLE');
$db=new mysqli();
$reject(static fn()=>CourseRegistrationPromotionGuard::validateStackedUnique(
    $db,'AUTUMN10','TROBADES|7',10000,8000,'ABC','30','OCT','12345678Z',20
),'COURSE_STACKED_COMBINATION_NOT_APPROVED');
echo "UC020cdStackedClaimMysqliOffline: {$count} PASS (fake MySQL, no writes)\n";
