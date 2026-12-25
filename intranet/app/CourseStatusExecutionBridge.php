<?php
declare(strict_types=1);

/** CUR-010: guarded execution handoff, never a SIF DB credential factory.
 * The deployment owner provisions the co-located runtime separately, with
 * authoritative leases and dedicated WEB credentials. No fallback is allowed.
 */
final class CourseStatusExecutionBridge
{
    /** No private file is included to decide whether to render the button. */
    public static function configured(): bool
    {
        return self::factoryPath()!==null;
    }

    private static function factoryPath(): ?string
    {
        if (getenv('SIF_ENV')!=='development'
            || getenv('INTRA_COURSE_STATUS_EXECUTION_DEV')!=='1'
            || getenv('SIF_AEAT_ENABLED')!=='0'
            || getenv('SIF_FISCAL_QR_ENABLED')!=='0'
            || getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV')!=='1'
            // Mirror the existing DEV fence prerequisites without loading SIF
            // or evaluating the private owner file during a page render.
            || getenv('SIF_MANUAL_LINKED_DEV_RELEASE_ENABLED')!=='1'
            || getenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED')!=='1'
            || getenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED')!=='1') return null;
        $expected=getenv('INTRA_COURSE_STATUS_FACTORY_SHA256');
        if (!is_string($expected)||!preg_match('/^[a-f0-9]{64}$/D',$expected)) return null;
        $base=dirname(__DIR__).'/private/config';
        $candidate=$base.'/course-status-runtime.php';
        clearstatcache(true);
        // No arbitrary path in the environment or request, no symlink escape.
        $path=realpath($candidate);
        $root=realpath($base);
        $documentRoot=$_SERVER['DOCUMENT_ROOT']??null;
        if (!is_string($documentRoot)||$documentRoot==='') return null;
        $docRoot=realpath($documentRoot);
        if ($path===false||$root===false||$root!==$base||$path!==$candidate
            ||$docRoot===false||$docRoot===''||$path===$docRoot
            ||str_starts_with($path,rtrim($docRoot,'/').'/')
            ||!is_file($path)||is_link($candidate)||!is_readable($path)) return null;
        $digest=hash_file('sha256',$path);
        return is_string($digest)&&hash_equals($expected,$digest)?$path:null;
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
        // evaluated lazily and rechecks the exact same deployment gate.
        return CourseStatusRuntime::dispatch($server,$body,static function(Usuari $user):CourseStatusRuntime {
            $path=self::factoryPath();
            if ($path===null) throw new RuntimeException('COURSE_STATUS_EXECUTION_BLOCKED',503);
            $factory=require $path;
            if (!$factory instanceof Closure) throw new RuntimeException('COURSE_STATUS_RUNTIME_UNAVAILABLE',503);
            $runtime=$factory($user);
            if (!$runtime instanceof CourseStatusRuntime) throw new RuntimeException('COURSE_STATUS_RUNTIME_UNAVAILABLE',503);
            return $runtime;
        });
    }
}
