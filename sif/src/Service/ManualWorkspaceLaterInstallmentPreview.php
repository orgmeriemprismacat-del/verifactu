<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\ManualLinkedSettlementReader;
use Prisma\Sif\Repository\LegacyCourseSnapshotRepository;
use Prisma\Sif\Repository\Uc023FrozenFiscalApprovalRepository;

/** Read-only later fraction from the already issued, fully reconciled original
 * UC023 receipt. Unknown legacy/Redsys history is never assumed to be a
 * verified frozen contract. No first-fraction writer is called from here. */
final class ManualWorkspaceLaterInstallmentPreview
{
    public static function scope(array $observation,array $collection):array
    {
        $scope=$observation['scope']??[];$plan=$observation['plan']??[];
        if(($collection['mode']??null)!=='TRANSFER'||($observation['coverage_state']??null)!=='RECONCILED_OBSERVATION'
            ||($scope['kind']??null)!=='CURS'||count($scope['member_ids']??[])!==1
            ||ManualLinkedSettlementPolicy::cents($scope['paid']??null)<=0
            ||($plan['owner']??null)!=='UC023'||($plan['action']??null)!=='ISSUE_INVOICE_FOR_UNBILLED_RECEIPT'
            ||($plan['receipt']??null)!==null||($plan['invoice_allocations']??null)!==[]
            ||($plan['new_invoice_amount']??null)!==$collection['amount'])
            throw SifException::conflict('UC023 later receipt requires fully settled earlier F1s and uncovered amount');
        return $scope;
    }

    public function preview(PDO $sif,PDO $web,PDO $intra,array $config,array $actor,int $anchor,array $collection,array $choice):array
    {
        $uuid=(new UuidGenerator())->generate();
        $prepared=$this->prepare($sif,$web,$intra,$config,$actor,$anchor,$collection,$choice,$uuid);
        $command=(new UuidGenerator())->generate();
        return $prepared['preview']+['command_id'=>$command,'candidate'=>[
            'action'=>'CONFIRM_WORKSPACE_LATER_MANUAL','command_id'=>$command,'anchor'=>$anchor,
            'collection'=>$collection,'billing'=>$choice,'fingerprint'=>$prepared['fingerprint'],
            'fiscal_fingerprint'=>Uc023FrozenFiscalApprovalRepository::digest($prepared['fiscal']),
            'uuid_operation'=>$uuid]];
    }

