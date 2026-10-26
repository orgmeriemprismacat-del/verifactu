'use strict';

// UC049: separate fiscal-document preview audit from the UC058 email outbox.
// Structural only; native PHP behavior is tested by the audited preview runner.
// This check does NOT open a DB, send mail or execute a request.
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../../..');
const load = p => fs.readFileSync(path.join(root, p), 'utf8');
const service = load('sif/src/Service/Uc049PreviewAuditService.php');
const summary = load('sif/src/Service/Uc049PreviewSummaryPolicy.php');
const summaryTest = load('sif/tests/run-uc049-preview-summary-pure.php');
const endpoint = load('sif/public/api/notifications/uc049-preview.php');
const runner = load('sif/tests/run-uc049-preview-audit-no-db.php');
let pass = 0;
let fail = 0;
const check = (name, ok) => {
  if (ok) { ++pass; console.log('PASS ' + name); }
  else { ++fail; console.error('FAIL ' + name); }
};
const started = service.indexOf("$this->append($event, 'REQUESTED', 'BEFORE_PRIVATE_READ');");
const read = service.indexOf('$this->inspector->inspect(');
const finished = service.indexOf("$this->append($event, 'ALLOWED', 'REVIEW_ONLY_NO_SEND');");
check('audit always precedes private read', started >= 0 && started < read);
check('audit must not run within outer transaction', service.includes('$this->db->inTransaction()') && service.includes('audit requires autocommit boundary'));
check('PDO silent write failures cannot masquerade as audit', service.includes('PDO::ATTR_ERRMODE') && service.includes('PDO::ERRMODE_EXCEPTION'));

check('invalid SHA-256 rejected before any custody read',
  started >= 0 &&
  service.indexOf("throw SifException::conflict('UC049 persisted PDF checksum is invalid');") > started &&
  service.indexOf("throw SifException::conflict('UC049 persisted PDF checksum is invalid');") < read &&
  runner.includes("'malformed SHA blocked before private read'"));
check('malformed hash recorded after REQUESTED as FAILED without opening custody',
  runner.includes('malformed hash type gives audited 409 without warnings')
  && runner.includes('array metadata SHA causes durable FAILED before private read')
  && service.includes("$expectedHash = is_string($rawHash) ? strtolower(trim($rawHash)) : '';")
  && started < service.indexOf('UC049 persisted PDF checksum is invalid'));
check('malformed preview UUID and SHA fail before ALLOWED without PHP warning',
  service.includes("!is_string($review['invoice_uuid'] ?? null)")
  && service.includes("!is_string($review['document_sha256'] ?? null)")
  && runner.includes('array invoice_uuid')
  && runner.includes('array document_sha256')
  && runner.includes('malformed preview'));
check('terminal audit after private read', read >= 0 && read < finished);
check('failure audit remains in exception path', service.includes("$this->append($event, $result, $reason);") && service.includes('throw $error;'));
check('audit pins same SHA across metadata and private read', service.includes("$rawHash = $document['HASH_FITXER'] ?? null;") && service.includes('is_string($rawHash)') && service.includes("($review['document_sha256'] ?? null)") && service.includes('hash_equals($expectedHash,'));
check('audit result is distinct from SMTP delivery', service.includes("'action' => 'PREVIEW'") && !service.includes("'action' => 'SEND'"));
check('unambiguous outcomes', service.includes("'REQUESTED'") && service.includes("'ALLOWED'") && service.includes("'DENIED'") && service.includes("'FAILED'"));
check('uses canonical audit repository', service.includes('FiscalDocumentAccessRepository') && service.includes('$this->access->append('));
check('document identification originates in DB', service.includes('$this->documents->findById(') && service.includes("$document['UUID_FACTURA'] ?? null"));
check('invalid external actor denied before DB', service.indexOf('assertInternalFullReader(') < service.indexOf('$this->documents->findById('));
check('requires signed API and request ID', service.includes("'INTERNAL_API'") && service.includes("['request_id']"));
check('audit rows bind actor role and correlation', service.includes("'actor_role' => $role") && service.includes("'correlation_id' => $requestId"));
check('review cannot grant send or recipient', service.includes("($review['send_allowed'] ?? null) !== false") && service.includes("($review['recipient_authorization'] ?? null) !== 'NOT_PROVEN'"));
check('failed terminal audit blocks response', finished < service.lastIndexOf('return $review;') && service.includes("SifException::unavailable('UC049 fiscal preview audit could not be persisted')"));
check('API passes through preview audit wrapper', endpoint.includes('new Uc049PreviewAuditService(') && endpoint.includes('new FiscalDocumentAccessRepository(new UuidGenerator())'));
check('HMAC claim before audit wrapper', endpoint.indexOf('->authenticate(') < endpoint.indexOf('new Uc049PreviewAuditService('));
check('endpoint cannot claim notification or send SMTP', !/NotificationOutboxRepository|NotificationOutboxDeliveryService|PHPMailer|->enqueue\s*\(|->send\s*\(/.test(endpoint));
check('runner covers first and terminal audit failures', runner.includes('audit unavailable BEFORE bytes') && runner.includes('audit unavailable AFTER bytes'));
check('runner uses final repositories not subclasses', runner.includes('new FiscalDocumentAccessRepository(new UuidGenerator())') && runner.includes('new DocumentAccessRepository()'));
check('preview summary is validated before successful ALLOWED audit',
  service.includes('Uc049PreviewSummaryPolicy::assertSafe($review);')
  && service.indexOf('Uc049PreviewSummaryPolicy::assertSafe($review);') < finished);
check('contact evidence and fiscal scope never produce SEND permission',
  summary.includes('UC069_OPERATOR_SNAPSHOT_CONFIRMED')
  && summary.includes('NO_OPERATOR_CONFIRMATION_RECORD')
  && summary.includes("'recipient_authorization'")
  && summary.includes("'send_allowed'")
  && summary.includes("'outbox_queued'")
  && summaryTest.includes('sending permission')
  && summaryTest.includes('outbox claim'));
check('preview cannot contain HTTP/header injection or unvalidated message text',
  summary.includes('strpbrk($subject')
  && summary.includes('str_contains($body')
  && summaryTest.includes('subject CRLF injection')
  && summaryTest.includes('subject NUL injection'));
check('preview rejects invalid UTF-8 and invisible markup/control text',
  summary.includes("preg_match('//u', $subject)")
  && summary.includes("preg_match('//u', $body)")
  && summary.includes('\\p{Cf}')
  && summaryTest.includes('subject invalid UTF-8')
  && summaryTest.includes('subject invisible format')
  && summaryTest.includes('text invalid UTF-8')
  && summaryTest.includes('text ESC control'));
console.log('UC049 preview audit structural: ' + pass + ' PASS / ' + fail + ' FAIL');
process.exit(fail ? 1 : 0);
