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
    require_once dirname(__DIR__).'/PendingRefundDevExamples.php';
    $fixtureMode=PendingRefundDevExamples::requested();
    if ($fixtureMode && $post) throw new RuntimeException('DEV_EXAMPLES_READ_ONLY',403);
    require_once dirname(__DIR__).'/Uc007InvoiceEntryPageTag.php';
    $invoiceEntry=!$fixtureMode && Uc007InvoiceEntryPageTag::render()!=='';
    $write=!$fixtureMode && PendingRefundInbox::writable($actor,$roles);
    $retention=$write && getenv('INTRA_PENDING_REFUNDS_RETENTION_DEV')==='1';
    $reconcile=$write && getenv('INTRA_PENDING_REFUNDS_RECONCILE_DEV')==='1'
        && getenv('SIF_REFUND_REGISTRATION_UI_ENABLED')==='1';
    // Creating a pending case is not registering an effective UC028 return.
    $direct=$write && getenv('INTRA_PENDING_REFUNDS_DIRECT_INTAKE_DEV')==='1';
    $recover=$reconcile && getenv('INTRA_PENDING_REFUNDS_RECOVERY_DEV')==='1';
    $transferRecovery=$write && getenv('INTRA_PENDING_REFUNDS_RECONCILE_DEV')==='1'
        && getenv('INTRA_PENDING_REFUNDS_RECOVERY_DEV')==='1';
    $register=$reconcile && getenv('INTRA_PENDING_REFUNDS_REGISTER_DEV')==='1';
    $intake=$write && RefundRegistrationClient::canImportEvidence($actor);
    $csrf='';
    $stage = 'MUTATION_AUTHORIZATION';
    if ($post) {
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
    $logoutCsrf = htmlspecialchars((string) ($_SESSION['dev_csrf'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    if (!$post && $logoutCsrf === '') throw new RuntimeException('Session incomplete', 401);
    $stage = 'SESSION_CLOSE';
    $_SESSION['dev_seen_at'] = time();
    session_write_close();
} catch (Throwable $e) {
    $status = in_array($e->getCode(), [401,403], true) ? $e->getCode() : 503;
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    $diagnostic = PendingRefundDiagnostic::report($stage, $status, $bootstrapError ?? $e);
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
        $new=in_array($action,['preview_registration','confirm_registration'],true);
        $review=in_array($action,['review_receipt','preview_registration'],true);
        if (!($new && $register) && !in_array($action,['review_receipt','link_receipt'],true)) throw new RuntimeException('Invalid action',409);
        $command=[
            'name'=>$name,'case_id'=>$_POST['case_id']??null,'version'=>filter_var($_POST['version']??null,FILTER_VALIDATE_INT),
            'action'=>$action,'cents'=>filter_var($_POST['cents']??null,FILTER_VALIDATE_INT),
            'date'=>$_POST['date']??null,'reference'=>$_POST['reference']??null,'method'=>$_POST['method']??null,
            'digest'=>hash_file('sha256',$file['tmp_name'])];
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
            echo json_encode(array_intersect_key($result['review'],array_flip(['preview_only','remaining','beneficiary'])),JSON_THROW_ON_ERROR);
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
    if ($post) {
        $cmd=json_decode(file_get_contents('php://input',false,null,0,8193),true,5,JSON_THROW_ON_ERROR);
        if (($cmd['action']??null)==='import_staged') {
            if (!$intake || count($cmd)!==2 || !is_string($cmd['evidence_id']??null)) {
                throw new RuntimeException('Unavailable',403);
            }
            (new RefundRegistrationClient())->importStagedEvidence($actor,$roles,$cmd['evidence_id']);
            http_response_code(204);
            exit;
        }
        if (in_array($cmd['action']??null,['preview_direct_request','create_direct_request'],true)
            || ($cmd['action']??null)==='list_direct_requests') {
            if (!$direct) throw new RuntimeException('Unavailable',403);
            $uuid=static fn(mixed $v):bool=>is_string($v) && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$v)===1;
            $previewFields=static function(mixed $preview)use($uuid):array {
                if (!is_array($preview) || !in_array($preview['kind']??null,['EXCESS','DUPLICATE','PRICE_REDUCTION'],true)
                    || !is_int($preview['cents']??null) || $preview['cents']<1 || $preview['cents']>999999999999
                    || !is_string($preview['student']??null) || mb_strlen($preview['student'])>1000
                    || !is_string($preview['course']??null) || mb_strlen($preview['course'])>1000
                    || !$uuid($preview['payment']??null)) throw new RuntimeException('Invalid intake preview',503);
                return array_intersect_key($preview,array_flip(['kind','cents','student','course','payment']));
            };
            if ($cmd['action']==='list_direct_requests') {
                if (count($cmd)!==2 || !is_string($cmd['after']??null)
                    || ($cmd['after']!=='' && !$uuid($cmd['after']))) throw new RuntimeException('Unavailable',403);
                $result=PendingRefundInbox::dispatch($actor,array_merge($roles,['FAC044_READ','FAC044_WRITE']),$cmd);
                $rows=$result['requests']??null;
                if (!is_array($rows) || !array_is_list($rows) || count($rows)>20) throw new RuntimeException('Invalid intake queue',503);
                $out=[];$after=$cmd['after'];
                foreach ($rows as $row) {
                    if (!is_array($row) || !$uuid($row['request_id']??null)
                        || strcmp($row['request_id'],$after)<=0) throw new RuntimeException('Invalid intake cursor',503);
                    $after=$row['request_id'];
                    $entry=['request_id'=>$after,'status'=>$row['status']??null];
                    if ($entry['status']==='READY_FOR_REVIEW') $entry['preview']=$previewFields($row['preview']??null);
                    elseif ($entry['status']==='REVIEW_EXISTING' && $uuid($row['case_id']??null)) $entry['case_id']=$row['case_id'];
                    else throw new RuntimeException('Invalid intake queue item',503);
                    $out[]=$entry;
                }
                $response=['requests'=>$out];
                if (isset($result['next_cursor'])) {
                    if (count($out)!==20 || $result['next_cursor']!==$after) throw new RuntimeException('Invalid intake continuation',503);
                    $response['next_cursor']=$after;
                }
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode($response,JSON_THROW_ON_ERROR);
                exit;
            }
            $create=$cmd['action']==='create_direct_request';
            if (count($cmd)!==($create?3:2) || !$uuid($cmd['request_id']??null)
                || ($create && (!is_string($cmd['review_token']??null)
                    || preg_match('/^[a-f0-9]{64}$/D',$cmd['review_token'])!==1)))
                throw new RuntimeException('Unavailable',403);
            $command=['action'=>$cmd['action'],'request_id'=>$cmd['request_id'],'name'=>$name];
            if ($create) $command['review_token']=$cmd['review_token'];
            $result=PendingRefundInbox::dispatch($actor,array_merge($roles,['FAC044_READ','FAC044_WRITE']),$command);
            if (!$create && ($result['status']??null)==='READY_FOR_REVIEW') {
                $preview=$previewFields($result['preview']??null);
                $reviewToken=$result['review_token']??null;
                if (!is_string($reviewToken) || preg_match('/^[a-f0-9]{64}$/D',$reviewToken)!==1)
                    throw new RuntimeException('Invalid intake review',503);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['status'=>'READY_FOR_REVIEW','preview'=>$preview,'review_token'=>$reviewToken],JSON_THROW_ON_ERROR);
                exit;
            }
            if (!in_array($result['status']??null,['REVIEW_EXISTING','INCORPORATED'],true)
                || (!$create && $result['status']!=='REVIEW_EXISTING') || !$uuid($result['case_id']??null))
                throw new RuntimeException('Invalid intake result',503);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status'=>$result['status'],'case_id'=>$result['case_id']],JSON_THROW_ON_ERROR);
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
        if (($cmd['action']??null)==='download_receipt') {
            if (!$reconcile || !is_string($cmd['case_id']??null) || !is_int($cmd['version']??null)) {
                throw new RuntimeException('Unavailable',403);
            }
            [$bytes,$mime,$extension]=PendingRefundInbox::receipt($actor,$roles,$cmd['case_id'],$cmd['version']);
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
    $cases=$fixtureMode ? PendingRefundDevExamples::cases()
        : (PendingRefundInbox::dispatch($actor,['FAC044_READ'],['action'=>'list','view'=>'detail'])['cases']??null);
    $stage = 'QUEUE_PAYLOAD';
    if (!is_array($cases)||!array_is_list($cases)) throw new RuntimeException();
    if (!$retention) {
        foreach ($cases as &$case) {$case['retention_preview_only']=true; $case['protected_split_available']=false;}
        unset($case);
    }
    $payload=json_encode($cases,JSON_THROW_ON_ERROR|JSON_HEX_TAG|JSON_HEX_AMP);
} catch (Throwable $e) {
    $status = in_array($e->getCode(),[403,409],true)?$e->getCode():503;
    http_response_code($status);
    if ($post) {
        PendingRefundDiagnostic::report('COMMAND', $status, $e);
        exit;
    }
    $diagnostic = PendingRefundDiagnostic::report($stage, $status, $e);
    $payload='null';
}
ob_start();
?>
<div id="refund-workspace">
<?php if ($fixtureMode): ?>
<div class="fixture-notice" role="note"><strong>Expedients ficticis · DEV</strong><span>Dades SQL de prova · cap operació econòmica habilitada.</span><a href="/gestio/devolucions/">Tornar als expedients reals</a></div>
<?php else: ?>
<div class="fixture-entry"><a href="/gestio/devolucions/?mostra=1">Expedients de prova (SQL)</a></div>
<?php endif; ?>
<p id="status" role="status"><?= $fixtureMode ? 'No s’han pogut carregar les dades de prova. Comprova que has executat l’SQL a intra_dev i que la connexió té permís de lectura.' : 'No s’ha pogut carregar la cua de devolucions. Els imports no estan disponibles.' ?><?php if ($diagnostic !== ''): ?> Diagnòstic: <?= htmlspecialchars($diagnostic, ENT_QUOTES, 'UTF-8') ?><?php endif; ?></p>
<div id="inbox" data-fixture="<?= (int)$fixtureMode ?>" data-intake="<?= (int)$intake ?>" data-recovery="<?= (int)$recover ?>" data-transfer-recovery="<?= (int)$transferRecovery ?>" data-direct="<?= (int)$direct ?>" data-register="<?= (int)$register ?>" data-reconcile="<?= (int)$reconcile ?>" data-invoices="<?= (int)$invoiceEntry ?>" data-csrf="<?= htmlspecialchars($csrf,ENT_QUOTES,'UTF-8') ?>" hidden>
<div class="cards" id="cards"></div>
<div class="layout"><aside id="menu" aria-label="Estats"></aside>
<article><section><h2 id="heading"></h2><small class="right" id="count" aria-live="polite"></small></section>
<nav><input type="search" id="q" placeholder="DNI, codi de curs, alumne, curs, expedient o factura" aria-label="Cerca">
<select id="originFilter" aria-label="Origen"><option value="">Tots els orígens</option><option>Baixa</option><option>Anul·lació de curs</option><option>Canvi de curs</option><option>Excés</option><option>Reducció de preu</option><option>Pagament duplicat</option><option>Consulta alumne</option></select>
<select id="sort" aria-label="Ordenació"><option>Més antics</option><option>Més recents</option><option>Import més alt</option></select></nav>
<table><thead><tr><th>Alumne i curs</th><th>Estat</th><th>Antiguitat</th><th id="amount">Import</th></tr></thead><tbody id="rows"></tbody></table>
<footer id="foot"></footer></article></div></div>
<dialog id="modal" aria-labelledby="title"><header><div><h1 id="title"></h1></div><button id="close" class="right" aria-label="Tancar">✕</button></header><div id="detail"></div></dialog>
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
    IntranetDevAccess::renderPendingRefundPortal($shell, $fixtureMode);
} catch (Throwable $e) {
    $status = in_array($e->getCode(), [401, 403], true) ? $e->getCode() : 503;
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Accés no disponible. Diagnòstic: ' . PendingRefundDiagnostic::report($stage, $status, $e));
}
