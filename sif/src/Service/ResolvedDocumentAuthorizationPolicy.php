<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\DocumentAuthorizationPolicyInterface;

final class ResolvedDocumentAuthorizationPolicy implements DocumentAuthorizationPolicyInterface
{
    public function canDownload(array $actor, array $invoice, array $relations, array $document): bool
    {
        // UC-078 owns recipient format authorization; UC-080 owns audit
        // durability and HMAC replay. Only an immutable PDF with its embedded
        // fiscal QR is approved for recipient download (DEC-UC078-FORMATS).
        $type = $document['TIPUS'] ?? null;
        if (!is_string($type) || strtoupper($type) !== 'PDF') {
            return false;
        }

        // A FULL invoice scope cannot authorize a different fiscal document.
        $invoiceUuid = $invoice['UUID_FACTURA'] ?? null;
        $documentUuid = $document['UUID_FACTURA'] ?? null;
        if (!is_string($invoiceUuid) || $invoiceUuid === ''
            || !is_string($documentUuid) || $documentUuid === ''
            || strtolower($invoiceUuid) !== strtolower($documentUuid)) {
            return false;
        }

        $scope = $actor['invoice_scope'] ?? null;
        if (!is_array($scope)) {
            return false;
        }

        $uuid = (string) ($invoice['UUID_FACTURA'] ?? '');
        if ($uuid === '') {
            return false;
        }

        if (isset($scope['invoices']) && is_array($scope['invoices'])
            && array_key_exists($uuid, $scope['invoices'])) {
            return strtoupper((string) $scope['invoices'][$uuid]) === 'FULL';
        }

        if (($scope['all'] ?? false) === true) {
            return strtoupper((string) ($scope['projection'] ?? '')) === 'FULL';
        }

        return false;
    }
}
