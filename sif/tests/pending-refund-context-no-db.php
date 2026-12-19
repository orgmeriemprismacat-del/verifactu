<?php
declare(strict_types=1);

use Prisma\Sif\Service\PendingRefundRegistration;
use Prisma\Sif\Exception\SifException;
require dirname(__DIR__).'/src/autoload.php';

// Run together with UC028 #2180. No banking, actor, evidence ID or reason supplied by the UI.
$case='11111111-1111-4111-8111-111111111111';
$digest=str_repeat('a',64);
$cmd=['case_id'=>$case,'digest'=>$digest,'cents'=>5000,'method'=>'REDSYS',
    'evidence_id'=>str_repeat('b',64),'decision_ref'=>'another-case','reason'=>'override','actor'=>'another'];
$preview=PendingRefundRegistration::previewRequest($cmd);
if ($preview!==['action'=>'preview_pending_refund','pending_case_id'=>$case,'source_sha256'=>$digest]) {
    throw new RuntimeException('Unexpected UC028 preview fields');
}
foreach (['case_id'=>'invalid','digest'=>str_repeat('b',63)] as $key=>$value) {
    try { PendingRefundRegistration::previewRequest([$key=>$value]+$cmd); }
    catch (SifException) { continue; }
    throw new RuntimeException('Invalid input accepted');
}
echo "PASS FAC044 contextual UC028 request\n";
