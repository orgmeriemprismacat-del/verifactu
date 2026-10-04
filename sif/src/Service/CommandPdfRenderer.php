<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\PdfRendererInterface;

/** Renders fiscal HTML to PDF with wkhtmltopdf using stdin/stdout and no shell. */
final class CommandPdfRenderer implements PdfRendererInterface
{
    public function __construct(private ?string $binary = null)
    {
        $this->binary = trim((string) ($this->binary ?? getenv('SIF_WKHTMLTOPDF_BIN') ?: 'wkhtmltopdf'));
        if ($this->binary === '') {
            throw new \RuntimeException('PDF renderer binary is not configured.');
        }
    }

    public function render(string $html): string
    {
        if (trim($html) === '') {
            throw new \InvalidArgumentException('PDF HTML cannot be empty.');
        }

        $pipes = [];
        $process = @proc_open(
            [
                $this->binary,
                '--quiet',
                '--page-size', 'A4',
                '--encoding', 'UTF-8',
                '--disable-javascript',
                '--disable-external-links',
                '--disable-local-file-access',
                '-', '-',
            ],
            [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes
        );
        if (!is_resource($process)) {
            throw new \RuntimeException('Could not start wkhtmltopdf.');
        }

        try {
            $written = fwrite($pipes[0], $html);
            fclose($pipes[0]);
            if ($written !== strlen($html)) {
                throw new \RuntimeException('Could not stream complete fiscal HTML to PDF renderer.');
            }

            $pdf = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $exit = proc_close($process);
            $process = null;

            if ($exit !== 0) {
                throw new \RuntimeException(
                    'wkhtmltopdf failed' . ($stderr !== '' ? ': ' . trim($stderr) : '')
                );
            }
            if (!is_string($pdf) || !str_starts_with($pdf, '%PDF-')) {
                throw new \RuntimeException('PDF renderer did not return a valid PDF.');
            }

            return $pdf;
        } finally {
            if (is_resource($process)) {
                @proc_terminate($process);
                @proc_close($process);
            }
        }
    }
}
