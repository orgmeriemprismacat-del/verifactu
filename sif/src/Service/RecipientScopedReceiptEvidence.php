<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/** Read-only reconciliation of one UC-088 receipt, never the whole IDPAG. */
final class RecipientScopedReceiptEvidence
{
    private const UUID = '/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D';

    /** Public pure validation also used before sending a buyer to the bank. */
    public static function frozenScope(array $intent, array $snapshot): array
    {
        $intent['SNAPSHOT_JSON'] = json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $receipt = RecipientScopedReceiptContract::fromIntent($intent);
        if (!is_string($intent['UUID_INTENT'] ?? null) || preg_match(self::UUID, $intent['UUID_INTENT']) !== 1
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $receipt['ds_order']) !== 1) {
            throw SifException::conflict('Recipient receipt lacks canonical bank identity');
        }
        $email = is_string($receipt['billing']['email'] ?? null) ? strtolower(trim($receipt['billing']['email'])) : '';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw SifException::validation('Recipient checkout requires a confirmed delivery email');
        }
        return [
            'source_type' => $receipt['source_type'], 'idpag' => $receipt['idpag'], 'ds_order' => $receipt['ds_order'],
            'uuid_operation' => $receipt['uuid_operation'], 'request_key' => $receipt['request_key'],
            'uuid_intent' => $receipt['uuid_intent'], 'recipient_key' => $receipt['recipient_key'],
            'inscription_ids' => $receipt['selected_inscription_ids'], 'receipt_amount' => $receipt['receipt_amount'],
            'allocations' => $receipt['allocations'], 'email' => $email, 'snapshot_sha256' => $receipt['snapshot_sha256'],
            'request_sha256' => $receipt['request_sha256'],
        ];
    }

    /** Verify a persisted reservation, even when settlement has not committed yet. */
    public function frozen(PDO $db, string $dsOrder, bool $forUpdate = false): array
    {
        $suffix = $forUpdate ? ' FOR UPDATE' : '';
        if ($forUpdate && !$db->inTransaction()) {
            throw SifException::conflict('Recipient evidence locks require the SIF transaction');
        }
        $intent = $this->one($db,
            'SELECT * FROM redsys_payment_intent WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ?' . $suffix,
            [$dsOrder, $dsOrder]);
        if ($intent === null) throw SifException::notFound('Recipient receipt unavailable');
        $raw = $intent['SNAPSHOT_JSON'] ?? null;
        try {
            $snapshot = is_string($raw) ? json_decode($raw, true, 512, JSON_THROW_ON_ERROR) : null;
        } catch (\JsonException) { $snapshot = null; }
        if (!is_array($snapshot)) throw SifException::conflict('Recipient receipt has an invalid frozen snapshot');
        $scope = self::frozenScope($intent, $snapshot);
        $request = $this->one($db,
            'SELECT * FROM shared_recipient_payment_request WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ?' . $suffix,
            [$dsOrder, $dsOrder]);
        if ($request === null || ($request['UUID_INTENT'] ?? null) !== $scope['uuid_intent']
            || ($request['UUID_OPERATION'] ?? null) !== $scope['uuid_operation']
            || ($request['REQUEST_KEY'] ?? null) !== $scope['request_key']
            || !is_string($request['REQUEST_SHA256'] ?? null)
            || !hash_equals($scope['request_sha256'], $request['REQUEST_SHA256'])
            || ($request['SOURCE_TYPE'] ?? null) !== $scope['source_type']
            || self::id($request['IDPAG'] ?? null) !== $scope['idpag']
            || ($request['RECIPIENT_KEY'] ?? null) !== $scope['recipient_key']
            || self::cents($request['AMOUNT'] ?? null) !== self::cents($scope['receipt_amount'])
            || !is_string($request['SNAPSHOT_SHA256'] ?? null)
            || !hash_equals($scope['snapshot_sha256'], $request['SNAPSHOT_SHA256'])
            || !in_array($request['STATUS'] ?? null, ['PENDING', 'SETTLED'], true)) {
            throw SifException::conflict('Recipient receipt differs from its SIF reservation');
        }
        if (($request['STATUS'] === 'PENDING' && (!empty($request['UUID_PAYMENT']) || !empty($request['RESULT_JSON'])))
            || ($request['STATUS'] === 'SETTLED' && (!is_string($request['UUID_PAYMENT'] ?? null)
                || preg_match(self::UUID, $request['UUID_PAYMENT']) !== 1 || !is_string($request['RESULT_JSON'] ?? null)))) {
            throw SifException::conflict('Recipient receipt reservation state is inconsistent');
        }
        return ['intent' => $intent, 'snapshot' => $snapshot, 'request' => $request, 'scope' => $scope];
    }

    /** Complete original CHARGE/allocation/fund-lot evidence for ONE receipt. */
    public function receipt(PDO $db, string $dsOrder, bool $forUpdate = false): array
    {
        $evidence = $this->frozen($db, $dsOrder, $forUpdate);
        $scope = $evidence['scope'];
        $suffix = $forUpdate ? ' FOR UPDATE' : '';
        $charges = $this->all($db,
            'SELECT * FROM payment_transaction WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ? ORDER BY UUID_PAYMENT LIMIT 2' . $suffix,
            [$dsOrder, $dsOrder]);
        $payment = count($charges) === 1 ? $charges[0] : null;
        $paymentUuid = is_array($payment) ? ($payment['UUID_PAYMENT'] ?? null) : null;
        if (!is_string($paymentUuid) || preg_match(self::UUID, strtolower($paymentUuid)) !== 1
            || ($payment['TIPUS_MOVIMENT'] ?? null) !== 'CHARGE' || ($payment['ESTAT'] ?? null) !== 'CONFIRMED'
            || ($payment['METODE'] ?? null) !== 'REDSYS' || ($payment['SOURCE_CHANNEL'] ?? null) !== 'REDSYS'
            || ($payment['PROVIDER_REF'] ?? null) !== $dsOrder
            || self::id($payment['IDPAG'] ?? null) !== $scope['idpag']
            || self::cents($payment['IMPORT'] ?? null) !== self::cents($scope['receipt_amount'])
            || (!empty($evidence['request']['UUID_PAYMENT']) && $evidence['request']['UUID_PAYMENT'] !== $paymentUuid)) {
            throw SifException::conflict('Recipient receipt has no unique matching confirmed CHARGE');
        }
        $allocations = $this->all($db,
            'SELECT pa.UUID_FACTURA, pa.IMPORT_ASSIGNAT, pa.TIPUS_ASSIGNACIO,
                    f.NUM_VISIBLE, f.ESTAT_FACTURA, f.BILLING_NIF_CIF
               FROM payment_allocation pa JOIN factura f ON f.UUID_FACTURA = pa.UUID_FACTURA
              WHERE pa.UUID_PAYMENT = ? ORDER BY pa.UUID_FACTURA, pa.ID' . $suffix,
            [$paymentUuid]);
        if ($allocations === [] || count($allocations) > 2000) {
            throw SifException::conflict('Recipient receipt fiscal allocations are incomplete');
        }
        $invoices = []; $sum = 0;
        foreach ($allocations as $allocation) {
            $uuid = strtolower((string) ($allocation['UUID_FACTURA'] ?? ''));
            $amount = $allocation['IMPORT_ASSIGNAT'] ?? null;
            $cents = self::cents($amount);
            if (preg_match(self::UUID, $uuid) !== 1 || isset($invoices[$uuid]) || $cents <= 0
                || !in_array($allocation['ESTAT_FACTURA'] ?? null, ['ISSUED', 'RECTIFIED'], true)
                || trim((string) ($allocation['NUM_VISIBLE'] ?? '')) === '') {
                throw SifException::conflict('Recipient receipt references an invalid fiscal document');
            }
            $original = $this->one($db,
                "SELECT PAYLOAD_JSON FROM factura_registres WHERE UUID_FACTURA = ? AND TIPUS_REGISTRE = 'ALTA' ORDER BY ID ASC LIMIT 1" . $suffix,
                [$uuid]);
            try { $payload = is_array($original) ? json_decode((string) $original['PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR) : null; }
            catch (\JsonException) { $payload = null; }
            $billing = is_array($payload) ? ($payload['billing'] ?? null) : null;
            if (!is_array($billing)) throw SifException::conflict('Recipient receipt lacks original fiscal identity');
            $identifier = FiscalRecipientIdentificationBoundary::toAeatIdentifier($billing);
            if (!isset($identifier['NIF']) || 'NIF:' . $identifier['NIF'] !== $scope['recipient_key']
                || strtoupper(trim((string) ($allocation['BILLING_NIF_CIF'] ?? ''))) !== $identifier['NIF']) {
                throw SifException::conflict('Recipient receipt cannot disclose another fiscal recipient document');
            }
            $sum += $cents;
            $invoices[$uuid] = ['uuid_factura' => $uuid, 'num_visible' => $allocation['NUM_VISIBLE'], 'amount' => $amount];
        }
        if ($sum !== self::cents($scope['receipt_amount'])) throw SifException::conflict('Recipient fiscal allocations differ from CHARGE');
        $funds = $this->all($db,
            "SELECT fm.UUID_FACTURA, fm.IMPORT, fm.ID_INSC_DESTI, fm.ID_FACTURA_LINIA,
                    fl.SOURCE_TYPE, fl.SOURCE_ID, o.UUID_MOVEMENT AS OWNER_MOVEMENT
               FROM " . \Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository::source($db) . " fm
               JOIN factura_linia fl ON fl.ID = fm.ID_FACTURA_LINIA AND fl.UUID_FACTURA = fm.UUID_FACTURA
               LEFT JOIN shared_receipt_fund_ownership o ON o.UUID_MOVEMENT = fm.UUID_MOVEMENT AND o.UUID_PAYMENT = fm.UUID_PAYMENT
              WHERE fm.UUID_PAYMENT = ? AND fm.MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
              ORDER BY fm.ID" . $suffix,
            [$paymentUuid]);
        $perInvoice = []; $perEnrollment = []; $selected = [];
        if ($funds === [] || count($funds) > 4000) throw SifException::conflict('Recipient receipt fund allocations are incomplete');
        foreach ($funds as $fund) {
            $uuid = strtolower((string) ($fund['UUID_FACTURA'] ?? ''));
            $id = self::id($fund['ID_INSC_DESTI'] ?? null);
            $cents = self::cents($fund['IMPORT'] ?? null);
            if (!isset($invoices[$uuid]) || !in_array($id, $scope['inscription_ids'], true)
                || ($fund['SOURCE_TYPE'] ?? null) !== 'INSCRIPCIO' || self::id($fund['SOURCE_ID'] ?? null) !== $id
                || empty($fund['OWNER_MOVEMENT']) || $cents <= 0) {
                throw SifException::conflict('Recipient receipt fund lot escapes its selected enrollment scope');
            }
            $selected[$id] = true;
            $perInvoice[$uuid] = ($perInvoice[$uuid] ?? 0) + $cents;
            $perEnrollment[$id] = ($perEnrollment[$id] ?? 0) + $cents;
        }
        $seenIds = array_keys($selected); sort($seenIds, SORT_NUMERIC);
        if ($seenIds !== $scope['inscription_ids']) throw SifException::conflict('Recipient receipt selected enrollment is unallocated');
        foreach ($invoices as $uuid => $invoice) {
            if (($perInvoice[$uuid] ?? 0) !== self::cents($invoice['amount'])) {
                throw SifException::conflict('Recipient receipt funds do not match its fiscal allocations');
            }
        }
        foreach ($scope['allocations'] as $allocation) {
            if (($perEnrollment[$allocation['id_insc']] ?? 0) !== self::cents($allocation['amount'])) {
                throw SifException::conflict('Recipient receipt funds differ from frozen enrollment amounts');
            }
        }
        if ($evidence['request']['STATUS'] === 'SETTLED') {
            try { $saved = json_decode($evidence['request']['RESULT_JSON'], true, 512, JSON_THROW_ON_ERROR); }
            catch (\JsonException) { $saved = null; }
            if (!is_array($saved) || ($saved['ok'] ?? null) !== true || ($saved['uuid_payment'] ?? null) !== $paymentUuid
                || ($saved['recipient_key'] ?? null) !== $scope['recipient_key']
                || ($saved['selected_inscription_ids'] ?? null) !== $scope['inscription_ids']) {
                throw SifException::conflict('Recipient settlement result differs from its receipt');
            }
        }
        $evidence['scope']['uuid_payment'] = strtolower($paymentUuid);
        $evidence['scope']['invoice_allocations'] = array_values($invoices);
        return $evidence;
    }

    public static function cents(mixed $amount): int
    {
        if (!is_string($amount) || preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $amount) !== 1) {
            throw SifException::conflict('Recipient receipt money must be exact EUR cents');
        }
        return \Prisma\Sif\Domain\DecimalAmount::cents($amount);
    }

    private static function id(mixed $id): int
    {
        if ((!is_int($id) && !is_string($id)) || preg_match('/^[1-9][0-9]{0,17}$/D', (string) $id) !== 1) {
            throw SifException::conflict('Recipient receipt identity is invalid');
        }
        return (int) $id;
    }

    private function one(PDO $db, string $sql, array $args): ?array
    {
        $rows = $this->all($db, $sql, $args);
        if (count($rows) > 1) throw SifException::conflict('Recipient receipt identity is ambiguous');
        return $rows[0] ?? null;
    }

    private function all(PDO $db, string $sql, array $args): array
    {
        $stmt = $db->prepare($sql);
        if ($stmt === false || $stmt->execute($args) !== true) throw SifException::unavailable('Recipient receipt evidence unavailable');
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows)) throw SifException::unavailable('Recipient receipt evidence unavailable');
        return $rows;
    }
}

