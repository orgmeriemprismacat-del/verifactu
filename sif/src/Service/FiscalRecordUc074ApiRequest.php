<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Strict signed-API contract. No native AEAT payload is accepted from callers.
 * Subsanation requires a separate server-owned corrected-fields resolver;
 * until that source exists the HTTP boundary must fail closed.
 */
final class FiscalRecordUc074ApiRequest
{
    public function parse(array $payload): array
    {
        $allowed = [
            'action', 'uuid_factura', 'record_type', 'input',
            'approval_evidence', 'approval_request_id', 'classification_event_uuid',
        ];
        $unknown = array_diff(array_keys($payload), $allowed);
        if ($unknown !== []) {
            throw SifException::validation('Unsupported UC-074 record field: ' . (string) reset($unknown));
        }

        $action = $payload['action'] ?? null;
        if (!is_string($action) || !in_array($action, ['approve_record', 'execute_record'], true)) {
            throw SifException::validation('Unknown UC-074 fiscal record action');
        }
        $recordType = $payload['record_type'] ?? null;
        if (!is_string($recordType) || !in_array($recordType, ['ANULACIO', 'SUBSANACIO'], true)) {
            throw SifException::validation('Unsupported UC-074 fiscal record type');
        }
        $uuid = $payload['uuid_factura'] ?? null;
        if (!is_string($uuid) || preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
            strtolower($uuid)
        ) !== 1) {
            throw SifException::validation('Invalid UC-074 invoice UUID');
        }
        $input = $payload['input'] ?? null;
        if (!is_array($input) || array_is_list($input)) {
            throw SifException::validation('UC-074 fiscal record input must be an object');
        }

        // Do not create a second generic AEAT writer through the new HTTP API.
        // Existing in-process subsanation service remains available to its owner.
        if ($recordType === 'SUBSANACIO') {
            throw SifException::unavailable('UC-074 subsanation requires server-owned corrected fields');
        }
        $inputAllowed = ['reason', 'detail', 'reference', 'cancellation_mode'];
        $extra = array_diff(array_keys($input), $inputAllowed);
        if ($extra !== []) {
            throw SifException::validation('UC-074 record input has unsupported fields');
        }
        $reason = $input['reason'] ?? null;
        if (!is_string($reason) || preg_match('/^[A-Z0-9_.:-]{1,80}$/D', $reason) !== 1) {
            throw SifException::validation('Invalid UC-074 fiscal record reason');
        }
        foreach (['detail' => 2000, 'reference' => 120] as $key => $limit) {
            if (array_key_exists($key, $input)
                && (!is_string($input[$key]) || trim($input[$key]) === ''
                    || strlen($input[$key]) > $limit)
            ) {
                throw SifException::validation('Invalid UC-074 fiscal record ' . $key);
            }
        }
        if (array_key_exists('cancellation_mode', $input)
            && !in_array($input['cancellation_mode'], ['NORMAL', 'RECHAZO_PREVIO', 'SIN_REGISTRO_PREVIO'], true)
        ) {
            throw SifException::validation('Invalid UC-074 cancellation mode');
        }
        $input['cancellation_mode'] ??= 'NORMAL';

        if ($action === 'approve_record') {
            if (array_key_exists('classification_event_uuid', $payload)
                || !is_array($payload['approval_evidence'] ?? null)
                || array_is_list($payload['approval_evidence'])
                || !is_string($payload['approval_request_id'] ?? null)
                || preg_match('/^[A-Za-z0-9._:-]{1,120}$/D', $payload['approval_request_id']) !== 1
            ) {
                throw SifException::validation('UC-074 approval requires evidence and functional request ID');
            }
        } else {
            if (array_key_exists('approval_request_id', $payload)
                || array_key_exists('approval_evidence', $payload)
                || !is_string($payload['classification_event_uuid'] ?? null)
                || preg_match(
                    '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
                    strtolower($payload['classification_event_uuid'])
                ) !== 1
            ) {
                throw SifException::validation('UC-074 record execution requires a classification event UUID');
            }
        }

        return [
            'action' => $action,
            'uuid_factura' => strtolower($uuid),
            'record_type' => $recordType,
            'input' => $input,
            'approval_evidence' => $payload['approval_evidence'] ?? null,
            'approval_request_id' => $payload['approval_request_id'] ?? null,
            'classification_event_uuid' => isset($payload['classification_event_uuid'])
                ? strtolower($payload['classification_event_uuid']) : null,
        ];
    }
}
