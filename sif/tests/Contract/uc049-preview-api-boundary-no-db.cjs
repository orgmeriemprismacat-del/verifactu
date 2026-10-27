'use strict';

// UC049 static guard: either preview is read/audit only, never queue/SMTP.
// Read only local source files: no DB, network, SMTP, build or configuration.
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../../..');
const endpoint = fs.readFileSync(path.join(root, 'sif/public/api/notifications/uc049-preview.php'), 'utf8');
const input = fs.readFileSync(path.join(root, 'sif/src/Service/Uc049PreviewRequest.php'), 'utf8');
const rawPolicy = fs.readFileSync(path.join(root, 'sif/src/Service/Uc049PreviewSummaryPolicy.php'), 'utf8');
const cliTest = fs.readFileSync(path.join(root, 'sif/tests/run-uc049-preview-api-no-db.php'), 'utf8');
let pass = 0;
let fail = 0;
function check(label, ok) {
    if (ok) { ++pass; console.log('PASS ' + label); }
    else { ++fail; console.error('FAIL ' + label); }
}
const gate = endpoint.indexOf("getenv('SIF_UC049_PREVIEW_ENABLED') !== '1'");
const config = endpoint.indexOf("'/config/sif.php'");
const db = endpoint.indexOf('ConnectionFactory::make(');
const auth = endpoint.indexOf('new InternalApiAuthenticator(');
const service = endpoint.indexOf('new Uc049InvoiceMailInspectionService(');
check('environment gate before application config/db', gate > -1 && gate < config && config < db);
check('QA DEV default-on and TEST opt-in, fiscal environment separately resolved', endpoint.includes("$environment !== 'development'") && endpoint.includes("$environment !== 'test' || getenv('SIF_UC049_PREVIEW_ENABLED') !== '1'") && endpoint.includes('Uc049InvoiceMailScope::assertEnvironment($scope)'));
check('private environment loaded before gate without DB', endpoint.indexOf("'/config/load-runtime-secrets.php'") >= 0 && endpoint.indexOf("'/config/load-runtime-secrets.php'") < gate);
check('POST-only and no GET data leaks', endpoint.includes("'REQUEST_METHOD'") && endpoint.includes("'POST'") && endpoint.includes("'METHOD_NOT_ALLOWED'"));
check('JSON-only media type', endpoint.includes("application\\/json") && endpoint.includes('INVALID_MEDIA_TYPE'));
check('bounded input before DB', endpoint.includes("8193") && endpoint.includes("8192") && endpoint.indexOf('8193') < db);
check('invalid JSON maps to 422', endpoint.includes('JsonException') && endpoint.includes("SifException::validation('UC049 invalid JSON')"));
check('strict single-field input and canonical ID', input.includes("array_keys($payload) !== ['document_id']") && input.includes('DocumentDownloadId::fromJson('));
check('payload cannot set email/send/template', !input.includes("'recipient'") && !input.includes("'send'") && !input.includes("'template_code'"));
check('separate signed HMAC paths', endpoint.includes("'/api/notifications/uc049-preview.php'") && endpoint.includes("'/api/notifications/uc049-preview-fiscal.php'") && endpoint.includes('new InternalApiAuthenticator('));
check('HMAC replay claim before data access', endpoint.includes('new InternalApiRequestRepository()') && auth >= 0 && auth < service);
check('role full-read resolution before preview', endpoint.includes('new InternalInvoiceScopeResolver($fullRoles)') && endpoint.indexOf('->resolve($actor)') < service);
check('existing private reader and fiscal snapshot verifier used', endpoint.includes('new PrivateDocumentStore(') && endpoint.includes('new Uc049InvoiceMailInspectionService('));
check('always REVIEW_REQUIRED', endpoint.includes("'status' => 'REVIEW_REQUIRED'"));
check('preview never queues and raw review remains non-authorizing', endpoint.includes("'outbox_queued' => false")
    && rawPolicy.includes("($review['send_allowed'] ?? null) !== false"));
check('only fixed fiscal scope advertises send after authoritative recipient resolution',
    endpoint.includes("'send_allowed' => $scope === Uc049InvoiceMailScope::FISCAL")
    && endpoint.includes('new Uc049FiscalMailRecipientResolver()')
    && endpoint.indexOf('new Uc049FiscalMailRecipientResolver()') < endpoint.indexOf("'send_allowed' =>"));
check('recipient authorization stays distinct by scope', endpoint.includes("? 'CONFIRMED_FISCAL_CONTACT' : 'NOT_PROVEN'"));
check('no PII/bytes returned', !endpoint.includes("'bytes' =>") && !endpoint.includes("'recipient_hash' =>") && !endpoint.includes("'invoice_uuid' =>"));
check('errors sanitized rather than raw exception', endpoint.includes("'status' => 'REVIEW_UNAVAILABLE'") && !endpoint.includes('JsonResponse::fromThrowable('));
check('no direct SMTP or outbox writes', !/(?:PHPMailer|NotificationOutboxRepository|\->enqueue\s*\(|\->send\s*\(|\bINSERT\b|\bUPDATE\b|\bDELETE\b)/.test(endpoint));
check('subprocess regression is isolated', cliTest.includes('proc_open(') && cliTest.includes("stream_wrapper_unregister('php')") && cliTest.includes('no DB'));
check('QA HTTP client cannot opt in to production', cliTest.includes('PROD feature always blocked') && cliTest.includes('PRE feature always blocked'));
check('UC069 raw contact evidence is read-only; fixed fiscal policy is a separate step',
    endpoint.includes('new Uc049FiscalContactEvidenceReader()')
    && endpoint.includes("'fiscal_contact_evidence' => $review['fiscal_contact_evidence']")
    && endpoint.includes('new Uc049FiscalMailRecipientResolver()')
    && rawPolicy.includes("($review['recipient_authorization'] ?? null) !== 'NOT_PROVEN'"));
console.log('UC049 preview API structure: ' + pass + ' PASS / ' + fail + ' FAIL');
process.exit(fail === 0 ? 0 : 1);
