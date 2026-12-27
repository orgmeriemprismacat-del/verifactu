<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\Uc004MultilineEconomicJournal as Journal;

/** Adapter for UC002/UC014/UC026/UC028/FAC044. The V7 journal is the only
 * source of member capacities; entity lines never become enrollment funds. */
final class Uc004MultilineMemberAccount
{
    public static function members(array $a,bool $historical):array
    {
        $members=$a['members'];
        $document=$a['uuid'];$corrected=false;
        foreach($a['events'] as $event)if($event['kind']==='CORRECTION'){
            $corrected=true;
            if($event['mode']==='SUBSTITUCIO')$document=$event['uuid'];
        }
        foreach($members as $id=>&$m){
            $m['SHARED_UC004']=true; // includes a singleton with entity-only lines
            if(!$historical&&$corrected){
                $m['ORIGINAL_TOTAL']=$m['TOTAL'];
                $m['TOTAL']=GroupedUc004Coverage::money($a['state']['balances']['M:'.$id]['total']);
                $m['FISCAL_DOCUMENT']=$document;
            }
        }
        unset($m);
        return $members;
    }

    public static function paid(array $a,array $members):array
    {
        if(array_keys($members)!==array_keys($a['members']))throw SifException::conflict('UC004 member topology changed');
        $paid=[];foreach($members as $id=>$m)$paid[$id]=$a['state']['paid']['M:'.$id];
        return $paid;
    }

    public static function corrections(PDO $db,array $a,?string $replayKey=null):array
    {
        $balances=[];foreach($a['members'] as $id=>$m)$balances[$id]=$m['TOTAL'];
        $history=[];$replay=null;$replayHistory=[];$terminal=false;
        foreach($a['events'] as $e){
            if($e['kind']!=='CORRECTION')continue;
            $native=$e;unset($native['uuid']);
            self::assertConfirmed($db,$e['uuid'],$native);
            $after=$balances;
            foreach($balances as $id=>$amount)if(isset($e['final_bases']['M:'.$id]))
                $after[$id]=GroupedUc004Coverage::money($e['final_bases']['M:'.$id]);
            $proof=['schema'=>'UC004_MULTILINE_MEMBER_EFFECT_V1','original'=>$a['uuid'],'mode'=>$e['mode'],'before'=>$balances,'after'=>$after,'native'=>$native];
            if($replayKey!==null){
                $q=$db->prepare('SELECT IDEMPOTENCY_KEY FROM factura WHERE UUID_FACTURA=?');
                $q->execute([$e['uuid']]);
                if($q->fetchColumn()===$replayKey){$replay=$proof;$replayHistory=$history;}
            }
            $history[$e['uuid']]=$proof;$balances=$after;
            $terminal=$e['mode']==='SUBSTITUCIO'||($e['remaining_total']??null)===0;
        }
        return ['balances'=>$balances,'history'=>$history,'terminal'=>$terminal,'replay'=>$replay,'replay_history'=>$replayHistory];
    }

    public static function assertConfirmed(PDO $db,string $uuid,array $proof):array
    {
        $rows=InvoicePaymentLinkService::rows($db,"SELECT CHANGESET_JSON FROM sif_audit_event WHERE RESOURCE_TYPE='FACTURA'
            AND RESOURCE_ID=? AND ACTION='RECTIFICATION_CONFIRM' AND RESULT='SUCCEEDED'".($db->inTransaction()?' FOR UPDATE':''),[$uuid]);
        if(count($rows)!==1)throw SifException::conflict('UC004 member correction confirmation unavailable');
        $confirmed=json_decode($rows[0]['CHANGESET_JSON'],true,64,JSON_THROW_ON_ERROR);
        if(!GroupedUc004Coverage::sameCorrection($confirmed[Uc004MultilineRectificationOwner::PROOF]??null,$proof)
            ||!is_string($confirmed['classification']['correction_fingerprint']??null))
            throw SifException::conflict('UC004 member correction confirmation changed');
        return $confirmed;
    }

    public static function assertApproved(PDO $db,array $a,string $rectifying,int $id,array $event):void
    {
        $proof=self::corrections($db,$a)['history'][$rectifying]??null;
        $key='M:'.$id;
        $approval=json_decode((string)($event['CHANGESET_JSON']??''),true,64,JSON_THROW_ON_ERROR);
        $input=$approval['correction']??null;$fingerprint=$approval['correction_fingerprint']??null;
        if(!isset($proof['before'][$id],$proof['after'][$id],$input[Uc004MultilineRectificationOwner::FIELD][$key])
            ||Uc004MultilineEconomicPlan::cents($proof['before'][$id])<=Uc004MultilineEconomicPlan::cents($proof['after'][$id])
            ||$input[Uc004MultilineRectificationOwner::FIELD][$key]!==$proof['after'][$id]
            ||!is_string($fingerprint)||!hash_equals($fingerprint,(new RectificationDecisionFingerprint())->calculate($input)))
            throw SifException::conflict('UC004 approved correction does not reduce this member');
        $confirmed=self::assertConfirmed($db,$rectifying,$proof['native']);
        if($confirmed['classification']['correction_fingerprint']!==$fingerprint
            ||($confirmed['classification']['source_fingerprint']??null)!==($approval['source_fingerprint']??null))
            throw SifException::conflict('UC004 approval fingerprint changed');
    }

    public static function assertMember(PDO $db,array $a,int $id,int $idpag,int $net,int $paid):void
    {
        $key='M:'.$id;$target=$a['targets'][$key]??null;
        if(!$target||$target['idpag']!==$idpag||$a['state']['balances'][$key]['total']!==$net||$a['state']['paid'][$key]!==$paid)
            throw SifException::conflict('UC004 member fiscal and commercial balances differ');
        Uc004MultilineWebProjection::assertNativeFunds($db,$a,$id);
    }

    /** Retrieve exactly the already-journaled member lot, not a second one. */
    public static function receiptLot(PDO $db,array $a,string $payment,int $id,int $amount):array
    {
        $root=$a['state']['roots'][$payment]['M:'.$id]??null;
        if(($root['charged']??null)!==$amount)throw SifException::conflict('UC004 member receipt attribution changed');
        $rows=InvoicePaymentLinkService::rows($db,"SELECT UUID_MOVEMENT,IMPORT FROM enrollment_fund_movement WHERE UUID_PAYMENT=? AND UUID_FACTURA=?
            AND ID_INSC_DESTI=? AND MOVEMENT_TYPE='EXTERNAL_ALLOCATION'",[$payment,$a['uuid'],$id]);
        if(count($rows)!==1||Uc004MultilineEconomicPlan::cents($rows[0]['IMPORT'])!==$amount)
            throw SifException::conflict('UC004 member native lot unavailable');
        return ['uuid_movement'=>$rows[0]['UUID_MOVEMENT'],'id_insc'=>$id,'amount'=>GroupedUc004Coverage::money($amount),'idempotency_reused'=>true];
    }
}
