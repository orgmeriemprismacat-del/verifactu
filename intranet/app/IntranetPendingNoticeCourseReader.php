<?php
declare(strict_types=1);

require_once __DIR__ . '/ConnexioWeb.php';
require_once __DIR__ . '/IntranetNoticeEconomicPolicy.php';
require_once __DIR__ . '/IntranetPendingNoticeObservationPolicy.php';
require_once __DIR__ . '/IntranetPendingNoticeQaState.php';
require_once __DIR__ . '/PendingCourseNoticeHistory.php';

/**
 * Exact legacy course-reminder audience: curs.ESTAT = 'P' and
 * inscripcions.INSC CURS = '0'. Payment is a separate WEB-first appendix.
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

    private const EDITION_PAGE_SIZE = 60;

    /** Validate the read-only discovery request; the cursor is the last raw edition key. */
    public static function editionFilter(array $input): ?array
    {
        $keys = array_keys($input);
        sort($keys);
        if (($keys !== ['action'] && $keys !== ['action', 'after'])
            || $input['action'] !== 'editions') {
            throw new RuntimeException('NOTICE_EDITION_FILTER_INVALID', 422);
        }
        $after = $input['after'] ?? null;
        if ($after === null) return null;
        if (!is_array($after)) {
            throw new RuntimeException('NOTICE_EDITION_FILTER_INVALID', 422);
        }
        $cursorKeys = array_keys($after);
        sort($cursorKeys);
        if ($cursorKeys !== ['any', 'curs', 'mes']) {
            throw new RuntimeException('NOTICE_EDITION_FILTER_INVALID', 422);
        }
        foreach ($after as $part) {
            if (!is_string($part) || strlen($part) > 128 || preg_match('/[\\x00-\\x1F\\x7F]/', $part)) {
                throw new RuntimeException('NOTICE_EDITION_FILTER_INVALID', 422);
            }
        }
        return $after;
    }

    /** The extra row is only a lookahead, never part of the cursor or the displayed page. */
    public static function editionPage(array $rows): array
    {
        $hasMore = count($rows) > self::EDITION_PAGE_SIZE;
        $rows = array_slice($rows, 0, self::EDITION_PAGE_SIZE);
        $last = $hasMore ? $rows[count($rows) - 1] : null;
        $cursor = $last === null ? null : [
            'any' => $last['any'], 'mes' => $last['mes'], 'curs' => $last['curs'],
        ];
        foreach ($rows as &$row) {
            $row['curs'] = trim($row['curs']);
        }
        unset($row);
        return [
            'editions' => $rows,
            'has_more' => $hasMore,
            'next_after' => $cursor,
            'email_sent' => false,
            'mutation_performed' => false,
        ];
    }

    /** Discover pending course editions in bounded keyset pages, preserving the legacy order. */
    public static function pendingEditions(?array $after = null): array
    {
        $db = new ConnexioWeb();
        try {
            $db->connectarBD();
            $sql = "SELECT CURS, NOM_CURS, COALESCE(`ANY`, ''), COALESCE(MES, ''), DATAI FROM curs
                 WHERE ESTAT='P' AND CURS NOT LIKE '%0%'";
            if ($after !== null) {
                $sql .= " AND (COALESCE(`ANY`, '') > ?
                    OR (COALESCE(`ANY`, '') = ? AND COALESCE(MES, '') > ?)
                    OR (COALESCE(`ANY`, '') = ? AND COALESCE(MES, '') = ? AND CURS > ?))";
            }
            $sql .= " ORDER BY COALESCE(`ANY`, '') ASC, COALESCE(MES, '') ASC, CURS ASC LIMIT 61";
            $stmt = $db->prepare($sql);
            if ($after !== null) {
                $yearAfter = $after['any'];
                $monthAfter = $after['mes'];
                $courseAfter = $after['curs'];
                $stmt->bind_param('ssssss', $yearAfter, $yearAfter, $monthAfter,
                    $yearAfter, $monthAfter, $courseAfter);
            }
            if (!$stmt->execute()) throw new RuntimeException('NOTICE_EDITION_READ_UNAVAILABLE', 503);
            $stmt->bind_result($code, $title, $year, $month, $start);
            $rows = [];
            while (($fetched = $stmt->fetch()) === true) {
                $rows[] = [
                    'curs' => (string) $code,
                    'title' => trim((string) $title),
                    'any' => (string) $year,
                    'mes' => (string) $month,
                    'datai' => (string) $start,
                ];
            }
            if ($fetched === false) {
                throw new RuntimeException('NOTICE_EDITION_RESULT_READ_FAILED', 503);
            }
            $db->closeStmt();
            return self::editionPage($rows);
        } finally {
            $db->desconectarBD();
        }
    }

    public static function listForEdition(array $filter): array
    {
        $db = new ConnexioWeb();
        try {
            $db->connectarBD();
            // Course state and registration state must both be eligible.
            // Positive shared IDPAGs are a separate payment-warning scope.
            $sql = 'SELECT i.ID,i.NOM,i.COGNOMS,i.CORREU,i.CURS,i.`ANY`,i.MES,'
                . 'i.A_PAGAR,i.PAGAMENT,i.IDPAG,i.TIPUS_INSC,i.`INSC CURS`,'
                . 'i.ENTITAT,i.DATA_INSC,i.OBSERVACIONS,i.correu_pendent_inici,'
                . 'c.NOM_CURS,c.DATAI,'
                . 'EXISTS(SELECT 1 FROM inscripcions other_i '
                . 'WHERE i.IDPAG > 0 AND other_i.IDPAG=i.IDPAG AND other_i.ID<>i.ID) AS idpag_shared '
                . 'FROM inscripcions i INNER JOIN curs c '
                . 'ON c.CURS=i.CURS AND c.`ANY`=i.`ANY` AND c.MES=i.MES '
                . "WHERE c.ESTAT='P' AND c.CURS NOT LIKE '%0%' "
                . "AND i.`INSC CURS`='0' AND i.CURS=? AND i.`ANY`=?";
            if ($filter['mes'] !== '') $sql .= ' AND i.MES=?';

            $curs = $filter['curs'];
            $any = $filter['any'];
            $after = $filter['after'];
            $mes = $filter['mes'];
            // Keep the existing ID-only transport cursor, but derive its sort
            // key from the exact eligible scope using the database collation.
            if ($after > 0) {
                $cursorSql = "SELECT COALESCE(i.COGNOMS,''),COALESCE(i.NOM,'') FROM inscripcions i JOIN curs c "
                    . "ON c.CURS=i.CURS AND c.`ANY`=i.`ANY` AND c.MES=i.MES "
                    . "WHERE i.ID=? AND i.CURS=? AND i.`ANY`=? AND i.`INSC CURS`='0' AND c.ESTAT='P' AND c.CURS NOT LIKE '%0%'";
                if ($mes !== '') $cursorSql .= ' AND i.MES=?';
                $cursorStmt = $db->prepare($cursorSql);
                if ($mes === '') $cursorStmt->bind_param('isi',$after,$curs,$any);
                else $cursorStmt->bind_param('isis',$after,$curs,$any,$mes);
                if (!$cursorStmt->execute()) throw new RuntimeException('NOTICE_LIST_WEB_UNAVAILABLE',503);
                $cursorStmt->bind_result($surnameAfter,$nameAfter);
                if ($cursorStmt->fetch() !== true) throw new RuntimeException('NOTICE_LIST_CURSOR_STALE',409);
                // mysqli bound fields are cleared on a subsequent fetch.
                $surnameKey=(string)$surnameAfter; $nameKey=(string)$nameAfter;
                if ($cursorStmt->fetch() !== null) throw new RuntimeException('NOTICE_LIST_CURSOR_STALE',409);
                $db->closeStmt();
                $sql .= " AND (COALESCE(i.COGNOMS,'')>? OR (COALESCE(i.COGNOMS,'')=? AND COALESCE(i.NOM,'')>?)"
                    . " OR (COALESCE(i.COGNOMS,'')=? AND COALESCE(i.NOM,'')=? AND i.ID>?))";
            }
            $sql .= " ORDER BY COALESCE(i.COGNOMS,'') ASC, COALESCE(i.NOM,'') ASC, i.ID ASC LIMIT 31";
            $stmt = $db->prepare($sql);
            if ($after > 0) {
                if ($mes === '') $stmt->bind_param('sisssssi',$curs,$any,$surnameKey,$surnameKey,$nameKey,$surnameKey,$nameKey,$after);
                else $stmt->bind_param('sissssssi',$curs,$any,$mes,$surnameKey,$surnameKey,$nameKey,$surnameKey,$nameKey,$after);
            } elseif ($mes === '') $stmt->bind_param('si',$curs,$any);
            else $stmt->bind_param('sis',$curs,$any,$mes);
            if (!$stmt->execute()) throw new RuntimeException('NOTICE_LIST_WEB_UNAVAILABLE', 503);
            $stmt->bind_result($id, $name, $surname, $email, $course, $year,
                $month, $amountDue, $paid, $idpag, $kind, $academic,
                $entity, $registrationDate, $observations, $notified,
                $courseTitle, $startDate, $shared);
            $rows = [];
            $seen = [];
            while (($fetched = $stmt->fetch()) === true) {
                $id = (int) $id;
                if ($id <= 0 || isset($seen[$id])) {
                    throw new RuntimeException('NOTICE_LIST_ENROLLMENT_NOT_UNIQUE', 409);
                }
                $seen[$id] = true;
                $economic = IntranetNoticeEconomicPolicy::assess($id, [
                    'ID' => $id,
                    'A_PAGAR' => $amountDue,
                    'PAGAMENT' => $paid,
                    'IDPAG' => $idpag,
                    'TIPUS_INSC' => $kind,
                    'ENTITAT' => $entity,
                    'INSC CURS' => $academic,
                    'idpag_shared' => (bool) $shared,
                ]);
                $notificationState = in_array($notified, [null, '', 0, '0'], true)
                    ? 'NOT_SENT' : ((string) $notified === '1' ? 'SENT' : 'REVIEW');
                $isNotified = $notificationState === 'SENT';
                $mayPrepare = $notificationState === 'NOT_SENT';
                $requiresManualPaymentCheck = !in_array($entity, [null, ''], true)
                    || !in_array($kind, [null, '', 'I'], true);
                // Match the original SÍ/NO starting selection: unpaid normal
                // enrollment defaults SÍ, those with money already paid or
                // a paying entity default NO; never auto-select REVIEW.
                $defaultSelected = $mayPrepare && $economic['status'] !== 'REVIEW'
                    && ($economic['payment_state'] !== 'PARTIAL' && $economic['payment_state'] !== 'PAID')
                    && (in_array($entity, [null, ''], true) || (string) $kind === 'R');
                // Show the original recorded payment separately from the
                // commercial/fiscal review decision; never use it to enable payment.
                $recordedPayment = (is_string($paid) || is_int($paid) || (is_float($paid) && is_finite($paid))) &&
                    preg_match('/^-?[0-9]{1,9}(?:\.[0-9]{1,2})?$/D',(string)$paid) ? (string)$paid : null;
                $qaState = IntranetPendingNoticeQaState::read([
                    'course'=>(string)$course,'edition_year'=>(string)$year,
                    'edition_month'=>trim((string)$month),'id_insc'=>$id,
                ]);
                $rows[] = [
                    'id_insc' => $id,
                    'nom' => trim((string) $name),
                    'cognoms' => trim((string) $surname),
                    'correu' => trim((string) $email),
                    'curs' => trim((string) $course),
                    'title' => trim((string) $courseTitle),
                    'data_inici' => trim((string) $startDate),
                    'data_insc' => trim((string) $registrationDate),
                    'observacions' => (string) $observations,
                    'observacions_version' => IntranetPendingNoticeObservationPolicy::version($observations === null ? null : (string)$observations),
                    'any' => (string) $year,
                    'mes' => (string) $month,
                    'already_notified' => $isNotified,
                    'notice_state' => $notificationState,
                    'qa_notice_state' => $qaState,
                    'notice_eligible' => $mayPrepare,
                    'default_notice_selection' => $defaultSelected,
                    'status' => $economic['status'],
                    'payment_state' => $economic['payment_state'],
                    'amount_due' => $economic['amount_due'],
                    'recorded_payment' => $recordedPayment,
                    'payment_instructions_allowed' => $economic['payment_instructions_allowed']
                        && !$requiresManualPaymentCheck,
                    'staff_payment_link_available' => $economic['staff_payment_link_available']
                        && !$requiresManualPaymentCheck,
                    'payment_review_required' => $economic['status'] === 'REVIEW'
                        || $requiresManualPaymentCheck,
                    'reason' => $requiresManualPaymentCheck ? 'PAYER_OR_ENROLLMENT_SPECIAL' : $economic['reason'],
                ];
                if (count($rows) > 30) break;
            }
            if ($fetched === false) {
                throw new RuntimeException('NOTICE_LIST_RESULT_READ_FAILED', 503);
            }
            $db->closeStmt();
            $hasMore = count($rows) > 30;
            $rows = array_slice($rows, 0, 30);
            // Read the original/private response separately from WEB OBSERVACIONS.
            // One snapshot per exact edition, no creation or data mutation on READ.
            $responseGroups=[];
            foreach ($rows as $item) {
                $edition=['ANY'=>$item['any'],'MES'=>$item['mes'],'CURS'=>$item['curs']];
                $key=serialize($edition);
                $responseGroups[$key]['edition']=$edition;
                $responseGroups[$key]['ids'][]=$item['id_insc'];
            }
            $responseViews=[];
            foreach ($responseGroups as $key=>$group) {
                $responseViews[$key]=PendingCourseNoticeHistory::views($group['edition'],$group['ids']);
            }
            foreach ($rows as &$item) {
                $key=serialize(['ANY'=>$item['any'],'MES'=>$item['mes'],'CURS'=>$item['curs']]);
                $item['response']=$responseViews[$key][$item['id_insc']]??null;
            }
            unset($item);

            return [
                'entries' => $rows,
                'has_more' => $hasMore,
                'next_after' => $hasMore ? $rows[count($rows) - 1]['id_insc'] : null,
                'source' => 'WEB_INSCRIPCIONS',
                'course_scope' => 'LEGACY_PENDING_COURSE',
                'email_sent' => false,
                'mutation_performed' => false,
            ];
        } finally {
            $db->desconectarBD();
        }
    }
}

