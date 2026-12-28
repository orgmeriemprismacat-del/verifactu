<?php
declare(strict_types=1);
require_once __DIR__.'/Cur010ScopedLegacyStatement.php';

/** WEB shared profile: only exact, parameter-bound academic updates can
 * participate in the common CUR010 lease. Native owners retain their own
 * dedicated product scope, never borrow this legacy path. */
final class Cur010WebSharedWriter
{
    public static function policy(string $sql):?array
    {
        if (!Cur010LegacyAdmissionSession::requested()) return null;
        if (!preg_match('/^\s*(?:UPDATE|INSERT\s+INTO|DELETE\s+FROM)\s+`?(inscripcions|curs|regal|respGrups|intra_cur010_edition_admission|intra_cur010_specialist_academic|intra_course_cancellation_2008)\b`?/i',$sql)) return null;
        if (!preg_match('/^\s*UPDATE\s+`?inscripcions`?\s+SET\s+(.+?)\s+WHERE\s+`?ID`?\s*=\s*\?\s*$/isD',$sql,$m))
            throw new DomainException('CUR010_LEGACY_REQUIRES_CANONICAL_OWNER',409);
        foreach (explode(',',$m[1]) as $assignment) {
            if (!preg_match('/^\s*(?:`[a-z0-9_ ]+`|[a-z0-9_]+)\s*=\s*(?:\?|NULL|CURRENT_DATE|CURRENT_TIME|CURRENT_TIMESTAMP|[0-9]+)\s*$/iD',$assignment))
                throw new DomainException('CUR010_LEGACY_SCOPE',409);
        }
        // The existing shared guard is also required, including its academic
        // column allowlist (this class never authorizes a SQL mutation).
        TransitionalLegacyWriterGuard::assertSql($sql);
        return ['WEB_ACADEMIC','ENROLLMENT_ID',substr_count($sql,'?')];
    }
    public static function assertRaw(string $sql):void
    {
        if (self::policy($sql)!==null) throw new DomainException('CUR010_LEGACY_REQUIRES_BOUND_STATEMENT',409);
    }
}
