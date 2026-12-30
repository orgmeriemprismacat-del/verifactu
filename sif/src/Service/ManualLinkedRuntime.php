<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;

/** Isolated, opt-in linked workspace admission. DEV has separate existing operation flags; PRE/PROD keep their qualified scopes. */
final class ManualLinkedRuntime
{
    private const SCOPES=['UC004','UC023','LATER','COLLECTION','SHARED_COLLECTION','SHARED_FISCAL',
        'HISTORICAL_RECEIPT','HISTORICAL_FISCAL','TPV','RECTIFICATION','MAIL','RECOVERY','SPECIALIST'];
    private static ?string $scope=null;
    private static bool $write=false;
    private static ?array $devOperator=null;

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
    {return getenv('SIF_ENV')==='development'
        ? getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV')==='1'
        : self::flag('PAYMENT_PROJECTION_FENCE')||self::flag('PAYMENT_PROJECTION_FENCE_QUALIFIED');}
    public static function assertCoherentFence():void
    {
        if(self::fenceRequested()&&!self::fenceEnabled())throw SifException::unavailable('Cross-channel fence not qualified; retry original operation');
    }
    public static function fenceEnabled():bool
    {
        if (getenv('SIF_ENV')==='development') {
            return getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV')==='1'
                && getenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED')==='1'
                && getenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED')==='1'
                && TransitionalCronEnvironment::runtimeTransitional();
        }
        return self::flag('PAYMENT_PROJECTION_FENCE') && self::flag('PAYMENT_PROJECTION_FENCE_QUALIFIED')
            && TransitionalCronEnvironment::runtimeTransitional();
    }
    /**
     * DEV release candidate: no flag is set by code. Require the explicit
     * transitional fiscal pause and the real cross-channel fence prerequisites.
     * The per-command services still check their own roles, evidence and gates.
     */
    public static function devWriteEnabled(string $scope,?array $config=null):bool
    {
        if (getenv('SIF_ENV')!=='development'
            || getenv('SIF_MANUAL_LINKED_DEV_RELEASE_ENABLED')!=='1'
            || !self::fenceEnabled()
            || ($config!==null && (($config['env']??null)!=='development'
                || ($config['aeat']['send_enabled']??null)!==false
                || ($config['documents']['fiscal_qr_enabled']??null)!==false))) return false;
        $flags=self::devFlags($scope);
        if ($flags===null) return false;
        if ($scope==='RECOVERY') return getenv('SIF_UC023_WORKSPACE_POSTCOMMIT_RECOVERY_ENABLED')==='1'
            || getenv('SIF_MANUAL_SHARED_WORKSPACE_PROJECTION_ENABLED')==='1';
        foreach($flags as $flag) if(getenv($flag)!=='1') return false;
        return true;
    }

