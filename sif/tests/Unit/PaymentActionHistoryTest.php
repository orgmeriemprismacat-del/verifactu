<?php
namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PaymentActionEventWriter;
use Prisma\Sif\Repository\PaymentActionHistoryRepository;
use Prisma\Sif\Service\PaymentActionHistoryService;
use Prisma\Sif\Tests\Support\Assert;

final class PaymentActionHistoryTest
{
    public function testUnauthorizedActorCannotQueryAndIsAudited(): void
    {
        foreach ([[], ['WRITER']] as $roles) {
            [$service, $db, $events] = self::fixture();
            Assert::throws(SifException::class, static fn () => $service->read(
                ['actor_id' => 'reader', 'roles' => $roles], ['AUDITOR'], ['correlation_id' => 'target'], []), 403);
            Assert::same([], $db->queries);
            Assert::same('ACCESS_DENIED', $events->events[0]['action']);
        }
    }
    public function testMissingRoleConfigurationDeniesEvenAnAuditor(): void
    {
        [$service, $db] = self::fixture();
        Assert::throws(SifException::class, static fn () => $service->read(self::actor(), [], ['correlation_id' => 'target'], []), 403);
        Assert::same([], $db->queries);
    }
    public function testSearchIsBoundedAndAuditsDistinctPayments(): void
    {
        [$service, $db, $events] = self::fixture();
        $db->rows = [['ID' => 30, 'UUID_PAYMENT' => 'payment-a'], ['ID' => 20, 'UUID_PAYMENT' => 'payment-a'], ['ID' => 10, 'UUID_PAYMENT' => 'payment-b']];
        $page = $service->read(self::actor(), ['AUDITOR'], ['correlation_id' => 'target', 'limit' => 2], []);
        Assert::same(2, count($page['events']));
        Assert::same(true, $page['has_more']);
        Assert::same(20, $page['next_before_id']);
        Assert::same(['SEARCH', 'VIEW'], array_column($events->events, 'action'));
        Assert::same('AUDITOR', $events->events[0]['actor_role']);
        Assert::same([true, true], $events->active);
        Assert::same(['begin', 'commit'], $db->transactions);
    }
    public function testExportIsAnAuditedMetadataPage(): void
    {
        [$service, $db, $events] = self::fixture();
        $db->rows = [['ID' => 1, 'UUID_PAYMENT' => 'payment-a']];
        $page = $service->read(self::actor(), ['AUDITOR'], ['correlation_id' => 'target'], [], true);
        Assert::same('JSON_PAGE', $page['format']);
        Assert::same(['EXPORT', 'EXPORT'], array_column($events->events, 'action'));
        Assert::same(false, str_contains($db->queries[0][0], 'CHANGESET_JSON'));
        Assert::same(false, str_contains($db->queries[0][0], 'PAYMENT_IDEMPOTENCY_KEY'));
    }
    public function testQueryValuesAreBoundAndCursorIsKeyset(): void
    {
        [$service, $db] = self::fixture();
        $needle = "' OR 1=1 --";
        $service->read(self::actor(), ['AUDITOR'], ['correlation_id' => $needle, 'before_id' => 80, 'limit' => 1], []);
        Assert::same([$needle, 80], $db->queries[0][1]);
        Assert::same(false, str_contains($db->queries[0][0], $needle));
        Assert::stringContainsString('AND ID < ?', $db->queries[0][0]);
        Assert::stringContainsString('LIMIT 2', $db->queries[0][0]);
    }
    public function testInvalidSelectorsAndBoundsNeverQuery(): void
    {
        foreach ([[], ['uuid_payment' => 'bad'], ['correlation_id' => ''],
            ['correlation_id' => str_repeat('x', 121)],
            ['correlation_id' => 'x', 'uuid_payment' => 'x'],
            ['correlation_id' => 'x', 'limit' => 101], ['correlation_id' => 'x', 'limit' => '2'],
            ['correlation_id' => 'x', 'before_id' => 0], ['correlation_id' => 'x', 'before_id' => 1.5]] as $criteria) {
            [$service, $db, $events] = self::fixture();
            Assert::throws(SifException::class, static fn () => $service->read(self::actor(), ['AUDITOR'], $criteria, []), 422);
            Assert::same([], $db->queries);
            Assert::same('VALIDATION_REJECTED', $events->events[0]['action']);
            Assert::same(['begin', 'rollback'], $db->transactions);
        }
    }
    public function testAuditFailureNeverReturnsReadData(): void
    {
        [$service, $db, $events] = self::fixture();
        $db->rows = [['ID' => 1, 'UUID_PAYMENT' => 'payment-a']]; $events->fail = true;
        $error = Assert::throws(\RuntimeException::class, static fn () => $service->read(self::actor(), ['AUDITOR'], ['correlation_id' => 'target'], []));
        Assert::same('history audit unavailable', $error->getMessage());
        Assert::same(['begin', 'rollback'], $db->transactions);
    }
    public function testPaymentSelectorBindsUuidAndEmptyPageStillRecordsSearch(): void
    {
        [$service, $db, $events] = self::fixture();
        $uuid = '11111111-1111-4111-8111-111111111111';
        $page = $service->read(self::actor(), ['AUDITOR'], ['uuid_payment' => $uuid], []);
        Assert::same([], $page['events']);
        Assert::same([$uuid], $db->queries[0][1]);
        Assert::stringContainsString('WHERE UUID_PAYMENT = ?', $db->queries[0][0]);
        Assert::same(['SEARCH'], array_column($events->events, 'action'));
        Assert::same(null, $events->events[0]['uuid_payment']);
    }
    public function testSilentQueryFailuresAreNotReportedAsAnEmptyPage(): void
    {
        foreach (['failPrepare', 'failExecute'] as $mode) {
            [$service, $db, $events] = self::fixture(); $db->$mode = true;
            Assert::throws(\RuntimeException::class, static fn () => $service->read(self::actor(), ['AUDITOR'], ['correlation_id' => 'target'], []));
            Assert::same(['begin', 'rollback'], $db->transactions);
            Assert::same('MARK_ERROR', $events->events[0]['action']);
        }
    }
    private static function actor(): array { return ['actor_id' => 'reader', 'roles' => ['AUDITOR']]; }
    private static function fixture(): array
    {
        $db = new HistoryPdo(); $events = new HistoryEvents();
        return [new PaymentActionHistoryService($db, $events, new PaymentActionHistoryRepository()), $db, $events];
    }
}
final class HistoryPdo extends \PDO
{
    public array $rows = [], $queries = [], $transactions = []; private bool $active = false;
    public bool $failPrepare = false, $failExecute = false;
    public function __construct() {}
    public function beginTransaction(): bool { $this->active = true; $this->transactions[] = 'begin'; return true; }
    public function commit(): bool { $this->active = false; $this->transactions[] = 'commit'; return true; }
    public function rollBack(): bool { $this->active = false; $this->transactions[] = 'rollback'; return true; }
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        if ($this->failPrepare) { return false; }
        return new class($this, $query) extends \PDOStatement {
            public function __construct(private HistoryPdo $db, private string $query) {}
            public function execute(?array $params = null): bool { $this->db->queries[] = [$this->query, $params]; return !$this->db->failExecute; }
            public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->db->rows; }
        };
    }
}
final class HistoryEvents implements PaymentActionEventWriter
{
    public array $events = [], $active = []; public bool $fail = false;
    public function append(\PDO $db, array $event): string
    {
        if ($this->fail) { throw new \RuntimeException('history audit unavailable'); }
        $this->events[] = $event; $this->active[] = $db->inTransaction(); return 'history-event';
    }
}
