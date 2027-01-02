<?php
declare(strict_types=1);
require_once __DIR__.'/EnrollmentCancellationRuntime.php';
require_once __DIR__.'/PendingRefundInbox.php';
require_once __DIR__.'/SifAuthenticatedActor.php';
require_once __DIR__.'/IntranetDevOwnerConnection.php';

use Prisma\Sif\Repository\EditionCancellationManifestRepository as Editions;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository as Locks;
use Prisma\Sif\Repository\AcademicEconomicStateEventRepository;
use Prisma\Sif\Service\CourseCancellationSpecialistLease as Lease;
use Prisma\Sif\Service\CourseCancellationSpecialistFac044 as Plan;
use Prisma\Sif\Service\IndividualSpecialistCancellationPreview as Preview;
use Prisma\Sif\Service\ManualLinkedRuntime;
use Prisma\Sif\Service\PendingRefundCases;
use Prisma\Sif\Service\IndividualSpecialistCancellationNotices;
use Prisma\Sif\Service\IndividualSpecialistCancellationReadiness;
use Prisma\Sif\Service\InvoicePaymentReservationGuard;
use Prisma\Sif\Service\FinalDebtClaimExecution;
use Prisma\Sif\Service\GroupedPaymentInvitationPolicy;
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Domain\DecimalAmount;

/** Private co-located individual owner. No mass cancellation root, no bank
 * refund, no fiscal issue. Durable approval precedes the academic commit;
 * all FAC044 reservations and the final receipt share a SIF transaction. */
