<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\DocumentAuthorizationPolicyInterface;

final class ResolvedDocumentAuthorizationPolicy implements DocumentAuthorizationPolicyInterface
{
    public function canDownload(array $actor, array $invoice, array $relations, array $document): bool
    {
        // DEC-UC078-FORMATS-2026-10-16-01: the recipient download channel
        // delivers only a PDF with its QR embedded. An AEAT XML record, QR PNG
        // or legacy/unknown document type must not inherit FULL invoice scope.
        $type = $document['TIPUS'] ?? null;
        if (!is_string($type) || strtoupper($type) !== 'PDF') {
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
