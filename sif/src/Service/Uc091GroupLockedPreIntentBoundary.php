<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use DomainException;
use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * UC-091 bank-intent fence for UC-016 shared GRUP, explicitly DEV/TEST only.
 *
 * The caller has already staged the commercial operation INSIDE an uncommitted
 * SIF transaction and obtained the full SIF fiscal graph FOR UPDATE.
 * No DS_ORDER or external effect may happen before this method returns.
 * Failure MUST roll back the owning SIF transaction; no cross-DB atomicity.
 */
final class Uc091GroupLockedPreIntentBoundary
{
    public static function enabled(): bool
    {
        if ((string) (getenv('SIF_UC091_GROUP_LOCKED_PREFLIGHT_ENABLED') ?: '') !== '1') {
            return false;
        }
        $env = strtoupper(trim((string) (getenv('SIF_ENV') ?: '')));
        if (!in_array($env, ['DEV', 'DEVELOPMENT', 'TEST', 'TESTING', 'PREPRODUCTION'], true)
            || !(new SharedReceiptRuntimePolicy())->enabled()) {
            throw SifException::conflict('UC091 is restricted to DEV/TEST shared group checkout');
        }
        return true;
    }

    public static function verify(
        PDO $sifDb,
        PDO $authorizedWebDb,
        array $stagedSnapshot,
        array $stagedInvoice,
        array $lockedFiscal,
        int $idpag,
        string $requestedAmount,
        callable $buildInvoice
    ): array {
        if ($sifDb === $authorizedWebDb || !$sifDb->inTransaction()
            || !$authorizedWebDb->inTransaction() || $idpag < 1) {
            throw new DomainException('UC091 requires separate active SIF and WEB transactions');
        }
        // This connection is supplied by PAY, never the browser. It must be
        // the expected non-production WEB schema, not a SIF mirror/other DB.
        $schema = $authorizedWebDb->query('SELECT DATABASE()');
        if (!$schema) {
            throw new DomainException('UC091 authoritative WEB database unavailable');
        }
        try {
            $webName = $schema->fetchColumn();
            if ($schema->fetch(PDO::FETCH_NUM) !== false || $schema->errorCode() !== '00000') {
                throw new DomainException('UC091 WEB schema evidence is ambiguous or incomplete');
            }
        } finally {
            if (!$schema->closeCursor()) {
                throw new DomainException('UC091 WEB schema cursor could not be closed');
            }
        }
        if (!is_string($webName)
            || !SharedReceiptRuntimePolicy::matchesDatabase($webName, 'web')) {
            throw new DomainException('UC091 requires authorized WEB DEV/TEST database');
        }

        $lockedPaid = $lockedFiscal['paid_before'] ?? null;
        if (!is_string($lockedPaid)) {
            throw new DomainException('UC091 SIF locked paid-before amount is missing');
        }
        if (($lockedFiscal['contract_total'] ?? null) !== ($stagedSnapshot['uc091_commercial_total'] ?? null)) {
            // The original quote remains the fiscal staging source. Only
            // the bank obligation is reduced by the verified current graph.
            $history = Uc004MultilineCommercialBinding::existingDebt($sifDb,'GRUP',$idpag);
            if (!$history || $history['operation'] !== ($stagedInvoice['uuid_operation'] ?? null))
                throw new DomainException('UC091 corrected debt lacks locked commercial authority');
            $debt = $history['debt']; ksort($debt,SORT_NUMERIC);
            $total = array_sum(array_column($debt,'cap')); $paid = array_sum(array_column($debt,'paid'));
            if (\Prisma\Sif\Domain\DecimalAmount::format($total) !== $lockedFiscal['contract_total']
                || \Prisma\Sif\Domain\DecimalAmount::format($paid) !== $lockedPaid)
                throw new DomainException('UC091 corrected fiscal balance changed');
            $raw = $stagedSnapshot;
            foreach ($raw['items'] as &$item) {
                $id = (int)$item['inscription']['ID'];
                if (!isset($debt[$id])) throw new DomainException('UC091 corrected member unavailable');
                $item['inscription']['A_PAGAR'] = \Prisma\Sif\Domain\DecimalAmount::format($debt[$id]['cap']);
            }
            unset($item);
            $proof = Uc091GroupCommercialPreflight::previewAndBuild($authorizedWebDb,$raw,$idpag,$requestedAmount,$buildInvoice,$debt);
            foreach (['uc091_accepted_quote_sha256','uc091_group_payload_sha256','uc091_group_quoted_snapshot_sha256','uc091_acceptance_token_sha256'] as $field)
                if (($stagedSnapshot[$field]??null) !== ($proof['snapshot'][$field]??null))
                    throw new DomainException('UC091 corrected accepted quote changed');
            $verified = &$proof['snapshot'];
            $verified['uc091_effective_members'] = [];
            foreach ($debt as $id=>$row) $verified['uc091_effective_members'][] = ['id_insc'=>$id,'cap_cents'=>$row['cap'],'paid_cents'=>$row['paid']];
            $verified['uc091_payment_source_id']='IDPAG:'.$idpag.'|PAID_BEFORE:'.$paid;
            $verified['payment']['amount']=$requestedAmount;
            $verified['payment']['total']=$lockedFiscal['contract_total'];
            $verified['payment']['paid_before']=$lockedPaid;
            $verified['payment']['pending_before']=\Prisma\Sif\Domain\DecimalAmount::format($total-$paid);
            unset($verified);
        } else $proof = Uc091GroupCommercialPreflight::prepareAndBuild(
            $authorizedWebDb, $stagedSnapshot, $idpag,
            $requestedAmount, $lockedPaid, $buildInvoice
        );
        // Check the actual payload already staged by UC-016, not only a second
        // builder result. Otherwise the two could diverge despite matching WEB.
        Uc091GroupInvoicePayloadVerifier::assertMatches(
            $proof['snapshot'], $stagedInvoice
        );
        self::assertSameFrozenFiscal($proof, $stagedInvoice, $lockedFiscal, $idpag);
        return $proof['snapshot'];
    }

