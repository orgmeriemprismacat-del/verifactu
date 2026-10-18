<?php

declare(strict_types=1);

// Real UC082 orchestrator; fake query port, #918 reader and #1027 gate.
// Proves binding/authorization, not economic arithmetic or MySQL.
namespace Prisma\Sif\Service {
    final class LegacyReconciliationBatchService {
        public static function authorize(array $actor, bool $write = true): void {
            if ($actor['role'] !== 'TECHNICAL_RECONCILER'
                || $actor['environment'] !== 'development') throw new \DomainException('UC082_FORBIDDEN');
        }
    }
    final class LegacyReconciliationSnapshotCapture {
        public static function scope(array $scope): array {
            $ids = array_map('strval', $scope);
            usort($ids, static fn($a,$b):int=>(int)$a<=>(int)$b);
            return $ids;
        }
    }
    class LegacySharedEnrollmentEconomicVerifier {}
    class PdoLegacySharedEnrollmentEconomicSource {}
    final class LegacyReconciliationEconomicCoverageGate {
        public function assess(array $run, array $scope, array $proofs): array {
            if (count($proofs)!==2) throw new \RuntimeException('Not two proofs');
            foreach ($proofs as $proof) if ($proof['origin'] !== 'SERVER') throw new \RuntimeException('Untrusted proof');
            return ['status'=>'COVERAGE_PRESENT_FOR_SUPERVISED_REVIEW',
                'code'=>'UC082_ECONOMIC_ALL_SCOPED_IDS_HAVE_PREVIEW',
                'can_resolve_economic_sentinel'=>false,'financially_verified_globally'=>false,
                'proof_source_authenticated'=>false,'uc082_complete'=>false,'writes_any_database'=>false];
        }
    }
    final class LegacyReconciliationQueryService {
        public array $run;
        public function __construct(array $run) { $this->run=$run; }
        public function status(string $uuid,array $actor): array {
            LegacyReconciliationBatchService::authorize($actor,false);
            if ($this->run['summary']['environment']!==$actor['environment']) throw new \DomainException('WRONG_ENV');
            return $this->run;
        }
    }
}
namespace {
    require dirname(__DIR__) . '/src/Service/LegacyReconciliationEconomicRunService.php';
    use Prisma\Sif\Service\LegacyReconciliationEconomicRunService;
    use Prisma\Sif\Service\LegacyReconciliationQueryService;

