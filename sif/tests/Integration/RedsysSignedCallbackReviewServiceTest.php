<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository;
use Prisma\Sif\Service\RedsysSignedCallbackReviewService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

/** Prepared for the standard segregated MySQL suite; never run against operational data. */
final class RedsysSignedCallbackReviewServiceTest
{
    public function testIncidentRejectionCannotRollBackQuarantineAndRetryRepairsIt(): void
    {
        $db = TestDatabase::fresh();
        [$service, $hash] = $this->fixture($db);
        // The real IncidentRepository rejects this overlong reason, after
        // the independent review commit. No trigger or schema change needed.
        Assert::throws(SifException::class, fn () => $service->quarantine(
            $db, '051000000001', $hash, str_repeat('X', 81)
        ), 422);
        Assert::same(false, $db->inTransaction());
        Assert::same('REVIEW_REQUIRED', $db->query('SELECT STATUS FROM redsys_signed_callback_evidence')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());

        $service->quarantine($db, '051000000001', $hash, 'SIGNED_EVIDENCE_REVIEW_REQUIRED');
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM redsys_callback_queue')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testReplayPreservesOriginalIncidentAndItsReason(): void
    {
        $db = TestDatabase::fresh();
        [$service, $hash] = $this->fixture($db);
        $service->quarantine($db, '051000000001', $hash, 'UNKNOWN_SIF_INTENT');
        $before = $db->query('SELECT * FROM errors_verifactu')->fetch(\PDO::FETCH_ASSOC);
        $service->quarantine($db, '051000000001', $hash, 'SIGNED_EVIDENCE_REVIEW_REQUIRED');
        Assert::same($before, $db->query('SELECT * FROM errors_verifactu')->fetch(\PDO::FETCH_ASSOC));
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());
    }

    public function testNestedTransactionIsRejectedBeforeMarkerAndLeavesCallerInControl(): void
    {
        $db = TestDatabase::fresh();
        [$service, $hash] = $this->fixture($db);
        $db->beginTransaction();
        try {
            $error = Assert::throws(\RuntimeException::class, fn () => $service->quarantine(
                $db, '051000000001', $hash, 'UNKNOWN_SIF_INTENT'
            ));
            Assert::same('REDSYS_REVIEW_REQUIRES_OWN_TRANSACTION', $error->getMessage());
            Assert::same(true, $db->inTransaction());
            Assert::same('CAPTURED', $db->query('SELECT STATUS FROM redsys_signed_callback_evidence')->fetchColumn());
        } finally {
            if ($db->inTransaction()) $db->rollBack();
        }
    }

    private function fixture(\PDO $db): array
    {
        $journal = new RedsysSignedCallbackEvidenceRepository();
        $parameters = base64_encode('{"synthetic":"UC051-review-test"}');
        $hash = hash('sha256', $parameters);
        $journal->archiveVerified($db, [
            'ds_order' => '051000000001', 'amount' => '10.00',
            'response_code' => '0000', 'currency' => 'EUR', 'terminal' => '1',
            'merchant_code' => 'synthetic', 'signature_version' => 'HMAC_SHA256_V1',
            'payload_hash' => $hash,
            'redsys' => ['merchant_parameters' => $parameters, 'received_signature' => 'synthetic-not-a-bank-signature'],
        ]);
        return [new RedsysSignedCallbackReviewService($journal, new IncidentRepository()), $hash];
    }
}
