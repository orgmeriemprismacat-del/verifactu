<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use DomainException;

/**
 * No-side-effect bridge between an authoritative UC-091 WEB quote read and
 * the existing UC-016 legacy invoice builder. Never accepts a browser quote.
 * The caller must obtain $trustedRead using Uc091FrozenGroupQuoteReader and
 * SIF-locked paid-before coverage, before commercial staging or DS_ORDER.
 */
final class Uc091FrozenGroupSnapshotEnricher
{
    /** Final bank event binds commercial evidence to ACTUAL SIF locked coverage. */
    public static function enrich(
        array $legacySnapshot,
        array $trustedRead,
        int $idpag,
        string $requestedAmount,
        string $paidBefore,
        string $sourceId
    ): array {
        $candidate = self::enrichCommercial(
            $legacySnapshot, $trustedRead, $idpag, $requestedAmount
        );
        $quote = $trustedRead['quote'];
        $scope = $trustedRead['scope'];
        $verified = Uc091FrozenGroupQuoteContract::verify(
            $quote, $candidate['items'], $idpag, $requestedAmount, $paidBefore, $sourceId
        );
        foreach (['paid_before', 'pending_before', 'requested_amount', 'event_source_id'] as $field) {
            if (!array_key_exists($field, $scope) || $scope[$field] !== $verified[$field]) {
                throw new DomainException('UC091 SIF locked payment preflight evidence mismatch');
            }
        }
        // Preserve the independently verified SIF coverage, not a legacy
        // projection. Reject existing aliases that disagree; never silently
        // turn one pending installment into a different bank operation.
        foreach (['paid_before' => 'paid_before', 'total' => 'commercial_total',
            'pending_before' => 'pending_before'] as $alias => $field) {
            if (array_key_exists($alias, $candidate['payment'])
                && self::amount($candidate['payment'][$alias]) !== $verified[$field]) {
                throw new DomainException('UC091 payment alias conflicts with SIF-locked coverage');
            }
            $candidate['payment'][$alias] = $verified[$field];
        }
        $candidate['uc091_payment_source_id'] = $verified['event_source_id'];
        return $candidate;
    }

    /**
     * Stage-only: verify the accepted immutable WEB quote and existing legacy
     * member identity. The result intentionally lacks a payment event source.
     * It cannot authorize a new DS_ORDER without the final enrich() call.
     */
    public static function enrichCommercial(
        array $legacySnapshot,
        array $trustedRead,
        int $idpag,
        string $requestedAmount
    ): array {
        $payment=$legacySnapshot['payment']??null;
        if(!is_array($payment)||self::amount($payment['amount']??null)!==self::amount($requestedAmount))
            throw new DomainException('UC091 source payment amount changed');
        return self::enrichOriginal($legacySnapshot,$trustedRead,$idpag);
    }

