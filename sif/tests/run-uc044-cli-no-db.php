<?php
declare(strict_types=1);

/** Execute the real CLI with a ConnectionFactory/PDO double: no DB/network. */
$root = dirname(__DIR__);
$cli = $root . '/scripts/inspect-fact-relations-uc044.php';
$fixture = tempnam(sys_get_temp_dir(), 'uc044-cli-');
if ($fixture === false) throw new RuntimeException('Cannot create fixture');
$double = <<<'PHP'
<?php
namespace Prisma\Sif\Database {
    final class ConnectionFactory {
        public static function make(array $config): \PDO {
            $c=$config['db'];
            return new \Uc044CliPdo($c['dsn'],$c['user'],$c['password']);
        }
    }
}
namespace {
final class Uc044CliPdo extends PDO {
    private string $database;
    public function __construct(string $dsn, string $user, string $password) {
        if ($user !== 'fixture_reader' || $password !== 'synthetic_only') {
            throw new RuntimeException('Unexpected credentials');
        }
        if ($dsn === 'mysql:host=fixture.invalid;dbname=sif_dev') $this->database='sif_dev';
        elseif ($dsn === 'mysql:host=fixture.invalid;dbname=web_dev') $this->database='web_dev';
        else throw new RuntimeException('Unexpected DSN');
    }
    public function setAttribute(int $attribute,mixed $value): bool {return true;}
    public function query(string $sql,?int $fetchMode=null,mixed ...$fetchModeArgs): PDOStatement|false {
        if ($sql !== 'SELECT DATABASE()') throw new RuntimeException('Unexpected query');
        if (getenv('UC044_TEST_FAIL_READ') === '1') {
            throw new RuntimeException('synthetic_secret SQL SELECT DATABASE()');
        }
        return new Uc044Statement([[$this->database]]);
    }
    public function prepare(string $sql,array $options=[]): PDOStatement|false {
        $uuid='aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
        if (str_contains($sql, 'FROM factura WHERE UUID_FACTURA')) {
            $rows=[['UUID_FACTURA'=>$uuid]];
        } elseif (str_contains($sql, 'FROM factura_rectificacio')) {
            $rows=[];
        } elseif (str_contains($sql, 'FROM inscripcions WHERE ID IN')) {
            $rows=[['ID'=>'1','FACTURA_RELACIONADA'=>'45']];
        } elseif (str_contains($sql, 'SELECT FACTURA_RELACIONADA, SIF_UUID_FACTURA')) {
            // The real WEB column uses ascii_bin: bare equality cannot resolve
            // historic mixed-case UUIDs. Exercise the actual query contract.
            $upper=getenv('UC044_TEST_UPPERCASE_LINK')==='1';
            if ($upper && !str_contains($sql, 'WHERE LOWER(SIF_UUID_FACTURA) = ?')) {
                throw new RuntimeException('Case-sensitive WEB link lookup');
            }
            $rows=[['FACTURA_RELACIONADA'=>'45',
                'SIF_UUID_FACTURA'=>$upper?strtoupper($uuid):$uuid,'SYNC_STATE'=>'VERIFIED']];
        } elseif (str_contains($sql, 'FROM fact_rels') && str_contains($sql, 'ORDER BY ID ASC')) {
            $rows=[['UUID_FACTURA'=>$uuid,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'1',
                'FACTURA_RELACIONADA'=>'45','ID_FACTURA_LINIA'=>'9']];
        } else throw new RuntimeException('Unexpected SQL');
        return new Uc044Statement($rows);
    }
}
final class Uc044Statement extends PDOStatement {
    public function __construct(private array $rows) {}
    public function execute(?array $params=null): bool { return true; }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array { return $this->rows; }
    public function fetchColumn(int $column=0): mixed {
        $row=array_shift($this->rows);
        return $row === null ? false : array_values($row)[0];
    }
}
}
PHP;
file_put_contents($fixture, $double . "\nnamespace { require " . var_export($cli, true) . "; }\n");
$base = [
    'SIF_ENV'=>'development',
    // An explicit nonexistent path prevents discovery of any private local INI.
    'SIF_RUNTIME_SECRETS_FILE'=>$fixture . '.absent',
    'UC044_SIF_READ_DSN'=>'mysql:host=fixture.invalid;dbname=sif_dev',
    'UC044_SIF_READ_USER'=>'fixture_reader', 'UC044_SIF_READ_PASSWORD'=>'synthetic_only',
    'WEB_BRIDGE_DEV_DSN'=>'mysql:host=fixture.invalid;dbname=web_dev',
    'WEB_BRIDGE_DEV_USER'=>'fixture_reader', 'WEB_BRIDGE_DEV_PASSWORD'=>'synthetic_only',
];
$uuid='aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
$cases = [
    ['dedicated_read_accounts_without_fiscal_credentials', [$uuid], [], 0],
    ['legacy_uppercase_web_uuid_is_detected', [$uuid], ['UC044_TEST_UPPERCASE_LINK'=>'1'], 0],
    ['missing_uuid', [], [], 2],
    ['invalid_uuid', ['synthetic_secret'], [], 2],
    ['extra_argument', [$uuid,'extra'], [], 2],
    ['production_denied', [$uuid], ['SIF_ENV'=>'production'], 2],
    ['missing_read_user_no_fiscal_fallback', [$uuid], ['UC044_SIF_READ_USER'=>'',
        'SIF_DB_USER'=>'fixture_writer','SIF_DB_PASSWORD'=>'synthetic_secret'], 2],
    ['wrong_sif_database', [$uuid], ['UC044_SIF_READ_DSN'=>'mysql:host=fixture.invalid;dbname=factures'], 2],
    ['wrong_web_database', [$uuid], ['WEB_BRIDGE_DEV_DSN'=>'mysql:host=fixture.invalid;dbname=gestio'], 2],
    ['read_failure_is_redacted', [$uuid], ['UC044_TEST_FAIL_READ'=>'1'], 2],
];
$failed=0;
try {
    foreach ($cases as [$name,$arguments,$overrides,$expectedExit]) {
        $pipes=[];
        // Supply the entire environment, never inherit credentials from the caller.
        $process=proc_open([PHP_BINARY,$fixture,...$arguments],
            [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,array_replace($base,$overrides));
        if (!is_resource($process)) throw new RuntimeException('Cannot start child PHP');
        fclose($pipes[0]);
        $stdout=stream_get_contents($pipes[1]);fclose($pipes[1]);
        $stderr=stream_get_contents($pipes[2]);fclose($pipes[2]);
        $exit=proc_close($process);
        $result=json_decode($stdout,true);
        $ok=$exit===$expectedExit && $stderr==='' && is_array($result)
            && ($result['status']??null)==='REVIEW_REQUIRED'
            && ($result['read_only']??null)===true
            && ($result['cross_database_atomic_snapshot']??null)===false;
        foreach (['ready_for_write','payment_authorized','fiscal_mutation_authorized',
            'individual_invoice_access_authorized'] as $field) {
            $ok=$ok && array_key_exists($field,$result??[]) && $result[$field]===false;
        }
        $expectedCodes=$expectedExit===0 ? ['NO_CONFLICT_IN_PROVIDED_SNAPSHOTS'] : ['UC044_READ_PREVIEW_UNAVAILABLE'];
        $ok=$ok && ($result['reason_codes']??null)===$expectedCodes;
        if ($expectedExit===0) {
            $ok=$ok && ($result['counts']['explicit_enrollment_sources']??null)===1;
        }
        $ok=$ok && !str_contains($stdout,'synthetic_secret') && !str_contains($stdout,$uuid)
            && !str_contains($stdout,'SELECT') && !str_contains($stdout,'fixture_reader');
        echo ($ok?'[PASS] ':'[FAIL] ') . $name . PHP_EOL;
        if (!$ok) $failed++;
    }
} finally {
    unlink($fixture);
}
echo json_encode(['suite'=>'UC044_CLI_NO_DB','passed'=>count($cases)-$failed,
    'failed'=>$failed,'pdo_simulated'=>true,'mysql_executed'=>false],JSON_THROW_ON_ERROR),PHP_EOL;
exit($failed===0?0:1);
