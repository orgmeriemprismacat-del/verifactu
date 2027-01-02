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
    'prepareOperation'=>static function(array $request,array $actor,array $config):array {
        $entered=false;
        try {
            $acl=new EnrollmentCancellationRouteAuthority(ConnectionFactory::makeLegacyIntranet($config));
            return Runtime::withAuthenticatedPreparationPacket($request,$actor,$acl,$config,
                static function(Runtime $runtime)use($config,&$entered):array {
                    $entered=true;
                    $sif=ConnectionFactory::make($config);$web=ConnectionFactory::makeLegacy($config);
                    $r=['status'=>'AWAITING_EVIDENCE'];
                    // Only confirmed, successive native checkpoints may
                    // advance in the same authenticated request.
                    $unpaid=\Prisma\Sif\Service\TransitionalCourseChangeNativeUnpaid::noDocumentApproval($runtime->approval());
                    $expected=$unpaid?['MOODLE_PENDING','UNPAID_MOODLE_ACKNOWLEDGED','AWAITING_EVIDENCE','COMPLETE']:
                        ['PAID_PREPARED','PAID_PAY_BLOCKED','PAID_DESTINATION_STAGED'];
                    for($i=0;$i<3;++$i) {
                        $next=\Prisma\Sif\Service\TransitionalCourseChangeNativePreparation::advance($sif,$web,$runtime);
                        $status=$next['status']??null;
                        if(!in_array($status,$expected,true)) throw new DomainException('Unexpected preparation checkpoint');
                        if($status===($r['status']??null)) return $next;
                        $r=$next;
                        if(in_array($status,['PAID_DESTINATION_STAGED','AWAITING_EVIDENCE','COMPLETE'],true)) break;
                    }
                    return $r;
                });
        } catch(Throwable $e) {
            if($entered) throw $e;
            error_log('UC071_PREPARATION_APPROVAL_UNAVAILABLE '.get_class($e));
            return ['status'=>'AWAITING_EVIDENCE'];
        }
    },
    'withUnpaidOperation'=>static function(array $request,array $actor,array $config,Closure $run):array {
        $entered=false;
        try {
            $acl=new EnrollmentCancellationRouteAuthority(ConnectionFactory::makeLegacyIntranet($config));
            return Runtime::withAuthenticatedUnpaidPacket($request,$actor,$acl,$config,
                static function(Runtime $runtime)use($run,&$entered):array {
                    $proof=$runtime->unpaidChannelReader();
                    $entered=true;
                    return $run($proof);
                });
        } catch(Throwable $e) {
            if($entered) throw $e;
            error_log('UC071_UNPAID_CHANNEL_APPROVAL_UNAVAILABLE '.get_class($e));
            return $run(null);
        }
    },
    'withPaidOperation'=>static function(array $request,array $actor,array $config,Closure $run):array {
        $entered=false;
        try {
            $acl=new EnrollmentCancellationRouteAuthority(ConnectionFactory::makeLegacyIntranet($config));
            return Runtime::withAuthenticatedPaidPacket(__DIR__.'/uc071-approved',$request,$actor,$acl,$config,
                static function(Runtime $runtime)use($run,&$entered):array {
                    $proof=$runtime->channelReader();
                    $entered=true;
                    if(array_key_exists('fiscal_issue_plan',$runtime->approval()))return $run($proof,$runtime);
                    return $run($proof);
                },true);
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

