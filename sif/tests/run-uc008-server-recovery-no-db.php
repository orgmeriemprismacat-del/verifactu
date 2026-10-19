<?php
declare(strict_types=1);

namespace Prisma\Sif\Exception {
    // Offline isolated validator; runtime uses the canonical SifException.
    final class SifException extends \RuntimeException {
        public static function forbidden(string $message): self { return new self($message, 403); }
        public static function validation(string $message): self { return new self($message, 422); }
    }
}

namespace {
    require dirname(__DIR__) . '/src/Service/IncidentOperationRecovery.php';

    use Prisma\Sif\Service\IncidentOperationRecovery;

    final class Uc008RecoveryMemoryStatement extends \PDOStatement
    {
        public array $params = [];
        public function __construct(private Uc008RecoveryMemoryPdo $db, public string $sql) {}
        public function execute(?array $params = null): bool
        {
            $this->params = $params ?? [];
            $this->db->executed[] = [$this->sql, $this->params];
            return true;
        }
        public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
        {
            foreach ($this->db->rows as $row) {
                // Simulate MySQL's potentially case-insensitive VARCHAR
                // collation: the SELECT can return a non-identical key.
                if ((int) $row['INCIDENT_ID'] === $this->params[0]
                    && strcasecmp((string) $row['IDEMPOTENCY_KEY'], (string) $this->params[1]) === 0) {
                    return $row;
                }
            }
            return false;
        }
    }

    final class Uc008RecoveryMemoryPdo extends \PDO
    {
        public array $rows = [];
        public array $executed = [];
        public function __construct() {}
        public function prepare(string $query, array $options = []): \PDOStatement|false
        {
            if (!str_starts_with(ltrim($query), 'SELECT ')
                || stripos($query, 'FROM sif_incident_action') === false
                || str_contains($query, ';')) {
                throw new \RuntimeException('Unexpected SQL outside read-only incident journal');
            }
            return new Uc008RecoveryMemoryStatement($this, $query);
        }
    }

