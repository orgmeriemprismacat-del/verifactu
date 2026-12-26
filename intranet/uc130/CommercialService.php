<?php
declare(strict_types=1);
namespace Prisma\Intranet\Uc130;
require_once __DIR__.'/CommercialRepository.php';
require_once __DIR__.'/../app/Uc130MembershipProposalPreview.php';
require_once __DIR__.'/../app/Uc130FiscalCoverageScope.php';

final class CommercialService
{
    public function __construct(private CommercialRepository $repository, private CommercialSources $sources) {}

    public function search(string $actor,string $query='',?string $cursor=null,int $limit=20): array
    {
        if (strlen($query)>120) throw new Uc130Error('UC130_QUERY_TOO_LONG');
        $companies=$this->sources->companies($actor,'');
        $refs=array_values(array_unique(array_map(static fn(array $r):string=>(string)($r['company_reference']??$r['reference']??$r['CIF']??''),$companies)));
        $refs=array_values(array_filter($refs,static fn(string $v):bool=>$v!==''));
        $matching=$query===''?[]:$this->sources->companies($actor,$query);
        $matchingRefs=array_values(array_filter(array_map(static fn(array $r):string=>(string)($r['company_reference']??$r['reference']??$r['CIF']??''),$matching)));
        return $this->repository->search($refs,$query,$cursor,$limit,$matchingRefs);
    }
    public function detail(string $actor,string $groupId): array
    {
        $group=$this->authorized($actor,$groupId);
        $members=$this->repository->members($group);
        $group['company_label']=$group['company_reference'];
        try {
            foreach ($this->sources->companies($actor,'') as $company) {
                if ((string)($company['company_reference']??$company['reference']??'')===$group['company_reference']) {
                    $group['company_label']=(string)($company['label']??$group['company_reference']); break;
                }
            }
            if ($members!==[]) {
                $read=$this->sources->quote($actor,$group['company_reference'],array_column($members,'id_insc'),$this->agreements($members,null));
                $latest=[]; foreach ($read['lines']??[] as $line) $latest[$line['id_insc']]=$line;
                foreach ($members as &$member) {
                    $fresh=$latest[$member['id_insc']]??[];
                    $member['web_pending_cents']=$fresh['web_pending_cents']??$fresh['web_amount_cents']??null;
                    $member['fiscal_coverage']=$fresh['fiscal_coverage']??'unknown';
                    if (isset($fresh['display_name'])) $member['display_name']=$fresh['display_name'];
                }
                unset($member);
            }
        } catch (\Throwable) { $group['source_warning']='UC130_COMMERCIAL_SOURCE_UNAVAILABLE'; }
        $group['members']=$members;
        $draft=$this->repository->draft($groupId,$actor);
        $ids=$this->coverageIds($groupId,$draft['enrollment_ids']??array_column($members,'id_insc'));
        $editor=$this->safeCoverage($actor,$group,$ids);
        $preview=$draft===null?null:$this->previewFor($members,$draft['lines'],'v'.$group['commercial_version']);
        return ['group'=>$group,'draft'=>$draft,'preview'=>$preview,'editor'=>$editor];
    }
    public function history(string $actor,string $groupId,?string $cursor=null,int $limit=50): array
    { $this->authorized($actor,$groupId); return $this->repository->history($groupId,$cursor,$limit); }

