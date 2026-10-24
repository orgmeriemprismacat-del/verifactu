<?php

declare(strict_types=1);
require_once dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\RedsysUsocInvoiceService;
use Prisma\Sif\Exception\SifException;

$service = (new ReflectionClass(RedsysUsocInvoiceService::class))->newInstanceWithoutConstructor();
$positive = new ReflectionMethod(RedsysUsocInvoiceService::class, 'positiveMoney');
$entity = new ReflectionMethod(RedsysUsocInvoiceService::class, 'usocAmount');
$notification = new ReflectionMethod(RedsysUsocInvoiceService::class, 'amount');
$intent = new ReflectionMethod(RedsysUsocInvoiceService::class, 'assertMatchingIntentMoney');
$passes = 0;
$equal = static function ($expected, $actual, string $label) use (&$passes): void {
    if ($expected !== $actual) throw new RuntimeException($label . ': expected ' . var_export($expected,true) . ' actual '.var_export($actual,true));
    $passes++;
};
$reject = static function (callable $fn, int $code, string $label) use (&$passes): void {
    try { $fn(); }
    catch (SifException $e) {
        if ($e->getCode() !== $code) throw new RuntimeException($label . ': wrong error code '.$e->getCode());
        $passes++;
        return;
    }
    throw new RuntimeException($label . ': invalid amount was accepted');
};
$equal('USOC_ALUMNE', $service->sourceType(), 'handler routing');
$equal('10.00',$positive->invoke($service,'10', 'Invalid student'),'normalizes student decimal');
$equal('70.00',$entity->invoke($service,'70.00'),'normalizes entity share');
$equal('10.00',$notification->invoke($service,['IMPORT'=>'10.0']),'normalizes bank notification');
$intent->invoke($service, '10.00', '10.0', 'eur');$passes++;
$intent->invoke($service, '9999999999.98', '9999999999.98', ' EUR ');$passes++;
foreach (['10.004','10e0',10.0,'9.995','0.00','-10.00','1,00','',null] as $bad) {
    $reject(static fn()=>$positive->invoke($service,$bad,'Invalid student'),422,'bad student');
    $reject(static fn()=>$entity->invoke($service,$bad),422,'bad entity');
    $reject(static fn()=>$notification->invoke($service,['IMPORT'=>$bad]),422,'bad bank amount');
}
foreach (['10.004','10e0',10.0,'9.995','10.01','0.00','-10.00','1,00','',null] as $bad) {
    $reject(static fn()=>$intent->invoke($service,$bad,'10.00','EUR'),409,'invalid invoice total');
    $reject(static fn()=>$intent->invoke($service,'10.00',$bad,'EUR'),409,'invalid Redsys expected amount');
}
$reject(static fn()=>$intent->invoke($service,'9999999999.98','9999999999.99','EUR'),409,'large cents mismatch');
$reject(static fn()=>$intent->invoke($service,'10.00','10.00','USD'),409,'wrong currency');
$reject(static fn()=>$intent->invoke($service,'10.00','10.00',''),409,'missing currency');
$reject(static fn()=>$intent->invoke($service,'10.01','10.00','EUR'),409,'ordinary cents mismatch');
$equal('9999999999.99', $positive->invoke($service,'9999999999.99','Invalid amount'), 'large exact cent no rounding');
$reject(static fn()=>$positive->invoke($service,'9999999999.999','Invalid amount'),422,'large overprecision');
echo "UC019 Redsys USOC exact money: {$passes} PASS / 0 FAIL\n";
