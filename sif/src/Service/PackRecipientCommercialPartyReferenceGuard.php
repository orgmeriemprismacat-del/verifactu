<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-088: validate the COMPLETE, SIF-locked PACK party/line references.
 *
 * Checking a PARTY_KEY string prefix alone is insufficient: the referenced
 * PAYER or BILLING_RECIPIENT row might not exist, might have the wrong role,
 * or might belong to another commercial operation. This guard is pure; the
 * caller must fetch all rows under the SAME SIF transaction and locks.
 *
 * No fiscal entitlement is inferred from PAYER, and no DB mutations occur.
 */
final class PackRecipientCommercialPartyReferenceGuard
{
    private const UUID = '/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D';
    private const LEGACY_KEY = '/^legacy-nif-sha256:[a-f0-9]{64}$/D';
    private const FISCAL_KEY = '/^fiscal-inscription-nif:[a-f0-9]{32}$/D';

    /**
     * @param list<array<string,mixed>> $lines Full locked PACK line family
     * @param list<array<string,mixed>> $parties Full locked PACK party family
     */
    public static function assertComplete(
        string $uuidOperation,
        array $lines,
        array $parties
    ): void {
        if (preg_match(self::UUID, $uuidOperation) !== 1
            || !array_is_list($lines) || count($lines) < 2 || count($lines) > 500
            || !array_is_list($parties) || $parties === [] || count($parties) > 1000) {
            throw SifException::conflict('UC088 fiscal party references require complete SIF scope');
        }

        $partyByKey = [];
        $seenRoles = [];
        foreach ($parties as $party) {
            if (!is_array($party)) {
                throw SifException::conflict('UC088 malformed fiscal party row');
            }
            $operation = $party['UUID_OPERATION'] ?? null;
            $key = $party['PARTY_KEY'] ?? null;
            $role = $party['PARTY_ROLE'] ?? null;
            if ($operation !== $uuidOperation
                || !is_string($key) || !is_string($role)
                || !in_array($role, ['PAYER', 'BILLING_RECIPIENT'], true)
                || isset($seenRoles[$key . '|' . $role])) {
                throw SifException::conflict('UC088 duplicated or foreign SIF fiscal party');
            }
            $seenRoles[$key . '|' . $role] = true;
            if ($role === 'PAYER') {
                $rawNif = $party['NIF_CIF'] ?? null;
                $normalizedNif = is_string($rawNif)
                    ? preg_replace('/[\\s.\\-]+/u', '', trim($rawNif)) : null;
                // PackPaymentCommercialStager creates legacy-nif-sha256 from
                // strtoupper(canonicalNif), not from an unverified key prefix.
                // Keep legitimate punctuation in historical displayed NIF,
                // but never let a spoofed PAYER key pass as evidence.
                $canonicalNif = is_string($normalizedNif)
                    ? strtoupper($normalizedNif) : '';
                if (preg_match(self::LEGACY_KEY, $key) !== 1
                    || $canonicalNif === ''
                    || $key !== 'legacy-nif-sha256:' . hash('sha256', $canonicalNif)) {
                    throw SifException::conflict('UC088 legacy PAYER document differs from frozen key');
                }
            } else {
                $nif = $party['NIF_CIF'] ?? null;
                if (preg_match(self::FISCAL_KEY, $key) !== 1
                    || !is_string($nif)
                    || preg_match('/^[A-Z0-9]{9}$/D', $nif) !== 1
                    || $key !== 'fiscal-inscription-nif:'
                        . substr(hash('sha256', 'NIF:' . $nif), 0, 32)
                    || !FiscalTextXmlGuard::hasMeaningfulXmlCharacters(
                        $party['NOM_RAO'] ?? null
                    )
                    || preg_match_all('/./us', $party['NOM_RAO']) < 2
                    || preg_match_all('/./us', $party['NOM_RAO']) > 120) {
                    throw SifException::conflict('UC088 frozen fiscal recipient party is inconsistent');
                }
            }
            // A party key is a unique fiscal/commercial identity within this
            // operation. The same key may NOT be both PAYER and recipient.
            if (isset($partyByKey[$key])) {
                throw SifException::conflict('UC088 party key has conflicting roles');
            }
            $partyByKey[$key] = $role;
        }

        $seenLines = [];
        foreach ($lines as $line) {
            $lineUuid = $line['UUID_LINE'] ?? null;
            $currentKey = $line['PARTICIPANT_PARTY_KEY'] ?? null;
            if (!is_array($line) || !is_string($lineUuid)
                || preg_match(self::UUID, $lineUuid) !== 1
                || isset($seenLines[$lineUuid])
                || !is_string($currentKey)) {
                throw SifException::conflict('UC088 commercial line has invalid fiscal party reference');
            }
            $seenLines[$lineUuid] = true;
            $role = $partyByKey[$currentKey] ?? null;
            if ($role === null
                || (preg_match(self::LEGACY_KEY, $currentKey) === 1
                    && $role !== 'PAYER')
                || (preg_match(self::FISCAL_KEY, $currentKey) === 1
                    && $role !== 'BILLING_RECIPIENT')
                || (preg_match(self::LEGACY_KEY, $currentKey) !== 1
                    && preg_match(self::FISCAL_KEY, $currentKey) !== 1)) {
                throw SifException::conflict('UC088 line references missing or wrong-role fiscal party');
            }
        }
    }
}
