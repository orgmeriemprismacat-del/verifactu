<?php
declare(strict_types=1);

/**
 * Server-only commercial offer evidence; SHA-256 is an integrity fingerprint,
 * NOT an authentication signature, DB lock, payment token or proof of consent.
 */
final class Uc091GroupTierQuoteSeal
{
    public static function seal(array $quote, array $inscriptionIds): array
    {
        $ids = self::ids($inscriptionIds);
        $quote = self::validateQuote($quote, count($ids));
        $envelope = ['edition' => $quote['edition'],
            'pricing' => $quote['pricing'],
            'participant' => $quote['participant'],
            'group_total' => $quote['group_total'],
            'inscription_ids' => $ids,
            'quoted_at' => $quote['quoted_at']];
        if (isset($quote['group_payload_sha256'])) {
            $envelope['group_payload_sha256'] = $quote['group_payload_sha256'];
        }
        if (isset($quote['group_quoted_snapshot_sha256'])) {
            $envelope['group_quoted_snapshot_sha256'] = $quote['group_quoted_snapshot_sha256'];
        }
        $envelope['snapshot_sha256'] = self::hash($envelope);
        return $envelope;
    }

    public static function assertCurrentMatches(array $sealed, array $freshQuote, array $currentIds): void
    {
        $fresh = self::seal($freshQuote, $currentIds);
        if (!isset($sealed['snapshot_sha256']) || !is_string($sealed['snapshot_sha256'])
            || !preg_match('/^[a-f0-9]{64}$/D', $sealed['snapshot_sha256'])) {
            throw new DomainException('UC-091 sealed quote fingerprint missing');
        }
        $expectedEnvelope = $sealed;
        unset($expectedEnvelope['snapshot_sha256']);
        $storedHash = self::hash($expectedEnvelope);
        // The accepted evidence includes its original DB timestamp, but an
        // unchanged tariff can be rechecked later without a false conflict.
        $freshMaterial = $fresh;
        unset($freshMaterial['snapshot_sha256'], $freshMaterial['quoted_at'],
            $freshMaterial['group_payload_sha256'],
            $freshMaterial['group_quoted_snapshot_sha256']);
        unset($expectedEnvelope['quoted_at'], $expectedEnvelope['group_payload_sha256'],
            $expectedEnvelope['group_quoted_snapshot_sha256']);
        if (!hash_equals($storedHash, $sealed['snapshot_sha256'])
            || !hash_equals(self::hash($freshMaterial), self::hash($expectedEnvelope))) {
            throw new DomainException('UC-091 group membership or price changed since acceptance');
        }
    }

    private static function validateQuote(array $quote, int $participants): array
    {
        foreach (['edition', 'pricing', 'participant'] as $field) {
            if (!is_array($quote[$field] ?? null)) {
                throw new InvalidArgumentException('UC-091 incomplete server quote');
            }
        }
        if (!is_string($quote['quoted_at'] ?? null)
            || preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D',
                $quote['quoted_at']) !== 1) {
            throw new DomainException('UC-091 original DB quote timestamp is required');
        }
        if (array_key_exists('group_payload_sha256', $quote)
            && (!is_string($quote['group_payload_sha256'])
                || preg_match('/^[a-f0-9]{64}$/D', $quote['group_payload_sha256']) !== 1)) {
            throw new DomainException('UC-091 invalid enrollment composition digest');
        }
        if (array_key_exists('group_quoted_snapshot_sha256', $quote)
            && (!is_string($quote['group_quoted_snapshot_sha256'])
                || preg_match('/^[a-f0-9]{64}$/D', $quote['group_quoted_snapshot_sha256']) !== 1)) {
            throw new DomainException('UC-091 invalid presented commercial digest');
        }
        $price = $quote['pricing'];
        $edition = $quote['edition'];
        if (($price['source'] ?? '') !== 'descomptes_grup'
            || !is_int($price['participant_count'] ?? null)
            || $price['participant_count'] !== $participants
            || !is_int($price['id_preu'] ?? null)
            || $price['id_preu'] <= 0
            || ($edition['id_preu'] ?? null) !== $price['id_preu']) {
            throw new DomainException('UC-091 quote does not match authoritative group scope');
        }
        $hash = $price['rule_hash'] ?? null;
        if (!is_string($hash) || preg_match('/^[a-f0-9]{64}$/D', $hash) !== 1) {
            throw new DomainException('UC-091 missing valid tariff fingerprint');
        }
        $payload = $price;
        unset($payload['rule_hash']);
        ksort($payload, SORT_STRING);
        $expectedHash = hash('sha256', json_encode($payload,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        if (!hash_equals($hash, $expectedHash)) {
            throw new DomainException('UC-091 tariff fingerprint does not match its content');
        }
        $line = $quote['participant'];
        $base = self::cents($line['IMPORT_BASE'] ?? null);
        $discount = self::cents($line['DESC_IMPORT'] ?? null);
        $net = self::cents($line['TOTAL'] ?? null);
        $total = self::cents($quote['group_total'] ?? null);
        if ($base <= 0 || $discount > $base || $base-$discount !== $net
            || $net <= 0 || $total !== $net*$participants
            || ($price['unit_base_amount'] ?? null) !== $line['IMPORT_BASE']
            || ($price['unit_group_amount'] ?? null) !== $line['TOTAL']) {
            throw new DomainException('UC-091 quote amounts contradict authoritative pricing');
        }
        if (!is_string($edition['course_code'] ?? null)
            || trim($edition['course_code']) === ''
            || !is_int($edition['year'] ?? null)
            || $edition['year'] < 2000 || $edition['year'] > 2199
            || !is_string($edition['month'] ?? null)
            || preg_match('/^[A-Za-z0-9]{1,2}$/D', $edition['month']) !== 1) {
            throw new DomainException('UC-091 incomplete edition identity');
        }
        $accepted = [
            'edition' => $edition,
            'pricing' => $price,
            'participant' => $line,
            'group_total' => $quote['group_total'],
            'quoted_at' => $quote['quoted_at']
        ];
        if (isset($quote['group_payload_sha256'])) {
            $accepted['group_payload_sha256'] = $quote['group_payload_sha256'];
        }
        if (isset($quote['group_quoted_snapshot_sha256'])) {
            $accepted['group_quoted_snapshot_sha256'] = $quote['group_quoted_snapshot_sha256'];
        }
        return $accepted;
    }

    private static function ids(array $raw): array
    {
        if (count($raw) < 3 || count($raw) > 2000 || !array_is_list($raw)) {
            throw new InvalidArgumentException('UC-091 invalid member list');
        }
        $ids = [];
        foreach ($raw as $id) {
            if (!is_int($id) || $id < 1 || isset($ids[$id])) {
                throw new InvalidArgumentException('UC-091 invalid or duplicated enrollment ID');
            }
            $ids[$id] = true;
        }
        $ordered = array_keys($ids);
        sort($ordered, SORT_NUMERIC);
        return $ordered;
    }

    private static function cents(mixed $amount): int
    {
        if (!is_string($amount)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $amount) !== 1) {
            throw new InvalidArgumentException('UC-091 amount must be exact cents');
        }
        [$euros,$cents] = explode('.', $amount, 2);
        return (int)$euros*100+(int)$cents;
    }

    private static function hash(array $data): string
    {
        ksort($data, SORT_STRING);
        return hash('sha256',json_encode($data,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }
}
