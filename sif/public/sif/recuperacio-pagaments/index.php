<?php
declare(strict_types=1);

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\IncidentPanelSession;
use Prisma\Sif\Http\PrivatePaymentRecoveryAccess;
use Prisma\Sif\Service\PrivatePaymentRecoveryService;
use Prisma\Sif\Service\ManualIndependentHistoricalTpvService;
use Prisma\Sif\Service\ManualIndependentHistoricalAuthorization;
use Prisma\Sif\Service\ManualExternalTpvReceipt;
use Prisma\Sif\Service\ManualExternalTpvInvoiceReceipt;
use Prisma\Sif\Service\ManualExternalTpvFirstIssue;
use Prisma\Sif\Service\CourseIntentDiagnosticReason;
use Prisma\Sif\Service\PanelLaunchAuthenticator;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\ManualWorkspaceHistoricalReceiptCommand;
use Prisma\Sif\Service\ManualLinkedRuntime;

header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; script-src 'none'; style-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");
$e = static fn(mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
try {
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $session = new IncidentPanelSession((string) ($config['panel']['session_name'] ?? 'SIFPANELSESSID'));
    $session->start();
    // A signed direct launch is separate from all session-CSRF business actions.
    // Hints only populate editable fields; cannot validate a fiscal recipient,
    // a receipt, a commercial case or an amount.
    if(($_SERVER['REQUEST_METHOD']??'')==='POST'&&isset($_POST['signature'])&&!isset($_POST['action'])){
        $panel=$config['panel']??[];
        $launched=(new PanelLaunchAuthenticator(ConnectionFactory::make($config),new InternalApiRequestRepository(),
            (string)($panel['launch_key_id']??''),(string)($panel['launch_secret']??''),(int)($panel['max_clock_skew_seconds']??120)))
            ->authenticate($_POST,'/sif/recuperacio-pagaments/');
        PrivatePaymentRecoveryAccess::assertAllowed($launched+['authenticated_at'=>time()]);
        $session->establish($launched);
        unset($_SESSION['sif_private_payment_recovery_preview']);
        $hint=[];
        foreach(['order'=>'/^[0-9]{4}[A-Za-z0-9]{0,8}$/D','kind'=>'/^(CURS|PACK|GRUP|REGAL|USOC)$/D','anchor'=>'/^[1-9][0-9]{0,9}$/D','idpag'=>'/^(0|[1-9][0-9]{0,9})$/D'] as $name=>$pattern){
            $v=$_POST['hint_'.$name]??null;
            if(is_string($v)&&preg_match($pattern,$v))$hint[$name]=$v;
        }
        $_SESSION['sif_private_recovery_hints']=$hint;
        header('Location: /sif/recuperacio-pagaments/#'.(($hint['kind']??'')==='CURS'?'linked-external':'first-external'),true,303);
        return;
    }
    $actor = $session->actor();
    PrivatePaymentRecoveryAccess::assertAllowed($actor);
    $csrf = $session->csrfToken();
} catch (Throwable) {
    http_response_code(403);
    echo 'Accés no autoritzat. Obre el panell SIF des de la intranet.';
    return;
}

$rows = []; $message = ''; $preview = null; $externalOrder = null; $receiptReview=null;
$hints=$_SESSION['sif_private_recovery_hints']??[];unset($_SESSION['sif_private_recovery_hints']);
$kind = 'idpag'; $value = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        $session->assertCsrf(is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '');
        $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
        $db=ConnectionFactory::make($config);
        $service = new PrivatePaymentRecoveryService($db, $actor);
        if ($action === 'search') {
            unset($_SESSION['sif_private_payment_recovery_preview']);
            $kind = is_string($_POST['kind'] ?? null) ? $_POST['kind'] : '';
            $value = is_string($_POST['value'] ?? null) ? trim($_POST['value']) : '';
            $rows = $service->search($kind, $value);
            if ($rows === []) $message = 'No s’han trobat intents.';
        } elseif ($action === 'preview') {
            unset($_SESSION['sif_private_payment_recovery_preview']);
            $order = is_string($_POST['order'] ?? null) ? $_POST['order'] : '';
            if (!$service->recover($order, true)) throw SifException::conflict('Selected refused bank order changed');
            $rows = $service->search('order', $order);
            $preview = ['order' => $order, 'token' => bin2hex(random_bytes(32)), 'expires' => time()+300,
                'actor' => $actor['actor_id'], 'mode' => 'signed'];
            $_SESSION['sif_private_payment_recovery_preview'] = $preview;
            $message = 'Prova bancària i comercial correcta. No s’ha modificat cap registre.';
        } elseif ($action === 'external_form' || $action === 'external_preview') {
            unset($_SESSION['sif_private_payment_recovery_preview']);
            $order = is_string($_POST['order'] ?? null) ? $_POST['order'] : '';
            $rows = $service->search('order', $order);
            if (count($rows) !== 1 || !PrivatePaymentRecoveryService::externalCandidate($rows[0])) {
                throw SifException::conflict('Selected order is not an external bank verification candidate');
            }
            if ($action === 'external_form') {
                $externalOrder = $order;
            } else {
                $proof = [
                    'ds_order' => $order,
                    'bank_verified_unpaid' => ($_POST['bank_unpaid'] ?? null) === '1',
                    'bank_final_closed' => ($_POST['bank_closed'] ?? null) === '1',
                    'bank_reference' => is_string($_POST['bank_reference'] ?? null) ? trim($_POST['bank_reference']) : '',
                    'evidence_sha256' => is_string($_POST['evidence_sha256'] ?? null) ? strtolower(trim($_POST['evidence_sha256'])) : '',
                    'verified_at' => is_string($_POST['verified_at'] ?? null) ? trim($_POST['verified_at']) : '',
                ];
                if (!$service->recoverExternallyVerified($order, $proof, true)) {
                    throw SifException::conflict('Selected refused bank order changed');
                }
                $preview = ['order' => $order, 'token' => bin2hex(random_bytes(32)), 'expires' => time()+300,
                    'actor' => $actor['actor_id'], 'mode' => 'external', 'proof' => $proof];
                $_SESSION['sif_private_payment_recovery_preview'] = $preview;
                $message = 'Comprovacions SIF correctes amb la prova bancària declarada. No s’ha modificat cap registre.';
            }
        } elseif ($action === 'linked_external_preview') {
            unset($_SESSION['sif_private_payment_recovery_preview']);
            $proof=[];
            foreach(['ds_order','recipient_nif','operation_reference','amount','movement_date','merchant_code','terminal','bank_reference','bank_hash','commercial_hash','verified_at'] as $field)
                $proof[$field]=is_string($_POST[$field]??null)?trim($_POST[$field]):'';
            foreach(['inscription_id','idpag'] as $field){
                $raw=is_string($_POST[$field]??null)?$_POST[$field]:'';
                if(!preg_match('/^[1-9][0-9]{0,9}$/D',$raw))throw SifException::validation('Invalid original enrollment');
                $proof[$field]=(int)$raw;
            }
            $proof['bank_settled']=($_POST['bank_settled']??null)==='1';
            $proof['commercial_confirmed']=($_POST['commercial_confirmed']??null)==='1';
            $result=ManualExternalTpvReceipt::register($db,ConnectionFactory::makeLegacy($config),ConnectionFactory::makeLegacyHistory($config),$config,$actor,$proof,false);
            if($result['status']==='ELIGIBLE'&&!$result['execution_available']){
                $message='Rebut elegible. El registre econòmic no està habilitat en aquest entorn.';
            }else{
                $preview=['order'=>$proof['ds_order'],'token'=>bin2hex(random_bytes(32)),'expires'=>time()+300,
                    'actor'=>$actor['actor_id'],'mode'=>'linked_external','proof'=>$proof,'result'=>$result];
                $_SESSION['sif_private_payment_recovery_preview']=$preview;
                $message=$result['status']==='REGISTERED'?'El cobrament ja existeix. Només es recuperarà la projecció pendent, si n’hi ha.':'Rebut elegible. Encara no s’ha registrat cap cobrament.';
            }
        } elseif ($action === 'first_external_review') {
            unset($_SESSION['sif_private_payment_recovery_preview']);
            $order=is_string($_POST['order']??null)?trim($_POST['order']):'';
            $receiptReview=ManualExternalTpvFirstIssue::reviewExisting($db,$config,$actor,$order);
        } elseif ($action === 'assignment_repair_preview') {
            unset($_SESSION['sif_private_payment_recovery_preview']);
            $order=is_string($_POST['order']??null)?trim($_POST['order']):'';
            $raw=is_string($_POST['anchor']??null)?$_POST['anchor']:'';
            if(!preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$order)||!preg_match('/^[1-9][0-9]{0,9}$/D',$raw))
                throw SifException::validation('Original receipt and anchor required');
            $receiptReview=ManualExternalTpvFirstIssue::reviewExisting($db,$config,$actor,$order);
            // The native historical owner independently discovers every lot
            // and existing fiscal pointer. No operator can choose invoice deltas.
            $result=(new ManualWorkspaceHistoricalReceiptCommand())->preview($db,ConnectionFactory::makeLegacy($config),$config,$actor,(int)$raw,$order);
            if(($result['uuid_payment']??null)!==$receiptReview['uuid_payment']&&isset($result['uuid_payment']))
                throw SifException::conflict('Original historical receipt differs');
            $repairResult=$result;
            if(($result['execution_available']??false)===true&&is_array($result['candidate']??null)&&!empty($result['allocations'])){
                $preview=['order'=>$order,'token'=>bin2hex(random_bytes(32)),'expires'=>time()+300,'actor'=>$actor['actor_id'],
                    'mode'=>'assignment_repair','result'=>$result,'proof'=>['candidate'=>$result['candidate'],'uuid_payment'=>$receiptReview['uuid_payment']]];
                $_SESSION['sif_private_payment_recovery_preview']=$preview;
                $message='Assignacions fiscals que falten acreditades. No s’ha modificat cap registre.';
            }else $message='No hi ha una correcció automàtica autoritzada o el terminal continua desactivat. No s’ha alterat el cobrament.';
        } elseif ($action === 'assignment_repair_status') {
            unset($_SESSION['sif_private_payment_recovery_preview']);
            $id=is_string($_POST['command_id']??null)?trim($_POST['command_id']):'';
            $repairResult=(new ManualWorkspaceHistoricalReceiptCommand())->status($db,$config,$actor,$id);
            $message=($repairResult['status']??null)==='HISTORICAL_RECEIPT_COMMITTED'?'Assignacions del rebut original verificades.':'Resultat no acreditat: no repeteixis una comanda incerta.';
        } elseif ($action === 'first_external_preview') {
            unset($_SESSION['sif_private_payment_recovery_preview']);
            $proof=[];
            foreach(['kind','delivery','ds_order','recipient_nif','operation_reference','amount','movement_date','merchant_code','terminal','bank_reference','bank_hash','commercial_hash','verified_at','payer_type','payer_hash'] as $field)
                $proof[$field]=is_string($_POST[$field]??null)?trim($_POST[$field]):'';
            foreach(['anchor','idpag'] as $field){
                $raw=is_string($_POST[$field]??null)?$_POST[$field]:'';
                if(!preg_match('/^(?:0|[1-9][0-9]{0,9})$/D',$raw))throw SifException::validation('Invalid original specialist source');
                $proof[$field]=(int)$raw;
            }
            $proof['bank_settled']=($_POST['bank_settled']??null)==='1';
            $proof['commercial_confirmed']=($_POST['commercial_confirmed']??null)==='1';
            foreach(['billing','split'] as $field){
                $raw=is_string($_POST[$field]??null)?trim($_POST[$field]):'';
                if(strlen($raw)>20000)throw SifException::validation('Original billing or partition too long');
                $proof[$field]=$raw===''?[]:json_decode($raw,true,32,JSON_THROW_ON_ERROR);
            }
            if(($_POST['billing_mode']??null)==='MULTIFISCAL'){
                if($proof['billing']!==[])throw SifException::validation('Multiple recipients require their original fiscal snapshots');
                $operation=is_string($_POST['operation_uuid']??null)?trim($_POST['operation_uuid']):'';
                if($operation==='')$operation=\Prisma\Sif\Service\ManualExternalTpvMultifiscalReceipt::discoverOperation($db,$proof['kind'],$proof['idpag']);
                $proof['billing']=['mode'=>'MULTIFISCAL','uuid_operation'=>$operation];
            }
            $result=ManualExternalTpvFirstIssue::register($db,ConnectionFactory::makeLegacy($config),ConnectionFactory::makeLegacyIntranet($config),ConnectionFactory::makeLegacyHistory($config),$config,$actor,$proof,false);
            $preview=['order'=>$proof['ds_order'],'token'=>bin2hex(random_bytes(32)),'expires'=>time()+300,
                'actor'=>$actor['actor_id'],'mode'=>'first_external','proof'=>$proof,'result'=>$result];
            if(!$result['execution_available'])$message='Proposta verificada; l’emissió o el registre no estan habilitats en aquest entorn.';
            else{
                $_SESSION['sif_private_payment_recovery_preview']=$preview;
                $message=$result['status']==='REGISTERED'?'Ja hi ha factura i cobrament. Només es recuperarà la projecció pendent.':'Proposta fiscal del cobrament acreditat. Encara no s’ha emès cap factura ni registrat cap moviment.';
            }
        } elseif ($action === 'specialist_external_preview') {
            unset($_SESSION['sif_private_payment_recovery_preview']);
            $proof=[];
            foreach(['invoice_uuid','ds_order','recipient_nif','operation_reference','amount','movement_date','merchant_code','terminal','bank_reference','bank_hash','commercial_hash','verified_at','payer_type','payer_hash'] as $field)
                $proof[$field]=is_string($_POST[$field]??null)?trim($_POST[$field]):'';
            $proof['bank_settled']=($_POST['bank_settled']??null)==='1';
            $proof['commercial_confirmed']=($_POST['commercial_confirmed']??null)==='1';
            $raw=is_string($_POST['split']??null)?trim($_POST['split']):'';
            if(strlen($raw)>20000)throw SifException::validation('Repartiment massa llarg');
            $proof['split']=$raw===''?[]:json_decode($raw,true,32,JSON_THROW_ON_ERROR);
            $result=ManualExternalTpvInvoiceReceipt::register($db,ConnectionFactory::makeLegacy($config),ConnectionFactory::makeLegacyHistory($config),$config,$actor,$proof,false);
            if(!$result['execution_available'])$message='Rebut verificat. El registre econòmic no està habilitat en aquest entorn.';
            else{
                $preview=['order'=>$proof['ds_order'],'token'=>bin2hex(random_bytes(32)),'expires'=>time()+300,'actor'=>$actor['actor_id'],'mode'=>'specialist_external','proof'=>$proof,'result'=>$result];
                $_SESSION['sif_private_payment_recovery_preview']=$preview;
                $message=$result['status']==='REGISTERED'?'Ja registrat; només es recuperarà la projecció pendent.':'Rebut elegible. No s’ha modificat cap registre.';
            }
        } elseif ($action === 'historical_preview') {
            unset($_SESSION['sif_private_payment_recovery_preview']);
            $proof=[];
            foreach(['ds_order','invoice_uuid','recipient_nif','operation_reference','amount','movement_date','merchant_code','terminal','bank_reference','bank_hash','commercial_hash','verified_at'] as $field)
                $proof[$field]=is_string($_POST[$field]??null)?trim($_POST[$field]):'';
            $proof['bank_settled']=($_POST['bank_settled']??null)==='1';
            $proof['commercial_confirmed']=($_POST['commercial_confirmed']??null)==='1';
            $mode='historical';
            if($proof['invoice_uuid']===''){
                $mode='historical_authorization';unset($proof['invoice_uuid']);
                $proof['no_original_document']=($_POST['no_original_document']??null)==='1';
                $proof['service_completed']=($_POST['service_completed']??null)==='1';
                $proof['service_date']=is_string($_POST['service_date']??null)?trim($_POST['service_date']):'';
                $result=(new ManualIndependentHistoricalAuthorization())->authorize($db,ConnectionFactory::makeLegacyIntranet($config),ConnectionFactory::makeLegacyHistory($config),$actor,$proof,false);
            }else $result=(new ManualIndependentHistoricalTpvService())->reconcile($db,$actor,$proof,false);
            if($result['status']==='AUTHORIZED')$message='Cobrament ja autoritzat. Pots utilitzar el DS_ORDER a Factura manual.';
            elseif($result['status']==='CONSUMED')$message='Aquest cobrament ja té una factura emesa.';
            elseif($result['status']==='RECONCILED')$message='Aquest cobrament ja està conciliat amb la factura indicada.';
            else{
                $preview=['order'=>$proof['ds_order'],'token'=>bin2hex(random_bytes(32)),'expires'=>time()+300,
                    'actor'=>$actor['actor_id'],'mode'=>$mode,'proof'=>$proof,'result'=>$result];
                $_SESSION['sif_private_payment_recovery_preview']=$preview;
                $message='Cobrament elegible segons les comprovacions i les evidències declarades. Encara no s’ha modificat res.';
            }
        } elseif ($action === 'apply') {
            $saved = $_SESSION['sif_private_payment_recovery_preview'] ?? null;
            unset($_SESSION['sif_private_payment_recovery_preview']);
            $token = is_string($_POST['token'] ?? null) ? $_POST['token'] : '';
            $order = is_string($_POST['order'] ?? null) ? $_POST['order'] : '';
            if (!is_array($saved) || ($saved['expires'] ?? 0) < time()
                || ($saved['actor'] ?? null) !== $actor['actor_id']
                || ($saved['order'] ?? null) !== $order
                || !hash_equals((string) $saved['token'], $token)
                || ($_POST['confirm'] ?? null) !== '1') {
                throw SifException::forbidden('Recovery confirmation expired');
            }
            $ok = match ($saved['mode'] ?? null) {
                'signed' => $service->recover($order, false),
                'external' => $service->recoverExternallyVerified($order, $saved['proof'] ?? [], false),
                'assignment_repair' => (($repairResult=ManualLinkedRuntime::privateHistoricalAssignment($config,$db,$actor,
                    static fn()=>(new ManualWorkspaceHistoricalReceiptCommand())->execute($db,ConnectionFactory::makeLegacy($config),$config,$actor,
                        $saved['proof']['candidate']+['confirmed'=>true])))['status']??null)==='HISTORICAL_RECEIPT_COMMITTED'
                        &&($repairResult['uuid_payment']??null)===$saved['proof']['uuid_payment'],
                'first_external' => in_array(($firstResult=ManualExternalTpvFirstIssue::register($db,ConnectionFactory::makeRedsysProjectionWriter($config),ConnectionFactory::makeLegacyIntranet($config),ConnectionFactory::makeLegacyHistory($config),$config,$actor,$saved['proof']??[],true,$saved['result']['fingerprint']??null))['status'],['PROJECTED','REGISTERED_PENDING_PROJECTION'],true),
                'specialist_external' => in_array(($specialistResult=ManualExternalTpvInvoiceReceipt::register($db,ConnectionFactory::makeRedsysProjectionWriter($config),ConnectionFactory::makeLegacyHistory($config),$config,$actor,$saved['proof']??[],true,$saved['result']['fingerprint']??null))['status'],['PROJECTED','REGISTERED_PENDING_PROJECTION'],true),
                'linked_external' => ManualExternalTpvReceipt::register($db,ConnectionFactory::makeRedsysProjectionWriter($config),ConnectionFactory::makeLegacyHistory($config),$config,$actor,$saved['proof']??[],true,$saved['result']['fingerprint']??null)['status']==='PROJECTED',
                'historical_authorization' => in_array((new ManualIndependentHistoricalAuthorization())->authorize($db,ConnectionFactory::makeLegacyIntranet($config),ConnectionFactory::makeLegacyHistory($config),$actor,$saved['proof']??[],true)['status'],['AUTHORIZED','CONSUMED'],true),
                'historical' => (new ManualIndependentHistoricalTpvService())->reconcile($db,$actor,$saved['proof']??[],true)['status']==='RECONCILED',
                default => false,
            };
            if (!$ok) throw SifException::conflict('Selected refused bank order changed');
            $message = ($saved['mode']??null)==='specialist_external'?((($specialistResult['status']??null)==='REGISTERED_PENDING_PROJECTION')?'Cobrament conciliat al SIF. Resum WEB pendent; recupera el mateix rebut quan el projector estigui disponible.':'Cobrament extern conciliat amb la factura existent. No s’ha fet un càrrec nou ni emès una factura.'):(($saved['mode']??null)==='linked_external'?'Cobrament registrat i projectat. Torna a Factura manual, cerca de nou la inscripció i selecciona Registrar un TPV amb el DS_ORDER exacte. No s’ha fet cap càrrec nou ni emès cap factura.':(($saved['mode']??null)==='historical_authorization'?'Autorització custodiada. Continua a Factura manual amb el DS_ORDER exacte. No s’ha creat cap factura ni cobrament.':(($saved['mode']??null)==='historical'?(($saved['result']['will_issue']??false)?'Cobrament conciliat i factura emesa a partir de la proposta fiscal original.':'Cobrament conciliat amb la factura independent. No s’ha emès una factura nova.'):'Intent retirat. Es conserva l’evidència. Es pot preparar una nova comanda subjecta a les validacions del circuit original.')));
            if(($saved['mode']??null)==='first_external')$message='Factures: '.implode(', ',$firstResult['invoices']??[$firstResult['uuid_factura']]).' · cobrament '.$firstResult['uuid_payment'].' confirmats al SIF. '.(($firstResult['status']??null)==='PROJECTED'?'Projecció completada.':'Projecció pendent; recupera el mateix DS_ORDER.').' No s’ha fet un càrrec nou. Correu: '.($firstResult['mail']['status']??'No sol·licitat').'.';
            if(($saved['mode']??null)==='assignment_repair')$message='Assignació històrica acreditada i recuperada. Es conserva el CHARGE i la factura original; no s’ha tornat a cobrar.';
            if(!in_array($saved['mode']??null,['historical_authorization','linked_external','specialist_external','first_external','assignment_repair'],true))$rows = $service->search('order', $order);
        } else {
            throw SifException::validation('Unknown recovery action');
        }
    } catch (Throwable $error) {
        $reference = bin2hex(random_bytes(8));
        $reason = $error instanceof SifException
            ? CourseIntentDiagnosticReason::fromMessage($error->getMessage()) : 'RUNTIME_FAILURE';
        error_log('SIF_PRIVATE_PAYMENT_RECOVERY_FAILED trace='.$reference.' reason='.$reason);
        $message = 'No s’ha pogut acreditar el resultat de l’acció. Consulta de nou l’ordre abans de reintentar. Motiu: '.$reason.'. Referència: '.$reference;
        $preview = null;
        unset($_SESSION['sif_private_payment_recovery_preview']);
    }
}
?>
<!doctype html>
<html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Recuperació de pagaments | SIF PrisMa</title><link rel="stylesheet" href="../incidencies/style.css"></head>
<body><header class="topbar"><strong>SIF PrisMa / Recuperació de pagaments</strong><a href="../incidencies/">Tornar al panell SIF</a></header>
<main class="shell">
<section class="panel"><h1>Recuperació de pagaments</h1>
<p>Accés privat · DEV. Consulta per IDPAG o DS_ORDER. Recuperació de denegacions signades i intents caducats amb comprovació bancària externa explícita, inclosos els TPV independents de factura manual. Els resultats contradictoris requereixen revisió.</p>
<form method="post" class="action-card">
<input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="action" value="search">
<label>Cercar per <select name="kind"><option value="idpag" <?= $kind==='idpag'?'selected':'' ?>>IDPAG</option><option value="order" <?= $kind==='order'?'selected':'' ?>>DS_ORDER</option></select></label>
<label>Identificador <input name="value" required maxlength="12" value="<?= $e($value) ?>"></label>
<button class="button primary" type="submit">Cercar</button></form>
<p role="status"><?= $e($message) ?></p></section>
<?php if ($rows !== []): ?>
<section class="panel"><h2>Intents trobats</h2><div class="table-wrap"><table>
<thead><tr><th>DS_ORDER</th><th>IDPAG</th><th>Origen</th><th>Import</th><th>Intent</th><th>Banc</th><th>Signatura</th><th>Cobraments / cua / claims</th><th>Retirada</th><th>Acció</th></tr></thead><tbody>
<?php foreach ($rows as $row): ?>
<tr><td><?= $e($row['DS_ORDER']) ?></td><td><?= $e($row['IDPAG']) ?></td><td><?= $e($row['SOURCE_TYPE']) ?></td>
<td><?= $e($row['EXPECTED_AMOUNT'].' '.$row['CURRENCY']) ?></td><td><?= $e($row['INTENT_STATUS']) ?></td>
<td><?= $e(($row['BANK_STATUS'] ?? 'Sense resposta').' '.($row['RESPONSE_CODE'] ?? '')) ?></td>
<td><?= (int) $row['SIGNATURE_VALID']===1?'Vàlida':'No acreditada' ?></td>
<td><?= $e($row['PAYMENT_ROWS'].' / '.$row['QUEUE_ROWS'].' / '.$row['CLAIM_ROWS']) ?></td><td><?= $e($row['RETIREMENT_ROWS']) ?></td>
<td><?php if (PrivatePaymentRecoveryService::candidate($row)): ?>
<form method="post"><input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="action" value="preview"><input type="hidden" name="order" value="<?= $e($row['DS_ORDER']) ?>"><button type="submit" class="button">Verificar recuperació</button></form>
<?php elseif (PrivatePaymentRecoveryService::externalCandidate($row)): ?>
<form method="post"><input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="action" value="external_form"><input type="hidden" name="order" value="<?= $e($row['DS_ORDER']) ?>"><button type="submit" class="button">Aportar verificació bancària</button></form>
<?php else: ?>Consulta / revisió<?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table></div></section><?php endif; ?>
<?php if ($externalOrder !== null): ?>
<section class="panel"><h2>Verificació externa · <?= $e($externalOrder) ?></h2>
<p>Només si has comprovat directament amb Redsys o el banc que l’ordre està tancada definitivament i no s’ha cobrat. Conserva l’evidència en el repositori privat autoritzat. No hi copiïs dades personals, de targeta ni documents bancaris.</p>
<form method="post" class="action-card">
<input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="action" value="external_preview"><input type="hidden" name="order" value="<?= $e($externalOrder) ?>">
<label>Referència privada de l’evidència <input name="bank_reference" required maxlength="180"></label>
<label>SHA-256 de l’evidència custodiada <input name="evidence_sha256" required minlength="64" maxlength="64" pattern="[0-9a-fA-F]{64}"></label>
<label>Data i hora de la verificació (UTC) <input name="verified_at" required maxlength="19" placeholder="AAAA-MM-DD HH:MM:SS"></label>
<label><input type="checkbox" name="bank_unpaid" value="1" required> He verificat que no s’ha produït el cobrament.</label>
<label><input type="checkbox" name="bank_closed" value="1" required> He verificat que l’ordre està definitivament tancada i no pot cobrar-se.</label>
<button type="submit" class="button">Verificar abans de retirar</button></form></section>
<?php endif; ?>
<section id="linked-external" class="panel"><h2>Registrar un TPV extern d’una inscripció</h2>
<p>Per a un curs ordinari cobrat fora del web sense notificació original a PAY. Verifica el rebut liquidat i la seva vinculació amb la matrícula. Custodia les proves fora del formulari; no hi introdueixis dades de targeta.</p>
<form method="post" class="action-card">
<input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="action" value="linked_external_preview">
<label>DS_ORDER <input name="ds_order" required maxlength="12" value="<?= $e($hints['order']??'') ?>"></label>
<label>ID de la inscripció <input name="inscription_id" value="<?= $e(($hints['kind']??'')==='CURS'?($hints['anchor']??''):'') ?>" inputmode="numeric" required pattern="[1-9][0-9]{0,9}"></label>
<label>IDPAG <input name="idpag" inputmode="numeric" required pattern="[1-9][0-9]{0,9}"></label>
<label>NIF fiscal del destinatari <input name="recipient_nif" required maxlength="20"></label>
<label>Referència acreditada de l’operació (la de la factura, si existeix) <input name="operation_reference" required maxlength="80"></label>
<label>Import EUR <input name="amount" required pattern="[0-9]{1,9}[.][0-9]{2}" placeholder="100.00"></label>
<label>Data i hora del cobrament (hora local) <input name="movement_date" required maxlength="19" placeholder="AAAA-MM-DD HH:MM:SS"></label>
<label>Codi de comerç Redsys <input name="merchant_code" required maxlength="20"></label>
<label>Terminal <input name="terminal" required maxlength="20"></label>
<label>Referència bancària única del rebut <input name="bank_reference" required maxlength="120"></label>
<label>SHA-256 de la prova bancària <input name="bank_hash" required pattern="[a-f0-9]{64}" maxlength="64"></label>
<label>SHA-256 de la prova comercial <input name="commercial_hash" required pattern="[a-f0-9]{64}" maxlength="64"></label>
<label>Data i hora de verificació (UTC) <input name="verified_at" required maxlength="19" placeholder="AAAA-MM-DD HH:MM:SS"></label>
<label><input name="bank_settled" type="checkbox" value="1" required> He verificat el cobrament liquidat al compte de PrisMa, sense devolució, amb l’import, la data, el comerç i el terminal indicats.</label>
<label><input name="commercial_confirmed" type="checkbox" value="1" required> La prova comercial vincula aquest rebut a aquesta matrícula i al seu titular fiscal exacte; no té cap altra assignació.</label>
<button type="submit" class="button">Comprovar el rebut i la inscripció</button></form></section>
<section class="panel"><h2>Conciliar un TPV extern amb una factura de PACK, GRUP, USOC, REGAL o UC004</h2>
<p>Per a un rebut liquidat i acreditat, sense notificació original, amb una factura existent i una titularitat comercial verificable. Una autorització per rebut i pagador. No introdueixis dades de targeta.</p>
<form method="post" class="action-card">
<input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="action" value="specialist_external_preview">
<label>DS_ORDER <input name="ds_order" required maxlength="12"></label>
<label>UUID de la factura original <input name="invoice_uuid" required maxlength="36"></label>
<label>NIF fiscal del destinatari <input name="recipient_nif" required maxlength="20"></label>
<label>UUID de l’operació comercial (PACK/GRUP/REGAL), de l’expedient USOC o de la factura UC004 <input name="operation_reference" required maxlength="80"></label>
<label>Tipus de pagador acreditat <select name="payer_type"><option value="PERSON">Persona</option><option value="ENTITY">Entitat</option></select></label>
<label>SHA-256 del document identificatiu normalitzat del pagador <input name="payer_hash" required pattern="[a-f0-9]{64}" maxlength="64"></label>
<label>Repartiment acreditat en cèntims (obligatori per a cobraments parcials de PACK/GRUP/UC004). PACK/GRUP: UUID de factura / ID inscripció; UC004: M:ID o E:ID. <textarea name="split" rows="3" maxlength="20000" placeholder='{"M:123":6000}'></textarea></label>
<label>Import EUR <input name="amount" required pattern="[0-9]{1,9}[.][0-9]{2}" placeholder="100.00"></label>
<label>Data i hora del cobrament (hora local) <input name="movement_date" required maxlength="19" placeholder="AAAA-MM-DD HH:MM:SS"></label>
<label>Codi de comerç Redsys <input name="merchant_code" required maxlength="20"></label>
<label>Terminal <input name="terminal" required maxlength="20"></label>
<label>Referència bancària única del rebut <input name="bank_reference" required maxlength="120"></label>
<label>SHA-256 de la prova bancària <input name="bank_hash" required pattern="[a-f0-9]{64}" maxlength="64"></label>
<label>SHA-256 de la prova comercial <input name="commercial_hash" required pattern="[a-f0-9]{64}" maxlength="64"></label>
<label>Data i hora de verificació (UTC) <input name="verified_at" required maxlength="19" placeholder="AAAA-MM-DD HH:MM:SS"></label>
<label><input name="bank_settled" type="checkbox" value="1" required> He verificat el cobrament liquidat al compte de PrisMa, sense devolució, amb l’import, la data, el comerç i el terminal indicats.</label>
<label><input name="commercial_confirmed" type="checkbox" value="1" required> La prova comercial vincula aquest rebut a a la factura, al pagador acreditat i al repartiment exacte; no té cap altra assignació.</label>
<button type="submit" class="button">Comprovar conciliació</button></form></section>
<section class="panel"><h2>Conciliar cobrament TPV històric independent</h2>
<p>Per a una factura independent emesa abans de cobrar, una proposta fiscal original reservada, o un cobrament sense factura ni proposta original que necessita una nova factura. Rebut real, verificat al banc i als documents de l’operació comercial. Sense matrícules ni altres titularitats. Custodia les proves fora del formulari.</p>
<form method="post" class="action-card">
<input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="action" value="historical_preview">
<label>DS_ORDER <input name="ds_order" required maxlength="12"></label>
<label>UUID de la factura SIF o comanda fiscal original (deixa’l buit només si no n’hi ha cap) <input name="invoice_uuid" maxlength="36"></label>
<label>NIF fiscal del destinatari <input name="recipient_nif" required maxlength="20"></label>
<label>Referència acreditada de l’operació (la de la factura, si existeix) <input name="operation_reference" required maxlength="80"></label>
<label>Import EUR <input name="amount" required pattern="[0-9]{1,9}[.][0-9]{2}" placeholder="100.00"></label>
<label>Data i hora del cobrament (hora local) <input name="movement_date" required maxlength="19" placeholder="AAAA-MM-DD HH:MM:SS"></label>
<label>Codi de comerç Redsys <input name="merchant_code" required maxlength="20"></label>
<label>Terminal <input name="terminal" required maxlength="20"></label>
<label>Referència bancària única del rebut <input name="bank_reference" required maxlength="120"></label>
<label>SHA-256 de la prova bancària <input name="bank_hash" required pattern="[a-f0-9]{64}" maxlength="64"></label>
<label>SHA-256 de la prova comercial <input name="commercial_hash" required pattern="[a-f0-9]{64}" maxlength="64"></label>
<label>Data i hora de verificació (UTC) <input name="verified_at" required maxlength="19" placeholder="AAAA-MM-DD HH:MM:SS"></label>
<label><input name="bank_settled" type="checkbox" value="1" required> He verificat el cobrament liquidat, sense devolució, amb l’import, la data, el comerç i el terminal indicats.</label>
<label><input name="commercial_confirmed" type="checkbox" value="1" required> La prova comercial vincula aquest rebut a aquesta operació independent i al destinatari fiscal exacte; no té cap altra assignació.</label>
<fieldset><legend>Només si no hi ha factura ni proposta original</legend>
<label><input name="no_original_document" type="checkbox" value="1"> He comprovat que no existeix cap factura ni proposta fiscal original, ni cap altra vinculació econòmica del rebut.</label>
<label><input name="service_completed" type="checkbox" value="1"> El servei ja s’ha prestat.</label>
<label>Data acreditada del servei (buida si és una bestreta) <input type="date" name="service_date"></label>
</fieldset><button type="submit" class="button">Verificar cobrament històric</button>
</form></section>
<section class="panel"><h2>Comprovar assignacions fiscals d’un rebut TPV existent</h2>
<form method="post" class="action-card"><input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="action" value="first_external_review">
<label>DS_ORDER <input name="order" required maxlength="12" pattern="[0-9]{4}[A-Za-z0-9]{0,8}"></label>
<button type="submit" class="button">Comprovar assignacions</button></form>
<?php if($receiptReview!==null): ?>
<p>Rebut <?= $e($receiptReview['order']) ?> · <?= $e($receiptReview['amount']) ?> EUR · Assignat: <?= $e($receiptReview['assigned']) ?> EUR · Sense assignar: <?= $e($receiptReview['remaining']) ?> EUR · Excés: <?= $e($receiptReview['excess']) ?> EUR</p>
<?php foreach($receiptReview['allocations'] as $a): ?><p><?= $e($a['invoice']) ?> · <?= $e($a['recipient']) ?> · <?= $e($a['amount']) ?> EUR<?= $a['compatible']?'':' · Assignació incompatible' ?></p><?php endforeach; ?>
<?php if($receiptReview['status']==='MULTIFISCAL_ASSIGNMENTS_VERIFIED'): ?><p>Rebut multifiscal verificat: les factures i els lots coincideixen amb la prova original. No cal reassignar res.</p><?php endif; ?>
<?php if($receiptReview['reasons']!==[]): ?><p>Revisió necessària: <?= $e(implode(', ',$receiptReview['reasons'])) ?>. No s’ha modificat el rebut ni cap document fiscal. <?= $e($receiptReview['resolution']) ?></p><?php endif; ?><?php endif; ?></section>
<section class="panel"><h2>Recuperar assignacions històriques que falten</h2>
<p>Només si els lots originals i la cobertura fiscal acrediten els imports que falten. No es mouen diners d'una factura a una altra ni es modifiquen factures emeses.</p>
<form method="post" class="action-card"><input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="action" value="assignment_repair_preview">
<label>DS_ORDER original <input name="order" required maxlength="12" value="<?= $e($receiptReview['order']??$hints['order']??'') ?>"></label>
<label>ID d’una inscripció del rebut <input name="anchor" required inputmode="numeric" pattern="[1-9][0-9]{0,9}" value="<?= $e($hints['anchor']??'') ?>"></label>
<button type="submit" class="button">Comprovar assignacions que falten</button></form>
<?php if(isset($repairResult)): ?><p><?= $e($repairResult['status']??'') ?> · <?= $e($repairResult['reason']??'') ?></p>
<?php foreach($repairResult['allocations']??[] as $a): ?><p>Factura <?= $e($a['uuid_factura']) ?> · <?= $e(number_format($a['amount_cents']/100,2,',','.')) ?> EUR</p><?php endforeach; ?>
<?php if(isset($repairResult['command_id'])): ?><p>Comanda de recuperació: <?= $e($repairResult['command_id']) ?></p><?php endif; ?><?php endif; ?>
<form method="post" class="action-card"><input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="action" value="assignment_repair_status">
<label>ID de comanda de recuperació <input name="command_id" required maxlength="36" value="<?= $e($repairResult['command_id']??'') ?>"></label><button type="submit" class="button">Consultar resultat de la correcció</button></form></section>
<section id="first-external" class="panel"><h2>Facturar o assignar un TPV extern acreditat</h2>
<p>En PACK i GRUP multifiscal acreditat: primer es cobreixen les factures pendents i només s’emet pel descobert. La resta de modalitats de primera emissió requereixen quota sense cobertura. No es crea una comanda Redsys ni es fa un càrrec a la targeta.</p>
<form method="post" class="action-card">
<input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="action" value="first_external_preview">
<label>Modalitat <select name="kind"><option value="" <?= !in_array($hints['kind']??'',['PACK','GRUP','REGAL'],true)?'selected':'' ?>>Selecciona la modalitat</option><option value="PACK" <?= ($hints['kind']??'')==='PACK'?'selected':'' ?>>Pack de cursos</option><option value="GRUP" <?= ($hints['kind']??'')==='GRUP'?'selected':'' ?>>Grup</option><option value="USOC_STUDENT">Quota USOC de l’alumne</option><option value="USOC_ENTITY">Quota USOC de l’entitat</option><option value="REGAL" <?= ($hints['kind']??'')==='REGAL'?'selected':'' ?>>Regal</option></select></label>
<label>ID d’inscripció o del regal <input name="anchor" value="<?= $e($hints['anchor']??'') ?>" required inputmode="numeric" pattern="[1-9][0-9]{0,9}"></label>
<label>IDPAG (0 per a regal) <input name="idpag" value="<?= $e(($hints['kind']??'')==='REGAL'?'0':(($hints['idpag']??'0')!=='0'?$hints['idpag']:'')) ?>" required inputmode="numeric" pattern="[0-9]{1,10}"></label>
<label>Referència comercial acreditada <input name="operation_reference" maxlength="80" required placeholder="PACK:IDPAG / GRUP:IDPAG / REGAL:ID / USOC_STUDENT:ID / USOC_ENTITY:ID"></label>
<label>DS_ORDER original <input name="ds_order" value="<?= $e($hints['order']??'') ?>" maxlength="12" required pattern="[0-9]{4}[A-Za-z0-9]{0,8}"></label>
<label>NIF fiscal de la inscripció seleccionada <input name="recipient_nif" required maxlength="20"></label>
<label>Import EUR <input name="amount" required pattern="[0-9]{1,9}[.][0-9]{2}" placeholder="100.00"></label>
<label>Data i hora del cobrament (hora local) <input name="movement_date" required maxlength="19" placeholder="AAAA-MM-DD HH:MM:SS"></label>
<label>Codi de comerç Redsys <input name="merchant_code" required maxlength="20"></label>
<label>Terminal <input name="terminal" required maxlength="20"></label>
<label>Referència bancària única <input name="bank_reference" required maxlength="120"></label>
<label>SHA-256 de la prova bancària <input name="bank_hash" required pattern="[a-f0-9]{64}" maxlength="64"></label>
<label>SHA-256 de la prova comercial <input name="commercial_hash" required pattern="[a-f0-9]{64}" maxlength="64"></label>
<label>Data i hora de verificació (UTC) <input name="verified_at" required maxlength="19" placeholder="AAAA-MM-DD HH:MM:SS"></label>
<label>Pagador real <select name="payer_type"><option value="PERSON">Persona</option><option value="ENTITY">Entitat</option></select></label>
<label>SHA-256 del document acreditat del pagador <input name="payer_hash" required pattern="[a-f0-9]{64}" maxlength="64"></label>
<label>Destinataris <select name="billing_mode"><option value="ORIGINAL">Un destinatari fiscal</option><option value="MULTIFISCAL">Diversos destinataris fiscals acreditats (PACK/GRUP)</option></select></label>
<label>UUID operació SIF (només si hi ha diversos destinataris; buit per localitzar l’operació original) <input name="operation_uuid" maxlength="36"></label>
<label>Dades fiscals (JSON original, només un destinatari) <textarea name="billing" maxlength="20000" rows="4" placeholder='{"mode":"ORIGINAL","province":"Barcelona"}'></textarea></label>
<label>Repartiment acreditat en cèntims (PACK/GRUP parcial o multifiscal) <textarea name="split" maxlength="20000" rows="2" placeholder='{"M:123":6000}'></textarea></label>
<label>Destinació del correu <select name="delivery"><option value="GESTIO">Gestió</option><option value="CONTACT">Contacte fiscal confirmat</option></select></label>
<p>En PACK/GRUP selecciona diversos destinataris si hi ha més d’una identitat fiscal i indica el repartiment complet per inscripció. El SIF recupera cada destinatari de la vinculació fiscal original. Si hi ha una assignació incompatible, no es força el registre.</p>
<label><input name="bank_settled" type="checkbox" value="1" required> He verificat el rebut bancari liquidat, sense devolució, amb l’import, data, comerç i terminal indicats.</label>
<label><input name="commercial_confirmed" type="checkbox" value="1" required> He verificat la compra original, la quota, les assignacions i el destinatari fiscal. Aquest rebut no s’ha registrat anteriorment. Les factures anteriors es verificaran al SIF.</label>
<button type="submit" class="button">Comprovar i previsualitzar</button>
</form></section>
<?php if(($preview['mode']??null)==='assignment_repair'): ?>
<section class="panel"><h2>Confirmar recuperació d’assignacions del rebut <?= $e($preview['order']) ?></h2>
<p>Comanda <?= $e($preview['result']['command_id']) ?>. Els imports acreditats s’afegeixen al cobrament original. Ni les factures ni el cobrament es reemeten.</p>
<form method="post" class="action-card"><input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="action" value="apply"><input type="hidden" name="order" value="<?= $e($preview['order']) ?>"><input type="hidden" name="token" value="<?= $e($preview['token']) ?>">
<label><input name="confirm" type="checkbox" value="1" required> Confirmo les assignacions pendents acreditades que consten a la proposta.</label><button type="submit" class="button primary">Recuperar assignacions</button></form></section>
<?php elseif ($preview !== null): $historical=($preview['mode']??null)==='historical'; $authorization=($preview['mode']??null)==='historical_authorization'; $linked=($preview['mode']??null)==='linked_external'; $specialist=($preview['mode']??null)==='specialist_external'; $first=($preview['mode']??null)==='first_external'; ?>
<section class="panel"><h2><?= $first?'Confirmar proposta fiscal i cobrament acreditat':($specialist?'Confirmar conciliació TPV extern':($linked?'Confirmar registre del TPV extern':($authorization?'Autoritzar nova proposta fiscal':($historical?'Confirmar conciliació':'Confirmar retirada de l’intent')))) ?> <?= $e($preview['order']) ?></h2>
<?php if($first): ?><p><?= $e($preview['proof']['kind']) ?> · <?= $e($preview['proof']['recipient_nif']) ?> · Cobrament <?= $e($preview['proof']['amount']) ?> EUR · Total factures <?= $e($preview['result']['total']??'Ja emeses') ?>. No es farà cap càrrec nou.</p>
<?php foreach($preview['result']['partitions']??[] as $part): ?>
<div class="action-card"><strong><?= $e($part['billing']['name']??$part['recipient']) ?> · <?= $e($part['recipient']) ?> · <?= $e($part['total']) ?> EUR</strong>
<?php if(($part['action']??'ISSUE')==='SETTLE_EXISTING'): ?><p>Assignar a factura existent <?= $e($part['uuid_factura']) ?>. No s’emetrà ni es reenviarà.</p>
<?php else: ?><p>Nova factura · destinatari del correu: <?= $e($part['mail_to']) ?></p><?php endif; ?>
<?php foreach($part['lines'] as $line): ?><p><?= $e($line['concept']??'Concepte') ?> · <?= $e($line['total']??'') ?> EUR</p><?php endforeach; ?></div>
<?php endforeach; ?>
<?php if(!empty($preview['result']['mail_to'])): ?><p>Destinatari del correu: <?= $e($preview['result']['mail_to']) ?></p><?php endif; ?>
<?php foreach($preview['result']['lines']??[] as $line): ?><p><?= $e($line['concept']??'Concepte') ?> · <?= $e($line['total']??'') ?> EUR</p><?php endforeach; ?>
<?php foreach($preview['result']['members']??[] as $k=>$c): ?><p><?= $e($k) ?> · <?= $e(number_format($c/100,2,',','.')) ?> EUR</p><?php endforeach; ?>
<?php elseif($specialist): ?><p>Factura <?= $e($preview['proof']['invoice_uuid']) ?> · <?= $e($preview['proof']['amount']) ?> EUR · <?= $e($preview['result']['kind']??'Rebut registrat') ?>. No es generarà un càrrec ni una factura nous.</p>
<?php foreach($preview['result']['allocations']??[] as $a): ?><p><?= $e($a['uuid_factura']) ?> · <?= $e($a['amount']) ?> EUR</p><?php endforeach; ?>
<?php foreach($preview['result']['members']??[] as $a): ?><p>Inscripció <?= $e($a['id_insc']) ?> · <?= $e($a['amount']) ?> EUR</p><?php endforeach; ?>
<?php foreach($preview['result']['targets']??[] as $k=>$c): ?><p><?= $e($k) ?> · <?= $e(number_format($c/100,2,',','.')) ?> EUR</p><?php endforeach; ?>
<?php elseif($linked): ?><p>Inscripció <?= $e($preview['proof']['inscription_id']) ?> · IDPAG <?= $e($preview['proof']['idpag']) ?> · <?= $e($preview['proof']['amount']) ?> EUR. Es registrarà o reutilitzarà el rebut acreditat; no es farà cap càrrec ni s’emetrà cap factura en aquest pas.</p>
<?php elseif($authorization): ?><p><?= $e($preview['proof']['recipient_nif']) ?> · <?= $e($preview['proof']['operation_reference']) ?> · <?= $e($preview['proof']['amount']) ?> EUR · <?= $e($preview['proof']['movement_date']) ?>. <?= $preview['proof']['service_completed']?'Servei prestat: '.$e($preview['proof']['service_date']):'Bestreta.' ?> Es custodia l’autorització; la factura es prepararà i confirmarà a Factura manual. No es registrarà cap moviment ara.</p>
<?php elseif($historical): ?><p><?= ($preview['result']['will_issue']??false)?'Comanda fiscal original':'Factura' ?> <?= $e($preview['proof']['invoice_uuid']) ?> · <?= $e($preview['proof']['amount']) ?> EUR. <?= $preview['result']['existing_payment']?'Es reutilitzarà el cobrament existent.':'Es registrarà el cobrament històric verificat.' ?> <?= ($preview['result']['will_issue']??false)?'S’emetrà la factura de la proposta original amb aquest rebut.':'No s’emetrà una nova factura.' ?></p>
<?php else: ?><p>Es revalidarà tot sota els bloquejos del SIF. No es crearà cap cobrament, factura ni DS_ORDER nou. La notificació bancària es conserva.</p><?php endif; ?>
<?php if(($preview['result']['execution_available']??true)===true): ?><form method="post" class="action-card"><input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="action" value="apply"><input type="hidden" name="order" value="<?= $e($preview['order']) ?>"><input type="hidden" name="token" value="<?= $e($preview['token']) ?>">
<label><input type="checkbox" name="confirm" value="1" required> <?= $first?'Confirmo les factures noves, les existents i el registre del cobrament ja efectuat.':($specialist?'Confirmo el rebut, el pagador i les assignacions acreditades.':($linked?'Confirmo l’evidència bancària i comercial del cobrament de la matrícula indicada.':($authorization?'Confirmo l’autorització del rebut acreditat per a una nova proposta fiscal, sense emetre ni cobrar ara.':($historical?'Confirmo la conciliació del rebut amb la factura o proposta fiscal original indicada.':'Confirmo la retirada d’aquest intent, no un nou cobrament.')))) ?></label>
<button type="submit" class="button primary"><?= $first?'Emetre i registrar el cobrament acreditat':($specialist?'Conciliar o recuperar el cobrament':($linked?'Registrar o recuperar el cobrament':($authorization?'Autoritzar cobrament':($historical?'Conciliar cobrament':'Desbloquejar pagament')))) ?></button></form><?php else: ?><p>Només consulta: no es pot confirmar el moviment en aquest entorn.</p><?php endif; ?></section><?php endif; ?>
</main></body></html>
