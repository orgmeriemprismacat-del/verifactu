<?php
// Isolated repository doubles: the callback service, audit repository, gateway,
// context factory and transaction runner under test are the production classes.
namespace Prisma\Sif\Repository {
    final class RedsysPaymentIntentRepository {
        public function findByDsOrder(...$args): ?array { return $GLOBALS['callback_case']['intent']; }
        public function markReviewByDsOrder(\PDO $db, ...$args): void { $db->business[] = 'review'; }
    }
    final class RedsysNotificationRepository {
        public function findByDsOrder(...$args): ?array { return $GLOBALS['callback_case']['existing']; }
        public function recordReceived(\PDO $db, $order, $idpag, $amount, $response, $valid, $raw, $status): array {
            if ($GLOBALS['callback_case']['conflict']) { throw \Prisma\Sif\Exception\SifException::conflict('fixture conflict'); }
            if (!$GLOBALS['callback_case']['duplicate']) { $db->business[] = 'notification'; }
            return ['notification_id' => 1, 'duplicate' => $GLOBALS['callback_case']['duplicate'], 'ds_order' => $order, 'status' => $status];
        }
    }
    final class RedsysCallbackQueueRepository {
        public function findByNotificationId(...$args): ?array { return $GLOBALS['callback_case']['job']; }
        public function enqueue(\PDO $db, ...$args): array { $db->business[] = 'queue'; return ['STATUS' => 'PENDING', 'UUID_JOB' => 'job']; }
    }
    final class IncidentRepository {
        public function openDetailedWithJournal(\PDO $db, ...$args): void { $db->business[] = 'incident'; }
        public function open(\PDO $db, ...$args): void { $db->business[] = 'incident'; }
    }
}
namespace Prisma\Sif\Tests\Support {
    final class CallbackAuditPdo extends \PDO {
        public array $business = [], $events = [], $activeAtInsert = [], $calls = [];
        public bool $failCommit = false; private bool $active = false; private array $snapshot = [];
        public function __construct() {}
        public function inTransaction(): bool { return $this->active; }
        public function beginTransaction(): bool {
            if ($this->active) { throw new \RuntimeException('Nested BEGIN'); }
            $this->snapshot = [$this->business, $this->events, $this->activeAtInsert];
            $this->active = true; $this->calls[] = 'begin'; return true;
        }
        public function commit(): bool {
            $this->calls[] = 'commit'; if ($this->failCommit) { return false; }
            $this->active = false; return true;
        }
        public function rollBack(): bool {
            [$this->business, $this->events, $this->activeAtInsert] = $this->snapshot;
            $this->active = false; $this->calls[] = 'rollback'; return true;
        }
        public function prepare(string $query, array $options = []): \PDOStatement|false {
            return new class($this, $query) extends \PDOStatement {
                public function __construct(private CallbackAuditPdo $db, private string $query) {}
                public function execute(?array $params = null): bool {
                    if (!preg_match('/INSERT INTO payment_action_event\s*\((.*?)\)\s*VALUES/s', $this->query, $m)) { throw new \RuntimeException('Unexpected SQL'); }
                    $this->db->events[] = array_combine(array_map('trim', explode(',', $m[1])), $params);
                    $this->db->activeAtInsert[] = $this->db->inTransaction(); return true;
                }
            };
        }
    }
    final class CallbackAuditFaultWriter implements \Prisma\Sif\Repository\PaymentActionEventWriter {
        public int $calls = 0;
        public function __construct(private array $failAt) {}
        public function append(\PDO $db, array $event): string {
            ++$this->calls;
            if (in_array($this->calls, $this->failAt, true)) {
                throw new \DomainException($this->calls === 2 ? 'terminal audit unavailable' : 'audit unavailable');
            }
            return (new \Prisma\Sif\Repository\PaymentActionEventRepository(new \Prisma\Sif\Domain\UuidGenerator()))->append($db, $event);
        }
    }
}
