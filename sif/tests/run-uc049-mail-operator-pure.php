<?php

declare(strict_types=1);

/** Real read/write scope resolvers and UC049 operator guard; no DB or SMTP. */
if (PHP_SAPI !== 'cli') exit(2);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InternalInvoiceIssueScopeResolver;
use Prisma\Sif\Service\InternalInvoiceScopeResolver;
use Prisma\Sif\Service\Uc049InvoiceEmailPreflight;
use Prisma\Sif\Service\Uc049InvoiceMailScope;

$pass = 0; $fail = 0;
$check = static function (bool $ok, string $label) use (&$pass, &$fail): void {
    if ($ok) { ++$pass; echo "PASS {$label}\n"; }
    else { ++$fail; fwrite(STDERR, "FAIL {$label}\n"); }
};
$reject = static function (callable $run, string $label) use ($check): void {
    try { $run(); $check(false, $label . ': unexpectedly authorized'); }
    catch (SifException $error) { $check($error->getCode() === 403, $label); }
    catch (Throwable $error) { $check(false, $label . ': unexpected ' . $error::class); }
};
$read = new InternalInvoiceScopeResolver(['AUDITOR', 'FACTURACIO'], ['GESTIO_MINIMA']);
$write = new InternalInvoiceIssueScopeResolver(['FACTURACIO']);
$base = [
    'actor_id' => 'operador-sintetic', 'source_channel' => 'INTERNAL_API',
    'request_id' => '11111111-2222-4333-8444-555555555555',
];
set_error_handler(static fn(int $severity, string $message): never => throw new ErrorException($message, 0, $severity));
try {
    $auditor = $read->resolve($base + ['roles' => ['AUDITOR']]);
    Uc049InvoiceEmailPreflight::assertInternalFullReader($auditor);
    $check($auditor['invoice_scope']['projection'] === 'FULL', 'auditor retains its existing fiscal full-read authorization');
    $reject(static fn() => Uc049InvoiceMailScope::assertOperator($auditor),
        'FULL invoice-read authorization alone never grants a mail mutation');
    $reject(static fn() => $write->resolve($auditor), 'configured invoice-write resolver rejects read-only AUDITOR');
    $forged = $auditor + [
        'invoice_issue_scope_source' => 'INTERNAL_ROLE', 'invoice_issue_scope' => ['issue' => true],
        'invoice_issue_role' => 'AUDITOR',
    ];
    $reject(static fn() => $write->resolve($forged), 'inbound scope-shaped data cannot bypass server write-role resolution');

    $operator = $write->resolve($read->resolve($base + ['roles' => [' facturacio ']]));
    Uc049InvoiceEmailPreflight::assertInternalFullReader($operator);
    Uc049InvoiceMailScope::assertOperator($operator);
    $check($operator['invoice_issue_scope'] === ['issue' => true]
        && $operator['invoice_issue_scope_source'] === 'INTERNAL_ROLE'
        && $operator['invoice_issue_role'] === 'FACTURACIO',
        'existing configured invoice writer resolves the exact operator proof');
    $check($operator['invoice_scope_role'] === 'FACTURACIO' && $operator['roles'] === ['FACTURACIO'],
        'role normalization is performed by the existing authoritative resolvers');

    $dual = $write->resolve($read->resolve($base + ['roles' => ['AUDITOR', 'FACTURACIO']]));
    Uc049InvoiceMailScope::assertOperator($dual);
    $check($dual['invoice_scope_role'] === 'AUDITOR' && $dual['invoice_issue_role'] === 'FACTURACIO',
        'dual-role actor keeps distinct effective read and mutation roles');

    foreach ([
        'missing issue scope' => ['invoice_issue_scope' => null],
        'false issue scope' => ['invoice_issue_scope' => ['issue' => false]],
        'integer issue scope' => ['invoice_issue_scope' => ['issue' => 1]],
        'string issue scope' => ['invoice_issue_scope' => ['issue' => 'true']],
        'external scope source' => ['invoice_issue_scope_source' => 'EXTERNAL_ASSERTION'],
        'missing effective role' => ['invoice_issue_role' => null],
        'empty effective role' => ['invoice_issue_role' => ''],
        'oversized effective role' => ['invoice_issue_role' => str_repeat('A', 81)],
        'role not in signed roles' => ['invoice_issue_role' => 'AUDITOR'],
        'roles not an array' => ['roles' => 'FACTURACIO'],
    ] as $label => $changes) {
        $invalid = array_replace($operator, $changes);
        $reject(static fn() => Uc049InvoiceMailScope::assertOperator($invalid), $label . ' denied');
    }
    $minimalWriter = (new InternalInvoiceIssueScopeResolver(['GESTIO_MINIMA']))->resolve(
        $read->resolve($base + ['roles' => ['GESTIO_MINIMA']])
    );
    Uc049InvoiceMailScope::assertOperator($minimalWriter);
    $reject(static fn() => Uc049InvoiceEmailPreflight::assertInternalFullReader($minimalWriter),
        'write permission does not remove the separate FULL document-access requirement');
    try {
        new InternalInvoiceIssueScopeResolver([]);
        $check(false, 'missing configured write roles must disable mutation authorization');
    } catch (RuntimeException) {
        $check(true, 'missing configured write roles disable mutation authorization');
    }
} finally {
    restore_error_handler();
}
echo "UC049 mail operator pure: {$pass} PASS / {$fail} FAIL (real scope resolvers; no I/O)\n";
exit($fail === 0 ? 0 : 1);
