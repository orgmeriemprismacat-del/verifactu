<?php

declare(strict_types=1);

// Real UC-011 legacy amount parser via Reflection; never accesses a DB.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\HistoricalInvoiceLegacyPayloadAdapter;

if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }

$adapter = (new ReflectionClass(HistoricalInvoiceLegacyPayloadAdapter::class))
    ->newInstanceWithoutConstructor();
$parse = new ReflectionMethod(HistoricalInvoiceLegacyPayloadAdapter::class, 'moneyCents');
$passed=0; $failed=[];
$run=static function(string $name, callable $fn)use(&$passed,&$failed):void {
    try { $fn(); $passed++; echo "[PASS] {$name}\n"; }
    catch (Throwable $e) { $failed[]=$name.':'.get_class($e); echo "[FAIL] {$name}\n"; }
};
foreach ([
    '0'=>0, '0.00'=>0, '-0.00'=>0, '.01'=>1, '10'=>1000, '10.0'=>1000,
    '10.01'=>1001, '-10.01'=>-1001, '9999999999.99'=>999999999999
] as $text=>$cents) {
    $run('accepted-'.$text, static function()use($parse,$adapter,$text,$cents):void {
        if ($parse->invoke($adapter,$text,'reviewed invoice total')!==$cents) {
            throw new RuntimeException('Wrong exact cents');
        }
    });
}
foreach ([
    '10.001','10.004','10.000','10000000000.00',
    '999999999999999999999.00','1e2','0.00001','10,00',
    'bad',''
] as $invalid) {
    $run('rejected-'.$invalid,static function()use($parse,$adapter,$invalid):void {
        try { $parse->invoke($adapter,$invalid,'legacy invoice total'); }
        catch (SifException $e) {
            if ($e->getCode()===422) return;
            throw $e;
        }
        throw new RuntimeException('Amount unexpectedly accepted');
    });
}
echo json_encode([
    'suite'=>'uc011-legacy-original-exact-amount','passed'=>$passed,
    'failed'=>count($failed),'errors'=>$failed,'real_mysql'=>false,
],JSON_THROW_ON_ERROR),"\n";
exit($passed===19 && $failed===[]?0:1);
