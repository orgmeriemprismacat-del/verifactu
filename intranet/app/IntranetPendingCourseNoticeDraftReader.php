<?php
declare(strict_types=1);
require_once __DIR__ . '/ConnexioWeb.php';
require_once __DIR__ . '/IntranetNoticeEconomicPolicy.php';
require_once __DIR__ . '/IntranetPendingCourseMailComposer.php';

/**
 * Re-read the original enrollment + pending course before composing a draft.
 * The staff browser is NOT trusted for names, recipients, payment or edition.
 */
final class IntranetPendingCourseNoticeDraftReader
{
    public static function draft(int $idInsc): array
    {
        if ($idInsc <= 0) throw new RuntimeException('NOTICE_DRAFT_ID_INVALID', 422);
        $db = new ConnexioWeb();
        try {
            $db->connectarBD();
            $stmt = $db->prepare(
                'SELECT i.ID,i.NOM,i.COGNOMS,i.CORREU,i.CURS,i.`ANY`,i.MES,'
                . 'i.A_PAGAR,i.PAGAMENT,i.IDPAG,i.TIPUS_INSC,i.`INSC CURS`,'
                . 'i.ENTITAT,i.correu_pendent_inici,c.NOM_CURS,c.DATAI,c.ESTAT,'
                . 'EXISTS(SELECT 1 FROM inscripcions other_i WHERE i.IDPAG>0 '
                . 'AND other_i.IDPAG=i.IDPAG AND other_i.ID<>i.ID) AS idpag_shared '
                . 'FROM inscripcions i INNER JOIN curs c '
                . 'ON c.CURS=i.CURS AND c.`ANY`=i.`ANY` AND c.MES=i.MES '
                . 'WHERE i.ID=? LIMIT 2'
            );
            $stmt->bind_param('i', $idInsc);
            if (!$stmt->execute()) throw new RuntimeException('NOTICE_DRAFT_WEB_READ_FAILED', 503);
            $stmt->store_result();
            if ($stmt->num_rows !== 1) throw new RuntimeException('NOTICE_DRAFT_AMBIGUOUS_OR_ABSENT', 409);
            $stmt->bind_result($id, $name, $surname, $mail, $course, $year, $month,
                $due, $paid, $idpag, $kind, $academic, $entity, $noticeState,
                $courseTitle, $startDate, $courseStatus, $shared);
            if (!$stmt->fetch()) throw new RuntimeException('NOTICE_DRAFT_WEB_READ_FAILED', 503);
            $db->closeStmt();
            $row = [
                'ID'=>(int)$id, 'NOM'=>$name, 'COGNOMS'=>$surname, 'CORREU'=>$mail,
                'CURS'=>$course, 'ANY'=>$year, 'MES'=>$month,
                'A_PAGAR'=>$due, 'PAGAMENT'=>$paid, 'IDPAG'=>$idpag,
                'TIPUS_INSC'=>$kind, 'INSC CURS'=>$academic, 'ENTITAT'=>$entity,
                'correu_pendent_inici'=>$noticeState, 'NOM_CURS'=>$courseTitle,
                'DATAI'=>$startDate, 'ESTAT'=>$courseStatus,
                'idpag_shared'=>(bool)$shared,
            ];
            // Does not invoke SMTP, issue a token, mutate a WEB row, or
            // assume a student/teacher sender. This is strictly a preview.
            $draft = IntranetPendingCourseMailComposer::composeIndividual($row);
            $economic = IntranetNoticeEconomicPolicy::assess($idInsc, $row);
            $otherPayer = !in_array($entity, [null,''], true)
                || !in_array($kind, [null,'','I'], true);
            $requiresReview = $economic['status']==='REVIEW' || $otherPayer;
            $needsLink = !$requiresReview
                && $economic['payment_instructions_allowed']===true;
            $draft['payment'] = [
                'status'=>$economic['status'],
                'amount_due'=>$economic['amount_due'],
                'append_payment_instructions'=>$needsLink,
                'requires_staff_review'=>$requiresReview,
                'validated_checkout_url_available'=>false,
            ];
            $draft['mail_ready'] = !$needsLink && !$requiresReview;
            $draft['email_sent'] = false;
            return $draft;
        } finally {
            $db->desconectarBD();
        }
    }
}
