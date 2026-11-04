<?php
declare(strict_types=1);
// Native PHP CLI pure test. No WEB database, HTTP, SMTP, Redsys or AEAT.
if (PHP_SAPI !== 'cli') {http_response_code(404);exit(1);}
require_once dirname(__DIR__) . '/app/inc/Uc118GroupLegacyConfirmationEncoder.php';
$pass=0;$fail=[];
$check=static function(string $name,bool $good) use (&$pass,&$fail):void {
    if ($good) ++$pass; else $fail[]=$name;
};
$iv = Uc118GroupLegacyConfirmationEncoder::prepareIv();
$check('iv-16-bytes', is_string($iv) && strlen($iv) === 16);
$check('iv-random-per-call', !hash_equals($iv, Uc118GroupLegacyConfirmationEncoder::prepareIv()));
$key='TEST-LEGACY-KEY-LOCAL-ONLY';
foreach([1,77,1234567] as $idpag) {
    $issued=Uc118GroupLegacyConfirmationEncoder::issue($idpag,$key,$iv);
    $wire=base64_decode($issued,true);
    $check('wire-fully-base64-'.$idpag, is_string($wire) && base64_encode($wire)===$issued);
    $check('wire-length-'.$idpag,strlen($wire)>=64 && (strlen($wire)-48)%16===0);
    $payload=substr($wire,48);
    $expected=openssl_encrypt((string)$idpag,'AES-128-CBC',$key,OPENSSL_RAW_DATA,$iv);
    $check('legacy-ciphertext-'.$idpag,is_string($expected) && hash_equals($expected,$payload));
    $check('legacy-mac-'.$idpag,hash_equals(substr($wire,16,32),hash_hmac('sha256',$expected,$key,true)));
    $check('decode-idpag-'.$idpag,openssl_decrypt($payload,'AES-128-CBC',$key,OPENSSL_RAW_DATA,$iv)===(string)$idpag);
    $legacy=base64_encode($iv.hash_hmac('sha256',$expected,$key,true).$expected);
    $check('exact-legacy-byte-format-'.$idpag,hash_equals($legacy,$issued));
}
foreach([
    ['zero',0,$key,$iv],
    ['negative',-5,$key,$iv],
    ['empty-key',77,'',$iv],
    ['short-iv',77,$key,'short'],
    ['empty-iv',77,$key,''],
] as [$name,$idpag,$secret,$nonce]) {
    try { Uc118GroupLegacyConfirmationEncoder::issue($idpag,$secret,$nonce); $check($name,false); }
    catch (InvalidArgumentException $ignored) {$check($name,true);}
}
echo 'UC118 legacy confirmation crypto pure: '.$pass.' PASS / '.count($fail).' FAIL'.PHP_EOL;
foreach($fail as $name)fwrite(STDERR,'FAIL '.$name.PHP_EOL);
exit($fail?1:0);
