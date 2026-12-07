<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualFirstFractionFiscalDraftBuilder;
use Prisma\Sif\Service\ManualFirstFractionFiscalPayloadAssembler;

function uc023FiscalPayloadFixture(): array
{
    $scope = [
        'inscription_id'=>10,'idpag'=>15,
        'uuid_operation'=>'11111111-1111-4111-8111-111111111111',
        'billing_nif'=>'B12345678','paid_before'=>'0.00',
        'fiscal_timing'=>'ON_RECEIPT','fiscal_classification'=>'ADVANCE',
        'contract_gross'=>'100.00','contract_discount'=>'10.00',
        'contract_total'=>'90.00',
        'discount_components'=>[
            ['origin'=>'ALUMNE_PRISMA','text'=>'Alumne PrisMa','amount'=>'6.00'],
            ['origin'=>'PROMO','text'=>'Promoció aprovada','amount'=>'4.00'],
        ],
    ];
    $receipt = ['status'=>'CONFIRMED','source_channel'=>'INTRANET',
        'method'=>'TRANSFERENCIA','reference'=>'BANK-RECEIPT-0001',
        'movement_date'=>'2026-10-17','amount'=>'40.00','bank'=>'BANC'];
    $candidate = (new ManualFirstFractionFiscalDraftBuilder())->build($scope,$receipt);
    $prepared = [
        'status'=>'PREPARED_AWAITING_ATOMIC_MANUAL_ISSUER',
        'requires_atomic_issuer'=>true,
        'has_issued_invoice'=>false,
        'has_registered_charge'=>false,
        'has_written_funds'=>false,
        'evidence_id'=>'22222222-2222-4222-8222-222222222222',
        'evidence_sha256'=>hash('sha256','isolated private evidence fixture'),
        'candidate_invoice'=>$candidate,
        'fiscal_classification'=>$scope['fiscal_classification'],
    ];
    $fiscal = [
        'origin'=>'SIF_FROZEN_APPROVED',
        'uuid_operation'=>$scope['uuid_operation'],
        'inscription_id'=>10,'idpag'=>15,
        'created_by'=>'authenticated-fiscal-actor',
        'billing'=>['name'=>'Estudiant verificat', 'nif'=>'B12345678',
            'address'=>'Adreça fiscal verificada', 'cp'=>'08001',
            'city'=>'Barcelona','province'=>'Barcelona','country'=>'ES'],
        'product'=>[
            'concept'=>'Curs de formació',
            'detail'=>"Operació exempta d'IVA segons l'article 20.Uno.9 de la Llei 37/1992.",
        ],
        'tax'=>['iva_regim'=>'EXEMPT','exemption_reason'=>'E1',
            'iva_pct'=>'0.00','iva_import'=>'0.00','legal_basis'=>'LIVA_20_UNO_9'],
    ];
    return [$prepared,$fiscal,$scope,$receipt];
}

$pass=0;$fail=0;
function uc023FiscalCheck(string $name,callable $test):void {
    global $pass,$fail;
    try { $test(); ++$pass; echo "[PASS] {$name}\n"; }
    catch (Throwable $error) {
        ++$fail; echo "[FAIL] {$name}: {$error->getMessage()}\n";
    }
}
function uc023FiscalSame(mixed $expected,mixed $actual):void {
    if ($expected!==$actual) throw new RuntimeException('Fiscal payload differs from frozen expected value');
}
function uc023FiscalReject(callable $action):void {
    try { $action(); } catch (SifException $error) { return; }
    throw new RuntimeException('Unapproved or changed fiscal payload passed');
}

