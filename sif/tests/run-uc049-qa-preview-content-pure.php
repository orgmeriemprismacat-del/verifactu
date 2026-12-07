<?php

declare(strict_types=1);

// Real template + browser projection; no database, HTTP or SMTP.
if (PHP_SAPI !== 'cli') exit(2);
require dirname(__DIR__) . '/src/autoload.php';
require dirname(__DIR__, 2) . '/intranet/Uc049InvoiceMailPreview.php';

use Prisma\Sif\Service\Uc049DevQaInvoiceMailTemplate;
use Prisma\Sif\Service\Uc049FiscalInvoiceMailTemplate;

$passed = 0;
$failed = 0;
$check = static function (bool $ok, string $label) use (&$passed, &$failed): void {
    if ($ok) { ++$passed; echo "PASS $label\n"; }
    else { ++$failed; fwrite(STDERR, "FAIL $label\n"); }
};
$reject = static function (callable $run, string $label) use ($check): void {
    try { $run(); $check(false, $label); }
    catch (RuntimeException $error) { $check(in_array($error->getCode(), [409, 422, 502], true), $label); }
};
$review = [
    'ok' => true, 'status' => 'REVIEW_REQUIRED', 'kind' => 'INVOICE_PDF_REVIEW',
    'subject_preview' => 'Factura F-2026-001 — PrisMa',
    'text_preview' => "S'ha emès la factura F-2026-001. Aquest avís no acredita el cobrament.",
    'document_integrity_verified' => true,
    'relation_scope' => 'SINGLE_ENROLLMENT_UNVERIFIED',
    'reason' => 'VERIFIED_RECIPIENT_EVIDENCE_MISSING',
    'fiscal_contact_evidence' => 'UC069_OPERATOR_SNAPSHOT_CONFIRMED',
    'recipient_authorization' => 'NOT_PROVEN', 'send_allowed' => false, 'outbox_queued' => false,
];
$content = Uc049DevQaInvoiceMailTemplate::render($review);
$response = $review + ['qa_preview' => [
    'subject' => $content['subject'], 'text' => $content['text'],
    'attachment_name' => $content['attachment_name'], 'delivery_scope' => 'DEV_QA_REDIRECT_ONLY',
]];
$view = Uc049InvoiceMailPreview::forBrowser($response);
$check($view['subject_preview'] === $content['subject'] && $view['text_preview'] === $content['text'],
    'browser shows the exact subject and text used by QA composer');
$check(str_starts_with($view['subject_preview'], '[QA] ') && str_contains($view['text_preview'], 'bústia QA'),
    'QA subject and footer are part of the preview');
$check(str_contains($content['html'], 'S&#039;ha') && str_contains($content['html'], '<br />'),
    'HTML uses escaped plain text and preserves line breaks');
$check($view['send_allowed'] === false && $view['recipient_authorization'] === 'NOT_PROVEN'
    && $view['delivery_scope'] === 'DEV_QA_REDIRECT_ONLY', 'preview never grants real-recipient authorization');
$extra = Uc049InvoiceMailPreview::forBrowser($response + [
    'email' => 'private@example.test', 'pdf_bytes' => '%PDF-secret', 'storage_ref' => '/private/example',
    'invoice_uuid' => 'private-id', 'recipient_hash' => str_repeat('a', 64),
]);
$check(!array_intersect(['email', 'pdf_bytes', 'storage_ref', 'invoice_uuid', 'recipient_hash'], array_keys($extra)),
    'internal extra fields are never projected to the browser');
foreach ([1, '2147483647'] as $id) {
    $check(Uc049InvoiceMailPreview::documentId(['document_id' => $id]) === (int) $id, 'canonical document id');
}
foreach ([0, 1.0, true, '01', '1e0', '2147483648', [1], null] as $id) {
    $reject(static fn () => Uc049InvoiceMailPreview::documentId(['document_id' => $id]), 'invalid document type or range');
}
$reject(static fn () => Uc049InvoiceMailPreview::documentId(['document_id' => 1, 'to' => 'other@example.test']),
    'caller cannot supply a recipient');
