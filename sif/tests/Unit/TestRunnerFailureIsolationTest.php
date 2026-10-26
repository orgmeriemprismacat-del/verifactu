<?php
declare(strict_types=1);
namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Tests\Support\Assert;

/** Runs the actual suite entrypoint with synthetic test files and DB bootstrap. */
final class TestRunnerFailureIsolationTest
{
    public function testLoadErrorIsFailedAndIndependentTestsStillExecute(): void
    {
        $r=$this->runFixture([
            'BrokenTest.php'=>"<?php namespace Prisma\\Sif\\Tests\\Unit; class PartialTest {public function testGhost(){echo 'GHOST_SHOULD_NOT_RUN';}} throw new \\Error('fixture missing dependency');",
            'HealthyTest.php'=>$this->healthy(),
        ]);
        Assert::same(1,$r['exit']);
        Assert::stringContainsString('[FAIL] LOAD Unit/BrokenTest.php: fixture missing dependency',$r['out']);
        Assert::stringContainsString('HealthyTest::testIndependent',$r['out']);
        Assert::stringContainsString('1 passed, 1 failed',$r['out']);
        Assert::same(false,str_contains($r['out'],'GHOST_SHOULD_NOT_RUN'));
    }

    public function testParseErrorDoesNotHideIndependentResults(): void
    {
        $r=$this->runFixture(['BrokenTest.php'=>'<?php syntax error','HealthyTest.php'=>$this->healthy()]);
        Assert::same(1,$r['exit']);
        Assert::stringContainsString('[FAIL] LOAD Unit/BrokenTest.php:',$r['out']);
        Assert::stringContainsString('1 passed, 1 failed',$r['out']);
    }

    public function testConstructorErrorIsFailedAndOtherClassesStillExecute(): void
    {
        $r=$this->runFixture([
            'ConstructorTest.php'=>"<?php namespace Prisma\\Sif\\Tests\\Unit; class ConstructorTest {public function __construct(){throw new \\RuntimeException('fixture constructor');} public function testNever(){}}",
            'HealthyTest.php'=>$this->healthy(),
        ]);
        Assert::same(1,$r['exit']);
        Assert::stringContainsString('ConstructorTest::__construct: fixture constructor',$r['out']);
        Assert::stringContainsString('1 passed, 1 failed',$r['out']);
    }

    public function testMethodFailureStillFailsTheSuite(): void
    {
        $r=$this->runFixture([
            'AssertionTest.php'=>"<?php namespace Prisma\\Sif\\Tests\\Unit; class AssertionTest {public function testFailure(){throw new \\RuntimeException('fixture assertion');}}",
            'HealthyTest.php'=>$this->healthy(),
        ]);
        Assert::same(1,$r['exit']);
        Assert::stringContainsString('AssertionTest::testFailure: fixture assertion',$r['out']);
        Assert::stringContainsString('1 passed, 1 failed',$r['out']);
    }

    public function testHealthySuitePassesAndAbstractCasesAreNotInstantiated(): void
    {
        $r=$this->runFixture([
            'HealthyTest.php'=>$this->healthy(),
            'AbstractTest.php'=>"<?php namespace Prisma\\Sif\\Tests\\Unit; abstract class AbstractTest {public function testAbstract(){throw new \\RuntimeException('must not execute');}}",
        ]);
        Assert::same(0,$r['exit']);
        Assert::stringContainsString('1 passed, 0 failed',$r['out']);
    }

    public function testEmptySuiteCannotReportSuccess(): void
    {
        $r=$this->runFixture([]);
        Assert::same(1,$r['exit']);
        Assert::stringContainsString('0 passed, 0 failed',$r['out']);
    }

    public function testInfrastructureFailureStopsBeforeLoadingTests(): void
    {
        $r=$this->runFixture(['HealthyTest.php'=>$this->healthy()],true);
        Assert::same(1,$r['exit']);
        Assert::stringContainsString('[INFRASTRUCTURE FAIL] fixture infrastructure',$r['err']);
        Assert::same(false,str_contains($r['out'],'[PASS]'));
    }


    public function testGlobalClassesFromDifferentFilesAreIsolated(): void
    {
        $r=$this->runFixture([
            'FirstTest.php'=>'<?php namespace {class SharedActor {}} namespace Prisma\Sif\Tests\Unit {class FirstTest {public function testFirst(){}}}',
            'SecondTest.php'=>'<?php namespace {class SharedActor {}} namespace Prisma\Sif\Tests\Unit {class SecondTest {public function testSecond(){}}}',
        ]);
        Assert::same(0,$r['exit']);
        Assert::stringContainsString('2 passed, 0 failed',$r['out']);
    }

