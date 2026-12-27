<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Pure boundary between SIF-locked commercial parties/lines and fiscal routing.
 * A PARTY_ROLE=PAYER is evidence of the intended fiscal recipient captured
 * by the trusted commercial stager, NOT proof of bank payer/fund ownership.
 */
final class SharedReceiptCommercialParticipantPolicy
{
    /**
     * @param array<string,mixed> $coverage Snapshot from lockCoverage()
     * @param array<string,mixed> $payer One locked PAYER party
     * @param list<array<string,mixed>> $lines Locked joined commercial lines/parties
     * @return array{recipient_key:string,participants:list<array{id_insc:int,recipient_key:string}>}
     */
    public function resolve(
        array $coverage,
        string $sourceId,
        array $payer,
        array $lines,
        int $idpag,
        ?string $boundRecipientKey = null
    ): array {
        $type = (string) ($coverage['source_type'] ?? '');
        if (!in_array($type, ['PACK', 'GRUP'], true) || $idpag <= 0
            || $lines === [] || count($lines) > 500) {
            throw SifException::validation('Invalid frozen shared commercial scope');
        }
        if ($type === 'GRUP') {
            if ($sourceId !== 'IDPAG:' . $idpag) {
                throw SifException::conflict('Group IDPAG differs from frozen commercial source');
            }
        } elseif (preg_match('/^IDPAG:' . $idpag . '\|PACK:[1-9][0-9]*$/D', $sourceId) !== 1) {
            throw SifException::conflict('Pack IDPAG differs from frozen commercial source');
        }

        $payerKey = trim((string) ($payer['PARTY_KEY'] ?? ''));
        $payerRole = (string) ($payer['PARTY_ROLE'] ?? '');
        $nif = $this->canonicalNif($payer['NIF_CIF'] ?? null);
        if ($payerRole !== 'PAYER' || $payerKey === '' || $nif === '') {
            throw SifException::conflict('Missing unique SIF fiscal billing party');
        }
        if($boundRecipientKey!==null&&!preg_match('/^NIF:[A-Z0-9]{1,30}$/D',$boundRecipientKey))
            throw SifException::conflict('Invalid independently bound fiscal recipient');
        $recipientKey = $boundRecipientKey ?? 'NIF:' . $nif;
        if (isset($coverage['recipient_key']) && $coverage['recipient_key'] !== null
            && (string) $coverage['recipient_key'] !== $recipientKey) {
            throw SifException::conflict('Issued invoice fiscal recipient differs from frozen commercial party');
        }

        $expectedTotal = $this->cents($coverage['contract_total'] ?? null);
        $actualTotal = 0;
        $seen = [];
        $participants = [];
        foreach ($lines as $line) {
            if (!is_array($line) || ($line['LINE_TYPE'] ?? null) !== 'PRODUCT') {
                throw SifException::conflict('Shared obligation has unexpected commercial lines');
            }
            $partyKey = trim((string) ($line['PARTICIPANT_PARTY_KEY'] ?? ''));
            if ($partyKey === '' || $partyKey !== trim((string) ($line['PARTY_KEY'] ?? ''))) {
                throw SifException::conflict('Commercial participant relation is not authoritative');
            }
            if ($type === 'PACK'
                && ($line['PARTY_ROLE'] ?? null) !== 'PAYER') {
                throw SifException::conflict('Pack commercial line does not belong to verified payer party');
            }
            if ($type === 'PACK' && $partyKey !== $payerKey) {
                throw SifException::conflict('Pack commercial line belongs to another billing party');
            }
            if ($type === 'GRUP'
                && ($line['PARTY_ROLE'] ?? null) !== 'PARTICIPANT') {
                throw SifException::conflict('Group line does not reference an enrolled participant');
            }
            $snapshotJson = $line['SNAPSHOT_JSON'] ?? null;
            if (!is_string($snapshotJson) || $snapshotJson === '') {
                throw SifException::conflict('Frozen commercial line has no enrollment identity snapshot');
            }
            try {
                $snapshot = json_decode($snapshotJson, true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                throw SifException::conflict('Invalid frozen commercial enrollment snapshot');
            }
            $rawId = is_array($snapshot) ? ($snapshot['source_id'] ?? null) : null;
            if (!is_int($rawId) && !(is_string($rawId) && ctype_digit($rawId))) {
                throw SifException::conflict('Frozen commercial line lacks enrollment ID');
            }
            $idInsc = filter_var((string) $rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (($snapshot['source_type'] ?? null) !== 'INSCRIPCIO'
                || $idInsc === false || isset($seen[$idInsc])) {
                throw SifException::conflict('Commercial enrollment identity is invalid or duplicated');
            }
            $seen[$idInsc] = true;
            if ($type === 'GRUP' && $partyKey !== 'legacy-inscription:' . $idInsc) {
                throw SifException::conflict('Group participant key conflicts with enrollment snapshot');
            }
            $cents = $this->cents($line['NET_AMOUNT'] ?? null);
            if (($cents<=0&&($coverage['native_effective_prices'][$line['UUID_LINE']??'']??null)!=='0.00') || $actualTotal > PHP_INT_MAX - $cents) {
                throw SifException::conflict('Invalid frozen commercial line amount');
            }
            $actualTotal += $cents;
            $participants[] = [
                'id_insc' => (int) $idInsc,
                'recipient_key' => $recipientKey,
            ];
        }
        if ($actualTotal !== $expectedTotal) {
            throw SifException::conflict('Frozen participant totals differ from commercial obligation');
        }
        usort($participants, static fn (array $a, array $b): int => $a['id_insc'] <=> $b['id_insc']);
        return ['recipient_key' => $recipientKey, 'participants' => $participants];
    }

    private function canonicalNif(mixed $nif): string
    {
        if (!is_string($nif) || trim($nif) === '') {
            return '';
        }
        $clean = preg_replace('/[\s.\-]/u', '', trim($nif));
        if ($clean === null || $clean === '' || strlen($clean) > 30) {
            return '';
        }
        return strtoupper($clean);
    }

    private function cents(mixed $money): int
    {
        if (!is_string($money)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $money) !== 1) {
            throw SifException::validation('Frozen commercial amount must be exact EUR');
        }
        [$whole, $fraction] = array_pad(explode('.', $money, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }
}
