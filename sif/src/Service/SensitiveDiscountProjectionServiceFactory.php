<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Compose the existing UC020b projector with independently trusted backend
 * policy hooks. There is deliberately NO "allow everything" fallback.
 * Private hooks are not committed to Git and must come from a separately
 * approved provider outside the PAY DocumentRoot.
 */
final class SensitiveDiscountProjectionServiceFactory
{
    /**
     * @param array<string,mixed> $signedActor HMAC-verified only
     * @param array<string,mixed> $request Exact application payload
     * @param array<string,mixed> $policy DEV-only trusted configuration
     */
    public static function make(
        \PDO $sif, \PDO $web, array $signedActor,
        array $request, array $policy
    ): SensitiveDiscountProjectionApplication {
        $roles = $signedActor['roles'] ?? null;
        $actorId = $signedActor['actor_id'] ?? null;
        $validation = $request['uuid_validation'] ?? null;
        $businessId = $request['request_id'] ?? null;
        $action = $request['action'] ?? null;
        if (!is_array($roles) || !is_string($actorId)
            || !is_string($validation) || !is_string($businessId)
            || !is_string($action)) {
            throw SifException::unauthorized('UC020b cannot compose without signed identity.');
        }

        $authority = new SensitiveDiscountProjectionCaseAuthority(
            $policy['roles_by_action'] ?? [],
            $policy['grant_codes_by_action'] ?? []
        );
        $statuses = $policy['pending_operation_statuses'] ?? null;
        if (!is_array($statuses) || !array_is_list($statuses) || $statuses === []) {
            throw SifException::unavailable('UC020b safe pending operation states absent.');
        }

        $path = $policy['hooks_path'] ?? null;
        $expected = dirname(__DIR__, 2).'/config/private/uc020b-projection-hooks.php';
        if (!is_string($path) || $path !== $expected
            || !is_file($path) || !is_readable($path)) {
            throw SifException::unavailable('UC020b commercial authority provider not installed.');
        }
        $canonical = realpath($path);
        $public = realpath(dirname(__DIR__, 2).'/public');
        if (!is_string($canonical) || !is_string($public)
            || str_starts_with($canonical, $public . DIRECTORY_SEPARATOR)) {
            throw SifException::unavailable('UC020b policy provider path unsafe.');
        }
        $hooks = require $canonical;
        $required = [
            'authorize_case','no_economic_effects','resolve_quote',
            'verify_fresh_quote','verify_consent','payment_fence',
            'resolve_fresh_proposal',
        ];
        if (!is_array($hooks) || array_keys($hooks) !== $required) {
            throw SifException::unavailable('UC020b signed projection provider incomplete.');
        }
        foreach ($required as $key) {
            if (!$hooks[$key] instanceof \Closure) {
                throw SifException::unavailable('UC020b projection provider is not a trusted callable.');
            }
        }

        $authorized = static function(
            string $actor, array $case, array $operation, array $context = []
        ) use ($authority, $sif, $roles, $validation, $businessId, $action, $hooks): bool {
            if ($actor === '' || $actor !== ($case['VALIDATED_BY'] ?? $actor)
                && $actor !== ($case['REQUESTED_BY'] ?? $actor)) {
                // Review actor and commercial actor can differ; the provider
                // remains responsible for authenticated scope. Do not infer
                // any privilege from the old reviewer identity.
            }
            if (($case['UUID_VALIDATION'] ?? null) !== $validation
                || ($case['UUID_OPERATION'] ?? null) !== ($operation['UUID_OPERATION'] ?? null)) {
                return false;
            }
            $authority->assertAllowed($sif, $actor, $roles, $validation, $businessId, $action);
            return ($hooks['authorize_case'])($actor, $case, $operation, $context) === true;
        };
        $fresh = static fn(\PDO $db, array $case, array $operation, array $proposal): bool =>
            ($hooks['verify_fresh_quote'])($db, $case, $operation, $proposal) === true;
        $fence = static fn(\PDO $db, \PDO $legacy, array $case, array $operation): bool =>
            ($hooks['payment_fence'])($db, $legacy, $case, $operation) === true;

        $preflight = new SensitiveDiscountProjectionPreflight(
            $statuses,
            $authorized,
            static fn(\PDO $db, array $case, array $operation, array $enrollment): array =>
                ($hooks['resolve_quote'])($db, $case, $operation, $enrollment),
            static fn(\PDO $db, array $case, array $operation): bool =>
                ($hooks['no_economic_effects'])($db, $case, $operation) === true
        );
        $journal = new SensitiveDiscountProjectionJournal($statuses, $authorized, $fresh);
        $reconfirmation = new SensitiveDiscountProjectionReconfirmation(
            $journal,
            static fn(string $actor, array $proposal, string $proof): bool =>
                ($hooks['verify_consent'])($actor, $proposal, $proof) === true,
            $fresh
        );
        $webWriter = new SensitiveDiscountWebProjectionWriter(
            $statuses, $authorized, $fresh, $fence
        );
        $receipt = new SensitiveDiscountWebReceiptVerifier($businessId);
        $finalizer = new SensitiveDiscountProjectionFinalizer(
            $statuses,
            static fn(string $actor, array $case, array $operation): bool =>
                $authorized($actor, $case, $operation),
            $fence,
            static fn(\PDO $db, array $case, array $operation, array $projection): array =>
                $receipt->verify($db, $case, $operation, $projection),
            static fn(\PDO $db, array $case, array $operation): array =>
                ($hooks['resolve_fresh_proposal'])($db, $case, $operation)
        );
        $coordinator = SensitiveDiscountProjectionCoordinator::fromServices(
            $journal, $reconfirmation, $webWriter, $finalizer
        );

        $adapter = new SensitiveDiscountAuthorizedProjectionAdapter(
            $coordinator,
            static function(string $actor, string $id, string $requestedAction)
                use ($authority, $sif, $roles, $validation): bool {
                $authority->assertAllowed($sif, $actor, $roles, $validation, $id, $requestedAction);
                return true;
            }
        );
        return new SensitiveDiscountProjectionApplication(
            $authority, $preflight, $adapter
        );
    }
}
