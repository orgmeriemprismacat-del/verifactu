<?php
declare(strict_types=1);

require_once __DIR__.'/CourseStatusCentralConnection.php';

/** CUR010 guarded execution handoff with the canonical private INI loader. */
final class CourseStatusExecutionBridge
{
    /** No PAY PHP or database connection is used to render the button. */
    public static function configured(): bool
    {
        return self::enabled() && CourseStatusCentralConnection::configured();
    }

    private static function enabled(): bool
    {
        return getenv('SIF_ENV')==='development'
            && getenv('INTRA_COURSE_STATUS_EXECUTION_DEV')==='1'
            && getenv('SIF_AEAT_ENABLED')==='0'
            && getenv('SIF_FISCAL_QR_ENABLED')==='0'
            && getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV')==='1'
            && getenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED')==='1'
            && getenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED')==='1';
    }

    public static function canRender(Usuari $user): bool
    {
        if (!self::configured()) return false;
        require_once __DIR__.'/IntranetCourseStateCommand.php';
        try {
            IntranetCourseStateCommand::assertCanEdit($user);
            return true;
        } catch (Throwable) {return false;}
    }

    public static function run(array $server,string $body):array
    {
        require_once __DIR__.'/CourseStatusRuntime.php';
        // Inner dispatch reauthorizes before executing the factory, which is
        // constructed lazily and rechecks the exact same deployment gate.
        return CourseStatusRuntime::dispatch($server,$body,static function(Usuari $user):CourseStatusRuntime {
            if (!self::configured()) throw new RuntimeException('COURSE_STATUS_EXECUTION_BLOCKED',503);
            return CourseStatusCentralConnection::build($user);
        });
    }
}
