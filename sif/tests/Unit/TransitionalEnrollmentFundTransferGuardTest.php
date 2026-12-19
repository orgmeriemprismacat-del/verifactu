<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\TransitionalEnrollmentFundTransferGuard as Guard;
use Prisma\Sif\Tests\Support\Assert;

final class TransitionalEnrollmentFundTransferGuardTest
{
    private const A='00000000-0000-4000-8000-000000000001';
    private const B='00000000-0000-4000-8000-000000000002';

    public function testSamePlanRegardlessOfOrder(): void
    {
        Guard::assertSamePlan([self::A=>1000,self::B=>2000],[self::B=>2000,self::A=>1000]);
        Assert::same(true,true);
    }

    public function testOneTransferCannotMixPhysicalReceiptRoots(): void
    {
        $parts=[self::A=>1000,self::B=>2000];
        Guard::assertSingleRootPlan($parts,[self::A=>self::A,self::B=>self::A]);
        foreach ([
            [self::A=>self::A,self::B=>self::B],
            [self::A=>self::A],
            [self::A=>self::A,self::B=>'unknown'],
        ] as $roots) {
            $failed=false;
            try { Guard::assertSingleRootPlan($parts,$roots); }
            catch (\DomainException) { $failed=true; }
            Assert::same(true,$failed);
        }
    }

    public function testAtomicBatchManifestGroupsAndPreservesStableIdentity(): void
    {
        $c='00000000-0000-4000-8000-000000000003';
        $payload=['idempotency_key'=>'op-1986','id_insc_origin'=>1,'id_insc_destination'=>2,
            'amount'=>'60.00','order'=>1,'uuid_operation'=>null,'correlation_id'=>'operation-1','notes'=>null];
        $parts=[self::A=>1000,self::B=>2000,$c=>3000];
        $roots=[self::A=>self::A,self::B=>self::A,$c=>$c];
        $batch=Guard::batchChildren($payload,$parts,$roots);
        $children=array_values($batch);
        Assert::same(2,count($batch));
        Assert::same('op-1986',array_key_first($batch));
        Assert::same([self::A=>1000,self::B=>2000],$children[0]['parts']);
        Assert::same([$c=>3000],$children[1]['parts']);
        Assert::same('30.00',$children[0]['input']['amount']);
        Assert::same('30.00',$children[1]['input']['amount']);
        Assert::same($children[0]['input']['correlation_id'],$children[1]['input']['correlation_id']);
        Assert::same($batch,Guard::batchChildren($payload,array_reverse($parts,true),array_reverse($roots,true)));
        Assert::same(true,strlen(array_key_last($batch))<=160);
        Assert::same(true,strlen($children[0]['input']['correlation_id'])<=120);
        $changed=$payload;
        $changed['id_insc_destination']=3;
        $new=Guard::batchChildren($changed,$parts,$roots);
        Assert::same(array_keys($batch),array_keys($new));
        Assert::same(false,$batch['op-1986']['input']['correlation_id']===$new['op-1986']['input']['correlation_id']);
        $new=Guard::batchChildren($payload,[self::A=>2000,self::B=>1000,$c=>3000],$roots);
        Assert::same(false,$batch['op-1986']['input']['correlation_id']===$new['op-1986']['input']['correlation_id']);
        foreach ([
            [$payload,$parts,[self::A=>self::A]],
            [$payload,$parts,$roots+['extra'=>self::A]],
            [$payload,$parts,[self::A=>'unknown',self::B=>self::A,$c=>$c]],
            [$payload,[self::A=>0,self::B=>3000,$c=>3000],$roots],
            [$payload,[self::A=>1000,self::B=>2000,$c=>3001],$roots],
            [array_replace($payload,['idempotency_key'=>'fund|1986|batch|foo']),$parts,$roots],
        ] as $case) {
            $failed=false;
            try { Guard::batchChildren(...$case); }
            catch (\DomainException) { $failed=true; }
            Assert::same(true,$failed);
        }
    }

