<?php
declare(strict_types=1);

require_once __DIR__ . '/ConnexioWeb.php';
require_once __DIR__ . '/IntranetNoticeEconomicPolicy.php';

/**
 * Paginated, SELECT-only edition list for the original course-reminder screen.
 * Only a specific course/year is readable; no unbounded user search.
 * The payment status is the same WEB-first policy as the one-enrollment preview.
 */
final class IntranetPendingNoticeCourseReader
{
    public static function filter(array $input): array
    {
        $keys = array_keys($input);
        sort($keys);
        if ($keys !== ['action', 'after', 'any', 'curs', 'mes']
            || $input['action'] !== 'list') {
            throw new RuntimeException('NOTICE_LIST_FILTER_INVALID', 422);
        }
        $curs = $input['curs'];
        $any = $input['any'];
        $mes = $input['mes'];
        $after = $input['after'];
        if (!is_string($curs) || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,31}$/D', $curs) !== 1
            || (!is_int($any) && !is_string($any))
            || preg_match('/^20[0-9]{2}$/D', (string) $any) !== 1
            || (!is_string($mes) || ($mes !== ''
                && preg_match('/^[A-Za-z0-9._-]{1,24}$/D', $mes) !== 1))
            || (!is_int($after) && !is_string($after))
            || preg_match('/^(0|[1-9][0-9]{0,9})$/D', (string) $after) !== 1
            || (float) $after > 2147483647) {
            throw new RuntimeException('NOTICE_LIST_FILTER_INVALID', 422);
        }
        return ['curs' => $curs, 'any' => (int) $any, 'mes' => $mes, 'after' => (int) $after];
    }

    public static function listForEdition(array $filter): array
    {
        $db = new ConnexioWeb();
        try {
            $db->connectarBD();
            // ID-based keyset pagination is stable across concurrent registrations.
            // The correlated EXISTS rejects shared IDPAG without requesting a
            // person-wide SIF read or performing N extra queries per page.
            $sql = 'SELECT i.ID,i.NOM,i.COGNOMS,i.CORREU,i.CURS,i.`ANY`,i.MES,'
                . 'i.A_PAGAR,i.PAGAMENT,i.IDPAG,i.TIPUS_INSC,i.`INSC CURS`,'
                . 'EXISTS(SELECT 1 FROM inscripcions other_i '
                . 'WHERE i.IDPAG > 0 AND other_i.IDPAG=i.IDPAG AND other_i.ID<>i.ID) AS idpag_shared '
                . 'FROM inscripcions i WHERE i.CURS=? AND i.`ANY`=? AND i.ID>?';
            if ($filter['mes'] !== '') $sql .= ' AND i.MES=?';
            $sql .= ' ORDER BY i.ID ASC LIMIT 31';

            $stmt = $db->prepare($sql);
            $curs = $filter['curs'];
            $any = $filter['any'];
            $after = $filter['after'];
            $mes = $filter['mes'];
            if ($mes === '') $stmt->bind_param('sii', $curs, $any, $after);
            else $stmt->bind_param('siis', $curs, $any, $after, $mes);
            if (!$stmt->execute()) throw new RuntimeException('NOTICE_LIST_WEB_UNAVAILABLE', 503);
            $stmt->bind_result($id, $name, $surname, $email, $course, $year,
                $month, $amountDue, $paid, $idpag, $kind, $academic, $shared);
            $rows = [];
            while ($stmt->fetch()) {
                $id = (int) $id;
                $economic = IntranetNoticeEconomicPolicy::assess($id, [
                    'ID' => $id,
                    'A_PAGAR' => $amountDue,
                    'PAGAMENT' => $paid,
                    'IDPAG' => $idpag,
                    'TIPUS_INSC' => $kind,
                    'INSC CURS' => $academic,
                    'idpag_shared' => (bool) $shared,
                ]);
                $rows[] = [
                    'id_insc' => $id,
                    'nom' => trim((string) $name),
                    'cognoms' => trim((string) $surname),
                    'correu' => trim((string) $email),
                    'curs' => trim((string) $course),
                    'any' => (string) $year,
                    'mes' => (string) $month,
                    'status' => $economic['status'],
                    'payment_state' => $economic['payment_state'],
                    'amount_due' => $economic['amount_due'],
                    'payment_instructions_allowed' => $economic['payment_instructions_allowed'],
                    'staff_payment_link_available' => $economic['staff_payment_link_available'],
                    'reason' => $economic['reason'],
                ];
                if (count($rows) > 30) break;
            }
            $db->closeStmt();
            $hasMore = count($rows) > 30;
            $rows = array_slice($rows, 0, 30);
            return [
                'entries' => $rows,
                'has_more' => $hasMore,
                'next_after' => $hasMore ? $rows[count($rows)-1]['id_insc'] : null,
                'source' => 'WEB_INSCRIPCIONS',
                'email_sent' => false,
                'mutation_performed' => false,
            ];
        } finally {
            $db->desconectarBD();
        }
    }
}
