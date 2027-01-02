<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\ManualLinkedSettlementReader;
use Prisma\Sif\Repository\InvoiceBeforePaymentFiscalConfirmationRepository;

/** UC004 individual course in the manual workspace. No payment block,
 * receipt, bank reference, or simulated service date is ever generated. */
final class ManualWorkspaceUc004Command
{
    // Legacy compile-time release remains OFF; explicit environment admission is in ManualLinkedRuntime.
    public const TERMINAL_RELEASED = false;

    public static function enabled(array $config):bool
    {
        return ((self::TERMINAL_RELEASED&&($config['env']??null)==='development'&&getenv('SIF_ENV')==='development')||ManualLinkedRuntime::writeEnabled('UC004',$config))
            &&SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled()
            &&getenv('SIF_MANUAL_UC004_WORKSPACE_WRITE_ENABLED')==='1';
    }

    private static function authorize(PDO $sif,array $config,array $actor):array
    {
        ManualLinkedCollectionCommand::authorize($sif,$config,$actor,false,true);
        return (new InternalInvoiceBeforePaymentScopeResolver((array)($config['invoice_before_payment']['write_roles']??[])))->resolve($actor);
    }

    public static function scope(array $observation): array
    {
        $scope=$observation['scope']??[];
        $plan=$observation['plan']??[];
        if (($observation['coverage_state']??null)!=='RECONCILED_OBSERVATION'
            ||($scope['kind']??null)!=='CURS'||count($scope['member_ids']??[])!==1
            ||($scope['paid']??null)!=='0.00'||($plan['owner']??null)!=='UC004'
            ||($plan['mode']??null)!=='NONE'||($plan['action']??null)!=='PREINVOICE_CANDIDATE'
            ||($plan['new_invoice_amount']??null)!==($scope['net']??null)
            ||($plan['receipt']??null)!==null||($plan['invoice_allocations']??null)!==[])
            throw SifException::conflict('UC004 requires one unpaid, unbilled course');
        return $scope;
    }

    /** Server preparation shared by preview and eventual confirmation.
     * The old school/multi-enrollment assembler remains untouched. */
    public static function buildInput(array $scope,array $contract,array $billing,array $choice,string $actor):array
    {
        $context=$contract['context']; $price=$contract['price'];
        $i=$context['inscription']; $course=$context['course'];
        $net=$scope['net']; $id=$scope['member_ids'][0]; $idpag=$scope['idpag'];
        $gross=$price['gross']; $discount=$price['discount'];
        $name=trim((string)($course['NOM_CURS']??''));
        if($name===''||strlen($name)>160||preg_match('/[\x00-\x1f\x7f]/',$name)
            ||(string)($i['ID']??'')!==(string)$id||(string)($i['IDPAG']??'')!==(string)$idpag
            ||ManualLinkedSettlementPolicy::cents($gross)-ManualLinkedSettlementPolicy::cents($discount)
                !==ManualLinkedSettlementPolicy::cents($net))
            throw SifException::conflict('UC004 original course and price do not reconcile');
        $concept='Curs '.$name;
        $detail=ManualWorkspaceInvoiceMail::withCoursePeriod("Operació exempta d'IVA segons l'article 20.Uno.9 de la Llei 37/1992.",$course['DATAI']??null,$course['DATAF']??null);
        $tax=['iva_regim'=>'EXEMPT','iva_pct'=>'0.00','iva_import'=>'0.00','exemption_reason'=>'E1'];
        $input=[
            'idempotency_key'=>'INTRANET|FACTURA_ABANS_COBRAR|WORKSPACE:'.$id.':'.$idpag,
            'series'=>'A','type'=>'F1','source_channel'=>'INTRANET','created_by'=>$actor,
            'year'=>(int)(new \DateTimeImmutable('now',new \DateTimeZone('Europe/Madrid')))->format('Y'),
            'billing'=>$billing,'totals'=>['import_base'=>$gross,'discount'=>$discount,
                'taxable_base'=>$net,'total'=>$net]+$tax,
            'lines'=>[['concept'=>$concept,'detail'=>$detail,'quantity'=>'1.00',
                'unit_price'=>$gross,'base'=>$gross,'import_base'=>$gross,'discount_amount'=>$discount,
                'taxable_base'=>$net,'total'=>$net,'source_type'=>'INSCRIPCIO','source_id'=>$id]+$tax],
            'relations'=>[['source_type'=>'INSCRIPCIO','source_id'=>$id,'idpag'=>$idpag,
                'relation_type'=>'ORIGIN','visible_alumne'=>1]],
            'uc004_context'=>[
                'workspace_schema'=>'UC004_MANUAL_CURS_V1',
                'billing_entity_id'=>$choice['billing_entity_id']??null,
                'billing_mode'=>$choice['billing_mode'],
                'billing_country_source'=>'OPERATOR_DECLARED','billing_province_source'=>'OPERATOR_DECLARED',
                'inscription_ids'=>[$id],'course_code'=>(string)$i['CURS'],'course_year'=>(int)$i['ANY'],
                'course_month'=>(string)$i['MES'],'course_title'=>$name,
                'legacy_concept1'=>$concept,'legacy_concept2'=>null,
                'pricing_source'=>$price['source'],'commercial_source_sha256'=>$contract['source_sha256'],
            ],
        ];
        return (new InvoiceDiscountLineSplitter())->split($input,$price['components']?:null);
    }

