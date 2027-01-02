<?php

$root = dirname(__DIR__, 3);
chdir($root);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

$enabled = filter_var(getenv('SIF_USOC_UI_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN);
if (!$enabled) {
    http_response_code(200);
    echo json_encode([
        'ok' => true,
        'resolution' => 'FEATURE_DISABLED',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    return;
}

require_once $root . '/app/UsocInput.php';
require_once $root . '/app/LegacyUsocContext.php';
require_once $root . '/app/LegacyInvoiceMutationAuthorization.php';
require_once $root . '/app/SifAuthenticatedActor.php';
require_once $root . '/app/SifInternalUsocClient.php';

$usuariObject = null;
$intranetObject = null;

try {
    [$usuariObject, $intranetObject] = LegacyUsocContext::open();
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    UsocInput::assertCsrf($_SESSION['csrf_alumnes_lifecycle'] ?? null, $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
    [$actorId, $roles] = SifAuthenticatedActor::fromUser($usuariObject);

    $rawBody = file_get_contents('php://input');
    $payload = json_decode($rawBody === false ? '' : $rawBody, true);
    if (!is_array($payload)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid JSON']);
        return;
    }

    $action = strtolower(trim((string) ($payload['action'] ?? '')));
    if (getenv('SIF_ENV')==='preproduction' && !in_array($action,[
        'view','cancellation_approval_status','cancellation_approve_fiscal','execute_cancellation','cancellation_execution_status','complete_cancellation_academic','retry_cancellation_notices',
    ],true)) throw new RuntimeException('Operació fora del circuit de baixa.',403);
    $client = new SifInternalUsocClient();

    if ($action === 'view') {
        $idInsc = positiveInt($payload['id_insc'] ?? null, 'Invalid enrollment id');
        $idpag = positiveInt($payload['idpag'] ?? null, 'Invalid IDPAG');
        $response = $client->viewCase($actorId, $roles, $idInsc, $idpag);
    } else {
        LegacyInvoiceMutationAuthorization::assertCanEdit(
            $usuariObject,
            $intranetObject,
            '/alumnes/mostrar-alumne/'
        );

        if (in_array($action,['cancellation_approval_status','cancellation_approve_fiscal'],true)) {
            $approve=$action==='cancellation_approve_fiscal';
            $keys=['action','request_id','id_insc','idpag','input','payer_role'];
            if ($approve) $keys=array_merge($keys,['proposal_fingerprint','invoice_type','legal_basis','business_facts']);
            if (getenv('SIF_USOC_CANCELLATION_UI_ENABLED')!=='1') throw new RuntimeException('Baixa no habilitada.',403);
            if (array_diff(array_keys($payload),$keys) || !is_array($payload['input']??null)
                || !in_array($payload['payer_role']??null,['student','entity'],true))
                throw new InvalidArgumentException('Dades fiscals no vàlides.',422);
            $payload['request_id']=UsocInput::requestId($payload['request_id']??null);
            foreach (['id_insc','idpag'] as $key) $payload[$key]=positiveInt($payload[$key]??null,'Identificador incorrecte');
            if ($approve) {
                foreach (['proposal_fingerprint','invoice_type','legal_basis','business_facts'] as $key)
                    if (!is_string($payload[$key]??null) || trim($payload[$key])==='' || strlen($payload[$key])>16000)
                        throw new InvalidArgumentException('Cal completar la classificació fiscal.',422);
            }
            $response=$client->request($actorId,$roles,$payload);
        } elseif ($action==='retry_cancellation_notices') {
            require_once $root.'/app/UsocCourseChangeAcademicRuntime.php';
            require_once $root.'/app/UsocCancellationNotices.php';
            $requestId=UsocInput::requestId($payload['request_id']??null);
            $result=$client->cancellationExecutionStatus($actorId,$roles,$requestId);
            if (($result['ok']??false)!==true || !is_array($result['execution']??null))
                throw new RuntimeException('Cal verificar la baixa.',409);
            $execution=$result['execution'];
            $state=UsocCourseChangeAcademicRuntime::createCancellation($client,$roles)->status($actorId,$requestId,$execution);
            if ($state['state']!=='COMPLETE') throw new RuntimeException('Baixa encara no confirmada.',409);
            $response=['ok'=>true,'notices'=>UsocCancellationNotices::deliver($actorId,$requestId,
                (int)$execution['ID_INSC'],(int)$execution['IDPAG'])];
        } elseif ($action === 'complete_cancellation_academic') {
            if (array_diff(array_keys($payload),['action','request_id','reason','skip_student'])!==[]) throw new InvalidArgumentException('Unknown cancellation field',422);
            if (!is_string($payload['reason'] ?? null)) throw new InvalidArgumentException('Missing cancellation reason',422);
            require_once $root.'/app/UsocCourseChangeAcademicRuntime.php';
            $requestId=UsocInput::requestId($payload['request_id']??null);
            $reason=$payload['reason'];
            require_once $root.'/app/UsocCancellationNotices.php';
            $skip=$payload['skip_student']??false;
            if (!is_bool($skip)) throw new InvalidArgumentException('Opció de correu incorrecta.',422);
            $prepare=static fn(PDO $web,array $source)=>UsocCancellationNotices::freeze(
                $web,$source,$usuariObject,$actorId,$requestId,$reason,$skip);
            $remember=static function(int $id,int $idpag)use($actorId,$requestId,$reason):void {
                $_SESSION['usoc_cancellation_hint'][$id]=[
                    'actor'=>$actorId,'idpag'=>$idpag,'request_id'=>$requestId,'pending_reason'=>$reason,
                ];
            };
            $response=UsocCourseChangeAcademicRuntime::createCancellation($client,$roles)
                ->complete($actorId,$roles,$requestId,$reason,$remember,$prepare);
            try {
                $plan=UsocCancellationNotices::read($actorId,$requestId);
                if ($plan) $response['notices']=UsocCancellationNotices::deliver($actorId,$requestId,$plan['id'],$plan['pay']);
            } catch (Throwable $error) { $response['notices']=['status'=>'review']; }
            foreach (($_SESSION['usoc_cancellation_hint']??[]) as $id=>$hint) {
                if (($hint['actor']??null)===$actorId && ($hint['request_id']??null)===$requestId)
                    unset($_SESSION['usoc_cancellation_hint'][$id]['pending_reason']);
            }
        } elseif ($action === 'cancellation_execution_status') {
            $requestId=UsocInput::requestId($payload['request_id']??null);
            $response=$client->cancellationExecutionStatus($actorId,$roles,$requestId);
            if (($response['ok']??false)===true && is_array($response['execution']??null)) {
                $execution=$response['execution'];
                if (($execution['ACTOR_ID']??null)!==$actorId || ($execution['REQUEST_ID']??null)!==$requestId
                    || ($execution['OPERATION']??null)!=='CANCELLATION') throw new RuntimeException('Invalid cancellation status',409);
                // Do not expose the full SIF journal, payment references or actor roles.
                $response=['ok'=>true,'execution'=>array_intersect_key($execution,array_flip([
                    'REQUEST_ID','OPERATION','STATE','ID_INSC','IDPAG',
                ]))];
                if (($execution['STATE']??null)==='COMPLETED') {
                    $stored=json_decode((string)($execution['REQUEST_JSON']??''),true);
                    foreach (['student','entity'] as $payer) {
                        $decision=$stored[$payer]??[];
                        if (is_array($decision)) $response['decisions'][$payer]=array_intersect_key($decision,
                            ['fiscal_action'=>true,'economic_action'=>true]);
                    }
                    $hint=$_SESSION['usoc_cancellation_hint'][$execution['ID_INSC']]??null;
                    $saved=($hint['actor']??null)===$actorId && ($hint['request_id']??null)===$requestId
                        && (string)($hint['idpag']??'')===(string)$execution['IDPAG'] ? ($hint['pending_reason']??null) : null;
                    require_once $root.'/app/UsocCourseChangeAcademicRuntime.php';
                    try {
                        $service=UsocCourseChangeAcademicRuntime::createCancellation($client,$roles);
                        require_once $root.'/app/UsocCancellationNotices.php';
                        $plan=UsocCancellationNotices::read($actorId,$requestId);
                        $response['academic']=$service->status($actorId,$requestId,$execution,$plan['reason']??$saved);
                        if ($plan) $response['academic']['skip_student']=$plan['skip'];
                        // The stored plan cannot authorize closure.
                    } catch (Throwable $failure) {
                        // Preserve the financial receipt when the independent WEB check fails.
                        $response['academic']=['state'=>match((int)$failure->getCode()){
                            403=>'FORBIDDEN',409=>'REVIEW',default=>'UNAVAILABLE',
                        }];
                    }
                }
            }
        } elseif ($action === 'complete_course_change_academic') {
            if (array_diff(array_keys($payload),['action','request_id','reason']) !== []) throw new InvalidArgumentException('Academic change accepts preparation reference and reason only',422);
            require_once $root . '/app/UsocCourseChangeAcademicRuntime.php';
            UsocCourseChangeAcademicRuntime::assertAllowed($roles);
            $reason=$payload['reason'] ?? null;
            if (!is_string($reason)) throw new InvalidArgumentException('Missing course change reason',422);
            $response=UsocCourseChangeAcademicRuntime::create($client)->complete($actorId,$roles,
                UsocInput::requestId($payload['request_id'] ?? null),$reason);
        } elseif (in_array($action,['course_change_approve_fiscal','course_change_fiscal_approval_status'],true)) {
            $allowed=['action','request_id','payer_role','approval_request_id'];
            if ($action==='course_change_approve_fiscal') $allowed=array_merge($allowed,['proposal_fingerprint','invoice_type','legal_basis','business_facts']);
            if (array_diff(array_keys($payload),$allowed)!==[]) throw new InvalidArgumentException('Unknown fiscal approval field',422);
            $payload['request_id']=UsocInput::requestId($payload['request_id'] ?? null);
            $payload['approval_request_id']=UsocInput::requestId($payload['approval_request_id'] ?? null);
            if (!in_array($payload['payer_role'] ?? null,['student','entity'],true)) throw new InvalidArgumentException('Invalid fiscal payer',422);
            if ($action==='course_change_approve_fiscal') {
                if (!is_string($payload['proposal_fingerprint'] ?? null) || preg_match('/^[a-f0-9]{64}$/D',$payload['proposal_fingerprint'])!==1
                    || !in_array($payload['invoice_type'] ?? null,['R1','R3','R4'],true)) throw new InvalidArgumentException('Invalid human fiscal classification',422);
                foreach (['legal_basis','business_facts'] as $key) if (!is_string($payload[$key] ?? null) || strlen($payload[$key])>16000) throw new InvalidArgumentException('Invalid fiscal approval evidence',422);
            }
            $response=$client->courseChangeFiscalApproval($actorId,$roles,$payload,$action==='course_change_fiscal_approval_status');
        } elseif (in_array($action,['course_change_fiscal_proposal','bind_course_change_destination',
            'confirm_course_change_legacy_handoff','execute_course_change'],true)) {
            $requestId = UsocInput::requestId($payload['request_id'] ?? null);
            if ($action === 'course_change_fiscal_proposal') {
                $response = $client->courseChangeFiscalProposal($actorId,$roles,$requestId);
            } elseif ($action === 'bind_course_change_destination') {
                $marker = $payload['reservation_marker'] ?? null;
                if (!is_string($marker) || preg_match('/^SIF-USOC-CC:[a-f0-9]{32}$/D',$marker) !== 1) {
                    throw new InvalidArgumentException('Invalid USOC reservation marker',422);
                }
                $response = $client->bindCourseChangeDestination($actorId,$roles,$requestId,
                    positiveInt($payload['destination_id_insc'] ?? null,'Invalid destination enrollment'),
                    positiveInt($payload['destination_idpag'] ?? null,'Invalid destination IDPAG'),$marker);
            } elseif ($action === 'confirm_course_change_legacy_handoff') {
                $response = $client->confirmCourseChangeLegacyHandoff($actorId,$roles,$requestId);
            } else {
                $payload['input']=UsocInput::courseChangeExecution($payload['input'] ?? null);
                $response = $client->executeCourseChange($actorId,$roles,$requestId,
                    positiveInt($payload['destination_id_insc'] ?? null,'Invalid destination enrollment'),$payload['input']);
            }
        } elseif ($action === 'course_change_notification_recipient') {
            $response=$client->courseChangeNotificationRecipient($actorId,$roles,UsocInput::requestId($payload['request_id'] ?? null));
        } elseif ($action === 'course_change_execution_status') {
            $response = $client->courseChangeExecutionStatus($actorId, $roles,
                UsocInput::requestId($payload['request_id'] ?? null));
        } elseif (in_array($action, ['course_change_preview', 'prepare_course_change'], true)) {
            $idInsc = positiveInt($payload['id_insc'] ?? null, 'Invalid enrollment id');
            $idpag = positiveInt($payload['idpag'] ?? null, 'Invalid IDPAG');
            $target = UsocInput::courseChangeTarget($payload['target'] ?? null);
            if ($action === 'course_change_preview') {
                $response = $client->courseChangePreview($actorId, $roles, $idInsc, $idpag, $target);
            } else {
                $fingerprint = $payload['expected_pricing_fingerprint'] ?? null;
                if (!is_string($fingerprint) || preg_match('/^[a-f0-9]{64}$/D', $fingerprint) !== 1) {
                    throw new InvalidArgumentException('Invalid preview fingerprint', 422);
                }
                $response = $client->prepareCourseChange($actorId, $roles, $idInsc, $idpag,
                    UsocInput::requestId($payload['request_id'] ?? null), $target, $fingerprint);
            }
        } elseif ($action === 'issue_entity_invoice') {
            $input = $payload['input'] ?? null;
            if (!is_array($input)) {
                throw new RuntimeException('Invalid USOC entity invoice input', 422);
            }
            foreach (['id_insc', 'idpag'] as $key) {
                $input[$key] = UsocInput::positiveInt($input[$key] ?? null, 'Invalid USOC identity');
            }
            foreach (['student_amount', 'amount'] as $key) {
                $input[$key] = UsocInput::positiveMoney($input[$key] ?? null, 'Invalid USOC amount');
            }
            $response = $client->issueEntityInvoice($actorId, $roles, $input);
        } elseif ($action === 'register_entity_payment') {
            $uuid = trim((string) ($payload['uuid_entity_invoice'] ?? ''));
            $payment = $payload['payment'] ?? null;
            if ($uuid === '' || !is_array($payment)) {
                throw new RuntimeException('Invalid USOC entity payment input', 422);
            }
            $payment['amount'] = UsocInput::positiveMoney($payment['amount'] ?? null, 'Invalid USOC payment amount');
            $response = $client->registerEntityPayment($actorId, $roles, $uuid, $payment);
        } elseif ($action === 'execute_cancellation') {
            $idInsc = positiveInt($payload['id_insc'] ?? null, 'Invalid enrollment id');
            $idpag = positiveInt($payload['idpag'] ?? null, 'Invalid IDPAG');
            $requestId = trim((string) ($payload['request_id'] ?? ''));
            $input = $payload['input'] ?? null;
            if (
                $requestId === ''
                || strlen($requestId) > 120
                || preg_match('/^[A-Za-z0-9._:-]+$/D', $requestId) !== 1
                || !is_array($input)
            ) {
                throw new RuntimeException('Invalid USOC cancellation input', 422);
            }
            require_once $root.'/app/UsocCourseChangeAcademicRuntime.php';
            UsocCourseChangeAcademicRuntime::preflightCancellation($client,$roles,$actorId,$idInsc,$idpag,$requestId);
            // Keep a lookup hint even if the response is lost after SIF commits.
            // Only a fresh, actor-authorized SIF read can authorize the next step.
            if (!is_array($_SESSION['usoc_cancellation_hint']??null)) $_SESSION['usoc_cancellation_hint']=[];
            $_SESSION['usoc_cancellation_hint'][$idInsc]=[
                'actor'=>$actorId,'idpag'=>$idpag,'request_id'=>$requestId,
            ];
            $response = $client->executeCancellation(
                $actorId,
                $roles,
                $requestId,
                $idInsc,
                $idpag,
                $input
            );

            if (
                ($response['ok'] ?? false) === true
                && is_array($response['execution'] ?? null)
                && strtolower((string) ($response['execution']['operation'] ?? '')) === 'cancellation'
            ) {
                if (!isset($_SESSION['usoc_cancellation_execution'])
                    || !is_array($_SESSION['usoc_cancellation_execution'])) {
                    $_SESSION['usoc_cancellation_execution'] = [];
                }
                $_SESSION['usoc_cancellation_execution'][$idInsc] = $requestId;
            }
        } elseif ($action === 'reconcile') {
            $idInsc = positiveInt($payload['id_insc'] ?? null, 'Invalid enrollment id');
            $idpag = positiveInt($payload['idpag'] ?? null, 'Invalid IDPAG');
            $response = $client->reconcile($actorId, $roles, $idInsc, $idpag);
        } else {
            throw new RuntimeException('Unknown USOC action', 422);
        }
    }

    $status = (int) ($response['_http_status'] ?? 200);
    unset($response['_http_status']);

    if ($status === 401 || $status >= 500 || $status === 0) {
        http_response_code(502);
        echo json_encode([
            'ok' => false,
            'error' => 'SIF USOC service unavailable',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return;
    }

    http_response_code($status >= 100 && $status <= 599 ? $status : 502);
    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $exception) {
    $code = (int) $exception->getCode();
    $status = $code >= 400 && $code <= 599 ? $code : 500;
    http_response_code($status);
    echo json_encode([
        'ok' => false,
        'error' => $status >= 500 ? 'USOC operation failed' : $exception->getMessage(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} finally {
    LegacyUsocContext::persist($usuariObject, $intranetObject);
}

function positiveInt(mixed $value, string $message): int
{
    return UsocInput::positiveInt($value, $message);
}
