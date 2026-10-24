<?php
declare(strict_types=1);

// Pure PHP: no sessions opened, HMAC requests, DB, SMTP, F1 or CHARGE.
require dirname(__DIR__) . '/Uc023BankReviewSessionJournal.php';

$session=[];
$identity=[
    'uuid_operation'=>'11111111-1111-4111-8111-111111111111',
    'inscription_id'=>17,'idpag'=>90,'amount'=>'40.00',
    'reference'=>'TRF-SYNTHETIC-1','bank'=>'BBVA',
    'movement_date'=>'2026-10-23',
];
$uuid=Uc023BankReviewSessionJournal::reserve($session,'secretaria-test',$identity);
if (preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$uuid)!==1) {
    throw new RuntimeException('Not a generated UUIDv4');
}
if (count($session['uc023_manual_bank_review_commands_v1']??[])!==1) {
    throw new RuntimeException('Server command was not reserved');
}
try {
    Uc023BankReviewSessionJournal::reserve($session,'secretaria-test',$identity);
    throw new RuntimeException('Replay unexpectedly created a second command');
} catch (RuntimeException $expected) {
    if ($expected->getCode()!==409) throw $expected;
}
$other=$identity;
$other['reference']='TRF-SYNTHETIC-2';
$uuid2=Uc023BankReviewSessionJournal::reserve($session,'secretaria-test',$other);
if ($uuid2===$uuid || count($session['uc023_manual_bank_review_commands_v1'])!==2) {
    throw new RuntimeException('Distinct transfer reuse or journal corruption');
}
foreach (['', ' secret', str_repeat('a',121)] as $actor) {
    try {
        Uc023BankReviewSessionJournal::reserve($session,$actor,$identity);
        throw new RuntimeException('Unsafe review actor accepted');
    } catch (InvalidArgumentException $expected) {
        if ($expected->getCode()!==422) throw $expected;
    }
}
echo 'UC023 bank review original command journal: pure checks PASS (no SIF/HTTP)',PHP_EOL;
