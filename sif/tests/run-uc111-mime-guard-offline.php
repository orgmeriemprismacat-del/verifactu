<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\NovicePromotionEvidenceMimeGuard;

$ok = 0;
$fail = 0;
$check = static function (string $name, callable $run) use (&$ok, &$fail): void {
    try {
        $run();
        echo "[PASS] {$name}\n";
        ++$ok;
    } catch (Throwable $ex) {
        echo "[FAIL] {$name}: {$ex->getMessage()}\n";
        ++$fail;
    }
};
$reject = static function (int $expected, callable $action): void {
    try {
        $action();
    } catch (SifException $exception) {
        if ($exception->getCode() !== $expected) {
            throw new RuntimeException('Wrong SIF status: ' . $exception->getCode());
        }
        return;
    }
    throw new RuntimeException('Expected a SIF exception ' . $expected);
};

$dir = sys_get_temp_dir() . '/uc111-mime-' . bin2hex(random_bytes(8));
mkdir($dir, 0700);
$pdf = $dir . '/proof';
$text = $dir . '/spoofed-pdf';
file_put_contents($pdf, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n");
file_put_contents($text, 'Only text, not a PDF');

try {
    $check('real PDF bytes accepted as PDF', static function () use ($pdf): void {
        NovicePromotionEvidenceMimeGuard::assertContentMatches($pdf, 'application/pdf');
    });
    $check('declaration is case/space normalized', static function () use ($pdf): void {
        NovicePromotionEvidenceMimeGuard::assertContentMatches($pdf, ' APPLICATION/PDF ');
    });
    $check('text spoofing an allowed PDF MIME is denied', static function () use ($text, $reject): void {
        $reject(422, static fn () => NovicePromotionEvidenceMimeGuard::assertContentMatches($text, 'application/pdf'));
    });
    $check('PDF bytes spoofing JPEG MIME are denied', static function () use ($pdf, $reject): void {
        $reject(422, static fn () => NovicePromotionEvidenceMimeGuard::assertContentMatches($pdf, 'image/jpeg'));
    });
    $check('missing source is unavailable, not accepted', static function () use ($dir, $reject): void {
        $reject(503, static fn () => NovicePromotionEvidenceMimeGuard::assertContentMatches($dir . '/missing', 'application/pdf'));
    });
    $check('empty MIME declaration rejected', static function () use ($pdf, $reject): void {
        $reject(422, static fn () => NovicePromotionEvidenceMimeGuard::assertContentMatches($pdf, ''));
    });
    $check('unreadable directory is not a file', static function () use ($dir, $reject): void {
        $reject(503, static fn () => NovicePromotionEvidenceMimeGuard::assertContentMatches($dir, 'application/pdf'));
    });
} finally {
    unlink($pdf);
    unlink($text);
    rmdir($dir);
}

echo "[UC111 MIME] {$ok} passed, {$fail} failed\n";
exit($fail === 0 && $ok > 0 ? 0 : 1);
