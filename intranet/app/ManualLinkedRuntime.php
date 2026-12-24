<?php
declare(strict_types=1);
require_once __DIR__.'/TransitionalBusinessRuntime.php';
/** Transport mirror only; PAY reauthorizes every command. */
final class ManualLinkedRuntime
{
    private static function flag(string $scope):bool
    {
        return TransitionalBusinessRuntime::enabled($scope);
    }
    public static function readEnabled():bool
    {return self::flag('MANUAL_WORKSPACE');}
    public static function writeEnabled(string $scope):bool
    {return self::readEnabled()&&self::flag('MANUAL_'.($scope==='UC004'?'UC004_WRITE':$scope))&&self::flag('PAYMENT_PROJECTION_FENCE')&&self::flag('PAYMENT_PROJECTION_FENCE_QUALIFIED');}
    public static function intraHost():string
    {
        return match(getenv('SIF_ENV')){'development'=>'intranet-dev.prisma.cat','preproduction'=>'intranet-pre.prisma.cat','production'=>'intranet.prisma.cat',default=>throw new RuntimeException('Entorn no admès',503)};
    }
    public static function payHost():string
    {
        if(getenv('SIF_ENV')!=='development'&&!self::readEnabled())throw new RuntimeException('Terminal no disponible',503);
        return TransitionalBusinessRuntime::payHost();
    }
    public static function assertWrite(string $scope):void
    {if(getenv('SIF_ENV')!=='development'&&!self::writeEnabled($scope))throw new RuntimeException('Operació vinculada no activada',503);}
}
