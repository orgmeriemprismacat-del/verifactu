<?php
namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\{UsocCourseChangePricingReader,UsocFinancingCaseRepository,UsocLifecycleExecutionRepository};
use Prisma\Sif\Service\{UsocCourseChangeCommandService,UsocCourseChangeExecutionPreparationService,UsocCourseChangePreviewService,UsocCourseChangeTargetResolver,UsocCourseChangeFundPlanService,UsocLifecyclePlanService,UsocLifecycleGuardService,UsocCourseChangeDestinationBindingService,UsocCourseChangeLegacyHandoffService};
use Prisma\Sif\Tests\Support\{Assert,Fixtures,TestDatabase};
require_once dirname(__DIR__,3).'/intranet/UsocCourseChangeAcademicRuntime.php';

final class UsocCourseChangeAcademicServiceTest
{
    // UC087 additions are PREPARED ONLY in #1307; native/DB execution deferred.
    public function testTypedAcademicDocumentIsCopiedExactlyAndReplayedWithoutLosingIssuer(): void
    {
        [$db,$web,$current,$previous,$service]=$this->fixture();
        $document='ABCDEFGHIJKLMNOPQRSTUVWXYZ1234';
        $this->addDocumentClassification($web,'PASSAPORT','FR',$document);
        $first=$service->complete('operator',['ADMIN'],'academic-change','Motiu document');
        $again=$service->complete('operator',['ADMIN'],'academic-change','Motiu document');
        Assert::same($first['destination_id_insc'],$again['destination_id_insc']);
        $dest=$web->query('SELECT DNI,TIPUS_DOCUMENT,PAIS_EMISSOR_DOCUMENT FROM inscripcions WHERE ID<>88')->fetch();
        Assert::same($document,$dest['DNI']);
        Assert::same('PASSAPORT',$dest['TIPUS_DOCUMENT']);
        Assert::same('FR',$dest['PAIS_EMISSOR_DOCUMENT']);
        $checkpoint=json_decode((string)$db->query("SELECT RESULT_JSON FROM usoc_lifecycle_execution WHERE REQUEST_ID='academic-change'")->fetchColumn(),true);
        Assert::same('PASSAPORT',$checkpoint['academic_document']['type']);
        Assert::same('FR',$checkpoint['academic_document']['country']);
        Assert::same(2,(int)$web->query('SELECT COUNT(*) FROM inscripcions')->fetchColumn());
    }

    public function testHistoricalNullDocumentClassificationRemainsUnknownOnCopy(): void
    {
        [$db,$web,$current,$previous,$service]=$this->fixture();
        $this->addDocumentClassification($web,null,null);
        $service->complete('operator',['ADMIN'],'academic-change','Motiu històric');
        $dest=$web->query('SELECT TIPUS_DOCUMENT,PAIS_EMISSOR_DOCUMENT FROM inscripcions WHERE ID<>88')->fetch();
        Assert::same(null,$dest['TIPUS_DOCUMENT']);
        Assert::same(null,$dest['PAIS_EMISSOR_DOCUMENT']);
    }

    public function testPartialDocumentSchemaStopsBeforeReservationOrCampusEffects(): void
    {
        [$db,$web,$current,$previous,$service]=$this->fixture();
        $web->exec('ALTER TABLE inscripcions ADD TIPUS_DOCUMENT VARCHAR(24) NULL');
        $sequence=$web->query('SELECT LAST_IDPAG FROM idpag_sequence WHERE ID=1')->fetchColumn();
        Assert::throws(\RuntimeException::class,fn()=>$service->complete('operator',['ADMIN'],'academic-change','Motiu'),503);
        Assert::same($sequence,$web->query('SELECT LAST_IDPAG FROM idpag_sequence WHERE ID=1')->fetchColumn());
        Assert::same(1,(int)$web->query('SELECT COUNT(*) FROM inscripcions')->fetchColumn());
        Assert::same(3,(int)$current->query('SELECT COUNT(*) FROM mdl_user_enrolments')->fetchColumn());
    }

    public function testPartialDocumentClassificationStopsBeforeReservationOrCampusEffects(): void
    {
        [$db,$web,$current,$previous,$service]=$this->fixture();
        $this->addDocumentClassification($web,'PASSAPORT',null);
        $sequence=$web->query('SELECT LAST_IDPAG FROM idpag_sequence WHERE ID=1')->fetchColumn();
        Assert::throws(\RuntimeException::class,fn()=>$service->complete('operator',['ADMIN'],'academic-change','Motiu'),409);
        Assert::same($sequence,$web->query('SELECT LAST_IDPAG FROM idpag_sequence WHERE ID=1')->fetchColumn());
        Assert::same(1,(int)$web->query('SELECT COUNT(*) FROM inscripcions')->fetchColumn());
        Assert::same(3,(int)$current->query('SELECT COUNT(*) FROM mdl_user_enrolments')->fetchColumn());
    }

    public function testChangedDestinationIssuerCannotReuseAnAcademicReservation(): void
    {
        [$db,$web,$current,$previous,$service,$bridge]=$this->fixture();
        $this->addDocumentClassification($web,'PASSAPORT','FR');
        $bridge->failBind=true;
        Assert::throws(\RuntimeException::class,fn()=>$service->complete('operator',['ADMIN'],'academic-change','Motiu'),409);
        $web->exec("UPDATE inscripcions SET PAIS_EMISSOR_DOCUMENT='DE' WHERE ID<>88");
        $bridge->failBind=false;
        Assert::throws(\RuntimeException::class,fn()=>$service->complete('operator',['ADMIN'],'academic-change','Motiu'),409);
        Assert::same('1',$web->query('SELECT `INSC CURS` FROM inscripcions WHERE ID=88')->fetchColumn());
        Assert::same(3,(int)$current->query('SELECT COUNT(*) FROM mdl_user_enrolments')->fetchColumn());
        Assert::same(2,(int)$web->query('SELECT COUNT(*) FROM inscripcions')->fetchColumn());
    }

    public function testChangedIssuerOnBothRowsCannotRewriteTheCompletedHandoffSnapshot(): void
    {
        [$db,$web,$current,$previous,$service]=$this->fixture();
        $this->addDocumentClassification($web,'PASSAPORT','FR');
        $service->complete('operator',['ADMIN'],'academic-change','Motiu');
        $web->exec("UPDATE inscripcions SET PAIS_EMISSOR_DOCUMENT='DE'");
        Assert::throws(\Prisma\Sif\Exception\SifException::class,fn()=>$service->complete('operator',['ADMIN'],'academic-change','Motiu'),409);
        $checkpoint=json_decode((string)$db->query("SELECT RESULT_JSON FROM usoc_lifecycle_execution WHERE REQUEST_ID='academic-change'")->fetchColumn(),true);
        Assert::same('PASSAPORT',$checkpoint['academic_document']['type']);
        Assert::same('FR',$checkpoint['academic_document']['country']);
        Assert::same(2,(int)$web->query('SELECT COUNT(*) FROM inscripcions')->fetchColumn());
    }

