<?php
declare(strict_types=1);

require_once __DIR__ . '/ConnexioMoodle.php';
require_once __DIR__ . '/ConnexioMoodleAntic.php';

/** Private DEV adapter. Resolve the original manual enrolment before closing WEB. */
final class IntranetCourseChangeMoodle
{
    public static function classrooms(array $row): array
    {
        $state = (string) $row['state'];
        $rooms = [];
        if (in_array($state, ['1', 'M'], true)) {
            if (trim((string) $row['Grup']) === '') throw new RuntimeException('Grup desconegut', 409);
            $rooms[] = $row['ANY'] . $row['CURS'] . $row['MES'] . $row['Grup'];
        }
        if ((string) $row['PERENNE'] === '1') {
            if ($state === '0') throw new RuntimeException('Aula oberta inconsistent', 409);
            $rooms[] = (string) $row['CURS'];
        }
        if ($rooms && trim((string) $row['usuari']) === '') throw new RuntimeException('Usuari Moodle absent', 409);
        return $rooms;
    }

    private function connect(string $campus): mysqli
    {
        if (getenv('SIF_ENV') !== 'development') throw new RuntimeException('Entorn incorrecte', 403);
        $legacy = match ($campus) {
            'CURRENT' => new ConnexioMoodle(),
            'OLD' => new ConnexioMoodleAntic(),
        };
        // Require an explicit private DEV database binding. Never infer it from WEB.
        $expected = getenv('INTRA_MOODLE_' . $campus . '_DEV_DATABASE');
        if (!$expected || $expected !== $legacy->nomBD || !preg_match('/(?:^|_)dev(?:_|$)/i', $expected)) throw new RuntimeException('Moodle DEV sense verificar', 503);
        $legacy->connectarBD();
        $db = $legacy->connexio;
        try {
            $engines = $db->query("SELECT COUNT(*) FROM information_schema.tables
                WHERE table_schema=DATABASE() AND table_name IN ('mdl_user_enrolments','mdl_role_assignments')
                AND ENGINE='InnoDB'")->fetch_row();
            if ((int) ($engines[0]??0) !== 2) throw new RuntimeException('Moodle sense transaccions', 503);
            return $db;
        } catch (Throwable $e) { $db->close(); throw $e; }
    }

    private function lookup(mysqli $db, string $room, string $user, bool $lock): ?array
    {
        $sql = "SELECT ue.id AS membership, ra.id AS assignment, u.id AS student, c.id AS course,
                e.enrol, r.shortname, ra.component, u.deleted
            FROM mdl_course c JOIN mdl_enrol e ON e.courseid=c.id
            JOIN mdl_user_enrolments ue ON ue.enrolid=e.id
            JOIN mdl_user u ON u.id=ue.userid
            LEFT JOIN mdl_context ctx ON ctx.contextlevel=50 AND ctx.instanceid=c.id
            LEFT JOIN mdl_role_assignments ra ON ra.contextid=ctx.id AND ra.userid=u.id
            LEFT JOIN mdl_role r ON r.id=ra.roleid
            WHERE BINARY c.shortname=BINARY ? AND BINARY u.username=BINARY ? LIMIT 2";
        $rows = $db->execute_query($sql . ($lock ? ' FOR UPDATE' : ''), [$room,$user])->fetch_all(MYSQLI_ASSOC);
        if (!$rows) return null;
        $r = $rows[0];
        if (count($rows) !== 1 || $r['enrol'] !== 'manual' || $r['shortname'] !== 'student'
            || $r['component'] !== '' || (int) $r['deleted'] !== 0) {
            throw new RuntimeException('Revisar matrícula o rols Moodle', 409);
        }
        return $r;
    }

    private function noAccess(mysqli $db,string $room,string $user):bool
    {
        $row=$db->execute_query("SELECT EXISTS(SELECT 1 FROM mdl_course c JOIN mdl_enrol e ON e.courseid=c.id
            JOIN mdl_user_enrolments ue ON ue.enrolid=e.id JOIN mdl_user u ON u.id=ue.userid
            WHERE BINARY c.shortname=BINARY ? AND BINARY u.username=BINARY ?)
            OR EXISTS(SELECT 1 FROM mdl_course c JOIN mdl_context ctx ON ctx.contextlevel=50 AND ctx.instanceid=c.id
            JOIN mdl_role_assignments ra ON ra.contextid=ctx.id JOIN mdl_user u ON u.id=ra.userid
            WHERE BINARY c.shortname=BINARY ? AND BINARY u.username=BINARY ?)",[$room,$user,$room,$user])->fetch_row();
        return count($row)===1&&(int)$row[0]===0;
    }

    public function plan(array $source): array
    {
        $plan = [];
        foreach (self::classrooms($source) as $room) {
            $matches=[];
            foreach (['CURRENT','OLD'] as $campus) {
                $db = $this->connect($campus);
                try {
                    $match = $this->lookup($db, $room, $source['usuari'], false);
                    if ($match !== null) $matches[]=[$campus,$room,$match];
                    elseif (!$this->noAccess($db,$room,$source['usuari']))
                        throw new RuntimeException('Rol Moodle sense matrícula inequívoca',409);
                } finally {
                    $db->close();
                }
            }
            if (count($matches)!==1) throw new RuntimeException('Sense matrícula Moodle inequívoca',409);
            $plan[]=$matches[0];
        }
        return $plan;
    }

    /** REGAL must not choose one of two possible campus memberships.
     * Both configured native campuses are checked; ambiguity is REVIEW. */
    public function planUnique(array $source): array
    {
        $plan=[];
        foreach(self::classrooms($source) as $room){
            $matches=[];
            foreach(['CURRENT','OLD'] as $campus){
                $db=$this->connect($campus);
                try {
                    $match=$this->lookup($db,$room,(string)$source['usuari'],false);
                    if($match!==null)$matches[]=[$campus,$room,$match];
                }finally{$db->close();}
            }
            if(count($matches)!==1)throw new RuntimeException('Matrícula Moodle ambigua o absent',409);
            $plan[]=$matches[0];
        }
        return $plan;
    }

    /** Do not remove a membership if another campus has acquired the same room. */
    public function assertOtherCampusAbsent(array $plan,string $user):void
    {
        self::assertPlan($plan,$user);
        foreach($plan as [$campus,$room,$expected]){
            $db=$this->connect($campus==='CURRENT'?'OLD':'CURRENT');
            try{
                if($this->lookup($db,$room,$user,false)!==null)
                    throw new RuntimeException('Accés Moodle en dos campus',409);
            }finally{$db->close();}
        }
    }

    /** MySQL drivers and persisted JSON can represent the same positive ID
     * as string or int. Compare exact canonical IDs, not PHP transport types. */
    public static function sameMembership(array $current,array $expected): bool
    {
        $fields=['membership','assignment','student','course','enrol','shortname','component','deleted'];
        foreach ([$current,$expected] as $entry) {
            if (count($entry)!==count($fields)||array_diff($fields,array_keys($entry))) return false;
            foreach (['membership','assignment','student','course'] as $field)
                if ((!is_int($entry[$field])&&!is_string($entry[$field]))
                    || !preg_match('/^[1-9][0-9]{0,18}$/D',(string)$entry[$field])) return false;
            if ($entry['enrol']!=='manual'||$entry['shortname']!=='student'||$entry['component']!==''
                || !in_array($entry['deleted'],[0,'0'],true)) return false;
        }
        foreach ($fields as $field) if ((string)$current[$field] !== (string)$expected[$field]) return false;
        return true;
    }

    private static function assertPlan(array $plan,string $user):void
    {
        if (getenv('SIF_ENV')!=='development') throw new RuntimeException('Entorn incorrecte',403);
        if (!array_is_list($plan)||count($plan)>2||($plan!==[]&&trim($user)===''))
            throw new RuntimeException('Pla Moodle invàlid',409);
        $seen=[];
        foreach ($plan as $entry) {
            if (!is_array($entry)||!array_is_list($entry)||count($entry)!==3
                ||!in_array($entry[0],['CURRENT','OLD'],true)||!is_string($entry[1])||trim($entry[1])===''
                ||isset($seen[$entry[1]])||!is_array($entry[2]))
                throw new RuntimeException('Pla Moodle ambigu',409);
            if (!self::sameMembership($entry[2],$entry[2])) throw new RuntimeException('Matrícula Moodle no admissible',409);
            $seen[$entry[1]]=true;
        }
    }

    /** Existing executor plus independent post-commit readback. On an
     * acknowledged replay no deletion is allowed, even if access reappeared.
     * The paid owner supplies the exact durable plan and the private user.
     */
    public function finishVerified(array $plan,string $user,bool $acknowledged):array
    {
        self::assertPlan($plan,$user);
        foreach ($plan as [$campus,$room,$expected]) {
            $other=$this->connect($campus==='CURRENT'?'OLD':'CURRENT');
            try {
                if ($this->lookup($other,$room,$user,false)!==null||!$this->noAccess($other,$room,$user))
                    throw new RuntimeException('Accés Moodle ambigu entre campus',409);
            } finally { $other->close(); }
        }
        if (!$acknowledged) $this->finish($plan,$user);
        $confirmed=[];
        foreach ($plan as [$campus,$room,$expected]) {
            $db=$this->connect($campus);
            try {
                if (!$db->begin_transaction()) throw new RuntimeException('Lectura Moodle no disponible',409);
                if ($this->lookup($db,$room,$user,true)!==null||!$this->noAccess($db,$room,$user))
                    throw new RuntimeException('Accés Moodle encara present',409);
                $left=$db->execute_query('SELECT
                    EXISTS(SELECT 1 FROM mdl_user_enrolments WHERE id=?) OR
                    EXISTS(SELECT 1 FROM mdl_role_assignments WHERE id=?)',
                    [$expected['membership'],$expected['assignment']])->fetch_row();
                if (count($left)!==1||(int)$left[0]!==0||!$db->commit())
                    throw new RuntimeException('Absència Moodle no acreditada',409);
                $confirmed[]=['campus'=>$campus,'room'=>$room,'membership'=>(string)$expected['membership'],
                    'assignment'=>(string)$expected['assignment'],'student'=>(string)$expected['student'],
                    'course'=>(string)$expected['course']];
            } catch (Throwable $e) {
                try { $db->rollback(); } catch (Throwable) {}
                throw $e;
            } finally { $db->close(); }
        }
        return $confirmed;
    }

    public function finish(array $plan, string $user): void
    {
        self::assertPlan($plan,$user);
        foreach ($plan as [$campus, $room, $expected]) {
            $db = $this->connect($campus);
            try {
                if (!$db->begin_transaction()) throw new RuntimeException('Transacció Moodle no disponible',409);
                $current = $this->lookup($db, $room, $user, true);
                if ($current === null) {
                    // After a lost ACK, only accept absence of BOTH original rows.
                    $left = $db->execute_query('SELECT
                        EXISTS(SELECT 1 FROM mdl_user_enrolments WHERE id=?) OR
                        EXISTS(SELECT 1 FROM mdl_role_assignments WHERE id=?)',
                        [$expected['membership'], $expected['assignment']])->fetch_row();
                    if ((int) $left[0] !== 0||!$this->noAccess($db,$room,$user)) throw new RuntimeException('Baixa Moodle parcial', 409);
                } else {
                    if (!self::sameMembership($current,$expected)) throw new RuntimeException('Matrícula Moodle modificada', 409);
                    foreach (['mdl_user_enrolments'=>'membership','mdl_role_assignments'=>'assignment'] as $table=>$field) {
                        $db->execute_query("DELETE FROM $table WHERE id=? AND userid=?", [$current[$field],$current['student']]);
                        if ($db->affected_rows !== 1 || $db->warning_count) throw new RuntimeException('Conflicte Moodle', 409);
                    }
                }
                if (!$db->commit()) throw new RuntimeException('Confirmació Moodle incerta',409);
            } catch (Throwable $e) {
                $db->rollback();
                throw $e;
            } finally {
                $db->close();
            }
        }
    }
}
