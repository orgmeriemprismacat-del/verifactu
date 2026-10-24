<?php
declare(strict_types=1);

namespace Prisma\Sif\Repository;

use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * UC-023 release boundary: read a SIF-owned, immutable, audited fiscal
 * approval UNDER THE EXISTING FIRST-F1 TRANSACTION LOCK.
 *
 * This is not a fiscal approval writer. No frontend checkbox, draft, entity
 * preview, or origin string can create the required SQL row or audit.
 */
final class Uc023FrozenFiscalApprovalRepository
{
    public function assertApprovedLocked(
        PDO $sif,
        array $scope,
        array $receipt,
        array $snapshot
    ): void {
        if (!$sif->inTransaction()) {
            throw SifException::conflict('UC023 fiscal approval must be checked in the issuing transaction');
        }
        if (($snapshot['origin'] ?? null) !== 'SIF_FROZEN_APPROVED'
            || ($snapshot['approval_source'] ?? null) !== 'SIF_VERIFIED_INTRANET_FISCAL'
            || !self::uuid($scope['uuid_operation'] ?? null)
            || ($scope['uuid_operation'] ?? null) !== ($snapshot['uuid_operation'] ?? null)
            || !is_int($scope['inscription_id'] ?? null)
            || !is_int($scope['idpag'] ?? null)
            || ($scope['inscription_id'] ?? 0) < 1
            || ($scope['idpag'] ?? 0) < 1
            || ($snapshot['inscription_id'] ?? null) !== $scope['inscription_id']
            || ($snapshot['idpag'] ?? null) !== $scope['idpag']
            || !is_string($receipt['amount'] ?? null)
            || !self::money($receipt['amount'])
            || ($snapshot['receipt_amount'] ?? null) !== $receipt['amount']
        ) {
            throw SifException::conflict('UC023 fiscal approval source/operation/receipt does not match');
        }
        self::validateFiscalPayload($snapshot);
        $operationUuid = strtolower($scope['uuid_operation']);
        $query = $sif->prepare(
            'SELECT UUID_OPERATION, ID_INSC, IDPAG, RECEIPT_AMOUNT, STATUS,
                    SNAPSHOT_JSON, SNAPSHOT_HASH, ACTOR_ID, ACTOR_ROLE,
                    APPROVAL_SOURCE, REQUEST_ID
               FROM uc023_fiscal_approval
              WHERE UUID_OPERATION = ? LIMIT 2 FOR UPDATE'
        );
        if (!$query || !$query->execute([$operationUuid])) {
            throw SifException::unavailable('UC023 fiscal confirmation ledger cannot be read');
        }
        $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) !== 1) {
            throw SifException::conflict('UC023 requires one durable approved recipient snapshot');
        }
        $row = $rows[0];
        $hash = self::digest($snapshot);
        $persistedJson = $row['SNAPSHOT_JSON'] ?? null;
        try {
            $persisted = is_string($persistedJson)
                ? json_decode($persistedJson, true, 32, JSON_THROW_ON_ERROR)
                : null;
        } catch (\JsonException) {
            throw SifException::conflict('UC023 durable fiscal recipient JSON is corrupt');
        }
        $actor = $row['ACTOR_ID'] ?? null;
        $role = $row['ACTOR_ROLE'] ?? null;
        $requestId = $row['REQUEST_ID'] ?? null;
        if (!is_array($persisted)
            || !hash_equals($hash, self::digest($persisted))
            || !is_string($row['SNAPSHOT_HASH'] ?? null)
            || !hash_equals($hash, $row['SNAPSHOT_HASH'])
            || ($row['UUID_OPERATION'] ?? null) !== $operationUuid
            || (string) ($row['ID_INSC'] ?? '') !== (string) $scope['inscription_id']
            || (string) ($row['IDPAG'] ?? '') !== (string) $scope['idpag']
            || (string) ($row['RECEIPT_AMOUNT'] ?? '') !== $receipt['amount']
            || ($row['STATUS'] ?? null) !== 'APPROVED'
            || ($row['APPROVAL_SOURCE'] ?? null) !== 'SIF_VERIFIED_INTRANET_FISCAL'
            || !self::safeActor($actor, 120)
            || !self::safeActor($role, 80)
            || !self::safeActor($requestId, 120)
            || ($snapshot['created_by'] ?? null) !== $actor
        ) {
            throw SifException::conflict('UC023 persisted fiscal approval differs from current candidate');
        }

        // A fiscal row without an audit by the same authenticated operator is
        // not an approval. Neither an arbitrary SIF audit nor a receipt-review
        // audit may be recycled to authorize an invoice.
        $audit = $sif->prepare(
            'SELECT ACTOR_ID, ACTOR_ROLE, REQUEST_ID
               FROM sif_audit_event
              WHERE RESOURCE_TYPE = ? AND RESOURCE_ID = ?
                AND ACTION = ? AND RESULT = ? AND AFTER_HASH = ?
              LIMIT 2 FOR UPDATE'
        );
        if (!$audit || !$audit->execute([
            'UC023_FISCAL_APPROVAL', $operationUuid,
            'CONFIRM_UC023_FISCAL_RECEIVER', 'SUCCEEDED', $hash
        ])) {
            throw SifException::unavailable('UC023 fiscal confirmation audit unavailable');
        }
        $audits = $audit->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($audits) || count($audits) !== 1
            || ($audits[0]['ACTOR_ID'] ?? null) !== $actor
            || ($audits[0]['ACTOR_ROLE'] ?? null) !== $role
            || ($audits[0]['REQUEST_ID'] ?? null) !== $requestId) {
            throw SifException::conflict('UC023 fiscal approval has no unique matching operator audit');
        }
    }

    public static function digest(array $snapshot): string
    {
        try {
            return hash('sha256', json_encode(self::canonical($snapshot),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
                    | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
        } catch (\JsonException) {
            throw SifException::validation('UC023 fiscal snapshot is not serializable');
        }
    }

    public static function validateFiscalPayload(array $fiscal): void
    {
        $bill = $fiscal['billing'] ?? null;
        $tax = $fiscal['tax'] ?? null;
        $product = $fiscal['product'] ?? null;
        if (!is_array($bill) || !is_array($tax) || !is_array($product)
            || ($tax['iva_regim'] ?? null) !== 'EXEMPT'
            || ($tax['exemption_reason'] ?? null) !== 'E1'
            || ($tax['iva_pct'] ?? null) !== '0.00'
            || ($tax['iva_import'] ?? null) !== '0.00'
            || ($tax['legal_basis'] ?? null) !== 'LIVA_20_UNO_9'
            || !is_string($product['concept'] ?? null)
            || trim($product['concept']) === ''
            || !is_string($product['detail'] ?? null)
            || !str_contains($product['detail'], '20.Uno.9')) {
            throw SifException::conflict('UC023 unsupported fiscal exemption or course snapshot');
        }
        foreach (['name','nif','address','city','cp','country'] as $key) {
            if (!self::safeActor($bill[$key] ?? null, $key === 'address' ? 200 : 160)) {
                throw SifException::conflict('UC023 approved fiscal recipient is incomplete: ' . $key);
            }
        }
        if ($bill['country'] === 'ES'
            && !self::safeActor($bill['province'] ?? null, 100)) {
            throw SifException::conflict('UC023 approved Spanish fiscal province is missing');
        }
        if (!self::safeActor($fiscal['created_by'] ?? null, 120)) {
            throw SifException::conflict('UC023 fiscal approval is missing the authenticated operator');
        }
    }

    private static function canonical(mixed $v): mixed
    {
        if (!is_array($v)) return $v;
        if (array_is_list($v)) return array_map(self::canonical(...), $v);
        ksort($v, SORT_STRING);
        foreach ($v as $key => $item) $v[$key] = self::canonical($item);
        return $v;
    }

    private static function uuid(mixed $v): bool
    {
        return is_string($v)
            && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $v) === 1;
    }

    private static function money(string $v): bool
    {
        return preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $v) === 1
            && preg_match('/^0(?:\.0{1,2})?$/D', $v) !== 1;
    }

    private static function safeActor(mixed $v, int $max): bool
    {
        return is_string($v) && $v !== '' && trim($v) === $v
            && strlen($v) <= $max
            && preg_match('/[\x00-\x1f\x7f]/', $v) !== 1;
    }
}
