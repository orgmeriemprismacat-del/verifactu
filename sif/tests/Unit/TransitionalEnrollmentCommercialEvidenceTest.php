<?php
declare(strict_types=1);
namespace Prisma\Sif\Tests\Unit;
use Prisma\Sif\Service\TransitionalEnrollmentCommercialEvidence as Evidence;
use Prisma\Sif\Tests\Support\Assert;
final class TransitionalEnrollmentCommercialEvidenceTest
{
    public function testActiveAndRetainedProtectionNeedIndependentApproval():void
    {
        $row=['enrollment_id'=>1,'idpag'=>20,'state'=>'1','price_cents'=>9000,'payment_cents'=>12000];
        $p=['enrollment_id'=>1,'idpag'=>20,'state'=>'1','protected_cents'=>9000,
            'approved'=>true,'evidence_ref'=>'quote:1','basis'=>'VERIFIED_ACTIVE_OBLIGATION'];
        Assert::same(9000,Evidence::protectedAmount($row,$p));
        Assert::same(null,Evidence::protectedAmount($row,array_replace($p,['protected_cents'=>0])));
        Assert::same(null,Evidence::protectedAmount($row,array_replace($p,['approved'=>false])));
        $row['state']='X';$p['state']='X';$p['protected_cents']=0;
        Assert::same(null,Evidence::protectedAmount($row,$p));
        $p['basis']='VERIFIED_RETENTION_DECISION';
        Assert::same(0,Evidence::protectedAmount($row,$p));
        Assert::same(null,Evidence::protectedAmount($row,[]));
    }
    public function testReceiptAndDestinationMustBeBoundToVerifiedOwner():void
    {
        $lot='00000000-0000-4000-8000-000000000001';
        $root=['root_movement_uuid'=>'00000000-0000-4000-8000-000000000002',
            'uuid_payment'=>'00000000-0000-4000-8000-000000000003',
            'uuid_factura'=>'00000000-0000-4000-8000-000000000004',
            'line_id'=>100,'root_enrollment_id'=>5,'remaining_cents'=>4000];
        $source=['enrollment_id'=>6,'idpag'=>60];
        $target=['enrollment_id'=>7,'idpag'=>70];$key=str_repeat('a',64);
        $p=$root+['verified'=>true,'evidence_source'=>'ACCOUNTING_APPROVED','evidence_ref'=>'private:1',
            'lot_uuid'=>$lot,'current_enrollment_id'=>6,'current_idpag'=>60,'owner_key'=>$key,
            'destination_enrollment_id'=>7,'destination_idpag'=>70,'destination_owner_key'=>$key,
            'consent_verified'=>true,'consent_ref'=>'private:2','consent_lot_uuid'=>$lot,'consent_cents'=>4000];
        Assert::same($key,Evidence::verifiedOwner($lot,$root,$source,$target,$p));
        Assert::same($key,Evidence::verifiedEconomicOwner($lot,$root,$source,$target,$p));
        foreach ([
            ['evidence_source'=>'PAY_CHECKOUT_DECLARED'],['verified'=>false],['current_idpag'=>61],
            ['uuid_payment'=>$lot],['root_enrollment_id'=>6],['destination_enrollment_id'=>8],
            ['destination_owner_key'=>str_repeat('b',64)],['destination_idpag'=>71],
            ['lot_uuid'=>$root['root_movement_uuid']],['evidence_source'=>'OTP'],['remaining_cents'=>3999],
            ['remaining_cents'=>4001],['remaining_cents'=>'4000'],['remaining_cents'=>null],
        ] as $change) Assert::same(null,Evidence::verifiedOwner($lot,$root,$source,$target,array_replace($p,$change)));
        // Ownership is independent of destination consent (18/12 contract).
        $withoutConsent=$p;
        foreach (['consent_verified','consent_ref','consent_lot_uuid','consent_cents'] as $field) {
            unset($withoutConsent[$field]);
        }
        Assert::same($key,Evidence::verifiedEconomicOwner($lot,$root,$source,$target,$withoutConsent));
        Assert::same(null,Evidence::verifiedOwner($lot,$root,$source,$target,$withoutConsent));
        foreach ([
            ['consent_verified'=>false],['consent_cents'=>3999],
            ['consent_lot_uuid'=>$root['root_movement_uuid']],['consent_ref'=>''],
            ['consent_cents'=>'4000'],['consent_verified'=>1],
        ] as $change) {
            Assert::same($key,Evidence::verifiedEconomicOwner($lot,$root,$source,$target,array_replace($p,$change)));
            Assert::same(null,Evidence::verifiedOwner($lot,$root,$source,$target,array_replace($p,$change)));
        }
        foreach ([
            ['verified'=>false],['owner_key'=>null],['destination_owner_key'=>null],
            ['destination_enrollment_id'=>8],['destination_idpag'=>71],
            ['evidence_source'=>'PAY_CHECKOUT_DECLARED'],['evidence_source'=>'OTP'],
        ] as $change) {
            Assert::same(null,Evidence::verifiedEconomicOwner($lot,$root,$source,$target,array_replace($withoutConsent,$change)));
            Assert::same(null,Evidence::verifiedEconomicOwner($lot,$root,$source,$target,array_replace($p,$change)));
        }
        // Untrusted proof metadata must never select the course-change policy.
        foreach ([
            ['operation'=>'COURSE_CHANGE'],
            ['authorized_course_change'=>true],
            ['consent_required'=>false],
            ['skip_consent'=>true],
            ['operation'=>'COURSE_CHANGE','authorized_course_change'=>true,'consent_required'=>false],
        ] as $metadata) {
            $forged=array_replace($withoutConsent,$metadata);
            Assert::same(null,Evidence::verifiedOwner($lot,$root,$source,$target,$forged));
            Assert::same($key,Evidence::verifiedEconomicOwner($lot,$root,$source,$target,$forged));
            Assert::same(null,Evidence::verifiedEconomicOwner($lot,$root,$source,$target,
                array_replace($forged,['destination_idpag'=>71])));
        }
        Assert::same(null,Evidence::verifiedOwner($lot,$root,$source,null,$p));
        $p['destination_enrollment_id']=null;
        Assert::same($key,Evidence::verifiedOwner($lot,$root,$source,null,$p));
    }
    public function testCourseChangeAuthorizationMustMatchExactServerScope():void
    {
        $source=['enrollment_id'=>6,'idpag'=>60];
        $target=['enrollment_id'=>7,'idpag'=>70];
        $decision=['operation'=>'COURSE_CHANGE','authorized'=>true,'authorization_ref'=>'change:1',
            'source_enrollment_id'=>6,'source_idpag'=>60,'destination_enrollment_id'=>7,'destination_idpag'=>70];
        Assert::same(true,Evidence::matchesCourseChangeAuthorization($source,$target,$decision));
        foreach (array_keys($decision) as $field) {
            $missing=$decision;unset($missing[$field]);
            Assert::same(false,Evidence::matchesCourseChangeAuthorization($source,$target,$missing));
        }
        foreach (['operation'=>'TRANSFER','authorized'=>1,'authorization_ref'=>' ',
            'source_enrollment_id'=>7,'source_idpag'=>61,'destination_enrollment_id'=>8,
            'destination_idpag'=>'70'] as $field=>$value) {
            Assert::same(false,Evidence::matchesCourseChangeAuthorization($source,$target,
                array_replace($decision,[$field=>$value])));
        }
        foreach ([null,true,false,1,'COURSE_CHANGE',[]] as $invalid) {
            Assert::same(false,Evidence::matchesCourseChangeAuthorization($source,$target,$invalid));
        }
        Assert::same(false,Evidence::matchesCourseChangeAuthorization($source,null,$decision));
        Assert::same(false,Evidence::matchesCourseChangeAuthorization($target,$source,$decision));
        Assert::same(false,Evidence::matchesCourseChangeAuthorization($source,$source,
            array_replace($decision,['destination_enrollment_id'=>6,'destination_idpag'=>60])));
        Assert::same(false,Evidence::matchesCourseChangeAuthorization($source,['enrollment_id'=>7,'idpag'=>60],
            array_replace($decision,['destination_idpag'=>60])));
    }
    public function testCourseChangeEventCannotBeReusedAcrossOperations():void
    {
        $scope=['uuid_event'=>'00000000-0000-4000-8000-000000000001',
            'uuid_operation'=>'00000000-0000-4000-8000-000000000002'];
        Assert::same(true,Evidence::matchesCourseChangeEvent($scope,$scope));
        foreach (['uuid_event','uuid_operation'] as $field) {
            $missing=$scope;unset($missing[$field]);
            Assert::same(false,Evidence::matchesCourseChangeEvent($scope,$missing));
            Assert::same(false,Evidence::matchesCourseChangeEvent($missing,$scope));
            Assert::same(false,Evidence::matchesCourseChangeEvent($scope,
                array_replace($scope,[$field=>'00000000-0000-4000-8000-000000000003'])));
        }
        Assert::same(false,Evidence::matchesCourseChangeEvent(null,$scope));
        Assert::same(false,Evidence::matchesCourseChangeEvent($scope,true));
        $same=array_replace($scope,['uuid_operation'=>$scope['uuid_event']]);
        Assert::same(false,Evidence::matchesCourseChangeEvent($same,$same));
        $invalid=array_replace($scope,['uuid_event'=>'invalid']);
        Assert::same(false,Evidence::matchesCourseChangeEvent($invalid,$invalid));
    }
    public function testIndividualMarkerIsSharedAndStrict():void
    {
        foreach ([null,'','I'] as $marker) Assert::same(true,Evidence::isIndividualMarker($marker));
        foreach (['P','G','PACK','GRUP','REGAL','USOC','i',' I',0,false] as $marker)
            Assert::same(false,Evidence::isIndividualMarker($marker));
    }
    public function testReleaseIsLimitedToOneApprovedCancellation():void
    {
        $row=['enrollment_id'=>1,'idpag'=>20,'state'=>'1','price_cents'=>9000,'payment_cents'=>9000];
        $quote=$row+['basis'=>'VERIFIED_ACTIVE_OBLIGATION','approved'=>true,'evidence_ref'=>'quote:1','protected_cents'=>9000];
        $context=['request_id'=>'case:1','actor_id'=>'actor:1','input_hash'=>str_repeat('a',64),
            'source_hash'=>str_repeat('b',64),'snapshot_hash'=>str_repeat('c',64),
            'uuid_original'=>'original','uuid_rectifying_invoice'=>'rectification','classification_event_uuid'=>'classification'];
        $release=$row+$context+['approved'=>true,'basis'=>'APPROVED_CANCELLATION_RELEASE','obligation_ref'=>'quote:1',
            'evidence_ref'=>'approval:1','released_cents'=>9000,'protected_cents'=>0];
        Assert::same(0,Evidence::cancellationProtection($row,$quote,$release,$context));
        Assert::same(9000,Evidence::protectedAmount($row,$quote));
        Assert::same(null,Evidence::protectedAmount($row,$release));
        foreach (array_keys($release) as $key) {
            $bad=$release;
            unset($bad[$key]);
            Assert::same(null,Evidence::cancellationProtection($row,$quote,$bad,$context));
        }
        foreach (['approved'=>false,'protected_cents'=>1,'released_cents'=>8999,'idpag'=>21,'state'=>'X',
            'evidence_ref'=>'quote:1','uuid_original'=>'other','actor_id'=>'other','payment_cents'=>8999] as $key=>$v) {
            Assert::same(null,Evidence::cancellationProtection($row,$quote,[$key=>$v]+$release,$context));
        }
        Assert::same(null,Evidence::cancellationProtection($row,['protected_cents'=>0]+$quote,$release,$context));
    }
}
