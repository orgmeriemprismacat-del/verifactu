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

    /** UC071 read only: check native campus memberships without running a
     * preparation, creating an ACK or authorizing its deletion. */
    private static function reviewEligible(array $source):bool
    {
        $context=$source['original_context']??[];
        $access=$source['academic_review']??[];
        return ($source['kind']??null)==='I'&&($source['shared_idpag']??null)===false
            &&($source['gift_relation']??null)===false&&($source['idpag_present']??null)===true
            &&($source['context_unavailable']??false)===false&&($context['event']??false)===false
            &&in_array($source['state']??null,['1','M'],true)
            &&is_bool($access['open_classroom']??null)
            &&in_array($source['change_progress']??null,[null,'UNAVAILABLE'],true);
    }

    private static function reviewScopeMatches(array $row,array $source,string $dni):bool
    {
        return (int)($row['ID']??0)===$source['id']&&($row['DNI']??null)===$dni
            &&(int)($row['ANY']??0)===$source['year']&&($row['MES']??null)===$source['month']
            &&($row['CURS']??null)===$source['course']&&(string)($row['Grup']??'')===$source['group']
            &&($row['state']??null)===$source['state']&&($row['TIPUS_INSC']??null)==='I'
            &&(int)($row['IDPAG']??0)>0&&in_array($row['PERENNE']??null,['0','1'],true)
            &&($row['PERENNE']==='1')===$source['academic_review']['open_classroom']
            &&preg_match('/^[1-9][0-9]{0,18}$/D',(string)($row['usuari']??''))===1
            &&($row['conflict']??null)===false&&($row['shared']??null)===false&&($row['gift']??null)===false;
    }

    private static function reviewScope(ConnexioWeb $web,int $id,string $dni):?array
    {
        // The account belongs to the selected WEB person. A shared username
        // across different identities is never sufficient even for a read.
        $stmt=$web->prepareIndependent("SELECT i.ID,i.DNI,i.ANY,i.MES,i.CURS,i.Grup,
            i.`INSC CURS`,i.PERENNE,i.USUARI,i.TIPUS_INSC,i.IDPAG,
            EXISTS(SELECT 1 FROM inscripcions o WHERE o.USUARI=i.USUARI
                AND (o.DNI IS NULL OR BINARY o.DNI<>BINARY i.DNI)),
            EXISTS(SELECT 1 FROM inscripcions m WHERE m.IDPAG=i.IDPAG AND m.ID<>i.ID),
            EXISTS(SELECT 1 FROM regal r WHERE r.USAT=i.ID)
            FROM inscripcions i WHERE i.ID=? AND BINARY i.DNI=BINARY ? LIMIT 2");
        if (!$stmt instanceof mysqli_stmt) throw new RuntimeException('Lectura WEB no disponible',503);
        try {
            if (!$stmt->bind_param('is',$id,$dni)||!$stmt->execute()||!$stmt->store_result())
                throw new RuntimeException('Lectura WEB no disponible',503);
            if ($stmt->num_rows!==1) return null;
            if (!$stmt->bind_result($found,$owner,$year,$month,$course,$group,$state,$open,$user,$kind,$idpag,$conflict,$shared,$gift)
                ||$stmt->fetch()!==true) throw new RuntimeException('Lectura WEB incompleta',503);
            return ['ID'=>(int)$found,'DNI'=>(string)$owner,'ANY'=>(int)$year,'MES'=>(string)$month,
                'CURS'=>(string)$course,'Grup'=>(string)$group,'state'=>(string)$state,
                'PERENNE'=>(string)$open,'usuari'=>(string)$user,'TIPUS_INSC'=>(string)$kind,
                'IDPAG'=>(int)$idpag,'conflict'=>(string)$conflict!=='0',
                'shared'=>(string)$shared!=='0','gift'=>(string)$gift!=='0'];
        } finally {$stmt->close();}
    }

    public function reviewSource(ConnexioWeb $web,array $source,string $dni):string
    {
        if (!self::reviewEligible($source)) return 'NOT_APPLICABLE';
        if (getenv('SIF_ENV')!=='development') return 'UNAVAILABLE';
        try {
            $scope=self::reviewScope($web,$source['id'],$dni);
            if ($scope===null||!self::reviewScopeMatches($scope,$source,$dni)) return 'REVIEW';
            // The very same native read-only plan used by the executor checks
            // both configured campuses and the original manual student role.
            $plan=$this->plan($scope);
            $expected=self::classrooms($scope);
            if (!$expected||array_column($plan,1)!==$expected) return 'REVIEW';
            foreach ($plan as $entry) if (!self::sameMembership($entry[2],$entry[2])) return 'REVIEW';
            if (self::reviewScope($web,$source['id'],$dni)!==$scope) return 'REVIEW';
            // Do not return an ID, username, room, plan or a claim of active
            // login: this verifies a unique native enrollment and role only.
            return 'VERIFIED';
        } catch (Throwable $error) {
            error_log('INTRA_UC071_MOODLE_READ class='.get_class($error).' code='.(int)$error->getCode());
            return $error instanceof RuntimeException&&$error->getCode()===409?'REVIEW':'UNAVAILABLE';
        }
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
