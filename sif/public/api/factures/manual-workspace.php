<?php
declare(strict_types=1);

require dirname(__DIR__,3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\ManualWorkspaceIndependentIssueService;

// Fixed, signed, DEV-only backoffice boundary. No browser CORS or PHP CLI.
// Courses, PACK, GROUP and invoices-before-payment are never dispatched
// through this invoice family.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");

if (strtoupper((string)($_SERVER['REQUEST_METHOD']??''))!=='POST') {
    JsonResponse::send(['ok'=>false,'status'=>'METHOD_NOT_ALLOWED'],405);
    return;
}
$raw=file_get_contents('php://input',false,null,0,200001);
if (!is_string($raw) || strlen($raw)>200000
    || strtolower(trim(explode(';',(string)($_SERVER['CONTENT_TYPE']??''),2)[0]))
        !== 'application/json') {
    JsonResponse::send(['ok'=>false,'status'=>'INVALID_BODY'],400);
    return;
}
$phase='CONFIGURATION';
try {
    $sifSharedDevOwner='MANUAL_WORKSPACE';
    $config=require dirname(__DIR__,3).'/config/sif.php';
    $dev=getenv('SIF_ENV')==='development' && ($config['env']??null)==='development';
    if (!$dev && !(\Prisma\Sif\Service\TransitionalBusinessRuntime::enabled('MANUAL_UC004',$config)
        && \Prisma\Sif\Service\TransitionalBusinessRuntime::payRequest($_SERVER)) && !(\Prisma\Sif\Service\ManualLinkedRuntime::readEnabled($config)&&\Prisma\Sif\Service\TransitionalBusinessRuntime::payRequest($_SERVER))) {
        throw SifException::unavailable('Manual invoice workspace release disabled');
    }
    if ($dev && !\Prisma\Sif\Service\TransitionalBusinessRuntime::payRequest($_SERVER))
        throw SifException::unavailable('Manual workspace requires PAY DEV HTTPS');
    $phase='DATABASE';
    $sif=ConnectionFactory::make($config);
    \Prisma\Sif\Service\TransitionalBusinessRuntime::assertDatabase($sif,'sif');
    $api=$config['internal_api']??[];
    $phase='HMAC_REPLAY_CLAIM';
    $actor=(new InternalApiAuthenticator(
        $sif,new InternalApiRequestRepository(),
        (string)($api['key_id']??''),(string)($api['secret']??''),
        (int)($api['max_clock_skew_seconds']??300)
    ))->authenticate(
        $_SERVER,$raw,'POST','/api/factures/manual-workspace.php'
    );
    $phase='PAYLOAD';
    $payload=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if (!is_array($payload) || array_is_list($payload)) {
        throw SifException::validation('Expected JSON command object');
    }
    $action=$payload['action']??null;
    $phase='ACL';
    if ($dev) {
        $config=\Prisma\Sif\Service\ManualWorkspaceSectionAcl::configure($config,$sif,$actor);
    }
    $phase='DISPATCH';
    if (!$dev) {
        $action=$payload['action']??null;
        $route=is_string($action)?\Prisma\Sif\Service\ManualLinkedRuntime::action($action):null;
        if ($route===null || in_array($action,['CONFIRM_WORKSPACE_UC004','CONFIRM_WORKSPACE_FIRST_MANUAL','CONFIRM_WORKSPACE_LATER_MANUAL','manual_invoice_original_pricing','manual_linked_settlement_preview'],true))
            throw SifException::unavailable('Unsupported linked workspace action');
        if (\Prisma\Sif\Service\ManualLinkedRuntime::readEnabled($config)) {
            \Prisma\Sif\Service\ManualLinkedRuntime::begin($config,$sif,$actor,$route[0],$route[1]);
        } elseif (!in_array($action,['UC004_WORKSPACE_PREVIEW','UC004_WORKSPACE_STATUS','UC004_WORKSPACE_RECENT'],true)) {
            throw SifException::unavailable('Manual workspace terminal disabled');
        }
    } else {
        $action=$payload['action']??null;
        $route=is_string($action)?\Prisma\Sif\Service\ManualLinkedRuntime::action($action):null;
        if ($route!==null && $route[1]) {
            if (in_array($action,['CONFIRM_WORKSPACE_UC004','CONFIRM_WORKSPACE_FIRST_MANUAL','CONFIRM_WORKSPACE_LATER_MANUAL'],true))
                throw SifException::unavailable('Use the canonical linked terminal');
            \Prisma\Sif\Service\ManualLinkedRuntime::begin($config,$sif,$actor,$route[0],true);
        }
    }
    // An ordinary preview needs only the already authorized WEB/INTRA
    // observation session. In DEV, do not make a read depend on writer
    // cutover/fence readiness. All confirmations keep their original writer
    // connections and the explicit admission above.
    $observeLegacy=static function(string $kind)use($dev,$config,$actor):PDO{
        if($dev)return ConnectionFactory::makeManualWorkspaceObservationReader($config,$kind,$actor);
        return match($kind){
            'web'=>ConnectionFactory::makeLegacy($config),
            'intranet'=>ConnectionFactory::makeLegacyIntranet($config),
        };
    };
    if($action==='EXTERNAL_TPV_WORKSPACE'){
        if(!$dev)throw SifException::unavailable('Private receipt workspace requires DEV');
        JsonResponse::send(\Prisma\Sif\Service\ManualExternalTpvWorkspace::run($sif,$config,$actor,$payload));
        return;
    }
    // Metadata only after the canonical owner returned a confirmed command
    // and exact original fiscal identity. Failure to read PDF/AEAT does not
    // invalidate a committed invoice or permit another emission.
    $withFiscalResult=static function(array $result)use($sif):array{
        if(($result['can_repeat']??null)!==false
            ||!in_array($result['status']??null,['UC004_COMMITTED','UC023_COMMITTED','SHARED_FISCAL_COMMITTED','HISTORICAL_FISCAL_COMMITTED','SPECIALIST_COMMITTED','COLLECTION_COMMITTED'],true)
            ||!is_string($result['uuid_factura']??null)||!is_string($result['num_visible']??null))return $result;
        try{
            $uuid=$result['uuid_factura'];
            $f=\Prisma\Sif\Service\InvoicePaymentLinkService::one($sif,
                'SELECT UUID_FACTURA,NUM_VISIBLE,ESTAT_AEAT FROM factura WHERE UUID_FACTURA=?',[$uuid]);
            if(!$f||$f['UUID_FACTURA']!==$uuid||$f['NUM_VISIBLE']!==$result['num_visible'])return $result;
            $result['aeat_status']=$f['ESTAT_AEAT'];
            $result['aeat_transmission_enabled']=getenv('SIF_AEAT_ENABLED')==='0'?false:(getenv('SIF_AEAT_ENABLED')==='1'?true:null);
            {
                $docs=\Prisma\Sif\Service\InvoicePaymentLinkService::rows($sif,
                    "SELECT ID,UUID_FACTURA,TIPUS,ESTAT FROM factura_documents WHERE UUID_FACTURA=? AND TIPUS='PDF' ORDER BY ID DESC LIMIT 1",[$uuid]);
                $result=array_replace($result,\Prisma\Sif\Service\ManualLinkedInvoiceResultReadModel::document($docs[0]??null,$uuid));
            }
        }catch(\Throwable){/* Metadata not available: retain original durable result. */}
        return $result;
    };
    if(in_array($action,['SPECIALIST_WORKSPACE_PREVIEW','CONFIRM_SPECIALIST_WORKSPACE','SPECIALIST_WORKSPACE_ORDER','SPECIALIST_WORKSPACE_ORDER_ENQUEUE','SPECIALIST_WORKSPACE_STATUS','SPECIALIST_WORKSPACE_RECENT','SPECIALIST_WORKSPACE_RECOVER_PROJECTION'],true)){
        if(!$dev)throw SifException::unavailable('Specialist workspace not released outside DEV');
        $service=new \Prisma\Sif\Service\ManualWorkspaceSpecialistCommand();
        if($action==='SPECIALIST_WORKSPACE_STATUS'&&array_keys($payload)===['action','command_id']&&is_string($payload['command_id'])){
            JsonResponse::send($withFiscalResult($service->status($sif,$config,$actor,$payload['command_id'])));return;
        }
        if($action==='SPECIALIST_WORKSPACE_RECOVER_PROJECTION'&&array_keys($payload)===['action','command_id']&&is_string($payload['command_id'])){
            JsonResponse::send($withFiscalResult($service->recoverGiftSummary($sif,ConnectionFactory::makeLegacy($config),$config,$actor,$payload['command_id'])));return;
        }
        if($action==='SPECIALIST_WORKSPACE_RECENT'&&array_keys($payload)===['action']){
            JsonResponse::send(['ok'=>true,'status'=>$action,'commands'=>$service->recent($sif,$config,$actor)]);return;
        }
        if(!in_array($payload['kind']??null,['REGAL','USOC'],true)||!is_int($payload['id']??null)||$payload['id']<1)
            throw SifException::validation('Invalid specialist scope');
        if($action==='SPECIALIST_WORKSPACE_ORDER'&&array_keys($payload)===['action','kind','id','order']&&is_string($payload['order'])){
            JsonResponse::send($service->order($sif,$observeLegacy('web'),$config,$actor,$payload['kind'],$payload['id'],$payload['order']));return;
        }
        if($action==='SPECIALIST_WORKSPACE_ORDER_ENQUEUE'&&array_keys($payload)===['action','kind','id','order','fingerprint']&&is_string($payload['order'])&&is_string($payload['fingerprint'])){
            JsonResponse::send($service->enqueueOrder($sif,ConnectionFactory::makeLegacy($config),$config,$actor,$payload['kind'],$payload['id'],$payload['order'],$payload['fingerprint']));return;
        }
        $keys=['action','kind','id','operation','billing','collection'];
        if($action==='CONFIRM_SPECIALIST_WORKSPACE')$keys=array_merge($keys,['command_id','fingerprint','delivery','confirmed']);
        if(array_keys($payload)!==$keys||!in_array($payload['operation']??null,['ISSUE','COLLECT'],true)
            ||!is_array($payload['billing']??null)||!is_array($payload['collection']??null)
            ||($action==='CONFIRM_SPECIALIST_WORKSPACE'&&(!is_string($payload['command_id'])||!is_string($payload['fingerprint']))))
            throw SifException::validation('Invalid specialist command');
        $result=$action==='CONFIRM_SPECIALIST_WORKSPACE'
            ?$service->execute($sif,ConnectionFactory::makeLegacy($config),$config,$actor,$payload)
            :$service->preview($sif,$observeLegacy('web'),$config,$actor,$payload);
        if($action==='SPECIALIST_WORKSPACE_PREVIEW'&&$payload['operation']==='ISSUE')
            $result+=\Prisma\Sif\Service\ManualWorkspaceDraftPdf::fields($config,$result);
        JsonResponse::send($withFiscalResult($result));return;
    }
    $withMailDraft=static function(array $result,string $version='v9')use($config):array{
        return $result+\Prisma\Sif\Service\ManualWorkspaceDraftPdf::fields($config,$result)+['mail_previews'=>\Prisma\Sif\Service\ManualWorkspaceInvoiceMail::draftPreviews(
            $result['billing'],$result['lines'],$result['total'],'Factura',$version)];
    };
    if(in_array($payload['action']??null,['LINKED_INVOICE_MAIL_PREVIEW','LINKED_INVOICE_MAIL_QUEUE'],true)){
        $queue=$payload['action']==='LINKED_INVOICE_MAIL_QUEUE';
        if(array_keys($payload)!==($queue?['action','mode','command_id','uuid_factura','destination','fingerprint']:
            ['action','mode','command_id','uuid_factura','destination']))throw SifException::validation('Invalid linked invoice mail request');
        foreach(array_slice($payload,1) as $v)if(!is_string($v))throw SifException::validation('Invalid linked invoice mail value');
        $service=new \Prisma\Sif\Service\ManualWorkspaceInvoiceMail();
        JsonResponse::send($queue?$service->queue($sif,$config,$actor,$payload['mode'],$payload['command_id'],$payload['uuid_factura'],$payload['destination'],$payload['fingerprint']):
            $service->preview($sif,$config,$actor,$payload['mode'],$payload['command_id'],$payload['uuid_factura'],$payload['destination']),200);
        return;
    }
    if(in_array($payload['action']??null,['TPV_WORKSPACE_INSPECT','TPV_WORKSPACE_ENQUEUE'],true)){
        $enqueue=$payload['action']==='TPV_WORKSPACE_ENQUEUE';
        if(array_keys($payload)!==($enqueue?['action','anchor','collection','fingerprint']:['action','anchor','collection'])
            ||!is_int($payload['anchor'])||!is_array($payload['collection'])||($enqueue&&!is_string($payload['fingerprint'])))
            throw SifException::validation('Invalid original TPV recovery request');
        $service=new \Prisma\Sif\Service\ManualWorkspaceTpvRecovery();
        $web=$dev&&!$enqueue
            ? ConnectionFactory::makeManualWorkspaceObservationReader($config,'web',$actor)
            : ConnectionFactory::makeLegacy($config);
        JsonResponse::send($enqueue?$service->enqueue($sif,$web,$config,$actor,$payload['anchor'],$payload['collection'],$payload['fingerprint']):
            $service->inspect($sif,$web,$config,$actor,$payload['anchor'],$payload['collection']),200);
        return;
    }
    if (($payload['action']??null)==='HISTORICAL_FISCAL_PREVIEW'
        &&array_keys($payload)===['action','anchor','collection','billing']
        &&is_int($payload['anchor'])&&is_array($payload['collection'])&&is_array($payload['billing'])) {
        JsonResponse::send($withMailDraft((new \Prisma\Sif\Service\ManualWorkspaceHistoricalFiscalCommand())->preview(
            $sif,$observeLegacy('web'),$observeLegacy('intranet'),
            $config,$actor,$payload['anchor'],$payload['collection'],$payload['billing'])),200);
        return;
    }
    if (($payload['action']??null)==='CONFIRM_HISTORICAL_FISCAL') {
        JsonResponse::send($withFiscalResult((new \Prisma\Sif\Service\ManualWorkspaceHistoricalFiscalCommand())->execute(
            $sif,ConnectionFactory::makeLegacy($config),ConnectionFactory::makeLegacyIntranet($config),$config,$actor,$payload)),200);
        return;
    }
    if (($payload['action']??null)==='HISTORICAL_FISCAL_RECENT'&&array_keys($payload)===['action']) {
        JsonResponse::send(['ok'=>true,'commands'=>(new \Prisma\Sif\Service\ManualWorkspaceHistoricalFiscalCommand())->recent($sif,$config,$actor)],200);
        return;
    }
    if (($payload['action']??null)==='HISTORICAL_FISCAL_STATUS'
        &&array_keys($payload)===['action','command_id']&&is_string($payload['command_id'])) {
        JsonResponse::send($withFiscalResult((new \Prisma\Sif\Service\ManualWorkspaceHistoricalFiscalCommand())->status($sif,$config,$actor,$payload['command_id'])),200);
        return;
    }
    if (($payload['action']??null)==='HISTORICAL_RECEIPT_ASSIGNMENT_PREVIEW'
        &&array_keys($payload)===['action','anchor','reference']&&is_int($payload['anchor'])&&is_string($payload['reference'])) {
        JsonResponse::send((new \Prisma\Sif\Service\ManualWorkspaceHistoricalReceiptCommand())->preview(
            $sif,$observeLegacy('web'),$config,$actor,$payload['anchor'],$payload['reference']),200);
        return;
    }
    if (($payload['action']??null)==='CONFIRM_HISTORICAL_RECEIPT_ASSIGNMENT') {
        JsonResponse::send((new \Prisma\Sif\Service\ManualWorkspaceHistoricalReceiptCommand())->execute(
            $sif,ConnectionFactory::makeLegacy($config),$config,$actor,$payload),200);
        return;
    }
    if (($payload['action']??null)==='HISTORICAL_RECEIPT_ASSIGNMENT_RECENT'&&array_keys($payload)===['action']) {
        JsonResponse::send(['ok'=>true,'commands'=>(new \Prisma\Sif\Service\ManualWorkspaceHistoricalReceiptCommand())->recent($sif,$config,$actor)],200);
        return;
    }
    if (($payload['action']??null)==='HISTORICAL_RECEIPT_ASSIGNMENT_STATUS'
        &&array_keys($payload)===['action','command_id']&&is_string($payload['command_id'])) {
        JsonResponse::send((new \Prisma\Sif\Service\ManualWorkspaceHistoricalReceiptCommand())->status($sif,$config,$actor,$payload['command_id']),200);
        return;
    }
    if (($payload['action']??null)==='CONFIRM_SHARED_WORKSPACE_FISCAL') {
        JsonResponse::send($withFiscalResult((new \Prisma\Sif\Service\ManualWorkspaceSharedFiscalCommand())->execute(
            $sif,ConnectionFactory::makeLegacy($config),ConnectionFactory::makeLegacyIntranet($config),$config,$actor,$payload)),200);
        return;
    }
    if (($payload['action']??null)==='SHARED_WORKSPACE_FISCAL_STATUS'
        &&array_keys($payload)===['action','command_id']&&is_string($payload['command_id'])) {
        JsonResponse::send($withFiscalResult((new \Prisma\Sif\Service\ManualWorkspaceSharedFiscalCommand())->status($sif,$config,$actor,$payload['command_id'])),200);
        return;
    }
    if (($payload['action']??null)==='SHARED_WORKSPACE_FISCAL_RECENT'&&array_keys($payload)===['action']) {
        JsonResponse::send(['ok'=>true,'commands'=>(new \Prisma\Sif\Service\ManualWorkspaceSharedFiscalCommand())->recent($sif,$config,$actor)],200);
        return;
    }
    if (($payload['action']??null)==='SHARED_WORKSPACE_FISCAL_PREVIEW'
        &&array_keys($payload)===(array_key_exists('payer_document',$payload)?['action','anchor','collection','billing','payer_document']:['action','anchor','collection','billing'])
        &&(!array_key_exists('payer_document',$payload)||is_string($payload['payer_document']))
        &&is_int($payload['anchor'])&&is_array($payload['collection'])&&is_array($payload['billing'])) {
        JsonResponse::send($withMailDraft((new \Prisma\Sif\Service\ManualWorkspaceSharedFiscalDraft())->preview(
            $sif,$observeLegacy('web'),$observeLegacy('intranet'),
            $config,$actor,$payload['anchor'],$payload['collection'],$payload['billing'],$payload['payer_document']??null)),200);
        return;
    }
    if (($payload['action']??null)==='SHARED_WORKSPACE_PREVIEW'
        &&array_keys($payload)===['action','anchor','collection','payer_document']
        &&is_int($payload['anchor'])&&is_array($payload['collection'])&&is_string($payload['payer_document'])) {
        JsonResponse::send((new \Prisma\Sif\Service\ManualWorkspaceSharedCollection())->preview(
            $sif,$observeLegacy('web'),$config,$actor,$payload['anchor'],$payload['collection'],$payload['payer_document']),200);
        return;
    }
    if (($payload['action']??null)==='CONFIRM_SHARED_WORKSPACE_COLLECTION') {
        JsonResponse::send(['ok'=>true]+(new \Prisma\Sif\Service\ManualWorkspaceSharedCollection())->execute(
            $sif,ConnectionFactory::makeLegacy($config),$config,$actor,$payload),200);
        return;
    }
    if (($payload['action']??null)==='SHARED_WORKSPACE_RECOVER_PROJECTION'
        &&array_keys($payload)===['action','command_id']&&is_string($payload['command_id'])) {
        if((!\Prisma\Sif\Service\ManualWorkspaceSharedCollection::TERMINAL_RELEASED&&!\Prisma\Sif\Service\ManualLinkedRuntime::active('RECOVERY',true))
            ||getenv('SIF_MANUAL_SHARED_WORKSPACE_PROJECTION_ENABLED')!=='1')throw SifException::unavailable('Shared projection recovery disabled');
        $writerConfig=\Prisma\Sif\Service\Uc002WebPaymentProjectionRuntime::writerConfig($config);
        JsonResponse::send(['ok'=>true]+(new \Prisma\Sif\Service\ManualWorkspaceSharedCollection())->recoverProjection(
            $sif,ConnectionFactory::makeLegacy($writerConfig),$config,$actor,$payload['command_id']),200);
        return;
    }
    // Actor-bound durable recovery is available even after write flags
    // are switched OFF. No invoice or payment can be emitted by STATUS.
    if (($payload['action']??null)==='LINKED_COLLECTION_STATUS'
        && array_keys($payload)===['action','command_id'] && is_string($payload['command_id'])) {
        $status=(new \Prisma\Sif\Service\ManualLinkedCollectionCommand())->status($sif,$config,$actor,$payload['command_id']);
        if($status['status']==='OUTCOME_UNCERTAIN'){
            try{$status=(new \Prisma\Sif\Service\ManualWorkspaceSharedCollection())->status($sif,$config,$actor,$payload['command_id']);}
            catch(SifException $e){if($e->getCode()!==403)throw $e;}
        }
        JsonResponse::send($withFiscalResult(['ok'=>true]+$status),200);
        return;
    }
    if (array_keys($payload)===['action']&&$payload['action']==='LINKED_COLLECTION_RECENT') {
        $commands=(new \Prisma\Sif\Service\ManualLinkedCollectionCommand())->recent($sif,$config,$actor);
        try{$commands=array_merge($commands,(new \Prisma\Sif\Service\ManualWorkspaceSharedCollection())->recent($sif,$config,$actor));}
        catch(SifException $e){if($e->getCode()!==403)throw $e;}
        JsonResponse::send(['ok'=>true,'commands'=>$commands],200);
        return;
    }
    if (array_keys($payload)===['action']&&$payload['action']==='UC004_WORKSPACE_RECENT') {
        JsonResponse::send(['ok'=>true,'commands'=>(new \Prisma\Sif\Service\ManualWorkspaceUc004Command())->recent($sif,$config,$actor)],200);
        return;
    }
    if (($payload['action']??null)==='UC004_WORKSPACE_STATUS'
        &&array_keys($payload)===['action','command_id']&&is_string($payload['command_id'])) {
        JsonResponse::send($withFiscalResult((new \Prisma\Sif\Service\ManualWorkspaceUc004Command())->status($sif,$config,$actor,$payload['command_id'])),200);
        return;
    }
    if (array_keys($payload)===['action']&&$payload['action']==='UC023_WORKSPACE_RECENT') {
        JsonResponse::send(['ok'=>true,'commands'=>(new \Prisma\Sif\Service\ManualWorkspaceUc023Command())
            ->recent($sif,$config,$actor)],200);
        return;
    }
    if (($payload['action']??null)==='UC023_WORKSPACE_STATUS'
        && array_keys($payload)===['action','command_id'] && is_string($payload['command_id'])) {
        JsonResponse::send($withFiscalResult((new \Prisma\Sif\Service\ManualWorkspaceUc023Command())
            ->status($sif,$config,$actor,$payload['command_id'])),200);
        return;
    }
    if (($payload['action']??null)==='UC023_WORKSPACE_POSTCOMMIT_RECOVERY'
        && array_keys($payload)===['action','command_id'] && is_string($payload['command_id'])) {
        JsonResponse::send($withFiscalResult((new \Prisma\Sif\Service\ManualWorkspaceUc023Command())
            ->recoverPostcommit($sif,$config,$actor,$payload['command_id'])),200);
        return;
    }
    if (in_array($payload['action']??null,['UC004_WORKSPACE_PREVIEW','UC023_LATER_WORKSPACE_PREVIEW'],true)
        && array_keys($payload)===['action','anchor','collection','billing']
        && is_int($payload['anchor'])&&is_array($payload['collection'])&&is_array($payload['billing'])) {
        $web=$observeLegacy('web');
        $intra=$observeLegacy('intranet');
        $collection=\Prisma\Sif\Service\ManualLinkedSettlementPolicy::request($payload['collection']);
        if($payload['action']==='UC004_WORKSPACE_PREVIEW'){
            if($collection!==['mode'=>'NONE'])throw SifException::validation('UC004 does not accept a collection');
            $result=(new \Prisma\Sif\Service\ManualWorkspaceUc004Command())->preview(
                $sif,$web,$intra,$config,$actor,$payload['anchor'],$payload['billing']);
        }else{
            $result=(new \Prisma\Sif\Service\ManualWorkspaceLaterInstallmentPreview())->preview(
                $sif,$web,$intra,$config,$actor,$payload['anchor'],$collection,$payload['billing']);
        }
        JsonResponse::send($withMailDraft($result,$payload['action']==='UC004_WORKSPACE_PREVIEW'?'v10':'v9'),200);
        return;
    }
    if (($payload['action']??null)==='UC023_WORKSPACE_PREVIEW'
        && array_keys($payload)===['action','anchor','collection','billing']
        && is_int($payload['anchor'])&&is_array($payload['collection'])&&is_array($payload['billing'])) {
        JsonResponse::send($withMailDraft((new \Prisma\Sif\Service\ManualWorkspaceUc023Command())->preview(
            $sif,$observeLegacy('web'),$observeLegacy('intranet'),
            $config,$actor,$payload['anchor'],$payload['collection'],$payload['billing'])),200);
        return;
    }
    if (($payload['action']??null)==='CHECK_BANK_REFERENCE') {
        if(!$dev)throw SifException::unavailable('Manual bank reference check is DEV-only');
        JsonResponse::send((new ManualWorkspaceIndependentIssueService())->checkBankReference($sif,$config,$actor,$payload),200);
        return;
    }
    if ($dev && in_array($action,\Prisma\Sif\Service\ManualIndependentTransferService::ACTIONS,true)) {
        JsonResponse::send(\Prisma\Sif\Service\ManualIndependentTransferService::handle($sif,$config,$actor,$payload),200);return;
    }
    if ($dev && in_array($action,['TPV_COLLECTION_START','TPV_COLLECTION_STATUS','TPV_COLLECTION_LOOKUP'],true)) {
        $keys=match($action){'TPV_COLLECTION_START'=>['action','invoice_uuid','command_id','amount','confirmed'],'TPV_COLLECTION_LOOKUP'=>['action','invoice_number'],default=>['action','invoice_uuid','command_id']};
        if(array_keys($payload)!==$keys)throw SifException::validation('Invalid independent TPV collection command');
        $actor=(new \Prisma\Sif\Service\InternalInvoiceIssueScopeResolver($config['invoice_issue']['write_roles']))->resolve($actor);
        JsonResponse::send(\Prisma\Sif\Service\ManualIndependentTpvService::collection($sif,$actor,$payload,$config),200);return;
    }
    if($dev && $action==='TPV_ISSUE_RETRY' && array_keys($payload)===['action','command_id'] && is_string($payload['command_id'])){
        $resolved=(new \Prisma\Sif\Service\InternalInvoiceIssueScopeResolver($config['invoice_issue']['write_roles']))->resolve($actor);
        JsonResponse::send(\Prisma\Sif\Service\ManualIndependentTpvService::retryIssue($sif,strtolower($payload['command_id']),$resolved['actor_id']),200);return;
    }
    if($dev && $action==='CLOSE_ISSUE'){
        if(array_keys($payload)!==['action','command_id'] || !is_string($payload['command_id']))
            throw SifException::validation('Invalid independent issue closure command');
        $resolved=(new \Prisma\Sif\Service\InternalInvoiceIssueScopeResolver($config['invoice_issue']['write_roles']))->resolve($actor);
        JsonResponse::send(\Prisma\Sif\Service\ManualIndependentIssueClosure::close($sif,$config,$resolved,strtolower($payload['command_id'])),200);return;
    }
    // Entity-dependent actions still need the authorized DEV source.
    // Recovery and delivery use the immutable SIF record; an unavailable
    // INTRA entity reader must not prevent reconciling an uncertain issue.
    $intra=ManualWorkspaceIndependentIssueService::requiresEntityConnection($payload)
        ? (in_array($action,['PREVIEW','LOOKUP_RECEIPT'],true)
            ? $observeLegacy('intranet') : ConnectionFactory::makeLegacyIntranet($config)) : null;
    $native=\Prisma\Sif\Service\ManualIndependentTpvService::class;
    $normal=fn()=>(new ManualWorkspaceIndependentIssueService())->handle($sif,$intra,$config,$actor,$payload);
    $mode=$payload['draft']['receipt']['mode']??null;
    $command=$payload['command_id']??null;
    if($dev && is_string($command) && in_array($action,['PREVIEW','ISSUE','STATUS'],true)){
        $resolved=(new \Prisma\Sif\Service\InternalInvoiceIssueScopeResolver($config['invoice_issue']['write_roles']))->resolve($actor);
        $run=function()use($sif,$intra,$config,$resolved,$payload,$native,$normal,$mode,$command,$action):array{
            $closed=\Prisma\Sif\Service\ManualIndependentIssueClosure::closed($sif,strtolower($command),$resolved['actor_id']);
            if($closed!==null){
                if($action==='STATUS')return $closed;
                throw SifException::conflict('Independent invoice command is permanently closed');
            }
            if($action==='STATUS'){
                $status=$native::issueStatus($sif,strtolower($command),$resolved['actor_id']);
                if($status!==null&&$status['status']!=='TPV_SETTLED')return $status;
            }
            if(in_array($mode,['TPV_INTENT','TPV_HISTORICAL'],true)&&in_array($action,['PREVIEW','ISSUE'],true)){
                $keys=$action==='PREVIEW'?['action','command_id','draft']:['action','command_id','draft','expected_fingerprint','confirmed_fiscal_snapshot','bank_reviewed'];
                if(array_keys($payload)!==$keys)throw SifException::validation('Invalid TPV confirmation shape');
                if($mode==='TPV_HISTORICAL')return (new \Prisma\Sif\Service\ManualIndependentHistoricalTpvService())->prepareAuthorized($sif,$intra,ConnectionFactory::makeLegacyHistory($config),$config,$resolved,$payload);
                return (new $native())->prepare($sif,$intra,$config,$resolved,$payload);
            }
            if($action==='ISSUE'&&$native::hasIssueIntent($sif,strtolower($command)))throw SifException::conflict('Original TPV command already reserved');
            return $normal();
        };
        $result=in_array($action,['ISSUE','STATUS'],true)?$native::withCommand($sif,strtolower($command),$run):$run();
    }else $result=$normal();
    JsonResponse::send($result,200);
} catch (SifException $error) {
    $reference=bin2hex(random_bytes(8));
    $status=(int)$error->getCode();
    if($status<400||$status>599)$status=500;
    $cause=$error;
    while(!$cause instanceof \PDOException&&$cause->getPrevious()!==null)$cause=$cause->getPrevious();
    $source=basename($cause->getFile());
    $errno=$cause instanceof \PDOException?(int)($cause->errorInfo[1]??0):0;
    // SifException::conflict() reports its factory line; capture only the
    // call-site basename/line as well, never the trace arguments or message.
    $origin=$cause->getTrace()[0]??[];
    error_log(sprintf('SIF_MANUAL_WORKSPACE_FAILURE ref=%s action=%s phase=%s http=%d type=%s mysql_errno=%d source=%s:%d origin=%s:%d',
        $reference,is_string($action??null)&&preg_match('/^[A-Za-z][A-Za-z0-9_]{0,59}$/D',$action)?strtoupper($action):'ADMISSION',$phase,
        $status,get_class($cause),$errno,$source,$cause->getLine(),
        basename((string)($origin['file']??'-')),(int)($origin['line']??0)));
    JsonResponse::send(['ok'=>false,'error'=>$status>=500?'Manual invoice service unavailable':$error->getMessage(),
        'reference'=>$reference],$status);
} catch (\Throwable $error) {
    // No DB/table names, credentials, paths or native exception messages.
    $reference=bin2hex(random_bytes(8));
    $cause=$error;
    while(!$cause instanceof \PDOException&&$cause->getPrevious()!==null)$cause=$cause->getPrevious();
    $status=$cause instanceof \PDOException?503:500;
    $errno=$cause instanceof \PDOException?(int)($cause->errorInfo[1]??0):0;
    error_log(sprintf('SIF_MANUAL_WORKSPACE_ERROR ref=%s action=%s phase=%s http=%d type=%s mysql_errno=%d source=%s:%d',
        $reference,is_string($action??null)&&preg_match('/^[A-Za-z][A-Za-z0-9_]{0,59}$/D',$action)?strtoupper($action):'ADMISSION',$phase,
        $status,get_class($cause),$errno,basename($cause->getFile()),$cause->getLine()));
    JsonResponse::send(['ok'=>false,'error'=>'Manual invoice service unavailable','reference'=>$reference],$status);
}
