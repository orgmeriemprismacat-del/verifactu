<?php
declare(strict_types=1);

// Pure session contract only. No session_start, network, MySQL or invoice.
require dirname(__DIR__) . '/Uc023FiscalApprovalSessionJournal.php';

$input = [
    'action'=>'PREVIEW','id_insc'=>17,'idpag'=>90,'amount'=>'40.00',
    'billing_mode'=>'SAVED_ENTITY','billing_entity_id'=>4,
    'billing_province'=>'Barcelona'
];
$fingerprint=str_repeat('a',64);
$session=[];
Uc023FiscalApprovalSessionJournal::recordPreview(
    $session,'secretaria-test',$input,$fingerprint
);
$requestId=Uc023FiscalApprovalSessionJournal::reserveConfirmation(
    $session,'secretaria-test',$input,$fingerprint
);
if (preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',
    $requestId)!==1) throw new RuntimeException('Server command must be UUIDv4');
try {
    Uc023FiscalApprovalSessionJournal::reserveConfirmation(
        $session,'secretaria-test',$input,$fingerprint
    );
    throw new RuntimeException('Duplicate fiscal confirm allowed');
} catch (RuntimeException $expected) {
    if ($expected->getCode()!==409) throw $expected;
}
try {
    Uc023FiscalApprovalSessionJournal::recordPreview(
        $session,'secretaria-test',$input,$fingerprint
    );
    throw new RuntimeException('Ambiguous fiscal ACK was reset by preview');
} catch (RuntimeException $expected) {
    if ($expected->getCode()!==409) throw $expected;
}
foreach ([
    [str_repeat('b',64),'secretaria-test',$input],
    [$fingerprint,'unknown-actor',$input],
    [$fingerprint,'secretaria-test',array_replace($input,['billing_entity_id'=>5])]
] as [$hash,$actor,$source]) {
    try {
        Uc023FiscalApprovalSessionJournal::reserveConfirmation($session,$actor,$source,$hash);
        throw new RuntimeException('Forged fiscal preview accepted');
    } catch (RuntimeException $expected) {
        if ($expected->getCode()!==409) throw $expected;
    }
}
echo "UC023 fiscal session: server UUID, single dispatch, ambiguous ACK and stale proposal blocked (NO HTTP/SQL)\n";
