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
    public static function devWriteEnabled(string $scope):bool
    {
        if (getenv('SIF_ENV')!=='development'
            || getenv('SIF_AEAT_ENABLED')!=='0'||getenv('SIF_FISCAL_QR_ENABLED')!=='0'
            || getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV')!=='1'
            || getenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED')!=='1'
            || getenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED')!=='1') return false;
        $flag=match($scope){
            'UC004'=>'INTRA_MANUAL_UC004_WORKSPACE_DEV_ENABLED',
            'UC023','LATER'=>'INTRA_MANUAL_LINKED_UC023_DEV_ENABLED',
            'COLLECTION','HISTORICAL_RECEIPT'=>'INTRA_MANUAL_LINKED_COLLECTION_DEV_ENABLED',
            'SHARED_COLLECTION','SHARED_FISCAL'=>'INTRA_MANUAL_SHARED_WORKSPACE_WRITE_ENABLED',
            'HISTORICAL_FISCAL'=>'INTRA_MANUAL_HISTORICAL_FISCAL_DEV_ENABLED',
            'RECTIFICATION'=>'INTRA_MANUAL_RECTIFICATION_WORKSPACE_WRITE_ENABLED',
            'TPV'=>'INTRA_MANUAL_TPV_QUEUE_RECOVERY_ENABLED',
            'MAIL'=>'INTRA_MANUAL_LINKED_INVOICE_MAIL_ENABLED',
            'RECOVERY'=>'INTRA_MANUAL_UC023_POSTCOMMIT_RECOVERY_DEV_ENABLED',
            default=>null,
        };
        return $flag!==null && getenv($flag)==='1'
            && ($scope!=='UC004'||getenv('SIF_UC004_TRANSITIONAL_DEV_ENABLED')==='1');
    }
    /** Closed-set, read-only explanation of the same transport prerequisites.
     * Call only for the already authenticated workspace. */
    public static function uc023DevBlockers():array
    {
        if(getenv('SIF_ENV')!=='development')return ['INTRA_UC023_EXECUTION_UNAVAILABLE'];
        $out=[];
        foreach([
            'SIF_AEAT_ENABLED'=>'0','SIF_FISCAL_QR_ENABLED'=>'0',
            'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV'=>'1',
            'SIF_REDSYS_COURSE_CUTOVER_ENABLED'=>'1','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'=>'1',
            'INTRA_MANUAL_LINKED_UC023_DEV_ENABLED'=>'1',
        ] as $flag=>$expected)if(getenv($flag)!==$expected)$out[]='INTRA_'.$flag;
        return $out;
    }

    public static function assertWrite(string $scope):void
    {
        if (!(getenv('SIF_ENV')==='development'?self::devWriteEnabled($scope):self::writeEnabled($scope)))
            throw new RuntimeException('Operació vinculada no activada',503);
    }
}
