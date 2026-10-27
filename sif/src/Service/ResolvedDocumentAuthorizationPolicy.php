<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\DocumentAuthorizationPolicyInterface;

final class ResolvedDocumentAuthorizationPolicy implements DocumentAuthorizationPolicyInterface
{
    public function canDownload(array $actor, array $invoice, array $relations, array $document): bool
    {
        // This policy authorizes one document of the resolved fiscal invoice,
        // not merely any document handed to it with a FULL invoice scope.
        // Document format delivery is checked by InvoiceDocumentAccessService
        // (UC-080); do not duplicate that format guard or its audit reason here.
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
