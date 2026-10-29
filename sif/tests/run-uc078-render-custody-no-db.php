<?php

declare(strict_types=1);

// Contracte sintètic PDF -> custòdia; sense SQL, SMTP, AEAT ni HTTP.
require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Support/Assert.php';
require __DIR__ . '/Unit/VerifactuFiscalPdfRendererTest.php';

use Prisma\Sif\Contract\PdfEngineInterface;
use Prisma\Sif\Contract\QrCodePngEncoderInterface;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\AeatInvoiceQrUrlBuilder;
use Prisma\Sif\Service\PrivateDocumentWriter;
use Prisma\Sif\Service\VerifactuFiscalPdfRenderer;
use Prisma\Sif\Tests\Unit\VerifactuFiscalPdfRendererTest;

if (PHP_SAPI !== 'cli') exit(2);
$passed = 0;
$check = static function (bool $ok, string $label) use (&$passed): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    echo 'PASS ', $label, PHP_EOL;
    ++$passed;
};
$reject = static function (int $code, callable $work) use ($check): void {
    try { $work(); } catch (SifException $e) { $check($e->getCode() === $code, 'rejection ' . $code); return; }
    throw new RuntimeException('Expected rejected operation ' . $code);
};
$root = sys_get_temp_dir() . '/uc078-render-custody-' . bin2hex(random_bytes(12));
$public = $root . '/public';
$private = $root . '/private/documents';
foreach ([$public, $private] as $dir) {
    if (!mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('Temporary fixture unavailable');
}
try {
    $pdf = new class implements PdfEngineInterface {
        public int $count = 0;
        public string $html = '';
        public function renderHtml(string $html): string {
            ++$this->count;
            $this->html = $html;
            return "%PDF-1.4\nsynthetic " . $this->count . ' ' . hash('sha256', $html) . "\n%%EOF\n";
        }
    };
    $qr = new class implements QrCodePngEncoderInterface {
        public function encode(string $payload, string $errorCorrection = 'M'): string {
            if ($errorCorrection !== 'M' || !str_starts_with($payload, 'https://')) throw new RuntimeException('Invalid QR fixture');
            return "\x89PNG\r\n\x1a\n" . hash('sha256', $payload);
        }
    };
    $builder = new AeatInvoiceQrUrlBuilder('https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR');
    $renderer = new VerifactuFiscalPdfRenderer($pdf, $qr, $builder, 'G00000000', 'Associacio PrisMa');
    $base = [
        'invoice' => ['type' => 'F1', 'num_visible' => 'A-2026-0078', 'issued_at' => '2026-10-16 12:00:00'],
        'payload' => [
            'type' => 'F1', 'billing' => ['name' => 'Client Synthetic', 'nif' => 'B12345678'],
            'totals' => ['total' => '120.00', 'taxable_base' => '120.00', 'iva_import' => '0.00', 'iva_regim' => 'EXEMPT', 'iva_pct' => '0.00', 'exemption_reason' => 'E1'],
            'lines' => [['concept' => 'Formacio', 'quantity' => '1', 'unit_price' => '120.00', 'taxable_base' => '120.00', 'iva_import' => '0.00', 'iva_regim' => 'EXEMPT', 'iva_pct' => '0.00', 'exemption_reason' => 'E1', 'total' => '120.00']],
        ],
    ];
    $fixture = new VerifactuFiscalPdfRendererTest();
    $frozen = (new ReflectionMethod($fixture, 'withFrozenAeat'))->invoke($fixture, $base);
    $bytes = $renderer->render($frozen, ['DOCUMENT_TYPE' => 'PDF'])['contents'];
    $check($pdf->count === 1 && str_contains($pdf->html, 'NIF: B12345678') && str_contains($pdf->html, 'width:35mm;height:35mm') && str_contains($pdf->html, 'VERI*FACTU'), 'PDF and QR from fiscal snapshot');
    $check(str_starts_with($bytes, '%PDF-') && str_contains($bytes, '%%EOF'), 'PDF minimum envelope');
    $reject(409, static fn () => new PrivateDocumentWriter($public, publicRoot: $public));
    $storage = new PrivateDocumentWriter($private, publicRoot: $public);
    $key = 'factures/00000000-0000-4000-8000-000000000078/pdf/document.pdf';
    $first = $storage->writeVerified($key, $bytes);
    $check($first['reused'] === false && $first['hash'] === hash('sha256', $bytes), 'atomic private publication and hash');
    $second = $storage->writeVerified($key, $bytes);
    $check($second['reused'] === true && $second['hash'] === $first['hash'], 'same immutable bytes reused');
    $reject(409, static fn () => $storage->writeVerified($key, $bytes . 'different'));
    $recovered = $storage->readVerifiedIfExists($key);
    $check($recovered['contents'] === $bytes && $pdf->count === 1, 'original bytes recovered without re-render');
    $bad = new class implements PdfEngineInterface { public function renderHtml(string $html): string { return '%PDF-1.4 truncated'; } };
    $badRenderer = new VerifactuFiscalPdfRenderer($bad, $qr, $builder, 'G00000000', 'Associacio PrisMa');
    $reject(409, static fn () => $badRenderer->render($frozen, ['DOCUMENT_TYPE' => 'PDF']));
    // A previous %%EOF marker must not bless a truncated incremental update.
    $nonterminal = new class implements PdfEngineInterface {
        public function renderHtml(string $html): string {
            return "%PDF-1.4\n%%EOF\nunfinished incremental revision";
        }
    };
    $nonterminalRenderer = new VerifactuFiscalPdfRenderer(
        $nonterminal, $qr, $builder, 'G00000000', 'Associacio PrisMa'
    );
    $reject(409, static fn () => $nonterminalRenderer->render(
        $frozen, ['DOCUMENT_TYPE' => 'PDF']
    ));

    file_put_contents($private . '/' . $key, 'tampered synthetic fixture');
    $reject(409, static fn () => $storage->writeVerified($key, $bytes));
    $check(hash_file('sha256', $private . '/' . $key) !== $first['hash'], 'tampering detected without replacement');
    echo "UC-078 PDF/custody: {$passed} PASS, 0 FAIL\n";
} finally {
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($items as $item) {
        if ($item->isDir() && !$item->isLink()) @rmdir($item->getPathname());
        else @unlink($item->getPathname());
    }
    @rmdir($root);
}
