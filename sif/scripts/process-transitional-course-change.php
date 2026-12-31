<?php
declare(strict_types=1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Service\EnrollmentCancellationRouteAuthority;
use Prisma\Sif\Service\EnrollmentFundTransferPayloadBuilder;
use Prisma\Sif\Service\EnrollmentFundTransferService;
use Prisma\Sif\Service\ManualLinkedRuntime;
use Prisma\Sif\Service\TransitionalCourseChangeApprovedRuntime;
use Prisma\Sif\Service\TransitionalCourseChangeNativeAdapters;
use Prisma\Sif\Service\TransitionalCourseChangeFunds;
use Prisma\Sif\Service\TransitionalCourseChangeOwner;
use Prisma\Sif\Service\TransitionalCourseChangeDriver;
use Prisma\Sif\Service\TransitionalCourseChangeProjectionLease;
use Prisma\Sif\Service\TransitionalCourseChangeWebWriter;
use Prisma\Sif\Service\TransitionalEnrollmentFundSnapshot;
use Prisma\Sif\Service\TransitionalEnrollmentFundTransferGuard;

if(PHP_SAPI!=='cli'){http_response_code(404);exit(2);}
require dirname(__DIR__).'/src/autoload.php';
/** One invocation of the existing approved owner. The bounded worker below
 * uses exactly the same private lease, ACL, fiscal checkpoints and NEW CAS. */
function uc071ProcessApproved(string $mode,string $key,array $cfg,bool $nativeOnly=false):array
{
    $open=static fn():array=>['sif'=>ConnectionFactory::make($cfg),'web'=>in_array($mode,['--new','--resume-academic','--recover-projection'],true)
        ?TransitionalCourseChangeWebWriter::open($cfg):ConnectionFactory::makeLegacy($cfg)];
    $acl=new EnrollmentCancellationRouteAuthority(ConnectionFactory::makeLegacyIntranet($cfg));
    return TransitionalCourseChangeApprovedRuntime::withPacket(dirname(__DIR__).($mode==='--prepare'?'/private/uc071-preparation':'/private/uc071-approved'),$key,$acl,$cfg,
        static function(TransitionalCourseChangeApprovedRuntime $runtime)use($mode,$key,$cfg,$open,$nativeOnly):array {
            $a=$runtime->approval();
            if($nativeOnly&&!array_key_exists('fiscal_issue_plan',$a))return ['status'=>'SKIPPED'];
            if($mode!=='--prepare'&&($a['schema']??null)==='UC071_UNPAID_FISCAL_FINAL_V1')
                throw new DomainException('Zero-funds operation belongs to the existing dedicated owner');
            $pair=$open();
            if($mode==='--prepare'){
                return \Prisma\Sif\Service\TransitionalCourseChangeNativePreparation::advance($pair['sif'],$pair['web'],$runtime);
            }
            $writer=new EnrollmentFundTransferService(new TransactionRunner($pair['sif']),
                new EnrollmentFundMovementRepository(new UuidGenerator()),new EnrollmentFundTransferPayloadBuilder());
            $owner=new TransitionalCourseChangeOwner(new TransitionalCourseChangeFunds(
                new TransitionalEnrollmentFundTransferGuard($writer,new TransitionalEnrollmentFundSnapshot())));
            $audit=['actor_id'=>$a['actor'],'actor_role'=>$a['actor_role'],'actor_type'=>'HUMAN','source_channel'=>'INTRANET',
                'source_environment'=>'DEVELOPMENT','request_id'=>'UC071|TRANSITIONAL|'.hash('sha256',$key)];
            $read=$runtime->originalReader();$providers=$runtime->providers();$channel=$runtime->channelReader();
            if(in_array($mode,['--new','--resume-academic','--recover-projection'],true)){
                $lease=TransitionalCourseChangeProjectionLease::load($cfg);
                if($lease===null)throw new RuntimeException('Shared projection owner unavailable');
                if($mode==='--new'){
                    return (new TransitionalCourseChangeDriver($owner))->startApproved(
                        TransitionalCourseChangeWebWriter::open($cfg),$runtime,$open,$audit,$lease);
                }
            }
            if($mode==='--resume-academic'){
                // Use the deployed native adapter and its private INTRA
                // runtime. If the applications are isolated, fail closed.
                TransitionalCourseChangeNativeAdapters::load('ACADEMIC');
                $moodle=new \IntranetCourseChangeMoodle();
                $finish=static fn(array $plan,string $user,bool $replay):array=>$moodle->finishVerified($plan,$user,$replay);
                return $owner->resumeCommitted($key,$a['actor'],$a['origin'],$a['destination'],$open,$read,$providers,$audit,$channel,$finish,$lease);
            }
            if($mode==='--recover-projection')
                return $owner->recoverProjection($key,$a['actor'],$a['origin'],$a['destination'],$open,$read,$providers,$audit,$channel,$lease);
            return $owner->run($pair['sif'],$pair['web'],match($mode){'--academic'=>'ACADEMIC','--close-web'=>'CLOSE_WEB'},
                $key,$a['actor'],$a['origin'],$a['destination'],$read,$providers,$audit,$channel,null,null,$cfg);
        },$mode==='--prepare');
}

try {
    require_once dirname(__DIR__).'/config/load-runtime-secrets.php';
    if(getenv('SIF_ENV')!=='development'||!ManualLinkedRuntime::fenceEnabled()){echo "DISABLED\n";exit(0);}
    $mode=$argv[1]??null;$key=$argv[2]??null;
    $cfg=require dirname(__DIR__).'/config/sif.php';
    if($mode==='--new-pending'){
        // Bounded discovery is not authority. Select from the same existing
        // journal; only independently signed V2 plans use this private worker.
        // An exception is reported once. Never retry NEW in this invocation.
        if(!in_array($argc,[3,4],true)||!is_string($key)||!preg_match('/^[1-9][0-9]{0,2}$/D',$key)
            ||(int)$key>100||($argc===4&&!preg_match('/^(0|[1-9][0-9]{0,9})$/D',$argv[3]))
            ||(int)($argv[3]??0)>2147483647)throw new RuntimeException('Invalid page');
        $page=\Prisma\Sif\Service\TransitionalCourseChangeEvidenceContext::pending(
            ConnectionFactory::makeLegacy($cfg),(int)($argv[3]??0),(int)$key);
        $advanced=0;$review=0;$skipped=0;
        foreach($page['work'] as $work){
            try {
                $known=TransitionalCourseChangeApprovedRuntime::historicalNativePlan($work['key']);
                if($known===null){++$skipped;continue;}
                $a=$known['approval'];
                if($a['origin']!==$work['id']||$a['actor']!==$work['actor'])
                    throw new DomainException('Unexpected native plan identity');
                $r=uc071ProcessApproved('--new',$work['key'],$cfg,true);
                if(($r['status']??null)==='SKIPPED'){++$skipped;continue;}
                if(!in_array($r['status']??null,['PROJECTION_PENDING','MONETARY_ACKNOWLEDGED','ACADEMIC_PENDING',
                    'PAID_MOODLE_PENDING','PAID_MOODLE_ACKNOWLEDGED','COMMUNICATION_PENDING'],true))
                    throw new DomainException('Unexpected native NEW result');
                ++$advanced;
            }catch(Throwable){++$review;}
        }
        echo json_encode(['selected'=>count($page['work']),'advanced'=>$advanced,'review'=>$review,'skipped'=>$skipped,
            'next_after'=>$page['next_after'],'full_page'=>$page['full_page']],JSON_THROW_ON_ERROR)."\n";
        exit($review>0?2:0);
    }
    if($argc!==3||!in_array($mode,['--new','--recover-projection','--academic','--close-web','--resume-academic','--prepare'],true)||!is_string($key))
        throw new RuntimeException('Invalid invocation');
    $result=uc071ProcessApproved($mode,$key,$cfg);
    // Do not leak signed approval, lot identifiers, or student records to cron logs.
    echo json_encode(['status'=>$result['status']??'REVIEW'],JSON_THROW_ON_ERROR)."\n";
    exit(0);
}catch(Throwable){fwrite(STDERR,"UC071_APPROVED_OPERATION_REVIEW_REQUIRED\n");exit(1);}

