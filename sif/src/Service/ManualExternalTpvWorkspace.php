<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\PrivatePaymentRecoveryAccess;
use Prisma\Sif\Repository\InternalApiRequestRepository;

/** Signed, private-owner adapter only. The bank/commercial services remain
 * the sole writers; the browser never supplies an actor or a write permit. */
final class ManualExternalTpvWorkspace
{
    private static function need(bool $ok):void
    {if(!$ok)throw SifException::validation('Invalid external receipt workspace request');}

    public static function actor(PDO $db,array $cfg,array $internal,array $launch):array
    {
        $p=$cfg['panel']??[];
        $a=(new PanelLaunchAuthenticator($db,new InternalApiRequestRepository(),
            (string)($p['launch_key_id']??''),(string)($p['launch_secret']??''),(int)($p['max_clock_skew_seconds']??120)))
            ->authenticate($launch,'/sif/recuperacio-pagaments/');
        $r=$internal['roles']??[];$s=$a['roles'];sort($r,SORT_STRING);sort($s,SORT_STRING);
        if($a['actor_id']!==($internal['actor_id']??null)||$r!==$s)
            throw SifException::forbidden('Private receipt identity differs');
        $a['authenticated_at']=time();
        PrivatePaymentRecoveryAccess::assertAllowed($a);
        return $a;
    }

