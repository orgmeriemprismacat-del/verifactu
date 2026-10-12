<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SharedReceiptCommercialParticipantPolicy;
use Prisma\Sif\Tests\Support\Assert;

final class SharedReceiptCommercialParticipantPolicyTest
{
    private function payer(): array
    {
        return ['PARTY_KEY'=>'group-responsible-idpag:20','PARTY_ROLE'=>'PAYER','NIF_CIF'=>'12.345.678-Z'];
    }

    private function coverage(string $type = 'GRUP'): array
    {
        return ['source_type'=>$type, 'contract_total'=>'80.00', 'recipient_key'=>'NIF:12345678Z'];
    }

    private function groupLines(): array
    {
        return [
            ['UUID_LINE'=>'line-1','LINE_TYPE'=>'PRODUCT','NET_AMOUNT'=>'50.00',
                'PARTICIPANT_PARTY_KEY'=>'legacy-inscription:11',
                'PARTY_KEY'=>'legacy-inscription:11','PARTY_ROLE'=>'PARTICIPANT',
                'SNAPSHOT_JSON'=>'{"source_type":"INSCRIPCIO","source_id":11}'],
            ['UUID_LINE'=>'line-2','LINE_TYPE'=>'PRODUCT','NET_AMOUNT'=>'30.00',
                'PARTICIPANT_PARTY_KEY'=>'legacy-inscription:12',
                'PARTY_KEY'=>'legacy-inscription:12','PARTY_ROLE'=>'PARTICIPANT',
                'SNAPSHOT_JSON'=>'{"source_type":"INSCRIPCIO","source_id":12}'],
        ];
    }

    public function testGroupDistinctParticipantNifsCanHaveOneFiscalRecipient(): void
    {
        $result = (new SharedReceiptCommercialParticipantPolicy())->resolve(
            $this->coverage(), 'IDPAG:20', $this->payer(), $this->groupLines(), 20
        );
        Assert::same('NIF:12345678Z', $result['recipient_key']);
        Assert::same([11,12], array_column($result['participants'], 'id_insc'));
        Assert::same(['NIF:12345678Z','NIF:12345678Z'], array_column($result['participants'], 'recipient_key'));
    }

    public function testPackParticipantUsesVerifiedBillingKey(): void
    {
        $payer=$this->payer();
        $lines=$this->groupLines();
        foreach ($lines as &$row) {
            $row['PARTICIPANT_PARTY_KEY']=$payer['PARTY_KEY'];
            $row['PARTY_KEY']=$payer['PARTY_KEY'];
            $row['PARTY_ROLE']='PAYER';
        }
        unset($row);
        $result=(new SharedReceiptCommercialParticipantPolicy())->resolve(
            $this->coverage('PACK'),'IDPAG:20|PACK:15',$payer,$lines,20
        );
        Assert::same([11,12], array_column($result['participants'], 'id_insc'));
    }

    public function testMismatchedGroupIdpagIsBlocked(): void
    {
        Assert::throws(SifException::class, fn()=>
            (new SharedReceiptCommercialParticipantPolicy())->resolve(
                $this->coverage(), 'IDPAG:21', $this->payer(), $this->groupLines(), 20
            ),409);
    }

    public function testWrongFiscalRecipientIsBlocked(): void
    {
        $coverage=$this->coverage();
        $coverage['recipient_key']='NIF:99999999R';
        Assert::throws(SifException::class, fn()=>
            (new SharedReceiptCommercialParticipantPolicy())->resolve(
                $coverage,'IDPAG:20',$this->payer(),$this->groupLines(),20
            ),409);
    }

    public function testMissingOrInvalidParticipantSnapshotIsBlocked(): void
    {
        $lines=$this->groupLines();
        $lines[0]['SNAPSHOT_JSON']='{"source_type":"INSCRIPCIO","source_id":"oops"}';
        Assert::throws(SifException::class, fn()=>
            (new SharedReceiptCommercialParticipantPolicy())->resolve(
                $this->coverage(),'IDPAG:20',$this->payer(),$lines,20
            ),409);
    }

    public function testDuplicateInscriptionCannotClaimTwoCommercialLines(): void
    {
        $lines=$this->groupLines();
        $lines[1]['SNAPSHOT_JSON']='{"source_type":"INSCRIPCIO","source_id":11}';
        $lines[1]['PARTICIPANT_PARTY_KEY']='legacy-inscription:11';
        $lines[1]['PARTY_KEY']='legacy-inscription:11';
        Assert::throws(SifException::class, fn()=>
            (new SharedReceiptCommercialParticipantPolicy())->resolve(
                $this->coverage(),'IDPAG:20',$this->payer(),$lines,20
            ),409);
    }

    public function testCommercialLineTotalsMustConserveObligation(): void
    {
        $lines=$this->groupLines();
        $lines[1]['NET_AMOUNT']='29.99';
        Assert::throws(SifException::class, fn()=>
            (new SharedReceiptCommercialParticipantPolicy())->resolve(
                $this->coverage(),'IDPAG:20',$this->payer(),$lines,20
            ),409);
    }

    public function testPayerRoleCannotBeInferredFromStudent(): void
    {
        $payer=$this->payer();
        $payer['PARTY_ROLE']='PARTICIPANT';
        Assert::throws(SifException::class, fn()=>
            (new SharedReceiptCommercialParticipantPolicy())->resolve(
                $this->coverage(),'IDPAG:20',$payer,$this->groupLines(),20
            ),409);
    }

    public function testPackCannotReuseDifferentPayerParty(): void
    {
        $lines=$this->groupLines();
        foreach ($lines as &$row) {
            $row['PARTY_ROLE']='PAYER';
        }
        unset($row);
        Assert::throws(SifException::class, fn()=>
            (new SharedReceiptCommercialParticipantPolicy())->resolve(
                $this->coverage('PACK'),'IDPAG:20|PACK:15',$this->payer(),$lines,20
            ),409);
    }

    public function testSubcentMoneyIsRejected(): void
    {
        $lines=$this->groupLines();
        $lines[0]['NET_AMOUNT']='50.001';
        Assert::throws(SifException::class, fn()=>
            (new SharedReceiptCommercialParticipantPolicy())->resolve(
                $this->coverage(),'IDPAG:20',$this->payer(),$lines,20
            ),422);
    }
}
