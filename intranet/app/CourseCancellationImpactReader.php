<?php
declare(strict_types=1);

require_once __DIR__ . '/CourseCancellationPreview.php';
require_once __DIR__ . '/CourseCancellationNextEditions.php';
require_once __DIR__ . '/CourseCancellationNoticeHandoff.php';
require_once __DIR__ . '/CourseCancellationCommercialOwner.php';

/** Candidate WEB read port. Inject DEV SELECT-only PDO, never legacy write credentials.
 * Does not call SIF, resolve fiscal coverage, revoke PAY or send mail. */
final class CourseCancellationImpactReader
{
    public function __construct(private PDO $web) {}

    private function read(string $sql, array $params): array
    {
        $stmt = $this->web->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function cents(mixed $value): int
    {
        $v = (string) $value;
        if (!preg_match('/^(0|[1-9][0-9]{0,9})(?:\.([0-9]{1,2}))?$/D', $v, $m)) {
            throw new RuntimeException('Import WEB no conciliable', 409);
        }
        return (int)$m[1] * 100 + (int)str_pad($m[2] ?? '', 2, '0');
    }

    public function source(int $year, string $month, string $course): array
    {
        if ($year < 2000 || $year > 2100 || !preg_match('/^(0[1-9]|1[0-2])$/D', $month)
            || !preg_match('/^[A-Za-z0-9_-]{1,50}$/D', $course)) {
            throw new InvalidArgumentException('Edició no vàlida', 422);
        }
        if ($this->web->query('SELECT DATABASE()')->fetchColumn() !== 'web_dev') {
            throw new RuntimeException('Lector CUR-010 només WEB DEV', 503);
        }
        $key = [$year,$month,$course];
        $ed = $this->read('SELECT ID_AULA, ESTAT, DATAI, DATAF, HORES, `ANY`, MES, CURS FROM curs WHERE `ANY`=? AND MES=? AND CURS=?', $key);
        if (count($ed)!==1 || [(string)$ed[0]['ANY'],str_pad((string)$ed[0]['MES'],2,'0',STR_PAD_LEFT),(string)$ed[0]['CURS']]!==[(string)$year,$month,$course]) {
            throw new RuntimeException('Edició absent, ambigua o identitat no exacta',409);
        }
        $rooms = $this->read('SELECT AULA, ID_CUHO FROM aula WHERE ID_AULA=? ORDER BY AULA, ID_CUHO', [$ed[0]['ID_AULA']]);
        $legacy = $this->read('SELECT AULA, ID_CUHO, CASE WHEN DNI_TUTOR IS NULL OR DNI_TUTOR=\'0\' THEN 0 ELSE 1 END AS tutor_assigned, codi_udg FROM cursos WHERE `ANY`=? AND MES=? AND CURS=? ORDER BY AULA, ID_CUHO', $key);
        $tutors = $this->read("SELECT DISTINCT p.NOM, p.COGNOMS, a.AULA FROM curs c INNER JOIN aula a ON a.ID_AULA=c.ID_AULA INNER JOIN rel_cuho r ON a.ID_CUHO=r.ID_CUHO INNER JOIN honoraris h ON r.ID_HONO=h.ID INNER JOIN personal p ON h.DNI_TUTOR=p.DNI WHERE c.`ANY`=? AND c.MES=? AND c.CURS=? AND h.PERFIL='tutor' AND p.ESTAT=1 ORDER BY a.AULA,p.NOM,p.COGNOMS", $key);
        $noticeTutors=$this->read("SELECT DISTINCT p.DNI AS id,p.NOM AS name,p.COGNOMS AS surname,p.MAIL_PRISMA AS corporate_email,p.MAIL_PERSONAL AS personal_email FROM aula a JOIN rel_cuho r ON a.ID_CUHO=r.ID_CUHO JOIN honoraris h ON r.ID_HONO=h.ID JOIN personal p ON h.DNI_TUTOR=p.DNI WHERE a.ID_AULA=? AND a.AULA='A' AND h.PERFIL='tutor' AND p.ESTAT=1",[$ed[0]['ID_AULA']]);
        // Keep contact digests private; the public view still uses the
        // display-only tutors above. Bind the frozen set to the preview.
        $noticeScope=CourseCancellationNoticeHandoff::tutorScope($noticeTutors);
        $futureStatus='SELECTED';
        try {
            $future=CourseCancellationNextEditions::read($this->web,$year,$month,$course,(string)$ed[0]['HORES']);
        } catch (DomainException $e) {
            // Distinguish invalid configuration from valid no alternatives.
            // Hold the communication until the owner resolves REVIEW.
            $future=[]; $futureStatus='REVIEW';
        }
        $enrollments = [];
        foreach ($this->read('SELECT i.ID, i.`INSC CURS` AS state, i.A_PAGAR, i.PAGAMENT, i.FACTURA_RELACIONADA, i.IDPAG, i.TIPUS_INSC, i.TIPUS_DESC, i.USOC_PAYMENT_MODEL, i.GENERAT, i.OBSERVACIONS, (SELECT COUNT(*) FROM inscripcions o WHERE o.IDPAG=i.IDPAG) AS members, (SELECT COUNT(*) FROM regal g WHERE g.USAT=i.ID) AS gifts FROM inscripcions i WHERE i.`ANY`=? AND i.MES=? AND i.CURS=? AND (i.`INSC CURS` IS NULL OR UPPER(i.`INSC CURS`)<>\'D\') ORDER BY i.ID', $key) as $row) {
            $row['historical_change']=CourseCancellationCommercialOwner::historicalChange($this->web,$row);
            $enrollments[] = ['id'=>(int)$row['ID'], 'state'=>(string)$row['state'],
                'web_paid_cents'=>self::cents($row['PAGAMENT']), 'web_due_cents'=>self::cents($row['A_PAGAR']),
                'invoice_hint'=>!in_array(trim((string)$row['FACTURA_RELACIONADA']),['','0'],true),
                'payment_link_hint'=>!in_array(trim((string)$row['IDPAG']),['','0'],true),
                'commercial_owner'=>in_array((string)$row['GENERAT'],['1','2'],true)?'CERTIFICATE_REVIEW':(CourseCancellationCommercialOwner::specialist($row)??'ORDINARY')];
        }
        return ['edition'=>['key'=>implode(':',$key),'state'=>(string)$ed[0]['ESTAT'],
            'start'=>(string)$ed[0]['DATAI'],'end'=>(string)$ed[0]['DATAF']],
            'rooms'=>$rooms,'legacy_rooms'=>$legacy,'tutors'=>$tutors,'notice_tutors'=>$noticeScope,'future_editions'=>$future,'future_editions_status'=>$futureStatus,'enrollments'=>$enrollments];
    }
}
