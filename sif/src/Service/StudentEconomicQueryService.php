<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\StudentEconomicReadRepository;

final class StudentEconomicQueryService
{
    public function __construct(
        private \PDO $db,
        private StudentEconomicReadRepository $repository,
        private InvoiceQueryService $invoiceQuery
    ) {
    }

    public function view(array $actor, array $enrollmentIds): array
    {
        $enrollmentIds = $this->normalizeEnrollmentIds($enrollmentIds);
        $invoiceUuids = $this->resolveFiscalFamily(
            $this->repository->findDirectInvoiceUuidsByEnrollmentIds($this->db, $enrollmentIds)
        );

        $invoices = [];
        foreach ($invoiceUuids as $uuidFactura) {
            $view = $this->invoiceQuery->view($actor, $uuidFactura);
            $invoice = $view['invoice'] ?? null;
            if (!is_array($invoice)) {
                throw SifException::forbidden('Invoice projection is not authorized');
            }

            $invoices[] = [
                'invoice' => $invoice,
                'rectifications' => $this->projectRectifications(
                    is_array($view['rectifications'] ?? null) ? $view['rectifications'] : [],
                    $invoiceUuids
                ),
                'documents' => $this->projectDocuments(
                    is_array($view['documents'] ?? null) ? $view['documents'] : []
                ),
            ];
        }

        $payments = $this->repository->findPayments($this->db, $invoiceUuids, $enrollmentIds);
        $paymentUuids = array_values(array_filter(array_map(
            static fn (array $row): string => trim((string) ($row['UUID_PAYMENT'] ?? '')),
            $payments
        )));
        $allocations = $this->repository->findAllocations($this->db, $invoiceUuids, $paymentUuids);
        $fundMovements = $this->projectFundMovements(
            $this->repository->findFundMovements($this->db, $enrollmentIds),
            $enrollmentIds
        );
        $credits = $this->repository->findCredits($this->db, $invoiceUuids, $enrollmentIds);
        $incidents = $this->repository->findIncidents(
            $this->db,
            $invoiceUuids,
            $paymentUuids,
            $enrollmentIds
        );

        return [
            'ok' => true,
            'enrollment_ids' => $enrollmentIds,
            'summary' => $this->buildSummary($invoices, $allocations, $credits),
            'invoices' => $invoices,
            'payments' => $this->projectPayments($payments),
            'allocations' => $allocations,
            'fund_movements' => $fundMovements,
            'credits' => $credits,
            'incidents' => $incidents,
            'canonical_sources' => [
                'invoice' => 'factura/fact_rels/factura_rectificacio',
                'payment' => 'payment_transaction/payment_allocation',
                'funds' => 'enrollment_fund_movement',
                'credit' => 'credit_balance',
                'legacy_fields_authoritative' => false,
            ],
        ];
    }

    private function normalizeEnrollmentIds(array $values): array
    {
        $ids = [];
        foreach ($values as $value) {
            if ((!is_int($value) && !ctype_digit((string) $value)) || (int) $value < 1) {
                throw SifException::validation('Invalid enrollment id');
            }
            $ids[(int) $value] = true;
        }

        if ($ids === []) {
            throw SifException::validation('At least one enrollment id is required');
        }
        if (count($ids) > 200) {
            throw SifException::validation('Too many enrollment ids');
        }

        return array_keys($ids);
    }

    private function resolveFiscalFamily(array $seedUuids): array
    {
        $known = [];
        foreach ($seedUuids as $uuid) {
            $uuid = trim((string) $uuid);
            if ($uuid !== '') {
                $known[$uuid] = true;
            }
        }

        for ($iteration = 0; $iteration < 20; $iteration++) {
            $before = count($known);
            foreach ($this->repository->findAdjacentInvoiceUuids($this->db, array_keys($known)) as $uuid) {
                $known[$uuid] = true;
            }

            if (count($known) === $before) {
                break;
            }

            if (count($known) > 500) {
                throw SifException::validation('Invoice fiscal family is unexpectedly large');
            }
        }

        return array_keys($known);
    }

    private function projectRectifications(array $rows, array $authorizedFamily): array
    {
        $allowed = array_fill_keys($authorizedFamily, true);
        $result = [];

        foreach ($rows as $row) {
            $rect = trim((string) ($row['UUID_FACTURA_RECTIFICATIVA'] ?? ''));
            $orig = trim((string) ($row['UUID_FACTURA_RECTIFICADA'] ?? ''));
            if (!isset($allowed[$rect]) || !isset($allowed[$orig])) {
                continue;
            }

            $result[] = [
                'uuid_factura_rectificativa' => $rect,
                'uuid_factura_rectificada' => $orig,
                'rectificativa_num_visible' => $row['RECTIFICATIVA_NUM_VISIBLE'] ?? null,
                'rectificada_num_visible' => $row['RECTIFICADA_NUM_VISIBLE'] ?? null,
                'motiu' => $row['MOTIU'] ?? null,
                'mode_rectificacio' => $row['MODE_RECTIFICACIO'] ?? null,
                'created_at' => $row['CREATED_AT'] ?? null,
            ];
        }

        return $result;
    }

    private function projectDocuments(array $rows): array
    {
        $result = [];
        foreach ($rows as $row) {
            $result[] = [
                'id' => isset($row['ID']) ? (int) $row['ID'] : null,
                'tipus' => $row['TIPUS'] ?? null,
                'estat' => $row['ESTAT'] ?? null,
                'created_at' => $row['CREATED_AT'] ?? null,
            ];
        }

        return $result;
    }

