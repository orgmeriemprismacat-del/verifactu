<?php

namespace Prisma\Sif\Service;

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
        private AeatInvoiceRecordMapper $mapper
    ) {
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

        $mapped = $this->mapper->mapPersisted($this->db, $uuidFactura);

        return $this->records->createSubsanationByUuid($uuidFactura, [
            'reason' => $reason,
            'detail' => $this->optional($input, 'detail'),
            'reference' => $this->reference($input, 'SUBSANACION'),
            'created_by' => $this->optional($input, 'created_by'),
            'subsanation_kind' => $kind,
            'correction_summary' => $this->optional($input, 'correction_summary'),
            'corrected_fields' => $mapped['fields'],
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
