<?php

declare(strict_types=1);

namespace Prisma\Sif\Service {
    interface RedsysJobProcessor { public function process(\PDO $sifDb, array $job): array; }
    final class StubEvents { public static array $events=[]; public static array $courseArguments=[]; public static function reset():void {self::$events=[];} }
    class LegacySyncService {
        public function refreshPaymentSummaries(\PDO $sifDb, \PDO $writer, string $payment): array {
            StubEvents::$events[]='summary'; return ['status'=>'VERIFIED'];
        }
        public function syncAfterSifSuccess(\PDO $writer, array $relations, string $invoice, string $number,
            string $state, ?\PDO $sif=null, ?string $payment=null): array {
            StubEvents::$events[]=$sif === null ? 'legacy-summary' : 'summary'; return ['status'=>'VERIFIED'];
        }
        public function syncPackFullPayment(...$unused): void { StubEvents::$events[]='pack-money'; }
        public function syncGroupPaymentProjection(...$unused): void { StubEvents::$events[]='group-money'; }
    }
    class CourseLegacyPaymentSyncService { public function sync(...$unused):array {StubEvents::$events[]='course-money'; StubEvents::$courseArguments=$unused; return [];}}
    class CoursePaymentNotificationService { public function enqueue(...$unused):array { StubEvents::$events[]='notification'; return [];}}
    class WithdrawnDebtLegacyPaymentSyncService { public function sync(...$unused):array { StubEvents::$events[]='withdrawn-money'; return [];}}
    class SharedReceiptLegacyProjectionService { public function sync(...$unused):array { StubEvents::$events[]='shared-money'; return [];}}
    class FakeInner implements RedsysJobProcessor {
        public function __construct(private array $result) {}
        public function process(\PDO $sifDb,array $job):array {return $this->result;}
    }
}
namespace {
    require dirname(__DIR__, 2).'/src/Exception/SifException.php';
    require dirname(__DIR__, 2).'/src/Service/RedsysLegacySyncingProcessor.php';
    use Prisma\Sif\Service\RedsysLegacySyncingProcessor;
    use Prisma\Sif\Service\FakeInner;
    use Prisma\Sif\Service\StubEvents;
    use Prisma\Sif\Service\LegacySyncService;
    use Prisma\Sif\Exception\SifException;