    public function testAcademicChangeWithdrawsBothCampusesAndOpenClassroomWithIdempotentHandoff(): void
    {
        [$db,$web,$current,$previous,$service,$bridge]=$this->fixture();
        $before=(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn();
        $first=$service->complete('operator',['ADMIN'],'academic-change','Canvi de calendari');
        Assert::same(true,$first['academic_completed']);
        Assert::same('LEGACY_COMPLETED',$first['phase']);
        $again=$service->complete('operator',['ADMIN'],'academic-change','Canvi de calendari');
        Assert::same(true,$again['idempotency_reused']);
        Assert::same($first['destination_id_insc'],$again['destination_id_insc']);
        Assert::same(2,(int)$web->query('SELECT COUNT(*) FROM inscripcions')->fetchColumn());
        Assert::same(1,(int)$web->query('SELECT COUNT(*) FROM usoc_enrollment_contract_quote')->fetchColumn());
        $source=$web->query('SELECT * FROM inscripcions WHERE ID=88')->fetch();
        Assert::same('C',$source['INSC CURS']); Assert::same('0.00',$source['PAGAMENT']); Assert::same('X',$source['PERENNE']);
        $dest=$web->query('SELECT * FROM inscripcions WHERE ID<>88')->fetch();
        Assert::same('10.00',$dest['A_PAGAR']); Assert::same('0.00',$dest['PAGAMENT']);
        Assert::same('0',$dest['INSC CURS']); Assert::same(null,$dest['FACTURA_RELACIONADA']);
        Assert::same(false,(int)$dest['IDPAG']===188);
        Assert::same($source['DNI'],$dest['DNI']); Assert::same('ENTITY_FINANCING',$dest['USOC_PAYMENT_MODEL']);
        foreach ([$current,$previous] as $campus) {
            Assert::same(1,(int)$campus->query('SELECT COUNT(*) FROM mdl_user_enrolments')->fetchColumn());
            Assert::same(1,(int)$campus->query('SELECT COUNT(*) FROM mdl_role_assignments')->fetchColumn());
            Assert::same(3,(int)$campus->query('SELECT enrolid FROM mdl_user_enrolments')->fetchColumn());
        }
        Assert::same($before,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0,(int)$db->query("SELECT COUNT(*) FROM payment_transaction WHERE TIPUS_MOVIMENT='REFUND'")->fetchColumn());
    }

    public function testBindTimeoutLeavesSourceAndMoodleUntouchedAndReusesReservation(): void
    {
        [$db,$web,$current,$previous,$service,$bridge]=$this->fixture(); $bridge->failBind=true;
        Assert::throws(\RuntimeException::class,fn()=>$service->complete('operator',['ADMIN'],'academic-change','Motiu'),409);
        Assert::same('1',$web->query('SELECT `INSC CURS` FROM inscripcions WHERE ID=88')->fetchColumn());
        Assert::same(3,(int)$current->query('SELECT COUNT(*) FROM mdl_user_enrolments')->fetchColumn());
        Assert::same(2,(int)$web->query('SELECT COUNT(*) FROM inscripcions')->fetchColumn());
        $bridge->failBind=false;
        $service->complete('operator',['ADMIN'],'academic-change','Motiu');
        Assert::same(2,(int)$web->query('SELECT COUNT(*) FROM inscripcions')->fetchColumn());
    }

    public function testCampusFailureDoesNotCloseSourceOrMarkCompletionAndRetryRecovers(): void
    {
        [$db,$web,$current,$previous,$service,$bridge]=$this->fixture();
        $previous->exec("CREATE TRIGGER fail_withdraw BEFORE DELETE ON mdl_user_enrolments FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic outage'");
        Assert::throws(\RuntimeException::class,fn()=>$service->complete('operator',['ADMIN'],'academic-change','Motiu'),503);
        Assert::same('1',$web->query('SELECT `INSC CURS` FROM inscripcions WHERE ID=88')->fetchColumn());
        Assert::same(0,(int)$web->query("SELECT COUNT(*) FROM inscripcions WHERE OBSERVACIONS LIKE '%SIF_USOC_CC_ACADEMIC_COMPLETE:%'")->fetchColumn());
        Assert::same(3,(int)$previous->query('SELECT COUNT(*) FROM mdl_user_enrolments')->fetchColumn());
        $previous->exec('DROP TRIGGER fail_withdraw');
        Assert::same(true,$service->complete('operator',['ADMIN'],'academic-change','Motiu')['academic_completed']);
    }

    public function testSifHandoffTimeoutRecoversAfterAcademicCommitWithoutDuplicateEnrollment(): void
    {
        [$db,$web,$current,$previous,$service,$bridge]=$this->fixture(); $bridge->failHandoff=true;
        Assert::throws(\RuntimeException::class,fn()=>$service->complete('operator',['ADMIN'],'academic-change','Motiu'),409);
        Assert::same('C',$web->query('SELECT `INSC CURS` FROM inscripcions WHERE ID=88')->fetchColumn());
        $bridge->failHandoff=false;
        Assert::same(true,$service->complete('operator',['ADMIN'],'academic-change','Motiu')['idempotency_reused']);
        Assert::same(2,(int)$web->query('SELECT COUNT(*) FROM inscripcions')->fetchColumn());
    }

    public function testChangedTariffRejectedBeforeReservationOrMoodle(): void
    {
        [$db,$web,$current,$previous,$service]=$this->fixture(); $web->exec('UPDATE descomptes SET PREU=95');
        Assert::throws(\RuntimeException::class,fn()=>$service->complete('operator',['ADMIN'],'academic-change','Motiu'),409);
        Assert::same(1,(int)$web->query('SELECT COUNT(*) FROM inscripcions')->fetchColumn());
        Assert::same(3,(int)$current->query('SELECT COUNT(*) FROM mdl_user_enrolments')->fetchColumn());
    }

    public function testAnotherActorAndReviewCheckpointCannotTriggerAcademicEffects(): void
    {
        [$db,$web,$current,$previous,$service]=$this->fixture();
        Assert::throws(\Prisma\Sif\Exception\SifException::class,fn()=>$service->complete('other',['ADMIN'],'academic-change','Motiu'),403);
        $db->exec("UPDATE usoc_lifecycle_execution SET STATE='REVIEW_REQUIRED',REVIEW_REASON='synthetic' WHERE REQUEST_ID='academic-change'");
        Assert::throws(\RuntimeException::class,fn()=>$service->complete('operator',['ADMIN'],'academic-change','Motiu'),409);
        Assert::same(1,(int)$web->query('SELECT COUNT(*) FROM inscripcions')->fetchColumn());
    }

    public function testRealSignedSifApiConnectsAcademicReservationAndMoodleHandoff(): void
    {
        [$db,$web,$current,$previous]=$this->fixture();
        require_once dirname(__DIR__,3).'/intranet/SifInternalUsocClient.php';
        $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);
        if ($socket===false) throw new \RuntimeException($error);
        $address=stream_socket_get_name($socket,false); fclose($socket);
        $log=tempnam(sys_get_temp_dir(),'uc013-academic-http-'); $server=null;
        $allow=getenv('SIF_INTERNAL_API_ALLOW_HTTP'); $runtimeRestore=[];
        try {
            $config=require dirname(__DIR__,2).'/config/sif.php';
            $dsn=preg_replace('/dbname=[^;]+/','dbname=sif_test_uc013_academic_web',$config['db']['dsn']);
            $env=array_merge(getenv(),['SIF_INTERNAL_API_KEY_ID'=>'fixture-key','SIF_INTERNAL_API_SECRET'=>'fixture-synthetic-secret',
                'SIF_USOC_MANAGE_ROLES'=>'ADMIN','SIF_USOC_COURSE_CHANGE_EXECUTION_ENABLED'=>'1','SIF_USOC_COURSE_CHANGE_WRITE_ROLES'=>'ADMIN',
                'SIF_LEGACY_DB_DSN'=>$dsn,'SIF_LEGACY_DB_USER'=>$config['db']['user'],'SIF_LEGACY_DB_PASSWORD'=>$config['db']['password']]);
            $server=proc_open([PHP_BINARY,'-S',$address,'-t',dirname(__DIR__,2).'/public'],[['pipe','r'],['file',$log,'a'],['file',$log,'a']],$pipes,null,$env);
            if (!is_resource($server)) throw new \RuntimeException('Could not start SIF fixture'); fclose($pipes[0]);
            for ($i=0;$i<100;++$i) {
                $ready=@stream_socket_client('tcp://'.$address,$errno,$error,0.1);
                if ($ready!==false) { fclose($ready); break; } usleep(20000);
            }
            putenv('SIF_INTERNAL_API_ALLOW_HTTP=1');
            $client=new \SifInternalUsocClient('http://'.$address.'/api/usoc/manage.php','/api/usoc/manage.php','fixture-key','fixture-synthetic-secret');
            $runtime=['SIF_USOC_COURSE_CHANGE_ACADEMIC_ENABLED'=>'1','SIF_USOC_COURSE_CHANGE_ACADEMIC_ROLES'=>'ADMIN'];
            foreach (['WEB_WRITER'=>'web','MOODLE'=>'moodle','MOODLE_PREVIOUS'=>'previous'] as $name=>$suffix) {
                $prefix='SIF_USOC_ACADEMIC_'.$name;
                $runtime[$prefix.'_DSN']=preg_replace('/dbname=[^;]+/','dbname=sif_test_uc013_academic_'.$suffix,$config['db']['dsn']);
                $runtime[$prefix.'_USER']=$config['db']['user']; $runtime[$prefix.'_PASSWORD']=$config['db']['password'];
                $runtime[$prefix.'_DATABASE']='sif_test_uc013_academic_'.$suffix;
            }
            foreach ($runtime as $key=>$value) { $runtimeRestore[$key]=getenv($key); putenv($key.'='.$value); }
            \UsocCourseChangeAcademicRuntime::assertAllowed(['ADMIN']);
            $service=\UsocCourseChangeAcademicRuntime::create($client);
            $sequence=$web->query('SELECT LAST_IDPAG FROM idpag_sequence WHERE ID=1')->fetchColumn();
            Assert::same(true,$service->inspectSchema()['both_moodle_schemas']);
            Assert::same($sequence,$web->query('SELECT LAST_IDPAG FROM idpag_sequence WHERE ID=1')->fetchColumn());
            $probeEnv=array_merge(getenv(),['SIF_INTERNAL_USOC_URL'=>'https://pay.example.test/api/usoc/manage.php',
                'SIF_INTERNAL_API_KEY_ID'=>'probe-key','SIF_INTERNAL_API_SECRET'=>'synthetic-probe-secret']);
            $probe=proc_open([PHP_BINARY,dirname(__DIR__,3).'/intranet/preflight-usoc-academic.php'],
                [1=>['pipe','w'],2=>['pipe','w']],$probePipes,null,$probeEnv);
            if (!is_resource($probe)) throw new \RuntimeException('Could not start schema preflight');
            $probeOutput=stream_get_contents($probePipes[1]); $probeError=stream_get_contents($probePipes[2]);
            fclose($probePipes[1]); fclose($probePipes[2]);
            Assert::same(0,proc_close($probe)); Assert::same('',$probeError);
            Assert::same(true,json_decode($probeOutput,true,512,JSON_THROW_ON_ERROR)['ok']);
            Assert::same(false,str_contains($probeOutput,'synthetic-probe-secret'));
            Assert::same($sequence,$web->query('SELECT LAST_IDPAG FROM idpag_sequence WHERE ID=1')->fetchColumn());


            Assert::same(true,$service->complete('operator',['ADMIN'],'academic-change','Motiu HTTP')['academic_completed']);
            Assert::same(true,$service->complete('operator',['ADMIN'],'academic-change','Motiu HTTP')['idempotency_reused']);
            Assert::same('LEGACY_COMPLETED',$client->courseChangeExecutionStatus('operator',['ADMIN'],'academic-change')['execution']['phase']);
            Assert::same(2,(int)$web->query('SELECT COUNT(*) FROM inscripcions')->fetchColumn());
        } finally {
            foreach ($runtimeRestore as $key=>$value) putenv($value===false?$key:$key.'='.$value);
            putenv($allow===false?'SIF_INTERNAL_API_ALLOW_HTTP':'SIF_INTERNAL_API_ALLOW_HTTP='.$allow);
            if (is_resource($server)) { proc_terminate($server); proc_close($server); } unlink($log);
        }
    }

