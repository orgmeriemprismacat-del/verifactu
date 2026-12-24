<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;

/**
 * Independent SIF verification of the current Validar descomptes apartats ACL.
 * An HMAC assertion identifies the INTRA flow; it is never sufficient on its own.
 * This object can only exist after the actor and the isolated INTRA DB agree.
 * For verified staff documentary review, this is the live access authority;
 * case binding, custody, review provenance and fiscal gates remain independent.
 */
final class DiscountSectionIntranetAcl
{
    public const ROUTE = '/alumnes/validar-descomptes/';
    public const READ_ASSERTION = 'INTRANET_DISCOUNTS_READ_GRANTED';
    public const WRITE_ASSERTION = 'INTRANET_DISCOUNTS_WRITE_GRANTED';

    private const ACTIONS = [
        'uc019' => [
            'secretary_validation_list' => 'READ',
            'secretary_validation_preview' => 'READ',
            'secretary_validation_apply' => 'WRITE',
            'secretary_payment_access' => 'WRITE',
        ],
        'uc116' => [
            'preview' => 'READ', 'download' => 'READ', 'submit' => 'WRITE', 'resolve' => 'WRITE',
            'prepare-enrollment' => 'WRITE', 'review-state' => 'WRITE',
            'resolve-without-evidence' => 'WRITE', 'payment-access' => 'WRITE',
            'grant-current-case' => 'WRITE',
        ],
        'uc116-queue' => ['list' => 'READ', 'lookup' => 'READ'],
        'uc020b-intake' => ['request' => 'WRITE'],
        'uc020b-projection' => [
            'inspect' => 'READ', 'bind-approved-amount' => 'WRITE', 'prepare' => 'WRITE',
            'complete' => 'WRITE', 'reconcile' => 'WRITE', 'reconcile-notification' => 'WRITE',
        ],
        'uc111' => [
            'begin_decision' => 'WRITE', 'project_decision' => 'WRITE',
            'review_evidence' => 'READ', 'payment_access' => 'WRITE',
        ],
    ];

    private function __construct(private string $permission, private array $currentRoles,
        private string $scope, private string $actorId, private string $verifiedAction) {}

    public static function supports(string $scope, string $action): bool
    {
        return isset(self::ACTIONS[$scope][$action]);
    }

    public static function permissionFor(string $scope, string $action): string
    {
        if (!self::supports($scope, $action)) {
            throw SifException::forbidden('Intranet discount assertion cannot authorize this action.');
        }
        return self::ACTIONS[$scope][$action];
    }

    public static function hasAssertion(array $actor): bool
    {
        $roles = $actor['roles'] ?? [];
        return is_array($roles) && (in_array(self::READ_ASSERTION, $roles, true)
            || in_array(self::WRITE_ASSERTION, $roles, true));
    }

    /** Only call after InternalApiAuthenticator has verified this request. */
    public static function authorize(array $config, array $actor, string $scope, string $action): self
    {
        self::assertSignedActor($actor, self::permissionFor($scope, $action));
        if (in_array($config['env'] ?? null,['preproduction','production'],true)) {
            $release=match($scope){'uc019'=>'USOC','uc111'=>'NOVICE',default=>'DISCOUNT'};
            if (!TransitionalBusinessRuntime::enabled($release,$config)
                || !TransitionalBusinessRuntime::payRequest($_SERVER))
                throw SifException::unavailable('Intranet discount release disabled');
        }
        try {
            $intranet = ConnectionFactory::makeLegacyIntranet($config);
            return self::fromDatabase($intranet, $actor, $scope, $action, (string) ($config['env'] ?? ''));
        } catch (\RuntimeException $error) {
            if ($error instanceof SifException) throw $error;
            throw SifException::unavailable('Intranet discount authorization is unavailable.');
        }
    }

    /** PDO boundary kept injectable for revoked-role and failed-query regressions. */
    public static function fromDatabase(PDO $intranet, array $actor, string $scope, string $action, string $environment): self
    {
        $permission = self::permissionFor($scope, $action);
        self::assertSignedActor($actor, $permission);
        try {
            $identity = $intranet->query('SELECT DATABASE()');
            if ($identity === false) throw SifException::unavailable('Intranet database identity unreadable.');
            $expected = match ($environment) {
                'development' => 'intra_dev',
                'test' => 'sif_test_uc001_identity_intra',
                'preproduction', 'production' => $environment===getenv('SIF_ENV')
                    && TransitionalBusinessRuntime::enabled(match($scope){'uc019'=>'USOC','uc111'=>'NOVICE',default=>'DISCOUNT'})
                    ? TransitionalBusinessRuntime::schema('intranet')
                    : throw SifException::forbidden('Intranet discount release disabled'),
                default => throw SifException::forbidden('Intranet discount ACL is outside isolated DEV/TEST.'),
            };
            if ($identity->fetchColumn() !== $expected) {
                throw SifException::forbidden('Intranet discount database does not match the environment.');
            }
            // Do not retrieve the credential. An account with no usable login
            // cannot acquire staff authority merely through a signed actor name.
            $users = self::rows($intranet,
                "SELECT ROLS, CASE WHEN PASSWORD IS NOT NULL AND PASSWORD <> '' THEN 1 ELSE 0 END AS LOGIN_ENABLED "
                . 'FROM usuaris WHERE BINARY USUARI = BINARY ? LIMIT 2', [(string) $actor['actor_id']]);
            if (count($users) !== 1 || !is_array($users[0])
                || !in_array($users[0]['LOGIN_ENABLED'] ?? null, [1, '1'], true)) {
                throw SifException::forbidden('Intranet discount actor is absent, ambiguous or disabled.');
            }
            $roles = self::parseRoles($users[0]['ROLS'] ?? null);
            $routes = self::rows($intranet,
                'SELECT ROLS_VISUALITZAR, ROLS_EDITAR FROM apartats '
                . 'WHERE BINARY URL = BINARY ? LIMIT 2', [self::ROUTE]);
            if (count($routes) !== 1 || !is_array($routes[0])) {
                throw SifException::forbidden('Intranet discount section policy is absent or ambiguous.');
            }
            $view = self::parseRoles($routes[0]['ROLS_VISUALITZAR'] ?? null);
            if (array_intersect($roles, $view) === []
                || ($permission === 'WRITE' && array_intersect($roles,
                    self::parseRoles($routes[0]['ROLS_EDITAR'] ?? null)) === [])) {
                throw SifException::forbidden('Current Intranet discount section permission denied.');
            }
            return new self($permission, $roles, $scope, (string) $actor['actor_id'], $action);
        } catch (\PDOException $error) {
            throw SifException::unavailable('Intranet discount authorization lookup failed.');
        }
    }

