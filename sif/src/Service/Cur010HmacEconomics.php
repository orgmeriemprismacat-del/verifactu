<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Closure;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EditionCancellationManifestRepository as Roots;
use Prisma\Sif\Repository\EnrollmentCancellationCaseRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

/** PAY owns economic decisions and their durable receipts only. All WEB
 * academic writes, Moodle, workflow sequencing and SMTP belong to INTRA.
 * The external lock is a real server-wide lock held by INTRA's WEB PDO. */
final class Cur010HmacEconomics
{
    private Roots $roots;
    public function __construct(private PDO $sif,private PDO $web,private string $actor,private array $roles=[],private ?Closure $openHistory=null)
    {$this->roots=new Roots();}
    private static function need(bool $ok,string $code='CUR010_ECONOMIC_SCOPE'):void
    {if (!$ok) throw new \DomainException($code,409);}
    public static function gate():void
    {
        if (getenv('SIF_ENV')!=='development'||getenv('SIF_AEAT_ENABLED')!=='0'||getenv('SIF_FISCAL_QR_ENABLED')!=='0'||!ManualLinkedRuntime::fenceEnabled())
            throw new \RuntimeException('CUR010_PAY_GATE',503);
    }
    private static function query(PDO $d,string $sql,array $params=[]):\PDOStatement
    {$q=$d->prepare($sql);if (!$q||!$q->execute($params)) throw new \RuntimeException('CUR010_READ_UNAVAILABLE',503);return $q;}
    private function root(array $s):?array
    {
        $rows=self::query($this->sif,"SELECT * FROM edition_lifecycle_event WHERE ACTION='CUR010_CANCEL_PREPARE' AND CORRELATION_ID=?",[$s['request_id']])->fetchAll(PDO::FETCH_ASSOC);
        self::need(count($rows)<=1,'CUR010_ROOT_IDENTITY_UNVERIFIED');
        if ($rows===[]) return null;
        $r=Roots::decode($rows[0]);$m=$r['manifest'];
        self::need($m['edition_id']===$s['edition_id']&&$m['actor']===$this->actor,'CUR010_ROOT_IDENTITY_UNVERIFIED');
        return $r;
    }
    private function sameServer(string $uuid):bool
    {
        return $uuid!==''&&$this->sif->query('SELECT @@server_uuid')->fetchColumn()===$uuid
            &&$this->web->query('SELECT @@server_uuid')->fetchColumn()===$uuid;
    }
    private function lock(array $s,array $lease,?string $edition=null):bool
    {
        try {
            if (!$this->sameServer($lease['server'])||$this->actor!==$s['actor']||getenv('SIF_ENV')!=='development') return false;
            $names=$edition===null?[Roots::editionLock($s['edition_id']),'cur010:'.substr(hash('sha256','request:'.$s['request_id']),0,56)]:[Roots::editionLock($edition)];
            foreach ($names as $n)
                if ((string)self::query($this->sif,'SELECT IS_USED_LOCK(?)',[$n])->fetchColumn()!==$lease['connection']) return false;
            return true;
        } catch (\Throwable) {return false;}
    }
    private function marker(array $s):bool
    {
        return self::query($this->web,'SELECT a.REQUEST_ID FROM curs c JOIN intra_cur010_edition_admission a ON a.`ANY`=c.`ANY` AND a.MES=c.MES AND a.CURS=c.CURS WHERE c.`ANY`=? AND c.MES=? AND c.CURS=?',explode(':',$s['edition_id'],3))->fetchAll(PDO::FETCH_COLUMN)===[$s['request_id']]
            && Cur010PhpAdmissionReadiness::runtimeReady($this->web);
    }
    private function roster(array $m):void
    {
        $ids=array_map('intval',self::query($this->web,"SELECT ID FROM inscripcions WHERE `ANY`=? AND MES=? AND CURS=? AND `INSC CURS`='0' ORDER BY ID",
            [$m['year'],$m['month'],$m['course_code']])->fetchAll(PDO::FETCH_COLUMN));
        self::need($ids===array_column($m['children'],'enrollment_id'),'CUR010_ROSTER_CHANGED');
        $state=self::query($this->web,'SELECT ESTAT FROM curs WHERE `ANY`=? AND MES=? AND CURS=?',[$m['year'],$m['month'],$m['course_code']])->fetchAll(PDO::FETCH_COLUMN);
        self::need($state===[$m['previous_state']==='ACTIU'?'1':'P']);
    }

    /** Report the actual failed guard, not its shared throw line. */
    public static function failureSource(\Throwable $error):string
    {
        $file=$error->getFile();$line=$error->getLine();
        $frame=$error->getTrace()[0]??[];
        if (in_array($frame['function']??null,['need','guard'],true)
            &&is_string($frame['class']??null)&&str_starts_with($frame['class'],__NAMESPACE__.'\\')
            &&($frame['file']??null)===$file&&is_int($frame['line']??null)&&$frame['line']>0)
            $line=$frame['line'];
        $source=basename($file).':'.$line;
        return preg_match('/^[A-Za-z0-9_.-]{1,100}:[0-9]+$/D',$source)?$source:'-';
    }

