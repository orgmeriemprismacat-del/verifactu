<?php
declare(strict_types=1);

// Real Intranet input boundary; no session, connection or transport is opened.
require dirname(__DIR__) . '/SifFiscalAuditClient.php';
$passed = 0;
$check = static function (bool $ok, string $message) use (&$passed): void {
    if (!$ok) throw new RuntimeException($message);
    ++$passed;
};
$uuid = 'a1111111-b222-4333-8444-e55555555555';
$normal = SifFiscalAuditClient::normalizeRequest(['action' => 'search']);
$check(json_encode($normal) === '{"action":"search","filters":{},"limit":25}', 'Empty search filters encode as JSON object');
$check(json_encode(SifFiscalAuditClient::normalizeRequest($normal)) === json_encode($normal), 'Normalizer is stable across bridge and client');
$normal = SifFiscalAuditClient::normalizeRequest(['action'=>'search','filters'=>[
    'uuid_factura'=>strtoupper($uuid), 'record_id'=>'9007199254740993', 'number'=>'  A-001  ',
    'from'=>'2024-02-29','to'=>'2024-03-01','aeat_state'=>'REJECTED'], 'limit'=>100,'cursor'=>'opaque.token']);
$check($normal['filters']->uuid_factura === $uuid && $normal['filters']->record_id === '9007199254740993'
    && $normal['filters']->number === 'A-001' && $normal['limit'] === 100, 'Exact identifiers, dates and number survive normalization');
$check(SifFiscalAuditClient::normalizeRequest(['uuid_factura'=>strtoupper($uuid)]) === ['uuid_factura'=>$uuid], 'Legacy read retained');
$check(SifFiscalAuditClient::normalizeRequest(['action'=>'chain']) === ['action'=>'chain'], 'Chain accepts no browser progress or head');
$record = SifFiscalAuditClient::normalizeRequest(['action'=>'record','record_id'=>'9223372036854775807',
    'limit'=>1,'queue_cursor'=>'q.token','attempt_cursor'=>'a.token']);
$check($record['record_id'] === '9223372036854775807' && $record['queue_cursor'] === 'q.token', 'Independent transport cursors and largest signed BIGINT preserved');
$export = SifFiscalAuditClient::normalizeRequest(['action'=>'export','query'=>$record,'reason'=>'  Auditoria interna  ']);
$check($export['query'] === $record && $export['reason'] === 'Auditoria interna', 'Export preserves selected page and bounded reason');
$check(SifFiscalAuditClient::normalizeRequest(['action'=>'export','query'=>['action'=>'history','uuid_factura'=>$uuid],
    'reason'=>str_repeat('à',240)])['reason'] === str_repeat('à',240), 'Reason maximum is Unicode characters, not bytes');

$bad = [null, [], ['action'=>[]], ['action'=>'retry'], ['action'=>'reconcile'],
    ['uuid_factura'=>$uuid,'actor_id'=>'forged'], ['uuid_factura'=>$uuid,'url'=>'https://other.invalid'],
    ['action'=>'search','actor_id'=>'forged'], ['action'=>'search','roles'=>['ADMIN']],
    ['action'=>'search','filters'=>null], ['action'=>'search','filters'=>['unknown'=>'x']],
    ['action'=>'search','filters'=>['uuid_factura'=>'invalid']],
    ['action'=>'search','filters'=>['record_id'=>9007199254740993]],
    ['action'=>'search','filters'=>['number'=>'']], ['action'=>'search','filters'=>['number'=>str_repeat('x',81)]],
    ['action'=>'search','filters'=>['number'=>"A\nB"]],
    ['action'=>'search','filters'=>['from'=>'2023-02-29']], ['action'=>'search','filters'=>['from'=>'2026-13-01']],
    ['action'=>'search','filters'=>['from'=>'2026-02-01','to'=>'2026-01-01']],
    ['action'=>'search','filters'=>['aeat_state'=>'PROCESSING']],
    ['action'=>'history'], ['action'=>'history','uuid_factura'=>$uuid,'filters'=>[]],
    ['action'=>'record','record_id'=>'0'], ['action'=>'record','record_id'=>'01'],
    ['action'=>'record','record_id'=>'9223372036854775808'], ['action'=>'record','record_id'=>1],
    ['action'=>'record','record_id'=>'1','cursor'=>'wrong-pager'],
    ['action'=>'chain','cursor'=>'forged-prefix'], ['action'=>'chain','complete'=>true],
    ['action'=>'export','query'=>['action'=>'chain'],'reason'=>'audit'],
    ['action'=>'export','query'=>['action'=>'export'],'reason'=>'audit'],
    ['action'=>'export','query'=>['uuid_factura'=>$uuid],'reason'=>'audit'],
    ['action'=>'export','query'=>['action'=>'search'],'reason'=>''],
    ['action'=>'export','query'=>['action'=>'search'],'reason'=>str_repeat('a',241)],
    ['action'=>'export','query'=>['action'=>'search'],'reason'=>'audit','approved_by'=>'forged'],
];
foreach ([null, 0, 101, '25', 1.5, true] as $value) $bad[] = ['action'=>'search','limit'=>$value];
foreach ([null, '', 'a b', 'unsigned', 'three.token.parts', str_repeat('a',3000) . '.b', 12] as $value) $bad[] = ['action'=>'search','cursor'=>$value];
foreach ($bad as $index => $input) {
    try { SifFiscalAuditClient::normalizeRequest($input); throw new LogicException('Accepted invalid input ' . $index); }
    catch (InvalidArgumentException $error) { $check($error->getCode() === 422, 'Invalid request rejected with 422'); }
}
echo "UC-035 request contract: {$passed} PASS / 0 FAIL; real closed grammar, no session/network/SQL\n";
