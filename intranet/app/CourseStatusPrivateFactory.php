<?php
declare(strict_types=1);
require_once __DIR__.'/CourseStatusRuntime.php';
require_once __DIR__.'/CourseStatusEditionLease.php';
require_once __DIR__.'/SifInternalApiClient.php';

use Prisma\Sif\Service\ManualLinkedRuntime;

/** The private hosting owner supplies fresh, schema-bound PDOs with the existing hosting grants.
 * No credentials, direct SIF connector, routing or new gate here. The factory
 * is only provisioned after all ingress paths are qualified by that owner. */
final class CourseStatusPrivateFactory
{
    public static function build(Usuari $operator,PDO $sif,PDO $web,?CourseCancellationSpecialistBridge $specialists=null):CourseStatusRuntime
    {
        if (getenv('SIF_ENV')!=='development' || getenv('INTRA_COURSE_STATUS_EXECUTION_DEV')!=='1'
            || !ManualLinkedRuntime::fenceEnabled() || getenv('SIF_AEAT_ENABLED')!=='0'
            || getenv('SIF_FISCAL_QR_ENABLED')!=='0')
            throw new DomainException('CUR010 private owner not enabled',503);
        IntranetCourseStateCommand::assertCanEdit($operator);
        // Same actor, same canonical Intranet context and HMAC client as the
        // normal handlers. No arbitrary callbacks or mail transport injected.
        require_once __DIR__.'/Intranet.php';
        $intranet=new Intranet(serialize($operator));
        if ($specialists===null) {
            require_once __DIR__.'/CourseCancellationNativeProducer.php';
            require_once __DIR__.'/PendingRefundInbox.php';
            [$actor,$roles]=SifAuthenticatedActor::fromUser($operator);
            if (CourseCancellationNativeProducer::installed($sif,$web) && PendingRefundInbox::writable($actor,$roles)
                && getenv('SIF_PENDING_REFUNDS_DEV')==='1' && getenv('SIF_PENDING_REFUNDS_WRITE_DEV')==='1'
                && getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')==='1') {
                $specialists=new CourseCancellationSpecialistBridge(array_map(
                    static fn(string $owner)=>new CourseCancellationNativeProducer($owner,$actor,$roles),
                    CourseCancellationSpecialistBridge::OWNERS));
            }
        }
        $lease=new CourseStatusEditionLease($sif,$web);
        return new CourseStatusRuntime($sif,$web,$intranet,$operator,new SifInternalApiClient(),
            $lease->withLease(...),$lease->assertHeld(...),null,$specialists);
    }
}

