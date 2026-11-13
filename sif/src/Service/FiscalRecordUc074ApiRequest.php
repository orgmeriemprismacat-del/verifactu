<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Strict signed-API contract. No native AEAT payload is accepted from callers.
 * Subsanation has a preview/confirmation and a server-owned frozen-invoice
 * source. Execution and recovery accept only the approved event identity.
 */
final class FiscalRecordUc074ApiRequest
{
    public function parse(array $payload): array
    {
        $allowed = [
            'action', 'uuid_factura', 'record_type', 'input',
            'approval_evidence', 'approval_request_id', 'classification_event_uuid', 'expected_proposal_fingerprint',
        ];
        $unknown = array_diff(array_keys($payload), $allowed);
        if ($unknown !== []) {
            throw SifException::validation('Unsupported UC-074 record field: ' . (string) reset($unknown));
        }

        $action = $payload['action'] ?? null;
        if (!is_string($action) || !in_array($action, ['preview_record', 'approve_record', 'execute_record', 'get_record'], true)) {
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
        if ($recordType === 'SUBSANACIO') {
            return $this->subsanation($payload, strtolower($uuid), $action);
        }
        if (!in_array($action, ['approve_record', 'execute_record', 'get_record'], true)
            || array_key_exists('expected_proposal_fingerprint', $payload)) {
            throw SifException::validation('Unsupported cancellation request');
        }
        if ($action === 'get_record' || ($action === 'execute_record' && !array_key_exists('input', $payload))) {
            if (array_diff(array_keys($payload), ['action', 'uuid_factura', 'record_type', 'classification_event_uuid']) !== []
                || !is_string($payload['classification_event_uuid'] ?? null)
                || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
                    strtolower($payload['classification_event_uuid'])) !== 1) {
                throw SifException::validation('Cancellation recovery requires its approval UUID only');
            }
            return ['action' => $action, 'uuid_factura' => strtolower($uuid), 'record_type' => 'ANULACIO',
                'classification_event_uuid' => strtolower($payload['classification_event_uuid'])];
        }
        $input = $payload['input'] ?? null;
        if (!is_array($input) || array_is_list($input)) {
            throw SifException::validation('UC-074 fiscal record input must be an object');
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

    private function subsanation(array $payload, string $uuid, string $action): array
    {
        $keys = ['action', 'uuid_factura', 'record_type'];
        if (in_array($action, ['execute_record', 'get_record'], true)) {
            $keys[] = 'classification_event_uuid';
            $event = $payload['classification_event_uuid'] ?? null;
            if (!is_string($event) || preg_match(
                '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', strtolower($event)) !== 1) {
                throw SifException::validation('Subsanation requires its approval UUID');
            }
            $result = ['action' => $action, 'uuid_factura' => $uuid,
                'record_type' => 'SUBSANACIO', 'classification_event_uuid' => strtolower($event)];
        } else {
            $keys[] = 'input';
            $input = $payload['input'] ?? null;
            if (!is_array($input) || array_is_list($input)
                || array_diff(array_keys($input), ['reason', 'subsanation_kind', 'reference', 'detail', 'correction_summary',
                    'recipient_identity_review', 'census_review_result', 'census_review_reference', 'census_review_date']) !== []) {
                throw SifException::validation('Subsanation input may contain business fields only');
            }
            if (!is_string($input['reason'] ?? null) || preg_match('/^[A-Z0-9_.:-]{1,80}$/D', $input['reason']) !== 1
                || !in_array($input['subsanation_kind'] ?? null,
                    ['SUBSANACION', 'RECHAZO_PREVIO', 'SIN_REGISTRO_PREVIO', 'SUBSANACION_RECHAZADA'], true)
                || !is_string($input['reference'] ?? null) || trim($input['reference']) === '' || strlen($input['reference']) > 120) {
                throw SifException::validation('Subsanation requires reason, mode and stable reference');
            }
            foreach (['detail', 'correction_summary'] as $key) {
                if (array_key_exists($key, $input)
                    && (!is_string($input[$key]) || trim($input[$key]) === '' || strlen($input[$key]) > 2000)) {
                    throw SifException::validation('Invalid subsanation explanation');
                }
            }
            foreach ($input as $value) {
                if (!is_string($value) || preg_match('//u', $value) !== 1 || str_contains($value, "\0")) {
                    throw SifException::validation('Invalid subsanation business text encoding');
                }
            }
            $reviewKeys = ['recipient_identity_review', 'census_review_result',
                'census_review_reference', 'census_review_date'];
            if ($input['reason'] === FiscalRecipientNonCensado07Correction::REASON) {
                FiscalRecipientNonCensado07Correction::assertReview($input);
                if ($input['subsanation_kind'] !== 'SIN_REGISTRO_PREVIO') {
                    throw SifException::validation('IDType 07 requires SIN_REGISTRO_PREVIO');
                }
            } else {
                foreach ($reviewKeys as $reviewKey) {
                    if (array_key_exists($reviewKey, $input)) {
                        throw SifException::validation('IDType 07 review fields require its explicit reason');
                    }
                }
            }

            $result = ['action' => $action, 'uuid_factura' => $uuid, 'record_type' => 'SUBSANACIO', 'input' => $input];
            if ($action === 'approve_record') {
                array_push($keys, 'approval_request_id', 'approval_evidence', 'expected_proposal_fingerprint');
                if (!is_string($payload['approval_request_id'] ?? null)
                    || preg_match('/^[A-Za-z0-9._:-]{1,120}$/D', $payload['approval_request_id']) !== 1
                    || !is_array($payload['approval_evidence'] ?? null) || array_is_list($payload['approval_evidence'])
                    || !is_string($payload['expected_proposal_fingerprint'] ?? null)
                    || preg_match('/^[a-f0-9]{64}$/D', $payload['expected_proposal_fingerprint']) !== 1) {
                    throw SifException::validation('Subsanation confirmation requires evidence, request ID and proposal fingerprint');
                }
                foreach (['approval_request_id', 'approval_evidence', 'expected_proposal_fingerprint'] as $key) {
                    $result[$key] = $payload[$key];
                }
                if (array_diff(array_keys($result['approval_evidence']), ['legal_basis', 'business_facts']) !== []) {
                    throw SifException::validation('Unexpected subsanation approval evidence');
                }
                foreach (['legal_basis' => 2000, 'business_facts' => 4000] as $key => $limit) {
                    $value = $result['approval_evidence'][$key] ?? null;
                    if (!is_string($value) || strlen(trim($value)) < 12 || strlen(trim($value)) > $limit) {
                        throw SifException::validation('Insufficient subsanation approval evidence');
                    }
                    $result['approval_evidence'][$key] = trim($value);
                }
            }
        }
        if (array_diff(array_keys($payload), $keys) !== []) {
            throw SifException::validation('Unexpected subsanation request fields');
        }
        return $result;
    }
}
