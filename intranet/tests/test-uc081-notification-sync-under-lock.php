<?php
declare(strict_types=1);

// Offline test of the actual sync runner's lock/preflight ordering.
// With ext-mysqli installed, we only check structure: never touch a DB.
$runnerFile = dirname(__DIR__) . '/SifIncidentSyncRunner.php';
$applicationFile = dirname(__DIR__) . '/SifIncidentSyncApplication.php';
$guardFile = dirname(__DIR__) . '/SifIncidentNotificationOriginGuard.php';

$runnerSource = file_get_contents($runnerFile);
$applicationSource = file_get_contents($applicationFile);
$guardSource = file_get_contents($guardFile);
$pass = 0;
$check = static function (bool $ok, string $message) use (&$pass): void {
    if (!$ok) throw new RuntimeException($message);
    ++$pass;
};
$check(is_string($runnerSource) && is_string($applicationSource) && is_string($guardSource), 'Sources present');
$lockPos = strpos($runnerSource, "SELECT GET_LOCK('prisma_intra_sif_notificacions_v1', 0)");
$preflightPos = strpos($runnerSource, '$afterLockPreflight($db)');
$fetchPos = strpos($runnerSource, '$fetchSignedPage($after, $pageSize)');
$releasePos = strpos($runnerSource, "SELECT RELEASE_LOCK('prisma_intra_sif_notificacions_v1')");
$check($lockPos !== false && $preflightPos !== false && $fetchPos !== false
    && $releasePos !== false && $lockPos < $preflightPos && $preflightPos < $fetchPos
    && $fetchPos < $releasePos, 'Preflight must execute inside held advisory lock before page fetch');
$check(str_contains($runnerSource, '?callable $afterLockPreflight = null'), 'Backward-compatible runner API');
$check(str_contains($applicationSource, 'afterLockPreflight: static function (mysqli $lockedDb): void'),
    'Canonical application supplies an after-lock callback');
$check(str_contains($applicationSource, 'SifIncidentNotificationOriginGuard::assertCompatible($lockedDb)'),
    'Canonical application invokes origin guard under runner lock');
$check(!str_contains($applicationSource, 'SifIncidentNotificationOriginGuard::assertCompatible($db);'),
    'No out-of-lock guard retained');
$check(str_contains($guardSource, "CATEGORIA IN ('SIF_INCIDENCIA', 'SIF_INCIDENT')"),
    'Canonical and historic projection categories included');
$check(!preg_match('/\b(?:INSERT\s+INTO|UPDATE\s+|DELETE\s+FROM|REPLACE\s+INTO)\b/i', $guardSource),
    'Preflight implementation contains no DML');

