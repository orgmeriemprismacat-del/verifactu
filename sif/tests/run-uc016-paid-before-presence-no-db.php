<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/src/Service/Uc091FrozenGroupQuoteContract.php';
require_once dirname(__DIR__) . '/src/Service/Uc091FrozenGroupSnapshotEnricher.php';
use Prisma\Sif\Service\Uc091FrozenGroupQuoteContract as Contract;
use Prisma\Sif\Service\Uc091FrozenGroupSnapshotEnricher as Enricher;

/** Synthetic inputs; both production classes execute unchanged. No DB or bank. */
function uc016PresenceFixture(string $paid = '0.00', string $requested = '75.00'): array {
    $price = ['source'=>'descomptes_grup','id_preu'=>33,'participant_count'=>3,
        'tier_min'=>3,'tier_max'=>4,'unit_base_amount'=>'120.00','unit_group_amount'=>'100.00'];
    $sorted = $price; ksort($sorted, SORT_STRING);
    $price['rule_hash'] = hash('sha256', json_encode($sorted,
        JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    $quote = ['edition'=>['course_code'=>'G01','year'=>2026,'month'=>'10','id_preu'=>33],
        'pricing'=>$price,'participant'=>['IMPORT_BASE'=>'120.00','DESC_IMPORT'=>'20.00','TOTAL'=>'100.00'],
        'group_total'=>'300.00','inscription_ids'=>[101,102,103],
        'quoted_at'=>'2026-10-27 08:00:00','group_payload_sha256'=>str_repeat('a',64),
        'group_quoted_snapshot_sha256'=>str_repeat('b',64)];
    $sorted = $quote; ksort($sorted, SORT_STRING);
    $quote['snapshot_sha256'] = hash('sha256', json_encode($sorted,
        JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    $items = array_map(static fn(int $id): array => ['inscription'=>[
        'ID'=>$id,'IDPAG'=>77,'CURS'=>'G01','ANY'=>2026,'MES'=>'10',
        'TIPUS_INSC'=>'G','INSC CURS'=>'0','A_PAGAR'=>'100.00','PAGAMENT'=>'0.00',
        'IMPORT_BASE'=>'120.00','DESC_IMPORT'=>'20.00','TOTAL'=>'100.00'],
        'course'=>['ID_PREU'=>33]], [101,102,103]);
    [$whole,$cents] = explode('.', $paid);
    $source = 'IDPAG:77|PAID_BEFORE:' . ((int)$whole * 100 + (int)$cents);
    $read = ['quote'=>$quote,'scope'=>Contract::verify($quote,$items,77,$requested,$paid,$source),
        'acceptance_token_sha256'=>str_repeat('c',64)];
    $legacy = ['responsible'=>['NOM'=>'Synthetic'], 'items'=>$items,
        'payment'=>['idpag'=>77,'amount'=>$requested], 'untouched_metadata'=>['retain'=>true]];
    return [$legacy,$read,$paid,$requested,$source];
}
function uc016Apply(array $fixture): array {
    [$legacy,$read,$paid,$requested,$source] = $fixture;
    return Enricher::enrich($legacy,$read,77,$requested,$paid,$source);
}
function uc016Deny(callable $call): void {
    try { $call(); } catch (DomainException $e) { return; }
    throw new RuntimeException('Expected a DomainException; value was silently accepted');
}
$passed = 0; $failures = [];
$test = static function(string $label, callable $call) use (&$passed, &$failures): void {
    try { $call(); ++$passed; }
    catch (Throwable $error) { $failures[] = ['case'=>$label,'error'=>$error::class.': '.$error->getMessage()]; }
};
$test('missing-alias-is-filled-from-verified-SIF', static function(): void {
    $result = uc016Apply(uc016PresenceFixture());
    if ($result['payment']['paid_before'] !== '0.00') throw new RuntimeException('Missing locked total');
});
foreach (['0.00','0',0] as $index=>$alias) {
    $test('consistent-exact-alias-'.$index, static function() use($alias): void {
        $fixture = uc016PresenceFixture(); $fixture[0]['payment']['paid_before'] = $alias;
        if (uc016Apply($fixture)['payment']['paid_before'] !== '0.00') throw new RuntimeException('Noncanonical output');
    });
}
foreach (['explicit-null'=>null,'false'=>false,'true'=>true,'float'=>0.0,'empty'=>'',
    'array'=>[],'object'=>(object)[],'space'=>'0.00 ','exponent'=>'0e0','negative'=>'-0.00',
    'contradiction'=>'25.00','leading-zero'=>'00.00','subcent'=>'0.001'] as $name=>$alias) {
    $test('deny-'.$name, static function() use($alias): void {
        $fixture = uc016PresenceFixture(); $fixture[0]['payment']['paid_before'] = $alias;
        uc016Deny(static fn() => uc016Apply($fixture));
    });
}
$test('second-installment-preserves-real-locked-total', static function(): void {
    $fixture = uc016PresenceFixture('75.00','100.00');
    $fixture[0]['payment']['paid_before'] = '75';
    $result = uc016Apply($fixture);
    if ($result['payment']['paid_before'] !== '75.00'
        || $result['uc091_payment_source_id'] !== 'IDPAG:77|PAID_BEFORE:7500') {
        throw new RuntimeException('Subsequent installment identity lost');
    }
});
$test('deny-inconsistent-scope-proof', static function(): void {
    $fixture=uc016PresenceFixture(); $fixture[1]['scope']['paid_before']='1.00';
    uc016Deny(static fn()=>uc016Apply($fixture));
});
$test('deny-stale-event-source', static function(): void {
    $fixture=uc016PresenceFixture('75.00'); $fixture[4]='IDPAG:77|PAID_BEFORE:0';
    uc016Deny(static fn()=>uc016Apply($fixture));
});
$test('deny-overcharge', static function(): void {
    $fixture=uc016PresenceFixture(); $fixture[2]='275.00'; $fixture[4]='IDPAG:77|PAID_BEFORE:27500';
    uc016Deny(static fn()=>uc016Apply($fixture));
});
$test('caller-input-and-unrelated-fields-preserved', static function(): void {
    $fixture=uc016PresenceFixture(); $before=$fixture;
    $result=uc016Apply($fixture);
    if ($fixture !== $before || $result['untouched_metadata'] !== ['retain'=>true]
        || $result['items'][0]['inscription']['PAGAMENT'] !== '0.00') {
        throw new RuntimeException('Caller state or legacy fields mutated');
    }
});
$test('commercial-preview-does-not-invent-a-payment', static function(): void {
    $fixture=uc016PresenceFixture();
    $result=Enricher::enrichCommercial($fixture[0],$fixture[1],77,'75.00');
    if (array_key_exists('paid_before',$result['payment'])
        || array_key_exists('uc091_payment_source_id',$result)) {
        throw new RuntimeException('Commercial preview asserted a fiscal event');
    }
});
echo json_encode(['scope'=>'UC016_PAID_BEFORE_PRESENCE_REAL_PURE_CLASSES',
    'php'=>PHP_VERSION,'passed'=>$passed,'failed'=>count($failures),'failures'=>$failures,
    'database'=>'NOT_EXECUTED','bank'=>'NOT_EXECUTED'], JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR), PHP_EOL;
exit($failures === [] ? 0 : 1);
