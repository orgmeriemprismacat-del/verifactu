<?php
declare(strict_types=1);
namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\IncidentActionRepository;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Service\IncidentLifecycleService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;
use Prisma\Sif\Tests\Support\Uc081MemoryPdo;

/** Same scenarios use TestDatabase in the main MySQL suite, an explicit factory offline. */
final class IncidentLifecycleRecoveryTest
{
    public function __construct(private ?\Closure $factory = null) {}
    private function db(): \PDO { return $this->factory === null ? TestDatabase::fresh() : ($this->factory)(); }
    private function actor(): array { return ['actor_id'=>'uc081-manager','roles'=>['SIF_ADMIN'],'request_id'=>'uc081-recovery']; }
    private function service(\PDO $db): IncidentLifecycleService
    {
        return new IncidentLifecycleService($db,new TransactionRunner($db),new IncidentRepository(),new IncidentActionRepository(),['AUDITOR_FISCAL'],['SIF_ADMIN']);
    }
    private function open(\PDO $db, string $key = 'one', string $type = 'MANUAL_REVIEW', string $message = 'Synthetic incident'): int
    {
        return (int) $this->service($db)->open($this->actor(),['type'=>$type,'message'=>$message,'reason_code'=>'TEST_OPEN','idempotency_key'=>'UC081|OPEN|'.$key])['incident_id'];
    }
    private function closePayload(string $key = 'close'): array
    {
        return ['reason_code'=>'VERIFIED','idempotency_key'=>'UC081|'.$key,'closure_criteria'=>'Destination evidence verified','resolution_notes'=>'Synthetic verification','evidence'=>['reference'=>'synthetic-only']];
    }
    private function reopen(\PDO $db, int $id, string $key = 'reopen'): array
    {
        return $this->service($db)->reopen($this->actor(),$id,['reason_code'=>'NEW_EVIDENCE','idempotency_key'=>'UC081|'.$key]);
    }
    private function view(\PDO $db, int $id): array { return $this->service($db)->view($this->actor(),$id); }
    private function assertState(\PDO $db, int $id, string $status, int $actions): void
    {
        $v=$this->view($db,$id); Assert::same($status,$v['incident']['ESTAT']); Assert::same($actions,count($v['actions']));
    }
    public function testViewVersionIsStableAndChangesWithEvidence(): void
    {
        $db=$this->db(); $id=$this->open($db); $s=$this->service($db);
        $before=$this->view($db,$id)['version'];
        Assert::same(64,strlen($before)); Assert::same($before,$this->view($db,$id)['version']);
        $s->addEvidence($this->actor(),$id,['reason_code'=>'CHECK','idempotency_key'=>'VERSION|evidence',
            'expected_version'=>$before,'evidence'=>['reference'=>'new-information']]);
        Assert::same(false,hash_equals($before,$this->view($db,$id)['version']));
        $this->assertState($db,$id,'OPEN',2);
    }
    public function testStaleVersionRejectsEveryActiveMutationWithoutJournal(): void
    {
        $db=$this->db(); $id=$this->open($db); $s=$this->service($db);
        $before=$this->view($db,$id)['version'];
        $s->addEvidence($this->actor(),$id,['reason_code'=>'CHECK','idempotency_key'=>'VERSION|winner',
            'evidence'=>['reference'=>'concurrent-investigation']]);
        foreach (['assign','addEvidence','resolve','dismiss'] as $method) {
            $payload=array_merge($this->closePayload('stale-'.$method),[
                'expected_version'=>$before,'assignee_id'=>'manager']);
            Assert::throws(SifException::class,fn()=>$s->$method($this->actor(),$id,$payload),409);
            $this->assertState($db,$id,'OPEN',2);
        }
        $payload['expected_version']=$this->view($db,$id)['version'];
        Assert::same(false,$s->dismiss($this->actor(),$id,$payload)['reused']);
        $this->assertState($db,$id,'DISMISSED',3);
    }
    public function testStaleReopenVersionCannotCrossAClosedCycle(): void
    {
        $db=$this->db(); $id=$this->open($db); $s=$this->service($db);
        $s->resolve($this->actor(),$id,$this->closePayload('first-close'));
        $before=$this->view($db,$id)['version'];
        $this->reopen($db,$id); $s->resolve($this->actor(),$id,$this->closePayload('second-close'));
        Assert::throws(SifException::class,fn()=>$s->reopen($this->actor(),$id,[
            'reason_code'=>'REVIEW','idempotency_key'=>'VERSION|stale-reopen','expected_version'=>$before]),409);
        $this->assertState($db,$id,'RESOLVED',4);
    }
    public function testVersionedRetryReusesOriginalActionAfterItsOwnVersionChange(): void
    {
        $db=$this->db(); $id=$this->open($db); $s=$this->service($db);
        $payload=['assignee_id'=>'manager','reason_code'=>'TRIAGE','idempotency_key'=>'VERSION|assign',
            'expected_version'=>$this->view($db,$id)['version']];
        $first=$s->assign($this->actor(),$id,$payload);
        $retry=$s->assign($this->actor(),$id,$payload);
        Assert::same(true,$retry['reused']); Assert::same($first['uuid_action'],$retry['uuid_action']);
        $this->assertState($db,$id,'IN_PROGRESS',2);
    }
    public function testStrictPanelModeRequiresVersionWithoutChangingLegacyCallers(): void
    {
        $db=$this->db(); $id=$this->open($db);
        $s=new IncidentLifecycleService($db,new TransactionRunner($db),new IncidentRepository(),
            new IncidentActionRepository(),['AUDITOR_FISCAL'],['SIF_ADMIN'],null,null,true);
        $payload=['assignee_id'=>'manager','reason_code'=>'TRIAGE','idempotency_key'=>'VERSION|required'];
        Assert::throws(SifException::class,fn()=>$s->assign($this->actor(),$id,$payload),422);
        Assert::throws(SifException::class,fn()=>$s->assign([
            'actor_id'=>'reader','roles'=>['AUDITOR_FISCAL']],$id,$payload),403);
        $this->assertState($db,$id,'OPEN',1);
        $payload['expected_version']=$this->view($db,$id)['version'];
        Assert::same(false,$s->assign($this->actor(),$id,$payload)['reused']);
        $this->assertState($db,$id,'IN_PROGRESS',2);
    }
    public function testMalformedVersionsFailBeforeMutation(): void
    {
        $db=$this->db(); $id=$this->open($db); $s=$this->service($db);
        foreach ([null,[],true,1,'',str_repeat('A',64),str_repeat('a',63)] as $version) {
            Assert::throws(SifException::class,fn()=>$s->assign($this->actor(),$id,[
                'assignee_id'=>'manager','reason_code'=>'TRIAGE','idempotency_key'=>'VERSION|invalid',
                'expected_version'=>$version]),422);
        }
        $this->assertState($db,$id,'OPEN',1);
    }
    public function testVersionAlsoDetectsUnjournaledChangeToViewedDetails(): void
    {
        $db=$this->db(); $id=$this->open($db); $s=$this->service($db);
        $version=$this->view($db,$id)['version'];
        if ($db instanceof Uc081MemoryPdo) $db->incidents[$id]['DETAILS']='Changed external context';
        else $db->prepare('UPDATE errors_verifactu SET DETAILS = ? WHERE ID = ?')
            ->execute(['Changed external context',$id]);
        Assert::throws(SifException::class,fn()=>$s->resolve($this->actor(),$id,
            array_merge($this->closePayload(),['expected_version'=>$version])),409);
        $this->assertState($db,$id,'OPEN',1);
    }
    public function testOpenReplayRejectsChangedEvidenceWithoutAppending(): void
    {
        $db=$this->db(); $s=$this->service($db);
        $payload=['type'=>'REVIEW','message'=>'Synthetic opening','idempotency_key'=>'OPEN|evidence',
            'evidence'=>['reference'=>'original']];
        $first=$s->open($this->actor(),$payload);
        $payload['evidence']=['reference'=>'contradictory'];
        Assert::throws(SifException::class,fn()=>$s->open($this->actor(),$payload),409);
        $this->assertState($db,$first['incident_id'],'OPEN',1);
        $payload['evidence']=['reference'=>'original'];
        Assert::same(true,$s->open($this->actor(),$payload)['reused']);
    }
    public function testOpenReplayRejectsMalformedEvidence(): void
    {
        $db=$this->db(); $s=$this->service($db);
        $payload=['type'=>'REVIEW','message'=>'Synthetic opening','idempotency_key'=>'OPEN|invalid'];
        $first=$s->open($this->actor(),$payload);
        $payload['evidence']='not-an-object';
        Assert::throws(SifException::class,fn()=>$s->open($this->actor(),$payload),422);
        $this->assertState($db,$first['incident_id'],'OPEN',1);
    }
    public function testOpenReplayRemainsValidAfterLifecycleChanges(): void
    {
        $db=$this->db(); $s=$this->service($db);
        $payload=['type'=>'REVIEW','message'=>'Synthetic opening','idempotency_key'=>'OPEN|later',
            'severity'=>'LOW','evidence'=>['reference'=>'original']];
        $first=$s->open($this->actor(),$payload); $id=$first['incident_id'];
        $s->assign($this->actor(),$id,['assignee_id'=>'manager','severity'=>'CRITICAL',
            'reason_code'=>'TRIAGE','idempotency_key'=>'ASSIGN|later']);
        $s->resolve($this->actor(),$id,$this->closePayload());
        $retry=$s->open($this->actor(),$payload);
        Assert::same(true,$retry['reused']); Assert::same($first['uuid_incident'],$retry['uuid_incident']);
        Assert::same('RESOLVED',$retry['status']);
        $this->assertState($db,$id,'RESOLVED',3);
    }
    public function testOpenReplayBindsActorEvenWithExplicitSource(): void
    {
        $db=$this->db(); $s=$this->service($db);
        $payload=['type'=>'REVIEW','message'=>'Synthetic opening','idempotency_key'=>'OPEN|actor',
            'source_id'=>'shared-detector'];
        $first=$s->open($this->actor(),$payload);
        $actor=array_replace($this->actor(),['actor_id'=>'different-manager']);
        Assert::throws(SifException::class,fn()=>$s->open($actor,$payload),409);
        $this->assertState($db,$first['incident_id'],'OPEN',1);
    }
    public function testOpenReplayDoesNotInventMissingHistoricalJournal(): void
    {
        $db=$this->db(); $s=$this->service($db);
        $payload=['type'=>'REVIEW','message'=>'Synthetic opening','idempotency_key'=>'OPEN|no-journal',
            'source_type'=>'SIF_PANEL','source_id'=>$this->actor()['actor_id'],
            'reason_code'=>'MANUAL_OPEN'];
        $first=(new IncidentRepository())->openDetailed($db,$payload);
        Assert::throws(SifException::class,fn()=>$s->open($this->actor(),$payload),409);
        $this->assertState($db,$first['incident_id'],'OPEN',0);
    }
    public function testResolveReplayAfterReopenConflictsWithoutChangingState(): void
    {
        $db=$this->db(); $id=$this->open($db); $s=$this->service($db); $p=$this->closePayload();
        $first=$s->resolve($this->actor(),$id,$p); $retry=$s->resolve($this->actor(),$id,$p);
        Assert::same(false,$first['reused']); Assert::same(true,$retry['reused']); Assert::same($first['uuid_action'],$retry['uuid_action']);
        $this->reopen($db,$id);
        Assert::throws(SifException::class,fn()=>$s->resolve($this->actor(),$id,$p),409);
        $this->assertState($db,$id,'OPEN',3);
    }
    public function testDismissReplayAfterReopenConflicts(): void
    {
        $db=$this->db(); $id=$this->open($db); $s=$this->service($db); $p=$this->closePayload();
        $s->dismiss($this->actor(),$id,$p); $this->reopen($db,$id);
        Assert::throws(SifException::class,fn()=>$s->dismiss($this->actor(),$id,$p),409);
        $this->assertState($db,$id,'OPEN',3);
    }
    public function testOldResolveConflictsEvenIfAnotherCycleIsResolved(): void
    {
        $db=$this->db(); $id=$this->open($db); $s=$this->service($db);
        $s->resolve($this->actor(),$id,$this->closePayload()); $this->reopen($db,$id);
        $s->resolve($this->actor(),$id,$this->closePayload('second-close'));
        Assert::throws(SifException::class,fn()=>$s->resolve($this->actor(),$id,$this->closePayload()),409);
        $this->assertState($db,$id,'RESOLVED',4);
    }
    public function testOldReopenCannotClaimOpenAfterSecondClosure(): void
    {
        $db=$this->db(); $id=$this->open($db); $s=$this->service($db);
        $s->resolve($this->actor(),$id,$this->closePayload()); $this->reopen($db,$id);
        Assert::same(true,$this->reopen($db,$id)['reused']);
        $s->resolve($this->actor(),$id,$this->closePayload('second-close'));
        Assert::throws(SifException::class,fn()=>$this->reopen($db,$id),409);
        $this->assertState($db,$id,'RESOLVED',4);
    }
    public function testAssignmentReplayIsAllowedAfterEvidenceButNotReassignment(): void
    {
        $db=$this->db(); $id=$this->open($db); $s=$this->service($db);
        $p=['assignee_id'=>'manager-a','reason_code'=>'TRIAGE','idempotency_key'=>'UC081|assign'];
        $s->assign($this->actor(),$id,$p);
        $s->addEvidence($this->actor(),$id,['reason_code'=>'CHECK','idempotency_key'=>'UC081|evidence','evidence'=>['synthetic'=>true]]);
        Assert::same(true,$s->assign($this->actor(),$id,$p)['reused']);
        $s->assign($this->actor(),$id,array_merge($p,['assignee_id'=>'manager-b','idempotency_key'=>'UC081|assign-b']));
        Assert::throws(SifException::class,fn()=>$s->assign($this->actor(),$id,$p),409);
        Assert::same('manager-b',$this->view($db,$id)['incident']['ASSIGNED_TO']);
        $this->assertState($db,$id,'IN_PROGRESS',4);
    }
    public function testNewClosureCriterionIsHashedAndPreservedInJournal(): void
    {
        $db=$this->db(); $id=$this->open($db); $s=$this->service($db); $p=$this->closePayload();
        $s->resolve($this->actor(),$id,$p);
        $view=$this->view($db,$id); $e=json_decode($view['actions'][1]['EVIDENCE_JSON'],true,512,JSON_THROW_ON_ERROR);
        Assert::same(2,$e['_sif_closure_version'] ?? null); Assert::same($p['closure_criteria'],$e['closure_criteria']); Assert::same($p['evidence'],$e['evidence']);
        Assert::throws(SifException::class,fn()=>$s->resolve($this->actor(),$id,array_merge($p,['closure_criteria'=>'Different criterion'])),409);
        $this->assertState($db,$id,'RESOLVED',2);
    }
    private function legacyClosure(\PDO $db,int $id,array $p): void
    {
        (new TransactionRunner($db))->run(function(\PDO $db) use($id,$p): void {
            (new IncidentActionRepository())->append($db,[
                'incident_id'=>$id,'action_type'=>'RESOLVE','previous_status'=>'OPEN','new_status'=>'RESOLVED','severity'=>'MEDIUM','assignee_id'=>null,
                'actor_id'=>$this->actor()['actor_id'],'actor_role'=>'SIF_ADMIN','reason_code'=>$p['reason_code'],'details'=>$p['resolution_notes'],
                'evidence'=>$p['evidence'],'correlation_id'=>'uc081-recovery','idempotency_key'=>$p['idempotency_key'],
            ]);
            (new IncidentRepository())->updateLifecycle($db,$id,'RESOLVED','MEDIUM',null,'2026-10-16 12:00:00.000000',$p['resolution_notes'],$p['closure_criteria']);
        });
    }
    public function testLegacyHashRemainsReplayableOnlyWithRetainedCriterion(): void
    {
        $db=$this->db(); $id=$this->open($db); $s=$this->service($db); $p=$this->closePayload(); $this->legacyClosure($db,$id,$p);
        $before=(new IncidentActionRepository())->listForIncident($db,$id);
        Assert::same(true,$s->resolve($this->actor(),$id,$p)['reused']);
        Assert::throws(SifException::class,fn()=>$s->resolve($this->actor(),$id,array_merge($p,['closure_criteria'=>'Different'])),409);
        Assert::same($before,(new IncidentActionRepository())->listForIncident($db,$id));
        $this->reopen($db,$id); Assert::throws(SifException::class,fn()=>$s->resolve($this->actor(),$id,$p),409);
        $this->assertState($db,$id,'OPEN',3);
    }
    public function testLegacyClosureEvidenceVersionMarkerDoesNotImpersonateV2Envelope(): void
    {
        $db = $this->db(); $id = $this->open($db); $s = $this->service($db);
        $payload = $this->closePayload('legacy-user-evidence-marker');
        // A historical evidence object could use this key without having
        // the closure v2 wrapper. The old payload hash must remain valid.
        $payload['evidence'] = [
            '_sif_closure_version' => 2,
            'reference' => 'historical-user-supplied-evidence',
        ];
        $this->legacyClosure($db, $id, $payload);
        $before = (new IncidentActionRepository())->listForIncident($db, $id);
        $replay = $s->resolve($this->actor(), $id, $payload);
        Assert::same(true, $replay['reused']);
        Assert::same($before[1]['UUID_ACTION'], $replay['uuid_action']);
        Assert::same($before, (new IncidentActionRepository())->listForIncident($db, $id));
        Assert::throws(
            SifException::class,
            fn () => $s->resolve(
                $this->actor(), $id,
                array_merge($payload, ['closure_criteria' => 'Different criterion'])
            ),
            409
        );
        $this->assertState($db, $id, 'RESOLVED', 2);
    }

