<?php
declare(strict_types=1);

use Prisma\Sif\Domain\TransitionalEnrollmentFundAvailability as Availability;
use Prisma\Sif\Service\CourseTermsSharedChecks as Checks;

if (PHP_SAPI!=='cli') exit(1);
require dirname(__DIR__).'/src/autoload.php';
// Optional path to the #2182 checkout while it is still an independent PR.
if (!class_exists(Availability::class) && isset($argv[1])) {
    require $argv[1].'/sif/src/Domain/TransitionalEnrollmentFundAvailability.php';
}
if (!class_exists(Availability::class)) {
    fwrite(STDERR,"Missing #2182 availability policy\n");
    exit(77);
}
$proof=['confirmed_cents'=>3000,'protected_cents'=>9000,'receipts_verified'=>true,'owner_verified'=>true];
if (Checks::reconcile($proof,[],3000,3000)!==3000
    || Checks::reconcile(['confirmed_cents'=>0]+$proof,[],0,0)!==0) throw new RuntimeException('Unexpected receipt amount');
foreach ([
    [$proof,[],3000,2999],
    [$proof,[],2900,2900],
    [['owner_verified'=>false]+$proof,[],3000,3000],
    [['receipts_verified'=>1]+$proof,[],3000,3000],
    [['protected_cents'=>null]+$proof,[],3000,3000],
    [['reservations_clear'=>false]+$proof,[],3000,3000],
    [['reservations_clear'=>true]+$proof,['lot'=>1],3000,3000],
    [['protected_cents'=>1000]+$proof,['lot'=>500],3000,3000],
    [$proof,['lot'=>'1'],3000,3000],
    [$proof,['a'=>PHP_INT_MAX,'b'=>1],3000,3000],
] as $case) {
    try {
        Checks::reconcile(...$case);
        throw new RuntimeException('Unsafe evidence accepted');
    } catch (DomainException) {}
}
echo "PASS #2179 x #2182\n";
