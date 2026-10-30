<?php
declare(strict_types=1);

// Run real consumer orchestration through the real CaseAccess authorizer. Other
// identity/evidence/coordination boundaries are deterministic test doubles.
// A sentinel immediately after authorization prevents every money/mail effect.
namespace Prisma\Sif\Repository {
    final class EnrollmentPaymentFlowLockRepository {
        public function lockInscription(\PDO $db, int $id): void {
            if (!$db->inTransaction() || $id !== 42) throw new \LogicException('Unexpected flow lock');
        }
    }
}
namespace Prisma\Sif\Service {
    final class DiscountEvidencePrivateStorage {}
    final class LateDiscountPayerIdentity {
        public static function forAdministration(\PDO $db, string $id): self {
            if ($id !== 'test-identity-binding') throw new \DomainException('Unexpected identity');
            return new self();
        }
        public function bindingId(): string { return 'test-identity-binding'; }
        public function lockCurrent(\PDO $db): array { return []; }
        public function assertControlsPayerKey(string $key): void {
            if ($key !== 'TEST-PAYER') throw new \DomainException('Unexpected payer');
        }
    }
    final class LateDiscountPostpaymentRequestEvidenceReader {
        public function inspect(\PDO $db, string $request, int $id, string $payment): array {
            $claim = $GLOBALS['uc090_consumer_access_claim'];
            if (!$db->inTransaction() || $request !== $claim['request_id']
                || $id !== $claim['id_insc'] || $payment !== $claim['uuid_payment']) {
                throw new \DomainException('Unexpected locked intake');
            }
            return $claim;
        }
    }
    final class LateDiscountFamilyPayerChoiceJournal {
        public function view(mixed ...$args): never { throw new \Uc090AfterRealAccess(); }
    }
}
namespace {
require dirname(__DIR__, 2) . '/src/autoload.php';

use Prisma\Sif\Service\DiscountEvidencePrivateStorage;
use Prisma\Sif\Service\LateDiscountFamilyCreditSettlementService;
use Prisma\Sif\Service\LateDiscountFamilyAttestedRefundSettlementService;
use Prisma\Sif\Service\LateDiscountFamilyNotificationContactService;
use Prisma\Sif\Service\LateDiscountFamilyNotificationReconciliationService;

final class Uc090AfterRealAccess extends RuntimeException {}
final class Uc090ConsumerAccessPdo extends PDO
{
    public bool $active = false;
    public int $writes = 0;
    public array $grant = [];
    public array $grantParameters = [];
    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
    public function beginTransaction(): bool { $this->active = true; return true; }
    public function rollBack(): bool { $this->active = false; return true; }
    public function commit(): bool { throw new LogicException('This regression must stop before effects'); }
    public function exec(string $statement): int|false {
        ++$this->writes; throw new LogicException('No database writes in consumer authorization regression');
    }
    public function prepare(string $query, array $options = []): PDOStatement|false {
        if (!str_starts_with($query, 'SELECT ')) {
            ++$this->writes; throw new LogicException('Unexpected non-SELECT consumer SQL');
        }
        return new Uc090ConsumerAccessStatement($this, $query);
    }
}
final class Uc090ConsumerAccessStatement extends PDOStatement
{
    private array $rows = [];
    public function __construct(private Uc090ConsumerAccessPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool {
        $claim = $GLOBALS['uc090_consumer_access_claim'];
        $this->rows = [];
        if (str_contains($this->sql, 'FROM uc090_family_notification_contact ')) {
            throw new Uc090AfterRealAccess();
        } elseif (str_contains($this->sql, 'FROM uc090_family_payer_case ')) {
            $this->rows = [[
                'CASE_ID' => 'UC090.FAMILY.' . str_repeat('c', 64), 'ID_INSC' => '42',
                'IDENTITY_BINDING_ID' => 'test-identity-binding', 'PAYER_PARTY_KEY' => 'TEST-PAYER',
                'REQUEST_ID' => $claim['request_id'], 'STATUS' => 'CHOICE_RECORDED_PENDING_SETTLEMENT',
            ]];
        } elseif (str_contains($this->sql, 'FROM factura_linia fl1 ')) {
            $this->rows = [];
        } elseif (str_contains($this->sql, 'FROM uc090_postpayment_request ')) {
            $this->rows = [[
                'REQUEST_ID' => $claim['request_id'], 'SOURCE_REF' => $claim['source_ref'],
                'SOURCE_HASH' => $claim['source_fingerprint'], 'ID_INSC' => '42',
                'UUID_PAYMENT' => $claim['uuid_payment'], 'REQUESTED_DISCOUNT_TYPE' => '5',
                'STATUS' => 'PENDING_COMMERCIAL_REVIEW',
            ]];
        } elseif (str_contains($this->sql, 'FROM uc090_postpayment_reviewer_grant ')) {
            if (!str_contains($this->sql, 'REVOKED_AT IS NULL AND EXPIRES_AT>UTC_TIMESTAMP()')
                || !str_contains($this->sql, 'FOR UPDATE')) throw new LogicException('Live locked grant required');
            $this->db->grantParameters[] = $params;
            $g = $this->db->grant;
            if ($g !== [] && $params[0] === $g['REQUEST_ID'] && $params[1] === $g['ACTOR_ID']
                && $params[2] === $g['ACTION_CODE'] && $g['REVOKED_AT'] === null
                && $g['EXPIRES_AT'] > gmdate('Y-m-d H:i:s')) $this->rows = [$g];
        } else throw new LogicException('Unexpected consumer SQL');
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
}

$GLOBALS['uc090_consumer_access_claim'] = [
    'request_id' => '44444444-4444-4444-8444-444444444444',
    'source_ref' => 'UC090.REQUEST.' . str_repeat('b', 64),
    'source_fingerprint' => str_repeat('a', 64), 'id_insc' => 42,
    'uuid_payment' => '11111111-1111-4111-8111-111111111111',
    'requested_discount_type' => 5, 'status' => 'PENDING_COMMERCIAL_REVIEW',
];
$flags = [
    'SIF_ENV' => 'development', 'SIF_UC090_FAMILY_CREDIT_SETTLEMENT_DEV_ENABLED' => '1',
    'SIF_UC090_FAMILY_REFUND_SETTLEMENT_DEV_ENABLED' => '1',
    'SIF_UC090_FAMILY_SETTLEMENT_PREVIEW_DEV_ENABLED' => '1',
    'SIF_UC090_FAMILY_NOTIFICATION_CONTACT_DEV_ENABLED' => '1',
    'SIF_UC090_FAMILY_NOTIFICATION_RECONCILIATION_DEV_ENABLED' => '1',
];
$prior = [];
foreach ($flags as $name => $value) { $prior[$name] = getenv($name); putenv($name . '=' . $value); }
$passed = 0;
try {
    $roles = ['UC090_REVIEWER'];
    $case = 'UC090.FAMILY.' . str_repeat('c', 64);
    $request = $GLOBALS['uc090_consumer_access_claim']['request_id'];
    $storage = new DiscountEvidencePrivateStorage();
    $consumers = [
        'UC090_SETTLE_FAMILY_CREDIT' => static fn($db) => [
            new LateDiscountFamilyCreditSettlementService($db, $storage, $roles),
            ['action' => 'status', 'case_id' => $case, 'request_id' => $request],
        ],
        'UC090_SETTLE_FAMILY_REFUND' => static fn($db) => [
            new LateDiscountFamilyAttestedRefundSettlementService($db, $storage, $roles, []),
            ['action' => 'status', 'case_id' => $case, 'request_id' => $request],
        ],
        'UC090_NOTIFY_FAMILY_PAYER' => static fn($db) => [
            new LateDiscountFamilyNotificationContactService($db, $storage, $roles, '/unused'),
            ['action' => 'status', 'case_id' => $case],
        ],
        'UC090_RECONCILE_FAMILY_NOTIFICATION' => static fn($db) => [
            new LateDiscountFamilyNotificationReconciliationService($db, $storage, $roles),
            ['action' => 'inspect', 'case_id' => $case],
        ],
    ];
    foreach ($consumers as $action => $factory) {
        foreach (['valid', 'absent', 'revoked', 'expired', 'foreign_actor', 'foreign_request', 'foreign_role'] as $fault) {
            $db = new Uc090ConsumerAccessPdo();
            $db->grant = [
                'REQUEST_ID' => $request, 'ACTOR_ID' => 'reviewer-A', 'ACTION_CODE' => $action,
                'GRANTED_BY' => 'independent-direction', 'REVOKED_AT' => null,
                'EXPIRES_AT' => '2099-12-31 23:59:59',
            ];
            $actor = ['actor_id' => 'reviewer-A', 'roles' => $roles];
            switch ($fault) {
                case 'absent': $db->grant = []; break;
                case 'revoked': $db->grant['REVOKED_AT'] = '2026-01-01 00:00:00'; break;
                case 'expired': $db->grant['EXPIRES_AT'] = '2000-01-01 00:00:00'; break;
                case 'foreign_actor': $db->grant['ACTOR_ID'] = 'reviewer-B'; break;
                case 'foreign_request': $db->grant['REQUEST_ID'] = '55555555-5555-4555-8555-555555555555'; break;
                case 'foreign_role': $actor['roles'] = ['UC116_READ']; break;
            }
            [$service, $input] = $factory($db);
            $observed = '';
            try { $service->run($actor, $input); }
            catch (Uc090AfterRealAccess) { $observed = 'AFTER_REAL_AUTHORIZATION'; }
            catch (DomainException $error) {
                $expected = $fault === 'foreign_role'
                    ? 'UC090 reviewer role has no approval authority.'
                    : 'UC090 case-specific approval grant absent or revoked.';
                if ($error->getMessage() !== $expected) throw $error;
                $observed = 'REAL_AUTHORIZATION_DENIED';
            }
            $expected = $fault === 'valid' ? 'AFTER_REAL_AUTHORIZATION' : 'REAL_AUTHORIZATION_DENIED';
            if ($observed !== $expected || $db->writes !== 0 || $db->inTransaction()) {
                throw new RuntimeException('Consumer access regression ' . $action . '/' . $fault);
            }
            if ($fault !== 'foreign_role' && ($db->grantParameters[0][2] ?? null) !== $action) {
                throw new RuntimeException('Consumer failed to request its exact action');
            }
            ++$passed;
        }
    }
} finally {
    foreach ($prior as $name => $value) putenv($value === false ? $name : $name . '=' . $value);
}
echo $passed . " PASS / 0 FAIL; four real consumers and real authorizer, simulated dependencies; stopped before effects\n";
}
