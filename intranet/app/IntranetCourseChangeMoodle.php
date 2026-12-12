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
        $engines = $db->query("SELECT COUNT(*) FROM information_schema.tables
            WHERE table_schema=DATABASE() AND table_name IN ('mdl_user_enrolments','mdl_role_assignments')
            AND ENGINE='InnoDB'")->fetch_row();
        if ((int) $engines[0] !== 2) throw new RuntimeException('Moodle sense transaccions', 503);
        return $db;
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

    public function plan(array $source): array
    {
        $plan = [];
        foreach (self::classrooms($source) as $room) {
            foreach (['CURRENT','OLD'] as $campus) {
                $db = $this->connect($campus);
                try {
                    $match = $this->lookup($db, $room, $source['usuari'], false);
                    if ($match !== null) {
                        $plan[] = [$campus, $room, $match];
                        continue 2;
                    }
                } finally {
                    $db->close();
                }
            }
            throw new RuntimeException('Sense matrícula Moodle inequívoca', 409);
        }
        return $plan;
    }

    public function finish(array $plan, string $user): void
    {
        foreach ($plan as [$campus, $room, $expected]) {
            $db = $this->connect($campus);
            try {
                $db->begin_transaction();
                $current = $this->lookup($db, $room, $user, true);
                if ($current === null) {
                    // After a lost ACK, only accept absence of BOTH original rows.
                    $left = $db->execute_query('SELECT
                        EXISTS(SELECT 1 FROM mdl_user_enrolments WHERE id=?) OR
                        EXISTS(SELECT 1 FROM mdl_role_assignments WHERE id=?)',
                        [$expected['membership'], $expected['assignment']])->fetch_row();
                    if ((int) $left[0] !== 0) throw new RuntimeException('Baixa Moodle parcial', 409);
                } else {
                    ksort($current);
                    ksort($expected);
                    if ($current !== $expected) throw new RuntimeException('Matrícula Moodle modificada', 409);
                    foreach (['mdl_user_enrolments'=>'membership','mdl_role_assignments'=>'assignment'] as $table=>$field) {
                        $db->execute_query("DELETE FROM $table WHERE id=? AND userid=?", [$current[$field],$current['student']]);
                        if ($db->affected_rows !== 1) throw new RuntimeException('Conflicte Moodle', 409);
                    }
                }
                $db->commit();
            } catch (Throwable $e) {
                $db->rollback();
                throw $e;
            } finally {
                $db->close();
            }
        }
    }
}
