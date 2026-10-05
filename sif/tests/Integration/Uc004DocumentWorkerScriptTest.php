<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class Uc004DocumentWorkerScriptTest
{
    public function testWorkerIsFailClosedAndUsesConfiguredRendererFactory(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/scripts/process-uc004-document-jobs.php'
        );
        if ($source === false) {
            Assert::fail('Could not read UC-004 document worker script');
        }

        foreach ([
            '/src/autoload.php',
            "PHP_SAPI !== 'cli'",
            'FiscalDocumentRendererFactoryInterface',
            'FiscalDocumentRendererInterface',
            'uc004_renderer_factory_class',
            'class_exists',
            'is_subclass_of',
            'PrivateDocumentWriter',
            'FiscalDocumentJobProcessor',
            'processNext()',
            '--max-jobs=',
        ] as $required) {
            Assert::stringContainsString($required, $source);
        }

        if (
            str_contains($source, 'eval(')
            || str_contains($source, 'include $')
            || str_contains($source, 'require $')
        ) {
            Assert::fail('Document worker must not load arbitrary renderer PHP paths');
        }
    }

    public function testConfigKeepsRendererFactoryExplicitAndEmptyByDefault(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/config/sif.php');
        if ($source === false) {
            Assert::fail('Could not read SIF configuration');
        }

        Assert::stringContainsString(
            'SIF_UC004_DOCUMENT_RENDERER_FACTORY_CLASS',
            $source
        );
        Assert::stringContainsString('uc004_renderer_factory_class', $source);
        Assert::stringContainsString('SIF_UC004_DOCUMENT_LEASE_SECONDS', $source);
    }
}
