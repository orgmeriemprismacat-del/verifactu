<?php
declare(strict_types=1);

// Provenance/prefix boundaries only; no DB, credentials or network.
require dirname(__DIR__).'/src/autoload.php';
require __DIR__.'/Support/Assert.php';

use Prisma\Sif\Database\MigrationRunner;
use Prisma\Sif\Tests\Support\Assert;

final class StructurePrefixNoSqlPdo extends PDO
{
    public int $queries = 0;
    public function __construct() {}
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false
    { ++$this->queries; throw new LogicException('No SQL expected'); }
    public function prepare(string $query, array $options = []): PDOStatement|false
    { ++$this->queries; throw new LogicException('No SQL expected'); }
    public function exec(string $statement): int|false
    { ++$this->queries; throw new LogicException('No SQL expected'); }
    public function inTransaction(): bool
    { ++$this->queries; throw new LogicException('No PDO inspection expected'); }
}

final class StructurePrefixTableDefaultsStatement extends PDOStatement
{
    private array $rows = [];
    public function __construct(private StructurePrefixTableDefaultsPdo $db) {}
    public function execute(?array $params = null): bool
    {
        $this->rows = [];
        foreach ($params ?? [] as $name) {
            $this->rows[] = ['TABLE_NAME'=>$name,'TABLE_TYPE'=>'BASE TABLE','ENGINE'=>'InnoDB',
                'TABLE_COLLATION'=>$this->db->collation,'CREATE_OPTIONS'=>'','TABLE_COMMENT'=>''];
        }
        if ($this->db->shape === 'missing') array_pop($this->rows);
        if ($this->db->shape === 'duplicate') $this->rows[] = $this->rows[0];
        if ($this->db->shape === 'extra') $this->rows[0]['UNREVIEWED_FIELD'] = 'unexpected';
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
}

final class StructurePrefixTableDefaultsPdo extends PDO
{
    public string $collation = 'utf8mb4_unicode_ci';
    public string $shape = 'exact';
    public int $reads = 0;
    public int $writes = 0;
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        Assert::same(true, str_starts_with($query, 'SELECT TABLE_NAME,TABLE_TYPE,ENGINE,TABLE_COLLATION,CREATE_OPTIONS,TABLE_COMMENT'));
        ++$this->reads;
        return new StructurePrefixTableDefaultsStatement($this);
    }
    public function exec(string $statement): int|false
    { ++$this->writes; throw new LogicException('No DDL or ledger write expected'); }
}