    /** True current DB roles, without transport assertions, for business journals. */
    public function currentRoles(): array { return $this->currentRoles; }

    /**
     * Staff rights come from a live, independently verified intra_dev ACL, not
     * a second per-expedient grant. The verified assertion is bound to its actor
     * and exact endpoint scope; WEB/CLI cannot construct this authority.
     */
    public function permitsEvidenceAction(string $actor, string $action): bool
    {
        if (!hash_equals($this->actorId, $actor)) return false;
        return match ($action) {
            'READ_EVIDENCE' => in_array($this->scope, ['uc116', 'uc116-queue'], true),
            'DECIDE_DISCOUNT' => $this->scope === 'uc116' && $this->permission === 'WRITE',
            default => false,
        };
    }

    /** Projection endpoints independently authenticate and re-read apartats. */
    public function permitsProjectionAction(string $actor, string $action): bool
    {
        if (!hash_equals($this->actorId, $actor)) return false;
        if ($this->scope === 'uc116') {
            // Payment-access is a UC116 WRITE operation, not a wildcard for price.
            return $this->permission === 'WRITE' && $this->verifiedAction === 'payment-access'
                && $action === 'reconcile-notification';
        }
        return $this->scope === 'uc020b-projection'
            && $this->verifiedAction === $action
            && self::supports('uc020b-projection', $action)
            && (self::permissionFor('uc020b-projection', $action) === 'READ'
                || $this->permission === 'WRITE');
    }

    /** Read-only availability projection; the actual operation rechecks its ACL. */
    public function permitsPreparedProjection(string $actor, string $action): bool
    {
        return hash_equals($this->actorId, $actor)
            && $this->scope === 'uc116' && $this->verifiedAction === 'prepare-enrollment'
            && $this->permission === 'WRITE'
            && self::supports('uc020b-projection', $action);
    }

    /** No purge or grant-administration authority is inherited from this section. */
    public function evidenceRolesByAction(): array
    {
        return [
            'READ_EVIDENCE' => [self::READ_ASSERTION],
            'SUBMIT_EVIDENCE' => $this->permission === 'WRITE' ? [self::WRITE_ASSERTION] : [],
            'DECIDE_DISCOUNT' => $this->permission === 'WRITE' ? [self::WRITE_ASSERTION] : [],
        ];
    }

    public function intakeRoles(): array
    {
        if ($this->permission !== 'WRITE') throw SifException::forbidden('Discount intake requires current edit permission.');
        return [self::WRITE_ASSERTION];
    }

    /** Grant codes remain configured independently and are checked per case. */
    public function projectionRolesByAction(array $grantCodes): array
    {
        $result = [];
        foreach ($grantCodes as $action => $_code) {
            // A historical configured grant may retain acknowledge metadata.
            // The HTTP action allowlist above still rejects that retired phase.
            $permission = $action === 'acknowledge' ? 'WRITE'
                : self::permissionFor('uc020b-projection', (string) $action);
            $result[$action] = [$permission === 'READ' ? self::READ_ASSERTION : self::WRITE_ASSERTION];
        }
        return $result;
    }

    private static function assertSignedActor(array $actor, string $permission): void
    {
        $id = $actor['actor_id'] ?? null;
        $roles = $actor['roles'] ?? null;
        if (($actor['source_channel'] ?? null) !== 'INTERNAL_API'
            || !is_string($id) || $id === '' || trim($id) !== $id || strlen($id) > 120
            || preg_match('/[\x00-\x1f\x7f]/', $id) === 1
            || !is_array($roles) || !in_array(self::READ_ASSERTION, $roles, true)
            || ($permission === 'WRITE' && !in_array(self::WRITE_ASSERTION, $roles, true))) {
            throw SifException::forbidden('Authenticated Intranet discount assertion required.');
        }
    }

    private static function rows(PDO $db, string $sql, array $params): array
    {
        $query = $db->prepare($sql);
        if ($query === false || $query->execute($params) !== true) {
            throw SifException::unavailable('Intranet discount policy lookup failed.');
        }
        $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) > 2) {
            throw SifException::unavailable('Intranet discount policy lookup inconsistent.');
        }
        return $rows;
    }

    private static function parseRoles(mixed $raw): array
    {
        if (!is_string($raw) || strlen($raw) > 4096) {
            throw SifException::forbidden('Intranet discount ACL has an invalid role list.');
        }
        $roles = [];
        foreach (explode('|', $raw) as $part) {
            $role = trim($part);
            if ($role === '') continue; // Historical trailing separator grants nothing.
            if (preg_match('/^(0|[1-9][0-9]{0,9})$/D', $role) !== 1 || (float) $role > 2147483647) {
                throw SifException::forbidden('Intranet discount ACL has an invalid role.');
            }
            $roles[$role] = $role;
        }
        return array_values($roles);
    }
}
