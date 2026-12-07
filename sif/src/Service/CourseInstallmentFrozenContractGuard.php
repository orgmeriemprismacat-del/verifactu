<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-023: reconcile WEB A_PAGAR against an authoritative frozen SIF course
 * source before publishing money back to WEB. A prior full, valid F1 is the
 * only legacy exception to missing commercial-operation staging.
 *
 * Caller reads the COMPLETE commercial source range in the SAME SIF snapshot
 * used for family invoices, payments and funds; never trusts a browser price.
 */
final class CourseInstallmentFrozenContractGuard
{
    public function assertMatches(
        int $inscriptionId,
        int $idpag,
        string $webContract,
        array $operations,
        array $invoices
    ): array {
        if ($inscriptionId <= 0 || $idpag <= 0 || count($operations) > 200
            || $invoices === [] || count($invoices) > 50) {
            throw SifException::conflict('UC023 frozen commercial source scope is not bounded');
        }
        $contract = self::money($webContract);
        if ($contract === '0.00') {
            throw SifException::conflict('UC023 commercial obligation must be positive');
        }
        if ($operations === []) {
            // Existing invoices issued for the entire enrollment may predate
            // commercial_operation staging. Do not require a new F1 or fabricate
            // a commercial source. Partial families without staging fail closed.
            if (count($invoices) !== 1
                || self::money($invoices[0]['total'] ?? null) !== $contract
                || ($invoices[0]['estat_factura'] ?? null) !== 'ISSUED'
                || ($invoices[0]['tipus_serie'] ?? null) !== 'A'
                || ($invoices[0]['tipus_factura'] ?? null) !== 'F1'
                || ($invoices[0]['has_rectification'] ?? null) !== false) {
                throw SifException::conflict('UC023 partial invoice family lacks frozen SIF commercial contract');
            }
            return ['contract_total' => $contract, 'scope' => 'LEGACY_FULL_ISSUED_INVOICE'];
        }

        $scope = new CourseCommercialReceiptScope();
        $seen = [];
        foreach ($operations as $operation) {
            if (!is_array($operation)) {
                throw SifException::conflict('UC023 commercial source contains invalid row');
            }
            $uuid = strtolower(trim((string) ($operation['UUID_OPERATION'] ?? '')));
            if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $uuid) !== 1
                || isset($seen[$uuid])) {
                throw SifException::conflict('UC023 commercial event identity is missing or duplicated');
            }
            $seen[$uuid] = true;
            $sourceType = (string) ($operation['SOURCE_TYPE'] ?? '');
            $sourceId = (string) ($operation['SOURCE_ID'] ?? '');
            if ($sourceType === 'CURS') {
                if ($sourceId !== (string) $inscriptionId) {
                    throw SifException::conflict('UC023 frozen course operation belongs to another enrollment');
                }
            } elseif ($sourceType === 'CURS_PAYMENT') {
                if (preg_match('/^ID_INSC:([1-9][0-9]*)\|IDPAG:([1-9][0-9]*)\|PAID_BEFORE:[0-9]+$/D', $sourceId, $matches) !== 1
                    || $matches[1] !== (string) $inscriptionId || $matches[2] !== (string) $idpag) {
                    throw SifException::conflict('UC023 installment source belongs to another commercial IDPAG');
                }
            } else {
                throw SifException::conflict('UC023 commercial source is not an ordinary course receipt');
            }

            $receipt = $operation['NET_AMOUNT'] ?? null;
            if (!is_string($receipt)) {
                throw SifException::conflict('UC023 commercial event lacks a frozen exact receipt amount');
            }
            $verified = $scope->resolve($operation, $inscriptionId, $idpag, $receipt);
            if ($verified['contract_total'] !== $contract) {
                throw SifException::conflict('UC023 WEB contract differs from the frozen SIF commercial obligation');
            }
        }
        return ['contract_total' => $contract, 'scope' => 'FROZEN_SIF_OPERATION'];
    }

    private static function money(mixed $raw): string
    {
        if (!is_string($raw)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $raw) !== 1) {
            throw SifException::conflict('UC023 requires exact WEB commercial EUR amount');
        }
        [$euros, $cents] = array_pad(explode('.', $raw, 2), 2, '');
        return $euros . '.' . str_pad($cents, 2, '0', STR_PAD_RIGHT);
    }
}
