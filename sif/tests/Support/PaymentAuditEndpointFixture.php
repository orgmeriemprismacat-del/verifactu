<?php
// Endpoint-only doubles. Production audit/context/transaction classes stay real.
namespace Prisma\Sif\Database {
    final class ConnectionFactory { public static function make(array $config): \PDO { return $GLOBALS['audit_fixture_db']; } }
}
namespace Prisma\Sif\Domain { final class PaymentStatusCalculator {} }
namespace Prisma\Sif\Repository {
    final class InternalApiRequestRepository {}
    final class PaymentRepository { public function __construct(...$args) {} }
    final class EnrollmentFundMovementRepository { public function __construct(...$args) {} }
    final class TpvReconciliationRepository { public function __construct(...$args) {} }
    final class ManualPaymentInvoiceRepository {}
    final class CreditBalanceRepository { public function __construct(...$args) {} }
}
namespace Prisma\Sif\Service {
    final class InternalApiAuthenticator {
        public function __construct(...$args) {}
        public function authenticate(...$args): array { return $GLOBALS['audit_fixture_actor']; }
    }
    final class PaymentPayloadValidator {}
    final class CreditBalancePayloadBuilder {}
    final class BankReceiptPaymentService {
        public function __construct(...$args) {}
        public function register(\PDO $db, array $payload): array {
            $db->balance = 10; return ['ok' => true, 'uuid_payment' => '22222222-2222-4222-8222-222222222222'];
        }
    }
    final class CreditBalanceService {
        public function __construct(...$args) {}
        public function applyCreditByUuidInTransaction(\PDO $db, ...$args): array {
            $db->balance = 15; return ['ok' => true, 'uuid_payment' => '22222222-2222-4222-8222-222222222222'];
        }
    }
    final class PaymentRegistrationReceiptGuard { public function assertPresent(array $payload): void {} }
    final class PaymentOutcomeMapper {
        public function success(array $result): string { return 'SUCCESS'; }
        public function failure(\Throwable $error): string { return 'FAILED'; }
        public function status(\Throwable $error): int { return $error->getCode() >= 400 ? $error->getCode() : 500; }
        public function publicMessage(\Throwable $error): string { return 'fixture failure'; }
    }
    final class PaymentEnrollmentFundAllocationService {
        public function __construct(...$args) {}
        public function assertAttributionContract(...$args): void {}
        public function allocate(...$args): array { return []; }
    }
    final class InstallmentEnrollmentFundAllocationService {
        public function __construct(...$args) {}
        public function allocate(...$args): array { return []; }
    }
    final class PaymentService {
        public function __construct(...$args) {}
        public function registerPaymentInTransaction(\PDO $db, array $payload): array {
            $db->balance = 10;
            return ['ok' => true, 'uuid_payment' => '22222222-2222-4222-8222-222222222222'];
        }
    }
    final class TpvReconciliationService {
        public function __construct(private \Prisma\Sif\Database\TransactionRunner $runner, ...$args) {}
        public function reconcile(...$args): array {
            if ($GLOBALS['audit_fixture_service_failure']) { throw \Prisma\Sif\Exception\SifException::validation('invalid fixture'); }
            return $this->runner->run(static function (\PDO $db): array {
                $db->balance = 20;
                return ['ok' => true, 'uuid_run' => '33333333-3333-4333-8333-333333333333',
                    'status' => 'COMPLETED', 'idempotency_reused' => $GLOBALS['audit_fixture_reused'],
                    'items' => ['bank fixture data must not enter audit']];
            });
        }
    }
}
namespace Prisma\Sif\Http {
    final class JsonResponse {
        public static function send(array $result, int $status = 200): void { $GLOBALS['audit_fixture_response'] = [$status, $result]; }
        public static function fromThrowable(\Throwable $error): void { self::send(['ok' => false], $error->getCode() >= 400 ? $error->getCode() : 500); }
    }
}
namespace Prisma\Sif\Tests\Support {
    final class AuditEndpointInput {
        public $context; private int $offset = 0;
        public function stream_open($path, $mode, $options, &$opened): bool { return true; }
        public function stream_read($count): string { $part = substr($GLOBALS['audit_fixture_raw'], $this->offset, $count); $this->offset += strlen($part); return $part; }
        public function stream_eof(): bool { return $this->offset >= strlen($GLOBALS['audit_fixture_raw']); }
        public function stream_stat(): array { return []; }
    }
    final class AuditEndpointPdo extends \PDO {
        public array $events = [], $transactions = []; public int $balance = 0;
        public bool $failTerminal = false; private bool $active = false; private array $snapshot = [];
        public function __construct() {}
        public function beginTransaction(): bool {
            if ($this->active) { throw new \RuntimeException('Nested BEGIN'); }
            $this->active = true; $this->transactions[] = 'begin'; $this->snapshot = [$this->balance, $this->events]; return true;
        }
        public function commit(): bool { $this->active = false; $this->transactions[] = 'commit'; return true; }
        public function rollBack(): bool { [$this->balance, $this->events] = $this->snapshot; $this->active = false; $this->transactions[] = 'rollback'; return true; }
        public function inTransaction(): bool { return $this->active; }
        public function prepare(string $query, array $options = []): \PDOStatement|false {
            return new class($this, $query) extends \PDOStatement {
                public function __construct(private AuditEndpointPdo $db, private string $query) {}
                public function execute(?array $params = null): bool {
                    if (str_starts_with($this->query, 'SELECT')) { return true; }
                    if (!preg_match('/INSERT INTO payment_action_event\s*\((.*?)\)\s*VALUES/s', $this->query, $m)) { throw new \RuntimeException('Unexpected SQL'); }
                    $row = array_combine(array_map('trim', explode(',', $m[1])), $params);
                    if ($this->db->failTerminal && $row['RESULT'] === 'SUCCEEDED') { throw new \RuntimeException('terminal insert unavailable'); }
                    $this->db->events[] = $row; return true;
                }
                public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array { return []; }
            };
        }
    }
}
