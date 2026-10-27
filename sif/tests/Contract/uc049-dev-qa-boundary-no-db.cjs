'use strict';

/**
 * Read-only structural security contract for UC-049 DEV QA outbox path.
 * It does NOT simulate PHP, MySQL, SMTP or a confirmed host deployment.
 */
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../../..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');
const input = read('sif/src/Service/Uc049DevQaSendRequest.php');
const endpoint = read('sif/public/api/notifications/uc049-send-dev.php');
const sender = read('sif/src/Service/Uc049DevQaSendService.php');
const composer = read('sif/src/Service/Uc049DevQaInvoiceMailComposer.php');
const routing = read('sif/src/Service/NotificationMailComposer.php');
const worker = read('sif/src/Service/PrivatePaymentNotificationWorker.php');
const transport = read('sif/src/Service/NotificationPhpMailerTransport.php');
const statusService = read('sif/src/Service/Uc049QaDeliveryStatusService.php');
const cancellation = read('sif/src/Service/Uc049QaCancellationService.php');
const cancelApi = read('sif/public/api/notifications/uc049-cancel-dev.php');
const cancelBridge = read('intranet/ajax/alumnes/sifUc049QaCancel.php');
const statusApi = read('sif/public/api/notifications/uc049-status-dev.php');
const statusBridge = read('intranet/ajax/alumnes/sifUc049QaStatus.php');
const statusClient = read('intranet/SifInternalApiClient.php');
const manifest = JSON.parse(read('sif/config/pay-domain-deployment.json'));
let passed = 0, failed = 0;
function check(ok,label){if(ok){++passed;console.log('PASS '+label);}else{++failed;console.error('FAIL '+label);}}
check(input.includes("'SEND_DEV_TEST_ONLY'") && input.includes('array_keys(') && input.includes('sort($keys)'), 'only strict confirmed command fields');
check(!/to\W+=>|cc\W+=>|bcc\W+=>/.test(input) && input.includes('DocumentDownloadId::fromJson'), 'sender accepts no browser recipient or file');
check(endpoint.includes("getenv('SIF_ENV') !== 'development'") && endpoint.includes("'/api/notifications/uc049-send-dev.php'"), 'signed exact route DEV only');
check(endpoint.includes('InternalApiAuthenticator') && endpoint.includes('InternalInvoiceScopeResolver') && endpoint.includes('Uc049DevQaSendRequest::parse'), 'existing signed actor and scope');
check(endpoint.includes("file_get_contents('php://input', false, null, 0, 8193)") && endpoint.includes('strlen($raw) > 8192'), 'bounded request before HMAC');
check(sender.includes('getenv(\'SIF_DEV_SMTP_TEST_RECIPIENT\')') && sender.includes("getenv('SIF_NOTIFICATION_SMTP_ENABLED') !== '1'"), 'DEV mail sink must be configured');
check(sender.indexOf('$this->preview->inspect(') < sender.indexOf('$db->beginTransaction()'), 'verified audited document BEFORE queue');
check(sender.includes('Uc049PreviewSummaryPolicy::assertSafe') && sender.includes("'recipient_authorization' => 'NOT_PROVEN_FOR_REAL_RECIPIENT'"), 'QA does not imply real recipient permission');
check(sender.includes("'idempotency_key' => $key") && sender.includes("'command_id' => $commandId") && sender.includes('UC049|DEV_QA|'), 'command id stable idempotency');
check(sender.includes('$this->outbox->enqueue(') && sender.includes('$this->audit->append(')
  && sender.indexOf('$db->beginTransaction()') < sender.indexOf('$this->outbox->enqueue(')
  && sender.indexOf('$this->audit->append(') < sender.indexOf('$db->commit()'), 'queue and operational audit commit atomically');
