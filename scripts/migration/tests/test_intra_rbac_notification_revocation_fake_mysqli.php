<?php

declare(strict_types=1);

/**
 * Synthetic, DB-free characterization of the EXISTING notification reader.
 * Run with php -n to avoid loading a real mysqli driver. No SQL is executed.
 * This test cannot approve RBAC backfill, grant privileges or prove MySQL E2E.
 */
if (extension_loaded('mysqli')) {
    fwrite(STDERR, "SKIP: run with php -n (the fake database must not shadow real mysqli)\n");
    exit(77);
}

final class FakeState
{
    /** @var array<int,list<string>> */
    public array $roleNamesByUser = [];
    public bool $charsetOk = true;
    public bool $prepareOk = true;
    public bool $bindOk = true;
    public bool $executeOk = true;
    public bool $bindResultOk = true;
    public ?int $failFetchAfter = null;
    public ?int $truncateFetchAfter = null;
    public int $closeCount = 0;
    /** @var list<string> */
    public array $queries = [];
}

// Define fake mysqli names only if the real extension is absent.
if (!extension_loaded('mysqli')) {
class mysqli
{
    public function __construct(public FakeState $state) {}
    public function set_charset(string $charset): bool
    {
        if ($charset !== 'utf8mb4') throw new RuntimeException('Invalid charset requested');
        return $this->state->charsetOk;
    }
    public function prepare(string $query): mysqli_stmt|false
    {
        if (!str_contains($query, 'intra_user_role ur')
            || !str_contains($query, 'JOIN rols r ON r.ID = ur.ROL_ID')
            || preg_match('/\b(INSERT|UPDATE|DELETE|GRANT|REVOKE)\b/i', $query)
            || !str_contains($query, 'CAST(UPPER(r.ROL) AS BINARY)')
            || !str_contains($query, 'OCTET_LENGTH(r.ROL) = CHAR_LENGTH(r.ROL)')) {
            // A query under the default accent-insensitive role collation
            // would be insufficient to enforce the PHP policy's exact names.
            throw new RuntimeException('Unexpected SQL in synthetic notification reader');
        }
        $this->state->queries[] = $query;
        if (!$this->state->prepareOk) return false;
        return new mysqli_stmt($this->state, $query);
    }
}

class mysqli_stmt
{
    private array $params = [];
    private array $rows = [];
    private int $index = 0;
    private array $bound = [];
    public int $errno = 0;

    public function __construct(private FakeState $state, private string $sql) {}

    public function bind_param(string $types, mixed &...$vars): bool
    {
        if (strlen($types) !== count($vars)) throw new RuntimeException('Bind shape mismatch');
        $this->params = array_values($vars);
        return $this->state->bindOk;
    }
    public function execute(): bool
    {
        if (!$this->state->executeOk) return false;
        $this->index = 0;
        $this->errno = 0;
        $this->rows = [];
        if (str_contains($this->sql, 'SELECT DISTINCT CAST(UPPER(r.ROL) AS BINARY)')) {
            $userId = $this->params[0] ?? null;
            foreach ($this->state->roleNamesByUser[$userId] ?? [] as $role) {
                $this->rows[] = strtoupper($role);
            }
        } elseif (str_contains($this->sql, 'SELECT DISTINCT u.ID')) {
            $selected = [];
            foreach ($this->state->roleNamesByUser as $id => $roles) {
                foreach ($roles as $role) {
                    if (in_array(strtoupper($role), $this->params, true)) {
                        $selected[$id] = true;
                        break;
                    }
                }
            }
            $this->rows = array_slice(array_keys($selected), 0, 101);
        } else {
            throw new RuntimeException('Unrecognized normalized RBAC query');
        }
        return true;
    }
    public function bind_result(mixed &...$vars): bool
    {
        foreach ($vars as &$var) $this->bound[] =& $var;
        return $this->state->bindResultOk;
    }
    public function fetch(): ?bool
    {
        if ($this->state->failFetchAfter !== null
            && $this->index >= $this->state->failFetchAfter) return false;
        if ($this->state->truncateFetchAfter !== null
            && $this->index >= $this->state->truncateFetchAfter) {
            $this->errno = 1265; // synthetic nonzero MySQL truncation error
            return null;
        }
        if (!array_key_exists($this->index, $this->rows)) return null;
        $this->bound[0] = $this->rows[$this->index++];
        return true;
    }
    public function close(): bool
    {
        $this->state->closeCount++;
        return true;
    }
}
}

