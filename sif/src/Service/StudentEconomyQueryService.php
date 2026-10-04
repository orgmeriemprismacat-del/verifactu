<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\StudentEconomyReadRepository;

final class StudentEconomyQueryService
{
    public function __construct(
        private \PDO $legacyDb,
        private \PDO $sifDb,
        private StudentEconomyReadRepository $read,
        private AeatInvoiceQrUrlBuilder $qr,
        private string $issuerNif,
        private array $readRoles
    ) {
        $this->issuerNif = strtoupper(trim($this->issuerNif));
        $this->readRoles = $this->normalizeRoles($this->readRoles);
    }

    public function view(array $actor, int $idInsc): array
    {
        $this->assertCanRead($actor);

        if ($idInsc <= 0) {
            throw SifException::validation('Enrollment ID must be positive');
        }

        $student = $this->read->resolveStudent($this->legacyDb, $idInsc);
        $enrollments = $this->read->findEnrollments(
            $this->legacyDb,
            (string) $student['document']
        );
        $enrollmentIds = array_values(array_map(
            static fn (array $row): int => (int) $row['id'],
            $enrollments
        ));

        $invoiceUuids = $this->read->findInvoiceUuidsForEnrollments(
            $this->sifDb,
            $enrollmentIds
        );
        $invoiceUuids = $this->read->expandRectificationClosure(
            $this->sifDb,
            $invoiceUuids
        );

        $invoiceRows = $this->read->findInvoices($this->sifDb, $invoiceUuids);
        $links = $this->read->findEnrollmentLinks($this->sifDb, $invoiceUuids);
        $rectifications = $this->read->findRectifications($this->sifDb, $invoiceUuids);
        $fiscalRecords = $this->read->findLatestFiscalRecords($this->sifDb, $invoiceUuids);
        $documents = $this->read->findDocuments($this->sifDb, $invoiceUuids);
        $allocations = $this->read->findAllocations($this->sifDb, $invoiceUuids);
        $fundMovements = $this->read->findFundMovements($this->sifDb, $enrollmentIds);

        $paymentUuids = $this->collectReferencedUuids(
            $allocations,
            $fundMovements,
            'UUID_PAYMENT'
        );
        $creditUuids = $this->collectReferencedUuids([], $fundMovements, 'UUID_CREDIT');

        $payments = $this->read->findPayments($this->sifDb, $paymentUuids);
        $credits = $this->read->findCredits(
            $this->sifDb,
            (string) $student['document'],
            $creditUuids
        );
        $incidents = $this->read->findIncidents(
            $this->sifDb,
            $invoiceUuids,
            $paymentUuids,
            $enrollmentIds
        );

        $linkMap = $this->linkMap($links);
        $linkMap = $this->propagateRectificationLinks($linkMap, $rectifications);
        $documentMap = $this->groupByUuid($documents, 'UUID_FACTURA');
        $rectificationMap = $this->rectificationMap($rectifications);
        $allocationMap = $this->groupByUuid($allocations, 'UUID_FACTURA');

        $invoices = [];
        foreach ($invoiceRows as $invoice) {
            $uuid = strtolower((string) $invoice['UUID_FACTURA']);
            $invoices[] = $this->projectInvoice(
                $invoice,
                $linkMap[$uuid] ?? [],
                $rectificationMap[$uuid] ?? [],
                $documentMap[$uuid] ?? [],
                $fiscalRecords[$uuid] ?? null,
                $allocationMap[$uuid] ?? []
            );
        }

        return [
            'ok' => true,
            'read_only' => true,
            'read_model_version' => 'UC042-SIF-ECONOMY-V1',
            'student' => $student,
            'summary' => $this->summary($invoices, $allocations, $credits),
            'enrollments' => $enrollments,
            'invoices' => $invoices,
            'payments' => array_map([$this, 'projectPayment'], $payments),
            'payment_allocations' => array_map([$this, 'projectAllocation'], $allocations),
            'fund_movements' => array_map([$this, 'projectFundMovement'], $fundMovements),
            'credits' => array_map([$this, 'projectCredit'], $credits),
            'incidents' => array_map([$this, 'projectIncident'], $incidents),
            'canonical_sources' => [
                'invoices' => ['factura', 'factura_rectificacio', 'factura_registres', 'factura_documents'],
                'payments' => ['payment_transaction', 'payment_allocation'],
                'funds' => ['enrollment_fund_movement'],
                'credits' => ['credit_balance'],
                'incidents' => ['errors_verifactu'],
                'legacy_enrollment_fields_are_not_economic_truth' => [
                    'A_PAGAR',
                    'PAGAMENT',
                    'IDPAG',
                    'FACTURA_RELACIONADA',
                    'DATA PAG',
                    'forma_pagament',
                ],
            ],
        ];
    }

