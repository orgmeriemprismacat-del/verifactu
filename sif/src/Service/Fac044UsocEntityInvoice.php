<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/** FAC044 is only an authenticated entry to the native UC086 entity issuer.
 * It cannot turn a quota of the student into an entity payment or issue a
 * student installment without the original receipt. */
final class Fac044UsocEntityInvoice
{
    private static function need(bool $ok):void
    {if(!$ok)throw new \DomainException('USOC entity fiscal owner requires original financing and explicit approval');}

    public static function handles(mixed $action):bool
    {return in_array($action,['preview_usoc_entity_invoice','confirm_usoc_entity_invoice','recover_usoc_entity_invoice'],true);}

    public static function commandId(string $request,string $actor,int $id):string
    {
        self::need(CourseReceiptOwnershipJournal::uuid($request)&&CourseReceiptOwnershipJournal::actor($actor)&&$id>0);
        $h=hash('sha256','FAC044|USOC_ENTITY_F1|'.$request.'|'.$actor.'|'.$id);
        return substr($h,0,8).'-'.substr($h,8,4).'-5'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12);
    }

    public static function command(array $cmd):array
    {
        $action=$cmd['action']??null;$confirm=$action==='confirm_usoc_entity_invoice';$recover=$action==='recover_usoc_entity_invoice';
        self::need(self::handles($action)&&count($cmd)===($recover?3:($confirm?6:4))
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
        return [$action,$cmd['request_id'],$selected,$billing];
    }

    /** Fiscal ACK and delivery reservation are independent. An explicit
     * recovery may only continue the committed command's original mail
     * preference; it cannot reissue the F1 or collect the entity quota. */
    public static function issuedReceipt(array $status,string $request,string $command,?callable $continueMail=null):array
    {
        self::need(CourseReceiptOwnershipJournal::uuid($request)&&CourseReceiptOwnershipJournal::uuid($command)
            &&($status['status']??null)==='SPECIALIST_COMMITTED'&&($status['command_id']??null)===$command
            &&($status['can_repeat']??null)===false&&($status['kind']??null)==='USOC'&&($status['operation']??null)==='ISSUE'
            &&array_key_exists('uuid_payment',$status)&&$status['uuid_payment']===null
            &&CourseReceiptOwnershipJournal::uuid($status['uuid_factura']??null)
            &&is_string($status['num_visible']??null)&&trim($status['num_visible'])!==''&&strlen($status['num_visible'])<=80
            &&is_string($status['total']??null)&&preg_match('/^[0-9]{1,10}\.[0-9]{2}$/D',$status['total'])
            &&$status['total']!=='0.00');
        $mail='NOT_CHECKED';
        if($continueMail!==null){
            try{
                $r=$continueMail($command,$status['uuid_factura']);
                $mail=in_array($r,['RESERVED','PENDING_DISABLED','PENDING_RECOVERY','NOT_REQUESTED'],true)?$r:'PENDING_RECOVERY';
            }catch(\Throwable){$mail='PENDING_RECOVERY';}
        }
        return ['ok'=>true,'status'=>'ISSUED','request_id'=>$request,'uuid_factura'=>$status['uuid_factura'],
            'num_visible'=>$status['num_visible'],'total'=>$status['total'],'mail_reservation'=>$mail];
    }

    /** Native preview carries no invented amount, case or student payment.
     * Command id is domain-separated and binds the enrolled person + actor. */
    public static function run(PDO $sif,PDO $web,array $cfg,array $identity,array $cmd):array
    {
        PendingRefundRuntimeOwner::assertRouteGrant($identity);
        self::need(getenv('SIF_ENV')==='development'&&getenv('SIF_PENDING_REFUNDS_DEV')==='1'
            &&getenv('SIF_PENDING_REFUNDS_WRITE_DEV')==='1'&&getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')==='1'
            &&!$sif->inTransaction()&&!$web->inTransaction());
        [$action,$request,$selected,$billing]=self::command($cmd);
        $id=$selected['id'];$actor=PendingRefundRuntimeOwner::economicIdentity($identity);
        $family=StudentWalletFamilyEvidence::discover($web,$id,$selected['dni']);
        self::need(($family['owner']??null)==='USOC'&&($family['members'][$id]['usoc_model']??null)==='ENTITY_FINANCING');
        $native=new ManualWorkspaceSpecialistCommand();
        $command=self::commandId($request,$actor['actor_id'],$id);
        $status=$native->status($sif,$cfg,$actor,$command);
        if($status['status']==='SPECIALIST_COMMITTED'){
            // Preview and confirmation replay remain observations; recover
            // explicitly resumes the native idempotent postcommit owner.
            $continue=$action==='recover_usoc_entity_invoice'
                ?static fn(string $command,string $invoice):string=>ManualWorkspaceInvoiceMail::continueCommitted($sif,$cfg,$actor,'SPECIALIST',$command,$invoice)
                :null;
            return self::issuedReceipt($status,$request,$command,$continue);
        }
        if($action==='recover_usoc_entity_invoice'){
            // Only a native, lock-protected absence of DISPATCH permits a
            // fresh explicit review of the same reference. A pending
            // journal, an existing F1 or a changed case remains uncertain.
            $undispatched=false;
            try{
                $undispatched=ManualLinkedRuntime::fac044EntityIssue($cfg,$sif,$identity,
                    static fn(array $qualified):bool=>$native->canReviewUndispatchedUsocEntity($sif,$cfg,$qualified,$command,$id));
            }catch(\Throwable){/* No positive proof: preserve original recovery. */}
            return ['ok'=>true,'status'=>$undispatched?'REVIEW_REQUIRED':'OUTCOME_UNCERTAIN','request_id'=>$request];
        }
        $r=['kind'=>'USOC','id'=>$id,'operation'=>'ISSUE','billing'=>$billing,'collection'=>['mode'=>'NONE']];
        $p=$native->preview($sif,$web,$cfg,$actor,$r);
        self::need($p['status']==='SPECIALIST_FISCAL_PREVIEW'&&$p['id']===$id&&$p['kind']==='USOC'&&$p['operation']==='ISSUE'
            &&$p['collection_amount']===null&&$p['uuid_factura']===null&&$p['creates_invoice']===false&&$p['creates_payment']===false);
        if($action==='preview_usoc_entity_invoice'){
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
            $same&&isset($result['mail_reservation'])?static fn()=>$result['mail_reservation']:null);
    }
}
