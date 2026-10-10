<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Validate the signed UC-004 HTTP contract before loading legacy data. */
final class InvoiceBeforePaymentHttpInputValidator
{
    public static function normalize(array $payload): array
    {
        $version = $payload['contract_version'] ?? null;
        if (!is_string($version) || trim($version) !== 'UC004-V1') {
            throw SifException::validation('Unsupported invoice-before-payment contract version');
        }

        $ids = $payload['inscription_ids'] ?? null;
        if (!is_array($ids) || $ids === []) {
            throw SifException::validation('Invoice before payment requires inscription_ids');
        }

        $rawEntityId = $payload['entity_id'] ?? null;
        if (!(is_int($rawEntityId)
            || (is_string($rawEntityId) && preg_match('/^[1-9][0-9]*$/D', $rawEntityId) === 1))) {
            throw SifException::validation('Invalid invoice before payment entity_id');
        }
        $entityId = filter_var($rawEntityId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($entityId === false) {
            throw SifException::validation('Invalid invoice before payment entity_id');
        }

        $context = [];
        if (array_key_exists('observations', $payload)) {
            if (!is_string($payload['observations'])) {
                throw SifException::validation('Invalid invoice before payment observations');
            }
            $observations = trim($payload['observations']);
            if (mb_strlen($observations, 'UTF-8') > 500) {
                throw SifException::validation('Invoice before payment observations are too long');
            }
            if ($observations !== '') {
                $context['observations'] = $observations;
            }
        }

        $rawAction = $payload['action'] ?? null;
        $action = is_string($rawAction) ? strtolower(trim($rawAction)) : '';
        if (!in_array($action, ['preview', 'confirm'], true)) {
            throw SifException::validation('Unknown invoice-before-payment action');
        }

        $fingerprint = null;
        if ($action === 'confirm') {
            $rawFingerprint = $payload['expected_fingerprint'] ?? null;
            if (!is_string($rawFingerprint)
                || preg_match('/^[a-fA-F0-9]{64}$/D', trim($rawFingerprint)) !== 1) {
                throw SifException::validation('Invalid invoice-before-payment expected fingerprint');
            }
            $fingerprint = strtolower(trim($rawFingerprint));
        }

        return [
            'contract_version' => 'UC004-V1',
            'inscription_ids' => $ids,
            'entity_id' => $entityId,
            'context' => $context,
            'action' => $action,
            'expected_fingerprint' => $fingerprint,
        ];
    }
}
