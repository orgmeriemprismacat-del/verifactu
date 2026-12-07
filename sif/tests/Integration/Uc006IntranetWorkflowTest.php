<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\PaymentApiHttpServer;
use Prisma\Sif\Tests\Support\TestDatabase;

require_once dirname(__DIR__, 3) . '/intranet/EnrollmentCancellationWorkflow.php';
require_once dirname(__DIR__, 3) . '/intranet/EnrollmentCancellationAcademicService.php';
require_once dirname(__DIR__, 3) . '/intranet/UsocMoodleCourseWithdrawal.php';
require_once dirname(__DIR__, 3) . '/intranet/SifInternalApiClient.php';

final class Uc006IntranetWorkflowTest
{
    public function testCommittedCreditThenMoodleFailureAndRecoveryNeverRepeatsMoney(): void
    {
        $db = TestDatabase::fresh();
        $decision = (new CompositePaymentAuditTest())->cancellation($db);
        $web = $this->web();
        [$current, $previous] = $this->campuses();
        $moodle = new \UsocMoodleCourseWithdrawal($current, $previous);
        $outage = true;
        $academic = new \EnrollmentCancellationAcademicService($web, static function (string $c, string $u) use (&$outage, $moodle): array {
            if ($outage) { throw new \RuntimeException('Synthetic Moodle outage'); }
            return $moodle->withdraw($c, $u);
        });
        PaymentApiHttpServer::run(function (PaymentApiHttpServer $http) use ($db, $web, $academic, $decision, &$outage, $current, $previous): void {
            $workflow = $this->workflow($http, $academic);
            $requests = [10 => 'uc086-composite-cancellation'];
            $execute = $workflow->handle('execute', 10, 'uc086-api-actor', ['GESTIO'], ['decision' => $decision], $requests);
            Assert::same('ECONOMIC_FISCAL_APPLIED', $execute['state']);
            $before = $db->query('SELECT * FROM enrollment_fund_movement ORDER BY ID')->fetchAll(\PDO::FETCH_ASSOC);
            $input = ['motiu' => $decision['administrative_reason'], 'suppress_student_notification' => false];
            $review = $workflow->handle('complete', 10, 'uc086-api-actor', ['GESTIO'], $input, $requests);
            Assert::same('ACADEMIC_REVIEW_REQUIRED', $review['state']);
            Assert::same('X', $web->query('SELECT `INSC CURS` FROM inscripcions')->fetchColumn());
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM notification_outbox')->fetchColumn());
            // Closing/reopening the UI must resume the frozen decision, not preview consumed funds.
            $preview = $workflow->handle('preview', 10, 'uc086-api-actor', ['GESTIO'], [], $requests);
            Assert::same(true, $preview['resume']);
            Assert::same('120.00', $preview['decision']['credit_amount']);
            $outage = false;
            $completed = $workflow->handle('complete', 10, 'uc086-api-actor', ['GESTIO'], $input, $requests);
            Assert::same('COMPLETED', $completed['state']);
            $again = $workflow->handle('complete', 10, 'uc086-api-actor', ['GESTIO'], $input, $requests);
            Assert::same(true, $again['idempotency_reused']);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM credit_balance')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM notification_outbox')->fetchColumn());
            Assert::same($before, $db->query('SELECT * FROM enrollment_fund_movement ORDER BY ID')->fetchAll(\PDO::FETCH_ASSOC));
            Assert::same('120.00', $web->query('SELECT PAGAMENT FROM inscripcions')->fetchColumn());
            Assert::same('120.00', $web->query('SELECT A_PAGAR FROM inscripcions')->fetchColumn());
            foreach ([$current, $previous] as $campus) {
                Assert::same(0, (int) $campus->query('SELECT COUNT(*) FROM mdl_user_enrolments')->fetchColumn());
                Assert::same(0, (int) $campus->query('SELECT COUNT(*) FROM mdl_role_assignments')->fetchColumn());
            }
        }, ['SIF_ENROLLMENT_CANCELLATION_MANAGE_ROLES' => 'GESTIO']);
    }

    public function testUnresolvedEconomyAndWrongEnrollmentNeverReachAcademicWriter(): void
    {
        $db = TestDatabase::fresh();
        (new CompositePaymentAuditTest())->cancellation($db);
        $web = $this->web();
        $academic = new \EnrollmentCancellationAcademicService($web, static fn (): array => throw new \RuntimeException('Must not run'));
        PaymentApiHttpServer::run(function (PaymentApiHttpServer $http) use ($web, $academic): void {
            $workflow = $this->workflow($http, $academic);
            $requests = [10 => 'uc086-composite-cancellation'];
            Assert::throws(\RuntimeException::class, fn () => $workflow->handle('complete', 10, 'uc086-api-actor', ['GESTIO'], ['motiu' => 'Anything'], $requests), 409);
            $requests = [11 => 'uc086-composite-cancellation'];
            $web->exec('UPDATE inscripcions SET ID=11');
            Assert::throws(\RuntimeException::class, fn () => $workflow->handle('complete', 11, 'uc086-api-actor', ['GESTIO'], ['motiu' => 'Anything'], $requests), 409);
            Assert::same('1', $web->query('SELECT `INSC CURS` FROM inscripcions')->fetchColumn());
        }, ['SIF_ENROLLMENT_CANCELLATION_MANAGE_ROLES' => 'GESTIO']);
    }

    public function testUnknownOrEntityUsocModelCannotUseOrdinaryCancellation(): void
    {
        $web = $this->web();
        $academic = new \EnrollmentCancellationAcademicService($web, static fn (): array => []);
        foreach (['ENTITY_FINANCING', '', 'UNKNOWN'] as $model) {
            $stmt = $web->prepare('UPDATE inscripcions SET TIPUS_DESC=4,USOC_PAYMENT_MODEL=?'); $stmt->execute([$model]);
            Assert::throws(\RuntimeException::class, fn () => $academic->assertEligible(10), 409);
        }
        $web->exec("UPDATE inscripcions SET USOC_PAYMENT_MODEL='AFFILIATE_DISCOUNT'");
        $academic->assertEligible(10);
        Assert::same('1', $web->query('SELECT `INSC CURS` FROM inscripcions')->fetchColumn());
    }

    public function testLostSifAcknowledgementReusesDurableAcademicMarker(): void
    {
        $web = $this->web();
        $academic = new \EnrollmentCancellationAcademicService($web, static fn (): array => ['current' => 'ABSENT', 'previous' => 'ABSENT']);
        $first = $academic->complete(10, 'request-1', 'actor-1', 'Approved cancellation');
        $before = $web->query('SELECT * FROM inscripcions')->fetch(\PDO::FETCH_ASSOC);
        $again = $academic->complete(10, 'request-1', 'actor-1', 'Approved cancellation');
        Assert::same('CANCELLED', $first['legacy_status']);
        Assert::same('ALREADY_CANCELLED', $again['legacy_status']);
        Assert::same($before, $web->query('SELECT * FROM inscripcions')->fetch(\PDO::FETCH_ASSOC));
        Assert::throws(\RuntimeException::class, fn () => $academic->complete(10, 'request-2', 'actor-1', 'Approved cancellation'), 409);
        Assert::throws(\RuntimeException::class, fn () => $academic->complete(10, 'request-1', 'actor-2', 'Approved cancellation'), 409);
    }

    private function workflow(PaymentApiHttpServer $http, \EnrollmentCancellationAcademicService $academic): \EnrollmentCancellationWorkflow
    {
        $address = (new \ReflectionProperty($http, 'address'))->getValue($http);
        $metadata = new \ReflectionClass(PaymentApiHttpServer::class);
        $previous = getenv('SIF_INTERNAL_API_ALLOW_HTTP');
        putenv('SIF_INTERNAL_API_ALLOW_HTTP=1');
        try {
            $client = new \SifInternalApiClient(url: 'http://' . $address . '/api/factures/query.php',
                keyId: $metadata->getConstant('KEY'), secret: $metadata->getConstant('SECRET'),
                cancellationUrl: 'http://' . $address . '/api/enrollment-cancellations/manage.php');
        } finally { putenv($previous === false ? 'SIF_INTERNAL_API_ALLOW_HTTP' : 'SIF_INTERNAL_API_ALLOW_HTTP=' . $previous); }
        return new \EnrollmentCancellationWorkflow(
            fn (string $actor, array $roles, array $payload): array => $client->manageEnrollmentCancellation($actor, $roles, $payload),
            fn (int $i, string $q, string $a, string $r): array => $academic->complete($i, $q, $a, $r),
            fn (int $i) => $academic->assertEligible($i));
    }

    private function connection(string $name): \PDO
    {
        TestDatabase::connect(); // Existing environment/localhost safety checks.
        $dsn = (string) getenv('SIF_DB_DSN');
        $database = 'sif_test_uc006_' . $name;
        $dsn = preg_replace('/dbname=[^;]+/', 'dbname=' . $database, $dsn);
        $db = new \PDO($dsn, (string) getenv('SIF_DB_USER'), (string) getenv('SIF_DB_PASSWORD'), [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC, \PDO::ATTR_EMULATE_PREPARES => false]);
        Assert::same($database, $db->query('SELECT DATABASE()')->fetchColumn());
        return $db;
    }

    private function web(): \PDO
    {
        $db = $this->connection('web');
        $db->exec('DROP TABLE IF EXISTS inscripcions');
        $db->exec('CREATE TABLE inscripcions (ID INT PRIMARY KEY,`ANY` VARCHAR(4),MES VARCHAR(2),CURS VARCHAR(30),Grup VARCHAR(10),usuari VARCHAR(80),CORREU VARCHAR(120),`INSC CURS` VARCHAR(1),PERENNE VARCHAR(1),TIPUS_DESC INT,USOC_PAYMENT_MODEL VARCHAR(30),OBSERVACIONS TEXT,QUI_BAIXA VARCHAR(120),MOTIU_BAIXA VARCHAR(80),DATA_BAIXA DATETIME NULL,A_PAGAR DECIMAL(10,2),PAGAMENT DECIMAL(10,2)) ENGINE=InnoDB');
        $db->exec("INSERT INTO inscripcions VALUES (10,'2026','10','COURSE','A','student-1','student@example.test','1','1',0,NULL,'',NULL,NULL,NULL,120,120)");
        return $db;
    }

    private function campuses(): array
    {
        $databases = [];
        foreach (['moodle', 'moodle_previous'] as $name) {
            $db = $this->connection($name);
            foreach (['mdl_user_enrolments', 'mdl_role_assignments', 'mdl_context', 'mdl_enrol', 'mdl_user', 'mdl_course'] as $table) { $db->exec('DROP TABLE IF EXISTS ' . $table); }
            foreach (['mdl_course' => 'id INT PRIMARY KEY,shortname VARCHAR(80)', 'mdl_user' => 'id INT PRIMARY KEY,username VARCHAR(80)',
                'mdl_enrol' => 'id INT PRIMARY KEY,enrol VARCHAR(30),courseid INT', 'mdl_user_enrolments' => 'id INT PRIMARY KEY,enrolid INT,userid INT',
                'mdl_context' => 'id INT PRIMARY KEY,contextlevel INT,instanceid INT', 'mdl_role_assignments' => 'id INT PRIMARY KEY,userid INT,contextid INT'] as $table => $columns) { $db->exec('CREATE TABLE ' . $table . ' (' . $columns . ') ENGINE=InnoDB'); }
            $db->exec("INSERT INTO mdl_course VALUES (1,'2026COURSE10A'),(2,'COURSE')");
            $db->exec("INSERT INTO mdl_user VALUES (1,'student-1')");
            $db->exec("INSERT INTO mdl_enrol VALUES (1,'manual',1),(2,'manual',2)");
            $db->exec('INSERT INTO mdl_user_enrolments VALUES (1,1,1),(2,2,1)');
            $db->exec('INSERT INTO mdl_context VALUES (1,50,1),(2,50,2)');
            $db->exec('INSERT INTO mdl_role_assignments VALUES (1,1,1),(2,1,2)');
            $databases[] = $db;
        }
        return $databases;
    }
}
