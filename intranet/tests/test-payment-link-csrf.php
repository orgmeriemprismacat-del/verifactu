<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/IntranetPaymentLinkCsrf.php';

/** No DB, hosting or external API: fail-closed session token transport matrix. */
$valid = str_repeat('a', 64);
$other = str_repeat('b', 64);
$cases = [
    'header+body agree' => [$valid,$valid,$valid,null],
    'header-only legacy JS' => [$valid,$valid,null,null],
    'body-only header stripped' => [$valid,null,$valid,null],
    'both missing' => [$valid,null,null,'TOKEN_NOT_DELIVERED'],
    'session token missing' => [null,$valid,$valid,'SESSION_TOKEN_MISSING'],
    'session token malformed' => ['broken',$valid,$valid,'SESSION_TOKEN_MISSING'],
    'bad header with correct body' => [$valid,$other,$valid,'HEADER_MISMATCH'],
    'bad body with correct header' => [$valid,$valid,$other,'BODY_MISMATCH'],
    'empty header with correct body' => [$valid,'',$valid,'HEADER_MALFORMED'],
    'empty body with correct header' => [$valid,$valid,'','BODY_MALFORMED'],
    'uppercase token not accepted' => [$valid,strtoupper($valid),null,'HEADER_MALFORMED'],
    'array token rejected' => [$valid,[$valid],null,'HEADER_MALFORMED'],
    'newline rejected' => [$valid,$valid."\n",null,'HEADER_MALFORMED'],
];
$count = 0;
foreach ($cases as $label => [$expected,$header,$body,$want]) {
    $actual = IntranetPaymentLinkCsrf::rejectionReason($expected,$header,$body);
    if ($actual !== $want) {
        throw new RuntimeException($label . ': expected ' . var_export($want,true)
            . ', got ' . var_export($actual,true));
    }
    ++$count;
}
if (session_status() !== PHP_SESSION_ACTIVE && !session_start()) {
    throw new RuntimeException('Cannot start session');
}
unset($_SESSION[IntranetPaymentLinkCsrf::SESSION_KEY]);
$generated = IntranetPaymentLinkCsrf::issue();
if (!preg_match('/^[a-f0-9]{64}$/D', $generated)
    || IntranetPaymentLinkCsrf::issue() !== $generated) {
    throw new RuntimeException('Token not stable within session');
}
$_SESSION[IntranetPaymentLinkCsrf::SESSION_KEY] = 'malformed';
if (!preg_match('/^[a-f0-9]{64}$/D', IntranetPaymentLinkCsrf::issue())) {
    throw new RuntimeException('Invalid token was not replaced');
}
echo 'INTRA_PAYMENT_LINK_CSRF_PURE PASS assertions=' . ($count + 3) . PHP_EOL;
