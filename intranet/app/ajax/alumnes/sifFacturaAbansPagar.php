<?php
// UC004: configurable DEV release, before authentication or any SQL.
require_once dirname(__DIR__, 2) . '/SifInvoiceBeforePaymentAccess.php';
if (!SifInvoiceBeforePaymentAccess::devEnabled()) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store, max-age=0');
    http_response_code(503);
    echo json_encode(['ok'=>false,'status'=>'UNAVAILABLE','code'=>'UC004_DEV_FLAG_OFF']);
    return;
}

chdir(dirname(__DIR__, 3));

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');

$draftPdfRead = ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && isset($_GET['draft_pdf']);
if (!$draftPdfRead && strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    return;
}

ob_start();
require_once dirname(__DIR__, 2) . '/inc/comprovarSessio.php';
ob_end_clean();

if (!isset($configOk) || !$configOk || !isset($_SESSION['usuari'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Session not authorized']);
    return;
}

require_once dirname(__DIR__, 2) . '/SifUc004IssueRequestValidator.php';
require_once dirname(__DIR__, 2) . '/SifUc004IssueCommand.php';
require_once dirname(__DIR__, 2) . '/SifInternalApiClient.php';

$user = null;
$uc004Stage = 'AUTHORIZATION';

try {
    if ($draftPdfRead) {
        $user = SifInvoiceBeforePaymentAccess::devUser(true);
        $actor = SifInvoiceBeforePaymentAccess::devActor($user);
        $entry = $_SESSION['uc004_draft_pdf'] ?? null;
        if (is_array($entry) && ($entry['expires'] ?? 0)<time()) unset($_SESSION['uc004_draft_pdf']);
        $id = $_GET['draft_pdf'];
        if (!is_string($id) || !preg_match('/^[a-f0-9]{32}$/D',$id) || !is_array($entry)
            || ($entry['actor'] ?? null) !== $actor['actor_id'] || ($entry['expires'] ?? 0) < time()
            || !hash_equals((string)($entry['id'] ?? ''),$id)) {
            http_response_code(404); echo json_encode(['ok'=>false,'error'=>'Mostra caducada. Torna a previsualitzar.']); return;
        }
        $bytes=base64_decode($entry['base64'],true);
        if (!is_string($bytes)||!str_starts_with($bytes,'%PDF-')||strlen($bytes)>4500000) {
            http_response_code(404); return;
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="factura-mostra.pdf"');
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header("Content-Security-Policy: frame-ancestors 'self'");
        header('Referrer-Policy: no-referrer');
        header('Content-Length: '.strlen($bytes));
        echo $bytes;
        return;
    }
    require_once dirname(__DIR__, 2) . '/LegacyInvoiceMutationAuthorization.php';
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    $user = SifInvoiceBeforePaymentAccess::devUser(true);
    $actor = SifInvoiceBeforePaymentAccess::devActor($user);
    SifInvoiceBeforePaymentAccess::assertCsrf($_SERVER);

    $contentType = strtolower(trim((string) ($_SERVER['CONTENT_TYPE'] ?? '')));
    if (!str_starts_with($contentType, 'application/json')) {
        http_response_code(415);
        echo json_encode(['ok' => false, 'error' => 'Content-Type must be application/json']);
        return;
    }

    $rawBody = file_get_contents('php://input');
    $payload = json_decode($rawBody === false ? '' : $rawBody, true);
    if (!is_array($payload)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid JSON']);
        return;
    }

    // Dedicated contact-only use of the existing manual entity writer; never
    // submit fiscal data or create an entity through this path.
    if (in_array($payload['action'] ?? null, ['contact_detail','contact_save'], true)) {
        require_once dirname(__DIR__, 2) . '/ManualInvoiceWorkspaceAccess.php';
        require_once dirname(__DIR__, 2) . '/ManualInvoiceEntityWriterConnection.php';
        require_once dirname(__DIR__, 2) . '/ManualInvoiceEntityWriter.php';
        require_once dirname(__DIR__, 2) . '/ManualInvoiceEntitySessionJournal.php';
        $identity = ManualInvoiceWorkspaceAccess::open(true);
        $actorId = (string) $identity['actor_id'];
        if ($actorId !== $actor['actor_id']) throw new RuntimeException('Identitat inconsistent',403);
        $id = $payload['entity_id'] ?? null;
        if (!is_int($id) || $id < 1 || $id > 2147483647) throw new InvalidArgumentException('Entitat invàlida',422);
        $detail = $payload['action'] === 'contact_detail';
        if (array_keys($payload) !== ($detail ? ['action','entity_id'] :
            ['action','entity_id','command_id','expected_revision','contact'])) {
            throw new InvalidArgumentException('Petició de responsable invàlida',422);
        }
        $db=ManualInvoiceEntityWriterConnection::open();
        $writer=new ManualInvoiceEntityWriter();
        $current=ManualInvoiceEntitySessionJournal::current($_SESSION,$actorId);
        if ($detail) {
            if ($current !== null && $current['state']==='DISPATCHED') {
                $recovered=$writer->confirmedCommand($db,$current['command_id'],$actorId);
                if ($recovered===null) throw new RuntimeException('Edició anterior pendent de conciliació; recupera la comanda original.',409);
                ManualInvoiceEntitySessionJournal::reconcile($_SESSION,$actorId,$current['command_id'],$recovered);
            }
            $state=$writer->readState($db,$id);
            if ($state===null) throw new RuntimeException('Entitat no trobada',404);
            echo json_encode(['ok'=>true,'status'=>'CONTACT_DETAIL','entity_id'=>$id,
                'revision'=>$state['revision'],'contact'=>$state['contact']],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            return;
        }
        if (!is_array($payload['contact']) || !is_string($payload['expected_revision'])
            || preg_match('/^[a-f0-9]{64}$/D',$payload['expected_revision'])!==1) {
            throw new InvalidArgumentException('Contacte o revisió no vàlids',422);
        }
        $contact=ManualInvoiceEntitySnapshot::contact($payload['contact']);
        $request=['action'=>'UPDATE_ENTITY','command_id'=>$payload['command_id'],
            'entity_id'=>$id,'expected_revision'=>$payload['expected_revision'],'billing'=>[],'contact'=>$contact];
        if ($current===null || $current['command_id']!==$request['command_id']) {
            $state=$writer->readState($db,$id);
            if ($state===null || !hash_equals($state['revision'],$request['expected_revision'])) {
                throw new RuntimeException('La fitxa ha canviat; torna a carregar-la.',409);
            }
        }
        ManualInvoiceEntitySessionJournal::reserve($_SESSION,$actorId,$request);
        $saved=$writer->save($db,$request,$actorId,true);
        ManualInvoiceEntitySessionJournal::complete($_SESSION,$actorId,$request,$saved);
        $state=$writer->readState($db,$id);
        if ($state===null || !hash_equals($saved['revision'],$state['revision'])) {
            throw new RuntimeException('La fitxa ha canviat després del desament; cal revisar-la.',409);
        }
        echo json_encode(['ok'=>true,'status'=>'CONTACT_SAVED','entity_id'=>$id,
            'revision'=>$state['revision'],'contact'=>$state['contact']],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        return;
    }

    // Normalize all invoice-critical identifiers before any signed SIF call.
    // Never rely on PHP casts of booleans, arrays or numeric prefixes.
    try {
        SifUc004IssueRequestValidator::assertRawJsonSelectionArray($rawBody);
        $validated = SifUc004IssueRequestValidator::normalize($payload);
    } catch (InvalidArgumentException $invalid) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => $invalid->getMessage()]);
        return;
    }

    $uc004Stage = 'TARGET';
    // Same exact DEV target as the endpoint gate; never fallback to PRE/PROD.
    $configuredUrl = getenv('SIF_INTERNAL_UC004_URL');
    $url = trim((string) ($configuredUrl === false || $configuredUrl === ''
        ? 'https://pay-dev.prisma.cat/api/factures/before-payment.php' : $configuredUrl));
    $signedPath = trim((string) (
        getenv('SIF_INTERNAL_UC004_SIGNED_PATH') ?: '/api/factures/before-payment.php'
    ));

    if ($url !== 'https://pay-dev.prisma.cat/api/factures/before-payment.php'
        || $signedPath !== '/api/factures/before-payment.php') {
        throw new RuntimeException('UC004 requires exact PAY DEV target', 503);
    }
    $uc004Stage = 'SIGNED_TRANSPORT';
    $client = SifInternalApiClient::forUc004();

    $response = SifUc004IssueCommand::dispatch($client, $actor, $validated);

    $status = (int) ($response['_http_status'] ?? 0);
    unset($response['_http_status']);

    if ($status === 401 || $status === 0 || $status >= 500 || $status < 100 || ($response['code']??null)==='UC004_NON_JSON') {
        $reference=uc004ProxyReference($response['reference']??null);
        $code=uc004ProxyCode($response['code']??null);
        error_log('INTRA_UC004_PAY_FAIL ref='.$reference.' action='.$validated['action'].' http='.$status.' code='.$code);
        $message=$validated['action']==='confirm'
            ? 'No s’ha pogut verificar el resultat de l’emissió. Comprova la factura abans de repetir la confirmació.'
            : 'No s’ha pogut preparar la previsualització. Reintenta la consulta; les dades introduïdes es conserven.';
        // These authorization failures occur before the invoice command enters its owner.
        // Never translate them into a successful unsigned preview or relax either ACL.
        $message=match ($code) {
            'UC004_WRITE_ROLES_NOT_CONFIGURED' => 'Falta configurar SIF_INVOICE_BEFORE_PAYMENT_WRITE_ROLES al servei PAY. Aquesta petició no ha arribat a l’emissió.',
            'UC004_AUTHORIZATION_DEPENDENCY_UNAVAILABLE' => 'La instal·lació de PAY no conté la dependència d’autorització d’UC004. Aquesta petició no ha arribat a l’emissió.',
            'UC004_AUTHORIZATION_UNAVAILABLE' => 'No s’ha pogut inicialitzar l’autorització d’UC004 a PAY. Revisa la configuració i el registre del servei.',
            default => $message,
        };
        http_response_code(502);
        echo json_encode([
            'ok' => false,
            'code'=>$code, 'reference'=>$reference, 'error'=>$message.' Referència: '.$reference,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return;
    }

    if ($validated['action']==='preview') unset($_SESSION['uc004_draft_pdf']);
    if ($status===409) {
        $reference=uc004ProxyReference($response['reference']??null);
        $code=uc004ProxyCode($response['code']??null);
        error_log('INTRA_UC004_PAY_CONFLICT ref='.$reference.' action='.$validated['action'].' code='.$code);
        $response['reference']=$reference;
        $response['code']=$code;
    }
    if ($validated['action']==='preview' && $status===200 && ($response['draft_pdf_available']??false)===true
        && is_string($response['draft_pdf_base64']??null) && strlen($response['draft_pdf_base64'])<=6000000
        && session_status()===PHP_SESSION_ACTIVE) {
        // One private, short-lived, authenticated resource per session; not
        // a fiscal document or public bearer. A new preview replaces it.
        $id=bin2hex(random_bytes(16));
        $_SESSION['uc004_draft_pdf']=['id'=>$id,'actor'=>$actor['actor_id'],'expires'=>time()+600,
            'base64'=>$response['draft_pdf_base64']];
        $response['draft_pdf_preview_id']=$id;
    }
    if ($validated['action']==='confirm' && $status>=200 && $status<300) unset($_SESSION['uc004_draft_pdf']);
    if ($actor['actor_id']!=='meriem_developer' && is_array($response['issuance_error']??null)) {
        unset($response['issuance_error']['phase'],$response['issuance_error']['mysql_errno'],$response['issuance_error']['setting']);
    }
    http_response_code($status >= 100 && $status <= 599 ? $status : 502);
    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $exception) {
    $status = (int) $exception->getCode();
    if (in_array($status, [404,409,422], true)) {
        http_response_code($status);
        echo json_encode(['ok'=>false,'error'=>$exception->getMessage()],JSON_UNESCAPED_UNICODE);
    } elseif ($status === 401) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Invoice-before-payment session not authorized']);
    } elseif ($status === 503) {
        http_response_code(503);
        $reference=uc004ProxyReference(null);
        error_log('INTRA_UC004_UNAVAILABLE ref='.$reference.' stage='.$uc004Stage.' kind='.get_class($exception));
        echo json_encode(['ok'=>false,'code'=>'UC004_'.$uc004Stage.'_UNAVAILABLE','reference'=>$reference,
            'error'=>'No es pot preparar la factura segura ara mateix. Referència: '.$reference], JSON_UNESCAPED_UNICODE);
    } elseif ($status === 403) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Invoice-before-payment access denied']);
    } else {
        http_response_code(500);
        $reference=uc004ProxyReference(null);
        error_log('INTRA_UC004_PROXY_FAIL ref='.$reference.' stage='.$uc004Stage.' kind='.get_class($exception));
        echo json_encode(['ok'=>false,'code'=>'UC004_PROXY_FAILED','reference'=>$reference,
            'error'=>'No s’ha pogut completar la consulta. Referència: '.$reference], JSON_UNESCAPED_UNICODE);
    }
} finally {
    if (is_object($user)) {
        $_SESSION['usuari'] = serialize($user);
    }
}

function uc004ProxyReference(mixed $value): string
{
    return is_string($value) && preg_match('/^[a-f0-9]{16}$/D',$value)===1 ? $value : bin2hex(random_bytes(8));
}
function uc004ProxyCode(mixed $value): string
{
    return is_string($value) && preg_match('/^UC004_[A-Z0-9_]{1,70}$/D',$value)===1 ? $value : 'UC004_PAY_UNAVAILABLE';
}
