<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\AcademicEconomicStateEventRepository;
use Prisma\Sif\Repository\EnrollmentCancellationCaseRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Service\EnrollmentCancellationFinalizeService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class EnrollmentCancellationFinalizeServiceTest
{
    public function testConcurrentAcademicAndCommunicationRetriesCreateOneEventAndOneMessage(): void
    {
        $db = TestDatabase::fresh();
        [, $requestId] = $this->preparedService($db);
        $worker = tempnam(sys_get_temp_dir(), 'uc006-finalize-');
        $code = <<<'PHP'
<?php
require BOOTSTRAP_PATH;
$db = Prisma\Sif\Tests\Support\TestDatabase::connect();
$service = new Prisma\Sif\Service\EnrollmentCancellationFinalizeService($db,
    new Prisma\Sif\Repository\EnrollmentCancellationCaseRepository(new Prisma\Sif\Domain\UuidGenerator()),
    new Prisma\Sif\Repository\AcademicEconomicStateEventRepository(new Prisma\Sif\Domain\UuidGenerator()),
    new Prisma\Sif\Repository\NotificationOutboxRepository(new Prisma\Sif\Domain\UuidGenerator()));
echo "READY\n"; flush();
$service->recordAcademic('CANCEL-FINALIZE-1', 'operator-1', [
    'legacy_status'=>'CANCELLED','moodle_status'=>'NOT_APPLICABLE','recipient_hash'=>hash('sha256','student@example.test')]);
echo json_encode($service->communicate('CANCEL-FINALIZE-1','operator-1',false),JSON_THROW_ON_ERROR);
PHP;
        file_put_contents($worker, str_replace('BOOTSTRAP_PATH', var_export(dirname(__DIR__) . '/bootstrap.php', true), $code));
        $processes = [];
        $db->beginTransaction();
        $stmt = $db->prepare('SELECT STATE FROM enrollment_cancellation_case WHERE REQUEST_ID=? FOR UPDATE'); $stmt->execute([$requestId]);
        try {
            for ($i = 0; $i < 2; ++$i) {
                $process = proc_open([PHP_BINARY, $worker], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes);
                if (!is_resource($process)) { throw new \RuntimeException('Could not start concurrent finalizer'); }
                fclose($pipes[0]); stream_set_timeout($pipes[1], 10);
                $processes[] = [$process, $pipes];
                Assert::same("READY\n", fgets($pipes[1]));
            }
            // Both independent processes contend on the already locked case.
            usleep(100000);
            $db->commit();
            foreach ($processes as [$process, $pipes]) {
                $output = stream_get_contents($pipes[1]);
                $reply = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
                Assert::same('COMPLETED', $reply['state']);
                Assert::same('', stream_get_contents($pipes[2]));
            }
        } finally {
            if ($db->inTransaction()) { $db->rollBack(); }
            foreach ($processes as [$process, $pipes]) {
                if (proc_get_status($process)['running']) { proc_terminate($process); }
                fclose($pipes[1]); fclose($pipes[2]); proc_close($process);
            }
            unlink($worker);
        }
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM academic_economic_state_event')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM notification_outbox')->fetchColumn());
        Assert::same('COMPLETED', $db->query('SELECT STATE FROM enrollment_cancellation_case')->fetchColumn());
    }

    public function testMoodleFailureBecomesRecoverableAcademicReview(): void
    {
        $db = TestDatabase::fresh();
        [$service, $requestId] = $this->preparedService($db);

        $review = $service->recordAcademic(
            $requestId,
            'operator-1',
            [
                'legacy_status' => 'CANCELLED',
                'moodle_status' => 'REVIEW_REQUIRED',
                'academic_state_before' => 'ENROLLED',
                'access_state_before' => 'ACTIVE_OR_UNKNOWN',
                'academic_review_reason' =>
                    'MOODLE_TECHNICAL_FAILURE:4048',
                'recipient_hash' => hash(
                    'sha256',
                    'alumne@example.test'
                ),
            ]
        );

        Assert::same(
            'ACADEMIC_REVIEW_REQUIRED',
            $review['state']
        );
        Assert::same(false, $review['can_communicate']);
        Assert::same('CANCELLATION_ACCESS_REVIEW', $db->query(
            'SELECT ACTION FROM academic_economic_state_event'
        )->fetchColumn());
        Assert::same(
            0,
            (int) $db->query(
                'SELECT COUNT(*) FROM notification_outbox'
            )->fetchColumn()
        );

        $resolved = $service->recordAcademic(
            $requestId,
            'operator-1',
            [
                'legacy_status' => 'ALREADY_CANCELLED',
                'moodle_status' => 'REVOKED',
                'academic_state_before' => 'CANCELLED',
                'access_state_before' => 'UNKNOWN_RETRY',
                'recipient_hash' => hash(
                    'sha256',
                    'alumne@example.test'
                ),
            ]
        );

        Assert::same('ACADEMIC_APPLIED', $resolved['state']);
        Assert::same(true, $resolved['can_communicate']);

        $completed = $service->communicate(
            $requestId,
            'operator-1',
            true
        );

        Assert::same('COMPLETED', $completed['state']);
    }

    public function testCommunicationFailureDoesNotReplayAcademicPhase(): void
    {
        $db = TestDatabase::fresh();
        [$service, $requestId] = $this->preparedService($db);

        $applied = $service->recordAcademic(
            $requestId,
            'operator-1',
            [
                'legacy_status' => 'CANCELLED',
                'moodle_status' => 'NOT_APPLICABLE',
                'academic_state_before' => 'NOT_ENROLLED',
                'access_state_before' => 'NOT_APPLICABLE',
            ]
        );

        Assert::same('ACADEMIC_APPLIED', $applied['state']);

        Assert::throws(
            SifException::class,
            static function () use ($service, $requestId): void {
                $service->communicate(
                    $requestId,
                    'operator-1',
                    false
                );
            },
            422
        );

        $case = $db->query(
            "SELECT STATE
             FROM enrollment_cancellation_case
             WHERE REQUEST_ID = 'CANCEL-FINALIZE-1'"
        )->fetch(\PDO::FETCH_ASSOC);

        Assert::same('ACADEMIC_APPLIED', $case['STATE']);
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*)
                 FROM academic_economic_state_event
                 WHERE CORRELATION_ID =
                    'CANCELLATION|CANCEL-FINALIZE-1'"
            )->fetchColumn()
        );

        $completed = $service->communicate(
            $requestId,
            'operator-1',
            true
        );

        Assert::same('COMPLETED', $completed['state']);
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*)
                 FROM academic_economic_state_event
                 WHERE CORRELATION_ID =
                    'CANCELLATION|CANCEL-FINALIZE-1'"
            )->fetchColumn()
        );
    }

    private function preparedService(\PDO $db): array
    {
        $requestId = 'CANCEL-FINALIZE-1';
        $cases = new EnrollmentCancellationCaseRepository(
            new UuidGenerator()
        );

        $db->beginTransaction();
        $cases->begin(
            $db,
            $requestId,
            42,
            'ADMIN_CANCELLATION',
            'operator-1',
            ['GESTIO'],
            [
                'enrollment_id' => 42,
                'reason_code' => 'ADMIN_CANCELLATION',
            ]
        );
        $cases->attachSnapshot(
            $db,
            $requestId,
            [
                'enrollment_id' => 42,
                'invoice_count' => 0,
                'available_funds' => '0.00',
            ]
        );
        $cases->recordDecision(
            $db,
            $requestId,
            [
                'administrative_reason' => 'Baixa validada',
                'economic_action' => 'NO_RETURN',
                'fiscal_action' => 'NO_FISCAL_EFFECT',
            ],
            [
                'economic' => [],
                'fiscal' => [
                    'status' => 'RESOLVED',
                    'action' => 'NO_FISCAL_EFFECT',
                ],
                'can_apply_academic' => true,
            ],
            false
        );
        $db->commit();

        return [
            new EnrollmentCancellationFinalizeService(
                $db,
                $cases,
                new AcademicEconomicStateEventRepository(
                    new UuidGenerator()
                ),
                new NotificationOutboxRepository(
                    new UuidGenerator()
                )
            ),
            $requestId,
        ];
    }
}
