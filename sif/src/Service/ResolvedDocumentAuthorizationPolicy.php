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

        if (array_key_exists('invoices', $scope)) {
            // An explicit per-invoice scope must not be silently discarded
            // in favor of global FULL when its shape is corrupt. UUIDs are
            // case-insensitive identities, but scope map keys are exact.
            // A differently-cased alias (even alongside an exact key) is
            // ambiguous and therefore denies access rather than bypassing
            // a possible MINIMAL restriction.
            if (!is_array($scope['invoices'])) {
                return false;
            }
            foreach ($scope['invoices'] as $scopedUuid => $_projection) {
                if (is_string($scopedUuid)
                    && $scopedUuid !== $uuid
                    && strcasecmp($scopedUuid, $uuid) === 0) {
                    return false;
                }
            }
            if (array_key_exists($uuid, $scope['invoices'])) {
                // Accept only actual scope projections from the trusted resolver.
                // Coercible objects must not manufacture a FULL permission or
                // throw from __toString; arrays must not raise PHP warnings.
                $projection = $scope['invoices'][$uuid];
                return is_string($projection) && strtoupper($projection) === 'FULL';
            }
        }

        if (($scope['all'] ?? false) === true) {
            $projection = $scope['projection'] ?? null;
            return is_string($projection) && strtoupper($projection) === 'FULL';
        }

        return false;
    }
}
