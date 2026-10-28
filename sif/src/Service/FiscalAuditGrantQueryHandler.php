<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Internal, signed administration of temporary UC035 auditor access. */
final class FiscalAuditGrantQueryHandler
{
    public const SIGNED_PATH = '/api/fiscal-audit-grants/command.php';
    public const MAX_BODY_BYTES = 8192;

    public function handle(\PDO $db, array $config, array $server, string $rawBody): array
    {
        $actor = (new FiscalAuditSignedRequest())->authenticate($db, $config, $server, $rawBody,
            self::SIGNED_PATH, self::MAX_BODY_BYTES);
        try { $input = json_decode($rawBody, true, 16, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw SifException::validation('Invalid auditor grant JSON'); }
        if (!is_array($input) || array_is_list($input) || !is_string($input['action'] ?? null)) {
            throw SifException::validation('Invalid auditor grant command');
        }
        $action = $input['action']; unset($input['action']);
        $identity = $action === 'create' ? ($input['beneficiary_identity'] ?? null) : null;
        if ($action === 'create') unset($input['beneficiary_identity']);
        // The body is already authenticated by the existing internal HMAC. The
        // Intranet adapter constructs this assertion from its account authority;
        // its browser input never accepts an assertion or beneficiary roles.
        // This is the same trust boundary that supplies the authenticated actor.
        $service = new FiscalAuditGrantService($action === 'create'
            ? fn (string $beneficiary, array $authenticatedActor, array $settings): string =>
                $this->verifiedBeneficiary($beneficiary, $identity, $settings)
            : null);
        $result = match ($action) {
            'create' => $service->create($db, $actor, $input, $config),
            'list' => $service->list($db, $actor, $input, $config),
            'revoke' => $service->revoke($db, $actor, $input, $config),
            'activity' => $service->activity($db, $actor, $input, $config),
            default => throw SifException::validation('Unsupported auditor grant command'),
        };
        return ['ok' => true, 'data' => $result];
    }

    private function verifiedBeneficiary(string $beneficiary, mixed $identity, array $config): string
    {
        if (!is_array($identity) || array_is_list($identity)) {
            throw SifException::validation('Verified Intranet beneficiary identity is required');
        }
        $keys = array_keys($identity); sort($keys);
        if ($keys !== ['actor_id', 'roles', 'source'] || $identity['source'] !== 'INTRANET_ACCOUNT'
            || !is_string($identity['actor_id']) || $identity['actor_id'] !== $beneficiary
            || !is_array($identity['roles']) || !array_is_list($identity['roles'])
            || count($identity['roles']) < 1 || count($identity['roles']) > 50) {
            throw SifException::validation('Invalid verified Intranet beneficiary identity');
        }
        $roles = [];
        foreach ($identity['roles'] as $role) {
            if (!is_string($role) || trim($role) === '' || strlen($role) > 80
                || preg_match('/[\x00-\x1f\x7f]/', $role)) {
                throw SifException::validation('Invalid verified Intranet beneficiary roles');
            }
            $roles[] = strtoupper(trim($role));
        }
        $configured = $config['uc035']['auditor_read_roles'] ?? null;
        if ($configured === null) $configured = explode(',', (string) (getenv('SIF_UC035_AUDITOR_READ_ROLES') ?: ''));
        if (!is_array($configured)) throw SifException::forbidden('Temporary auditor roles are not configured');
        $allowed = [];
        foreach ($configured as $role) {
            if (is_string($role) && strlen($role) <= 80 && !preg_match('/[\x00-\x1f\x7f]/', $role)) {
                $role = strtoupper(trim($role));
                if ($role !== '') $allowed[] = $role;
            }
        }
        if (array_intersect($roles, $allowed) === []) {
            throw SifException::forbidden('The verified beneficiary has no configured auditor role');
        }
        return $identity['actor_id'];
    }
}
