<?php
declare(strict_types=1);

use Prisma\Sif\Service\PendingRefundCases as Cases;
require dirname(__DIR__).'/src/autoload.php';

$id=str_repeat('a',64);
if (Cases::uniquePreparedOperation([$id])!==$id) throw new RuntimeException('Unexpected operation');
$count=1;
foreach ([[],[$id,$id],[$id,str_repeat('b',64)],[null],[123],[''],[str_repeat('A',64)],[str_repeat('a',63)],[1=>$id]] as $matches) {
    try { Cases::uniquePreparedOperation($matches); }
    catch (DomainException) { ++$count; continue; }
    throw new RuntimeException('Invalid discovery accepted');
}
echo "PASS FAC044 projection discovery identity: $count checks\n";
