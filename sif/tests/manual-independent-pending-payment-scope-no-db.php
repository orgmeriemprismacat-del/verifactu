<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Service\ManualIndependentPendingPaymentScope;

function proof(bool $condition,string $label):void {
    if (!$condition) throw new RuntimeException('FAIL '.$label);
}
$command='11111111-1111-4111-8111-111111111111';
$invoice=[
    'UUID_FACTURA'=>'22222222-2222-4222-8222-222222222222',
    'SOURCE_CHANNEL'=>'INTRANET','TIPUS_SERIE'=>'A',
    'TIPUS_FACTURA'=>'F1','EMESA_ABANS_COBRAMENT'=>1,
    'ESTAT_FACTURA'=>'ISSUED','TOTAL'=>'80.00',
    'IDEMPOTENCY_KEY'=>'INTRANET|INDEPENDENT|'.$command,
];
proof(ManualIndependentPendingPaymentScope::isCandidate($invoice),
    'pending independent F1 is a candidate only, not authorized to pay');
$mutations=[
    ['SOURCE_CHANNEL'=>'REDSYS'],
    ['TIPUS_SERIE'=>'R'],
    ['TIPUS_FACTURA'=>'R1'],
    ['EMESA_ABANS_COBRAMENT'=>0],
    ['IDEMPOTENCY_KEY'=>'INTRANET|FACTURA_ABANS_COBRAR|REF:123'],
    ['IDEMPOTENCY_KEY'=>'INTRANET|INDEPENDENT|not-uuid'],
];
foreach($mutations as $change) {
    proof(!ManualIndependentPendingPaymentScope::isCandidate(array_replace($invoice,$change)),
        'non-independent source rejected: '.array_key_first($change));
}
// This pure test never connects to a database or changes feature flags.
// The transaction and locking guards are covered by the scoped contract test
// and require a separate MySQL8 concurrency test before production.
echo "Manual independent pending settlement source classification: PASS\n";
