<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\SharedCommercialInvoiceCoverageRepository;

/**
 * Transactional, read-only shared receipt ROUTING preflight.
 * Does NOT create a CHARGE, invoice, ownership evidence, fund movement,
 * or allow the legacy PACK/GRUP worker to post a partial/mixed receipt.
 *
 * Caller MUST already have verified signed DS_ORDER, IDPAG, actual amount,
 * fiscal timing and receipt intent against a trusted Redsys notification.
 */
final class SharedReceiptSifRoutePreflight
{
    private SharedCommercialInvoiceCoverageRepository $coverage;
    private SharedReceiptCommercialParticipantPolicy $participants;
    private SharedReceiptDistributionCoordinator $coordinator;

    public function __construct(
        ?SharedCommercialInvoiceCoverageRepository $coverage = null,
        ?SharedReceiptCommercialParticipantPolicy $participants = null,
        ?SharedReceiptDistributionCoordinator $coordinator = null
    ) {
        $this->coverage = $coverage ?? new SharedCommercialInvoiceCoverageRepository();
        $this->participants = $participants ?? new SharedReceiptCommercialParticipantPolicy();
        $this->coordinator = $coordinator ?? new SharedReceiptDistributionCoordinator();
    }

    /** @return array<string,mixed> Exact fiscal route from locked SIF evidence. */
    public function routeLocked(
        \PDO $db,
        string $uuidOperation,
        int $idpag,
        string $dsOrder,
        string $receiptAmount,
        string $fiscalTiming = 'ON_RECEIPT'
    ): array {
        if (!$db->inTransaction()) {
            throw new \RuntimeException('Shared fiscal preflight requires SIF transaction');
        }
        if ($idpag <= 0 || trim($dsOrder) === '' || strlen($dsOrder) > 40
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $uuidOperation) !== 1) {
            throw SifException::validation('Invalid shared commercial payment identity');
        }

        // Own the entire commercial source and fiscal-link graph before any
        // decision about existing vs newly required invoice coverage.
        $fiscal = $this->coverage->lockCoverage($db, $uuidOperation);

        $stmt = $db->prepare(
            'SELECT SOURCE_TYPE, SOURCE_ID
             FROM commercial_operation WHERE UUID_OPERATION = ? FOR UPDATE'
        );
        $stmt->execute([$uuidOperation]);
        $operation = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($operation)
            || !in_array((string) ($operation['SOURCE_TYPE'] ?? ''), ['PACK_PAYMENT', 'GRUP_INVOICE'], true)
            || ((string) $operation['SOURCE_TYPE'] === 'PACK_PAYMENT' ? 'PACK' : 'GRUP')
                !== $fiscal['source_type']) {
            throw SifException::conflict('Shared SIF commercial source changed under lock');
        }

        $payers = $db->prepare(
            "SELECT PARTY_KEY, PARTY_ROLE, NIF_CIF
             FROM commercial_operation_party
             WHERE UUID_OPERATION = ? AND PARTY_ROLE = 'PAYER'
             ORDER BY PARTY_KEY FOR UPDATE"
        );
        $payers->execute([$uuidOperation]);
        $billing = $payers->fetchAll(\PDO::FETCH_ASSOC);
        if (count($billing) !== 1) {
            throw SifException::conflict('Shared commercial operation lacks one fiscal billing party');
        }

        $lines = $db->prepare(
            'SELECT l.UUID_LINE, l.LINE_TYPE, l.NET_AMOUNT, l.SNAPSHOT_JSON,
                    l.PARTICIPANT_PARTY_KEY, p.PARTY_KEY, p.PARTY_ROLE
             FROM commercial_operation_line l
             JOIN commercial_operation_party p
               ON p.UUID_OPERATION = l.UUID_OPERATION
              AND p.PARTY_KEY = l.PARTICIPANT_PARTY_KEY
             WHERE l.UUID_OPERATION = ?
             ORDER BY l.ORDRE FOR UPDATE'
        );
        $lines->execute([$uuidOperation]);
        $commercialLines = $lines->fetchAll(\PDO::FETCH_ASSOC);
        $scope = $this->participants->resolve(
            $fiscal,
            (string) $operation['SOURCE_ID'],
            $billing[0],
            $commercialLines,
            $idpag
        );

        $route = $this->coordinator->route(
            (string) $fiscal['source_type'],
            $idpag,
            $dsOrder,
            (string) $fiscal['contract_total'],
            (string) $fiscal['paid_before'],
            $receiptAmount,
            $scope['participants'],
            $fiscal['issued_coverage'],
            $fiscalTiming
        );
        if (($route['fiscal_recipient_key'] ?? null) !== $scope['recipient_key']) {
            throw SifException::conflict('SIF fiscal route has changed recipient');
        }
        return $route;
    }
}