require_once dirname(__DIR__, 3) . '/intranet/NotificationAudienceResolver.php';

$assertions = 0;
function check(bool $ok, string $reason): void
{
    global $assertions;
    ++$assertions;
    if (!$ok) {
        fwrite(STDERR, 'FAIL ' . $reason . PHP_EOL);
        exit(1);
    }
}
function expectDomain(callable $operation, string $reason): void
{
    try { $operation(); }
    catch (DomainException $e) { check(true, $reason); return; }
    check(false, $reason);
}
function expectRuntime(callable $operation, string $reason): void
{
    try { $operation(); }
    catch (RuntimeException $e) { check(true, $reason); return; }
    check(false, $reason);
}

$state = new FakeState();
$db = new mysqli($state);
$policy = ['SIF' => ['SECRETARIA'], 'WEB' => ['FACTURACIO'], 'INTRANET' => []];
check(NotificationAudienceResolver::parseRoleNames('secretaria, SECRETARIA, facturacio') ===
    ['SECRETARIA', 'FACTURACIO'], 'CANONICAL_ROLE_NAMES');

// No normalized membership = no authorization. Prior notifications never grant access.
check(NotificationAudienceResolver::allowedOriginsForUser($db, 7, $policy) === [],
    'EMPTY_NORMALIZED_GRANTS_DENY');
$state->roleNamesByUser[7] = ['secretaria'];
check(NotificationAudienceResolver::allowedOriginsForUser($db, 7, $policy) === ['SIF'],
    'SIF_ALLOWED_BY_NORMALIZED_ROLE');
check(NotificationAudienceResolver::usersWithRoles($db, ['SECRETARIA']) === [7],
    'RECIPIENT_SELECTS_CURRENT_ROLE');
$state->roleNamesByUser[9] = ['SECRETARÍA'];
check(NotificationAudienceResolver::allowedOriginsForUser($db, 9, $policy) === [],
    'ACCENTED_ROLE_DOES_NOT_MATCH_ASCII_POLICY');
check(NotificationAudienceResolver::usersWithRoles($db, ['SECRETARIA']) === [7],
    'ACCENTED_ROLE_NOT_SELECTED_AS_ASCII_RECIPIENT');
unset($state->roleNamesByUser[9]);

// Revoke on the simulated normalized membership, not a legacy user string.
$state->roleNamesByUser[7] = [];
check(NotificationAudienceResolver::allowedOriginsForUser($db, 7, $policy) === [],
    'REVOKED_ROLE_IMMEDIATE_DENY');
expectDomain(fn () => NotificationAudienceResolver::usersWithRoles($db, ['SECRETARIA']),
    'REVOKED_RECIPIENT_NOT_SELECTED');

$state->roleNamesByUser[7] = ['FACTURACIO'];
check(NotificationAudienceResolver::allowedOriginsForUser($db, 7, $policy) === ['WEB'],
    'SCOPE_NOT_INFERRED_FROM_OTHER_ROLE');
check(NotificationAudienceResolver::allowedOriginsForUser($db, 7,
    ['SIF' => [], 'WEB' => [], 'INTRANET' => []]) === [], 'EMPTY_CONFIG_DENY');
expectDomain(fn () => NotificationAudienceResolver::allowedOriginsForUser($db, 0, $policy),
    'INVALID_USER_DENIED');
expectDomain(fn () => NotificationAudienceResolver::allowedOriginsForUser($db, 7,
    ['UNKNOWN' => ['FACTURACIO']]), 'UNKNOWN_ORIGIN_DENIED');
expectDomain(fn () => NotificationAudienceResolver::allowedOriginsForUser($db, 7,
    ['SIF' => ['facturacio']]), 'NONCANONICAL_CONFIG_DENIED');
expectDomain(fn () => NotificationAudienceResolver::parseRoleNames('ROL?INJECT'),
    'ROLE_NAME_INJECTION_DENIED');
expectDomain(fn () => NotificationAudienceResolver::parseRoleNames('ROL_É'),
    'NON_ASCII_ROLE_NAME_NOT_CONFIGURABLE');

