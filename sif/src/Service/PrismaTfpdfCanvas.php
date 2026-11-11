<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Small print primitives unavailable in bundled tFPDF.
 * Keeps invoice boxes geometrically rounded without relying on ignored CSS.
 */
final class PrismaTfpdfCanvas extends \tFPDF
{
    public function roundedRect(
        float $x, float $y, float $width, float $height,
        float $radius = 2.5, string $style = 'D'
    ): void {
        if ($width <= 0 || $height <= 0 || $radius <= 0) {
            return;
        }
        $r = min($radius, $width / 2, $height / 2);
        $k = $this->k;
        $h = $this->h;
        $c = 0.5522847498307936 * $r;
        $p = static fn (float $a, float $b): array => [$a * $k, ($h - $b) * $k];
        $move = static function (array $a): string {
            return sprintf('%.2F %.2F m', $a[0], $a[1]);
        };
        $line = static function (array $a): string {
            return sprintf('%.2F %.2F l', $a[0], $a[1]);
        };
        $curve = static function (array $a, array $b, array $d): string {
            return sprintf('%.2F %.2F %.2F %.2F %.2F %.2F c',
                $a[0], $a[1], $b[0], $b[1], $d[0], $d[1]);
        };
        $cmds = [
            $move($p($x + $r, $y)),
            $line($p($x + $width - $r, $y)),
            $curve(
                $p($x + $width - $r + $c, $y),
                $p($x + $width, $y + $r - $c),
                $p($x + $width, $y + $r)
            ),
            $line($p($x + $width, $y + $height - $r)),
            $curve(
                $p($x + $width, $y + $height - $r + $c),
                $p($x + $width - $r + $c, $y + $height),
                $p($x + $width - $r, $y + $height)
            ),
            $line($p($x + $r, $y + $height)),
            $curve(
                $p($x + $r - $c, $y + $height),
                $p($x, $y + $height - $r + $c),
                $p($x, $y + $height - $r)
            ),
            $line($p($x, $y + $r)),
            $curve(
                $p($x, $y + $r - $c),
                $p($x + $r - $c, $y),
                $p($x + $r, $y)
            ),
        ];
        $op = match ($style) {
            'F' => 'f',
            'DF', 'FD' => 'B',
            default => 'S',
        };
        $this->_out(implode("\n", $cmds) . "\nh " . $op);
    }

    /**
     * Restrained, non-gradient pale curve behind the corporate logo.
     * Uses the active fill color; no external image and no rasterization.
     * Coordinates are millimetres relative to the top-left of A4.
     */
    public function fillCurvedHeaderAccent(float $headerBottom): void
    {
        if (!is_finite($headerBottom) || $headerBottom < 50.0 || $headerBottom > 70.0) {
            throw new \InvalidArgumentException('Invalid invoice header height for curve');
        }

        $k = $this->k;
        $h = $this->h;
        $p = static fn (float $x, float $y): string => sprintf(
            '%.2F %.2F', $x * $k, ($h - $y) * $k
        );
        // Gentle, convex quarter-ellipse contained in the left ~34% of
        // the page, behind the PrisMa logo only. The former 108mm-wide
        // diagonal visibly crossed the FACTURA pill (starts at 84mm).
        // Now every control point stays <= 75mm and the curve finishes
        // 7mm or more above the footer rule, for QR sizes 30/35/40mm.
        $curveEndY = min(47.0, $headerBottom - 7.0);
        $this->_out(implode(' ', [
            $p(0.0, 0.0), 'm',
            $p(72.0, 0.0), 'l',
            $p(72.0, 0.0), $p(75.0, 17.0), $p(69.0, 27.0), 'c',
            $p(62.0, 40.0), $p(28.0, $curveEndY),
            $p(0.0, $curveEndY), 'c',
            'h f',
        ]));
    }

}