uc023FiscalCheck('E1 frozen payload validates without issuing money',static function():void {
    [$prepared,$fiscal]=uc023FiscalPayloadFixture();
    $result=(new ManualFirstFractionFiscalPayloadAssembler())->assemble($prepared,$fiscal);
    uc023FiscalSame('VALIDATED_FISCAL_PAYLOAD_NOT_ISSUED',$result['status']);
    uc023FiscalSame(true,$result['requires_atomic_issuer']);
    uc023FiscalSame('40.00',$result['invoice_payload']['totals']['total']);
    uc023FiscalSame('2026-10-17',$result['invoice_payload']['operation_date'] ?? null);
    uc023FiscalSame('ADVANCE',$result['fiscal_classification']);
});
uc023FiscalCheck('gross product is one anchored line and discounts have no owner',static function():void {
    [$prepared,$fiscal]=uc023FiscalPayloadFixture();
    $lines=(new ManualFirstFractionFiscalPayloadAssembler())->assemble($prepared,$fiscal)['invoice_payload']['lines'];
    uc023FiscalSame(3,count($lines));
    uc023FiscalSame('44.44',$lines[0]['total']);
    uc023FiscalSame('INSCRIPCIO',$lines[0]['source_type']);
    uc023FiscalSame(10,$lines[0]['source_id']);
    foreach (array_slice($lines,1) as $line) {
        if (isset($line['source_type']) || isset($line['source_id']) || !str_starts_with($line['total'],'-')) {
            throw new RuntimeException('Discount line has a false participant');
        }
    }
});
uc023FiscalCheck('header fiscal sums match precise discount',static function():void {
    [$prepared,$fiscal]=uc023FiscalPayloadFixture();
    $totals=(new ManualFirstFractionFiscalPayloadAssembler())->assemble($prepared,$fiscal)['invoice_payload']['totals'];
    uc023FiscalSame('44.44',$totals['import_base']);
    uc023FiscalSame('4.44',$totals['discount']);
    uc023FiscalSame('40.00',$totals['taxable_base']);
    uc023FiscalSame('0.00',$totals['iva_import']);
});
uc023FiscalCheck('generic invoice issue remains explicitly blocked',static function():void {
    [$prepared,$fiscal]=uc023FiscalPayloadFixture();
    $payload=(new ManualFirstFractionFiscalPayloadAssembler())->assemble($prepared,$fiscal)['invoice_payload'];
    if (!array_key_exists('course_receipt_existing_allocations',$payload)) {
        throw new RuntimeException('Generic issuer bypass marker missing');
    }
    $source=file_get_contents(dirname(__DIR__).'/src/Service/InvoiceService.php');
    if (!is_string($source) || !str_contains($source,"isset(\$payload['course_receipt_existing_allocations'])")) {
        throw new RuntimeException('Canonical issueInvoice no longer rejects the marker; review required');
    }
});
uc023FiscalCheck('frozen payer and payment identity remain linked',static function():void {
    [$prepared,$fiscal]=uc023FiscalPayloadFixture();
    $p=(new ManualFirstFractionFiscalPayloadAssembler())->assemble($prepared,$fiscal)['invoice_payload'];
    uc023FiscalSame('B12345678',$p['billing']['nif']);
    uc023FiscalSame(10,$p['relations'][0]['source_id']);
    uc023FiscalSame('BANK-RECEIPT-0001',$p['payment']['reference']);
});
uc023FiscalCheck('zero-discount frozen price is one fiscal product',static function():void {
    [$prepared,$fiscal,$scope,$receipt]=uc023FiscalPayloadFixture();
    $scope['contract_gross']='90.00';$scope['contract_discount']='0.00';
    $scope['discount_components']=[];
    $prepared['candidate_invoice']=(new ManualFirstFractionFiscalDraftBuilder())->build($scope,$receipt);
    $p=(new ManualFirstFractionFiscalPayloadAssembler())->assemble($prepared,$fiscal)['invoice_payload'];
    uc023FiscalSame(1,count($p['lines']));
    uc023FiscalSame('40.00',$p['lines'][0]['total']);
});
foreach ([
    'unapproved origin'=>static function(array &$p,array &$f):void{$f['origin']='BROWSER';},
    'wrong VAT status'=>static function(array &$p,array &$f):void{$f['tax']['iva_regim']='GENERAL';},
    'wrong exemption'=>static function(array &$p,array &$f):void{$f['tax']['exemption_reason']='E2';},
    'unverified billing NIF'=>static function(array &$p,array &$f):void{$f['billing']['nif']='B00000000';},
    'changed fiscal operation'=>static function(array &$p,array &$f):void{$f['uuid_operation']='33333333-3333-4333-8333-333333333333';},
    'missing evidence hash'=>static function(array &$p,array &$f):void{unset($p['evidence_sha256']);},
    'preflight bypass'=>static function(array &$p,array &$f):void{$p['status']='UNVERIFIED';},
    'foreign discount identity'=>static function(array &$p,array &$f):void{$p['candidate_invoice']['lines'][1]['discount_origin']=[];},
    'missing E1 legal wording'=>static function(array &$p,array &$f):void{$f['product']['detail']='Unapproved narrative';},
    'missing frozen fiscal classification'=>static function(array &$p,array &$f):void{unset($p['fiscal_classification']);},
    'forged frozen fiscal classification'=>static function(array &$p,array &$f):void{$p['fiscal_classification']='CALLER_ADVANCE';},
] as $label=>$mutator) {
    uc023FiscalCheck('reject '.$label,static function()use($mutator):void {
        [$prepared,$fiscal]=uc023FiscalPayloadFixture();
        $mutator($prepared,$fiscal);
        uc023FiscalReject(static fn()=>
            (new ManualFirstFractionFiscalPayloadAssembler())->assemble($prepared,$fiscal));
    });
}
uc023FiscalCheck('POST_SERVICE payment does not invent date of service',static function():void {
    [$prepared,$fiscal]=uc023FiscalPayloadFixture();
    $prepared['fiscal_classification']='POST_SERVICE';
    $result=(new ManualFirstFractionFiscalPayloadAssembler())->assemble($prepared,$fiscal);
    uc023FiscalSame('POST_SERVICE',$result['fiscal_classification']);
    if (array_key_exists('operation_date',$result['invoice_payload'])) {
        throw new RuntimeException('Post-service payment date was used as service date');
    }
});
uc023FiscalCheck('verified manual advance accepts full bank timestamp',static function():void {
    [$prepared,$fiscal]=uc023FiscalPayloadFixture();
    $prepared['candidate_invoice']['payment']['movement_date']='2026-10-17 23:59:59';
    $result=(new ManualFirstFractionFiscalPayloadAssembler())->assemble($prepared,$fiscal);
    uc023FiscalSame('2026-10-17',$result['invoice_payload']['operation_date']);
});
uc023FiscalCheck('browser-proposed operation date never overrides verified date',static function():void {
    [$prepared,$fiscal]=uc023FiscalPayloadFixture();
    $prepared['candidate_invoice']['operation_date']='2026-10-01';
    $fiscal['operation_date']='2026-10-01';
    $result=(new ManualFirstFractionFiscalPayloadAssembler())->assemble($prepared,$fiscal);
    uc023FiscalSame('2026-10-17',$result['invoice_payload']['operation_date']);
});
uc023FiscalCheck('bad verified manual receipt date is rejected',static function():void {
    [$prepared,$fiscal]=uc023FiscalPayloadFixture();
    $prepared['candidate_invoice']['payment']['movement_date']='2026-02-30';
    uc023FiscalReject(static fn()=>
        (new ManualFirstFractionFiscalPayloadAssembler())->assemble($prepared,$fiscal));
});
uc023FiscalCheck('unverified manual receipt timestamp format is rejected',static function():void {
    [$prepared,$fiscal]=uc023FiscalPayloadFixture();
    $prepared['candidate_invoice']['payment']['movement_date']='17/10/2026 12:00';
    uc023FiscalReject(static fn()=>
        (new ManualFirstFractionFiscalPayloadAssembler())->assemble($prepared,$fiscal));
});
printf("UC023 fiscal F1 stage, real SIF validator: %d PASS / %d FAIL\n",$pass,$fail);
exit($fail===0 && $pass===22?0:1);
