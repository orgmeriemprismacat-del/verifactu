<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Aeat\FiscalMapper;
use Prisma\Sif\Exception\SifException;

/**
 * Safe administrative commands for fiscal-register correction.
 *
 * The operator never edits AEAT XML/fields. For a subsanation the complete
 * corrected fields are rebuilt from the immutable persisted invoice snapshot.
 */
final class AeatFiscalCorrectionService
{
    public function __construct(
        private \PDO $db,
        private FiscalRecordService $records,
        private ?FiscalMapper $mapper = null
    ) {
        $this->mapper ??= new FiscalMapper();
    }

    public function subsanateFromPersistedInvoice(string $uuidFactura, array $input): array
    {
        $uuidFactura = $this->uuid($uuidFactura);
        $reason = $this->required($input, 'reason');
        $kind = strtoupper($this->required($input, 'subsanation_kind'));

        if (!in_array(
            $kind,
            ['SUBSANACION', 'RECHAZO_PREVIO', 'SIN_REGISTRO_PREVIO', 'SUBSANACION_RECHAZADA'],
            true
        )) {
            throw SifException::validation('Invalid subsanation kind');
        }

        $mapped = $this->mapImmutableFiscalSnapshot($uuidFactura);

        return $this->records->createSubsanationByUuid($uuidFactura, [
            'reason' => $reason,
            'detail' => $this->optional($input, 'detail'),
            'reference' => $this->reference($input, 'SUBSANACION'),
            'created_by' => $this->optional($input, 'created_by'),
            'subsanation_kind' => $kind,
            'correction_summary' => $this->optional($input, 'correction_summary'),
            'corrected_fields' => $mapped['aeat_fields'],
        ]);
    }

    public function cancelRecord(string $uuidFactura, array $input): array
    {
        $uuidFactura = $this->uuid($uuidFactura);
        $reason = $this->required($input, 'reason');
        $mode = strtoupper(trim((string) ($input['cancellation_mode'] ?? 'NORMAL')));

        if (!in_array($mode, ['NORMAL', 'RECHAZO_PREVIO', 'SIN_REGISTRO_PREVIO'], true)) {
            throw SifException::validation('Invalid cancellation mode');
        }

        return $this->records->createCancellationByUuid($uuidFactura, [
            'reason' => $reason,
            'detail' => $this->optional($input, 'detail'),
            'reference' => $this->reference($input, 'ANULACIO'),
            'created_by' => $this->optional($input, 'created_by'),
            'cancellation_mode' => $mode,
        ]);
    }

    private function mapImmutableFiscalSnapshot(string $uuidFactura): array
    {
        $stmt = $this->db->prepare(
            "SELECT PAYLOAD_JSON
             FROM factura_registres
             WHERE UUID_FACTURA = ?
               AND TIPUS_REGISTRE = 'ALTA'
             ORDER BY FISCAL_ORDER ASC
             LIMIT 1"
        );
        $stmt->execute([$uuidFactura]);
        $json = $stmt->fetchColumn();
        if (!is_string($json) || trim($json) === '') {
            throw SifException::conflict(
                'Invoice has no immutable ALTA payload for fiscal correction'
            );
        }

        try {
            $payload = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('Stored ALTA payload is not valid JSON');
        }
        if (!is_array($payload)) {
            throw SifException::conflict('Stored ALTA payload is invalid');
        }

        $snapshot = $payload['fiscal_snapshot'] ?? null;
        $storedHash = strtolower(trim((string) (
            $payload['fiscal_snapshot_sha256'] ?? ''
        )));
        if (!is_array($snapshot) || preg_match('/^[0-9a-f]{64}$/D', $storedHash) !== 1) {
            throw SifException::conflict(
                'Invoice has no verifiable immutable fiscal snapshot'
            );
        }

        $actualHash = (new PayloadIdempotencyValidator())->calculateHash($snapshot);
        if (!hash_equals($storedHash, $actualHash)) {
            throw SifException::conflict(
                'Immutable fiscal snapshot hash mismatch'
            );
        }

        return $this->mapper->map($snapshot);
    }

    private function reference(array $input, string $prefix): string
    {
        $reference = $this->optional($input, 'reference');
        if ($reference !== null) {
            return $reference;
        }

        $requestId = $this->optional($input, 'request_id');
        if ($requestId === null) {
            throw SifException::validation('Fiscal correction requires a stable reference/request id');
        }

        return $prefix . '|REQ:' . $requestId;
    }

    private function uuid(string $value): string
    {
        $value = strtolower(trim($value));
        if (preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D',
            $value
        ) !== 1) {
            throw SifException::validation('Invalid invoice UUID');
        }

        return $value;
    }

    private function required(array $input, string $key): string
    {
        $value = $this->optional($input, $key);
        if ($value === null) {
            throw SifException::validation('Missing ' . $key);
        }

        return $value;
    }

    private function optional(array $input, string $key): ?string
    {
        if (!array_key_exists($key, $input) || $input[$key] === null) {
            return null;
        }
        $value = trim((string) $input[$key]);

        return $value === '' ? null : $value;
    }
}