    public function create(string $actor,array $cmd): array
    {
        $request=CommercialValue::text($cmd['request_id']??null);
        $company=CommercialValue::text($cmd['company_reference']??null);
        $label=CommercialValue::text($cmd['label']??null,160);
        $responsible=isset($cmd['responsible_reference'])&&$cmd['responsible_reference']!==''?CommercialValue::text($cmd['responsible_reference']):'';
        $ids=CommercialValue::ids($cmd['enrollment_ids']??null);
        $this->sources->assertCompanyAccess($actor,$company);
        $id=CommercialValue::uuid('UC130:'.$actor.':'.$request);
        $hash=CommercialValue::hash(['operation'=>'create','command'=>$cmd]);
        try {
            return $this->repository->transaction(function()use($actor,$company,$label,$responsible,$ids,$request,$id,$hash):array {
                try { $existing=$this->repository->group($id,true); }
                catch (Uc130Error $e) { if ($e->errorCode!=='UC130_GROUP_NOT_FOUND') throw $e; $existing=null; }
                if ($existing!==null) return $this->requireReplay($actor,$id,$request,$hash);
                $this->repository->create($id,$company,$label,$responsible,$actor);
                $group=$this->repository->group($id,true);
                $this->assertEditable($this->safeCoverage($actor,$group,$ids));
                $snapshot=$this->snapshot($actor,$group,$ids,[],[]);
                $this->repository->saveDraft($id,$actor,null,$snapshot);
                $this->repository->audit($id,$actor,'GROUP_DRAFT_CREATED',0,['enrollment_ids'=>$ids],$request);
                $result=$this->detail($actor,$id);
                $this->repository->recordResult($id,$request,$actor,$hash,$result,0);
                return $result;
            });
        } catch (Uc130Error $e) {
            if ($e->errorCode==='UC130_MEMBERSHIP_CONFLICT') {
                $replay=$this->replay($actor,$id,$request,$hash);
                if ($replay!==null) return $replay;
            }
            throw $e;
        }
    }
    public function stage(string $actor,array $cmd): array
    {
        $ids=CommercialValue::ids($cmd['enrollment_ids']??null);
        return $this->mutate($actor,'stage',$cmd,function(array $group,?array $draft)use($actor,$cmd,$ids):void {
            $this->checkVersions($group,$draft,$cmd);
            $agreements=$this->agreements($this->repository->members($group),$draft);
            $agreements=array_intersect_key($agreements,array_flip($ids));
            $snapshot=$this->snapshot($actor,$group,$ids,$agreements,$this->repository->members($group));
            $this->repository->saveDraft($group['group_id'],$actor,$draft,$snapshot);
        },$ids);
    }
    public function recalculate(string $actor,array $cmd): array
    {
        return $this->mutate($actor,'recalculate',$cmd,function(array $group,?array $draft)use($actor,$cmd):void {
            $this->checkVersions($group,$draft,$cmd);
            $members=$this->repository->members($group);
            $ids=$draft['enrollment_ids']??array_column($members,'id_insc');
            $ids=CommercialValue::ids($ids);
            $snapshot=$this->snapshot($actor,$group,$ids,$this->agreements($members,$draft),$members);
            $this->repository->saveDraft($group['group_id'],$actor,$draft,$snapshot);
        });
    }
    public function agreement(string $actor,array $cmd): array
    {
        $id=CommercialValue::integer($cmd['id_insc']??null,1);
        $agreement=CommercialValue::agreement($cmd,$actor);
        return $this->mutate($actor,'agreement',$cmd,function(array $group,?array $draft)use($actor,$cmd,$id,$agreement):void {
            $this->checkVersions($group,$draft,$cmd);
            $members=$this->repository->members($group);
            $ids=$draft['enrollment_ids']??array_column($members,'id_insc');
            if (!in_array($id,$ids,true)) throw new Uc130Error('UC130_MEMBER_NOT_IN_DRAFT');
            $agreements=$this->agreements($members,$draft); $agreements[$id]=$agreement;
            $snapshot=$this->snapshot($actor,$group,$ids,$agreements,$members);
            $this->repository->saveDraft($group['group_id'],$actor,$draft,$snapshot);
        });
    }
    public function discard(string $actor,array $cmd): array
    {
        return $this->mutate($actor,'discard',$cmd,function(array $group,?array $draft)use($cmd):void {
            $this->checkVersions($group,$draft,$cmd);
            if ($draft===null) throw new Uc130Error('UC130_DRAFT_NOT_FOUND',409);
            $this->repository->closeDraft($draft['draft_id'],'DISCARDED');
        });
    }
    public function confirm(string $actor,array $cmd): array
    {
        $groupId=CommercialValue::text($cmd['group_id']??null,36);
        $request=CommercialValue::text($cmd['request_id']??null);
        $hash=CommercialValue::hash(['operation'=>'confirm','command'=>$cmd]);
        $this->authorized($actor,$groupId);
        // A committed request is replayable during a source outage. Authorization
        // and payload equality are still revalidated, before returning its result.
        $replay=$this->replay($actor,$groupId,$request,$hash);
        if ($replay!==null) return $replay;
        $group=$this->authorized($actor,$groupId);
        $draft=$this->repository->draft($groupId,$actor,$cmd['draft_id']??null);
        if ($draft===null) throw new Uc130Error('UC130_DRAFT_NOT_FOUND',409);
        $ids=$this->coverageIds($groupId,$draft['enrollment_ids']);
        $preflight=$this->safeCoverage($actor,$group,$ids);
        if (($preflight['state']??null)==='LOCKED') { $this->latchReceipt($actor,$groupId); throw new Uc130Error('UC130_COMMERCIAL_LOCKED',409); }
        $this->assertEditable($preflight);
        return $this->sources->withConfirmationFence($actor,$group['company_reference'],$ids,function()use($actor,$cmd):array {
            return $this->mutate($actor,'confirm',$cmd,function(array $group,?array $draft)use($actor,$cmd):void {
                $this->checkVersions($group,$draft,$cmd);
                if ($draft===null) throw new Uc130Error('UC130_DRAFT_NOT_FOUND',409);
                if (!is_string($cmd['payload_hash']??null) || !hash_equals($draft['payload_hash'],$cmd['payload_hash'])) throw new Uc130Error('UC130_PROPOSAL_CHANGED',409);
                if (new \DateTimeImmutable($draft['expires_at'],new \DateTimeZone('UTC'))<=new \DateTimeImmutable('now',new \DateTimeZone('UTC'))) throw new Uc130Error('UC130_DRAFT_EXPIRED',409);
                $members=$this->repository->members($group);
                $fresh=$this->snapshot($actor,$group,$draft['enrollment_ids'],$draft['agreements'],$members);
                if (!hash_equals($draft['payload_hash'],CommercialValue::hash($fresh))) throw new Uc130Error('UC130_SOURCE_CHANGED',409);
                foreach ($fresh['lines'] as $line) {
                    if (!is_int($line['candidate_cents']??null)) throw new Uc130Error('UC130_TARIFF_UNAVAILABLE',503);
                    if (isset($line['agreement']) && new \DateTimeImmutable($line['agreement']['valid_from'],new \DateTimeZone('UTC'))>new \DateTimeImmutable('now',new \DateTimeZone('UTC'))) throw new Uc130Error('UC130_AGREEMENT_NOT_YET_VALID',409);
                }
                // Re-read SIF at the actual application boundary, while both the
                // authoritative payment fence and commercial row lock are held.
                $this->assertEditable($this->safeCoverage($actor,$group,$this->coverageIds($group['group_id'],$draft['enrollment_ids'])));
                $this->repository->publish($group,$fresh['lines']);
                $this->repository->closeDraft($draft['draft_id'],'CONFIRMED');
            });
        });
    }
    public function journal(string $actor,string $groupId,string $requestId): array
    {
        CommercialValue::text($actor,120); CommercialValue::text($requestId);
        if ($groupId==='') $groupId=CommercialValue::uuid('UC130:'.$actor.':'.$requestId);
        // Locking reads synchronize with the original transaction after a
        // browser timeout. Never report NOT_FOUND from a stale MVCC snapshot
        // while an in-flight request may still commit its group/journal row.
        return $this->repository->transaction(function()use($actor,$groupId,$requestId):array {
            try { $this->authorized($actor,$groupId,true); }
            catch (Uc130Error $e) { if ($e->errorCode==='UC130_GROUP_NOT_FOUND') return ['state'=>'NOT_FOUND','retry_same_request_id'=>true]; throw $e; }
            $row=$this->repository->journal($groupId,$requestId,true);
            if ($row===null) return ['state'=>'NOT_FOUND','retry_same_request_id'=>true];
            if (!hash_equals($row['actor'],$actor)) throw new Uc130Error('UC130_REQUEST_ACTOR_CONFLICT',409);
            return ['state'=>$row['state'],'result'=>$row['result'],'request_id'=>$requestId];
        });
    }

