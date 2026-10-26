<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository;
use Prisma\Sif\Repository\TpvReconciliationRepository;
use Prisma\Sif\Service\TpvReconciliationService;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class RedsysSignedCallbackEvidenceTest
{
    public function testReplayIgnoresEnvelopeKeyOrderButRejectsChangedSignedIdentity(): void
    {
        $db = TestDatabase::fresh();
        $journal = new RedsysSignedCallbackEvidenceRepository();
        $signed = $this->signed('1234GUARD01', '80.00', '0000');
        $journal->archiveVerified($db, $signed);
        $original = (string) $db->query('SELECT SIGNED_PAYLOAD_JSON FROM redsys_signed_callback_evidence')->fetchColumn();
        Assert::same(true, $journal->archiveVerified($db, $signed)['duplicate']);
        foreach (['amount'=>'80.01', 'response_code'=>'0101', 'terminal'=>'2',
            'merchant_code'=>'987654321', 'received_signature'=>base64_encode(str_repeat('B', 32))] as $field=>$value) {
            $changed = $signed;
            if ($field === 'received_signature') { $changed['redsys'][$field] = $value; }
            else { $changed[$field] = $value; }
            $error = Assert::throws(\RuntimeException::class, fn () => $journal->archiveVerified($db, $changed));
            Assert::same('REDSYS_SIGNED_EVIDENCE_COLLISION', $error->getMessage());
            Assert::same(false, $db->inTransaction());
            Assert::same($original, $db->query('SELECT SIGNED_PAYLOAD_JSON FROM redsys_signed_callback_evidence')->fetchColumn());
        }
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_signed_callback_evidence')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    private function signed(string $order, string $amount, string $response): array
    {
        $raw = base64_encode(json_encode([
            'Ds_Order' => $order,
            'Ds_Amount' => (string) ((int) round((float) $amount * 100)),
            'Ds_Response' => $response,
            'Ds_MerchantCode' => '123456789',
            'Ds_Terminal' => '1',
            'Ds_Currency' => '978',
            'Ds_TransactionType' => '0',
        ], JSON_THROW_ON_ERROR));
        return [
            'ds_order' => $order, 'amount' => $amount,
            'response_code' => $response, 'currency' => 'EUR',
            'terminal' => '1', 'merchant_code' => '123456789',
            'signature_version' => 'HMAC_SHA256_V1',
            'payload_hash' => hash('sha256', $raw),
            'redsys' => [
                'merchant_parameters' => $raw,
                'received_signature' => base64_encode(str_repeat('A', 32)),
            ],
        ];
    }

    public function testSignedOldOrderIsPreservedWithoutAnyPaymentOrInvoice(): void
    {
        $db = TestDatabase::fresh();
        $journal = new RedsysSignedCallbackEvidenceRepository();
        $signed = $this->signed('1234OLD123', '80.00', '0000');
        $first = $journal->archiveVerified($db, $signed);
        Assert::same(false, $first['duplicate']);
        Assert::same(false, $first['review_required']);
        $journal->markReview($db, $signed['ds_order'], $signed['payload_hash']);
        $again = $journal->archiveVerified($db, $signed);
        Assert::same(true, $again['duplicate']);
        Assert::same(true, $again['review_required']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_signed_callback_evidence')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM redsys_callback_queue')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());

        // Simulates loss of the HTTP response after the journal COMMIT.
        $afterCrash = TestDatabase::connect();
        Assert::same(true, $journal->archiveVerified($afterCrash, $signed)['review_required']);
    }

    public function testMultipleSignedOutcomesForOneOrderNeverOverwrite(): void
    {
        $db = TestDatabase::fresh();
        $journal = new RedsysSignedCallbackEvidenceRepository();
        $ok = $this->signed('1234OLD124', '19.90', '0000');
        $declined = $this->signed('1234OLD124', '19.90', '0101');
        $journal->archiveVerified($db, $ok);
        $journal->archiveVerified($db, $declined);
        $journal->archiveVerified($db, $ok);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM redsys_signed_callback_evidence')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM redsys_notifications')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    public function testTamperedSignedPayloadHashFailsBeforeCustody(): void
    {
        $db = TestDatabase::fresh();
        $payload = $this->signed('1234OLD125', '9.99', '0000');
        $payload['payload_hash'] = str_repeat('0', 64);
        $failed = false;
        try {
            (new RedsysSignedCallbackEvidenceRepository())->archiveVerified($db, $payload);
        } catch (\RuntimeException $error) {
            $failed = true;
        }
        Assert::same(true, $failed);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM redsys_signed_callback_evidence')->fetchColumn());
    }
    public function testTpvReconciliationSeesSignedUnknownOrderWithoutPosting(): void
    {
        $db = TestDatabase::fresh();
        $journal = new RedsysSignedCallbackEvidenceRepository();
        $signed = $this->signed('1234OLD127', '19.90', '0000');
        $journal->archiveVerified($db, $signed);
        $service = new TpvReconciliationService(
            new TransactionRunner($db),
            new TpvReconciliationRepository(new UuidGenerator())
        );
        $result = $service->reconcile(
            hash('sha256', 'signed-unknown-127'), 'signed-unknown-127',
            'finance-auditor', 'signed-review-127',
            [['ds_order' => '1234OLD127', 'movement_type' => 'CHARGE',
              'amount' => '19.90', 'source_line' => 1]]
        );
        Assert::same(1, (int) $result['summary']['pending']);
        Assert::same('SIGNED_CALLBACK_AWAITING_BANK_CONFIRMATION',
            $result['items'][0]['DIFFERENCE_CODE']);
        Assert::same('REVIEW_BANK_AND_LEGACY_SCOPE',
            $result['items'][0]['RESOLUTION_ACTION']);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testContradictorySignedOldCallbacksDemandReviewInTpvReport(): void
    {
        $db = TestDatabase::fresh();
        $journal = new RedsysSignedCallbackEvidenceRepository();
        $journal->archiveVerified($db, $this->signed('1234OLD128', '19.90', '0000'));
        $journal->archiveVerified($db, $this->signed('1234OLD128', '19.90', '0101'));
        $service = new TpvReconciliationService(
            new TransactionRunner($db),
            new TpvReconciliationRepository(new UuidGenerator())
        );
        $result = $service->reconcile(
            hash('sha256', 'signed-conflict-128'), 'signed-conflict-128',
            'finance-auditor', 'signed-review-128',
            [['ds_order' => '1234OLD128', 'movement_type' => 'CHARGE',
              'amount' => '19.90', 'source_line' => 1]]
        );
        Assert::same(1, (int) $result['summary']['conflicts']);
        Assert::same('SIGNED_CALLBACK_CONTRADICTORY_EVIDENCE',
            $result['items'][0]['DIFFERENCE_CODE']);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    public function testDeniedSignedReceiptCannotLookLikePendingCharge(): void
    {
        $db = TestDatabase::fresh();
        (new RedsysSignedCallbackEvidenceRepository())->archiveVerified(
            $db, $this->signed('1234OLD129', '19.90', '0101')
        );
        $service = new TpvReconciliationService(
            new TransactionRunner($db),
            new TpvReconciliationRepository(new UuidGenerator())
        );
        $result = $service->reconcile(
            hash('sha256', 'signed-denied-129'), 'signed-denied-129',
            'finance-auditor', 'signed-review-129',
            [['ds_order' => '1234OLD129', 'movement_type' => 'CHARGE',
              'amount' => '19.90', 'source_line' => 1]]
        );
        Assert::same(1, (int) $result['summary']['conflicts']);
        Assert::same('SIGNED_CALLBACK_CONTRADICTORY_EVIDENCE',
            $result['items'][0]['DIFFERENCE_CODE']);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    public function testLaterSignedDenialPreventsFalseMatchedCanonicalTpvReport(): void
    {
        $db = TestDatabase::fresh();
        $journal = new RedsysSignedCallbackEvidenceRepository();
        $ok = $this->signed('1234OLD130', '19.90', '0000');
        $declined = $this->signed('1234OLD130', '19.90', '0101');
        $journal->archiveVerified($db, $ok);
        $journal->archiveVerified($db, $declined);
        $db->prepare(
            "INSERT INTO redsys_notifications
             (DS_ORDER, IDPAG, IMPORT, RESPONSE_CODE, STATUS,
              SIGNATURE_VALID, SIGNATURE_VERSION, PAYLOAD_HASH)
             VALUES (?, NULL, ?, '0000', 'VALIDATED', 1, ?, ?)"
        )->execute([
            '1234OLD130', '19.90', 'HMAC_SHA256_V1', $ok['payload_hash'],
        ]);
        $service = new TpvReconciliationService(
            new TransactionRunner($db),
            new TpvReconciliationRepository(new UuidGenerator())
        );
        $result = $service->reconcile(
            hash('sha256', 'canonical-disagreement-130'), 'canonical-disagreement-130',
            'finance-auditor', 'signed-review-130',
            [['ds_order' => '1234OLD130', 'movement_type' => 'CHARGE',
              'amount' => '19.90', 'source_line' => 1]]
        );
        Assert::same(1, (int) $result['summary']['conflicts']);
        Assert::same('SIGNED_EVIDENCE_DISAGREES_WITH_CANONICAL_NOTIFICATION',
            $result['items'][0]['DIFFERENCE_CODE']);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

}