    $uuid = '12345678-1234-4234-9234-123456789abc';
    $request = [
        'incident_id' => 7,
        'command_action' => 'assign',
        'correlation_id' => $uuid,
        'idempotency_key' => 'PANEL|ASSIGN|7|' . $uuid,
    ];
    $actor = ['actor_id' => 'staff-synthetic', 'roles' => ['read', 'MaNaGe']];
    $roles = ['MANAGE'];
    $row = [
        'INCIDENT_ID' => 7, 'IDEMPOTENCY_KEY' => $request['idempotency_key'],
        'ACTOR_ID' => 'staff-synthetic', 'ACTION_TYPE' => 'ASSIGN',
        'CORRELATION_ID' => $uuid,
        'UUID_ACTION' => '87654321-9876-4876-9876-123456789abc',
    ];
    $tests = [];
    $test = static function (string $name, callable $fn) use (&$tests): void { $tests[] = [$name, $fn]; };
    $lookup = new IncidentOperationRecovery();
    $database = static function (array $rows = []) use ($row): Uc008RecoveryMemoryPdo {
        $db = new Uc008RecoveryMemoryPdo();
        $db->rows = $rows;
        return $db;
    };
    $test('recorded action has exact actor-bound receipt', function () use ($lookup, $database, $row, $actor, $roles, $request): void {
        $db = $database([$row]);
        $result = $lookup->lookup($db, $actor, $roles, $request);
        if ($result['recovery_status'] !== 'RECORDED'
            || $result['retry_authorized'] !== false
            || $result['uuid_action'] !== $row['UUID_ACTION']
            || count($db->executed) !== 1
            || $db->executed[0][1] !== [7, $request['idempotency_key']]) {
            throw new \RuntimeException('Recorded action was not confirmed by exact key');
        }
    });
    $test('case-insensitive SQL candidate with nonidentical key stays unresolved', function () use (
        $lookup, $database, $row, $actor, $roles, $request
    ): void {
        $mismatched = $row;
        $mismatched['IDEMPOTENCY_KEY'] = strtoupper($row['IDEMPOTENCY_KEY']);
        if ($mismatched['IDEMPOTENCY_KEY'] === $request['idempotency_key']) {
            throw new \RuntimeException('Control requires differing bytes');
        }
        $db = $database([$mismatched]);
        $result = $lookup->lookup($db, $actor, $roles, $request);
        if (count($db->executed) !== 1
            || $result['recovery_status'] !== 'REVIEW_REQUIRED'
            || $result['retry_authorized'] !== false
            || isset($result['uuid_action'])) {
            throw new \RuntimeException('Case-insensitive lookup wrongly confirmed another key');
        }
    });
    $test('stored key is selected for byte-for-byte verification', function () use ($lookup, $database, $row, $actor, $roles, $request): void {
        $db = $database([$row]);
        $lookup->lookup($db, $actor, $roles, $request);
        $sql = strtoupper((string) ($db->executed[0][0] ?? ''));
        $from = strpos($sql, 'FROM SIF_INCIDENT_ACTION');
        $projection = $from === false ? '' : substr($sql, 0, $from);
        if (preg_match('/\\bIDEMPOTENCY_KEY\\b/', $projection) !== 1) {
            throw new \RuntimeException('Stored key missing from SELECT projection');
        }
    });
    $test('no row stays unresolved; never authorize retry', function () use ($lookup, $database, $actor, $roles, $request): void {
        $result = $lookup->lookup($database(), $actor, $roles, $request);
        if ($result['recovery_status'] !== 'REVIEW_REQUIRED' || $result['retry_authorized'] !== false) {
            throw new \RuntimeException('Missing journal must remain uncertain');
        }
    });
    foreach (['ACTOR_ID' => 'another-user', 'ACTION_TYPE' => 'REOPEN',
             'CORRELATION_ID' => 'ffffffff-ffff-4fff-8fff-ffffffffffff',
             'UUID_ACTION' => ''] as $field => $wrong) {
        $test('mismatched journal ' . $field . ' remains uncertain', function () use ($lookup, $database, $row, $field, $wrong, $actor, $roles, $request): void {
            $value = $row; $value[$field] = $wrong;
            $result = $lookup->lookup($database([$value]), $actor, $roles, $request);
            if ($result['recovery_status'] !== 'REVIEW_REQUIRED') throw new \RuntimeException('Foreign action accepted');
        });
    }
    foreach ([
        'evidence' => 'ADD_EVIDENCE',
        'resolve' => 'RESOLVE',
        'dismiss' => 'DISMISS',
        'reopen' => 'REOPEN',
    ] as $command => $type) {
        $test('recorded lifecycle type ' . $type . ' matches exact command', function () use (
            $lookup, $database, $row, $actor, $roles, $request, $command, $type
        ): void {
            $wanted = $request;
            $wanted['command_action'] = $command;
            $wanted['idempotency_key'] = 'PANEL|' . strtoupper($command) . '|7|' . $request['correlation_id'];
            $matching = $row;
            $matching['IDEMPOTENCY_KEY'] = $wanted['idempotency_key'];
            $matching['ACTION_TYPE'] = $type;
            $result = $lookup->lookup($database([$matching]), $actor, $roles, $wanted);
            if ($result['recovery_status'] !== 'RECORDED' || $result['command_action'] !== $command) {
                throw new \RuntimeException('Lifecycle command mapping failed');
            }
        });
    }
    $test('empty manager roles denied before SQL', function () use ($lookup, $database, $actor, $request): void {
        $db = $database();
        try { $lookup->lookup($db, $actor, [], $request); } catch (\Throwable $e) {
            if ($e->getCode() === 403 && $db->executed === []) return;
        }
        throw new \RuntimeException('Unprivileged actor passed');
    });
    $test('read-only roles denied', function () use ($lookup, $database, $request, $roles): void {
        try { $lookup->lookup($database(), ['actor_id'=>'reader', 'roles'=>['read']], $roles, $request); }
        catch (\Throwable $e) { if ($e->getCode() === 403) return; }
        throw new \RuntimeException('Read actor passed');
    });
    foreach ([
        'missing id' => ['incident_id' => null],
        'wrong type' => ['command_action' => 'open'],
        'wrong key' => ['idempotency_key' => 'PANEL|ASSIGN|7|bogus'],
        'mismatched id' => ['incident_id' => 8],
        'mismatched command' => ['command_action' => 'resolve'],
        'invalid UUID' => ['correlation_id' => 'not-a-uuid'],
    ] as $name => $override) {
        $test('reject ' . $name, function () use ($lookup, $database, $actor, $roles, $request, $override): void {
            try { $lookup->lookup($database(), $actor, $roles, array_replace($request, $override)); }
            catch (\Throwable $e) { if ($e->getCode() === 422) return; }
            throw new \RuntimeException('Invalid identity passed');
        });
    }
    $test('recovery response never returns idempotency key', function () use ($lookup, $database, $actor, $roles, $request, $row): void {
        if (str_contains(json_encode($lookup->lookup($database([$row]), $actor, $roles, $request)), 'PANEL|')) {
            throw new \RuntimeException('Key leaked');
        }
    });

    $failed = 0;
    foreach ($tests as [$name, $fn]) {
        try { $fn(); echo "PASS {$name}\n"; }
        catch (\Throwable $e) { ++$failed; echo "FAIL {$name}: {$e->getMessage()}\n"; }
    }
    echo count($tests) - $failed, ' PASS / ', $failed, ' FAIL / ', count($tests), " cases\n";
    exit($failed ? 1 : 0);
}