    private function authorized(string $actor,string $groupId,bool $lock=false): array
    {
        CommercialValue::text($actor,120); CommercialValue::text($groupId,36);
        $group=$this->repository->group($groupId,$lock);
        $this->sources->assertCompanyAccess($actor,$group['company_reference']); return $group;
    }
    private function mutate(string $actor,string $operation,array $cmd,callable $change,array $additionalIds=[]): array
    {
        $id=CommercialValue::text($cmd['group_id']??null,36); $request=CommercialValue::text($cmd['request_id']??null);
        $hash=CommercialValue::hash(['operation'=>$operation,'command'=>$cmd]); $this->authorized($actor,$id);
        try {
            return $this->repository->transaction(function()use($actor,$operation,$cmd,$change,$additionalIds,$id,$request,$hash):array {
                $group=$this->authorized($actor,$id,true);
                $replay=$this->replay($actor,$id,$request,$hash,true); if ($replay!==null) return $replay;
                $draft=$this->repository->draft($id,$actor,$cmd['draft_id']??null,true);
                $ids=$this->coverageIds($id,array_merge($additionalIds,$draft['enrollment_ids']??[]));
                $this->assertEditable($this->safeCoverage($actor,$group,$ids));
                $change($group,$draft);
                $updated=$this->repository->group($id);
                $this->repository->audit($id,$actor,strtoupper($operation),$updated['commercial_version'],['draft_id'=>$draft['draft_id']??null],$request);
                $result=$this->detail($actor,$id);
                if ($operation==='confirm') $result['result']=['group_id'=>$id,'commercial_version'=>$updated['commercial_version']];
                $this->repository->recordResult($id,$request,$actor,$hash,$result,$updated['commercial_version']); return $result;
            });
        } catch (Uc130Error $e) {
            if ($e->errorCode==='UC130_COMMERCIAL_LOCKED') {
                // The rejected edit is rolled back first. Persist only the
                // independently observed safety latch, so a refund cannot undo it.
                $this->latchReceipt($actor,$id);
            }
            throw $e;
        }
    }
    private function latchReceipt(string $actor,string $id): void
    {
        $this->repository->transaction(function()use($id,$actor):void {
            $g=$this->repository->group($id,true);
            if ($g['editor_state']==='LOCKED') return;
            $this->repository->lockForReceipt($id);
            $this->repository->audit($id,$actor,'FIRST_RECEIPT_LOCK',$g['commercial_version'],[]);
        });
    }
    private function requireReplay(string $actor,string $id,string $request,string $hash): array
    { return $this->replay($actor,$id,$request,$hash,true)??throw new Uc130Error('UC130_REQUEST_INCOMPLETE',503); }
    private function replay(string $actor,string $id,string $request,string $hash,bool $lock=false): ?array
    {
        $row=$this->repository->journal($id,$request,$lock); if ($row===null) return null;
        if (!hash_equals($row['actor'],$actor)||!hash_equals($row['payload_hash'],$hash)) throw new Uc130Error('UC130_REQUEST_PAYLOAD_CONFLICT',409);
        if ($row['state']!=='COMMITTED'||!is_array($row['result'])) throw new Uc130Error('UC130_REQUEST_REVIEW',503);
        return $row['result'];
    }
    private function coverageIds(string $groupId,array $proposed): array
    {
        // A complete successful DB query includes effective AND removed members.
        // Exceptions propagate; never turn a failed history read into an empty list.
        $history=$this->repository->historicalIds($groupId);
        // A discarded, never-confirmed new group has no fiscal scope yet.
        if ($history===[] && $proposed===[]) return [];
        return \Uc130FiscalCoverageScope::build($history,$proposed,$history,true);
    }
    private function safeCoverage(string $actor,array $group,array $ids): array
    {
        try { $coverage=$this->sources->coverage($actor,$group['company_reference'],$ids,$group['editor_state']==='LOCKED'); }
        catch (\Throwable) { $coverage=['state'=>'REVIEW','can_edit'=>false,'reason'=>'SIF_UNAVAILABLE']; }
        if ($group['editor_state']==='LOCKED') return array_merge($coverage,['state'=>'LOCKED','can_edit'=>false,'reason'=>'FIRST_CONFIRMED_RECEIPT']);
        if (($coverage['state']??null)==='LOCKED') return array_merge($coverage,['can_edit'=>false]);
        if (($coverage['state']??null)!=='EDITABLE'||($coverage['can_edit']??null)!==true) return array_merge($coverage,['state'=>'REVIEW','can_edit'=>false]);
        return $coverage;
    }
    private function assertEditable(array $editor): void
    {
        if (($editor['state']??null)==='LOCKED') throw new Uc130Error('UC130_COMMERCIAL_LOCKED',409);
        if (($editor['can_edit']??false)!==true) throw new Uc130Error('UC130_REVIEW',503);
    }
    private function checkVersions(array $group,?array $draft,array $cmd): void
    {
        if (!is_int($cmd['group_version']??null)||$cmd['group_version']!==$group['commercial_version']) throw new Uc130Error('UC130_VERSION_CONFLICT',409);
        $expected=$draft['draft_version']??0;
        if (!is_int($cmd['draft_version']??null)||$cmd['draft_version']!==$expected) throw new Uc130Error('UC130_DRAFT_CONFLICT',409);
        if ($draft!==null&&$draft['base_version']!==$group['commercial_version']) throw new Uc130Error('UC130_VERSION_CONFLICT',409);
    }
    private function agreements(array $members,?array $draft): array
    {
        if ($draft!==null) return $draft['agreements'];
        $map=[]; foreach ($members as $line) if (isset($line['agreement'])) $map[$line['id_insc']]=$line['agreement']; return $map;
    }
    private function snapshot(string $actor,array $group,array $ids,array $agreements,array $before): array
    {
        $ids=CommercialValue::ids($ids); $quote=$this->sources->quote($actor,$group['company_reference'],$ids,$agreements);
        if (!is_array($quote['lines']??null)||!is_string($quote['source_hash']??null)||$quote['source_hash']==='') throw new Uc130Error('UC130_QUOTE_UNAVAILABLE',503);
        $current=[]; foreach ($before as $line) $current[$line['id_insc']]=$line;
        $lines=$quote['lines']; $returned=[];
        foreach ($lines as &$line) {
            if (!is_array($line)||!is_int($line['id_insc']??null)) throw new Uc130Error('UC130_QUOTE_INVALID',503);
            $id=$line['id_insc']; $returned[]=$id;
            CommercialValue::text($line['course_edition']??null,120);
            CommercialValue::text($line['source_reference']??null); CommercialValue::text($line['tariff_version']??null);
            $name=is_string($line['display_name']??null)?$line['display_name']:'Matrícula '.$id;
            if (preg_match('//u',$name)!==1) throw new Uc130Error('UC130_QUOTE_INVALID_UTF8',503);
            $line['display_name']=function_exists('mb_substr')?mb_substr($name,0,200,'UTF-8'):implode('',array_slice(preg_split('//u',$name,-1,PREG_SPLIT_NO_EMPTY),0,200));
            $line['current_cents']=isset($current[$id])?$current[$id]['current_cents']:CommercialValue::integer($line['current_cents']??null);
            if (($line['candidate_cents']??null)!==null) CommercialValue::integer($line['candidate_cents']);
            if (isset($agreements[$id])) {
                $a=$agreements[$id]; $line['agreement']=$a; $line['candidate_cents']=$a['cents']; $line['price_basis']='agreed';
                if (new \DateTimeImmutable($a['valid_until'],new \DateTimeZone('UTC'))<=new \DateTimeImmutable('now',new \DateTimeZone('UTC')))
                    throw new Uc130Error('UC130_AGREEMENT_EXPIRED',409);
            }
        }
        unset($line); sort($returned,SORT_NUMERIC);
        if ($returned!==$ids) throw new Uc130Error('UC130_QUOTE_SCOPE_MISMATCH',503);
        usort($lines,static fn(array $a,array $b):int=>$a['id_insc']<=>$b['id_insc']);
        // Exercises the single reused pure #1310 validation policy, including
        // bounds, source refs, exact integer money and duplicate memberships.
        \Uc130GroupProposalPreview::build($lines,'v'.$group['commercial_version']);
        return ['base_version'=>$group['commercial_version'],'enrollment_ids'=>$ids,'agreements'=>$agreements,'source_hash'=>$quote['source_hash'],'lines'=>$lines];
    }
    private function previewFor(array $before,array $after,string $version): array
    { return \Uc130MembershipProposalPreview::build($before,$after,$version); }
}