    private function projectPayments(array $rows): array
    {
        $result = [];
        foreach ($rows as $row) {
            $result[] = [
                'uuid_payment' => $row['UUID_PAYMENT'] ?? null,
                'tipus_moviment' => $row['TIPUS_MOVIMENT'] ?? null,
                'metode' => $row['METODE'] ?? null,
                'source_channel' => $row['SOURCE_CHANNEL'] ?? null,
                'import' => $row['IMPORT'] ?? null,
                'data_moviment' => $row['DATA_MOVIMENT'] ?? null,
                'provider_ref' => $row['PROVIDER_REF'] ?? null,
                'ds_order' => $row['DS_ORDER'] ?? null,
                'idpag_legacy' => $row['IDPAG'] ?? null,
                'referencia_bancaria' => $row['REFERENCIA_BANCARIA'] ?? null,
                'estat' => $row['ESTAT'] ?? null,
                'created_at' => $row['CREATED_AT'] ?? null,
            ];
        }

        return $result;
    }

    private function projectFundMovements(array $rows, array $enrollmentIds): array
    {
        $scope = array_fill_keys($enrollmentIds, true);
        $result = [];

        foreach ($rows as $row) {
            $origin = isset($row['ID_INSC_ORIGEN']) ? (int) $row['ID_INSC_ORIGEN'] : null;
            $destination = isset($row['ID_INSC_DESTI']) ? (int) $row['ID_INSC_DESTI'] : null;
            $originInScope = $origin !== null && isset($scope[$origin]);
            $destinationInScope = $destination !== null && isset($scope[$destination]);

            $result[] = [
                'uuid_movement' => $row['UUID_MOVEMENT'] ?? null,
                'movement_type' => $row['MOVEMENT_TYPE'] ?? null,
                'ordre' => isset($row['ORDRE']) ? (int) $row['ORDRE'] : null,
                'uuid_payment' => $row['UUID_PAYMENT'] ?? null,
                'uuid_credit' => $row['UUID_CREDIT'] ?? null,
                'uuid_factura' => $row['UUID_FACTURA'] ?? null,
                'id_factura_linia' => isset($row['ID_FACTURA_LINIA']) ? (int) $row['ID_FACTURA_LINIA'] : null,
                'id_insc_origen' => $originInScope ? $origin : null,
                'id_insc_desti' => $destinationInScope ? $destination : null,
                'origin_in_scope' => $originInScope,
                'destination_in_scope' => $destinationInScope,
                'import' => $row['IMPORT'] ?? null,
                'currency' => $row['CURRENCY'] ?? null,
                'uuid_operation' => $row['UUID_OPERATION'] ?? null,
                'correlation_id' => $row['CORRELATION_ID'] ?? null,
                'reverses_uuid_movement' => $row['REVERSES_UUID_MOVEMENT'] ?? null,
                'notes' => ($originInScope && $destinationInScope) || ($origin === null || $destination === null)
                    ? ($row['NOTES'] ?? null)
                    : null,
                'created_at' => $row['CREATED_AT'] ?? null,
            ];
        }

        return $result;
    }

    private function buildSummary(array $invoiceViews, array $allocations, array $credits): array
    {
        $invoiced = 0;
        $pending = 0;
        $allocatedByInvoice = [];

        foreach ($allocations as $allocation) {
            $uuid = (string) ($allocation['UUID_FACTURA'] ?? '');
            $allocatedByInvoice[$uuid] = ($allocatedByInvoice[$uuid] ?? 0)
                + $this->toCents($allocation['IMPORT_ASSIGNAT'] ?? '0');
        }

        foreach ($invoiceViews as $entry) {
            $invoice = $entry['invoice'] ?? [];
            $uuid = (string) ($invoice['uuid_factura'] ?? '');
            $total = $this->toCents($invoice['totals']['total'] ?? '0');
            $invoiced += $total;

            if ($total > 0) {
                $pending += max(0, $total - ($allocatedByInvoice[$uuid] ?? 0));
            }
        }

        $allocated = 0;
        foreach ($allocations as $allocation) {
            $allocated += $this->toCents($allocation['IMPORT_ASSIGNAT'] ?? '0');
        }

        $availableCredit = 0;
        foreach ($credits as $credit) {
            if (strtoupper((string) ($credit['ESTAT'] ?? '')) === 'ACTIVE') {
                $availableCredit += $this->toCents($credit['IMPORT_DISPONIBLE'] ?? '0');
            }
        }

        return [
            'facturat' => $this->fromCents($invoiced),
            'cobrat_assignat' => $this->fromCents($allocated),
            'pendent_calculat' => $this->fromCents($pending),
            'saldo_disponible' => $this->fromCents($availableCredit),
            'invoice_count' => count($invoiceViews),
            'credit_count' => count($credits),
        ];
    }

    private function toCents(mixed $amount): int
    {
        $value = trim((string) $amount);
        if (preg_match('/^(-?)(\d+)(?:\.(\d{1,2}))?$/D', $value, $matches) !== 1) {
            return 0;
        }

        $cents = ((int) $matches[2]) * 100;
        $fraction = str_pad((string) ($matches[3] ?? ''), 2, '0');
        $cents += (int) $fraction;

        return ($matches[1] ?? '') === '-' ? -$cents : $cents;
    }

    private function fromCents(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $cents = abs($cents);

        return $sign . intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
