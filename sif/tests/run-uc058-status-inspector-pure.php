<?php

declare(strict_types=1);

// Pure test with synthetic PDO statements. No MySQL, SMTP, secrets or writes.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\NotificationOutboxStatusInspector;

final class Uc058StatusStubStatement extends PDOStatement
{
    public function __construct(
        private array $rows,
        private string $expectedUuid
    ) {
    }

    public function execute(?array $params = null): bool
    {
        if ($params !== [$this->expectedUuid]) {
            throw new RuntimeException('Unbound or unexpected notification identity');
        }
        return true;
    }

    public function fetch(
        int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        return $this->rows[0] ?? false;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->rows;
    }
}

final class Uc058StatusStubDb extends PDO
{
    public array $queries = [];
    public function __construct(
        private string $uuid,
        private ?array $row,
        private array $attempts
    ) {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_starts_with(strtoupper(ltrim($query)), 'SELECT ')
            || preg_match('/\b(?:UPDATE|INSERT|DELETE|FOR\s+UPDATE)\b/i', $query)) {
            throw new RuntimeException('Outbox inspection must be read-only');
        }
        $this->queries[] = $query;
        return new Uc058StatusStubStatement(
            count($this->queries) === 1
                ? ($this->row === null ? [] : [$this->row]) : $this->attempts,
            $this->uuid
        );
    }

    public function exec(string $statement): int|false
    {
        throw new RuntimeException('No writes or connection session changes');
    }
}

function uc058Assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$uuid = '11111111-1111-4111-8111-111111111111';
$source = [
    'UUID_NOTIFICATION' => $uuid,
    'TEMPLATE_CODE' => 'COURSE_PAYMENT_CONFIRMED',
    'TEMPLATE_VERSION' => 'v1',
    'STATUS' => 'SENDING',
    'CREATED_AT' => '2026-10-16 12:00:00.000000',
    'NEXT_ATTEMPT_AT' => null,
    'SENT_AT' => null,
    'CANCELLED_AT' => null,
    'CANCEL_REASON' => null,
];
$attempt = [
    'UUID_DELIVERY_ATTEMPT' => '22222222-2222-4222-8222-222222222222',
    'ATTEMPT_NO' => 1,
    'CHANNEL' => 'SMTP',
    'STATUS' => 'SENDING',
    'ERROR_CODE' => null,
    'STARTED_AT' => '2026-10-16 12:01:00.000000',
    'FINISHED_AT' => null,
    'PROVIDER_REF_PRESENT' => 1,
];
$reader = new NotificationOutboxStatusInspector();
$db = new Uc058StatusStubDb($uuid, $source, [$attempt]);
$result = $reader->inspect($db, $uuid);
uc058Assert($result['disposition'] === 'AMBIGUOUS_IN_FLIGHT_REQUIRES_REVIEW', 'SENDING ambiguity');
uc058Assert($result['requires_manual_review'] === true, 'Must require manual review');
uc058Assert($result['recent_attempts'][0]['provider_reference_present'] === true, 'Only provider presence');
uc058Assert($result['read_only'] && !$result['consistent_snapshot'], 'Observation limitations');
uc058Assert(count($db->queries) === 2 && str_contains($db->queries[1], 'LIMIT 5'), 'Bounded SELECT only');

$json = json_encode($result, JSON_THROW_ON_ERROR);
foreach (['PAYLOAD_JSON', 'RECIPIENT_HASH', 'PROVIDER_REF', 'synthetic@example.test'] as $secret) {
    uc058Assert(!str_contains($json, $secret), 'Sensitive field leaked');
}
foreach ([
    'PENDING' => ['PENDING_NOT_YET_DELIVERED', false],
    'SENT' => ['CHANNEL_ACCEPTED_NOT_RECIPIENT_CONFIRMED', false],
    'FAILED' => ['FAILED_REQUIRES_REVIEW', true],
    'CANCELLED' => ['CANCELLED_OBSOLETE', false],
    'OTHER' => ['UNKNOWN_STATUS_REQUIRES_REVIEW', true],
] as $status => [$disposition, $review]) {
    uc058Assert(NotificationOutboxStatusInspector::disposition($status) === $disposition, $status . ' disposition');
    uc058Assert(NotificationOutboxStatusInspector::requiresManualReview($status) === $review, $status . ' review');
}
uc058Assert(!str_contains(
    NotificationOutboxStatusInspector::disposition('SENT'), 'SMTP'
), 'Generic outbox SENT must not assert SMTP delivery');
uc058Assert(!$reader->validUuid('not-a-uuid') && $reader->validUuid($uuid), 'UUID validation');
uc058Assert($reader->inspect(new Uc058StatusStubDb($uuid, null, []), $uuid) === null, 'Unknown UUID');
echo "UC058 read-only outbox inspector pure PASS\n";
