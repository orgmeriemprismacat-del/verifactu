<?php

declare(strict_types=1);

// Real read-only recipient guard with PDO fixtures. Never resolves or sends mail.
require __DIR__ . '/bootstrap.php';

final class Uc111RecipientRows extends PDOStatement
{
    public function __construct(private array $rows) {}
    public function execute(?array $params = null): bool
    {
        if ($params !== ['22222222-2222-4222-8222-222222222222', '11111111-1111-4111-8111-111111111111']) {
            throw new RuntimeException('Recipient lookup context was not bound');
        }
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
}
final class Uc111RecipientPdo extends PDO
{
    public int $reads = 0;
    public function __construct(private array $rows, private bool $fail = false) {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->reads++;
        if (!str_starts_with(ltrim($query), 'SELECT')
            || !str_contains($query, "dv.DISCOUNT_TYPE = 'NOVICE_TEACHER'")
            || !str_contains($query, "cp.PARTY_ROLE = 'PARTICIPANT'")) {
            throw new RuntimeException('Recipient evidence query changed');
        }
        if ($this->fail) throw new PDOException('Synthetic evidence outage');
        return new Uc111RecipientRows($this->rows);
    }
    public function exec(string $statement): int|false { throw new RuntimeException('Writes forbidden'); }
}

$notification = '11111111-1111-4111-8111-111111111111';
$attempt = '22222222-2222-4222-8222-222222222222';
$operation = '33333333-3333-4333-8333-333333333333';
$hash = hash('sha256', 'synthetic@example.test');
$payload = ['source_type' => 'CURS', 'course_code' => 'JASOM', 'inscription_id' => 7,
    'decision' => 'VALIDATED', 'recipient_resolution' => 'LEGACY_JASOM_EMAIL_HASH',
    'contains_secret_or_code' => false];
$row = ['UUID_NOTIFICATION' => $notification, 'NOTIFICATION_STATUS' => 'SENDING',
    'RECIPIENT_TYPE' => 'ALUMNE', 'RECIPIENT_HASH' => $hash,
    'IDEMPOTENCY_KEY' => 'NOTIFY|UC111|DECISION|' . $operation . '|ALUMNE',
    'TEMPLATE_CODE' => 'NOVICE_DECISION_VALIDATED_ALUMNE', 'TEMPLATE_VERSION' => 'v1',
    'CORRELATION_ID' => 'NOVICE|DECISION|' . $operation, 'PAYLOAD_JSON' => json_encode($payload),
    'ATTEMPT_STATUS' => 'SENDING', 'UUID_OPERATION' => $operation, 'ID_INSC' => 7,
    'DESIRED_VALIDAT' => 1, 'JOURNAL_STATE' => 'OUTBOX_QUEUED',
    'STUDENT_UUID_NOTIFICATION' => $notification, 'SECRETARY_UUID_NOTIFICATION' => $notification,
    'STUDENT_RECIPIENT_HASH' => $hash, 'SECRETARY_RECIPIENT_HASH' => $hash,
    'SOURCE_TYPE' => 'CURS', 'SOURCE_ID' => '7', 'PRODUCT_TYPE' => 'CURS', 'PRODUCT_CODE' => 'JASOM',
    'OPERATION_STATUS' => 'INVOICED', 'DECISION_STATUS' => 'VALIDATED',
    'SUBJECT_PARTY_KEY' => 'synthetic-party', 'PARTY_KEY' => 'synthetic-party', 'NIF_CIF' => 'SYNTHETIC'];
$secretary = array_replace($row, ['RECIPIENT_TYPE' => 'SECRETARIA',
    'IDEMPOTENCY_KEY' => 'NOTIFY|UC111|DECISION|' . $operation . '|SECRETARIA',
    'TEMPLATE_CODE' => 'NOVICE_DECISION_VALIDATED_SECRETARIA',
    'PAYLOAD_JSON' => json_encode(array_replace($payload, ['recipient_resolution' => 'CONFIGURED_SECRETARY_EMAIL_HASH']))]);
$cases = [
    'student address normalized and frozen' => [[$row], ' SYNTHETIC@EXAMPLE.TEST ', 0, false],
    'secretary role uses frozen hash and template' => [[$secretary], 'synthetic@example.test', 0, false],
    'different recipient blocked' => [[$row], 'other@example.test', 409, false],
    'journal under review blocked' => [[array_replace($row, ['JOURNAL_STATE' => 'REVIEW_REQUIRED'])], 'synthetic@example.test', 409, false],
    'failed delivery attempt blocked' => [[array_replace($row, ['ATTEMPT_STATUS' => 'FAILED'])], 'synthetic@example.test', 409, false],
    'changed SIF decision blocked' => [[array_replace($row, ['DECISION_STATUS' => 'REJECTED'])], 'synthetic@example.test', 409, false],
    'participant drift blocked' => [[array_replace($row, ['PARTY_KEY' => 'other'])], 'synthetic@example.test', 409, false],
    'extra recipient payload field blocked' => [[array_replace($row, ['PAYLOAD_JSON' => json_encode($payload + ['alternate_recipient' => 'other@example.test'])])], 'synthetic@example.test', 409, false],
    'notification journal binding mismatch blocked' => [[array_replace($row, ['STUDENT_UUID_NOTIFICATION' => $attempt])], 'synthetic@example.test', 409, false],
    'missing evidence blocked' => [[], 'synthetic@example.test', 409, false],
    'ambiguous evidence blocked' => [[$row, $row], 'synthetic@example.test', 409, false],
    'SQL outage fails closed' => [[$row], 'synthetic@example.test', 503, true],
    'invalid address rejected before evidence lookup' => [[$row], 'invalid', 422, false],
];
$passed = 0;
foreach ($cases as $label => [$rows, $address, $status, $fail]) {
    $db = new Uc111RecipientPdo($rows, $fail);
    try {
        $actual = (new Prisma\Sif\Service\NoviceSecretarySmtpRecipientGuard())
            ->authorize($db, $notification, $attempt, $address);
        if ($status !== 0 || $actual !== 'synthetic@example.test') throw new RuntimeException('Unexpected authorization');
        $passed++;
        echo '[PASS] ', $label, PHP_EOL;
    } catch (Prisma\Sif\Exception\SifException $error) {
        if ($status !== 0 && $error->getCode() === $status && ($status !== 422 || $db->reads === 0)) {
            $passed++;
            echo '[PASS] ', $label, PHP_EOL;
        } else { echo '[FAIL] ', $label, ': status ', $error->getCode(), PHP_EOL; }
    } catch (Throwable $error) { echo '[FAIL] ', $label, ': ', $error->getMessage(), PHP_EOL; }
}
echo "UC111 recipient guard: {$passed}/", count($cases), " passed; no SMTP", PHP_EOL;
exit($passed === count($cases) ? 0 : 1);
