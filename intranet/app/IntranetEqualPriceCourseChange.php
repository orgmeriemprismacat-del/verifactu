<?php
declare(strict_types=1);
require_once __DIR__.'/IntranetCourseChangeWebScope.php';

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
 * Private #2007 unpaid executor (historical class name retained). No public registration while the joint authorization
 * (purchase scope and concurrent SIF operations) is not wired.
 * The server guard must maintain exclusion through the WEB commit.
 */
final class IntranetEqualPriceCourseChange
{
    private const INDIVIDUAL = "PAGAMENT=0 AND `DATA PAG` IS NULL AND DATA_BAIXA IS NULL
        AND COALESCE(TRIM(USOC_PAYMENT_MODEL),'')='' AND COALESCE(GENERAT,0) NOT IN (1,2)
        AND COALESCE(CAST(FRACCIO AS CHAR),'') IN ('','0')";

    private const TYPES = ['No compta com a canvi','Primer canvi','Darrer canvi','Canvi extraordinari','Despeses de gestió (0 €)'];

    public static function check(array $context, int $kind): void
    {
        $p = $context['commercial_preview'] ?? [];
        $s = $context['source'];
        $w = $s['legacy_projection'];
        $rule = match ($w['discount_type']) {
            '0' => 'STANDARD', '1' => 'FORMER_STUDENT', '2' => 'YOUTH_CARD',
            '5','6','7','8' => 'VALIDATED_DISCOUNT', default => null,
        };
        // Kind 4 can represent an explicitly justified waiver, not a
        // charge. Its amount is revalidated by confirmedPrice before effect.
        if (!isset(self::TYPES[$kind]) || ($kind===4
                &&(!is_int($p['origin_management_fee_cents']??null)||$p['origin_management_fee_cents']<0))
            || ($p['status'] ?? '') !== 'ESTIMATE_ONLY'
            || $rule === null || $p['rule'] !== $rule
            || !is_int($p['target_price_cents']??null) || !is_int($p['origin_price_cents']??null)
            || $p['target_price_cents']<=0 || $p['origin_price_cents']<=0
            || $p['target_price_cents']>9999999999 || $p['origin_price_cents']>9999999999
            || ($p['price_difference_cents']??null)!==$p['target_price_cents']-$p['origin_price_cents']
            || $p['projected_difference_without_fee_cents'] !== $p['target_price_cents']
            || $s['kind'] !== 'I' || $s['shared_idpag'] || !$s['idpag_present'] || $s['gift_relation']
            || !self::emptyFractionTerms($w) || $s['original_context']['certificate_present']
            || $s['original_context']['legacy_debtor_alert'] || !in_array($s['state'], ['0','1'], true)) {
            throw new RuntimeException('Cal revisió acadèmica o econòmica', 409);
        }
    }

    /** FRACCIONAT=1 with no recorded fraction can describe an unpaid
     * enrollment. The locked INDIVIDUAL predicate below separately verifies
     * the raw FRACCIO value; the lossy preview alone cannot attest history.
     * The old plan stays on the origin, not as a payment at the destination. */
    public static function emptyFractionTerms(array $projection):bool
    {
        if (($projection['split']??null)===false)
            return in_array($projection['fraction']??null,[null,'0'],true);
        return ($projection['split']??null)===true
            &&array_key_exists('fraction',$projection)
            &&in_array($projection['fraction'],[null,'0'],true);
    }

    private static function previewInput(array $context,?array $confirmed=null): array
    {
        $p=$context['commercial_preview'];
        $decimal=static fn(int $amount):string => sprintf('%d.%02d',intdiv($amount,100),$amount%100);
        $target=$decimal($p['target_price_cents']);
        $input=['source_enrollment_id'=>$context['source']['id'], 'source_course'=>(string) $context['source']['course'],
            'target_course'=>$context['target']['course'], 'original_amount'=>$decimal($p['origin_price_cents']),
            'standard_target_amount'=>$target,'proposed_target_amount'=>$target,'management_fee'=>'0.00','paid_amount'=>'0.00'];
        if ($confirmed!==null&&$confirmed['amounts']['adjustment']!==0) {
            $input['proposed_target_amount']=$decimal($confirmed['amounts']['price']);
            $input['manual_price_reason']=trim($confirmed['draft']['why']);
        }
        return $input;
    }

