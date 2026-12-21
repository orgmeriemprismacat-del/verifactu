<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/** DEV-only UC071 Moodle adapter. It executes the exact already persisted
 * plan, not an instruction to remove all users/roles of a course. SIF does
 * not require the separate intranet installation or its credential files. */
final class TransitionalCourseChangeMoodleRuntime
{
    private static function check(bool $valid):void
    {
        if (!$valid) throw new \DomainException('REVIEW: original Moodle membership not verified');
    }

    /** Dedicated credentials; never use the WEB, SIF or USOC writer. */
    private static function open(string $campus):PDO
    {
        self::check(getenv('SIF_ENV')==='development'&&in_array($campus,['CURRENT','OLD'],true));
        $prefix='SIF_UC071_MOODLE_'.$campus.'_';
        $dsn=getenv($prefix.'DSN');$schema=getenv($prefix.'DATABASE');
        $user=getenv($prefix.'USER');$password=getenv($prefix.'PASSWORD');
        self::check(is_string($dsn)&&str_starts_with($dsn,'mysql:')&&is_string($schema)
            &&preg_match('/^[A-Za-z0-9_]+$/D',$schema)===1&&preg_match('/(?:^|_)dev(?:_|$)/i',$schema)===1
            &&is_string($user)&&$user!==''&&is_string($password)&&$password!=='');
        $options=[];
        foreach (explode(';',substr($dsn,6)) as $item) {
            self::check(str_contains($item,'='));
            [$k,$v]=explode('=',$item,2);
            self::check(in_array($k,['host','port','dbname','charset'],true)&&$v!==''&&!isset($options[$k]));
            $options[$k]=$v;
        }
        self::check(isset($options['host'])&&($options['dbname']??null)===$schema
            &&($options['charset']??null)==='utf8mb4');
        foreach (['SIF_DB_USER','SIF_LEGACY_DB_USER','SIF_UC071_WEB_WRITE_USER','SIF_USOC_ACADEMIC_WEB_WRITER_USER'] as $name) {
            $other=getenv($name);self::check(!is_string($other)||$other===''||strcasecmp($user,$other)!==0);
        }
        $db=new PDO($dsn,$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_PERSISTENT=>false]);
        self::check($db->query('SELECT DATABASE()')->fetchColumn()===$schema);
        $db->exec("SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ");
        self::check((int)$db->query("SELECT COUNT(*) FROM information_schema.tables
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('mdl_user_enrolments','mdl_role_assignments','mdl_user',
            'mdl_course','mdl_enrol','mdl_role','mdl_context') AND ENGINE='InnoDB'")->fetchColumn()===7);
        return $db;
    }

    private static function query(PDO $db,string $sql,array $args):\PDOStatement
    {
        $s=$db->prepare($sql);self::check($s->execute($args));return $s;
    }

    private static function lookup(PDO $db,string $room,string $user):?array
    {
        // Match the exact intranet plan contract: one manual membership,
        // one student role assignment, in the identified course context.
        $rows=self::query($db,"SELECT ue.id AS membership,ra.id AS assignment,u.id AS student,c.id AS course,
                e.enrol,r.shortname,ra.component,u.deleted
            FROM mdl_course c JOIN mdl_enrol e ON e.courseid=c.id
            JOIN mdl_user_enrolments ue ON ue.enrolid=e.id JOIN mdl_user u ON u.id=ue.userid
            LEFT JOIN mdl_context ctx ON ctx.contextlevel=50 AND ctx.instanceid=c.id
            LEFT JOIN mdl_role_assignments ra ON ra.contextid=ctx.id AND ra.userid=u.id
            LEFT JOIN mdl_role r ON r.id=ra.roleid
            WHERE BINARY c.shortname=BINARY ? AND BINARY u.username=BINARY ? LIMIT 2 FOR UPDATE",
            [$room,$user])->fetchAll(PDO::FETCH_ASSOC);
        self::check(count($rows)<=1);
        return $rows[0]??null;
    }

    /** Normalize only numeric DB driver representations, not identities or
     * membership attributes. Reuse the owner's canonical receipt validator. */
    public static function sameMembership(string $campus,string $room,array $current,array $expected):bool
    {
        try {
            return TransitionalCourseChangeMoodleCheckpoint::receipt([[$campus,$room,$current]])
                ===TransitionalCourseChangeMoodleCheckpoint::receipt([[$campus,$room,$expected]]);
        } catch (\DomainException) {return false;}
    }

    /** A role without a matching membership can still convey access. Do
     * not certify a room absent just because the membership JOIN is empty. */
    private static function noAccess(PDO $db,string $room,string $user):bool
    {
        return (int)self::query($db,"SELECT EXISTS(SELECT 1 FROM mdl_course c JOIN mdl_enrol e ON e.courseid=c.id
            JOIN mdl_user_enrolments ue ON ue.enrolid=e.id JOIN mdl_user u ON u.id=ue.userid
            WHERE BINARY c.shortname=BINARY ? AND BINARY u.username=BINARY ?)
            OR EXISTS(SELECT 1 FROM mdl_course c JOIN mdl_context ctx ON ctx.contextlevel=50 AND ctx.instanceid=c.id
            JOIN mdl_role_assignments ra ON ra.contextid=ctx.id JOIN mdl_user u ON u.id=ra.userid
            WHERE BINARY c.shortname=BINARY ? AND BINARY u.username=BINARY ?)",[$room,$user,$room,$user])->fetchColumn()===0;
    }

    private static function absent(PDO $db,array $entry):bool
    {
        return (int)self::query($db,'SELECT EXISTS(SELECT 1 FROM mdl_user_enrolments WHERE id=?)
            OR EXISTS(SELECT 1 FROM mdl_role_assignments WHERE id=?)',[$entry['membership'],$entry['assignment']])
            ->fetchColumn()===0;
    }

    public static function finish(array $plan,string $user,bool $acknowledged):array
    {
        self::check(getenv('SIF_ENV')==='development');
        $receipt=TransitionalCourseChangeMoodleCheckpoint::receipt($plan);
        if ($receipt===[]) return [];
        self::check(trim($user)!==''&&strlen($user)<=255);
        $dbs=['CURRENT'=>self::open('CURRENT'),'OLD'=>self::open('OLD')];
        $identities=[];
        foreach ($dbs as $db) {
            $id=$db->query('SELECT @@server_uuid,DATABASE()')->fetch(PDO::FETCH_NUM);
            self::check(is_array($id)&&count($id)===2&&is_string($id[0])&&$id[0]!==''&&is_string($id[1]));
            $key=json_encode($id,JSON_THROW_ON_ERROR);
            self::check(!isset($identities[$key]));$identities[$key]=true;
        }
        // Both campuses are locked/read before any removal. An ambiguous
        // membership in the other campus is not interpreted as absence.
        try {
            foreach ($dbs as $db) self::check($db->beginTransaction());
            $present=[];
            foreach ($plan as $i=>[$campus,$room,$expected]) {
                foreach ($dbs as $name=>$db) {
                    $current=self::lookup($db,$room,$user);
                    if ($name!==$campus) {self::check($current===null&&self::noAccess($db,$room,$user));continue;}
                    if ($current===null) {self::check(self::absent($db,$receipt[$i])&&self::noAccess($db,$room,$user));continue;}
                    self::check(!$acknowledged&&self::sameMembership($campus,$room,$current,$expected));
                    $present[$i]=$current;
                }
            }
            foreach ($present as $i=>$current) {
                $db=$dbs[$plan[$i][0]];
                foreach (['mdl_user_enrolments'=>'membership','mdl_role_assignments'=>'assignment'] as $table=>$field) {
                    $q=self::query($db,"DELETE FROM $table WHERE id=? AND userid=?",[$current[$field],$current['student']]);
                    self::check($q->rowCount()===1&&(int)$db->query('SELECT @@warning_count')->fetchColumn()===0);
                }
            }
            foreach ($receipt as $entry) foreach ($dbs as $name=>$db) {
                self::check(self::lookup($db,$entry['room'],$user)===null&&self::noAccess($db,$entry['room'],$user));
                if ($name===$entry['campus']) self::check(self::absent($db,$entry));
            }
            // Independent DB commits may be interrupted. A later replay
            // checks both exact original IDs; it never removes new identities.
            foreach ($dbs as $db) self::check($db->commit());
            foreach ($dbs as $db) self::check($db->beginTransaction());
            foreach ($receipt as $entry) foreach ($dbs as $name=>$db) {
                self::check(self::lookup($db,$entry['room'],$user)===null&&self::noAccess($db,$entry['room'],$user));
                if ($name===$entry['campus']) self::check(self::absent($db,$entry));
            }
            foreach ($dbs as $db) self::check($db->commit());
            return $receipt;
        } finally {
            foreach ($dbs as $db) if ($db->inTransaction()) $db->rollBack();
        }
    }
}
