<?php

declare(strict_types=1);

/**
 * UC-111: execute the real WEB novice decision lookup against a fake mysqli
 * and a temporary dummy configuration. Never touch credentials or network.
 * php -n intranet/tests/uc111-legacy-validation-lookup-runtime-test.php
 */
if (PHP_SAPI !== 'cli' || extension_loaded('mysqli')) {
    fwrite(STDERR, "UC111_LOOKUP_OFFLINE_ONLY\n");
    exit(2);
}

final class mysqli
{
    public static array $plan = [];
    public static ?self $last = null;
    public int $connect_errno = 0;
    public bool $closed = false;
    public array $statements = [];

    public function __construct(string $host, string $user, string $password, string $db)
    {
        if ([$host, $user, $password, $db] !== ['local-fixture', 'fake', 'none', 'web_fixture']) {
            throw new RuntimeException('Unexpected test configuration');
        }
        self::$last = $this;
        $this->connect_errno = isset(self::$plan['connect']) ? 1 : 0;
    }
    public function set_charset(string $charset): bool
    {
        if ($charset !== 'utf8mb4') throw new RuntimeException('Wrong charset');
        return !isset(self::$plan['charset']);
    }
    public function prepare(string $sql): Uc111LookupStatement|false
    {
        if (!str_contains($sql, "i.CURS = 'JASOM'")
            || !str_contains($sql, 'LIMIT 2')) {
            throw new RuntimeException('Query not scoped to exactly one JASOM');
        }
        if (isset(self::$plan['prepare'])) return false;
        return $this->statements[] = new Uc111LookupStatement(self::$plan);
    }
    public function close(): void { $this->closed = true; }
}

final class Uc111LookupStatement
{
    public int $num_rows;
    public bool $closed = false;
    private mixed $status = null;

    public function __construct(private array $plan)
    {
        $this->num_rows = $plan['rows'] ?? 1;
    }
    public function bind_param(string $format, int &$id): bool
    {
        if ($format !== 'i' || $id !== 17) {
            throw new RuntimeException('Wrong bound enrollment');
        }
        return !isset($this->plan['bind']);
    }
    public function execute(): bool { return !isset($this->plan['execute']); }
    public function store_result(): bool { return !isset($this->plan['store']); }
    public function bind_result(mixed &$status): bool
    {
        $this->status = &$status;
        return !isset($this->plan['bind_result']);
    }
    public function fetch(): bool
    {
        if (isset($this->plan['fetch'])) return false;
        $this->status = $this->plan['value'] ?? 0;
        if (array_key_exists('value', $this->plan)) $this->status = $this->plan['value'];
        return true;
    }
    public function close(): void { $this->closed = true; }
}

$source = dirname(__DIR__) . '/LegacyNoviceValidationLookup.php';
$tmp = sys_get_temp_dir() . '/uc111-lookup-' . bin2hex(random_bytes(8));
if (!mkdir($tmp, 0700) || !copy($source, $tmp . '/LegacyNoviceValidationLookup.php')
    || file_put_contents($tmp . '/parametres-connexio-web.php',
        '<?php $servidor="local-fixture"; $usuari="fake"; $pw="none"; $bbdd="web_fixture";') === false) {
    throw new RuntimeException('Offline lookup test preparation failed');
}
$pass = 0;
try {
    require $tmp . '/LegacyNoviceValidationLookup.php';
    $reader = new LegacyNoviceValidationLookup();
    foreach ([0, 1, 2, '0', '1', '2'] as $value) {
        mysqli::$plan = ['value'=>$value];
        $actual = $reader->status(17);
        if ($actual !== (int)$value) throw new RuntimeException('Wrong canonical state');
        if (mysqli::$last?->closed !== true
            || mysqli::$last->statements[0]->closed !== true) {
            throw new RuntimeException('Lookup resources leaked');
        }
        ++$pass;
    }

    foreach ([
        ['value'=>null],['value'=>false],['value'=>true],
        ['value'=>'01'],['value'=>'1e0'],['value'=>3],
        ['connect'=>true],['charset'=>true],['prepare'=>true],
        ['bind'=>true],['execute'=>true],['store'=>true],
        ['rows'=>0],['rows'=>2],['bind_result'=>true],['fetch'=>true],
    ] as $fault) {
        mysqli::$plan = $fault;
        try {
            $reader->status(17);
            throw new LogicException('Bad source was accepted');
        } catch (RuntimeException $error) {
            if ($error instanceof LogicException) throw $error;
        }
        if (mysqli::$last?->closed !== true) throw new RuntimeException('Failed connection not closed');
        foreach (mysqli::$last->statements as $statement) {
            if (!$statement->closed) throw new RuntimeException('Failed statement not closed');
        }
        ++$pass;
    }
    mysqli::$plan=[];
    try {
        $reader->status(0);
        throw new LogicException('Invalid id accepted');
    } catch (InvalidArgumentException $expected) {
        ++$pass;
    }
} finally {
    unlink($tmp . '/parametres-connexio-web.php');
    unlink($tmp . '/LegacyNoviceValidationLookup.php');
    rmdir($tmp);
}
echo "UC111 real legacy status lookup with fake WEB mysqli: {$pass} PASS / 0 FAIL; no DB.\n";
