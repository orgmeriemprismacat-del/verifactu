<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/inc/Uc029BrowserCreditProtocol.php';
require dirname(__DIR__) . '/app/inc/Uc029BrowserCreditSession.php';
require dirname(__DIR__) . '/app/inc/Uc029BrowserCreditTicketStore.php';

putenv('PRISMA_CAMPUS_EXPECTED_ORIGIN=https://campus-dev.example.test');
putenv('UC029_PORTAL_WEB_HMAC_SECRET=' . str_repeat('a',48));
$origin='https://campus-dev.example.test';
$principal=['origin'=>$origin,'user_id'=>'42','username'=>'alumne.dev'];
$state=str_repeat('b',64);
$nonce=str_repeat('c',32);
$secret=str_repeat('a',48);
$ticketSecret=str_repeat('d',48);
$now=1794520000;

$pass=0;
$check=static function(bool $ok,string $label)use(&$pass):void {
    if(!$ok)throw new RuntimeException('FAIL '.$label);
    ++$pass;
};
$denied=static function(callable $fn,string $label)use($check):void {
    try {$fn();}catch(RuntimeException $e){
        $check(in_array($e->getCode(),[403,503],true),$label);return;
    }
    throw new RuntimeException('Expected rejection: '.$label);
};
$issued=Uc029BrowserCreditProtocol::issue($principal,'IA_DEV',$state,$secret,$now,$nonce);
$claim=Uc029BrowserCreditProtocol::verify($issued['body'],$issued['signature'],$secret,$origin,$now+3);
$check($claim['course_code']==='IA_DEV','authorized course');
$check($claim['state_sha256']===hash('sha256',$state),'same-browser state fingerprint');
$check($claim['moodle_user_id']==='42','authenticated Moodle principal');
$check($claim['exp']-$claim['iat']===90,'short-lived proof');
$denied(static fn()=>Uc029BrowserCreditProtocol::verify(
    $issued['body'],str_repeat('0',64),$secret,$origin,$now+3
),'wrong signature');
$denied(static fn()=>Uc029BrowserCreditProtocol::verify(
    $issued['body'],$issued['signature'],$secret,$origin,$now+91
),'expired proof');
$denied(static fn()=>Uc029BrowserCreditProtocol::verify(
    $issued['body'],$issued['signature'],$secret,'https://other-dev.example.test',$now
),'wrong Moodle origin');
$denied(static fn()=>Uc029BrowserCreditProtocol::issue(
    ['origin'=>$origin,'user_id'=>'0','username'=>'alumne.dev'],'IA_DEV',$state,$secret,$now
),'invalid Moodle identity');
$denied(static fn()=>Uc029BrowserCreditProtocol::issue(
    $principal,'IA_DEV',str_repeat('x',64),$secret,$now
),'invalid state');
$denied(static fn()=>Uc029BrowserCreditProtocol::issue(
    $principal,'a/b',$state,$secret,$now
),'wrong course format');
$check(Uc029BrowserCreditProtocol::state($state)===hash('sha256',$state),'state hash strict');
$denied(static fn()=>Uc029BrowserCreditProtocol::state('javascript:evil'),'unsafe state');

$sealed=Uc029BrowserCreditTicketStore::seal($claim,$ticketSecret);
$unsealed=Uc029BrowserCreditTicketStore::unseal($sealed,$ticketSecret);
$check($unsealed===$claim,'AES-GCM roundtrip');
$denied(static fn()=>Uc029BrowserCreditTicketStore::unseal($sealed,str_repeat('e',48)),'wrong decryption key');
$denied(static fn()=>Uc029BrowserCreditTicketStore::unseal('broken',$ticketSecret),'invalid envelope');
$denied(static fn()=>Uc029BrowserCreditTicketStore::seal($claim,$secret),'ticket/HMAC secret reuse');
$check(Uc029BrowserCreditSession::returnPathFromReferrer(
    'https://web-dev.prisma.cat/inscripcions/inteligencia-artificial-aplicacio-aules'
)==='/inscripcions/inteligencia-artificial-aplicacio-aules','approved return route');
$denied(static fn()=>Uc029BrowserCreditSession::returnPathFromReferrer(
    'https://attacker.example/inscripcions/test'
),'external redirect');
$denied(static fn()=>Uc029BrowserCreditSession::returnPathFromReferrer(
    'https://web-dev.prisma.cat/inscripcions/../admin'
),'path traversal');
$denied(static fn()=>Uc029BrowserCreditSession::returnPathFromReferrer(
    'https://web-dev.prisma.cat:8443/inscripcions/curs'
),'custom port redirect');

echo "UC029 browser holder contract: {$pass}/{$pass} PASS\n";
