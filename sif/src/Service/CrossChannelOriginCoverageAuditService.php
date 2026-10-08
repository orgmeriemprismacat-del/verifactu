<?php

namespace Prisma\Sif\Service;

final class CrossChannelOriginCoverageAuditService
{
    public function audit(\PDO $db): array
    {
        $rows = $db->query(
            "SELECT fr.SOURCE_ID,
                    fr.UUID_FACTURA,
                    fr.IDPAG,
                    f.NUM_VISIBLE,
                    f.IDEMPOTENCY_KEY,
                    f.SOURCE_CHANNEL,
                    f.TOTAL,
                    f.BILLING_NIF_CIF,
                    f.ESTAT_FACTURA,
                    f.ESTAT_COBRAMENT,
                    f.EMESA_ABANS_COBRAMENT,
                    f.CREATED_AT
             FROM fact_rels fr
             INNER JOIN factura f
               ON f.UUID_FACTURA = fr.UUID_FACTURA
             WHERE fr.SOURCE_TYPE = 'INSCRIPCIO'
               AND fr.RELATION_TYPE = 'ORIGIN'
               AND fr.SOURCE_ID IS NOT NULL
             ORDER BY fr.SOURCE_ID ASC, f.CREATED_AT ASC, fr.ID ASC"
        )->fetchAll(\PDO::FETCH_ASSOC);

        $groups = [];
        foreach ($rows as $row) {
            $sourceId = (int) ($row['SOURCE_ID'] ?? 0);
            if ($sourceId <= 0) {
                continue;
            }

            $uuid = strtolower(trim((string) ($row['UUID_FACTURA'] ?? '')));
            if ($uuid === '') {
                continue;
            }

            $groups[$sourceId][$uuid] = [
                'uuid_factura' => $uuid,
                'num_visible' => (string) ($row['NUM_VISIBLE'] ?? ''),
                'idempotency_key' => (string) ($row['IDEMPOTENCY_KEY'] ?? ''),
                'source_channel' => strtoupper(trim((string) ($row['SOURCE_CHANNEL'] ?? ''))),
                'idpag' => $row['IDPAG'] === null ? null : (int) $row['IDPAG'],
                'total' => $this->money($row['TOTAL'] ?? 0),
                'billing_nif' => strtoupper(trim((string) ($row['BILLING_NIF_CIF'] ?? ''))),
                'invoice_status' => strtoupper(trim((string) ($row['ESTAT_FACTURA'] ?? ''))),
                'payment_status' => strtoupper(trim((string) ($row['ESTAT_COBRAMENT'] ?? ''))),
                'before_payment' => (int) ($row['EMESA_ABANS_COBRAMENT'] ?? 0) === 1,
            ];
        }

        ksort($groups, SORT_NUMERIC);
        $multi = [];
        $singleCount = 0;
        $classificationCounts = [];

        foreach ($groups as $sourceId => $invoicesByUuid) {
            $invoices = array_values($invoicesByUuid);
            if (count($invoices) <= 1) {
                $singleCount++;
                continue;
            }

            $classification = $this->classifyMultiple($invoices);
            $classificationName = (string) ($classification['classification'] ?? 'UNKNOWN');
            $classificationCounts[$classificationName] =
                ($classificationCounts[$classificationName] ?? 0) + 1;

            $billingNifs = [];
            foreach ($invoices as $invoice) {
                $nif = strtoupper(trim((string) ($invoice['billing_nif'] ?? '')));
                if ($nif !== '') {
                    $billingNifs[$nif] = true;
                }
            }

            $multi[] = [
                'source_type' => 'INSCRIPCIO',
                'source_id' => (int) $sourceId,
                'invoice_count' => count($invoices),
                'sum_invoice_total' => $this->sumTotals($invoices),
                'billing_nifs' => array_keys($billingNifs),
                'classification' => $classification['classification'],
                'review_required' => true,
                'reason_code' => $classification['reason_code'],
                'invoices' => $invoices,
            ];
        }

        return [
            'ok' => true,
            'scope' => 'INSCRIPCIO_ORIGIN',
            'origin_count' => count($groups),
            'single_invoice_origin_count' => $singleCount,
            'multi_invoice_origin_count' => count($multi),
            'classification_counts' => $classificationCounts,
            'review_required_count' => count($multi),
            'multi_invoice_origins' => $multi,
        ];
    }

