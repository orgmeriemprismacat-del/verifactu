<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

final class RedsysNotificationRepository
{
    public function findByDsOrder(\PDO $db, string $dsOrder, bool $forUpdate = false): ?array
    {
        // Preserve exact bank-order bytes even with a case-insensitive collation.
        $sql = 'SELECT * FROM redsys_notifications WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ?';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        try {
            $stmt = $db->prepare($sql);
            if ($stmt === false || $stmt->execute([$dsOrder, $dsOrder]) !== true) {
                throw SifException::unavailable('Redsys notification lookup unavailable');
            }
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            if ($row === false) {
                if (!in_array($stmt->errorCode(), ['00000', '02000'], true)) {
                    throw SifException::unavailable('Redsys notification lookup unavailable');
                }
                return null;
            }
            if (!is_array($row)) {
                throw SifException::unavailable('Redsys notification lookup unavailable');
            }
            return $row;
        } catch (\PDOException $exception) {
            throw SifException::unavailable('Redsys notification lookup unavailable');
        }
    }

    public function recordReceived(
        \PDO $db,
        string $dsOrder,
        ?int $idpag,
        mixed $amount,
        string $responseCode,
        bool $signatureValid,
        ?array $rawPayload = null,
        string $status = 'RECEIVED'
    ): array {
        $candidate = $this->candidate(
            $dsOrder,
            $idpag,
            $amount,
            $responseCode,
            $signatureValid,
            $rawPayload,
            $status
        );

        try {
            $stmt = $db->prepare(
                'INSERT INTO redsys_notifications (
                    DS_ORDER, IDPAG, IMPORT, CURRENCY_CODE, TERMINAL, RESPONSE_CODE,
                    STATUS, RAW_PAYLOAD_JSON, SIGNATURE_VALID, SIGNATURE_VERSION, PAYLOAD_HASH
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            if ($stmt === false || $stmt->execute([
                $candidate['ds_order'],
                $candidate['idpag'],
                $candidate['amount'],
                $candidate['currency_code'],
                $candidate['terminal'],
                $candidate['response_code'],
                $candidate['status'],
                $this->encodeRawPayload($rawPayload),
                $candidate['signature_valid'],
                $candidate['signature_version'],
                $candidate['payload_hash'],
            ]) !== true) {
                throw SifException::unavailable('Redsys notification insert unavailable');
            }
            $rawId = $db->lastInsertId();
            $normalizedId = is_string($rawId) ? ltrim($rawId, '0') : '';
            $max = (string) PHP_INT_MAX;
            if ($normalizedId === '' || !ctype_digit($normalizedId)
                || strlen($normalizedId) > strlen($max)
                || (strlen($normalizedId) === strlen($max) && strcmp($normalizedId, $max) > 0)) {
                throw SifException::unavailable('Redsys notification ID unavailable');
            }

            return [
                'duplicate' => false,
                'notification_id' => (int) $normalizedId,
                'ds_order' => $dsOrder,
                'status' => $status,
            ];
        } catch (\PDOException $exception) {
            if ((string) ($exception->errorInfo[0] ?? '') === '23000'
                && (int) ($exception->errorInfo[1] ?? 0) === 1062) {
                // Lock the committed winner rather than trusting a repeatable-read snapshot.
                $existing = $this->findByDsOrder($db, $dsOrder, true);
                if ($existing === null) {
                    throw SifException::unavailable('Redsys notification duplicate needs reconciliation');
                }
                if (!$this->sameNotification($existing, $candidate)) {
                    throw SifException::conflict('Contradictory Redsys callback for existing DS_ORDER');
                }

                return [
                    'duplicate' => true,
                    'notification_id' => (int) $existing['ID'],
                    'ds_order' => $dsOrder,
                    'status' => 'DUPLICATE',
                ];
            }

            throw SifException::unavailable('Redsys notification insert unavailable');
        }
    }

    private function candidate(
        string $dsOrder,
        ?int $idpag,
        mixed $amount,
        string $responseCode,
        bool $signatureValid,
        ?array $rawPayload,
        string $status
    ): array {
        return [
            'ds_order' => $dsOrder,
            'idpag' => $idpag,
            'amount' => $this->amount($amount),
            'currency_code' => $rawPayload['currency_code'] ?? null,
            'terminal' => $rawPayload['terminal'] ?? null,
            'response_code' => $responseCode,
            'status' => $status,
            'signature_valid' => $signatureValid ? 1 : 0,
            'signature_version' => $rawPayload['signature_version'] ?? null,
            'payload_hash' => $rawPayload['payload_hash'] ?? null,
        ];
    }

    private function amount(mixed $value): string
    {
        $raw = trim(str_replace(',', '.', (string) $value));
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw)) {
            throw SifException::validation('Invalid Redsys notification amount');
        }

        [$euros, $decimals] = array_pad(explode('.', $raw, 2), 2, '');
        $cents = (int) $euros * 100 + (int) str_pad($decimals, 2, '0');

        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function sameNotification(array $existing, array $candidate): bool
    {
        $storedPayer = ($existing['IDPAG'] ?? null) === null
            || ($existing['IDPAG'] ?? null) === '' ? null : (int) $existing['IDPAG'];
        return $storedPayer === $candidate['idpag']
            && is_numeric($existing['SIGNATURE_VALID'] ?? null)
            && (int) $existing['SIGNATURE_VALID'] === $candidate['signature_valid']
            && $this->amount($existing['IMPORT']) === $candidate['amount']
            && (string) $existing['RESPONSE_CODE'] === $candidate['response_code']
            && (string) $existing['CURRENCY_CODE'] === (string) $candidate['currency_code']
            && (string) $existing['TERMINAL'] === (string) $candidate['terminal']
            && (string) $existing['SIGNATURE_VERSION'] === (string) $candidate['signature_version']
            && hash_equals((string) $existing['PAYLOAD_HASH'], (string) $candidate['payload_hash']);
    }

    private function encodeRawPayload(?array $payload): ?string
    {
        if ($payload === null) {
            return null;
        }

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);

        if ($json === false) {
            throw new \RuntimeException('Could not encode Redsys raw payload.');
        }

        return $json;
    }
}