// A MySQL fetch error must never be mistaken for end-of-results.
$state->roleNamesByUser[7] = ['SECRETARIA'];
$state->failFetchAfter = 1;
$closedBefore = $state->closeCount;
expectRuntime(fn () => NotificationAudienceResolver::allowedOriginsForUser($db, 7, $policy),
    'PARTIAL_ROLE_FETCH_ERROR_DENIED');
check($state->closeCount === $closedBefore + 1, 'ROLE_STATEMENT_CLOSED_ON_FETCH_ERROR');
$state->failFetchAfter = null;
$state->roleNamesByUser[7] = ['FACTURACIO'];
$state->failFetchAfter = 1;
$closedBefore = $state->closeCount;
expectRuntime(fn () => NotificationAudienceResolver::usersWithRoles($db, ['FACTURACIO']),
    'PARTIAL_RECIPIENT_FETCH_ERROR_DENIED');
check($state->closeCount === $closedBefore + 1, 'RECIPIENT_STATEMENT_CLOSED_ON_FETCH_ERROR');
$state->failFetchAfter = null;

// NULL from mysqli::fetch() can mean truncation, not only clean EOF.
// Never return a partially read access decision when errno is nonzero.
$state->roleNamesByUser[7] = ['SECRETARIA'];
$state->truncateFetchAfter = 1;
$closedBefore = $state->closeCount;
expectRuntime(fn () => NotificationAudienceResolver::allowedOriginsForUser($db, 7, $policy),
    'TRUNCATED_ROLE_READ_DENIED');
check($state->closeCount === $closedBefore + 1, 'ROLE_STATEMENT_CLOSED_ON_TRUNCATION');
$state->truncateFetchAfter = null;
$state->roleNamesByUser[7] = ['FACTURACIO'];
$state->truncateFetchAfter = 1;
$closedBefore = $state->closeCount;
expectRuntime(fn () => NotificationAudienceResolver::usersWithRoles($db, ['FACTURACIO']),
    'TRUNCATED_RECIPIENT_READ_DENIED');
check($state->closeCount === $closedBefore + 1, 'RECIPIENT_STATEMENT_CLOSED_ON_TRUNCATION');
$state->truncateFetchAfter = null;

// A permission-select does not silently work when the connection cannot set utf8mb4.
$state->charsetOk = false;
expectRuntime(fn () => NotificationAudienceResolver::allowedOriginsForUser($db, 7, $policy),
    'CHARSET_FAILURE_DENY');
$state->charsetOk = true;

// 101 normalized recipients must not be silently truncated to the first 100.
for ($i = 1; $i <= 101; ++$i) $state->roleNamesByUser[$i] = ['FACTURACIO'];
expectDomain(fn () => NotificationAudienceResolver::usersWithRoles($db, ['FACTURACIO']),
    'RECIPIENT_OVERFLOW_DENIED');
// mysqli strict mode may be disabled: false returns must still fail closed.
$state->prepareOk = false;
expectRuntime(fn () => NotificationAudienceResolver::allowedOriginsForUser($db, 7, $policy),
    'FAILED_ROLE_PREPARE_DENIED');
expectRuntime(fn () => NotificationAudienceResolver::usersWithRoles($db, ['FACTURACIO']),
    'FAILED_RECIPIENT_PREPARE_DENIED');
$state->prepareOk = true;
foreach (['bindOk', 'executeOk', 'bindResultOk'] as $flag) {
    $state->$flag = false;
    $before = $state->closeCount;
    expectRuntime(fn () => NotificationAudienceResolver::allowedOriginsForUser($db, 7, $policy),
        'ROLE_' . $flag . '_FAIL_CLOSED');
    check($state->closeCount === $before + 1, 'ROLE_' . $flag . '_CLOSED');
    $before = $state->closeCount;
    expectRuntime(fn () => NotificationAudienceResolver::usersWithRoles($db, ['FACTURACIO']),
        'RECIPIENT_' . $flag . '_FAIL_CLOSED');
    check($state->closeCount === $before + 1, 'RECIPIENT_' . $flag . '_CLOSED');
    $state->$flag = true;
}
check($assertions === 39, 'EXACT_ASSERTION_COUNT');

echo json_encode(['synthetic_assertions_passed' => $assertions,
                  'normalized_revocation_enforced' => true,
                  'real_mysql_accessed' => false,
                  'permissions_applied' => false,
                  'authorization_cutover_approved' => false], JSON_THROW_ON_ERROR), PHP_EOL;
