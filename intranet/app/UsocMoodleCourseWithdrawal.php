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
                if ($db->query('SELECT '.implode(',',$columns).' FROM '.$table.' WHERE 1=0')===false)
                    throw new RuntimeException('Moodle schema unavailable',503);
            }
            foreach (['mdl_user_enrolments','mdl_role_assignments'] as $table) {
                $stmt=$this->query($db,'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$table]);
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
            $enrol=$course!==null&&$user!==null
                ?$this->one($db,"SELECT id FROM mdl_enrol WHERE enrol='manual' AND courseid=?",[$course['id']]):null;
            $plans[$campus]=[$db,$course,$user,$enrol];
        }
        $receipt=[];
        foreach ($plans as $campus=>[$db,$course,$user,$enrol]) {
            if ($db->inTransaction()||$db->beginTransaction()!==true)
                throw new RuntimeException('Moodle withdrawal transaction unavailable',503);
            try {
                if ($this->one($db,'SELECT id FROM mdl_course WHERE shortname=? FOR UPDATE',[$shortname])!==$course
                    || $this->one($db,'SELECT id FROM mdl_user WHERE username=? FOR UPDATE',[$username])!==$user)
                    throw new RuntimeException('Moodle course or user changed',409);
                if ($course===null||$user===null) {
                    if ($db->commit()!==true||$db->inTransaction()) throw new RuntimeException('Moodle absence not confirmed');
                    $receipt[$campus]='ABSENT';
                    continue;
                }
                if ($this->one($db,"SELECT id FROM mdl_enrol WHERE enrol='manual' AND courseid=? FOR UPDATE",[$course['id']])!==$enrol)
                    throw new RuntimeException('Moodle manual enrollment changed',409);
                $deleted=0;
                if ($enrol !== null) {
                    $stmt=$this->query($db,'DELETE FROM mdl_user_enrolments WHERE enrolid=? AND userid=?',[$enrol['id'],$user['id']]);
                    $deleted=$stmt->rowCount();
                    if ($this->query($db,'SELECT id FROM mdl_user_enrolments WHERE enrolid=? AND userid=? LIMIT 1',[$enrol['id'],$user['id']])->fetchColumn()!==false)
                        throw new RuntimeException('Moodle manual enrollment remains');
                }
                // Same course-context/user scope as the original adapter.
                $where='WHERE userid=? AND contextid IN
                    (SELECT id FROM mdl_context WHERE contextlevel=50 AND instanceid=?)';
                $args=[$user['id'],$course['id']];
                $deleted+=$this->query($db,'DELETE FROM mdl_role_assignments '.$where,$args)->rowCount();
                if ($this->query($db,'SELECT id FROM mdl_role_assignments '.$where.' LIMIT 1',$args)->fetchColumn()!==false)
                    throw new RuntimeException('Moodle course role remains');
                if ($db->commit()!==true||$db->inTransaction()) throw new RuntimeException('Moodle commit not confirmed');
                $receipt[$campus]=$deleted > 0 ? 'WITHDRAWN' : 'ABSENT';
            } catch (Throwable $error) {
                if ($db->inTransaction()) $db->rollBack();
                throw new RuntimeException('Moodle withdrawal was not confirmed; retry the same preparation',503,$error);
            }
        }
        return $receipt;
    }

    private function query(PDO $db,string $sql,array $params):PDOStatement
    {
        $stmt=$db->prepare($sql);
        if (!$stmt||$stmt->execute($params)!==true) throw new RuntimeException('Moodle query not confirmed',503);
        return $stmt;
    }

    private function one(PDO $db,string $sql,array $params): ?array
    {
        $rows=$this->query($db,$sql,$params)->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)>1) throw new RuntimeException('Ambiguous Moodle course, user or manual enrollment',409);
        return $rows[0] ?? null;
    }
}
