<?php

declare(strict_types=1);

namespace Prisma\Sif\Tools\Uc082;

/**
 * UC-082 offline run fingerprint. NO source comparison or run/item persistence.
 * The UC-053 snapshot comparator is owned by a separate, unmerged PR.
 */
final class RunIdentity
{
    public function inspect(array $manifest, string $sifBytes, string $webBytes, ?array $previous = null): array
    {
        foreach (['scope_key', 'rule_version', 'idempotency_key', 'actor_id', 'correlation_id'] as $key) {
            if (!is_string($manifest[$key] ?? null)
                || preg_match('/^[A-Za-z0-9:_\/.@-]{1,120}$/D', $manifest[$key]) !== 1) {
                throw new \InvalidArgumentException('Invalid UC082 manifest field');
            }
        }
        if (!is_array($manifest['sources'] ?? null)
            || count($manifest['sources']) !== 2
            || !array_key_exists('SIF', $manifest['sources'])
            || !array_key_exists('WEB', $manifest['sources'])) {
            throw new \InvalidArgumentException('Expected SIF and WEB source descriptors');
        }
        $sources = [];
        $instants = [];
        foreach (['SIF' => $sifBytes, 'WEB' => $webBytes] as $name => $bytes) {
            if ($bytes === '' || strlen($bytes) > 5_000_000) {
                throw new \InvalidArgumentException('Empty or oversized source input');
            }
            $descriptor = $manifest['sources'][$name];
            if (!is_array($descriptor) || !is_bool($descriptor['scope_complete'] ?? null)
                || !is_string($descriptor['cursor'] ?? null)
                || preg_match('/^[A-Za-z0-9:_\/.@-]{1,140}$/D', $descriptor['cursor']) !== 1
                || !is_string($descriptor['captured_at'] ?? null)) {
                throw new \InvalidArgumentException('Incomplete source descriptor');
            }
            $capture = $descriptor['captured_at'];
            if (!preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:\.\d{1,6})?(?:Z|[+-]\d\d:\d\d)$/D', $capture)) {
                throw new \InvalidArgumentException('Capture must include explicit timezone');
            }
            try {
                $date = new \DateTimeImmutable($capture);
            } catch (\Exception $e) {
                throw new \InvalidArgumentException('Invalid capture timestamp', 0, $e);
            }
            $parseErrors = \DateTimeImmutable::getLastErrors();
            if (is_array($parseErrors) && ($parseErrors['warning_count'] > 0 || $parseErrors['error_count'] > 0)) {
                throw new \InvalidArgumentException('Normalized or invalid capture timestamp');
            }
            $instants[$name] = $date->format('U.u');
            $sources[$name] = [
                'sha256' => hash('sha256', $bytes),
                'captured_at' => $date->format('Y-m-d\TH:i:s.uP'),
                'cursor' => $descriptor['cursor'],
                'scope_complete_as_declared' => $descriptor['scope_complete'],
            ];
        }
        $context = [
            'scope_key' => $manifest['scope_key'],
            'rule_version' => $manifest['rule_version'],
            'sources' => $sources,
        ];
        $inputHash = hash('sha256', json_encode($context, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $keyHash = hash('sha256', $manifest['idempotency_key']);
        $state = 'NEW_INPUT_CANDIDATE';
        if ($previous !== null) {
            if (!is_string($previous['idempotency_key_sha256'] ?? null)
                || !is_string($previous['input_hash'] ?? null)
                || !preg_match('/^[a-f0-9]{64}$/D', $previous['idempotency_key_sha256'])
                || !preg_match('/^[a-f0-9]{64}$/D', $previous['input_hash'])) {
                throw new \InvalidArgumentException('Invalid previous run fingerprint');
            }
            if (hash_equals($previous['idempotency_key_sha256'], $keyHash)) {
                $state = hash_equals($previous['input_hash'], $inputHash)
                    ? 'SAME_INPUT_REPLAY_CANDIDATE' : 'CONFLICT_DIFFERENT_INPUT_SAME_KEY';
            }
        }
        if ($state !== 'CONFLICT_DIFFERENT_INPUT_SAME_KEY'
            && (!$sources['SIF']['scope_complete_as_declared']
            || !$sources['WEB']['scope_complete_as_declared'])) {
            $state = 'INCOMPLETE_SOURCE_SCOPE';
        }
        return [
            'status' => $state,
            'diagnostic_only' => true,
            'read_only' => true,
            'input_hash' => $inputHash,
            'idempotency_key_sha256' => $keyHash,
            'source_evidence' => $sources,
            'capture_times_differ' => $instants['SIF'] !== $instants['WEB'],
            'cross_host_atomicity_verified' => false,
            'source_completeness_verified' => false,
            'persisted_run_or_items' => false,
            'can_resolve_items' => false,
            'uc082_complete' => false,
        ];
    }
}
