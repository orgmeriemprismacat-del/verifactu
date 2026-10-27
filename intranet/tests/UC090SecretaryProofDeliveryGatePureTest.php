<?php

declare(strict_types=1);

require_once __DIR__.'/../UC090SecretaryProofAccess.php';

session_start();
$passed=0;
$ok=static function(bool $x,string $name)use(&$passed):void{
    if(!$x)throw new RuntimeException('UC090 proof delivery session fail '.$name);
    ++$passed;
};
$deny=static function(callable $fn,string $name)use($ok):void{
    try{$fn();}catch(RuntimeException $error){$ok(true,$name);return;}
    throw new RuntimeException('Expected proof-review session denial '.$name);
};
$one='44444444-4444-4444-8444-444444444444';
$two='55555555-5555-4555-8555-555555555555';
$hash=str_repeat('a',64);
$deny(fn()=>UC090SecretaryProofAccess::assertRecentlyDelivered($one,$hash),'not delivered');
$deny(fn()=>UC090SecretaryProofAccess::markVerifiedDelivery($one,'BAD'),'invalid hash');
$deny(fn()=>UC090SecretaryProofAccess::markVerifiedDelivery('NOT-UUID',$hash),'invalid case ID');
UC090SecretaryProofAccess::markVerifiedDelivery($one,$hash);
UC090SecretaryProofAccess::assertRecentlyDelivered($one,$hash);
$ok(true,'same session same document');
$deny(fn()=>UC090SecretaryProofAccess::assertRecentlyDelivered($one,str_repeat('b',64)),'other bytes');
$deny(fn()=>UC090SecretaryProofAccess::assertRecentlyDelivered($two,$hash),'other case');
$_SESSION['uc090_proof_delivered'][$one]['at']=time()-1801;
$deny(fn()=>UC090SecretaryProofAccess::assertRecentlyDelivered($one,$hash),'expired review');
$_SESSION['uc090_proof_delivered'][$one]['at']=time()+3600;
$deny(fn()=>UC090SecretaryProofAccess::assertRecentlyDelivered($one,$hash),'future session timestamp');
UC090SecretaryProofAccess::markVerifiedDelivery($one,$hash);
UC090SecretaryProofAccess::clearVerifiedDelivery($one);
$deny(fn()=>UC090SecretaryProofAccess::assertRecentlyDelivered($one,$hash),'clear after review');
$ok($passed===9,'all session gates');
session_destroy();
echo "$passed PASS / 0 FAIL\n";
