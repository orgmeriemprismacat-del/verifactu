<?php
declare(strict_types=1);

/** Reviewed adaptation of Intranet::__donarBaixaMoodleNou/Antic. */
final class UsocMoodleCourseWithdrawal
{
    private ?PDO $current;
    private ?PDO $previous;
    private ?Closure $connect;

    public function __construct(PDO|Closure $current, ?PDO $previous=null)
    {
        if ($current instanceof Closure) {
            if ($previous!==null) throw new InvalidArgumentException('Unexpected eager campus connection');
            $this->connect=$current; $this->current=$this->previous=null;
        } else {
            if ($previous===null) throw new InvalidArgumentException('Both campus connections required');
            $this->current=$current; $this->previous=$previous; $this->connect=null;
        }
    }

    private function ensureConnected(): void
    {
        if ($this->connect===null) return;
        [$current,$previous]=($this->connect)();
        if (!$current instanceof PDO || !$previous instanceof PDO)
            throw new RuntimeException('Both campus connections required',503);
        $this->current=$current; $this->previous=$previous; $this->connect=null;
    }

    public function inspectSchema(): void
    {
        $this->ensureConnected();
        foreach ([$this->current,$this->previous] as $db) {
            foreach (['mdl_course'=>['id','shortname'],'mdl_user'=>['id','username'],
                'mdl_enrol'=>['id','enrol','courseid'],'mdl_user_enrolments'=>['id','enrolid','userid'],
                'mdl_context'=>['id','contextlevel','instanceid'],'mdl_role_assignments'=>['id','userid','contextid']] as $table=>$columns) {
                $db->query('SELECT '.implode(',',$columns).' FROM '.$table.' WHERE 1=0');
            }
            foreach (['mdl_user_enrolments','mdl_role_assignments'] as $table) {
                $stmt=$db->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
                $stmt->execute([$table]);
                if ($stmt->fetchColumn() !== 'InnoDB') throw new RuntimeException('Moodle enrollment tables must support transactions',503);
            }
        }
    }

    public function withdraw(string $shortname, string $username): array
    {
        if ($shortname === '' || $username === '') throw new RuntimeException('Missing Moodle course/user identity', 409);
        // Inspect BOTH campuses before the first deletion. A connection/query
        // failure must never be interpreted as an absent enrollment.
        $this->inspectSchema();
        $plans = [];
        foreach (['current'=>$this->current, 'previous'=>$this->previous] as $campus=>$db) {
            $course=$this->one($db,'SELECT id FROM mdl_course WHERE shortname=?',[$shortname]);
            $user=$this->one($db,'SELECT id FROM mdl_user WHERE username=?',[$username]);
            $plans[$campus]=[$db,$course,$user];
        }
        $receipt=[];
        foreach ($plans as $campus=>[$db,$course,$user]) {
            if ($course === null || $user === null) { $receipt[$campus]='ABSENT'; continue; }
            $db->beginTransaction();
            try {
                $enrol=$this->one($db,"SELECT id FROM mdl_enrol WHERE enrol='manual' AND courseid=? FOR UPDATE",[$course['id']]);
                $deleted=0;
                if ($enrol !== null) {
                    $stmt=$db->prepare('DELETE FROM mdl_user_enrolments WHERE enrolid=? AND userid=?');
                    $stmt->execute([$enrol['id'],$user['id']]); $deleted=$stmt->rowCount();
                }
                // Same course-context/user scope as the original adapter.
                $stmt=$db->prepare('DELETE FROM mdl_role_assignments WHERE userid=? AND contextid IN
                    (SELECT id FROM mdl_context WHERE contextlevel=50 AND instanceid=?)');
                $stmt->execute([$user['id'],$course['id']]);
                $db->commit();
                $receipt[$campus]=$deleted > 0 ? 'WITHDRAWN' : 'ABSENT';
            } catch (Throwable $error) {
                if ($db->inTransaction()) $db->rollBack();
                throw new RuntimeException('Moodle withdrawal was not confirmed; retry the same preparation',503,$error);
            }
        }
        return $receipt;
    }

    private function one(PDO $db,string $sql,array $params): ?array
    {
        $stmt=$db->prepare($sql); $stmt->execute($params); $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)>1) throw new RuntimeException('Ambiguous Moodle course, user or manual enrollment',409);
        return $rows[0] ?? null;
    }
}
