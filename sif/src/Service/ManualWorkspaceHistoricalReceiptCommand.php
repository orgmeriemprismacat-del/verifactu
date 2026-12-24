<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\ManualLinkedSettlementReader;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/** Recover an original CHARGE's missing INVOICE_PAYMENT rows ONLY where
 * independently existing, unconsumed lots already identify those invoices.
 * This is not a new receipt, new fiscal issue, or free-credit allocation. */
final class ManualWorkspaceHistoricalReceiptCommand
{
    public const TERMINAL_RELEASED=false;
    public const RESOURCE='MANUAL_HISTORICAL_RECEIPT_ALLOCATION';

    public static function enabled(array $config):bool
    {
        return self::TERMINAL_RELEASED&&($config['env']??null)==='development'
            &&getenv('SIF_ENV')==='development'&&getenv('SIF_MANUAL_LINKED_COLLECTION_DEV_ENABLED')==='1'
            &&SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled();
    }
    private static function uuid(mixed $v):bool
    {return is_string($v)&&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$v)===1;}
    private static function authorize(PDO $db,array $config,array $actor):void
    {
        ManualLinkedCollectionCommand::authorize($db,$config,$actor,false);
        $roles=array_map(static fn($v)=>strtoupper(trim((string)$v)),(array)($actor['roles']??[]));
        $allowed=array_map(static fn($v)=>strtoupper(trim((string)$v)),(array)($config['payments']['reconcile_roles']??[]));
        if(!array_intersect($roles,array_filter($allowed)))throw SifException::forbidden('Historical receipt reconciliation role required');
    }
    private static function rows(PDO $db,string $sql,array $args,int $limit=500):array
    {
        $q=$db->prepare($sql);
        if(!$q||!$q->execute($args))throw SifException::unavailable('Historical receipt evidence unavailable');
        $r=$q->fetchAll(PDO::FETCH_ASSOC);
        if(!is_array($r)||count($r)>$limit)throw SifException::conflict('Historical receipt scope exceeds limit');
        return $r;
    }

    /** Existing rows are immutable. If the missing amount would require
     * replacing an existing allocation row, stop rather than edit or split. */
    public static function plan(string $amount,array $allocated,array $lots):array
    {
        $total=ManualLinkedSettlementPolicy::cents($amount);
        $before=[];$fund=[];$seen=[];
        foreach($allocated as $a){
            $f=$a['UUID_FACTURA']??null;$n=ManualLinkedSettlementPolicy::cents($a['IMPORT_ASSIGNAT']??null);
            if(!self::uuid($f)||isset($before[$f])||$n<=0||($a['TIPUS_ASSIGNACIO']??null)!=='INVOICE_PAYMENT')
                throw SifException::conflict('Historical existing allocation is ambiguous');
            $before[$f]=$n;
        }
        foreach($lots as $lot){
            $f=$lot['UUID_FACTURA']??null;$line=(int)($lot['ID_FACTURA_LINIA']??0);$id=(int)($lot['ID_INSC_DESTI']??0);
            $n=ManualLinkedSettlementPolicy::cents($lot['IMPORT']??null);
            $key=$f.'|'.$line.'|'.$id;
            if(!self::uuid($f)||$line<=0||$id<=0||$n<=0||isset($seen[$key])
                ||($lot['MOVEMENT_TYPE']??null)!=='EXTERNAL_ALLOCATION'||($lot['ID_INSC_ORIGEN']??null)!==null
                ||($lot['UUID_CREDIT']??null)!==null||($lot['REVERSES_UUID_MOVEMENT']??null)!==null
                ||($lot['CURRENCY']??null)!=='EUR')
                throw SifException::conflict('Historical lot does not prove a direct fiscal assignment');
            $seen[$key]=true;$fund[$f]=($fund[$f]??0)+$n;
        }
        if($total<=0||array_sum($fund)!==$total||array_sum($before)>=$total)
            throw SifException::conflict('Historical charge must be fully attributed and not yet fully assigned');
        foreach($before as $f=>$n)if(($fund[$f]??null)!==$n)
            throw SifException::conflict('Historical allocation differs from original lot; amendment required');
        ksort($before,SORT_STRING);ksort($fund,SORT_STRING);
        $pack=static function(array $map):array{
            $result=[];foreach($map as $f=>$n)$result[]=['uuid_factura'=>$f,'amount_cents'=>$n,'allocation_type'=>'INVOICE_PAYMENT'];return $result;
        };
        return ['before'=>$pack($before),'after'=>$pack($fund),'append'=>$pack(array_diff_key($fund,$before))];
    }

    /** A sibling receipt participates only as evidence. Its existing
     * allocations must equal its original immutable fiscal lots exactly. */
    public static function fullyAssignedSibling(string $amount,array $allocated,array $lots):array
    {
        $complete=self::plan($amount,[],$lots)['after'];
        if(self::allocations($allocated)!==$complete)
            throw SifException::conflict('Sibling historical receipt is not fully reconciled');
        return ['before'=>$complete,'after'=>$complete,'append'=>[]];
    }

    /** Missing assignments in another receipt do not defeat a complete,
     * immutable target plan. They count towards the same fiscal/economic
     * caps, but are never written by the target command. */
    public static function siblingEvidence(string $amount,array $allocated,array $lots):array
    {
        $complete=self::plan($amount,[],$lots)['after'];
        if(self::allocations($allocated)===$complete)
            return ['before'=>$complete,'after'=>$complete,'append'=>[]];
        return self::plan($amount,$allocated,$lots);
    }

    private function prepare(PDO $db,PDO $web,int $anchor,string $reference,?array $lockedIds=null):array
    {
        if($web->query('SELECT DATABASE()')->fetchColumn()!=='web_dev')
            throw SifException::unavailable('Historical reconciliation requires DEV WEB');
        $collection=ManualLinkedSettlementPolicy::request(['mode'=>'EXISTING','reference'=>$reference]);
        $locked=$lockedIds!==null;$suffix=$locked?' FOR UPDATE':'';
        $reader=new ManualLinkedSettlementReader();
        $observe=fn()=>$lockedIds===null?$reader->read($web,$db,$anchor,$collection,true):
            (($lockedIds===[$anchor])?$reader->readLockedCourse($web,$db,$anchor,$collection):$reader->readLockedShared($web,$db,$anchor,$collection,$lockedIds));
        $obs=$observe();$scope=$obs['scope'];$ids=$scope['member_ids'];
        $receipt=$obs['plan']['receipt']??null;
        if(!is_array($receipt)||($receipt['attribution_state']??null)!=='LOT_ASSIGNMENT_REVIEW'
            ||!in_array($obs['plan']['action']??null,['EXISTING_UNALLOCATED_REVIEW','EXISTING_PARTIAL_REVIEW'],true))
            throw SifException::conflict('No original lot-backed missing fiscal assignment');
        $repo=new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator());
        $matches=[];foreach(['reference','ds_order','provider_ref'] as $field){
            $p=$repo->findByExternalReceipt($db,[$field=>$reference],$locked);
            if($p!==null)$matches[$p['UUID_PAYMENT']]=$p;
        }
        if(self::uuid($reference))foreach(self::rows($db,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=?'.$suffix,[$reference],1) as $p)$matches[$p['UUID_PAYMENT']]=$p;
        if(count($matches)!==1)throw SifException::conflict('Original historical receipt ambiguous');
        $p=reset($matches);$uuid=$p['UUID_PAYMENT'];
        if(!self::uuid($uuid)||$p['ESTAT']!=='CONFIRMED'||$p['TIPUS_MOVIMENT']!=='CHARGE'
            ||!in_array($p['METODE'],['TRANSFERENCIA','REDSYS'],true)
            ||(string)$p['IDPAG']!==(string)$scope['idpag']||$p['IMPORT']!==$receipt['total']
            ||!is_string($p['PAYLOAD_HASH']??null)||!preg_match('/^[a-f0-9]{64}$/D',$p['PAYLOAD_HASH']))
            throw SifException::conflict('Unproven historical CHARGE');
        // A later fraction may coexist with earlier correctly settled
        // receipts. Prove the entire original family instead of insisting
        // that this is the only CHARGE in IDPAG.
        $receipts=self::rows($db,"SELECT UUID_PAYMENT,IMPORT,ESTAT,TIPUS_MOVIMENT,METODE,PAYLOAD_HASH
            FROM payment_transaction WHERE IDPAG=? ORDER BY UUID_PAYMENT LIMIT 501".$suffix,[$scope['idpag']]);
        $receiptMap=[];
        foreach($receipts as $r){
            if(!self::uuid($r['UUID_PAYMENT'])||$r['ESTAT']!=='CONFIRMED'||$r['TIPUS_MOVIMENT']!=='CHARGE'
                ||!in_array($r['METODE'],['TRANSFERENCIA','REDSYS'],true)
                ||!preg_match('/^[a-f0-9]{64}$/D',(string)$r['PAYLOAD_HASH']))
                throw SifException::conflict('Other economic receipt requires extended reconciliation');
            if(self::rows($db,'SELECT UUID_CREDIT FROM credit_balance WHERE SOURCE_ID=? LIMIT 1'.$suffix,[$r['UUID_PAYMENT']],1)!==[])
                throw SifException::conflict('Historical receipt has credit lineage');
            $receiptMap[$r['UUID_PAYMENT']]=$r;
        }
        if(!isset($receiptMap[$uuid])||$receiptMap[$uuid]['IMPORT']!==$p['IMPORT'])
            throw SifException::conflict('Historical receipt family changed');
        $marks=implode(',',array_fill(0,count($ids),'?'));
        $lots=self::rows($db,"SELECT UUID_MOVEMENT,UUID_PAYMENT,UUID_FACTURA,ID_FACTURA_LINIA,ID_INSC_ORIGEN,ID_INSC_DESTI,
            IMPORT,CURRENCY,MOVEMENT_TYPE,UUID_CREDIT,REVERSES_UUID_MOVEMENT
            FROM ".\Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository::source($db)." WHERE UUID_PAYMENT IN
                (SELECT UUID_PAYMENT FROM payment_transaction WHERE IDPAG=?)
                OR ID_INSC_DESTI IN ($marks) OR ID_INSC_ORIGEN IN ($marks)
            ORDER BY UUID_MOVEMENT LIMIT 501".$suffix,[$scope['idpag'],...$ids,...$ids]);
        $byReceipt=[];foreach($lots as $lot){
            $owner=$lot['UUID_PAYMENT']??null;
            if(!is_string($owner)||!isset($receiptMap[$owner]))
                throw SifException::conflict('Foreign or consumed historical fund');
            $byReceipt[$owner][]=$lot;
        }
        $plans=[];$invoiceCaps=[];
        foreach($receiptMap as $owner=>$r){
            $allocated=self::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA LIMIT 501'.$suffix,[$owner]);
            $original=$byReceipt[$owner]??[];
            if($owner===$uuid)$plans[$owner]=self::plan($r['IMPORT'],$allocated,$original);
            else{
                // Derive every original allocation from immutable lots.
                // Independently incomplete sibling receipts remain unchanged.
                $plans[$owner]=self::siblingEvidence($r['IMPORT'],$allocated,$original);
            }
            foreach($plans[$owner]['after'] as $a)
                $invoiceCaps[$a['uuid_factura']]=($invoiceCaps[$a['uuid_factura']]??0)+$a['amount_cents'];
        }
        $plan=$plans[$uuid];
        $perMember=[];$perLine=[];
        foreach($lots as $lot){
            $member=(int)$lot['ID_INSC_DESTI'];$f=$lot['UUID_FACTURA'];$line=(int)$lot['ID_FACTURA_LINIA'];
            if(!isset($receiptMap[$lot['UUID_PAYMENT']])||!in_array($member,$ids,true)||!self::uuid($lot['UUID_MOVEMENT']))
                throw SifException::conflict('Foreign or consumed historical fund');
            if(self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement_provenance WHERE UUID_SOURCE_MOVEMENT=? OR UUID_MOVEMENT=? LIMIT 1'.$suffix,
                [$lot['UUID_MOVEMENT'],$lot['UUID_MOVEMENT']],1)!==[]
                ||self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT=? LIMIT 1'.$suffix,[$lot['UUID_MOVEMENT']],1)!==[])
                throw SifException::conflict('Historical lot has been consumed or reversed');
            $lineRows=self::rows($db,'SELECT UUID_FACTURA,SOURCE_TYPE,SOURCE_ID,TOTAL,DESC_IMPORT FROM factura_linia WHERE ID=?'.$suffix,[$line],1);
            if(count($lineRows)!==1||$lineRows[0]['UUID_FACTURA']!==$f||$lineRows[0]['SOURCE_TYPE']!=='INSCRIPCIO'
                ||(string)$lineRows[0]['SOURCE_ID']!==(string)$member)
                throw SifException::conflict('Historical lot points to a different enrollment');
            $cap=ManualLinkedSettlementPolicy::cents($lineRows[0]['TOTAL']);
            if($scope['kind']!=='CURS'){
                // Shared discount lines do not determine the money by themselves.
                $links=self::rows($db,'SELECT LINKED_AMOUNT FROM operation_line_invoice_link WHERE FACTURA_LINE_ID=? LIMIT 2'.$suffix,[$line],1);
                if(count($links)!==1||self::rows($db,'SELECT UUID_MOVEMENT FROM shared_receipt_fund_ownership WHERE UUID_MOVEMENT=? AND UUID_PAYMENT=? LIMIT 1'.$suffix,
                    [$lot['UUID_MOVEMENT'],$lot['UUID_PAYMENT']],1)===[])throw SifException::conflict('Shared original net or ownership evidence missing');
                $cap=ManualLinkedSettlementPolicy::cents($links[0]['LINKED_AMOUNT']);
            }
            $perLine[$line]=($perLine[$line]??0)+ManualLinkedSettlementPolicy::cents($lot['IMPORT']);
            if($perLine[$line]>$cap)throw SifException::conflict('Historical lots exceed fiscal line net');
            $perMember[$member]=($perMember[$member]??0)+ManualLinkedSettlementPolicy::cents($lot['IMPORT']);
        }
        $webRows=self::rows($web,"SELECT ID,CAST(PAGAMENT AS CHAR) AS PAID FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 501",[$scope['idpag']]);
        $seen=[];foreach($webRows as $row){
            $member=(int)$row['ID'];$seen[]=$member;
            if(ManualLinkedSettlementPolicy::cents($row['PAID'])!==($perMember[$member]??0))
                throw SifException::conflict('Historical payment is not fully projected to original members');
        }
        if($seen!==$ids)throw SifException::conflict('Historical WEB member scope changed');
        $packId=null;
        if($scope['kind']==='PACK'){
            $markers=self::rows($web,'SELECT OBSERVACIONS FROM inscripcions WHERE ID=?',[$anchor],1);
            $packId=\Prisma\Sif\Repository\ManualInvoiceOriginalPricingReader::packMarkers($markers[0]['OBSERVACIONS']??null)['pack'];
        }
        foreach($invoiceCaps as $f=>$totalOriginal){
            $invoice=self::rows($db,"SELECT UUID_FACTURA,TOTAL,ESTAT_FACTURA,TIPUS_FACTURA,TIPUS_SERIE FROM factura WHERE UUID_FACTURA=?".$suffix,[$f],1)[0]??null;
            if(!$invoice||$invoice['ESTAT_FACTURA']!=='ISSUED'||$invoice['TIPUS_FACTURA']!=='F1'||$invoice['TIPUS_SERIE']!=='A'
                ||self::rows($db,"SELECT UUID_FACTURA FROM factura_registres WHERE UUID_FACTURA=? AND TIPUS_REGISTRE='ALTA' LIMIT 2".$suffix,[$f],1)===[]
                ||self::rows($db,'SELECT UUID_FACTURA_RECTIFICADA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? OR UUID_FACTURA_RECTIFICATIVA=? LIMIT 1'.$suffix,[$f,$f],1)!==[]
                ||self::rows($db,'SELECT UUID_CREDIT FROM credit_balance WHERE UUID_FACTURA_ORIGEN=? OR UUID_FACTURA_RECTIFICATIVA=? OR SOURCE_ID=? LIMIT 1'.$suffix,[$f,$f,$uuid],1)!==[]
                ||self::rows($db,'SELECT pa.UUID_PAYMENT FROM payment_allocation pa JOIN payment_transaction pt ON pt.UUID_PAYMENT=pa.UUID_PAYMENT WHERE pa.UUID_FACTURA=? AND (pt.IDPAG<>? OR pt.IDPAG IS NULL) LIMIT 1'.$suffix,[$f,$scope['idpag']],1)!==[]
                ||$totalOriginal>ManualLinkedSettlementPolicy::cents($invoice['TOTAL'])
                ||!ManualLinkedSettlementReader::invoiceGraphMatches($scope,$packId,
                    self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,RELATION_TYPE,IDPAG FROM fact_rels WHERE UUID_FACTURA=? LIMIT 501'.$suffix,[$f]),
                    self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,TOTAL,DESC_IMPORT FROM factura_linia WHERE UUID_FACTURA=? LIMIT 501'.$suffix,[$f]),$invoice['TOTAL']))
                throw SifException::conflict('Historical fiscal invoice is no longer available for original allocation');
        }
        if(self::rows($db,"SELECT RESOURCE_ID FROM sif_audit_event WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? AND ACTION='ASSIGN_ORIGINAL' AND RESULT='SUCCEEDED' LIMIT 1".$suffix,
            [self::RESOURCE,$uuid],1)!==[])throw SifException::conflict('Historical receipt already reconciled');
        if($observe()!==$obs||self::rows($web,"SELECT ID,CAST(PAGAMENT AS CHAR) AS PAID FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 501",[$scope['idpag']])!==$webRows)
            throw SifException::conflict('Historical receipt changed during preparation');
        $fingerprint=(new PayloadIdempotencyValidator())->calculateHash([$scope,$uuid,$p['PAYLOAD_HASH'],$receipts,$plans,$lots,$webRows]);
        return ['scope'=>$scope,'uuid_payment'=>$uuid,'payment_hash'=>$p['PAYLOAD_HASH'],'amount'=>$p['IMPORT'],
            'plan'=>$plan,'fingerprint'=>$fingerprint,'web_paid'=>$webRows];
    }

    public function preview(PDO $db,PDO $web,array $config,array $actor,int $anchor,string $reference):array
    {
        self::authorize($db,$config,$actor);
        $p=$this->prepare($db,$web,$anchor,$reference);
        $preview=['ok'=>true,'status'=>'HISTORICAL_RECEIPT_ASSIGNMENT_PREVIEW','scope'=>$p['scope'],'uuid_payment'=>$p['uuid_payment'],
            'amount'=>$p['amount'],'allocations'=>$p['plan']['append'],'fingerprint'=>$p['fingerprint'],
            'creates_payment'=>false,'creates_invoice'=>false,'execution_available'=>self::enabled($config)];
        if($preview['execution_available']){
            $id=(new UuidGenerator())->generate();$preview['command_id']=$id;
            $preview['candidate']=['action'=>'CONFIRM_HISTORICAL_RECEIPT_ASSIGNMENT','command_id'=>$id,'anchor'=>$anchor,
                'reference'=>$reference,'fingerprint'=>$p['fingerprint']];
        }
        return $preview;
    }

    public function execute(PDO $db,PDO $web,array $config,array $actor,array $command):array
    {
        if(!self::enabled($config))throw SifException::unavailable('Historical assignment terminal not released');
        self::authorize($db,$config,$actor);
        if(array_keys($command)!==['action','command_id','anchor','reference','fingerprint','confirmed']
            ||$command['action']!=='CONFIRM_HISTORICAL_RECEIPT_ASSIGNMENT'||!self::uuid($command['command_id'])
            ||!is_int($command['anchor'])||!is_string($command['reference'])||!is_string($command['fingerprint'])||$command['confirmed']!==true)
            throw SifException::validation('Invalid original historical assignment command');
        $id=$command['command_id'];$p=$this->prepare($db,$web,$command['anchor'],$command['reference']);
        if(!hash_equals($p['fingerprint'],$command['fingerprint']))throw SifException::conflict('Historical receipt preview changed');
        CourseCancellationIngressFence::withIdpag($db,$web,$p['scope']['idpag'],
            function()use($db,$web,$config,$actor,$id,$p,$command):void{
            $runner=new TransactionRunner($db);
            if($db->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED')===false)
                throw SifException::unavailable('Historical receipt isolation unavailable');
            $runner->run(function(PDO $tx)use($web,$actor,$id,$p,$command):void{
                $ids=$p['scope']['member_ids'];SensitiveDiscountPaymentFence::lockAndAssertIds($tx,$ids);
                if($this->prepare($tx,$web,$command['anchor'],$command['reference'],$ids)!==$p)
                    throw SifException::conflict('Original historical dispatch changed');
                $old=self::rows($tx,"SELECT RESOURCE_ID FROM sif_audit_event WHERE RESOURCE_TYPE=?
                    AND ACTION='DISPATCH' AND RESULT='REQUESTED' AND (RESOURCE_ID=? OR REQUEST_ID=?) LIMIT 2 FOR UPDATE",
                    [self::RESOURCE,$p['uuid_payment'],$id],1);
                if($old!==[])throw SifException::conflict('Original historical command exists; recover by status');
                (new SifAuditEventRepository())->append($tx,['request_id'=>$id,'correlation_id'=>$id,'action'=>'DISPATCH',
                    'result'=>'REQUESTED','resource_type'=>self::RESOURCE,'resource_id'=>$p['uuid_payment'],'source_environment'=>'DEVELOPMENT',
                    'source_channel'=>'INTRANET','actor_type'=>'HUMAN','actor_id'=>$actor['actor_id'],'reason_code'=>'HISTORICAL_FISCAL_ASSIGNMENT',
                    'after_hash'=>$p['fingerprint'],'changeset'=>['payment_hash'=>$p['payment_hash'],'scope'=>$p['scope'],'plan'=>$p['plan']]]);
            });
            if($db->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED')===false)
                throw SifException::unavailable('Historical terminal isolation unavailable');
            $runner->run(function(PDO $tx)use($web,$config,$actor,$id,$p,$command):void{
                $ids=$p['scope']['member_ids'];SensitiveDiscountPaymentFence::lockAndAssertIds($tx,$ids);
                (new TransitionalEnrollmentPaymentProjection())->assertNoPending($tx,$ids);
                foreach($ids as $member)TransitionalProjectionIngress::assertNoForeignOwner($tx,$member);
                $dispatch=self::rows($tx,"SELECT AFTER_HASH FROM sif_audit_event WHERE RESOURCE_TYPE=? AND RESOURCE_ID=?
                    AND REQUEST_ID=? AND BINARY ACTOR_ID=BINARY ? AND ACTION='DISPATCH' AND RESULT='REQUESTED'
                    AND SOURCE_ENVIRONMENT='DEVELOPMENT' AND SOURCE_CHANNEL='INTRANET' LIMIT 2 FOR UPDATE",
                    [self::RESOURCE,$p['uuid_payment'],$id,$actor['actor_id']],1);
                if(count($dispatch)!==1||$dispatch[0]['AFTER_HASH']!==$p['fingerprint'])
                    throw SifException::conflict('Historical original dispatch unavailable');
                $fresh=$this->prepare($tx,$web,$command['anchor'],$command['reference'],$ids);
                if($fresh!==$p)throw SifException::conflict('Historical receipt changed under FLOW');
                $repo=new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator());
                $repo->appendHistoricalFiscalAllocations($tx,$config,$p['uuid_payment'],$p['payment_hash'],$p['plan']);
                (new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($tx,$p['uuid_payment']);
                (new SifAuditEventRepository())->append($tx,['request_id'=>$id,'correlation_id'=>$id,'action'=>'ASSIGN_ORIGINAL',
                    'result'=>'SUCCEEDED','resource_type'=>self::RESOURCE,'resource_id'=>$p['uuid_payment'],'source_environment'=>'DEVELOPMENT',
                    'source_channel'=>'INTRANET','actor_type'=>'HUMAN','actor_id'=>$actor['actor_id'],'reason_code'=>'HISTORICAL_FISCAL_ASSIGNMENT',
                    'after_hash'=>$p['fingerprint'],'changeset'=>['payment_hash'=>$p['payment_hash'],'scope'=>$p['scope'],'plan'=>$p['plan']]]);
            });
            });
        return $this->status($db,$config,$actor,$id);
    }

    public function recent(PDO $db,array $config,array $actor):array
    {
        self::authorize($db,$config,$actor);
        $rows=self::rows($db,"SELECT REQUEST_ID FROM sif_audit_event WHERE RESOURCE_TYPE=?
            AND ACTION='DISPATCH' AND RESULT='REQUESTED' AND SOURCE_ENVIRONMENT='DEVELOPMENT'
            AND REASON_CODE<>'MANUAL_HISTORICAL_FISCAL'
            AND SOURCE_CHANNEL='INTRANET' AND BINARY ACTOR_ID=BINARY ? ORDER BY ID DESC LIMIT 20",
            [self::RESOURCE,$actor['actor_id']],20);
        return array_map(fn($row)=>$this->status($db,$config,$actor,$row['REQUEST_ID']),$rows);
    }

    public function status(PDO $db,array $config,array $actor,string $id):array
    {
        self::authorize($db,$config,$actor);
        if(!self::uuid($id))throw SifException::validation('Historical command ID invalid');
        $unknown=['ok'=>true,'command_id'=>$id,'status'=>'HISTORICAL_RECEIPT_OUTCOME_UNCERTAIN','can_repeat'=>false];
        $events=self::rows($db,"SELECT a.RESOURCE_ID,a.CHANGESET_JSON FROM sif_audit_event a JOIN sif_audit_event d
            ON d.RESOURCE_TYPE=a.RESOURCE_TYPE AND d.RESOURCE_ID=a.RESOURCE_ID AND d.REQUEST_ID=a.REQUEST_ID
            AND d.AFTER_HASH=a.AFTER_HASH AND BINARY d.ACTOR_ID=BINARY a.ACTOR_ID AND d.ACTION='DISPATCH' AND d.RESULT='REQUESTED'
            AND d.SOURCE_ENVIRONMENT='DEVELOPMENT' AND d.SOURCE_CHANNEL='INTRANET'
            WHERE a.RESOURCE_TYPE=? AND a.ACTION='ASSIGN_ORIGINAL' AND a.RESULT='SUCCEEDED' AND a.REQUEST_ID=? AND BINARY a.ACTOR_ID=BINARY ?
            AND a.SOURCE_ENVIRONMENT='DEVELOPMENT' AND a.SOURCE_CHANNEL='INTRANET' LIMIT 2",[self::RESOURCE,$id,$actor['actor_id']],1);
        if(count($events)!==1)return $unknown;
        $event=$events[0];$j=json_decode($event['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
        $payment=self::rows($db,'SELECT UUID_PAYMENT,IMPORT,PAYLOAD_HASH FROM payment_transaction WHERE UUID_PAYMENT=?',[$event['RESOURCE_ID']],1)[0]??null;
        if(!$payment||$payment['PAYLOAD_HASH']!==($j['payment_hash']??null))return $unknown;
        $a=self::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA',[$payment['UUID_PAYMENT']]);
        $actual=self::allocations($a);
        if(!self::sameAllocations($actual,$j['plan']['after']??null))return $unknown;
        return array_replace($unknown,['status'=>'HISTORICAL_RECEIPT_COMMITTED','uuid_payment'=>$payment['UUID_PAYMENT'],
            'amount'=>$payment['IMPORT'],'allocations'=>$actual,'creates_invoice'=>false,'creates_payment'=>false]);
    }

    public static function allocations(array $rows):array
    {
        $out=[];foreach($rows as $a)$out[]=['uuid_factura'=>$a['UUID_FACTURA'],'amount_cents'=>ManualLinkedSettlementPolicy::cents($a['IMPORT_ASSIGNAT']),
            'allocation_type'=>$a['TIPUS_ASSIGNACIO']];
        usort($out,static fn($a,$b)=>strcmp($a['uuid_factura'],$b['uuid_factura'])?:($a['amount_cents']<=>$b['amount_cents'])?:strcmp($a['allocation_type'],$b['allocation_type']));
        return $out;
    }

    /** Only the already hash-verified SAME idempotency key may replay the
     * original stored allocation set; the new current state must match
     * exactly the append-only reconciliation journal. */
    public static function sameAllocations(array $expected,mixed $actual):bool
    {
        if(!is_array($actual)||!array_is_list($actual)||count($actual)!==count($expected))return false;
        $hash=new PayloadIdempotencyValidator();
        return hash_equals($hash->calculateHash($expected),$hash->calculateHash($actual));
    }

    public static function permitsOriginalReplay(PDO $db,array $payment,array $expected,array $actual):bool
    {
        if(getenv('SIF_ENV')!=='development'||!$db->inTransaction()||!self::uuid($payment['UUID_PAYMENT']??null))return false;
        $j=self::rows($db,"SELECT a.CHANGESET_JSON FROM sif_audit_event a JOIN sif_audit_event d
            ON d.RESOURCE_TYPE=a.RESOURCE_TYPE AND d.RESOURCE_ID=a.RESOURCE_ID AND d.REQUEST_ID=a.REQUEST_ID
            AND d.AFTER_HASH=a.AFTER_HASH AND BINARY d.ACTOR_ID=BINARY a.ACTOR_ID AND d.ACTION='DISPATCH' AND d.RESULT='REQUESTED'
            AND d.SOURCE_ENVIRONMENT='DEVELOPMENT' AND d.SOURCE_CHANNEL='INTRANET'
            WHERE a.RESOURCE_TYPE=? AND a.RESOURCE_ID=? AND a.ACTION='ASSIGN_ORIGINAL' AND a.RESULT='SUCCEEDED'
            AND a.SOURCE_ENVIRONMENT='DEVELOPMENT' AND a.SOURCE_CHANNEL='INTRANET' LIMIT 2 FOR UPDATE",[self::RESOURCE,$payment['UUID_PAYMENT']],1);
        if(count($j)!==1)return false;
        $event=json_decode($j[0]['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
        return ($event['payment_hash']??null)===$payment['PAYLOAD_HASH']
            &&self::sameAllocations($expected,$event['plan']['before']??null)&&self::sameAllocations($actual,$event['plan']['after']??null);
    }
}
