<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository;

final class RedsysCoveredInvoicePaymentService
{
    public function __construct(
        private InvoiceBeforePaymentCoverageRepository $coverage,
        private PaymentService $payments
    ) {
    }

    public function registerIfCovered(
        \PDO $db,
        string $dsOrder,
        array $snapshot,
        array $invoicePayload
    ): ?array {
        $relations = $invoicePayload['relations'] ?? null;
        if (!is_array($relations) || $relations === []) {
            throw SifException::validation('Redsys covered invoice requires origin relations');
        }

        $ownsTransaction = !$db->inTransaction();
        if ($ownsTransaction) {
            $db->beginTransaction();
        }

        try {
            $this->coverage->lockOriginInvoiceRelations($db, $relations);
            $claim = $this->claim($db, $relations, true);
            if ($claim === null) {
                if ($ownsTransaction) {
                    $db->commit();
                }

                return null;
            }

            $uuidFactura = (string) $claim['UUID_FACTURA'];
            $paymentPayload = $this->paymentPayload(
                $invoicePayload,
                $uuidFactura,
                $dsOrder,
                $snapshot
            );

            $this->assertInvoiceContract(
                $db,
                $uuidFactura,
                $invoicePayload
            );

            $payment = $this->payments->reusePaymentIfExistsInTransaction(
                $db,
                $paymentPayload
            );
            if ($payment === null) {
                $this->assertRemainingBalance(
                    $db,
                    $uuidFactura,
                    $paymentPayload['amount']
                );
                $payment = $this->payments->registerPaymentInTransaction(
                    $db,
                    $paymentPayload
                );
            }

            $invoice = $this->invoice($db, $uuidFactura, false);

            if ($ownsTransaction) {
                $db->commit();
            }

            return [
                'ok' => true,
                'idempotency_reused' => (bool) ($payment['idempotency_reused'] ?? false),
                'invoice_reused' => true,
                'existing_invoice_payment' => true,
                'covered_origin_count' => (int) $claim['ORIGIN_COUNT'],
                'uuid_factura' => $uuidFactura,
                'num_visible' => (string) $invoice['NUM_VISIBLE'],
                'uuid_payment' => (string) $payment['uuid_payment'],
                'payment_status' => (string) $invoice['ESTAT_COBRAMENT'],
            ];
        } catch (\Throwable $exception) {
            if ($ownsTransaction && $db->inTransaction()) {
                $db->rollBack();
            }

            throw $exception;
        }
    }

    private function claim(
        \PDO $db,
        array $relations,
        bool $forUpdate
    ): ?array {
        $origins = $this->inscriptionOrigins($relations);
        $claims = $this->coverage->findClaims($db, $relations, $forUpdate);
        if ($claims === []) {
            return null;
        }

        if (count($claims) !== count($origins)) {
            throw SifException::conflict(
                'Redsys invoice-before-payment coverage is partial for the frozen origin set'
            );
        }

        $expected = array_fill_keys($origins, true);
        $uuidFactura = null;

        foreach ($claims as $claim) {
            $sourceId = (int) ($claim['SOURCE_ID'] ?? 0);
            if ($sourceId <= 0 || !isset($expected[$sourceId])) {
                throw SifException::conflict(
                    'Invoice-before-payment claim does not match the frozen origin set'
                );
            }

            $claimInvoice = trim((string) ($claim['UUID_FACTURA'] ?? ''));
            if ($claimInvoice === '') {
                throw SifException::conflict(
                    'Invoice-before-payment claim has no invoice UUID'
                );
            }

            if ($uuidFactura === null) {
                $uuidFactura = $claimInvoice;
            } elseif (!hash_equals($uuidFactura, $claimInvoice)) {
                throw SifException::conflict(
                    'Redsys invoice-before-payment origins are split across different invoices'
                );
            }

            unset($expected[$sourceId]);
        }

        if ($expected !== [] || $uuidFactura === null) {
            throw SifException::conflict(
                'Redsys invoice-before-payment coverage is incomplete'
            );
        }

        return [
            'UUID_FACTURA' => $uuidFactura,
            'ORIGIN_COUNT' => count($origins),
        ];
    }

