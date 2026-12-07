<?php

declare(strict_types=1);

/**
 * UC049: pure current-row versus frozen ALTA fiscal recipient guard.
 * CLI-only, no SQL, no PDF, no SMTP, no external network.
 */
if (PHP_SAPI !== 'cli') exit(2);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\Uc049FiscalContactEvidenceReader;

$invoice = ['BILLING_NOM_RAO' => 'Entitat de Proves SL', 'BILLING_NIF_CIF' => 'B12345678'];
$frozen = ['name' => 'Entitat de Proves SL', 'nif' => 'B12345678', 'email' => 'fiscal@example.org'];
$pass = 0; $fail = 0;
$check = static function (bool $condition, string $label) use (&$pass, &$fail): void {
    if ($condition) { ++$pass; echo "PASS {$label}\n"; }
    else { ++$fail; fwrite(STDERR, "FAIL {$label}\n"); }
};
$expect409 = static function (array $row, mixed $snapshot, string $label) use ($check): void {
    try {
        Uc049FiscalContactEvidenceReader::assertCurrentInvoiceMatchesFrozen($row, $snapshot);
        $check(false, $label);
    } catch (SifException $error) {
        $check($error->getCode() === 409, $label);
    } catch (Throwable $error) {
        $check(false, $label . ' unexpected ' . $error::class);
    }
};
set_error_handler(static fn(int $severity, string $message): never => throw new ErrorException($message, 0, $severity));
try {
    Uc049FiscalContactEvidenceReader::assertCurrentInvoiceMatchesFrozen($invoice, $frozen);
    $check(true, 'exact frozen fiscal recipient accepted for technical review');
    Uc049FiscalContactEvidenceReader::assertCurrentInvoiceMatchesFrozen(
        ['BILLING_NOM_RAO' => ' Entitat de Proves SL ', 'BILLING_NIF_CIF' => ' b12345678 '], $frozen
    );
    $check(true, 'harmless surrounding whitespace and NIF case normalized');
    $expect409(array_replace($invoice, ['BILLING_NOM_RAO' => 'Altra Empresa']), $frozen, 'current invoice name changed');
    $expect409(array_replace($invoice, ['BILLING_NIF_CIF' => 'B87654321']), $frozen, 'current invoice NIF changed');
    $expect409(array_replace($invoice, ['BILLING_NOM_RAO' => ['Empresa']]), $frozen, 'array current name denied');
    $expect409(array_replace($invoice, ['BILLING_NIF_CIF' => ['B12345678']]), $frozen, 'array current NIF denied');
    $expect409(array_replace($invoice, ['BILLING_NOM_RAO' => '']), $frozen, 'blank current name denied');
    $expect409(array_replace($invoice, ['BILLING_NIF_CIF' => '']), $frozen, 'blank current NIF denied');
    $expect409($invoice, array_replace($frozen, ['name' => 'Altra Empresa']), 'frozen name mismatch denied');
    $expect409($invoice, array_replace($frozen, ['nif' => 'B87654321']), 'frozen NIF mismatch denied');
    $expect409($invoice, array_replace($frozen, ['name' => ['Empresa']]), 'frozen name array denied');
    $expect409($invoice, array_replace($frozen, ['nif' => ['B12345678']]), 'frozen NIF array denied');
    $expect409($invoice, null, 'missing frozen fiscal billing denied');
    $expect409([], $frozen, 'missing current fiscal receiver denied');
    $expect409($invoice, array_replace($frozen, ['name' => 'Entitat de Proves SŁ']), 'Unicode lookalike name denied');
} finally { restore_error_handler(); }
echo "UC049 immutable fiscal receiver pure: {$pass} PASS / {$fail} FAIL\n";
exit($fail === 0 ? 0 : 1);
