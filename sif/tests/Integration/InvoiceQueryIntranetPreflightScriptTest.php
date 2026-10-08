<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class InvoiceQueryIntranetPreflightScriptTest
{
    public function testIntranetRuntimeTemplateDeclaresRequiredUc007VariablesSafely(): void
    {
        $template = file_get_contents(
            dirname(__DIR__, 3) . '/codi-drive/intranet-actual/uc007-runtime.example.env'
        );

        if ($template === false) {
            Assert::fail('Could not read UC-007 intranet runtime template');
        }

        foreach ([
            'SIF_ENV=',
            'SIF_UC007_QUERY_ENABLED="0"',
            'SIF_UC080_DOCUMENT_ENABLED="0"',
            'SIF_BLOCK_LEGACY_INVOICE_MUTATIONS="0"',
            'SIF_INTERNAL_API_URL=',
            'SIF_INTERNAL_DOCUMENT_API_URL=',
            'SIF_INTERNAL_API_KEY_ID=',
            'SIF_INTERNAL_API_SECRET=',
            'SIF_INTERNAL_API_SIGNED_PATH=',
            'SIF_INTERNAL_DOCUMENT_SIGNED_PATH=',
            'SIF_INTERNAL_API_ALLOW_HTTP="0"',
            'INTRANET_ALLOWED_ORIGINS=',
        ] as $required) {
            Assert::stringContainsString($required, $template);
        }

        Assert::stringContainsString('<pay-host>', $template);
        Assert::stringContainsString('<intranet-host>', $template);
        Assert::stringContainsString('<secret-at-least-32-random-characters>', $template);
    }

    public function testIntranetPreflightChecksUc007ReadinessWithoutMutatingData(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 3) . '/codi-drive/intranet-actual/preflight-uc007-invoice-query.php'
        );

        if ($source === false) {
            Assert::fail('Could not read UC-007 intranet preflight script');
        }

        foreach ([
            "PHP_SAPI !== 'cli'",
            'environment_declared',
            'environment_supported',
            'supportedEnvironment',
            'uc007_query_flag_declared',
            'uc080_document_flag_declared',
            'invoice_query_api_url_configured',
            'invoice_query_api_url_secure',
            'document_api_url_configured',
            'document_api_url_secure',
            'invoice_query_host_matches_environment',
            'document_host_matches_environment',
            'expectedPayHost',
            'hostMatchesEnvironment',
            'internal_api_key_id_configured',
            'internal_api_secret_configured',
            'internal_api_secret_strong',
            'configuredValue',
            'invoice_query_signed_path_configured',
            'invoice_query_signed_path_matches_url',
            'document_signed_path_configured',
            'document_signed_path_matches_url',
            'urlPathMatchesSignedPath',
            'intranet_allowed_origins_configured',
            'intranet_allowed_origins_secure',
            'intranet_allowed_origins_match_environment',
            'expectedIntranetHost',
            'originsMatchEnvironment',
            'invoice_page_asset_1_10',
            'student_page_asset_2_3',
            'obsolete_invoice_override_absent',
            'obsolete_student_override_absent',
            'invoice_js_uses_current_origin',
            'student_js_uses_current_origin',
            'invoice_query_calls_explicit_xhr',
            'student_query_calls_explicit_xhr',
            'allQueryCallsUseExplicitXhr',
            'query_bridge_present',
            'document_bridge_present',
            'same_origin_guard_present',
            "'scope' => 'uc-007-intranet-readiness'",
            "'read_only' => true",
            "'ready' => \$failed === []",
        ] as $required) {
            Assert::stringContainsString($required, $source);
        }

        Assert::stringContainsString(
            "'intranet_allowed_origins_configured' => \$allowedOrigins !== []",
            $source
        );

        foreach ([
            'INSERT INTO ',
            'UPDATE ',
            'DELETE FROM ',
            'file_put_contents(',
            'unlink(',
            'mkdir(',
        ] as $mutation) {
            if (str_contains($source, $mutation)) {
                Assert::fail('UC-007 intranet preflight must remain read-only: ' . $mutation);
            }
        }

        if (str_contains($source, "\$result['secret']")
            || str_contains($source, "'secret' => \$secret")
        ) {
            Assert::fail('UC-007 intranet preflight must never expose the shared secret.');
        }

        if (str_contains($source, 'function readFile(')) {
            Assert::fail('UC-007 intranet preflight must not collide with PHP readfile().');
        }
        Assert::stringContainsString('function readTextFile(', $source);
    }
}
