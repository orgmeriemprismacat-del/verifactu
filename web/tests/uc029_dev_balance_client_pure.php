<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/inc/Uc029DevVerifiedBalanceSifClient.php';

$pass = 0;
$check = static function (bool $condition, string $label) use (&$pass): void {
    if (!$condition) throw new RuntimeException('FAIL ' . $label);
    ++$pass;
};
$denied = static function (callable $fn, string $label) use ($check): void {
    try { $fn(); } catch (RuntimeException $e) {
        $check($e->getCode() === 503, $label);
        return;
    }
    throw new RuntimeException('Expected rejection: ' . $label);
};
$base = [
    'ok' => true,
    'monetary_available_cents' => 3500,
    'promotional_available_cents' => 0,
    'eligible_credit_count' => 1,
    'mode' => 'DEV_FIXTURE_ONLY',
];
$r = Uc029DevVerifiedBalanceSifClient::normalizeResponse(json_encode($base, JSON_THROW_ON_ERROR));
$check($r['monetary_available_cents'] === 3500, 'exact cents');
$check(!array_key_exists('ok',$r), 'no redundant envelope');
$check(!array_key_exists('uuid_credit',$r), 'no UUID');
$check($r['promotional_available_cents'] === 0, 'separate promotional balance');
$denied(static fn()=>Uc029DevVerifiedBalanceSifClient::normalizeResponse('{}'),'missing fields');
$denied(static fn()=>Uc029DevVerifiedBalanceSifClient::normalizeResponse('not json'),'invalid JSON');
$denied(static fn()=>Uc029DevVerifiedBalanceSifClient::normalizeResponse('[]'),'array JSON');
$denied(static fn()=>Uc029DevVerifiedBalanceSifClient::normalizeResponse(json_encode($base+['holder_nif_cif'=>'00000000T'])),'PII extra');
$denied(static fn()=>Uc029DevVerifiedBalanceSifClient::normalizeResponse(json_encode(array_replace($base,['monetary_available_cents'=>'3500']))),'string cents');
$denied(static fn()=>Uc029DevVerifiedBalanceSifClient::normalizeResponse(json_encode(array_replace($base,['monetary_available_cents'=>-1]))),'negative cents');
$denied(static fn()=>Uc029DevVerifiedBalanceSifClient::normalizeResponse(json_encode(array_replace($base,['promotional_available_cents'=>900]))),'promo mixing');
$denied(static fn()=>Uc029DevVerifiedBalanceSifClient::normalizeResponse(json_encode(array_replace($base,['mode'=>'REAL']))),'nonpilot response');
$denied(static fn()=>Uc029DevVerifiedBalanceSifClient::normalizeResponse(json_encode(array_replace($base,['ok'=>false]))),'not authorized');
$denied(static fn()=>Uc029DevVerifiedBalanceSifClient::normalizeResponse(json_encode(array_replace($base,['eligible_credit_count'=>101]))),'too many credits');

$body='{"environment":"development","course_code":"IA_DEV"}';
$secret=str_repeat('s',48);
$keyId='web-dev-reader';
$rid='123e4567-e89b-42d3-a456-426614174000';
$headers = Uc029DevVerifiedBalanceSifClient::signedHeaders($body,$keyId,$secret,1794500000,$rid);
$check($headers['X-SIF-Actor-Id']==='WEB_UC029_BALANCE','actor');
$check($headers['X-SIF-Actor-Roles']==='WEB_CREDIT_BALANCE_READ','role');
$expected=hash_hmac('sha256',implode("\n",['POST',Uc029DevVerifiedBalanceSifClient::PATH,
    '1794500000',$rid,'WEB_UC029_BALANCE','WEB_CREDIT_BALANCE_READ',hash('sha256',$body)]),$secret);
$check(hash_equals($expected,$headers['X-SIF-Signature']),'HMAC canonical');
$denied(static fn()=>Uc029DevVerifiedBalanceSifClient::signedHeaders($body,$keyId,'short',1794500000,$rid),'invalid secret');
$denied(static fn()=>Uc029DevVerifiedBalanceSifClient::signedHeaders($body,$keyId,$secret,1794500000,'wrong-uuid'),'invalid nonce');

echo "UC029 WEB private balance client: {$pass}/{$pass} PASS\n";
