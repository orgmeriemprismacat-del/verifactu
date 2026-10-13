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

$builder = new LegacyCourseInvoicePayloadBuilder();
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

$mapper = new FiscalMapper();
sameCourseMoney('50.01',privateCourseMethod($mapper,'money','50.01','test'),'AEAT exact amount');
sameCourseMoney('999999999999.99',privateCourseMethod($mapper,'money','999999999999.99','test'),'AEAT maximum');
foreach (['50.001','1e2','1.999'] as $bad) {
    rejectedCourseMoney(fn()=>privateCourseMethod($mapper,'money',$bad,'test'),'AEAT '.$bad);
}
rejectedCourseMoney(fn()=>privateCourseMethod($mapper,'money',50.01,'test'),'AEAT float');
echo "CURS/JORNADA exact money and routing: {$checks} assertions PASS (no DB)\n";
