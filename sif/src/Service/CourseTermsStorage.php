<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\ConnectionFactory;

final class CourseTermsStorage
{
    /** No new DB account: the existing WEB connection is the one atomic writer.
     * INTRA is only a read-only identity probe. Do not retry with another account.
     */
    public static function open(array $config): \PDO
    {
        self::assertRuntime();
        if (($config['env']??null)!=='development'||($config['shared_dev_owner']??null)!=='COURSE_TERMS')
            throw new \RuntimeException('Course terms owner unavailable');
        [$web,$intra]=ConnectionFactory::makeCourseTermsSessions($config);
        self::assertTopology($web,$intra);
        self::assertTarget($web);
        if ($web->query('SELECT @@autocommit')->fetchColumn()!=1 || $web->inTransaction())
            throw new \RuntimeException('Course terms writer unavailable');
        try {
            $readOnly=$web->query('SELECT @@SESSION.transaction_read_only, @@GLOBAL.read_only')->fetch(\PDO::FETCH_NUM);
        } catch (\PDOException $error) {
            if ((int)($error->errorInfo[1]??0)!==1193) throw $error;
            $readOnly=$web->query('SELECT @@SESSION.tx_read_only, @@GLOBAL.read_only')->fetch(\PDO::FETCH_NUM);
        }
        if (!in_array($readOnly[0]??null,[0,'0'],true)||!in_array($readOnly[1]??null,[0,'0'],true))
            throw new \LogicException('Course terms WEB connection is read-only');
        // EXPLAIN checks the existing account's required DML privileges without
        // executing any mutation or creating a test record. Missing grants fail closed.
        $web->query('EXPLAIN UPDATE inscripcions SET A_PAGAR=A_PAGAR,FRACCIONAT=FRACCIONAT WHERE 1=0')->closeCursor();
        $web->query('EXPLAIN INSERT INTO intra_dev.intra_course_terms
            (request_key,digest,actor,enrollment_id,idpag,command_json,result_json,mail_digest,mail_state)
            SELECT request_key,digest,actor,enrollment_id,idpag,command_json,result_json,mail_digest,mail_state
            FROM intra_dev.intra_course_terms WHERE 1=0')->closeCursor();
        $web->query('EXPLAIN UPDATE intra_dev.intra_course_terms SET mail_state=mail_state WHERE 1=0')->closeCursor();
        return $web;
    }

    private static function assertRuntime():void
    {
        if (getenv('SIF_ENV')!=='development'||getenv('SIF_COURSE_TERMS_DEV')!=='1'
            ||getenv('SIF_AEAT_ENABLED')!=='0'||getenv('SIF_FISCAL_QR_ENABLED')!=='0')
            throw new \LogicException('Course terms unavailable');
        ManualLinkedRuntime::assertCoherentFence();
    }

    /** Compare physical server identities, not host aliases or database names alone. */
    public static function assertTopology(\PDO $web,\PDO $intra):void
    {
        if ($web===$intra||$web->inTransaction()||$intra->inTransaction())
            throw new \LogicException('Course terms session boundary');
        $a=$web->query('SELECT DATABASE(), @@server_uuid')->fetch(\PDO::FETCH_NUM);
        $b=$intra->query('SELECT DATABASE(), @@server_uuid')->fetch(\PDO::FETCH_NUM);
        if (($a[0]??null)!=='web_dev'||($b[0]??null)!=='intra_dev'
            ||!is_string($a[1]??null)||!is_string($b[1]??null)
            ||preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/iD',$a[1])!==1
            ||strcasecmp($a[1],$b[1])!==0)
            throw new \LogicException('Course terms WEB/INTRA server mismatch');
    }

    /** Shared credentials need an application-owned statement boundary.
     * Every DML statement from the two command consumers is fixed, parameterized
     * and restricted to the existing terms fields, including CAS mail transitions.
     */
    public static function assertStatement(string $sql):void
    {
        $sql=preg_replace('/\s+/', ' ', trim($sql));
        if (!in_array($sql,[
            'SELECT GET_LOCK(?, 8)',
            'SELECT IDPAG FROM inscripcions WHERE ID=? AND DNI=? FOR UPDATE',
            'SELECT digest, result_json, mail_state FROM intra_dev.intra_course_terms WHERE request_key=? FOR UPDATE',
            'SELECT ID,IDPAG,DNI,TIPUS_INSC,`INSC CURS` AS INSCRIT,A_PAGAR,PAGAMENT,FRACCIONAT, CORREU,pag_observacions FROM inscripcions WHERE IDPAG=? LIMIT 2 FOR UPDATE',
            'SELECT request_key FROM intra_dev.intra_course_terms WHERE mail_digest=? FOR UPDATE',
            'UPDATE inscripcions SET A_PAGAR=?,FRACCIONAT=? WHERE ID=? AND IDPAG=? AND DNI=?',
            'SELECT A_PAGAR,FRACCIONAT FROM inscripcions WHERE ID=? FOR UPDATE',
            'INSERT INTO intra_dev.intra_course_terms (request_key,digest,actor,enrollment_id,idpag,command_json,result_json,mail_digest,mail_state) VALUES (?,?,?,?,?,?,?,?,?)',
            'SELECT RELEASE_LOCK(?)',
            "SELECT request_key,enrollment_id FROM intra_dev.intra_course_terms WHERE mail_state='PENDING' ORDER BY created_at,request_key LIMIT 1",
            'SELECT GET_LOCK(?, 0)',
            "SELECT * FROM intra_dev.intra_course_terms WHERE request_key=? AND enrollment_id=? AND mail_state='PENDING' FOR UPDATE",
            'SELECT ID,IDPAG,DNI,TIPUS_INSC,`INSC CURS` AS INSCRIT,A_PAGAR,PAGAMENT, FRACCIONAT,CORREU,pag_observacions FROM inscripcions WHERE IDPAG=? LIMIT 2 FOR UPDATE',
            "UPDATE intra_dev.intra_course_terms SET mail_state='REVIEW' WHERE request_key=? AND mail_state='PENDING'",
            "UPDATE intra_dev.intra_course_terms SET mail_state='SENT' WHERE request_key=? AND mail_digest=? AND mail_state='REVIEW'",
        ],true)) throw new \LogicException('Course terms SQL outside owner');
    }

    /** Existing DEV owner only; never redirect to another environment or
     * degrade to two commits. The same MySQL server/session must see both schemas. */
    public static function assertTarget(\PDO $web): void
    {
        self::assertRuntime();
        if ($web->query('SELECT DATABASE()')->fetchColumn()!=='web_dev')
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
