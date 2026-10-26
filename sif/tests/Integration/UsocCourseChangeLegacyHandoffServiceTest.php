<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\UsocLifecycleExecutionRepository;
use Prisma\Sif\Service\UsocCourseChangeLegacyHandoffService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class UsocCourseChangeLegacyHandoffServiceTest
{
    // UC087 additions PREPARED ONLY in #1307; no native/DB execution here.
    public function testTypedClassificationMismatchDoesNotAdvanceTheHandoff(): void
    {
        [$db,$repository,$requestId]=$this->checkpoint();
        $web=$this->legacy('C','0.00','2026-10-03 15:00:00');
        $web->exec('ALTER TABLE inscripcions ADD TIPUS_DOCUMENT VARCHAR(24) NULL, ADD PAIS_EMISSOR_DOCUMENT CHAR(2) NULL');
        $web->exec("UPDATE inscripcions SET TIPUS_DOCUMENT='PASSAPORT',PAIS_EMISSOR_DOCUMENT='FR'");
        $web->exec("UPDATE inscripcions SET PAIS_EMISSOR_DOCUMENT='DE' WHERE ID=1880");
        Assert::throws(SifException::class,fn()=>(new UsocCourseChangeLegacyHandoffService($repository))->confirm($db,$web,$requestId,'secretaria-test'),409);
        $stored=$repository->findByRequestId($db,$requestId);
        Assert::same('REQUESTED',$stored['STATE']);
        Assert::same('DESTINATION_RESERVED',json_decode((string)$stored['RESULT_JSON'],true)['phase']);
    }

    public function testTypedHandoffFreezesClassificationWithoutChangingHistoricalCheckpoints(): void
    {
        [$db,$repository,$requestId]=$this->checkpoint();
        $web=$this->legacy('C','0.00','2026-10-03 15:00:00');
        $web->exec('ALTER TABLE inscripcions ADD TIPUS_DOCUMENT VARCHAR(24) NULL, ADD PAIS_EMISSOR_DOCUMENT CHAR(2) NULL');
        $web->exec("UPDATE inscripcions SET TIPUS_DOCUMENT='PASSAPORT',PAIS_EMISSOR_DOCUMENT='FR'");
        $service=new UsocCourseChangeLegacyHandoffService($repository);
        Assert::same(true,$service->confirm($db,$web,$requestId,'secretaria-test')['completed']);
        $stored=$repository->findByRequestId($db,$requestId);
        $document=json_decode((string)$stored['RESULT_JSON'],true)['academic_document'];
        Assert::same('PASSAPORT',$document['type']); Assert::same('FR',$document['country']);
        $web->exec("UPDATE inscripcions SET PAIS_EMISSOR_DOCUMENT='DE'");
        Assert::throws(SifException::class,fn()=>$service->confirm($db,$web,$requestId,'secretaria-test'),409);
        Assert::same($stored['RESULT_JSON'],$repository->findByRequestId($db,$requestId)['RESULT_JSON']);
    }

    public function testPendingLegacySourceKeepsExecutionReadyWithoutApplyingEffects(): void
    {
        [$db, $repository, $requestId] = $this->checkpoint();
        $legacy = $this->legacy('1', '0.00', null);

        $result = (new UsocCourseChangeLegacyHandoffService($repository))->confirm(
            $db,
            $legacy,
            $requestId,
            'secretaria-test'
        );

        Assert::same(false, $result['completed']);
        Assert::same(true, $result['ready_for_legacy']);
        Assert::same('DESTINATION_RESERVED', $result['phase']);

        $stored = $repository->findByRequestId($db, $requestId);
        Assert::same('REQUESTED', $stored['STATE']);
        Assert::same(null, $stored['REVIEW_REASON']);
        $payload = json_decode((string) $stored['RESULT_JSON'], true);
        Assert::same('DESTINATION_RESERVED', $payload['phase']);
        Assert::same(false, $payload['effects_applied']);
    }

    public function testClosedLegacySourceAdvancesDurableHandoffAndRetryReusesIt(): void
    {
        [$db, $repository, $requestId] = $this->checkpoint();
        $legacy = $this->legacy('C', '0.00', '2026-10-03 15:00:00');

        $service = new UsocCourseChangeLegacyHandoffService($repository);
        $first = $service->confirm(
            $db,
            $legacy,
            $requestId,
            'secretaria-test'
        );
        $retry = $service->confirm(
            $db,
            $legacy,
            $requestId,
            'secretaria-test'
        );

        Assert::same(true, $first['completed']);
        Assert::same(false, $first['ready_for_legacy']);
        Assert::same('LEGACY_COMPLETED', $first['phase']);
        Assert::same(false, $first['idempotency_reused']);

        Assert::same(true, $retry['completed']);
        Assert::same('LEGACY_COMPLETED', $retry['phase']);
        Assert::same(true, $retry['idempotency_reused']);

        $stored = $repository->findByRequestId($db, $requestId);
        Assert::same('REQUESTED', $stored['STATE']);
        $payload = json_decode((string) $stored['RESULT_JSON'], true);
        Assert::same('LEGACY_COMPLETED', $payload['phase']);
        Assert::same(true, $payload['source_closed']);
        Assert::same(true, $payload['legacy_handoff_completed']);
        Assert::same('C', $payload['legacy_source_status']);
        Assert::same('2026-10-03 15:00:00', $payload['legacy_source_closed_at']);
        Assert::same(false, $payload['effects_applied']);
    }

    public function testClosedSourceWithoutAcademicCompletionMarkerRequiresReview(): void
    {
        [$db, $repository, $requestId] = $this->checkpoint();
        $legacy = $this->legacy(
            'C',
            '0.00',
            '2026-10-03 15:00:00',
            false
        );

        Assert::throws(
            SifException::class,
            static function () use ($db, $legacy, $repository, $requestId): void {
                (new UsocCourseChangeLegacyHandoffService($repository))->confirm(
                    $db,
                    $legacy,
                    $requestId,
                    'secretaria-test'
                );
            },
            409
        );

        $stored = $repository->findByRequestId($db, $requestId);
        Assert::same('REVIEW_REQUIRED', $stored['STATE']);
        Assert::same(
            'LEGACY_ACADEMIC_COMPLETION_NOT_CONFIRMED',
            $stored['REVIEW_REASON']
        );
    }

    public function testPartialLegacyClosureBecomesDurableReviewRequired(): void
    {
        [$db, $repository, $requestId] = $this->checkpoint();
        $legacy = $this->legacy('C', '5.00', '2026-10-03 15:00:00');

        Assert::throws(
            SifException::class,
            static function () use ($db, $legacy, $repository, $requestId): void {
                (new UsocCourseChangeLegacyHandoffService($repository))->confirm(
                    $db,
                    $legacy,
                    $requestId,
                    'secretaria-test'
                );
            },
            409
        );

        $stored = $repository->findByRequestId($db, $requestId);
        Assert::same('REVIEW_REQUIRED', $stored['STATE']);
        Assert::same(
            'LEGACY_SOURCE_NOT_CLOSED_CLEANLY',
            $stored['REVIEW_REASON']
        );
        $payload = json_decode((string) $stored['RESULT_JSON'], true);
        Assert::same('LEGACY_REVIEW_REQUIRED', $payload['phase']);
        Assert::same(false, $payload['legacy_handoff_completed']);
    }

    public function testDestinationMismatchFailsBeforeAdvancingCheckpoint(): void
    {
        [$db, $repository, $requestId] = $this->checkpoint();
        $legacy = $this->legacy('C', '0.00', '2026-10-03 15:00:00');
        $legacy->exec('UPDATE inscripcions SET A_PAGAR=16 WHERE ID=1880');

        Assert::throws(
            SifException::class,
            static function () use ($db, $legacy, $repository, $requestId): void {
                (new UsocCourseChangeLegacyHandoffService($repository))->confirm(
                    $db,
                    $legacy,
                    $requestId,
                    'secretaria-test'
                );
            },
            409
        );

        $stored = $repository->findByRequestId($db, $requestId);
        Assert::same('REVIEW_REQUIRED', $stored['STATE']);
        Assert::same('LEGACY_DESTINATION_MISMATCH', $stored['REVIEW_REASON']);
        $payload = json_decode((string) $stored['RESULT_JSON'], true);
        Assert::same('LEGACY_REVIEW_REQUIRED', $payload['phase']);
        Assert::same(false, $payload['legacy_handoff_completed']);
    }

    public function testMismatchedPayerIdentityOrFinancingModelRequiresReview(): void
    {
        foreach (["UPDATE inscripcions SET DNI='99999999R' WHERE ID=1880",
                  "UPDATE inscripcions SET USOC_PAYMENT_MODEL='AFFILIATE_DISCOUNT' WHERE ID=1880"] as $sql) {
            [$db,$repository,$requestId]=$this->checkpoint();
            $web=$this->legacy('C','0.00','2026-10-03 15:00:00'); $web->exec($sql);
            Assert::throws(SifException::class,fn()=> (new UsocCourseChangeLegacyHandoffService($repository))->confirm($db,$web,$requestId,'secretaria-test'),409);
            $stored=$repository->findByRequestId($db,$requestId);
            Assert::same('REVIEW_REQUIRED',$stored['STATE']); Assert::same('LEGACY_USOC_PAYER_IDENTITY_MISMATCH',$stored['REVIEW_REASON']);
        }
    }
    public function testAlteredDestinationQuoteRequiresReview(): void
    {
        [$db,$repository,$requestId]=$this->checkpoint();
        $web=$this->legacy('C','0.00','2026-10-03 15:00:00');
        $web->exec('UPDATE usoc_enrollment_contract_quote SET ENTITY_AMOUNT=91 WHERE ID_INSC=1880');
        Assert::throws(SifException::class,fn()=> (new UsocCourseChangeLegacyHandoffService($repository))->confirm($db,$web,$requestId,'secretaria-test'),409);
        $stored=$repository->findByRequestId($db,$requestId);
        Assert::same('REVIEW_REQUIRED',$stored['STATE']); Assert::same('LEGACY_DESTINATION_CONTRACT_QUOTE_MISMATCH',$stored['REVIEW_REASON']);
    }
    public function testAnotherActorCannotConfirmOwnedPreparation(): void
    {
        [$db,$repository,$requestId]=$this->checkpoint();
        $web=$this->legacy('C','0.00','2026-10-03 15:00:00');
        Assert::throws(SifException::class,fn()=> (new UsocCourseChangeLegacyHandoffService($repository))->confirm($db,$web,$requestId,'another-actor'),409);
        Assert::same('REQUESTED',$repository->findByRequestId($db,$requestId)['STATE']);
    }

    private function checkpoint(): array
    {
        $db = TestDatabase::fresh();
        $invoice=IssueInvoiceTest::serviceFor($db)->issueInvoice(\Prisma\Sif\Tests\Support\Fixtures::invoicePayload());
        (new \Prisma\Sif\Repository\UsocFinancingCaseRepository(new UuidGenerator()))->recordStudentInvoice($db,880,980,$invoice['uuid_factura'],'10.00','90.00','handoff-test');
        $repository = new UsocLifecycleExecutionRepository(new UuidGenerator());
        $requestId = 'uc013-course-change-880-handoff';

        $request = [
            'target' => [
                'year' => '2027',
                'month' => '01',
                'course' => 'CURS-B',
                'kind' => 'COURSE',
                'title' => 'Curs B',
                'price_id' => 77,
                'contract_quote'=>['base_amount'=>'120.00','discount_amount'=>'20.00','contract_amount'=>'100.00','student_amount'=>'10.00','entity_amount'=>'90.00','contract_ref'=>'synthetic-target','approval_ref'=>'descomptes:77|synthetic-approved'],
                'target_standard_course_amount' => '100.00',
                'target_student_course_amount' => '10.00',
                'management_fee' => '5.00',
            ],
        ];
        $plan = [
            'target' => [
                'target_student_total' => '15.00',
                'target_entity_total' => '90.00',
            ],
        ];

        $db->beginTransaction();
        try {
            $repository->begin(
                $db,
                $requestId,
                'USOC|COURSE_CHANGE|ID_INSC:880',
                880,
                980,
                'COURSE_CHANGE',
                'secretaria-test',
                ['ADMIN'],
                $request,
                $plan
            );
            $repository->recordRequestedResult(
                $db,
                $requestId,
                [
                    'phase' => 'DESTINATION_RESERVED',
                    'source_id_insc' => 880,
                    'destination_id_insc' => 1880,
                    'source_idpag' => 980,
                    'destination_idpag' => 1980,
                    'reservation_marker' => 'SIF-USOC-CC:' . str_repeat('a', 32),
                    'target_student_total' => '15.00',
                    'effects_applied' => false,
                    'source_closed' => false,
                ]
            );
            $db->commit();
        } catch (\Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }

        return [$db, $repository, $requestId];
    }

    private function legacy(string $sourceStatus,string $sourcePayment,?string $closedAt,?bool $academicComplete=null): \PDO
    {
        $db=\Prisma\Sif\Tests\Support\UsocCheckoutWebFixture::create(TestDatabase::connect());
        $db->exec('ALTER TABLE inscripcions ADD DATA_BAIXA DATETIME NULL');
        $stmt=$db->prepare('UPDATE inscripcions SET `INSC CURS`=?,PAGAMENT=?,DATA_BAIXA=? WHERE ID=880');
        $stmt->execute([$sourceStatus,$sourcePayment,$closedAt]);
        $marker='Canvi de curs [SIF-USOC-CC:'.str_repeat('a',32).']';
        if ($academicComplete ?? $sourceStatus==='C') $marker.=' [SIF_USOC_CC_ACADEMIC_COMPLETE:'.str_repeat('a',32).']';
        $stmt=$db->prepare("INSERT INTO inscripcions(ID,IDPAG,`ANY`,MES,CURS,DNI,TIPUS_DESC,VALID_DESC,`INSC CURS`,A_PAGAR,PAGAMENT,USOC_PAYMENT_MODEL,ENTITAT,OBSERVACIONS)
            VALUES(1880,1980,2027,'01','CURS-B','12345678Z',4,1,'0',15,0,'ENTITY_FINANCING','USOC',?)"); $stmt->execute([$marker]);
        $db->exec("INSERT INTO usoc_enrollment_contract_quote VALUES(2,1880,1980,77,2027,'01','CURS-B','synthetic-target','descomptes:77|synthetic-approved','operator','2020-01-01',NULL,120,20,100,10,90)");
        return $db;
    }
}