$repo = dirname(__DIR__, 2);
$runner = new MigrationRunner($repo.'/sif/database');
$plan = $repo.'/scripts/migration/structure-2026-10-29/sif_dev/pending_current90.json';
$planSha = hash_file('sha256', $plan);
$db = new StructurePrefixNoSqlPdo();
$uuid = '00000000-0000-4000-8000-000000000111';
$tests = [];
$tests['unselected dashboard profile is not queried or added to old bindings'] = static function () use ($runner, $db): void {
    $profile = new ReflectionMethod(MigrationRunner::class, 'structureDashboardProfileBinding');
    Assert::same([], $profile->invoke($runner, $db, []));
    Assert::same(0, $db->queries);
};
$tests['all original request limits1 through37 retain their historical scope and lab gate'] = static function () use ($runner,$db,$uuid): void {
    $request=new ReflectionMethod(MigrationRunner::class,'assertStructurePrefixRequest');
    $scope=new ReflectionMethod(MigrationRunner::class,'structurePrefixScope');
    for($limit=1;$limit<=37;$limit++){
        $request->invoke($runner,'migration_lab_prefix',$uuid,$limit);
        $expected=$limit>26?'FIRST_THIRTY_SEVEN_LAB_ONLY_EMPTY_GOVERNANCE_PREFIX'
            :($limit>20?'FIRST_TWENTY_SIX_LAB_ONLY_EMPTY_GOVERNANCE_PREFIX'
            :($limit>14?'FIRST_TWENTY_LAB_ONLY_EMPTY_GOVERNANCE_TRANSITIONS'
                :'FIRST_FOURTEEN_QUALIFIED_PREFIX_EMPTY_GOVERNANCE'));
        Assert::same($expected,$scope->invoke($runner,$limit));
    }
    Assert::same(0,$db->queries);
};
$tests['limit zero is rejected before SQL'] = static function () use ($runner, $db, $plan, $planSha, $uuid): void {
    $e = Assert::throws(InvalidArgumentException::class,
        fn () => $runner->planStructurePrefix($db, $plan, $planSha, 'migration_lab_prefix', $uuid, 0));
    Assert::same('STRUCTURE_PREFIX_LIMIT_UNSUPPORTED', $e->getMessage());
};
$tests['unsupported ninety-first step cannot enter through a larger limit'] = static function () use ($runner, $db, $plan, $planSha, $uuid): void {
    $e = Assert::throws(InvalidArgumentException::class,
        fn () => $runner->planStructurePrefix($db, $plan, $planSha, 'migration_lab_prefix', $uuid, 91));
    Assert::same('STRUCTURE_PREFIX_LIMIT_UNSUPPORTED', $e->getMessage());
};
$tests['changed reviewed plan is rejected before SQL'] = static function () use ($runner, $db, $plan, $uuid): void {
    $e = Assert::throws(RuntimeException::class,
        fn () => $runner->planStructurePrefix($db, $plan, str_repeat('0', 64), 'migration_lab_prefix', $uuid, 3));
    Assert::same('REVIEWED_STRUCTURE_PLAN_CONTENT_CHANGED', $e->getMessage());
};
$tests['missing reviewed file is rejected before SQL'] = static function () use ($runner, $db, $uuid): void {
    Assert::throws(InvalidArgumentException::class,
        fn () => $runner->planStructurePrefix($db, '/missing-prefix-fixture.json', str_repeat('0', 64), 'migration_lab_prefix', $uuid, 3));
};
$tests['production schema cannot be selected by prefix route'] = static function () use ($runner, $db, $plan, $planSha, $uuid): void {
    $e = Assert::throws(InvalidArgumentException::class,
        fn () => $runner->planStructurePrefix($db, $plan, $planSha, 'factures', $uuid, 3));
    Assert::same('EXPLICIT_NONPRODUCTION_STRUCTURE_TARGET_REQUIRED', $e->getMessage());
};
$tests['bad target UUID is rejected before SQL'] = static function () use ($runner, $db, $plan, $planSha): void {
    Assert::throws(InvalidArgumentException::class,
        fn () => $runner->planStructurePrefix($db, $plan, $planSha, 'migration_lab_prefix', 'unknown', 3));
};
foreach (range(15,90) as $labOnlyLimit) {
    foreach (['plan','execute'] as $mode) {
        $tests['transition '.$mode.' limit '.$labOnlyLimit.' rejects DEV before PDO inspection'] = static function () use ($runner,$db,$plan,$planSha,$uuid,$labOnlyLimit,$mode): void {
            $operation = $mode === 'plan'
                ? fn () => $runner->planStructurePrefix($db,$plan,$planSha,'sif_dev',$uuid,$labOnlyLimit)
                : fn () => $runner->migrateStructurePrefix($db,$plan,$planSha,'sif_dev',$uuid,$labOnlyLimit,[],
                    'APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX',true);
            $e=Assert::throws(InvalidArgumentException::class,$operation);
            Assert::same('STRUCTURE_TRANSITION_PREFIX_REQUIRES_ISOLATED_LAB',$e->getMessage());
            Assert::same(0,$db->queries);
        };
    }
}
foreach (['web_dev','gestio_dev','intra_dev','factures'] as $protectedSchema) {
    $tests['transition target '.$protectedSchema.' rejected before any SQL'] = static function () use ($runner,$db,$plan,$planSha,$uuid,$protectedSchema): void {
        $e=Assert::throws(InvalidArgumentException::class,fn () => $runner->migrateStructurePrefix(
            $db,$plan,$planSha,$protectedSchema,$uuid,20,[],
            'APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX',true));
        Assert::same('STRUCTURE_TRANSITION_PREFIX_REQUIRES_ISOLATED_LAB',$e->getMessage());
        Assert::same(0,$db->queries);
    };
}
$tests['unsupported execute limit rejected before lock or PDO inspection'] = static function () use ($runner,$db,$plan,$planSha,$uuid): void {
    $e=Assert::throws(InvalidArgumentException::class,fn () => $runner->migrateStructurePrefix(
        $db,$plan,$planSha,'migration_lab_prefix',$uuid,91,[],
        'APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX',true));
    Assert::same('STRUCTURE_PREFIX_LIMIT_UNSUPPORTED',$e->getMessage());
    Assert::same(0,$db->queries);
};
$tests['execute needs exact confirmation before SQL'] = static function () use ($runner, $db, $plan, $planSha, $uuid): void {
    $e = Assert::throws(InvalidArgumentException::class,
        fn () => $runner->migrateStructurePrefix($db, $plan, $planSha, 'migration_lab_prefix', $uuid, 3, [], 'YES', true));
    Assert::same('EXPLICIT_STRUCTURE_PREFIX_CONFIRMATION_AND_QUIESCENCE_REQUIRED', $e->getMessage());
};
$tests['execute needs declared writer quiescence before SQL'] = static function () use ($runner, $db, $plan, $planSha, $uuid): void {
    Assert::throws(InvalidArgumentException::class,
        fn () => $runner->migrateStructurePrefix($db, $plan, $planSha, 'migration_lab_prefix', $uuid, 3, [],
            'APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX', false));
};
$position = new ReflectionMethod(MigrationRunner::class, 'assertStructureLedgerPosition');
$baseline = ['baseline.sql' => 'base'];
$selected = ['first.sql', 'second.sql', 'third.sql'];
foreach ([[], ['first.sql' => 'one'], ['first.sql' => 'one', 'second.sql' => 'two'],
    ['first.sql' => 'one', 'second.sql' => 'two', 'third.sql' => 'three']] as $index => $progress) {
    $tests['contiguous original selection is accepted at progress '.$index] = static function () use ($position, $runner, $baseline, $selected, $progress): void {
        $position->invoke($runner, $baseline + $progress, $baseline, $selected);
    };
}
foreach ([[], ['baseline.sql' => 'changed'], ['baseline.sql' => 'base', 'second.sql' => 'two'],
    ['baseline.sql' => 'base', 'first.sql' => 'one', 'third.sql' => 'three'],
    ['baseline.sql' => 'base', 'first.sql' => 'one', 'second.sql' => 'two', 'third.sql' => 'three', 'fourth.sql' => 'four']] as $index => $ledger) {
    $tests['changed baseline or sliding/gapped selection is rejected '.$index] = static function () use ($position, $runner, $baseline, $selected, $ledger): void {
        Assert::throws(RuntimeException::class, fn () => $position->invoke($runner, $ledger, $baseline, $selected));
    };
}
foreach (range(1,90) as $acceptedLimit) {
    $tests['reviewed qualified prefix '.$acceptedLimit.' accepted without narrowing inventory'] = static function () use ($runner, $plan, $planSha, $acceptedLimit): void {
        $inputs = new ReflectionMethod(MigrationRunner::class, 'structurePrefixInputs');
        [$reviewed, $canonical] = $inputs->invoke($runner, $plan, $planSha, $acceptedLimit);
        Assert::same(148, count($canonical));
        Assert::same(90, count($reviewed['files']));
        Assert::same('2026_10_04_000033_serialize_usoc_validation_by_inscription.sql',
            $reviewed['files'][3]['migration_file']);
        Assert::same('2026_10_08_000001_guard_active_usoc_course_change.sql',
            $reviewed['files'][6]['migration_file']);
        Assert::same('2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql',
            $reviewed['files'][7]['migration_file']);
        Assert::same('2026_10_08_000005_harden_uc010_version_state_machine.sql',
            $reviewed['files'][13]['migration_file']);
    };
}
$originalNames = array_column(json_decode(file_get_contents($plan), true, 512, JSON_THROW_ON_ERROR)['files'], 'migration_file');
$selection14 = array_slice($originalNames, 0, 14);
$selection20 = array_slice($originalNames, 0, 20);
$selection26 = array_slice($originalNames, 0, 26);
$selection37 = array_slice($originalNames, 0, 37);
foreach ([
    'empty selection' => [$originalNames[0], []],
    'gapped original selection' => [$originalNames[0], [$originalNames[0],$originalNames[2]]],
    'unknown extra source name' => [$originalNames[0], array_merge(array_slice($originalNames,0,8),['unreviewed_extra_trigger.sql'])],
    'source not selected in reviewed eight' => [$originalNames[8],array_slice($originalNames,0,8)],
    'fifteenth source outside selected fourteen' => [$originalNames[14],$selection14],
    'twenty-first source outside selected twenty' => [$originalNames[20],$selection20],
    'twenty-seventh source outside selected twenty-six' => [$originalNames[26],$selection26],
    'thirty-eighth source outside selected thirty-seven' => [$originalNames[37],$selection37],
    'later source substituted into the selected context' => [$originalNames[12],array_merge(array_slice($originalNames,0,13),[$originalNames[14]])],
    'non-list selection' => [$originalNames[0],['external_context'=>$originalNames[0]]],
] as $reason => [$sourceName,$selection]) {
    $tests['unbound recovery context rejected before metadata: '.$reason] = static function () use ($runner,$db,$repo,$sourceName,$selection): void {
        $sql = new ReflectionMethod(MigrationRunner::class, 'structurePrefixSql');
        $e = Assert::throws(RuntimeException::class, fn () => $sql->invoke($runner,$db,
            $repo.'/sif/database/migrations/'.$sourceName,$selection));
        Assert::same('STRUCTURE_PREFIX_CONTEXT_NOT_FROM_SELECTED_ORIGINAL_PREFIX',$e->getMessage());
        Assert::same(0,$db->queries);
    };
}
$tests['reviewed eight-step selection cannot accept a caller-expanded trigger context'] = static function () use ($runner,$selection14): void {
    $digest = new ReflectionMethod(MigrationRunner::class,'structureDigest');
    $compare = new ReflectionMethod(MigrationRunner::class,'assertReviewedStructurePrefixBinding');
    $make = static function (array $names) use ($runner,$digest): array {
        $binding = ['selected_files'=>array_fill_keys($names,'fixed-source-hash')];
        return ['format'=>'PRISMA_CANONICAL_SIF_STRUCTURE_PREFIX_REVIEW_V1',
            'review_binding'=>$binding,'review_binding_sha256'=>$digest->invoke($runner,$binding)];
    };
    $e = Assert::throws(RuntimeException::class,fn () => $compare->invoke($runner,
        $make(array_slice($selection14,0,8)),$make($selection14)));
    Assert::same('REVIEWED_STRUCTURE_PREFIX_BINDING_CHANGED',$e->getMessage());
};
$tests['reviewed fourteen-step selection cannot expand to twenty after approval'] = static function () use ($runner,$selection14,$selection20): void {
    $digest=new ReflectionMethod(MigrationRunner::class,'structureDigest');
    $compare=new ReflectionMethod(MigrationRunner::class,'assertReviewedStructurePrefixBinding');
    $make=static function(array $names)use($runner,$digest):array {
        $binding=['selected_files'=>array_fill_keys($names,'fixed-source-hash')];
        return ['format'=>'PRISMA_CANONICAL_SIF_STRUCTURE_PREFIX_REVIEW_V1',
            'review_binding'=>$binding,'review_binding_sha256'=>$digest->invoke($runner,$binding)];
    };
    $e=Assert::throws(RuntimeException::class,fn ()=>$compare->invoke($runner,$make($selection14),$make($selection20)));
    Assert::same('REVIEWED_STRUCTURE_PREFIX_BINDING_CHANGED',$e->getMessage());
};
$tests['reviewed twenty-step selection cannot expand to twenty-six after approval'] = static function () use ($runner,$selection20,$selection26): void {
    $digest=new ReflectionMethod(MigrationRunner::class,'structureDigest');
    $compare=new ReflectionMethod(MigrationRunner::class,'assertReviewedStructurePrefixBinding');
    $make=static function(array $names)use($runner,$digest):array {
        $binding=['selected_files'=>array_fill_keys($names,'fixed-source-hash')];
        return ['format'=>'PRISMA_CANONICAL_SIF_STRUCTURE_PREFIX_REVIEW_V1',
            'review_binding'=>$binding,'review_binding_sha256'=>$digest->invoke($runner,$binding)];
    };
    $e=Assert::throws(RuntimeException::class,fn ()=>$compare->invoke($runner,$make($selection20),$make($selection26)));
    Assert::same('REVIEWED_STRUCTURE_PREFIX_BINDING_CHANGED',$e->getMessage());
};
$tests['reviewed twenty-six cannot expand to thirty-seven after approval'] = static function () use ($runner,$selection26,$selection37): void {
    $digest=new ReflectionMethod(MigrationRunner::class,'structureDigest');
    $compare=new ReflectionMethod(MigrationRunner::class,'assertReviewedStructurePrefixBinding');
    $make=static function(array $names)use($runner,$digest):array {
        $binding=['selected_files'=>array_fill_keys($names,'fixed-source-hash')];
        return ['format'=>'PRISMA_CANONICAL_SIF_STRUCTURE_PREFIX_REVIEW_V1',
            'review_binding'=>$binding,'review_binding_sha256'=>$digest->invoke($runner,$binding)];
    };
    $e=Assert::throws(RuntimeException::class,fn ()=>$compare->invoke($runner,$make($selection26),$make($selection37)));
    Assert::same('REVIEWED_STRUCTURE_PREFIX_BINDING_CHANGED',$e->getMessage());
};
$tests['all provenance rejection cases issued no SQL'] = static fn () => Assert::same(0, $db->queries);
foreach ([
    '2026_10_08_000001_guard_active_usoc_course_change.sql'=>'usoc_lifecycle_execution',
    '2026_10_08_000002_add_notification_cancellation.sql'=>'notification_outbox',
    '2026_10_08_000003_normalize_uc010_declaration_status.sql'=>'sif_declaration',
] as $sourceName=>$tableName) {
    $tests['reviewed inherited '.$tableName.' default drift is rejected before DDL'] = static function () use ($runner,$sourceName): void {
        $metadata = new StructurePrefixTableDefaultsPdo();
        $defaults = new ReflectionMethod(MigrationRunner::class, 'structureInheritedBaseTableDefaults');
        $digest = new ReflectionMethod(MigrationRunner::class, 'structureDigest');
        $compare = new ReflectionMethod(MigrationRunner::class, 'assertReviewedStructurePrefixBinding');
        $makeReview = static function () use ($runner, $metadata, $defaults, $digest, $sourceName): array {
            $binding = ['inherited_base_table_defaults'=>$defaults->invoke($runner, $metadata,
                [$sourceName])];
            return ['format'=>'PRISMA_CANONICAL_SIF_STRUCTURE_PREFIX_REVIEW_V1',
                'review_binding'=>$binding, 'review_binding_sha256'=>$digest->invoke($runner, $binding)];
        };
        $reviewed = $makeReview();
        $compare->invoke($runner, $reviewed, $makeReview());
        // Both defaults are individually supported; a reviewed inheritance context
        // may still not silently change between preview and the first DDL.
        $metadata->collation = 'utf8mb4_0900_ai_ci';
        $fresh = $makeReview();
        Assert::same('utf8mb4_0900_ai_ci', $fresh['review_binding']['inherited_base_table_defaults'][0]['TABLE_COLLATION']);
        $e = Assert::throws(RuntimeException::class, fn () => $compare->invoke($runner, $reviewed, $fresh));
        Assert::same('REVIEWED_STRUCTURE_PREFIX_BINDING_CHANGED', $e->getMessage());
        Assert::same(0, $metadata->writes);
    };
}
foreach (['missing','duplicate','extra'] as $shape) {
    $tests['inherited table metadata '.$shape.' is not qualified'] = static function () use ($runner, $shape): void {
        $metadata = new StructurePrefixTableDefaultsPdo();
        $metadata->shape = $shape;
        $defaults = new ReflectionMethod(MigrationRunner::class, 'structureInheritedBaseTableDefaults');
        $e = Assert::throws(RuntimeException::class, fn () => $defaults->invoke($runner, $metadata,
            ['2026_10_08_000001_guard_active_usoc_course_change.sql']));
        Assert::same('STRUCTURE_PREFIX_INHERITED_TABLE_DEFAULTS_UNQUALIFIED', $e->getMessage());
        Assert::same(0, $metadata->writes);
    };
}
$tests['initial three steps do not bind mutable missing or newly created tables'] = static function () use ($runner): void {
    $metadata = new StructurePrefixTableDefaultsPdo();
    $defaults = new ReflectionMethod(MigrationRunner::class, 'structureInheritedBaseTableDefaults');
    Assert::same([], $defaults->invoke($runner, $metadata,
        ['2026_10_02_000033_allow_usoc_course_change_execution.sql',
         '2026_10_04_000001_harden_uc010_version_governance.sql',
         '2026_10_04_000002_harden_uc010_singleton_state.sql']));
    Assert::same(0, $metadata->reads);
    Assert::same(0, $metadata->writes);
};
$tests['journal creation does not bind its mutable absent presence into the review'] = static function () use ($runner): void {
    $metadata=new StructurePrefixTableDefaultsPdo();
    $defaults=new ReflectionMethod(MigrationRunner::class,'structureInheritedBaseTableDefaults');
    Assert::same([], $defaults->invoke($runner,$metadata,[
        '2026_10_09_000038_add_novice_secretary_decision_journal.sql',
        '2026_10_10_000039_add_uc111_secretary_delivery_hashes.sql',
        '2026_10_10_000040_add_uc111_journal_recipient_lookup_indexes.sql']));
    Assert::same(0,$metadata->reads);
    Assert::same(0,$metadata->writes);
};
$baseArgs = ['--reviewed-plan='.$plan, '--expected-plan-sha256='.$planSha,
    '--expected-schema=migration_lab_prefix_cli', '--expected-server-uuid='.$uuid, '--limit=3'];
