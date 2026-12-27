<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\Uc004MultilineEconomicJournal as Journal;

/** The native debtor receipt owns its fiscal allocation; only its M slices
 * own enrollment funds. No client can create this process-local capability. */
final class Uc004MultilinePaymentOwner
{
    private static ?array $active=null;

    public static function owns(PDO $db,string $uuid):bool
    {
        return self::$active!==null&&self::$active['db']===$db&&self::$active['uuid']===$uuid;
    }

    public static function assertRoute(PDO $db,array $payload):void
    {
        foreach($payload['allocations']??[] as $allocation){
            $uuid=$allocation['uuid_factura']??null;
            if(is_string($uuid)&&Journal::discover($db,$uuid)!==null&&!self::owns($db,$uuid))
                throw SifException::conflict('UC004 multiline requires its native receipt owner');
        }
        if(isset($payload['uc004_multiline_targets'])&&self::$active===null)
            throw SifException::conflict('UC004 target allocation belongs to the receipt owner');
    }

    public static function memberIds(array $targets):array
    {
        $ids=[];
        foreach($targets as $t)if($t['kind']==='MEMBER')$ids[]=$t['id_insc'];
        sort($ids,SORT_NUMERIC);return $ids;
    }

    /** Called only by authenticated bank reconciliation or the signed Redsys
     * invoice terminal, inside its already-authorized owning transaction. */
    public static function charge(PDO $db,PaymentService $payments,array $payload,?array $explicit=null,?PDO $web=null):array
    {
        if(!$db->inTransaction()||self::$active!==null||getenv('SIF_ENV')!=='development'||!ManualLinkedRuntime::fenceEnabled())
            throw SifException::unavailable('UC004 multiline settlement fence unavailable');
        TransitionalBusinessRuntime::assertDatabase($db,'sif');
        $alloc=$payload['allocations']??[];
        $uuid=$alloc[0]['uuid_factura']??null;
        $amount=Uc004MultilineEconomicPlan::cents($payload['amount']??null);
        if(!is_string($uuid)||count($alloc)!==1||($alloc[0]['allocation_type']??null)!=='INVOICE_PAYMENT'
            ||Uc004MultilineEconomicPlan::cents($alloc[0]['amount']??null)!==$amount
            ||($payload['movement_type']??null)!=='CHARGE'||!in_array($payload['method']??null,['TRANSFERENCIA','REDSYS'],true)
            ||!empty($payload['idpag'])||!empty($payload['inscription_id'])||!empty($payload['enrollment_allocations']))
            throw SifException::conflict('UC004 requires one independently verified debtor receipt');
        $discovered=Journal::discover($db,$uuid);
        if($discovered===null)throw SifException::conflict('UC004 multiline origin unavailable');
        foreach(self::memberIds($discovered) as $id)(new EnrollmentPaymentFlowLockRepository())->lockInscription($db,$id);
        $journal=new Journal();
        $account=$journal->account($db,$uuid);
        if($account['targets']!==$discovered)throw SifException::conflict('UC004 target topology changed');
        $repository=new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator());
        $existing=$repository->findByIdempotencyKey($db,$payload['idempotency_key'],true)
            ??$repository->findByExternalReceipt($db,$payload,true);
        $event=null;
        if($existing!==null){
            foreach($account['events'] as $e)if($e['uuid']===$existing['UUID_PAYMENT'])$event=$e;
            if(($event['kind']??null)!=='CHARGE'||$event['amount']!==$amount||($explicit!==null&&$event['allocations']!==$explicit))
                throw SifException::conflict('UC004 receipt replay lacks exact native attribution');
            $split=$event['allocations'];
        }else{
            if($web===null)throw SifException::conflict('UC004 requires verified WEB projection before new collection');
            Uc004MultilineWebProjection::assertCurrent($db,$web,$account);
            $split=Uc004MultilineEconomicPlan::charge($account['targets'],$account['state']['balances'],$account['state']['paid'],$amount,$explicit);
        }
        $payload['uc004_multiline_targets']=$split;
        self::$active=['db'=>$db,'uuid'=>$uuid];
        try{
            return $payments->registerPaymentInTransaction($db,$payload,function(PDO $tx,array $command,array $created)use($account,$uuid,$journal,$split,$amount,$event):void{
                if(($created['idempotency_reused']??false)===true){
                    if($event===null||$created['uuid_payment']!==$event['uuid'])
                        throw SifException::conflict('UC004 unexpected native receipt reuse');
                    self::refreshStatus($tx,$uuid,$journal->append($tx,$uuid,$event)['state']);
                    return;
                }
                $funds=new EnrollmentFundMovementRepository(new UuidGenerator());
                $order=0;
                foreach($split as $key=>$part){
                    if($account['targets'][$key]['kind']!=='MEMBER')continue;
                    $id=$account['targets'][$key]['id_insc'];
                    $funds->insertOrReuseExternalAllocation($tx,[
                        'idempotency_key'=>'UC004|MULTILINE|'.$created['uuid_payment'].'|'.$id,
                        'order'=>++$order,'uuid_payment'=>$created['uuid_payment'],'uuid_factura'=>$uuid,
                        'invoice_line_id'=>$account['course_line_id'],'id_insc'=>$id,
                        'amount'=>GroupedUc004Coverage::money($part),'correlation_id'=>$created['uuid_payment']]);
                }
                self::refreshStatus($tx,$uuid,$journal->append($tx,$uuid,['kind'=>'CHARGE','uuid'=>$created['uuid_payment'],'amount'=>$amount,'allocations'=>$split])['state']);
            });
        }finally{self::$active=null;}
    }
    /** Mutable collection projection only; never modify fiscal totals. */
    public static function refreshStatus(PDO $db,string $uuid,array $state):void
    {
        if(!$db->inTransaction())throw SifException::conflict('UC004 status requires native transaction');
        $charged=0;$returned=0;
        foreach($state['roots'] as $slices)foreach($slices as $slice){$charged+=$slice['charged'];$returned+=$slice['returned'];}
        $pending=array_sum($state['pending']);$excess=array_sum($state['excess']);
        $total=array_sum(array_column($state['balances'],'total'));
        $status=(new PaymentStatusCalculator())->calculate(GroupedUc004Coverage::money($total),GroupedUc004Coverage::money($charged),GroupedUc004Coverage::money($returned));
        // A surplus on one line cannot conceal another line's unpaid debt.
        if($pending>0&&$excess>0&&$returned===0)$status='PARTIAL';
        $db->prepare('UPDATE factura SET ESTAT_COBRAMENT=? WHERE UUID_FACTURA=?')->execute([$status,$uuid]);
        if($pending===0&&$total>0&&$charged-$returned>=$total){
            $q=$db->prepare("SELECT MAX(p.DATA_MOVIMENT) FROM payment_transaction p JOIN payment_allocation a ON a.UUID_PAYMENT=p.UUID_PAYMENT WHERE a.UUID_FACTURA=? AND p.TIPUS_MOVIMENT='CHARGE' AND p.ESTAT='CONFIRMED'");
            $q->execute([$uuid]);$date=$q->fetchColumn();
            if(!is_string($date)||$date==='')throw SifException::conflict('UC004 settlement date unavailable');
            $db->prepare('UPDATE factura SET DATA_PAGAMENT=? WHERE UUID_FACTURA=? AND DATA_PAGAMENT IS NULL')->execute([$date,$uuid]);
        }
    }

    /** Free-line return of an independently imported and case-authorized
     * external receipt. The entity slice has deliberately no enrollment lot. */
    public static function refundEntity(PDO $db,array $account,array $evidence,string $target,string $charge,string $caseId):array
    {
        if(!$db->inTransaction()||self::$active!==null||getenv('SIF_ENV')!=='development'||!ManualLinkedRuntime::fenceEnabled()
            ||($account['targets'][$target]['kind']??null)!=='ENTITY')
            throw SifException::conflict('UC004 entity refund owner unavailable');
        $uuid=$account['uuid'];$cents=Uc004MultilineEconomicPlan::cents($evidence['amount']);
        $part=Uc004MultilineEconomicPlan::refund($account['targets'],$account['state']['balances'],$account['state']['paid'],$account['state']['roots'],$target,$charge,$cents);
        InvoicePaymentReservationGuard::assertAvailable($db,$uuid);
        $payments=new PaymentService(new \Prisma\Sif\Database\TransactionRunner($db),new PaymentPayloadValidator(),new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator()));
        self::$active=['db'=>$db,'uuid'=>$uuid];
        try{
            $result=$payments->registerPaymentInTransaction($db,[
                'idempotency_key'=>'FAC044|UC004|'.hash('sha256',$caseId.'|'.$evidence['evidence_id']),
                'movement_type'=>'REFUND','method'=>$evidence['method'],'source_channel'=>'INTRANET',
                'amount'=>$evidence['amount'],'movement_date'=>$evidence['settled_at'],
                'provider_ref'=>$evidence['external_refund_id'],'reference'=>$evidence['reference'],'bank'=>$evidence['bank'],
                'allocations'=>[['uuid_factura'=>$uuid,'amount'=>$evidence['amount'],'allocation_type'=>'INVOICE_REFUND']],
                'uc004_multiline_targets'=>[$part],'notes'=>'FAC044 UC004 entity line verified return',
            ],function(PDO $tx,array $command,array $created)use($uuid,$part,$cents):void{
                if(($created['idempotency_reused']??true)!==false)throw SifException::conflict('UC004 receipt already registered; consult original case');
                self::refreshStatus($tx,$uuid,(new Journal())->append($tx,$uuid,['kind'=>'REFUND','uuid'=>$created['uuid_payment'],'amount'=>$cents,'refunds'=>[$part]])['state']);
            });
            return $result;
        }finally{self::$active=null;}
    }

}
