<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/PendingRefundInbox.php';
$raw="%PDF-1.4\n".str_repeat('x',4194295);
$part=static fn(int $offset)=>['size'=>strlen($raw),'digest'=>hash('sha256',$raw),
    'offset'=>$offset,'data'=>base64_encode(substr($raw,$offset,393216))];
if (PendingRefundInbox::assemble($part)!==[$raw,'application/pdf','pdf']) throw new RuntimeException('Unexpected file');
foreach ([['offset'=>0],['data'=>'!'],['size'=>4194305],['digest'=>str_repeat('0',64)]] as $bad) {
    try { PendingRefundInbox::assemble(static fn(int $n)=>$n===0?$part($n):$bad+$part($n)); }
    catch (RuntimeException $e) { if ($e->getCode()===409) continue; throw $e; }
    throw new RuntimeException('Invalid fragment accepted');
}
echo "PASS FAC044 receipt download\n";
