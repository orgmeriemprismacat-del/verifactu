<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Explicit, inactive-by-default review capability. It never enables AEAT itself. */
final class AeatRejectedHeadPolicy
{
    public const VERSION = 'UC030-REJECTED-HEAD-V1';
    private bool $enabled;
    private array $roles;

    public function __construct(array $config = [])
    {
        if (isset($config['enabled']) && !is_bool($config['enabled'])) {
            throw SifException::unavailable('Invalid rejected-head continuation policy');
        }
        $this->enabled = ($config['enabled'] ?? false) === true;
        $roles = $config['review_roles'] ?? [];
        if (!is_array($roles)) throw SifException::unavailable('Invalid rejected-head review roles');
        $this->roles = [];
        foreach ($roles as $role) {
            if (!is_string($role) || preg_match('/^[A-Z0-9_.:-]{1,80}$/D', strtoupper(trim($role))) !== 1) {
                throw SifException::unavailable('Invalid rejected-head review roles');
            }
            $this->roles[] = strtoupper(trim($role));
        }
        $this->roles = array_values(array_unique($this->roles));
    }

    public static function fromEnvironment(): self
    {
        // Dormant settings must not change the legacy worker/queue contract.
        if (getenv('SIF_UC030_HEAD_REVIEW_ENABLED') !== '1') return new self();
        return new self([
            'enabled' => true,
            'review_roles' => array_values(array_filter(array_map('trim',
                explode(',', (string) (getenv('SIF_UC030_HEAD_REVIEW_ROLES') ?: ''))))),
        ]);
    }

    public function enabled(): bool
    {
        return $this->enabled && $this->roles !== [];
    }

    public function authorize(array $actor): array
    {
        if (!$this->enabled()) throw SifException::forbidden('Rejected-head review is disabled');
        $id = $actor['actor_id'] ?? null;
        $requestId = $actor['request_id'] ?? null;
        if (!is_string($id) || trim($id) === '' || strlen($id) > 120
            || preg_match('/[\x00-\x1F\x7F]/', $id) === 1
            || !is_string($requestId)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $requestId) !== 1) {
            throw SifException::unauthorized('Authenticated rejected-head reviewer required');
        }
        $roles = $actor['roles'] ?? null;
        if (!is_array($roles)) throw SifException::forbidden('Rejected-head reviewer role unavailable');
        $normalized = [];
        foreach ($roles as $role) {
            if (!is_string($role) && !is_int($role)) throw SifException::forbidden('Invalid reviewer role');
            $normalized[] = strtoupper(trim((string) $role));
        }
        $effective = array_values(array_intersect($this->roles, $normalized));
        if ($effective === []) throw SifException::forbidden('Rejected-head reviewer role is not authorized');
        return ['actor_id' => trim($id), 'actor_role' => $effective[0], 'request_id' => strtolower($requestId)];
    }

    public static function context(array $context = []): array
    {
        $source = strtolower(trim((string) ($context['source_environment'] ?? (getenv('SIF_ENV') ?: 'local'))));
        $target = strtolower(trim((string) ($context['submission_environment']
            ?? (getenv('SIF_AEAT_MODE') === 'production' ? 'production' : 'preproduction'))));
        $release = $context['release_id'] ?? (getenv('SIF_AEAT_RELEASE_ID') ?: null);
        $release = $release === null || $release === '' ? null : trim((string) $release);
        if (!in_array($source, ['local', 'test', 'development', 'preproduction', 'production'], true)
            || !in_array($target, ['preproduction', 'production'], true)
            || ($target === 'production' && ($source !== 'production' || !is_string($release)
                || preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{7,127}$/D', $release) !== 1))
            || ($target === 'preproduction' && ($source === 'production' || $release !== null))) {
            throw SifException::unavailable('Rejected-head transport/environment context is inconsistent');
        }
        return ['source_environment' => $source, 'submission_environment' => $target, 'release_id' => $release];
    }
}
