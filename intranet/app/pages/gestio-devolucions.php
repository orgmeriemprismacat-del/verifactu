<?php
declare(strict_types=1);

// Diagnostics are bounded below; PHP paths and traces must never reach the browser.
ini_set('display_errors', '0');
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'none'");
try {
    require_once dirname(__DIR__).'/IntranetRuntimeEnvironment.php';
    IntranetRuntimeEnvironment::load();
} catch (Throwable) {
    http_response_code(503);
    exit;
}
if (getenv('INTRA_PENDING_REFUNDS_DEV') !== '1') {
    http_response_code(404);
    exit;
}
$post=($_SERVER['REQUEST_METHOD']??'')==='POST';
if (!$post && ($_SERVER['REQUEST_METHOD']??'')!=='GET') {
    header('Allow: GET, POST');
    http_response_code(405);
    exit;
}
require_once dirname(__DIR__) . '/PendingRefundDiagnostic.php';
$stage = 'DEPENDENCIES';
$bootstrapError = null;
try {
    require_once dirname(__DIR__) . '/IntranetDevAccess.php';
    // Establish the login-owned session before loading any business dependency.
    $authenticated = IntranetDevAccess::authenticatePendingRefundPage($stage, $bootstrapError);
    $user = $authenticated['user'];
    $operatorName = $authenticated['operator_name'];
    $stage = 'SESSION_ACTOR';
    [$actor,$roles] = SifAuthenticatedActor::fromUser($user);
    $stage = 'DEPENDENCIES';
    require_once dirname(__DIR__) . '/LegacyInvoiceReadAuthorization.php';
    require_once dirname(__DIR__) . '/PendingRefundInbox.php';
    $stage = 'ACL';
    LegacyInvoiceReadAuthorization::assertCanView($user, PendingRefundRoute::FACTURACIO);
    $stage = 'PAGE_CONFIGURATION';
    require_once dirname(__DIR__).'/Uc007InvoiceEntryPageTag.php';
    require_once dirname(__DIR__).'/IntranetEnrollmentEconomicHistory.php';
    $invoiceQueryReason=Uc007InvoiceEntryPageTag::queryReadiness();
    $invoiceQuery=$invoiceQueryReason==='READY';
    $invoiceContextReason=IntranetEnrollmentEconomicHistory::readiness();
    $invoiceContext=$invoiceContextReason==='READY';
    $invoiceEntry=$invoiceQuery && Uc007InvoiceEntryPageTag::pageReady();
    $invoiceDocumentReason=Uc007InvoiceEntryPageTag::documentReadiness();
    $invoiceDocument=($invoiceQuery||$invoiceContext) && $invoiceDocumentReason==='READY';
    // Explicit navigation only; the destination still checks its own edit ACL
    // and independently authorizes every document/read. Never relax UC080.
    $manualInvoiceView=false;
    if (!$post && getenv('SIF_ENV')==='development') {
        try {
            LegacyInvoiceReadAuthorization::assertCanView($user, '/facturacio/factures/crear-factura-manual/');
            $manualInvoiceView=true;
        } catch (Throwable) {
            // The invoice action remains available even without this other route.
        }
    }
    $write=PendingRefundInbox::writable($actor,$roles);
    $retention=$write && getenv('INTRA_PENDING_REFUNDS_RETENTION_DEV')==='1';
    $reconcile=$write && getenv('INTRA_PENDING_REFUNDS_RECONCILE_DEV')==='1'
        && getenv('SIF_REFUND_REGISTRATION_UI_ENABLED')==='1';
    // Creating a pending case is not registering an effective UC028 return.
    $recover=$reconcile && getenv('INTRA_PENDING_REFUNDS_RECOVERY_DEV')==='1';
    $transferRecovery=$write && getenv('INTRA_PENDING_REFUNDS_RECONCILE_DEV')==='1'
        && getenv('INTRA_PENDING_REFUNDS_RECOVERY_DEV')==='1';
    $register=$reconcile && getenv('INTRA_PENDING_REFUNDS_REGISTER_DEV')==='1';
    $intake=$write && RefundRegistrationClient::canImportEvidence($actor);
    // Existing automatic consumer only; no manual incorporation from this page.
    $intakeStatus=$write?PendingRefundInbox::automaticIntakeStatus():null;
    $csrf=''; $invoiceCsrf=''; $cmd=null;
    $stage = 'MUTATION_AUTHORIZATION';
    if ($post && !isset($_FILES['proof'])
        && preg_match('~^application/json(?:\s*;\s*charset=utf-8)?$~iD',(string)($_SERVER['CONTENT_TYPE']??''))) {
        $raw=file_get_contents('php://input',false,null,0,8193);
        if (is_string($raw)&&strlen($raw)<=8192) {
            $parsed=json_decode($raw,true,5);
            if (is_array($parsed)&&!array_is_list($parsed)) $cmd=$parsed;
        }
    }
    $invoiceRead=$post&&($cmd['action']??null)==='case_invoice_read';
    if ($invoiceRead) {
        if (!$invoiceContext && !$invoiceQuery) throw new RuntimeException('Document context unavailable',503);
        IntranetPaymentLinkAuthorization::assertSameOrigin();
        IntranetMutationCsrf::assertValid('pending_refund_invoice_read',$_SERVER);
    } elseif ($post) {
        if (!$write) throw new RuntimeException('Forbidden',403);
        IntranetPaymentLinkAuthorization::assertSameOrigin();
        IntranetMutationCsrf::assertValid('pending_refund_cases',$_SERVER);
        if ($reconcile) {
            $_SESSION['fac044_review_key']??=bin2hex(random_bytes(32));
            $receiptKey=$_SESSION['fac044_review_key'];
        }
        $name=$operatorName; // The current, allowlisted identity row, never a browser name.
        if ($name==='') throw new RuntimeException('Missing operator',403);
    } elseif ($write) {
        $csrf=IntranetMutationCsrf::token('pending_refund_cases');
    }
    if (!$post && ($invoiceContext||$invoiceQuery)) $invoiceCsrf=IntranetMutationCsrf::token('pending_refund_invoice_read');
    $logoutCsrf = htmlspecialchars((string) ($_SESSION['dev_csrf'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    if (!$post && $logoutCsrf === '') throw new RuntimeException('Session incomplete', 401);
    $stage = 'SESSION_CLOSE';
    $_SESSION['dev_seen_at'] = time();
    session_write_close();
} catch (Throwable $e) {
    $status = in_array($e->getCode(), [401,403], true) ? $e->getCode() : 503;
    http_response_code($status);
    $diagnostic = PendingRefundDiagnostic::report($stage, $status, $bootstrapError ?? $e);
    // Only browser GETs with a rejected session get the existing login shell.
    // POSTs remain terminal HTTP errors: no redirect, replay or mutation.
    if (!$post && $status === 401 && str_starts_with($stage, 'SESSION_')
        && class_exists(IntranetDevAccess::class, false)) {
        IntranetDevAccess::renderPendingRefundSessionRequired($diagnostic);
    }
    header('Content-Type: text/plain; charset=utf-8');
    exit('Accés no disponible. Diagnòstic: '.$diagnostic);
}
$diagnostic = '';
try {
    if ($post && isset($_FILES['proof'])) {
        if (!$reconcile) throw new RuntimeException('Disabled',403);
        $file=$_FILES['proof'];
        if (($file['error']??null)!==UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])
            || $file['size']<1 || $file['size']>4194304
            || !in_array((new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']),['application/pdf','image/png','image/jpeg'],true)) {
            throw new RuntimeException('Invalid proof',409);
        }
        $action=$_POST['action']??'';
        $observation='';
        if(isset($_POST['observation'])){
            if(!is_string($_POST['observation'])||!preg_match('//u',$_POST['observation']))throw new RuntimeException('Invalid observation',409);
            $observation=trim(preg_replace('/[\r\n\t]+/u',' ',$_POST['observation']));
            if(mb_strlen($observation)>300||preg_match('/[\x00-\x1f\x7f]/',$observation))throw new RuntimeException('Invalid observation',409);
        }
        if (in_array($action,['entity_preview_receipt','entity_confirm_receipt','multiline_entity_preview_receipt','multiline_entity_confirm_receipt'],true)) {
            if (!$register) throw new RuntimeException('Unavailable',403);
            $cmd=['action'=>$action,'name'=>$name,'case_id'=>$_POST['case_id']??null,
                'version'=>filter_var($_POST['version']??null,FILTER_VALIDATE_INT),
                'digest'=>hash_file('sha256',$file['tmp_name'])];
            if(in_array($action,['entity_confirm_receipt','multiline_entity_confirm_receipt'],true))$cmd['preview_hash']=$_POST['preview_hash']??null;
            if($observation!=='')$cmd['observation']=$observation;
            $result=PendingRefundInbox::dispatch($actor,array_merge($roles,['FAC044_READ','FAC044_WRITE']),$cmd);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($result,JSON_THROW_ON_ERROR);
            exit;
        }
        $new=in_array($action,['preview_registration','confirm_registration'],true);
        $review=in_array($action,['review_receipt','preview_registration'],true);
        if (!($new && $register) && !in_array($action,['review_receipt','link_receipt'],true)) throw new RuntimeException('Invalid action',409);
        $command=[
            'name'=>$name,'case_id'=>$_POST['case_id']??null,'version'=>filter_var($_POST['version']??null,FILTER_VALIDATE_INT),
            'action'=>$action,'cents'=>filter_var($_POST['cents']??null,FILTER_VALIDATE_INT),
            'date'=>$_POST['date']??null,'reference'=>$_POST['reference']??null,'method'=>$_POST['method']??null,
            'digest'=>hash_file('sha256',$file['tmp_name'])];
        if($observation!=='')$command['observation']=$observation;
        if (isset($_POST['evidence_id']) || isset($_POST['reason'])) throw new RuntimeException('Unexpected fields',409);
        $binding=$command;
        unset($binding['action']);
        $binding['actor']=$actor;
        $binding['operation']=$new?'register':'link';
        $binding['issued']=$review?time():(int)($_POST['issued']??0);
        if (!$review) {
            if ($new) {
                foreach (['registration','preview_hash'] as $field) {
                    if (!preg_match('/^[a-f0-9]{64}$/D',$_POST[$field]??'')) throw new RuntimeException('Invalid preview',409);
                    $binding[$field]=$command[$field]=$_POST[$field];
                }
            }
            $approval=hash_hmac('sha256',json_encode($binding,JSON_THROW_ON_ERROR),$receiptKey);
            if ($binding['issued']>time() || time()-$binding['issued']>300
                || !is_string($_POST['approval']??null) || !hash_equals($approval,$_POST['approval'])) {
                throw new RuntimeException('Review required',409);
            }
        }
        $result=PendingRefundInbox::dispatch($actor,array_merge($roles,['FAC044_READ','FAC044_WRITE']),$command);
        if ($new && ($result['review']['link_required']??false)===true) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['link_required'=>true],JSON_THROW_ON_ERROR);
            exit;
        }
        if ($review && ($result['review']['preview_only']??false)===true) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(array_intersect_key($result['review'],array_flip(['preview_only','remaining','beneficiary','receipt_total_cents','entity_refund_cents','other_member_refund_cents','receipt_cases'])),JSON_THROW_ON_ERROR);
            exit;
        }
        if ($review) {
            if ($new) {
                foreach (['registration','preview_hash'] as $field) $binding[$field]=$result['review'][$field];
            }
            $result['review']['approval']=hash_hmac('sha256',json_encode($binding,JSON_THROW_ON_ERROR),$receiptKey);
            $result['review']['issued']=$binding['issued'];
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($result['review'],JSON_THROW_ON_ERROR);
        exit;
    }
    if ($invoiceRead) {
        require_once dirname(__DIR__).'/PendingRefundCaseInvoice.php';
        $visible=PendingRefundInbox::dispatch($actor,['FAC044_READ'],['action'=>'list','view'=>'detail'])['cases']??null;
        $scope=PendingRefundCaseInvoice::scope($visible,$cmd);
        $result=PendingRefundCaseInvoice::read($user,$actor,$scope,$cmd);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($result,JSON_THROW_ON_ERROR);
        exit;
    }
    if ($post) {
        $cmd??=json_decode(file_get_contents('php://input',false,null,0,8193),true,5,JSON_THROW_ON_ERROR);
        if (in_array($cmd['action']??null,['preview_operator_request','create_operator_request'],true)) {
            $keys=['action','enrollment_id','payment','kind','duplicate_of','cents','reason'];
            if($cmd['action']==='create_operator_request')$keys[]='review_token';
            if(count($cmd)!==count($keys)||array_diff($keys,array_keys($cmd))!==[])
                throw new RuntimeException('Invalid operator command',409);
            $cmd['name']=$name;
            $result=PendingRefundInbox::dispatch($actor,array_merge($roles,['FAC044_READ','FAC044_WRITE']),$cmd);
            header('Content-Type: application/json; charset=utf-8');
            if(($result['ok']??null)!==true)http_response_code(409);
            echo json_encode($result,JSON_THROW_ON_ERROR);
            exit;
        }
        if (in_array($cmd['action']??null,['entity_decide','entity_confirm_fiscal','multiline_entity_authorize'],true)) {
            if (!is_string($cmd['case_id']??null) || !is_int($cmd['version']??null))
                throw new RuntimeException('Invalid entity command',409);
            $cmd['name']=$name;
            $result=PendingRefundInbox::dispatch($actor,array_merge($roles,['FAC044_READ','FAC044_WRITE']),$cmd);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($result,JSON_THROW_ON_ERROR);
            exit;
        }
        if (($cmd['action']??null)==='import_staged') {
            if (!$intake || count($cmd)!==2 || !is_string($cmd['evidence_id']??null)) {
                throw new RuntimeException('Unavailable',403);
            }
            (new RefundRegistrationClient())->importStagedEvidence($actor,$roles,$cmd['evidence_id']);
            http_response_code(204);
            exit;
        }
        if (in_array($cmd['action']??null,['recover_projection','recover_unlinked_registration','recover_transfer_projection'],true)) {
            $transfer=$cmd['action']==='recover_transfer_projection';
            if (!($transfer?$transferRecovery:$recover) || count($cmd)!==3 || !is_string($cmd['case_id']??null)
                || !preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$cmd['case_id'])
                || !is_int($cmd['version']??null) || $cmd['version']<1 || $cmd['version']>4294967295) {
                throw new RuntimeException('Unavailable',403);
            }
            $gap=$cmd['action']==='recover_unlinked_registration';
            if ($gap) $cmd['name']=$name;
            $result=PendingRefundInbox::dispatch($actor,$transfer?['FAC044_READ','FAC044_WRITE']:array_merge($roles,['FAC044_READ','FAC044_WRITE']),$cmd);
            if ($gap && ($result['status']??null)==='NO_UNLINKED_REGISTRATION') {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['status'=>'NO_UNLINKED_REGISTRATION'],JSON_THROW_ON_ERROR);
                exit;
            }
            if (($result['status']??null)!=='ACKNOWLEDGED') throw new RuntimeException('Projection unconfirmed',503);
            http_response_code(204);
            exit;
        }
        if (in_array($cmd['action']??null,['download_receipt','download_specialist_receipt'],true)) {
            if (!$reconcile || !is_string($cmd['case_id']??null) || !is_int($cmd['version']??null)) {
                throw new RuntimeException('Unavailable',403);
            }
            [$bytes,$mime,$extension]=PendingRefundInbox::receipt($actor,$roles,$cmd['case_id'],$cmd['version'],$cmd['action']==='download_specialist_receipt');
            header('Content-Type: '.$mime);
            header('X-Content-Type-Options: nosniff');
            header('Content-Disposition: attachment; filename="justificant-'.$cmd['version'].'.'.$extension.'"');
            echo $bytes;
            exit;
        }
        if (in_array($cmd['action']??null,['retain_protected','split_protected'],true)) {
            $split=$cmd['action']==='split_protected';
            if (!$retention || count($cmd)!==5
                || !is_string($cmd['case_id']??null) || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$cmd['case_id'])
                || !is_int($cmd['version']??null) || $cmd['version']<1 || $cmd['version']>4294967295
                || !is_string($cmd['reason']??null) || trim($cmd['reason'])==='' || mb_strlen($cmd['reason'])>850
                || !is_array($cmd['selected']??null) || !array_is_list($cmd['selected']) || count($cmd['selected'])>100
                || (!$split && $cmd['selected']!==[]) || ($split && $cmd['selected']===[])) throw new RuntimeException('Retention unavailable',403);
            foreach ($cmd['selected'] as $cents) if (!is_int($cents)||$cents<0||$cents>999999999999) throw new RuntimeException('Invalid split',409);
            $result=PendingRefundInbox::dispatch($actor,['FAC044_READ','FAC044_WRITE'],
                ['name'=>$name,'case_id'=>$cmd['case_id'],'version'=>$cmd['version'],
                    'action'=>$cmd['action'],'reason'=>$cmd['reason'],'selected'=>$cmd['selected']]);
            if (!in_array($result['status']??null,[$split?'SPLIT':'RETAINED','REUSED'],true))
                throw new RuntimeException('Retention unconfirmed',503);
            http_response_code(204);
            exit;
        }
        if (!is_array($cmd) || !in_array($cmd['action']??null,['start','incident','cancel_return','resolve','authorize','authorize_partial','retain','split','note','change_pending','confirm_transfer'],true)
            || !is_int($cmd['version']??null) || !is_string($cmd['case_id']??null) || !is_string($cmd['reason']??null)) {
            throw new RuntimeException('Invalid command',409);
        }
        $command=['name'=>$name,'case_id'=>$cmd['case_id'],'version'=>$cmd['version'],
            'action'=>$cmd['action'],'reason'=>$cmd['reason'],'selected'=>$cmd['selected']??[]];
        if ($cmd['action']==='change_pending') {
            if (!in_array($cmd['change_discount_percent']??null,[0,25],true)) {
                throw new RuntimeException('Invalid change option',409);
            }
            $command['change_discount_percent']=$cmd['change_discount_percent'];
        } elseif (array_key_exists('change_discount_percent',$cmd)) {
            throw new RuntimeException('Unexpected change option',409);
        }
        PendingRefundInbox::dispatch($actor,['FAC044_READ','FAC044_WRITE'],$command);
        http_response_code(204);
        exit;
    }
    $stage = 'QUEUE';
    $cases=PendingRefundInbox::dispatch($actor,$write?array_merge($roles,['FAC044_READ','FAC044_WRITE']):['FAC044_READ'],['action'=>'list','view'=>'detail'])['cases']??null;
    $stage = 'QUEUE_PAYLOAD';
    if (!is_array($cases)||!array_is_list($cases)) throw new RuntimeException();
    if (!$retention) {
        foreach ($cases as &$case) {$case['retention_preview_only']=true; $case['protected_split_available']=false;}
        unset($case);
    }
    require_once dirname(__DIR__).'/PendingRefundCourseLabels.php';
    $cases=PendingRefundCourseLabels::enrich($cases);
    $payload=json_encode($cases,JSON_THROW_ON_ERROR|JSON_HEX_TAG|JSON_HEX_AMP);
} catch (Throwable $e) {
    $status = in_array($e->getCode(),[403,409],true)?$e->getCode():503;
    http_response_code($status);
    if ($post) {
        $ref=PendingRefundDiagnostic::report($invoiceRead?'CASE_INVOICE_READ':'COMMAND', $status, $e);
        if ($invoiceRead) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok'=>false,'error_code'=>match($status){403=>'CASE_INVOICE_ACCESS',409=>'CASE_INVOICE_SCOPE',default=>'CASE_INVOICE_UNAVAILABLE'},'reference'=>$ref],JSON_THROW_ON_ERROR);
        }
        exit;
    }
    $diagnostic = PendingRefundDiagnostic::report($stage, $status, $e);
    $payload='null';
}
ob_start();
?>
<div id="refund-workspace">
<p id="status" role="status">No s’ha pogut carregar la cua de devolucions. Els imports no estan disponibles.<?php if ($diagnostic !== ''): ?> Diagnòstic: <?= htmlspecialchars($diagnostic, ENT_QUOTES, 'UTF-8') ?><?php endif; ?></p>
<div id="inbox" data-intake="<?= (int)$intake ?>" data-recovery="<?= (int)$recover ?>" data-transfer-recovery="<?= (int)$transferRecovery ?>" data-register="<?= (int)$register ?>" data-reconcile="<?= (int)$reconcile ?>" data-invoices="<?= (int)$invoiceEntry ?>" data-manual-invoice-view="<?= (int)$manualInvoiceView ?>" data-invoice-query="<?= (int)$invoiceQuery ?>" data-invoice-query-reason="<?= htmlspecialchars($invoiceQueryReason,ENT_QUOTES,'UTF-8') ?>" data-invoice-context="<?= (int)$invoiceContext ?>" data-invoice-context-reason="<?= htmlspecialchars($invoiceContextReason,ENT_QUOTES,'UTF-8') ?>" data-invoice-csrf="<?= htmlspecialchars($invoiceCsrf,ENT_QUOTES,'UTF-8') ?>" data-invoice-document="<?= (int)$invoiceDocument ?>" data-invoice-document-reason="<?= htmlspecialchars($invoiceDocumentReason,ENT_QUOTES,'UTF-8') ?>" data-csrf="<?= htmlspecialchars($csrf,ENT_QUOTES,'UTF-8') ?>" hidden>
<div class="refund-summary" id="cards"></div>
<?php if ($write): ?>
<details class="refund-tool" id="refund-operator">
<summary>Obrir expedient d’un cobrament</summary>
<p>Per a excessos, cobraments duplicats o reduccions de preu ja registrades. Es verifica el cobrament i el saldo abans de reservar-lo.</p>
<p>Per tramitar una baixa pagada, fes-la des de Consulta alumne; per una anul·lació, des d’Estat de cursos. Els expedients natius no requereixen executar el cron d’incorporació antiga.</p>
<div class="refund-operator-fields">
<label>Matrícula (ID) <input id="operatorEnrollment" type="number" min="1" step="1"></label>
<label>Referència del cobrament <input id="operatorPayment" type="text" maxlength="128" placeholder="Comanda TPV, UUID o referència bancària"></label>
<label>Motiu <select id="operatorKind"><option value="EXCESS">Excés de cobrament</option><option value="DUPLICATE">Cobrament duplicat</option><option value="PRICE_REDUCTION">Reducció de preu registrada</option></select></label>
<label id="operatorDuplicateLabel" hidden>Referència de l’altre cobrament <input id="operatorDuplicate" type="text" maxlength="128"></label>
<label>Import a reservar (€) <input id="operatorAmount" inputmode="decimal" type="text"></label>
<label>Motiu de l’expedient <textarea id="operatorReason" maxlength="500" rows="2"></textarea></label>
</div>
<button type="button" id="operatorPreview">Comprovar cobrament</button>
<button type="button" id="operatorCreate" hidden>Obrir expedient</button>
<p id="operatorStatus" role="status"></p>
</details>
<?php endif; ?>
<div class="refund-layout"><aside id="menu" aria-label="Estats"></aside>
<article><section><h2 id="heading"></h2><small class="right" id="count" aria-live="polite"></small></section>
<nav><input type="search" id="q" placeholder="DNI, codi de curs, alumne, curs, expedient o factura" aria-label="Cerca">
<select id="originFilter" aria-label="Origen"><option value="">Tots els orígens</option><option>Baixa</option><option>Anul·lació de curs</option><option>Canvi de curs</option><option>Excés</option><option>Reducció de preu</option><option>Pagament duplicat</option><option>Consulta alumne</option></select>
<select id="sort" aria-label="Ordenació"><option>Més antics</option><option>Més recents</option><option>Import més alt</option></select></nav>
<table><thead><tr><th>Alumne i curs</th><th>Estat</th><th>Antiguitat</th><th id="amount">Import</th></tr></thead><tbody id="rows"></tbody></table>
<footer id="foot"></footer></article></div>
<?php if ($write): ?>
<?php if ($intakeStatus!==null): ?>
<details class="refund-tool" id="refund-intake-health">
<summary>Incorporacions antigues (diagnòstic)</summary>
<?php if ($intakeStatus===null): ?>
<p class="hint">No hi ha cap resultat privat verificable de la incorporació automàtica en aquesta instal·lació.</p>
<?php else:
    $healthLabels=['RUNNING'=>'En execució (últim estat registrat)','DISABLED'=>'Deshabilitada per la configuració actual',
        'EMPTY'=>'Cap petició acreditada disponible','COMPLETED'=>'Execució finalitzada',
        'REVIEW_REQUIRED'=>'Hi ha peticions que requereixen revisió','ERROR'=>'Execució no confirmada'];