    private function prepare(PDO $sif,PDO $web,PDO $intra,array $config,array $actor,int $anchor,array $billing):array
    {
        $actor=self::authorize($sif,$config,$actor);
        if($intra->query('SELECT DATABASE()')->fetchColumn()!==TransitionalBusinessRuntime::schema('intranet'))
            throw SifException::unavailable('UC004 requires DEV recipient source');
        $reader=new ManualLinkedSettlementReader();
        $observe=fn()=>($sif->inTransaction()?$reader->readLockedCourse($web,$sif,$anchor,['mode'=>'NONE']):$reader->read($web,$sif,$anchor,['mode'=>'NONE']));
        $obs=$observe();
        $scope=self::scope($obs);
        $stage=TransitionalCourseChangeInvoiceDraft::find($web,$anchor);
        $contract=self::commercialContract($sif,$web,$scope,$stage);
        $choice=ManualWorkspaceUc023Command::billingRequest($billing);
        $recipient=Uc023FiscalApprovalProposal::resolveBilling($intra,$contract['context']['inscription'],$choice,true);
        $source=null;
        if ($stage!==null) {
            $source=self::courseChangeSource($sif,$stage);
            $input=TransitionalCourseChangeInvoiceDraft::compose($scope,$contract,$recipient,$choice,$actor['actor_id'],
                $stage,$source,self::courseChangeFeeClassification($config));
        } else $input=self::buildInput($scope,$contract,$recipient,$choice,$actor['actor_id']);
        $payload=(new InvoiceBeforePaymentPayloadBuilder())->build($input);
        $fingerprint=(new PayloadIdempotencyValidator())->calculateHash($payload);
        $prepared=['input'=>$input,'payload'=>$payload,'fingerprint'=>$fingerprint];
        $confirmation=InvoiceBeforePaymentFiscalConfirmation::fromPreview($prepared,$fingerprint,$actor['actor_id'],
            ['actor_role'=>$actor['invoice_before_payment_write_role'],'request_id'=>$actor['request_id']??null]);
        // Validate the same complete payload the canonical issuer will consume.
        (new InvoicePayloadValidator())->validate($payload);
        if($observe()!==$obs
            ||self::commercialContract($sif,$web,$scope,$stage)['source_sha256']!==$contract['source_sha256']
            ||TransitionalCourseChangeInvoiceDraft::find($web,$anchor)!==$stage
            ||($stage!==null&&self::courseChangeSource($sif,$stage)!==$source))
            throw SifException::conflict('UC004 original purchase changed during preview');
        return [$scope,$prepared,$confirmation,$stage,$source];
    }

    private static function commercialContract(PDO $sif,PDO $web,array $scope,?array $stage):array
    {
        return $stage===null?Uc023ManualCommercialSnapshotProducer::observeUnpaidContract($sif,$web,$scope):
            Uc023ManualCommercialSnapshotProducer::observeCourseChangeUnpaidContract($sif,$web,$scope,$stage);
    }

