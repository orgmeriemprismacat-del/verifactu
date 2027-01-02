<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\ManualLinkedSettlementReader;

/**
 * Staged UC002 bridge for a SINGLE ordinary CURS pre-invoice. This class
 * never inserts a CHARGE, fiscal record, or fund allocation. The signed
 * register.php owner performs those in its existing PaymentActionGateway.
 * A command that has been sent is recovered by audit, never re-dispatched.
 */
final class ManualLinkedCollectionCommand
{
    public const REASON='MANUAL_LINKED_COLLECTION';
    private const PREFIX='INTRANET|PAGAMENT|COMMAND:';

    public static function enabled(array $config):bool
    {
        return ManualLinkedRuntime::writeEnabled('COLLECTION',$config)
            &&getenv('SIF_UC002_ORDINARY_CORE_ENABLED')==='1'
            &&SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled();
    }

    public static function authorize(PDO $db,array $config,array $actor,bool $write,bool $uc004Read=false):void
    {
        if(!((($config['env']??null)==='development' && getenv('SIF_ENV')==='development')
                || ManualLinkedRuntime::active(null,$write) || ($uc004Read && !$write && TransitionalBusinessRuntime::enabled('MANUAL_UC004',$config)))
            ||$db->query('SELECT DATABASE()')->fetchColumn()!==TransitionalBusinessRuntime::schema('sif')
            ||($write&&!self::enabled($config)))
            throw SifException::unavailable('Manual linked collection is not enabled');
        $q=$config['student_economics']??[];
        (new InternalStudentEconomicScopeResolver((array)($q['full_read_roles']??[]),
            (array)($q['minimal_read_roles']??[])))->resolveFull($actor);
        $roles=array_map(static fn($v)=>strtoupper(trim((string)$v)),(array)($actor['roles']??[]));
        $allowed=array_map(static fn($v)=>strtoupper(trim((string)$v)),(array)($config['payments']['write_roles']??[]));
        if(!array_intersect($roles,array_filter($allowed,static fn($v)=>$v!==''))||!is_string($actor['actor_id']??null)
            ||trim($actor['actor_id'])!==$actor['actor_id']||$actor['actor_id']===''||strlen($actor['actor_id'])>80)
            throw SifException::forbidden('Manual collection operator is not authorized');
    }

    /** Pure builder: not an authorization, no client-supplied invoice UUID. */
    public static function payload(array $observation,array $collection,string $command,string $actor):array
    {
        $collection=ManualLinkedSettlementPolicy::request($collection);
        $scope=$observation['scope']??[];
        $plan=$observation['plan']??[];
        $ids=$scope['member_ids']??null;
        $alloc=$plan['invoice_allocations']??[];
        if(!self::uuid4($command)||$actor===''||strlen($actor)>80||$collection['mode']!=='TRANSFER'
            ||($observation['coverage_state']??null)!=='RECONCILED_OBSERVATION'
            ||($scope['kind']??null)!=='CURS'||!is_array($ids)||count($ids)!==1||!is_int($ids[0])||$ids[0]<=0
            ||!is_int($scope['idpag']??null)||$scope['idpag']<=0
            ||($plan['owner']??null)!=='UC002'||($plan['action']??null)!=='REGISTER_COLLECTION_ON_ISSUED_INVOICES'
            ||($plan['simulation']??null)!==true||($plan['can_register_payment']??null)!==false
            ||($plan['can_issue_invoice']??null)!==false||($plan['receipt']??null)!==null
            ||!array_key_exists('new_invoice_amount',$plan)||$plan['new_invoice_amount']!==null
            ||count($alloc)!==1||!self::uuid($alloc[0]['uuid_factura']??null)
            ||($alloc[0]['amount']??null)!==$collection['amount']||($plan['collection_amount']??null)!==$collection['amount'])
            throw SifException::conflict('Manual linked collection requires a single existing ordinary invoice');
        $net=ManualLinkedSettlementPolicy::cents($scope['net']??null);
        $paid=ManualLinkedSettlementPolicy::cents($scope['paid']??null);
        if(ManualLinkedSettlementPolicy::cents($collection['amount'])>$net-$paid)
            throw SifException::conflict('Manual collection exceeds confirmed purchase');
        return [
            'idempotency_key'=>self::PREFIX.$command,'movement_type'=>'CHARGE','method'=>'TRANSFERENCIA',
            'source_channel'=>'INTRANET','amount'=>$collection['amount'],'movement_date'=>$collection['date'],
            'created_by'=>$actor,'correlation_id'=>$command,'flow_variant'=>'CURS','idpag'=>$scope['idpag'],
            'reference'=>$collection['reference'],'bank'=>$collection['bank'],'derive_enrollment_order'=>true,
            'allocations'=>[['uuid_factura'=>strtolower($alloc[0]['uuid_factura']),
                'amount'=>$collection['amount'],'allocation_type'=>'INVOICE_PAYMENT']],
            // Frozen commercial expectation, not a financial authorization.
            'manual_linked_scope'=>['id_insc'=>$ids[0],'net'=>$scope['net'],'paid'=>$scope['paid']],
        ];
    }

