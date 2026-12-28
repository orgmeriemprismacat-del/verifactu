<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\ConnectionFactory;

require_once dirname(__DIR__,2).'/config/TransitionalDedicatedWebWriter.php';

final class CourseTermsStorage
{
    /** Dedicated PAY owner; the read-only WEB credential is never a writer.
     * Same existing DEV terms gate, no new flags or generic fallback. */
    public static function open(array $config): \PDO
    {
        if (($config['env']??null)!=='development'||getenv('SIF_ENV')!=='development'
            ||getenv('SIF_COURSE_TERMS_DEV')!=='1') throw new \RuntimeException('Course terms writer unavailable');
        $writer=['dsn'=>$config['legacy_db']['dsn']??null,'user'=>getenv('SIF_COURSE_TERMS_WEB_WRITE_USER'),
            'password'=>getenv('SIF_COURSE_TERMS_WEB_WRITE_PASSWORD')];
        ConnectionFactory::assertDedicatedWebWriter($config,$writer);
        \TransitionalDedicatedWebWriter::assertIndependent($writer['user'],$writer['password'],'COURSE_TERMS');
        if (!str_starts_with($writer['dsn'],'mysql:')) throw new \RuntimeException('Course terms writer unavailable');
        $db=new \PDO($writer['dsn'],$writer['user'],$writer['password'],[\PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_PERSISTENT=>false,\PDO::ATTR_EMULATE_PREPARES=>false]);
        $db->exec('SET NAMES utf8mb4');
        \TransitionalDedicatedWebWriter::assertPdo($db,'COURSE_TERMS');
        self::assertTarget($db);
        if ($db->query('SELECT @@autocommit')->fetchColumn()!=1) throw new \RuntimeException('Course terms writer unavailable');
        return $db;
    }

    /** Existing DEV owner only; never redirect to another environment or
     * degrade to two commits. The same MySQL server/session must see both schemas. */
    public static function assertTarget(\PDO $web): void
    {
        if (getenv('SIF_ENV')!=='development' || $web->query('SELECT DATABASE()')->fetchColumn()!=='web_dev')
            throw new \LogicException('Course terms database boundary');
        // A live previous WEB source means this cutover is not yet complete.
        $old=$web->query("SELECT COUNT(*) FROM information_schema.tables
            WHERE table_schema='web_dev' AND table_name='intra_course_terms'");
        $count=(int)$old->fetchColumn();$old->closeCursor();
        if ($count!==0) throw new \LogicException('Course terms INTRA cutover not qualified');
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
