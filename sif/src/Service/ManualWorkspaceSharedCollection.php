<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\ManualLinkedSettlementReader;
use Prisma\Sif\Repository\ManualSharedGlobalInvoiceScopeRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\PaymentRepository;

/** Signed, actor-bound PACK/GRUP collection on already issued invoices.
 * Never creates new fiscal coverage, splits a purchase or invents a payer.
 * Canonical shared receipt service remains sole writer of the CHARGE/lots. */
final class ManualWorkspaceSharedCollection
{
    // Legacy compile-time release remains OFF; explicit environment admission is in ManualLinkedRuntime.
    public const TERMINAL_RELEASED=false;
    public const REASON='MANUAL_SHARED_WORKSPACE_COLLECTION';
    public const PREFIX='INTRANET|SHARED|COMMAND:';

    private static function enabled(array $config):bool
    {
        return ((self::TERMINAL_RELEASED&&($config['env']??null)==='development'&&getenv('SIF_ENV')==='development')||ManualLinkedRuntime::writeEnabled('SHARED_COLLECTION',$config))
            &&getenv('SIF_MANUAL_SHARED_WORKSPACE_WRITE_ENABLED')==='1'
            &&getenv('SIF_MANUAL_SHARED_RECEIPT_ENABLED')==='1'
            &&SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled();
    }

    private static function authorize(PDO $db,array $config,array $actor,bool $write):void
    {
        ManualLinkedCollectionCommand::authorize($db,$config,$actor,false);
        $roles=array_map(static fn($v)=>strtoupper(trim((string)$v)),(array)($actor['roles']??[]));
        $allowed=array_map(static fn($v)=>strtoupper(trim((string)$v)),(array)($config['payments']['reconcile_roles']??[]));
        if(!array_intersect($roles,array_filter($allowed)))throw SifException::forbidden('Shared collection reconciliation role required');
        if($write&&!self::enabled($config)&&!ManualLinkedRuntime::active('RECOVERY',true))throw SifException::unavailable('Shared workspace terminal disabled');
    }

    /** Only full families whose new receipt can be fully allocated to their
     * existing invoices. Mixed/new fiscal issuance goes to a different owner. */
    public static function receipt(array $obs,array $collection,array $preview,array $payer):array
    {
        $scope=$obs['scope']??[];
        $plan=$obs['plan']??[];
        $collection=ManualLinkedSettlementPolicy::request($collection);
        if($collection['mode']!=='TRANSFER'||($obs['coverage_state']??null)!=='RECONCILED_OBSERVATION'
            ||!in_array($scope['kind']??null,['PACK','GRUP'],true)
            ||($plan['owner']??null)!=='SHARED_RECEIPT'||($plan['action']??null)!=='REGISTER_COLLECTION_ON_ISSUED_INVOICES'
            ||($plan['receipt']??null)!==null||!array_key_exists('new_invoice_amount',$plan)||$plan['new_invoice_amount']!==null
            ||($plan['collection_amount']??null)!==$collection['amount']
            ||($preview['preview_only']??null)!==true||($preview['source_type']??null)!==$scope['kind']
            ||($preview['idpag']??null)!==$scope['idpag']||!self::uuid($preview['uuid_operation']??null)
            ||!in_array($payer['type']??null,['PERSON','ENTITY'],true)
            ||!is_string($payer['ref']??null)||!preg_match('/^DOC-SHA256:[a-f0-9]{64}$/D',$payer['ref']))
            throw SifException::conflict('Shared receipt requires complete issued coverage and actual declared payer');
        $ids=$scope['member_ids']??null;
        if(!is_array($ids)||count($ids)<2||!array_is_list($ids)||count(array_unique($ids))!==count($ids)
            ||!is_int($scope['idpag'])||$scope['idpag']<=0)
            throw SifException::conflict('Incomplete shared purchase scope');
        foreach($ids as $id)if(!is_int($id)||$id<1)throw SifException::conflict('Invalid shared purchase member');
        // Frozen plan and canonical line order must agree exactly with
        // independent invoice-level coverage.
        $remaining=ManualLinkedSettlementPolicy::cents($collection['amount']);$shares=[];$seen=[];
        foreach($preview['pending_enrollment_lines']??[] as $line){
            $f=$line['uuid_factura']??null;$id=$line['id_insc']??null;$lineId=$line['invoice_line_id']??null;
            if(!self::uuid($f)||!in_array($id,$ids,true)||!is_int($lineId)||$lineId<=0||isset($seen[$lineId]))
                throw SifException::conflict('Shared pending line is foreign or ambiguous');
            $seen[$lineId]=true;
            $out=ManualLinkedSettlementPolicy::cents($line['outstanding']??null);
            if($out<=0)throw SifException::conflict('Shared pending line amount invalid');
            $share=min($remaining,$out);
            if($share>0){$shares[$f]=($shares[$f]??0)+$share;$remaining-=$share;}
        }
        $expected=[];
        foreach($plan['invoice_allocations']??[] as $a){
            if(!self::uuid($a['uuid_factura']??null)||isset($expected[$a['uuid_factura']]))
                throw SifException::conflict('Shared invoice allocation is ambiguous');
            $expected[$a['uuid_factura']]=ManualLinkedSettlementPolicy::cents($a['amount']);
        }
        if($remaining!==0||$shares===[]||$shares!==$expected)
            throw SifException::conflict('Shared receipt line order or amount changed');
        return ['action'=>'ordered_shared','source_type'=>$scope['kind'],'uuid_operation'=>$preview['uuid_operation'],
            'idpag'=>$scope['idpag'],'external_receipt_type'=>'BANK_REFERENCE','external_receipt_id'=>$collection['reference'],
            'amount'=>$collection['amount'],'movement_date'=>$collection['date'],'bank'=>$collection['bank'],
            'invoice_uuids'=>array_keys($shares),'recorded_payer'=>$payer];
    }

