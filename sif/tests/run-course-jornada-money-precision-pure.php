<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Aeat\FiscalMapper;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ConfirmedReceiptInvoiceRoutingPolicy;
use Prisma\Sif\Service\CourseInstallmentDiscountComponentsAllocator;
use Prisma\Sif\Service\CoursePaymentCommercialStager;
use Prisma\Sif\Service\LegacyCourseInvoicePayloadBuilder;
use Prisma\Sif\Service\RedsysCoursePaymentIntentService;

$checks = 0;
function sameCourseMoney(mixed $expected, mixed $actual, string $label): void {
    global $checks;
    if ($expected !== $actual) {
        throw new RuntimeException($label . ': expected ' . var_export($expected, true)
            . ', got ' . var_export($actual, true));
    }
    ++$checks;
}
function rejectedCourseMoney(callable $fn, string $label): void {
    global $checks;
    try { $fn(); } catch (SifException $expected) { ++$checks; return; }
    throw new RuntimeException($label . ': invalid precision was accepted');
}
function privateCourseMethod(object $subject, string $name, mixed ...$args): mixed {
    return (new ReflectionMethod($subject, $name))->invoke($subject, ...$args);
}

$invoice = '11111111-1111-4111-8111-111111111111';
$policy = new ConfirmedReceiptInvoiceRoutingPolicy();
$coverage = static fn(string $total, string $paid): array => [[
    'uuid_factura'=>$invoice, 'issue_order'=>1,
    'covered_amount'=>$total, 'allocated_before'=>$paid,
]];

// A JORNADA represented by one legacy enrollment follows this same CURS
// fiscal routing policy; the public /jornades registration is NOT asserted.
$full = $policy->plan('50.00', '0.00', '50.00', [], 77, 'REDSYS|FULL');
sameCourseMoney('50.00', $full['new_invoice_amount'], 'full receipt invoice');
sameCourseMoney('0.00', $full['pending_payment_after'], 'full balance');

$first = $policy->plan('50.00', '0.00', '20.00', [], 77, 'REDSYS|FIRST');
$second = $policy->plan('50.00', '20.00', '30.00', $coverage('20.00','20.00'), 77, 'REDSYS|SECOND');
sameCourseMoney('20.00', $first['new_invoice_amount'], 'first installment');
sameCourseMoney('30.00', $second['new_invoice_amount'], 'second installment');
sameCourseMoney('0.00', $second['pending_payment_after'], 'second installment final balance');
sameCourseMoney(false, $first['invoice_idempotency_key'] === $second['invoice_idempotency_key'], 'distinct receipts');

$prior = $policy->plan('100.00', '0.00', '20.00', $coverage('100.00','0.00'), 77, 'REDSYS|PREINVOICE');
sameCourseMoney(null, $prior['new_invoice_amount'], 'preissued invoice not issued again');
sameCourseMoney('20.00', $prior['invoice_allocations'][0]['amount'], 'preissued invoice collection');

$mixed = $policy->plan('100.00', '20.00', '50.00', $coverage('50.00','20.00'), 77, 'REDSYS|MIXED');
sameCourseMoney([['uuid_factura'=>$invoice, 'amount'=>'30.00']], $mixed['invoice_allocations'], 'mixed old coverage');
sameCourseMoney('20.00', $mixed['new_invoice_amount'], 'mixed new coverage');
sameCourseMoney('30.00', $mixed['pending_payment_after'], 'mixed remaining debt');
sameCourseMoney($mixed, $policy->plan('100.00', '20.00', '50.00', $coverage('50.00','20.00'), 77, 'REDSYS|MIXED'), 'deterministic receipt key');
$oneCent = $policy->plan('0.03', '0.01', '0.02', $coverage('0.02','0.01'), 77, 'REDSYS|CENT');
sameCourseMoney('0.01', $oneCent['invoice_allocations'][0]['amount'], 'one cent to previous invoice');
sameCourseMoney('0.01', $oneCent['new_invoice_amount'], 'one cent new fiscal coverage');
rejectedCourseMoney(fn()=> $policy->plan('100.00','20.00','50.001',$coverage('50.00','20.00'),77,'BAD'), 'fractional cent');
rejectedCourseMoney(fn()=> $policy->plan('100.00','20.00','80.01',$coverage('50.00','20.00'),77,'OVER'), 'overcollection');