    /** The fiscal configuration is server-owned; no browser field can
     * classify management fees. A missing approved policy stays REVIEW. */
    private static function courseChangeFeeClassification(array $config):?array
    {
        $p=$config['course_change']['management_fee_fiscal_classification']??null;
        // A deployment may supply the already approved structured fiscal
        // policy privately. This is not a switch, and an absent value does
        // not classify a fee as exempt.
        if ($p===null) {
            $raw=getenv('SIF_UC071_MANAGEMENT_FEE_FISCAL_CLASSIFICATION');
            if (is_string($raw)&&$raw!=='') {
                if (strlen($raw)>2048) throw SifException::conflict('UC071 invalid fiscal classification');
                $p=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
                if (!is_array($p)) throw SifException::conflict('UC071 invalid fiscal classification');
            }
        }
        if ($p!==null&&!is_array($p)) throw SifException::conflict('UC071 invalid fiscal classification');
        return $p;
    }

    private static function courseChangeSource(PDO $sif,array $stage):array
    {
        $own=!$sif->inTransaction();
        if ($own&&!$sif->beginTransaction()) throw SifException::unavailable('UC071 fiscal observation unavailable');
        try {return TransitionalCourseChangeFiscalResolution::sourceForDraftLocked($sif,$stage);}
        finally {
            if ($own&&(!$sif->inTransaction()||!$sif->rollBack()))
                throw SifException::unavailable('UC071 fiscal observation cleanup uncertain');
        }
    }

    private static function assertCourseChangeReady(?array $stage,?array $source):void
    {
        if ($stage!==null&&($source['rectification_ready']??null)!==true)
            throw SifException::conflict('UC071 original fiscal rectification must be completed first');
    }

    public function preview(PDO $sif,PDO $web,PDO $intra,array $config,array $actor,int $anchor,array $billing):array
    {
        [$scope,$prepared,,$stage,$source]=$this->prepare($sif,$web,$intra,$config,$actor,$anchor,$billing);
        $p=$prepared['payload'];$cmd=(new \Prisma\Sif\Domain\UuidGenerator())->generate();
        $ready=$stage===null||($source['rectification_ready']??null)===true;
        return ['ok'=>true,'status'=>'UC004_FISCAL_PREVIEW','simulation'=>true,'creates_invoice'=>false,
            'creates_payment'=>false,'execution_available'=>self::enabled($config)&&$ready,'scope'=>$scope,'billing'=>$p['billing'],
            'product'=>['concept'=>$p['lines'][0]['concept']], 'lines'=>$p['lines'],
            'total'=>$p['totals']['total'],'totals'=>$p['totals'],'fingerprint'=>$prepared['fingerprint'],'command_id'=>$cmd,
            'candidate'=>['action'=>'CONFIRM_WORKSPACE_UC004','command_id'=>$cmd,'anchor'=>$anchor,'billing'=>$billing,'fingerprint'=>$prepared['fingerprint']]]
            +($stage===null?[]:['course_change_fiscal_status'=>$ready?'READY_FOR_FISCAL_CONFIRMATION':'AWAITING_RECTIFICATION']);
    }

