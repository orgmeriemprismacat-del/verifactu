<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Support;

use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository;
use Prisma\Sif\Service\RedsysSignatureValidator;
use Prisma\Sif\Service\SharedRecipientPaymentIntentService;

/** Synthetic snapshots only; no external bank, identity or personal data. */
final class RecipientScopedCheckoutFixture
{
    public static function billing(string $nif = '12345678Z'): array
    {
        return [
            'name' => $nif === '12345678Z' ? 'Receptor de prova A' : 'Receptor de prova B',
            'nif' => $nif, 'id_type' => 'NIF',
            'address' => 'Carrer Fiscal de Prova 12', 'cp' => '08001',
            'city' => 'Barcelona', 'province' => 'Barcelona', 'country' => 'ES',
            'email' => $nif === '12345678Z' ? 'receptor-a@example.test' : 'receptor-b@example.test',
        ];
    }

    public static function groupSnapshot(int $idpag = 950): array
    {
        $snapshot = [
            'payment' => ['idpag' => $idpag, 'amount' => '200.00'],
            'responsible' => [
                'NOM' => 'Responsable de prova', 'COGNOMS' => 'Grup',
                'DNI' => '44444444G', 'CORREU' => 'responsable@example.test',
                'ADRECA' => 'Carrer de Prova 4', 'Codi_Postal' => '08004',
                'Poblacio' => 'Barcelona', 'Provincia' => 'Barcelona', 'Pais' => 'ES',
            ],
            'items' => [],
        ];
        foreach ([751 => ['Anna', '120.00'], 752 => ['Biel', '80.00']] as $id => [$name, $amount]) {
            $snapshot['items'][] = [
                'inscription' => [
                    'ID' => $id, 'IDPAG' => $idpag, 'ANY' => 2026, 'MES' => '06',
                    'CURS' => 'COM', 'Grup' => 'A', 'TIPUS_INSC' => 'G',
                    'NOM' => $name, 'COGNOMS' => 'Participant de prova',
                    'DNI' => $id === 751 ? '11111111A' : '22222222B',
                    'CORREU' => strtolower($name) . '@example.test',
                    'A_PAGAR' => $amount, 'TOTAL' => $amount, 'PAGAMENT' => '0.00',
                    'IMPORT_BASE' => $amount, 'DESC_IMPORT' => '0.00', 'DESC_PCT' => '0.00',
                ],
                'course' => ['NOM_CURS' => 'Comunicacio assertiva de prova'],
            ];
        }
        return $snapshot;
    }

    public static function packSnapshot(int $idpag = 960): array
    {
        $snapshot = self::groupSnapshot($idpag);
        unset($snapshot['responsible']);
        $snapshot['pack'] = ['ID_PACK' => 9, 'CODI' => 'PACK-PROVA', 'TITOL' => 'Pack de prova'];
        $snapshot['billing'] = self::billing();
        foreach ($snapshot['items'] as $index => &$item) {
            $item['ordinal'] = $index + 1;
            $item['inscription']['NOM'] = 'Receptor de prova A';
            $item['inscription']['COGNOMS'] = '';
            $item['inscription']['DNI'] = '12345678Z';
            $item['inscription']['ADRECA'] = 'Carrer Fiscal de Prova 12';
            $item['inscription']['Codi_Postal'] = '08001';
            $item['inscription']['Poblacio'] = 'Barcelona';
            $item['inscription']['Provincia'] = 'Barcelona';
            $item['inscription']['Pais'] = 'ES';
            $item['inscription']['CORREU'] = 'receptor-a@example.test';
        }
        unset($item);
        return $snapshot;
    }

    /** The supplied snapshot stands in for the authenticated server-side reader. */
    public static function request(
        SharedRecipientPaymentIntentService $service,
        \PDO $db,
        string $sourceType,
        array $snapshot,
        array $selectedIds,
        string $amount,
        string $nif,
        string $requestKey
    ): array {
        $idpag = (int) $snapshot['payment']['idpag'];
        $preview = $service->preview($db, ['source_type' => $sourceType, 'idpag' => $idpag], $snapshot);
        sort($selectedIds, SORT_NUMERIC);
        return [
            'source_type' => $sourceType, 'idpag' => $idpag,
            'requested_amount' => $amount, 'selected_inscription_ids' => $selectedIds,
            'request_key' => hash('sha256', $requestKey), 'terminal' => '1', 'created_by' => 'uc088-synthetic-test',
            'billing_confirmation' => [
                'billing' => self::billing($nif),
                'payer' => [
                    'name' => 'Pagador de prova independent', 'document' => '44444444G',
                    'source' => 'PAY_CHECKOUT_DECLARED',
                ],
                'confirmed_at' => gmdate('Y-m-d\TH:i:s\Z'),
                'recipient_payment_scope' => [
                    'source_type' => $sourceType, 'idpag' => $idpag,
                    'recipient_key' => 'NIF:' . $nif, 'receipt_amount' => $amount,
                    'inscription_ids' => $selectedIds,
                    'snapshot_sha256' => $preview['scope_sha256'],
                ],
            ],
        ];
    }

    public static function approvedReceipt(\PDO $db, string $order, int $idpag, string $amount): void
    {
        self::verifiedReceipt($db, $order, $idpag, $amount, '0000');
    }

    public static function declinedReceipt(\PDO $db, string $order, int $idpag, string $amount): void
    {
        self::verifiedReceipt($db, $order, $idpag, $amount, '0180');
    }

