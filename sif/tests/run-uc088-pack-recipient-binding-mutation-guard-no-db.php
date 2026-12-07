<?php
declare(strict_types=1);

/**
 * UC-088 complete-family recipient party mutation collision guard.
 * No DB, no payments; actual production class, synthetic frozen SIF rows.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PackRecipientCommercialPartyMutationGuard as Guard;

$checks = 0;
$ok = static function (bool $yes, string $reason) use (&$checks): void {
    if (!$yes) throw new RuntimeException('FAIL UC088 mutation guard: ' . $reason);
    ++$checks;
};
$deny = static function (callable $test, string $reason) use ($ok): void {
    try {
        $test();
    } catch (SifException $e) {
        $ok(in_array($e->getCode(), [409, 422], true), $reason);
        return;
    }
    throw new RuntimeException('FAIL accepted unsafe fiscal binding: ' . $reason);
};
$operationUuid = '11111111-1111-4111-8111-111111111111';
$recipient = 'NIF:12345678Z';
$party = 'fiscal-inscription-nif:' . substr(hash('sha256', $recipient), 0, 32);
$hash = str_repeat('a', 64);
$operation = [
    'UUID_OPERATION' => $operationUuid, 'SOURCE_TYPE' => 'PACK_PAYMENT',
    'SOURCE_ID' => 'IDPAG:940|PACK:21', 'STATUS' => 'READY_FOR_PAYMENT',
    'CURRENCY' => 'EUR', 'CLASSIFICATION' => 'BILLABLE',
    'UUID_FACTURA' => null, 'UUID_INTENT' => null, 'UUID_PAYMENT' => null,
];
$lines = [];
foreach ([701=>'0.30',702=>'0.40',703=>'0.45'] as $id=>$net) {
    $lines[] = [
        'UUID_LINE' => sprintf('%08x', $id) . '-1111-4111-8111-111111111111',
        'NET_AMOUNT' => $net,
        'PARTICIPANT_PARTY_KEY' => 'legacy-nif-sha256:old-payer',
        'SNAPSHOT_JSON' => json_encode(['source_type'=>'INSCRIPCIO','source_id'=>$id]),
    ];
}
$prepared = [
    'uuid_operation' => $operationUuid, 'idpag' => 940,
    'recipient_key' => $recipient,
    'party_key' => $party,
    'recipient' => [
        'nif' => '12345678Z', 'name' => 'Receptor Fiscal Sintetic',
        'email' => 'fiscal@example.test',
    ],
    'confirmed_scope_hash' => $hash,
    'receipt_amount' => '0.60',
    'commands' => [
        ['uuid_line'=>$lines[0]['UUID_LINE'], 'id_insc'=>701,
            'party_key'=>$party, 'commercial_net_amount'=>'0.30',
            'receipt_allocation'=>'0.20'],
        ['uuid_line'=>$lines[1]['UUID_LINE'], 'id_insc'=>702,
            'party_key'=>$party, 'commercial_net_amount'=>'0.40',
            'receipt_allocation'=>'0.40'],
    ],
    'unselected_inscriptions' => [703],
];
$plan = Guard::inspect($prepared, $operation, $lines, []);
$ok($plan['action'] === 'INSERT_PARTY_AND_LINK', 'new party needs insertion');
$ok($plan['selected_ids'] === [701,702], 'both selected members');
$ok($plan['untouched_ids'] === [703], 'third member unchanged');
$ok(count($plan['bind_lines']) === 2, 'exactly two links planned');
$ok($plan['bind_lines'][0]['from_party_key'] === 'legacy-nif-sha256:old-payer'
    && $plan['bind_lines'][0]['to_party_key'] === $party, 'legacy payer never altered');
$ok(!isset($plan['ds_order']) && !isset($plan['uuid_payment']) && !isset($plan['sql']),
    'no bank payment identity or SQL produced');

$existingParty = [[
    'PARTY_ROLE'=>'BILLING_RECIPIENT', 'PARTY_KEY'=>$party,
    'NIF_CIF'=>'12345678Z', 'NOM_RAO'=>'Receptor Fiscal Sintetic',
    'EMAIL'=>'fiscal@example.test',
    'SNAPSHOT_JSON'=>json_encode(['confirmed_scope_hash'=>$hash]),
]];
$reused = Guard::inspect($prepared,$operation,$lines,$existingParty);
$ok($reused['action'] === 'LINK_TO_EXISTING_PARTY', 'exact existing party may be linked');
$boundLines = $lines;
$boundLines[0]['PARTICIPANT_PARTY_KEY'] = $party;
$boundLines[1]['PARTICIPANT_PARTY_KEY'] = $party;
$repeat = Guard::inspect($prepared,$operation,$boundLines,$existingParty);
$ok($repeat['action'] === 'ALREADY_BOUND' && $repeat['bind_lines'] === [],
    'same frozen scope replay is immutable no-op');

$partiallyBound = $lines;
$partiallyBound[0]['PARTICIPANT_PARTY_KEY'] = $party;
$deny(static fn() => Guard::inspect($prepared,$operation,$partiallyBound,$existingParty),
    'half persisted binding requires review');
$deny(static fn() => Guard::inspect($prepared,$operation,$boundLines,[]),
    'line cannot reference a missing fiscal party');

foreach ([
    'UUID_INTENT', 'UUID_PAYMENT', 'UUID_FACTURA'
] as $field) {
    $changed = $operation;
    $changed[$field] = $operationUuid;
    $deny(static fn() => Guard::inspect($prepared,$changed,$lines,[]),
        'operation financial state ' . $field);
}
$changed=$operation; $changed['SOURCE_ID']='IDPAG:941|PACK:21';
$deny(static fn() => Guard::inspect($prepared,$changed,$lines,[]), 'foreign IDPAG');
$changed=$operation; $changed['STATUS']='INTENT_CREATED';
$deny(static fn() => Guard::inspect($prepared,$changed,$lines,[]), 'pending intent status');

$changed=$prepared; $changed['commands'][0]['commercial_net_amount']='0.20';
$deny(static fn() => Guard::inspect($changed,$operation,$lines,[]),
    'partial receipt cannot rewrite commercial full net');
$changed=$prepared; $changed['commands'][0]['uuid_line']=$lines[2]['UUID_LINE'];
$deny(static fn() => Guard::inspect($changed,$operation,$lines,[]), 'line UUID cannot target another member');
$changed=$prepared; $changed['commands'][0]['receipt_allocation']='0.00';
$deny(static fn() => Guard::inspect($changed,$operation,$lines,[]), 'zero receipt allocation');
$changed=$prepared; $changed['commands'][0]['receipt_allocation']='0.31';
$deny(static fn() => Guard::inspect($changed,$operation,$lines,[]),
    'allocation above original full commercial line price');
$changed=$prepared; unset($changed['receipt_amount']);
$deny(static fn() => Guard::inspect($changed,$operation,$lines,[]),
    'missing exact receipt total');
$changed=$prepared; $changed['receipt_amount']='0.59';
$deny(static fn() => Guard::inspect($changed,$operation,$lines,[]),
    'receipt does not match sum of selected allocations');
$changed=$prepared; $changed['receipt_amount']='0.601';
$deny(static fn() => Guard::inspect($changed,$operation,$lines,[]),
    'subcent receipt total not permitted');
$changed=$prepared; $changed['commands'][0]['receipt_allocation']='0.19';
$deny(static fn() => Guard::inspect($changed,$operation,$lines,[]),
    'tampered selected line receipt sum');


$changed=$prepared; $changed['unselected_inscriptions']=[];
$deny(static fn() => Guard::inspect($changed,$operation,$lines,[]),
    'must account for full locked family');
$changed=$prepared; $changed['unselected_inscriptions']=[701,703];
$deny(static fn() => Guard::inspect($changed,$operation,$lines,[]),
    'selected/unselected sets must be disjoint');
$changed=$prepared; $changed['unselected_inscriptions']=[703,703];
$deny(static fn() => Guard::inspect($changed,$operation,$lines,[]),
    'duplicate untouched enrollment');

$changed=$lines; $changed[0]['PARTICIPANT_PARTY_KEY']='fiscal-inscription-nif:different';
$deny(static fn() => Guard::inspect($prepared,$operation,$changed,[]),
    'already has a different fiscal recipient');
$changed=$lines; $changed[2]['SNAPSHOT_JSON']=$changed[0]['SNAPSHOT_JSON'];
$deny(static fn() => Guard::inspect($prepared,$operation,$changed,[]),
    'unselected member duplicate identity');
$changed=$lines; $changed[0]['NET_AMOUNT']='0.20';
$deny(static fn() => Guard::inspect($prepared,$operation,$changed,[]),
    'SIF commercial net changed');
$changed=$prepared; $changed['recipient']['name']="Receptor\u{200B}Dubtos";
$deny(static fn() => Guard::inspect($changed,$operation,$lines,[]),
    'Unicode format spoof in recipient name');
$changed=$prepared; $changed['recipient_key']='NIF:B12345678';
$deny(static fn() => Guard::inspect($changed,$operation,$lines,[]),
    'NIF mismatch with fiscal key and party');
$changed=$existingParty; $changed[0]['SNAPSHOT_JSON']=json_encode(['confirmed_scope_hash'=>str_repeat('b',64)]);
$deny(static fn() => Guard::inspect($prepared,$operation,$lines,$changed),
    'existing fiscal party snapshot hash differs');
$changed=$existingParty; $changed[0]['PARTY_ROLE']='PAYER';
$deny(static fn() => Guard::inspect($prepared,$operation,$lines,$changed),
    'existing party key is used with wrong role');
echo "UC088 fiscal binding mutation guard: {$checks} PASS (real pure PHP, no DB).\n";