    /** Terminal consumer behind signed, operation-specific admission.
     * MySQL/HTTP acceptance remains required before release.
     * All actual invoice, sequence, coverage and PDF writes belong to UC004. */
    public function confirm(PDO $sif,PDO $web,PDO $intra,array $config,array $actor,int $anchor,array $billing,
        string $expectedFingerprint,bool $confirmed,InvoiceBeforePaymentService $issuer,string $commandId,array $delivery):array
    {
        $result=ManualLinkedRuntime::fenceEnabled()?CourseCancellationIngressFence::withAnchor($sif,$web,$anchor,
            fn()=>$this->confirmUnderLease($sif,$web,$intra,$config,$actor,$anchor,$billing,$expectedFingerprint,$confirmed,$issuer,$commandId,$delivery),true):
            $this->confirmUnderLease($sif,$web,$intra,$config,$actor,$anchor,$billing,$expectedFingerprint,$confirmed,$issuer,$commandId,$delivery);
        // Original commercial lease is released. The link owner obtains its
        // own locks; an invitation failure never rolls back the issued F1.
        if(InvoicePaymentLinkRuntime::enabled()&&self::uuid($result['uuid_factura']??null)){
            try{$result['invoice_payment_link']=(new InvoicePaymentLinkService())->publishAfterIssue($sif,$web,$result['uuid_factura'],$actor['actor_id']);}
            catch(\Throwable){$result['invoice_payment_link']=['state'=>'REVIEW_REQUIRED'];}
        }
        return $result;
    }
    private function confirmUnderLease(PDO $sif,PDO $web,PDO $intra,array $config,array $actor,int $anchor,array $billing,
        string $expectedFingerprint,bool $confirmed,InvoiceBeforePaymentService $issuer,string $commandId,array $delivery):array
    {
        if(!self::enabled($config))
            throw SifException::unavailable('UC004 workspace terminal disabled');
        if(!$confirmed||!self::uuid($commandId)||!preg_match('/^[a-f0-9]{64}$/D',$expectedFingerprint))
            throw SifException::validation('UC069 explicit fiscal acceptance required');
        $actor=self::authorize($sif,$config,$actor);
        $actor['request_id']=$commandId;
        $stage=TransitionalCourseChangeInvoiceDraft::find($web,$anchor);
        if ($stage!==null) return TransitionalCourseChangeInvoiceDraft::withOwnerLocks($sif,$web,$stage,
            fn(callable $assertStage):array=>$this->confirmScoped($sif,$web,$intra,$config,$actor,$anchor,$billing,
                $expectedFingerprint,$issuer,$commandId,$delivery,$stage,$assertStage));
        return $this->confirmScoped($sif,$web,$intra,$config,$actor,$anchor,$billing,
            $expectedFingerprint,$issuer,$commandId,$delivery,null,null);
    }