if (!class_exists('mysqli', false)) {
    // The test uses controlled, disposable PHP doubles only when mysqli is
    // unavailable. On a MySQL-enabled runner, never open a real connection.
    class mysqli {
        public int $held = 0;
        public int $acquires = 0;
        public int $releases = 0;
        public bool $lockAllowed = true;
        public array $incidents = [];
        public int $projectionReads = 0;
        public function set_charset(string $charset): bool {
            if ($charset !== 'utf8mb4') throw new RuntimeException('Unexpected charset');
            return true;
        }
        public function prepare(string $sql): object {
            if ($sql !== "SELECT GET_LOCK('prisma_intra_sif_notificacions_v1', 0)") {
                throw new RuntimeException('Unexpected SQL prepare');
            }
            return new Uc081LockStatement($this);
        }
        public function query(string $sql): object {
            if ($sql === "SELECT RELEASE_LOCK('prisma_intra_sif_notificacions_v1')") {
                if ($this->held !== 1) throw new RuntimeException('Release without lock');
                --$this->held;
                ++$this->releases;
                return new Uc081LockResult([]);
            }
            if (str_contains($sql, 'SELECT ID_EVENT_ORIGEN, UUID_INCIDENCIA_SIF')
                && str_contains($sql, "CATEGORIA IN ('SIF_INCIDENCIA', 'SIF_INCIDENT')")
                && str_contains($sql, 'LIMIT 1001')) {
                if ($this->held !== 1) throw new RuntimeException('Preflight did not hold lock');
                ++$this->projectionReads;
                return new Uc081LockResult($this->incidents);
            }
            throw new RuntimeException('Unexpected SQL query');
        }
    }
    class Uc081LockStatement {
        private $binding;
        public function __construct(private mysqli $db) {}
        public function execute(): void {}
        public function bind_result(&$result): void { $this->binding =& $result; }
        public function fetch(): bool {
            $this->binding = $this->db->lockAllowed ? 1 : 0;
            if ($this->db->lockAllowed) { ++$this->db->held; ++$this->db->acquires; }
            return true;
        }
        public function close(): void {}
    }
    class Uc081LockResult {
        public function __construct(private array $rows) {}
        public function fetch_assoc(): ?array {
            return $this->rows === [] ? null : array_shift($this->rows);
        }
        public function close(): void {}
        public function free(): void {}
    }

    // The real runner loads its normal production bridge, but projects an
    // empty page, so no DB operation, notification or external call occurs.
    require_once $runnerFile;
    require_once $guardFile;
    $uuid = '550e8400-e29b-41d4-a716-446655440000';
    $page = ['ok'=>true,'source_environment'=>'development','count'=>0,
        'has_more'=>false,'next_after_id'=>0,'incidents'=>[]];

    $db = new mysqli();
    $db->incidents = [['ID_EVENT_ORIGEN'=>$uuid, 'UUID_INCIDENCIA_SIF'=>$uuid]];
    $fetches = 0;
    $fetch = static function (int $after, int $limit) use (&$fetches, $page): array {
        ++$fetches;
        if ($after !== 0 || $limit !== 50) throw new RuntimeException('Unexpected cursor');
        return $page;
    };
    $result = SifIncidentSyncRunner::run($db, $fetch, [1], 'dev',
        afterLockPreflight: static function (mysqli $locked): void {
            SifIncidentNotificationOriginGuard::assertCompatible($locked);
        });
    $check($result['ok'] === true && $result['pages'] === 1 && $fetches === 1,
        'Compatible preflight permits one empty authorized page');
    $check($db->acquires === 1 && $db->releases === 1 && $db->held === 0,
        'Successful runner acquires/releases one advisory lock');
    $check($db->projectionReads === 1, 'Origin inspected exactly once under lock');

    $conflict = new mysqli();
    $conflict->incidents = [['ID_EVENT_ORIGEN'=>'INCIDENT:15', 'UUID_INCIDENCIA_SIF'=>$uuid]];
    $fetches = 0;
    try {
        SifIncidentSyncRunner::run($conflict, $fetch, [1], 'dev',
            afterLockPreflight: static function (mysqli $locked): void {
                SifIncidentNotificationOriginGuard::assertCompatible($locked);
            });
        throw new RuntimeException('Legacy origin unexpectedly authorized');
    } catch (RuntimeException $error) {
        $check($error->getMessage() === 'SIF incident projection origins require reconciliation before synchronization',
            'Origin mismatch fails closed with redacted error');
    }
    $check($conflict->held === 0 && $conflict->releases === 1 && $fetches === 0,
        'Rejected preflight releases lock without fetching or writing');

    $denied = new mysqli();
    $denied->lockAllowed = false;
    try {
        SifIncidentSyncRunner::run($denied, $fetch, [1], 'dev',
            afterLockPreflight: static function (mysqli $locked): void {
                throw new RuntimeException('Unreachable preflight');
            });
        throw new RuntimeException('Unavailable lock unexpectedly authorized');
    } catch (RuntimeException $error) {
        $check($error->getMessage() === 'SIF notifications sync lock is unavailable',
            'Unavailable lock rejects before preflight');
    }
    $check($denied->projectionReads === 0 && $denied->releases === 0,
        'No read or release when lock acquisition fails');

    $old = new mysqli();
    $fetches = 0;
    $backwardCompatible = SifIncidentSyncRunner::run($old, $fetch, [1], 'dev');
    $check($backwardCompatible['ok'] === true && $old->releases === 1,
        'Existing six-parameter runner callers remain valid');
}
echo "PASS {$pass} UC-081 notification under-lock assertions; no database, SMTP or writer executed\n";
