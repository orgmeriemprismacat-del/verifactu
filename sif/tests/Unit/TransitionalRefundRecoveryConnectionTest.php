<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use PDO;
use Prisma\Sif\Service\RefundRegistrationWorkflow;
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection as Projection;
use Prisma\Sif\Tests\Support\Assert;

final class TransitionalRefundRecoveryConnectionTest
{
    private static function verifier(PDO $db,?array $config):RefundRegistrationWorkflow
    {
        return (new \ReflectionMethod(Projection::class,'refundWorkflowOnRecoveryConnection'))
            ->invoke(null,$db,$config);
    }

    public function testExistingWorkflowUsesExactOwningConnection():void
    {
        $db=new RefundRecoveryConnectionPdo();
        $config=['refund_registration'=>['transitional_only'=>true]];
        $workflow=self::verifier($db,$config);
        Assert::same(RefundRegistrationWorkflow::class,$workflow::class);
        Assert::same($db,(new \ReflectionProperty(RefundRegistrationWorkflow::class,'db'))->getValue($workflow));
        Assert::same($config,(new \ReflectionProperty(RefundRegistrationWorkflow::class,'config'))->getValue($workflow));
        $other=new RefundRecoveryConnectionPdo();
        $second=self::verifier($other,$config);
        Assert::same($other,(new \ReflectionProperty(RefundRegistrationWorkflow::class,'db'))->getValue($second));
        Assert::notSame($workflow,$second);
    }

    /** Both the standalone branch and the future integrated producer must
     * fail closed if the connection identity cannot be attested.
     */
    public function testPreparationRequiresProducerConnectionAttestation():void
    {
        $db=new RefundRecoveryConnectionPdo();
        $other=new RefundRecoveryConnectionPdo();
        $config=['refund_registration'=>['transitional_only'=>true]];
        $workflow=self::verifier($db,$config);
        $foreign=self::verifier($other,$config);
        $check=new \ReflectionMethod(Projection::class,'assertRefundPreparationConnection');
        if (!is_callable([$workflow,'usesTransitionalProjectionConnection'])) {
            $failure=Assert::throws(\LogicException::class,fn()=>$check->invoke(null,$db,$workflow));
            Assert::same('Missing #2180 owning refund connection contract',$failure->getMessage());
        } else {
            $check->invoke(null,$db,$workflow);
            Assert::same(true,$db->inTransaction());
            $failure=Assert::throws(\LogicException::class,fn()=>$check->invoke(null,$db,$foreign));
            Assert::same('Refund verifier must use the owning transitional SIF transaction',$failure->getMessage());
        }
        // No DB query or FLOW mutation is allowed for a foreign verifier.
        $failure=Assert::throws(\LogicException::class,fn()=>(new Projection())->prepareRefund(
            $db,$foreign,str_repeat('a',64),[17=>['idpag'=>11,'before_cents'=>5000]],[]));
        $expected=!method_exists($foreign,'verifiedSettledTransitionalProjectionPlan')
            ||!method_exists($foreign,'verifiedSettledTransitionalProjectionBaseline')
            ?'Missing #2180 durable settled projection dependency'
            :(is_callable([$foreign,'usesTransitionalProjectionConnection'])
                ?'Refund verifier must use the owning transitional SIF transaction'
                :'Missing #2180 owning refund connection contract');
        Assert::same($expected,$failure->getMessage());
        $db->active=false;
        Assert::throws(\LogicException::class,fn()=>$check->invoke(null,$db,$workflow));
        $db->active=true;$db->errorMode=PDO::ERRMODE_SILENT;
        Assert::throws(\LogicException::class,fn()=>$check->invoke(null,$db,$workflow));
    }

    public function testRequiresOwningTransactionAndExplicitTransitionalMode():void
    {
        $db=new RefundRecoveryConnectionPdo();
        foreach ([null,[],['refund_registration'=>false],
            ['refund_registration'=>[]],['refund_registration'=>['transitional_only'=>false]],
            ['refund_registration'=>['transitional_only'=>1]],
            ['refund_registration'=>['transitional_only'=>'true']]] as $config) {
            Assert::throws(\LogicException::class,fn()=>self::verifier($db,$config));
        }
        $config=['refund_registration'=>['transitional_only'=>true]];
        $db->active=false;
        Assert::throws(\LogicException::class,fn()=>self::verifier($db,$config));
        $db->active=true;$db->errorMode=PDO::ERRMODE_SILENT;
        Assert::throws(\LogicException::class,fn()=>self::verifier($db,$config));
        $method=new \ReflectionMethod(Projection::class,'recover');
        $parameter=$method->getParameters()[5];
        Assert::same('refundConfig',$parameter->getName());
        Assert::same('?array',(string)$parameter->getType());
    }
}

final class RefundRecoveryConnectionPdo extends PDO
{
    public bool $active=true;
    public int $errorMode=PDO::ERRMODE_EXCEPTION;
    public function __construct() {}
    public function inTransaction():bool {return $this->active;}
    public function getAttribute(int $attribute):mixed {return $this->errorMode;}
    public function prepare(string $query,array $options=[]):\PDOStatement|false
    {
        throw new \LogicException('Constructor must not execute SQL');
    }
}
