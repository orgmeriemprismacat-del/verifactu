<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class FiscalCorrectionClassificationHttpEndpointTest
{
    public function testUc074EndpointIsSignedRoleScopedAndDisabledByDefault(): void
    {
        $endpoint = file_get_contents(
            dirname(__DIR__, 2) . '/public/api/factures/classify-correction.php'
        );
        $config = file_get_contents(
            dirname(__DIR__, 2) . '/config/sif.php'
        );
        $classifier = file_get_contents(
            dirname(__DIR__, 2) . '/src/Service/FiscalCorrectionClassifier.php'
        );

        if ($endpoint === false || $config === false || $classifier === false) {
            Assert::fail('Could not read UC-074 classification endpoint/config/service');
        }

        foreach ([
            'InternalApiAuthenticator',
            'InternalApiRequestRepository',
            'InternalFiscalCorrectionScopeResolver',
            'FiscalCorrectionClassifier',
            'FiscalCorrectionDecisionRepository',
            'SifAuditEventRepository',
            'fiscal_correction_signed_path',
            'approve_rectification',
            "['enabled'] ?? false",
            'UC-074 fiscal classification is disabled',
        ] as $required) {
            Assert::stringContainsString($required, $endpoint);
        }

        foreach ([
            'SIF_UC074_CLASSIFICATION_ENABLED',
            "getenv('SIF_UC074_CLASSIFICATION_WRITE_ROLES') ?: ''",
            'SIF_UC074_CLASSIFICATION_WRITE_ROLES',
            'SIF_UC074_POLICY_VERSION',
            'SIF_INTERNAL_UC074_SIGNED_PATH',
        ] as $required) {
            Assert::stringContainsString($required, $config);
        }

        $fiscalCorrectionConfigStart = strpos($config, "'fiscal_correction' => [");
        $invoiceQueryConfigStart = strpos($config, "'invoice_query' => [");
        $fiscalCorrectionConfig = $fiscalCorrectionConfigStart === false
            || $invoiceQueryConfigStart === false
            ? ''
            : substr(
                $config,
                $fiscalCorrectionConfigStart,
                $invoiceQueryConfigStart - $fiscalCorrectionConfigStart
            );
        Assert::stringContainsString(
            "getenv('SIF_UC074_POLICY_VERSION') ?: ''",
            $fiscalCorrectionConfig
        );
        if (str_contains($fiscalCorrectionConfig, 'DEC-AEAT-CORR-2026-10-04')) {
            Assert::fail('UC-074 policy version must not have a runtime default');
        }

        Assert::stringContainsString(
            "['reason_code', 'invoice_type', 'rectification_mode']",
            $classifier
        );
        Assert::stringContainsString(
            'Unsupported UC-074 approval field',
            $classifier
        );
        Assert::stringContainsString(
            'Unsupported UC-074 correction field',
            $classifier
        );
        Assert::stringContainsString(
            "'action' => 'FISCAL_CORRECTION_CLASSIFIED'",
            $classifier
        );
        Assert::stringContainsString(
            "'mode' => 'HUMAN_AUTHORIZED'",
            $classifier
        );

        $fiscalCorrectionConfigStart = strpos($config, "'fiscal_correction' => [");
        $invoiceQueryConfigStart = strpos($config, "'invoice_query' => [");
        $fiscalCorrectionConfig = $fiscalCorrectionConfigStart === false
            || $invoiceQueryConfigStart === false
            ? ''
            : substr(
                $config,
                $fiscalCorrectionConfigStart,
                $invoiceQueryConfigStart - $fiscalCorrectionConfigStart
            );
        if ($fiscalCorrectionConfig === ''
            || str_contains($fiscalCorrectionConfig, 'SIF_RECTIFICATION_WRITE_ROLES')
        ) {
            Assert::fail('UC-074 roles must be configured explicitly and must not inherit UC-005 roles');
        }

        if (str_contains($endpoint, "payload['policy_version']")
            || str_contains($endpoint, "payload['decision']")
            || str_contains($endpoint, "payload['source_uc']")
            || str_contains($endpoint, "payload['aeat_fields']")
            || str_contains($endpoint, "payload['aeat_header']")
        ) {
            Assert::fail('UC-074 endpoint must not trust server-owned fiscal authority fields');
        }

        if (str_contains($endpoint, 'JsonResponse::fromInput()')) {
            Assert::fail('UC-074 signed endpoint must authenticate the exact raw request body');
        }
    }
}
