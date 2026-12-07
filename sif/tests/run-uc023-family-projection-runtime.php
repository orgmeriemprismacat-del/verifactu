<?php

declare(strict_types=1);
namespace Prisma\Sif\Service {
    final class Uc002WebPaymentProjectionRuntime {
        public static function writerConfig(array $config): array { return $config; }
    }
}
namespace {
    require __DIR__.'/../src/Exception/SifException.php';
    require __DIR__.'/../src/Service/Uc023WebPaymentProjectionRuntime.php';
    use Prisma\Sif\Service\Uc023WebPaymentProjectionRuntime;
    class DummyPdo extends \PDO {
        public bool $tx=false;
        public function __construct() {}
        public function inTransaction():bool{return $this->tx;}
    }
    $sif=new DummyPdo();$web=new DummyPdo();
    $receipt=['ok'=>true,'uuid_payment'=>'33333333-3333-4333-8333-333333333333',
        'uuid_factura'=>'11111111-1111-4111-8111-111111111111'];
    $envelope=['uuid_factura'=>$receipt['uuid_factura'],'payment_payload'=>['inscription_id'=>10]];
    $old=getenv('SIF_UC023_WEB_PAYMENT_PROJECTION_ENABLED');
    $pass=0;$fail=0;
    function check(string $label,callable $f):void{global $pass,$fail;try{$f();++$pass;echo "PASS $label\n";}catch(\Throwable $e){++$fail;echo "FAIL $label: ".$e->getMessage()."\n";}}
    function same($a,$b):void{if($a!==$b)throw new \RuntimeException(var_export($a,true).' vs '.var_export($b,true));}
    try {
        putenv('SIF_UC023_WEB_PAYMENT_PROJECTION_ENABLED');
        check('unconfirmed request has no projection',static function()use($sif,$envelope,$receipt){
            $res=(new Uc023WebPaymentProjectionRuntime())->afterCommit($sif,[],$envelope,$receipt+[]);
            same('PENDING',$res['status']);
        });
        check('invalid receipt is inapplicable',static function()use($sif,$envelope,$receipt){
            $r=$receipt;$r['ok']=false;$res=(new Uc023WebPaymentProjectionRuntime())->afterCommit($sif,[],$envelope,$r);
            same('NOT_APPLICABLE',$res['status']);
        });
        check('disabled runtime never connects to WEB',static function()use($sif,$envelope,$receipt){
            $runtime=new Uc023WebPaymentProjectionRuntime(static fn()=>throw new \RuntimeException('Must not connect'));
            $r=$runtime->afterCommit($sif,[],$envelope,$receipt);
            same('PENDING',$r['status']);same(false,$r['retry_payment']);
        });
        putenv('SIF_UC023_WEB_PAYMENT_PROJECTION_ENABLED=1');
        check('confirmed payment projects exact family in bounded postcommit',static function()use($sif,$web,$envelope,$receipt){
            $runtime=new Uc023WebPaymentProjectionRuntime(static fn()=>$web,static fn($s,$w,$id)=>[
                'ok'=>true,'inscription_id'=>$id,'invoice_uuids'=>[$receipt['uuid_factura']],
                'projected_payment'=>'40.00']);
            $res=$runtime->afterCommit($sif,['env'=>'development'],$envelope,$receipt);
            same('PROJECTED',$res['status']);same('40.00',$res['projected_payment']);same(false,$res['retry_payment']);
        });
        check('failed WEB projection never changes confirmed SIF receipt outcome',static function()use($sif,$web,$envelope,$receipt){
            $runtime=new Uc023WebPaymentProjectionRuntime(static fn()=>$web,static fn()=>throw new \RuntimeException('WEB disconnected'));
            $r=$runtime->afterCommit($sif,[],$envelope,$receipt);
            same('PENDING',$r['status']);same(false,$r['retry_payment']);
        });
        check('mismatched invoice identity refuses projection',static function()use($sif,$web,$envelope,$receipt){
            $envelope['uuid_factura']='22222222-2222-4222-8222-222222222222';
            $r=(new Uc023WebPaymentProjectionRuntime(static fn()=>$web))->afterCommit($sif,[],$envelope,$receipt);
            same('PENDING',$r['status']);same('UC023_INVOICE_IDENTITY_MISMATCH',$r['code']);
        });
        check('SIF transaction still active prevents WEB postcommit',static function()use($sif,$web,$envelope,$receipt){
            $sif->tx=true;
            $r=(new Uc023WebPaymentProjectionRuntime(static fn()=>$web))->afterCommit($sif,[],$envelope,$receipt);
            same('PENDING',$r['status']);$sif->tx=false;
        });
        check('bad inscription prevents connection',static function()use($sif,$web,$envelope,$receipt){
            $envelope['payment_payload']['inscription_id']='7.5';
            $r=(new Uc023WebPaymentProjectionRuntime(static fn()=>throw new \RuntimeException('Must not connect')))->afterCommit($sif,[],$envelope,$receipt);
            same('PENDING',$r['status']);
        });
    } finally {
        if($old===false)putenv('SIF_UC023_WEB_PAYMENT_PROJECTION_ENABLED');
        else putenv('SIF_UC023_WEB_PAYMENT_PROJECTION_ENABLED='.$old);
    }
    echo "UC023 runtime: $pass PASS, $fail FAIL\n"; exit($fail===0?0:1);
}