    private function assertCanRead(array $actor): void
    {
        if ($this->readRoles === []) {
            throw SifException::forbidden('Student economy read roles are not configured');
        }

        $actorId = trim((string) ($actor['actor_id'] ?? ''));
        $roles = is_array($actor['roles'] ?? null)
            ? $this->normalizeRoles($actor['roles'])
            : [];

        if ($actorId === '' || array_intersect($roles, $this->readRoles) === []) {
            throw SifException::forbidden('Student economy access denied');
        }
    }

    private function projectInvoice(
        array $row,
        array $enrollmentIds,
        array $rectifications,
        array $documents,
        ?array $fiscalRecord,
        array $allocations
    ): array {
        $uuid = strtolower((string) $row['UUID_FACTURA']);
        $qr = null;

        try {
            $qr = $this->qr->build(
                $this->issuerNif,
                (string) $row['NUM_VISIBLE'],
                (string) $row['DATA_EMISSIO'],
                (string) $row['TOTAL']
            );
        } catch (\Throwable) {
            $qr = null;
        }

        $allocated = $this->netAllocatedCents($allocations);
        $total = $this->cents($row['TOTAL']);
        $pending = strtoupper((string) $row['ESTAT_FACTURA']) === 'CANCELLED'
            ? 0
            : max(0, $total - $allocated);

        return [
            'uuid_factura' => $uuid,
            'num_visible' => (string) $row['NUM_VISIBLE'],
            'series' => (string) $row['TIPUS_SERIE'],
            'invoice_type' => (string) $row['TIPUS_FACTURA'],
            'issued_at' => (string) $row['DATA_EMISSIO'],
            'operation_date' => $row['DATA_OPERACIO'] ?? null,
            'payment_date' => $row['DATA_PAGAMENT'] ?? null,
            'issued_before_payment' => (int) $row['EMESA_ABANS_COBRAMENT'] === 1,
            'invoice_status' => (string) $row['ESTAT_FACTURA'],
            'payment_status' => (string) $row['ESTAT_COBRAMENT'],
            'aeat_status' => (string) $row['ESTAT_AEAT'],
            'latest_fiscal_record' => $fiscalRecord === null ? null : [
                'fiscal_order' => (int) $fiscalRecord['FISCAL_ORDER'],
                'record_type' => (string) $fiscalRecord['TIPUS_REGISTRE'],
                'aeat_status' => (string) $fiscalRecord['ESTAT_AEAT'],
                'created_at' => $fiscalRecord['DATE_CREATED'] ?? null,
                'sent_at' => $fiscalRecord['DATE_SENT'] ?? null,
            ],
            'billing' => [
                'name' => (string) $row['BILLING_NOM_RAO'],
                'nif' => (string) $row['BILLING_NIF_CIF'],
                'email' => $row['BILLING_EMAIL'] ?? null,
            ],
            'total' => $this->amount($total),
            'allocated_net' => $this->amount($allocated),
            'pending' => $this->amount($pending),
            'source_channel' => (string) $row['SOURCE_CHANNEL'],
            'enrollment_ids' => array_values(array_map('intval', $enrollmentIds)),
            'rectifications' => $rectifications,
            'documents' => array_map(static fn (array $document): array => [
                'document_id' => (int) $document['ID'],
                'type' => (string) $document['TIPUS'],
                'status' => (string) $document['ESTAT'],
                'created_at' => $document['CREATED_AT'] ?? null,
            ], $documents),
            'qr' => $qr,
        ];
    }

    private function summary(array $invoices, array $allocations, array $credits): array
    {
        $invoiced = 0;
        $pending = 0;
        $beforePayment = 0;
        $rectifications = 0;

        foreach ($invoices as $invoice) {
            if (strtoupper((string) $invoice['invoice_status']) !== 'CANCELLED') {
                $invoiced += $this->cents($invoice['total']);
                $pending += $this->cents($invoice['pending']);
            }
            if (($invoice['issued_before_payment'] ?? false) === true) {
                $beforePayment++;
            }
            if (str_starts_with(strtoupper((string) $invoice['invoice_type']), 'R')) {
                $rectifications++;
            }
        }

        $creditAvailable = 0;
        foreach ($credits as $credit) {
            $available = $this->cents($credit['IMPORT_DISPONIBLE'] ?? 0);
            if ($available > 0 && strtoupper((string) ($credit['ESTAT'] ?? '')) !== 'CANCELLED') {
                $creditAvailable += $available;
            }
        }

        return [
            'invoiced_net' => $this->amount($invoiced),
            'collected_net' => $this->amount($this->netAllocatedCents($allocations)),
            'pending' => $this->amount($pending),
            'credit_available' => $this->amount($creditAvailable),
            'invoice_count' => count($invoices),
            'issued_before_payment_count' => $beforePayment,
            'rectification_count' => $rectifications,
        ];
    }

