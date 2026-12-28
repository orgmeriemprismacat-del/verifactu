<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\PrivatePaymentRecoveryAccess;
use Prisma\Sif\Repository\InternalApiRequestRepository;

/** Signed, private-owner adapter only. The bank/commercial services remain
 * the sole writers; the browser never supplies an actor or a write permit. */
final class ManualExternalTpvWorkspace
{
    private static function need(bool $ok):void
    {if(!$ok)throw SifException::validation('Invalid external receipt workspace request');}

    public static function actor(PDO $db,array $cfg,array $internal,array $launch):array
    {
        $p=$cfg['panel']??[];
        $a=(new PanelLaunchAuthenticator($db,new InternalApiRequestRepository(),
            (string)($p['launch_key_id']??''),(string)($p['launch_secret']??''),(int)($p['max_clock_skew_seconds']??120)))
            ->authenticate($launch,'/sif/recuperacio-pagaments/');
        $r=$internal['roles']??[];$s=$a['roles'];sort($r,SORT_STRING);sort($s,SORT_STRING);
        if($a['actor_id']!==($internal['actor_id']??null)||$r!==$s)
            throw SifException::forbidden('Private receipt identity differs');
        $a['authenticated_at']=time();
        PrivatePaymentRecoveryAccess::assertAllowed($a);
        return $a;
    }