    /** The preview endpoint returns this only to the signed INTRANET server. */
    public function candidate(PDO $db,array $config,array $actor,array $observation,array $collection):?array
    {
        if(!self::enabled($config))return null;
        try {
            self::authorize($db,$config,$actor,true);
            $payload=self::payload($observation,$collection,(new UuidGenerator())->generate(),$actor['actor_id']);
            $this->assertInvoice($db,$payload,false);
            return ['command_id'=>$payload['correlation_id'],'payload'=>$payload];
        } catch (\DomainException|SifException $error) { return null; }
    }

    /** Fresh independently-resolved preview must still yield EXACTLY the
     * signed server payload. No existing receipt, no new F1, no other actor.
     * This runs after UC086 REQUESTED but before its owning write transaction;
     * assertLocked repeats authoritative checks under FLOW and F1 locks.
     */
    public function revalidate(PDO $db,PDO $web,array $config,array $actor,array $payload):void
    {
        self::authorize($db,$config,$actor,true);
        $scope=$payload['manual_linked_scope']??null;
        if(!is_array($scope)||!is_int($scope['id_insc']??null)||!is_string($payload['correlation_id']??null))
            throw SifException::validation('Missing frozen manual collection command');
        $collection=['mode'=>'TRANSFER','reference'=>$payload['reference']??null,'bank'=>$payload['bank']??null,
            'date'=>$payload['movement_date']??null,'amount'=>$payload['amount']??null];
        $observed=(new ManualLinkedSettlementReader())->read($web,$db,$scope['id_insc'],$collection);
        $expected=self::payload($observed,$collection,$payload['correlation_id'],$actor['actor_id']);
        if(($payload['manual_linked_confirmed']??null)!==true)throw SifException::validation('Explicit bank receipt confirmation required');
        unset($payload['manual_linked_confirmed']);
        if($payload!==$expected)throw SifException::conflict('Manual collection preview changed');
        $this->assertInvoice($db,$payload,false);
    }