    private function paymentPayload(
        array $invoicePayload,
        string $uuidFactura,
        string $dsOrder,
        array $snapshot
    ): array {
        $payment = $invoicePayload['payment'] ?? null;
        if (!is_array($payment)) {
            throw SifException::validation(
                'Validated Redsys payload has no payment block'
            );
        }

        $order = trim((string) ($payment['ds_order'] ?? ''));
        if ($order === '' || $order !== trim($dsOrder)) {
            throw SifException::conflict(
                'Redsys order mismatch for covered invoice'
            );
        }

        $amount = $this->positiveMoney(
            $payment['amount'] ?? null,
            'Invalid Redsys covered-invoice payment amount'
        );
        $snapshotAmount = $this->snapshotPaymentAmount($snapshot);
        if ($amount !== $snapshotAmount) {
            throw SifException::conflict(
                'Validated Redsys amount does not match the frozen intent snapshot'
            );
        }

        $movementType = strtoupper(trim((string) ($payment['movement_type'] ?? '')));
        $method = strtoupper(trim((string) ($payment['method'] ?? '')));
        $sourceChannel = strtoupper(trim((string) ($payment['source_channel'] ?? '')));
        if ($movementType !== 'CHARGE'
            || $method !== 'REDSYS'
            || $sourceChannel !== 'REDSYS'
        ) {
            throw SifException::conflict(
                'Covered Redsys payment requires CHARGE/REDSYS/REDSYS semantics'
            );
        }

        if (!array_key_exists('movement_date', $payment)
            || trim((string) $payment['movement_date']) === ''
        ) {
            throw SifException::validation(
                'Covered Redsys payment requires deterministic movement_date'
            );
        }
        $movementDate = trim((string) $payment['movement_date']);

        $canonicalKey = 'PAYMENT|REDSYS|ORDER:' . $dsOrder;
        if (trim((string) ($payment['idempotency_key'] ?? '')) !== $canonicalKey) {
            throw SifException::conflict(
                'Covered Redsys payment requires the canonical DS_ORDER idempotency key'
            );
        }
        if (trim((string) ($payment['provider_ref'] ?? '')) !== $order) {
            throw SifException::conflict(
                'Covered Redsys payment provider_ref must match DS_ORDER'
            );
        }

        $idpag = $this->positiveInt(
            $payment['idpag'] ?? null,
            'Invalid Redsys covered-invoice IDPAG'
        );
        if ($idpag !== $this->snapshotIdpag($snapshot)) {
            throw SifException::conflict(
                'Covered Redsys payment IDPAG does not match the frozen intent snapshot'
            );
        }

        return [
            'idempotency_key' => $canonicalKey,
            'movement_type' => $movementType,
            'method' => $method,
            'source_channel' => $sourceChannel,
            'amount' => $amount,
            'movement_date' => $movementDate,
            'provider_ref' => $order,
            'ds_order' => $order,
            'idpag' => $idpag,
            'reference' => $payment['reference'] ?? null,
            'notes' => $payment['notes']
                ?? 'UC-003 Redsys payment applied to UC-004 invoice',
            'allocations' => [[
                'uuid_factura' => $uuidFactura,
                'amount' => $amount,
                'allocation_type' => $payment['allocation_type']
                    ?? 'INVOICE_PAYMENT',
            ]],
        ];
    }