    /** Normalize only structure. Original proofs are independently verified
     * by the native terminal, including immutable snapshots and alias locks. */
    public static function proof(string $mode,array $p):array
    {
        if($mode==='FIRST'){
            if(($p['billing']['mode']??null)==='MULTIFISCAL')ManualExternalTpvMultifiscalReceipt::validate($p);
            ManualExternalTpvFirstIssue::validate($p);
        }elseif($mode==='LINKED')ManualExternalTpvReceipt::validate($p);
        elseif($mode==='INVOICE')ManualExternalTpvInvoiceReceipt::validate($p);
        elseif(in_array($mode,['REVIEW','ASSIGN','CORRECT'],true)){
            self::need(array_keys($p)===($mode==='REVIEW'?['order']:['order','anchor'])
                &&is_string($p['order'])&&preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$p['order'])===1
                &&($mode==='REVIEW'||(is_int($p['anchor'])&&$p['anchor']>0)));
        }else self::need(false);
        return $p;
    }

    public static function run(PDO $db,array $cfg,array $internal,array $payload):array
    {
        self::need(array_keys($payload)===['action','launch','mode','step','proof','confirmation']
            &&is_array($payload['launch'])&&is_string($payload['mode'])&&is_string($payload['step'])&&is_array($payload['proof']));
        $actor=self::actor($db,$cfg,$internal,$payload['launch']);
        $mode=$payload['mode'];$step=$payload['step'];$p=$payload['proof'];$confirmation=$payload['confirmation'];
        if($mode==='FIRST'&&($p['billing']['mode']??null)==='MULTIFISCAL'&&($p['billing']['uuid_operation']??null)===''
            &&is_string($p['kind']??null)&&is_int($p['idpag']??null))
            $p['billing']['uuid_operation']=ManualExternalTpvMultifiscalReceipt::discoverOperation($db,$p['kind'],$p['idpag']);
        if($mode==='INVOICE'){
            $selection=$p['selection']??null;unset($p['selection']);
            self::need(is_array($selection)&&array_keys($selection)===['kind','anchor']&&is_int($selection['anchor'])&&$selection['anchor']>0
                &&in_array($selection['kind'],['PACK','GRUP','USOC','REGAL'],true)&&is_string($p['invoice_uuid']??null));
            $rel=InvoicePaymentLinkService::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,RELATION_TYPE FROM fact_rels WHERE UUID_FACTURA=?',[$p['invoice_uuid']]);
            $matches=array_filter($rel,static fn($r)=>(int)$r['SOURCE_ID']===$selection['anchor']&&($selection['kind']==='REGAL'
                ?$r['SOURCE_TYPE']==='REGAL':($r['SOURCE_TYPE']==='INSCRIPCIO'&&($selection['kind']!=='USOC'||$r['RELATION_TYPE']==='USOC_ENTITY'))));
            self::need($matches!==[]);
        }
        $p=self::proof($mode,$p);
        self::need(in_array($step,['PREVIEW','APPLY','STATUS'],true));
        $apply=$step==='APPLY';
        self::need($step==='PREVIEW'?$confirmation===null:is_array($confirmation));
        if($mode==='REVIEW'){
            self::need($step==='PREVIEW');
            return ['ok'=>true]+ManualExternalTpvFirstIssue::reviewExisting($db,$cfg,$actor,$p['order']);
        }
        if($mode==='CORRECT'){
            $fn=static fn()=>ManualComplexMigratedAllocationCorrection::candidate($db,$p['order'])
                ?ManualComplexMigratedAllocationCorrection::run($db,ConnectionFactory::makeLegacy($cfg),$cfg,$actor,$p['anchor'],$p['order'],$apply,$confirmation['fingerprint']??null)
                :ManualMigratedAllocationCorrection::run($db,ConnectionFactory::makeLegacy($cfg),$cfg,$actor,$p['anchor'],$p['order'],$apply,$confirmation['fingerprint']??null);
            return $apply?ManualLinkedRuntime::privateHistoricalAssignment($cfg,$db,$actor,$fn):$fn();
        }
        if($mode==='ASSIGN'){
            $service=new ManualWorkspaceHistoricalReceiptCommand();
            if($step==='STATUS'){
                self::need(is_string($confirmation['candidate']['command_id']??null));
                return $service->status($db,$cfg,$actor,$confirmation['candidate']['command_id']);
            }
            if($apply){
                self::need(is_array($confirmation['candidate']??null)&&is_string($confirmation['uuid_payment']??null)
                    &&($confirmation['candidate']['anchor']??null)===$p['anchor']&&($confirmation['candidate']['reference']??null)===$p['order']);
                $r=ManualLinkedRuntime::privateHistoricalAssignment($cfg,$db,$actor,
                    static fn()=>$service->execute($db,ConnectionFactory::makeLegacy($cfg),$cfg,$actor,$confirmation['candidate']+['confirmed'=>true]));
                if(($r['status']??null)!=='HISTORICAL_RECEIPT_COMMITTED'||($r['uuid_payment']??null)!==$confirmation['uuid_payment'])
                    throw SifException::conflict('Original assignment result differs');
                return $r;
            }
            $review=ManualExternalTpvFirstIssue::reviewExisting($db,$cfg,$actor,$p['order']);
            $r=$service->preview($db,ConnectionFactory::makeLegacy($cfg),$cfg,$actor,$p['anchor'],$p['order']);
            if(isset($r['uuid_payment'])&&$r['uuid_payment']!==$review['uuid_payment'])
                throw SifException::conflict('Original historical receipt differs');
            return $r;
        }
        $fingerprint=$confirmation['fingerprint']??null;
        if($apply)self::need(($confirmation['registered']??false)===true||(is_string($fingerprint)&&preg_match('/^[a-f0-9]{64}$/D',$fingerprint)===1));
        $web=$apply?ConnectionFactory::makeRedsysProjectionWriter($cfg):ConnectionFactory::makeLegacy($cfg);
        $history=ConnectionFactory::makeLegacyHistory($cfg);
        $r=match($mode){
            'FIRST'=>ManualExternalTpvFirstIssue::register($db,$web,ConnectionFactory::makeLegacyIntranet($cfg),$history,$cfg,$actor,$p,$apply,$fingerprint),
            'LINKED'=>ManualExternalTpvReceipt::register($db,$web,$history,$cfg,$actor,$p,$apply,$fingerprint),
            'INVOICE'=>ManualExternalTpvInvoiceReceipt::register($db,$web,$history,$cfg,$actor,$p,$apply,$fingerprint),
        };
        return ['ok'=>true]+$r;
    }
}
