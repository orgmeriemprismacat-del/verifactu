<?php

declare(strict_types=1);

require __DIR__ . '/../../src/Service/LateDiscountPayerContext.php';
require __DIR__ . '/../../src/Service/LateDiscountPayerConsentStore.php';
require __DIR__ . '/../../src/Service/LateDiscountPayerHttpPolicy.php';

use Prisma\Sif\Service\LateDiscountPayerConsentStore;
use Prisma\Sif\Service\LateDiscountPayerHttpPolicy;

$passes = 0;
$ok = static function(bool $good, string $name) use (&$passes):void {
    if (!$good) throw new RuntimeException('UC090 payer policy FAIL: ' . $name);
    ++$passes;
};
$deny = static function(array $input, string $name) use ($ok):void {
    try {
        LateDiscountPayerHttpPolicy::parse(json_encode($input, JSON_THROW_ON_ERROR));
    } catch (InvalidArgumentException|DomainException|JsonException $error) {
        $ok(true,$name);
        return;
    }
    throw new RuntimeException('Expected UC090 policy rejection: ' . $name);
};

$identity=['provider'=>'MOODLE','origin'=>'https://campus-dev.prisma.cat',
    'provider_subject_id'=>'1234'];
$case='UC090-CASE-12345';
$view=['action'=>'view','case_id'=>$case,'identity'=>$identity];
$ok(LateDiscountPayerHttpPolicy::parse(json_encode($view,JSON_THROW_ON_ERROR)) === $view,
    'view accepts only verified-claim schema (but does not verify claims itself)');
$choose=$view+[
    'request_id'=>'11111111-1111-4111-8111-111111111111',
    'choice'=>'REFUND','expected_fingerprint'=>str_repeat('a',64),
    'terms_version'=>LateDiscountPayerConsentStore::TERMS_VERSION,
];
$choose['action']='choose';
$ok(LateDiscountPayerHttpPolicy::parse(json_encode($choose,JSON_THROW_ON_ERROR)) === $choose,
    'explicit refund choice has a bound idempotent request and version');
$choose['choice']='CREDIT_BALANCE';
$ok(LateDiscountPayerHttpPolicy::parse(json_encode($choose,JSON_THROW_ON_ERROR)) === $choose,
    'explicit credit choice valid without granting financial effect');
foreach (['amount_cents'=>2000,'payer_party_key'=>'other','bank_account'=>'123',
    'recipient_email'=>'test@example.com','financial_effect_authorized'=>true] as $k=>$v) {
    $deny($view+[$k=>$v], 'view ignores no untrusted financial extra: '.$k);
}
$bad=$view; $bad['identity']['provider_subject_id']='bad';
$deny($bad,'unknown Moodle user identity');
$bad=$view; $bad['identity']['origin']='http://campus-dev.prisma.cat';
$deny($bad,'non-HTTPS origin');
$bad=$view; $bad['identity']['provider']='STAFF';
$deny($bad,'staff role cannot be substituted for a payer');
$bad=$view; $bad['identity']['verified']=true;
$deny($bad,'client verified flag is not identity evidence');
$bad=$view; $bad['identity']['provider_subject_id']='00123';
$deny($bad,'noncanonical Moodle subject ID');
$bad=$view; $bad['case_id']='bad';
$deny($bad,'case token too short');
$bad=$choose; $bad['choice']='DEFAULT_REFUND';
$deny($bad,'no default option accepted');
$bad=$choose; $bad['expected_fingerprint']=str_repeat('0',63);
$deny($bad,'changed quote fingerprint denied');
$bad=$choose; $bad['request_id']='not-a-uuid';
$deny($bad,'non-UUIDv4 choice request');
$bad=$choose; $bad['terms_version']='OLD';
$deny($bad,'obsolete consent terms');
$bad=$choose; unset($bad['terms_version']);
$deny($bad,'terms are mandatory');
$bad=$choose; $bad['recipient_email']='a@b.cat';
$deny($bad,'no unverified browser recipient');
$bad=$choose; $bad['action']='refund';
$deny($bad,'no direct bank command');
$ok($passes === 21,'explicit policy assertion count');
echo "$passes PASS / 0 FAIL\n";
