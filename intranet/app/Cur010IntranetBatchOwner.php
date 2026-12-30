<?php
declare(strict_types=1);
require_once __DIR__.'/CourseCancellationBatchExecutor.php';
require_once __DIR__.'/CourseCancellationImpactReader.php';
require_once __DIR__.'/CourseCancellationChildFacts.php';
require_once __DIR__.'/CourseCancellationAcademicEffects.php';
require_once __DIR__.'/CourseCancellationNoticeHandoff.php';
require_once __DIR__.'/Cur010IntranetEconomicPort.php';
require_once __DIR__.'/IntranetEnrollmentPaymentReader.php';

/** The actual batch workflow lives here. PAY receives only the typed
 * economic/linked lifecycle receipt operations, never a browser command,
 * academic writer, Moodle call, template, envelope or SMTP credential. */
final class Cur010IntranetBatchOwner implements CourseCancellationBatchOwner
{
    private ?array $manifest=null;
    private ?array $root=null;
    public function __construct(private PDO $web,private Cur010IntranetEconomicPort $pay,private object $intranet,
        private Usuari $user,private SifInternalApiClient $client,private bool $resume) {}
    private function guard():bool {return $this->manifest!==null&&$this->pay->admitted();}
    private function need(bool $ok):void {if (!$ok) throw new DomainException('CUR010_INTRA_SCOPE',409);}
    private function identity(array $m):void {$this->need($this->guard()&&$this->manifest===$m);}
    private static function uuid():string
    {$b=random_bytes(16);$b[6]=chr(ord($b[6])&15|64);$b[8]=chr(ord($b[8])&63|128);return vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split(bin2hex($b),4));}
    private static function request(array $m,array $c):string
    {return 'CANCEL-'.substr(hash('sha256','CUR010:UC006:'.$m['event_uuid'].':'.$c['child_key']),0,32);}
    /** The root is the committed PAY HMAC open result, never POST or a
     * reconstruction from WEB. Its immutable bindings survive recovery. */
    public static function validateOriginalRoot(array $root):void
    {
        $m=$root['manifest']??null;$requests=$root['baixa_requests']??null;
        $valid=is_array($m)&&is_array($requests)&&is_array($m['children']??null)
            &&array_is_list($m['children'])&&count($requests)===count($m['children'])
            &&is_string($m['operation_id']??null)&&is_string($m['event_uuid']??null)
            &&is_string($m['digest']??null);
        if (!$valid) throw new DomainException('CUR010_CHILD_BINDING_UNVERIFIED',409);
        $unsigned=$m;unset($unsigned['digest']);
        if (!hash_equals($m['digest'],hash('sha256',json_encode($unsigned,JSON_THROW_ON_ERROR))))
            throw new DomainException('CUR010_CHILD_BINDING_UNVERIFIED',409);
        $last=0;
        foreach ($m['children'] as $c) {
            $id=$c['enrollment_id']??null;
            if (!is_int($id)||$id<=$last||($c['original_state']??null)!=='0'
                ||($c['child_key']??null)!==CourseCancellationPreview::childKey($m['operation_id'],$id)
                ||($requests[$id]??null)!==self::request($m,$c))
                throw new DomainException('CUR010_CHILD_BINDING_UNVERIFIED',409);
            $last=$id;
        }
    }

    /** Pure selection of the exact persisted ordinary child. A specialist
     * cannot enter UC006 through this reader. No missing key is synthesized. */
    public static function ordinaryChildHandoff(array $root,int $id,string $actor):array
    {
        $m=$root['manifest']??null;
        if (is_array($m)&&($m['actor']??null)===$actor&&is_array($m['children']??null))
            foreach ($m['children'] as $c) {
                if (($c['enrollment_id']??null)!==$id||($c['commercial_owner']??'ORDINARY')!=='ORDINARY') continue;
                $request=$root['baixa_requests'][$id]??null;
                if (is_string($request)&&$request===self::request($m,$c))
                    return ['manifest'=>$m,'child_key'=>$c['child_key'],'baixa_request'=>$request];
            }
        throw new DomainException('CUR010_CHILD_BINDING_UNVERIFIED',409);
    }

    /** Called only by the canonical child coordinator, after fresh PAY
     * ordinary facts. No second HTTP read inside a locked WEB transaction. */
    public function readOrdinaryChild(int $id,string $actor):array
    {
        if (!$this->guard()||$this->root===null||$this->root['manifest']!==$this->manifest)
            throw new DomainException('CUR010_CHILD_BINDING_UNVERIFIED',409);
        $handoff=self::ordinaryChildHandoff($this->root,$id,$actor);
        if (!$this->childFence(IntranetCancellationCommand::batchBinding($handoff,$id,$actor),$id,$actor))
            throw new DomainException('CUR010_CHILD_BINDING_UNVERIFIED',409);
        return $handoff;
    }

    public function previewSource(array $command):array
    {
        $e=IntranetCourseStateManager::edition($command['edition']);
        return (new CourseCancellationImpactReader($this->web))->source((int)$e['any'],$e['mes'],$e['curs']);
    }
    public function withOperation(array $command,string $requestId,string $fingerprint,Closure $run):array
    {
        [$actor,$roles]=SifAuthenticatedActor::fromUser($this->user);
        $this->need($actor===$command['actor']&&$this->manifest===null);
        return $this->pay->cancellation(function(?array $existing)use($command,$requestId,$fingerprint,$run,$actor,$roles):array {
            $candidate=null;
            if ($existing===null) {
                $source=$this->previewSource($command);
                $candidate=CourseCancellationBatchPlan::freezeConfirmed($command,$requestId,self::uuid(),$source);
                // Reject unqualified specialist owners before a durable root
                // or any academic mutation, not half way through a batch.
                $ordinary=false;
                foreach ($candidate['manifest']['children'] as $c) {
                    $owner=$c['commercial_owner']??'ORDINARY';
                    if ($owner==='ORDINARY') {$ordinary=true;continue;}
                    if (!in_array($owner,['PACK','GRUP','USOC','REGAL'],true)) {
                        $reason=match($owner) {
                            'AMBIGUOUS_COMMERCIAL_OWNER'=>'CUR010_OWNER_AMBIGUOUS',
                            'SHARED_RECEIPT_REVIEW'=>'CUR010_OWNER_SHARED_RECEIPT',
                            'CERTIFICATE_REVIEW'=>'CUR010_OWNER_CERTIFICATE',
                            default=>'CUR010_OWNER_UNVERIFIED',
                        };
                        throw new DomainException($reason,409);
                    }
                }
                if ($candidate['manifest']['children']!==[]) {
                    if ($ordinary&&!IntranetCancellationCommand::enabled())
                        throw new DomainException('CUR010_OWNER_UC006_DISABLED',409);
                    foreach ($source['enrollments'] as $row)
                        if ($row['state']==='0'&&($row['commercial_owner']??'ORDINARY')==='ORDINARY'&&($row['web_paid_cents']??0)>0&&getenv('INTRA_CANCELLATION_2008_PAID')!=='1')
                            throw new DomainException('CUR010_OWNER_UC006_PAID_DISABLED',409);
                    // PAY-owned release conditions are verified in PAY, not
                    // copied into INTRA's runtime-secrets. This is pre-root
                    // and still requires the existing FAC044 route ACL.
                    $owners=array_values(array_unique(array_map(static fn(array $c):string=>$c['commercial_owner']??'ORDINARY',$candidate['manifest']['children'])));
                    if (($this->pay->call('child_ready',['owners'=>$owners])['ready']??null)!==true)
                        throw new DomainException('CUR010_CHILD_OWNER_UNAVAILABLE',409);
                }
            }
            $opened=$this->pay->call('open',['candidate'=>$candidate,'previous'=>$command['from'],
                'fingerprint'=>$fingerprint,'resume'=>$this->resume]);
            if (isset($opened['status'])) return $opened; // original terminal ACK
            try {
                $root=$opened['root']??null;
                if (!is_array($root)) throw new DomainException('CUR010_CHILD_BINDING_UNVERIFIED',409);
                self::validateOriginalRoot($root);
                $this->root=$root;$this->manifest=$root['manifest'];
                $this->need($this->guard());
                $m=$this->manifest;$result=$run($m);
                if (($result['status']??null)==='ACADEMIC_COMPLETED_ECONOMIC_DECISIONS_SEPARATE')
                    return $this->pay->call('terminal',['proof'=>CourseCancellationBatchPlan::terminalEvidence($m,$this->facts($m))]);
                return $result;
            } finally {$this->manifest=null;$this->root=null;}
        },$this->resume);
    }
    public function childFence(array $binding,int $id,string $actor):bool
    {
        if (!$this->guard()||$this->root===null||$this->root['manifest']!==$this->manifest||$this->manifest['actor']!==$actor) return false;
        $m=$this->manifest;
        foreach ($m['children'] as $c) if ($c['enrollment_id']===$id&&($c['commercial_owner']??'ORDINARY')==='ORDINARY'
            &&($this->root['baixa_requests'][$id]??null)===self::request($m,$c))
            return $binding===['operation_id'=>$m['operation_id'],'event_uuid'=>$m['event_uuid'],'manifest_digest'=>$m['digest'],
                'edition_id'=>$m['edition_id'],'child_key'=>$c['child_key'],'baixa_request'=>$this->root['baixa_requests'][$id]];
        return false;
    }
    public function ordinaryCommandContext():array
    {
        $this->need($this->guard()&&$this->root!==null);
        return $this->pay->ordinaryCommandContext();
    }
    /** Reconcile the original UC006 receipt on PAY's CUR010 owner, not the
     * standalone FAC044 projection route with a second provisioned fence. */
    public function reconcileOrdinaryChild(int $id,string $actor,string $name):array
    {
        $h=$this->readOrdinaryChild($id,$actor);
        $scope=$this->pay->call('ordinary_fac044_scope',['id'=>$id]);
        $this->need(($scope['enrollment_id']??null)===$id&&isset($scope['members'][$id]));
        $result=null;
        $this->pay->withCommercial($scope,function()use($id,$name,&$result):void {
            $result=$this->pay->call('ordinary_fac044',['id'=>$id,'name'=>$name]);
        });
        $this->need(is_array($result)&&($result['recorded']??null)===true
            &&$this->readOrdinaryChild($id,$actor)===$h);
        return $result;
    }
    public function readOrdinaryPaymentMethods(int $id,string $actor):array
    {
        $h=$this->readOrdinaryChild($id,$actor);
        $binding=IntranetCancellationCommand::batchBinding($h,$id,$actor);
        $r=$this->pay->call('ordinary_payment_methods',['id'=>$id]);
        if (($r['binding']??null)!==$binding||!$this->childFence($binding,$id,$actor))
            throw new DomainException('CUR010_CHILD_BINDING_UNVERIFIED',409);
        return SifInternalApiClient::withdrawalMethodProjection($r+['_http_status'=>200],$id);
    }
    private function method(int $id):?string
    {
        try {$e=$this->readOrdinaryPaymentMethods($id,$this->manifest['actor']);}
        catch (RuntimeException|DomainException) {return null;}
        return self::noticeMethodLabel($e);
    }
    /** The same four verified methods used by UC006, not the student-search route. */
    public static function noticeMethodLabel(array $e):?string
    {
        $labels=['TPV'=>'targeta de dèbit o crèdit','Transferència'=>'transferència bancària',
            'Manual'=>'pagament manual','Compensació'=>'compensació'];
        if (($e['review']??null)!==[]||!is_array($e['matched']??null)||$e['matched']===[]) return null;
        foreach ($e['matched'] as $method) if (!is_string($method)||!isset($labels[$method])) return null;
        return implode(' i ',array_map(static fn(string $method):string=>$labels[$method],$e['matched']));
    }
    private function ordinary(array $m,array $c,array $p,array $progress):array
    {
        $id=$c['enrollment_id'];$binding=self::ordinaryChildHandoff($this->root,$id,$m['actor']);
        $this->need($this->guard()&&IntranetCancellationCommand::readBatchProgress($this->web,$binding,$id,$m['actor'])===$progress);
        $phase=$progress['job']['phase']??null;
        $this->need(($p['case_exists']??false)===false||$progress['job']!==null);
        if ($phase==='COMPLETE') {
            $this->need(is_array($p['verified']??null));
            $f=CourseCancellationChildFacts::committed($m,$c,$p['verified'],$p['ack'],$progress,
                $progress['intent']['paid']===0?'':$this->method($id));
            if ($f['reservation']==='RESERVED') $f['decision_pending']=$p['decision_pending'];
            return $f;
        }
        $this->need(($p['ack']??null)===null);
        $pay=($p['pay']??null)==='VERIFIED'&&($progress['source_current']===true||$progress['job']!==null)?'VERIFIED':'UNKNOWN';
        $case=($p['case_exists']??false)===true;
        $handoff=!$case&&($phase===null||($phase==='PREPARING'&&$progress['source_current']===true))?'NOT_STARTED':
            ($case&&in_array($phase,['READY','REVIEW','APPLYING','ACADEMIC','BLOCKING_PAY','MOODLE_REVIEW'],true)?'VERIFIED':'UNKNOWN');
        return $c+['pay'=>$pay,'handoff'=>$handoff,'academic'=>$progress['row']['state']==='0'?'NOT_STARTED':'UNKNOWN','reservation'=>'UNKNOWN'];
    }
    /** Exact state-0 set difference; completed, changed-course and D rows
     * are not added to the original root. A new active row is not a child. */
    public static function pendingOutsideManifest(array $m,array $pendingIds):array
    {
        $known=array_column($m['children'],'enrollment_id');
        $ids=[];
        foreach ($pendingIds as $id) {
            if ((!is_int($id)&&!is_string($id))||!preg_match('/^[1-9][0-9]*$/D',(string)$id)
                || (string)(int)$id!==(string)$id||in_array((int)$id,$ids,true))
                throw new DomainException('CUR010_ROSTER_CHANGED',409);
            $ids[]=(int)$id;
        }
        $extra=array_values(array_diff($ids,$known));sort($extra,SORT_NUMERIC);
        return $extra;
    }

    /** Only exact original rows are reported. This WEB observation is
     * independent of UC006/PAY receipts and is never authority to progress. */
    public static function originalWebStates(array $m,array $rows):array
    {
        $known=array_fill_keys(array_column($m['children'],'enrollment_id'),true);$states=[];$seen=[];
        foreach ($rows as $row) {
            $id=$row['ID']??null;$state=$row['state']??null;
            if ((!is_int($id)&&!is_string($id))||!preg_match('/^[1-9][0-9]*$/D',(string)$id)
                || (string)(int)$id!==(string)$id||isset($seen[(int)$id])||!in_array($state,['0','X'],true))
                throw new DomainException('CUR010_ROSTER_CHANGED',409);
            $id=(int)$id;$seen[$id]=true;
            if (isset($known[$id])) $states[$id]=$state;
        }
        ksort($states,SORT_NUMERIC);return $states;
    }

    /** Only child-local semantic refusals may leave a hole in the facts.
     * Transport, SQL, ACL, lease and root-identity failures stop the request. */
    public static function isolatableChildRead(Throwable $e):bool
    {
        if ($e instanceof Cur010RootPayFailure) {
            if ($e->payHttp!==409) return false;
            if (in_array($e->getMessage(),['CUR010_NATIVE_SOURCE_REVIEW','CUR010_NATIVE_APPROVAL_REVIEW',
                'CUR010_NATIVE_ACADEMIC_REVIEW','CUR010_NATIVE_SCOPE_REVIEW','CUR010_NATIVE_ACK_REVIEW','CUR010_NATIVE_PAYMENT_REVIEW'],true))
                return in_array($e->payAction,['specialist_facts','specialist_batch'],true);
            return in_array($e->payAction,['ordinary','ordinary_batch','specialist_facts','specialist_batch'],true)
                && in_array($e->getMessage(),['CUR010_ECONOMIC_SCOPE','CUR010_FAC044_EVIDENCE_REVIEW','CUR010_CHILD_OWNER_UNAVAILABLE'],true);
        }
        return $e instanceof IntranetCancellationValidation
            || ($e instanceof DomainException && in_array($e->getMessage(),[
                'CUR010 original committed child differs','CUR010 FAC044 receipt differs from original UC006',
                'CUR010_INTRA_SCOPE'],true));
    }

    private function childReadDiagnostic(array $m,int $id,Throwable $e):array
    {
        if (!self::isolatableChildRead($e)) throw $e;
        // A scope error is only isolatable after re-verifying the original lease.
        $this->identity($m);
        $d=['reference'=>Cur010CommandDiagnostics::log($e,$m['operation_id'],'OWNER_CHILD_FACTS',409,$id,'OWNER_LOOKUP_CHILD'),
            'stage'=>'OWNER_CHILD_FACTS','reason'=>Cur010CommandDiagnostics::classify($e),'enrollment_id'=>$id,'action'=>'OWNER_LOOKUP_CHILD'];
        $source=Cur010CommandDiagnostics::source($e);
        if ($source!==null) $d['source']=$source;
        if ($e instanceof Cur010RootPayFailure) {$d['pay_action']=$e->payAction;$d['pay_http']=$e->payHttp;}
        return $d;
    }

    public function facts(array $m):array
    {
        $this->identity($m);$children=[];$reviews=[];
        $q=$this->web->prepare("SELECT ID, `INSC CURS` AS state FROM inscripcions WHERE `ANY`=? AND MES=? AND CURS=? AND `INSC CURS` IN ('0','X') ORDER BY ID");
        $this->need($q!==false&&$q->execute([$m['year'],$m['month'],$m['course_code']]));
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        $extra=self::pendingOutsideManifest($m,array_column(array_filter($rows,static fn(array $r):bool=>$r['state']==='0'),'ID'));
        // Prove membership separately from the child journal and PAY facts.
        $webStates=self::originalWebStates($m,$rows);
        $originalVerified=count($webStates)===count($m['children']);
        try {
            $progress=[];$special=false;
            foreach ($m['children'] as $c) {
                $id=$c['enrollment_id'];$owner=$c['commercial_owner']??'ORDINARY';
                if ($owner==='ORDINARY') {
                    // Binding validation is global, outside the recovery catch.
                    $binding=self::ordinaryChildHandoff($this->root,$id,$m['actor']);
                    try {$progress[$id]=IntranetCancellationCommand::readBatchProgress($this->web,$binding,$id,$m['actor']);}
                    catch (Throwable $e) {$reviews[$id]=$this->childReadDiagnostic($m,$id,$e);}
                } elseif (in_array($owner,['PACK','GRUP','USOC','REGAL'],true)) $special=true;
            }
            $economics=null;
            if ($reviews===[]) {
                try {
                    $economics=$this->pay->call($special?'specialist_batch':'ordinary_batch')['children']??null;
                    $this->need(is_array($economics)&&count($economics)===count($m['children']));
                } catch (Cur010RootPayFailure $e) {
                    if (!self::isolatableChildRead($e)) throw $e;
                    $this->identity($m);$economics=null;
                }
            }
            foreach ($m['children'] as $c) {
                $id=$c['enrollment_id'];$owner=$c['commercial_owner']??'ORDINARY';
                if (isset($reviews[$id])) continue;
                try {
                    if ($economics!==null) {
                        $p=$economics[$id]??null;
                        // A malformed batch envelope is not a child review.
                        if (!is_array($p)) throw new DomainException('CUR010_CHILD_BINDING_UNVERIFIED',409);
                    } elseif ($owner==='ORDINARY') $p=$this->pay->call('ordinary',['id'=>$id]);
                    elseif (in_array($owner,['PACK','GRUP','USOC','REGAL'],true)) $p=$this->pay->call('specialist_facts',['id'=>$id]);
                    else $p=$c+['specialist'=>$owner,'pay'=>'UNKNOWN','handoff'=>'UNKNOWN','academic'=>'UNKNOWN','reservation'=>'UNKNOWN'];
                    $children[$id]=$owner==='ORDINARY'?$this->ordinary($m,$c,$p,$progress[$id]):$p;
                    if ($owner==='ORDINARY'&&($children[$id]['pay']??null)!=='VERIFIED') {
                        $reason=$p['pay_review_reason']??(($p['pay']??null)==='VERIFIED'?'CUR010_UC006_REVIEW_PAY_IDENTITY':'CUR010_UC006_REVIEW_PAY_UNAVAILABLE');
                        if (!in_array($reason,['CUR010_UC006_REVIEW_LINK_BLOCKED','CUR010_UC006_REVIEW_PAY_UNAVAILABLE',
                            'CUR010_UC006_REVIEW_PAY_IDENTITY','CUR010_UC006_REVIEW_PAY_PENDING'],true))
                            $reason='CUR010_UC006_REVIEW_PAY_UNAVAILABLE';
                        $e=new DomainException($reason,409);
                        $reviews[$id]=['reference'=>Cur010CommandDiagnostics::log($e,$m['operation_id'],'OWNER_CHILD_FACTS',409,$id,'OWNER_RECOVER_PAY_FENCE'),
                            'stage'=>'OWNER_CHILD_FACTS','reason'=>$reason,'enrollment_id'=>$id,'action'=>'OWNER_RECOVER_PAY_FENCE'];
                    }
                } catch (Throwable $e) {$reviews[$id]=$this->childReadDiagnostic($m,$id,$e);}
            }
            $edition=$this->pay->call('edition_facts');$mail=['notifications'=>'NOT_STARTED'];
            if ($edition['edition_commit']==='COMMITTED') {
                if ($extra!==[]) {
                    // A durable PAY receipt is not a fresh WEB snapshot in the
                    // presence of newly active rows. Preserve the receipt, do not
                    // progress notices or acknowledge terminal completion.
                    $edition['edition_commit']='UNKNOWN';
                    $mail=['notifications'=>'UNKNOWN'];
                } else {
                    $this->need(CourseCancellationAcademicEffects::committedSnapshot($this->web,$m)===$edition['web_snapshot']);
                    $mail=$this->pay->call('notice_facts');
                }
            }
            $facts=['operation_id'=>$m['operation_id'],'event_uuid'=>$m['event_uuid'],'manifest_digest'=>$m['digest'],
                'owner_protocol_verified'=>true,'roster_verified'=>$extra===[]&&$originalVerified,'original_roster_verified'=>$originalVerified,
                'original_web_states'=>$webStates,
                'roster_extra_pending'=>$extra,'edition_fence'=>'VERIFIED','children'=>$children]+$edition+$mail;
            $facts['summary']=$this->pay->call('summary',['facts'=>$facts]);
            $facts['child_fact_diagnostics']=$reviews;
            $this->identity($m);return $facts;
        } catch (Throwable $e) {throw new CourseCancellationFactsReadFailure($extra,$e);}
    }
    public function step(array $m,array $action):void
    {
        $this->identity($m);$facts=$this->facts($m);$next=CourseCancellationBatchPlan::next($m,$facts);
        $this->need($next['action']==='CHILDREN_PENDING'?in_array($action,$next['pending'],true):$action===$next);
        switch ($action['action']) {
        case 'OWNER_ADVANCE_SPECIALIST':
            $id=$action['enrollment_id'];$scope=$this->pay->call('specialist_scope',['id'=>$id]);
            $this->pay->withCommercial($scope,function()use($id,$scope,$action):void {
                $a=['id'=>$id,'proof_hash'=>$action['proof_hash']];
                if ($action['phase']==='ECONOMIC_READY') $this->pay->call('specialist_approve',$a);
                elseif ($action['phase']==='FAC044_READY') $this->pay->call('specialist_fac044',$a);
                elseif ($action['phase']==='ACADEMIC_READY') {
                    require_once __DIR__.'/Cur010NativeAcademicWriter.php';
                    $approval=$this->pay->call('specialist_academic_approval',$a);
                    $this->need(($approval['binding']['enrollment_id']??null)===$id&&($approval['binding']['owner']??null)===$action['owner']
                        &&$approval['scope']===$scope);
                    $academic=Cur010NativeAcademicWriter::apply($this->web,$approval,$scope,fn()=>$this->guard());
                    $this->pay->call('specialist_academic_ack',['id'=>$id,'decision_hash'=>$approval['decision_hash'],'academic'=>$academic]);
                } else throw new DomainException('CUR010_SPECIALIST_PHASE',409);
            });
            break;
        case 'OWNER_FINALIZE_ACADEMIC_EDITION':
            // Detect deterministic WEB failures before leaving a durable PAY PREPARE.
            $this->need($this->guard()&&$this->web->beginTransaction());
            try {
                CourseCancellationAcademicEffects::stageFromManifest($this->web,$m,fn()=>$this->guard()?$facts:[],true);
                $this->need($this->guard()&&$this->web->rollBack());
            } catch (Throwable $e) {if ($this->web->inTransaction()) $this->web->rollBack();throw $e;}
            $prepare=$this->pay->call('edition_prepare');
            // No HTTP or remote writer while WEB rows are locked. The
            // fresh, durable child ACKs and original continuous lease are
            // verified by PAY immediately before the local transaction.
            $this->need($this->guard()&&$this->web->beginTransaction());
            try {
                CourseCancellationAcademicEffects::stageFromManifest($this->web,$m,fn()=>$this->guard()?$facts:[]);
                $snapshot=CourseCancellationAcademicEffects::committedSnapshot($this->web,$m);
                $this->need($this->guard()&&$this->web->commit());
            } catch (Throwable $e) {if ($this->web->inTransaction()) $this->web->rollBack();throw $e;}
            $this->need($this->guard()&&CourseCancellationAcademicEffects::committedSnapshot($this->web,$m)===$snapshot);
            $ack=['prepare'=>$prepare['uuid'],'snapshot'=>$snapshot];
            try {$this->pay->call('edition_ack',$ack);}
            catch (Throwable $failure) {
                // Same live request observed WEB COMMIT and retained the lease.
                // Re-read durable ACK; if missing, only repeat the idempotent
                // receipt operation, never the WEB writer or an uncertain commit.
                if (!$this->guard()||$this->web->inTransaction()
                    ||CourseCancellationAcademicEffects::committedSnapshot($this->web,$m)!==$snapshot) throw $failure;
                $actual=$this->pay->call('edition_facts');
                if ($actual['edition_commit']==='COMMITTED') {
                    $this->need($actual['web_snapshot']===$snapshot);
                } elseif ($actual['edition_commit']==='UNKNOWN') {
                    $this->pay->call('edition_ack',$ack);
                } else throw $failure;
            }
            break;
        case 'OWNER_STAGE_SHARED_NOTICES':
            $communication=IntranetCourseStateManager::communicationOwner($this->intranet);
            $facts['notice_contacts']=$this->pay->call('notice_contacts')['contacts'];
            $prepared=CourseCancellationNoticeHandoff::prepareFromWeb($this->web,$m,$facts,$communication,$this->user,fn()=>$this->guard());
            $this->pay->call('notice_stage',['intents'=>CourseCancellationNoticeHandoff::outboxPlan($m,$prepared)]);
            break;
        case 'OWNER_RECOVER_NOTICES':
            require_once __DIR__.'/MailConfig.php';
            if (MailConfig::tpvIncidentQaRecipient()===null) break;
            $next=$this->pay->call('notice_next')['pending'];
            if ($next===null) break;
            $communication=IntranetCourseStateManager::communicationOwner($this->intranet);
            require_once __DIR__.'/MailSMTPComvive.php';
            if (isset($next['seal']['audience'])) {
                $scope=$this->pay->call('notice_contacts');
                $this->need($scope['audience']===$next['seal']['audience']);
                $facts['notice_contacts']=$scope['contacts'];
            }
            $pending=CourseCancellationNoticeHandoff::pendingEnvelope($this->web,$m,array_replace($facts,$next['facts']),$next['seal'],
                $next['intent']['key'],$communication,$this->user,fn()=>$this->guard());
            $this->need($pending['intent']===$next['intent']);
            $i=$pending['intent'];$e=$pending['envelope'];
            $send=MailSMTPComvive::prepareQaTransport($e,$communication);
            if ($send===null) throw new DomainException('CUR010_NOTICE_TRANSPORT_UNAVAILABLE',409);
            $this->need($this->guard());
            $a=array_intersect_key($i,array_flip(['key','recipient_hash','envelope_hash']));
            $claim=$this->pay->call('notice_claim',$a);
            if (($claim['should_send']??false)!==true) break;
            if (!$this->guard()||$send()!=='qa') throw new DomainException('CUR010_NOTICE_DELIVERY_UNCERTAIN',409);
            $ack=$a+['attempt'=>$claim['uuid_delivery_attempt']];
            try {
                $this->pay->call('notice_complete',$ack);
            } catch (Throwable $failure) {
                // SMTP has positively accepted this exact attempt. Recover only
                // the durable ACK; never repeat SMTP, even on a lost response.
                if (!$this->guard()) throw $failure;
                $actual=$this->pay->call('notice_facts');
                if (($actual['messages'][$i['key']]??null)!=='QA') {
                    if (($actual['messages'][$i['key']]??null)!=='REVIEW') throw $failure;
                    $this->pay->call('notice_complete',$ack);
                }
            }
            break;
        case 'OWNER_RECOVER_EDITION_COMMIT':
            // A durable PREPARE is never permission to replay WEB. Reconcile
            // only the exact full post-state, independently read again by PAY.
            $prepare=$facts['edition_prepare_ref']??null;
            if (($facts['edition_commit']??null)!=='UNKNOWN'||!is_string($prepare)
                || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$prepare)
                ||$this->web->inTransaction()) throw new DomainException('CUR010_EDITION_PREPARE_REVIEW',409);
            $snapshot=CourseCancellationAcademicEffects::committedSnapshot($this->web,$m);
            $this->identity($m);
            $this->pay->call('edition_ack',['prepare'=>$prepare,'snapshot'=>$snapshot]);
            break;
        case 'OWNER_LOOKUP_CHILD':
        case 'OWNER_PREPARE_PAY_FENCE':
        case 'OWNER_RECOVER_PAY_FENCE':
            // Only independent readback; never repeat an unknown effect.
            break;
        default: throw new DomainException('CUR010_UNQUALIFIED_STEP',409);
        }
        $this->identity($m);
    }
}
