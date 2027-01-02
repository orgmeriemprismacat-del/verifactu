<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/** Signed PAY read model for one independent recipient checkout. SELECTs only. */
final class SharedRecipientPaymentStatusService
{
    public function status(PDO $db, string $dsOrder, int $idpag, string $uuidIntent, string $sourceType): array
    {
        if ($idpag < 1 || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $dsOrder) !== 1
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuidIntent) !== 1
            || !in_array($sourceType, ['PACK', 'GRUP'], true)) {
            throw SifException::validation('Invalid recipient receipt status selector');
        }
        $intent = $this->one($db,
            'SELECT * FROM redsys_payment_intent WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ?', [$dsOrder, $dsOrder]);
        if ($intent === null || ($intent['UUID_INTENT'] ?? null) !== $uuidIntent
            || ($intent['SOURCE_TYPE'] ?? null) !== $sourceType || (int) ($intent['IDPAG'] ?? 0) !== $idpag) {
            throw SifException::notFound('Recipient receipt status unavailable');
        }
        $base = ['ds_order' => $dsOrder, 'idpag' => $idpag, 'uuid_intent' => $uuidIntent,
            'source_type' => $sourceType, 'receipt_amount' => null, 'uuid_payment' => null,
            'invoice_count' => 0, 'document_status' => 'NOT_CHECKED'];
        $out = static function (string $status) use (&$base): array { return $base + ['status' => $status]; };
        $reader = new RecipientScopedReceiptEvidence();
        try { $frozen = $reader->frozen($db, $dsOrder); }
        catch (SifException $error) {
            if ($error->getCode() === 503) throw $error;
            return $out('REVIEW');
        }
        $base['receipt_amount'] = $frozen['scope']['receipt_amount'];
        $notification = $this->one($db,
            'SELECT * FROM redsys_notifications WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ?', [$dsOrder, $dsOrder]);
        $charges = $this->rows($db,
            'SELECT UUID_PAYMENT FROM payment_transaction WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ? LIMIT 2', [$dsOrder, $dsOrder]);
        $job = $notification !== null ? $this->one($db,
            'SELECT * FROM redsys_callback_queue WHERE NOTIFICATION_ID = ?', [(int) $notification['ID']]) : null;
        $signed = $this->rows($db,
            'SELECT PAYLOAD_HASH, IMPORT, RESPONSE_CODE, STATUS FROM redsys_signed_callback_evidence
             WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ? LIMIT 3', [$dsOrder, $dsOrder]);
        if ($notification === null) {
            if ($charges !== [] || $job !== null || $signed !== [] || ($frozen['request']['STATUS'] ?? null) !== 'PENDING') return $out('REVIEW');
            $state = $intent['STATUS'] ?? null;
            if ($state === 'CANCELLED') {
                // CANCELLED is actionable only with an exact final bank proof,
                // no late custody and no claim/queue. Status is read-only;
                // ordinary checkout repeats every check under operation locks.
                $proof=$this->one($db,'SELECT * FROM redsys_verified_intent_retirement WHERE UUID_INTENT = ?',[$uuidIntent]);
                if ($proof===null) return $out('REVIEW');
                try {
                    RedsysPaymentIntentService::assertSharedRetirementProof($intent,$proof,['kind'=>$sourceType,'idpag'=>$idpag]);
                } catch (SifException $error) {
                    if ($error->getCode()===503) throw $error;
                    return $out('REVIEW');
                }
                foreach ([
                    ['SELECT UUID_INTENT FROM redsys_callback_queue WHERE UUID_INTENT = ? LIMIT 1',[$uuidIntent]],
                    ['SELECT RECEIPT_KEY FROM payment_external_receipt_claim WHERE RECEIPT_KEY = ? LIMIT 1',['DS_ORDER|'.$dsOrder]],
                    ['SELECT DS_ORDER FROM course_payment_fiscal_link WHERE DS_ORDER = ? LIMIT 1',[$dsOrder]],
                ] as [$query,$args]) if ($this->rows($db,$query,$args)!==[]) return $out('REVIEW');
                return $out('CANCELLED') + ['retry_verified' => true];
            }
            if ($state !== 'PENDING') return $out('REVIEW');
            $expires = $intent['EXPIRES_AT'] ?? null;
            if (!is_string($expires)) return $out('REVIEW');
            $utc = new \DateTimeZone('UTC');
            $expiry = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $expires, $utc);
            if (!$expiry instanceof \DateTimeImmutable || $expiry->format('Y-m-d H:i:s') !== $expires
                || $expiry <= new \DateTimeImmutable('now', $utc)) return $out('REVIEW');
            return $out('PENDING');
        }
        $response = $notification['RESPONSE_CODE'] ?? null;
        if (count($signed) !== 1 || ($signed[0]['STATUS'] ?? null) !== 'CAPTURED'
            || !is_string($signed[0]['PAYLOAD_HASH'] ?? null) || !is_string($notification['PAYLOAD_HASH'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $signed[0]['PAYLOAD_HASH']) !== 1
            || !hash_equals($signed[0]['PAYLOAD_HASH'], $notification['PAYLOAD_HASH'])
            || ($signed[0]['IMPORT'] ?? null) !== ($notification['IMPORT'] ?? null)
            || ($signed[0]['RESPONSE_CODE'] ?? null) !== $response
            || !is_string($response) || preg_match('/^[0-9]{1,4}$/D', $response) !== 1
            || (int) ($notification['SIGNATURE_VALID'] ?? 0) !== 1
            || (int) ($notification['IDPAG'] ?? 0) !== $idpag
            || ($notification['CURRENCY_CODE'] ?? null) !== '978'
            || !RedsysTerminalIdentity::matches($notification['TERMINAL'] ?? null, $intent['TERMINAL'] ?? null)
            || ($notification['IMPORT'] ?? null) !== $base['receipt_amount']) return $out('REVIEW');
        if ((int) $response >= 100) {
            return $out(($notification['STATUS'] ?? null) === 'ERROR' && $charges === [] && $job === null
                && ($frozen['request']['STATUS'] ?? null) === 'PENDING' ? 'REJECTED' : 'REVIEW');
        }
        if (($notification['STATUS'] ?? null) !== 'VALIDATED'
            || !in_array($intent['STATUS'] ?? null, ['PENDING', 'PROCESSING', 'PROCESSED'], true)) return $out('REVIEW');
        if ($job !== null && (($job['UUID_INTENT'] ?? null) !== $uuidIntent
            || (int) ($job['NOTIFICATION_ID'] ?? 0) !== (int) $notification['ID'])) return $out('REVIEW');
        $jobStatus = $job['STATUS'] ?? null;
        if ($job !== null && !in_array($jobStatus, ['QUEUED', 'RETRY', 'PROCESSING', 'PROCESSED'], true)) return $out('REVIEW');
        if (($frozen['request']['STATUS'] ?? null) !== 'SETTLED') {
            return $out($charges === [] && $jobStatus !== 'PROCESSED' && ($intent['STATUS'] ?? null) !== 'PROCESSED'
                ? 'PROCESSING' : 'REVIEW');
        }
        // The SETTLED reservation commits with the full fiscal/payment/fund
        // graph. A later worker or WEB projection outage cannot turn that
        // committed receipt back into an invitation to pay again.
        try { $receipt = $reader->receipt($db, $dsOrder); }
        catch (SifException $error) {
            if ($error->getCode() === 503) throw $error;
            return $out('REVIEW');
        }
        $scope = $receipt['scope'];
        if (!empty($job['UUID_PAYMENT']) && $job['UUID_PAYMENT'] !== $scope['uuid_payment']) return $out('REVIEW');
        if ($jobStatus === 'PROCESSED') {
            try { $result = json_decode((string) ($job['RESULT_JSON'] ?? ''), true, 512, JSON_THROW_ON_ERROR); }
            catch (\JsonException) { return $out('REVIEW'); }
            if (!is_array($result) || ($result['ok'] ?? null) !== true || ($result['uuid_payment'] ?? null) !== $scope['uuid_payment']) return $out('REVIEW');
        }
        $ready = 0;
        foreach ($scope['invoice_allocations'] as $invoice) {
            $document = $this->one($db,
                "SELECT ID FROM factura_documents WHERE UUID_FACTURA = ? AND TIPUS = 'PDF' AND ESTAT IN ('READY', 'ARCHIVED') ORDER BY ID DESC LIMIT 1",
                [$invoice['uuid_factura']]);
            if ($document !== null) ++$ready;
        }
        return array_replace($base, ['status' => 'CONFIRMED', 'uuid_payment' => $scope['uuid_payment'],
            'invoice_count' => count($scope['invoice_allocations']),
            'projection_status' => $jobStatus === 'PROCESSED' ? 'COMPLETE' : 'PENDING',
            'document_status' => $ready === count($scope['invoice_allocations']) ? 'READY' : 'PENDING']);
    }

    private function one(PDO $db, string $sql, array $args): ?array
    {
        $rows = $this->rows($db, $sql, $args);
        if (count($rows) > 1) throw SifException::conflict('Recipient receipt status is ambiguous');
        return $rows[0] ?? null;
    }

    private function rows(PDO $db, string $sql, array $args): array
    {
        $stmt = $db->prepare($sql);
        if ($stmt === false || $stmt->execute($args) !== true) throw SifException::unavailable('Recipient receipt status unavailable');
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows) || !in_array($stmt->errorCode(), ['00000','02000'], true)) throw SifException::unavailable('Recipient receipt status unavailable');
        return $rows;
    }
}