$stager = new CoursePaymentCommercialStager(new UuidGenerator());
sameCourseMoney('12.34', privateCourseMethod($stager,'money','12.34','test'), 'commercial canonical amount');
sameCourseMoney(1234, privateCourseMethod($stager,'moneyToCents','12.34'), 'commercial cents');
sameCourseMoney(true, privateCourseMethod($stager,'moneyEquals','12.3','12.30'), 'replay equivalent decimal');
sameCourseMoney(false, privateCourseMethod($stager,'moneyEquals','12.300','12.30'), 'replay rejects subcent');
foreach (['1.001','1e2','2.345'] as $bad) {
    rejectedCourseMoney(fn()=>privateCourseMethod($stager,'money',$bad,'test'), 'commercial '.$bad);
}
rejectedCourseMoney(fn()=>privateCourseMethod($stager,'money',1.23,'test'), 'commercial float');

$intent = (new ReflectionClass(RedsysCoursePaymentIntentService::class))->newInstanceWithoutConstructor();
sameCourseMoney(true,privateCourseMethod($intent,'amountEquals','50.00','50'), 'intent matches exact amount');
sameCourseMoney(false,privateCourseMethod($intent,'amountEquals','50.001','50.00'), 'intent rejects subcent');
sameCourseMoney(false,privateCourseMethod($intent,'amountEquals',50.0,'50.00'), 'intent rejects float');

$snapshotRepository = (new ReflectionClass(\Prisma\Sif\Repository\LegacyCourseSnapshotRepository::class))
    ->newInstanceWithoutConstructor();
sameCourseMoney('0.01', privateCourseMethod($snapshotRepository, 'money', '0.01'), 'legacy snapshot minimum cent');
sameCourseMoney('50.01', privateCourseMethod($snapshotRepository, 'money', '50.01'), 'legacy snapshot exact amount');
foreach (['50.001', '5e1', '-0.01', '0.00'] as $bad) {
    rejectedCourseMoney(fn() => privateCourseMethod($snapshotRepository, 'money', $bad), 'legacy snapshot rejects ' . $bad);
}
rejectedCourseMoney(fn() => privateCourseMethod($snapshotRepository, 'money', 50.01), 'legacy snapshot rejects float');
rejectedCourseMoney(fn() => privateCourseMethod($intent, 'cents', 50.01, 'intent'), 'course intent rejects float');
rejectedCourseMoney(fn() => privateCourseMethod($intent, 'cents', '50.001', 'intent'), 'course intent rejects subcent');

