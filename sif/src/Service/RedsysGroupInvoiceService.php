<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialOperationRepository;
use Prisma\Sif\Repository\LegacyGroupSnapshotRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;

final class RedsysGroupInvoiceService implements RedsysIntentHandler
{
    private CommercialOperationRepository $operations;

    public function __construct(
        private RedsysNotificationRepository $notifications,
        private LegacyGroupSnapshotRepository $legacySnapshots,
        private LegacyGroupInvoicePayloadBuilder $legacyPayloads,
        private RedsysInvoicePayloadBuilder $redsysPayloads,
        private InvoiceService $invoices,
        private ?PaymentService $payments = null,
        ?CommercialOperationRepository $operations = null
    ) {
        $this->operations = $operations ?? new CommercialOperationRepository();
    }

    public function sourceType(): string
    {
        return 'GRUP';
    }

    public function issueFromIntentSnapshot(\PDO $sifDb, string $dsOrder, array $snapshot): array
    {
        $notification = $this->validatedNotification($sifDb, $dsOrder);
        $obligation = $this->obligation($sifDb, $snapshot);
        $uuidFactura = trim((string) ($obligation['UUID_FACTURA'] ?? ''));

        if ($uuidFactura !== '') {
            return $this->registerSubsequentPayment(
                $sifDb,
                $notification,
                $snapshot,
                $uuidFactura
            );
        }

        $basePayload = $this->legacyPayloads->build($snapshot);
        $payload = $this->redsysPayloads->buildFromValidatedNotification(
            $sifDb,
            $dsOrder,
            $basePayload
        );

        // The intent is linked to a GRUP_PAYMENT event. Fiscal coverage belongs
        // to the one GRUP obligation, not to the payment event.
        $payload['uuid_operation'] = (string) $obligation['UUID_OPERATION'];

        try {
            $result = $this->invoices->issueInvoice($payload);
        } catch (SifException $exception) {
            if ($exception->getCode() !== 409) {
                throw $exception;
            }

            // Another payment callback may have won the race and emitted the
            // single GRUP invoice while this callback was preparing its graph.
            // Re-read the obligation and, only if it is now invoiced, route
            // this callback to UC-002 instead of turning a valid payment into
            // a functional incident.
            $latest = $this->operations->findByUuid(
                $sifDb,
                (string) $obligation['UUID_OPERATION'],
                false
            );
            $winnerInvoice = trim((string) ($latest['UUID_FACTURA'] ?? ''));
            if ($winnerInvoice === '') {
                throw $exception;
            }

            return $this->registerSubsequentPayment(
                $sifDb,
                $notification,
                $snapshot,
                $winnerInvoice
            );
        }

        $this->operations->updateStatus(
            $sifDb,
            (string) $obligation['UUID_OPERATION'],
            'INVOICED'
        );

        $result['legacy_sync'] = $this->legacySyncPayload(
            $payload['relations'] ?? [],
            $result,
            $notification
        );

        return $result;
    }

    public function issueFromValidatedNotification(
        \PDO $sifDb,
        \PDO $legacyDb,
        string $dsOrder
    ): array {
        $notification = $this->validatedNotification($sifDb, $dsOrder);
        $idpag = $this->idpag($notification);
        $amount = $this->amount($notification);

        $snapshot = $this->legacySnapshots->loadByIdpag($legacyDb, $idpag, $amount);

        // Compatibility path for controlled CLI processing of older validated
        // notifications that predate the SIF intent cutover.
        if (!is_array($snapshot['group_obligation'] ?? null)) {
            $basePayload = $this->legacyPayloads->build($snapshot);
            $payload = $this->redsysPayloads->buildFromValidatedNotification(
                $sifDb,
                $dsOrder,
                $basePayload
            );
            $result = $this->invoices->issueInvoice($payload);
            $result['legacy_sync'] = $this->legacySyncPayload(
                $payload['relations'] ?? [],
                $result,
                $notification
            );

            return $result;
        }

        return $this->issueFromIntentSnapshot($sifDb, $dsOrder, $snapshot);
    }

