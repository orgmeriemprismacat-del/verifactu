<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class InvoiceQueryIntranetPreflightScriptTest
{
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
            'document_signed_path_configured',
            'intranet_allowed_origins_configured',
            'intranet_allowed_origins_secure',
            'invoice_page_asset_1_7',
            'student_page_asset_2_1',
            'obsolete_invoice_override_absent',
            'obsolete_student_override_absent',
            'invoice_js_uses_current_origin',
            'student_js_uses_current_origin',
            'query_bridge_present',
            'document_bridge_present',
            'same_origin_guard_present',
            "'scope' => 'uc-007-intranet-readiness'",
            "'read_only' => true",
            "'ready' => \$failed === []",
        ] as $required) {
            Assert::stringContainsString($required, $source);
        }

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

        if (str_contains($source, "$result['secret']")
            || str_contains($source, "'secret' => $secret")
        ) {
            Assert::fail('UC-007 intranet preflight must never expose the shared secret.');
        }

        if (str_contains($source, 'function readFile(')) {
            Assert::fail('UC-007 intranet preflight must not collide with PHP readfile().');
        }
        Assert::stringContainsString('function readTextFile(', $source);
    }
}