    public function testLegacyClosureFullV2LookingEvidenceMustUseStoredLegacyHash(): void
    {
        $db = $this->db(); $id = $this->open($db); $s = $this->service($db);
        $payload = $this->closePayload('legacy-full-v2-looking-evidence');
        // User-supplied historic evidence could coincidentally resemble the
        // entire v2 JSON wrapper, not just its version marker. The immutable
        // payload hash, not user evidence shape, distinguishes the versions.
        $payload['evidence'] = [
            '_sif_closure_version' => 2,
            'closure_criteria' => $payload['closure_criteria'],
            'evidence' => ['reference' => 'historic-user-data'],
        ];
        $this->legacyClosure($db, $id, $payload);
        $before = (new IncidentActionRepository())->listForIncident($db, $id);
        $replay = $s->resolve($this->actor(), $id, $payload);
        Assert::same(true, $replay['reused']);
        Assert::same($before[1]['UUID_ACTION'], $replay['uuid_action']);
        Assert::same($before, (new IncidentActionRepository())->listForIncident($db, $id));
        Assert::throws(
            SifException::class,
            fn () => $s->resolve(
                $this->actor(), $id,
                array_merge($payload, ['closure_criteria' => 'Different criterion'])
            ),
            409
        );
        $this->assertState($db, $id, 'RESOLVED', 2);
    }

