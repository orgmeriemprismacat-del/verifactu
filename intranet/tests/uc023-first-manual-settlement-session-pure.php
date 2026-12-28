<?php
declare(strict_types=1);

// Pure PHP negative cases: no session_start, SMTP, SIF, F1 or MySQL.
require dirname(__DIR__) . '/app/Uc023FirstManualSettlementSessionJournal.php';
$review='22222222-2222-4222-8222-222222222222';
$session=[];
Uc023FirstManualSettlementSessionJournal::reserve($session,'secretaria-test',$review);
$rows=$session['uc023_first_manual_settlement_v1']??null;
if (!is_array($rows) || count($rows)!==1) {
    throw new RuntimeException('Original terminal command not reserved');
}
if (($rows[array_key_first($rows)]['status']??null)!=='DISPATCH_UNCONFIRMED') {
    throw new RuntimeException('Terminal request may be resent after unknown ACK');
}
$rejected=0;
foreach ([
    ['secretaria-test',$review],
    ['', $review],
    [' secretaria-test',$review],
    ['secretaria-test','not-uuid']
] as [$actor,$uid]) {
    try {
        Uc023FirstManualSettlementSessionJournal::reserve($session,$actor,$uid);
        throw new RuntimeException('Duplicate or invalid terminal command accepted');
    } catch (RuntimeException|InvalidArgumentException $e) {
        if (!in_array($e->getCode(),[409,422],true)) throw $e;
        ++$rejected;
    }
}
if ($rejected!==4) throw new RuntimeException('Terminal guards not fully checked');
echo "UC023 terminal session: original reservation and 4 fail-closed cases (no SIF/HTTP)\n";