final class IndividualSpecialistCancellationExecutor
{
    private const TABLE='individual_specialist_cancellation';
    public function __construct(private PDO $sif,private PDO $web,private Usuari $user){}
    private static function need(bool $ok):void
    {if(!$ok)throw new RuntimeException('Cal conciliar la baixa individual amb el propietari especialitzat.',409);}
    private static function q(PDO $db,string $sql,array $args=[]):PDOStatement
    {$q=$db->prepare($sql);if(!$q||!$q->execute($args))throw new RuntimeException('Registre de baixa no disponible',503);return $q;}
    private static function one(PDO $db,string $sql,array $args):?array
    {$r=self::q($db,$sql,$args)->fetchAll(PDO::FETCH_ASSOC);self::need(count($r)<=1);return $r[0]??null;}
    private static function json(array $a):string{return json_encode($a,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);}
    public static function digest(array $a):string{return hash('sha256',self::json($a));}
    private function source(int $id,string $dni):array
    {
        $r=self::one($this->web,'SELECT ID,IDPAG,DNI,NOM,COGNOMS,CURS,`ANY`,MES,Grup,usuari,CORREU,GENERAT,
            TIPUS_INSC,TIPUS_DESC,USOC_PAYMENT_MODEL,PERENNE,`INSC CURS` AS state,DATA_BAIXA,QUI_BAIXA,MOTIU_BAIXA,OBSERVACIONS
            FROM inscripcions WHERE ID=? AND BINARY DNI=BINARY ?'.($this->web->inTransaction()?' FOR SHARE':''),[$id,$dni]);
        self::need($r!==null&&!in_array((string)$r['GENERAT'],['1','2'],true));
        IntranetCancellationCommand::checkFinishedCourse($this->web,$r);
        return $r;
    }
    private static function identity(array $r):array
    {return array_diff_key($r,array_flip(['state','PERENNE','DATA_BAIXA','QUI_BAIXA','MOTIU_BAIXA','OBSERVACIONS']));}
    private function journal(int $id):?array
    {return self::one($this->sif,'SELECT * FROM '.self::TABLE.' WHERE enrollment_id=?'.($this->sif->inTransaction()?' FOR UPDATE':''),[$id]);}
    private function begin():void
    {self::need(!$this->sif->inTransaction()&&!$this->web->inTransaction()&&$this->sif->beginTransaction()&&$this->web->beginTransaction());}
    private function cleanup():void
    {if($this->web->inTransaction())$this->web->rollBack();if($this->sif->inTransaction())$this->sif->rollBack();}
    private function plan(array $b,array $scope,array $person,?array &$snapshot=null):array
    {
        foreach(array_keys($scope['members']) as $id){
            (new Locks())->lockInscription($this->sif,$id);
            InvoicePaymentReservationGuard::assertEnrollmentAvailable($this->sif,$id);
        }
        Lease::assertIdlePay($this->sif,$scope);
        (new TransitionalEnrollmentPaymentProjection())->assertNoPending($this->sif,array_keys($scope['members']));
        (new PendingRefundCases($this->sif))->assertIndividualSpecialistReady($b['enrollment_id']);
        return Plan::nativePlan($this->sif,$this->web,$b,$scope,$person,$snapshot);
    }
    private function noSharedAccess(array $r):void
    {
        if(!in_array($r['state'],['1','M'],true)&&(string)$r['PERENNE']!=='1')return;
        self::need(trim((string)$r['usuari'])!=='');
        // A shared Moodle right cannot be withdrawn for a different participant.
        self::need(self::q($this->web,"SELECT ID FROM inscripcions WHERE ID<>? AND usuari=? AND CURS=?
            AND (PERENNE='1' OR (`INSC CURS` IN ('1','M') AND `ANY`=? AND MES=? AND Grup=?)) LIMIT 1 FOR SHARE",
            [$r['ID'],$r['usuari'],$r['CURS'],$r['ANY'],$r['MES'],$r['Grup']])->fetchColumn()===false);
    }
    private function display(array $parts,array $snapshot):array
    {
        foreach($parts as $role=>&$part){
            $d=&$part['display'];$d['invoices']=[];$d['charges']=[];
            foreach($part['invoice_ids'] as $uuid){
                $r=self::one($this->sif,'SELECT UUID_FACTURA,NUM_VISIBLE,TIPUS_FACTURA,TOTAL FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$uuid]);
                self::need($r!==null&&$r['UUID_FACTURA']===$uuid);
                $d['invoices'][]=['number'=>$r['NUM_VISIBLE'],'type'=>$r['TIPUS_FACTURA'],'related'=>null,'cents'=>DecimalAmount::cents($r['TOTAL'])];
            }
            $receipts=[];
            foreach($part['lots'] as $lot=>$amount){$pay=$snapshot['receipt_attributions_by_lot'][$lot]['uuid_payment'];$receipts[$pay]=($receipts[$pay]??0)+$amount;}
            foreach($receipts as $pay=>$amount){
                $r=self::one($this->sif,"SELECT UUID_PAYMENT,DS_ORDER,METODE,DATA_MOVIMENT FROM payment_transaction
                    WHERE UUID_PAYMENT=? AND TIPUS_MOVIMENT='CHARGE' AND ESTAT='CONFIRMED' FOR UPDATE",[$pay]);
                self::need($r!==null);
                $d['charges'][]=['reference'=>$r['DS_ORDER']?:$pay,'owner'=>$role==='STUDENT'?'Alumne':'Titular acreditat',
                    'method'=>$r['METODE'],'cents'=>$amount,'date'=>$r['DATA_MOVIMENT']];
            }
            unset($d);
        }
        unset($part);return $parts;
    }
    public function run(int $id,string $dni,string $action,array $payload,?string $finalTicket=null):?array
    {
        [$actor,$roles]=SifAuthenticatedActor::fromUser($this->user);
        self::need(EnrollmentCancellationRuntime::transitionalEnabled()&&ManualLinkedRuntime::fenceEnabled()
            &&getenv('SIF_PENDING_REFUNDS_DEV')==='1'&&getenv('SIF_PENDING_REFUNDS_WRITE_DEV')==='1'
            &&getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')==='1'&&PendingRefundInbox::writable($actor,$roles)
            &&getenv('INTRA_CANCELLATION_2008_PAID')==='1'&&getenv('SIF_AEAT_ENABLED')==='0'&&getenv('SIF_FISCAL_QR_ENABLED')==='0');
        \Prisma\Sif\Service\TransitionalBusinessRuntime::assertDatabase($this->sif,'sif');
        \Prisma\Sif\Service\TransitionalBusinessRuntime::assertDatabase($this->web,'web');
        self::need($this->sif!==$this->web&&!$this->sif->inTransaction()&&!$this->web->inTransaction());
        if (getenv('SIF_ENV')==='preproduction') {
            require_once __DIR__.'/TransitionalDedicatedWebWriter.php';
            self::need($finalTicket===null && $this->web->query("SELECT SUBSTRING_INDEX(CURRENT_USER(),'@',1)")->fetchColumn()
                ===getenv('SIF_ENROLLMENT_CANCELLATION_WEB_USER'));
            TransitionalDedicatedWebWriter::assertPdo($this->web,'CANCELLATION',true);
        } else IntranetDevOwnerConnection::assertWebSession($this->web);
        $person=$this->source($id,$dni);$owner=Preview::owner($person);
        if($owner===null)return null;
        self::need($finalTicket===null||($owner==='PACK'&&$action==='prepare'&&preg_match('/^[a-f0-9]{64}$/D',$finalTicket)===1));
        // Financed USOC has a separate invoice account: it must not be reserved as student lots.
        if($owner==='USOC'&&$person['USOC_PAYMENT_MODEL']==='ENTITY_FINANCING')return null;
        $edition=sprintf('%s:%02d:%s',$person['ANY'],(int)$person['MES'],$person['CURS']);
        $b=['owner'=>$owner,'enrollment_id'=>$id,'edition_id'=>$edition,'actor'=>$actor];
        $name=Editions::editionLock($edition);
        $session=$this->sif->query('SELECT CONNECTION_ID()')->fetchColumn();
        self::need(self::q($this->sif,'SELECT IS_USED_LOCK(?)',[$name])->fetchColumn()===null);
        self::need((string)self::q($this->sif,'SELECT GET_LOCK(?,0)',[$name])->fetchColumn()==='1');
        $fence=fn():bool=>(string)self::q($this->sif,'SELECT IS_USED_LOCK(?)',[$name])->fetchColumn()===(string)$session;
        try{
            (new Editions())->assertIngressAvailable($this->sif,$edition);
            return Lease::runIndividualWrite($this->sif,$this->web,$b,$fence,function(Closure $current,array $scope)use($id,$dni,$action,$payload,$b,$finalTicket,$roles):array{
                $finalLocks=[];
                $claims=null;$finalActor=['actor_id'=>$b['actor'],'roles'=>$roles];
                try{
                    // Check schema even before reading a possibly absent journal.
                    if ($action==='prepare') IndividualSpecialistCancellationReadiness::assertReady($this->sif,$this->web);
                    // The edition/family lease serializes the native journal.
                    $hint=$this->journal($id);
                    $hintApproval=$hint===null?[]:json_decode($hint['approval_json'],true,64,JSON_THROW_ON_ERROR);
                    $isFinal=$finalTicket!==null||array_key_exists('final_ticket',$hintApproval);
                    if($isFinal){
                        require_once __DIR__.'/Uc012DefaulterAccess.php';
                        Uc012DefaulterAccess::assertBoundFinalAccess($this->user);
                        self::need($b['owner']==='PACK');
                        // Same named locks as the FINAL/PAY owner, never wait
                        // while holding the existing native edition lease.
                        // UC014 member locks already belong to the outer individual
                        // lease. Only the distinct FINAL invitation lock is acquired here.
                        foreach([GroupedPaymentInvitationPolicy::lockName('PACK',$scope['idpag'])] as $lock){
                            self::need(self::q($this->sif,'SELECT IS_USED_LOCK(?)',[$lock])->fetchColumn()===null);
                            $finalLocks[]=$lock;
                            self::need((string)self::q($this->sif,'SELECT GET_LOCK(?,0)',[$lock])->fetchColumn()==='1');
                        }
                    }
                    $this->begin();$person=$this->source($id,$dni);
                    foreach(array_keys($scope['members']) as $member)(new Locks())->lockInscription($this->sif,$member);
                    self::need(self::q($this->web,'SELECT enrollment_id FROM intra_course_cancellation_2008 WHERE enrollment_id=? FOR SHARE',[$id])->fetchColumn()===false);
                    $j=$this->journal($id);
                    if($isFinal)$claims=FinalDebtClaimExecution::forLockedPack($this->sif,$this->web,$scope,$finalActor);
                    if($j!==null){
                        $a=json_decode($j['approval_json'],true,64,JSON_THROW_ON_ERROR);
                        self::need(array_key_exists('final_ticket',$a)===$isFinal&&$finalTicket===null);
                        self::need($a['binding']===$b&&self::digest($a)===$j['approval_hash']
                            &&self::identity($person)===$a['identity']);
                        if($j['ack_json']!==null){
                            self::need($person['state']==='X'&&$action!=='prepare');
                            return ['ok'=>true,'phase'=>'COMPLETE','specialist_cases'=>json_decode($j['ack_json'],true,32,JSON_THROW_ON_ERROR)]
                                + ($isFinal ? [] : ['notice_states'=>\Prisma\Sif\Repository\NotificationOutboxRepository::cancellationNoticeStates(
                                    $this->sif,$a['request'],$id),'student_notice_skipped'=>$a['intent']['skip'],
                                    'tutor_notice_expected'=>isset($a['notice']['notices']['tutor_hash'])]);
                        }
                        self::need($a['scope']===$scope&&$action!=='prepare');
                        if($isFinal)$claims->checkSpecialistPack($id,$a,$j['approval_hash']);
                    }else{
                        self::need($action==='prepare'&&in_array($person['state'],$isFinal?['0','1']:['0','1','M'],true)
                            &&in_array((string)$person['DATA_BAIXA'],['','0000-00-00','0000-00-00 00:00:00'],true));
                        $paid=$scope['members'][$id]['payment_cents'];
                        self::need(($payload['expectedPaid']??null)===$paid);unset($payload['expectedPaid']);
                        $intent=IntranetCancellationCommand::normalize($payload,$paid);
                        // Never let the ordinary native route impersonate FINAL.
                        self::need($isFinal?FinalDebtClaimExecution::validFinalIntent($intent):$intent['reason']!=='Baixa no aprovat i no pagat');
                        if(!in_array($intent['choice'],['REVIEW','NO_PAYMENT'],true))
                            throw new RuntimeException('Deixa pendent de revisió econòmica el cobrament compartit.',409);
                        self::need($intent['skip']||filter_var(trim($person['CORREU']),FILTER_VALIDATE_EMAIL)!==false);
                        $notice=$isFinal?null:IntranetCancellationCommand::specialistNoticeContext($this->web,$person,$this->user);
                        $this->noSharedAccess($person);
                        $plan=$this->plan($b,$scope,$person);
                        $a=['binding'=>$b,'scope'=>$scope,'identity'=>self::identity($person),'initial_state'=>$person['state'],
                            'perennial'=>$person['PERENNE'],'observations_hash'=>self::digest([(string)$person['OBSERVACIONS']]),
                            'intent'=>$intent,'request'=>'SPECIALIST-'.bin2hex(random_bytes(16)),'plan'=>$plan,'notice'=>$notice];
                        if($isFinal){
                            self::need($finalTicket!==null);$a['final_ticket']=$finalTicket;
                            FinalDebtClaimExecution::assertSpecialistPackPlan($a);
                        }
                        $hash=self::digest($a);
                        if($isFinal)$claims->bindSpecialistPack($id,$a,$hash,$finalActor);
                        self::q($this->sif,'INSERT INTO '.self::TABLE.' (enrollment_id,approval_hash,approval_json) VALUES (?,?,?)',
                            [$id,$hash,self::json($a)]);
                        self::need($current()&&$this->web->rollBack()&&$this->sif->commit());
                        return ['ok'=>true,'phase'=>'SPECIALIST_READY','owner'=>$b['owner'],'ticket'=>$hash,'partitions'=>Preview::summarize($plan)]
                            + ($isFinal ? [] : ['draft'=>$a['intent']]);
                    }
                    $hash=$j['approval_hash'];
                    if($action==='resume')return ['ok'=>true,'phase'=>'SPECIALIST_READY','owner'=>$b['owner'],'ticket'=>$hash,'partitions'=>Preview::summarize($a['plan'])]
                            + ['draft'=>$a['intent']];
                    self::need($action==='confirm'&&array_keys($payload)===['ticket']&&is_string($payload['ticket'])&&hash_equals($hash,$payload['ticket']));
                    if($person['state']!=='X'){
                        self::need($person['state']===$a['initial_state']&&$person['PERENNE']===$a['perennial']
                            &&self::digest([(string)$person['OBSERVACIONS']])===$a['observations_hash']);
                        $this->noSharedAccess($person);
                    }
                    if(!$isFinal){
                        self::need(isset($a['notice']));
                        self::need(IntranetCancellationCommand::specialistNoticeContext($this->web,
                            array_replace($person,['state'=>$a['initial_state']]),$this->user)===$a['notice']);
                    }
                    // Refuse a missing/nontransactional journal, event or reservation table
                    // before committing the WEB academic effect, including on recovery.
                    IndividualSpecialistCancellationReadiness::assertReady($this->sif,$this->web);
                    self::need($this->plan($b,$scope,$person)===$a['plan']&&$current()&&$this->web->rollBack());
                    $guard=function(PDO $web,array $source)use($id,$dni,$a,$current,$isFinal,$scope,$finalActor,$hash):void{
                        self::need($web===$this->web&&$current());
                        $r=$this->source($id,$dni);self::need(self::identity($r)===$a['identity']);
                        if($isFinal)FinalDebtClaimExecution::forLockedPack($this->sif,$web,$scope,$finalActor)->checkSpecialistPack($id,$a,$hash);
                        $this->noSharedAccess(array_replace($r,['state'=>$a['initial_state'],'PERENNE'=>$a['perennial']]));
                        if($r['state']!=='X'){self::need($r['state']===$a['initial_state']
                            &&self::digest([(string)$r['OBSERVACIONS']])===$a['observations_hash']);}
                    };
                    $academic=(new EnrollmentCancellationAcademicService($this->web,EnrollmentCancellationRuntime::withdrawal($this->web)))
                        ->complete($id,$a['request'],$b['actor'],$a['intent']['reason'],$a['intent']['notes'],$guard,
                            $isFinal?static fn()=>self::need($current()):null,$isFinal?$scope['idpag']:null,$isFinal);
                    self::need(in_array($academic['moodle_status'],$isFinal?['REVOKED','NOT_ENROLLED']:['REVOKED','NOT_ENROLLED','NOT_APPLICABLE'],true)&&$current());
                    self::need($this->web->beginTransaction());
                    $person=$this->source($id,$dni);
                    self::need($person['state']==='X'&&$person['QUI_BAIXA']===$b['actor']&&($isFinal?str_ends_with($person['MOTIU_BAIXA'],$a['intent']['reason']):$person['MOTIU_BAIXA']===$a['intent']['reason']));
                    $snapshot=null;$plan=$this->plan($b,$scope,$person,$snapshot);self::need($plan===$a['plan']&&is_array($snapshot));
                    $parts=$this->display($plan['partitions'],$snapshot);
                    $cases=(new PendingRefundCases($this->sif))->reserveIndividualSpecialistCancellation($b,$parts,$a['request'],$a['intent']['reason'],
                        fn(PDO $db,int $enrollment):array=>$snapshot);
                    (new AcademicEconomicStateEventRepository(new UuidGenerator()))->append($this->sif,[
                        'enrollment_key'=>(string)$id,'action'=>'CANCELLATION_APPLIED','result'=>'SUCCEEDED',
                        'academic_state_before'=>$a['initial_state']==='1'?'ENROLLED':'NOT_ENROLLED','academic_state_after'=>'CANCELLED',
                        'access_state_before'=>$a['initial_state']==='1'||$a['perennial']==='1'?'ACTIVE_OR_UNKNOWN':'NOT_APPLICABLE','access_state_after'=>$academic['moodle_status']==='NOT_APPLICABLE'?'NOT_APPLICABLE':'REVOKED',
                        'economic_state_snapshot'=>'CANCELLATION_RESOLVED','economic_snapshot'=>['policy'=>'PENDING_DECISION','cases'=>$cases],
                        'rule_version'=>'UC006_SPECIALIST_V1','actor_type'=>'INTERNAL_USER','actor_id'=>$b['actor'],
                        'correlation_id'=>'CANCELLATION|'.$a['request'],'reason_code'=>$isFinal?'UC012_FINAL':'INDIVIDUAL_WITHDRAWAL',
                        'occurred_at'=>gmdate('Y-m-d H:i:s'),'metadata'=>['approval_hash'=>$hash,'academic'=>$academic,'cases'=>$cases]]);
                    if(!$isFinal)IndividualSpecialistCancellationNotices::enqueue($this->sif,$a,$hash,$academic);
                    self::need(self::q($this->sif,'UPDATE '.self::TABLE.' SET ack_json=? WHERE enrollment_id=? AND approval_hash=? AND ack_json IS NULL',
                        [self::json($cases),$id,$hash])->rowCount()===1);
                    if($isFinal)FinalDebtClaimExecution::forLockedPack($this->sif,$this->web,$scope,$finalActor)->queueSpecialistPack($id,$a,$hash);
                    self::need($current()&&$this->web->rollBack()&&$this->sif->commit());
                    return ['ok'=>true,'phase'=>'COMPLETE','specialist_cases'=>$cases]
                        + ($isFinal ? [] : ['notice_states'=>\Prisma\Sif\Repository\NotificationOutboxRepository::cancellationNoticeStates(
                            $this->sif,$a['request'],$id),'student_notice_skipped'=>$a['intent']['skip'],
                            'tutor_notice_expected'=>isset($a['notice']['notices']['tutor_hash'])]);
                }finally{
                    try{$this->cleanup();}finally{
                        $lockFailure=false;
                        foreach(array_reverse($finalLocks) as $lock){
                            try {
                                if((int)self::q($this->sif,'SELECT IS_USED_LOCK(?) = CONNECTION_ID()',[$lock])->fetchColumn()===1
                                    &&(string)self::q($this->sif,'SELECT RELEASE_LOCK(?)',[$lock])->fetchColumn()!=='1')$lockFailure=true;
                            }catch(Throwable){$lockFailure=true;}
                        }
                        self::need(!$lockFailure);
                    }
                }
            });
        }finally{self::need($fence()&&(string)self::q($this->sif,'SELECT RELEASE_LOCK(?)',[$name])->fetchColumn()==='1');}
    }
}