foreach ([
    'no implicit execution mode' => [[], 'EXACTLY_ONE_PREFIX_MODE_REQUIRED'],
    'conflicting CLI modes' => [['--plan', '--execute'], 'EXACTLY_ONE_PREFIX_MODE_REQUIRED'],
    'CLI does not allow limit ninety-one' => [['--plan', '--limit=91'], 'STRUCTURE_PREFIX_LIMIT_UNSUPPORTED'],
    'CLI plan refuses execution-only confirmation' => [['--plan', '--confirm=YES'], 'EXECUTION_OPTIONS_REQUIRE_EXECUTE_MODE'],
    'CLI accepts ten at the explicit planning option boundary' => [['--plan', '--limit=10', '--confirm=YES'], 'EXECUTION_OPTIONS_REQUIRE_EXECUTE_MODE'],
    'CLI accepts fourteen at the explicit planning option boundary' => [['--plan', '--limit=14', '--confirm=YES'], 'EXECUTION_OPTIONS_REQUIRE_EXECUTE_MODE'],
    'CLI accepts twenty at the explicit planning option boundary' => [['--plan', '--limit=20', '--confirm=YES'], 'EXECUTION_OPTIONS_REQUIRE_EXECUTE_MODE'],
    'CLI accepts thirty-seven at the explicit planning option boundary' => [['--plan', '--limit=37', '--confirm=YES'], 'EXECUTION_OPTIONS_REQUIRE_EXECUTE_MODE'],
    'CLI thirty-seven planning rejects DEV before connecting' => [['--plan','--limit=37','--expected-schema=sif_dev'], 'STRUCTURE_TRANSITION_PREFIX_REQUIRES_ISOLATED_LAB'],
    'CLI thirty-seven execution rejects DEV before connecting' => [['--execute','--limit=37','--expected-schema=sif_dev',
        '--reviewed-prefix='.$plan,'--expected-prefix-sha256='.$planSha,
        '--confirm=APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX','--writers-quiesced'], 'STRUCTURE_TRANSITION_PREFIX_REQUIRES_ISOLATED_LAB'],
    'CLI accepts twenty-six at the explicit planning option boundary' => [['--plan', '--limit=26', '--confirm=YES'], 'EXECUTION_OPTIONS_REQUIRE_EXECUTE_MODE'],
    'CLI twenty-six planning rejects DEV before connecting' => [['--plan','--limit=26','--expected-schema=sif_dev'], 'STRUCTURE_TRANSITION_PREFIX_REQUIRES_ISOLATED_LAB'],
    'CLI transition planning rejects DEV before connecting' => [['--plan','--limit=15','--expected-schema=sif_dev'], 'STRUCTURE_TRANSITION_PREFIX_REQUIRES_ISOLATED_LAB'],
    'CLI transition twenty rejects DEV before connecting' => [['--plan','--limit=20','--expected-schema=sif_dev'], 'STRUCTURE_TRANSITION_PREFIX_REQUIRES_ISOLATED_LAB'],
    'CLI twenty-six execution rejects DEV before connecting' => [['--execute','--limit=26','--expected-schema=sif_dev',
        '--reviewed-prefix='.$plan,'--expected-prefix-sha256='.$planSha,
        '--confirm=APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX','--writers-quiesced'], 'STRUCTURE_TRANSITION_PREFIX_REQUIRES_ISOLATED_LAB'],
    'CLI plan refuses partial execution-review options' => [['--plan', '--reviewed-prefix=unused'], 'EXECUTION_OPTIONS_REQUIRE_EXECUTE_MODE'],
    'CLI execute refuses implicit confirmation' => [['--execute'], 'EXPLICIT_STRUCTURE_PREFIX_CONFIRMATION_AND_QUIESCENCE_REQUIRED'],
    'CLI execute requires quiescence declaration' => [['--execute', '--confirm=APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX'], 'EXPLICIT_STRUCTURE_PREFIX_CONFIRMATION_AND_QUIESCENCE_REQUIRED'],
    'CLI rejects production target before connecting' => [['--plan', '--expected-schema=factures'], 'EXPLICIT_NONPRODUCTION_STRUCTURE_TARGET_REQUIRED'],
    'CLI refuses repository output before connecting' => [['--plan', '--out-private='.$repo.'/forbidden-prefix-output.json'], 'NEW_PRIVATE_OUTPUT_OUTSIDE_CHECKOUT_REQUIRED'],
] as $name => [$extra, $expectedCode]) {
    $tests[$name] = static function () use ($repo, $baseArgs, $extra, $expectedCode): void {
        // Last value for an option is made explicit; getopt otherwise returns
        // an array for repeated options, which is separately invalid.
        $arguments = [];
        foreach (array_merge($baseArgs, $extra) as $argument) {
            $key = explode('=', $argument, 2)[0];
            $arguments[$key] = $argument;
        }
        $childEnvironment=['SIF_ENV' => 'test', 'SIF_DB_DSN' => 'mysql:host=127.0.0.1;port=1;dbname=migration_lab_prefix_cli;charset=utf8mb4',
            'SIF_DB_USER' => 'synthetic', 'SIF_DB_PASSWORD' => 'synthetic-unusable-value'];
        // A packaged native PHP may need its non-secret shared-library path.
        // Preserve only that loader setting, never the parent's credentials.
        foreach(['LD_LIBRARY_PATH','PHP_INI_SCAN_DIR','PHPRC'] as $loaderKey) {
            $loaderValue=getenv($loaderKey);
            if(is_string($loaderValue) && $loaderValue!=='') $childEnvironment[$loaderKey]=$loaderValue;
        }
        $process = proc_open(array_merge([PHP_BINARY, $repo.'/sif/scripts/apply-structure-migration-prefix.php'],
            array_values($arguments)), [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $repo,
            $childEnvironment);
        if (!is_resource($process)) throw new RuntimeException('CLI fixture unavailable');
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]); $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        Assert::same(2, proc_close($process));
        Assert::same('', $stdout);
        $result = json_decode($stderr, true, 512, JSON_THROW_ON_ERROR);
        Assert::same($expectedCode, $result['error_code']);
        Assert::same(false, $result['application_allowed']);
        Assert::same(false, str_contains($stderr, 'synthetic-unusable-value'));
    };
}
$passed = 0;
$tests['all newly qualified request limits38 through89 retain lab-only scope'] = static function () use ($runner,$db,$uuid): void {
    $request=new ReflectionMethod(MigrationRunner::class,'assertStructurePrefixRequest');
    $scope=new ReflectionMethod(MigrationRunner::class,'structurePrefixScope');
    for($n=38;$n<=89;$n++){
        $request->invoke($runner,'migration_lab_prefix',$uuid,$n);
        Assert::same('FIRST_EIGHTY_NINE_LAB_ONLY_EMPTY_GOVERNANCE_PREFIX',$scope->invoke($runner,$n));
    }
    Assert::same(0,$db->queries);
};
$tests['new90 scope is lab-only and has complete current148 inventory'] = static function()use($runner,$db,$uuid):void {
    (new ReflectionMethod(MigrationRunner::class,'assertStructurePrefixRequest'))->invoke($runner,'migration_lab_prefix',$uuid,90);
    Assert::same('FIRST_NINETY_LAB_ONLY_EMPTY_GOVERNANCE_PREFIX',(new ReflectionMethod(MigrationRunner::class,'structurePrefixScope'))->invoke($runner,90));
    Assert::same(0,$db->queries);
};
$tests['baseline90 binds a monotone exact set and rejects equal-count swaps'] = static function()use($runner):void {
    $compare=new ReflectionMethod(MigrationRunner::class,'structureBindingMatches');
    $class=\Prisma\Sif\Database\SifBaselineCheckReconciliationGuard::class;
    $make=static fn(array$names):array=>['baseline90_check_floor'=>count($names),'baseline90_check_names'=>$names,'selected_files'=>[$class::MIGRATION=>$class::SOURCE_SHA256],'limit'=>90];
    $progress=static fn(array$names):array=>['check_count'=>count($names),'present_names'=>$names];
    $a=$make(['chk_a']);$ab=$make(['chk_a','chk_b']);$b=$make(['chk_b']);
    Assert::same(true,$compare->invoke($runner,$a,$ab,null,$progress(['chk_a','chk_b'])));
    Assert::same(false,$compare->invoke($runner,$a,$b,null,$progress(['chk_b'])));
    Assert::same(false,$compare->invoke($runner,$ab,$a,null,$progress(['chk_a'])));
    Assert::same(false,$compare->invoke($runner,$a,$a,null,$progress([])));
    Assert::same(true,$compare->invoke($runner,$a,$a,null,$progress(['chk_a'])));
    Assert::same(false,$compare->invoke($runner,$a,$ab,null,null));
    $bad=$ab;$bad['target']='drift';Assert::same(false,$compare->invoke($runner,$a,$bad,null,$progress(['chk_a','chk_b'])));
    $bad=$ab;$bad['baseline90_check_names']=['chk_b','chk_a'];Assert::same(false,$compare->invoke($runner,$a,$bad,null,$progress(['chk_b','chk_a'])));
};
$tests['baseline90 progress keeps names as well as count across chunks'] = static function()use($runner):void {
    $method=new ReflectionMethod(MigrationRunner::class,'assertBaselineCheckProgress');$minimum=null;$names=null;
    foreach([[],['chk_a'],['chk_a','chk_b']]as$current){$args=[['check_count'=>count($current),'present_names'=>$current],&$minimum,&$names];$method->invokeArgs($runner,$args);Assert::same($current,$names);}
    $args=[['check_count'=>2,'present_names'=>['chk_b','chk_c']],&$minimum,&$names];
    $e=Assert::throws(RuntimeException::class,fn()=>$method->invokeArgs($runner,$args));Assert::same('STRUCTURE_PREFIX_BASELINE_CHECK_PROGRESS_REGRESSED',$e->getMessage());
};
$tests['dashboard88 permits only the exact one-way ledger-accredited completion'] = static function () use ($runner): void {
    $compare=new ReflectionMethod(MigrationRunner::class,'structureBindingMatches');
    $name=\Prisma\Sif\Database\SifUnregisteredDashboardSchemaGuard::RECONCILIATION_MIGRATION;
    $legacy=['dashboard25_profile'=>'LEGACY_ZERO_CHECKS','dashboard_table_definition_profile'=>'LEGACY_INITIAL95','dashboard88_check_floor'=>0,'selected_files'=>[$name=>'ef299382e3e851b58a48955726733a5b238a6bb10732db070afa060c075ac97d'],'limit'=>89,'target'=>['schema'=>'migration_lab_a'],'implementation_sha256'=>['a'=>'sha']];
    $complete=$legacy;$complete['dashboard25_profile']='CANONICAL_CREATION_OR_COMPLETE';$complete['dashboard88_check_floor']=8;
    $progress=['check_count'=>8,'eligible'=>true,'registered'=>false];
    Assert::same(true,$compare->invoke($runner,$legacy,$complete,$progress));
    Assert::same(false,$compare->invoke($runner,$complete,$legacy,$progress));
    Assert::same(false,$compare->invoke($runner,$legacy,$complete,null));
    Assert::same(false,$compare->invoke($runner,$legacy,$complete,['check_count'=>8,'eligible'=>false]));
    Assert::same(false,$compare->invoke($runner,$legacy,$complete,['check_count'=>7,'eligible'=>true]));
    foreach(['target','limit','implementation_sha256','selected_files','dashboard_table_definition_profile']as$key){
        $changed=$complete;$changed[$key]='changed';
        Assert::same(false,$compare->invoke($runner,$legacy,$changed,$progress));
    }
    $unselected=$legacy;$unselected['selected_files']=[];$other=$unselected;$other['dashboard25_profile']='CANONICAL_CREATION_OR_COMPLETE';
    Assert::same(false,$compare->invoke($runner,$unselected,$other,$progress));
    $partial5=$legacy;$partial5['dashboard88_check_floor']=5;
    $partial3=$legacy;$partial3['dashboard88_check_floor']=3;
    $partial6=$legacy;$partial6['dashboard88_check_floor']=6;
    Assert::same(false,$compare->invoke($runner,$partial5,$partial3,['check_count'=>3,'eligible'=>true]));
    Assert::same(true,$compare->invoke($runner,$partial5,$partial6,['check_count'=>6,'eligible'=>true]));
    Assert::same(false,$compare->invoke($runner,$partial5,$partial6,['check_count'=>6,'eligible'=>false]));
    Assert::same(false,$compare->invoke($runner,$complete,$partial6,['check_count'=>6,'eligible'=>true]));
    Assert::same(false,$compare->invoke($runner,$partial5,$partial5,['check_count'=>3,'eligible'=>true]));
    Assert::same(true,$compare->invoke($runner,$partial5,$partial5,['check_count'=>5,'eligible'=>true]));
    $differentDefaults=$complete;$differentDefaults['dashboard_table_definition_profile']='CANONICAL_CREATE';
    Assert::same(false,$compare->invoke($runner,$legacy,$differentDefaults,$progress));
    Assert::same(false,$compare->invoke($runner,$complete,$differentDefaults,$progress));

};
$tests['dashboard CHECK progress is monotone across committed chunks'] = static function () use ($runner): void {
    $method=new ReflectionMethod(MigrationRunner::class,'assertDashboardCheckProgress');$minimum=null;
    foreach([0,0,1,2,3,4,5,6,7,8,8]as$count){$progress=['check_count'=>$count];$args=[$progress,&$minimum];$method->invokeArgs($runner,$args);Assert::same($count,$minimum);}
    $args=[['check_count'=>7],&$minimum];
    $e=Assert::throws(RuntimeException::class,fn()=>$method->invokeArgs($runner,$args));
    Assert::same('STRUCTURE_PREFIX_DASHBOARD_CHECK_PROGRESS_REGRESSED',$e->getMessage());
};
$failed = 0;
foreach ($tests as $name => $test) {
    try { $test(); ++$passed; echo 'PASS '.$name.PHP_EOL; }
    catch (Throwable $e) { ++$failed; echo 'FAIL '.$name.': '.$e->getMessage().PHP_EOL; }
}
echo "RESULT {$passed} PASS / {$failed} FAIL", PHP_EOL;
exit($failed === 0 ? 0 : 1);