    public function testEvidenceReplayWithinSameCycleRemainsIdempotent(): void
    {
        $db = $this->db(); $id = $this->open($db); $s = $this->service($db);
        $a = ['reason_code'=>'SOURCE_CHECK','idempotency_key'=>'UC081|evidence-a','evidence'=>['reference'=>'source-a']];
        $b = ['reason_code'=>'SOURCE_CHECK','idempotency_key'=>'UC081|evidence-b','evidence'=>['reference'=>'source-b']];
        $first = $s->addEvidence($this->actor(), $id, $a);
        $s->addEvidence($this->actor(), $id, $b);
        $replay = $s->addEvidence($this->actor(), $id, $a);
        Assert::same(false, $first['reused']);
        Assert::same(true, $replay['reused']);
        Assert::same($first['uuid_action'], $replay['uuid_action']);
        $this->assertState($db, $id, 'OPEN', 3);
    }

    public function testEvidenceReplayAfterReopenRejectsOldCycle(): void
    {
        $db = $this->db(); $id = $this->open($db); $s = $this->service($db);
        $old = ['reason_code'=>'SOURCE_CHECK','idempotency_key'=>'UC081|evidence-old','evidence'=>['reference'=>'original-cycle']];
        $s->addEvidence($this->actor(), $id, $old);
        $s->resolve($this->actor(), $id, $this->closePayload());
        $this->reopen($db, $id);
        // Header is OPEN again with the same severity/assignee, so the legacy
        // payload hash alone cannot distinguish the old cycle.
        Assert::throws(SifException::class, fn() => $s->addEvidence($this->actor(), $id, $old), 409);
        $this->assertState($db, $id, 'OPEN', 4);

        $fresh = ['reason_code'=>'SOURCE_CHECK','idempotency_key'=>'UC081|evidence-fresh','evidence'=>['reference'=>'reopened-cycle']];
        $created = $s->addEvidence($this->actor(), $id, $fresh);
        $retry = $s->addEvidence($this->actor(), $id, $fresh);
        Assert::same(false, $created['reused']);
        Assert::same(true, $retry['reused']);
        Assert::same($created['uuid_action'], $retry['uuid_action']);
        $this->assertState($db, $id, 'OPEN', 5);
    }

