<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/** FAC044 delegates to native USOC fiscal owners. Student bank collection
 * and entity invoice issuance are domain-separated; neither takes an
 * enrollment balance or invents a bank receipt from an internal transfer. */
final class Fac044UsocEntityInvoice
{
    private static function need(bool $ok):void
    {if(!$ok)throw new \DomainException('USOC fiscal owner requires original financing and explicit approval');}

    public static function handles(mixed $action):bool
    {return Fac044UsocEntityTransfer::handles($action)||in_array($action,['preview_usoc_entity_invoice','confirm_usoc_entity_invoice','recover_usoc_entity_invoice','preview_usoc_student_invoice','confirm_usoc_student_invoice','recover_usoc_student_invoice'],true);}

    public static function commandId(string $request,string $actor,int $id,bool $student=false):string
    {
        self::need(CourseReceiptOwnershipJournal::uuid($request)&&CourseReceiptOwnershipJournal::actor($actor)&&$id>0);
        $h=hash('sha256','FAC044|'.($student?'USOC_STUDENT_BANK_F1':'USOC_ENTITY_F1').'|'.$request.'|'.$actor.'|'.$id);
        return substr($h,0,8).'-'.substr($h,8,4).'-5'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12);
    }

    public static function command(array $cmd):array
    {
        $action=$cmd['action']??null;
        $student=in_array($action,['preview_usoc_student_invoice','confirm_usoc_student_invoice','recover_usoc_student_invoice'],true);
        $confirm=in_array($action,['confirm_usoc_entity_invoice','confirm_usoc_student_invoice'],true);
        $recover=in_array($action,['recover_usoc_entity_invoice','recover_usoc_student_invoice'],true);
        self::need(self::handles($action)&&count($cmd)===($recover?3:($confirm?6:4)+($student?1:0))
            &&CourseReceiptOwnershipJournal::uuid($cmd['request_id']??null));
        $selected=PendingRefundRuntimeOwner::directSelection($cmd['selected']??null);
        $billing=null;
        if(!$recover){
            $b=$cmd['billing']??null;
            $keys=['name','nif','address','cp','city','province','country','email'];
            self::need(is_array($b)&&count($b)===count($keys)&&array_diff(array_keys($b),$keys)===[]&&($b['country']??null)==='ES');
            $billing=CourseBillingConfirmationPolicy::normalizeBilling($b);
        }
        if($confirm){
            $d=$cmd['delivery']??null;
            self::need(CourseReceiptOwnershipJournal::sha($cmd['review_token']??null)&&is_array($d)&&count($d)===2
                &&in_array($d['destination']??null,['GESTIO','CONTACT'],true)&&CourseReceiptOwnershipJournal::sha($d['fingerprint']??null));
        }
        if($student&&!$recover){
            $collection=ManualLinkedSettlementPolicy::request($cmd['collection']??null);
            self::need($collection['mode']==='TRANSFER');
            return [$action,$cmd['request_id'],$selected,$billing,$collection];
        }
        return [$action,$cmd['request_id'],$selected,$billing];
    }

    /** Fiscal ACK, original student receipt, WEB projection and delivery
     * reservation are independent. Recovery cannot reissue a committed F1. */
    public static function issuedReceipt(array $status,string $request,string $command,?callable $continueMail=null,bool $student=false):array
    {
        self::need(CourseReceiptOwnershipJournal::uuid($request)&&CourseReceiptOwnershipJournal::uuid($command)
            &&($status['status']??null)==='SPECIALIST_COMMITTED'&&($status['command_id']??null)===$command
            &&($status['can_repeat']??null)===false&&($status['kind']??null)==='USOC'&&($status['operation']??null)==='ISSUE'
            &&array_key_exists('uuid_payment',$status)&&($student?CourseReceiptOwnershipJournal::uuid($status['uuid_payment']):$status['uuid_payment']===null)
            &&CourseReceiptOwnershipJournal::uuid($status['uuid_factura']??null)
            &&is_string($status['num_visible']??null)&&trim($status['num_visible'])!==''&&strlen($status['num_visible'])<=80
            &&is_string($status['total']??null)&&preg_match('/^[0-9]{1,10}\.[0-9]{2}$/D',$status['total'])
            &&$status['total']!=='0.00');
        $studentProof=[];
        if($student){
            $balance=$status['student_balance']??null;$projection=$status['web_projection_status']??null;
            self::need(is_array($balance)&&count($balance)===2&&isset($balance['paid'],$balance['pending'])
                &&is_string($balance['paid'])&&is_string($balance['pending'])
                &&preg_match('/^[0-9]{1,10}\.[0-9]{2}$/D',$balance['paid'])
                &&preg_match('/^[0-9]{1,10}\.[0-9]{2}$/D',$balance['pending'])
                &&ManualLinkedSettlementPolicy::cents($balance['paid'])>=ManualLinkedSettlementPolicy::cents($status['total'])
                &&in_array($projection,['PROJECTED','PENDING'],true));
            $studentProof=['uuid_payment'=>$status['uuid_payment'],'student_balance'=>$balance,'web_projection_status'=>$projection];
        }
        $mail='NOT_CHECKED';
        if($continueMail!==null){
            try{
                $r=$continueMail($command,$status['uuid_factura']);
                $mail=in_array($r,['RESERVED','PENDING_DISABLED','PENDING_RECOVERY','NOT_REQUESTED'],true)?$r:'PENDING_RECOVERY';
            }catch(\Throwable){$mail='PENDING_RECOVERY';}
        }
        return ['ok'=>true,'status'=>'ISSUED','request_id'=>$request,'uuid_factura'=>$status['uuid_factura'],
            'num_visible'=>$status['num_visible'],'total'=>$status['total'],'mail_reservation'=>$mail]+$studentProof;
    }

    /** Native preview binds the declared bank evidence (student only) or
     * original financing case (entity). No effect before confirmation.
     * Command id binds the enrolled person, actor and fiscal operation. */
    public static function run(PDO $sif,PDO $web,array $cfg,array $identity,array $cmd):array
    {
        PendingRefundRuntimeOwner::assertRouteGrant($identity);
        self::need(getenv('SIF_ENV')==='development'&&getenv('SIF_PENDING_REFUNDS_DEV')==='1'
            &&getenv('SIF_PENDING_REFUNDS_WRITE_DEV')==='1'&&getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')==='1'
            &&!$sif->inTransaction()&&!$web->inTransaction());
        $parsed=self::command($cmd);
        [$action,$request,$selected,$billing]=$parsed;
        $student=in_array($action,['preview_usoc_student_invoice','confirm_usoc_student_invoice','recover_usoc_student_invoice'],true);
        $recover=in_array($action,['recover_usoc_entity_invoice','recover_usoc_student_invoice'],true);
        $preview=in_array($action,['preview_usoc_entity_invoice','preview_usoc_student_invoice'],true);
        $collection=$parsed[4]??['mode'=>'NONE'];
        $id=$selected['id'];$actor=PendingRefundRuntimeOwner::economicIdentity($identity);
        $family=StudentWalletFamilyEvidence::discover($web,$id,$selected['dni']);
        self::need(($family['owner']??null)==='USOC'&&($family['members'][$id]['usoc_model']??null)==='ENTITY_FINANCING');
        $native=new ManualWorkspaceSpecialistCommand();
        $command=self::commandId($request,$actor['actor_id'],$id,$student);
        $status=$native->status($sif,$cfg,$actor,$command);
        if($status['status']==='SPECIALIST_COMMITTED'){
            // Preview and confirmation replay remain observations; recover
            // explicitly resumes the native idempotent postcommit owner.
            if($student&&$recover&&($status['web_projection_status']??null)==='PENDING'){
                try{
                    $status=ManualLinkedRuntime::fac044EntityIssue($cfg,$sif,$identity,
                        static fn(array $qualified):array=>$native->recoverGiftSummary($sif,$web,$cfg,$qualified,$command));
                }catch(\Throwable){/* Preserve fiscal ACK if WEB is not available. */}
            }
            $continue=$recover
                ?static fn(string $command,string $invoice):string=>ManualWorkspaceInvoiceMail::continueCommitted($sif,$cfg,$actor,'SPECIALIST',$command,$invoice)
                :null;
            return self::issuedReceipt($status,$request,$command,$continue,$student);
        }
        if($recover){
            // Only a native, lock-protected absence of DISPATCH permits a
            // fresh explicit review of the same reference. A pending
            // journal, an existing F1 or a changed case remains uncertain.
            $undispatched=false;
            try{
                $undispatched=ManualLinkedRuntime::fac044EntityIssue($cfg,$sif,$identity,
                    static fn(array $qualified):bool=>$student
                        ?$native->canReviewUndispatchedUsocStudent($sif,$web,$cfg,$qualified,$command,$id)
                        :$native->canReviewUndispatchedUsocEntity($sif,$cfg,$qualified,$command,$id));
            }catch(\Throwable){/* No positive proof: preserve original recovery. */}
            return ['ok'=>true,'status'=>$undispatched?'REVIEW_REQUIRED':'OUTCOME_UNCERTAIN','request_id'=>$request];
        }
        $r=['kind'=>'USOC','id'=>$id,'operation'=>'ISSUE','billing'=>$billing,'collection'=>$collection];
        $p=$native->preview($sif,$web,$cfg,$actor,$r);
        self::need($p['status']==='SPECIALIST_FISCAL_PREVIEW'&&$p['id']===$id&&$p['kind']==='USOC'&&$p['operation']==='ISSUE'
            &&($student?($p['collection_amount']===$collection['amount']&&$p['total']===$collection['amount']):$p['collection_amount']===null)
            &&$p['uuid_factura']===null&&$p['creates_invoice']===false&&$p['creates_payment']===false);
        if($preview){
            $choices=[];
            foreach(['GESTIO','CONTACT'] as $name){
                if(!isset($p['mail_previews'][$name]))continue;
                $m=$p['mail_previews'][$name];self::need(CourseReceiptOwnershipJournal::sha($m['fingerprint']??null)&&is_string($m['to']??null));
                $choices[$name]=['to'=>$m['to'],'fingerprint'=>$m['fingerprint']];
            }
            // The native preview checks gates/roles, but the live manual
            // workspace ACL is established only by the runtime. Never show
            // an executable preview when that native admission is denied.
            $available=false;
            if($p['execution_available']===true){
                try{$available=ManualLinkedRuntime::fac044EntityIssue($cfg,$sif,$identity,static fn(array $qualified):bool=>true);}
                catch(\Throwable){/* Read-only preview remains available. */}
            }
            return ['ok'=>true,'status'=>'READY_FOR_REVIEW','request_id'=>$request,'total'=>$p['total'],
                'billing'=>$p['billing'],'review_token'=>$p['fingerprint'],'execution_available'=>$available,'delivery'=>$choices];
        }
        self::need($p['execution_available']===true&&hash_equals($p['fingerprint'],$cmd['review_token']));
        $d=$cmd['delivery'];
        $result=ManualLinkedRuntime::fac044EntityIssue($cfg,$sif,$identity,
            static fn(array $qualified):array=>$native->execute($sif,$web,$cfg,$qualified,
                $r+['command_id'=>$command,'confirmed'=>true,'fingerprint'=>$p['fingerprint'],
                    'delivery'=>['destination'=>$d['destination'],'fingerprint'=>$d['fingerprint']]]));
        if(($result['status']??null)!=='SPECIALIST_COMMITTED')
            return ['ok'=>true,'status'=>'OUTCOME_UNCERTAIN','request_id'=>$request];
        $done=$native->status($sif,$cfg,$actor,$command);
        // The native issuer already attempted mail reservation. Do not
        // enqueue again just to report its independently verified result.
        $same=($result['command_id']??null)===$command&&($result['uuid_factura']??null)===($done['uuid_factura']??null);
        return self::issuedReceipt($done,$request,$command,
            $same&&isset($result['mail_reservation'])?static fn()=>$result['mail_reservation']:null,$student);
    }
}