// Regression against main: WEB promotional snapshot is frozen before SIF
// issues. Precision fixes must preserve its opt-in loading and fail closed.
final class CoursePromotionSnapshotSpyPdo extends PDO {
    public function __construct(private bool $tampered = false) {}
    public function prepare(string $query, array $options = []): PDOStatement|false {
        if (str_contains($query, 'FROM inscripcions')) {
            return new CoursePromotionSnapshotSpyStatement([
                'ID'=>410, 'ANY'=>2026, 'MES'=>'10', 'CURS'=>'CURS',
                'A_PAGAR'=>'90.00', 'IDPAG'=>700,
            ]);
        }
        if (str_contains($query, 'FROM curs')) {
            return new CoursePromotionSnapshotSpyStatement([
                'NOM_CURS'=>'Formació promocional', 'HORES'=>'20',
            ]);
        }
        if (str_contains($query, 'FROM course_enrollment_pricing_snapshot')) {
            return new CoursePromotionSnapshotSpyStatement([
                'IDPAG'=>700, 'BASE_AMOUNT'=>'100.00',
                'DISCOUNT_AMOUNT'=>'10.00',
                'NET_AMOUNT'=>$this->tampered ? '89.99' : '90.00',
                'DISCOUNT_KIND'=>'UNIQUE', 'DISCOUNT_CODE'=>'PROMO10',
                'DISCOUNT_MODE'=>'AMOUNT', 'DISCOUNT_PCT'=>null,
                'PROMOTION_REF_ID'=>null,
            ]);
        }
        throw new RuntimeException('Unexpected course promotional snapshot SQL');
    }
}
final class CoursePromotionSnapshotSpyStatement extends PDOStatement {
    public function __construct(private array $row) {}
    public function execute(?array $params = null): bool { return true; }
    public function fetch(
        int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed { return $this->row; }
}
$oldPromoFlag = getenv('SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED');
try {
    putenv('SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED=1');
    $promotional = (new \Prisma\Sif\Repository\LegacyCourseSnapshotRepository())
        ->loadByIdpag(new CoursePromotionSnapshotSpyPdo(), 700, '50.00');
    sameCourseMoney('50.00', $promotional['payment']['amount'], 'receipt remains separate from frozen price');
    sameCourseMoney('100.00', $promotional['discount']['base'], 'main frozen promotional gross preserved');
    sameCourseMoney('10.00', $promotional['discount']['amount'], 'main frozen promotional discount preserved');
    sameCourseMoney('CODI_PROMO', $promotional['discount']['origin'], 'main approved promotion origin');
    rejectedCourseMoney(
        fn()=>(new \Prisma\Sif\Repository\LegacyCourseSnapshotRepository())
            ->loadByIdpag(new CoursePromotionSnapshotSpyPdo(true), 700, '50.00'),
        'tampered WEB promotional net must not pass into SIF'
    );
} finally {
    $oldPromoFlag === false ? putenv('SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED')
        : putenv('SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED=' . $oldPromoFlag);
}

$builder = new LegacyCourseInvoicePayloadBuilder();
sameCourseMoney('Curs Formació', privateCourseMethod($builder, 'concept', 'CURS', 'Formació'), 'legacy CURS concept');
sameCourseMoney('Jornada de prova', privateCourseMethod($builder, 'concept', 'JOR2026', 'Jornada de prova'), 'legacy alphanumeric JORNADA concept');

$line = privateCourseMethod($builder,'lineAmounts',[
    'discount'=>['base'=>'50.01','amount'=>'0.01']
], [], '50.00');
sameCourseMoney('50.01',$line['import_base'], 'invoice gross preserved');
sameCourseMoney('0.01',$line['discount_amount'], 'invoice discount preserved');
$lineFromBase = privateCourseMethod($builder,'lineAmounts',[
    'discount'=>['base'=>'50.01']
], [], '50.00');
sameCourseMoney('0.01',$lineFromBase['discount_amount'],'discount derived without float');
rejectedCourseMoney(fn()=>privateCourseMethod($builder,'lineAmounts',[
    'discount'=>['base'=>'50.00','amount'=>'0.01']
], [], '50.00'), 'mismatch one cent must fail');
rejectedCourseMoney(fn()=>privateCourseMethod($builder,'lineAmounts',[
    'discount'=>['base'=>'50.001','amount'=>'0.001']
], [], '50.00'), 'discount with third decimal must fail');

$split = (new CourseInstallmentDiscountComponentsAllocator())->allocate([
    ['origin'=>'PROMOCIO','text'=>'Promoció', 'amount'=>'7.00'],
    ['origin'=>'AFILIACIO','text'=>'Afiliació', 'amount'=>'3.00'],
], '100.00', '0.00', '50.00', '5.00', '10.00');
sameCourseMoney(2,count($split),'separate approved discounts');
sameCourseMoney('3.50',$split[0]['amount'],'first discount slice');
sameCourseMoney('1.50',$split[1]['amount'],'second discount slice');
sameCourseMoney('PROMOCIO',$split[0]['origin'],'discount origin preserved');
sameCourseMoney('AFILIACIO',$split[1]['origin'],'second origin preserved');

// Source-level revocation is a hard stop BEFORE any new Redsys intent.
// A blocked original IDPAG does not itself invalidate an already-confirmed receipt.
final class CourseRevocationStubDb extends PDO {
    public function __construct(private bool $blocked, private bool $broken = false) {}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false {
        if ($query!=='SELECT DATABASE()') throw new RuntimeException('Unexpected identity query');
        return new CourseRevocationStubStatement(false,false,true);
    }
    public function prepare(string $query, array $options = []): PDOStatement|false {
        if (str_contains($query,'FROM usoc_lifecycle_execution')) return new CourseRevocationStubStatement(false,true);
        if ($this->broken) throw new RuntimeException('Missing payment_link_source_block');
        if (!str_contains($query, 'FROM payment_link_source_block')) {
            throw new RuntimeException('Unexpected revocation SQL');
        }
        return new CourseRevocationStubStatement($this->blocked);
    }
}
final class CourseRevocationStubStatement extends PDOStatement {
    public function __construct(private bool $blocked,private bool $usoc=false,private bool $database=false) {}
    public function errorCode():?string{return '00000';}
    public function execute(?array $params = null): bool {
        sameCourseMoney([$this->usoc?410:'410', 700], $params, 'original enrollment and IDPAG in revocation query');
        return true;
    }
    public function fetchColumn(int $column = 0): mixed { return $this->database?'factures':($this->blocked ? 1 : false); }
}
$oldFlag = getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED');
try {
    putenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED=1');
    $blockGuard = new \Prisma\Sif\Service\PaymentLinkSourceBlockGuard();
    rejectedCourseMoney(
        fn()=> $blockGuard->assertCourseLinkUsable(new CourseRevocationStubDb(true),410,700),
        'revoked original course checkout'
    );
    $blockGuard->assertCourseLinkUsable(new CourseRevocationStubDb(false),410,700);
    ++$checks;
    try {
        $blockGuard->assertCourseLinkUsable(new CourseRevocationStubDb(false, true),410,700);
        throw new RuntimeException('Revocation query failure was ignored');
    } catch (RuntimeException $expected) {
        if ($expected->getMessage() !== 'Missing payment_link_source_block') throw $expected;
        ++$checks;
    }
} finally {
    $oldFlag === false ? putenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED')
        : putenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED=' . $oldFlag);
}

// Cumulative discounts must conserve EACH commercial origin across all
// installments, even when an intermediate one-cent receipt gets no discount.
$discountAllocator = new \Prisma\Sif\Service\CourseInstallmentDiscountAllocator();
$components = new CourseInstallmentDiscountComponentsAllocator();
$smallComponents = [
    ['origin'=>'AFILIACIO', 'text'=>'Descompte afiliació', 'amount'=>'0.01'],
    ['origin'=>'CODI_PROMO', 'text'=>'Codi promocional', 'amount'=>'0.01'],
];
$invoiceDiscounts = [];
$parts = [];
foreach ([
    ['0.00', '0.01'],
    ['0.01', '0.01'],
    ['0.02', '0.01'],
] as [$before, $receipt]) {
    $slice = $discountAllocator->allocate('0.05','0.02','0.03',$before,$receipt);
    $invoiceDiscounts[] = $slice['discount_amount'];
    $parts[] = $components->allocate(
        $smallComponents,'0.03',$before,$receipt,$slice['discount_amount'],'0.02'
    );
}
sameCourseMoney(['0.01','0.00','0.01'],$invoiceDiscounts,'zero-discount middle receipt is legitimate');
sameCourseMoney(1,count($parts[0]),'first cent assigns first discount only');
sameCourseMoney('AFILIACIO',$parts[0][0]['origin'],'first component source');
sameCourseMoney([],$parts[1],'no component rows on zero-discount installment');
sameCourseMoney(1,count($parts[2]),'last cent assigns remaining discount');
sameCourseMoney('CODI_PROMO',$parts[2][0]['origin'],'second component source');
sameCourseMoney('0.01',$parts[2][0]['amount'],'second component capped');
sameCourseMoney(
    $parts[2],
    $components->allocate($smallComponents,'0.03','0.02','0.01','0.01','0.02'),
    'component replay is deterministic'
);
rejectedCourseMoney(
    fn()=>$components->allocate($smallComponents,'0.03','0.01','0.01','0.01','0.02'),
    'incorrect middle invoice discount must fail closed'
);

// Three independently approved origins: no intermediate or final receipt
// can overallocate any component, even with cumulative rounding boundaries.
$threeComponents = [
    ['origin'=>'A','text'=>'Descompte A','amount'=>'0.01'],
    ['origin'=>'B','text'=>'Descompte B','amount'=>'0.01'],
    ['origin'=>'C','text'=>'Descompte C','amount'=>'0.02'],
];
$seen = ['A'=>0,'B'=>0,'C'=>0];
for ($n = 0; $n < 5; ++$n) {
    $before = '0.0' . $n;
    $overall = $discountAllocator->allocate('0.09','0.04','0.05',$before,'0.01');
    $slices = $components->allocate(
        $threeComponents,'0.05',$before,'0.01',$overall['discount_amount'],'0.04'
    );
    $sumNow = 0;
    foreach ($slices as $part) {
        $c = (int) privateCourseMethod($intent,'cents',$part['amount'],'component');
        $seen[$part['origin']] += $c;
        $sumNow += $c;
    }
    sameCourseMoney(
        (int) privateCourseMethod($intent,'cents',$overall['discount_amount'],'overall'),
        $sumNow,
        'three-component current receipt conservation ' . $n
    );
    foreach ([ 'A'=>1,'B'=>1,'C'=>2 ] as $origin=>$cap) {
        sameCourseMoney(true, $seen[$origin] <= $cap, 'component cap ' . $origin . ' at ' . $n);
    }
}
sameCourseMoney(['A'=>1,'B'=>1,'C'=>2],$seen,'all three approved components consumed exactly');

// Exercise the complete legacy fiscal line splitter for those three
// receipts, not only the pure distribution calculator.
$smallSnapshot = [
    'inscription'=>[
        'ID'=>990,'IDPAG'=>991,'ANY'=>2026,'MES'=>'10','CURS'=>'JOR2026',
        'NOM'=>'Alumna','COGNOMS'=>'Jornada','DNI'=>'00000000T',
        'A_PAGAR'=>'0.03','FRACCIONAT'=>1,
    ],
    'course'=>['NOM_CURS'=>'Jornada de prova','DATAI'=>'2026-10-14'],
    'discount'=>[
        'origin'=>'CONTRACT_SNAPSHOT', 'amount'=>'0.02','base'=>'0.05',
        'components'=>$smallComponents,
    ],
    'payment'=>['amount'=>'0.01','contract_total'=>'0.03','paid_before'=>'0.00','idpag'=>991],
];
$smallBuilder = new LegacyCourseInvoicePayloadBuilder();
$firstSmall = $smallBuilder->build($smallSnapshot);
sameCourseMoney(2,count($firstSmall['lines']),'first cent builds a product and one discount');
sameCourseMoney('0.01',$firstSmall['totals']['total'],'first cent fiscal net');
$smallSnapshot['payment']['paid_before'] = '0.01';
$middleSmall = $smallBuilder->build($smallSnapshot);
sameCourseMoney(1,count($middleSmall['lines']),'zero-discount receipt has one product line');
sameCourseMoney('0.00',$middleSmall['totals']['discount'],'no duplicated discount in middle');
$smallSnapshot['payment']['paid_before'] = '0.02';
$lastSmall = $smallBuilder->build($smallSnapshot);
sameCourseMoney(2,count($lastSmall['lines']),'last cent builds last discount');
sameCourseMoney('CODI_PROMO',$lastSmall['lines'][1]['discount_origin'],'last origin preserved');
sameCourseMoney('0.02',$lastSmall['totals']['import_base'],'last cent gross amount');
sameCourseMoney('0.01',$lastSmall['totals']['discount'],'last cent discount');

$mapper = new FiscalMapper();
sameCourseMoney('50.01',privateCourseMethod($mapper,'money','50.01','test'),'AEAT exact amount');
sameCourseMoney('999999999999.99',privateCourseMethod($mapper,'money','999999999999.99','test'),'AEAT maximum');
foreach (['50.001','1e2','1.999'] as $bad) {
    rejectedCourseMoney(fn()=>privateCourseMethod($mapper,'money',$bad,'test'),'AEAT '.$bad);
}
rejectedCourseMoney(fn()=>privateCourseMethod($mapper,'money',50.01,'test'),'AEAT float');
echo "CURS/JORNADA exact money and routing: {$checks} assertions PASS (no DB)\n";