    public function testEvidenceReplayAfterSameAssigneeReassignmentConflicts(): void
    {
        $db = $this->db(); $id = $this->open($db); $s = $this->service($db);
        $s->assign($this->actor(), $id, [
            'assignee_id'=>'manager-a','reason_code'=>'TRIAGE','idempotency_key'=>'UC081|assign-first'
        ]);
        $evidence = ['reason_code'=>'SOURCE_CHECK','idempotency_key'=>'UC081|evidence-before-reassign','evidence'=>['reference'=>'pre-reassignment']];
        $s->addEvidence($this->actor(), $id, $evidence);
        // Assignee and IN_PROGRESS remain exactly the same; the new command
        // still starts a new lifecycle phase and supersedes old evidence replay.
        $s->assign($this->actor(), $id, [
            'assignee_id'=>'manager-a','reason_code'=>'REVIEW','idempotency_key'=>'UC081|assign-second'
        ]);
        Assert::throws(SifException::class, fn() => $s->addEvidence($this->actor(), $id, $evidence), 409);
        $this->assertState($db, $id, 'IN_PROGRESS', 4);
    }

    public function testAssignmentReplayRejectsHeaderRegressionWithoutJournal(): void
    {
        $db = $this->db(); $id = $this->open($db); $s = $this->service($db);
        $payload = ['assignee_id'=>'manager-a','reason_code'=>'TRIAGE','idempotency_key'=>'UC081|assign-header-drift'];
        $s->assign($this->actor(), $id, $payload);
        // Synthetic external/legacy drift: NOT a permitted production writer.
        (new IncidentRepository())->updateLifecycle($db, $id, 'OPEN', 'MEDIUM', null, null, null, null);
        Assert::throws(SifException::class, fn() => $s->assign($this->actor(), $id, $payload), 409);
        $this->assertState($db, $id, 'OPEN', 2);
    }