    private static function devFlags(string $scope):?array
    {
        return match($scope) {
            'UC004'=>['SIF_MANUAL_UC004_WORKSPACE_WRITE_ENABLED','SIF_UC004_TRANSITIONAL_DEV_ENABLED'],
            'UC023','LATER'=>array_merge(['SIF_MANUAL_LINKED_UC023_DEV_ENABLED','SIF_UC023_FISCAL_APPROVAL_PREVIEW_ENABLED',
                'SIF_UC023_FISCAL_APPROVAL_WRITE_ENABLED','SIF_UC023_HUMAN_BANK_REVIEW_ENABLED',
                'SIF_UC023_HUMAN_BANK_REVIEW_SETTLEMENT_ENABLED','SIF_UC023_FIRST_MANUAL_ATOMIC_ENABLED'],
                $scope==='LATER'?['SIF_UC023_LATER_MANUAL_ATOMIC_ENABLED','SIF_UC023_MANUAL_COMMERCIAL_SNAPSHOT_WRITE_ENABLED']:[]),
            'COLLECTION'=>['SIF_MANUAL_LINKED_COLLECTION_DEV_ENABLED','SIF_UC002_ORDINARY_CORE_ENABLED'],
            'SHARED_COLLECTION','SHARED_FISCAL'=>['SIF_MANUAL_SHARED_WORKSPACE_WRITE_ENABLED','SIF_MANUAL_SHARED_RECEIPT_ENABLED'],
            'HISTORICAL_RECEIPT'=>['SIF_MANUAL_LINKED_COLLECTION_DEV_ENABLED'],
            'HISTORICAL_FISCAL'=>['SIF_MANUAL_HISTORICAL_FISCAL_DEV_ENABLED'],
            'TPV'=>['SIF_MANUAL_TPV_QUEUE_RECOVERY_ENABLED'],
            'RECTIFICATION'=>['SIF_MANUAL_RECTIFICATION_WORKSPACE_WRITE_ENABLED'],
            'SPECIALIST'=>['SIF_MANUAL_SPECIALIST_WORKSPACE_WRITE_ENABLED'],
            'MAIL'=>['SIF_MANUAL_LINKED_INVOICE_MAIL_ENABLED'],
            'RECOVERY'=>[],
            default=>null,
        };
    }
    /** Read-only explanation for UC023/LATER. Names are a closed set, never values.
     * The availability bit and all write admission checks remain authoritative. */
    public static function uc023DevBlockers(string $scope,array $config):array
    {
        if(!in_array($scope,['UC023','LATER'],true)||getenv('SIF_ENV')!=='development')return ['PAY_UC023_EXECUTION_UNAVAILABLE'];
        $out=[];
        if(($config['env']??null)!=='development')$out[]='PAY_CONFIG_ENV';
        if(($config['aeat']['send_enabled']??null)!==false||($config['documents']['fiscal_qr_enabled']??null)!==false)
            $out[]='PAY_CONFIG_FISCAL_PAUSE';
        $required=[
            'SIF_AEAT_ENABLED'=>'0','SIF_FISCAL_QR_ENABLED'=>'0',
            'SIF_MANUAL_LINKED_DEV_RELEASE_ENABLED'=>'1','SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV'=>'1',
            'SIF_REDSYS_COURSE_CUTOVER_ENABLED'=>'1','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'=>'1',
        ];
        foreach(self::devFlags($scope)??[] as $flag)$required[$flag]='1';
        foreach($required as $flag=>$expected)if(getenv($flag)!==$expected)$out[]='PAY_'.$flag;
        return $out;
    }