$reject(static fn () => Uc049InvoiceMailPreview::forBrowser($review), 'old backend without QA content is unavailable');
foreach (['send_allowed' => true, 'outbox_queued' => true, 'document_integrity_verified' => false,
    'recipient_authorization' => 'APPROVED', 'reason' => 'OTHER', 'fiscal_contact_evidence' => 'unknown'] as $key => $value) {
    $reject(static fn () => Uc049InvoiceMailPreview::forBrowser(array_replace($response, [$key => $value])),
        'unsafe or inconsistent preview '.$key);
}
foreach ([['subject', "[QA] bad\r\nBcc: outside@example.test"], ['text', '<script>alert(1)</script>'],
    ['text', "text\u{202E}hidden"], ['text', "bad\xFF"], ['attachment_name', '../private.pdf'],
    ['delivery_scope', 'REAL_RECIPIENT']] as [$key, $value]) {
    $mutated = $response;
    $mutated['qa_preview'][$key] = $value;
    $reject(static fn () => Uc049InvoiceMailPreview::forBrowser($mutated), 'unsafe QA content '.$key);
}
$reject(static fn () => Uc049DevQaInvoiceMailTemplate::render(array_replace($review, ['send_allowed' => true])),
    'shared template rejects a review claiming real send permission');

// The fiscal template consumes the same audited content-only review. The
// confirmed recipient and explicit permission are separate endpoint evidence;
// the browser must enforce that evidence before displaying the fiscal action.
$fiscalScope = 'CONFIRMED_FISCAL_CONTACT';
$fiscalContent = Uc049FiscalInvoiceMailTemplate::render($review);
$fiscalResponse = array_replace($review, [
    'recipient_authorization' => $fiscalScope, 'send_allowed' => true,
    'fiscal_preview' => [
        'subject' => $fiscalContent['subject'], 'text' => $fiscalContent['text'],
        'attachment_name' => $fiscalContent['attachment_name'], 'delivery_scope' => $fiscalScope,
    ],
]);
$fiscalView = Uc049InvoiceMailPreview::forBrowser($fiscalResponse, $fiscalScope);
$check($fiscalContent['subject'] === $review['subject_preview']
    && $fiscalContent['text'] === $review['text_preview']
    && $fiscalContent['attachment_name'] === 'factura.pdf',
    'fiscal template uses the exact audited invoice notice and fixed attachment name');
$check($fiscalView['subject_preview'] === $fiscalContent['subject']
    && $fiscalView['text_preview'] === $fiscalContent['text']
    && $fiscalView['attachment_name'] === $fiscalContent['attachment_name'],
    'fiscal browser preview matches the exact composer subject, text and attachment');
