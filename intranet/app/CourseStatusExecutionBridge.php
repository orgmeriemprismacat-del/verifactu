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

    private static ?string $renderIssue=null;

    private const REQUIRED = [
        'SIF_ENV'=>'development',
        'INTRA_COURSE_STATUS_EXECUTION_DEV'=>'1',
        'SIF_AEAT_ENABLED'=>'0',
        'SIF_FISCAL_QR_ENABLED'=>'0',
        'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV'=>'1',
        'SIF_REDSYS_COURSE_CUTOVER_ENABLED'=>'1',
        'SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'=>'1',
    ];

    public static function missingRequirements():array
    {
        $missing=[];
        foreach (self::REQUIRED as $key=>$expected)
            if (getenv($key)!==$expected) $missing[]=$key.'='.$expected;
        return $missing;
    }

    private static function enabled():bool { return self::missingRequirements()===[]; }

    public static function renderIssue():?string { return self::$renderIssue; }

    public static function canRender(Usuari $user): bool
    {
        self::$renderIssue=null;
        require_once __DIR__.'/IntranetCourseStateCommand.php';
        try { IntranetCourseStateCommand::assertCanEdit($user); }
        catch (Throwable $e) {
            self::$renderIssue=$e->getCode()===403?'El teu usuari no té permís d’edició d’Estat dels cursos.':'No es pot verificar el permís d’edició d’Estat dels cursos.';
            return false;
        }
        if (($missing=self::missingRequirements())!==[]) {
            self::$renderIssue='Configuració del circuit transitori DEV pendent: '.implode(', ',$missing).'.';
            return false;
        }
        self::$renderIssue=CourseStatusCentralConnection::configurationIssue();
        return self::$renderIssue===null && CourseStatusCentralConnection::configured();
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