    public static function writeEnabled(string $scope,?array $config=null):bool
    {
        if (getenv('SIF_ENV')==='development') return self::devWriteEnabled($scope,$config);
        return $scope!=='SPECIALIST' && in_array($scope,self::SCOPES,true) && self::readEnabled($config)
            && self::flag('MANUAL_'.($scope==='UC004'?'UC004_WRITE':$scope)) && self::fenceEnabled();
    }
    public static function active(?string $scope=null,bool $write=false):bool
    {
        return self::$scope!==null && ($scope===null || self::$scope===$scope)
            && (!$write || self::$write)
            && (getenv('SIF_ENV')==='development'
                ? self::$write && self::devWriteEnabled(self::$scope)
                : self::readEnabled() && (!$write || self::writeEnabled(self::$scope)));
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
            'CONFIRM_SPECIALIST_WORKSPACE','SPECIALIST_WORKSPACE_RECOVER_PROJECTION'=>['SPECIALIST',true],
            'SPECIALIST_WORKSPACE_ORDER_ENQUEUE'=>['TPV',true],
            'TPV_WORKSPACE_INSPECT'=>['TPV',false],'TPV_WORKSPACE_ENQUEUE'=>['TPV',true],
            'LINKED_INVOICE_MAIL_PREVIEW'=>['MAIL',false],'LINKED_INVOICE_MAIL_QUEUE'=>['MAIL',true],
            'UC023_WORKSPACE_POSTCOMMIT_RECOVERY','SHARED_WORKSPACE_RECOVER_PROJECTION'=>['RECOVERY',true],
            default=>null,
        };
    }

    /** Only the live, HMAC-bound native UC023/LATER write context can replace
     * independent environment role lists in the canonical fiscal owners.
     * Return null outside DEV workspace (standalone endpoints keep their ACL). */
    public static function uc023DevRoles(array $actor):?array
    {
        if (!self::active('UC023',true) && !self::active('LATER',true)) return null;
        if (getenv('SIF_ENV')!=='development') return null;
        $op=self::$devOperator;
        if ($op===null || !is_string($op['request_id']) || $op['request_id']===''
            || ($actor['actor_id']??null)!==$op['actor_id'] || ($actor['request_id']??null)!==$op['request_id']
            || !is_array($actor['roles']??null)) throw SifException::forbidden('UC023 workspace operator changed');
        $roles=array_values(array_intersect($op['roles'],$actor['roles']));
        if (!$roles) throw SifException::forbidden('UC023 workspace role changed');
        return $roles;
    }

    /** Private PAY recovery has its own authenticated, short-lived panel
     * session and CSRF confirmation. Keep the same live DB ACL and existing
     * transitional release gates as the native manual workspace. */
    public static function privateFirstIssue(array $config,PDO $db,array $actor,string $scope,callable $run):array
    {
        \Prisma\Sif\Http\PrivatePaymentRecoveryAccess::assertAllowed($actor);
        if(!in_array($scope,['SPECIALIST','SHARED_FISCAL'],true)||getenv('SIF_ENV')!=='development')
            throw SifException::forbidden('Private first issue scope unavailable');
        self::begin($config,$db,$actor,$scope,true);
        try{return $run();}
        finally{self::$scope=null;self::$write=false;self::$devOperator=null;}
    }

    /** Signed, analyzer-backed ordinary workspace; same native scope and
     * economic release gates, independent of the private panel feature. */
    public static function reportFirstIssue(array $config,PDO $db,array $actor,string $scope,callable $run):array
    {
        ManualExternalTpvWorkspace::authorizeReport($db,$config,$actor);
        if(!in_array($scope,['SPECIALIST','SHARED_FISCAL'],true)||getenv('SIF_ENV')!=='development')
            throw SifException::forbidden('Report first issue scope unavailable');
        self::begin($config,$db,$actor,$scope,true);
        try{return $run();}
        finally{self::$scope=null;self::$write=false;self::$devOperator=null;}
    }

    /** Private recovery reuses the already gated append-only historical
     * owner, including current user/route ACL and existing write flags.
     * It never authorizes a rewrite or a debit against an old receipt. */
    public static function privateHistoricalAssignment(array $config,PDO $db,array $actor,callable $run):array
    {
        \Prisma\Sif\Http\PrivatePaymentRecoveryAccess::assertAllowed($actor);
        if(getenv('SIF_ENV')!=='development')throw SifException::forbidden('Private historical assignment unavailable');
        self::begin($config,$db,$actor,'HISTORICAL_RECEIPT',true);
        try{return $run();}
        finally{self::$scope=null;self::$write=false;self::$devOperator=null;}
    }

    /** The FAC044 USOC entity F1 delegates to the existing manual UC086
     * owner. Preserve its live native workspace ACL, PAY host/schema,
     * operator roles and release gates; FAC044 grants are not fiscal roles.
     * Always release the request-local authority, including on failure. */
    public static function fac044EntityIssue(array $config,PDO $db,array $identity,callable $run):mixed
    {
        $actor=PendingRefundRuntimeOwner::economicIdentity($identity);
        if(getenv('SIF_ENV')!=='development'||getenv('SIF_PENDING_REFUNDS_DEV')!=='1'
            ||getenv('SIF_PENDING_REFUNDS_WRITE_DEV')!=='1'||getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')!=='1')
            throw SifException::forbidden('FAC044 entity issue unavailable');
        self::begin($config,$db,$actor,'SPECIALIST',true);
        try{return $run($actor);}
        finally{self::$scope=null;self::$write=false;self::$devOperator=null;}
    }

    /** Must be called only after verification of the signed internal request. */
    public static function begin(array $config,PDO $sif,array $actor,string $scope,bool $write):void
    {
        $dev=getenv('SIF_ENV')==='development';
        if (self::$scope!==null || !in_array($scope,self::SCOPES,true)
            || ($dev ? (!$write || !self::devWriteEnabled($scope,$config)) : !self::readEnabled($config))
            || !TransitionalBusinessRuntime::payRequest($_SERVER)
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
        if ($dev) {
            $allowed=ManualWorkspaceSectionAcl::matchRoles($roles,(string)implode('|',$current),
                (string)$rows[0]['ROLS_VISUALITZAR'],(string)$rows[0]['ROLS_EDITAR']);
            self::$devOperator=['actor_id'=>$actor['actor_id'],'request_id'=>$actor['request_id']??null,'roles'=>$allowed];
        }
        self::$scope=$scope; self::$write=$write;
    }
}
