<?php

declare(strict_types=1);

namespace Prisma\Sif\Aeat;

use Prisma\Sif\Service\MultiConceptInvoiceDecisionService;
use Prisma\Sif\Exception\SifException;

/**
 * Freezes the mapped AEAT registration while the global fiscal chain is locked.
 *
 * Native AEAT fields are generated only by FiscalMapper from the immutable
 * fiscal snapshot. Commercial callers cannot inject or override aeat_fields.
 */
final class RegistrationSnapshot
{
    public function __construct(private ?FiscalMapper $mapper = null)
    {
        $this->mapper ??= new FiscalMapper();
    }

    public function previous(\PDO $db, array $chain): ?array
    {
        if ((int) $chain['LAST_FISCAL_ORDER'] === 0) {
            return null;
        }

        $stmt = $db->prepare('SELECT PAYLOAD_JSON FROM factura_registres WHERE FISCAL_ORDER = ?');
        $stmt->execute([$chain['LAST_FISCAL_ORDER']]);
        $raw = $stmt->fetchColumn();
        // A nonzero chain counter must have an immutable predecessor. A
        // deleted/missing row is not an empty first-chain record and must
        // never be silently replaced by the latest surviving registration.
        if ($raw === false) {
            throw SifException::conflict('Fiscal chain predecessor missing; reconciliation required.');
        }
        try {
            $payload = json_decode((string) $raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            throw SifException::conflict('Fiscal chain predecessor JSON invalid; reconciliation required.');
        }
        $previous = $payload['aeat'] ?? null;

        if (!is_array($previous)) {
            throw new \RuntimeException(
                'Cannot append an official AEAT record to a legacy/prototype chain without immutable AEAT snapshots. '
                . 'Use a clean test chain or perform an explicit migration/reconciliation.'
            );
        }

        return $previous;
    }

    public function invoice(
        \PDO $db,
        array $chain,
        array $fiscalSnapshot,
        \DateTimeImmutable $generatedAt
    ): array {
        // A caller with an already constructed fiscal snapshot must not
        // skip the postal/document guard simply because no new freeze is
        // requested. The SAME check protects normal issue and this last AEAT
        // edge, before even reading the fiscal chain from PDO.
        $invoice = $fiscalSnapshot['invoice'] ?? null;
        FiscalSnapshotFactory::assertCompleteRecipientBeforeRegistration(
            is_array($invoice) ? $invoice : []
        );
        MultiConceptInvoiceDecisionService::assertSingleDocument($invoice);
        if (array_key_exists('issuer', $fiscalSnapshot)) {
            $withIssuer = $invoice;
            $withIssuer['issuer'] = $fiscalSnapshot['issuer'];
            MultiConceptInvoiceDecisionService::assertSingleDocument($withIssuer);
        }
        $previous = $this->previous($db, $chain);
        $mapped = $this->mapper->map($fiscalSnapshot);

        return (new RecordFactory())->freeze(
            'RegistroAlta',
            $mapped['aeat_header'],
            $mapped['aeat_fields'],
            $previous,
            $generatedAt
        );
    }
}
