<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Closure;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Repository\EnrollmentDirectChargeMethodReader;
use Prisma\Sif\Repository\EnrollmentPaymentMethodSearch;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

/** UC071 zero-money/no-document owner. Uses the independently signed PREPARE
 * domain and existing all-channel admission qualification, not a local mutex
 * or a synthetic invoice. The original academic and notice journals remain
 * the only writers; no event, FLOW movement, or fiscal document is created. */
final class TransitionalCourseChangeNativeUnpaid
{
    private static function need(bool $ok):void
    {if(!$ok)throw new \DomainException('REVIEW: native unpaid course change not qualified');}

    private static function rows(PDO $db,string $sql,array $args=[]):array
    {
        $q=$db->prepare($sql);self::need($q!==false&&$q->execute($args));
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function one(PDO $db,string $sql,array $args=[]):?array
    {
        $rows=self::rows($db,$sql,$args);self::need(count($rows)<=1);
        return $rows[0]??null;
    }

    private static function scalar(PDO $db,string $sql,array $args=[]):mixed
    {
        $q=$db->prepare($sql);self::need($q!==false&&$q->execute($args));
        return $q->fetchColumn();
    }

    private static function cents(mixed $v):int
    {
        self::need((is_int($v)||is_string($v))&&preg_match('/^([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D',(string)$v,$m)===1);
        return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
    }

    public static function noDocumentApproval(array $a):bool
    {
        return ($a['unpaid_no_document']??null)===true&&($a['paid_cents']??null)===0
            &&($a['fiscal_resolved']??null)===true&&($a['requires_invoice_scope']??null)===false
            &&($a['fiscal_action']??null)==='NONE'&&!array_key_exists('fiscal_plan',$a)
            &&!array_key_exists('manual_fiscal_resolution',$a)
            &&!array_key_exists('fiscal_issue_plan',$a)&&!array_key_exists('unpaid_fiscal_resolution',$a)
            &&!array_key_exists('fee_prior_cents',$a)&&!array_key_exists('fee_increment_cents',$a)
            &&(!array_key_exists('source_invoice',$a)||$a['source_invoice']===null);
    }

    /** Zero current balance alone is insufficient. Verify actual historical
     * movements, documents, payment receipts and pending projection/returns
     * using the same SIF authority as the original unpaid invitation. */
    public static function assertNoMoneyLocked(PDO $sif,array $ids):void
    {
        self::need($sif->inTransaction()&&getenv('SIF_ENV')==='development'
            &&self::scalar($sif,'SELECT DATABASE()')==='sif_dev'&&$ids!==[]);
        $keys=array_keys($ids);sort($keys,SORT_NUMERIC);
        SensitiveDiscountPaymentFence::lockAndAssertIds($sif,$keys);
        (new TransitionalEnrollmentPaymentProjection())->assertNoPending($sif,$keys);
        foreach ($ids as $id=>$idpag) {
            self::need(is_int($id)&&$id>0&&is_int($idpag)&&$idpag>0
                &&(new PendingRefundCases($sif))->reservations($id)===[]
                &&self::rows($sif,'SELECT case_id FROM pending_refund_lot WHERE enrollment_id=? LIMIT 1 FOR UPDATE',[$id])===[]
                &&(new TransitionalEnrollmentFundSnapshot())->inspectInvoiceReceipts($sif,$id)===[]
                &&self::rows($sif,'SELECT UUID_PAYMENT FROM payment_transaction WHERE IDPAG=? LIMIT 1 FOR UPDATE',[$idpag])===[]
                &&self::rows($sif,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE ID_INSC_ORIGEN=? OR ID_INSC_DESTI=? LIMIT 1 FOR UPDATE',[$id,$id])===[]
                &&self::rows($sif,'SELECT UUID_EVENT FROM course_change_event WHERE SOURCE_ENROLLMENT_ID=? OR TARGET_ENROLLMENT_ID=? LIMIT 1 FOR UPDATE',[$id,$id])===[]);
            foreach (['fact_rels','factura_linia'] as $table)
                self::need(self::rows($sif,"SELECT SOURCE_ID FROM $table WHERE SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT') AND SOURCE_ID=? LIMIT 1 FOR UPDATE",[$id])===[]);
        }
    }

    private static function blockProof(PDO $sif,array $a,array $ids):void
    {
        TransitionalCourseChangePaymentGate::assertOriginalBlock(self::rows($sif,"SELECT SOURCE_TYPE,SOURCE_ID,IDPAG,REASON_CODE,ACTOR_ID
            FROM payment_link_source_block WHERE SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND (SOURCE_ID=? OR IDPAG=?) LIMIT 3 FOR UPDATE",
            [(string)$a['origin'],$a['source_idpag']]),$a['origin'],$a['source_idpag'],$a['actor']);
        $repo=new RedsysPaymentIntentRepository();
        foreach ($ids as $id=>$pag) foreach (['CURS','USOC_ALUMNE'] as $type)
            self::need($repo->findUnnotifiedBySource($sif,$type,(string)$id,true,null,true)===[]
                &&$repo->findUnnotifiedByIdpag($sif,$type,$pag,true,true)===[]);
    }

    private static function liveMoney(PDO $sif,PDO $web,array $a,array $ids,bool $blocked,array $config):void
    {
        self::need(!$sif->inTransaction()&&$sif->beginTransaction());
        try {
            self::assertNoMoneyLocked($sif,$ids);
            // Same scoped UC071 readers as the original signed RPC, including
            // the GESTIO historical fallback. A missing reader or ambiguity
            // must throw, not become a negative match.
            $historyDb=null;
            $history=static function()use($config,&$historyDb):PDO{
                return $historyDb??=ConnectionFactory::makeLegacyHistory($config);
            };
            $reader=new EnrollmentPaymentMethodSearch();
            foreach($ids as $id=>$idpag){
                $row=self::one($web,'SELECT IDPAG,A_PAGAR,PAGAMENT,FACTURA_RELACIONADA,`DATA PAG` AS paid_at FROM inscripcions WHERE ID=?',[$id]);
                self::need($row!==null&&(int)$row['IDPAG']===$idpag
                    &&in_array((string)$row['PAGAMENT'],['0','0.00'],true)&&$row['paid_at']===null
                    &&self::cents($row['A_PAGAR'])===($id===$a['origin']?$a['source_price_cents']:$a['destination_price_cents'])
                    &&in_array((string)$row['FACTURA_RELACIONADA'],['','0'],true)
                    &&(new EnrollmentDirectChargeMethodReader())->read($sif,[$id])===[]);
                foreach(['TPV','Transferència','Manual','Compensació'] as $method){
                    $page=$reader->read($sif,$web,$method,0,[$id],$history);
                    self::need(($page['matches']??null)===[]&&array_key_exists('next_after',$page)&&$page['next_after']===null);
                }
            }
            if($blocked)self::blockProof($sif,$a,$ids);
        }finally{if($sif->inTransaction())self::need($sif->rollBack());}
    }

    /** Explicit ordinary-course no-document intent; jornada remains on its
     * separately qualified catalogue path. No new fiscal authorization. */
    public static function assertIntent(array $a,array $request):array
    {
        self::need(self::noDocumentApproval($a)
            &&is_string($a['fiscal_evidence_ref']??null)&&trim($a['fiscal_evidence_ref'])===$a['fiscal_evidence_ref']
            &&$a['fiscal_evidence_ref']!==''&&strlen($a['fiscal_evidence_ref'])<=160
            &&preg_match('/[\x00-\x1f\x7f]/',$a['fiscal_evidence_ref'])===0);
        TransitionalCourseChangeNativePreparation::assertIntent($a,$request);
        $intent=TransitionalCourseChangeEvidenceContext::intent($request,$a['origin'],$a['operation_key'],$a['actor']);
        $m=$intent['amounts'];$d=$intent['input']['draft'];
        self::need($m['paid']===0&&$m['fee']===0&&$m['destination_paid']===0
            &&$m['reserved_at_origin']===0&&$m['refund']===0&&$m['due']===$m['price']
            &&($m['treatment']??null)===''&&!array_key_exists('fee_prior',$m)&&!array_key_exists('fee_increment',$m)
            &&!array_key_exists('event_scope',$d)&&!array_key_exists('source_event_scope',$d));
        return $intent;
    }

    /** Read actual immutable journal, not a client-selected phase. The
     * academic adapter still independently validates its locked snapshot. */
    private static function job(PDO $web,array $a,?int $expectedTarget=null):?array
    {
        $j=self::one($web,'SELECT * FROM intra_course_change_2007 WHERE source_id=?',[$a['origin']]);
        if($j===null){self::need($expectedTarget===null);return null;}
        self::need($j['actor']===$a['actor']&&(int)$j['old_idpag']===$a['source_idpag']
            &&$j['paid_preparation']===null&&$j['paid_stage']===null&&$j['unpaid_notice_ack']===null
            &&in_array($j['phase'],['PAY_PENDING','MOODLE_PENDING','UNPAID_MOODLE_ACKNOWLEDGED'],true)
            &&(int)$j['new_idpag']>0&&(int)$j['new_idpag']!==$a['source_idpag']);
        $c=json_decode((string)$j['unpaid_notice_context'],true,16,JSON_THROW_ON_ERROR);
        self::need(($c['schema']??null)==='UC071_UNPAID_WEB_V1'&&$c['origin']===$a['origin']
            &&$c['origin_idpag']===$a['source_idpag']&&$c['destination_idpag']===(int)$j['new_idpag']
            &&$c['operation_key']===$a['operation_key']&&$c['input_hash']===$a['request_input_hash']
            &&$c['price']===$a['destination_price_cents']&&$c['source_price']===$a['source_price_cents']
            &&$c['request_hash']===$j['request_hash']&&$c['snapshot_hash']===$j['snapshot_hash']);
        if($j['phase']==='PAY_PENDING')self::need($j['target_id']===null);
        else self::need((int)$j['target_id']>0&&(int)$j['target_id']!==$a['origin']);
        if($expectedTarget!==null)self::need((int)$j['target_id']===$expectedTarget);
        return $j;
    }

    /** Source and both editions are held by withCourseChangePreparation.
     * A published destination needs its own real SIF channel locks before
     * any Moodle or notification work. Never use a paid-pair exemption. */
    private static function withDestination(PDO $sif,int $dest,Closure $run):array
    {
        $held=[];
        if($dest===0)return $run(static function():void {});
        try {
            foreach ([TransitionalProjectionIngress::lockName($dest),'sif:uc014:course:'.$dest] as $name) {
                self::need(self::scalar($sif,'SELECT GET_LOCK(?,0)',[$name])==1);
                $held[]=$name;
            }
            $check=static function()use($sif,$held):void{
                foreach($held as $name)self::need(self::scalar($sif,'SELECT COALESCE(IS_USED_LOCK(?)=CONNECTION_ID(),0)',[$name])==1);
            };
            $check();return $run($check);
        }finally{
            foreach(array_reverse($held) as $name)self::need(self::scalar($sif,'SELECT RELEASE_LOCK(?)',[$name])==1);
        }
    }

    public static function advance(PDO $sif,PDO $web,TransitionalCourseChangeApprovedRuntime $runtime):array
    {
        $a=$runtime->approval();$ob=$runtime->preparationObligation();
        self::need(self::noDocumentApproval($a)&&$sif!==$web&&!$sif->inTransaction()&&!$web->inTransaction()
            &&self::scalar($web,"SELECT DATABASE()='web_dev' AND @@autocommit=1")==1
            &&self::scalar($sif,"SELECT DATABASE()='sif_dev' AND @@autocommit=1")==1);
        TransitionalCourseChangeNativeAdapters::loadUnpaid($runtime);
        $id=$a['origin'];$command='intra-cc-command-2007:'.$id;
        self::need(self::scalar($web,'SELECT GET_LOCK(?,0)',[$command])==1);
        try{
            $request=self::one($web,'SELECT * FROM intra_course_change_request_2007 WHERE source_id=?',[$id]);
            self::need($request!==null&&Cur010PhpAdmissionReadiness::fac044Qualified($web));
            $intent=self::assertIntent($a,$request);
            $j=self::job($web,$a);$dest=(int)($j['target_id']??0);
            return CourseCancellationIngressFence::withCourseChangePreparation($sif,$web,$a,
                static function(Closure $sourceFence)use($sif,$web,$runtime,$a,$ob,$id,$command,$request,$intent,$dest,$j):array {
                    return self::withDestination($sif,$dest,static function(Closure $destFence)use(
                        $sif,$web,$runtime,$a,$ob,$id,$command,$request,$intent,$dest,$j,$sourceFence):array {
                        $check=static function()use($sourceFence,$destFence,$runtime,$a,$ob,$web,$command,$request,$id,$dest,$j):void{
                            self::need($runtime->approval()===$a&&$runtime->preparationObligation()===$ob
                                &&self::scalar($web,'SELECT COALESCE(IS_USED_LOCK(?)=CONNECTION_ID(),0)',[$command])==1
                                &&Cur010PhpAdmissionReadiness::fac044Qualified($web)
                                &&self::one($web,'SELECT * FROM intra_course_change_request_2007 WHERE source_id=?',[$id])===$request);
                            $sourceFence();$destFence();
                            if($dest>0){
                                $target=self::one($web,'SELECT ID,IDPAG,ANY,MES,CURS,DATA_BAIXA,`INSC CURS` AS state FROM inscripcions WHERE ID=?',[$dest]);
                                self::need($target!==null&&(int)$target['IDPAG']===(int)$j['new_idpag']
                                    &&[(int)$target['ANY'],(string)$target['MES'],(string)$target['CURS']]===$a['target_edition']
                                    &&$target['DATA_BAIXA']===null&&in_array($target['state'],['0','1'],true)
                                    &&self::one($web,'SELECT enrollment_id FROM intra_course_cancellation_2008 WHERE enrollment_id=?',[$dest])===null);
                            }
                        };
                        $check();
                        $ids=[$id=>$a['source_idpag']];
                        if($dest>0){self::need(self::job($web,$a,$dest)===$j);$ids[$dest]=(int)$j['new_idpag'];}
                        $dni=self::scalar($web,'SELECT DNI FROM inscripcions WHERE ID=? AND IDPAG=?',[$id,$a['source_idpag']]);
                        self::need(is_string($dni)&&$dni!=='');
                        $isBlocked=$dest>0;
                        $money=static function(bool $blocked=false)use($sif,$web,$runtime,$a,$ids,$check,&$isBlocked):void{
                            $check();self::liveMoney($sif,$web,$a,$ids,$blocked||$isBlocked,$runtime->fiscalRuntimeConfig());$check();
                        };
                        // Notice completion has its own independent signed
                        // evidence and can reconcile a previously sent receipt.
                        if(($j['phase']??null)==='UNPAID_MOODLE_ACKNOWLEDGED')
                            return self::notice($sif,$web,$runtime,$request,$a,$j,$check,$money);
                        $money($dest>0);
                        $server=self::scalar($web,'SELECT @@server_uuid');
                        $checkpoint=static function(\mysqli $db,array $row,?array $job)use($a,$ids,$dest,$server,$check,$money):void{
                            $q=$db->query('SELECT @@server_uuid AS server,DATABASE() AS db');
                            $identity=$q->fetch_assoc();$q->free();
                            self::need($identity['server']===$server&&$identity['db']==='web_dev'
                                &&(int)$row['ID']===$a['origin']&&(int)$row['IDPAG']===$a['source_idpag']
                                &&TransitionalCourseChangeAcademicClosure::sourceIdentity($row)===$a['source_identity_sha256']);
                            foreach(array_keys($ids) as $n){
                                $q=$db->execute_query('SELECT COALESCE(IS_USED_LOCK(?)=CONNECTION_ID(),0) AS ok',['intra-cancel-2008:'.$n]);
                                $r=$q->fetch_assoc();$q->free();self::need((int)$r['ok']===1);
                            }
                            if($dest>0)self::need($job!==null&&(int)$job['target_id']===$dest);
                            $check();$money($dest>0);
                        };
                        $guard=static function(\mysqli $db,array $context,string $actor,int $kind)use($a,$intent,$money):bool{
                            $d=$intent['input']['draft'];
                            $money();
                            return $actor===$a['actor']&&$kind===$d['kind']
                                &&($context['commercial_preview']['target_price_cents']??null)===$d['expected'][0]
                                &&($context['commercial_preview']['origin_price_cents']??null)===$a['source_price_cents']
                                &&($context['confirmed_execution_price_cents']??null)===$a['destination_price_cents'];
                        };
                        $preview=new CourseChangePreviewService($sif,new InvoiceReadRepository(),
                            new CourseChangeImpactClassifier(),new EnrollmentFundMovementRepository(new UuidGenerator()));
                        $verify=static function(array $input)use($preview,$money,$id):void{
                            $money();\IntranetEqualPriceCourseChange::verifySif($preview->preview($input)+['_http_status'=>200],$id,$input);
                        };
                        $link=new PaymentLinkSourceBlockService();
                        $scope=['source_type'=>'CURS','source_id'=>(string)$id,'idpag'=>$a['source_idpag']];
                        $previewLink=static function(int $old)use($link,$scope,$sif,$web,$check):array{
                            self::need($old===$scope['idpag']);$check();
                            return $link->preview($sif,$web,$scope)+['_http_status'=>200];
                        };
                        $blockLink=static function(int $old)use($link,$scope,$sif,$web,$a,$check,$money,&$isBlocked):array{
                            self::need($old===$scope['idpag']);$check();
                            $result=$link->block($sif,$web,$scope+['reason_code'=>'COURSE_CHANGE','actor_id'=>$a['actor']]);
                            $money(true);$isBlocked=true;return $result+['_http_status'=>200];
                        };
                        $d=$intent['input']['draft'];
                        return (new \IntranetEqualPriceCourseChange())->nativeExecute($runtime,$id,$dni,$intent['input']['target'],
                            $d['kind'],$d['reason'],$d['notes'],$guard,$verify,$previewLink,$blockLink,$checkpoint);
                    });
                });
        }finally{self::need(self::scalar($web,'SELECT RELEASE_LOCK(?)',[$command])==1);}
    }

    /** Same notice owner, original publisher lock, historic selection and
     * stable invitation: no new email/template or money owner. */
    private static function notice(PDO $sif,PDO $journal,TransitionalCourseChangeApprovedRuntime $runtime,
        array $request,array $a,array $job,Closure $check,Closure $money):array
    {
        $origin=$a['origin'];$dest=(int)$job['target_id'];
        $root=TransitionalCourseChangeNativeAdapters::unpaidRoot($runtime);
        $evidence=dirname($root).'/private/course-change-evidence/'.hash('sha256',$request['operation_key']).'.json';
        if(!is_file($evidence))return ['status'=>'AWAITING_EVIDENCE'];
        require_once $root.'/IntranetCourseChangePreparationEvidence.php';
        require_once $root.'/IntranetCourseChangeUnpaidNoticeRuntime.php';
        require_once $root.'/IntranetCourseChangeUnpaidCompletion.php';
        require_once $root.'/IntranetCourseChangeNoticeData.php';
        require_once $root.'/IntranetCourseChangeSmtp.php';
        $entered=false;
        try{return \IntranetCourseChangePreparationEvidence::withApproval($request,
            static function(Closure $read,array $record)use($sif,$journal,$runtime,$request,$a,$job,$check,$money,$origin,$dest,&$entered):array{
                $signed=$read();
                if(($signed['notice_schema']??null)!=='UC071_UNPAID_NOTICE_APPROVAL_V1')return ['status'=>'AWAITING_EVIDENCE'];
                $entered=true;
                $held=[];
                try{
                    $ids=[$origin,$dest];sort($ids,SORT_NUMERIC);
                    foreach($ids as $id){
                        $name='intra-cancel-2008:'.$id;
                        self::need(self::scalar($journal,'SELECT GET_LOCK(?,0)',[$name])==1);$held[]=$name;
                    }
                    $locked=static function()use($check,$journal,$held):void {
                        $check();foreach($held as $name)self::need(self::scalar($journal,'SELECT COALESCE(IS_USED_LOCK(?)=CONNECTION_ID(),0)',[$name])==1);
                    };
                    $locked();
                    $server=(string)self::scalar($journal,'SELECT @@server_uuid');
                    $connection=(string)self::scalar($journal,'SELECT CONNECTION_ID()');
                    $db=\IntranetCourseChangeUnpaidNoticeRuntime::open(new \LegacyConnexioWeb('COURSE_CHANGE_INTRA'),$origin,$server,$connection);
                    $notice=\IntranetCourseChangeNoticeOwner::open();
                    \IntranetCourseChangeNoticeOwner::assertWebCutover($db);
                    $approval=static function()use($locked,$read,$record,$request,$db,$origin,$server,$connection,$signed):array {
                        $locked();\IntranetCourseChangeUnpaidNoticeRuntime::assertOwner($db,$origin,$server,$connection);
                        $pem=getenv('SIF_DEV_COURSE_CHANGE_PREPARATION_PUBLIC_KEY');
                        self::need(is_string($pem)&&$signed===$read()
                            &&TransitionalCourseChangeUnpaidInvitation::verify($record,$request,$pem,time())===$signed);
                        return $signed;
                    };
                    $active=static function()use($locked,$money,$approval):void{$locked();$approval();$money(true);};
                    $smtp=null;
                    $openSmtp=static function()use(&$smtp,$db,$active):\IntranetCourseChangeSmtp{
                        $active();return $smtp??=\IntranetCourseChangeSmtp::openForSif($db,dirname(__DIR__,2).'/private/course-change-smtp');
                    };
                    // No new delivery or invitation without the original
                    // Moodle receipt and live zero-money proof. A terminal
                    // receipt can be closed even if destination later paid.
                    return \IntranetCourseChangeUnpaidCompletion::finish($db,$notice,$request,$approval,
                        static function(array $context,array $original)use($db,$openSmtp,$active):array{
                            $active();$fields=\IntranetCourseChangeNoticeData::read($db,$context,$original);
                            if($fields['recipients']!==[])$openSmtp()->assertRecipients($fields['recipients']);return $fields;
                        },
                        static function(string $event,int $destination,int $idpag,string $email,int $due)use(
                            $sif,$db,$runtime,$request,$record,$connection,$active):string{
                            $active();
                            return TransitionalCourseChangeUnpaidInvitation::resolve($sif,$db,[
                                'origin'=>(int)$request['source_id'],'operation_key'=>$request['operation_key'],
                                'input_hash'=>$request['input_hash'],'command_connection'=>$connection,'approval'=>$record,
                                'payment'=>['event'=>$event,'destination'=>$destination,'idpag'=>$idpag,'due_cents'=>$due,
                                    'recipient_sha256'=>hash('sha256',strtolower(trim($email)))]],$request['actor'],$runtime->fiscalRuntimeConfig());
                        },
                        static fn(string $id,string $manifest,array $job,string $natural):string=>$openSmtp()->send($id,$manifest,$job,$natural),
                        static fn(string $id,string $manifest):array=>$openSmtp()->lookup($id,$manifest),
                        static function()use($active,$db,$origin,$job):bool{
                            $active();return \IntranetEqualPriceCourseChange::nativeMoodleRecheck($db,$origin,$job);
                        });
                }finally{foreach(array_reverse($held) as $name)self::need(self::scalar($journal,'SELECT RELEASE_LOCK(?)',[$name])==1);}
            });}catch(\DomainException $e){
                if($entered)throw $e;
                return ['status'=>'AWAITING_EVIDENCE'];
            }
    }
}