    public function testUncatchableFatalErrorIsFailedAndOtherFilesStillRun(): void
    {
        $r=$this->runFixture([
            'BrokenTest.php'=>'<?php class DuplicateActor {} class DuplicateActor {}',
            'HealthyTest.php'=>$this->healthy(),
        ]);
        Assert::same(1,$r['exit']);
        Assert::stringContainsString('[FAIL] PROCESS Unit/BrokenTest.php: incomplete worker result',$r['out']);
        Assert::stringContainsString('1 passed, 1 failed',$r['out']);
    }

    public function testPrematureSuccessfulExitCannotTurnIntoPass(): void
    {
        $r=$this->runFixture(['BrokenTest.php'=>'<?php exit(0);','HealthyTest.php'=>$this->healthy()]);
        Assert::same(1,$r['exit']);
        Assert::stringContainsString('incomplete worker result (exit 0)',$r['out']);
        Assert::stringContainsString('1 passed, 1 failed',$r['out']);
    }

    public function testWorkerRequiresParentSuiteLock(): void
    {
        $r=$this->runFixture(['HealthyTest.php'=>$this->healthy()],false,0);
        Assert::same(1,$r['exit']);
        Assert::stringContainsString('requires the parent suite lock',$r['out']);
        Assert::stringContainsString('0 passed, 1 failed',$r['out']);
    }


    public function testExplicitFixtureDependencyDoesNotExecuteItsTestsTwice(): void
    {
        $r=$this->runFixture([
            'HelperTest.php'=>'<?php namespace Prisma\Sif\Tests\Unit; class SharedFixture {} class HelperTest {public function testHelper(){}}',
            'DependentTest.php'=>"<?php namespace Prisma\\Sif\\Tests\\Unit; require_once __DIR__.'/HelperTest.php'; class ChildFixture extends SharedFixture {} class DependentTest {public function testDependent(){new ChildFixture();}}",
        ]);
        Assert::same(0,$r['exit']);
        Assert::stringContainsString('2 passed, 0 failed',$r['out']);
    }

    private function healthy(): string
    {
        return '<?php namespace Prisma\Sif\Tests\Unit; class HealthyTest {public function testIndependent(){}}';
    }

    private function runFixture(array $files,bool $brokenInfrastructure=false,int $lockOwner=321): array
    {
        $root=dirname(__DIR__,3).'/work/runner-'.bin2hex(random_bytes(8));
        mkdir($root.'/Unit',0700,true);
        try {
            copy(dirname(__DIR__).'/run-tests.php',$root.'/run-tests.php');
            copy(dirname(__DIR__).'/run-test-file.php',$root.'/run-test-file.php');
            file_put_contents($root.'/bootstrap.php', <<<'BOOTSTRAP'
<?php
namespace Prisma\Sif\Tests\Support;
final class TestDatabase {
    public static function connect(): object {return new FixtureDatabase();}
    public static function fresh(): void {
        if (getenv('RUNNER_TEST_FAIL_INFRA')==='1') throw new \RuntimeException('fixture infrastructure');
    }
}
final class FixtureDatabase {
    public function query(string $sql): object {return new FixtureStatement(str_contains($sql,'CONNECTION_ID') ? 321 : 'runner_fixture');}
    public function prepare(string $sql): object {return new FixtureStatement(str_contains($sql,'IS_USED_LOCK') ? (int)getenv('RUNNER_TEST_LOCK_OWNER') : 1);}
}
final class FixtureStatement {
    public function __construct(private mixed $value) {}
    public function execute(array $args): bool {return true;}
    public function fetchColumn(): mixed {return $this->value;}
}
BOOTSTRAP);
            foreach($files as $name=>$code) file_put_contents($root.'/Unit/'.$name,$code);
            $process=proc_open([PHP_BINARY,'-d','display_errors=stderr',$root.'/run-tests.php'],
                [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,
                ['RUNNER_TEST_FAIL_INFRA'=>$brokenInfrastructure?'1':'0','RUNNER_TEST_LOCK_OWNER'=>(string)$lockOwner]);
            if (!is_resource($process)) throw new \RuntimeException('Could not start fixture PHP');
            fclose($pipes[0]);$out=stream_get_contents($pipes[1]);fclose($pipes[1]);
            $err=stream_get_contents($pipes[2]);fclose($pipes[2]);
            return ['exit'=>proc_close($process),'out'=>$out,'err'=>$err];
        } finally {
            foreach(glob($root.'/Unit/*')?:[] as $file) unlink($file);
            rmdir($root.'/Unit');
            foreach(glob($root.'/*')?:[] as $file) unlink($file);
            rmdir($root);
        }
    }
}
