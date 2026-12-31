<?php
declare(strict_types=1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\EnrollmentCancellationRouteAuthority;
use Prisma\Sif\Service\TransitionalCourseChangeApprovedRuntime as Runtime;

// Owner-contained signed paid channel proof. This does not sign a packet,
// create a destination or grant a monetary capability. The original signed
// intent, current actor, SIF transaction and existing projection owner are
// still required by the canonical driver.
if (getenv('SIF_ENV')!=='development') throw new LogicException('Private DEV worker required');
return [
    'withPaidOperation'=>static function(array $request,array $actor,array $config,Closure $run):array {
        $entered=false;
        try {
            $acl=new EnrollmentCancellationRouteAuthority(ConnectionFactory::makeLegacyIntranet($config));
            return Runtime::withAuthenticatedPaidPacket(__DIR__.'/uc071-approved',$request,$actor,$acl,$config,
                static function(Runtime $runtime)use($run,&$entered):array {
                    $proof=$runtime->channelReader();
                    $entered=true;
                    return $run($proof);
                });
        } catch (Throwable $e) {
            // A missing/unqualified packet may allow only the existing
            // terminal receipt reconciliation. Never retry a driver that
            // entered the effect path (it could already have committed).
            if ($entered) throw $e;
            error_log('UC071_PAID_CHANNEL_APPROVAL_UNAVAILABLE '.get_class($e));
            return $run(null);
        }
    },
];