    public function testClosureReplayRejectsChangedHeaderCriterionWithoutJournal(): void
    {
        $db = $this->db(); $id = $this->open($db); $s = $this->service($db);
        $payload = $this->closePayload('criterion-drift');
        $s->resolve($this->actor(), $id, $payload);
        // Even if status and most fields agree, unjournaled changes to the
        // authoritative closure criterion must not be silently acknowledged.
        (new IncidentRepository())->updateLifecycle(
            $db, $id, 'RESOLVED', 'MEDIUM', null, '2026-10-16 12:00:00.000000',
            $payload['resolution_notes'], 'UNJOURNALED_CRITERION'
        );
        Assert::throws(SifException::class, fn() => $s->resolve($this->actor(), $id, $payload), 409);
        $this->assertState($db, $id, 'RESOLVED', 2);
    }

    public function testReopenReplayRejectsHeaderRegressionWithoutJournal(): void
    {
        $db = $this->db(); $id = $this->open($db); $s = $this->service($db);
        $payload = $this->closePayload('before-drift-reopen');
        $s->resolve($this->actor(), $id, $payload);
        $this->reopen($db, $id);
        // Revert only the header, never the journal: deliberately corrupted
        // synthetic state to prove that the public replay cannot claim OPEN.
        (new IncidentRepository())->updateLifecycle(
            $db, $id, 'RESOLVED', 'MEDIUM', null, '2026-10-16 12:00:00.000000',
            $payload['resolution_notes'], $payload['closure_criteria']
        );
        Assert::throws(SifException::class, fn() => $this->reopen($db, $id), 409);
        $this->assertState($db, $id, 'RESOLVED', 3);
    }

    public function testAssignmentReplayRejectsSeverityDriftWithSameAssignee(): void
    {
        $db = $this->db(); $id = $this->open($db); $s = $this->service($db);
        $payload = [
            'assignee_id'=>'manager-a',
            'severity'=>'HIGH',
            'reason_code'=>'TRIAGE',
            'idempotency_key'=>'UC081|assign-severity-drift',
        ];
        $s->assign($this->actor(), $id, $payload);
        // Corrupted synthetic header: no new journal, same assignee/status,
        // but severity differs from the frozen assignment command.
        (new IncidentRepository())->updateLifecycle(
            $db, $id, 'IN_PROGRESS', 'LOW', 'manager-a', null, null, null
        );
        Assert::throws(SifException::class,
            fn() => $s->assign($this->actor(), $id, $payload), 409);
        Assert::same('LOW', $this->view($db, $id)['incident']['SEVERITY']);
        $this->assertState($db, $id, 'IN_PROGRESS', 2);
    }

    public function testAssignmentReplayRejectsResidualClosureFields(): void
    {
        $db = $this->db(); $id = $this->open($db); $s = $this->service($db);
        $payload = [
            'assignee_id'=>'manager-a',
            'severity'=>'HIGH',
            'reason_code'=>'TRIAGE',
            'idempotency_key'=>'UC081|assign-residual-closure',
        ];
        $s->assign($this->actor(), $id, $payload);
        // An interrupted/legacy writer leaves completion metadata although
        // ESTAT is IN_PROGRESS and ASSIGNED_TO matches the original command.
        (new IncidentRepository())->updateLifecycle(
            $db, $id, 'IN_PROGRESS', 'HIGH', 'manager-a',
            '2026-10-16 12:00:00.000000', 'Unjournaled note', 'Unjournaled closure'
        );
        Assert::throws(SifException::class,
            fn() => $s->assign($this->actor(), $id, $payload), 409);
        $this->assertState($db, $id, 'IN_PROGRESS', 2);
    }

    public function testReopenReplayRejectsUnjournaledAssignee(): void
    {
        $db = $this->db(); $id = $this->open($db); $s = $this->service($db);
        $s->resolve($this->actor(), $id, $this->closePayload());
        $this->reopen($db, $id);
        // The original REOPEN clears ASSIGNED_TO; a stale writer must not
        // silently convert a replay to success when it changes that field.
        (new IncidentRepository())->updateLifecycle(
            $db, $id, 'OPEN', 'MEDIUM', 'manager-untracked', null, null, null
        );
        Assert::throws(SifException::class, fn() => $this->reopen($db, $id), 409);
        $this->assertState($db, $id, 'OPEN', 3);
    }

    public function testReopenReplayRejectsResidualClosureFields(): void
    {
        $db = $this->db(); $id = $this->open($db); $s = $this->service($db);
        $s->resolve($this->actor(), $id, $this->closePayload());
        $this->reopen($db, $id);
        (new IncidentRepository())->updateLifecycle(
            $db, $id, 'OPEN', 'MEDIUM', null, '2026-10-16 12:00:00.000000',
            'Old note still present', 'Old criteria still present'
        );
        Assert::throws(SifException::class, fn() => $this->reopen($db, $id), 409);
        $this->assertState($db, $id, 'OPEN', 3);
    }