    private function projectPayment(array $row): array
    {
        return [
            'uuid_payment' => strtolower((string) $row['UUID_PAYMENT']),
            'movement_type' => (string) $row['TIPUS_MOVIMENT'],
            'method' => (string) $row['METODE'],
            'source_channel' => (string) $row['SOURCE_CHANNEL'],
            'amount' => $this->amount($this->cents($row['IMPORT'])),
            'movement_date' => (string) $row['DATA_MOVIMENT'],
            'provider_ref' => $row['PROVIDER_REF'] ?? null,
            'ds_order' => $row['DS_ORDER'] ?? null,
            'bank_reference' => $row['REFERENCIA_BANCARIA'] ?? null,
            'status' => (string) $row['ESTAT'],
            'notes' => $row['NOTES'] ?? null,
        ];
    }

    private function projectAllocation(array $row): array
    {
        return [
            'uuid_payment' => strtolower((string) $row['UUID_PAYMENT']),
            'uuid_factura' => strtolower((string) $row['UUID_FACTURA']),
            'amount' => $this->amount($this->cents($row['IMPORT_ASSIGNAT'])),
            'allocation_type' => (string) $row['TIPUS_ASSIGNACIO'],
            'movement_type' => (string) $row['TIPUS_MOVIMENT'],
            'payment_status' => (string) $row['PAYMENT_STATUS'],
            'created_at' => $row['CREATED_AT'] ?? null,
        ];
    }

    private function projectFundMovement(array $row): array
    {
        return [
            'uuid_movement' => strtolower((string) $row['UUID_MOVEMENT']),
            'movement_type' => (string) $row['MOVEMENT_TYPE'],
            'order' => (int) $row['ORDRE'],
            'uuid_payment' => $this->nullableLower($row['UUID_PAYMENT'] ?? null),
            'uuid_credit' => $this->nullableLower($row['UUID_CREDIT'] ?? null),
            'uuid_factura' => $this->nullableLower($row['UUID_FACTURA'] ?? null),
            'invoice_line_id' => isset($row['ID_FACTURA_LINIA']) ? (int) $row['ID_FACTURA_LINIA'] : null,
            'origin_enrollment_id' => isset($row['ID_INSC_ORIGEN']) ? (int) $row['ID_INSC_ORIGEN'] : null,
            'destination_enrollment_id' => isset($row['ID_INSC_DESTI']) ? (int) $row['ID_INSC_DESTI'] : null,
            'amount' => $this->amount($this->cents($row['IMPORT'])),
            'currency' => (string) $row['CURRENCY'],
            'operation_uuid' => $this->nullableLower($row['UUID_OPERATION'] ?? null),
            'correlation_id' => $row['CORRELATION_ID'] ?? null,
            'reverses_uuid_movement' => $this->nullableLower($row['REVERSES_UUID_MOVEMENT'] ?? null),
            'notes' => $row['NOTES'] ?? null,
            'created_at' => $row['CREATED_AT'] ?? null,
        ];
    }

    private function projectCredit(array $row): array
    {
        return [
            'uuid_credit' => strtolower((string) $row['UUID_CREDIT']),
            'holder_type' => (string) $row['HOLDER_TYPE'],
            'holder_id' => isset($row['HOLDER_ID']) ? (int) $row['HOLDER_ID'] : null,
            'holder_document' => $row['HOLDER_NIF_CIF'] ?? null,
            'holder_name' => (string) $row['HOLDER_NOM_RAO'],
            'original_amount' => $this->amount($this->cents($row['IMPORT_ORIGINAL'])),
            'available_amount' => $this->amount($this->cents($row['IMPORT_DISPONIBLE'])),
            'source_type' => (string) $row['SOURCE_TYPE'],
            'source_id' => isset($row['SOURCE_ID']) ? (int) $row['SOURCE_ID'] : null,
            'origin_invoice_uuid' => $this->nullableLower($row['UUID_FACTURA_ORIGEN'] ?? null),
            'rectification_invoice_uuid' => $this->nullableLower($row['UUID_FACTURA_RECTIFICATIVA'] ?? null),
            'review_after' => $row['REVIEW_AFTER'] ?? null,
            'status' => (string) $row['ESTAT'],
            'created_at' => $row['CREATED_AT'] ?? null,
        ];
    }