    /** Pure post-builder/coverage seam; no PDO or external effects. */
    public static function assertSameFrozenFiscal(
        array $proof,
        array $stagedInvoice,
        array $lockedFiscal,
        int $idpag
    ): void {
        $verified = $proof['snapshot'] ?? null;
        $rebuilt = $proof['invoice_payload'] ?? null;
        $operation = $stagedInvoice['uuid_operation'] ?? null;
        $debt = is_array($verified)&&array_key_exists('uc091_effective_members',$verified) ? Uc091GroupInvoicePayloadVerifier::effectiveDebt($verified) : null;
        $total = $debt===null ? ($verified['uc091_commercial_total']??null) : \Prisma\Sif\Domain\DecimalAmount::format(array_sum(array_column($debt,'cap')));
        if (!is_array($verified) || !is_array($rebuilt)
            || $idpag < 1 || !is_string($operation) || $operation === ''
            || !is_array($verified['payment'] ?? null)
            || (!is_int($verified['payment']['idpag'] ?? null)
                && !is_string($verified['payment']['idpag'] ?? null))
            || (string) $verified['payment']['idpag'] !== (string) $idpag
            || !is_array($rebuilt['billing'] ?? null) || $rebuilt['billing'] === []
            || !is_array($rebuilt['totals'] ?? null) || $rebuilt['totals'] === []
            || ($lockedFiscal['source_type'] ?? null) !== 'GRUP'
            || ($lockedFiscal['uuid_operation'] ?? null) !== $operation
            || ($lockedFiscal['contract_total'] ?? null) !== $total
            || ($lockedFiscal['paid_before'] ?? null) !== ($verified['payment']['paid_before'] ?? null)
            || ($rebuilt['source_type'] ?? null) !== 'GRUP'
            || ($stagedInvoice['source_type'] ?? null) !== 'GRUP'
            || ($rebuilt['billing'] ?? null) !== ($stagedInvoice['billing'] ?? null)
            || ($rebuilt['totals'] ?? null) !== ($stagedInvoice['totals'] ?? null)) {
            throw new DomainException('UC091 frozen WEB pricing conflicts with locked SIF fiscal staging');
        }
    }
}

