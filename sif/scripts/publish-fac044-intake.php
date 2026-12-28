<?php
declare(strict_types=1);

// Private preparation and technical custody only. Do not copy private keys to PAY.
// prepare < reviewed-input.json   (unsigned output, never publishes)
// prepare-native-reduction < approval-and-private-grants.json (unsigned)
// publish <request-uuid> <approved-actor|-> [previous-sha256] < signed-pair.json
// withdraw <request-uuid> <current-sha256>
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
$publicationStatus=($argv[1]??null)==='--cron'&&($fac044PublicationStatus??null) instanceof \Prisma\Sif\Service\Fac044CronStatus
    ?$fac044PublicationStatus:null;
try {
    $publicationStatus?->report('RUNNING','autoload');
    require_once dirname(__DIR__).'/src/autoload.php';
    $publicationStatus?->report('RUNNING','runtime_secrets');
    require_once dirname(__DIR__).'/config/load-runtime-secrets.php';
    if (getenv('SIF_ENV')!=='development' || getenv('SIF_PENDING_REFUNDS_DIRECT_PUBLISH_DEV')!=='1') {
        if ($publicationStatus!==null) {$publicationStatus->report('DISABLED','existing_gate');exit(0);}
        throw new RuntimeException('Disabled');
    }
    // Bulk private export. The stdout contains UNSIGNED evidence, not a cron
    // log, and must be routed to restricted custody by the source owner.
    if (($argv[1]??null)==='prepare-native-reductions' && in_array($argc,[2,3],true)) {
        $raw=stream_get_contents(STDIN,32769);
        if (!is_string($raw)||strlen($raw)>32768) throw new RuntimeException('Invalid native grant roster');
        $grants=json_decode($raw,true,5,JSON_THROW_ON_ERROR);
        if (!is_array($grants)) throw new RuntimeException('Invalid native grant roster');
        $grants=\Prisma\Sif\Service\PendingRefundIntakePreparation::nativeGrants($grants);
        $config=require dirname(__DIR__).'/config/sif.php';
        $sif=\Prisma\Sif\Database\ConnectionFactory::make($config);
        $web=\Prisma\Sif\Database\ConnectionFactory::makeLegacy($config);
        if (!$sif->beginTransaction()) throw new RuntimeException('Candidate read unavailable');
        try {
            $page=\Prisma\Sif\Service\PendingRefundIntakePreparation::nativeReductionCandidates($sif,$argv[2]??'');
        } finally {
            if (!$sif->inTransaction() || !$sif->rollBack()) throw new RuntimeException('Candidate cleanup uncertain');
        }
        $out=['drafts'=>[],'review_required'=>0,'next_after'=>$page['next_after']];
        foreach ($page['approvals'] as $approval) {
            try {
                if (!$sif->beginTransaction() || !$web->beginTransaction()) throw new RuntimeException('Preparation unavailable');
                $out['drafts'][]=\Prisma\Sif\Service\PendingRefundIntakePreparation::prepareNativeReduction($sif,$web,$approval,$grants);
            } catch (DomainException) {
                // Ineligible, ambiguous, unverified or specialist: keep in
                // the originating journal for review, never emit a fake proof.
                ++$out['review_required'];
            } finally {
                $cleanup=null;
                foreach ([$web,$sif] as $db) {
                    try {
                        if ($db->inTransaction() && (!$db->rollBack() || $db->inTransaction()))
                            throw new RuntimeException('Native preparation cleanup uncertain');
                    } catch (Throwable $e) {$cleanup??=$e;}
                }
                if ($cleanup!==null) throw $cleanup;
            }
        }
        echo json_encode($out,JSON_THROW_ON_ERROR)."\n";exit($out['review_required']>0?1:0);
    }
    if (($argv[1]??null)==='list-native-reductions' && in_array($argc,[2,3],true)) {
        $config=require dirname(__DIR__).'/config/sif.php';
        $sif=\Prisma\Sif\Database\ConnectionFactory::make($config);
        if (!$sif->beginTransaction()) throw new RuntimeException('Candidate read unavailable');
        try {
            $page=\Prisma\Sif\Service\PendingRefundIntakePreparation::nativeReductionCandidates($sif,$argv[2]??'');
        } finally {
            if (!$sif->inTransaction() || !$sif->rollBack()) throw new RuntimeException('Candidate cleanup uncertain');
        }
        echo json_encode($page,JSON_THROW_ON_ERROR)."\n";exit(0);
    }
    if (in_array($argv[1]??null,['prepare','prepare-native-reduction'],true) && $argc===2) {
        $native=$argv[1]==='prepare-native-reduction';
        // Private producer only: stdout is an unsigned package for the two
        // independent evidence sources, never an approved publication.
        $bytes=stream_get_contents(STDIN,1048577);
        if (!is_string($bytes)||strlen($bytes)>1048576) throw new RuntimeException('Invalid input');
        $input=json_decode($bytes,true,16,JSON_THROW_ON_ERROR);
        if (!is_array($input)||count($input)!==2 || ($native
            ? (!is_string($input['approval_id']??null)||!is_array($input['grants']??null))
            : (!is_array($input['decision']??null)||!is_array($input['protection']??null))))
            throw new RuntimeException('Invalid preparation input');
        $config=require dirname(__DIR__).'/config/sif.php';
        $sif=\Prisma\Sif\Database\ConnectionFactory::make($config);
        $web=\Prisma\Sif\Database\ConnectionFactory::makeLegacy($config);
        try {
            if (!$sif->beginTransaction() || !$web->beginTransaction()) throw new RuntimeException('Preparation unavailable');
            $draft=$native ? \Prisma\Sif\Service\PendingRefundIntakePreparation::prepareNativeReduction($sif,$web,
                $input['approval_id'],$input['grants']) : \Prisma\Sif\Service\PendingRefundIntakePreparation::prepare($sif,$web,
                $input['decision'],$input['protection']);
        } finally {
            // No writer or publication is called; including initial FLOW rows,
            // rollback both sessions before returning a privately reviewed draft.
            $cleanup=null;
            foreach ([$web,$sif] as $db) {
                try {
                    if ($db->inTransaction() && (!$db->rollBack() || $db->inTransaction()))
                        throw new RuntimeException('Preparation cleanup uncertain');
                } catch (Throwable $e) { $cleanup??=$e; }
            }
            if ($cleanup!==null) throw new RuntimeException('Preparation cleanup uncertain',0,$cleanup);
        }
        echo json_encode($draft,JSON_THROW_ON_ERROR)."\n";
        exit(0);
    }
    $publicationStatus?->report('RUNNING','publication_custody');
    $publisher=new \Prisma\Sif\Service\PendingRefundIntakePublisher(dirname(__DIR__).'/private/fac044-intake');
    if (($argv[1]??null)==='--cron' && $argc===2) {
        // Transport only: the commercial request and ownership pair must
        // already be signed by the independent owners. The INTRA sync then
        // uses the ordinary route/role/gates and live reservation transaction.
        $publicationStatus?->report('RUNNING','incoming_custody');
        $dir=\Prisma\Sif\Service\RefundRegistrationEvidenceSource::assertPrivateDirectory(
            dirname(__DIR__).'/private/fac044-intake/incoming');
        if ((fileperms($dir)&0077)!==0) throw new RuntimeException('Invalid intake custody');
        $files=[];$claims=0;$ignored=0;$scanned=0;
        foreach (new FilesystemIterator($dir,FilesystemIterator::SKIP_DOTS) as $entry) {
            if (++$scanned>5000) throw new RuntimeException('Source scan limit');
            if (preg_match('/^([a-f0-9-]{36})\.processing$/D',$entry->getFilename(),$m)
                &&\Prisma\Sif\Service\CourseReceiptOwnershipJournal::uuid($m[1])) {++$claims;continue;}
            if (!preg_match('/^([a-f0-9-]{36})\.json$/D',$entry->getFilename(),$m)
                ||!\Prisma\Sif\Service\CourseReceiptOwnershipJournal::uuid($m[1])) {
                if (str_ends_with($entry->getFilename(),'.json')) ++$ignored;
                continue;
            }
            $files[$m[1]]=$entry->getPathname();
            if (count($files)>100) throw new RuntimeException('Intake batch limit');
        }
        ksort($files,SORT_STRING);
        $counts=['published'=>0,'reused'=>0,'review'=>0,'prior_claims'=>$claims,'unrecognized_json'=>$ignored];
        $publicationStatus?->report('RUNNING','source_scan',$counts+['candidates'=>count($files)]);
        foreach ($files as $id=>$path) {
            $claimPath=$dir.'/'.$id.'.processing';
            $mask=umask(0077);
            try {$claim=@fopen($claimPath,'x+b');}
            finally {umask($mask);}
            if ($claim===false) {++$counts['review'];$publicationStatus?->report('RUNNING','source_review',$counts+['candidates'=>count($files)]);continue;}
            fclose($claim);
            try {
                $publicationStatus?->report('RUNNING','source_read',$counts);
                $envelope=json_decode(\Prisma\Sif\Service\RefundRegistrationEvidenceSource::readPrivateFile($path,3200000),true,8,JSON_THROW_ON_ERROR);
                if (!is_array($envelope)||count($envelope)!==3||!array_key_exists('actor',$envelope)
                    ||!array_key_exists('previous_sha256',$envelope)||!is_string($envelope['pair']??null)
                    ||($envelope['actor']!==null&&!is_string($envelope['actor']))
                    ||($envelope['previous_sha256']!==null&&!\Prisma\Sif\Service\CourseReceiptOwnershipJournal::sha($envelope['previous_sha256'])))
                    throw new DomainException('Invalid signed intake envelope');
                $publicationStatus?->report('RUNNING','source_verify_and_publish',$counts);
                $result=$publisher->publish($id,$envelope['actor'],$envelope['pair'],$envelope['previous_sha256']);
                ++$counts[$result['reused']?'reused':'published'];
                $publicationStatus?->report('RUNNING','source_custody_ack',$counts);
                if (!rename($path,$dir.'/'.$id.'.'.bin2hex(random_bytes(8)).'.done')||!unlink($claimPath))
                    throw new RuntimeException('Intake custody ACK uncertain');
            } catch (DomainException|JsonException) {++$counts['review'];}
            $publicationStatus?->report('RUNNING','source_processed',$counts+['candidates'=>count($files)]);
        }
        // Private non-mutating readiness snapshot after publication. This
        // does NOT disclose ungranted request IDs through the INTRA route.
        // Valid signature + explicit service grant is not the final live ACL,
        // reserve or commercial decision check; the consumer still does those.
        $counts['intake_gate_enabled']=getenv('SIF_PENDING_REFUNDS_DIRECT_INTAKE_DEV')==='1';
        if ($counts['intake_gate_enabled']) {
            $publicationStatus?->report('RUNNING','published_queue_readiness',$counts);
            $ids=\Prisma\Sif\Service\PendingRefundApprovedIntake::publishedIds(
                dirname(__DIR__).'/private/fac044-intake');
            $counts['recent_publications']=count($ids);
            $counts['signed_for_consumer']=0;$counts['publication_review']=0;
            foreach ($ids as $id) {
                try {
                    \Prisma\Sif\Service\PendingRefundApprovedIntake::withCurrent($id,'svc-fac044-intake',
                        static fn($intake,$checkpoint)=>true);
                    ++$counts['signed_for_consumer'];
                } catch (DomainException|JsonException|\Prisma\Sif\Exception\SifException) {
                    ++$counts['publication_review'];
                }
            }
        }
        $publicationStatus?->report($counts['review']>0||$claims||$ignored?'REVIEW_REQUIRED':($files===[]?'EMPTY':'COMPLETED'),
            'source_result',$counts+['candidates'=>count($files)]);
        echo json_encode($counts,JSON_THROW_ON_ERROR)."\n";exit($counts['review']>0||$claims||$ignored?1:0);
    }
    if (($argv[1]??null)==='publish' && in_array($argc,[4,5],true)) {
        $bytes=stream_get_contents(STDIN,3145729);
        if (!is_string($bytes)||strlen($bytes)>3145728) throw new RuntimeException('Invalid input');
        $result=$publisher->publish($argv[2],$argv[3]==='-'?null:$argv[3],$bytes,$argv[4]??null);
    } elseif (($argv[1]??null)==='withdraw' && $argc===4) {
        $result=$publisher->withdraw($argv[2],$argv[3]);
    } else throw new RuntimeException('Invalid invocation');
    echo json_encode($result,JSON_THROW_ON_ERROR)."\n";
} catch (Throwable $e) {
    $publicationStatus?->fail('SOURCE_EXECUTION_FAILED',['php_error'=>$e instanceof Error]);
    fwrite(STDERR,"FAC044_PUBLICATION_REVIEW_REQUIRED\n");
    exit(1);
}