    /** Authorize the canonical UC006 command under the same admitted root
     * used by ordinary facts. A HMAC caller cannot select a different child,
     * commercial owner, actor, request, or non-zero generic execute. */
    public function authorizeOrdinaryCommand(array $context,array $payload):void
    {
        self::gate();
        self::need($this->sif->query('SELECT DATABASE()')->fetchColumn()==='sif_dev'
            &&$this->web->query('SELECT DATABASE()')->fetchColumn()==='web_dev','CUR010_CHILD_BINDING_UNVERIFIED');
        $s=$context['scope']??null;$lease=$context['lease']??null;
        $id=$payload['id_insc']??null;$action=$payload['action']??null;
        self::need(array_keys($context)===['scope','lease']&&is_array($s)&&is_array($lease)
            &&array_keys($s)===['edition_id','request_id','actor']&&array_keys($lease)===['server','connection']
            &&is_string($s['edition_id'])&&preg_match('/^20[0-9]{2}:(0[1-9]|1[0-2]):[A-Za-z0-9_-]{1,50}$/D',$s['edition_id'])
            &&is_string($s['request_id'])&&preg_match('/^[a-f0-9]{32}$/D',$s['request_id'])
            &&$s['actor']===$this->actor&&is_string($lease['server'])&&is_string($lease['connection'])
            &&preg_match('/^[1-9][0-9]*$/D',$lease['connection'])&&is_int($id)&&$id>0
            &&in_array($action,['status','preview','execute','apply_operator_course','academic','communicate','link_preview','link_block','fac044'],true),
            'CUR010_CHILD_BINDING_UNVERIFIED');
        self::need($this->lock($s,$lease)&&$this->marker($s),'CUR010_LEASE_LOST');
        $root=$this->root($s);self::need($root!==null,'CUR010_ORIGINAL_ROOT_MISSING');
        $m=$root['manifest'];$child=$this->child($m,['id'=>$id],'ORDINARY');
        $request=$root['baixa_requests'][$id]??null;
        $link=in_array($action,['link_preview','link_block'],true);
        if ($link) $payload['request_id']=$request;
        self::need(is_string($request)&&$request===($payload['request_id']??null),'CUR010_CHILD_BINDING_UNVERIFIED');
        $rows=self::query($this->web,'SELECT j.request_id,j.actor,j.input_hash,j.decision_json,j.phase,i.IDPAG,i.`INSC CURS` AS state
            FROM intra_course_cancellation_2008 j JOIN inscripcions i ON i.ID=j.enrollment_id
            WHERE j.enrollment_id=? AND i.`ANY`=? AND i.MES=? AND BINARY i.CURS=BINARY ?',
            [$id,$m['year'],$m['month'],$m['course_code']])->fetchAll(PDO::FETCH_ASSOC);
        self::need(count($rows)===1,'CUR010_CHILD_BINDING_UNVERIFIED');
        $r=$rows[0];$draft=json_decode((string)$r['decision_json'],true,32,JSON_THROW_ON_ERROR);
        $binding=['operation_id'=>$m['operation_id'],'event_uuid'=>$m['event_uuid'],'manifest_digest'=>$m['digest'],
            'edition_id'=>$m['edition_id'],'child_key'=>$child['child_key'],'baixa_request'=>$request];
        self::need($r['request_id']===$request&&$r['actor']===$this->actor&&is_array($draft)
            &&(!$link||(is_int($payload['idpag']??null)&&$payload['idpag']===(int)$r['IDPAG']))
            &&EnrollmentCancellationWebApproval::matchesIntentDigest($draft,$r['input_hash'])
            &&self::ordinaryCommandBinding($binding,$draft,$action,$payload,$r['phase'],$r['state']),
            'CUR010_CHILD_BINDING_UNVERIFIED');
        self::need($this->lock($s,$lease)&&$this->marker($s),'CUR010_LEASE_LOST');
    }

    /** Strict transport shape for the two original link commands. The
     * request/actor come only from the admitted root and authenticated HMAC. */
    public static function ordinaryLinkInput(array $payload,string $actor):array
    {
        $keys=['action','id_insc','idpag','source_type','reason_code'];
        $id=$payload['id_insc']??null;$idpag=$payload['idpag']??null;
        $action=$payload['action']??null;$reason=$payload['reason_code']??null;
        self::need(count($payload)===count($keys)&&array_diff($keys,array_keys($payload))===[]
            &&is_int($id)&&$id>0&&$id<=2147483647&&is_int($idpag)&&$idpag>0
            &&($payload['source_type']??null)==='CURS'
            &&(($action==='link_preview'&&$reason==='ADMIN_INVALIDATION')
                ||($action==='link_block'&&$reason==='WITHDRAWAL')),'CUR010_CHILD_BINDING_UNVERIFIED');
        return ['source_type'=>'CURS','source_id'=>(string)$id,'idpag'=>$idpag,
            'reason_code'=>$reason,'actor_id'=>$actor];
    }

    /** Reuse the canonical link owner, never a new write path. The endpoint
     * has checked HMAC and live course-state ACL before reaching this method. */
    public function ordinaryLinkCommand(array $context,array $payload):array
    {
        $input=self::ordinaryLinkInput($payload,$this->actor);
        $this->authorizeOrdinaryCommand($context,$payload);
        $service=new PaymentLinkSourceBlockService();
        // Both existing methods retain the WEB IDPAG checks. The block
        // additionally requires the real withdrawal and existing FLOW locks.
        return $payload['action']==='link_preview'
            ?$service->preview($this->sif,$this->web,$input)
            :$service->block($this->sif,$this->web,$input);
    }

