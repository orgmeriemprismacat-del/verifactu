<?php
declare(strict_types=1);
require_once __DIR__.'/IntranetCourseChangeWebScope.php';
require_once __DIR__.'/IntranetCourseChangeNoticeOwner.php';

require_once __DIR__.'/LegacyConnexioWeb.php';
require_once __DIR__.'/IntranetStudentConsultationAccess.php';
require_once __DIR__.'/IntranetCourseChangeReview.php';
require_once __DIR__.'/IntranetPaidCourseChangePreparation.php';
require_once __DIR__.'/IntranetCourseChangePreparationEvidence.php';
require_once __DIR__.'/IntranetCourseChangeUnpaidCompletion.php';
require_once __DIR__.'/IntranetCourseChangeUnpaidNoticeRuntime.php';
require_once __DIR__.'/IntranetCourseChangeNoticeData.php';
require_once __DIR__.'/IntranetCourseChangeSmtp.php';
require_once __DIR__.'/IntranetCourseChangePaidTerminal.php';

/** #2007 operator intent, not an authorization to move money. The private
 * runtime must supply actual independent approvals and durable channel fences.
 * No lock or consent from the browser is accepted as economic evidence. */
final class IntranetCourseChangeCommand
{
    private const NOTICE_QUALIFICATION_REVISION='9.32-uc071';
    private const TABLE='intra_course_change_request_2007';
    private const AMOUNTS=['price','fee','paid','due','refund','treatment','destination_paid',
        'reserved_at_origin','kept_at_destination','pending','excess','adjustment'];

    public static function enabled():bool
    {
        return getenv('SIF_ENV')==='development'&&getenv('INTRA_COURSE_CHANGE_2007_DEV')==='1';
    }

    private static function check(bool $ok,string $message='Cal revisar la sol·licitud de canvi.'):void
    {
        if (!$ok) throw new RuntimeException($message,409);
    }

    /** The canonical legacy WEB bundle (including private-file compatibility)
     * is reused. Presence alone never proves permissions. */
    public static function writerProfileStage():string
    {
        try { IntranetLegacyDatabaseConfig::read('WEB'); return 'WRITER_PROFILE_UNAVAILABLE'; }
        catch (Throwable $e) { /* Diagnose only, never expose private fields. */ }
        $hasUser=trim((string)getenv('INTRA_LEGACY_WEB_DB_USER'))!=='';
        $hasPassword=(string)getenv('INTRA_LEGACY_WEB_DB_PASSWORD')!=='';
        return match(true) {
            !$hasUser&&!$hasPassword=>'WRITER_PROFILE_MISSING',
            !$hasUser=>'WRITER_PROFILE_USER_MISSING',
            !$hasPassword=>'WRITER_PROFILE_PASSWORD_MISSING',
            default=>'WRITER_PROFILE_UNAVAILABLE',
        };
    }