    /** Retain the original tariff and the explicit operator adjustment.
     * Recompute from the locked current edition and immutable request; a
     * manual price is not a new tax or fee decision. No previous invoice or
     * money exists on this narrowly verified unpaid path.
     */
    public static function confirmedPrice(array $context,array $intent,string $actor,int $origin,int $idpag,
        int $kind,string $reason,string $notes):array
    {
        require_once __DIR__.'/IntranetCourseChangeCommand.php';
        require_once __DIR__.'/IntranetCourseChangePreview.php';
        $input=IntranetCourseChangeCommand::input(json_decode((string)($intent['reviewed_input']??''),true,16,JSON_THROW_ON_ERROR));
        $draft=$input['draft'];$target=$context['target'];
        if (($intent['actor']??null)!==$actor||(int)($intent['source_idpag']??0)!==$idpag
            ||!is_string($intent['operation_key']??null)||!preg_match('/^cc2007:[a-f0-9]{48}$/D',$intent['operation_key'])
            ||!is_string($intent['input_hash']??null)
            ||!hash_equals($intent['input_hash'],IntranetCourseChangeCommand::hash($input,$actor,$origin,$idpag))
            ||$draft['kind']!==$kind||$draft['reason']!==$reason||$draft['notes']!==$notes
            ||$input['target']!==['year'=>(int)$target['year'],'month'=>$target['month'],'course'=>$target['course']])
            throw new RuntimeException('La sol·licitud no coincideix',409);
        if (($draft['event_scope']??null)!==($target['event_scope']??null)
            || (isset($draft['event_scope'])&&(($target['event']??null)!==true
                ||$draft['price']!==$context['commercial_preview']['target_price_cents'])))
            throw new RuntimeException('La identitat o la tarifa de la jornada ha canviat',409);
        $source=$context['source']??[];$c=$source['original_context']??[];
        if (($draft['source_event_scope']??null)!==($c['event_scope']??null)
            ||(isset($draft['source_event_scope'])&&(($c['event']??null)!==true
                ||$source['state']!=='0'||($source['academic_review']['open_classroom']??null)!==false
                ||$draft['price']!==$context['commercial_preview']['target_price_cents'])))
            throw new RuntimeException('La identitat o la tarifa de la jornada d’origen ha canviat',409);
        $d=$draft;unset($d['version'],$d['event_scope'],$d['source_event_scope']);
        $amounts=IntranetCourseChangePreview::amounts($context['commercial_preview'],$d);
        $saved=json_decode((string)($intent['reviewed_amounts']??''),true,16,JSON_THROW_ON_ERROR);
        ksort($amounts,SORT_STRING);
        if (!is_array($saved)) throw new RuntimeException('Imports originals no verificables',409);
        ksort($saved,SORT_STRING);
        if ($saved!==$amounts||$amounts['paid']!==0||$amounts['fee']!==0||$amounts['price']<=0
            ||$amounts['due']!==$amounts['price'])
            throw new RuntimeException('Imports originals no verificables',409);
        return ['draft'=>$draft,'amounts'=>$amounts];
    }

    /** Target-only preflight. Never return an IDPAG, URL, actor or SIF payload. */
    public static function inspect(Usuari $user, array $context, string $dni): string
    {
        try {
            // No fee case. The real choice is rechecked on execution.
            self::check($context, 0);
            if (($context['source']['charge_check']??null)!=='NO_DIRECT_MATCH'
                || ($context['source']['payment_attribution']??null)!=='NO_MATCH'
                || ($context['source']['refund_review']??true)) return 'REVIEW';
            $id = $context['source']['id'];
            [$actor] = SifAuthenticatedActor::fromUser($user);
            $roles = IntranetPaymentLinkAuthorization::signedRolesFor($user);
            $client = new SifInternalApiClient();
            $input=self::previewInput($context);
            self::verifySif($client->previewCourseChange($actor, $roles, $input), $id,$input);
            require_once __DIR__.'/ConnexioWeb.php';
            $web = new ConnexioWeb();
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
            || IntranetCourseChangeTerms::evidence($user,$id)!=='NO_MATCH'
            || IntranetCourseChangeEconomicEvidence::direct($user,$id)!=='NO_DIRECT_MATCH') {
            throw new RuntimeException('Cal verificar cobraments i devolucions',409);
        }
    }

