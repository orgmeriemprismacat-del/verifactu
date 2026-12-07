<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Recovery acknowledges one externally confirmed SMTP acceptance; it never sends. */
final class LateDiscountNotificationRecoveryInput
{
    public static function parse(string $raw): array
    {
        if ($raw === '' || strlen($raw) > 4096) throw new \InvalidArgumentException('UC090 recovery request too large.');
        $p = json_decode($raw, true, 12, JSON_THROW_ON_ERROR);
        if (!is_array($p) || array_is_list($p) || !in_array($p['action'] ?? null, ['inspect','preview','confirm'], true)) {
            throw new \InvalidArgumentException('UC090 notification recovery action invalid.');
        }
        $keys = ['action','case_id','event_type'];
        if ($p['action'] !== 'inspect') {
            array_push($keys,'request_id','provider_ref','evidence_ref','evidence_hash','evidence_size');
        }
        if ($p['action'] === 'confirm') $keys[] = 'expected_fingerprint';
        $actual = array_keys($p); sort($actual); sort($keys);
        if ($actual !== $keys || !is_string($p['case_id'])
            || preg_match('/^[A-Za-z0-9._:-]{8,100}$/D', $p['case_id']) !== 1
            || !in_array($p['event_type'], ['CHOICE_REQUESTED','CHOICE_RECORDED','SETTLEMENT_VERIFIED'], true)) {
            throw new \InvalidArgumentException('UC090 recovery scope or fields invalid.');
        }
        if ($p['action'] !== 'inspect') {
            if (!is_string($p['request_id']) || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$p['request_id']) !== 1
                || !is_string($p['provider_ref']) || preg_match('/^[A-Za-z0-9._@<>:-]{6,120}$/D',$p['provider_ref']) !== 1
                || !is_string($p['evidence_ref']) || preg_match('~^[A-Za-z0-9/_.:-]{8,200}$~D',$p['evidence_ref']) !== 1
                || str_contains($p['evidence_ref'],'..') || str_contains($p['evidence_ref'],'://') || str_starts_with($p['evidence_ref'],'/')
                || !self::hash($p['evidence_hash']) || !is_int($p['evidence_size'])
                || $p['evidence_size'] < 1 || $p['evidence_size'] > 10485760) {
                throw new \InvalidArgumentException('UC090 external acceptance evidence invalid.');
            }
        }
        if ($p['action'] === 'confirm' && !self::hash($p['expected_fingerprint'])) {
            throw new \InvalidArgumentException('UC090 recovery requires the reviewed preview.');
        }
        return $p;
    }

    public static function hash(mixed $s): bool
    {
        return is_string($s) && preg_match('/^[a-f0-9]{64}$/D', $s) === 1;
    }
}