    private function classifyMultiple(array $invoices): array
    {
        if ($this->hasMultipleBillingNifs($invoices)) {
            return [
                'classification' => 'MULTI_BILLING_ORIGIN_REVIEW',
                'reason_code' => 'MULTIPLE_BILLING_NIFS_SAME_INSCRIPTION_ORIGIN',
            ];
        }

        if ($this->isRedsysCourseFractionCandidate($invoices)) {
            return [
                'classification' => 'REDSYS_COURSE_FRACTION_CANDIDATE',
                'reason_code' => 'MULTIPLE_REDSYS_COURSE_ORDERS_SAME_IDPAG',
            ];
        }

        if ($this->allUc004($invoices)) {
            return [
                'classification' => 'UC004_DUPLICATE_OR_HISTORICAL_REVIEW',
                'reason_code' => 'MULTIPLE_UC004_INVOICES_SAME_ORIGIN',
            ];
        }

        return [
            'classification' => 'MULTI_INVOICE_ORIGIN_REVIEW',
            'reason_code' => 'MULTIPLE_FISCAL_INVOICES_SAME_INSCRIPTION_ORIGIN',
        ];
    }

    private function hasMultipleBillingNifs(array $invoices): bool
    {
        $nifs = [];

        foreach ($invoices as $invoice) {
            $nif = strtoupper(trim((string) ($invoice['billing_nif'] ?? '')));
            if ($nif === '') {
                continue;
            }
            $nifs[$nif] = true;
        }

        return count($nifs) > 1;
    }

    private function isRedsysCourseFractionCandidate(array $invoices): bool
    {
        $idpag = null;
        $orders = [];

        foreach ($invoices as $invoice) {
            if (($invoice['source_channel'] ?? '') !== 'REDSYS') {
                return false;
            }

            $key = (string) ($invoice['idempotency_key'] ?? '');
            if (preg_match(
                '/^REDSYS\|CURS\|IDPAG:(\d+)\|ORDER:([^|]+)$/D',
                $key,
                $matches
            ) !== 1) {
                return false;
            }

            $rowIdpag = $invoice['idpag'] ?? null;
            if (!is_int($rowIdpag) || $rowIdpag <= 0 || (int) $matches[1] !== $rowIdpag) {
                return false;
            }

            if ($idpag === null) {
                $idpag = $rowIdpag;
            } elseif ($idpag !== $rowIdpag) {
                return false;
            }

            $order = trim((string) $matches[2]);
            if ($order === '' || isset($orders[$order])) {
                return false;
            }
            $orders[$order] = true;
        }

        return count($orders) === count($invoices);
    }

    private function allUc004(array $invoices): bool
    {
        foreach ($invoices as $invoice) {
            $key = (string) ($invoice['idempotency_key'] ?? '');
            if (!str_starts_with($key, 'INTRANET|FACTURA_ABANS_COBRAR|')) {
                return false;
            }
        }

        return true;
    }

    private function sumTotals(array $invoices): string
    {
        $cents = 0;
        foreach ($invoices as $invoice) {
            $cents += $this->cents($invoice['total'] ?? '0.00');
        }

        return $this->amount($cents);
    }

    private function money(mixed $value): string
    {
        return $this->amount($this->cents($value));
    }

    private function cents(mixed $value): int
    {
        $value = trim(str_replace(',', '.', (string) $value));
        if (!preg_match('/^-?\d{1,10}(?:\.\d{1,2})?$/D', $value)) {
            throw new \RuntimeException('Invalid monetary value in cross-channel coverage audit');
        }

        $negative = str_starts_with($value, '-');
        if ($negative) {
            $value = substr($value, 1);
        }
        [$euros, $decimal] = array_pad(explode('.', $value, 2), 2, '');
        $cents = (int) $euros * 100 + (int) str_pad($decimal, 2, '0');

        return $negative ? -$cents : $cents;
    }

    private function amount(int $cents): string
    {
        $negative = $cents < 0;
        $cents = abs($cents);
        $amount = intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);

        return $negative ? '-' . $amount : $amount;
    }
}