    public static function verifySif(array $preview,int $id,array $input):void
    {
        $impact=$preview['impact']??[];
        if (($preview['_http_status'] ?? null) !== 200 || ($preview['ok'] ?? null) !== true
            || ($preview['source_enrollment_id'] ?? null) !== $id
            || ($preview['can_confirm']??null)!==true
            || ($preview['source_course']??null)!==$input['source_course']
            || ($preview['target_course']??null)!==$input['target_course']
            || ($impact['original_amount']??null)!==$input['original_amount']
            || ($impact['effective_target_amount']??null)!==$input['proposed_target_amount']
            || ($impact['target_total']??null)!==$input['proposed_target_amount']
            || ($impact['amount_due']??null)!==$input['proposed_target_amount']
            || ($impact['management_fee']??null)!=='0.00'
            || ($impact['paid_amount']??null)!=='0.00'
            || ($impact['funds_to_reallocate']??null)!=='0.00'
            || ($impact['fiscal_decision']??null)!=='NONE'
            || ($impact['fiscal_action']??null)!=='NONE'
            || ($impact['invoice_issued']??null)!==false
            || ($preview['invoice_resolution'] ?? null) !== 'NONE'
            || ($preview['invoices'] ?? null) !== [] || ($preview['invoice_before_payment'] ?? null) !== []
            || ($preview['source_funds']['ledger_available'] ?? null) !== '0.00'
            || ($preview['source_funds']['confirmed'] ?? null) !== true
            || ($preview['source_funds']['provenance'] ?? null) !== 'NO_FUNDS_REQUIRED'
            || ($preview['successive_change']['is_successive'] ?? null) !== false
            || (isset($input['manual_price_reason'])&&(($impact['pricing_mode']??null)!=='MANUAL'
                ||($impact['standard_target_amount']??null)!==$input['standard_target_amount']
                ||($impact['manual_price_reason']??null)!==$input['manual_price_reason']))) {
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
        IntranetCourseChangeWebScope::mutation($sql);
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

    /** A room may still be necessary for a different enrollment. */
    private static function assertNoSharedAccess(mysqli|PDO $db,array $source,array $plan):void
    {
        foreach ($plan as $entry) {
            $sql="SELECT ID FROM inscripcions WHERE ID<>? AND BINARY usuari=BINARY ? AND CURS=?
                AND `INSC CURS` IN ('0','1','M')";
            $args=[(int)$source['ID'],(string)$source['usuari'],(string)$source['CURS']];
            if ($entry[1]===(string)$source['CURS']) $sql.=" AND PERENNE='1'";
            else {
                $sql.=' AND ANY=? AND MES=? AND Grup=?';
                array_push($args,$source['ANY'],$source['MES'],$source['Grup']);
            }
            if ($db instanceof mysqli) $found=self::one($db,$sql.' LIMIT 1 FOR UPDATE',$args)!==null;
            else {
                $q=$db->prepare($sql.' LIMIT 1');
                if (!$q->execute($args)) throw new RuntimeException('Cal verificar l’accés Moodle',409);
                $found=$q->fetchColumn()!==false;$q->closeCursor();
            }
            if ($found) throw new RuntimeException('Una altra inscripció necessita l’accés Moodle',409);
        }
    }

    public static function nativeMoodleRecheck(PDO $db,int $id,array $job):bool
    {
        if (getenv('SIF_ENV')!=='development'||$db->inTransaction()
            ||$job['phase']!=='UNPAID_MOODLE_ACKNOWLEDGED') return false;
        $q=$db->prepare('SELECT ID,ANY,MES,CURS,Grup,usuari FROM inscripcions WHERE ID=?');
        if (!$q->execute([$id])) return false;
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1) return false;
        $row=$rows[0];$plan=json_decode($job['moodle_plan'],true,16,JSON_THROW_ON_ERROR);
        self::assertNoSharedAccess($db,$row,$plan);
        $receipt=(new IntranetCourseChangeMoodle())->finishVerified($plan,(string)$row['usuari'],true);
        return is_array($receipt)&&$receipt==json_decode((string)$job['unpaid_moodle'],true,16,JSON_THROW_ON_ERROR);
    }

    public function execute(int $id, string $dni, array $target, int $kind, string $reason,
        string $notes, Closure $guard): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') throw new RuntimeException('POST obligatori', 405);
        [$user, $actor] = IntranetStudentConsultationAccess::open(true);
        $roles = IntranetPaymentLinkAuthorization::signedRolesFor($user);
        $client=new SifInternalApiClient();
        return $this->run($id,$dni,$target,$kind,$reason,$notes,$actor,$guard,
            static function(array $input)use($user,$actor,$id,$dni,$client,$roles):void {
                self::verifyCollections($user,$actor,$id,$dni);
                self::verifySif($client->previewCourseChange($actor,$roles,$input),$id,$input);
            },
            static fn(int $old):array=>$client->previewOriginalCoursePaymentLink($actor,$roles,$id,$old),
            static fn(int $old):array=>$client->blockOriginalCoursePaymentLink($actor,$roles,$id,$old,'COURSE_CHANGE'));
    }

