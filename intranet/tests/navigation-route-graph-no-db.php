<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/IntranetNavigationRoutes.php';
foreach ([
    [0, [], 4, true],
    [1, [1=>0], 4, true],
    [2, [2=>1,1=>0], 4, true],
    [2, [2=>1], 4, false],
    [2, [2=>1,1=>2], 4, false],
    [1, [1=>1], 4, false],
    [3, [3=>2,2=>1,1=>0], 2, false],
] as [$parent,$parents,$limit,$expected]) {
    if (IntranetNavigationRoutes::reachesRoot($parent,$parents,$limit)!==$expected)
        throw new RuntimeException('Navigation graph mismatch');
}
echo "PASS navigation route graph (no DB)\n";