    /** Pure boundary policy, also exercised without DB. */
    public static function ordinaryCommandBinding(array $binding,array $draft,string $action,array $payload,string $phase,string $state):bool
    {
        $actual=$draft['course_cancellation']??null;
        if (!is_array($actual)||count($actual)!==count($binding)) return false;
        foreach ($binding as $key=>$value) if (($actual[$key]??null)!==$value) return false;
        if (($draft['reason']??null)!=='CURS ANUL·LAT'||($draft['skip']??null)!==true
            ||!array_key_exists('tutor_hash',$draft['notices']??[])||$draft['notices']['tutor_hash']!==null
            ||($payload['request_id']??null)!==$binding['baixa_request']||!in_array($state,['0','X'],true)) return false;
        $paid=$draft['paid']??null;
        if (!is_int($paid)||$paid<0||($draft['choice']??null)!==($paid===0?'NO_PAYMENT':'REVIEW')) return false;
        return match($action) {
            'status'=>true,
            'fac044'=>$state==='X'&&$phase==='COMPLETE',
            'link_preview'=>($payload['source_type']??null)==='CURS'&&($payload['reason_code']??null)==='ADMIN_INVALIDATION',
            'link_block'=>$state==='X'&&in_array($phase,['BLOCKING_PAY','ACADEMIC','MOODLE_REVIEW'],true)
                &&($payload['source_type']??null)==='CURS'&&($payload['reason_code']??null)==='WITHDRAWAL',
            'preview'=>$state==='0'&&in_array($phase,['PREPARING','REVIEW','READY','APPLYING'],true)
                &&($payload['reason_code']??null)==='ADMIN_CANCELLATION',
            'execute'=>$state==='0'&&$phase==='APPLYING'&&$paid===0
                &&($payload['decision']??null)===['economic_action'=>'NO_RETURN','economic_reason'=>'Sense pagament ni fons atribuïts',
                    'fiscal_action'=>'NO_FISCAL_EFFECT','administrative_reason'=>'CURS ANUL·LAT'],
            'apply_operator_course'=>$state==='0'&&$phase==='REVIEW',
            'academic'=>$state==='X'&&in_array($phase,['ACADEMIC','BLOCKING_PAY','MOODLE_REVIEW'],true),
            'communicate'=>$state==='X'&&in_array($phase,['ACADEMIC','BLOCKING_PAY','MOODLE_REVIEW'],true)
                &&($payload['suppress_student_notification']??null)===true
                &&($payload['intra_2008']??null)===['tutor_hash'=>null],
            default=>false,
        };
    }

    /** Independent committed WEB readback, not a WEB writer. */
    private function editionSnapshot(array $m):array
    {
        $key=[$m['year'],$m['month'],$m['course_code']];
        $r=self::query($this->web,'SELECT ID_AULA,ESTAT FROM curs WHERE `ANY`=? AND MES=? AND CURS=?',$key)->fetchAll(PDO::FETCH_ASSOC);
        self::need(count($r)===1&&(string)$r[0]['ESTAT']==='0'&&(int)$r[0]['ID_AULA']>0);
        $room=(int)$r[0]['ID_AULA'];
        self::need((int)self::query($this->web,'SELECT COUNT(*) FROM curs WHERE ID_AULA=?',[$room])->fetchColumn()===1);
        $a=self::query($this->web,"SELECT ID_CUHO FROM aula WHERE ID_AULA=? AND AULA='A'",[$room])->fetchAll(PDO::FETCH_COLUMN);
        self::need(count($a)===1&&(string)$a[0]==='13');
        $l=self::query($this->web,"SELECT DNI_TUTOR,ID_CUHO,codi_udg FROM cursos WHERE `ANY`=? AND MES=? AND CURS=? AND AULA='A'",$key)->fetchAll(PDO::FETCH_ASSOC);
        self::need(count($l)===1&&(string)$l[0]['DNI_TUTOR']==='0'&&(string)$l[0]['ID_CUHO']==='13'&&$l[0]['codi_udg']==='');
        self::need(self::query($this->web,"SELECT ID FROM inscripcions WHERE `ANY`=? AND MES=? AND CURS=? AND `INSC CURS`='0'",$key)->fetchAll()===[]);
        foreach ($m['children'] as $c) {
            $r=self::query($this->web,"SELECT `INSC CURS` AS state,MOTIU_BAIXA FROM inscripcions WHERE ID=? AND `ANY`=? AND MES=? AND CURS=?",[$c['enrollment_id'],...$key])->fetchAll(PDO::FETCH_ASSOC);
            self::need($r===[['state'=>'X','MOTIU_BAIXA'=>$m['reason']]]);
        }
        return ['edition_id'=>$m['edition_id'],'event_uuid'=>$m['event_uuid'],'manifest_digest'=>$m['digest'],
            'classroom_id'=>$room,'state'=>'0','room_cuho'=>13,'legacy_cuho'=>13,'legacy_tutor'=>'0','legacy_udg'=>'',
            'cancelled_children'=>array_column($m['children'],'enrollment_id')];
    }

    /** Existing UC006 may have committed WEB before the PAY revocation ACK.
     * Permit its read-only PAY proof to recover only the exact existing case;
     * X by itself is not evidence and must never start another cancellation. */
    private static function ordinaryLinkCandidate(string $state,?array $case,array $blocks,string $actor):bool
    {
        if ($state==='0') return $blocks===[];
        return $state==='X'&&$case!==null
            &&in_array($case['STATE']??null,['ECONOMIC_FISCAL_APPLIED','ACADEMIC_REVIEW_REQUIRED','ACADEMIC_APPLIED','COMMUNICATION_QUEUED'],true)
            &&($blocks===[]||$blocks===[['SOURCE_TYPE'=>'CURS','REASON_CODE'=>'WITHDRAWAL','ACTOR_ID'=>$actor]]);
    }

