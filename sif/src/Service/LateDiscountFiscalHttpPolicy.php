<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Strict command shape: fiscal evidence is loaded from UC074, never POST flags. */
final class LateDiscountFiscalHttpPolicy
{
    public static function parse(string $raw): array
    {
        if (strlen($raw) > 32768) throw new \InvalidArgumentException('UC090 fiscal command too large.');
        $p = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($p) || array_is_list($p) || !in_array($p['action'] ?? null, ['preview','confirm','status','settlement-preview','open-choice'], true)) {
            throw new \InvalidArgumentException('UC090 fiscal action invalid.');
        }
        $expected = ['action','approval_id','classification_event_uuid','correction','intake_request_id','invoice_uuid'];
        if ($p['action'] === 'confirm') {
            $expected[] = 'expected_fingerprint'; $expected[] = 'expected_binding_fingerprint';
        }
        if ($p['action'] === 'open-choice') $expected[] = 'expected_reconciliation_fingerprint';
        $keys = array_keys($p); sort($keys, SORT_STRING); sort($expected, SORT_STRING);
        if ($keys !== $expected || !is_array($p['correction']) || array_is_list($p['correction'])
            || $p['correction'] === []) throw new \InvalidArgumentException('UC090 fiscal command fields invalid.');
        foreach (['classification_event_uuid','intake_request_id','invoice_uuid'] as $key) {
            if (!is_string($p[$key]) || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $p[$key]) !== 1) {
                throw new \InvalidArgumentException('UC090 canonical fiscal UUID required.');
            }
        }
        if (preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $p['intake_request_id']) !== 1
            || !is_string($p['approval_id']) || preg_match('/^[A-Za-z0-9._:-]{8,100}$/D', $p['approval_id']) !== 1) {
            throw new \InvalidArgumentException('UC090 fiscal case identifiers invalid.');
        }
        if ($p['action'] === 'confirm') {
            foreach (['expected_fingerprint','expected_binding_fingerprint'] as $key) {
                if (!is_string($p[$key]) || preg_match('/^[a-f0-9]{64}$/D', $p[$key]) !== 1) {
                    throw new \InvalidArgumentException('UC090 confirm requires the exact displayed preview and grant binding.');
                }
            }
        }
        if ($p['action'] === 'open-choice'
            && (!is_string($p['expected_reconciliation_fingerprint'])
                || preg_match('/^[a-f0-9]{64}$/D', $p['expected_reconciliation_fingerprint']) !== 1)) {
            throw new \InvalidArgumentException('UC090 opening requires the exact displayed reconciliation.');
        }
        return $p;
    }
}