    private static function verifiedReceipt(\PDO $db, string $order, int $idpag, string $amount, string $responseCode): void
    {
        // A documented synthetic test key signs a real Redsys V1 message;
        // ingress custody receives the output of the actual MAC validator.
        $testKey = 'MDEyMzQ1Njc4OWFiY2RlZjAxMjM0NTY3';
        [$whole, $fraction] = explode('.', $amount);
        $parameters = base64_encode(json_encode([
            'Ds_Order' => $order, 'Ds_Amount' => (string) ((int) $whole * 100 + (int) $fraction),
            'Ds_Response' => $responseCode, 'Ds_TransactionType' => '0',
            'Ds_MerchantCode' => '999008881', 'Ds_Currency' => '978', 'Ds_Terminal' => '1',
            'Ds_Date' => date('d/m/Y'), 'Ds_Hour' => date('H:i'),
        ], JSON_THROW_ON_ERROR));
        $paddedOrder = $order . str_repeat("\0", (8 - strlen($order) % 8) % 8);
        $derivedKey = openssl_encrypt($paddedOrder, 'des-ede3-cbc', base64_decode($testKey, true),
            OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, str_repeat("\0", 8));
        if (!is_string($derivedKey)) throw new \RuntimeException('Cannot sign synthetic test bank message');
        $signature = strtr(base64_encode(hash_hmac('sha256', $parameters, $derivedKey, true)), '+/', '-_');
        $verified = (new RedsysSignatureValidator($testKey, '999008881'))->decodeAndVerify([
            'Ds_SignatureVersion' => 'HMAC_SHA256_V1',
            'Ds_MerchantParameters' => $parameters, 'Ds_Signature' => $signature,
        ]);
        (new RedsysSignedCallbackEvidenceRepository())->archiveVerified($db, $verified);
        (new \Prisma\Sif\Service\RedsysCallbackService(
            new \Prisma\Sif\Repository\RedsysPaymentIntentRepository(),
            new RedsysNotificationRepository(),
            new \Prisma\Sif\Repository\RedsysCallbackQueueRepository(new \Prisma\Sif\Domain\UuidGenerator()),
            new \Prisma\Sif\Repository\IncidentRepository()
        ))->receiveAuthorizedCallback($db, $verified);
    }

    /** Actual fenced callback worker and PACK/GRUP dispatch, without external projection. */
    public static function runWorker(\PDO $db, string $order, ?callable $afterProcess = null,
        bool $requireSuccess = true, ?\DateTimeImmutable $now = null): array
    {
        $notifications = new RedsysNotificationRepository();
        $issuer = \Prisma\Sif\Tests\Integration\IssueInvoiceTest::serviceFor($db);
        $builder = new \Prisma\Sif\Service\RedsysInvoicePayloadBuilder($notifications);
        $dispatcher = new \Prisma\Sif\Service\RedsysCallbackDispatcher([
            new \Prisma\Sif\Service\RedsysPackInvoiceService($notifications,
                new \Prisma\Sif\Repository\LegacyPackSnapshotRepository(),
                new \Prisma\Sif\Service\LegacyPackInvoicePayloadBuilder(), $builder, $issuer),
            new \Prisma\Sif\Service\RedsysGroupInvoiceService($notifications,
                new \Prisma\Sif\Repository\LegacyGroupSnapshotRepository(),
                new \Prisma\Sif\Service\LegacyGroupInvoicePayloadBuilder(), $builder, $issuer),
        ]);
        $processor = $afterProcess === null ? $dispatcher : new class($dispatcher, $afterProcess) implements \Prisma\Sif\Service\RedsysJobProcessor {
            private \Closure $after;
            public function __construct(private \Prisma\Sif\Service\RedsysJobProcessor $inner, callable $after)
            { $this->after = \Closure::fromCallable($after); }
            public function process(\PDO $db, array $job): array
            {
                $result = $this->inner->process($db, $job);
                ($this->after)($db, $job, $result);
                return $result;
            }
        };
        $worker = new \Prisma\Sif\Service\RedsysCallbackWorker(
            new \Prisma\Sif\Repository\RedsysCallbackQueueRepository(new \Prisma\Sif\Domain\UuidGenerator()),
            $processor, new \Prisma\Sif\Repository\IncidentRepository(), 5
        );
        $result = $worker->runOneForDsOrder($db, $order, 'uc088-synthetic-worker', $now ?? new \DateTimeImmutable());
        if (!is_array($result) || ($requireSuccess && ($result['ok'] ?? null) !== true)) {
            $error = $db->prepare('SELECT LAST_ERROR FROM redsys_callback_queue q JOIN redsys_notifications n ON n.ID=q.NOTIFICATION_ID WHERE n.DS_ORDER=?');
            $error->execute([$order]);
            throw new \RuntimeException('Scoped callback worker failed: ' . (string) $error->fetchColumn());
        }
        return $result;
    }

    public static function withRuntime(callable $callback): mixed
    {
        $old = [];
        foreach (['SIF_ENV' => 'test', 'SIF_UC088_RECIPIENT_PAYMENTS_ENABLED' => '1'] as $key => $value) {
            $old[$key] = getenv($key);
            putenv($key . '=' . $value);
        }
        try {
            return $callback();
        } finally {
            foreach ($old as $key => $value) {
                $value === false ? putenv($key) : putenv($key . '=' . $value);
            }
        }
    }
}