    /** Internal server observation. For writes the same proposal is rebuilt
     * inside the caller-owned FLOW transaction; no JSON draft is trusted. */
    public function prepare(PDO $sif,PDO $web,PDO $intra,array $config,array $actor,int $anchor,array $collection,array $choice,string $uuid):array
    {
        ManualWorkspaceUc023Command::authorize($sif,$config,$actor,false);
        if($web->query('SELECT DATABASE()')->fetchColumn()!==ManualLinkedRuntime::schema('web')
            ||$intra->query('SELECT DATABASE()')->fetchColumn()!==ManualLinkedRuntime::schema('intranet'))
            throw SifException::unavailable('UC023 later fraction requires isolated DEV sources');
        $collection=ManualLinkedSettlementPolicy::request($collection);
        $reader=new ManualLinkedSettlementReader();
        $observe=fn()=>($sif->inTransaction()
            ?$reader->readLockedCourse($web,$sif,$anchor,$collection)
            :$reader->read($web,$sif,$anchor,$collection,true));
        $obs=$observe();
        $scope=self::scope($obs,$collection);$coverage=$obs['verified_coverage'];
        $original=self::originalContract($sif,$web,$intra,$scope,$coverage,$choice);
        $row=$original['row'];$frozen=$original['frozen'];$fiscal=$original['fiscal'];
        $webContext=$original['context'];$billing=$original['billing'];$coverage=$original['coverage'];
        $frozen['paid_before']=$scope['paid'];
        $proposal=Uc023LaterCommercialSnapshotProducer::build($row,$frozen,$coverage,$collection,
            $uuid);
        $pending=Uc023PendingTpvTransfer::observeLater($sif,$scope,$coverage,$proposal['operation'],$webContext);
        if($pending!==[]){
            $proposal['operation']=Uc023PendingTpvTransfer::independentOperation($proposal['operation'],$pending);
            $proposal['snapshot_sha256']=Uc023ManualCommercialSnapshotProducer::immutableDigest($proposal['operation']);
        }
        $proposal['pending_tpv_transfer_set']=$pending;
        $draft=$proposal['draft'];
        if($observe()!==$obs)
            throw SifException::conflict('UC023 later receipt scope changed during preview');
        $fiscal['uuid_operation']=$uuid;
        $fiscal['receipt_amount']=$collection['amount'];
        $fiscal['created_by']=$actor['actor_id'];
        Uc023FrozenFiscalApprovalRepository::validateFiscalPayload($fiscal);
        $fingerprint=Uc023FrozenFiscalApprovalRepository::digest([$scope,$collection,$choice,
            $proposal['snapshot_sha256'],$fiscal,$coverage,self::webIdentity($webContext)]);
        return ['observation'=>$obs,'coverage'=>$coverage,'proposal'=>$proposal,'fiscal'=>$fiscal,
            'context'=>$webContext,'fingerprint'=>$fingerprint,'preview'=>[
            'ok'=>true,'status'=>'UC023_LATER_FISCAL_PREVIEW','simulation'=>true,'creates_invoice'=>false,
            'creates_payment'=>false,'execution_available'=>ManualWorkspaceLaterInstallmentCommand::enabled($config)
                &&ManualBankHumanReviewActionGateway::accountReady($collection['bank']),
            'scope'=>$scope,'billing'=>$billing,'product'=>$fiscal['product'],'lines'=>ManualWorkspaceInvoiceMail::previewLines($draft['lines'],$fiscal['product']),
            'total'=>$draft['totals']['total'],'totals'=>ManualWorkspaceDraftPdf::courseTotals($draft,$fiscal['tax']??[])]];

    }