    public function testReadOnlyActorCannotMutateAnyLifecycleOperation(): void
    {
        $db=$this->db(); $id=$this->open($db); $s=$this->service($db); $actor=['actor_id'=>'auditor','roles'=>['AUDITOR_FISCAL'],'request_id'=>'read-only'];
        foreach (['assign','addEvidence','resolve','dismiss','reopen'] as $method) Assert::throws(SifException::class,fn()=>$s->$method($actor,$id,[]),403);
        $this->assertState($db,$id,'OPEN',1);
    }
    private function aeatIncident(\PDO $db,string $key='aeat',int $queue=42): int
    {
        $id=$this->open($db,$key,'AEAT_REVIEW','Queue ID '.$queue.': synthetic terminal evidence');
        $db->prepare('UPDATE errors_verifactu SET UUID_FACTURA = ? WHERE ID = ?')->execute(['11111111-1111-4111-8111-111111111111',$id]); return $id;
    }
    public function testAeatClosureHasSystemJournalAndRetryCreatesNothing(): void
    {
        $db=$this->db(); $id=$this->aeatIncident($db); $r=new IncidentRepository(); $uuid='11111111-1111-4111-8111-111111111111';
        $other=$this->aeatIncident($db,'other',43); $manual=$this->open($db,'manual');
        Assert::same(1,$r->resolveAeatQueueReview($db,$uuid,42)); Assert::same(0,$r->resolveAeatQueueReview($db,$uuid,42));
        $this->assertState($db,$id,'RESOLVED',2); $this->assertState($db,$other,'OPEN',1); $this->assertState($db,$manual,'OPEN',1);
        $a=$this->view($db,$id)['actions'][1]; Assert::same('SYSTEM',$a['ACTOR_ROLE']); Assert::same('AEAT_QUEUE_RECONCILED',$a['REASON_CODE']); Assert::same('AEAT_QUEUE:42',$a['CORRELATION_ID']);
        $this->reopen($db,$id); Assert::same(1,$r->resolveAeatQueueReview($db,$uuid,42)); $this->assertState($db,$id,'RESOLVED',4);
    }
    public function testAeatReconciliationRequiresLiteralIncidentTypePrefix(): void
    {
        $db = $this->db();
        $uuid = '11111111-1111-4111-8111-111111111111';
        $matching = $this->aeatIncident($db, 'aeat-literal-prefix-valid', 42);
        $wrongTypes = [];
        foreach (['AEATX_REVIEW', 'AEAT-REVIEW', 'AEATX'] as $type) {
            $id = $this->open(
                $db, 'wrong-prefix-' . $type, $type,
                'Queue ID 42: synthetic unrelated incident'
            );
            $db->prepare('UPDATE errors_verifactu SET UUID_FACTURA = ? WHERE ID = ?')
                ->execute([$uuid, $id]);
            $wrongTypes[] = $id;
        }
        $wrongQueue = $this->aeatIncident($db, 'wrong-queue', 43);

        Assert::same(1, (new IncidentRepository())->resolveAeatQueueReview($db, $uuid, 42));
        $this->assertState($db, $matching, 'RESOLVED', 2);
        foreach ($wrongTypes as $id) {
            $this->assertState($db, $id, 'OPEN', 1);
        }
        $this->assertState($db, $wrongQueue, 'OPEN', 1);
        Assert::same(0, (new IncidentRepository())->resolveAeatQueueReview($db, $uuid, 42));
    }

    public function testAeatReconciliationRejectsUnjournaledProgressState(): void
    {
        $db = $this->db(); $id = $this->aeatIncident($db);
        // A legacy writer changed the header to IN_PROGRESS without ASSIGN.
        // Terminal evidence must not conceal that divergence by appending
        // a new RESOLVE as if the case had a coherent action history.
        (new IncidentRepository())->updateLifecycle(
            $db, $id, 'IN_PROGRESS', 'MEDIUM', null, null, null, null
        );
        Assert::throws(
            SifException::class,
            fn() => (new IncidentRepository())->resolveAeatQueueReview(
                $db, '11111111-1111-4111-8111-111111111111', 42
            ),
            409
        );
        $this->assertState($db, $id, 'IN_PROGRESS', 1);
        Assert::same(false, $db->inTransaction());
    }

    public function testAeatReconciliationRejectsHeaderReopenWithoutJournal(): void
    {
        $db = $this->db(); $id = $this->aeatIncident($db);
        $repository = new IncidentRepository();
        $uuid = '11111111-1111-4111-8111-111111111111';
        Assert::same(1, $repository->resolveAeatQueueReview($db, $uuid, 42));
        $this->assertState($db, $id, 'RESOLVED', 2);
        // Corrupt just the header, leaving the last journal action RESOLVED.
        $repository->updateLifecycle($db, $id, 'OPEN', 'MEDIUM', null, null, null, null);
        Assert::throws(SifException::class,
            fn() => $repository->resolveAeatQueueReview($db, $uuid, 42), 409);
        $this->assertState($db, $id, 'OPEN', 2);
        Assert::same(false, $db->inTransaction());
    }

    public function testAeatBatchJournalDriftRollsBackEarlierClosure(): void
    {
        $db = $this->db(); $first = $this->aeatIncident($db, 'batch-first', 42);
        $second = $this->aeatIncident($db, 'batch-second', 42);
        $repository = new IncidentRepository();
        // Only the second header drifts; the first would otherwise close.
        $repository->updateLifecycle(
            $db, $second, 'IN_PROGRESS', 'MEDIUM', null, null, null, null
        );
        Assert::throws(
            SifException::class,
            fn() => $repository->resolveAeatQueueReview(
                $db, '11111111-1111-4111-8111-111111111111', 42
            ),
            409
        );
        $this->assertState($db, $first, 'OPEN', 1);
        $this->assertState($db, $second, 'IN_PROGRESS', 1);
        Assert::same(false, $db->inTransaction());
    }

    public function testAeatNestedJournalDriftPreservesCallerTransaction(): void
    {
        $db = $this->db(); $id = $this->aeatIncident($db, 'nested-drift', 42);
        $repository = new IncidentRepository();
        $repository->updateLifecycle(
            $db, $id, 'IN_PROGRESS', 'MEDIUM', null, null, null, null
        );
        $db->beginTransaction();
        try {
            $unrelated = $this->openInCallerTransaction($db);
            Assert::throws(
                SifException::class,
                fn() => $repository->resolveAeatQueueReview(
                    $db, '11111111-1111-4111-8111-111111111111', 42
                ),
                409
            );
            Assert::same(true, $db->inTransaction());
            $this->assertState($db, $id, 'IN_PROGRESS', 1);
            $this->assertState($db, $unrelated, 'OPEN', 1);
            $db->commit();
            $this->assertState($db, $unrelated, 'OPEN', 1);
        } finally {
            if ($db->inTransaction()) $db->rollBack();
        }
    }

