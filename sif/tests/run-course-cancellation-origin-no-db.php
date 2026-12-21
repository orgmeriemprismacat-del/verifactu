<?php
declare(strict_types=1);

require_once __DIR__.'/../src/Service/CourseCancellationPendingDecision.php';

use Prisma\Sif\Service\CourseCancellationPendingDecision as Producer;

function check(bool $ok): void {
    if (!$ok) throw new RuntimeException('Unexpected course cancellation origin identity');
}

$event = 'c11a0000-0000-4000-8000-000000000001';
$other = 'c11a0000-0000-4000-8000-000000000002';
$edition='2026ABC12';
$key = Producer::originKey($edition,42,$event);
check($key === 'ANUL_CURS:'.hash('sha256',json_encode([$edition,42],JSON_THROW_ON_ERROR)));
check($key === Producer::originKey($edition,42,$event));
check($key !== Producer::originKey($edition,43,$event));
check($key === Producer::originKey($edition,42,$other));
check($key !== Producer::originKey('2027ABC01',42,$event));
foreach ([['',42,$event], [$edition,42,'invalid'], [$edition,0,$event], [$edition,-1,$event]] as [$ed,$enrollment,$id]) {
    try {
        Producer::originKey($ed,$enrollment,$id);
        throw new RuntimeException('Expected invalid identity to be rejected');
    } catch (DomainException) {}
}
echo "PASS course cancellation origin identity (no DB; not a reservation integration test)\n";
