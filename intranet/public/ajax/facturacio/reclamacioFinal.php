<?php
declare(strict_types=1);
$root=dirname(__DIR__,3);
require_once $root.'/app/IntranetPublicBoundary.php';
IntranetPublicBoundary::enforce(__FILE__);
require_once $root.'/app/FinalDebtClaimEndpoint.php';
FinalDebtClaimEndpoint::run();