    public function testAeatReconciliationPreservesHistoricIncidentWithoutOpenJournal(): void
    {
        $db = $this->db(); $repository = new IncidentRepository();
        // Historic records without OPEN must not gain a fabricated old OPEN.
        $record = $repository->openDetailed($db, [
            'type'=>'AEAT_REVIEW',
            'message'=>'Queue ID 42: legacy synthetic incident',
            'severity'=>'MEDIUM',
            'source_type'=>'SIF',
            'idempotency_key'=>'UC081|AEAT|HISTORIC|NO_OPEN',
        ]);
        $id = (int) $record['incident_id'];
        $db->prepare('UPDATE errors_verifactu SET UUID_FACTURA = ? WHERE ID = ?')
            ->execute(['11111111-1111-4111-8111-111111111111', $id]);
        $this->assertState($db, $id, 'OPEN', 0);
        Assert::same(1, $repository->resolveAeatQueueReview(
            $db, '11111111-1111-4111-8111-111111111111', 42
        ));
        $view = $this->view($db, $id);
        Assert::same('RESOLVED', $view['incident']['ESTAT']);
        Assert::same(1, count($view['actions']));
        Assert::same('RESOLVE', $view['actions'][0]['ACTION_TYPE']);
        Assert::same('SYSTEM', $view['actions'][0]['ACTOR_ROLE']);
    }

    public function testOuterRollbackUndoesAeatHeaderAndJournal(): void
    {
        $db=$this->db(); $id=$this->aeatIncident($db); $db->beginTransaction();
        (new IncidentRepository())->resolveAeatQueueReview($db,'11111111-1111-4111-8111-111111111111',42);
        Assert::same(true,$db->inTransaction()); $this->assertState($db,$id,'RESOLVED',2); $db->rollBack(); $this->assertState($db,$id,'OPEN',1);
    }
    private function failUpdate(\PDO $db,callable $operation,?int $incidentId=null): void
    {
        if ($db instanceof Uc081MemoryPdo) {
            $db->failNext='UPDATE errors_verifactu SET ESTAT';
            $db->failIncidentId=$incidentId;
            Assert::throws(\RuntimeException::class,$operation);
            return;
        }
        // Isolated TestDatabase only; fail after journal INSERT, before header UPDATE.
        $condition=$incidentId===null ? 'TRUE' : 'OLD.ID = '.(int)$incidentId;
        $db->exec("CREATE TRIGGER uc081_test_update_failure BEFORE UPDATE ON errors_verifactu FOR EACH ROW BEGIN IF $condition THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'synthetic update failure'; END IF; END");
        try { Assert::throws(\PDOException::class,$operation); }
        finally { $db->exec('DROP TRIGGER uc081_test_update_failure'); }
    }
    public function testFailedHeaderUpdateRollsBackManualJournal(): void
    {
        $db=$this->db(); $id=$this->open($db);
        $this->failUpdate($db,fn()=>$this->service($db)->resolve($this->actor(),$id,$this->closePayload()));
        $this->assertState($db,$id,'OPEN',1);
        Assert::same(false,$db->inTransaction());
    }
    public function testAeatBatchRollsBackFirstClosureWhenSecondUpdateFails(): void
    {
        $db=$this->db(); $first=$this->aeatIncident($db); $second=$this->aeatIncident($db,'second');
        $this->failUpdate($db,fn()=>(new IncidentRepository())->resolveAeatQueueReview($db,'11111111-1111-4111-8111-111111111111',42),$second);
        $this->assertState($db,$first,'OPEN',1); $this->assertState($db,$second,'OPEN',1); Assert::same(false,$db->inTransaction());
        Assert::same(2,(new IncidentRepository())->resolveAeatQueueReview($db,'11111111-1111-4111-8111-111111111111',42));
        $this->assertState($db,$first,'RESOLVED',2); $this->assertState($db,$second,'RESOLVED',2);
    }
    public function testInvalidAssignmentToClosedIncidentLeavesNoAction(): void
    {
        $db=$this->db(); $id=$this->open($db); $s=$this->service($db); $s->resolve($this->actor(),$id,$this->closePayload());
        Assert::throws(SifException::class,fn()=>$s->assign($this->actor(),$id,['assignee_id'=>'other','reason_code'=>'TRIAGE','idempotency_key'=>'UC081|closed-assign']),409);
        $this->assertState($db,$id,'RESOLVED',2);
    }
    public function testNestedAeatFailureRollsBackToSavepointPreservingCaller(): void
    {
        $db=$this->db(); $id=$this->aeatIncident($db);
        // Install fault before outer transaction: MySQL trigger DDL would commit it.
        if (!($db instanceof Uc081MemoryPdo)) $db->exec("CREATE TRIGGER uc081_test_update_failure BEFORE UPDATE ON errors_verifactu FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'synthetic update failure'");
        $db->beginTransaction(); $other=$this->openInCallerTransaction($db);
        if ($db instanceof Uc081MemoryPdo) $db->failNext='UPDATE errors_verifactu SET ESTAT';
        try {
            Assert::throws(\RuntimeException::class,fn()=>(new IncidentRepository())->resolveAeatQueueReview($db,'11111111-1111-4111-8111-111111111111',42));
            Assert::same(true,$db->inTransaction()); $this->assertState($db,$id,'OPEN',1); $this->assertState($db,$other,'OPEN',1); $db->commit();
        } finally {
            if ($db->inTransaction()) $db->rollBack();
            if (!($db instanceof Uc081MemoryPdo)) $db->exec('DROP TRIGGER uc081_test_update_failure');
        }
    }
    public function testAeatReconciliationPreservesCallerNamedSavepoint(): void
    {
        $db = $this->db(); $id = $this->aeatIncident($db);
        $db->beginTransaction();
        try {
            // Collision with the fixed name used by older UC-081 code.
            $db->exec('SAVEPOINT uc081_aeat_close');
            Assert::same(1, (new IncidentRepository())->resolveAeatQueueReview(
                $db, '11111111-1111-4111-8111-111111111111', 42
            ));
            Assert::same(true, $db->inTransaction());
            $this->assertState($db, $id, 'RESOLVED', 2);

            // This MUST still refer to the caller's checkpoint. Old code
            // replaced/released that checkpoint, making this impossible.
            $db->exec('ROLLBACK TO SAVEPOINT uc081_aeat_close');
            $db->exec('RELEASE SAVEPOINT uc081_aeat_close');
            $this->assertState($db, $id, 'OPEN', 1);
            $db->commit();
            $this->assertState($db, $id, 'OPEN', 1);
        } finally {
            if ($db->inTransaction()) $db->rollBack();
        }
    }