    $uuid='11111111-1111-4111-8111-111111111111';
    $op='aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
    $payment='bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
    $scope=['101','102','103'];
    $key='development:INSCRIPCIO:'.hash('sha256',json_encode($scope));
    $run=['uuid_run'=>$uuid,'status'=>'COMPLETED','summary'=>[
        'scope_hash'=>hash('sha256',$key), 'plan_hash'=>str_repeat('a',64),
        'environment'=>'development','rule_version'=>'UC082-IDENTITY-V2','inventory_mode'=>'FULL',
        'coverage'=>'IDENTITY_ONLY','source_evidence'=>[
            'SIF'=>['sha256'=>str_repeat('b',64)],'WEB'=>['sha256'=>str_repeat('c',64)]
        ]]];
    $family=static fn(int $idpag):array=>['source_type'=>'GRUP','idpag'=>$idpag,
        'uuid_operation'=>$op,'required_uuid_payment'=>$payment];
    $actor=['actor_id'=>'operator','role'=>'TECHNICAL_RECONCILER','request_id'=>'test','correlation_id'=>'test',
        'environment'=>'development','source_channel'=>'CLI'];
    $read=0;$write=0;$recorded=null;
    $reader=static function(array $family,array $actor)use(&$read):array {
        $read++;
        return ['origin'=>'SERVER','idpag'=>$family['idpag'],'paid_total'=>'10.00'];
    };
    $recorder=static function(string $u,array $r,array $view,array $e,array $actor)use(&$write,&$recorded):array {
        $write++;$recorded=$e;
        if($u!==$r['uuid_run']||$u!==$e['uuid_run']||$e['plan_hash']!==$r['summary']['plan_hash']
            ||count($e['proofs'])!==2||$view['status']!=='COVERAGE_PRESENT_FOR_SUPERVISED_REVIEW')
            throw new \RuntimeException('Binding has changed');
        return ['uuid_event'=>'dddddddd-dddd-4ddd-8ddd-dddddddddddd','uuid_run'=>$u,'recorded'=>true,'reused'=>false];
    };
    $tests=[];
    $tests['successfully binds only server previews to frozen UUID_RUN']=static function()use($uuid,$run,$scope,$family,$actor,$reader,$recorder,&$read,&$write,&$recorded):void{
        $out=(new LegacyReconciliationEconomicRunService(new LegacyReconciliationQueryService($run),$reader,$recorder))
            ->review($uuid,$scope,[$family(778),$family(777)],$actor);
        if($out['uuid_run']!==$uuid||$out['evidence_event']!=='dddddddd-dddd-4ddd-8ddd-dddddddddddd'
            ||$out['uc082_complete']!==false||$out['can_resolve_economic_sentinel']!==false
            ||$out['financially_verified_globally']!==false||$read!==2||$write!==1
            ||$recorded['proofs'][0]['idpag']!==777)throw new \RuntimeException('Incorrect linkage or ordering');
    };
    $reject=static function(array $run,array $ids,array $families,array $act,string $expected)use($uuid,$reader,$recorder,&$read,&$write):void{
        $beforeRead=$read;$beforeWrite=$write;
        try{
            (new LegacyReconciliationEconomicRunService(new LegacyReconciliationQueryService($run),$reader,$recorder))
                ->review($uuid,$ids,$families,$act);
        }catch(\Throwable $e){
            if($e->getMessage()!==$expected)throw $e;
            if($read!==$beforeRead||$write!==$beforeWrite)throw new \RuntimeException('Invalid scope caused effects');
            return;
        }
        throw new \RuntimeException('Expected fail-closed: '.$expected);
    };
    $tests['rejects other UUID_RUN before previews']=static function()use($run,$scope,$family,$actor,$reject):void{
        $x=$run;$x['uuid_run']='22222222-2222-4222-8222-222222222222';
        $reject($x,$scope,[$family(777)],$actor,'UC082_RUN_NOT_COMPLETED');
    };
    $tests['rejects RUNNING run before previews']=static function()use($run,$scope,$family,$actor,$reject):void{
        $x=$run;$x['status']='RUNNING';$reject($x,$scope,[$family(777)],$actor,'UC082_RUN_NOT_COMPLETED');
    };
    $tests['rejects different frozen scope hash']=static function()use($run,$scope,$family,$actor,$reject):void{
        $x=$run;$x['summary']['scope_hash']=str_repeat('f',64);
        $reject($x,$scope,[$family(777)],$actor,'UC082_FROZEN_SCOPE_MISMATCH');
    };
    $tests['rejects unsorted scope ID before read']=static function()use($run,$scope,$family,$actor,$reject):void{
        $reject($run,['102','101','103'],[$family(777)],$actor,'UC082_SCOPE_IDS_MUST_BE_CANONICAL');
    };
    $tests['rejects wrong environment actor']=static function()use($run,$scope,$family,$actor,$reject):void{
        $x=$actor;$x['environment']='production';$reject($run,$scope,[$family(777)],$x,'UC082_FORBIDDEN');
    };
    $tests['rejects duplicate IDPAG from different family']=static function()use($run,$scope,$family,$actor,$reject):void{
        $reject($run,$scope,[$family(777),$family(777)],$actor,'UC082_DUPLICATED_IDPAG');
    };
    $tests['rejects unrecognized family type']=static function()use($run,$scope,$family,$actor,$reject):void{
        $x=$family(777);$x['source_type']='USOC';
        $reject($run,$scope,[$x],$actor,'UC082_INVALID_FAMILY_SCOPE');
    };
    $tests['rejects client supplied proof in input']=static function()use($run,$scope,$family,$actor,$reject):void{
        $x=$family(777);$x['proof']=['status'=>'EVIDENCE_CONSISTENT'];
        $reject($run,$scope,[$x],$actor,'UC082_INVALID_FAMILY_SCOPE');
    };
    $tests['rejects empty family set']=static function()use($run,$scope,$actor,$reject):void{
        $reject($run,$scope,[],$actor,'UC082_INVALID_FAMILY_SET');
    };
    $pass=0;$fail=0;
    foreach($tests as $name=>$test){try{$test();++$pass;echo "PASS $name\n";}catch(\Throwable $e){++$fail;echo "FAIL $name: {$e->getMessage()}\n";}}
    echo "UC082 ECONOMIC RUN LINK TEST: $pass PASS / $fail FAIL (fake reader, gate and recorder)\n";
    exit($fail===0?0:1);
}
