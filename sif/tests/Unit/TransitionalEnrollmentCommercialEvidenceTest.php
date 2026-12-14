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
        foreach ([
            ['evidence_source'=>'PAY_CHECKOUT_DECLARED'],['verified'=>false],['current_idpag'=>61],
            ['uuid_payment'=>$lot],['root_enrollment_id'=>6],['destination_enrollment_id'=>8],
            ['destination_owner_key'=>str_repeat('b',64)],['consent_verified'=>false],['consent_cents'=>3999],
            ['consent_lot_uuid'=>$root['root_movement_uuid']],
        ] as $change) Assert::same(null,Evidence::verifiedOwner($lot,$root,$source,$target,array_replace($p,$change)));
        Assert::same(null,Evidence::verifiedOwner($lot,$root,$source,null,$p));
        $p['destination_enrollment_id']=null;
        Assert::same($key,Evidence::verifiedOwner($lot,$root,$source,null,$p));
    }
}
