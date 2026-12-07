<?php

declare(strict_types=1);

/** UC-049 private summary allowlist — no SQL, network, PDF or SMTP. */
if (PHP_SAPI !== 'cli') exit(2);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\Uc049PreviewSummaryPolicy;

$base = [
    'document_integrity_verified' => true,
    'fiscal_contact_evidence' => 'NO_OPERATOR_CONFIRMATION_RECORD',
    'relation_scope' => 'SINGLE_ENROLLMENT_UNVERIFIED',
    'reason' => 'VERIFIED_RECIPIENT_EVIDENCE_MISSING',
    'subject_preview' => 'Factura A-2026-0001 — PrisMa',
    'text_preview' => 'Factura emesa. Consulta el document en un canal autoritzat.',
    'recipient_authorization' => 'NOT_PROVEN',
    'send_allowed' => false,
    'outbox_queued' => false,
];
$passed = 0;
$failed = 0;
$check = static function (bool $ok, string $label) use (&$passed, &$failed): void {
    if ($ok) { ++$passed; echo "PASS {$label}\n"; }
    else { ++$failed; fwrite(STDERR, "FAIL {$label}\n"); }
};
$reject = static function (array $review, string $label) use ($check): void {
    try {
        Uc049PreviewSummaryPolicy::assertSafe($review);
        $check(false, $label);
    } catch (SifException $exception) {
        $check($exception->getCode() === 409, $label);
    } catch (Throwable $exception) {
        $check(false, $label . ' unexpected ' . $exception::class);
    }
};
set_error_handler(static fn (int $severity, string $message): never => throw new ErrorException($message, 0, $severity));
try {
    Uc049PreviewSummaryPolicy::assertSafe($base);
    $check(true, 'unverified enrollment preview accepted without send');
    Uc049PreviewSummaryPolicy::assertSafe(array_replace($base, [
        'fiscal_contact_evidence' => 'UC069_OPERATOR_SNAPSHOT_CONFIRMED',
    ]));
    $check(true, 'confirmed UC069 profile remains review-only');
    Uc049PreviewSummaryPolicy::assertSafe(array_replace($base, [
        'relation_scope' => 'COMPLEX_REVIEW_REQUIRED',
        'reason' => 'COMPLEX_FISCAL_RECEIVER_SCOPE',
    ]));
    $check(true, 'complex fiscal recipient review is accepted without send');

    foreach ([
        'missing evidence' => ['fiscal_contact_evidence' => null],
        'not evaluated evidence' => ['fiscal_contact_evidence' => 'NOT_EVALUATED'],
        'mail sent evidence' => ['fiscal_contact_evidence' => 'SENT'],
        'array evidence' => ['fiscal_contact_evidence' => ['bad']],
        'unknown relation scope' => ['relation_scope' => 'AUTHORIZED'],
        'array relation scope' => ['relation_scope' => ['SINGLE_ENROLLMENT_UNVERIFIED']],
        'inconsistent reason' => ['reason' => 'COMPLEX_FISCAL_RECEIVER_SCOPE'],
        'array reason' => ['reason' => ['VERIFIED_RECIPIENT_EVIDENCE_MISSING']],
        'unverified document integrity' => ['document_integrity_verified' => false],
        'array document integrity' => ['document_integrity_verified' => [true]],
        'empty subject' => ['subject_preview' => ''],
        'subject CRLF injection' => ['subject_preview' => "Factures\r\nBcc:bad@example.test"],
        'subject NUL injection' => ['subject_preview' => "Invoice\0bad"],
        'subject invalid UTF-8' => ['subject_preview' => "Invoice\xFF"],
        'subject invisible format' => ['subject_preview' => "Invoice\u{200B}bad"],
        'subject HTML delimiter' => ['subject_preview' => '<script>'],

        'subject oversized' => ['subject_preview' => str_repeat('A', 181)],
        'array subject' => ['subject_preview' => ['bad']],
        'empty text' => ['text_preview' => ''],
        'text NUL injection' => ['text_preview' => "Private\0invoice"],
        'text invalid UTF-8' => ['text_preview' => "Private\xFF"],
        'text invisible format' => ['text_preview' => "Private\u{200B}invoice"],
        'text HTML delimiter' => ['text_preview' => '<invoice>'],
        'text ESC control' => ['text_preview' => "Private\x1Binvoice"],

        'text oversized' => ['text_preview' => str_repeat('x', 1001)],
        'array text' => ['text_preview' => ['bad']],
        'falsely proven recipient' => ['recipient_authorization' => 'PROVEN'],
        'sending permission' => ['send_allowed' => true],
        'outbox claim' => ['outbox_queued' => true],
        'missing send flag' => ['send_allowed' => null],
        'missing outbox flag' => ['outbox_queued' => null],
    ] as $name => $change) {
        $reject(array_replace($base, $change), $name);
    }
} finally {
    restore_error_handler();
}
echo "UC049 preview summary pure: {$passed} PASS / {$failed} FAIL\n";
exit($failed === 0 ? 0 : 1);