    final class FakePdo extends \PDO {
        public function __construct(public bool $active=false) {}
        public function inTransaction():bool {return $this->active;}
    }
    $originalUc047Flag = getenv('SIF_UC047_WEB_WRITE_ENABLED');
    putenv('SIF_UC047_WEB_WRITE_ENABLED=1');
    $passed=0;$failed=0;
    function testIt(string $name, callable $action, int $code, array $events=[]): void {
        global $passed, $failed;
        StubEvents::reset();
        $ok=false;
        try {
            $action();
        } catch(SifException $e) { $ok=$e->getCode()===$code; }
        catch(\Throwable $e) { $ok=false; echo "unexpected ".get_class($e)." $name: ".$e->getMessage()."\n"; }
        $ok=$ok && StubEvents::$events===$events;
        if($ok){$passed++;echo "[PASS] $name\n";}
        else{$failed++;echo "[FAIL] $name expected=$code events=".json_encode($events)." got=".json_encode(StubEvents::$events)."\n";}
    }
    function checkIt(string $name, bool $result):void {global $passed,$failed; if($result){$passed++;echo "[PASS] $name\n";}else{$failed++;echo "[FAIL] $name\n";}}
    $base=['ok'=>true,'uuid_factura'=>'11111111-1111-4111-8111-111111111111',
           'uuid_payment'=>'22222222-2222-4222-8222-222222222222'];
    $reader=new FakePdo();$sif=new FakePdo();
    $shared=$base+['shared_receipt_sync'=>['kind'=>'GROUP']];
    $withdrawn=$base+['no_new_invoice'=>true];
    $withdrawnJob=['SOURCE_TYPE'=>'WITHDRAWN_COURSE_DEBT', 'SNAPSHOT_JSON'=>json_encode([
        'withdrawn_course'=>['id_insc'=>11,'idpag'=>5,'uuid_factura'=>$base['uuid_factura'],'amount'=>'10.00']])];
    testIt('missing writer refuses shared before monetary projection',
        fn()=>(new RedsysLegacySyncingProcessor(new FakeInner($shared),$reader,new LegacySyncService()))->process($sif,['SOURCE_TYPE'=>'SHARED_RECEIPT']),503);
    testIt('missing writer refuses withdrawn debt before monetary projection',
        fn()=>(new RedsysLegacySyncingProcessor(new FakeInner($withdrawn),$reader,new LegacySyncService()))->process($sif,$withdrawnJob),503);
    testIt('writer alias refuses shared before monetary projection',
        fn()=>(new RedsysLegacySyncingProcessor(new FakeInner($shared),$reader,new LegacySyncService(),null,null,$reader))->process($sif,['SOURCE_TYPE'=>'SHARED_RECEIPT']),409);
    testIt('writer with active transaction refuses shared before monetary projection',
        fn()=>(new RedsysLegacySyncingProcessor(new FakeInner($shared),$reader,new LegacySyncService(),null,null,new FakePdo(true)))->process($sif,['SOURCE_TYPE'=>'SHARED_RECEIPT']),409);
    // The summary writer and snapshot reader also must not alias the fiscal PDO.
    // Otherwise the monetary WEB writer could run before project() notices the
    // invalid cross-server session and refuses a late summary checkpoint.
    testIt('writer identical to SIF session rejected before commercial projection',
        fn()=>(new RedsysLegacySyncingProcessor(new FakeInner($shared),$reader,new LegacySyncService(),null,null,$sif))
            ->process($sif,['SOURCE_TYPE'=>'SHARED_RECEIPT']),409);
    testIt('commercial reader identical to SIF session rejected before commercial projection',
        fn()=>(new RedsysLegacySyncingProcessor(new FakeInner($shared),$sif,new LegacySyncService(),null,null,new FakePdo()))
            ->process($sif,['SOURCE_TYPE'=>'SHARED_RECEIPT']),409);
    testIt('commercial reader transaction active rejected before monetary projection',
        fn()=>(new RedsysLegacySyncingProcessor(new FakeInner($shared),new FakePdo(true),new LegacySyncService(),null,null,new FakePdo()))
            ->process($sif,['SOURCE_TYPE'=>'SHARED_RECEIPT']),409);
    testIt('invalid fiscal status rejects before writer check',
        fn()=>(new RedsysLegacySyncingProcessor(new FakeInner($shared+['legacy_sync'=>[]]),$reader,new LegacySyncService()))->process(new FakePdo(true),[]),409);
    $result=(new RedsysLegacySyncingProcessor(new FakeInner($base),$reader,new LegacySyncService()))->process($sif,['SOURCE_TYPE'=>'OTHER']);
    checkIt('unrelated worker job does not require summary writer',($result['ok']??false)===true);
    StubEvents::reset();
    $res=(new RedsysLegacySyncingProcessor(new FakeInner($shared),$reader,new LegacySyncService(),null,null,new FakePdo()))
        ->process($sif,['SOURCE_TYPE'=>'SHARED_RECEIPT']);
    checkIt('valid independent writer keeps money then summary order',StubEvents::$events===['shared-money','summary'] && ($res['legacy_sync_executed']??false));
    StubEvents::reset();
    $res=(new RedsysLegacySyncingProcessor(new FakeInner($withdrawn),$reader,new LegacySyncService(),null,null,new FakePdo()))
        ->process($sif,$withdrawnJob);
    checkIt('valid withdrawn debt keeps money then summary order',StubEvents::$events===['withdrawn-money','summary'] && ($res['legacy_sync_executed']??false));
    $group=$base+['num_visible'=>'A2026/7','legacy_sync'=>['mode'=>'GROUP_PAYMENT','relations'=>[],'estat_cobrament'=>'PAID','movement_date'=>'2026-10-18','paid_total'=>'10.00','idpag'=>2]];
    StubEvents::reset();
    $res=(new RedsysLegacySyncingProcessor(new FakeInner($group),$reader,new LegacySyncService(),null,null,new FakePdo()))->process($sif,['SOURCE_TYPE'=>'GROUP']);
    checkIt('valid GROUP keeps monetary before summary order',StubEvents::$events===['group-money','summary'] && ($res['legacy_sync_executed']??false));
    // PACK and specialized CURS follow the same preflight invariant.
    $pack=$base+['num_visible'=>'A2026/7', 'legacy_sync'=>[
        'mode'=>'PACK_FULL_PAYMENT', 'relations'=>[], 'estat_cobrament'=>'PAID',
        'movement_date'=>'2026-10-18']];
    $course=$base+['num_visible'=>'A2026/7'];
    $courseJob=['SOURCE_TYPE'=>'CURS', 'SNAPSHOT_JSON'=>json_encode([
        'inscription'=>['ID'=>11,'IDPAG'=>5], 'payment'=>['idpag'=>5]])];
    testIt('PACK cannot project money when summary writer aliases SIF PDO',
        fn()=>(new RedsysLegacySyncingProcessor(new FakeInner($pack),$reader,new LegacySyncService(),null,null,$sif))
            ->process($sif,['SOURCE_TYPE'=>'PACK']),409);
    testIt('CURS cannot project money when summary writer aliases SIF PDO',
        fn()=>(new RedsysLegacySyncingProcessor(new FakeInner($course),$reader,new LegacySyncService(),
            new \Prisma\Sif\Service\CourseLegacyPaymentSyncService(),null,$sif))
            ->process($sif,$courseJob),409);
    testIt('PACK cannot project money with a WEB reader transaction already active',
        fn()=>(new RedsysLegacySyncingProcessor(new FakeInner($pack),new FakePdo(true),new LegacySyncService(),null,null,new FakePdo()))
            ->process($sif,['SOURCE_TYPE'=>'PACK']),409);
    StubEvents::reset();
    $packOk=(new RedsysLegacySyncingProcessor(new FakeInner($pack),$reader,new LegacySyncService(),null,null,new FakePdo()))
        ->process($sif,['SOURCE_TYPE'=>'PACK']);
    checkIt('PACK keeps monetary before summary and returns success',
        StubEvents::$events===['pack-money','summary'] && ($packOk['legacy_sync_executed']??false)===true);
    StubEvents::reset();
    $courseOk=(new RedsysLegacySyncingProcessor(new FakeInner($course),$reader,new LegacySyncService(),
        new \Prisma\Sif\Service\CourseLegacyPaymentSyncService(),
        new \Prisma\Sif\Service\CoursePaymentNotificationService(), new FakePdo()))
        ->process($sif,$courseJob);
    checkIt('CURS keeps monetary, summary, notification in that order',
        StubEvents::$events===['course-money','summary','notification']
        && ($courseOk['legacy_sync_executed']??false)===true);
    // The legacy PACK/GRUP/CURS money path must remain available when the
    // UC-047 summary writer is explicitly OFF, without requiring a third PDO.
    putenv('SIF_UC047_WEB_WRITE_ENABLED=0');
    StubEvents::reset();
    $packOff = (new RedsysLegacySyncingProcessor(
        new FakeInner($pack), $reader, new LegacySyncService()
    ))->process($sif, ['SOURCE_TYPE'=>'PACK']);
    checkIt('OFF PACK keeps existing money then legacy summary, no dedicated writer',
        StubEvents::$events === ['pack-money','legacy-summary']
        && ($packOff['legacy_sync_executed'] ?? false) === true
        && !array_key_exists('legacy_summary_projection', $packOff));

