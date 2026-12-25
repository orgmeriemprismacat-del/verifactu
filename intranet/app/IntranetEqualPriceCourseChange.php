<?php
declare(strict_types=1);

require_once __DIR__ . '/IntranetStudentConsultationAccess.php';
require_once __DIR__ . '/IntranetPaymentLinkAuthorization.php';
require_once __DIR__ . '/IntranetTransitionalCourseChangeReader.php';
require_once __DIR__ . '/IntranetCourseChangeMoodle.php';
require_once __DIR__ . '/LegacyConnexioWeb.php';
require_once __DIR__ . '/IntranetCourseChangeProgress.php';
require_once __DIR__ . '/IntranetCourseChangeEconomicEvidence.php';
require_once __DIR__ . '/IntranetCourseChangeRefunds.php';
require_once __DIR__ . '/IntranetCourseChangeTerms.php';
require_once __DIR__ . '/SifInternalApiClient.php';

/**
 * Private #2007 executor. No public registration while the joint authorization
 * (purchase scope and concurrent SIF operations) is not wired.
 * The server guard must maintain exclusion through the WEB commit.
 */
final class IntranetEqualPriceCourseChange
{
    private const INDIVIDUAL = "PAGAMENT=0 AND `DATA PAG` IS NULL AND DATA_BAIXA IS NULL
        AND COALESCE(TRIM(USOC_PAYMENT_MODEL),'')='' AND COALESCE(GENERAT,0) NOT IN (1,2)
        AND COALESCE(CAST(FRACCIO AS CHAR),'') IN ('','0')";

    private const TYPES = ['No compta com a canvi','Primer canvi','Darrer canvi','Canvi extraordinari'];

    public static function check(array $context, int $kind): void
    {
        $p = $context['commercial_preview'] ?? [];
        $s = $context['source'];
        $w = $s['legacy_projection'];
        $rule = match ($w['discount_type']) {
            '0' => 'STANDARD', '1' => 'FORMER_STUDENT', '2' => 'YOUTH_CARD',
            '5','6','7','8' => 'VALIDATED_DISCOUNT', default => null,
        };
        if (!isset(self::TYPES[$kind]) || ($p['status'] ?? '') !== 'ESTIMATE_ONLY'
            || $rule === null || $p['rule'] !== $rule || $p['price_difference_cents'] !== 0
            || $p['target_price_cents'] <= 0 || $p['target_price_cents'] !== $p['origin_price_cents']
            || $p['projected_difference_without_fee_cents'] !== $p['target_price_cents']
            || $s['kind'] !== 'I' || $s['shared_idpag'] || !$s['idpag_present'] || $s['gift_relation']
            || $w['split'] !== false || $s['original_context']['certificate_present']
            || $s['original_context']['legacy_debtor_alert'] || !in_array($s['state'], ['0','1'], true)) {
            throw new RuntimeException('Cal revisió acadèmica o econòmica', 409);
        }
    }

    private static function previewInput(array $context): array
    {
        $amount = $context['commercial_preview']['target_price_cents'];
        $decimal = sprintf('%d.%02d', intdiv($amount,100), $amount % 100);
        return ['source_enrollment_id'=>$context['source']['id'], 'source_course'=>(string) $context['source']['course'],
            'target_course'=>$context['target']['course'], 'original_amount'=>$decimal, 'standard_target_amount'=>$decimal,
            'proposed_target_amount'=>$decimal, 'management_fee'=>'0.00', 'paid_amount'=>'0.00'];
    }

