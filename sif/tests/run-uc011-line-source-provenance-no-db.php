<?php

declare(strict_types=1);

// UC011 real private source binder, invoked by Reflection without SQL/DB.
// Does not construct the transactional service or connect to SIF.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\HistoricalInvoiceMigrationService;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
$service = (new ReflectionClass(HistoricalInvoiceMigrationService::class))
    ->newInstanceWithoutConstructor();
$bind = new ReflectionMethod(HistoricalInvoiceMigrationService::class, 'assertLegacySourceBinding');

$base = [
    'legacy_id' => 9123,
    'relations' => [[
        'source_type'=>'HISTORIC_WEB_FACTURES',
        'relation_type'=>'HISTORIC_LINK', 'source_id'=>9123,
    ]],
    'lines' => [[
        'concept'=>'Synthetic reviewed line',
        'source_type'=>'HISTORIC_WEB_FACTURES', 'source_id'=>9123,
    ]],
];
$passed = 0; $failed = [];
$run = static function (string $label, callable $fn) use (&$passed, &$failed): void {
    try {$fn(); $passed++; echo "[PASS] {$label}\n";}
    catch (Throwable $error) {$failed[]=$label.':'.get_class($error); echo "[FAIL] {$label}\n";}
};
$accept = static function (array $payload) use ($bind,$service): void {
    $id = $bind->invoke($service, $payload);
    if ($id !== 9123) throw new RuntimeException('Wrong historical source ID');
};
$reject = static function (array $payload) use ($bind,$service): void {
    try {$bind->invoke($service, $payload);}
    catch (SifException $error) {
        if ($error->getCode() === 422) return;
        throw $error;
    }
    throw new RuntimeException('Invalid historical line source was accepted');
};
$run('same-document-id', static fn () => $accept($base));
$run('same-document-source-id-as-zero-prefixed-string', static function () use ($base,$accept): void {
    $p=$base; $p['lines'][0]['source_id']='0009123'; $accept($p);
});
$run('different-line-source-id-rejected', static function () use ($base,$reject): void {
    $p=$base; $p['lines'][0]['source_id']=9124; $reject($p);
});
foreach ([null, false, 9123.0, '9.123', '9123e0', ' 9123', [], 0, '0000'] as $i=>$value) {
    $run('invalid-line-id-'.$i, static function () use ($base,$reject,$value): void {
        $p=$base; $p['lines'][0]['source_id']=$value; $reject($p);
    });
}
$run('line-without-claimed-historical-source-allowed', static function () use ($base,$accept): void {
    $p=$base; unset($p['lines'][0]['source_type'],$p['lines'][0]['source_id']);
    $accept($p);
});
$run('other-line-type-preserved', static function () use ($base,$accept): void {
    $p=$base; $p['lines'][0]['source_type']='INSCRIPCIO';
    $p['lines'][0]['source_id']=811; $accept($p);
});
$run('historical-line-source-token-case-canonicalized', static function () use ($base,$accept): void {
    $p=$base; $p['lines'][0]['source_type']=' historic_web_factures ';
    $p['lines'][0]['source_id']=9123; $accept($p);
});
$run('source-relation-mismatch-rejected', static function () use ($base,$reject): void {
    $p=$base; $p['relations'][0]['source_id']=999; $reject($p);
});
$run('duplicate-historical-relation-rejected', static function () use ($base,$reject): void {
    $p=$base; $p['relations'][]=$p['relations'][0]; $reject($p);
});
echo json_encode([
    'suite'=>'uc011-line-source-provenance',
    'passed'=>$passed,'failed'=>count($failed),'failures'=>$failed,
    'mysql'=>'NOT_EXECUTED','payments_created'=>0,
],JSON_THROW_ON_ERROR),"\n";
exit($passed===17 && $failed===[] ? 0 : 1);
