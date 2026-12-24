<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;

/** Isolated, opt-in PRE/PROD workspace admission. No configuration is enabled here. */
final class ManualLinkedRuntime
{
    private const SCOPES=['UC004','UC023','LATER','COLLECTION','SHARED_COLLECTION','SHARED_FISCAL',
        'HISTORICAL_RECEIPT','HISTORICAL_FISCAL','TPV','RECTIFICATION','MAIL','RECOVERY'];
    private static ?string $scope=null;
    private static bool $write=false;

    public static function suffix():?string
    {
        return match(getenv('SIF_ENV')){'preproduction'=>'PRE','production'=>'PROD',default=>null};
    }
    private static function flag(string $name):bool
    {
        $suffix=self::suffix();
        return $suffix!==null && getenv('SIF_TRANSITIONAL_'.$name.'_'.$suffix.'_ENABLED')==='1';
    }
    public static function readEnabled(?array $config=null):bool
    {
        return self::flag('MANUAL_WORKSPACE') && TransitionalCronEnvironment::runtimeTransitional()
            && ($config===null || (($config['env']??null)===getenv('SIF_ENV')
                && ($config['aeat']['send_enabled']??null)===false
                && ($config['documents']['fiscal_qr_enabled']??null)===false));
    }
    /** Request bit closes the legacy channels even before qualification. */
    public static function fenceRequested():bool
    {return self::flag('PAYMENT_PROJECTION_FENCE')||self::flag('PAYMENT_PROJECTION_FENCE_QUALIFIED');}
    public static function assertCoherentFence():void
    {
        if(self::fenceRequested()&&!self::fenceEnabled())throw SifException::unavailable('Cross-channel fence not qualified; retry original operation');
    }
    public static function fenceEnabled():bool
    {
        return self::flag('PAYMENT_PROJECTION_FENCE') && self::flag('PAYMENT_PROJECTION_FENCE_QUALIFIED')
            && TransitionalCronEnvironment::runtimeTransitional();
    }
    public static function writeEnabled(string $scope,?array $config=null):bool
    {
        return in_array($scope,self::SCOPES,true) && self::readEnabled($config)
            && self::flag('MANUAL_'.($scope==='UC004'?'UC004_WRITE':$scope)) && self::fenceEnabled();
    }
    public static function active(?string $scope=null,bool $write=false):bool
    {
        return self::$scope!==null && ($scope===null || self::$scope===$scope)
            && (!$write || self::$write) && self::readEnabled()
            && (!$write || self::writeEnabled(self::$scope));
    }
    public static function schema(string $kind):string
    { return TransitionalBusinessRuntime::schema($kind); }
    public static function auditEnvironment():string
    { return TransitionalBusinessRuntime::auditEnvironment(); }

    public static function action(string $action):?array
    {
        return match($action){
            'UC004_WORKSPACE_PREVIEW','UC004_WORKSPACE_STATUS','UC004_WORKSPACE_RECENT'=>['UC004',false],
            'CONFIRM_WORKSPACE_UC004'=>['UC004',true],
            'UC023_WORKSPACE_PREVIEW','UC023_WORKSPACE_STATUS','UC023_WORKSPACE_RECENT'=>['UC023',false],
            'CONFIRM_WORKSPACE_FIRST_MANUAL'=>['UC023',true],
            'UC023_LATER_WORKSPACE_PREVIEW'=>['LATER',false],
            'CONFIRM_WORKSPACE_LATER_MANUAL'=>['LATER',true],
            'LINKED_COLLECTION_STATUS','LINKED_COLLECTION_RECENT','manual_linked_settlement_preview'=>['COLLECTION',false],
            'manual_invoice_original_pricing'=>['UC004',false],
            'SHARED_WORKSPACE_PREVIEW'=>['SHARED_COLLECTION',false],
            'CONFIRM_SHARED_WORKSPACE_COLLECTION'=>['SHARED_COLLECTION',true],
            'SHARED_WORKSPACE_FISCAL_PREVIEW','SHARED_WORKSPACE_FISCAL_STATUS','SHARED_WORKSPACE_FISCAL_RECENT'=>['SHARED_FISCAL',false],
            'CONFIRM_SHARED_WORKSPACE_FISCAL'=>['SHARED_FISCAL',true],
            'HISTORICAL_RECEIPT_ASSIGNMENT_PREVIEW','HISTORICAL_RECEIPT_ASSIGNMENT_STATUS','HISTORICAL_RECEIPT_ASSIGNMENT_RECENT'=>['HISTORICAL_RECEIPT',false],
            'CONFIRM_HISTORICAL_RECEIPT_ASSIGNMENT'=>['HISTORICAL_RECEIPT',true],
            'HISTORICAL_FISCAL_PREVIEW','HISTORICAL_FISCAL_STATUS','HISTORICAL_FISCAL_RECENT'=>['HISTORICAL_FISCAL',false],
            'CONFIRM_HISTORICAL_FISCAL'=>['HISTORICAL_FISCAL',true],
            'TPV_WORKSPACE_INSPECT'=>['TPV',false],'TPV_WORKSPACE_ENQUEUE'=>['TPV',true],
            'LINKED_INVOICE_MAIL_PREVIEW'=>['MAIL',false],'LINKED_INVOICE_MAIL_QUEUE'=>['MAIL',true],
            'UC023_WORKSPACE_POSTCOMMIT_RECOVERY','SHARED_WORKSPACE_RECOVER_PROJECTION'=>['RECOVERY',true],
            default=>null,
        };
    }

    /** Must be called only after verification of the signed internal request. */
    public static function begin(array $config,PDO $sif,array $actor,string $scope,bool $write):void
    {
        if (self::$scope!==null || !in_array($scope,self::SCOPES,true)
            || !self::readEnabled($config) || !TransitionalBusinessRuntime::payRequest($_SERVER)
            || ($write && !self::writeEnabled($scope,$config)))
            throw SifException::unavailable('Manual linked runtime disabled');
        TransitionalBusinessRuntime::assertDatabase($sif,'sif');
        $intra=ConnectionFactory::makeLegacyIntranet($config);
        TransitionalBusinessRuntime::assertDatabase($intra,'intranet');
        $q=$intra->prepare('SELECT ROLS FROM usuaris WHERE BINARY USUARI=BINARY ? LIMIT 2');
        if (!$q || !$q->execute([$actor['actor_id']??''])) throw SifException::forbidden('Operator unavailable');
        $rows=$q->fetchAll(PDO::FETCH_COLUMN);
        $roles=array_map('strval',$actor['roles']??[]);
        $current=count($rows)===1?explode('|',(string)$rows[0]):[];
        // Fail closed on normalized-only or ambiguous role changes: a separate ACL qualification is required.
        if (!$roles || array_diff($roles,$current)) throw SifException::forbidden('Operator roles changed');
        $q=$intra->prepare('SELECT ROLS_VISUALITZAR, ROLS_EDITAR FROM apartats WHERE BINARY URL=BINARY ? LIMIT 2');
        if (!$q || !$q->execute(['/facturacio/factures/crear-factura-manual/'])) throw SifException::forbidden('Workspace ACL unavailable');
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1 || !array_intersect($roles,explode('|',(string)$rows[0]['ROLS_VISUALITZAR']))
            || ($write && !array_intersect($roles,explode('|',(string)$rows[0]['ROLS_EDITAR']))))
            throw SifException::forbidden('Workspace ACL denied');
        self::$scope=$scope; self::$write=$write;
    }
}
