<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

final class RedsysGroupPaymentIntentService
{
    private GroupPaymentCommercialStager $stager;
    private RedsysPaymentIntentRepository $intentRecords;
    private RedsysNotificationRepository $notifications;

    public function __construct(
        private RedsysPaymentIntentService $intents,
        ?GroupPaymentCommercialStager $stager = null,
        ?RedsysPaymentIntentRepository $intentRecords = null,
        ?RedsysNotificationRepository $notifications = null
    ) {
        $this->stager = $stager ?? new GroupPaymentCommercialStager(new UuidGenerator());
        $this->intentRecords = $intentRecords ?? new RedsysPaymentIntentRepository();
        $this->notifications = $notifications ?? new RedsysNotificationRepository();
    }

    public function create(\PDO $db, array $input): array
    {
        if (strtoupper(trim((string) ($input['source_type'] ?? ''))) !== 'GRUP') {
            throw SifException::validation('Group payment intent requires source_type GRUP');
        }

        $snapshot = $input['snapshot'] ?? null;
        if (!is_array($snapshot) || $snapshot === []) {
            throw SifException::validation('Group payment intent snapshot is required');
        }

        $expectedAmount = $this->money($input['expected_amount'] ?? null);
        $terminal = trim((string) ($input['terminal'] ?? ''));
        if ($terminal === '') {
            throw SifException::validation('Group payment intent terminal is required');
        }
        $createdBy = trim((string) ($input['created_by'] ?? ''));

        $owns = !$db->inTransaction();
        if ($owns) {
            $db->beginTransaction();
        }

        try {
            $staged = $this->stager->stage(
                $db,
                $snapshot,
                $expectedAmount,
                $createdBy
            );

            $snapshot = $this->withCommercialReferences($snapshot, $staged);

            if ($staged['uuid_intent'] !== null) {
                $intent = $this->intentRecords->findByUuid(
                    $db,
                    (string) $staged['uuid_intent'],
                    true
                );
                $result = $this->reuseIntent(
                    $db,
                    $intent,
                    $expectedAmount,
                    $terminal,
                    $staged
                );
                if ($owns) {
                    $db->commit();
                }
                return $result;
            }

            $intentInput = $input;
            $intentInput['idpag'] = (int) $staged['idpag'];
            $intentInput['source_type'] = 'GRUP';
            $intentInput['source_id'] = (string) $staged['event_source_id'];
            $intentInput['expected_amount'] = $expectedAmount;
            $intentInput['currency'] = 'EUR';
            $intentInput['terminal'] = $terminal;
            $intentInput['snapshot'] = $snapshot;
            $intentInput['created_by'] = $createdBy;

            $intent = $this->intents->create($db, $intentInput);
            $this->stager->attachIntent(
                $db,
                (string) $staged['uuid_payment_event'],
                (string) $intent['uuid_intent']
            );

            if ($owns) {
                $db->commit();
            }

            return $intent + [
                'uuid_obligation' => (string) $staged['uuid_obligation'],
                'uuid_payment_event' => (string) $staged['uuid_payment_event'],
                'operation_line_uuids' => array_values(
                    (array) $staged['line_uuids_by_inscription']
                ),
                'invoice_uuid' => $staged['invoice_uuid'],
            ];
        } catch (\Throwable $exception) {
            if ($owns && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }
    }

    private function reuseIntent(
        \PDO $db,
        ?array $intent,
        string $expectedAmount,
        string $terminal,
        array $staged
    ): array {
        if ($intent === null) {
            throw SifException::conflict(
                'Group payment event references a missing Redsys intent'
            );
        }

        if ((string) ($intent['SOURCE_TYPE'] ?? '') !== 'GRUP'
            || (string) ($intent['SOURCE_ID'] ?? '') !== (string) $staged['event_source_id']
            || !$this->moneyEquals($intent['EXPECTED_AMOUNT'] ?? null, $expectedAmount)
            || (string) ($intent['TERMINAL'] ?? '') !== $terminal
        ) {
            throw SifException::conflict(
                'Existing Redsys intent conflicts with group payment event'
            );
        }

        $dsOrder = trim((string) ($intent['DS_ORDER'] ?? ''));
        if ($dsOrder === '') {
            throw SifException::conflict('Group payment intent has no DS_ORDER');
        }

        if ($this->notifications->findByDsOrder($db, $dsOrder) !== null) {
            throw SifException::conflict(
                'Group payment event already has a Redsys callback and requires reconciliation'
            );
        }

        if (strtoupper(trim((string) ($intent['STATUS'] ?? ''))) !== 'PENDING') {
            throw SifException::conflict(
                'Group payment event has a non-pending intent and requires reconciliation'
            );
        }

        return [
            'uuid_intent' => (string) $intent['UUID_INTENT'],
            'ds_order' => $dsOrder,
            'status' => (string) $intent['STATUS'],
            'idempotency_reused' => true,
            'uuid_obligation' => (string) $staged['uuid_obligation'],
            'uuid_payment_event' => (string) $staged['uuid_payment_event'],
            'operation_line_uuids' => array_values(
                (array) $staged['line_uuids_by_inscription']
            ),
            'invoice_uuid' => $staged['invoice_uuid'],
        ];
    }

    private function withCommercialReferences(array $snapshot, array $staged): array
    {
        $snapshot['group_obligation'] = [
            'uuid' => (string) $staged['uuid_obligation'],
        ];
        $snapshot['payment_event'] = [
            'uuid' => (string) $staged['uuid_payment_event'],
            'paid_before' => (string) $staged['paid_before'],
            'pending_before' => (string) $staged['pending_before'],
        ];

        $lineMap = (array) $staged['line_uuids_by_inscription'];
        foreach ((array) ($snapshot['items'] ?? []) as $index => $item) {
            if (!is_array($item) || !is_array($item['inscription'] ?? null)) {
                throw SifException::validation('Invalid group snapshot item');
            }
            $id = (int) ($item['inscription']['ID'] ?? 0);
            $uuidLine = trim((string) ($lineMap[$id] ?? ''));
            if ($id <= 0 || $uuidLine === '') {
                throw SifException::conflict(
                    'Missing group commercial line for inscription'
                );
            }
            $snapshot['items'][$index]['operation_line_uuid'] = $uuidLine;
        }

        return $snapshot;
    }

    private function money(mixed $value): string
    {
        if (!is_numeric($value) || (float) $value <= 0) {
            throw SifException::validation('Invalid group payment intent amount');
        }
        return number_format((float) $value, 2, '.', '');
    }

    private function moneyEquals(mixed $left, mixed $right): bool
    {
        return is_numeric($left)
            && is_numeric($right)
            && number_format((float) $left, 2, '.', '')
                === number_format((float) $right, 2, '.', '');
    }
}