    /** Same frozen approval for later new or independently registered receipts. */
    public static function originalContract(PDO $sif,PDO $web,PDO $intra,array $scope,array $coverage,array $choice):array
    {
        // Original F1 must have a proven frozen UC023 contract. All
        // subsequent earlier F1s must match the SAME cumulative allocation
        // and be completely collected before another uncovered receipt.
        if($coverage===[])throw SifException::conflict('UC023 missing prior fiscal coverage');
        usort($coverage,static fn(array $a,array $b):int=>$a['issue_order']<=>$b['issue_order']);
        $id=$scope['member_ids'][0];$idpag=$scope['idpag'];$prior=$coverage[0];
        $row=self::one($sif,"SELECT o.*,c.UUID_FACTURA AS COVERAGE_INVOICE,c.COVERED_AMOUNT,c.BILLING_NIF_CIF
            FROM commercial_course_invoice_coverage c JOIN commercial_operation o ON o.UUID_OPERATION=c.UUID_OPERATION
            WHERE c.SOURCE_TYPE='CURS' AND c.SOURCE_ID=? AND c.UUID_FACTURA=? LIMIT 2",[(string)$id,$prior['uuid_factura']]);
        if($row['UUID_FACTURA']!==$prior['uuid_factura']||$row['COVERED_AMOUNT']!==$prior['covered_amount'])
            throw SifException::conflict('UC023 first invoice and commercial receipt differ');
        $allocation=self::one($sif,"SELECT UUID_PAYMENT,SUM(IMPORT_ASSIGNAT) AS IMPORT_ASSIGNAT FROM payment_allocation
            WHERE UUID_FACTURA=? AND TIPUS_ASSIGNACIO IN ('INVOICE_PAYMENT','INSTALLMENT_PAYMENT') GROUP BY UUID_PAYMENT LIMIT 2",[$prior['uuid_factura']]);
        if((!in_array($row['UUID_PAYMENT']??null,[null,''],true)&&$allocation['UUID_PAYMENT']!==$row['UUID_PAYMENT'])
            ||$allocation['IMPORT_ASSIGNAT']!==$prior['covered_amount'])
            throw SifException::conflict('UC023 original receipt does not own first F1');
        $originalPrice=json_decode($row['PRICE_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        if(!is_array($originalPrice))throw SifException::conflict('UC023 first commercial price is corrupt');
        if(array_key_exists('historical_payment_uuid',$originalPrice)||ManualWorkspaceHistoricalFiscalCommand::hasHistoricalCourseJournal($sif,$prior['uuid_factura'],$allocation['UUID_PAYMENT'])){
            $fiscal=ManualWorkspaceHistoricalFiscalCommand::firstCourseFiscal($sif,$row,$id,$idpag,
                $prior['uuid_factura'],$allocation['UUID_PAYMENT'],$prior['covered_amount'],$effective);
            $row=$effective;
        }else{
            $approval=self::one($sif,'SELECT * FROM uc023_fiscal_approval WHERE UUID_OPERATION=? LIMIT 2',[$row['UUID_OPERATION']]);
            $fiscal=json_decode($approval['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
            if(!is_array($fiscal)||$approval['STATUS']!=='APPROVED'
                ||!hash_equals($approval['SNAPSHOT_HASH'],Uc023FrozenFiscalApprovalRepository::digest($fiscal))
                ||$approval['RECEIPT_AMOUNT']!==$prior['covered_amount']
                ||($fiscal['billing']['nif']??null)!==$row['BILLING_NIF_CIF'])
                throw SifException::conflict('UC023 original fiscal approval missing or altered');
            Uc023FrozenFiscalApprovalRepository::validateFiscalPayload($fiscal);
            $approvalAudit=self::one($sif,"SELECT AFTER_HASH FROM sif_audit_event WHERE
                RESOURCE_TYPE='UC023_FISCAL_APPROVAL' AND RESOURCE_ID=? AND REQUEST_ID=? AND BINARY ACTOR_ID=BINARY ?
                AND ACTION='CONFIRM_UC023_FISCAL_RECEIVER' AND RESULT='SUCCEEDED'
                AND REASON_CODE='UC023_FISCAL_RECIPIENT_CONFIRMED' LIMIT 2",
                [$row['UUID_OPERATION'],$approval['REQUEST_ID'],$approval['ACTOR_ID']]);
            if($approvalAudit['AFTER_HASH']!==$approval['SNAPSHOT_HASH'])
                throw SifException::conflict('UC023 original fiscal acceptance is not evidenced');
            // UUID_PAYMENT on commercial_operation is not populated by every
            // canonical receipt writer. The exact allocation and terminal
            // evidence audit, not a nullable legacy projection, prove ownership.
            $terminal=self::one($sif,"SELECT CHANGESET_JSON FROM sif_audit_event
                WHERE RESOURCE_TYPE='PAYMENT' AND RESOURCE_ID=? AND ACTION='CREATE'
                AND RESULT='SUCCEEDED' AND REASON_CODE='UC023_FIRST_MANUAL_F1'
                AND BINARY ACTOR_ID=BINARY ? LIMIT 2",[$allocation['UUID_PAYMENT'],$approval['ACTOR_ID']]);
            $proof=json_decode($terminal['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
            if(($proof['uuid_factura']??null)!==$prior['uuid_factura']||($proof['uuid_operation']??null)!==$row['UUID_OPERATION']
                ||($proof['uuid_payment']??null)!==$allocation['UUID_PAYMENT']||($proof['amount']??null)!==$prior['covered_amount'])
                throw SifException::conflict('UC023 first receipt has no matching terminal evidence');
            $dispatch=self::one($sif,"SELECT CHANGESET_JSON FROM sif_audit_event WHERE
                RESOURCE_TYPE='UC023_WORKSPACE_COMMAND' AND RESOURCE_ID=? AND REQUEST_ID=? AND BINARY ACTOR_ID=BINARY ?
                AND ACTION='DISPATCH' AND RESULT='REQUESTED' AND REASON_CODE='UC023_WORKSPACE_DISPATCH'
                AND SOURCE_ENVIRONMENT='".ManualLinkedRuntime::auditEnvironment()."' AND SOURCE_CHANNEL='INTRANET' LIMIT 2",
                [$approval['REQUEST_ID'],$approval['REQUEST_ID'],$approval['ACTOR_ID']]);
            $journal=json_decode($dispatch['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
            if(($journal['uuid_operation']??null)!==$row['UUID_OPERATION']
                ||($journal['fiscal_fingerprint']??null)!==$approval['SNAPSHOT_HASH'])
                throw SifException::conflict('UC023 original dispatch differs from approval');
            if(($journal['historical_base_sha256']??null)!==null)
                $row=Uc023ManualCommercialSnapshotProducer::restoreHistorical($row,$journal);
            if(($journal['commercial_snapshot_sha256']??null)!==Uc023ManualCommercialSnapshotProducer::immutableDigest($row))
                throw SifException::conflict('UC023 frozen commercial snapshot does not match dispatch');
        }
        $p=json_decode($row['PRICE_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        $tax=json_decode($row['TAX_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        if(($p['schema']??null)!==Uc023ManualCommercialSnapshotProducer::SCHEMA||($p['fractional']??null)!==true
            ||($tax['schema']??null)!==Uc023ManualCommercialSnapshotProducer::TAX_POLICY)
            throw SifException::conflict('UC023 original fractional contract not proven');
        $frozen=Uc023FirstManualSettlementDispatcher::scopeFromFrozenOperation($row,$fiscal,$id,$idpag,$prior['covered_amount']);
        if($frozen['contract_total']!==$scope['net'])
            throw SifException::conflict('UC023 contract changed since first invoice');
        self::assertPriorSlices($sif,$id,$coverage,$frozen,$fiscal['product']);
        $webContext=(new LegacyCourseSnapshotRepository())->loadCourseContextByIdpag($web,$idpag);
        $i=$webContext['inscription'];
        if((string)$i['ID']!==(string)$id||(string)$i['FRACCIONAT']!=='1'
            ||(string)$i['CURS']!==$row['PRODUCT_CODE']
            ||'Curs '.trim((string)($webContext['course']['NOM_CURS']??''))!==$fiscal['product']['concept']
            ||(string)$i['ANY'].'/'.str_pad((string)$i['MES'],2,'0',STR_PAD_LEFT)!==$row['PRODUCT_EDITION'])
            throw SifException::conflict('UC023 current course edition or fractional authorization changed');
        $billing=Uc023FiscalApprovalProposal::resolveBilling($intra,$i,ManualWorkspaceUc023Command::billingRequest($choice),array_key_exists('email',$fiscal['billing']));
        if(Uc023FrozenFiscalApprovalRepository::digest($billing)!==Uc023FrozenFiscalApprovalRepository::digest($fiscal['billing']))
            throw SifException::conflict('UC023 fiscal receiver changed; review fiscal details before issuing');
        return ['row'=>$row,'frozen'=>$frozen,'fiscal'=>$fiscal,'context'=>$webContext,'billing'=>$billing,'coverage'=>$coverage];
    }

    /** Bind participant/edition and discount provenance as well as receiver
     * even if billing is an entity and the participant is not printed. */
    public static function webIdentity(array $context):string
    {
        $i=$context['inscription']??[];$identity=[];
        foreach(['ID','IDPAG','ANY','MES','CURS','DNI','NOM','COGNOMS','CORREU','DATA_INSC',
            'TIPUS_DESC','VALID_DESC','FRACCIONAT','A_PAGAR','PAGAMENT','INSC CURS','FACTURA_RELACIONADA'] as $key)
            $identity[$key]=$i[$key]??null;
        return Uc023FrozenFiscalApprovalRepository::digest([$identity,$context['course']??null,$context['discount']??null]);
    }

    /** Check every historical fiscal line and its coverage claim against the
     * first approved contract, not the current catalogue. No backfill. */
    private static function assertPriorSlices(PDO $db,int $id,array $coverage,array $frozen,array $product):void
    {
        $paid=0;$seen=[];
        foreach($coverage as $entry){
            $uuid=$entry['uuid_factura'];
            $amount=$entry['covered_amount'];
            if(isset($seen[$uuid])||$amount!==$entry['allocated_before'])
                throw SifException::conflict('UC023 earlier invoice is not fully collected');
            $seen[$uuid]=true;
            $claim=self::one($db,"SELECT c.COVERED_AMOUNT,c.BILLING_NIF_CIF,f.BILLING_NIF_CIF AS ACTUAL_NIF
                FROM commercial_course_invoice_coverage c JOIN factura f ON f.UUID_FACTURA=c.UUID_FACTURA
                WHERE c.SOURCE_TYPE='CURS' AND c.SOURCE_ID=? AND c.UUID_FACTURA=? LIMIT 2",[(string)$id,$uuid]);
            if($claim['COVERED_AMOUNT']!==$amount||$claim['BILLING_NIF_CIF']!==$frozen['billing_nif']
                ||$claim['ACTUAL_NIF']!==$frozen['billing_nif'])
                throw SifException::conflict('UC023 earlier coverage or fiscal receiver differs');
            $before=ManualLinkedSettlementPolicy::money($paid);
            $slice=(new CourseInstallmentDiscountAllocator())->allocate($frozen['contract_gross'],
                $frozen['contract_discount'],$frozen['contract_total'],$before,$amount);
            $expected=[['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>(string)$id,'TOTAL'=>$slice['import_base'],
                'DESC_IMPORT'=>'0.00','CONCEPTE'=>$product['concept'],'DESC_ORIGEN'=>'']];
            if($slice['discount_amount']!=='0.00'){
                $components=(new CourseInstallmentDiscountComponentsAllocator())->allocate(
                    $frozen['discount_components'],$frozen['contract_total'],$before,$amount,
                    $slice['discount_amount'],$frozen['contract_discount']);
                foreach($components as $component)$expected[]=[
                    'SOURCE_TYPE'=>'','SOURCE_ID'=>'','TOTAL'=>'-'.$component['amount'],'DESC_IMPORT'=>$component['amount'],
                    'CONCEPTE'=>$component['text'],'DESC_ORIGEN'=>$component['origin']];
            }
            $stmt=$db->prepare('SELECT SOURCE_TYPE,SOURCE_ID,TOTAL,DESC_IMPORT,CONCEPTE,DESC_ORIGEN
                FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ORDRE LIMIT 22');
            if(!$stmt||!$stmt->execute([$uuid]))throw SifException::unavailable('UC023 earlier invoice lines unavailable');
            $actual=$stmt->fetchAll(PDO::FETCH_ASSOC);
            // PDO may deliver nullable attribution and origin; NULL and
            // empty have the same legacy meaning only for discount rows.
            $actual=array_map(static fn(array $line):array=>array_map(static fn($v):string=>(string)$v,$line),$actual);
            if($actual!==$expected)throw SifException::conflict('UC023 earlier fiscal lines differ from cumulative contract');
            $paid+=ManualLinkedSettlementPolicy::cents($amount);
        }
    }

    private static function one(PDO $db,string $sql,array $args):array
    {
        $stmt=$db->prepare($sql);
        if(!$stmt||!$stmt->execute($args))throw SifException::unavailable('UC023 history unavailable');
        $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)!==1)throw SifException::conflict('UC023 prior source missing or ambiguous');
        return $rows[0];
    }
}