check(sender.includes('$db->rollBack()') && !/\bmail\s*\(|PHPMailer|->send\s*\(/.test(sender), 'producer has no direct mail transport');
check(composer.includes("getenv('SIF_ENV') !== 'development'") && composer.includes("getenv('SIF_DEV_SMTP_TEST_RECIPIENT')"), 'composer enforces QA sink and DEV on every render');
check(composer.includes("('UC049_DEV_INVOICE_QA'") || composer.includes("!== 'UC049_DEV_INVOICE_QA'"), 'composer checks exact template');
check(composer.includes('Uc049InvoiceMailInspectionService') && composer.includes('Uc049FiscalContactEvidenceReader'), 'worker revalidates frozen invoice and UC069 evidence');
check(composer.includes('FiscalDocumentAccessRepository') && composer.includes("'MAIL_PREPARE'") && composer.includes("'REQUESTED'") && composer.includes("'ALLOWED'") && composer.includes("'FAILED'"), 'per-preparation append-only audit');
check(composer.includes('PrivateDocumentStore($documentRoot)') && composer.includes('readVerified($ref, $storedSha)'), 'verified PDF bytes loaded privately');
check(composer.includes("($row['RECIPIENT_HASH'] ?? null)") && composer.includes("hash('sha256', $email)"), 'recipient hash revalidated');
check(composer.includes("'attachments' => [[") && !/->send\s*\(|PHPMailer/.test(composer), 'verified attachment prepared, UC058 owns SMTP');
check(composer.includes("'to' => $qa") && !composer.includes("'to' => $email"),
  'QA composition can only address the private test sink, independently of transport redirect');
check(routing.includes("if ($code === 'UC049_DEV_INVOICE_QA') return (new Uc049DevQaInvoiceMailComposer())"), 'shared composer dispatch');
check(worker.includes("'UC049_DEV_INVOICE_QA'") && worker.includes("getenv('SIF_ENV') !== 'development'") && worker.includes("'QA_ENV_DENIED'"), 'worker cannot process QA messages outside DEV');
check(worker.includes('$this->delivery->claim(') && worker.includes('$this->delivery->complete(') && worker.includes('$this->transport->send('), 'existing claim/ACK/SMTP reusable');
check(transport.includes("'development'") && transport.includes("'dev_test_recipient'") && transport.includes('$mail->addAddress($destination)'), 'transport uses private DEV destination');
const required=[
  'public/api/notifications/uc049-preview.php',
  'public/api/notifications/uc049-send-dev.php',
  'src/Service/Uc049DevQaSendRequest.php',
  'src/Service/Uc049DevQaSendService.php',
  'src/Service/Uc049DevQaInvoiceMailComposer.php',
  'src/Service/Uc049PreviewAuditService.php',
  'src/Service/Uc049InvoiceMailInspectionService.php',
];
check(required.every(x=>manifest.sifFiles.includes(x)), 'PAY manifest includes every UC049 QA entrypoint');
check(required.every(x=>manifest.sifFiles.filter(y=>y===x).length===1), 'manifest paths unique');
check(statusService.includes('NotificationOutboxRepository') && statusService.includes('notification_delivery_attempt'), 'status reads same outbox and attempt ledger');
check(statusService.includes("($payload['command_id'] ?? null) !== $commandId") && statusService.includes("hash_equals($actorHash, $payload['actor_sha256'])"), 'status proof bound to original command and actor');
check(statusService.includes("($latest['STATUS'] ?? null) === 'SENT'") && statusService.includes("'smtp_accepted' => $accepted"), 'accepted SMTP only with attempt');
check(statusService.includes("'SENDING' => 'AMBIGUOUS_REVIEW'") && !statusService.includes('->send(') && !statusService.includes('->claim('), 'unknown delivery never retried from status reader');
check(statusService.includes("['PENDING', 'CANCELLED', 'FAILED']")
  && statusService.includes("['SENDING', 'SENT']"), 'terminal outbox state cannot contradict an in-flight or accepted SMTP attempt');
check(statusApi.includes("'/api/notifications/uc049-status-dev.php'") && statusApi.includes('InternalApiAuthenticator') && statusApi.includes("getenv('SIF_ENV') !== 'development'"), 'status endpoint HMAC and DEV hard gate');
check(statusBridge.includes('assertCsrf') && statusBridge.includes('assertSameOrigin') && statusClient.includes('readUc049DevInvoiceQaStatus('), 'intranet status uses session controls and signed PAY client');
check(['public/api/notifications/uc049-status-dev.php','src/Service/Uc049QaDeliveryStatusService.php'].every(p=>manifest.sifFiles.includes(p)), 'PAY release includes status endpoint and service');
check(cancellation.includes('cancelPending($db, $uuid,') && cancellation.includes('UC049_QA_OPERATOR_CANCEL'), 'QA cancellation delegates to canonical UC058 outbox');
check(cancellation.includes("'AMBIGUOUS_REVIEW'") && cancellation.includes("'SENT'") && cancellation.includes("'FAILED_REVIEW'"), 'QA cancellation refuses attempted/ambiguous SMTP');
check(cancellation.indexOf('$this->reader->read(') < cancellation.indexOf('$this->delivery->cancelPending('), 'actor-bound HMAC status read before cancellation');
check(!cancellation.includes('->send(') && !cancellation.includes('->requeue('), 'cancel does not send or requeue SMTP');
check(cancelApi.includes("'/api/notifications/uc049-cancel-dev.php'") && cancelApi.includes('InternalApiAuthenticator'), 'cancel route authenticated by exact HMAC path');
check(cancelApi.includes("'CANCEL_UNSENT_DEV_QA'") && cancelApi.includes("getenv('SIF_ENV') !== 'development'"), 'cancel request strict confirmation and DEV-only');
check(cancelBridge.includes('assertSameOrigin()') && cancelBridge.includes('assertCsrf($_SERVER)')
  && cancelBridge.includes('cancelUc049DevInvoiceQa('), 'intranet cancel CSRF and canonical signed client');
check(['public/api/notifications/uc049-cancel-dev.php','src/Service/Uc049QaCancellationService.php'].every(p=>manifest.sifFiles.includes(p)), 'PAY manifest includes QA cancellation');
console.log('UC049 QA boundary: '+passed+' PASS / '+failed+' FAIL (structural only)');
process.exit(failed?1:0);
