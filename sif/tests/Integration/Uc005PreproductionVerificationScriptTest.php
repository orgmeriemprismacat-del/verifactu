<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class Uc005PreproductionVerificationScriptTest
{
    public function testVerifierRequiresFullReadOnlyUc005EvidenceChain(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/scripts/verify-uc005-preproduction.php'
        );

        if ($source === false) {
            Assert::fail('Could not read UC-005 preproduction verifier');
        }

        foreach ([
            "PHP_SAPI !== 'cli'",
            "['test', 'preproduction']",
            '--original-uuid=',
            '--rectification-uuid=',
            '--decision-event-uuid=',
            'preflight-rectification.php',
            'FISCAL_CORRECTION_CLASSIFIED',
            'FiscalCorrectionSourceFingerprint',
            'FiscalCorrectionSourceGuard',
            'source_fingerprint',
            'uc074_source_fingerprint_recomputed',
            'uc074_source_state_usable',
            'FISCAL_CORRECTION_CLASSIFICATION',
            'operational_event',
            "'APPROVED', 'REUSED'",
            'RECTIFICATION_CONFIRM',
            'factura_rectificacio',
            'FacturasRectificadas',
            'original_aeat_send_state_accepted',
            'original_aeat_invoice_record_consistent',
            "'ACCEPTED', 'ACCEPTED_WITH_ERRORS'",
            'fiscal_queue',
            "'SENT'",
            'aeat_submission_attempt',
            "'ACCEPTED'",
            'EVIDENCE_RESPONSE_SHA256',
            'document_job',
            "'COMPLETED'",
            'factura_documents',
            "'READY'",
            "'PDF', 'XML', 'QR'",
            'verifyStoredDocument',
            'str_starts_with($bytes, \'%PDF-\')',
            'validXmlDocument',
            '"\\x89PNG\\r\\n\\x1a\\n"',
        ] as $required) {
            Assert::stringContainsString($required, $source);
        }

        foreach ([
            'INSERT INTO ',
            'UPDATE factura',
            'DELETE FROM ',
            'issueInvoice(',
            'issueByUuid(',
            'approveRectification(',
            'processNext(',
        ] as $mutation) {
            if (str_contains($source, $mutation)) {
                Assert::fail(
                    'UC-005 preproduction verifier must be read-only: ' . $mutation
                );
            }
        }

        if (str_contains($source, 'certificate_password')
            || str_contains($source, "['secret']")
        ) {
            Assert::fail('UC-005 evidence verifier must not expose runtime secrets');
        }
    }
}
