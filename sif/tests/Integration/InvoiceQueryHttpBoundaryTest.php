<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class InvoiceQueryHttpBoundaryTest
{
    public function testUc007AndUc080HideInternalFiveHundredErrors(): void
    {
        foreach ([
            'public/api/factures/query.php' => 'SIF invoice query failed',
            'public/api/documents/download.php' => 'SIF document service failed',
        ] as $relative => $genericMessage) {
            $source = file_get_contents(dirname(__DIR__, 2) . '/' . $relative);
            if ($source === false) {
                Assert::fail('Could not read HTTP boundary: ' . $relative);
            }

            Assert::stringContainsString(
                'if ($status >= 500)',
                $source
            );
            Assert::stringContainsString(
                "'error' => '" . $genericMessage . "'",
                $source
            );
            Assert::stringContainsString(
                'JsonResponse::fromThrowable($exception);',
                $source
            );

            $catch = strrpos($source, '} catch (\\Throwable $exception) {');
            if ($catch === false) {
                Assert::fail('Missing protected catch boundary: ' . $relative);
            }

            $fragment = substr($source, $catch);
            $genericPosition = strpos($fragment, 'if ($status >= 500)');
            $rawPosition = strpos($fragment, 'JsonResponse::fromThrowable($exception);');
            if ($genericPosition === false
                || $rawPosition === false
                || $genericPosition > $rawPosition
            ) {
                Assert::fail('5xx sanitization must execute before raw 4xx propagation: ' . $relative);
            }
        }
    }
}
