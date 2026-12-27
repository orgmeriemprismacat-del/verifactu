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
            self::need($status['kind']==='USOC'&&$status['operation']==='ISSUE'&&$status['uuid_payment']===null);
            return ['ok'=>true,'status'=>'ISSUED','request_id'=>$request,'uuid_factura'=>$status['uuid_factura'],
                'num_visible'=>$status['num_visible'],'total'=>$status['total']];
        }
        if($action==='recover_usoc_entity_invoice')
            return ['ok'=>true,'status'=>'OUTCOME_UNCERTAIN','request_id'=>$request];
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
            return ['ok'=>true,'status'=>'READY_FOR_REVIEW','request_id'=>$request,'total'=>$p['total'],
                'billing'=>$p['billing'],'review_token'=>$p['fingerprint'],'execution_available'=>$p['execution_available'],'delivery'=>$choices];
        }
        self::need($p['execution_available']===true&&hash_equals($p['fingerprint'],$cmd['review_token']));
        $d=$cmd['delivery'];
        $result=$native->execute($sif,$web,$cfg,$actor,$r+['command_id'=>$command,'confirmed'=>true,'fingerprint'=>$p['fingerprint'],
            'delivery'=>['destination'=>$d['destination'],'fingerprint'=>$d['fingerprint']]]);
        if(($result['status']??null)!=='SPECIALIST_COMMITTED')
            return ['ok'=>true,'status'=>'OUTCOME_UNCERTAIN','request_id'=>$request];
        $done=$native->status($sif,$cfg,$actor,$command);
        self::need($done['status']==='SPECIALIST_COMMITTED'&&$done['kind']==='USOC'&&$done['operation']==='ISSUE'&&$done['uuid_payment']===null);
        return ['ok'=>true,'status'=>'ISSUED','request_id'=>$request,'uuid_factura'=>$done['uuid_factura'],
            'num_visible'=>$done['num_visible'],'total'=>$done['total']];
    }
}