    private function assertInvoiceContract(
        \PDO $db,
        string $uuidFactura,
        array $invoicePayload
    ): void {
        $invoice = $this->invoice($db, $uuidFactura, true);
        if ((int) $invoice['EMESA_ABANS_COBRAMENT'] !== 1
            || (string) $invoice['ESTAT_FACTURA'] !== 'ISSUED'
        ) {
            throw SifException::conflict(
                'Covered invoice is not an issued UC-004 invoice'
            );
        }

        $expectedTotal = $this->positiveMoney(
            $invoicePayload['totals']['total'] ?? null,
            'Invalid frozen invoice total'
        );
        $invoiceTotal = $this->positiveMoney(
            $invoice['TOTAL'],
            'Invalid covered invoice total'
        );
        if ($invoiceTotal !== $expectedTotal) {
            throw SifException::conflict(
                'Covered invoice total does not match the frozen Redsys contract'
            );
        }

        $this->assertBillingIdentity($invoice, $invoicePayload);
        $this->assertInvoiceLines($db, $uuidFactura, $invoicePayload);
    }

    private function assertRemainingBalance(
        \PDO $db,
        string $uuidFactura,
        mixed $paymentAmount
    ): void {
        $invoice = $this->invoice($db, $uuidFactura, true);
        $invoiceTotal = $this->positiveMoney(
            $invoice['TOTAL'],
            'Invalid covered invoice total'
        );

        $stmt = $db->prepare(
            "SELECT COALESCE(SUM(CASE
                WHEN pt.TIPUS_MOVIMENT IN ('CHARGE','COMPENSATION')
                    THEN pa.IMPORT_ASSIGNAT
                WHEN pt.TIPUS_MOVIMENT = 'REFUND'
                    THEN -pa.IMPORT_ASSIGNAT
                ELSE 0 END), 0)
             FROM payment_allocation pa
             JOIN payment_transaction pt
               ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
             WHERE pa.UUID_FACTURA = ?
               AND pt.ESTAT = 'CONFIRMED'"
        );
        $stmt->execute([$uuidFactura]);

        $remaining = $this->cents($invoiceTotal)
            - $this->signedCents($stmt->fetchColumn());
        $incoming = $this->cents(
            $this->positiveMoney(
                $paymentAmount,
                'Invalid covered-invoice payment amount'
            )
        );

        if ($remaining <= 0 || $incoming > $remaining) {
            throw SifException::conflict(
                'Redsys payment exceeds the remaining balance of the covered invoice'
            );
        }
    }

    private function assertBillingIdentity(
        array $invoice,
        array $invoicePayload
    ): void {
        $billing = $invoicePayload['billing'] ?? null;
        if (!is_array($billing)) {
            throw SifException::validation(
                'Frozen Redsys invoice has no billing block'
            );
        }

        $expectedNif = $this->normalizedIdentity(
            $billing['nif'] ?? null,
            'Missing frozen billing NIF'
        );
        $actualNif = $this->normalizedIdentity(
            $invoice['BILLING_NIF_CIF'] ?? null,
            'Missing covered invoice billing NIF'
        );
        if (!hash_equals($actualNif, $expectedNif)) {
            throw SifException::conflict(
                'Covered invoice billing NIF does not match the frozen Redsys receiver'
            );
        }

        $expectedName = $this->normalizedName(
            $billing['name'] ?? null,
            'Missing frozen billing name'
        );
        $actualName = $this->normalizedName(
            $invoice['BILLING_NOM_RAO'] ?? null,
            'Missing covered invoice billing name'
        );
        if (!hash_equals($actualName, $expectedName)) {
            throw SifException::conflict(
                'Covered invoice billing name does not match the frozen Redsys receiver'
            );
        }
    }

    private function assertInvoiceLines(
        \PDO $db,
        string $uuidFactura,
        array $invoicePayload
    ): void {
        $expected = $this->expectedInscriptionLines($invoicePayload);

        $stmt = $db->prepare(
            "SELECT SOURCE_TYPE, SOURCE_ID, TOTAL
             FROM factura_linia
             WHERE UUID_FACTURA = ?
             ORDER BY SOURCE_TYPE, SOURCE_ID, ID
             FOR UPDATE"
        );
        $stmt->execute([$uuidFactura]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) !== count($expected)) {
            throw SifException::conflict(
                'Covered invoice inscription-line set does not match the frozen Redsys payload'
            );
        }

        $actual = [];
        foreach ($rows as $row) {
            if (strtoupper(trim((string) ($row['SOURCE_TYPE'] ?? '')))
                !== 'INSCRIPCIO'
            ) {
                throw SifException::conflict(
                    'Covered invoice contains a non-inscription line'
                );
            }

            $sourceId = (int) ($row['SOURCE_ID'] ?? 0);
            if ($sourceId <= 0 || isset($actual[$sourceId])) {
                throw SifException::conflict(
                    'Covered invoice has invalid or duplicate inscription lines'
                );
            }
            $actual[$sourceId] = $this->positiveMoney(
                $row['TOTAL'] ?? null,
                'Invalid covered invoice line total'
            );
        }

        ksort($actual, SORT_NUMERIC);
        if (array_keys($actual) !== array_keys($expected)) {
            throw SifException::conflict(
                'Covered invoice inscription origins do not match the frozen Redsys payload'
            );
        }

        foreach ($expected as $sourceId => $total) {
            if ($actual[$sourceId] !== $total) {
                throw SifException::conflict(
                    'Covered invoice line total does not match the frozen Redsys payload'
                );
            }
        }
    }

    private function expectedInscriptionLines(array $invoicePayload): array
    {
        $lines = $invoicePayload['lines'] ?? null;
        if (!is_array($lines) || $lines === []) {
            throw SifException::validation(
                'Frozen Redsys invoice requires lines'
            );
        }

        $expected = [];
        foreach ($lines as $line) {
            if (!is_array($line)
                || strtoupper(trim((string) ($line['source_type'] ?? '')))
                    !== 'INSCRIPCIO'
            ) {
                continue;
            }

            $sourceId = $this->positiveInt(
                $line['source_id'] ?? null,
                'Invalid frozen invoice inscription source'
            );
            if (isset($expected[$sourceId])) {
                throw SifException::validation(
                    'Frozen Redsys invoice contains duplicate inscription lines'
                );
            }

            $expected[$sourceId] = $this->positiveMoney(
                $line['total'] ?? null,
                'Invalid frozen invoice line total'
            );
        }

        if ($expected === []) {
            throw SifException::validation(
                'Frozen Redsys invoice has no inscription lines'
            );
        }

        ksort($expected, SORT_NUMERIC);

        return $expected;
    }

    private function inscriptionOrigins(array $relations): array
    {
        $origins = [];

        foreach ($relations as $relation) {
            if (!is_array($relation)
                || strtoupper(trim((string) ($relation['source_type'] ?? '')))
                    !== 'INSCRIPCIO'
                || strtoupper(trim((string) ($relation['relation_type'] ?? 'ORIGIN')))
                    !== 'ORIGIN'
            ) {
                continue;
            }

            $sourceId = $this->positiveInt(
                $relation['source_id'] ?? null,
                'Invalid Redsys inscription origin'
            );
            $origins[$sourceId] = true;
        }

        if ($origins === []) {
            throw SifException::validation(
                'Redsys covered invoice requires INSCRIPCIO/ORIGIN relations'
            );
        }

        $ids = array_keys($origins);
        sort($ids, SORT_NUMERIC);

        return $ids;
    }

    private function invoice(
        \PDO $db,
        string $uuidFactura,
        bool $forUpdate
    ): array {
        $sql =
            'SELECT UUID_FACTURA, NUM_VISIBLE, TOTAL, ESTAT_FACTURA,
                    ESTAT_COBRAMENT, EMESA_ABANS_COBRAMENT,
                    BILLING_NOM_RAO, BILLING_NIF_CIF
             FROM factura WHERE UUID_FACTURA = ?';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = $db->prepare($sql);
        $stmt->execute([$uuidFactura]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw SifException::conflict(
                'Invoice-before-payment coverage points to a missing invoice'
            );
        }

        return $row;
    }

    private function snapshotIdpag(array $snapshot): int
    {
        $payment = $snapshot['payment'] ?? null;
        if (is_array($payment)) {
            $candidate = $payment['idpag'] ?? $payment['IDPAG'] ?? null;
            if ($candidate !== null && $candidate !== '') {
                return $this->positiveInt(
                    $candidate,
                    'Invalid frozen Redsys IDPAG'
                );
            }
        }

        $inscription = $snapshot['inscription'] ?? null;
        if (is_array($inscription)) {
            $candidate = $inscription['IDPAG'] ?? $inscription['idpag'] ?? null;
            if ($candidate !== null && $candidate !== '') {
                return $this->positiveInt(
                    $candidate,
                    'Invalid frozen Redsys IDPAG'
                );
            }
        }

        foreach ($snapshot['items'] ?? [] as $item) {
            if (!is_array($item) || !is_array($item['inscription'] ?? null)) {
                continue;
            }
            $candidate = $item['inscription']['IDPAG']
                ?? $item['inscription']['idpag']
                ?? null;
            if ($candidate !== null && $candidate !== '') {
                return $this->positiveInt(
                    $candidate,
                    'Invalid frozen Redsys IDPAG'
                );
            }
        }

        throw SifException::validation('Missing frozen Redsys IDPAG');
    }

    private function snapshotPaymentAmount(array $snapshot): string
    {
        $payment = $snapshot['payment'] ?? null;
        $raw = is_array($payment) ? ($payment['amount'] ?? $payment['IMPORT'] ?? null) : null;

        return $this->positiveMoney(
            $raw,
            'Missing frozen Redsys payment amount'
        );
    }

    private function positiveInt(mixed $value, string $message): int
    {
        $raw = trim((string) $value);
        if ($raw === '' || !ctype_digit($raw) || (int) $raw <= 0) {
            throw SifException::validation($message);
        }

        return (int) $raw;
    }

    private function positiveMoney(mixed $value, string $message): string
    {
        $raw = trim(str_replace(',', '.', (string) $value));
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw)) {
            throw SifException::validation($message);
        }

        $amount = $this->amount($this->unsignedCents($raw));
        if ($amount === '0.00') {
            throw SifException::validation($message);
        }

        return $amount;
    }

    private function normalizedIdentity(mixed $value, string $message): string
    {
        $normalized = strtoupper(
            preg_replace('/[^A-Z0-9]/i', '', trim((string) $value)) ?? ''
        );
        if ($normalized === '') {
            throw SifException::validation($message);
        }

        return $normalized;
    }

    private function normalizedName(mixed $value, string $message): string
    {
        $normalized = mb_strtoupper(
            preg_replace('/\s+/u', ' ', trim((string) $value)) ?? '',
            'UTF-8'
        );
        if ($normalized === '') {
            throw SifException::validation($message);
        }

        return $normalized;
    }

    private function cents(string $value): int
    {
        return $this->unsignedCents($value);
    }

    private function signedCents(mixed $value): int
    {
        $raw = trim(str_replace(',', '.', (string) $value));
        if (!preg_match('/^-?\d{1,12}(?:\.\d{1,2})?$/D', $raw)) {
            throw SifException::conflict(
                'Invalid existing payment balance'
            );
        }

        $negative = str_starts_with($raw, '-');
        if ($negative) {
            $raw = substr($raw, 1);
        }

        $cents = $this->unsignedCents($raw);

        return $negative ? -$cents : $cents;
    }

    private function unsignedCents(string $value): int
    {
        [$euros, $decimals] = array_pad(explode('.', $value, 2), 2, '');

        return (int) $euros * 100
            + (int) str_pad($decimals, 2, '0');
    }

    private function amount(int $cents): string
    {
        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