    private static function connect(?string &$stage=null):LegacyConnexioWeb
    {
        mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
        // Diagnostic only. UC071 still enforces DEV, the WEB session, exact
        // native DML, privileges preflight and durable journals.
        $stage=match(true) {
            !TransitionalDedicatedWebWriter::requested()=>'WRITER_FENCE_UNAVAILABLE',
            getenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED')!=='1'
                ||getenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED')!=='1'
                ||getenv('SIF_AEAT_ENABLED')!=='0'||getenv('SIF_FISCAL_QR_ENABLED')!=='0'=>'WRITER_TRANSITION_UNVERIFIED',
            default=>self::writerProfileStage(),
        };
        $web=new LegacyConnexioWeb('COURSE_CHANGE_INTRA');
        if ($web->nomBD!=='web_dev') throw new LogicException('WEB DEV required');
        $stage='WRITER_SESSION_UNAVAILABLE';
        try { $web->connectarBD(); }
        catch(IntranetCourseChangeWebQualificationFailure $error){$stage=$error->stage;throw $error;}
        catch(Throwable $error){
            if(in_array($error->getMessage(),['INTRA_MYSQL_CONNECT_FAILED','INTRA_MYSQL_CHARSET_FAILED'],true))
                $stage='WRITER_CONNECT_UNAVAILABLE';
            throw $error;
        }
        try {
            $db=$web->connexio;$db->set_charset('utf8mb4');
            $stage='JOURNAL_READ_UNAVAILABLE';
            $rows=$db->query("SELECT TABLE_NAME,ENGINE FROM information_schema.tables
                WHERE table_schema=DATABASE() AND DATABASE()='web_dev'
                AND table_name IN ('inscripcions','intra_course_change_2007','intra_course_change_request_2007',
                    'intra_course_cancellation_2008')")->fetch_all(MYSQLI_ASSOC);
            $engines=array_column($rows,'ENGINE','TABLE_NAME');
            foreach (['inscripcions'=>'ENROLLMENT_STORAGE','intra_course_change_2007'=>'CHANGE_JOURNAL',
                'intra_course_change_request_2007'=>'REQUEST_JOURNAL','intra_course_cancellation_2008'=>'CANCELLATION_JOURNAL'] as $table=>$code) {
                $stage=$code;
                self::check(($engines[$table]??null)==='InnoDB','Diari del canvi no disponible.');
            }
            $stage='NOTICE_JOURNAL';
            // No INTRA statement is qualified on the WEB account. Validate
            // both owners before any academic or economic effect.
            if(!defined(IntranetCourseChangeNoticeOwner::class.'::QUALIFICATION_REVISION')
                ||constant(IntranetCourseChangeNoticeOwner::class.'::QUALIFICATION_REVISION')!==self::NOTICE_QUALIFICATION_REVISION)
                throw new IntranetCourseChangeWebQualificationFailure('NOTICE_OWNER_RELEASE_MISMATCH','NOTICE_RELEASE',0);
            IntranetCourseChangeNoticeOwner::preflight($db);
            $stage='WRITER_SQL_MODE';
            $strict=self::one($db,"SELECT (FIND_IN_SET('STRICT_ALL_TABLES',@@SESSION.sql_mode)
                OR FIND_IN_SET('STRICT_TRANS_TABLES',@@SESSION.sql_mode)) AS ok",[]);
            self::check((int)($strict['ok']??0)===1);
            return $web;
        } catch (Throwable $e) {
            // A disconnect error must not replace the owner's typed failure,
            // and cannot turn an unsuccessful qualification into a success.
            try{$web->desconectarBD();}
            catch(Throwable $cleanup){error_log('INTRA_UC071_CONFIRM_CLEANUP');}
            throw $e;
        }
    }

    /** Read-only hosting diagnostic. Uses normal qualification; no DML or grants. */
    public static function auditWriter(): string
    {
        if (PHP_SAPI!=='cli'||getenv('SIF_ENV')!=='development')
            throw new RuntimeException('DEV CLI only',403);
        if (!self::enabled()) return 'CONFIRMATION_DISABLED';
        $stage='WRITER_SESSION_UNAVAILABLE';
        try {
            $web=self::connect($stage);
            try {
                return 'QUALIFIED';
            } finally { $web->desconectarBD(); }
        } catch (IntranetCourseChangeNoticePreflightFailure $error) {
            return $error->issues[0]->stage;
        } catch (IntranetCourseChangeWebQualificationFailure $error) {
            return $error->stage;
        } catch (Throwable $error) {
            return $stage;
        }
    }

    private static function one(mysqli $db,string $sql,array $args):?array
    {
        $rows=$db->execute_query($sql,$args)->fetch_all(MYSQLI_ASSOC);
        self::check(count($rows)<=1);
        return $rows[0]??null;
    }

    /** Do not hand off to another owner until WEB confirms release.
     * Retain an uncertain lock in the cleanup list until disconnect. */
    private static function releaseOwnedLock(mysqli $db,array &$locks,string $expected):void
    {
        self::check(end($locks)===$expected);
        $released=self::one($db,'SELECT RELEASE_LOCK(?) AS ok',[$expected]);
        self::check((int)($released['ok']??0)===1);
        array_pop($locks);
    }

    private static function source(mysqli $db,int $id,string $dni,bool $lock=false):array
    {
        $r=self::one($db,'SELECT ID,IDPAG,DNI,GENERAT,ANY,MES,CURS,PERENNE,CERTIFICAT,DATA_BAIXA,`INSC CURS` AS state FROM inscripcions
            WHERE ID=? AND BINARY DNI=BINARY ?'.($lock?' FOR UPDATE':''),[$id,$dni]);
        self::check($r!==null&&$r['DNI']===$dni&&(int)$r['IDPAG']>0);
        return $r;
    }

    public static function input(array $payload):array
    {
        self::check(count($payload)===2&&is_array($payload['target']??null)&&is_array($payload['draft']??null));
        $t=$payload['target'];$d=$payload['draft'];unset($d['consent']);
        self::check(count($t)===3&&isset($t['year'],$t['month'],$t['course'])
            &&(is_int($t['year'])||is_string($t['year']))&&preg_match('/^[0-9]{4}$/D',(string)$t['year'])===1
            &&is_string($t['month'])&&is_string($t['course'])
            &&trim($t['month'])===$t['month']&&trim($t['course'])===$t['course']
            &&$t['month']!==''&&strlen($t['month'])<=32&&$t['course']!==''&&strlen($t['course'])<=64
            &&!preg_match('/[\x00-\x1f\x7f]/',$t['month'].$t['course']));
        self::check(is_string($d['version']??null)&&preg_match('/^[a-f0-9]{64}$/D',$d['version'])===1);
        $fields=['version','kind','reason','notes','skip','price','fee','why','choice','partial','expected','paid'];
        foreach (['event_scope','source_event_scope'] as $field) if (array_key_exists($field,$d)) {
            self::check(is_string($d[$field])&&preg_match('/^[a-f0-9]{64}$/D',$d[$field])===1
                &&($d['fee']??null)===0);
            $fields[]=$field;
        }
        self::check(count($d)===count($fields)&&!array_diff($fields,array_keys($d)));
        foreach (['reason'=>500,'notes'=>1500,'why'=>180] as $k=>$max) {
            self::check(is_string($d[$k])&&mb_strlen($d[$k],'UTF-8')<=$max
                &&!preg_match('/[<>\x00-\x08\x0b\x0c\x0e-\x1f\x7f]|\[SIF_/i',$d[$k]));
        }
        self::check(trim($d['reason'])!==''&&!preg_match('/[\x00-\x1f\x7f]/',$d['reason'])&&is_int($d['kind'])&&$d['kind']>=0&&$d['kind']<=4
            &&is_bool($d['skip'])&&is_string($d['choice'])&&is_array($d['expected'])
            &&array_is_list($d['expected'])&&count($d['expected'])===3);
        foreach ([$d['price'],$d['fee'],$d['partial'],$d['paid'],...$d['expected']] as $v)
            self::check(is_int($v)&&$v>=0&&$v<=9999999999);
        if (isset($d['source_event_scope'])) self::check($d['price']===$d['expected'][0]);
        ksort($d,SORT_STRING);
        return ['target'=>['year'=>(int)$t['year'],'month'=>$t['month'],'course'=>$t['course']],'draft'=>$d];
    }

    public static function hash(array $input,string $actor,int $id,int $idpag):string
    {
        return hash('sha256',json_encode(['UC071_REQUEST_V1',$actor,$id,$idpag,self::input($input)],
            JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    }

    /** Store the new fee separately from its verified carried component.
     * Preserve the old twelve-field contract byte-for-byte for zero fees. */
    public static function recordAmounts(array $a):array
    {
        $base=array_intersect_key($a,array_flip(self::AMOUNTS));
        self::check(count($base)===count(self::AMOUNTS)&&is_int($base['fee'])&&$base['fee']>=0);
        if ($base['fee']!==0) {
            require_once __DIR__.'/IntranetCourseChangeFeeHistory.php';
            self::check(is_int($a['fee_prior']??null)&&is_int($a['fee_increment']??null));
            $parts=IntranetCourseChangeFeeHistory::breakdown($a['fee_prior'],$a['fee_increment']);
            self::check($parts['fee']===$base['fee']);
            $base+=array_intersect_key($parts,array_flip(['fee_prior','fee_increment']));
        } else {
            self::check(!array_key_exists('fee_prior',$a)&&!array_key_exists('fee_increment',$a));
        }
        return $base;
    }

    private static function existing(mysqli $db,int $id,bool $lock=false):?array
    {
        return self::one($db,'SELECT * FROM '.self::TABLE.' WHERE source_id=?'.($lock?' FOR UPDATE':''),[$id]);
    }

    /** Classify only persisted checkpoints supported by the existing owners.
     * A legacy terminal label is not an outstanding notice or permission to
     * replay. A source which changed before preparation must be reconciled.
     */
    public static function checkpointProjection(?string $phase,bool $paid,bool $verified,bool $sourceEligible):array
    {
        if ($phase===null) return $sourceEligible
            ? ['status'=>'AWAITING_EVIDENCE','resume_allowed'=>true]
            : ['status'=>'REVIEW','resume_allowed'=>false,'resume_issue'=>'SOURCE_CHANGED'];
        if ($phase==='COMPLETE') return $verified
            ? ['status'=>'COMPLETE','resume_allowed'=>false]
            : ['status'=>'REVIEW','resume_allowed'=>false,'resume_issue'=>'TERMINAL_RECEIPT_UNVERIFIED'];
        $allowed=$paid
            ? ['PAID_PREPARED','PAID_PAY_BLOCKED','PAID_DESTINATION_STAGED','PAID_MOODLE_PENDING','PAID_MOODLE_ACKNOWLEDGED']
            : ['PAY_PENDING','MOODLE_PENDING','UNPAID_MOODLE_ACKNOWLEDGED'];
        if (!in_array($phase,$allowed,true))
            return ['status'=>'REVIEW','resume_allowed'=>false,'resume_issue'=>'CHECKPOINT_REVIEW_REQUIRED'];
        return ['status'=>$phase==='UNPAID_MOODLE_ACKNOWLEDGED'?'UNPAID_NOTICE_PENDING':$phase,'resume_allowed'=>true];
    }

    private static function publicState(mysqli $db,array $source,?array $request,string $actor):array
    {
        if ($request===null) return ['enabled'=>true,'status'=>'NONE','can_resume'=>false];
        self::check((int)$request['source_id']===(int)$source['ID']&&(int)$request['source_idpag']===(int)$source['IDPAG']);
        $job=self::one($db,'SELECT phase,target_id,actor,old_idpag,new_idpag,paid_preparation,paid_stage,paid_academic,paid_moodle,paid_notice_ack,request_hash,unpaid_notice_ack FROM intra_course_change_2007 WHERE source_id=?',
            [(int)$source['ID']]);
        $target=null;$verified=false;$manualFiscal=false;$fiscalWork=null;$paidFiscalWork=null;
        $sourceEligible=$job!==null||(in_array($source['state'],['0','1'],true)
            &&!in_array((string)$source['GENERAT'],['1','2'],true)
            &&IntranetCourseChangeProgress::cancellation($db,(int)$source['ID'])===null);
        if ($job!==null) {
            self::check($job['actor']===$request['actor']&&(int)$job['old_idpag']===(int)$request['source_idpag']);
            if ($job['paid_preparation']!==null) {
                $prep=json_decode((string)$job['paid_preparation'],true,16,JSON_THROW_ON_ERROR);
                self::check(($prep['scope']['operation_key']??null)===$request['operation_key']);
                $phase=$job['phase'];
                // Staging is not fiscal completion. Do not expose private
                // document identifiers, signatures or fiscal snapshots.
                $manualFiscal=$phase==='PAID_DESTINATION_STAGED'
                    &&in_array($prep['scope']['fiscal_plan']??null,
                        ['MANUAL_REPLACEMENT','MANUAL_MULTI_REPLACEMENT','MANUAL_MIXED_REPLACEMENT','MANUAL_UNPAID_NEW','MANUAL_UNPAID_REPLACEMENT','MANUAL_UNPAID_MULTI_REPLACEMENT'],true)
                    &&array_key_exists('sif_attempted_at',$request)&&$request['sif_attempted_at']===null;
                if ($phase==='COMPLETE'&&$job['paid_notice_ack']!==null) {
                    // Do not turn malformed historic evidence into a replay.
                    try {$ack=json_decode((string)$job['paid_notice_ack'],true,16,JSON_THROW_ON_ERROR);}
                    catch (JsonException) {$ack=null;}
                    if (is_array($ack)&&is_string($ack['event']??null)) {
                        $receipt=IntranetCourseChangeNoticeOwner::receipt(IntranetCourseChangeNoticeOwner::open(),$ack['event']);
                        $verified=$receipt!==null&&IntranetCourseChangePaidTerminal::verified($request,$job,$ack,$receipt);
                    }
                }
            } else {
                $stored=self::input(json_decode($request['reviewed_input'],true,16,JSON_THROW_ON_ERROR));
                $d=$stored['draft'];$t=$stored['target'];ksort($t);
                $expected=hash('sha256',json_encode([$request['actor'],(int)$request['source_id'],$source['DNI'],
                    $t,$d['kind'],$d['reason'],$d['notes']],JSON_THROW_ON_ERROR));
                self::check(hash_equals($expected,$job['request_hash']));
                // A legacy COMPLETE label without the canonical receipt is
                // not an actionable UNPAID_NOTICE_PENDING checkpoint.
                if ($job['phase']==='COMPLETE'&&$job['unpaid_notice_ack']!==null) {
                    try {$ack=json_decode((string)$job['unpaid_notice_ack'],true,16,JSON_THROW_ON_ERROR);}
                    catch (JsonException) {$ack=null;}
                    $event=IntranetCourseChangeUnpaidCompletion::event($request['operation_key']);
                    if (is_array($ack)&&($ack['event']??null)===$event) {
                        $receipt=IntranetCourseChangeNoticeOwner::receipt(IntranetCourseChangeNoticeOwner::open(),$event);
                        $verified=$receipt!==null&&IntranetCourseChangeUnpaidCompletion::terminalProof($ack,$receipt);
                    }
                }
            }
            $target=$job['target_id']===null?null:(int)$job['target_id'];
            if ($target===null) $verified=false;
            if ($target!==null) {
                $destination=self::one($db,'SELECT ID,IDPAG,DNI FROM inscripcions WHERE ID=?',[$target]);
                self::check($destination!==null&&$destination['DNI']===$source['DNI']
                    &&(int)$destination['IDPAG']===(int)$job['new_idpag']
                    &&$target!==(int)$source['ID']);
                if ($job['paid_preparation']!==null) self::check($job['paid_stage']!==null);
            }
            if ($manualFiscal) {
                self::check(is_array($prep['scope'])&&hash_equals($job['request_hash'],
                    IntranetPaidCourseChangePreparation::digest($prep['scope']))&&$target!==null);
                $reviewed=json_decode($request['reviewed_amounts'],true,16,JSON_THROW_ON_ERROR);
                if (in_array($prep['scope']['fiscal_plan']??null,['MANUAL_REPLACEMENT','MANUAL_MULTI_REPLACEMENT','MANUAL_MIXED_REPLACEMENT'],true)) {
                    // Older staged intents may contain a disposition outside
                    // the single-scope fiscal writer contract. Keep their
                    // previous generic REVIEW/Resume UI, do not misstate a
                    // fiscal plan or turn the status endpoint into an error.
                    if (is_int($reviewed['price']??null)&&is_int($reviewed['fee']??null)
                        &&is_int($reviewed['paid']??null)
                        &&($reviewed['destination_paid']??null)===min($reviewed['paid'],$reviewed['price']+$reviewed['fee']))
                        $paidFiscalWork=self::paidFiscalWork($prep['scope'],$reviewed,$target);
                } else $fiscalWork=self::unpaidFiscalWork($prep['scope'],$reviewed,$target);
            }
            if (in_array($job['phase'],['MOODLE_PENDING','UNPAID_MOODLE_ACKNOWLEDGED','PAID_MOODLE_PENDING','PAID_MOODLE_ACKNOWLEDGED','COMPLETE'],true))
                self::check($source['state']==='C');
        }
        $checkpoint=self::checkpointProjection($job['phase']??null,($job['paid_preparation']??null)!==null,$verified,$sourceEligible);
        $phase=$checkpoint['status'];
        $result=null;
        if ($phase==='COMPLETE'&&$target!==null) {
            // One statement reads both current WEB projections. Do not reuse
            // the modal's pre-confirmation amounts, and do not infer a refund
            // or fresh payment from the original reviewed commercial estimate.
            $current=self::one($db,'SELECT o.ID AS origin_id,o.IDPAG AS origin_idpag,
                    o.PAGAMENT AS origin_paid,o.`INSC CURS` AS origin_state,
                    d.ID AS destination_id,d.IDPAG AS destination_idpag,d.A_PAGAR AS destination_price,
                    d.PAGAMENT AS destination_paid,d.`INSC CURS` AS destination_state,
                    d.ANY AS destination_year,d.MES AS destination_month,d.CURS AS destination_course
                FROM inscripcions o JOIN inscripcions d ON d.ID=? AND BINARY d.DNI=BINARY o.DNI
                WHERE o.ID=? AND BINARY o.DNI=BINARY ?',[$target,(int)$source['ID'],$source['DNI']]);
            if ($current!==null) {
                $result=self::completionProjection($current,(int)$source['ID'],
                    (int)$request['source_idpag'],$target,(int)$job['new_idpag']);
                if ($result!==null&&$job['paid_preparation']!==null) {
                    $stored=json_decode((string)$request['reviewed_amounts'],true,16,JSON_THROW_ON_ERROR);
                    self::check(is_array($prep['scope']??null)&&hash_equals($job['request_hash'],
                        IntranetPaidCourseChangePreparation::digest($prep['scope'])));
                    $result+=self::completionFees($result,$stored,$prep['scope']);
                    $result+=self::originalSurplus($request,$stored,$prep['scope']);
                }
            }
        }
        return ['enabled'=>true,'status'=>$phase,'can_resume'=>$request['actor']===$actor&&$checkpoint['resume_allowed'],
            'target_id'=>$target,'result'=>$result,'manual_fiscal_review'=>$manualFiscal,'unpaid_fiscal_work'=>$fiscalWork,'paid_fiscal_work'=>$paidFiscalWork]
            +(isset($checkpoint['resume_issue'])?['resume_issue'=>$checkpoint['resume_issue']]:[]);
    }

    /** Specific instructions for the original controlled fiscal route.
     * This is a staged obligation, not an issued document or a payment.
     * Never expose invoice UUID, signer's data, payer identity or tokens. */
    public static function unpaidFiscalWork(array $s,array $m,int $target):array
    {
        $mode=$s['fiscal_plan']??null;$invoice=$s['source_invoice']??null;
        $origin=$s['origin']??null;$price=$m['price']??null;$fee=$m['fee']??null;
        self::check(($s['schema']??null)==='UNPAID_FISCAL_COURSE_CHANGE_PREPARATION_V1'
            &&is_int($origin)&&$origin>0&&$target>0&&$origin!==$target&&($s['paid_cents']??null)===0
            &&($s['requires_invoice_scope']??null)===true
            &&($m['paid']??null)===0&&is_int($price)&&$price>0&&is_int($fee)&&$fee>=0
            &&($fee===0?(in_array($mode,['MANUAL_UNPAID_REPLACEMENT','MANUAL_UNPAID_MULTI_REPLACEMENT'],true)
                &&!array_key_exists('fee_prior',$m)&&!array_key_exists('fee_increment',$m)
                &&!array_key_exists('fee_prior_cents',$s)&&!array_key_exists('fee_increment_cents',$s)):
                (is_int($m['fee_prior']??null)&&$m['fee_prior']>=0
                &&is_int($m['fee_increment']??null)&&$m['fee_increment']>=0
                &&$m['fee_prior']+$m['fee_increment']===$fee
                &&($s['fee_prior_cents']??null)===$m['fee_prior']&&($s['fee_increment_cents']??null)===$m['fee_increment']))
            &&$price+$fee<=9999999999&&($s['destination_price_cents']??null)===$price+$fee
            &&($m['due']??null)===$price+$fee&&array_key_exists('source_invoice',$s)
            &&IntranetPaidCourseChangePreparation::validUnpaidOriginals($s));
        return ['origin_id'=>$origin,'destination_id'=>$target,'rectification_required'=>$mode!=='MANUAL_UNPAID_NEW',
            'course_cents'=>$price,'fee_cents'=>$fee,'total_cents'=>$price+$fee]
            +($mode==='MANUAL_UNPAID_MULTI_REPLACEMENT'?['rectification_count'=>count($invoice)]:[]);
    }

    /** Only the reviewed commercial terms for a protected paid staging.
     * The destination invoice amount is not known here: the real fiscal
     * owner decides full-obligation vs receipt-only coverage. No document
     * UUID, payer identity, promise of a refund or claim of payment. */
    public static function paidFiscalWork(array $s,array $m,int $target):array
    {
        $origin=$s['origin']??null;$price=$m['price']??null;$fee=$m['fee']??null;$paid=$m['paid']??null;
        $transfer=$m['destination_paid']??null;$reserve=$m['reserved_at_origin']??null;
        self::check(($s['schema']??null)==='PAID_COURSE_CHANGE_PREPARATION_V1'
            &&(($s['fiscal_plan']??null)==='MANUAL_REPLACEMENT'||IntranetPaidCourseChangePreparation::validPartialMulti($s))&&($s['requires_invoice_scope']??null)===true
            &&is_int($origin)&&$origin>0&&$target>0&&$origin!==$target
            &&is_int($price)&&$price>0&&is_int($fee)&&$fee>=0&&$price+$fee<=9999999999
            &&is_int($paid)&&$paid>0&&$paid<=9999999999&&($s['paid_cents']??null)===$paid
            &&($s['destination_price_cents']??null)===$price+$fee
            &&is_int($transfer)&&is_int($reserve)&&$transfer===min($paid,$price+$fee)&&$reserve===$paid-$transfer
            &&($m['due']??null)===$price+$fee-$paid&&($m['pending']??null)===max(0,$price+$fee-$paid)
            &&($m['excess']??null)===max(0,$paid-$price-$fee));
        if ($fee>0) self::check(is_int($m['fee_prior']??null)&&$m['fee_prior']>=0
            &&is_int($m['fee_increment']??null)&&$m['fee_increment']>=0
            &&$m['fee_prior']+$m['fee_increment']===$fee
            &&($s['fee_prior_cents']??null)===$m['fee_prior']&&($s['fee_increment_cents']??null)===$m['fee_increment']);
        else self::check(!array_key_exists('fee_prior',$m)&&!array_key_exists('fee_increment',$m)
            &&!array_key_exists('fee_prior_cents',$s)&&!array_key_exists('fee_increment_cents',$s));
        return ['origin_id'=>$origin,'destination_id'=>$target,'course_cents'=>$price,'fee_cents'=>$fee,
            'total_cents'=>$price+$fee,'paid_cents'=>$paid,'transfer_cents'=>$transfer,
            'pending_cents'=>$m['pending'],'reserved_at_origin_cents'=>$reserve]
            +(IntranetPaidCourseChangePreparation::validPartialMulti($s)?['rectification_count'=>count($s['source_invoices'])]:[])
            +(($s['fiscal_plan']??null)==='MANUAL_MIXED_REPLACEMENT'?['unfunded_count'=>count($s['source_unfunded_invoices'])]:[]);
    }

    /** Current WEB amounts are informational, after terminal proof only.
     * Later payments/returns remain visible without altering the immutable
     * historical change. No available credit or refund status is inferred. */
    public static function completionProjection(array $r,int $origin,int $from,int $destination,int $to):?array
    {
        if ($origin<1||$destination<1||$origin===$destination||$from<1||$to<1||$from===$to
            ||(string)($r['origin_id']??'')!==(string)$origin||(string)($r['origin_idpag']??'')!==(string)$from
            ||(string)($r['destination_id']??'')!==(string)$destination||(string)($r['destination_idpag']??'')!==(string)$to
            ||($r['origin_state']??null)!=='C'||!is_string($r['destination_state']??null)
            ||!preg_match('/^[01MCX]$/D',$r['destination_state'])
            ||!preg_match('/^[0-9]{4}$/D',(string)($r['destination_year']??''))
            ||!is_string($r['destination_month']??null)||!is_string($r['destination_course']??null)
            ||$r['destination_month']===''||$r['destination_course']==='') return null;
        $amount=[];
        foreach (['origin_paid','destination_price','destination_paid'] as $k) {
            if ((!is_string($r[$k]??null)&&!is_int($r[$k]??null))
                ||!preg_match('/^(0|[1-9][0-9]{0,9})(?:\.([0-9]{1,2}))?$/D',(string)$r[$k],$m)) return null;
            $amount[$k]=(int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
        }
        return ['origin_id'=>$origin,'origin_paid_cents'=>$amount['origin_paid'],
            'destination_id'=>$destination,'destination_year'=>(int)$r['destination_year'],
            'destination_month'=>$r['destination_month'],'destination_course'=>$r['destination_course'],
            'destination_state'=>$r['destination_state'],'destination_price_cents'=>$amount['destination_price'],
            'destination_paid_cents'=>$amount['destination_paid'],
            'destination_pending_cents'=>max(0,$amount['destination_price']-$amount['destination_paid']),
            'destination_excess_cents'=>max(0,$amount['destination_paid']-$amount['destination_price'])];
    }

    /** Only after terminal evidence: the independent preparation recorded
     * the same fee components as the immutable operator intent. If a later
     * WEB price differs, leave today's total as-is rather than relabel it. */
    public static function completionFees(array $result,array $reviewed,array $scope):array
    {
        $fee=$reviewed['fee']??0;
        if ($fee===0) return [];
        $a=self::recordAmounts($reviewed);
        self::check(($scope['fee_prior_cents']??null)===$a['fee_prior']
            &&($scope['fee_increment_cents']??null)===$a['fee_increment']
            &&($scope['destination_price_cents']??null)===$a['price']+$fee);
        if (($result['destination_price_cents']??null)!==$a['price']+$fee) return [];
        return ['course_price_cents'=>$a['price'],'fee_prior_cents'=>$a['fee_prior'],
            'fee_increment_cents'=>$a['fee_increment']];
    }

    /** Historical instructions only, never the current balance of an FAC044 case.
     * Called after verified terminal receipt. Omit unbound legacy data. */
    public static function originalSurplus(array $request,array $stored,array $scope):array
    {
        if (($stored['excess']??0)<=0) return [];
        try {
            $input=self::input(json_decode($request['reviewed_input'],true,16,JSON_THROW_ON_ERROR));
            $draft=$input['draft'];$target=$input['target'];
            if (!hash_equals($request['input_hash'],self::hash($input,$request['actor'],
                (int)$request['source_id'],(int)$request['source_idpag']))
                ||$scope['target_edition']!==[$target['year'],$target['month'],$target['course']]
                ||$scope['paid_cents']!==$draft['paid']
                ||$scope['destination_price_cents']!==$draft['price']+$draft['fee']) return [];
            $excess=$draft['paid']-$scope['destination_price_cents'];
            if ($excess<=0||$stored['excess']!==$excess) return [];
            $choice=$draft['choice'];
            $partial=in_array($choice,['REFUND_PART','REFUND_PART_HOLD'],true);
            if ($partial?($draft['partial']<=0||$draft['partial']>=$excess):$draft['partial']!==0) return [];
            $refund=$partial?$draft['partial']:($choice==='REFUND_ALL'?$excess:0);
            $reserve=match($choice) {
                'KEEP','REFUND_PART'=>$draft['fee']===0?$refund:null,
                'LINK_HOLD','REFUND_PART_HOLD'=>$draft['fee']>0?$excess:null,
                'REFUND_ALL','DECIDE_LATER'=>$excess,
                default=>null,
            };
            if ($reserve===null||($stored['price']??null)!==$draft['price']
                ||($stored['fee']??null)!==$draft['fee']||($stored['paid']??null)!==$draft['paid']
                ||($stored['due']??null)!==-$excess||($stored['refund']??null)!==$refund
                ||($stored['reserved_at_origin']??null)!==$reserve
                ||($stored['destination_paid']??null)!==$draft['paid']-$reserve
                ||($stored['kept_at_destination']??null)!==$excess-$reserve) return [];
            return ['original_surplus'=>['choice'=>$choice,'excess'=>$excess,
                'reserved'=>$reserve,'refund_requested'=>$refund,'kept'=>$excess-$reserve]];
        } catch (Throwable) {return [];}
    }

    public static function projection(string $actor,int $id,string $dni):array
    {
        $off=['enabled'=>false,'status'=>'UNAVAILABLE','can_resume'=>false,
            'notice_qualification_revision'=>self::NOTICE_QUALIFICATION_REVISION];
        if (getenv('SIF_ENV')!=='development') return $off+['availability_code'=>'ENVIRONMENT_NOT_SUPPORTED'];
        if (!self::enabled()) return $off+['availability_code'=>'CONFIRMATION_DISABLED'];
        $stage='WRITER_OR_JOURNAL_UNAVAILABLE';
        try { $web=self::connect($stage); }
        catch (IntranetCourseChangeNoticePreflightFailure $error) {
            $issues=$error->publicIssues();
            return $off+$issues[0]+['availability_issues'=>$issues];
        }
        catch (IntranetCourseChangeWebQualificationFailure $error) {
            // Fixed internal identifiers only; useful when the operator cannot run CLI.
            return $off+['availability_code'=>$error->stage,'availability_probe'=>$error->probe,
                'availability_mysql_errno'=>$error->mysqlErrno];
        }
        catch (Throwable $error) {
            error_log('INTRA_UC071_CONFIRM stage='.$stage.' code='.(int)$error->getCode());
            return $off+['availability_code'=>$stage];
        }
        try {
            $db=$web->connexio;
            return self::publicState($db,self::source($db,$id,$dni),self::existing($db,$id),$actor)
                +self::runtimeDiagnostics()+['notice_qualification_revision'=>self::NOTICE_QUALIFICATION_REVISION];
        } catch (Throwable) { return $off+['availability_code'=>'REQUEST_STATE_UNAVAILABLE']; }
        finally { $web->desconectarBD(); }
    }

    /** Explicit confirmation persists only the reviewed operator intent. It
     * is idempotent on source, actor, exact draft and original IDPAG. The
     * first confirmed request can be recovered even after WEB source closure. */
    public static function run(Usuari $user,string $actor,int $id,string $dni,string $action,array $payload):array
    {
        if (!self::enabled()) throw new RuntimeException('No disponible',404);
        [$sessionUser,$sessionActor]=IntranetStudentConsultationAccess::open(true);
        self::check($sessionActor===$actor&&$actor!==''&&strlen($actor)<=100
            &&($_SERVER['REQUEST_METHOD']??'')==='POST'&&$id>0&&$id<=2147483647);
        self::check(in_array($action,['confirm','resume','status'],true)&&($action==='confirm'||$payload===[]));
        $input=$action==='confirm'?self::input($payload):null;
        $web=self::connect();$db=$web->connexio;$locks=[];
        try {
            foreach (['intra-cc-command-2007:'.$id,'intra-cancel-2008:'.$id] as $lock) {
                $r=self::one($db,'SELECT GET_LOCK(?,0) AS ok',[$lock]);
                self::check((int)($r['ok']??0)===1,'La matrícula està ocupada.');
                $locks[]=$lock;
            }
            $source=self::source($db,$id,$dni);$request=self::existing($db,$id);
            if ($request!==null) {
                self::check($request['actor']===$actor,'La sol·licitud correspon a un altre operador.');
                if ($input!==null) self::check(hash_equals($request['input_hash'],self::hash($input,$actor,$id,(int)$source['IDPAG'])),
                    'Ja existeix una altra sol·licitud per aquesta matrícula.');
            } elseif ($input!==null) {
                // Fresh server-side review; no posted computed partition is trusted.
                $draft=$input['draft'];
                unset($draft['event_scope'],$draft['source_event_scope']);
                $review=IntranetCourseChangeReview::read($sessionUser,$actor,$id,$dni,$input['target'],$draft);
                self::check(($input['draft']['event_scope']??null)===($review['target']['event_scope']??null),
                    'La jornada ha canviat. Torna a consultar el destí.');
                self::check(($input['draft']['source_event_scope']??null)===($review['source']['original_context']['event_scope']??null),
                    'La jornada d’origen ha canviat. Torna a consultar la matrícula.');
                self::check(self::confirmationBlock($review)===null,'Cal revisar el destí, els imports o el tractament de l’excés.');
                $a=$review['review'];$s=$review['source'];
                self::check($s['id']===$id&&in_array($s['state'],['0','1'],true)
                    &&($s['change_progress']??null)===null&&!$s['refund_review']
                    &&$s['kind']==='I'&&!$s['shared_idpag']&&!$s['gift_relation']
                    &&self::canConfirmEvidence($review));
                $amounts=self::recordAmounts($a);
                $db->query('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$db->begin_transaction();
                $current=self::source($db,$id,$dni,true);
                self::check($current===$source&&!in_array((string)$current['GENERAT'],['1','2'],true)&&self::existing($db,$id,true)===null
                    &&IntranetCourseChangeProgress::cancellation($db,$id)===null
                    &&self::one($db,"SELECT source_id FROM intra_course_change_2007
                        WHERE source_id=? OR (target_id=? AND phase<>'COMPLETE') LIMIT 1 FOR UPDATE",[$id,$id])===null);
                if (isset($input['draft']['source_event_scope'])) {
                    self::check($current['state']==='0'&&(string)$current['PERENNE']==='0'&&(string)$current['GENERAT']==='0'
                        &&in_array((string)$current['CERTIFICAT'],['','0'],true)&&$current['DATA_BAIXA']===null);
                    require_once __DIR__.'/IntranetCourseChangeNoticeData.php';
                    IntranetCourseChangeNoticeData::lockedSourceEvent($db,
                        [(int)$current['ANY'],(string)$current['MES'],(string)$current['CURS']],$input['draft']['source_event_scope']);
                }
                // Re-read the completed fee chain under the original WEB lock.
                // Neither a client subtotal nor the unlocked preview can replace it.
                require_once __DIR__.'/IntranetCourseChangeFeeHistory.php';
                $history=IntranetCourseChangeFeeHistory::read($db,$id,$dni,$input['draft']['expected'][2],true);
                self::check($history['cents']===($amounts['fee_prior']??0)
                    &&($history['cents']===0||$history['digest']===($review['commercial_preview']['origin_fee_history_sha256']??null)),
                    'Les despeses anteriors han canviat. Revisa la sol·licitud.');
                $key='cc2007:'.bin2hex(random_bytes(24));
                $hash=self::hash($input,$actor,$id,(int)$source['IDPAG']);
                self::check($db->execute_query(IntranetCourseChangeWebScope::mutation('INSERT INTO '.self::TABLE.'
                    (source_id,source_idpag,actor,operation_key,input_hash,reviewed_input,reviewed_amounts)
                    VALUES (?,?,?,?,?,?,?)'),[$id,(int)$source['IDPAG'],$actor,$key,$hash,
                        json_encode($input,JSON_THROW_ON_ERROR),json_encode($amounts,JSON_THROW_ON_ERROR)])===true
                    &&$db->affected_rows===1&&!$db->warning_count);
                self::check($db->commit());
                $request=self::existing($db,$id);
                self::check($request!==null&&$request['operation_key']===$key&&hash_equals($request['input_hash'],$hash));
            } elseif ($action==='resume') throw new RuntimeException('No hi ha cap sol·licitud confirmada.',409);
            if ($request!==null&&$action!=='status') {
                try {
                    // Apply the same persisted checkpoint gate to a direct
                    // POST/idempotent confirmation, not only to the UI.
                    $beforeAdvance=self::publicState($db,self::source($db,$id,$dni),$request,$actor);
                    if ($beforeAdvance['can_resume']!==true) return ['ok'=>true]+$beforeAdvance;
                    // The outer command lock serializes the original intent.
                    // The specialized owner must acquire the cancellation lock.
                    self::releaseOwnedLock($db,$locks,'intra-cancel-2008:'.$id);
                    // Advance the three original paid preparation checkpoints
                    // in the same confirmation when all real proofs exist.
                    // Stop on absent/unchanged proof or an unexpected phase;
                    // never retry an uncertain commit or replay unpaid notices.
                    $job=self::one($db,'SELECT phase,paid_preparation FROM intra_course_change_2007 WHERE source_id=?',[$id]);
                    for ($step=0;$step<3;++$step) {
                        $before=$job['phase']??null;
                        self::advance($web,$request,$dni,$sessionUser);
                        $job=self::one($db,'SELECT phase,paid_preparation FROM intra_course_change_2007 WHERE source_id=?',[$id]);
                        if (!self::nextPreparationPhase($before,$job['phase']??null)) break;
                    }
                    $confirmedAmounts=json_decode((string)$request['reviewed_amounts'],true,16,JSON_THROW_ON_ERROR);
                    // The authenticated SIF endpoint selects the dedicated
                    // zero-funds owner from the immutable reviewed amounts.
                    $fiscalUnpaid=($confirmedAmounts['paid']??null)===0&&self::isUnpaidFiscalJob($job);
                    // Native SIF preparation can begin before a WEB job
                    // exists, or recover the original reservation/block. The
                    // independently signed PREPARE packet decides eligibility.
                    $nativePreparation=in_array($job['phase']??null,[null,'PAID_PREPARED','PAID_PAY_BLOCKED'],true);
                    $nativeUnpaid=($confirmedAmounts['paid']??null)===0&&($confirmedAmounts['fee']??null)===0
                        &&$job!==null&&$job['paid_preparation']===null
                        &&in_array($job['phase'],['PAY_PENDING','MOODLE_PENDING','UNPAID_MOODLE_ACKNOWLEDGED'],true);
                    $nativeFinal=(($confirmedAmounts['paid']??null)>0||$fiscalUnpaid)&&$job!==null
                        &&$job['paid_preparation']!==null&&in_array($job['phase'],
                            ['PAID_DESTINATION_STAGED','PAID_MOODLE_PENDING','PAID_MOODLE_ACKNOWLEDGED'],true);
                    if (($nativePreparation||$nativeFinal||$nativeUnpaid)&&getenv('SIF_TRANSITIONAL_COURSE_CHANGE_API_URL')) {
                        // SIF driver owns the same command lock on a dedicated
                        // WEB connection. Release before RPC; never hold across it.
                        self::releaseOwnedLock($db,$locks,'intra-cc-command-2007:'.$id);
                        require_once __DIR__.'/SifInternalApiClient.php';
                        require_once __DIR__.'/IntranetPaymentLinkAuthorization.php';
                        $roles=IntranetPaymentLinkAuthorization::signedRolesFor($sessionUser);
                        $providers=self::localProviders();
                        $dispatch=$providers['dispatchSif']??null;
                        // Older private installations retain the existing authenticated dispatch.
                        $reply=$dispatch instanceof Closure?$dispatch($sessionUser,$request)
                            :(new SifInternalApiClient())->advanceTransitionalCourseChange($actor,$roles,$id,
                                $request['operation_key'],$request['input_hash']);
                        if (($reply['_http_status']??null)!==200||($reply['ok']??null)!==true) {
                            if (($reply['status']??null)==='AWAITING_EVIDENCE')
                                return ['ok'=>true]+self::publicState($db,self::source($db,$id,$dni),
                                    self::existing($db,$id),$actor);
                            throw new DomainException('REVIEW: SIF owner result requires reconciliation');
                        }
                    }
                }
                catch (Throwable $e) {
                    // A failed call may already have committed a checkpoint
                    // on another owner. Roll back only our open transaction,
                    // then use a fresh qualified connection to read the
                    // persisted request; never authorize blind repetition.
                    error_log('INTRA_COURSE_CHANGE_ADVANCE '.get_class($e));
                    try {$db->rollback();} catch (Throwable) {}
                    $fresh=self::projection($actor,$id,$dni);
                    if ($fresh['enabled']===true&&!in_array($fresh['status'],['NONE','UNAVAILABLE'],true))
                        return ['ok'=>true]+$fresh+($fresh['can_resume']===true?['resume_issue'=>'ADVANCE_REVIEW']:[]);
                    return ['ok'=>true,'status'=>'REVIEW','enabled'=>true,'can_resume'=>false,
                        'resume_issue'=>'REQUEST_STATE_UNAVAILABLE'];
                }
            }
            return ['ok'=>true]+self::publicState($db,self::source($db,$id,$dni),$request,$actor);
        } catch (Throwable $e) {
            try {$db->rollback();} catch (Throwable) {}
            throw $e;
        } finally {
            try {foreach (array_reverse($locks) as $lock) $db->execute_query('SELECT RELEASE_LOCK(?)',[$lock])->free();}
            finally {$web->desconectarBD();}
        }
    }

    /** Confirmation records intent, not authorization for a monetary effect.
     * Missing/incomplete documents must never become a no-money conclusion. */
    /** Reuse the same constraints before journalling and at execution.
     * The current fee writer covers exactly the obligation. Any remainder
     * must stay with FAC044, never be silently reallocated. */
    public static function confirmationBlock(array $review):?string
    {
        $s=$review['source']??[];
        // Restore the original generated-certificate restriction at the
        // command boundary, not just the row action or later executor.
        if (in_array($s['original_context']['generated']??null,[1,2],true)) return 'GENERATED_CERTIFICATE';
        // Pending event registrations use the same individual owner with an
        // exact catalogue binding. Active or ambiguous academic access is quote-only.
        if (($s['original_context']['event']??false)===true&&!self::eligibleSourceEvent($review)) return 'SOURCE_EVENT_QUOTE';
        if (!empty($review['target']['event'])&&!self::eligibleEvent($review)) return 'EVENT_QUOTE';
        if (isset($s['pending_refund_case'])||($s['state']??null)==='X') return 'REFUND_HANDOFF';
        if (isset($s['change_progress'])) return 'PROGRESS_UNVERIFIED';
        if (isset($s['state'])&&!in_array($s['state'],['0','1'],true)) return 'SOURCE_STATE';
        if (!empty($s['shared_idpag'])||!empty($s['gift_relation'])||isset($s['kind'])&&$s['kind']!=='I')
            return 'LINKED_PURCHASE';
        $a=$review['review']??[];
        if (!is_int($a['price']??null)||$a['price']<=0||!is_int($a['fee']??null)||$a['fee']<0
            ||$a['price']+$a['fee']>9999999999||!is_int($a['paid']??null)||$a['paid']<0)
            return 'INVALID_TOTAL';
        if (!self::feeDispositionMatches($a)) return 'FEE_EXCESS';
        return null;
    }

    private static function feeDispositionMatches(array $a):bool
    {
        if ($a['fee']===0) return true;
        $total=$a['price']+$a['fee'];
        $due=$total-$a['paid'];$surplus=max(0,-$due);
        return ($a['due']??null)===$due&&($a['destination_paid']??null)===min($total,$a['paid'])
            &&($a['reserved_at_origin']??null)===$surplus
            &&($surplus===0
                ? (($a['refund']??null)===0&&($a['treatment']??null)==='')
                : ((in_array($a['treatment']??null,['decisio-pendent','reserva-vinculada'],true)&&($a['refund']??null)===0)
                    ||(($a['treatment']??null)==='parcial-pendent'&&is_int($a['refund']??null)
                    &&$a['refund']>0&&$a['refund']<$surplus)
                ||(($a['treatment']??null)==='devolucio-total'&&($a['refund']??null)===$surplus)));
    }

    private static function eligibleEvent(array $review):bool
    {
        return self::eventEvidence($review,$review['target']['event_scope']??null);
    }

    private static function eligibleSourceEvent(array $review):bool
    {
        $s=$review['source']??[];$c=$s['original_context']??[];$access=$s['academic_review']??[];
        return ($s['state']??null)==='0'&&($access['open_classroom']??null)===false
            &&($access['course_access']??null)==='NO_COURSE_WITHDRAWAL'
            &&($c['certificate_present']??null)===false&&($c['generated']??null)===0&&($c['event_lockable']??null)===true
            &&($s['kind']??null)==='I'&&($s['idpag_present']??null)===true
            &&($s['shared_idpag']??null)===false&&($s['gift_relation']??null)===false
            &&self::eventEvidence($review,$c['event_scope']??null);
    }

    private static function eventEvidence(array $review,mixed $scope):bool
    {
        $a=$review['review']??[];$source=$review['source']??[];
        $e=$source['economic_evidence']??[];
        if (is_int($a['paid']??null)&&$a['paid']>0) {
            return is_string($scope)&&preg_match('/^[a-f0-9]{64}$/D',$scope)===1
                &&($a['fee']??null)===0&&($a['adjustment']??null)===0
                &&($source['payment_attribution']??null)==='MATCH'
                &&($e['incomplete']??null)===false
                &&in_array($e['status']??null,['NO_DOCUMENTS','DOCUMENTS_ONLY'],true);
        }
        return is_string($scope)&&preg_match('/^[a-f0-9]{64}$/D',$scope)===1
            &&($a['paid']??null)===0&&($a['fee']??null)===0&&($a['adjustment']??null)===0
            &&($e['status']??null)==='NO_DOCUMENTS'&&($e['rows']??null)===[]&&($e['incomplete']??null)===false
            &&($source['charge_check']??null)==='NO_DIRECT_MATCH'&&($source['payment_attribution']??null)==='NO_MATCH'
            &&($review['equal_price_review']??null)==='PAY_OPEN';
    }

    public static function canConfirmEvidence(array $review):bool
    {
        if (!empty($review['target']['event'])&&!self::eligibleEvent($review)) return false;
        $s=$review['source']??[];$e=$s['economic_evidence']??[];$a=$review['review']??[];
        if (in_array($s['original_context']['generated']??null,[1,2],true)
            ||(($s['original_context']['event']??false)===true&&!self::eligibleSourceEvent($review))) return false;
        require_once __DIR__.'/IntranetCourseChangeRefunds.php';
        $refunds=$s['refunds']??null;
        if (($e['incomplete']??null)!==false || ($s['refund_review']??true)!==false
            || !is_array($refunds) || IntranetCourseChangeRefunds::needsReview($refunds)) return false;
        if (($e['status']??null)==='DOCUMENTS_ONLY') return true;
        if (($e['status']??null)!=='NO_DOCUMENTS'||($e['rows']??null)!==[]) return false;
        if (($a['paid']??null)===0) {
            return ($review['equal_price_review']??null)==='PAY_OPEN'
                &&($s['charge_check']??null)==='NO_DIRECT_MATCH'
                &&($s['payment_attribution']??null)==='NO_MATCH';
        }
        // A paid, yet unfactured, enrollment can be recorded only if the
        // SIF attributes its payment. The existing paid owner still requires
        // independent lot, ownership and fiscal proof before any effects.
        return is_int($a['paid']??null)&&$a['paid']>0
            &&($s['payment_attribution']??null)==='MATCH';
    }

    /** Only an observed forward checkpoint permits another local call. */
    public static function nextPreparationPhase(?string $before,?string $after):bool
    {
        return ($before===null&&$after==='PAID_PREPARED')
            ||($before==='PAID_PREPARED'&&$after==='PAID_PAY_BLOCKED')
            ||(in_array($before,[null,'PAY_PENDING','MOODLE_PENDING'],true)&&$after==='UNPAID_MOODLE_ACKNOWLEDGED');
    }

    /** Routing from the persisted preparation only. Owner verifies the
     * independent envelope, original key, stage proof and actual fiscal docs. */
    public static function isUnpaidFiscalJob(?array $job):bool
    {
        if ($job===null||($job['paid_preparation']??null)===null) return false;
        $prepared=json_decode((string)$job['paid_preparation'],true,16,JSON_THROW_ON_ERROR);
        return ($prepared['scope']['schema']??null)==='UNPAID_FISCAL_COURSE_CHANGE_PREPARATION_V1'
            &&($prepared['scope']['paid_cents']??null)===0;
    }

    private static function localProviderPresent():bool
    {
        $path=dirname(__DIR__).'/private/course-change-runtime.php';
        return is_file($path)&&realpath($path)===$path&&!is_link($path)&&is_readable($path)
            &&(fileperms($path)&0022)===0;
    }

    private static function localProviders():array
    {
        $path=dirname(__DIR__).'/private/course-change-runtime.php';
        if (!file_exists($path)&&!is_link($path)) return [];
        self::check(self::localProviderPresent());
        $providers=require $path;
        self::check(is_array($providers));
        return $providers;
    }

    /** File presence is not independent channel coverage. Report the two
     * contracts separately; a real owner still re-verifies every live lease. */
    public static function runtimeCapabilities(array $providers):array
    {
        $has=static function(array $names)use($providers):bool {
            foreach ($names as $name) if (!(($providers[$name]??null) instanceof Closure)) return false;
            return true;
        };
        return [
            'preparation'=>$has(['prepare']),
            'sif_dispatch'=>$has(['dispatchSif']),
            // run() uses the authenticated internal API when there is no private
            // dispatch closure. Availability of transport is not proof of a lease.
            'native_preparation_dispatch'=>trim((string)getenv('SIF_TRANSITIONAL_COURSE_CHANGE_API_URL'))!=='',
            'unpaid_fence'=>$has(['unpaidFence','unpaidGuard']),
            'paid_fence'=>$has(['sourceFence','stageFence','assertLease']),
        ];
    }

    private static function runtimeDiagnostics():array
    {
        $present=self::localProviderPresent();
        try { $caps=self::runtimeCapabilities(self::localProviders()); }
        catch (Throwable) {
            $caps=self::runtimeCapabilities([]);$caps['native_preparation_dispatch']=false;$present=false;
        }
        return ['execution_runtime_present'=>$present,
            'execution_provider_present'=>$caps['unpaid_fence']&&$caps['paid_fence'],
            'execution_capabilities'=>$caps];
    }

    /**
     * Fixed server-owned provider location; deliberately no sample provider
     * returning true. Absence of provider or evidence leaves the confirmed
     * intent pending. The private SIF worker consumes the same journal/key.
     */
    private static function advance(LegacyConnexioWeb $web,array $request,string $dni,Usuari $user):void
    {
        $db=$web->connexio;
        $providers=self::localProviders();
        $input=self::input(json_decode((string)$request['reviewed_input'],true,16,JSON_THROW_ON_ERROR));
        $amounts=json_decode((string)$request['reviewed_amounts'],true,16,JSON_THROW_ON_ERROR);
        $id=(int)$request['source_id'];$actor=$request['actor'];$key=$request['operation_key'];$d=$input['draft'];
        self::check(hash_equals($request['input_hash'],self::hash($input,$actor,$id,(int)$request['source_idpag']))
            &&is_array($amounts)&&count($amounts)===count(self::recordAmounts($amounts)));
        $job=self::one($db,'SELECT phase,paid_preparation FROM intra_course_change_2007 WHERE source_id=?',[$id]);
        $unpaidFiscal=($amounts['paid']??null)===0&&(($amounts['fee']??0)>0||self::isUnpaidFiscalJob($job));
        if (!$unpaidFiscal&&$job===null&&($amounts['paid']??null)===0
            &&is_file(dirname(__DIR__).'/private/course-change-evidence/'.hash('sha256',$key).'.json')) {
            // A real SIF discovery may find an invoice even if WEB has no
            // legacy invoice label. Only a current independently signed
            // plan selects fiscal staging; browser fields never do.
            $unpaidFiscal=IntranetCourseChangePreparationEvidence::withApproval($request,
                static function(Closure $read):bool {
                    $a=$read();
                    return ($a['paid_cents']??null)===0&&in_array($a['fiscal_plan']??null,['MANUAL_UNPAID_REPLACEMENT','MANUAL_UNPAID_MULTI_REPLACEMENT'],true);
                });
        }
        if (isset($d['event_scope'])||isset($d['source_event_scope'])) {
            self::check(!$unpaidFiscal&&$amounts['fee']===0&&$amounts['adjustment']===0);
        }
        if (($amounts['paid']??null)===0&&!$unpaidFiscal) {
            if ($job===null) {
                // A legacy preissued invoice must not enter the no-document
                // route while its independent fiscal scope is being prepared.
                $source=self::one($db,'SELECT FACTURA_RELACIONADA FROM inscripcions WHERE ID=?',[$id]);
                if ($source===null||!in_array((string)$source['FACTURA_RELACIONADA'],['','0'],true)) return;
            }
            if (($job['phase']??null)==='COMPLETE') return;
            if (($job['phase']??null)==='UNPAID_MOODLE_ACKNOWLEDGED') {
                if (!(($providers['unpaidFence']??null) instanceof Closure)) return;
                $called=false;$result=null;
                $identity=self::one($db,'SELECT CONNECTION_ID() AS id,@@server_uuid AS server',[]);
                $connection=(string)($identity['id']??'');$server=(string)($identity['server']??'');
                self::check(preg_match('/^[1-9][0-9]{0,19}$/D',$connection)===1
                    &&preg_match('/^[a-f0-9-]{36}$/Di',$server)===1);
                require_once __DIR__.'/SifInternalApiClient.php';
                require_once __DIR__.'/IntranetPaymentLinkAuthorization.php';
                $roles=IntranetPaymentLinkAuthorization::signedRolesFor($user);
                $out=$providers['unpaidFence']($request,function()use($request,$id,$dni,$input,$d,$roles,$connection,$server,$web,$user,&$called,&$result):array {
                    self::check(!$called);$called=true;
                    // Only re-read Moodle if a notice batch still needs delivery.
                    // A terminal receipt already proves the original ACK scope.
                    $recheck=static function()use($id,$dni,$input,$d):bool {
                        require_once __DIR__.'/IntranetEqualPriceCourseChange.php';
                        $academic=(new IntranetEqualPriceCourseChange())->execute($id,$dni,$input['target'],$d['kind'],$d['reason'],$d['notes'],
                            static fn():bool=>false);
                        return ($academic['status']??null)==='UNPAID_MOODLE_ACKNOWLEDGED';
                    };
                    $db=IntranetCourseChangeUnpaidNoticeRuntime::open($web,$id,$server,$connection);
                    $notice=IntranetCourseChangeNoticeOwner::open();
                    IntranetCourseChangeNoticeOwner::assertWebCutover($db);
                    $lock=static fn()=>IntranetCourseChangeUnpaidNoticeRuntime::assertLock($db,$id,$server,$connection);
                    $smtp=null;
                    $openSmtp=static function()use(&$smtp,$db,$user,$lock):IntranetCourseChangeSmtp {
                        $lock();
                        return $smtp??=IntranetCourseChangeSmtp::open($db,$user);
                    };
                    return $result=IntranetCourseChangePreparationEvidence::withApproval($request,
                        static fn(Closure $read,array $record):array=>IntranetCourseChangeUnpaidCompletion::finish($db,$notice,$request,
                            static function()use($db,$id,$server,$connection,$read):array {
                                IntranetCourseChangeUnpaidNoticeRuntime::assertOwner($db,$id,$server,$connection);
                                return $read();
                            },
                            static function(array $context,array $original)use($db,$openSmtp,$lock):array {
                                $lock();
                                $fields=IntranetCourseChangeNoticeData::read($db,$context,$original);
                                if ($fields['recipients']!==[]) $openSmtp()->assertRecipients($fields['recipients']);
                                return $fields;
                            },
                            static function(string $event,int $destination,int $idpag,string $email,int $due)use($request,$read,$record,$roles,$connection,$lock):string {
                                $lock();$read(); // same publisher lock, current independent signature
                                return (new SifInternalApiClient())->unpaidTransitionalCourseChangeInvitation(
                                    $request['actor'],$roles,['origin'=>(int)$request['source_id'],'operation_key'=>$request['operation_key'],
                                    'input_hash'=>$request['input_hash'],'command_connection'=>$connection,'approval'=>$record,
                                    'payment'=>['event'=>$event,'destination'=>$destination,'idpag'=>$idpag,'due_cents'=>$due,
                                        'recipient_sha256'=>hash('sha256',strtolower(trim($email)))]]);
                            },static fn(string $id,string $manifest,array $job,string $natural):string=>$openSmtp()->send($id,$manifest,$job,$natural),
                            static fn(string $id,string $manifest):array=>$openSmtp()->lookup($id,$manifest),$recheck));
                });
                self::check($called&&$result!==null&&$out===$result);
                return;
            }
            // Unpaid: original verified tariff or explicit reviewed adjustment; zero fee,
            // including a justified waiver of the new management charge.
            // No direct execution until the independent all-channel wrapper exists.
            if (!(($providers['unpaidFence']??null) instanceof Closure)
                || !(($providers['unpaidGuard']??null) instanceof Closure)) return;
            self::check($amounts['fee']===0&&$amounts['price']>0);
            $called=false;$result=null;
            $out=$providers['unpaidFence']($request,function()use($id,$dni,$input,$d,$request,$providers,&$called,&$result):array {
                self::check(!$called);$called=true;
                $guard=function(mysqli $db,array $context,string $actor,int $kind)use($request,$d,$providers):bool {
                    return $actor===$request['actor']&&$kind===$d['kind']
                        &&($context['commercial_preview']['target_price_cents']??null)===$d['expected'][0]
                        &&($context['confirmed_execution_price_cents']??null)===$d['price']
                        &&($context['commercial_preview']['origin_price_cents']??null)===$d['expected'][2]
                        &&$providers['unpaidGuard']($db,$context,$request)===true;
                };
                require_once __DIR__.'/IntranetEqualPriceCourseChange.php';
                return $result=(new IntranetEqualPriceCourseChange())->execute($id,$dni,$input['target'],$d['kind'],$d['reason'],$d['notes'],$guard);
            });
            self::check($called&&$result!==null&&$out===$result);
            return;
        }
        // Reserving an unpublished IDPAG requires independent preparation
        // approval, but not a fence for an effect that is not performed yet.
        // Each effect still requires its own live all-channel provider.
        $phase=$job['phase']??null;
        $needed=match($phase) {
            null=>[], 'PAID_PREPARED'=>['sourceFence','stageFence','assertLease'],
            'PAID_PAY_BLOCKED'=>['stageFence','assertLease'], default=>null,
        };
        if ($needed===null) return;
        foreach ($needed as $name) if (!(($providers[$name]??null) instanceof Closure)) return;
        // Fee-bearing replacements require independent fiscal resolution.
        // An outstanding total may include unpaid fees. The signed fiscal
        // owner certifies the separate lines and exact transferred amount.
        // An entire excess can stay at origin for the existing refund owner.
        self::check(is_int($amounts['paid'])&&($amounts['paid']>0||$unpaidFiscal)&&$amounts['price']>0
            &&self::feeDispositionMatches($amounts));
        $edition=[$input['target']['year'],$input['target']['month'],$input['target']['course']];
        // An unpublished preparation is useful only with authentic evidence;
        // no provider may substitute for it.
        if ($phase===null&&!is_file(dirname(__DIR__).'/private/course-change-evidence/'.hash('sha256',$key).'.json')) return;
        IntranetCourseChangePreparationEvidence::withApproval($request,
            function(Closure $read)use($providers,$request,$key,$actor,$id,$edition,$amounts,$d,$dni,$phase):void {
                $approval=function(mysqli $web,int $origin,string $who,array $target)use($read,$request,$key,$actor,$id,$edition,$amounts,$d):array {
                    $a=$read();
                    self::check($origin===$id&&$who===$actor&&$target===$edition
                        &&($a['operation_key']??null)===$key&&($a['request_input_hash']??null)===$request['input_hash']
                        &&($a['source_idpag']??null)===(int)$request['source_idpag']
                        &&($a['paid_cents']??null)===$amounts['paid']
                        &&($a['source_price_cents']??null)===$d['expected'][2]
                        &&($a['destination_price_cents']??null)===$amounts['price']+$amounts['fee']
                        &&($a['destination_notes']??null)===$d['notes']);
                    if ($amounts['fee']>0) {
                        self::check(($amounts['paid']===0
                                ?in_array($a['fiscal_plan']??null,['MANUAL_UNPAID_NEW','MANUAL_UNPAID_REPLACEMENT','MANUAL_UNPAID_MULTI_REPLACEMENT'],true)
                                :(($a['fiscal_plan']??null)==='MANUAL_REPLACEMENT'||IntranetPaidCourseChangePreparation::validPartialMulti($a)))
                            &&($a['fee_prior_cents']??null)===$amounts['fee_prior']
                            &&($a['fee_increment_cents']??null)===$amounts['fee_increment']);
                    } else {
                        self::check(!array_key_exists('fee_prior_cents',$a)&&!array_key_exists('fee_increment_cents',$a));
                        if ($amounts['paid']===0) self::check(in_array($a['fiscal_plan']??null,['MANUAL_UNPAID_REPLACEMENT','MANUAL_UNPAID_MULTI_REPLACEMENT'],true));
                    }
                    return $a;
                };
                $prep=new IntranetPaidCourseChangePreparation();
                // One persisted producer phase per call, never manufacture a new key.
                if ($phase===null) {
                    $prepare=$providers['prepare']??null;
                    if ($prepare instanceof Closure) $prepare($id,$dni,$edition,$approval);
                    else $prep->prepare($id,$dni,$edition,$approval);
                }
                elseif ($phase==='PAID_PREPARED') $prep->blockPrepared($id,$dni,$edition,$approval,$providers['sourceFence']);
                elseif ($phase==='PAID_PAY_BLOCKED') $prep->stageDestination($id,$dni,$edition,$approval,$providers['stageFence'],$providers['assertLease']);
            });
        // Staged and later: only the private SIF owner can advance the event.
    }

}