    public function testBatchReplayIdentityBindsOriginDestinationAndReceiptRoots(): void
    {
        $payload=['idempotency_key'=>'op-1986-policy','id_insc_origin'=>1,'id_insc_destination'=>2,
            'amount'=>'30.00','order'=>1,'uuid_operation'=>null,'correlation_id'=>'operation-2','notes'=>null];
        $parts=[self::A=>1000,self::B=>2000];
        $roots=[self::A=>self::A,self::B=>self::B];
        $original=Guard::batchChildren($payload,$parts,$roots);
        $manifest=$original['op-1986-policy']['input']['correlation_id'];
        foreach ([
            [array_replace($payload,['id_insc_origin'=>3]),$roots],
            [array_replace($payload,['id_insc_destination'=>3]),$roots],
            [$payload,[self::A=>self::B,self::B=>self::A]],
        ] as [$changed,$changedRoots]) {
            $candidate=Guard::batchChildren($changed,$parts,$changedRoots);
            Assert::same('op-1986-policy',array_key_first($candidate));
            Assert::same(false,$manifest===$candidate['op-1986-policy']['input']['correlation_id']);
        }
        Assert::same($original,Guard::batchChildren($payload,$parts,$roots));
    }

    public function testSingleTransferMustMatchPersistedIdentityAndReplayState(): void
    {
        $row=['UUID_MOVEMENT'=>self::A];
        Guard::assertSingleTransferIdentity($row,['uuid_movement'=>self::A,'idempotency_reused'=>false],false);
        Guard::assertSingleTransferIdentity($row,['uuid_movement'=>self::A,'idempotency_reused'=>true],true);
        foreach ([
            [$row,['uuid_movement'=>self::B,'idempotency_reused'=>false],false],
            [$row,['idempotency_reused'=>false],false],
            [$row,['uuid_movement'=>self::A],false],
            [$row,['uuid_movement'=>self::A,'idempotency_reused'=>true],false],
            [$row,['uuid_movement'=>self::A,'idempotency_reused'=>false],true],
            [$row,['uuid_movement'=>self::A,'idempotency_reused'=>1],true],
            [[],['uuid_movement'=>self::A,'idempotency_reused'=>false],false],
            [['UUID_MOVEMENT'=>'invalid'],['uuid_movement'=>'invalid','idempotency_reused'=>false],false],
        ] as [$persisted,$result,$replay]) {
            $failed=false;
            try { Guard::assertSingleTransferIdentity($persisted,$result,$replay); }
            catch (\DomainException) { $failed=true; }
            Assert::same(true,$failed);
        }
    }

    public function testSavepointCleanupPreservesOriginalFailure(): void
    {
        $original=new \DomainException('REVIEW: original operation failure');
        $caught=null;
        try {
            Guard::rethrowAfterSavepointCleanup($original,static function ():void {});
        } catch (\Throwable $e) { $caught=$e; }
        Assert::same($original,$caught);

        foreach (['rollback failed','release failed','transaction lost'] as $message) {
            $caught=null;
            $cleanupFailure=new \RuntimeException($message);
            try {
                Guard::rethrowAfterSavepointCleanup($original,static function () use ($cleanupFailure):void {
                    throw $cleanupFailure;
                });
            } catch (\Throwable $e) { $caught=$e; }
            Assert::same(true,$caught instanceof \Prisma\Sif\Exception\OwningTransactionRollbackRequired);
            Assert::same(true,$caught instanceof \RuntimeException);
            Assert::same($cleanupFailure,$caught->cleanupFailure);
            Assert::same($original,$caught->getPrevious());
            Assert::same(true,str_contains($caught->getMessage(),'rollback owning transaction'));
            Assert::same(true,str_contains($caught->getMessage(),$message));
        }
    }

