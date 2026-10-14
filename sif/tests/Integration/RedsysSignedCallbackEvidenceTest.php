<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class RedsysSignedCallbackEvidenceTest
{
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
        $signed = $this->signed('OLDUNKNOWN123', '80.00', '0000');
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
        $ok = $this->signed('OLDUNKNOWN124', '19.90', '0000');
        $declined = $this->signed('OLDUNKNOWN124', '19.90', '0101');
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
        $payload = $this->signed('OLDUNKNOWN125', '9.99', '0000');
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
}