    /** Target-only preflight. Never return an IDPAG, URL, actor or SIF payload. */
    public static function inspect(Usuari $user, array $context, string $dni): string
    {
        try {
            // No fee case. The real choice is rechecked on execution.
            self::check($context, 0);
            if (($context['source']['charge_check']??null)!=='NO_DIRECT_MATCH'
                || !in_array($context['source']['payment_attribution']??null,[null,'NO_MATCH'],true)
                || ($context['source']['refund_review']??true)) return 'REVIEW';
            $id = $context['source']['id'];
            [$actor] = SifAuthenticatedActor::fromUser($user);
            $roles = IntranetPaymentLinkAuthorization::signedRolesFor($user);
            $client = new SifInternalApiClient();
            self::verifySif($client->previewCourseChange($actor, $roles, self::previewInput($context)), $id);
            $web = new LegacyConnexioWeb();
            $web->connectarBD();
            try {
                if (IntranetCourseChangeProgress::cancellation($web->connexio,$id)!==null) return 'REVIEW';
                $row = self::one($web->connexio, "SELECT IDPAG FROM inscripcions
                    WHERE ID=? AND BINARY DNI=BINARY ? AND " . self::INDIVIDUAL . "
                    AND (FACTURA_RELACIONADA IS NULL OR CAST(FACTURA_RELACIONADA AS CHAR) IN ('','0'))
                    AND (ENTITAT IS NULL OR ENTITAT='')", [$id, $dni]);
            } finally {
                $web->desconectarBD();
            }
            if (!$row || (int) $row['IDPAG'] < 1) return 'REVIEW';
            $pay = $client->previewOriginalCoursePaymentLink($actor, $roles, $id, (int) $row['IDPAG']);
            if (($pay['_http_status'] ?? null) !== 200 || ($pay['ok'] ?? null) !== true
                || ($pay['read_only'] ?? null) !== true || ($pay['anchor_enrollment_id'] ?? null) !== $id
                || ($pay['idpag'] ?? null) !== (int) $row['IDPAG']) return 'REVIEW';
            return ($pay['link_blocked'] ?? null) === false ? 'PAY_OPEN' : 'REVIEW';
        } catch (Throwable) {
            return 'REVIEW';
        }
    }

    private static function verifyCollections(Usuari $user,string $actor,int $id,string $dni): void
    {
        $cases=IntranetCourseChangeRefunds::read($user,$actor,$dni,$id);
        if ($cases===null || IntranetCourseChangeRefunds::needsReview($cases)
            || !in_array(IntranetCourseChangeTerms::evidence($user,$id),[null,'NO_MATCH'],true)
            || IntranetCourseChangeEconomicEvidence::direct($user,$id)!=='NO_DIRECT_MATCH') {
            throw new RuntimeException('Cal verificar cobraments i devolucions',409);
        }
    }

    private static function verifySif(array $preview, int $id): void
    {
        if (($preview['_http_status'] ?? null) !== 200 || ($preview['ok'] ?? null) !== true
            || ($preview['source_enrollment_id'] ?? null) !== $id
            || ($preview['invoice_resolution'] ?? null) !== 'NONE'
            || ($preview['invoices'] ?? null) !== [] || ($preview['invoice_before_payment'] ?? null) !== []
            || ($preview['source_funds']['ledger_available'] ?? null) !== '0.00'
            || ($preview['source_funds']['confirmed'] ?? null) !== true
            || ($preview['source_funds']['provenance'] ?? null) !== 'NO_FUNDS_REQUIRED'
            || ($preview['successive_change']['is_successive'] ?? null) !== false) {
            throw new RuntimeException('Revisió SIF necessària', 409);
        }
    }

    private static function one(mysqli $db, string $sql, array $args): ?array
    {
        $rows = $db->execute_query($sql, $args)->fetch_all(MYSQLI_ASSOC);
        if (count($rows) > 1) throw new RuntimeException('Referència ambigua', 409);
        return $rows[0] ?? null;
    }

    private static function change(mysqli $db, string $sql, array $args): void
    {
        if ($db->execute_query($sql, $args) !== true || $db->affected_rows !== 1 || $db->warning_count) {
            throw new RuntimeException('Escriptura no acreditada', 409);
        }
    }

    /** Same WEB connection and key as IntranetCancellationCommand (#2113). */
    private static function excludeCancellation(mysqli $db,int $id,array &$locks): void
    {
        $key='intra-cancel-2008:'.$id;
        if (!isset($locks[$key])) {
            $result=self::one($db,'SELECT GET_LOCK(?,0) AS acquired',[$key]);
            if ((int)($result['acquired']??0)!==1) throw new RuntimeException('Inscripció ocupada',409);
            $locks[$key]=true;
        }
        if (IntranetCourseChangeProgress::cancellation($db,$id)!==null) {
            throw new RuntimeException('Cal revisar la baixa vinculada',409);
        }
    }

    public function execute(int $id, string $dni, array $target, int $kind, string $reason,
        string $notes, Closure $guard): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') throw new RuntimeException('POST obligatori', 405);
        [$user, $actor] = IntranetStudentConsultationAccess::open(true);
        $roles = IntranetPaymentLinkAuthorization::signedRolesFor($user);
        if ($id < 1 || trim($reason) === '' || mb_strlen($reason) > 500 || mb_strlen($notes) > 1500
            || preg_match('/[<>\x00]/', $notes . $reason) || strlen($actor) > 120) {
            throw new RuntimeException('Dades de canvi invàlides', 422);
        }
        ksort($target);
        $hash = hash('sha256', json_encode([$actor,$id,$dni,$target,$kind,$reason,$notes], JSON_THROW_ON_ERROR));
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $web = new LegacyConnexioWeb('EQUAL_CHANGE');
        $web->connectarBD();
        $db = $web->connexio;
        $moodle = new IntranetCourseChangeMoodle();
        $client = new SifInternalApiClient();
        $locks=[];
        try {
            $db->set_charset('utf8mb4');
            $tables = $db->query("SELECT COUNT(*) FROM information_schema.tables
                WHERE table_schema=DATABASE() AND DATABASE()='web_dev' AND ENGINE='InnoDB'
                AND table_name IN ('inscripcions','curs','intra_course_change_2007')")->fetch_row();
            if ((int) $tables[0] !== 3) throw new RuntimeException('Esquema WEB no disponible', 503);
            self::excludeCancellation($db,$id,$locks);
            // Split durable intent, WEB transition and postcommit Moodle acknowledgement.
            for ($step = 0; $step < 3; ++$step) {
                $db->query('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
                $db->begin_transaction();
                $row = self::one($db, "SELECT ID, DNI, ANY, MES, CURS, Grup, usuari, PERENNE,
                    IDPAG, FACTURA_RELACIONADA, ENTITAT, DATA_BAIXA, `DATA PAG` AS paid_at,
                    `INSC CURS` AS state FROM inscripcions WHERE ID=? FOR UPDATE", [$id]);
                if (!$row || $row['DNI'] !== $dni) throw new RuntimeException('Origen invàlid', 409);
                $job = self::one($db, 'SELECT * FROM intra_course_change_2007 WHERE source_id=? FOR UPDATE', [$id]);
                if (self::one($db, "SELECT source_id FROM intra_course_change_2007
                    WHERE target_id=? AND phase<>'COMPLETE' FOR UPDATE", [$id])) {
                    throw new RuntimeException('Falta completar el canvi anterior',409);
                }
                if ($job && (!in_array($job['phase'],['PAY_PENDING','MOODLE_PENDING','COMPLETE'],true)
                    || (int)$job['old_idpag']!==(int)$row['IDPAG'] || (int)$job['new_idpag']<1
                    || (int)$job['new_idpag']===(int)$job['old_idpag'] || $job['actor']!==$actor
                    || (($job['phase']==='PAY_PENDING')!==($job['target_id']===null)))) {
                    throw new RuntimeException('Estat del canvi inconsistent',409);
                }
                if ($job && !hash_equals($job['request_hash'], $hash)) {
                    throw new RuntimeException('Ja existeix una altra operació per aquest origen', 409);
                }
                if ($job && $job['phase'] !== 'PAY_PENDING') {
                    $dest = (int) $job['target_id'];
                    $current = self::one($db, 'SELECT DNI, IDPAG, ANY, MES, CURS, `INSC CURS` AS state,
                        A_PAGAR > PAGAMENT AS pending FROM inscripcions WHERE ID=? FOR UPDATE', [$dest]);
                    if ($dest<1 || $dest===$id || !$current || $current['DNI'] !== $dni || $row['state'] !== 'C'
                        || (int) $current['IDPAG'] !== (int) $job['new_idpag']
                        || (int) $current['ANY'] !== (int) $target['year']
                        || $current['MES'] !== $target['month'] || $current['CURS'] !== $target['course']) {
                        throw new RuntimeException('Conciliació WEB necessària', 409);
                    }
                    if (self::one($db,'SELECT ID FROM inscripcions WHERE IDPAG=? AND ID<>? LIMIT 1 FOR UPDATE',
                        [$job['new_idpag'],$dest])) throw new RuntimeException('IDPAG de destí compartit',409);
                    if ($job['phase'] === 'MOODLE_PENDING') {
                        if (!in_array($current['state'],['0','1'],true)) throw new RuntimeException('Destí inactiu',409);
                        self::excludeCancellation($db,$dest,$locks);
                        $moodle->finish(json_decode($job['moodle_plan'], true, 16, JSON_THROW_ON_ERROR), (string) $row['usuari']);
                        self::change($db, "UPDATE intra_course_change_2007 SET phase='COMPLETE'
                            WHERE source_id=? AND phase='MOODLE_PENDING'", [$id]);
                    }
                    $db->commit();
                    return ['status'=>'COMPLETE', 'target_id'=>$dest,
                        'secretary_access'=>in_array($current['state'], ['0','1'], true) && (int) $current['pending'] === 1
                            ? '/enllac-pagament-curs.php?idInsc=' . $dest : null];
                }
                if (!self::one($db,'SELECT ID FROM inscripcions WHERE ID=? AND '.self::INDIVIDUAL.' FOR UPDATE',[$id])) {
                    throw new RuntimeException('Cal revisar el model de pagament',409);
                }
                $context = IntranetTransitionalCourseChangeReader::read($id, $dni, $target, $web);
                self::check($context, $kind);
                $old = (int) $row['IDPAG'];
                $t = $context['target'];
                $edition = [$t['year'], $t['month'], $t['course']];
                if (!in_array((string) $row['FACTURA_RELACIONADA'], ['', '0'], true)
                    || trim((string) $row['ENTITAT']) !== '' || $row['paid_at'] !== null
                    || $row['DATA_BAIXA'] !== null || !in_array((string) $row['PERENNE'], ['0','1'], true)
                    || self::one($db, 'SELECT ID FROM inscripcions WHERE DNI=? AND ANY=? AND MES=? AND CURS=? LIMIT 1 FOR UPDATE',
                        [$dni,...$edition])) {
                    throw new RuntimeException('Matrícula amb antecedents o destí duplicat', 409);
                }
                $input = self::previewInput($context);
                $decimal = $input['original_amount'];
                self::verifyCollections($user,$actor,$id,$dni);
                self::verifySif($client->previewCourseChange($actor, $roles, $input), $id);
                if ($guard($db, $context, $actor, $kind) !== true) throw new RuntimeException('Canvi no autoritzat', 409);
                $snapshot = hash('sha256', json_encode([$row, $context['commercial_preview'], $t,
                    $context['source']['legacy_projection']], JSON_THROW_ON_ERROR));
                if (!$job) {
                    $pay = $client->previewOriginalCoursePaymentLink($actor, $roles, $id, $old);
                    if (($pay['_http_status'] ?? null) !== 200 || ($pay['ok'] ?? null) !== true
                        || ($pay['read_only'] ?? null) !== true || ($pay['anchor_enrollment_id'] ?? null) !== $id
                        || ($pay['idpag'] ?? null) !== $old || ($pay['link_blocked'] ?? null) !== false) {
                        throw new RuntimeException('Enllaç bloquejat o no verificable', 409);
                    }
                    $plan = $moodle->plan($row);
                    $new = $web->reserveIdPag();
                    if ($new === $old) throw new RuntimeException('IDPAG repetit', 409);
                    self::change($db, "INSERT INTO intra_course_change_2007
                        (source_id,request_hash,snapshot_hash,actor,old_idpag,new_idpag,phase,moodle_plan)
                        VALUES (?,?,?,?,?,?,'PAY_PENDING',?)",
                        [$id,$hash,$snapshot,$actor,$old,$new,json_encode($plan, JSON_THROW_ON_ERROR)]);
                    $db->commit();
                    continue;
                }
                $new = (int) $job['new_idpag'];
                if (!hash_equals($job['snapshot_hash'], $snapshot) || (int) $job['old_idpag'] !== $old
                    || json_decode($job['moodle_plan'], true, 16, JSON_THROW_ON_ERROR) != $moodle->plan($row)
                    || self::one($db, 'SELECT ID FROM inscripcions WHERE IDPAG=? LIMIT 1 FOR UPDATE', [$new])) {
                    throw new RuntimeException('Origen, campus o IDPAG modificat', 409);
                }
                $blocked = $client->blockOriginalCoursePaymentLink($actor, $roles, $id, $old, 'COURSE_CHANGE');
                if (($blocked['_http_status'] ?? null) !== 200 || ($blocked['ok'] ?? null) !== true
                    || ($blocked['blocked'] ?? null) !== true) throw new RuntimeException('Revisar bloqueig PAY', 409);
                self::verifyCollections($user,$actor,$id,$dni);
                self::verifySif($client->previewCourseChange($actor, $roles, $input), $id);
                $label = self::TYPES[$kind] . ' · ' . $reason;
                $origin = $row['ANY'] . $row['CURS'] . $row['MES'] . $row['Grup'];
                self::change($db, "INSERT INTO inscripcions
                    (ANY,MES,CURS,DATA_INSC,NOM,COGNOMS,CORREU,DNI,ADRECA,Codi_Postal,Poblacio,PERFIL,
                     Titulacio,TELEFON,A_PAGAR,FRACCIO,PAGAMENT,`DATA PAG`,FACTURA_RELACIONADA,
                     `INSC CURS`,TIPUS_INSC,OBSERVACIONS,COMENTARIS,pag_observacions,FRACCIONAT,
                     usuari,INSC_MAILING,CONEGUT,IDPAG,TIPUS_DESC,VALID_DESC)
                    SELECT ?,?,?,NOW(),NOM,COGNOMS,CORREU,DNI,ADRECA,Codi_Postal,Poblacio,PERFIL,
                     Titulacio,TELEFON,A_PAGAR,FRACCIO,0,NULL,FACTURA_RELACIONADA,
                     '0',TIPUS_INSC,CONCAT_WS(' ',OBSERVACIONS,?),COMENTARIS,pag_observacions,0,
                     usuari,INSC_MAILING,CONEGUT,?,TIPUS_DESC,VALID_DESC
                    FROM inscripcions WHERE ID=? AND IDPAG=? AND PAGAMENT=0 AND A_PAGAR=?",
                    [...$edition,"(Ve de $origin). $label $notes",$new,$id,$old,$decimal]);
                $dest = (int) $db->insert_id;
                if ($dest <= 0 || $dest === $id) throw new RuntimeException('Destí no verificat', 409);
                self::change($db, "UPDATE inscripcions SET `INSC CURS`='C', PERENNE='X',
                    DATA_BAIXA=NOW(), QUI_BAIXA=?, MOTIU_BAIXA=CONCAT_WS(' ',MOTIU_BAIXA,?)
                    WHERE ID=? AND IDPAG=? AND PAGAMENT=0 AND `INSC CURS` IN ('0','1')",
                    [$actor,$label,$id,$old]);
                self::change($db, "UPDATE intra_course_change_2007 SET phase='MOODLE_PENDING',target_id=?
                    WHERE source_id=? AND phase='PAY_PENDING'", [$dest,$id]);
                self::excludeCancellation($db,$dest,$locks);
                $db->commit();
            }
            throw new RuntimeException('Revisar operació', 409);
        } catch (Throwable $e) {
            $db->rollback();
            throw $e;
        } finally {
            try {
                foreach (array_reverse(array_keys($locks)) as $key) {
                    $db->execute_query('SELECT RELEASE_LOCK(?)',[$key])->free();
                }
            } finally {
                $web->desconectarBD();
            }
        }
    }
}