    StubEvents::reset();
    $sharedOff = (new RedsysLegacySyncingProcessor(
        new FakeInner($shared), $reader, new LegacySyncService()
    ))->process($sif, ['SOURCE_TYPE'=>'SHARED_RECEIPT']);
    checkIt('OFF shared receipt does not demand writer or trigger UC-047 summary',
        StubEvents::$events === ['shared-money']
        && ($sharedOff['legacy_sync_executed'] ?? false) === true
        && !array_key_exists('legacy_summary_projection', $sharedOff));

    StubEvents::reset();
    $withdrawnOff = (new RedsysLegacySyncingProcessor(
        new FakeInner($withdrawn), $reader, new LegacySyncService()
    ))->process($sif, $withdrawnJob);
    checkIt('OFF withdrawn debt does not demand UC-047 summary writer',
        StubEvents::$events === ['withdrawn-money']
        && ($withdrawnOff['legacy_sync_executed'] ?? false) === true
        && !array_key_exists('legacy_summary_projection', $withdrawnOff));

    StubEvents::reset();
    $courseOff = (new RedsysLegacySyncingProcessor(
        new FakeInner($course), $reader, new LegacySyncService(),
        new \Prisma\Sif\Service\CourseLegacyPaymentSyncService(),
        new \Prisma\Sif\Service\CoursePaymentNotificationService()
    ))->process($sif, $courseJob);
    checkIt('OFF CURS preserves existing money and outbox without summary writer',
        StubEvents::$events === ['course-money','notification']
        && ($courseOff['legacy_sync_executed'] ?? false) === true
        && !array_key_exists('legacy_summary_projection', $courseOff));

