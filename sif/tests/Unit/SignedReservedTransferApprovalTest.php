<?php
declare(strict_types=1);
namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\SignedReservedTransferApproval as Approval;
use Prisma\Sif\Tests\Support\Assert;

final class SignedReservedTransferApprovalTest
{
    public function testSignatureExpiryAndApprovalScope():void
    {
        $config=tempnam(sys_get_temp_dir(),'test2210');
        try {
            file_put_contents($config,"[req]\ndistinguished_name=dn\n[dn]\n");
            $key=openssl_pkey_new(['config'=>$config,'private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
            if (!$key) throw new \RuntimeException('Test key unavailable');
            $public=openssl_pkey_get_details($key)['key'];
            $approval=['case_id'=>'00000000-0000-4000-8000-000000000001','version'=>2,'actor_id'=>'operator',
                'approval_ref'=>'synthetic','parts'=>['00000000-0000-4000-8000-000000000002'=>1000],
                'baseline'=>[17=>['idpag'=>82,'before_cents'=>4000],18=>['idpag'=>83,'before_cents'=>0]]];
            $now='2026-12-20 10:00:00.000000';
            $record=$approval+['purpose'=>'FAC044_RESERVED_TRANSFER_DEV_V1','approved'=>true,'fiscal_resolved'=>true,
                'requires_invoice_scope'=>false,'origin'=>17,'destination'=>18,'valid_from'=>$now,
                'valid_until'=>'2026-12-20 11:00:00.000000','scope_sha256'=>hash('sha256',json_encode($approval,JSON_THROW_ON_ERROR))];
            $sign=static function(array $r)use($key):string {
                $payload=json_encode($r,JSON_THROW_ON_ERROR);
                if (!openssl_sign("FAC044_RESERVED_TRANSFER_DEV_V1\n".$payload,$signature,$key,OPENSSL_ALGO_SHA256))
                    throw new \RuntimeException('Signing failed');
                return json_encode(['payload'=>$payload,'signature'=>base64_encode($signature)],JSON_THROW_ON_ERROR);
            };
            $envelope=$sign($record);
            $verified=Approval::verify($envelope,$public,$now);
            Assert::same(true,Approval::bind($verified,$approval)['approved']);
            Assert::throws(\DomainException::class,fn()=>Approval::verify($envelope,$public,$record['valid_until']));
            Assert::throws(\DomainException::class,fn()=>Approval::verify(str_replace('operator','intruder',$envelope),$public,$now));
            foreach (['fiscal_resolved'=>false,'approved'=>false,'requires_invoice_scope'=>true] as $k=>$v)
                Assert::throws(\DomainException::class,fn()=>Approval::verify($sign(array_replace($record,[$k=>$v])),$public,$now));
            $approval['baseline'][18]['before_cents']=1;
            Assert::throws(\DomainException::class,fn()=>Approval::bind($verified,$approval));
        } finally {unlink($config);}
    }
    public function testSignedApprovalRequiresSeparateNonAcquiringCheckpoint():void
    {
        $acquire=static fn()=>true;
        $held=static fn()=>false;
        Assert::throws(\LogicException::class,fn()=>Approval::providers(['all_channel_fence'=>$acquire]));
        Assert::throws(\LogicException::class,fn()=>Approval::providers([
            'all_channel_fence'=>$acquire,'assert_fence_held'=>$held,'selection'=>static fn()=>[]]));
        $providers=Approval::providers(['all_channel_fence'=>$acquire,'assert_fence_held'=>$held]);
        Assert::same(true,$providers['all_channel_fence'] instanceof \Closure);
        Assert::same(true,$providers['assert_fence_held'] instanceof \Closure);
        Assert::notSame($providers['all_channel_fence'],$providers['assert_fence_held']);
    }
}