    private function prepare(PDO $db,PDO $web,int $anchor,array $collection,array $payer,?array $lockedIds=null):array
    {
        if($web->query('SELECT DATABASE()')->fetchColumn()!==ManualLinkedRuntime::schema('web'))
            throw SifException::unavailable('Shared workspace requires DEV WEB');
        $reader=new ManualLinkedSettlementReader();
        $obs=$lockedIds===null?$reader->read($web,$db,$anchor,$collection,true):
            $reader->readLockedShared($web,$db,$anchor,$collection,$lockedIds);
        $first=$obs['plan']['invoice_allocations'][0]['uuid_factura']??null;
        if(!self::uuid($first))throw SifException::conflict('No verified existing shared invoice');
        $preview=(new ManualSharedReceiptPreviewService())->preview($db,$first);
        $receipt=self::receipt($obs,$collection,$preview,$payer);
        $scope=$obs['scope'];
        // Exact full commercial graph in the writer transaction. All original
        // participants (also fully paid ones) must be the same as the WEB group.
        if($lockedIds!==null){
            // A transfer cannot settle a still-live or unprojected TPV
            // attempt for the same family. Only original confirmed CHARGEs
            // already accounted for by readLockedShared are acceptable here.
            $unresolved=self::rows($db,"SELECT i.UUID_INTENT FROM redsys_payment_intent i
                WHERE i.IDPAG=? AND NOT EXISTS (
                    SELECT 1 FROM payment_transaction p WHERE BINARY p.DS_ORDER=BINARY i.DS_ORDER
                    AND p.IDPAG=i.IDPAG AND p.ESTAT='CONFIRMED' AND p.TIPUS_MOVIMENT='CHARGE' AND p.METODE='REDSYS')
                LIMIT 1 FOR UPDATE",[$scope['idpag']],1);
            if($unresolved!==[])throw SifException::conflict('Shared pending TPV requires reconciliation before bank settlement');
            $global=(new ManualSharedGlobalInvoiceScopeRepository())->discover($db,$receipt['uuid_operation']);
            $invoiceIds=array_column($obs['verified_coverage'],'uuid_factura');sort($invoiceIds,SORT_STRING);
            if($global['commercial_enrollment_ids']!==$scope['member_ids']||$global['invoices']!==$invoiceIds)
                throw SifException::conflict('Shared fiscal family differs from selected complete purchase');
        }
        $webHash=$this->webFingerprint($web,$scope);
        $fingerprint=(new PayloadIdempotencyValidator())->calculateHash([$obs,$preview,$receipt,$webHash]);
        return ['obs'=>$obs,'receipt'=>$receipt,'fingerprint'=>$fingerprint,'web_hash'=>$webHash];
    }

    public function preview(PDO $db,PDO $web,array $config,array $actor,int $anchor,array $collection,string $payerDocument):array
    {
        self::authorize($db,$config,$actor,false);
        if(strlen($payerDocument)>40||trim($payerDocument)==='')throw SifException::validation('Actual transfer payer document required');
        $payer=SharedDeclaredPayerIdentityPolicy::classify($payerDocument);
        $p=$this->prepare($db,$web,$anchor,$collection,$payer);
        $cmd=(new UuidGenerator())->generate();
        $candidate=self::enabled($config)?['command_id'=>$cmd,'payload'=>[
            'action'=>'CONFIRM_SHARED_WORKSPACE_COLLECTION','command_id'=>$cmd,'anchor'=>$anchor,'collection'=>$collection,
            'member_ids'=>$p['obs']['scope']['member_ids'],'payer'=>$payer,'fingerprint'=>$p['fingerprint']]]:null;
        return ['ok'=>true,'status'=>'SHARED_WORKSPACE_PREVIEW','scope'=>$p['obs']['scope'],
            'coverage_state'=>$p['obs']['coverage_state'],'plan'=>$p['obs']['plan'],'execution_candidate'=>$candidate];
    }

    public function execute(PDO $db,PDO $web,array $config,array $actor,array $command):array
    {
        self::authorize($db,$config,$actor,true);
        if(array_keys($command)!==['action','command_id','anchor','collection','member_ids','payer','fingerprint','manual_linked_confirmed']
            ||$command['action']!=='CONFIRM_SHARED_WORKSPACE_COLLECTION'||!self::uuid4($command['command_id'])
            ||!is_int($command['anchor'])||!is_array($command['collection'])||!is_array($command['member_ids'])
            ||!array_is_list($command['member_ids'])||!is_array($command['payer'])
            ||!is_string($command['fingerprint'])||!preg_match('/^[a-f0-9]{64}$/D',$command['fingerprint'])
            ||$command['manual_linked_confirmed']!==true)
            throw SifException::validation('Invalid original shared workspace command');
        $id=$command['command_id'];$ids=$command['member_ids'];$key=self::PREFIX.$id;
        $sorted=$ids;sort($sorted,SORT_NUMERIC);
        if($ids!==$sorted||count($ids)<2||count($ids)>100||count(array_unique($ids))!==count($ids))
            throw SifException::validation('Invalid ordered shared membership');
        foreach($ids as $member)if(!is_int($member)||$member<=0)throw SifException::validation('Invalid shared member');
        $initial=$this->prepare($db,$web,$command['anchor'],$command['collection'],$command['payer']);
        if($initial['obs']['scope']['member_ids']!==$ids||!hash_equals($initial['fingerprint'],$command['fingerprint']))
            throw SifException::conflict('Original shared scope changed');
        CourseCancellationIngressFence::withIdpag($db,$web,$initial['obs']['scope']['idpag'],
            function()use($db,$web,$config,$actor,$command,$id,$ids,$key):void{
            if(self::rows($db,'SELECT UUID_EVENT FROM payment_action_event WHERE PAYMENT_IDEMPOTENCY_KEY=? LIMIT 1',[$key],1)!==[])
                throw SifException::conflict('Original shared command already dispatched; recover by status');
            $context=(new PaymentAuditContextFactory())->build($config,$actor,['idempotency_key'=>$key,'correlation_id'=>$id],
                'CREATE','INTRANET',self::REASON);
            $gateway=new PaymentActionGateway($db,new TransactionRunner($db),new PaymentActionEventRepository(new UuidGenerator()));
            $attempt=$gateway->begin($context);
            if($db->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED')===false)
                throw SifException::unavailable('Shared receipt isolation unavailable');
            $result=$gateway->runStarted($attempt,function(PDO $tx)use($db,$web,$actor,$command,$id,$ids,$key):array{
                SensitiveDiscountPaymentFence::lockAndAssertIds($tx,$ids);
                (new TransitionalEnrollmentPaymentProjection())->assertNoPending($tx,$ids);
                foreach($ids as $member)TransitionalProjectionIngress::assertNoForeignOwner($tx,$member);
                if(count(self::rows($tx,'SELECT UUID_EVENT FROM payment_action_event WHERE PAYMENT_IDEMPOTENCY_KEY=? LIMIT 2 FOR UPDATE',[$key],2))!==1)
                    throw SifException::conflict('Shared command already dispatched');
                $p=$this->prepare($tx,$web,$command['anchor'],$command['collection'],$command['payer'],$ids);
                if(!hash_equals($command['fingerprint'],$p['fingerprint']))throw SifException::conflict('Shared collection preview changed');
                $receipt=$p['receipt'];
                $payments=new PaymentService(new TransactionRunner($db),new PaymentPayloadValidator(),new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator()));
                $service=new BankReceiptPaymentService(new ManualPaymentInvoiceRepository(),$payments);
                $result=(new ManualSharedIntranetReceiptAdapter($service))->register($tx,$receipt,$actor);
                if(($result['idempotency_reused']??null)!==false||!self::uuid($result['uuid_payment']??null))
                    throw SifException::conflict('Shared receipt already registered; recover original instead');
                // Compare durable allocations and independently owned lots BEFORE
                // the gateway records SUCCEEDED in the same transaction.
                $audit=['command_id'=>$id,'scope'=>$p['obs']['scope'],'uuid_operation'=>$receipt['uuid_operation'],
                    'amount'=>$receipt['amount'],'bank'=>$receipt['bank'],'date'=>$receipt['movement_date'],
                    'reference_sha256'=>hash('sha256',$receipt['external_receipt_id']),
                    'payer'=>$receipt['recorded_payer'],'allocations'=>$p['obs']['plan']['invoice_allocations']];
                $this->verifyReceipt($tx,$result['uuid_payment'],$audit,true);
                if($this->webFingerprint($web,$p['obs']['scope'])!==$p['web_hash'])
                    throw SifException::conflict('Shared WEB member identity changed before commit');
                $result['payment_idempotency_key']=$key;
                $result['payment_audit_changeset']=array_merge($result['payment_audit_changeset']??[],['manual_shared_workspace'=>$audit]);
                return $result;
            });
            });
        // Once the SIF transaction has committed this recovery is optional.
        // Its failure must not turn a committed CHARGE into a failed reply.
        if(getenv('SIF_MANUAL_SHARED_WORKSPACE_PROJECTION_ENABLED')==='1'){
            try{$this->recoverProjection($db,\Prisma\Sif\Database\ConnectionFactory::makeLegacy(Uc002WebPaymentProjectionRuntime::writerConfig($config)),$config,$actor,$id);}catch(\Throwable){/* Recover the same receipt later. */}
        }
        return $this->status($db,$config,$actor,$id);
    }

    private function webFingerprint(PDO $web,array $scope):string
    {
        $rows=self::rows($web,"SELECT ID,DNI,ANY,MES,CURS,Grup,TIPUS_INSC,`INSC CURS` AS ESTAT,FACTURA_RELACIONADA,CAST(A_PAGAR AS CHAR) AS NET,CAST(PAGAMENT AS CHAR) AS PAID
            FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 101",[$scope['idpag']],100);
        $ids=[];$net=0;$paid=0;
        foreach($rows as $row){
            if($row['TIPUS_INSC']!==($scope['kind']==='PACK'?'P':'G')||!in_array((string)$row['ESTAT'],['0','1','M'],true))throw SifException::conflict('WEB shared family changed');
            $ids[]=(int)$row['ID'];$net+=ManualLinkedSettlementPolicy::cents($row['NET']);$paid+=ManualLinkedSettlementPolicy::cents($row['PAID']);
        }
        if($ids!==$scope['member_ids']||ManualLinkedSettlementPolicy::money($net)!==$scope['net']
            ||ManualLinkedSettlementPolicy::money($paid)!==$scope['paid'])throw SifException::conflict('WEB shared amounts changed');
        return (new PayloadIdempotencyValidator())->calculateHash($rows);
    }

    public function verifyReceipt(PDO $db,string $uuid,array $audit,bool $locked):array
    {
        $suffix=$locked?' FOR UPDATE':'';$scope=$audit['scope'];
        $p=self::rows($db,'SELECT IDEMPOTENCY_KEY,IMPORT,TIPUS_MOVIMENT,METODE,ESTAT,SOURCE_CHANNEL,IDPAG,REFERENCIA_BANCARIA,BANK_NAME,DATA_MOVIMENT
            FROM payment_transaction WHERE UUID_PAYMENT=?'.$suffix,[$uuid],1)[0]??[];
        if(($p['IDEMPOTENCY_KEY']??null)!=='MANUAL_SHARED|'.hash('sha256','BANK_REFERENCE|'.($p['REFERENCIA_BANCARIA']??''))
            ||($p['IMPORT']??null)!==$audit['amount']||($p['TIPUS_MOVIMENT']??null)!=='CHARGE'
            ||($p['METODE']??null)!=='TRANSFERENCIA'||($p['ESTAT']??null)!=='CONFIRMED'||($p['SOURCE_CHANNEL']??null)!=='INTRANET'
            ||(string)($p['IDPAG']??null)!==(string)$scope['idpag']||($p['BANK_NAME']??null)!==$audit['bank']
            ||substr((string)($p['DATA_MOVIMENT']??''),0,10)!==$audit['date']
            ||hash('sha256',(string)($p['REFERENCIA_BANCARIA']??''))!==$audit['reference_sha256'])
            throw SifException::conflict('Shared committed payment identity differs');
        $a=self::rows($db,'SELECT p.UUID_FACTURA,p.IMPORT_ASSIGNAT,p.TIPUS_ASSIGNACIO,f.NUM_VISIBLE,f.ESTAT_COBRAMENT
            FROM payment_allocation p JOIN factura f ON f.UUID_FACTURA=p.UUID_FACTURA WHERE p.UUID_PAYMENT=? ORDER BY p.UUID_FACTURA'.$suffix,[$uuid],50);
        $actual=[];$documents=[];
        foreach($a as $row){
            if($row['TIPUS_ASSIGNACIO']!=='INVOICE_PAYMENT'||isset($actual[$row['UUID_FACTURA']]))
                throw SifException::conflict('Shared allocation not exact');
            $actual[$row['UUID_FACTURA']]=ManualLinkedSettlementPolicy::cents($row['IMPORT_ASSIGNAT']);
            $documents[]=['uuid_factura'=>$row['UUID_FACTURA'],'num_visible'=>$row['NUM_VISIBLE'],'payment_status'=>$row['ESTAT_COBRAMENT'],'amount'=>$row['IMPORT_ASSIGNAT']];
        }
        $expected=[];foreach($audit['allocations'] as $row)$expected[$row['uuid_factura']]=ManualLinkedSettlementPolicy::cents($row['amount']);
        ksort($expected);ksort($actual);
        $lots=self::rows($db,'SELECT m.UUID_FACTURA,m.UUID_OPERATION,m.ID_INSC_DESTI,m.ID_FACTURA_LINIA,m.IMPORT,m.MOVEMENT_TYPE,
            o.PAYER_TYPE,o.PAYER_REF,o.SOURCE_TYPE,o.FUND_OWNER_TYPE,o.FUND_OWNER_REF,o.OWNERSHIP_BASIS
            FROM enrollment_fund_movement m LEFT JOIN shared_receipt_fund_ownership o ON o.UUID_MOVEMENT=m.UUID_MOVEMENT AND o.UUID_PAYMENT=m.UUID_PAYMENT
            WHERE m.UUID_PAYMENT=?'.$suffix,[$uuid],100);
        $fund=[];$seen=[];
        foreach($lots as $row){
            $line=(int)$row['ID_FACTURA_LINIA'];
            if($line<=0||isset($seen[$line])||$row['MOVEMENT_TYPE']!=='EXTERNAL_ALLOCATION'
                ||$row['UUID_OPERATION']!==$audit['uuid_operation']||!in_array((int)$row['ID_INSC_DESTI'],$scope['member_ids'],true)
                ||$row['SOURCE_TYPE']!==$scope['kind']||$row['PAYER_TYPE']!==$audit['payer']['type']||$row['PAYER_REF']!==$audit['payer']['ref']
                ||$row['FUND_OWNER_TYPE']!==$row['PAYER_TYPE']||$row['FUND_OWNER_REF']!==$row['PAYER_REF']||$row['OWNERSHIP_BASIS']!=='DIRECT')
                throw SifException::conflict('Shared original fund ownership differs');
            $seen[$line]=true;$f=$row['UUID_FACTURA'];$fund[$f]=($fund[$f]??0)+ManualLinkedSettlementPolicy::cents($row['IMPORT']);
        }
        ksort($fund);
        if($expected===[]||$actual!==$expected||$fund!==$expected||array_sum($actual)!==ManualLinkedSettlementPolicy::cents($audit['amount']))
            throw SifException::conflict('Shared invoice and fund allocations do not reconcile');
        return $documents;
    }

    public function status(PDO $db,array $config,array $actor,string $id):array
    {
        self::authorize($db,$config,$actor,false);
        if(!self::uuid4($id))throw SifException::validation('Invalid shared command');
        $unknown=['command_id'=>$id,'status'=>'OUTCOME_UNCERTAIN','can_repeat'=>false];
        $events=self::rows($db,'SELECT UUID_EVENT,RESULT,IS_TERMINAL,UUID_PAYMENT,CHANGESET_JSON FROM payment_action_event
            WHERE PAYMENT_IDEMPOTENCY_KEY=? AND BINARY ACTOR_ID=BINARY ? AND REASON_CODE=? ORDER BY ID', [self::PREFIX.$id,$actor['actor_id'],self::REASON],100);
        if(count($events)!==2||$events[0]['RESULT']!=='REQUESTED'||(string)$events[0]['IS_TERMINAL']!=='0'
            ||$events[1]['RESULT']!=='SUCCEEDED'||(string)$events[1]['IS_TERMINAL']!=='1'||!self::uuid($events[1]['UUID_PAYMENT']))return $unknown;
        try{
            $trace=json_decode($events[1]['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
            $audit=$trace['manual_shared_workspace']??null;
            if(($trace['_uc086']['request_event_uuid']??null)!==$events[0]['UUID_EVENT']||($audit['command_id']??null)!==$id)return $unknown;
            $documents=$this->verifyReceipt($db,$events[1]['UUID_PAYMENT'],$audit,false);
        }catch(\Throwable){return $unknown;}
        foreach($documents as &$doc){
            try{
                $pdf=self::rows($db,"SELECT ID,UUID_FACTURA,TIPUS,ESTAT FROM factura_documents WHERE UUID_FACTURA=? AND TIPUS='PDF' ORDER BY ID DESC LIMIT 1",[$doc['uuid_factura']],1);
                $doc+=ManualLinkedInvoiceResultReadModel::document($pdf[0]??null,$doc['uuid_factura']);
            }catch(\Throwable){$doc+=['document_status'=>'PENDING_OR_REVIEW','pdf_document_id'=>null];}
        }
        unset($doc);
        return ['command_id'=>$id,'status'=>'COLLECTION_COMMITTED' ,'can_repeat'=>false,'uuid_payment'=>$events[1]['UUID_PAYMENT'],
            'invoices'=>$documents,'amount'=>$audit['amount'],'new_invoice'=>false,
            'web_projection_status'=>$this->projectionStatus($db,$actor,$id,$events[1]['UUID_PAYMENT']),
            'postcommit_recovery_available'=>(ManualLinkedRuntime::writeEnabled('RECOVERY',$config)||self::enabled($config))&&getenv('SIF_MANUAL_SHARED_WORKSPACE_PROJECTION_ENABLED')==='1',
            'notification_status'=>'PENDING_OR_REVIEW'];
    }

    /** Recover only the already committed receipt; never re-dispatch money. */
    public function recoverProjection(PDO $db,PDO $web,array $config,array $actor,string $id):array
    {
        self::authorize($db,$config,$actor,true);
        if(getenv('SIF_MANUAL_SHARED_WORKSPACE_PROJECTION_ENABLED')!=='1')
            throw SifException::unavailable('Manual shared projection recovery disabled');
        $status=$this->status($db,$config,$actor,$id);
        if($status['status']!=='COLLECTION_COMMITTED')throw SifException::conflict('Original shared receipt outcome uncertain');
        if($status['web_projection_status']==='PROJECTED')return $status;
        $event=self::rows($db,"SELECT CHANGESET_JSON FROM payment_action_event WHERE PAYMENT_IDEMPOTENCY_KEY=?
            AND BINARY ACTOR_ID=BINARY ? AND REASON_CODE=? AND RESULT='SUCCEEDED' AND IS_TERMINAL=1", [self::PREFIX.$id,$actor['actor_id'],self::REASON],1);
        if(count($event)!==1)throw SifException::conflict('Original shared terminal missing');
        $a=json_decode($event[0]['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR)['manual_shared_workspace'];
        $receipt=['uuid_payment'=>$status['uuid_payment'],'uuid_operation'=>$a['uuid_operation'],
            'source_type'=>$a['scope']['kind'],'idpag'=>$a['scope']['idpag'],'movement_date'=>$a['date'],
            'reference_sha256'=>$a['reference_sha256'],'amount'=>$a['amount']];
        $result=(new SharedReceiptLegacyProjectionService())->syncManual($db,$web,$receipt);
        if(($result['ok']??null)!==true)throw SifException::conflict('Shared projection was not confirmed');
        // Absolute WEB sync is idempotent. Persist a separate verified ACK
        // only after it commits; a lost ACK can run the same projection again.
        (new \Prisma\Sif\Repository\SifAuditEventRepository())->append($db,[
            'request_id'=>$id,'correlation_id'=>$id,'action'=>'PROJECT','result'=>'SUCCEEDED',
            'resource_type'=>'MANUAL_SHARED_WORKSPACE_PROJECTION','resource_id'=>$id,'source_environment'=>ManualLinkedRuntime::auditEnvironment(),
            'source_channel'=>'INTRANET','actor_type'=>'HUMAN','actor_id'=>$actor['actor_id'],
            'actor_role'=>$actor['effective_role']??$actor['roles'][0],'reason_code'=>'MANUAL_SHARED_WEB_PROJECTED',
            'after_hash'=>hash('sha256',$status['uuid_payment']),'changeset'=>['uuid_payment'=>$status['uuid_payment']]]);
        return $this->status($db,$config,$actor,$id);
    }

    private function projectionStatus(PDO $db,array $actor,string $id,string $payment):string
    {
        try{
            $rows=self::rows($db,"SELECT RESOURCE_ID FROM sif_audit_event WHERE RESOURCE_TYPE='MANUAL_SHARED_WORKSPACE_PROJECTION'
                AND RESOURCE_ID=? AND BINARY ACTOR_ID=BINARY ? AND ACTION='PROJECT' AND RESULT='SUCCEEDED'
                AND REASON_CODE='MANUAL_SHARED_WEB_PROJECTED' AND AFTER_HASH=? LIMIT 1",
                [$id,$actor['actor_id'],hash('sha256',$payment)],1);
            return $rows!==[]?'PROJECTED':'PENDING';
        }catch(\Throwable){return 'PENDING';}
    }

    public function recent(PDO $db,array $config,array $actor):array
    {
        self::authorize($db,$config,$actor,false);
        $rows=self::rows($db,"SELECT PAYMENT_IDEMPOTENCY_KEY,MAX(ID) AS LAST_ID FROM payment_action_event
            WHERE BINARY ACTOR_ID=BINARY ? AND REASON_CODE=? AND PAYMENT_IDEMPOTENCY_KEY LIKE 'INTRANET|SHARED|COMMAND:%'
            GROUP BY PAYMENT_IDEMPOTENCY_KEY ORDER BY LAST_ID DESC LIMIT 20",[$actor['actor_id'],self::REASON],20);
        $out=[];foreach($rows as $r){$id=substr($r['PAYMENT_IDEMPOTENCY_KEY'],strlen(self::PREFIX));if(self::uuid4($id))$out[]=$this->status($db,$config,$actor,$id);}
        return $out;
    }

    private static function uuid(mixed $v):bool
    {return is_string($v)&&preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D',$v)===1;}
    private static function uuid4(mixed $v):bool
    {return self::uuid($v)&&preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',$v)===1;}
    private static function rows(PDO $db,string $sql,array $args,int $limit):array
    {
        $q=$db->prepare($sql);
        if(!$q||!$q->execute($args))throw SifException::unavailable('Shared workspace evidence unavailable');
        try{$rows=$q->fetchAll(PDO::FETCH_ASSOC);if(count($rows)>$limit||$q->errorCode()!=='00000')throw SifException::conflict('Shared workspace evidence incomplete');return $rows;}
        finally{$q->closeCursor();}
    }
}
