<?php
declare(strict_types=1);

/** Mirrors PAY release controls without importing SIF or trusting HTTP fields. */
final class TransitionalBusinessRuntime
{
    public static function enabled(string $scope): bool
    {
        $suffix=match(getenv('SIF_ENV')){'preproduction'=>'PRE','production'=>'PROD',default=>null};
        return $suffix!==null && in_array($scope,['USOC','NOVICE','DISCOUNT','DISCOUNT_PROJECTION','DISCOUNT_INTAKE','DISCOUNT_PAYMENT','MANUAL_UC004','MANUAL_WORKSPACE','MANUAL_UC023','MANUAL_LATER','MANUAL_COLLECTION','MANUAL_SHARED_COLLECTION','MANUAL_SHARED_FISCAL','MANUAL_HISTORICAL_RECEIPT','MANUAL_HISTORICAL_FISCAL','MANUAL_TPV','MANUAL_RECTIFICATION','MANUAL_MAIL','MANUAL_RECOVERY','PAYMENT_PROJECTION_FENCE','PAYMENT_PROJECTION_FENCE_QUALIFIED','MANUAL_UC004_WRITE'],true)
            && getenv('SIF_AEAT_ENABLED')==='0' && getenv('SIF_FISCAL_QR_ENABLED')==='0'
            && getenv('SIF_TRANSITIONAL_'.$scope.'_'.$suffix.'_ENABLED')==='1';
    }
    public static function payHost(): string
    {
        return match(getenv('SIF_ENV')){'development'=>'pay-dev.prisma.cat','preproduction'=>'pay-pre.prisma.cat','production'=>'pay.prisma.cat',
            default=>throw new RuntimeException('Unknown PAY environment',503)};
    }
}
