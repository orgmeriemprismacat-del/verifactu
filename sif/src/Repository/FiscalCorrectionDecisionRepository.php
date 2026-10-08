<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

final class FiscalCorrectionDecisionRepository
{
    public function findEquivalentApproved(
        \PDO $db,
        string $uuidFactura,
        string $reasonCode,
        string $correctionFingerprint,
        string $policyVersion,
        string $invoiceType,
        string $rectificationMode
    ): ?array {
        $statement = $db->prepare(
            "SELECT UUID_EVENT, ACTION, RESULT, RESOURCE_TYPE, RESOURCE_ID,
                    REASON_CODE, CHANGESET_JSON, OCCURRED_AT, RECORDED_AT
             FROM sif_audit_event
             WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFIED'
               AND RESULT = 'SUCCEEDED'
               AND RESOURCE_TYPE = 'FACTURA'
               AND RESOURCE_ID = ?
               AND REASON_CODE = ?
               AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON, '$.correction_fingerprint')) = ?
               AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON, '$.classification.policy_version')) = ?
               AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON, '$.classification.invoice_type')) = ?
               AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON, '$.classification.rectification_mode')) = ?
             ORDER BY ID DESC
             LIMIT 1"
        );
        $statement->execute([
            trim($uuidFactura),
            strtoupper(trim($reasonCode)),
            strtolower(trim($correctionFingerprint)),
            trim($policyVersion),
            strtoupper(trim($invoiceType)),
            strtoupper(trim($rectificationMode)),
        ]);

        $row = $statement->fetch(\PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    public function findApprovedByUuid(\PDO $db, string $uuidEvent): ?array
    {
        $uuidEvent = trim($uuidEvent);
        if ($uuidEvent === '') {
            throw SifException::validation('Missing fiscal correction decision event UUID');
        }

        $statement = $db->prepare(
            'SELECT UUID_EVENT, ACTION, RESULT, RESOURCE_TYPE, RESOURCE_ID,
                    REASON_CODE, CHANGESET_JSON, OCCURRED_AT, RECORDED_AT
             FROM sif_audit_event
             WHERE UUID_EVENT = ?
             LIMIT 1'
        );
        $statement->execute([$uuidEvent]);

        $row = $statement->fetch(\PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }
}
