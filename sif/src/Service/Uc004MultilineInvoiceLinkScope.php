<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Repository\Uc004MultilineEconomicJournal as Journal;

/** Signed invoice-debtor checkout freezes every member and entity slice. */
final class Uc004MultilineInvoiceLinkScope
{
    public const KIND='UC004_MULTILINE';

    public static function readLocked(PDO $sif,PDO $web,string $invoice,array $initial):array
    {
        foreach(Uc004MultilinePaymentOwner::memberIds($initial) as $id)(new EnrollmentPaymentFlowLockRepository())->lockInscription($sif,$id);
        $account=(new Journal())->account($sif,$invoice);
        if($account['targets']!==$initial)throw SifException::conflict('UC004 checkout scope changed');
        Uc004MultilineWebProjection::assertCurrent($sif,$web,$account);
        $members=[];$seen=[];
        foreach($initial as $key=>$target){
            if($target['kind']!=='MEMBER')continue;
            $id=$target['id_insc'];$idpag=$target['idpag'];
            if(!is_int($idpag)||$idpag<1||isset($seen[$idpag]))throw SifException::conflict('UC004 shared IDPAG requires specialist owner');
            $seen[$idpag]=true;
            $members[]=['id_insc'=>$id,'idpag'=>$idpag,'line_id'=>$account['course_line_id'],
                'pending_cents'=>$account['state']['pending'][$key],'bank_review_required'=>false];
        }
        $scope=InvoicePaymentLinkScope::summarize($invoice,$members);
        $scope['kind']=self::KIND;
        $scope['target_allocations']=array_filter($account['state']['pending'],static fn($v)=>$v>0);
        $scope['pending_cents']=array_sum($scope['target_allocations']);
        $scope['replacement_preflight_ready']=$scope['pending_cents']>0;
        $scope['fiscal_document']=self::document($account);
        foreach($account['events'] as $event)if(in_array($event['kind'],['CORRECTION','REFUND','COMPENSATION'],true))$scope['installment_excluded']=true;
        foreach($initial as $target)if($target['kind']!=='MEMBER')$scope['installment_excluded']=true;
        return $scope;
    }

    public static function document(array $account):string
    {
        $document=$account['uuid'];
        foreach($account['events'] as $event)if($event['kind']==='CORRECTION'&&$event['mode']==='SUBSTITUCIO')$document=$event['uuid'];
        return $document;
    }

    public static function plan(array $scope):array
    {
        $targets=$scope['target_allocations']??null;$members=$scope['members']??null;
        $total=$scope['pending_cents']??null;
        if(!is_array($targets)||$targets===[]||!is_array($members)||$members===[]||!is_int($total)||$total<=0)
            throw SifException::conflict('UC004 frozen target scope unavailable');
        $expected=[];$seen=[];$last=0;
        foreach($members as $m){
            $id=$m['id_insc']??null;$idpag=$m['idpag']??null;$pending=$m['pending_cents']??null;
            if(!is_int($id)||$id<=$last||!is_int($idpag)||$idpag<1||isset($seen[$idpag])
                ||!is_int($m['line_id']??null)||$m['line_id']<1||!is_int($pending)||$pending<0)
                throw SifException::conflict('UC004 invalid frozen member');
            $last=$id;$seen[$idpag]=true;
            if($pending>0)$expected['M:'.$id]=$pending;
        }
        $sum=0;
        foreach($targets as $key=>$amount){
            if(!is_string($key)||!is_int($amount)||$amount<=0||$amount>$total-$sum)
                throw SifException::conflict('UC004 frozen target amount invalid');
            if(str_starts_with($key,'M:')){
                if(($expected[$key]??null)!==$amount)throw SifException::conflict('UC004 frozen member split changed');
                unset($expected[$key]);
            }elseif(!preg_match('/^E:[2-9][0-9]*$|^E:1[0-9]+$/D',$key)){
                throw SifException::conflict('UC004 invalid entity line identity');
            }
            $sum+=$amount;
        }
        if($expected!==[]||$sum!==$total)throw SifException::conflict('UC004 frozen target split does not conserve receipt');
        return $targets;
    }
}