    private function ordinary(array $m,array $child,Closure $fence):array
    {
        $id=$child['enrollment_id'];$request=Roots::childRequests($m)[$id];
        $web=self::query($this->web,"SELECT IDPAG,`INSC CURS` AS state FROM inscripcions WHERE ID=? AND `ANY`=? AND MES=? AND CURS=?",
            [$id,$m['year'],$m['month'],$m['course_code']])->fetchAll(PDO::FETCH_ASSOC);
        self::need(count($web)===1&&(int)$web[0]['IDPAG']>0);
        // Never allow a specialist or a shared payer to enter the ordinary UC006 route.
        $ordinary=self::query($this->web,"SELECT (SELECT COUNT(*) FROM inscripcions j WHERE j.IDPAG=i.IDPAG) AS members FROM inscripcions i WHERE i.ID=? AND i.TIPUS_INSC='I' AND i.TIPUS_DESC IS NOT NULL AND i.TIPUS_DESC<>4 AND COALESCE(TRIM(i.USOC_PAYMENT_MODEL),'')='' AND COALESCE(i.OBSERVACIONS,'') NOT LIKE '%CURS REGAL%' AND i.GENERAT NOT IN ('1','2') AND NOT EXISTS (SELECT 1 FROM regal g WHERE g.USAT=i.ID)",[$id])->fetchAll(PDO::FETCH_COLUMN);
        self::need(count($ordinary)===1 && ((int)$ordinary[0]===1 || ((int)$ordinary[0]>1
            && LegacyCourseChangeIdentity::matches($this->web,$id,(int)$web[0]['IDPAG'],false,(int)$ordinary[0]))));
        $row=$web[0];$idpag=(int)$row['IDPAG'];
        self::need($fence()&&$this->sif->beginTransaction());
        try {
            $root=$this->roots->child($this->sif,$m['event_uuid'],$m['edition_id'],$id,$m['actor']);
            $cases=new EnrollmentCancellationCaseRepository(new UuidGenerator());
            $cases->lockTransitionalScope($this->sif,$id,$request);
            $case=$cases->findByRequestId($this->sif,$request,true);
            $ack=$this->roots->childAck($this->sif,$root);
            if ($case!==null) self::need((int)$case['ENROLLMENT_ID']===$id&&$case['ACTOR_ID']===$m['actor']&&$case['REQUEST_ID']===$request);
            $blocks=self::query($this->sif,"SELECT SOURCE_TYPE,REASON_CODE,ACTOR_ID FROM payment_link_source_block WHERE SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND SOURCE_ID=? AND IDPAG=?",[(string)$id,$idpag])->fetchAll(PDO::FETCH_ASSOC);
            $verified=null;
            if (($case['STATE']??null)==='COMPLETED') {
                $verified=(new CourseCancellationPendingDecision($this->sif))->readCommittedChild($m['event_uuid'],$m['edition_id'],$id,$m['actor']);
                self::need($blocks===[['SOURCE_TYPE'=>'CURS','REASON_CODE'=>'WITHDRAWAL','ACTOR_ID'=>$m['actor']]]);
            }
        } finally {if ($this->sif->inTransaction()) $this->sif->rollBack();}
        if ($verified!==null) $verified['case']=array_intersect_key($verified['case'],array_flip(['REQUEST_ID','ENROLLMENT_ID','STATE','ACTOR_ID','SNAPSHOT_JSON']));
        $pay='UNKNOWN';$review='CUR010_UC006_REVIEW_PAY_IDENTITY';
        if ($verified===null&&self::ordinaryLinkCandidate($row['state'],$case,$blocks,$m['actor'])) {
            $link=(new PaymentLinkSourceBlockService())->preview($this->sif,$this->web,['source_type'=>'CURS','source_id'=>(string)$id,'idpag'=>$idpag]);
            $pending=false;$intents=new RedsysPaymentIntentRepository();
            foreach (self::query($this->sif,'SELECT DISTINCT SOURCE_TYPE FROM redsys_payment_intent WHERE IDPAG=?',[$idpag])->fetchAll(PDO::FETCH_COLUMN) as $type)
                if (!is_string($type)||$type===''||$intents->findUnnotifiedByIdpag($this->sif,$type,$idpag,true)!==[]) {$pending=true;break;}
            $unsettled=self::query($this->sif,"SELECT 1 FROM redsys_payment_intent i LEFT JOIN payment_transaction pt ON pt.DS_ORDER=i.DS_ORDER
                WHERE i.IDPAG=? AND pt.UUID_PAYMENT IS NULL AND (EXISTS (SELECT 1 FROM redsys_notifications n WHERE n.DS_ORDER=i.DS_ORDER AND n.STATUS='VALIDATED')
                OR EXISTS (SELECT 1 FROM redsys_callback_queue q WHERE q.UUID_INTENT=i.UUID_INTENT)
                OR EXISTS (SELECT 1 FROM payment_external_receipt_claim c WHERE c.RECEIPT_KEY=CONCAT('DS_ORDER|',i.DS_ORDER))) LIMIT 1",[$idpag])->fetchColumn();
            if (($link['ok']??null)===true&&($link['read_only']??null)===true&&($link['anchor_enrollment_id']??null)===$id
                &&($link['idpag']??null)===$idpag&&is_bool($link['link_blocked']??null)
                &&$link['link_blocked']===($blocks!==[])&&!$pending&&$unsettled===false) $pay='VERIFIED';
            elseif ($pending||$unsettled!==false) $review='CUR010_UC006_REVIEW_PAY_PENDING';
            elseif (($link['ok']??null)!==true) $review='CUR010_UC006_REVIEW_PAY_UNAVAILABLE';
            elseif (($link['link_blocked']??null)!==($blocks!==[])) $review='CUR010_UC006_REVIEW_LINK_BLOCKED';
        }
        if ($verified!==null) $pay='VERIFIED';
        self::need($fence());
        return ['pay'=>$pay,'pay_review_reason'=>$pay==='VERIFIED'?null:$review,'case_exists'=>$case!==null,'verified'=>$verified,'ack'=>$ack,
            'decision_pending'=>($ack['proof']['reservation']??null)==='RESERVED'
                ?CourseCancellationOperationSummary::decisionPending($this->sif,$m['actor'],$id,$ack['proof']['case_id']):null];
    }


    /** Receipt methods for the original completed full hold. The immutable
     * UC006 decision already binds the exact lots. Re-read their physical
     * receipt lineage under FLOW, never infer a method from the invoice. */
    private function committedMethods(array $m,int $id,int $paid,Closure $fence):?array
    {
        if ($paid<=0||!$fence()||!$this->sif->beginTransaction()) return null;
        try {
            $verified=(new CourseCancellationPendingDecision($this->sif))->readCommittedChild(
                $m['event_uuid'],$m['edition_id'],$id,$m['actor']);
            $d=$verified['decision'];$result=$verified['result'];
            if (($verified['case']['STATE']??null)!=='COMPLETED'||!is_string($result['reservation_id']??null)
                ||($d['mode']??null)!=='INTRA_2008'||($d['economic_action']??null)!=='REVIEW'
                ||($d['paid']??null)!==$paid||($d['hold']??null)!==$paid
                ||($d['keep']??null)!==0||($d['refund']??null)!==0) return null;
            $funds=(new TransitionalEnrollmentFundSnapshot())->read($this->sif,$id,static fn()=>[
                'web_cents'=>$paid,'protected_cents'=>null,'verified_lots'=>[]]);
            $parts=$funds['eligible_lots']??[];ksort($parts,SORT_STRING);
            $roots=$funds['receipt_attributions_by_lot']??[];
            if (($funds['receipts_verified']??null)!==true||($funds['ledger_cents']??null)!==$paid
                ||!self::originalReceiptParts($d,$parts,$roots)) return null;
            $methods=array_fill_keys(['TPV','Transferència','Manual','Compensació'],false);
            $names=['REDSYS'=>'TPV','TRANSFERENCIA'=>'Transferència','MANUAL'=>'Manual','COMPENSACIO'=>'Compensació'];
            foreach ($roots as $lot=>$root) {
                if (($root['remaining_cents']??null)!==$parts[$lot]
                    ||Cur010HistoricalReceiptEvidence::currentInvoice($lot,$root,$id,true)!==($d['uuid_original']??null)
                    ||isset($root['historical_receipt_parts'])||!CourseReceiptOwnershipJournal::uuid($root['uuid_payment']??null)) return null;
                $p=self::query($this->sif,"SELECT METODE,TIPUS_MOVIMENT FROM payment_transaction
                    WHERE UUID_PAYMENT=? AND ESTAT='CONFIRMED' AND IMPORT>0",[$root['uuid_payment']])->fetchAll(PDO::FETCH_ASSOC);
                if (count($p)!==1||!isset($names[$p[0]['METODE']])||!in_array($p[0]['TIPUS_MOVIMENT'],['CHARGE','COMPENSATION'],true)) return null;
                $methods[$names[$p[0]['METODE']]]=true;
            }
            return $fence()?$methods:null;
        } catch (\DomainException|\RuntimeException $e) {
            error_log('CUR010_COMMITTED_METHOD_REVIEW class='.get_class($e).' source='.basename($e->getFile()).':'.$e->getLine());
            return null;
        } finally {if ($this->sif->inTransaction()) $this->sif->rollBack();}
    }
    public static function originalReceiptParts(array $decision,array $parts,array $roots):bool
    {
        foreach ($parts as $lot=>$amount) if (!CourseReceiptOwnershipJournal::uuid($lot)||!is_int($amount)||$amount<=0) return false;
        ksort($parts,SORT_STRING);
        return $parts!==[]&&array_diff_key($parts,$roots)===[]&&array_diff_key($roots,$parts)===[]
            &&is_int($decision['paid']??null)&&$decision['paid']>0&&array_sum($parts)===$decision['paid']
            &&is_string($decision['parts_hash']??null)&&hash_equals($decision['parts_hash'],hash('sha256',json_encode($parts,JSON_THROW_ON_ERROR)));
    }
    /** The existing signed root owner has already enforced admission and ACL.
     * No unrelated student consultation role, additional root or writer. */
    private function ordinaryPaymentMethods(array $m,array $child,Closure $fence):array
    {
        $id=$child['enrollment_id'];$request=Roots::childRequests($m)[$id];
        $sql="SELECT IDPAG,PAGAMENT,A_PAGAR,FACTURA_RELACIONADA,`INSC CURS` AS state
            FROM inscripcions WHERE ID=? AND `ANY`=? AND MES=? AND CURS=?";
        $args=[$id,$m['year'],$m['month'],$m['course_code']];
        $before=self::query($this->web,$sql,$args)->fetchAll(PDO::FETCH_ASSOC);
        self::need($fence()&&count($before)===1&&(int)$before[0]['IDPAG']>0
            &&in_array($before[0]['state'],['0','X'],true));
        $paid=\Prisma\Sif\Domain\DecimalAmount::cents($before[0]['PAGAMENT']);
        $methods=$before[0]['state']==='X'&&$paid>0?$this->committedMethods($m,$id,$paid,$fence):null;
        $stage='CUR010_WITHDRAWAL_METHODS';
        if ($methods===null) {
            $reader=$this->openHistory??static fn()=>throw new \RuntimeException('CUR010_HISTORY_UNAVAILABLE',503);
            $reply=WithdrawalPaymentMethods::read($this->sif,$this->web,$id,$reader,$stage);
        } else $reply=['ok'=>true,'coverage'=>'AL012_VERIFIED_METHODS','id_insc'=>$id,'methods'=>$methods];
        self::need($fence()&&self::query($this->web,$sql,$args)->fetchAll(PDO::FETCH_ASSOC)===$before);
        return $reply+['binding'=>['operation_id'=>$m['operation_id'],'event_uuid'=>$m['event_uuid'],'manifest_digest'=>$m['digest'],
            'edition_id'=>$m['edition_id'],'child_key'=>$child['child_key'],'baixa_request'=>$request]];
    }

    /** The child owner is a PAY authority. Do not require its release
     * switches in INTRA, or confuse an absent executor with classification. */
    private function childGate(array $owners):void
    {
        if ($owners===[]) return;
        self::need(array_is_list($owners)&&count($owners)<=5);
        foreach ($owners as $owner) self::need(is_string($owner)&&in_array($owner,['ORDINARY','PACK','GRUP','USOC','REGAL'],true));
        self::need(array_unique($owners)===$owners);
        self::need(in_array('FAC044_READ',$this->roles,true)&&in_array('FAC044_WRITE',$this->roles,true),
            'CUR010_OWNER_PAY_FAC044_ACL');
        self::need(getenv('SIF_PENDING_REFUNDS_DEV')==='1'&&getenv('SIF_PENDING_REFUNDS_WRITE_DEV')==='1'
            &&getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')==='1','CUR010_OWNER_PAY_FAC044_DISABLED');
        self::need(Cur010PhpAdmissionReadiness::ownerDependenciesReady($this->web,$owners),'CUR010_OWNER_WEB_CHILD_SCHEMA');
        if (array_diff($owners,['ORDINARY'])!==[])
            self::need(Cur010NativeEconomics::installed($this->sif,$this->web),'CUR010_OWNER_PAY_SPECIALIST_SCHEMA');
    }
    private function specialistGate():void
    {
        // Preserve the actual runtime gate on each specialist mutation.
        self::need(in_array('FAC044_READ',$this->roles,true)&&in_array('FAC044_WRITE',$this->roles,true)
            &&getenv('SIF_PENDING_REFUNDS_DEV')==='1'&&getenv('SIF_PENDING_REFUNDS_WRITE_DEV')==='1'
            &&getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')==='1'&&Cur010NativeEconomics::installed($this->sif,$this->web),
            'CUR010_SPECIALIST_EXECUTOR_UNAVAILABLE');
    }
    private function specialist(array $m,array $args,array $scope,array $lease,Closure $rootFence,string $action):array
    {
        $this->specialistGate();
        self::need(is_int($args['id']??null));
        $c=null;
        foreach ($m['children'] as $candidate) if ($candidate['enrollment_id']===$args['id']) $c=$candidate;
        self::need(is_array($c)&&in_array($c['commercial_owner']??null,['PACK','GRUP','USOC','REGAL'],true));
        $b=Cur010NativeEconomics::binding($m,$c);
        $owner=new Cur010NativeEconomics($b['owner'],$this->actor);
        if ($action==='specialist_facts') return $owner->facts($this->sif,$this->web,$m,$c,$rootFence);
        $original=CourseCancellationSpecialistLease::load($this->web,$b);
        if ($action==='specialist_scope') return $original;
        // INTRA retains these named locks over the HMAC round trips and
        // actual WEB/Moodle invocation. No PAY worker waits for INTRA.
        $whole=function()use($rootFence,$scope,$lease,$original,$b):bool {
            if (!$rootFence()||!$this->commercialLocks($scope,$lease,$original)) return false;
            CourseCancellationSpecialistLease::assertMarkers($this->web,$original,$b['edition_id'],$b['operation_id']);
            return CourseCancellationSpecialistLease::load($this->web,$b)===$original;
        };
        self::need($whole(),'CUR010_SPECIALIST_LEASE_LOST');
        foreach ($original['editions'] as $e) if ($e!==$m['edition_id'])
            $this->roots->assertIngressAvailable($this->sif,$e,fn()=> $this->lock($scope,$lease,$e));
        $ids=array_keys($original['members']);$markers=implode(',',array_fill(0,count($ids),'?'));
        $staged=self::query($this->web,"SELECT source_id,target_id FROM intra_course_change_2007 WHERE target_id IN ($markers)
            AND phase IN ('PAID_DESTINATION_STAGED','PAID_MOODLE_PENDING','PAID_MOODLE_ACKNOWLEDGED')",$ids)->fetchAll(PDO::FETCH_ASSOC);
        CrossChannelEnrollmentLease::assertStagedAdmission($staged,null);
        CourseCancellationSpecialistLease::assertIdlePay($this->sif,$original);
        if ($original['gift_id']!==null) {
            $gift=new \Prisma\Sif\Repository\GiftRedemptionEvidenceReader();
            self::need($gift->read($this->web,$this->sif,$b['enrollment_id'],$original['gift_id'])===\Prisma\Sif\Repository\GiftRedemptionEvidenceReader::VERIFIED);
        }
        if ($action==='specialist_approve') {$owner->approve($this->sif,$this->web,$b,$args['proof_hash'],$whole);$result=['recorded'=>true];}
        elseif ($action==='specialist_academic_approval') $result=$owner->academicApproval($this->sif,$this->web,$b,$args['proof_hash'],$whole);
        elseif ($action==='specialist_academic_ack') {
            $owner->recordAcademic($this->sif,$this->web,$b,$args['decision_hash'],$args['academic'],$whole);$result=['recorded'=>true];
        } elseif ($action==='specialist_fac044') {
            $n=$owner->read($this->sif,$this->web,$b,$whole);
            self::need($n['phase']==='FAC044_READY'&&$n['proof_hash']===$args['proof_hash']);
            $result=CourseCancellationSpecialistFac044::execute($this->sif,$this->web,$b,$original,$n,$owner->readReservationApproval(...),$whole);
        } else throw new \DomainException('CUR010_ECONOMIC_ACTION',422);
        self::need($whole());CourseCancellationSpecialistLease::assertIdlePay($this->sif,$original);return $result;
    }
    private function commercialLocks(array $scope,array $lease,array $commercial):bool
    {
        foreach ($commercial['editions'] as $e) if (!$this->lock($scope,$lease,$e)) return false;
        foreach (array_keys($commercial['members']) as $id)
            if ((string)self::query($this->sif,'SELECT IS_USED_LOCK(?)',['intra-cancel-2008:'.$id])->fetchColumn()!==$lease['connection']) return false;
        return true;
    }

    public function run(array $p):array
    {
        self::gate();
        $action=$p['action']??null;
        if ($action==='readiness'&&count($p)===2&&is_string($p['server']??null))
            return ['ready'=>$this->sameServer($p['server'])];
        // Read-only DEV UI advisory: this is runtime readiness, not accreditation.
        // The scoped action below still requires real edition and request leases.
        if ($action==='cancellation_readiness'&&count($p)===2&&is_string($p['server']??null)) {
            $same=$this->sameServer($p['server']);
            $diagnostic=$same?Cur010PhpAdmissionReadiness::runtimeStatus($this->web):'SERVER_MISMATCH';
            $ready=$diagnostic==='RUNTIME_READY';
            if ($this->actor!=='meriem_developer') return ['ready'=>$ready];
            return ['ready'=>$ready,'diagnostic'=>$diagnostic,
                'accreditation'=>'DEFERRED'];
        }
        $s=$p['scope']??null;$lease=$p['lease']??null;$args=$p['args']??null;
        self::need(count($p)===4&&is_string($action)&&is_array($s)&&array_keys($s)===['edition_id','request_id','actor']
            &&is_array($lease)&&array_keys($lease)===['server','connection']&&is_array($args)
            &&is_string($s['edition_id'])&&is_string($s['request_id'])&&preg_match('/^[a-f0-9]{32}$/D',$s['request_id'])
            &&$s['actor']===$this->actor&&is_string($lease['server'])&&is_string($lease['connection'])
            &&preg_match('/^[1-9][0-9]*$/D',$lease['connection']));
        $held=fn():bool=>$this->lock($s,$lease);
        self::need($held(),'CUR010_LEASE_LOST');
        // A caller holding a lock for a differently cased alias must not
        // access the real edition. Verify the actual unique WEB parent.
        self::need(preg_match('/^20[0-9]{2}:(0[1-9]|1[0-2]):[A-Za-z0-9_-]{1,50}$/D',$s['edition_id'])===1,
            'CUR010_EDITION_IDENTITY_UNVERIFIED');
        $parts=explode(':',$s['edition_id'],3);
        $canonical=self::query($this->web,'SELECT CURS FROM curs WHERE `ANY`=? AND MES=? AND UPPER(CURS)=UPPER(?) LIMIT 2',$parts)->fetchAll(PDO::FETCH_COLUMN);
        self::need($canonical===[$parts[2]],'CUR010_EDITION_IDENTITY_UNVERIFIED');
        if ($action==='admission_readiness') {
            self::need($args===[]);
            $ready=Cur010PhpAdmissionReadiness::runtimeReady($this->web);
            self::need($held(),'CUR010_LEASE_LOST');
            return ['ready'=>$ready];
        }
        if ($action==='ingress') {
            try {
                $this->roots->assertIngressAvailable($this->sif,$s['edition_id'],$held);
            } catch (\DomainException $e) {
                // A durable unresolved cancellation is a conflict, not a
                // generic infrastructure outage; preserve the original root.
                if ($e->getMessage()==='CUR010 edition cancellation pending')
                    throw new \DomainException('CUR010_ADMISSION_BUSY',409,$e);
                if ($e->getMessage()==='CUR010 ingress lock not owned')
                    throw new \DomainException('CUR010_LEASE_LOST',409,$e);
                throw $e;
            }
            return ['available'=>true];
        }
        if ($action==='lookup') return ['root'=>$this->root($s)];
        $fence=fn():bool=>$held()&&$this->marker($s);
        self::need($fence(),'CUR010_ADMISSION_LOST');
        if ($action==='child_ready') {
            self::need(array_keys($args)===['owners']&&is_array($args['owners'])&&$args['owners']!==[]);
            $this->childGate($args['owners']);
            self::need($fence(),'CUR010_ADMISSION_LOST');
            return ['ready'=>true];
        }
        if ($action==='specialist_ready') {$this->specialistGate();return ['ready'=>true];}
        if ($action==='open') {
            $candidate=$args['candidate']??null;$previous=$args['previous']??null;$fp=$args['fingerprint']??null;
            self::need(is_string($previous)&&is_string($fp)&&is_bool($args['resume']??null));
            if ($args['resume'] && $this->actor!=='meriem_developer') throw new \RuntimeException('CUR010_RECOVERY_DEVELOPER_ONLY',403);
            $existing=$this->root($s);
            if ($existing!==null) self::need($existing['manifest']['previous_state']===$previous,'CUR010_ROOT_PREVIOUS_STATE_MISMATCH');
            if ($existing===null && $args['resume']) throw new \DomainException('CUR010_ORIGINAL_ROOT_MISSING',409);
            if ($existing!==null && !$args['resume']) throw new \DomainException('CUR010_ORIGINAL_RECOVERY_REQUIRED',409);
            if ($existing===null) {
                self::need(is_array($candidate)&&is_array($candidate['manifest']??null));
                $m=$candidate['manifest'];Roots::childRequests($m);$this->roster($m);
                $owners=array_values(array_unique(array_map(static fn(array $child):string=>$child['commercial_owner']??'ORDINARY',$m['children'])));
                $this->childGate($owners);
            }
            return $this->roots->withRoot($this->sif,$s['request_id'],$s['edition_id'],$this->actor,$previous,$fp,
                static fn(string $uuid):array=>$candidate,static fn()=>$fence(),static fn(array $r):array=>['root'=>$r],
                null,$args['resume'],$candidate['manifest']['event_uuid']??null,$fence);
        }
        $r=$this->root($s);self::need($r!==null);$m=$r['manifest'];
        if (in_array($action,['ordinary_batch','specialist_batch'],true)) {
            $rows=[];
            foreach ($m['children'] as $c) {
                $id=$c['enrollment_id'];$owner=$c['commercial_owner']??'ORDINARY';
                if ($owner==='ORDINARY') $rows[$id]=$this->ordinary($m,$c,$fence);
                elseif (in_array($owner,['PACK','GRUP','USOC','REGAL'],true)&&$action==='specialist_batch')
                    $rows[$id]=$this->specialist($m,['id'=>$id],$s,$lease,$fence,'specialist_facts');
                else $rows[$id]=$c+['specialist'=>$owner,'pay'=>'UNKNOWN','handoff'=>'UNKNOWN','academic'=>'UNKNOWN','reservation'=>'UNKNOWN'];
            }
            self::need($fence());return ['children'=>$rows];
        }
        if (in_array($action,['ordinary_fac044_scope','ordinary_fac044'],true)) {
            $this->childGate(['ORDINARY']);
            self::need(array_keys($args)===($action==='ordinary_fac044_scope'?['id']:['id','name']));
            $child=$this->child($m,$args,'ORDINARY');$id=$child['enrollment_id'];
            $payload=['action'=>'fac044','id_insc'=>$id,'request_id'=>$r['baixa_requests'][$id]];
            $context=['scope'=>$s,'lease'=>$lease];
            $this->authorizeOrdinaryCommand($context,$payload);
            $original=CourseCancellationOrdinaryFac044::load($this->web,$m,$id);
            if ($action==='ordinary_fac044_scope') return $original;
            self::need(is_string($args['name']??null),'CUR010_FAC044_EVIDENCE_REVIEW');
            $whole=function()use($fence,$s,$lease,$m,$id,$original,$context,$payload):bool {
                if (!$fence()||!$this->commercialLocks($s,$lease,$original)) return false;
                CourseCancellationSpecialistLease::assertMarkers($this->web,$original,$m['edition_id'],$m['operation_id']);
                $this->authorizeOrdinaryCommand($context,$payload);
                return CourseCancellationOrdinaryFac044::load($this->web,$m,$id)===$original;
            };
            self::need($whole(),'CUR010_SPECIALIST_LEASE_LOST');
            foreach ($original['editions'] as $e) if ($e!==$m['edition_id'])
                $this->roots->assertIngressAvailable($this->sif,$e,fn()=> $this->lock($s,$lease,$e));
            $result=CourseCancellationOrdinaryFac044::execute($this->sif,$this->web,$m,$id,$args['name'],$original,$whole);
            self::need($whole(),'CUR010_SPECIALIST_LEASE_LOST');return $result;
        }
        if ($action==='ordinary_payment_methods') self::need(array_keys($args)===['id']);
        if (str_starts_with($action,'specialist_')) return $this->specialist($m,$args,$s,$lease,$fence,$action);
        $edition=new CourseCancellationEditionCommit();$notices=new CourseCancellationNoticeOutbox();
        $result=match($action) {
            'ordinary'=>$this->ordinary($m,$this->child($m,$args,'ORDINARY'),$fence),
            'ordinary_payment_methods'=>$this->ordinaryPaymentMethods($m,$this->child($m,$args,'ORDINARY'),$fence),
            'edition_facts'=>$edition->facts($this->sif,$m),
            'edition_prepare'=>$edition->prepareExternal($this->sif,$m,$fence),
            'edition_ack'=>$edition->acknowledgeExternal($this->sif,$m,$args['prepare'],$args['snapshot'],$fence,fn()=>$this->editionSnapshot($m)),
            'notice_facts'=>$notices->facts($this->sif,$m,$fence),
            'notice_contacts'=>$this->noticeContacts($edition,$m,$args,$fence),
            'notice_stage'=>$this->stageNotices($notices,$edition,$m,$args,$fence),
            'notice_next'=>['pending'=>$notices->nextPending($this->sif,$m,$fence,true)],
            'notice_claim'=>$notices->claimQa($this->sif,$m,$args['key'],$args['recipient_hash'],$args['envelope_hash'],$fence),
            'notice_complete'=>$notices->completeQa($this->sif,$m,$args['key'],$args['recipient_hash'],$args['envelope_hash'],$args['attempt'],$fence),
            'terminal'=>$this->roots->withRoot($this->sif,$s['request_id'],$s['edition_id'],$this->actor,$m['previous_state'],'',
                static fn()=>throw new \LogicException('CUR010 root absent'),static fn()=>$fence(),
                static fn()=>['status'=>'ACADEMIC_COMPLETED_ECONOMIC_DECISIONS_SEPARATE'],static fn()=>$args['proof'],true,null,$fence),
            'summary'=>CourseCancellationOperationSummary::fromFacts($m,$args['facts']),
            default=>throw new \DomainException('CUR010_ECONOMIC_ACTION',422),
        };
        self::need($fence());return $result;
    }
    private function child(array $m,array $args,string $owner):array
    {
        self::need(is_int($args['id']??null));
        foreach ($m['children'] as $c) if ($c['enrollment_id']===$args['id']&&($c['commercial_owner']??'ORDINARY')===$owner) return $c;
        throw new \DomainException('CUR010_CHILD_SCOPE',409);
    }
    private function noticeContacts(CourseCancellationEditionCommit $e,array $m,array $args,Closure $fence):array
    {
        self::need($args===[]&&$fence());
        $facts=$e->facts($this->sif,$m);
        self::need($facts['edition_commit']==='COMMITTED'&&$facts['web_snapshot']===$this->editionSnapshot($m));
        $scope=Cur010NoticeAudience::read($this->sif,$this->web,$m);
        self::need($fence());
        return $scope;
    }
    private function stageNotices(CourseCancellationNoticeOutbox $n,CourseCancellationEditionCommit $e,array $m,array $a,Closure $fence):array
    {
        $facts=$e->facts($this->sif,$m);
        self::need($facts['edition_commit']==='COMMITTED'&&$facts['web_snapshot']===$this->editionSnapshot($m));
        $audience=$this->noticeContacts($e,$m,[],$fence)['audience'];
        return $n->stage($this->sif,$m,$a['intents'],$fence,$audience);
    }
}