    public function testAcademicAndMoodleChangeFeedsApprovedFiscalExecutionWithoutBankEffects(): void
    {
        [$db,$web,$current,$previous,$academic]=$this->fixture();
        $completed=$academic->complete('operator',['ADMIN'],'academic-change','Motiu complet');
        $config=require dirname(__DIR__,2).'/config/sif.php';
        $config['usoc']['course_change_execution_enabled']=true; $config['usoc']['course_change_write_roles']=['ADMIN'];
        $config['usoc']['aeat_exemption_reason']='E1'; $config['rectification']=['enabled'=>true,'write_roles'=>['ADMIN']];
        $config['fiscal_correction']['policy_version']='UC074-TEST-2026-10';
        $fiscal=\Prisma\Sif\Service\UsocCourseChangeServiceFactory::create($db,$config,true);
        $proposal=$fiscal->fiscalProposal($db,'academic-change','operator');
        $approver=new \Prisma\Sif\Service\FiscalCorrectionApprovalService(
            new \Prisma\Sif\Repository\ManualPaymentInvoiceRepository(),new \Prisma\Sif\Repository\SifAuditEventRepository(new UuidGenerator()),
            new \Prisma\Sif\Service\FiscalCorrectionDecisionGuard(),new \Prisma\Sif\Service\FiscalRectificationTypeCompatibility(),
            new \Prisma\Sif\Service\FiscalCorrectionSourceGuard(),new \Prisma\Sif\Service\FiscalCorrectionSourceFingerprint(),
            new \Prisma\Sif\Service\RectificationDecisionFingerprint(),'test');
        $input=['effective_at'=>'2026-10-26 12:00:00','fiscal_approvals'=>[]];
        foreach (['student','entity'] as $role) {
            $payer=$proposal['payers'][$role];
            $actor=(new \Prisma\Sif\Service\InternalFiscalCorrectionScopeResolver(['ADMIN']))->resolve([
                'actor_id'=>'operator','roles'=>['ADMIN'],'request_id'=>'UC074.academic.'.$role]);
            $approval=$approver->approve($db,$actor,$payer['invoice_uuid'],$payer['correction'],[
                'decision'=>'RECTIFICATION','source_uc'=>'UC-74','reason_code'=>'CANVI_CURS',
                'policy_version'=>'UC074-TEST-2026-10','invoice_type'=>'R4','rectification_mode'=>'DIFERENCIES'],
                ['legal_basis'=>'Synthetic independently selected test-only fiscal basis',
                 'business_facts'=>'Academic and Moodle operation verified in isolated fixture for each payer']);
            $input['fiscal_approvals'][$role]=$approval['decision_event_uuid'];
        }
        $result=$fiscal->execute($db,88,188,'academic-change','operator',['ADMIN'],$completed['destination_id_insc'],$input);
        Assert::same('COMPLETED',$result['state']);
        Assert::same('10.00',$result['student']['economic']['compensate_amount']);
        Assert::same('25.00',$result['entity']['economic']['compensate_amount']);
        Assert::same(6,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(2,(int)$web->query('SELECT COUNT(*) FROM inscripcions')->fetchColumn());
        Assert::same(0,(int)$db->query("SELECT COUNT(*) FROM payment_transaction WHERE TIPUS_MOVIMENT='REFUND'")->fetchColumn());
    }

    public function testDisabledOrWrongAcademicRoleRejected(): void
    {
        $enabled=getenv('SIF_USOC_COURSE_CHANGE_ACADEMIC_ENABLED'); $roles=getenv('SIF_USOC_COURSE_CHANGE_ACADEMIC_ROLES');
        try {
            putenv('SIF_USOC_COURSE_CHANGE_ACADEMIC_ENABLED=0');
            Assert::throws(\RuntimeException::class,fn()=>\UsocCourseChangeAcademicRuntime::assertAllowed(['ADMIN']),503);
            putenv('SIF_USOC_COURSE_CHANGE_ACADEMIC_ENABLED=1'); putenv('SIF_USOC_COURSE_CHANGE_ACADEMIC_ROLES=SECRETARIA');
            Assert::throws(\RuntimeException::class,fn()=>\UsocCourseChangeAcademicRuntime::assertAllowed(['ADMIN']),403);
            \UsocCourseChangeAcademicRuntime::assertAllowed(['SECRETARIA']);
        } finally {
            putenv($enabled===false?'SIF_USOC_COURSE_CHANGE_ACADEMIC_ENABLED':'SIF_USOC_COURSE_CHANGE_ACADEMIC_ENABLED='.$enabled);
            putenv($roles===false?'SIF_USOC_COURSE_CHANGE_ACADEMIC_ROLES':'SIF_USOC_COURSE_CHANGE_ACADEMIC_ROLES='.$roles);
        }
    }

    public function testRevokedReservedQuoteStopsBeforeMoodle(): void
    {
        [$db,$web,$current,$previous,$service,$bridge]=$this->fixture(); $bridge->failBind=true;
        Assert::throws(\RuntimeException::class,fn()=>$service->complete('operator',['ADMIN'],'academic-change','Motiu'),409);
        $web->exec("INSERT INTO usoc_enrollment_quote_revocation(QUOTE_ID,REVOCATION_REF,REVOKED_BY,REVOKED_AT) SELECT ID,'synthetic-revoke','operator',NOW() FROM usoc_enrollment_contract_quote");
        $bridge->failBind=false;
        Assert::throws(\RuntimeException::class,fn()=>$service->complete('operator',['ADMIN'],'academic-change','Motiu'),409);
        Assert::same('1',$web->query('SELECT `INSC CURS` FROM inscripcions WHERE ID=88')->fetchColumn());
        Assert::same(3,(int)$current->query('SELECT COUNT(*) FROM mdl_user_enrolments')->fetchColumn());
    }

    public function testNonTransactionalLegacyTableRejectedBeforeAnyEffects(): void
    {
        [$db,$web,$current,$previous,$service]=$this->fixture(); $web->exec('ALTER TABLE inscripcions ENGINE=MyISAM');
        Assert::throws(\RuntimeException::class,fn()=>$service->complete('operator',['ADMIN'],'academic-change','Motiu'),503);
        Assert::same(1,(int)$web->query('SELECT COUNT(*) FROM inscripcions')->fetchColumn());
        Assert::same(3,(int)$current->query('SELECT COUNT(*) FROM mdl_user_enrolments')->fetchColumn());
    }

    public function testMoodleAmbiguousUserRejectedAndNoCompletionMarkerWritten(): void
    {
        [$db,$web,$current,$previous,$service]=$this->fixture(); $previous->exec("INSERT INTO mdl_user VALUES(71,'700')");
        Assert::throws(\RuntimeException::class,fn()=>$service->complete('operator',['ADMIN'],'academic-change','Motiu'),409);
        Assert::same('1',$web->query('SELECT `INSC CURS` FROM inscripcions WHERE ID=88')->fetchColumn());
        Assert::same(3,(int)$current->query('SELECT COUNT(*) FROM mdl_user_enrolments')->fetchColumn());
    }

    public function testConcurrentSourceLockPreventsAnotherAcademicWriter(): void
    {
        [$db,$web,$current,$previous,$service]=$this->fixture();
        $other=$this->database('web');
        Assert::same(1,(int)$other->query("SELECT GET_LOCK('uc013-academic-source:88',0)")->fetchColumn());
        try {
            Assert::throws(\RuntimeException::class,fn()=>$service->complete('operator',['ADMIN'],'academic-change','Motiu'),409);
            Assert::same(1,(int)$web->query('SELECT COUNT(*) FROM inscripcions')->fetchColumn());
            Assert::same(3,(int)$current->query('SELECT COUNT(*) FROM mdl_user_enrolments')->fetchColumn());
        } finally { $other->query("SELECT RELEASE_LOCK('uc013-academic-source:88')"); }
    }

    public function testSifDenialPrecedesAnyWebOrMoodleMutation(): void
    {
        [$db,$web,$current,$previous,$service,$bridge]=$this->fixture(); $bridge->denyAuthorization=true;
        Assert::throws(\RuntimeException::class,fn()=>$service->complete('operator',['ADMIN'],'academic-change','Motiu'),403);
        Assert::same(1,(int)$web->query('SELECT COUNT(*) FROM inscripcions')->fetchColumn());
        Assert::same(500,(int)$web->query('SELECT LAST_IDPAG FROM idpag_sequence WHERE ID=1')->fetchColumn());
        Assert::same(3,(int)$current->query('SELECT COUNT(*) FROM mdl_user_enrolments')->fetchColumn());
    }

    public function testRetryCannotReplaceFrozenAcademicReason(): void
    {
        [$db,$web,$current,$previous,$service,$bridge]=$this->fixture(); $bridge->failBind=true;
        Assert::throws(\RuntimeException::class,fn()=>$service->complete('operator',['ADMIN'],'academic-change','Original reason'),409);
        $bridge->failBind=false;
        Assert::throws(\RuntimeException::class,fn()=>$service->complete('operator',['ADMIN'],'academic-change','Different reason'),409);
        Assert::same('1',$web->query('SELECT `INSC CURS` FROM inscripcions WHERE ID=88')->fetchColumn());
        Assert::same(3,(int)$current->query('SELECT COUNT(*) FROM mdl_user_enrolments')->fetchColumn());
        Assert::same(true,$service->complete('operator',['ADMIN'],'academic-change','Original reason')['academic_completed']);
    }

    public function testCanonicalAcademicCancellationClosesBothMoodleCampusesAndReplaysWithoutFiscalEffects(): void
    {
        [$db,$web,$current,$previous,$sif,$service]=$this->cancellationFixture();
        $before=(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn();
        $service->preflight(88,188);
        $sif->completed=false;
        Assert::throws(\RuntimeException::class,fn()=> $service->complete('operator',['ADMIN'],'cancel-academic','Motiu'),409);
        Assert::same('1',$web->query('SELECT `INSC CURS` FROM inscripcions WHERE ID=88')->fetchColumn());
        $sif->completed=true;
        Assert::throws(\RuntimeException::class,fn()=> $service->complete('other',['ADMIN'],'cancel-academic','Motiu'),409);
        $first=$service->complete('operator',['ADMIN'],'cancel-academic','Motiu');
        Assert::same(true,$first['academic_completed']);Assert::same('X',$web->query('SELECT `INSC CURS` FROM inscripcions WHERE ID=88')->fetchColumn());
        Assert::same(true,$service->complete('operator',['ADMIN'],'cancel-academic','Motiu')['idempotency_reused']);
        Assert::throws(\RuntimeException::class,fn()=> $service->complete('operator',['ADMIN'],'cancel-academic','Different reason'),409);
        Assert::same($before,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same('10.00',$web->query('SELECT PAGAMENT FROM inscripcions WHERE ID=88')->fetchColumn());
        foreach ([$current,$previous] as $moodle) Assert::same(1,(int)$moodle->query('SELECT COUNT(*) FROM mdl_user_enrolments')->fetchColumn());
    }

    public function testCancellationRecoveryRejectsChangedAcademicTargetAfterMoodleEffects(): void
    {
        foreach (['CURS'=>'OTHER','usuari'=>'999','Grup'=>'B','PERENNE'=>'0','DNI'=>'99999999R'] as $field=>$value) {
            [$db,$web,$current,$previous,$sif,$service]=$this->cancellationFixture();
            $web->exec("CREATE TRIGGER fail_cancel_close BEFORE UPDATE ON inscripcions FOR EACH ROW BEGIN IF NEW.`INSC CURS`='X' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic closure outage'; END IF; END");
            try {Assert::throws(\PDOException::class,fn()=> $service->complete('operator',['ADMIN'],'cancel-academic','Motiu'));}
            finally {$web->exec('DROP TRIGGER fail_cancel_close');}
            Assert::same('1',$web->query('SELECT `INSC CURS` FROM inscripcions WHERE ID=88')->fetchColumn());
            foreach ([$current,$previous] as $moodle) Assert::same(1,(int)$moodle->query('SELECT COUNT(*) FROM mdl_user_enrolments')->fetchColumn());
            $stmt=$web->prepare('UPDATE inscripcions SET `'.$field.'`=? WHERE ID=88');$stmt->execute([$value]);
            $error=Assert::throws(\RuntimeException::class,fn()=> $service->complete('operator',['ADMIN'],'cancel-academic','Motiu'),409);
            Assert::stringContainsString('frozen request',$error->getMessage());
            Assert::same(false,str_contains($web->query('SELECT OBSERVACIONS FROM inscripcions WHERE ID=88')->fetchColumn(),'SIF_USOC_CANCELLATION_COMPLETE:'));
        }
    }
    public function testCancellationRecoveryReusesFrozenTargetAfterWebOutage(): void
    {
        [$db,$web,$current,$previous,$sif,$service]=$this->cancellationFixture();
        $web->exec("CREATE TRIGGER fail_cancel_close BEFORE UPDATE ON inscripcions FOR EACH ROW BEGIN IF NEW.`INSC CURS`='X' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic closure outage'; END IF; END");
        try {Assert::throws(\PDOException::class,fn()=> $service->complete('operator',['ADMIN'],'cancel-academic','Motiu'));}
        finally {$web->exec('DROP TRIGGER fail_cancel_close');}
        $before=(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn();
        Assert::same(true,$service->complete('operator',['ADMIN'],'cancel-academic','Motiu')['academic_completed']);
        Assert::same('X',$web->query('SELECT `INSC CURS` FROM inscripcions WHERE ID=88')->fetchColumn());
        Assert::same($before,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same('10.00',$web->query('SELECT PAGAMENT FROM inscripcions WHERE ID=88')->fetchColumn());
    }
    public function testCancellationProtectsSharedMoodleRightsBeforeEitherWithdrawal(): void
    {
        [$db,$web,$current,$previous,$sif,$service]=$this->cancellationFixture();
        $web->exec("INSERT INTO inscripcions(ID,IDPAG,`ANY`,MES,CURS,DATA_INSC,NOM,COGNOMS,CORREU,DNI,Poblacio,TELEFON,A_PAGAR,PAGAMENT,`INSC CURS`,PERENNE,usuari,Grup)
            SELECT 89,189,`ANY`,MES,CURS,DATA_INSC,NOM,COGNOMS,CORREU,DNI,Poblacio,TELEFON,A_PAGAR,PAGAMENT,'1','0',usuari,Grup FROM inscripcions WHERE ID=88");
        foreach (["PERENNE='0'", "MES='11',PERENNE='1'"] as $change) {
            $web->exec('UPDATE inscripcions SET '.$change.' WHERE ID=89');
            Assert::throws(\RuntimeException::class,fn()=> $service->preflight(88,188),409);
            Assert::throws(\RuntimeException::class,fn()=> $service->complete('operator',['ADMIN'],'cancel-academic','Motiu'),409);
            Assert::same('Original note',$web->query('SELECT OBSERVACIONS FROM inscripcions WHERE ID=88')->fetchColumn());
            foreach ([$current,$previous] as $campus) Assert::same(3,(int)$campus->query('SELECT COUNT(*) FROM mdl_user_enrolments')->fetchColumn());
        }
        $web->exec("UPDATE inscripcions SET PERENNE='0' WHERE ID=89");
        Assert::same(true,$service->complete('operator',['ADMIN'],'cancel-academic','Motiu')['academic_completed']);
        Assert::same('1',$web->query('SELECT `INSC CURS` FROM inscripcions WHERE ID=89')->fetchColumn());
    }

    public function testCancellationStatusDistinguishesDecisionClaimAndAcademicReceipt(): void
    {
        [$db,$web,$current,$previous,$sif,$service]=$this->cancellationFixture();
        $execution=$sif->cancellationExecutionStatus('operator',[],'cancel-academic')['execution'];
        $read=fn(?string $reason=null)=>$service->status('operator','cancel-academic',$execution,$reason);
        Assert::same(['state'=>'READY'],$read());
        Assert::throws(\RuntimeException::class,fn()=> $service->status('other','cancel-academic',$execution),409);
        $web->exec("CREATE TRIGGER fail_cancel_close BEFORE UPDATE ON inscripcions FOR EACH ROW BEGIN IF NEW.`INSC CURS`='X' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic outage'; END IF; END");
        $saved=[];
        $claim=static function($id,$idpag)use(&$saved){$saved=[$id,$idpag];};
        try {Assert::throws(\PDOException::class,fn()=> $service->complete('operator',['ADMIN'],'cancel-academic','Petició',$claim));}
        finally {$web->exec('DROP TRIGGER fail_cancel_close');}
        Assert::same([88,188],$saved);
        Assert::same(['state'=>'PENDING'],$read('wrong'));
        Assert::same(['state'=>'PENDING','reason'=>'Petició'],$read('Petició'));
        $service->complete('operator',['ADMIN'],'cancel-academic','Petició');
        Assert::same(['state'=>'COMPLETE'],$read());
        $web->exec("UPDATE inscripcions SET QUI_BAIXA='other' WHERE ID=88");
        Assert::same(['state'=>'REVIEW'],$read());
    }

    public function testCancellationRejectsLossyReasonBeforeCampusOrClaim(): void
    {
        [$db,$web,$current,$previous,$sif,$service]=$this->cancellationFixture();
        $web->exec('ALTER TABLE inscripcions MODIFY MOTIU_BAIXA VARCHAR(32) CHARACTER SET latin1');
        foreach (['Petició 📚',str_repeat('a',33)] as $reason) {
            Assert::throws(\RuntimeException::class,fn()=> $service->complete('operator',['ADMIN'],'cancel-academic',$reason),422);
            Assert::same('Original note',$web->query('SELECT OBSERVACIONS FROM inscripcions WHERE ID=88')->fetchColumn());
            foreach ([$current,$previous] as $campus) Assert::same(3,(int)$campus->query('SELECT COUNT(*) FROM mdl_user_enrolments')->fetchColumn());
        }
    }

    public function testCancellationNoticePlanIsFrozenBeforeCampusAndRecoveredOutsideSession():void
    {
        [, $web,$current,$previous,$sif,$service]=$this->cancellationFixture();
        $app=dirname(__DIR__,3).'/intranet/app';
        require_once $app.'/UsocCancellationNotices.php';
        require_once $app.'/Usuari.php';
        $user=new \Usuari();
        $user->setNom('Secretaria'); $user->setCognoms('Prova');
        $web->exec("ALTER TABLE curs ADD ID_CURS VARCHAR(50), ADD ID_AULA INT, ADD DATAI DATE, ADD DATAF DATE");
        $web->exec("UPDATE curs SET ID_CURS='2026SOURCE10',ID_AULA=1,DATAI=CURRENT_DATE,DATAF=CURRENT_DATE WHERE CURS='SOURCE'");
        $web->exec("UPDATE inscripcions SET Grup='1' WHERE ID=88");
        $web->exec('CREATE TABLE aula(ID_AULA INT,AULA VARCHAR(20),ID_CUHO INT)');
        $web->exec("INSERT INTO aula VALUES(1,'1',2)");
        $web->exec('CREATE TABLE rel_cuho(id_cuho INT,id_hono INT)');
        $web->exec("INSERT INTO rel_cuho VALUES(2,3)");
        $web->exec('CREATE TABLE honoraris(ID INT,DNI_TUTOR VARCHAR(10),PERFIL VARCHAR(10))');
        $web->exec("INSERT INTO honoraris VALUES(3,'TEST','tutor')");
        $web->exec('CREATE TABLE personal(DNI VARCHAR(10),MAIL_PRISMA VARCHAR(128),NOM VARCHAR(40))');
        $web->exec("INSERT INTO personal VALUES('TEST','tutor@example.org','Tutor')");
        $request='cancel-'.bin2hex(random_bytes(12));
        $oldRoot=$_SERVER['DOCUMENT_ROOT']??null;
        $_SERVER['DOCUMENT_ROOT']=dirname($app).'/public';
        $file=dirname($app).'/private/uc013-test/'.hash('sha256',"operator\0plan/".$request);
        try {
            Assert::same('test',getenv('SIF_ENV'));
            $prepare=static fn($db,$row)=>\UsocCancellationNotices::freeze($db,$row,$user,'operator',$request,'Motiu',false);
            $result=$service->complete('operator',['ADMIN'],$request,'Motiu',null,$prepare);
            Assert::same(true,$result['academic_completed']);
            $plan=\UsocCancellationNotices::read('operator',$request);
            Assert::same(['RESGUARD','INSCRIPCIONS','ALUMNE','TUTOR','RESGUARD_TUTOR'],array_keys($plan['targets']));
            Assert::same('Motiu',$plan['reason']);
            Assert::same(null,\UsocCancellationNotices::read('another',$request));
            Assert::same(['blocked'],array_values(array_unique(\UsocCancellationNotices::deliver('operator',$request,88,188))));
        } finally {
            if (is_file($file)) unlink($file);
            if ($oldRoot===null) unset($_SERVER['DOCUMENT_ROOT']); else $_SERVER['DOCUMENT_ROOT']=$oldRoot;
        }
    }

    private function cancellationFixture(): array
    {
        [$db,$web,$current,$previous]=$this->fixture();
        require_once dirname(__DIR__,3).'/intranet/UsocCancellationAcademicService.php';
        foreach (['QUI_BAIXA','MOTIU_BAIXA'] as $field) {
            if (!$web->query("SHOW COLUMNS FROM inscripcions LIKE '".$field."'")->fetch()) $web->exec('ALTER TABLE inscripcions ADD '.$field.' TEXT NULL');
        }
        $sif=new class {public bool $completed=true; public function cancellationExecutionStatus($actor,$roles,$id):array{return ['ok'=>true,'execution'=>['STATE'=>$this->completed?'COMPLETED':'REQUESTED','OPERATION'=>'CANCELLATION','ID_INSC'=>88,'IDPAG'=>188,'REQUEST_ID'=>$id,'ACTOR_ID'=>'operator']];}};
        $service=new \UsocCancellationAcademicService($web,new \UsocMoodleCourseWithdrawal($current,$previous),$sif);
        return [$db,$web,$current,$previous,$sif,$service];
    }

    private function addDocumentClassification(\PDO $web,?string $type,?string $issuer,string $document='12345678Z'): void
    {
        $web->exec('ALTER TABLE inscripcions MODIFY DNI VARCHAR(30) NOT NULL,
            ADD TIPUS_DOCUMENT VARCHAR(24) NULL, ADD PAIS_EMISSOR_DOCUMENT CHAR(2) NULL');
        $stmt=$web->prepare('UPDATE inscripcions SET DNI=?,TIPUS_DOCUMENT=?,PAIS_EMISSOR_DOCUMENT=? WHERE ID=88');
        $stmt->execute([$document,$type,$issuer]);
    }

    private function fixture(): array
    {
        $db=TestDatabase::fresh(); $web=$this->database('web'); $allocator=$this->database('web');
        $current=$this->database('moodle'); $previous=$this->database('previous');
        foreach ([$web,$current,$previous] as $fixture) {
            foreach ($fixture->query('SHOW TRIGGERS')->fetchAll() as $row) $fixture->exec('DROP TRIGGER `'.$row['Trigger'].'`');
            $fixture->exec('SET FOREIGN_KEY_CHECKS=0');
            foreach ($fixture->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN) as $table) {
                if (!preg_match('/^[a-z0-9_]+$/D',$table)) throw new \RuntimeException('Unexpected fixture table');
                $fixture->exec('DROP TABLE '.$table);
            }
            $fixture->exec('SET FOREIGN_KEY_CHECKS=1');
        }
        // Physical legacy WEB column names; copied DDL only into this test DB.
        $bootstrap=file_get_contents(dirname(__DIR__,3).'/web/database/bootstrap/web_dev_2026-10-10.sql');
        if (!preg_match('/CREATE TABLE `inscripcions` \(.*?\) ENGINE=MyISAM[^;]*;/s',$bootstrap,$match)) throw new \RuntimeException('Legacy DDL unavailable');
        $web->exec(str_replace('ENGINE=MyISAM','ENGINE=InnoDB',$match[0]));
        $web->exec('ALTER TABLE inscripcions ADD PRIMARY KEY(ID), MODIFY ID INT NOT NULL AUTO_INCREMENT, ADD USOC_PAYMENT_MODEL VARCHAR(30)');
        $web->exec(file_get_contents(dirname(__DIR__,3).'/web/database/migrations/2026_10_16_usoc_enrollment_contract_quote.sql'));
        $web->exec("INSERT INTO inscripcions(ID,IDPAG,`ANY`,MES,CURS,DATA_INSC,NOM,COGNOMS,CORREU,DNI,Poblacio,TELEFON,A_PAGAR,PAGAMENT,`INSC CURS`,PERENNE,usuari,TIPUS_DESC,VALID_DESC,USOC_PAYMENT_MODEL,ENTITAT,OBSERVACIONS)
            VALUES(88,188,2026,'10','SOURCE',NOW(),'Alumna','Prova','alumna@example.test','12345678Z','Barcelona',600000000,10,10,'1','1',700,4,1,'ENTITY_FINANCING','USOC','Original note')");
        $web->exec('CREATE TABLE idpag_sequence(ID INT PRIMARY KEY,LAST_IDPAG BIGINT) ENGINE=InnoDB'); $web->exec('INSERT INTO idpag_sequence VALUES(1,500)');
        $web->exec('CREATE TABLE curs(`ANY` INT,MES VARCHAR(16),CURS VARCHAR(64),NOM_CURS VARCHAR(100),HORES INT,ID_PREU INT) ENGINE=InnoDB');
        $web->exec("INSERT INTO curs VALUES(2026,'10','SOURCE','Source course',20,1),(2027,'01','DEST','Destination course',20,2)");
        $web->exec('CREATE TABLE preu(ID INT,IMPORT DECIMAL(12,2),DATAI DATETIME,DATAF DATETIME) ENGINE=InnoDB');
        $web->exec("INSERT INTO preu VALUES(2,120,'2020-01-01',NULL)");
        $web->exec('CREATE TABLE descomptes(ID INT,ID_PREU INT,PREU DECIMAL(12,2),TIPUS INT,USOC_PAYMENT_MODEL VARCHAR(30),USOC_COURSE_YEAR INT,MES VARCHAR(16),CURS VARCHAR(64),USOC_CONTRACT_REF VARCHAR(100),USOC_APPROVAL_REF VARCHAR(100),USOC_APPROVED_BY VARCHAR(100),DATAI DATETIME,DATAF DATETIME) ENGINE=InnoDB');
        $web->exec("INSERT INTO descomptes VALUES(7,2,90,0,'ENTITY_FINANCING',2027,'01','DEST','contract','approved','approver','2020-01-01',NULL)");
        foreach ([$current,$previous] as $campus) {
            $campus->exec('CREATE TABLE mdl_course(id INT PRIMARY KEY,shortname VARCHAR(80)) ENGINE=InnoDB');
            $campus->exec("INSERT INTO mdl_course VALUES(1,'2026SOURCE10A'),(2,'SOURCE'),(3,'OTHER')");
            $campus->exec('CREATE TABLE mdl_user(id INT PRIMARY KEY,username VARCHAR(80)) ENGINE=InnoDB'); $campus->exec("INSERT INTO mdl_user VALUES(70,'700')");
            $campus->exec('CREATE TABLE mdl_enrol(id INT PRIMARY KEY,enrol VARCHAR(30),courseid INT) ENGINE=InnoDB'); $campus->exec("INSERT INTO mdl_enrol VALUES(1,'manual',1),(2,'manual',2),(3,'manual',3)");
            $campus->exec('CREATE TABLE mdl_user_enrolments(id INT PRIMARY KEY,enrolid INT,userid INT) ENGINE=InnoDB'); $campus->exec('INSERT INTO mdl_user_enrolments VALUES(1,1,70),(2,2,70),(3,3,70)');
            $campus->exec('CREATE TABLE mdl_context(id INT PRIMARY KEY,contextlevel INT,instanceid INT) ENGINE=InnoDB'); $campus->exec('INSERT INTO mdl_context VALUES(1,50,1),(2,50,2),(3,50,3)');
            $campus->exec('CREATE TABLE mdl_role_assignments(id INT PRIMARY KEY,userid INT,contextid INT) ENGINE=InnoDB'); $campus->exec('INSERT INTO mdl_role_assignments VALUES(1,70,1),(2,70,2),(3,70,3)');
        }
        $cases=new UsocFinancingCaseRepository(new UuidGenerator()); $uuids=[];
        foreach (['student'=>'10.00','entity'=>'70.00'] as $role=>$amount) {
            $payload=Fixtures::invoicePayload(['idempotency_key'=>'ACADEMIC|SOURCE|'.$role]);
            foreach (['import_base','taxable_base','total'] as $field) $payload['totals'][$field]=$amount;
            foreach (['unit_price','base','import_base','taxable_base','total'] as $field) $payload['lines'][0][$field]=$amount;
            $payload['lines'][0]['source_id']=88;
            $payload['relations']=[['source_type'=>'INSCRIPCIO','source_id'=>88,'idpag'=>188,'relation_type'=>$role==='student'?'ORIGIN':'USOC_ENTITY','visible_alumne'=>$role==='student'?1:0]];
            $invoice=IssueInvoiceTest::serviceFor($db)->issueInvoice($payload); $uuids[$role]=$invoice['uuid_factura'];
            RegisterPaymentTest::paymentServiceFor($db)->registerPayment(['idempotency_key'=>'ACADEMIC|PAY|'.$role,'movement_type'=>'CHARGE','method'=>'TRANSFERENCIA','source_channel'=>'INTRANET','amount'=>$role==='student'?'10.00':'25.00','movement_date'=>'2026-10-26 09:00:00','allocations'=>[['allocation_type'=>'PAYMENT','uuid_factura'=>$invoice['uuid_factura'],'amount'=>$role==='student'?'10.00':'25.00']]]);
        }
        $cases->recordStudentInvoice($db,88,188,$uuids['student'],'10.00','70.00','source');
        $cases->recordEntityInvoice($db,88,188,$uuids['student'],$uuids['entity'],'10.00','70.00','source');
        $repo=new UsocLifecycleExecutionRepository(new UuidGenerator());
        $preview=new UsocCourseChangePreviewService(new UsocLifecyclePlanService($cases,new UsocLifecycleGuardService($cases)),new UsocCourseChangeTargetResolver(),new UsocCourseChangeFundPlanService());
        $commands=new UsocCourseChangeCommandService($db,new UsocCourseChangePricingReader(),$cases,$repo,$preview,new UsocCourseChangeExecutionPreparationService($preview,$repo));
        $selector=['year'=>'2027','month'=>'01','course'=>'DEST','change_number'=>0];
        $price=$commands->preview($web,null,88,188,$selector);
        $commands->prepare($web,null,88,188,'academic-change','operator',['ADMIN'],$selector,$price['pricing_fingerprint']);
        $bridge=new UsocAcademicSifFixtureBridge($db,$web,$commands,$repo);
        return [$db,$web,$current,$previous,new \UsocCourseChangeAcademicService($web,$allocator,new \UsocMoodleCourseWithdrawal($current,$previous),$bridge),$bridge];
    }

    private function database(string $suffix): \PDO
    {
        if (getenv('SIF_ENV')!=='test') throw new \RuntimeException('Test environment required');
        $config=require dirname(__DIR__,2).'/config/sif.php'; TestDatabase::assertSafeTestConfig($config);
        $dsn=(string)$config['db']['dsn'];
        $dsn=preg_replace('/dbname=[^;]+/','dbname=sif_test_uc013_academic_'.$suffix,$dsn);
        $db=new \PDO($dsn,$config['db']['user'],$config['db']['password'],[\PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION,\PDO::ATTR_DEFAULT_FETCH_MODE=>\PDO::FETCH_ASSOC]);
        if ($db->query('SELECT DATABASE()')->fetchColumn()!=='sif_test_uc013_academic_'.$suffix) throw new \RuntimeException('Dedicated academic fixture required');
        return $db;
    }
}

final class UsocAcademicSifFixtureBridge
{
    public bool $failBind=false; public bool $failHandoff=false; public bool $denyAuthorization=false;
    public function __construct(private \PDO $db,private \PDO $web,private UsocCourseChangeCommandService $commands,private UsocLifecycleExecutionRepository $repo) {}
    public function authorizeCourseChangeAcademic(string $actor,array $roles,string $id): array { return $this->denyAuthorization ? ['ok'=>false,'_http_status'=>403,'error'=>'Academic scope denied'] : ['ok'=>true,'academic_authorized'=>true,'request_id'=>$id]; }
    public function courseChangeExecutionStatus(string $actor,array $roles,string $id): array { return $this->commands->status($actor,$id); }
    public function courseChangePreview(string $actor,array $roles,int $id,int $idpag,array $target): array { return $this->commands->preview($this->web,null,$id,$idpag,$target); }
    public function bindCourseChangeDestination(string $actor,array $roles,string $id,int $dest,int $destIdpag,string $marker): array {
        if ($this->failBind) throw new \RuntimeException('Synthetic bind timeout',409);
        return ['ok'=>true,'binding'=>(new UsocCourseChangeDestinationBindingService($this->repo))->bind($this->db,$id,88,188,$dest,$destIdpag,$marker,'10.00')];
    }
    public function confirmCourseChangeLegacyHandoff(string $actor,array $roles,string $id): array {
        if ($this->failHandoff) throw new \RuntimeException('Synthetic handoff timeout',409);
        return ['ok'=>true,'handoff'=>(new UsocCourseChangeLegacyHandoffService($this->repo))->confirm($this->db,$this->web,$id,$actor)];
    }
}
