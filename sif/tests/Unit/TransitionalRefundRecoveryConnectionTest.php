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
