<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2).'/src/Service/LateDiscountPayerConsentProofPolicy.php';

use Prisma\Sif\Service\LateDiscountPayerConsentProofPolicy;

$p = new LateDiscountPayerConsentProofPolicy();
$binding = ['case_id'=>'UC090-CASE-01','request_id'=>'REQUEST-00001',
    'actor_id'=>'ACTOR-000001','payer_party_key'=>'PAYER-00001',
    'choice'=>'REFUND','source_fingerprint'=>str_repeat('b',64),
    'available_surplus_cents'=>2000];
$proof = $binding + ['verified'=>true,'evidence_ref'=>'private/uc090/CONSENT-0001',
    'evidence_hash'=>str_repeat('c',64)];
$n=0;
$ok=static function(bool $cond)use(&$n){if(!$cond)throw new RuntimeException('FAIL');++$n;};
$ok($p->assertBound($proof,$binding)['evidence_ref']==='private/uc090/CONSENT-0001');
foreach(['case_id'=>'OTHER','request_id'=>'OTHER','actor_id'=>'OTHER',
    'payer_party_key'=>'OTHER','choice'=>'CREDIT_BALANCE',
    'source_fingerprint'=>str_repeat('a',64),'available_surplus_cents'=>2100,
    'verified'=>false,'evidence_ref'=>'../outside','evidence_hash'=>'INVALID'] as $key=>$value) {
    $test=$proof;$test[$key]=$value;
    try {
        $p->assertBound($test,$binding);
        throw new RuntimeException('Unexpected acceptance of '.$key);
    } catch (DomainException) {
        ++$n;
    }
}
$test=$proof;unset($test['verified']);
try {
    $p->assertBound($test,$binding);
    throw new RuntimeException('Unexpected acceptance');
} catch (DomainException) { ++$n; }
$test=$proof;$test['evidence_ref']='https://example.test/consent';
try {
    $p->assertBound($test,$binding);
    throw new RuntimeException('Unexpected acceptance of external URL');
} catch (DomainException) { ++$n; }
$test=$proof;$test['evidence_ref']='custom://internal-token';
try {
    $p->assertBound($test,$binding);
    throw new RuntimeException('Unexpected acceptance of URL scheme');
} catch (DomainException) { ++$n; }
echo "UC090 consent proof: {$n} PASS\n";