    private function projectIncident(array $row): array
    {
        return [
            'id' => (int) $row['ID'],
            'uuid_incident' => $this->nullableLower($row['UUID_INCIDENT'] ?? null),
            'uuid_factura' => $this->nullableLower($row['UUID_FACTURA'] ?? null),
            'uuid_payment' => $this->nullableLower($row['UUID_PAYMENT'] ?? null),
            'resource_type' => $row['RESOURCE_TYPE'] ?? null,
            'resource_id' => $row['RESOURCE_ID'] ?? null,
            'type' => (string) $row['TIPUS_INCIDENCIA'],
            'severity' => (string) $row['SEVERITY'],
            'status' => (string) $row['ESTAT'],
            'assigned_to' => $row['ASSIGNED_TO'] ?? null,
            'correlation_id' => $row['CORRELATION_ID'] ?? null,
            'reason_code' => $row['REASON_CODE'] ?? null,
            'details' => $row['DETAILS'] ?? null,
            'created_at' => $row['CREATED_AT'] ?? null,
            'updated_at' => $row['UPDATED_AT'] ?? null,
            'resolved_at' => $row['RESOLVED_AT'] ?? null,
        ];
    }

    private function netAllocatedCents(array $allocations): int
    {
        $cents = 0;
        foreach ($allocations as $allocation) {
            if (strtoupper((string) ($allocation['PAYMENT_STATUS'] ?? '')) !== 'CONFIRMED') {
                continue;
            }

            $amount = $this->cents($allocation['IMPORT_ASSIGNAT'] ?? 0);
            $type = strtoupper((string) ($allocation['TIPUS_MOVIMENT'] ?? ''));

            if (in_array($type, ['CHARGE', 'COMPENSATION'], true)) {
                $cents += $amount;
            } elseif ($type === 'REFUND') {
                $cents -= $amount;
            }
        }

        return $cents;
    }

    private function linkMap(array $links): array
    {
        $map = [];
        foreach ($links as $row) {
            $uuid = strtolower(trim((string) ($row['UUID_FACTURA'] ?? '')));
            $id = (int) ($row['ID_INSC'] ?? 0);
            if ($uuid !== '' && $id > 0) {
                $map[$uuid][$id] = true;
            }
        }

        foreach ($map as $uuid => $ids) {
            $map[$uuid] = array_keys($ids);
        }

        return $map;
    }

    private function propagateRectificationLinks(array $links, array $rectifications): array
    {
        for ($round = 0; $round < 20; $round++) {
            $changed = false;
            foreach ($rectifications as $relation) {
                $a = strtolower((string) $relation['UUID_FACTURA_RECTIFICATIVA']);
                $b = strtolower((string) $relation['UUID_FACTURA_RECTIFICADA']);
                $merged = array_values(array_unique(array_merge(
                    $links[$a] ?? [],
                    $links[$b] ?? []
                )));

                foreach ([$a, $b] as $uuid) {
                    $current = $links[$uuid] ?? [];
                    sort($current);
                    $candidate = $merged;
                    sort($candidate);
                    if ($current !== $candidate) {
                        $links[$uuid] = $merged;
                        $changed = true;
                    }
                }
            }
            if (!$changed) {
                break;
            }
        }

        return $links;
    }

    private function rectificationMap(array $rows): array
    {
        $map = [];
        foreach ($rows as $row) {
            $projected = [
                'rectification_uuid' => strtolower((string) $row['UUID_FACTURA_RECTIFICATIVA']),
                'rectified_uuid' => strtolower((string) $row['UUID_FACTURA_RECTIFICADA']),
                'rectification_number' => (string) $row['RECTIFICATIVA_NUM_VISIBLE'],
                'rectified_number' => (string) $row['RECTIFICADA_NUM_VISIBLE'],
                'reason' => (string) $row['MOTIU'],
                'mode' => (string) $row['MODE_RECTIFICACIO'],
                'details' => $row['DETAILS'] ?? null,
                'created_at' => $row['CREATED_AT'] ?? null,
            ];

            $map[$projected['rectification_uuid']][] = $projected;
            $map[$projected['rectified_uuid']][] = $projected;
        }

        return $map;
    }

    private function groupByUuid(array $rows, string $field): array
    {
        $map = [];
        foreach ($rows as $row) {
            $uuid = strtolower(trim((string) ($row[$field] ?? '')));
            if ($uuid !== '') {
                $map[$uuid][] = $row;
            }
        }

        return $map;
    }

    private function collectReferencedUuids(
        array $primary,
        array $secondary,
        string $field
    ): array {
        $values = [];
        foreach (array_merge($primary, $secondary) as $row) {
            $uuid = strtolower(trim((string) ($row[$field] ?? '')));
            if ($uuid !== '') {
                $values[$uuid] = true;
            }
        }

        return array_keys($values);
    }

    private function normalizeRoles(array $roles): array
    {
        $normalized = [];
        foreach ($roles as $role) {
            $role = strtoupper(trim((string) $role));
            if ($role !== '') {
                $normalized[$role] = true;
            }
        }

        return array_keys($normalized);
    }

    private function nullableLower(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = strtolower(trim((string) $value));
        return $value === '' ? null : $value;
    }

    private function cents(mixed $value): int
    {
        if (!is_numeric($value)) {
            return 0;
        }

        return (int) round(((float) $value) * 100);
    }

    private function amount(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