    public function testOpenJournalFailureInsideCallerTransactionRollsBackOnlyNewIncident(): void
    {
        $db = $this->db();
        $trigger = 'uc081_test_open_journal_failure';
        if (!($db instanceof Uc081MemoryPdo)) {
            // MySQL DDL commits: install the synthetic fault before caller work.
            $db->exec("CREATE TRIGGER {$trigger} BEFORE INSERT ON sif_incident_action
                FOR EACH ROW BEGIN IF NEW.REASON_CODE = 'UC081_FAIL_OPEN'
                THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'synthetic OPEN journal failure';
                END IF; END");
        }
        try {
            $db->beginTransaction();
            $caller = $this->openInCallerTransaction($db);
            if ($db instanceof Uc081MemoryPdo) $db->failNext = 'INSERT INTO sif_incident_action';
            Assert::throws(\RuntimeException::class, fn() =>
                (new IncidentRepository())->openDetailedWithJournal($db, [
                    'type' => 'UC081_FAILURE', 'message' => 'Synthetic failed incident journal',
                    'reason_code' => 'UC081_FAIL_OPEN',
                    'idempotency_key' => 'UC081|OPEN|FAIL',
                    'correlation_id' => 'UC081|OPEN|FAIL',
                ])
            );
            Assert::same(true, $db->inTransaction());
            $this->assertState($db, $caller, 'OPEN', 1);
            if ($db instanceof Uc081MemoryPdo) {
                Assert::same(1, count($db->incidents));
                Assert::same(1, count($db->actions));
            } else {
                Assert::same(0, (int) $db->query(
                    "SELECT COUNT(*) FROM errors_verifactu WHERE IDEMPOTENCY_KEY = 'UC081|OPEN|FAIL'"
                )->fetchColumn());
                Assert::same(0, (int) $db->query(
                    "SELECT COUNT(*) FROM sif_incident_action WHERE REASON_CODE = 'UC081_FAIL_OPEN'"
                )->fetchColumn());
            }
            // A caller catching the failure can commit unrelated valid work
            // without persisting a header that has no OPEN journal.
            $db->commit();
            $this->assertState($db, $caller, 'OPEN', 1);
        } finally {
            if ($db->inTransaction()) $db->rollBack();
            if (!($db instanceof Uc081MemoryPdo)) $db->exec("DROP TRIGGER {$trigger}");
        }
    }

    public function testOpenJournalSuccessRespectsCallerTransactionRollback(): void
    {
        $db = $this->db();
        $db->beginTransaction();
        try {
            $created = (new IncidentRepository())->openDetailedWithJournal($db, [
                'type' => 'UC081_CALLER',
                'message' => 'Synthetic incident inside caller transaction',
                'reason_code' => 'CALLER_OPEN',
                'idempotency_key' => 'UC081|OPEN|CALLER_ROLLBACK',
            ]);
            $id = (int) $created['incident_id'];
            Assert::same(true, $db->inTransaction());
            Assert::same(false, $created['reused']);
            $this->assertState($db, $id, 'OPEN', 1);
            $db->rollBack();
            Assert::throws(SifException::class, fn() => $this->view($db, $id), 404);
            if ($db instanceof Uc081MemoryPdo) {
                Assert::same(0, count($db->incidents));
                Assert::same(0, count($db->actions));
            } else {
                Assert::same(0, (int) $db->query(
                    "SELECT COUNT(*) FROM errors_verifactu WHERE IDEMPOTENCY_KEY = 'UC081|OPEN|CALLER_ROLLBACK'"
                )->fetchColumn());
            }
        } finally {
            if ($db->inTransaction()) $db->rollBack();
        }
    }

    public function testOpenJournalReplayWithinCallerTransactionIsStillIdempotent(): void
    {
        $db = $this->db();
        $db->beginTransaction();
        try {
            $repo = new IncidentRepository();
            $payload = [
                'type' => 'UC081_CALLER',
                'message' => 'Synthetic replay inside caller transaction',
                'reason_code' => 'CALLER_OPEN',
                'idempotency_key' => 'UC081|OPEN|CALLER_REPLAY',
            ];
            $created = $repo->openDetailedWithJournal($db, $payload);
            $replay = $repo->openDetailedWithJournal($db, $payload);
            Assert::same(false, $created['reused']);
            Assert::same(true, $replay['reused']);
            Assert::same($created['uuid_incident'], $replay['uuid_incident']);
            Assert::same(true, $db->inTransaction());
            $this->assertState($db, (int) $created['incident_id'], 'OPEN', 1);
            $db->commit();
        } finally {
            if ($db->inTransaction()) $db->rollBack();
        }
    }

    private function openInCallerTransaction(\PDO $db): int
    {
        return (int) (new IncidentRepository())->openDetailedWithJournal($db,['type'=>'CALLER_WORK','message'=>'Unrelated caller work','idempotency_key'=>'UC081|CALLER','correlation_id'=>'UC081|CALLER'])['incident_id'];
    }
}