    public function testSameTotalDoesNotAuthorizeDifferentLot(): void
    {
        foreach ([
            [self::B=>3000],
            [self::A=>2000,self::B=>1000],
            [self::A=>0,self::B=>3000],
            [],
            ['unverified'=>3000],
        ] as $actual) {
            $failed=false;
            try {
                Guard::assertSamePlan([self::A=>1000,self::B=>2000],$actual);
            } catch (\DomainException) {
                $failed=true;
            }
            Assert::same(true,$failed);
        }
    }

    public function testCourseChangeBindingRejectsMissingOrCrossOperationEvidence(): void
    {
        $context=['uuid_event'=>self::A,'uuid_operation'=>self::B,'authorization_ref'=>self::A,
            'source_enrollment_id'=>1,'destination_enrollment_id'=>2,
            'source_idpag'=>10,'destination_idpag'=>20];
        $payload=['id_insc_origin'=>1,'id_insc_destination'=>2,'uuid_operation'=>self::B];
        $authorization=$context+['operation'=>'COURSE_CHANGE'];
        $view=['course_change_authorization'=>$authorization];
        Guard::assertCourseChangeBinding($view,$payload,$context);
        Guard::assertCourseChangeBinding([],$payload,null);
        $cases=[ [['ownership_review_only'=>true],$payload,null],
            [['ownership_review_only'=>true],$payload,$context],
            [$view+['ownership_review_only'=>true],$payload,$context],
            [[], $payload, $context], [$view,$payload,null],
            [['course_change_authorization'=>null],$payload,null],
            [['course_change_authorization'=>array_replace($authorization,['operation'=>'TRANSFER'])],$payload,$context] ];
        foreach ($context as $field=>$value) {
            $missing=$authorization; unset($missing[$field]);
            $cases[]= [['course_change_authorization'=>$missing],$payload,$context];
            $changed=array_replace($authorization,[$field=>is_int($value)?$value+1:'other']);
            $cases[]= [['course_change_authorization'=>$changed],$payload,$context];
            $missingContext=$context; unset($missingContext[$field]);
            $cases[]= [$view,$payload,$missingContext];
        }
        foreach ($payload as $field=>$value) {
            $cases[]= [$view,array_replace($payload,[$field=>is_int($value)?$value+1:self::A]),$context];
        }
        foreach ($cases as [$candidate,$transfer,$expected]) {
            $failed=false;
            try { Guard::assertCourseChangeBinding($candidate,$transfer,$expected); }
            catch (\DomainException) { $failed=true; }
            Assert::same(true,$failed);
        }
    }

    public function testReviewOwnershipCannotAuthorizeTransfer(): void
    {
        $context=['uuid_event'=>self::A,'uuid_operation'=>self::B,'authorization_ref'=>self::A,
            'source_enrollment_id'=>1,'destination_enrollment_id'=>2,
            'source_idpag'=>10,'destination_idpag'=>20];
        $payload=['id_insc_origin'=>1,'id_insc_destination'=>2,'uuid_operation'=>self::B];
        $authorization=$context+['operation'=>'COURSE_CHANGE'];
        foreach ([true,false,null,1,'true'] as $marker) {
            foreach ([null,$context] as $expected) {
                foreach ([[],['course_change_authorization'=>$authorization]] as $extra) {
                    $view=['ownership_review_only'=>$marker,'owner_verified'=>true,
                        'receipts_verified'=>true]+$extra;
                    $failed=false;
                    try { Guard::assertCourseChangeBinding($view,$payload,$expected); }
                    catch (\DomainException $e) {
                        $failed=str_contains($e->getMessage(),'read-only ownership');
                    }
                    Assert::same(true,$failed);
                }
            }
        }
        Guard::assertCourseChangeBinding(['course_change_authorization'=>$authorization],$payload,$context);
        Guard::assertCourseChangeBinding(['owner_verified'=>true],$payload,null);
        Assert::same(true,true);
    }
}
