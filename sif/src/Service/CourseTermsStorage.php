<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

final class CourseTermsStorage
{
    public static function check(\PDO $web): void
    {
        if (!$web->inTransaction() || (int)$web->getAttribute(\PDO::ATTR_ERRMODE)!==\PDO::ERRMODE_EXCEPTION) {
            throw new \LogicException('Unsafe WEB session');
        }
        // Acquire metadata locks before looking up engines. Never change server settings here.
        $web->query('SELECT i.ID,t.request_key,c.ID_PREU,p.ID FROM inscripcions i
            CROSS JOIN intra_course_terms t CROSS JOIN curs c CROSS JOIN preu p LIMIT 0')->closeCursor();
        $count=$web->query("SELECT COUNT(*) FROM information_schema.tables
            WHERE table_schema=DATABASE() AND table_name IN ('inscripcions','intra_course_terms','curs','preu')
            AND engine='InnoDB' AND (FIND_IN_SET('STRICT_ALL_TABLES',@@SESSION.sql_mode)
              OR FIND_IN_SET('STRICT_TRANS_TABLES',@@SESSION.sql_mode))")->fetchColumn();
        if ((int)$count!==4) throw new \LogicException('Transactional WEB tables and strict mode required');
    }
}