    private function registerSubsequentPayment(
        \PDO $db,
        array $notification,
        array $snapshot,
        string $uuidFactura
    ): array {
        $invoice = $this->invoiceIdentity($db, $uuidFactura);
        $amount = $this->amount($notification);
        $dsOrder = (string) $notification['DS_ORDER'];
        $idpag = $this->idpag($notification);

        $payment = $this->paymentService($db)->registerPayment([
            'idempotency_key' => 'PAYMENT|REDSYS|ORDER:' . $dsOrder,
            'movement_type' => 'CHARGE',
            'method' => 'REDSYS',
            'source_channel' => 'REDSYS',
            'amount' => $amount,
            'movement_date' => (string) $notification['CREATED_AT'],
            'provider_ref' => $dsOrder,
            'ds_order' => $dsOrder,
            'idpag' => $idpag,
            'allocations' => [[
                'uuid_factura' => $uuidFactura,
                'amount' => $amount,
                'allocation_type' => 'INVOICE_PAYMENT',
            ]],
            'notes' => 'GRUP Redsys payment after invoice issuance',
        ]);

        $projection = $this->invoiceProjection($db, $uuidFactura);
        $relations = $this->legacyPayloads->build($snapshot)['relations'] ?? [];

        $result = [
            'ok' => true,
            'idempotency_reused' => (bool) ($payment['idempotency_reused'] ?? false),
            'payment_only' => true,
            'uuid_payment' => (string) $payment['uuid_payment'],
            'uuid_factura' => $uuidFactura,
            'num_visible' => (string) $invoice['NUM_VISIBLE'],
            'invoice_status' => $projection['ESTAT_FACTURA'],
            'payment_status' => $projection['ESTAT_COBRAMENT'],
            'aeat_status' => $projection['ESTAT_AEAT'],
        ];
        $result['legacy_sync'] = $this->legacySyncPayload(
            $relations,
            $result,
            $notification
        );

        return $result;
    }

    private function obligation(\PDO $db, array $snapshot): array
    {
        $block = $snapshot['group_obligation'] ?? null;
        if (!is_array($block)) {
            throw SifException::validation('Group intent snapshot lacks commercial obligation');
        }
        $uuid = trim((string) ($block['uuid'] ?? ''));
        if ($uuid === '') {
            throw SifException::validation('Group obligation UUID is required');
        }

        $operation = $this->operations->findByUuid($db, $uuid, true);
        if ($operation === null
            || (string) ($operation['SOURCE_TYPE'] ?? '') !== 'GRUP'
            || (string) ($operation['OPERATION_TYPE'] ?? '') !== 'GROUP_OBLIGATION'
        ) {
            throw SifException::conflict('Group commercial obligation is invalid');
        }

        return $operation;
    }

    private function legacySyncPayload(
        array $relations,
        array $result,
        array $notification
    ): array {
        return [
            'relations' => $relations,
            'estat_cobrament' => (string) ($result['payment_status'] ?? 'PARTIAL'),
            'mode' => 'GROUP_PAYMENT',
            'idpag' => $this->idpag($notification),
            'amount' => $this->amount($notification),
            'ds_order' => (string) $notification['DS_ORDER'],
            'movement_date' => (string) $notification['CREATED_AT'],
        ];
    }

    private function paymentService(\PDO $db): PaymentService
    {
        return $this->payments ??= new PaymentService(
            new TransactionRunner($db),
            new PaymentPayloadValidator(),
            new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator())
        );
    }

    private function invoiceIdentity(\PDO $db, string $uuidFactura): array
    {
        $stmt = $db->prepare(
            'SELECT UUID_FACTURA, NUM_VISIBLE
             FROM factura
             WHERE UUID_FACTURA = ?'
        );
        $stmt->execute([$uuidFactura]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw SifException::conflict('Group obligation references a missing invoice');
        }
        return $row;
    }

    private function invoiceProjection(\PDO $db, string $uuidFactura): array
    {
        $stmt = $db->prepare(
            'SELECT ESTAT_FACTURA, ESTAT_COBRAMENT, ESTAT_AEAT
             FROM factura
             WHERE UUID_FACTURA = ?'
        );
        $stmt->execute([$uuidFactura]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw SifException::conflict('Group invoice projection is missing');
        }
        return $row;
    }

    private function validatedNotification(\PDO $sifDb, string $dsOrder): array
    {
        $notification = $this->notifications->findByDsOrder($sifDb, $dsOrder);
        if ($notification === null) {
            throw SifException::validation('Redsys notification not found');
        }
        if ((string) $notification['STATUS'] !== 'VALIDATED') {
            throw SifException::conflict('Redsys notification is not validated');
        }
        return $notification;
    }

    private function idpag(array $notification): int
    {
        $idpag = (int) ($notification['IDPAG'] ?? 0);
        if ($idpag <= 0) {
            throw SifException::validation('Invalid Redsys group IDPAG');
        }
        return $idpag;
    }

    private function amount(array $notification): string
    {
        if (!is_numeric($notification['IMPORT'] ?? null)) {
            throw SifException::validation('Invalid Redsys group amount');
        }
        return number_format((float) $notification['IMPORT'], 2, '.', '');
    }
}
