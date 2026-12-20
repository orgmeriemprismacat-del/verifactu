<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Service/EnrollmentCancellationRouteAuthority.php';
use Prisma\Sif\Service\EnrollmentCancellationRouteAuthority as Authority;
$cases=[
    ['1|2','1','2',[1,2],true],
    ['2','1','2',[1,2],false],
    ['1','1','2',[1,2],false],
    ['1|2','1','2',[1],false],
    ['999','999','999',[],false],
    ['Gestio','Gestio','Gestio',[],false],
    ['1','11','11',[1,11],false],
    ['1','1','1',[1],true],
    [' 1 | 2 ',' 2 ',' 1 ',[1,2],true],
    ['1','','1',[1],false],
];
foreach ($cases as [$roles,$read,$write,$catalog,$expected]) {
    if (Authority::allows($roles,$read,$write,$catalog)!==$expected) throw new RuntimeException('Unexpected route permission');
}
echo "OK cancellation route authority (".count($cases)." cases)\n";
