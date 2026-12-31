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
try {
    require_once dirname(__DIR__).'/config/load-runtime-secrets.php';
    if(getenv('SIF_ENV')!=='development'||!ManualLinkedRuntime::fenceEnabled()){echo "DISABLED\n";exit(0);}
    $mode=$argv[1]??null;$key=$argv[2]??null;
    if($argc!==3||!in_array($mode,['--new','--recover-projection','--academic','--close-web','--resume-academic','--prepare'],true)||!is_string($key))
        throw new RuntimeException('Invalid invocation');
    $cfg=require dirname(__DIR__).'/config/sif.php';
    $open=static fn():array=>['sif'=>ConnectionFactory::make($cfg),'web'=>in_array($mode,['--new','--resume-academic','--recover-projection'],true)
        ?TransitionalCourseChangeWebWriter::open($cfg):ConnectionFactory::makeLegacy($cfg)];
    $acl=new EnrollmentCancellationRouteAuthority(ConnectionFactory::makeLegacyIntranet($cfg));
    $result=TransitionalCourseChangeApprovedRuntime::withPacket(dirname(__DIR__).($mode==='--prepare'?'/private/uc071-preparation':'/private/uc071-approved'),$key,$acl,$cfg,
        static function(TransitionalCourseChangeApprovedRuntime $runtime)use($mode,$key,$cfg,$open):array {
            $a=$runtime->approval();$pair=$open();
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
    // Do not leak signed approval, lot identifiers, or student records to cron logs.
    echo json_encode(['status'=>$result['status']??'REVIEW'],JSON_THROW_ON_ERROR)."\n";
    exit(0);
}catch(Throwable){fwrite(STDERR,"UC071_APPROVED_OPERATION_REVIEW_REQUIRED\n");exit(1);}