?>
<p class="hint"><?= htmlspecialchars($healthLabels[$intakeStatus['status']],ENT_QUOTES,'UTF-8') ?> ·
Última actualització: <?= htmlspecialchars($intakeStatus['updated_at'],ENT_QUOTES,'UTF-8') ?> (UTC).</p>
<?php if (isset($intakeStatus['eligible'])): ?>
<p>Peticions elegibles: <?= $intakeStatus['eligible'] ?> · Incorporades: <?= $intakeStatus['incorporated'] ?> ·
Ja existents: <?= $intakeStatus['existing'] ?> · En revisió: <?= $intakeStatus['review'] ?></p>
<?php endif; ?>
<?php endif; ?>
<p>És el resultat de l’última execució privada d’incorporacions històriques. No bloqueja les altes natives des d’INTRANET ni acredita cap retorn.</p>
</details>
<?php endif; ?>
<?php endif; ?>
<details id="refund-advanced" hidden><summary>Gestió avançada</summary><div id="refund-advanced-tools"></div></details>
</div>
<dialog id="modal" aria-labelledby="title"><header><div><h1 id="title"></h1><p id="caseSubtitle"></p></div><button id="close" class="right" aria-label="Tancar">✕</button></header><div id="detail"></div></dialog>
<script type="application/json" id="cases"><?= $payload ?></script>
</div>
<?php
$content = (string) ob_get_clean();
try {
    require_once dirname(__DIR__) . '/IntranetDevHome.php';
    $stage = 'SHELL_CONNECTION';
    $reader = new ConnexioIntranet();
    try {
        $reader->connectarBD();
        $stage = 'SHELL_RENDER';
        $shell = IntranetDevHome::render(
            $reader, $user, '',
            '<input type="hidden" name="csrf" value="' . $logoutCsrf . '">',
            null, ['route' => PendingRefundRoute::FACTURACIO, 'content' => $content, 'sidebarInitiallyOpen' => false]
        );
    } finally {
        try { $reader->closeStmt(); } catch (Throwable) {}
        $reader->desconectarBD();
    }
    IntranetDevAccess::renderPendingRefundPortal($shell);
} catch (Throwable $e) {
    $status = in_array($e->getCode(), [401, 403], true) ? $e->getCode() : 503;
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Accés no disponible. Diagnòstic: ' . PendingRefundDiagnostic::report($stage, $status, $e));
}
