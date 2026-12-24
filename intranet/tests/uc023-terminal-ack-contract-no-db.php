<?php
declare(strict_types=1);

// Static contract: ensures browser terminal accepts only typed canonical ACKs.
// No PHP/Node native execution, database, bank, SMTP or fiscal dispatch.
if (PHP_SAPI !== 'cli') exit(2);
$root=dirname(__DIR__);
$js=(string)file_get_contents($root.'/public/js/uc023-first-manual-settlement.js');
$api=(string)file_get_contents($root.'/app/ajax/alumnes/uc023FirstManualSettlement.php');
$notice=(string)file_get_contents(dirname($root).'/sif/src/Service/Uc023PostcommitManualNoticeRuntime.php');
$cases=[
 'Exact invoice UUID type'=>str_contains($js,"typeof result.uuid_factura!=='string'")
    && str_contains($js,".test(result.uuid_factura)"),
 'Exact payment UUID type'=>str_contains($js,"typeof result.uuid_payment!=='string'")
    && str_contains($js,".test(result.uuid_payment)"),
 'Unknown projection must not be marked committed'=>
    str_contains($js,"['PROJECTED','PENDING_OR_REVIEW'].includes(result.web_projection_status)"),
 'Notification statuses match canonical outbox'=>
    str_contains($js,"['QUEUED_OR_REUSED','PENDING'].includes(result.notification_status)")
    && str_contains($api,"['QUEUED_OR_REUSED','PENDING']")
    && str_contains($notice,"'status'=>'QUEUED_OR_REUSED'"),
 'Never retry money after ambiguous ACK'=>
    str_contains($js,'attempted=true;')
    && str_contains($js,'no repeteixis el cobrament'),
 'HTTP fences still precede dispatch'=>
    strpos($api,'http_response_code(503);')!==false
    && strpos($api,'http_response_code(503);') <
        strpos($api,"require_once $root.'/Uc002PaymentAccess.php';")
];
foreach($cases as $label=>$ok){
 if(!$ok){fwrite(STDERR,'FAIL '.$label.PHP_EOL);exit(1);}
 echo 'PASS '.$label.PHP_EOL;
}
echo 'UC023 terminal ACK static contract prepared; no native/HTTP/E2E executed'.PHP_EOL;