    /** Original tariff only. Effective prices must have been independently
     * derived from locked SIF journals by the caller, never from POST. */
    public static function enrichOriginal(array $legacySnapshot,array $trustedRead,int $idpag,?array $effective=null):array
    {
        if ($idpag < 1 || !is_array($trustedRead['quote'] ?? null)
            || !is_array($trustedRead['scope'] ?? null)) {
            throw new DomainException('UC091 trusted WEB quote not available');
        }
        $quote = $trustedRead['quote'];
        $scope = $trustedRead['scope'];
        $acceptance = $trustedRead['acceptance_token_sha256'] ?? null;
        if (!is_string($acceptance)
            || preg_match('/^[a-f0-9]{64}$/D', $acceptance) !== 1) {
            throw new DomainException('UC091 accepted commercial evidence missing');
        }
        $items = $legacySnapshot['items'] ?? null;
        $payment = $legacySnapshot['payment'] ?? null;
        if (!is_array($items) || !array_is_list($items)
            || count($items) < 3 || count($items) > 2000
            || !is_array($payment)
            || self::positiveId($payment['idpag'] ?? null) !== $idpag) {
            throw new DomainException('UC091 source legacy group scope invalid');
        }
        $line = $quote['participant'] ?? null;
        $edition = $quote['edition'] ?? null;
        $pricing = $quote['pricing'] ?? null;
        if (!is_array($line) || !is_array($edition) || !is_array($pricing)) {
            throw new DomainException('UC091 incomplete frozen commercial price');
        }
        $unitNet = self::amount($line['TOTAL'] ?? null);
        $unitGross = self::amount($line['IMPORT_BASE'] ?? null);
        $unitDiscount = self::amount($line['DESC_IMPORT'] ?? null);
        $sourcePriceId = self::positiveId($pricing['id_preu'] ?? null);
        if (array_key_exists('pricing', $legacySnapshot)
            && $legacySnapshot['pricing'] !== $pricing) {
            throw new DomainException('UC091 legacy snapshot already has conflicting frozen pricing');
        }
        $ids = [];
        foreach ($items as $index => $item) {
            if (!is_array($item) || !is_array($item['inscription'] ?? null)
                || !is_array($item['course'] ?? null)) {
                throw new DomainException('UC091 invalid legacy group participant');
            }
            $inscription = $item['inscription'];
            $course = $item['course'];
            $inscriptionId = self::positiveId($inscription['ID'] ?? null);
            if($effective!==null){
                $e=$effective[$inscriptionId]??null;
                if(!is_array($e)||!is_int($e['cap']??null)||!is_int($e['paid']??null)||$e['paid']<0
                    ||$e['cap']<$e['paid']||$e['cap']>\Prisma\Sif\Domain\DecimalAmount::cents($unitNet))
                    throw new DomainException('UC091 effective commercial proof is invalid');
            }
            if (isset($ids[$inscriptionId])
                || self::positiveId($inscription['IDPAG'] ?? null) !== $idpag
                || ($inscription['TIPUS_INSC'] ?? null) !== 'G'
                || !in_array((string) ($inscription['INSC CURS'] ?? ''), ['0', '1', 'M'], true)
                || (string) ($inscription['CURS'] ?? '') !== ($edition['course_code'] ?? null)
                || (string) ($inscription['ANY'] ?? '') !== (string) ($edition['year'] ?? '')
                || (string) ($inscription['MES'] ?? '') !== ($edition['month'] ?? null)
                || self::amount($inscription['A_PAGAR'] ?? null) !== ($effective===null?$unitNet:
                    \Prisma\Sif\Domain\DecimalAmount::format($effective[$inscriptionId]['cap']??-1))
                ||($effective!==null&&(!isset($effective[$inscriptionId])
                    ||self::amount($inscription['PAGAMENT']??null)!==\Prisma\Sif\Domain\DecimalAmount::format($effective[$inscriptionId]['paid'])))) {
                throw new DomainException('UC091 legacy participant differs from accepted tariff');
            }
            $ids[$inscriptionId] = true;
            // Fail closed on existing, explicit legacy aliases. Never silently
            // replace a conflicting gross/discount/total recorded elsewhere.
            foreach (['TOTAL', 'total'] as $alias) {
                self::sameIfPresent($inscription, $alias, $unitNet);
            }
            foreach (['IMPORT_BASE', 'import_base', 'BASE', 'base', 'PREU_BASE', 'preu_base'] as $alias) {
                self::sameIfPresent($inscription, $alias, $unitGross);
            }
            foreach (['DESC_IMPORT', 'discount_amount', 'DESCOMPTE', 'descompte'] as $alias) {
                self::sameIfPresent($inscription, $alias, $unitDiscount);
            }
            if (array_key_exists('ID_PREU', $course)
                && self::positiveId($course['ID_PREU']) !== $sourcePriceId) {
                throw new DomainException('UC091 legacy course price source drift');
            }
            // Normalize only after the physical obligation was checked.
            $inscription['A_PAGAR'] = $unitNet;
            $inscription['IMPORT_BASE'] = $unitGross;
            $inscription['DESC_IMPORT'] = $unitDiscount;
            $inscription['TOTAL'] = $unitNet;
            $course['ID_PREU'] = $sourcePriceId;
            $items[$index]['inscription'] = $inscription;
            $items[$index]['course'] = $course;
        }
        if($effective!==null&&count($effective)!==count($items))throw new DomainException('UC091 effective members changed');
        $candidate = $legacySnapshot;
        $candidate['items'] = $items;
        // A commercial-only read cannot carry forward an old bank authority.
        // enrich() recreates this field only from the current SIF-locked state.
        unset($candidate['uc091_payment_source_id']);
        $verified = Uc091FrozenGroupQuoteContract::verifyCommercial(
            $quote, $items, $idpag
        );
        foreach (['idpag', 'inscription_ids', 'commercial_total', 'pricing', 'quote_sha256'] as $field) {
            if (!array_key_exists($field, $scope) || $scope[$field] !== $verified[$field]) {
                throw new DomainException('UC091 SIF quote preflight evidence mismatch');
            }
        }
        $candidate['pricing'] = $quote['pricing'];
        $candidate['uc091_accepted_quote_sha256'] = $verified['quote_sha256'];
        $candidate['uc091_group_payload_sha256'] = $quote['group_payload_sha256'];
        $candidate['uc091_group_quoted_snapshot_sha256'] = $quote['group_quoted_snapshot_sha256'];
        $candidate['uc091_acceptance_token_sha256'] = $acceptance;
        $candidate['uc091_commercial_total'] = $verified['commercial_total'];
        return $candidate;
    }

    private static function sameIfPresent(array $row, string $field, string $expected): void
    {
        if (array_key_exists($field, $row) && self::amount($row[$field]) !== $expected) {
            throw new DomainException('UC091 conflicting legacy commercial price alias');
        }
    }

    private static function positiveId(mixed $raw): int
    {
        if ((!is_int($raw) && !is_string($raw))
            || preg_match('/^[1-9][0-9]*$/D', (string) $raw) !== 1
            || (string) (int) $raw !== (string) $raw) {
            throw new DomainException('UC091 invalid canonical group identifier');
        }
        return (int) $raw;
    }

    private static function amount(mixed $raw): string
    {
        if (!is_string($raw) && !is_int($raw)) {
            throw new DomainException('UC091 expected exact decimal amount');
        }
        $value = (string) $raw;
        if (preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $value) !== 1) {
            throw new DomainException('UC091 invalid commercial amount precision');
        }
        [$whole, $decimal] = array_pad(explode('.', $value, 2), 2, '');
        return $whole . '.' . str_pad($decimal, 2, '0');
    }
}
