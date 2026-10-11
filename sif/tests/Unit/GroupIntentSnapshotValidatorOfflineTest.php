<?php
declare(strict_types=1);
namespace Prisma\Sif\Tests\Unit;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\GroupIntentSnapshotValidator;
use Prisma\Sif\Tests\Support\Assert;

final class GroupIntentSnapshotValidatorOfflineTest
{
    private function snapshot(): array
    {
        $pricing = [
            'source'=>'descomptes_grup', 'id_preu'=>33, 'participant_count'=>2,
            'tier_min'=>2, 'tier_max'=>5, 'unit_base_amount'=>'120.00',
            'unit_group_amount'=>'100.00', 'group_created_from'=>'2026-10-01 10:00:00',
            'group_created_to'=>'2026-10-01 10:00:02', 'base_valid_from'=>'2026-09-01',
            'base_valid_to'=>null, 'tier_valid_from'=>'2026-09-01','tier_valid_to'=>null,
        ];
        $hashed=$pricing;
        ksort($hashed, SORT_STRING);
        $pricing['rule_hash']=hash('sha256',json_encode($hashed,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
        $items=[];
        foreach ([801,802] as $id) {
            $items[]=[
                'inscription'=>['ID'=>$id,'IDPAG'=>700,'ANY'=>2026,'MES'=>'10',
                    'NOM'=>'Participant '.$id,'IMPORT_BASE'=>'120.00',
                    'DESC_IMPORT'=>'20.00','TOTAL'=>'100.00'],
                'course'=>['NOM_CURS'=>'Curs de grup','ID_PREU'=>33],
            ];
        }
        return ['payment'=>['idpag'=>700,'amount'=>'200.00'],
            'responsible'=>['NOM'=>'Responsable','DNI'=>'44444444G'],
            'items'=>$items,'pricing'=>$pricing];
    }
    public function testAcceptsValidMultiEnrollmentGroupSnapshot(): void
    {
        (new GroupIntentSnapshotValidator())->validate($this->snapshot(),700,'700','200.00');
    }
    public function testRejectsDuplicateParticipant(): void
    {
        $s=$this->snapshot(); $s['items'][1]['inscription']['ID']=801;
        Assert::throws(SifException::class,fn()=>(new GroupIntentSnapshotValidator())->validate($s,700,'700','200.00'),422);
    }
    public function testRejectsChangedFrozenRule(): void
    {
        $s=$this->snapshot(); $s['pricing']['unit_group_amount']='90.00';
        Assert::throws(SifException::class,fn()=>(new GroupIntentSnapshotValidator())->validate($s,700,'700','200.00'),409);
    }
    public function testRejectsWrongGroupPaymentAmount(): void
    {
        $s=$this->snapshot(); $s['payment']['amount']='201.00';
        Assert::throws(SifException::class,fn()=>(new GroupIntentSnapshotValidator())->validate($s,700,'700','200.00'),409);
    }
    public function testRejectsMismatchedParticipantLine(): void
    {
        $s=$this->snapshot(); $s['items'][1]['inscription']['TOTAL']='101.00';
        Assert::throws(SifException::class,fn()=>(new GroupIntentSnapshotValidator())->validate($s,700,'700','200.00'),409);
    }
    public function testRejectsWrongParticipantPayer(): void
    {
        $s=$this->snapshot(); $s['items'][0]['inscription']['IDPAG']=701;
        Assert::throws(SifException::class,fn()=>(new GroupIntentSnapshotValidator())->validate($s,700,'700','200.00'),422);
    }
    public function testRejectsMissingResponsibleIdentity(): void
    {
        $s=$this->snapshot(); $s['responsible']['DNI']='';
        Assert::throws(SifException::class,fn()=>(new GroupIntentSnapshotValidator())->validate($s,700,'700','200.00'),422);
    }
    public function testRejectsSubCentAmount(): void
    {
        $s=$this->snapshot(); $s['items'][0]['inscription']['TOTAL']='100.001';
        Assert::throws(SifException::class,fn()=>(new GroupIntentSnapshotValidator())->validate($s,700,'700','200.00'),422);
    }
}