    /** Normalize only structure. Original proofs are independently verified
     * by the native terminal, including immutable snapshots and alias locks. */
    public static function proof(string $mode,array $p):array
    {
        if($mode==='FIRST'){
            if(($p['billing']['mode']??null)==='MULTIFISCAL')ManualExternalTpvMultifiscalReceipt::validate($p);
            ManualExternalTpvFirstIssue::validate($p);
        }elseif($mode==='LINKED')ManualExternalTpvReceipt::validate($p);
        elseif($mode==='INVOICE')ManualExternalTpvInvoiceReceipt::validate($p);
        elseif(in_array($mode,['REVIEW','ASSIGN','CORRECT'],true)){
            self::need(array_keys($p)===($mode==='REVIEW'?['order']:['order','anchor'])
                &&is_string($p['order'])&&preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$p['order'])===1
                &&($mode==='REVIEW'||(is_int($p['anchor'])&&$p['anchor']>0)));
        }else self::need(false);
        return $p;
    }

    /** Adapt the real, actor-bound analyzer row to the existing linked owner.
     * The CSV hash is a custody digest, not a Redsys signature. The operator
     * explicitly verifies the merchant, liquidation, absence of refunds and
     * purchase; the owner still rechecks all economic aliases and balances. */
    public static function linkedReportProof(array $p,array $row,string $merchant):array
    {
        self::need(array_keys($p)===['ds_order','date','amount','holder','concept','report_hash','record','time','terminal','verified_at','confirmed','anchor']
            &&($p['confirmed']??null)===true&&is_int($p['anchor'])&&$p['anchor']>0
            &&is_int($p['record'])&&$p['record']>0&&is_string($p['holder'])&&is_string($p['concept'])&&strlen($p['concept'])<=1000
            &&is_string($p['ds_order'])&&is_string($p['date'])&&preg_match('/^\d{4}-\d{2}-\d{2}$/D',$p['date'])
            &&is_string($p['amount'])&&is_string($p['time'])&&preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9]$/D',$p['time'])
            &&is_string($p['terminal'])&&is_string($p['report_hash'])&&is_string($p['verified_at'])
            &&is_string($row['DNI']??null)&&(int)($row['ID']??0)===$p['anchor']
            &&($row['TIPUS_INSC']??null)==='I'&&(int)($row['IDPAG']??0)>0);
        // This simple path is for an identified individual payer. Different
        // payers/recipients must retain the specialist evidence procedure.
        $normalize=static fn(string $v):string=>strtoupper((string)preg_replace('/[ .\/-]/','',trim($v)));
        self::need($normalize($row['DNI'])!==''&&$normalize($row['DNI'])===$normalize($p['holder']));
        $commercial=hash('sha256',json_encode(['source'=>'REDSYS_ANALYZER_CSV','anchor'=>$p['anchor'],'idpag'=>(int)$row['IDPAG'],
            'dni'=>$row['DNI'],'order'=>$p['ds_order'],'date'=>$p['date'],'time'=>$p['time'],'amount'=>$p['amount'],
            'holder'=>$p['holder'],'concept'=>$p['concept'],'terminal'=>$p['terminal'],'record'=>$p['record'],
            'report_hash'=>$p['report_hash'],'merchant'=>$merchant],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
        $proof=['ds_order'=>$p['ds_order'],'recipient_nif'=>$row['DNI'],'operation_reference'=>'CURS:'.(int)$row['IDPAG'],
            'amount'=>$p['amount'],'movement_date'=>$p['date'].' '.$p['time'],'merchant_code'=>$merchant,'terminal'=>$p['terminal'],
            'bank_reference'=>'REDSYS-CSV:'.$merchant.':'.ManualIndependentHistoricalAuthorization::orderKey($p['ds_order']),
            'bank_hash'=>$p['report_hash'],'commercial_hash'=>$commercial,'verified_at'=>$p['verified_at'],
            'bank_settled'=>true,'commercial_confirmed'=>true,'inscription_id'=>$p['anchor'],'idpag'=>(int)$row['IDPAG']];
        return self::proof('LINKED',$proof);
    }

    public const REPORT_MODES=['REPORT_FIRST','REPORT_INVOICE','REPORT_INDEPENDENT','REPORT_INDEPENDENT_EXISTING'];

    public static function authorizeReport(PDO $db,array $cfg,array $actor):void
    {
        ManualWorkspaceSectionAcl::roles($cfg,$db,$actor,ManualWorkspaceSectionAcl::MANUAL);
        ManualWorkspaceSectionAcl::roles($cfg,$db,$actor,ManualWorkspaceSectionAcl::TPV_ANALYZER,false);
    }

    /** The signed Intranet request supplies only server-custodied CSV facts.
     * Hashes describe custody and the declared commercial selection, never a
     * simulated signed callback or a proof originating from the browser. */
    public static function reportBankProof(array $p,string $recipient,string $operation,string $merchant):array
    {
        self::need(($p['confirmed']??null)===true&&is_int($p['record']??null)&&$p['record']>0
            &&is_array($p['selection']??null)&&is_string($p['holder']??null)&&is_string($p['concept']??null)
            &&strlen($p['concept'])<=1000&&is_string($p['date']??null)&&is_string($p['time']??null));
        $payer=SharedDeclaredPayerIdentityPolicy::classify($p['holder']);
        $recipientIdentity=SharedDeclaredPayerIdentityPolicy::classify($recipient);
        // PACK/GRUP may have a representative payer different from the one
        // fiscal recipient; the original commercial owner governs the
        // invoice and the report holder governs the actual payer.
        $shared=in_array($p['selection']['kind']??null,['PACK','GRUP'],true);
        self::need($shared||$payer===$recipientIdentity);
        $facts=array_intersect_key($p,array_flip(['ds_order','date','amount','holder','concept','report_hash','record','time','terminal','selection']));
        $commercial=(new PayloadIdempotencyValidator())->calculateHash([$facts,$recipient,$operation,$merchant]);
        $proof=['ds_order'=>$p['ds_order'],'recipient_nif'=>$recipient,'operation_reference'=>$operation,'amount'=>$p['amount'],
            'movement_date'=>$p['date'].' '.$p['time'],'merchant_code'=>$merchant,'terminal'=>$p['terminal'],
            'bank_reference'=>'REDSYS-CSV:'.$merchant.':'.ManualIndependentHistoricalAuthorization::orderKey($p['ds_order']),
            'bank_hash'=>$p['report_hash'],'commercial_hash'=>$commercial,'verified_at'=>$p['verified_at'],
            'bank_settled'=>true,'commercial_confirmed'=>true];
        ManualIndependentHistoricalTpvService::validate($proof,false);
        return $proof;
    }

    private static function nativeReport(PDO $db,array $cfg,array $actor,array $p,string $mode,PDO $web,PDO $intra):array
    {
        $s=$p['selection'];$kind=$s['kind']??null;$choice=$s['choice']??null;
        $merchant=trim((string)(getenv('SIF_REDSYS_MERCHANT_CODE')?:getenv('REDSYS_MERCHANT_CODE')));
        if(!preg_match('/^\d{1,20}$/D',$merchant))throw SifException::unavailable('Redsys merchant configuration unavailable');
        self::need(is_array($choice));
        if($mode==='REPORT_FIRST'){
            $anchor=$s['anchor']??null;self::need(is_int($anchor)&&$anchor>0&&in_array($kind,['PACK','GRUP','USOC','REGAL'],true));
            $family=$choice['family']??$kind;$billing=$choice['billing']??null;$split=$choice['split']??null;
            self::need(is_array($billing)&&is_array($split)&&in_array($family,$kind==='USOC'?['USOC_STUDENT','USOC_ENTITY']:[$kind],true));
            $idpag=0;
            if($kind!=='REGAL'){
                $row=InvoicePaymentLinkService::one($web,'SELECT ID,IDPAG,TIPUS_INSC FROM inscripcions WHERE ID=?',[$anchor]);
                self::need($row!==null&&(int)$row['IDPAG']>0);
                if($kind!=='USOC')self::need($row['TIPUS_INSC']===($kind==='PACK'?'P':'G'));
                $idpag=(int)$row['IDPAG'];
            }
            if(in_array($kind,['PACK','GRUP'],true)){
                self::need(array_keys($billing)===['mode','province']&&$billing['mode']==='ORIGINAL');
                $d=(new ManualWorkspaceSharedFiscalDraft())->prepare($db,$web,$intra,$cfg,$actor,$anchor,['mode'=>'NONE'],$billing,null,null,$p['amount']);
                $recipient=$d['payload']['billing']['nif'];
                self::need(($d['fiscal_scope']['kind']??null)===$kind&&(int)$d['fiscal_scope']['idpag']===$idpag);
            }else $recipient=$billing['nif']??'';
            self::need(is_string($recipient));
            $op=$family.':'.(in_array($kind,['PACK','GRUP'],true)?$idpag:$anchor);
            $proof=['kind'=>$family,'anchor'=>$anchor,'idpag'=>$idpag,'billing'=>$billing,'delivery'=>$choice['delivery']??null]
                +self::reportBankProof($p,$recipient,$op,$merchant)+self::payerSplit($p,$split);
            return self::proof('FIRST',$proof);
        }
        if($mode==='REPORT_INDEPENDENT'){
            self::need(is_int($s['entity_id']??null)&&$s['entity_id']>0&&is_string($choice['operation_reference']??null));
            $entity=InvoicePaymentLinkService::one($intra,'SELECT ID,CIF FROM entitats WHERE ID=?',[$s['entity_id']]);
            self::need(is_string($entity['CIF']??null));
            $proof=self::reportBankProof($p,$entity['CIF'],$choice['operation_reference'],$merchant)
                +['no_original_document'=>$choice['no_original_document']??false,'service_completed'=>$choice['service_completed']??null,'service_date'=>$choice['service_date']??null];
            ManualIndependentHistoricalAuthorization::validate($proof);return $proof;
        }
        $invoice=$choice['invoice_uuid']??null;self::need(is_string($invoice)&&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$invoice));
        $f=InvoicePaymentLinkService::one($db,'SELECT BILLING_NIF_CIF,TIPUS_FACTURA,ESTAT_FACTURA FROM factura WHERE UUID_FACTURA=?',[$invoice]);
        self::need($f!==null&&$f['TIPUS_FACTURA']==='F1'&&$f['ESTAT_FACTURA']==='ISSUED');
        if($mode==='REPORT_INDEPENDENT_EXISTING'){
            $audit=InvoicePaymentLinkService::one($db,'SELECT OPERATION_REASON FROM manual_invoice_independent_pending_audit WHERE UUID_FACTURA=?',[$invoice]);
            self::need(is_string($audit['OPERATION_REASON']??null));
            $proof=['invoice_uuid'=>$invoice]+self::reportBankProof($p,$f['BILLING_NIF_CIF'],$audit['OPERATION_REASON'],$merchant);
            ManualIndependentHistoricalTpvService::validate($proof);return $proof;
        }
        self::need(in_array($kind,['PACK','GRUP','USOC','REGAL'],true)&&is_int($s['anchor']??null));
        $scope=ManualExternalTpvInvoiceReceipt::reportScope($db,$web,$cfg,$actor,$invoice);
        $memberIds=array_map(static fn($m)=>(int)$m['id_insc'],$scope['members']??[]);
        self::need($kind==='REGAL'?(int)($scope['gift_id']??0)===$s['anchor']:
            in_array($s['anchor'],$memberIds,true));
        self::need(in_array($scope['kind']??null,match($kind){'REGAL'=>[GiftInvoiceLinkScope::KIND],'USOC'=>[UsocEntityInvoiceLinkScope::KIND,Uc004MultilineInvoiceLinkScope::KIND],default=>[$kind]},true));
        $proof=['invoice_uuid'=>$invoice]+self::reportBankProof($p,$f['BILLING_NIF_CIF'],$scope['uuid_operation']??$scope['case_uuid']??$invoice,$merchant)
            +self::payerSplit($p,$choice['split']??[]);
        return self::proof('INVOICE',$proof);
    }

    private static function payerSplit(array $p,array $split):array
    {
        $payer=SharedDeclaredPayerIdentityPolicy::classify($p['holder']);
        return ['payer_type'=>$payer['type'],'payer_hash'=>substr($payer['ref'],strlen('DOC-SHA256:')),'split'=>$split];
    }

    private static function runReport(PDO $db,array $cfg,array $actor,array $payload):array
    {
        self::authorizeReport($db,$cfg,$actor);
        $mode=$payload['mode'];$step=$payload['step'];$p=$payload['proof'];$confirmation=$payload['confirmation'];
        self::need($payload['launch']===[]&&in_array($step,['PREVIEW','APPLY','STATUS'],true)
            &&($step==='PREVIEW'?$confirmation===null:is_array($confirmation)));
        $apply=$step==='APPLY';$fingerprint=$confirmation['fingerprint']??null;
        if($apply)self::need(($confirmation['registered']??false)===true||(is_string($fingerprint)&&preg_match('/^[a-f0-9]{64}$/D',$fingerprint)));
        $web=$apply&&in_array($mode,['REPORT_FIRST','REPORT_INVOICE'],true)?ConnectionFactory::makeRedsysProjectionWriter($cfg):ConnectionFactory::makeLegacy($cfg);
        $history=ConnectionFactory::makeLegacyHistory($cfg);$intra=ConnectionFactory::makeLegacyIntranet($cfg);
        if($step==='PREVIEW')$native=self::nativeReport($db,$cfg,$actor,$p,$mode,$web,$intra);
        else{
            $native=$p['native']??null;self::need(is_array($native));
            $merchant=trim((string)(getenv('SIF_REDSYS_MERCHANT_CODE')?:getenv('REDSYS_MERCHANT_CODE')));
            $expected=self::reportBankProof($p,$native['recipient_nif'],$native['operation_reference'],$merchant);
            self::need((new PayloadIdempotencyValidator())->calculateHash(array_intersect_key($native,$expected))===(new PayloadIdempotencyValidator())->calculateHash($expected));
        }
        $independent=in_array($mode,['REPORT_INDEPENDENT','REPORT_INDEPENDENT_EXISTING'],true);
        $hash=(new PayloadIdempotencyValidator())->calculateHash([$mode,$actor['actor_id'],$native]);
        if($apply&&$independent)self::need(is_string($fingerprint)&&hash_equals($hash,$fingerprint));
        $r=match($mode){
            'REPORT_FIRST'=>ManualExternalTpvFirstIssue::registerReport($db,$web,$intra,$history,$cfg,$actor,$native,$apply,$fingerprint),
            'REPORT_INVOICE'=>ManualExternalTpvInvoiceReceipt::registerReport($db,$web,$history,$cfg,$actor,$native,$apply,$fingerprint),
            'REPORT_INDEPENDENT'=>(new ManualIndependentHistoricalAuthorization())->authorizeReport($db,$intra,$history,$cfg,$actor,$native,$apply),
            'REPORT_INDEPENDENT_EXISTING'=>(new ManualIndependentHistoricalTpvService())->reconcileReport($db,$history,$cfg,$actor,$native,$apply),
        };
        $r=self::reportStatus($step,$r);
        if($independent)$r+=['fingerprint'=>$hash,'execution_available'=>true];
        if($step==='PREVIEW')$r['_report_native']=$native;
        if(in_array($mode,['REPORT_FIRST','REPORT_INVOICE','REPORT_INDEPENDENT_EXISTING'],true)
            &&in_array($r['status']??null,['PROJECTED','RECONCILED','REGISTERED_PENDING_PROJECTION'],true))
            $r['fiscal_results']=self::reportFiscalResults($db,$r,$mode);
        return ['ok'=>true]+$r;
    }

    /** Read presentation metadata only for the allocations already verified
     * by the native receipt owner. Metadata failure cannot undo the receipt. */
    private static function reportFiscalResults(PDO $db,array $r,string $mode):array
    {
        $result=[];$payment=$r['uuid_payment']??null;
        if(!is_string($payment))return $result;
        $ids=array_unique(array_filter(array_merge($r['invoices']??[],[$r['uuid_factura']??null]),'is_string'));
        foreach($ids as $invoice){
            try{
                $f=InvoicePaymentLinkService::one($db,'SELECT f.UUID_FACTURA,f.NUM_VISIBLE,f.TOTAL,f.ESTAT_COBRAMENT,f.ESTAT_AEAT
                    FROM factura f WHERE f.UUID_FACTURA=? AND EXISTS
                    (SELECT 1 FROM payment_allocation a WHERE a.UUID_FACTURA=f.UUID_FACTURA AND a.UUID_PAYMENT=?)',[$invoice,$payment]);
                if($f===null)continue;
                $row=['uuid_factura'=>$invoice,'num_visible'=>$f['NUM_VISIBLE'],'total'=>$f['TOTAL'],
                    'payment_status'=>$f['ESTAT_COBRAMENT'],'aeat_status'=>$f['ESTAT_AEAT'],
                    'aeat_transmission_enabled'=>getenv('SIF_AEAT_ENABLED')==='1'];
                $row['document_status']='PENDING_OR_REVIEW';$row['pdf_document_id']=null;
                try{
                    $doc=InvoicePaymentLinkService::one($db,"SELECT ID,UUID_FACTURA,TIPUS,ESTAT FROM factura_documents WHERE UUID_FACTURA=? AND TIPUS='PDF' ORDER BY ID DESC LIMIT 1",[$invoice]);
                    $row=array_replace($row,ManualLinkedInvoiceResultReadModel::document($doc,$invoice));
                }catch(\Throwable){error_log('MANUAL_EXTERNAL_TPV_DOCUMENT_READ_REVIEW');}
                if($mode==='REPORT_FIRST'&&in_array($invoice,$r['new_invoices']??[],true)){
                    foreach(['PRIMARY'=>'primary_mail_status','COPY'=>'copy_mail_status'] as $type=>$key){
                        $row[$key]='PENDING_OR_REVIEW';
                        try{
                            $mail=InvoicePaymentLinkService::one($db,'SELECT UUID_FACTURA,STATUS FROM notification_outbox WHERE IDEMPOTENCY_KEY=?', ['MANUAL_LINKED_MAIL|'.$invoice.'|'.$type]);
                            if(($mail['UUID_FACTURA']??null)===$invoice&&in_array($mail['STATUS']??null,['PENDING','SENDING','SENT','FAILED','CANCELLED','REVIEW'],true))$row[$key]=$mail['STATUS'];
                        }catch(\Throwable){error_log('MANUAL_EXTERNAL_TPV_MAIL_READ_REVIEW');}
                    }
                }
                $result[]=$row;
            }catch(\Throwable){error_log('MANUAL_EXTERNAL_TPV_RESULT_READ_REVIEW');}
        }
        return $result;
    }

    /** Only an original, verified projection acknowledgement closes a lost response. */
    public static function reportStatus(string $step,array $result):array
    {
        if($step==='STATUS'&&($result['status']??null)==='REGISTERED'
            &&($result['projection_complete']??false)===true&&is_string($result['uuid_payment']??null))
            $result['status']='PROJECTED';
        return $result;
    }

    public static function run(PDO $db,array $cfg,array $internal,array $payload):array
    {
        self::need(array_keys($payload)===['action','launch','mode','step','proof','confirmation']
            &&is_array($payload['launch'])&&is_string($payload['mode'])&&is_string($payload['step'])&&is_array($payload['proof']));
        $mode=$payload['mode'];$step=$payload['step'];$p=$payload['proof'];$confirmation=$payload['confirmation'];
        if($mode==='REPORT_LINKED'){
            // No private panel launch or private owner flag for the narrowly
            // authorized report workflow. Native financial gates remain.
            self::need($payload['launch']===[]&&in_array($step,['PREVIEW','APPLY','STATUS'],true)
                &&($step==='PREVIEW'?$confirmation===null:is_array($confirmation)));
            $apply=$step==='APPLY';
            $fingerprint=$confirmation['fingerprint']??null;
            if($apply)self::need(($confirmation['registered']??false)===true||(is_string($fingerprint)&&preg_match('/^[a-f0-9]{64}$/D',$fingerprint)===1));
            $web=$apply?ConnectionFactory::makeRedsysProjectionWriter($cfg):ConnectionFactory::makeLegacy($cfg);
            return ['ok'=>true]+self::reportStatus($step,ManualExternalTpvReceipt::registerReport($db,$web,ConnectionFactory::makeLegacyHistory($cfg),$cfg,$internal,$p,$apply,$fingerprint));
        }
        if(in_array($mode,self::REPORT_MODES,true))return self::runReport($db,$cfg,$internal,$payload);
        $actor=self::actor($db,$cfg,$internal,$payload['launch']);
        if($mode==='FIRST'&&($p['billing']['mode']??null)==='MULTIFISCAL'&&($p['billing']['uuid_operation']??null)===''
            &&is_string($p['kind']??null)&&is_int($p['idpag']??null))
            $p['billing']['uuid_operation']=ManualExternalTpvMultifiscalReceipt::discoverOperation($db,$p['kind'],$p['idpag']);
        if($mode==='INVOICE'){
            $selection=$p['selection']??null;unset($p['selection']);
            self::need(is_array($selection)&&array_keys($selection)===['kind','anchor']&&is_int($selection['anchor'])&&$selection['anchor']>0
                &&in_array($selection['kind'],['PACK','GRUP','USOC','REGAL'],true)&&is_string($p['invoice_uuid']??null));
            $rel=InvoicePaymentLinkService::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,RELATION_TYPE FROM fact_rels WHERE UUID_FACTURA=?',[$p['invoice_uuid']]);
            $matches=array_filter($rel,static fn($r)=>(int)$r['SOURCE_ID']===$selection['anchor']&&($selection['kind']==='REGAL'
                ?$r['SOURCE_TYPE']==='REGAL':($r['SOURCE_TYPE']==='INSCRIPCIO'&&($selection['kind']!=='USOC'||$r['RELATION_TYPE']==='USOC_ENTITY'))));
            self::need($matches!==[]);
        }
        $p=self::proof($mode,$p);
        self::need(in_array($step,['PREVIEW','APPLY','STATUS'],true));
        $apply=$step==='APPLY';
        self::need($step==='PREVIEW'?$confirmation===null:is_array($confirmation));
        if($mode==='REVIEW'){
            self::need($step==='PREVIEW');
            return ['ok'=>true]+ManualExternalTpvFirstIssue::reviewExisting($db,$cfg,$actor,$p['order']);
        }
        if($mode==='CORRECT'){
            $fn=static fn()=>ManualComplexMigratedAllocationCorrection::candidate($db,$p['order'])
                ?ManualComplexMigratedAllocationCorrection::run($db,ConnectionFactory::makeLegacy($cfg),$cfg,$actor,$p['anchor'],$p['order'],$apply,$confirmation['fingerprint']??null)
                :ManualMigratedAllocationCorrection::run($db,ConnectionFactory::makeLegacy($cfg),$cfg,$actor,$p['anchor'],$p['order'],$apply,$confirmation['fingerprint']??null);
            return $apply?ManualLinkedRuntime::privateHistoricalAssignment($cfg,$db,$actor,$fn):$fn();
        }
        if($mode==='ASSIGN'){
            $service=new ManualWorkspaceHistoricalReceiptCommand();
            if($step==='STATUS'){
                self::need(is_string($confirmation['candidate']['command_id']??null));
                return $service->status($db,$cfg,$actor,$confirmation['candidate']['command_id']);
            }
            if($apply){
                self::need(is_array($confirmation['candidate']??null)&&is_string($confirmation['uuid_payment']??null)
                    &&($confirmation['candidate']['anchor']??null)===$p['anchor']&&($confirmation['candidate']['reference']??null)===$p['order']);
                $r=ManualLinkedRuntime::privateHistoricalAssignment($cfg,$db,$actor,
                    static fn()=>$service->execute($db,ConnectionFactory::makeLegacy($cfg),$cfg,$actor,$confirmation['candidate']+['confirmed'=>true]));
                if(($r['status']??null)!=='HISTORICAL_RECEIPT_COMMITTED'||($r['uuid_payment']??null)!==$confirmation['uuid_payment'])
                    throw SifException::conflict('Original assignment result differs');
                return $r;
            }
            $review=ManualExternalTpvFirstIssue::reviewExisting($db,$cfg,$actor,$p['order']);
            $r=$service->preview($db,ConnectionFactory::makeLegacy($cfg),$cfg,$actor,$p['anchor'],$p['order']);
            if(isset($r['uuid_payment'])&&$r['uuid_payment']!==$review['uuid_payment'])
                throw SifException::conflict('Original historical receipt differs');
            return $r;
        }
        $fingerprint=$confirmation['fingerprint']??null;
        if($apply)self::need(($confirmation['registered']??false)===true||(is_string($fingerprint)&&preg_match('/^[a-f0-9]{64}$/D',$fingerprint)===1));
        $web=$apply?ConnectionFactory::makeRedsysProjectionWriter($cfg):ConnectionFactory::makeLegacy($cfg);
        $history=ConnectionFactory::makeLegacyHistory($cfg);
        $r=match($mode){
            'FIRST'=>ManualExternalTpvFirstIssue::register($db,$web,ConnectionFactory::makeLegacyIntranet($cfg),$history,$cfg,$actor,$p,$apply,$fingerprint),
            'LINKED'=>ManualExternalTpvReceipt::register($db,$web,$history,$cfg,$actor,$p,$apply,$fingerprint),
            'INVOICE'=>ManualExternalTpvInvoiceReceipt::register($db,$web,$history,$cfg,$actor,$p,$apply,$fingerprint),
        };
        return ['ok'=>true]+$r;
    }
}
