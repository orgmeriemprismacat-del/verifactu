<?php

declare(strict_types=1);

/**
 * Native PHP, no DB/network/SMTP/AEAT, no PDF publication.
 * Checks custody routing and immutable legacy-key recovery for fiscal PDF.
 */
if (PHP_SAPI !== 'cli' || count($argv) !== 1) exit(2);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Contract\DocumentStorageWriterInterface;
use Prisma\Sif\Contract\FiscalDocumentRendererInterface;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DocumentJobRepository;
use Prisma\Sif\Repository\DocumentRepository;
use Prisma\Sif\Service\FiscalDocumentJobProcessor;

final class InvoiceBrandFakePdo extends PDO
{
    public function __construct() {}
}
final class InvoiceBrandFakeRenderer implements FiscalDocumentRendererInterface
{
    public function render(array $snapshot, array $job): array { throw new RuntimeException('NO_RENDER_ALLOWED'); }
}
final class InvoiceBrandFakeStorage implements DocumentStorageWriterInterface
{
    /** @var array<string,bool> */
    public array $exists = [];
    public function writeVerified(string $storageKey, string $contents): array
    {
        throw new RuntimeException('NO_WRITE_ALLOWED');
    }
    public function readVerifiedIfExists(string $storageKey): ?array
    {
        return ($this->exists[$storageKey] ?? false)
            ? ['storage_key' => $storageKey, 'contents' => '%PDF-1.4 %%EOF',
                'hash' => str_repeat('0', 64), 'size' => 13, 'reused' => true]
            : null;
    }
}
$pdo = new InvoiceBrandFakePdo();
$storage = new InvoiceBrandFakeStorage();
$processor = new FiscalDocumentJobProcessor($pdo,
    new TransactionRunner($pdo), new DocumentJobRepository(),
    new InvoiceBrandFakeRenderer(), $storage, new DocumentRepository()
);
$method = new ReflectionMethod($processor, 'chooseStorageKey');
$job = [
    'UUID_FACTURA' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
    'UUID_JOB' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
    'GENERATOR_VERSION' => 'uc004-fiscal-pdf-v1',
    'DOCUMENT_TYPE' => 'PDF',
];
$passed = 0;
$failed = 0;
$check = static function (string $label, bool $yes) use (&$passed, &$failed): void {
    echo ($yes ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
    if ($yes) ++$passed; else ++$failed;
};
$key = $method->invoke($processor, $job, 'pdf', ['invoice' => ['type' => 'F1']]);
$check('New ordinary invoices use invoices/', str_starts_with($key, 'invoices/'));
$check('Custody key retains job and invoice UUIDs',
    str_contains($key, $job['UUID_JOB']) && str_contains($key, $job['UUID_FACTURA']));
$rect = $method->invoke($processor, $job, 'pdf', ['invoice' => ['type' => 'R1']]);
$check('Rectifications use rectifications/', str_starts_with($rect, 'rectifications/'));
$legacy = 'factures/' . substr($key, strlen('invoices/'));
$storage->exists[$legacy] = true;
$kept = $method->invoke($processor, $job, 'pdf', ['invoice' => ['type' => 'F1']]);
$check('Crash recovery preserves existing immutable legacy bytes', $kept === $legacy);
$storage->exists[$key] = true;
try {
    $method->invoke($processor, $job, 'pdf', ['invoice' => ['type' => 'F1']]);
    $check('Two physical candidates must fail closed', false);
} catch (SifException) {
    $check('Two physical candidates must fail closed', true);
}
unset($storage->exists[$legacy], $storage->exists[$key]);
try {
    $method->invoke($processor, $job, 'pdf', ['invoice' => ['type' => 'F3']]);
    $check('Unknown invoice type must fail closed', false);
} catch (SifException) {
    $check('Unknown invoice type must fail closed', true);
}

$root = dirname(__DIR__);
$renderer = (string) file_get_contents($root . '/src/Service/VerifactuFiscalPdfRenderer.php');
$engine = (string) file_get_contents($root . '/src/Service/TfpdfPdfEngine.php');
$layout = (string) file_get_contents($root . '/src/Service/PrismaBrandedTfpdfInvoiceLayout.php');
$check('Fiscal HTML keeps mandatory QR before invoice heading',
    strpos($renderer, ' . $qrHeader') < strpos($renderer, " . '<h1>'")
    && str_contains($renderer, 'data-prisma-fiscal="v2"'));
$check('Branded layout includes fiscal tax, rectification and original recipient',
    str_contains($layout, 'invoice-tax') && str_contains($layout, 'invoice-rectification')
    && str_contains($layout, 'invoice-recipient')
    && str_contains($layout, 'VERI*FACTU'));
$check('Legacy engine remains available for existing synthetic HTML',
    str_contains($engine, '$rendered = false;')
    && str_contains($engine, 'new PrismaBrandedTfpdfInvoiceLayout()'));
$manifest = json_decode((string) file_get_contents(
    $root . '/config/pay-domain-deployment.json'), true, 512, JSON_THROW_ON_ERROR);
$check('Brand layout is deployed exactly once in PAY manifest',
    count(array_filter($manifest['sifFiles'] ?? [],
        static fn ($f): bool => $f === 'src/Service/PrismaBrandedTfpdfInvoiceLayout.php')) === 1);


$preview = (string) file_get_contents($root . '/scripts/comvive-uc004-fiscal-pdf-preview.php');
$check('DEV PDF preview is CLI-only and not connected to invoice writer',
    str_contains($preview, "PHP_SAPI !== 'cli'")
    && str_contains($preview, "getenv('SIF_ENV') !== 'development'")
    && str_contains($preview, "SIF_UC004_DEV_PDF_PREVIEW_ENABLED")
    && str_contains($preview, "SIF_UC004_DEV_PDF_PREVIEW_INVOICE")
    && str_contains($preview, 'InvoiceDocumentSnapshotRepository')
    && !str_contains($preview, 'issueInvoice(')
    && !str_contains($preview, 'registerPayment(')
    && !str_contains($preview, '->registerDocument(')
    && !str_contains($preview, '->processNext('));
$check('DEV preview saves PDF and result only outside public DocumentRoot',
    str_contains($preview, "'previews/uc004'")
    && str_contains($preview, "'uc004-fiscal-pdf-preview-last.json'")
    && str_contains($preview, "\$private = \$root . '/private';")
    && str_contains($preview, "\$folder = \$private . '/' . \$directory;")
    && str_contains($preview, "\$target = \$folder . '/' . \$filename;")
    && !str_contains($preview, "'public/"));
$check('Preview Comvive script declared in PAY manifest exactly once',
    count(array_filter($manifest['sifFiles'] ?? [],
        static fn ($f): bool => $f === 'scripts/comvive-uc004-fiscal-pdf-preview.php')) === 1);


$check('Blue palette matches the original PrisMa CSS variable #496BAA',
    str_contains($layout, 'private const BLUE = [73, 107, 170]')
    && !str_contains($layout, 'ORANGE')
    && str_contains($renderer, 'color:#496BAA')
    && str_contains($renderer, 'background:#EAEEF6'));
$check('Owner-provided transparent logo remains a private, external PAY asset',
    str_contains($layout, "'/resources'")
    && str_contains($layout, "'/branding'")
    && str_contains($layout, "'/logo_prisma_sense_subtitol.png'")
    && str_contains($layout, 'Bundled PrisMa invoice logo is not deployed')
    && !str_contains($layout, "Cell(50, 10, 'PrisMa'"));
$check('Legacy logo remains bundled but rejected logo is not deployed over owner asset',
    count(array_filter($manifest['sifFiles'] ?? [],
        static fn ($f): bool => $f === 'resources/branding/logo_factura.png')) === 1
    && count(array_filter($manifest['sifFiles'] ?? [],
        static fn ($f): bool => $f === 'resources/branding/logo_prisma_sense_subtitol.png')) === 0);
$check('Roboto Regular/Bold are loaded from private TTF files, not CSS only',
    str_contains($engine, '_SYSTEM_TTFONTS')
    && str_contains($engine, 'Roboto-Regular.ttf')
    && str_contains($engine, 'Roboto-Bold.ttf')
    && str_contains($engine, "'Roboto', 'B'")
    && str_contains($layout, "SetFont('Roboto'"));
$check('Legal exemption is conditional and printed below total in PDF',
    str_contains($renderer, 'PrismaInvoiceExemptionLegalNotice::fromFrozenPayload($payload)')
    && str_contains($renderer, 'invoice-exemption-law')
    && str_contains($layout, 'legalNote($pdf, $exemptionNotice)'));
$check('Frozen multiline concepts keep explicit line breaks and print in tFPDF',
    str_contains($renderer, "implode('<br>'")
    && str_contains($layout, 'cleanMultiline($this->textWithBreaks($td))'));
$check('Private PDF preview reports font/logo readiness separately',
    str_contains($preview, 'logo_prisma_png_ready')
    && str_contains($preview, 'roboto_regular_ttf_ready')
    && str_contains($preview, 'roboto_bold_ttf_ready'));
$check('Prisma IVA helper present in PAY manifest once',
    count(array_filter($manifest['sifFiles'] ?? [],
        static fn ($f): bool => $f === 'src/Service/PrismaInvoiceExemptionLegalNotice.php')) === 1);

$oneClick = (string) file_get_contents($root . '/scripts/comvive-uc004-preview-a2026-002922.php');
$check('Dedicated Comvive CLI previews the already issued invoice without fiscal writes',
    str_contains($oneClick, 'SIF_ENV')
    && str_contains($oneClick, 'development')
    && str_contains($oneClick, 'A2026/002922')
    && str_contains($oneClick, 'comvive-uc004-fiscal-pdf-preview.php')
    && !str_contains($oneClick, 'issueInvoice(')
    && !str_contains($oneClick, '->processNext('));
$check('Dedicated QA invoice preview declared exactly once in PAY manifest',
    count(array_filter($manifest['sifFiles'] ?? [],
        static fn ($f): bool => $f === 'scripts/comvive-uc004-preview-a2026-002922.php')) === 1);
$check('Real tFPDF restores the approved PrisMa summary and light VAT note panel',
    str_contains($layout, "private function totalsCard(")
    && str_contains($layout, "TOTAL FACTURA")
    && str_contains($layout, "EXEMPCIÓ D’IVA")
    && str_contains($layout, "Base imposable")
    && str_contains($layout, "Quota IVA")
    && str_contains($layout, "\$brandLabel = 'Associació PrisMa'")
    && str_contains($layout, "'EMISSOR', \$issuer")
    && str_contains($renderer, "\$frozenIssuer['name']"));
$check('Frozen issuer and recipient addresses use distinct street / CP city lines',
    str_contains($renderer, '$issuerPostalLines')
    && str_contains($renderer, '$recipientPostalLines')
    && str_contains($renderer, 'recipientPostalLines'));

echo "UC004 brand/custody checks: {$passed} PASS, {$failed} FAIL (no live PDF)\n";
exit($failed === 0 ? 0 : 1);
