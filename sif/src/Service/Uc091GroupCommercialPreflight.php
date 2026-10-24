<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use DomainException;
use PDO;
use Prisma\Sif\Repository\Uc091FrozenGroupQuoteReader;

/**
 * Only sanctioned pre-staging entrypoint for a GRUP tariff-protected snapshot.
 * NEVER accept quote JSON from POST. The caller owns both transactions and
 * MUST supply an already locked, reconciled SIF paid-before total.
 */
final class Uc091GroupCommercialPreflight
{
    public static function prepare(
        PDO $authorizedWebDb,
        array $authoritativeLegacySnapshot,
        int $idpag,
        string $requestedAmount,
        string $sifLockedPaidBefore
    ): array {
        if ($idpag < 1 || !$authorizedWebDb->inTransaction()) {
            throw new DomainException('UC091 authorized WEB read transaction required');
        }
        $paidCents = self::cents($sifLockedPaidBefore);
        $requestedCents = self::cents($requestedAmount);
        if ($requestedCents < 1 || $paidCents < 0) {
            throw new DomainException('UC091 invalid SIF-locked payment state');
        }
        $eventSource = 'IDPAG:' . $idpag . '|PAID_BEFORE:' . $paidCents;
        $verifiedRead = (new Uc091FrozenGroupQuoteReader())->read(
            $authorizedWebDb, $idpag, $requestedAmount,
            $sifLockedPaidBefore, $eventSource
        );
        return Uc091FrozenGroupSnapshotEnricher::enrich(
            $authoritativeLegacySnapshot, $verifiedRead, $idpag,
            $requestedAmount, $sifLockedPaidBefore, $eventSource
        );
    }

    /**
     * One explicit fail-closed seam for the UC-016 owner: prepare the trusted
     * WEB commercial snapshot, call the existing fiscal builder, and reject
     * any invoice-line drift BEFORE commercial staging or a bank intent.
     *
     * The supplied builder is the already owned LegacyGroupInvoicePayloadBuilder;
     * this wrapper never creates a competing fiscal writer or DS_ORDER.
     * The caller still owns SIF-locked paid-before coverage and both PDO
     * transaction lifetimes. No cross-database atomicity is claimed here.
     *
     * @return array{snapshot:array,invoice_payload:array}
     */
    public static function prepareAndBuild(
        PDO $authorizedWebDb,
        array $authoritativeLegacySnapshot,
        int $idpag,
        string $requestedAmount,
        string $sifLockedPaidBefore,
        callable $buildInvoicePayload
    ): array {
        $verified = self::prepare(
            $authorizedWebDb, $authoritativeLegacySnapshot, $idpag,
            $requestedAmount, $sifLockedPaidBefore
        );
        $payload = $buildInvoicePayload($verified);
        if (!is_array($payload)) {
            throw new DomainException('UC091 invoice builder did not return a fiscal payload');
        }
        Uc091GroupInvoicePayloadVerifier::assertMatches($verified, $payload);
        return ['snapshot' => $verified, 'invoice_payload' => $payload];
    }

    private static function cents(string $value): int
    {
        if (preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $value) !== 1) {
            throw new DomainException('UC091 noncanonical payment amount');
        }
        [$whole, $fraction] = explode('.', $value, 2);
        return (int) $whole * 100 + (int) $fraction;
    }
}