$check($fiscalContent['html'] === '<p>' . nl2br(htmlspecialchars($review['text_preview'],
    ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) . '</p>',
    'fiscal HTML is escaped from the exact plain text');
$check($fiscalView['delivery_scope'] === $fiscalScope && $fiscalView['send_allowed'] === true
    && $fiscalView['recipient_authorization'] === $fiscalScope
    && $fiscalView['fiscal_contact_evidence'] === 'UC069_OPERATOR_SNAPSHOT_CONFIRMED'
    && $fiscalView['outbox_queued'] === false,
    'fiscal preview carries confirmed authorization without claiming an enqueue');
$check(!str_starts_with($fiscalContent['subject'], '[QA] ')
    && !str_contains($fiscalContent['text'], 'bústia QA')
    && $fiscalContent['attachment_name'] !== $content['attachment_name'],
    'fiscal notice has no QA transport wording or QA attachment name');

foreach ([
    'fiscal_contact_evidence' => 'NO_OPERATOR_CONFIRMATION_RECORD',
    'recipient_authorization' => 'NOT_PROVEN',
    'send_allowed' => false,
    'outbox_queued' => true,
    'document_integrity_verified' => false,
    'reason' => 'COMPLEX_FISCAL_RECEIVER_SCOPE',
] as $key => $value) {
    $reject(static fn () => Uc049InvoiceMailPreview::forBrowser(
        array_replace($fiscalResponse, [$key => $value]), $fiscalScope),
        'fiscal browser refuses missing or inconsistent evidence ' . $key);
}
$unconfirmed = $fiscalResponse;
unset($unconfirmed['fiscal_contact_evidence']);
$reject(static fn () => Uc049InvoiceMailPreview::forBrowser($unconfirmed, $fiscalScope),
    'fiscal browser requires a present UC069 confirmed snapshot');
$qaUnconfirmed = Uc049InvoiceMailPreview::forBrowser(array_replace($response,
    ['fiscal_contact_evidence' => 'NO_OPERATOR_CONFIRMATION_RECORD']));
$check($qaUnconfirmed['recipient_authorization'] === 'NOT_PROVEN'
    && $qaUnconfirmed['send_allowed'] === false,
    'QA remains an unauthorized preview when operator confirmation is absent');
$reject(static fn () => Uc049InvoiceMailPreview::forBrowser($response, $fiscalScope),
    'QA response cannot be consumed as a fiscal preview');
$reject(static fn () => Uc049InvoiceMailPreview::forBrowser($fiscalResponse),
    'fiscal response cannot be consumed by the default QA projection');
$reject(static fn () => Uc049InvoiceMailPreview::forBrowser($fiscalResponse, 'FISCAL_CONTACT'),
    'browser scope is an exact allowlist, not a recipient type');
foreach ([
    ['attachment_name', 'factura-dev-qa.pdf'],
    ['delivery_scope', 'DEV_QA_REDIRECT_ONLY'],
    ['subject', "Factura\r\nBcc: outside@example.test"],
    ['text', '<script>alert(1)</script>'],
    ['text', "text\u{202E}hidden"],
    ['text', "bad\xFF"],
    ['attachment_name', '../private.pdf'],
] as [$key, $value]) {
    $mutated = $fiscalResponse;
    $mutated['fiscal_preview'][$key] = $value;
    $reject(static fn () => Uc049InvoiceMailPreview::forBrowser($mutated, $fiscalScope),
        'fiscal content rejects foreign scope, attachment or unsafe text ' . $key);
}
$missingFiscalContent = $fiscalResponse;
unset($missingFiscalContent['fiscal_preview']);
$missingFiscalContent['qa_preview'] = $response['qa_preview'];
$reject(static fn () => Uc049InvoiceMailPreview::forBrowser($missingFiscalContent, $fiscalScope),
    'fiscal projection never falls back to available QA content');

$internal = [
    'to' => 'private@example.test', 'cc' => ['copy@example.test'], 'bcc' => ['hidden@example.test'],
    'email' => 'private@example.test', 'pdf_bytes' => '%PDF-private', 'storage_ref' => '/private/example',
    'invoice_uuid' => '11111111-2222-4333-8444-555555555555',
    'recipient_hash' => str_repeat('b', 64), 'document_sha256' => str_repeat('c', 64),
    'signed_url' => 'https://example.test/private?token=secret',
];
$privateFiscalResponse = $fiscalResponse + $internal;
$privateFiscalResponse['fiscal_preview'] += $internal;
$publicFiscalView = Uc049InvoiceMailPreview::forBrowser($privateFiscalResponse, $fiscalScope);
$check($publicFiscalView === $fiscalView
    && !array_intersect(array_keys($internal), array_keys($publicFiscalView)),
    'fiscal browser output excludes internal metadata from top-level and nested content');
$allowedBrowserKeys = ['ok', 'status', 'subject_preview', 'text_preview', 'attachment_name',
    'delivery_scope', 'document_integrity_verified', 'relation_scope', 'reason',
    'fiscal_contact_evidence', 'recipient_authorization', 'send_allowed', 'outbox_queued'];
$actualBrowserKeys = array_keys($publicFiscalView);
sort($allowedBrowserKeys);
sort($actualBrowserKeys);
$check($actualBrowserKeys === $allowedBrowserKeys,
    'fiscal browser response has only the approved public projection fields');
$reject(static fn () => Uc049FiscalInvoiceMailTemplate::render(array_replace($review,
    ['recipient_authorization' => $fiscalScope, 'send_allowed' => true])),
    'fiscal template does not turn preview input into recipient authorization');
echo "UC049 QA/fiscal preview content: $passed PASS / $failed FAIL\n";
exit($failed === 0 ? 0 : 1);