    /** Co-located SIF native path. Only an authenticated, independently
     * verified PREPARE packet can call the same WEB/Moodle owner without
     * fabricating a Secretaria session. The live guard belongs to SIF. */
    public function nativeExecute(\Prisma\Sif\Service\TransitionalCourseChangeApprovedRuntime $runtime,
        int $id,string $dni,array $target,int $kind,string $reason,string $notes,
        Closure $guard,Closure $verifyEvidence,Closure $previewLink,Closure $blockLink,Closure $checkpoint):array
    {
        $runtime->preparationObligation();$a=$runtime->approval();
        if (($a['unpaid_no_document']??null)!==true||$a['origin']!==$id
            ||$a['paid_cents']!==0||$a['target_edition']!==[(int)$target['year'],$target['month'],$target['course']])
            throw new DomainException('REVIEW: original native unpaid approval required');
        return $this->run($id,$dni,$target,$kind,$reason,$notes,$a['actor'],$guard,
            $verifyEvidence,$previewLink,$blockLink,$checkpoint);
    }

    private function run(int $id,string $dni,array $target,int $kind,string $reason,string $notes,
        string $actor,Closure $guard,Closure $verifyEvidence,Closure $previewLink,Closure $blockLink,
        ?Closure $checkpoint=null):array
    {
        if ($id < 1 || trim($reason) === '' || mb_strlen($reason) > 500 || mb_strlen($notes) > 1500
            || preg_match('/[<>\x00]/', $notes . $reason) || strlen($actor) > 120) {
            throw new RuntimeException('Dades de canvi invàlides', 422);
        }
        ksort($target);
        $hash = hash('sha256', json_encode([$actor,$id,$dni,$target,$kind,$reason,$notes], JSON_THROW_ON_ERROR));
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $web = new LegacyConnexioWeb('COURSE_CHANGE_INTRA');
        $web->connectarBD();
        $db = $web->connexio;
        $moodle = new IntranetCourseChangeMoodle();
        $locks=[];
        try {
            $db->set_charset('utf8mb4');
            $tables = $db->query("SELECT COUNT(*) FROM information_schema.tables
                WHERE table_schema=DATABASE() AND DATABASE()='web_dev' AND ENGINE='InnoDB'
                AND table_name IN ('inscripcions','curs','intra_course_change_2007','intra_course_cancellation_2008')")->fetch_row();
            if ((int) $tables[0] !== 4) throw new RuntimeException('Esquema WEB no disponible', 503);
            self::excludeCancellation($db,$id,$locks);
            // Split durable intent, WEB transition and postcommit Moodle acknowledgement.
            for ($step = 0; $step < 3; ++$step) {
                $db->query('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
                if (!$db->begin_transaction()) throw new RuntimeException('Transacció WEB no disponible',503);
                $row = self::one($db, "SELECT ID, DNI, ANY, MES, CURS, Grup, usuari, PERENNE,
                    IDPAG, FACTURA_RELACIONADA, ENTITAT, DATA_BAIXA, `DATA PAG` AS paid_at,
                    `INSC CURS` AS state FROM inscripcions WHERE ID=? FOR UPDATE", [$id]);
                if (!$row || $row['DNI'] !== $dni) throw new RuntimeException('Origen invàlid', 409);
                $job = self::one($db, 'SELECT * FROM intra_course_change_2007 WHERE source_id=? FOR UPDATE', [$id]);
                if (self::one($db, "SELECT source_id FROM intra_course_change_2007
                    WHERE target_id=? AND phase<>'COMPLETE' FOR UPDATE", [$id])) {
                    throw new RuntimeException('Falta completar el canvi anterior',409);
                }
                if ($job && (!in_array($job['phase'],['PAY_PENDING','MOODLE_PENDING','UNPAID_MOODLE_ACKNOWLEDGED','COMPLETE'],true)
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
                    if ($job['phase'] !== 'COMPLETE' && $checkpoint!==null) {
                        // Native SIF owner holds the source/destination channel
                        // locks throughout the Moodle effect and WEB commit.
                        self::excludeCancellation($db,$dest,$locks);
                        $checkpoint($db,$row,$job);
                    }
                    if ($job['phase'] === 'MOODLE_PENDING') {
                        if (!in_array($current['state'],['0','1'],true)) throw new RuntimeException('Destí inactiu',409);
                        self::excludeCancellation($db,$dest,$locks);
                        $plan=json_decode($job['moodle_plan'],true,16,JSON_THROW_ON_ERROR);
                        self::assertNoSharedAccess($db,$row,$plan);
                        $receipt=$moodle->finishVerified($plan,(string)$row['usuari'],false);
                        self::change($db, "UPDATE intra_course_change_2007 SET phase='UNPAID_MOODLE_ACKNOWLEDGED',unpaid_moodle=?
                            WHERE source_id=? AND phase='MOODLE_PENDING' AND unpaid_moodle IS NULL",
                            [json_encode($receipt,JSON_THROW_ON_ERROR),$id]);
                        $job['phase']='UNPAID_MOODLE_ACKNOWLEDGED';
                    } elseif ($job['phase']==='UNPAID_MOODLE_ACKNOWLEDGED') {
                        // Only read back original removed assignments. No second
                        // deletion, and no completion without communication evidence.
                        self::excludeCancellation($db,$dest,$locks);
                        $plan=json_decode($job['moodle_plan'],true,16,JSON_THROW_ON_ERROR);
                        self::assertNoSharedAccess($db,$row,$plan);
                        $receipt=$moodle->finishVerified($plan,(string)$row['usuari'],true);
                        if (!is_array($receipt)||$receipt!=json_decode((string)$job['unpaid_moodle'],true,16,JSON_THROW_ON_ERROR))
                            throw new RuntimeException('Acusament Moodle no conciliat',409);
                    }
                    if ($checkpoint!==null&&$job['phase']!=='COMPLETE') $checkpoint($db,$row,$job);
                    if (!$db->commit()) throw new RuntimeException('Cal conciliar el tancament WEB',409);
                    return ['status'=>$job['phase'], 'target_id'=>$dest,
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
                $intent=self::one($db,'SELECT operation_key,input_hash,actor,source_idpag,reviewed_input,reviewed_amounts
                    FROM intra_course_change_request_2007 WHERE source_id=? FOR UPDATE',[$id]);
                if ($intent===null) throw new RuntimeException('Falta la sol·licitud original confirmada',409);
                $confirmed=self::confirmedPrice($context,$intent,$actor,$id,$old,$kind,$reason,$notes);
                $a=$confirmed['amounts'];
                $sourceEvent=$confirmed['draft']['source_event_scope']??null;
                if ($sourceEvent!==null) {
                    if ($row['state']!=='0'||(string)$row['PERENNE']!=='0'
                        ||!self::one($db,"SELECT ID FROM inscripcions WHERE ID=? AND GENERAT=0
                            AND COALESCE(CERTIFICAT,'') IN ('','0') FOR UPDATE",[$id]))
                        throw new RuntimeException('Accés de jornada d’origen no verificat',409);
                    require_once __DIR__.'/IntranetCourseChangeNoticeData.php';
                    IntranetCourseChangeNoticeData::lockedSourceEvent($db,
                        [(int)$row['ANY'],(string)$row['MES'],(string)$row['CURS']],$sourceEvent);
                }
                $input = self::previewInput($context,$confirmed);
                $decimal = $input['original_amount'];
                $destinationDecimal=$input['proposed_target_amount'];
                if ($checkpoint!==null) $checkpoint($db,$row,$job);
                $verifyEvidence($input);
                $context['confirmed_execution_price_cents']=$a['price'];
                if ($guard($db, $context, $actor, $kind) !== true) throw new RuntimeException('Canvi no autoritzat', 409);
                $snapshotBody=[$row,$context['commercial_preview'],$t,$context['source']['legacy_projection']];
                // Preserve the historic snapshot contract for automatic
                // prices. Bind manual adjustments to their original request.
                if ($a['adjustment']!==0||$kind===4)
                    $snapshotBody[]=['input_hash'=>$intent['input_hash'],'price_cents'=>$a['price']];
                if ($sourceEvent!==null) $snapshotBody[]=['source_event_scope'=>$sourceEvent];
                $snapshot=hash('sha256',json_encode($snapshotBody,JSON_THROW_ON_ERROR));
                if (!$job) {
                    $pay = $previewLink($old);
                    if (($pay['_http_status'] ?? null) !== 200 || ($pay['ok'] ?? null) !== true
                        || ($pay['read_only'] ?? null) !== true || ($pay['anchor_enrollment_id'] ?? null) !== $id
                        || ($pay['idpag'] ?? null) !== $old || ($pay['link_blocked'] ?? null) !== false) {
                        throw new RuntimeException('Enllaç bloquejat o no verificable', 409);
                    }
                    $plan = $moodle->plan($row);
                    self::assertNoSharedAccess($db,$row,$plan);
                    $new = $web->reserveIdPag();
                    if ($new<1||$new>2147483647||$new===$old
                        ||self::one($db,'SELECT ID FROM inscripcions WHERE IDPAG=? LIMIT 1 FOR UPDATE',[$new]))
                        throw new RuntimeException('IDPAG reservat no verificat',409);
                    $notice=['schema'=>'UC071_UNPAID_WEB_V1','operation_key'=>$intent['operation_key'],
                        'input_hash'=>$intent['input_hash'],'source_state'=>$row['state'],'source_perenne'=>(string)$row['PERENNE'],'origin'=>$id,
                        'origin_idpag'=>$old,'destination_idpag'=>$new,'price'=>$a['price'],
                        'source_price'=>$context['commercial_preview']['origin_price_cents'],'snapshot_hash'=>$snapshot,
                        'request_hash'=>$hash];
                    self::change($db, "INSERT INTO intra_course_change_2007
                        (source_id,request_hash,snapshot_hash,actor,old_idpag,new_idpag,phase,moodle_plan,unpaid_notice_context)
                        VALUES (?,?,?,?,?,?,'PAY_PENDING',?,?)",
                        [$id,$hash,$snapshot,$actor,$old,$new,json_encode($plan, JSON_THROW_ON_ERROR),
                            json_encode($notice,JSON_THROW_ON_ERROR)]);
                    if ($checkpoint!==null) $checkpoint($db,$row,null);
                    if (!$db->commit()) throw new RuntimeException('Cal conciliar la reserva WEB',409);
                    continue;
                }
                $new = (int) $job['new_idpag'];
                if (!hash_equals($job['snapshot_hash'], $snapshot) || (int) $job['old_idpag'] !== $old
                    || json_decode($job['moodle_plan'], true, 16, JSON_THROW_ON_ERROR) != $moodle->plan($row)
                    || self::one($db, 'SELECT ID FROM inscripcions WHERE IDPAG=? LIMIT 1 FOR UPDATE', [$new])) {
                    throw new RuntimeException('Origen, campus o IDPAG modificat', 409);
                }
                $blocked = $blockLink($old);
                if (($blocked['_http_status'] ?? null) !== 200 || ($blocked['ok'] ?? null) !== true
                    || ($blocked['blocked'] ?? null) !== true) throw new RuntimeException('Revisar bloqueig PAY', 409);
                $verifyEvidence($input);
                // PAY and the second SIF read are remote calls. Recheck the
                // independent live guard before publishing either WEB row;
                // the first successful guard is not a transferable lease.
                if ($guard($db,$context,$actor,$kind)!==true) throw new RuntimeException('Exclusió del canvi no verificada',409);
                $label = self::TYPES[$kind] . ' · ' . $reason;
                $origin = $row['ANY'] . $row['CURS'] . $row['MES'] . $row['Grup'];
                self::change($db, "INSERT INTO inscripcions
                    (ANY,MES,CURS,DATA_INSC,NOM,COGNOMS,CORREU,DNI,ADRECA,Codi_Postal,Poblacio,PERFIL,
                     Titulacio,TELEFON,A_PAGAR,FRACCIO,PAGAMENT,`DATA PAG`,FACTURA_RELACIONADA,
                     `INSC CURS`,TIPUS_INSC,OBSERVACIONS,COMENTARIS,pag_observacions,FRACCIONAT,
                     usuari,INSC_MAILING,CONEGUT,IDPAG,TIPUS_DESC,VALID_DESC)
                    SELECT ?,?,?,NOW(),NOM,COGNOMS,CORREU,DNI,ADRECA,Codi_Postal,Poblacio,PERFIL,
                     Titulacio,TELEFON,?,0,0,NULL,FACTURA_RELACIONADA,
                     '0',TIPUS_INSC,CONCAT_WS(' ',OBSERVACIONS,?),COMENTARIS,pag_observacions,0,
                     usuari,INSC_MAILING,CONEGUT,?,TIPUS_DESC,VALID_DESC
                    FROM inscripcions WHERE ID=? AND IDPAG=? AND PAGAMENT=0 AND A_PAGAR=?",
                    [...$edition,$destinationDecimal,"(Ve de $origin). $label $notes",$new,$id,$old,$decimal]);
                $dest = (int) $db->insert_id;
                if ($dest <= 0 || $dest === $id) throw new RuntimeException('Destí no verificat', 409);
                $saved=self::one($db,'SELECT ID,DNI,IDPAG,A_PAGAR,PAGAMENT,FRACCIO,FRACCIONAT FROM inscripcions WHERE ID=? FOR UPDATE',[$dest]);
                if (!$saved||$saved['DNI']!==$dni||(int)$saved['IDPAG']!==$new
                    ||(string)$saved['A_PAGAR']!==$destinationDecimal||(string)$saved['PAGAMENT']!=='0.00'
                    ||(string)$saved['FRACCIO']!=='0'||(string)$saved['FRACCIONAT']!=='0')
                    throw new RuntimeException('Import de destí no acreditat',409);
                self::change($db, "UPDATE inscripcions SET `INSC CURS`='C', PERENNE='X',
                    DATA_BAIXA=NOW(), QUI_BAIXA=?, MOTIU_BAIXA=CONCAT_WS(' ',MOTIU_BAIXA,?)
                    WHERE ID=? AND IDPAG=? AND PAGAMENT=0 AND `INSC CURS` IN ('0','1')",
                    [$actor,$label,$id,$old]);
                self::change($db, "UPDATE intra_course_change_2007 SET phase='MOODLE_PENDING',target_id=?
                    WHERE source_id=? AND phase='PAY_PENDING'", [$dest,$id]);
                self::excludeCancellation($db,$dest,$locks);
                if ($checkpoint!==null) $checkpoint($db,$row,$job);
                if (!$db->commit()) throw new RuntimeException('Cal conciliar el canvi WEB',409);
                // The native source-only lease cannot authorize a Moodle
                // effect for a just-created target. Resume with both locks.
                if ($checkpoint!==null) return ['status'=>'MOODLE_PENDING','target_id'=>$dest];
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