    private function confirmScoped(PDO $sif,PDO $web,PDO $intra,array $config,array $actor,int $anchor,array $billing,
        string $expectedFingerprint,InvoiceBeforePaymentService $issuer,string $commandId,array $delivery,
        ?array $originalStage,?callable $assertStage):array
    {
        if ($assertStage!==null) $assertStage();
        // Check before dispatch; a still missing rectifier cannot consume the
        // new-invoice journal or require a blind fiscal retry.
        if ($originalStage!==null) {
            [$scope,$prepared,$confirmation,$stage,$source]=$this->prepare($sif,$web,$intra,$config,$actor,$anchor,$billing);
            self::assertCourseChangeReady($stage,$source);
            if ($stage!==$originalStage||!hash_equals($prepared['fingerprint'],$expectedFingerprint))
                throw SifException::conflict('UC004 preview changed');
        }
        $this->reserve($sif,$web,$intra,$config,$actor,$anchor,$billing,$expectedFingerprint,$commandId,$delivery);
        [$scope,$prepared,$confirmation,$stage,$source]=$this->prepare($sif,$web,$intra,$config,$actor,$anchor,$billing);
        self::assertCourseChangeReady($stage,$source);
        if($stage!==$originalStage||!hash_equals($prepared['fingerprint'],$expectedFingerprint))
            throw SifException::conflict('UC004 preview changed');
        $input=$prepared['input'];
        $input['actor_type']='HUMAN';$input['actor_role']=$confirmation['actor_role'];$input['request_id']=$confirmation['request_id'];
        $result=$issuer->issueBeforePayment($input,static function(PDO $db,array $invoice) use($sif,$web,$intra,$scope,$billing,$prepared,$confirmation,$actor,$commandId,$delivery,
            $stage,$source,$assertStage,$config,$anchor):void {
            if($db!==$sif||!$db->inTransaction())throw SifException::conflict('UC004 requires owned SIF transaction');
            (new TransitionalEnrollmentPaymentProjection())->assertNoPending($db,[$scope['member_ids'][0]]);
            $journal=self::dispatch($db,$actor,$commandId,true);
            if($journal===null||$journal['AFTER_HASH']!==$prepared['fingerprint'])
                throw SifException::conflict('UC004 original dispatch missing before commit');
            $j=json_decode($journal['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
            $verified=ManualWorkspaceInvoiceMail::confirmSelection(['billing'=>$prepared['payload']['billing'],
                'lines'=>$prepared['payload']['lines'],'total'=>$prepared['payload']['totals']['total']],$delivery,'Factura','before');
            if(!ManualWorkspaceInvoiceMail::sameSelection($j['delivery']??null,$verified))throw SifException::conflict('UC004 mail preference changed');
            $contract=self::commercialContract($db,$web,$scope,$stage);
            $fresh=Uc023FiscalApprovalProposal::resolveBilling($intra,$contract['context']['inscription'],
                ManualWorkspaceUc023Command::billingRequest($billing),true);
            if($contract['source_sha256']!==$prepared['input']['uc004_context']['commercial_source_sha256']
                ||$fresh!==$prepared['input']['billing'])
                throw SifException::conflict('UC004 purchase or receiver changed before commit');
            if (TransitionalCourseChangeInvoiceDraft::find($web,$anchor)!==$stage)
                throw SifException::conflict('UC071 staged obligation changed before fiscal commit');
            if ($stage!==null) {
                if ($assertStage===null) throw SifException::conflict('UC071 fiscal owner locks unavailable');
                $assertStage();
                $currentSource=TransitionalCourseChangeFiscalResolution::sourceForDraftLocked($db,$stage);
                self::assertCourseChangeReady($stage,$currentSource);
                if ($currentSource!==$source) throw SifException::conflict('UC071 original fiscal evidence changed');
                $draft=TransitionalCourseChangeInvoiceDraft::compose($scope,$contract,$fresh,
                    ManualWorkspaceUc023Command::billingRequest($billing),$actor['actor_id'],$stage,$currentSource,
                    self::courseChangeFeeClassification($config));
                $currentPayload=(new InvoiceBeforePaymentPayloadBuilder())->build($draft);
                if (!hash_equals($prepared['fingerprint'],(new PayloadIdempotencyValidator())->calculateHash($currentPayload)))
                    throw SifException::conflict('UC071 fiscal draft changed before commit');
            }
            (new InvoiceBeforePaymentFiscalConfirmationRepository())->record($db,$confirmation,$invoice);
        });
        ManualWorkspaceInvoiceMail::continueCommitted($sif,$config,$actor,'UC004',$commandId,$result['uuid_factura']);
        return $result+['payment_registered'=>false,'command_id'=>$commandId];
    }
    /** Reserve original intent before the canonical terminal is called. No
     * second command may replace an uncertain ACK for this enrollment. */
    private function reserve(PDO $db,PDO $web,PDO $intra,array $config,array $actor,int $anchor,array $billing,string $hash,string $cmd,array $delivery):void
    {
        if($db->inTransaction()||$db->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED')===false||!$db->beginTransaction())
            throw SifException::unavailable('UC004 dispatch unavailable');
        $committing=false;
        try{
            (new \Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository())->lockInscription($db,$anchor);
            SensitiveDiscountPaymentFence::assertOpen($db,$anchor);
            (new TransitionalEnrollmentPaymentProjection())->assertNoPending($db,[$anchor]);
            [$scope,$prepared,,$stage,$source]=$this->prepare($db,$web,$intra,$config,$actor,$anchor,$billing);
            self::assertCourseChangeReady($stage,$source);
            if(!hash_equals($prepared['fingerprint'],$hash))throw SifException::conflict('UC004 preview changed');
            $delivery=ManualWorkspaceInvoiceMail::confirmSelection(['billing'=>$prepared['payload']['billing'],
                'lines'=>$prepared['payload']['lines'],'total'=>$prepared['payload']['totals']['total']],$delivery,'Factura','before');
            $prior=self::rows($db,"SELECT RESOURCE_ID FROM sif_audit_event
                WHERE RESOURCE_TYPE='UC004_WORKSPACE_COMMAND' AND ACTION='DISPATCH' AND RESULT='REQUESTED'
                AND (RESOURCE_ID=? OR JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.inscription_id'))=?) LIMIT 2 FOR UPDATE",[$cmd,(string)$anchor]);
            if($prior!==[])throw SifException::conflict('UC004 original command already reserved; recover it');
            (new \Prisma\Sif\Repository\SifAuditEventRepository())->append($db,[
                'request_id'=>$cmd,'correlation_id'=>$cmd,'action'=>'DISPATCH','result'=>'REQUESTED',
                'resource_type'=>'UC004_WORKSPACE_COMMAND','resource_id'=>$cmd,'source_environment'=>TransitionalBusinessRuntime::auditEnvironment(),
                'source_channel'=>'INTRANET','actor_type'=>'HUMAN','actor_id'=>$actor['actor_id'],
                'actor_role'=>$actor['invoice_before_payment_write_role'],'reason_code'=>'UC004_WORKSPACE_DISPATCH','after_hash'=>$hash,
                'changeset'=>['inscription_id'=>$anchor,'idpag'=>$scope['idpag'],'amount'=>$scope['net'],
                    'idempotency_key'=>$prepared['input']['idempotency_key'],'delivery'=>$delivery]]);
            $committing=true;
            if(!$db->commit())throw SifException::unavailable('UC004 dispatch ACK uncertain');
        }catch(\Throwable $e){
            try{if($db->inTransaction())$db->rollBack();}catch(\Throwable){throw SifException::unavailable('UC004 dispatch outcome uncertain');}
            if($committing)throw SifException::unavailable('UC004 dispatch outcome uncertain');
            throw $e;
        }
    }

    /** Recover the exact actor-bound invoice even after subsequent collections.
     * This is a read path, not a second issuer or a prepare retry. */
    public function status(PDO $db,array $config,array $actor,string $cmd):array
    {
        self::authorize($db,$config,$actor);
        if(!self::uuid($cmd))throw SifException::validation('Invalid UC004 command');
        $base=['ok'=>true,'status'=>'UC004_OUTCOME_UNCERTAIN','command_id'=>$cmd,'can_repeat'=>false,'payment_registered'=>false];
        $j=self::dispatch($db,$actor,$cmd);
        if($j===null)return $base;
        $base['preparation']='DISPATCH_RECORDED';
        $intent=json_decode($j['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
        $hash=$j['AFTER_HASH'];
        if(!is_int($intent['inscription_id']??null)||!is_int($intent['idpag']??null)||!is_string($intent['idempotency_key']??null)
            ||!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash))return $base;
        $rows=self::rows($db,"SELECT f.UUID_FACTURA,f.NUM_VISIBLE,f.TOTAL,f.ESTAT_FACTURA,f.TIPUS_FACTURA,f.ESTAT_COBRAMENT,
            h.BILLING_SNAPSHOT_JSON,h.SNAPSHOT_HASH
            FROM invoice_before_payment_coverage c JOIN factura f ON f.UUID_FACTURA=c.UUID_FACTURA
            JOIN billing_profile_history h ON h.SUBJECT_TYPE='FACTURA' AND h.SUBJECT_ID=f.UUID_FACTURA AND h.VERSION_NO=1
            JOIN sif_audit_event a ON a.RESOURCE_TYPE='FACTURA' AND a.RESOURCE_ID=f.UUID_FACTURA
                AND a.ACTION='CONFIRM_FISCAL_SNAPSHOT' AND a.RESULT='SUCCEEDED' AND a.REASON_CODE='UC069_FISCAL_CONFIRMED'
                AND a.AFTER_HASH=h.SNAPSHOT_HASH AND a.REQUEST_ID=? AND BINARY a.ACTOR_ID=BINARY ?
            WHERE c.SOURCE_TYPE='INSCRIPCIO' AND c.SOURCE_ID=? AND c.IDEMPOTENCY_KEY=? AND f.IDEMPOTENCY_KEY=c.IDEMPOTENCY_KEY
                AND EXISTS (SELECT 1 FROM factura_registres x WHERE x.UUID_FACTURA=f.UUID_FACTURA AND x.TIPUS_REGISTRE='ALTA')
                AND EXISTS (SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=f.UUID_FACTURA AND r.SOURCE_TYPE='INSCRIPCIO'
                    AND r.SOURCE_ID=c.SOURCE_ID AND r.IDPAG=? AND r.RELATION_TYPE='ORIGIN') LIMIT 2",
            [$cmd,$actor['actor_id'],(string)$intent['inscription_id'],$intent['idempotency_key'],$intent['idpag']]);
        if(count($rows)!==1)return $base;
        $row=$rows[0];$snapshot=json_decode($row['BILLING_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        if(!is_array($snapshot)||!hash_equals($hash,$row['SNAPSHOT_HASH'])
            ||!hash_equals($hash,(new PayloadIdempotencyValidator())->calculateHash($snapshot))
            ||($snapshot['uc004_invoice_before_payment']??null)!==1||isset($snapshot['payment'])
            ||($snapshot['uc004_context']['workspace_schema']??null)!=='UC004_MANUAL_CURS_V1'
            ||($snapshot['uc004_context']['inscription_ids']??null)!==[$intent['inscription_id']]
            ||($snapshot['idempotency_key']??null)!==$intent['idempotency_key']
            ||($row['TIPUS_FACTURA']??null)!=='F1'||($row['ESTAT_FACTURA']??null)!=='ISSUED'
            ||($row['TOTAL']??null)!==($intent['amount']??null)||!self::uuid($row['UUID_FACTURA']??null))return $base;
        $document=['document_status'=>'PENDING_OR_REVIEW','pdf_document_id'=>null];
        try{
            $docs=self::rows($db,"SELECT ID,UUID_FACTURA,TIPUS,ESTAT FROM factura_documents
                WHERE UUID_FACTURA=? AND TIPUS='PDF' ORDER BY ID DESC LIMIT 1",[$row['UUID_FACTURA']]);
            $document=ManualLinkedInvoiceResultReadModel::document($docs[0]??null,$row['UUID_FACTURA']);
        }catch(\Throwable){/* Document error does not invalidate committed fiscal evidence. */}
        return array_replace($base,['status'=>'UC004_COMMITTED','uuid_factura'=>$row['UUID_FACTURA'],
            'num_visible'=>$row['NUM_VISIBLE'],'amount'=>$row['TOTAL'],'payment_status'=>$row['ESTAT_COBRAMENT']],$document);

    }

    public function recent(PDO $db,array $config,array $actor):array
    {
        self::authorize($db,$config,$actor);
        $rows=self::rows($db,"SELECT RESOURCE_ID FROM sif_audit_event WHERE RESOURCE_TYPE='UC004_WORKSPACE_COMMAND'
            AND ACTION='DISPATCH' AND RESULT='REQUESTED' AND REASON_CODE='UC004_WORKSPACE_DISPATCH'
            AND SOURCE_ENVIRONMENT=? AND SOURCE_CHANNEL='INTRANET' AND BINARY ACTOR_ID=BINARY ?
            ORDER BY ID DESC LIMIT 20",[TransitionalBusinessRuntime::auditEnvironment(),$actor['actor_id']]);
        return array_map(fn($row)=>$this->status($db,$config,$actor,$row['RESOURCE_ID']),$rows);
    }

    private static function dispatch(PDO $db,array $actor,string $cmd,bool $locked=false):?array
    {
        $r=self::rows($db,"SELECT CHANGESET_JSON,AFTER_HASH FROM sif_audit_event WHERE RESOURCE_TYPE='UC004_WORKSPACE_COMMAND'
            AND RESOURCE_ID=? AND REQUEST_ID=? AND BINARY ACTOR_ID=BINARY ? AND ACTION='DISPATCH' AND RESULT='REQUESTED'
            AND REASON_CODE='UC004_WORKSPACE_DISPATCH' AND SOURCE_ENVIRONMENT=? AND SOURCE_CHANNEL='INTRANET'
            LIMIT 2".($locked?' FOR UPDATE':''),[$cmd,$cmd,$actor['actor_id'],TransitionalBusinessRuntime::auditEnvironment()]);
        return count($r)===1?$r[0]:null;
    }

    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        if(!$q||!$q->execute($args))throw SifException::unavailable('UC004 original outcome unavailable');
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function uuid(mixed $v):bool
    {
        return is_string($v)&&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$v)===1;
    }

}
