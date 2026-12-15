<?php
declare(strict_types=1);

require_once __DIR__.'/../src/Service/CourseCancellationPendingDecision.php';

use Prisma\Sif\Service\CourseCancellationPendingDecision as Producer;

function check(bool $ok): void {
    if (!$ok) throw new RuntimeException('Unexpected course cancellation origin identity');
}

$event = 'c11a0000-0000-4000-8000-000000000001';
$other = 'c11a0000-0000-4000-8000-000000000002';
$key = Producer::originKey($event, 42);
check($key === 'COURSE_CANCELLATION:'.$event.':42');
check($key === Producer::originKey($event, 42));
check($key !== Producer::originKey($event, 43));
check($key !== Producer::originKey($other, 42));
check($key !== 'BAIXA:42:'.$event);
foreach ([['',42], ['invalid',42], [$event,0], [$event,-1]] as [$id,$enrollment]) {
    try {
        Producer::originKey($id,$enrollment);
        throw new RuntimeException('Expected invalid identity to be rejected');
    } catch (DomainException) {}
}
echo "PASS course cancellation origin identity (no DB; not a reservation integration test)\n";