    putenv('SIF_UC047_WEB_WRITE_ENABLED=yes');
    StubEvents::reset();
    $packTruthyOff = (new RedsysLegacySyncingProcessor(
        new FakeInner($pack), $reader, new LegacySyncService()
    ))->process($sif, ['SOURCE_TYPE'=>'PACK']);
    checkIt('Truthy value other than literal 1 never enables UC-047 cutover',
        StubEvents::$events === ['pack-money','legacy-summary']
        && !array_key_exists('legacy_summary_projection', $packTruthyOff));

    // Reconciliation must preserve main's UC130 commercial handoff exactly.
    foreach (['0', '1'] as $cutover) {
        putenv('SIF_UC047_WEB_WRITE_ENABLED=' . $cutover);
        $commercialJob = $courseJob + ['DS_ORDER'=>'UC130ORDER'];
        $commercialSnapshot = json_decode($courseJob['SNAPSHOT_JSON'], true);
        $commercialSnapshot['uc130_commercial_snapshot'] = ['version'=>1];
        $commercialJob['SNAPSHOT_JSON'] = json_encode($commercialSnapshot);
        (new RedsysLegacySyncingProcessor(new FakeInner($course), $reader, new LegacySyncService(),
            new \Prisma\Sif\Service\CourseLegacyPaymentSyncService(), null,
            $cutover === '1' ? new FakePdo() : null))->process($sif, $commercialJob);
        checkIt('UC130 order survives cutover ' . $cutover,
            count(StubEvents::$courseArguments) === 7 && StubEvents::$courseArguments[6] === 'UC130ORDER');
        (new RedsysLegacySyncingProcessor(new FakeInner($course), $reader, new LegacySyncService(),
            new \Prisma\Sif\Service\CourseLegacyPaymentSyncService(), null,
            $cutover === '1' ? new FakePdo() : null))->process($sif, $courseJob);
        checkIt('ordinary CURS has no commercial order under cutover ' . $cutover,
            count(StubEvents::$courseArguments) === 7 && StubEvents::$courseArguments[6] === null);
    }
    testIt('USOC rejects missing summary writer before commercial effects',
        fn()=>(new RedsysLegacySyncingProcessor(new FakeInner($base),$reader,new LegacySyncService()))
            ->process($sif,['SOURCE_TYPE'=>'USOC_ALUMNE']),503);
    if ($originalUc047Flag === false) putenv('SIF_UC047_WEB_WRITE_ENABLED');
    else putenv('SIF_UC047_WEB_WRITE_ENABLED=' . $originalUc047Flag);
    echo "UC047 worker preflight exact-code: $passed PASS / $failed FAIL\n";
    exit($failed===0?0:1);
}