    /**
     * FLOW before invoice lock, consistent with central economic ingress.
     * Called inside existing UC002 PaymentActionGateway transaction. Enforce
     * the prior-invoice claim and exact live fiscal, receipt and fund scope.
     * No fallback to generic register if any check fails.
     */
    public function assertLocked(PDO $db,PDO $web,array $payload):void
    {
        if(!$db->inTransaction())throw new \LogicException('Manual collection needs owning transaction');
        $id=$payload['manual_linked_scope']['id_insc'];
        // Explicit full fence required by enabled(); lock before any F1 read.
        SensitiveDiscountPaymentFence::beforePayment($db,$payload);
        TransitionalProjectionIngress::assertNoForeignOwner($db,$id);
        (new TransitionalEnrollmentPaymentProjection())->assertNoPending($db,[$id]);
        $this->assertWeb($web,$payload);
        $this->assertInvoice($db,$payload,true);
        $invoice=$payload['allocations'][0]['uuid_factura'];
        $idpag=$payload['idpag'];$paid=ManualLinkedSettlementPolicy::cents($payload['manual_linked_scope']['paid']);
        $repo=new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator());
        if($repo->findByIdempotencyKey($db,$payload['idempotency_key'],true)!==null)
            throw SifException::conflict('Original command already dispatched; recover by status');
        foreach(['reference','ds_order','provider_ref'] as $alias)
            if($repo->findByExternalReceipt($db,[$alias=>$payload['reference']],true)!==null)
                throw SifException::conflict('Receipt already registered; reconcile it instead');
        if(self::uuid($payload['reference'])&&self::rows($db,
            'SELECT UUID_PAYMENT FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$payload['reference']])!==[])
            throw SifException::conflict('Receipt already registered; reconcile it instead');
        $allowedFiscal=[$invoice=>true];
        if(\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($db,$invoice)!==null){
            $a=\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::snapshot($db,$invoice);
            foreach($a['events'] as $e)if($e['kind']==='CORRECTION')$allowedFiscal[$e['uuid']]=true;
        }
        // Check all direct fiscal relations and line origins as locked reads.
        foreach([
            ["SELECT UUID_FACTURA FROM fact_rels WHERE (SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT','CURS','COURSE') AND SOURCE_ID=?) OR IDPAG=? FOR UPDATE",[(string)$id,$idpag]],
            ["SELECT UUID_FACTURA FROM factura_linia WHERE SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT','CURS','COURSE') AND SOURCE_ID=? FOR UPDATE",[(string)$id]],
            ["SELECT UUID_FACTURA FROM commercial_course_invoice_coverage WHERE SOURCE_TYPE='CURS' AND SOURCE_ID=? FOR UPDATE",[(string)$id]]
        ] as [$sql,$params]){
            foreach(self::rows($db,$sql,$params,500) as $row)
                if(!isset($allowedFiscal[$row['UUID_FACTURA']??'']))throw SifException::conflict('Other fiscal coverage appeared');
        }
        if(GroupedUc004Coverage::isShared($db,$invoice,true)){
            GroupedUc004Coverage::assertMemberCollection($db,$invoice,$id,$idpag,
                ManualLinkedSettlementPolicy::cents($payload['manual_linked_scope']['net']),$paid,true);
            return;
        }
        // Every prior receipt must be an ordinary complete CHARGE and match
        // the attributed immutable fund lot; partial/unallocated/shared
        // historical money is outside this exact execution path.
        $payments=self::rows($db,'SELECT UUID_PAYMENT,IMPORT,ESTAT,TIPUS_MOVIMENT FROM payment_transaction WHERE IDPAG=? FOR UPDATE',[$idpag],500);
        $prior=[];
        foreach($payments as $p){
            $u=$p['UUID_PAYMENT'];$amount=ManualLinkedSettlementPolicy::cents($p['IMPORT']);
            if(!self::uuid($u)||isset($prior[$u])||$amount<=0||$p['ESTAT']!=='CONFIRMED'||$p['TIPUS_MOVIMENT']!=='CHARGE')
                throw SifException::conflict('Existing receipt history requires reconciliation');
            $prior[$u]=$amount;
        }
        $allocations=self::rows($db,'SELECT UUID_PAYMENT,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_FACTURA=? FOR UPDATE',[$invoice],500);
        $assigned=[];
        foreach($allocations as $a){
            $p=$a['UUID_PAYMENT'];$amount=ManualLinkedSettlementPolicy::cents($a['IMPORT_ASSIGNAT']);
            if(!isset($prior[$p])||isset($assigned[$p])||$amount!==$prior[$p]||$a['TIPUS_ASSIGNACIO']!=='INVOICE_PAYMENT')
                throw SifException::conflict('Existing allocations require reconciliation');
            $assigned[$p]=$amount;
        }
        foreach($prior as $p=>$amount){
            $other=self::rows($db,'SELECT UUID_FACTURA FROM payment_allocation WHERE UUID_PAYMENT=? FOR UPDATE',[$p],500);
            if(count($other)!==1||$other[0]['UUID_FACTURA']!==$invoice)throw SifException::conflict('Shared receipt requires reconciliation');
        }
        $movements=self::rows($db,'SELECT UUID_PAYMENT,UUID_FACTURA,ID_INSC_DESTI,MOVEMENT_TYPE,IMPORT FROM '.\Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository::source($db).' WHERE ID_INSC_ORIGEN=? OR ID_INSC_DESTI=? FOR UPDATE',[$id,$id],500);
        $funded=[];
        foreach($movements as $m){
            $p=$m['UUID_PAYMENT'];$amount=ManualLinkedSettlementPolicy::cents($m['IMPORT']);
            if(!isset($prior[$p])||isset($funded[$p])||$m['UUID_FACTURA']!==$invoice
                ||(string)$m['ID_INSC_DESTI']!==(string)$id||$m['MOVEMENT_TYPE']!=='EXTERNAL_ALLOCATION'||$amount!==$prior[$p])
                throw SifException::conflict('Enrollment money requires reconciliation');
            $funded[$p]=$amount;
        }
        ksort($prior);ksort($assigned);ksort($funded);
        if($prior!==$assigned||$prior!==$funded||array_sum($prior)!==$paid)
            throw SifException::conflict('Unreconciled prior receipts');
    }

    /** Check WEB again before UC086 terminal/commit, no WEB mutation here. */
    public function assertWeb(PDO $web,array $payload):void
    {
        if($web->query('SELECT DATABASE()')->fetchColumn()!==ManualLinkedRuntime::schema('web'))
            throw SifException::unavailable('Manual collection WEB target is not DEV');
        $scope=$payload['manual_linked_scope'];$id=$scope['id_insc'];
        $rows=self::rows($web,'SELECT ID,IDPAG,TIPUS_INSC,`INSC CURS` AS ESTAT,CAST(A_PAGAR AS CHAR) AS NET,CAST(PAGAMENT AS CHAR) AS PAID FROM inscripcions WHERE IDPAG=? AND (`INSC CURS` IS NULL OR `INSC CURS` NOT IN (\'C\',\'X\') OR PAGAMENT IS NULL OR PAGAMENT<>0 OR COALESCE(TRIM(FACTURA_RELACIONADA),\'\') NOT IN (\'\',\'0\')) LIMIT 2',[$payload['idpag']],2);
        $r=$rows[0]??[];
        if(count($rows)!==1||(string)($r['ID']??'')!==(string)$id
            ||(string)($r['IDPAG']??'')!==(string)$payload['idpag']||($r['TIPUS_INSC']??null)!=='I'
            ||!in_array((string)($r['ESTAT']??''),['0','1','M'],true)
            ||ManualLinkedSettlementPolicy::cents($r['NET']??null)!==ManualLinkedSettlementPolicy::cents($scope['net'])
            ||ManualLinkedSettlementPolicy::cents($r['PAID']??null)!==ManualLinkedSettlementPolicy::cents($scope['paid']))
            throw SifException::conflict('WEB purchase changed; reconcile original command');
    }

    private function assertInvoice(PDO $db,array $payload,bool $locked):void
    {
        $suffix=$locked?' FOR UPDATE':'';$invoice=$payload['allocations'][0]['uuid_factura'];
        $id=$payload['manual_linked_scope']['id_insc'];$idpag=$payload['idpag'];
        $net=ManualLinkedSettlementPolicy::cents($payload['manual_linked_scope']['net']);
        $rows=self::rows($db,'SELECT TIPUS_FACTURA,TIPUS_SERIE,ESTAT_FACTURA,EMESA_ABANS_COBRAMENT,TOTAL,IDEMPOTENCY_KEY FROM factura WHERE UUID_FACTURA=?'.$suffix,[$invoice],1);
        $f=$rows[0]??[];
        if(($f['TIPUS_FACTURA']??null)!=='F1'||($f['TIPUS_SERIE']??null)!=='A'||!in_array($f['ESTAT_FACTURA']??null,['ISSUED','RECTIFIED'],true)
            ||(string)($f['EMESA_ABANS_COBRAMENT']??'')!=='1')
            throw SifException::conflict('A full ordinary pre-invoice is required');
        if(GroupedUc004Coverage::isCandidateKey($f['IDEMPOTENCY_KEY']??null)&&GroupedUc004Coverage::isShared($db,$invoice,$locked)){
            GroupedUc004Coverage::assertMemberCollection($db,$invoice,$id,$idpag,$net,
                ManualLinkedSettlementPolicy::cents($payload['manual_linked_scope']['paid']),$locked);
            return;
        }
        if($f['ESTAT_FACTURA']!=='ISSUED'||ManualLinkedSettlementPolicy::cents($f['TOTAL']??null)!==$net)
            throw SifException::conflict('A full ordinary pre-invoice is required');
        $claim=self::rows($db,"SELECT SOURCE_ID,UUID_FACTURA FROM invoice_before_payment_coverage WHERE SOURCE_TYPE='INSCRIPCIO' AND (SOURCE_ID=? OR UUID_FACTURA=?)".$suffix,[$id,$invoice],2);
        if(count($claim)!==1||(string)$claim[0]['SOURCE_ID']!==(string)$id||$claim[0]['UUID_FACTURA']!==$invoice)
            throw SifException::conflict('Missing unique original UC004 coverage');
        if(self::rows($db,'SELECT UUID_FACTURA_RECTIFICADA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? OR UUID_FACTURA_RECTIFICATIVA=?'.$suffix,[$invoice,$invoice],500)!==[])
            throw SifException::conflict('Rectified invoices require fiscal reconciliation');
        $relations=self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,RELATION_TYPE,IDPAG FROM fact_rels WHERE UUID_FACTURA=?'.$suffix,[$invoice],500);
        if($relations===[])throw SifException::conflict('Invoice has no proven source');
        foreach($relations as $r)
            if($r['SOURCE_TYPE']!=='INSCRIPCIO'||(string)$r['SOURCE_ID']!==(string)$id||$r['RELATION_TYPE']!=='ORIGIN'
                ||(!in_array($r['IDPAG'],[null,0,'0',''],true)&&(string)$r['IDPAG']!==(string)$idpag))
                throw SifException::conflict('Invoice origin changed');
        if(ManualUc004NetCoverage::isWorkspace($f['IDEMPOTENCY_KEY'])){
            $capacity=ManualUc004NetCoverage::read($db,$invoice,$id,$locked);
            if($capacity===null||ManualLinkedSettlementPolicy::cents($capacity['TOTAL'])!==$net)
                throw SifException::conflict('Workspace UC004 net coverage differs from purchase');
            return;
        }
        // UC002 scope guard enforces ordinary source types on all lines.
        // Confirm this command cannot assign a different selected enrollment.
        $lines=self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,TOTAL FROM factura_linia WHERE UUID_FACTURA=?'.$suffix,[$invoice],500);
        $products=0;
        foreach($lines as $l){
            if($l['SOURCE_TYPE']==='INSCRIPCIO'&&(string)$l['SOURCE_ID']===(string)$id
                &&ManualLinkedSettlementPolicy::cents($l['TOTAL'])>0){$products++;continue;}
            // Existing UC002 owner rejects untyped discount origins. Do not
            // relax its source boundary here; send those F1s to review.
            throw SifException::conflict('Invoice lines need the dedicated fiscal owner');
        }
        if($products!==1||ManualLinkedSettlementPolicy::cents($lines[0]['TOTAL'])!==$net)
            throw SifException::conflict('Invoice net coverage differs from purchase');
    }

    public static function audit(array $payload):array
    {
        return ['manual_linked_collection'=>[
            'command_id'=>$payload['correlation_id'],'id_insc'=>$payload['manual_linked_scope']['id_insc'],
            'idpag'=>$payload['idpag'],'uuid_factura'=>$payload['allocations'][0]['uuid_factura'],
            'amount'=>$payload['amount'],'reference_sha256'=>hash('sha256',$payload['reference']),
            'bank'=>$payload['bank'],'date'=>$payload['movement_date'],'attestation'=>'HUMAN_BANK_RECEIPT_CONFIRMED',
        ]];
    }

    /** Durable recovery, even when execution has been disabled. A missing
     * command or a failed terminal is NOT proof that retry is safe. */
    public function status(PDO $db,array $config,array $actor,string $command):array
    {
        self::authorize($db,$config,$actor,false);
        if(!self::uuid4($command))throw SifException::validation('Invalid original command');
        $key=self::PREFIX.$command;
        $unknown=['command_id'=>$command,'status'=>'OUTCOME_UNCERTAIN','can_repeat'=>false];
        $events=self::rows($db,'SELECT UUID_EVENT,RESULT,IS_TERMINAL,UUID_PAYMENT,CHANGESET_JSON FROM payment_action_event WHERE PAYMENT_IDEMPOTENCY_KEY=? AND BINARY ACTOR_ID=BINARY ? AND REASON_CODE=? ORDER BY ID LIMIT 101',[$key,$actor['actor_id'],self::REASON],100);
        $success=array_values(array_filter($events,static fn($e)=>$e['RESULT']==='SUCCEEDED'&&(string)$e['IS_TERMINAL']==='1'));
        if(count($success)!==1){
            // A single, paired deterministic rejection can retire the local
            // reservation. FAILED, unpaired REQUESTED, multiple attempts or
            // any payment are uncertain, never auto-retry or release.
            if(count($success)===0&&count($events)===2&&$events[0]['RESULT']==='REQUESTED'
                &&(string)$events[0]['IS_TERMINAL']==='0'&&$events[1]['RESULT']==='REJECTED'
                &&(string)$events[1]['IS_TERMINAL']==='1'&&empty($events[1]['UUID_PAYMENT'])){
                $trace=json_decode((string)$events[1]['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
                if(($trace['_uc086']['request_event_uuid']??null)===$events[0]['UUID_EVENT']
                    &&self::rows($db,'SELECT UUID_PAYMENT FROM payment_transaction WHERE IDEMPOTENCY_KEY=?',[$key],2)===[])
                    return ['command_id'=>$command,'status'=>'REJECTED_REVIEW_REQUIRED','can_repeat'=>false];
            }
            return $unknown;
        }
        $e=$success[0];$audit=json_decode((string)$e['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR)['manual_linked_collection']??null;
        if(!is_array($audit)||($audit['command_id']??null)!==$command||!self::uuid($e['UUID_PAYMENT']??null)
            ||!self::uuid($audit['uuid_factura']??null)||!is_int($audit['id_insc']??null)||!is_int($audit['idpag']??null)
            ||!is_string($audit['amount']??null)||!is_string($audit['reference_sha256']??null)
            ||($audit['attestation']??null)!=='HUMAN_BANK_RECEIPT_CONFIRMED')return $unknown;
        $p=self::rows($db,'SELECT UUID_PAYMENT,IDEMPOTENCY_KEY,IMPORT,TIPUS_MOVIMENT,METODE,ESTAT,SOURCE_CHANNEL,IDPAG,REFERENCIA_BANCARIA,BANK_NAME,DATA_MOVIMENT FROM payment_transaction WHERE UUID_PAYMENT=?',[$e['UUID_PAYMENT']],1)[0]??[];
        $a=self::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=?',[$e['UUID_PAYMENT']],2);
        $m=self::rows($db,"SELECT UUID_FACTURA,ID_INSC_DESTI,IMPORT FROM " . \Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository::source($db) . " WHERE UUID_PAYMENT=? AND MOVEMENT_TYPE='EXTERNAL_ALLOCATION'",[$e['UUID_PAYMENT']],2);
        if(($p['IDEMPOTENCY_KEY']??null)!==$key||($p['TIPUS_MOVIMENT']??null)!=='CHARGE'||($p['METODE']??null)!=='TRANSFERENCIA'
            ||($p['ESTAT']??null)!=='CONFIRMED'||($p['SOURCE_CHANNEL']??null)!=='INTRANET'
            ||(string)($p['IDPAG']??'')!==(string)$audit['idpag']||($p['IMPORT']??null)!==$audit['amount']
            ||($p['BANK_NAME']??null)!==$audit['bank']||substr((string)($p['DATA_MOVIMENT']??''),0,10)!==($audit['date']??null)||hash('sha256',(string)($p['REFERENCIA_BANCARIA']??''))!==$audit['reference_sha256']
            ||count($a)!==1||$a[0]['UUID_FACTURA']!==$audit['uuid_factura']||$a[0]['IMPORT_ASSIGNAT']!==$audit['amount']
            ||$a[0]['TIPUS_ASSIGNACIO']!=='INVOICE_PAYMENT'||count($m)!==1||$m[0]['UUID_FACTURA']!==$audit['uuid_factura']
            ||(string)$m[0]['ID_INSC_DESTI']!==(string)$audit['id_insc']||$m[0]['IMPORT']!==$audit['amount'])return $unknown;
        $invoice=self::rows($db,'SELECT NUM_VISIBLE,ESTAT_COBRAMENT FROM factura WHERE UUID_FACTURA=?',[$audit['uuid_factura']],1)[0]??[];
        if(!is_string($invoice['NUM_VISIBLE']??null)||$invoice['NUM_VISIBLE']==='')return $unknown;
        return ['command_id'=>$command,'status'=>'COLLECTION_COMMITTED','can_repeat'=>false,
            'uuid_payment'=>$p['UUID_PAYMENT'],'uuid_factura'=>$audit['uuid_factura'],'num_visible'=>$invoice['NUM_VISIBLE'],
            'amount'=>$audit['amount'],'payment_status'=>$invoice['ESTAT_COBRAMENT'],
            'new_invoice'=>false,'postcommit_status'=>'CONSULT_CANONICAL_RECOVERY']
            +ManualLinkedInvoiceResultReadModel::read($db,$audit['uuid_factura'],$p['UUID_PAYMENT'],'MANUAL_COURSE_RECEIPT');
    }

    public function recent(PDO $db,array $config,array $actor):array
    {
        self::authorize($db,$config,$actor,false);
        $rows=self::rows($db,"SELECT PAYMENT_IDEMPOTENCY_KEY,MAX(ID) AS LAST_ID FROM payment_action_event
            WHERE BINARY ACTOR_ID=BINARY ? AND REASON_CODE=? AND PAYMENT_IDEMPOTENCY_KEY LIKE 'INTRANET|PAGAMENT|COMMAND:%'
            GROUP BY PAYMENT_IDEMPOTENCY_KEY ORDER BY LAST_ID DESC LIMIT 20",[$actor['actor_id'],self::REASON],20);
        $commands=[];
        foreach($rows as $row){
            $id=substr((string)$row['PAYMENT_IDEMPOTENCY_KEY'],strlen(self::PREFIX));
            if(self::uuid4($id))$commands[]=$this->status($db,$config,$actor,$id);
        }
        return $commands;
    }

    private static function uuid(mixed $v):bool
    {return is_string($v)&&preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D',$v)===1;}
    private static function uuid4(mixed $v):bool
    {return is_string($v)&&preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',$v)===1;}
    private static function rows(PDO $db,string $sql,array $args,int $limit=500):array
    {
        $s=$db->prepare($sql);
        if(!$s||!$s->execute($args))throw SifException::unavailable('Manual collection evidence unavailable');
        try{$rows=$s->fetchAll(PDO::FETCH_ASSOC);if($s->errorCode()!=='00000'||count($rows)>$limit)throw SifException::conflict('Manual collection evidence incomplete');return $rows;}
        finally{$s->closeCursor();}
    }
}
