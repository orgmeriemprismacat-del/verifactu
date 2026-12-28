<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

final class CourseTermsStorage
{
    /** Existing DEV owner only; never redirect to another environment or
     * degrade to two commits. The same MySQL server/session must see both schemas. */
    public static function assertTarget(\PDO $web): void
    {
        if (getenv('SIF_ENV')!=='development' || $web->query('SELECT DATABASE()')->fetchColumn()!=='web_dev')
            throw new \LogicException('Course terms database boundary');
    }
    public static function check(\PDO $web): void
    {
        self::assertTarget($web);
        if (!$web->inTransaction() || (int)$web->getAttribute(\PDO::ATTR_ERRMODE)!==\PDO::ERRMODE_EXCEPTION) {
            throw new \LogicException('Unsafe WEB session');
        }
        // Acquire metadata locks on both owners in the one native transaction.
        // Missing table/grants/topology block the command before any mutation.
        $web->query('SELECT i.ID,t.request_key,c.ID_PREU,p.ID FROM inscripcions i
            CROSS JOIN intra_dev.intra_course_terms t CROSS JOIN curs c CROSS JOIN preu p LIMIT 0')->closeCursor();
        $count=$web->query("SELECT COUNT(*) FROM information_schema.tables
            WHERE ((table_schema='web_dev' AND table_name IN ('inscripcions','curs','preu'))
                OR (table_schema='intra_dev' AND table_name='intra_course_terms'))
            AND engine='InnoDB' AND (FIND_IN_SET('STRICT_ALL_TABLES',@@SESSION.sql_mode)
              OR FIND_IN_SET('STRICT_TRANS_TABLES',@@SESSION.sql_mode))")->fetchColumn();
        if ((int)$count!==4) throw new \LogicException('Transactional WEB/INTRA tables and strict mode required');
    }
}
