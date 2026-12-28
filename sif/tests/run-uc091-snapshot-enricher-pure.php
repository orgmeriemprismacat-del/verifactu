<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Domain/DecimalAmount.php';
require_once dirname(__DIR__) . '/src/Service/Uc091FrozenGroupQuoteContract.php';
require_once dirname(__DIR__) . '/src/Service/Uc091FrozenGroupSnapshotEnricher.php';

use Prisma\Sif\Service\Uc091FrozenGroupQuoteContract;
use Prisma\Sif\Service\Uc091FrozenGroupSnapshotEnricher;

function prepared(): array
{
    $pricing = [
        'source' => 'descomptes_grup', 'id_preu' => 33, 'participant_count' => 3,
        'tier_min' => 3, 'tier_max' => 4, 'unit_base_amount' => '120.00',
        'unit_group_amount' => '100.00', 'base_valid_from' => '2026-01-01 00:00:00',
        'base_valid_to' => null, 'tier_valid_from' => '2026-01-01 00:00:00',
        'tier_valid_to' => null,
    ];
    $sorted = $pricing;
    ksort($sorted, SORT_STRING);
    $pricing['rule_hash'] = hash('sha256', json_encode($sorted, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    $quote = [
        'edition' => ['course_code' => 'G01', 'year' => 2026, 'month' => '10', 'id_preu' => 33],
        'pricing' => $pricing,
        'participant' => ['IMPORT_BASE' => '120.00', 'DESC_IMPORT' => '20.00', 'TOTAL' => '100.00'],
        'group_total' => '300.00',
        'inscription_ids' => [101, 102, 103],
        'quoted_at' => '2026-10-24 15:00:00',
        'group_payload_sha256' => str_repeat('f', 64), 'group_quoted_snapshot_sha256' => str_repeat('c',64),
    ];
    $original = $quote;
    ksort($original, SORT_STRING);
    $quote['snapshot_sha256'] = hash('sha256', json_encode($original, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    $readItems = array_map(static fn(int $id): array => [
        'inscription' => [
            'ID' => $id, 'IDPAG' => 77, 'TIPUS_INSC' => 'G', 'INSC CURS' => '0',
            'CURS' => 'G01', 'ANY' => 2026, 'MES' => '10',
            'IMPORT_BASE' => '120.00', 'DESC_IMPORT' => '20.00', 'TOTAL' => '100.00',
        ], 'course' => ['ID_PREU' => 33]
    ], [101, 102, 103]);
    $scope = Uc091FrozenGroupQuoteContract::verify($quote, $readItems, 77, '75.00', '0.00', 'IDPAG:77|PAID_BEFORE:0');
    $read = ['quote' => $quote, 'scope' => $scope,
        'acceptance_token_sha256' => str_repeat('a', 64)];
    $legacy = [
        'responsible' => ['NOM' => 'Test', 'DNI' => 'X1234'],
        'payment' => ['idpag' => 77, 'amount' => '75.00'],
        'items' => array_map(static fn(int $id): array => [
            'inscription' => [
                'ID' => $id, 'IDPAG' => 77, 'TIPUS_INSC' => 'G', 'INSC CURS' => '0',
                'CURS' => 'G01', 'ANY' => 2026, 'MES' => '10', 'A_PAGAR' => '100.00',
                'PAGAMENT' => '0.00', 'NOM' => 'Participant',
            ], 'course' => ['NOM_CURS' => 'Example course']
        ], [101, 102, 103]),
    ];
    return [$legacy, $read];
}

$passed = 0;
$failures = [];
$test = static function (string $name, callable $assertion) use (&$passed, &$failures): void {
    try { $assertion(); ++$passed; }
    catch (Throwable $e) { $failures[] = $name . ': ' . get_class($e) . ': ' . $e->getMessage(); }
};
$reject = static function (callable $action): void {
    try { $action(); } catch (DomainException $e) { return; }
    throw new RuntimeException('Missing fail-closed rejection');
};
$apply = static fn(array $legacy, array $read, string $requested='75.00', string $paid='0.00', string $source='IDPAG:77|PAID_BEFORE:0')
    => Uc091FrozenGroupSnapshotEnricher::enrich($legacy, $read, 77, $requested, $paid, $source);

$test('enrich-to-real-legacy-builder-shape', static function () use ($apply): void {
    [$legacy, $read] = prepared();
    $next = $apply($legacy, $read);
    foreach ($next['items'] as $item) {
        if ($item['inscription']['IMPORT_BASE'] !== '120.00'
            || $item['inscription']['DESC_IMPORT'] !== '20.00'
            || $item['inscription']['TOTAL'] !== '100.00'
            || $item['course']['ID_PREU'] !== 33) throw new RuntimeException('Invalid commercial item');
    }
    if ($next['payment']['amount'] !== '75.00'
        || $next['uc091_commercial_total'] !== '300.00'
        || $next['uc091_payment_source_id'] !== 'IDPAG:77|PAID_BEFORE:0'
        || $next['uc091_acceptance_token_sha256'] !== str_repeat('a',64)) {
        throw new RuntimeException('Payment fraction or quote metadata lost');
    }
});
$test('SIF-locked-paid-before-transport', static function () use ($apply): void {
    [$legacy,$read] = prepared();
    $result = $apply($legacy, $read);
    if (($result['payment']['paid_before'] ?? null) !== '0.00') {
        throw new RuntimeException('Verified SIF paid-before was not transported');
    }
});
$test('accept-consistent-legacy-paid-before-alias', static function () use ($apply): void {
    [$legacy,$read] = prepared();
    $legacy['payment']['paid_before'] = '0';
    if (($apply($legacy,$read)['payment']['paid_before'] ?? null) !== '0.00') {
        throw new RuntimeException('Canonical SIF paid-before alias not retained');
    }
});
$test('deny-contradictory-legacy-paid-before-alias', static function () use ($apply,$reject): void {
    [$legacy,$read] = prepared();
    $legacy['payment']['paid_before'] = '25.00';
    $reject(static fn()=> $apply($legacy,$read));
});
$test('pure-do-not-mutate-legacy', static function () use ($apply): void {
    [$legacy, $read] = prepared(); $old = $legacy;
    $apply($legacy, $read);
    if ($legacy !== $old) throw new RuntimeException('Caller state mutated');
});
$test('preserve-original-fields', static function () use ($apply): void {
    [$legacy, $read] = prepared();
    $result = $apply($legacy,$read);
    if ($result['items'][0]['inscription']['PAGAMENT'] !== '0.00'
        || $result['responsible']['DNI'] !== 'X1234') throw new RuntimeException('Data stripped');
});
$test('accept-existing-consistent-aliases', static function () use ($apply): void {
    [$legacy,$read] = prepared();
    $legacy['items'][0]['inscription'] += ['TOTAL'=>'100', 'IMPORT_BASE'=>'120', 'DESC_IMPORT'=>'20'];
    $result = $apply($legacy,$read);
    if($result['items'][0]['inscription']['TOTAL'] !== '100.00') throw new RuntimeException('Not canonical');
});
$test('legacy-members-permutation', static function () use ($apply): void {
    [$legacy,$read] = prepared(); $legacy['items']=array_reverse($legacy['items']);
    if(count($apply($legacy,$read)['items'])!==3)throw new RuntimeException('Wrong item count');
});
$mutations = [
    'missing-trusted-read'=>static function(&$l,&$r){unset($r['quote']);},
    'missing-acceptance-audit'=>static function(&$l,&$r){unset($r['acceptance_token_sha256']);},
    'malformed-acceptance-audit'=>static function(&$l,&$r){$r['acceptance_token_sha256']='bad';},
    'changed-scope-digest'=>static function(&$l,&$r){$r['scope']['quote_sha256']=str_repeat('0',64);},
    'conflicting-legacy-pricing'=>static function(&$l,&$r){$l['pricing']=['source'=>'OTHER'];},
    'changed-scope-pending'=>static function(&$l,&$r){$r['scope']['pending_before']='250.00';},
    'changed-quote-line'=>static function(&$l,&$r){$r['quote']['participant']['TOTAL']='90.00';},
    'wrong-payment-idpag'=>static function(&$l,&$r){$l['payment']['idpag']=78;},
    'wrong-payment-request'=>static function(&$l,&$r){$l['payment']['amount']='300.00';},
    'missing-payment'=>static function(&$l,&$r){unset($l['payment']);},
    'missing-items'=>static function(&$l,&$r){unset($l['items']);},
    'missing-member'=>static function(&$l,&$r){array_pop($l['items']);},
    'extra-member'=>static function(&$l,&$r){$l['items'][]=$l['items'][0];$l['items'][3]['inscription']['ID']=104;},
    'duplicate-id'=>static function(&$l,&$r){$l['items'][2]['inscription']['ID']=101;},
    'bad-member-idpag'=>static function(&$l,&$r){$l['items'][0]['inscription']['IDPAG']=78;},
    'bad-kind'=>static function(&$l,&$r){$l['items'][0]['inscription']['TIPUS_INSC']='C';},
    'bad-status'=>static function(&$l,&$r){$l['items'][0]['inscription']['INSC CURS']='9';},
    'changed-course'=>static function(&$l,&$r){$l['items'][0]['inscription']['CURS']='G02';},
    'changed-year'=>static function(&$l,&$r){$l['items'][0]['inscription']['ANY']=2027;},
    'changed-month'=>static function(&$l,&$r){$l['items'][0]['inscription']['MES']='11';},
    'wrong-A-PAGAR'=>static function(&$l,&$r){$l['items'][0]['inscription']['A_PAGAR']='99.99';},
    'non-exact-A-PAGAR'=>static function(&$l,&$r){$l['items'][0]['inscription']['A_PAGAR']='100.005';},
    'float-A-PAGAR'=>static function(&$l,&$r){$l['items'][0]['inscription']['A_PAGAR']=100.0;},
    'existing-conflicting-TOTAL'=>static function(&$l,&$r){$l['items'][0]['inscription']['TOTAL']='75.00';},
    'existing-conflicting-base'=>static function(&$l,&$r){$l['items'][0]['inscription']['IMPORT_BASE']='99.00';},
    'existing-conflicting-discount'=>static function(&$l,&$r){$l['items'][0]['inscription']['DESC_IMPORT']='19.00';},
    'existing-conflicting-base-alias'=>static function(&$l,&$r){$l['items'][0]['inscription']['PREU_BASE']='99.00';},
    'existing-conflicting-discount-alias'=>static function(&$l,&$r){$l['items'][0]['inscription']['discount_amount']='19.00';},
    'course-id-preu-drift'=>static function(&$l,&$r){$l['items'][0]['course']['ID_PREU']=44;},
    'invalid-price-id'=>static function(&$l,&$r){$r['quote']['pricing']['id_preu']=0;},
];
foreach ($mutations as $name => $change) {
    $test('deny-'.$name, static function () use ($change, $reject, $apply): void {
        [$l,$r] = prepared(); $change($l,$r);
        $reject(static fn()=> $apply($l,$r));
    });
}
$test('deny-stale-fraction-source',static function()use($apply,$reject){[$l,$r]=prepared();$reject(static fn()=>$apply($l,$r,'75.00','75.00','IDPAG:77|PAID_BEFORE:0'));});
$test('deny-overcharge',static function()use($apply,$reject){[$l,$r]=prepared();$reject(static fn()=>$apply($l,$r,'350.00'));});

$test('V7 initial frozen original without a fabricated payment event',static function(){
    [$l,$r]=prepared();unset($l['payment']['amount']);
    $out=Uc091FrozenGroupSnapshotEnricher::enrichOriginal($l,$r,77);
    if(isset($out['payment']['amount'])||isset($out['uc091_payment_source_id'])
        ||$out['items'][0]['inscription']['IMPORT_BASE']!=='120.00')
        throw new RuntimeException('Original commercial stage created a receipt or lost tariff');
});
$test('V7 effective cap and independent original tariff',static function()use($reject){
    [$l,$r]=prepared();
    $l['items'][0]['inscription']['A_PAGAR']='90.00';
    $l['items'][0]['inscription']['PAGAMENT']='30.00';
    $proof=[101=>['cap'=>9000,'paid'=>3000],102=>['cap'=>10000,'paid'=>0],103=>['cap'=>10000,'paid'=>0]];
    $out=Uc091FrozenGroupSnapshotEnricher::enrichOriginal($l,$r,77,$proof);
    if($out['items'][0]['inscription']['A_PAGAR']!=='100.00'
        ||$out['items'][0]['inscription']['PAGAMENT']!=='30.00'||$out['uc091_commercial_total']!=='300.00'
        ||isset($out['uc091_payment_source_id']))throw new RuntimeException('Original and effective amounts conflated');
    $bad=$proof;$bad[101]['paid']=2999;
    $reject(static fn()=>Uc091FrozenGroupSnapshotEnricher::enrichOriginal($l,$r,77,$bad));
    $bad=$proof;$bad[101]['cap']=11000;
    $reject(static fn()=>Uc091FrozenGroupSnapshotEnricher::enrichOriginal($l,$r,77,$bad));
    $bad=$proof;unset($bad[103]);
    $reject(static fn()=>Uc091FrozenGroupSnapshotEnricher::enrichOriginal($l,$r,77,$bad));
});

echo json_encode(['scope'=>'UC091_VERIFIED_SIF_LEGACY_SNAPSHOT_ENRICHER',
    'passed'=>$passed, 'failed'=>count($failures), 'failures'=>$failures,
    'mysql'=>'NOT_EXECUTED', 'redsys'=>'NOT_EXECUTED'], JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR), PHP_EOL;
exit($failures === [] ? 0 : 1);

