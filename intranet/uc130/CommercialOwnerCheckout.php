<?php
declare(strict_types=1);
namespace Prisma\Intranet\Uc130;
require_once __DIR__.'/CommercialPaymentHandoff.php';

/** Authenticated Intranet coordination. Existing SIF owner creates every intent.
 * A connection-scoped mutex serializes retries without pretending that INTRA,
 * WEB and SIF participate in one distributed commit. Unknown outcomes reconcile
 * through the same request and the canonical owner's persisted intent reuse.
 */
final class CommercialOwnerCheckout
{
    private CommercialRepository $repository;
    public function __construct(private \PDO $intranet,private \PDO $web,private \PDO $sif,
        private CommercialSources $sources,private CommercialPaymentHandoff $handoffs,
        private \Prisma\Sif\Service\Uc130CourseCheckoutConsumer $consumer,
        private \Prisma\Sif\Service\Uc130BillingConsentService $consents,
        private string $secret,private string $terminal,private array $identity,
        private ?\Prisma\Sif\Service\Uc130CheckoutLaunch $launcher=null)
    {
        if (strlen($secret)<32||!preg_match('/^[0-9]{1,3}$/D',$terminal)) throw new Uc130Error('UC130_OWNER_UNAVAILABLE',503);
        $this->repository=new CommercialRepository($intranet,'WEB',['uc130_owner_checkout_request']);
    }

    public function confirmConsent(string $actor,array $input): array
    {
        if (($input['consent_confirmed']??null)!==true||!is_array($input['billing']??null)||!is_array($input['payer']??null))
            throw new Uc130Error('UC130_FISCAL_CONFIRMATION_REQUIRED');
        return $this->command($actor,$input,'payment_consent',function(array $group)use($actor,$input):array {
            $scope=$this->scope($group,CommercialValue::ids($input['enrollment_ids']??null));
            $description=$this->consents->describeScope($this->intranet,$scope);
            $claims=$scope+['contract'=>'UC130-BILLING-CONSENT-GRANT-V1',
                'scope_hash'=>$description['scope_hash'],'request_id'=>$input['request_id'],
                'actor'=>$actor,'terminal'=>$this->terminal,'expires_at'=>time()+120];
            $grant=\Prisma\Sif\Service\Uc130CourseCheckoutContext::signBillingConsentGrant($claims,$this->secret);
            $result=$this->consents->confirm($this->sif,$this->intranet,$grant,$input['billing'],$input['payer']);
            return ['consent_uuid'=>$result['consent_uuid'],'confirmed_at'=>$result['confirmed_at'],
                'expires_at'=>$result['expires_at'],'enrollment_ids'=>$scope['enrollment_ids'],
                'commercial_version'=>$scope['commercial_version'],'payment_authorized'=>false];
        });
    }

    public function consume(string $actor,array $input): array
    {
        return $this->command($actor,$input,'payment_consume',function(array $group)use($actor,$input):array {
            $handoff=$this->handoffs->export($actor,$group['group_id'],CommercialValue::text($input['handoff_id']??null,36));
            $snapshot=$handoff['snapshot'];$scope=$this->scope($group,$snapshot['enrollment_ids']);
            $bindings=$this->consents->resolveBindings($this->sif,$this->intranet,$scope);
            CommercialPaymentSnapshot::assertFreshRecipient($snapshot,$bindings);
            $requested=$input['requested_cents']??null;
            if($requested!==null) {
                if(!is_array($requested)||$requested===[])throw new Uc130Error('UC130_OWNER_AMOUNT_INVALID');
                foreach($requested as $id=>$amount) {
                    if(!preg_match('/^[1-9][0-9]*$/D',(string)$id)||!in_array((int)$id,$scope['enrollment_ids'],true))throw new Uc130Error('UC130_OWNER_AMOUNT_INVALID');
                    CommercialValue::integer($amount,1);
                }
            }
            $consent=null;foreach($bindings as $binding) {
                $uuid=CommercialValue::text($binding['consent_uuid']??null,36);
                if ($consent!==null&&$consent!==$uuid) throw new Uc130Error('UC130_OWNER_CONSENT_SCOPE',409);
                $consent=$uuid;
            }
            $claims=$scope+[
                'contract'=>'UC130-OWNER-GRANT-V1','handoff_id'=>$handoff['handoff_id'],
                'payload_hash'=>$handoff['payload_hash'],'consent_uuid'=>$consent,'actor'=>$actor,
                'checkout_request_id'=>$input['request_id'],'company_cif_hash'=>$this->companyCifHash($group['company_reference']),
                'terminal'=>$this->terminal,'expires_at'=>time()+120];
            if($requested!==null)$claims['requested_cents']=$requested;
            $grant=\Prisma\Sif\Service\Uc130CourseCheckoutContext::signGrant($claims,$this->secret);
            $owner=$this->consumer->consume($this->sif,$this->web,$this->intranet,$grant);
            if (($owner['handoff_id']??null)!==$handoff['handoff_id']||($owner['payload_hash']??null)!==$handoff['payload_hash'])
                throw new Uc130Error('UC130_OWNER_RECEIPT_MISMATCH',503);
            $uuids=[];foreach($owner['owner_intents']??[] as $result) {
                $id=CommercialValue::integer($result['id_insc']??null,1);
                if(isset($uuids[$id]))throw new Uc130Error('UC130_OWNER_RECEIPT_MISMATCH',503);
                $uuids[$id]=CommercialValue::text($result['uuid_intent']??null,36);
            }
            $ids=array_keys($uuids);sort($ids,SORT_NUMERIC);
            if($ids!==$snapshot['enrollment_ids'])throw new Uc130Error('UC130_OWNER_RECEIPT_MISMATCH',503);
            return $this->verifyReceipt(['handoff_id'=>$handoff['handoff_id'],'group_id'=>$group['group_id'],
                'commercial_version'=>$group['commercial_version'],'payload_hash'=>$handoff['payload_hash'],
                'owner_uuids'=>$uuids,'request_id'=>$input['request_id']],$group);
        });
    }

    public function status(string $actor,string $groupId): array
    {
        $group=$this->authorized($actor,$groupId);$this->assertEconomicAccess($actor);
        $rows=$this->query("SELECT result_json FROM uc130_owner_checkout_request WHERE group_id=? AND operation='payment_consume' AND state='COMMITTED' ORDER BY updated_at DESC LIMIT 50",[$groupId])->fetchAll(\PDO::FETCH_COLUMN);
        $receipts=[];foreach($rows as $json) {
            $result=json_decode($json,true,64,JSON_THROW_ON_ERROR);
            if(isset($receipts[$result['handoff_id']]))continue;
            try {$receipts[$result['handoff_id']]=$this->verifyReceipt($result,$group);}
            catch(\Throwable){$receipts[$result['handoff_id']]=['handoff_id'=>$result['handoff_id'],'state'=>'REVIEW','owner_intents'=>[],'payment_authorized'=>false];}
        }
        return ['enabled'=>true,'handoffs'=>array_values($receipts),'payment_authorized'=>false];
    }

    public function requestStatus(string $actor,string $groupId,string $requestId,string $operation): array
    {
        return $this->locked($groupId,function()use($actor,$groupId,$requestId,$operation):array {
            $this->authorized($actor,$groupId);$this->assertEconomicAccess($actor);
            $row=$this->request($groupId,$requestId);
            if(!$row)return ['state'=>'NOT_FOUND','retry_same_request_id'=>true];
            $this->assertRequest($row,$actor,$operation,null);
            if($row['state']==='COMMITTED') {
                $result=json_decode($row['result_json'],true,64,JSON_THROW_ON_ERROR);
                if($operation==='payment_consume')$result=$this->verifyReceipt($result,$this->repository->group($groupId));
                return ['state'=>'COMMITTED','result'=>$result];
            }
            // The mutex excludes a still-running local command. The SIF owner
            // reuses existing intents after a crash or partial per-line commit.
            return ['state'=>'REVIEW','retry_same_request_id'=>true,'request_id'=>$requestId];
        });
    }

    private function command(string $actor,array $input,string $operation,callable $run): array
    {
        $groupId=CommercialValue::text($input['group_id']??null,36);
        $request=CommercialValue::text($input['request_id']??null,36);
        if(!preg_match('/^[a-f0-9-]{36}$/D',$request))throw new Uc130Error('UC130_REQUEST_INVALID');
        $version=CommercialValue::integer($input['group_version']??null,1);
        $hash=CommercialValue::hash(['operation'=>$operation,'input'=>$input]);
        return $this->locked($groupId,function()use($actor,$input,$operation,$run,$groupId,$request,$version,$hash):array {
            $group=$this->authorized($actor,$groupId);$this->assertEconomicAccess($actor);
            $row=$this->request($groupId,$request);
            if($row){$this->assertRequest($row,$actor,$operation,$hash);
                if($row['state']==='COMMITTED') {
                    $result=json_decode($row['result_json'],true,64,JSON_THROW_ON_ERROR);
                    return $operation==='payment_consume'?$this->verifyReceipt($result,$group):$result;
                }}
            if($group['commercial_version']!==$version)throw new Uc130Error('UC130_HANDOFF_STALE_VERSION',409);
            $this->repository->transaction(function()use($row,$groupId,$request,$actor,$operation,$hash,$input):void {
                if(!$row)$this->query("INSERT INTO uc130_owner_checkout_request(group_id,request_id,actor,operation,command_hash,state,handoff_id) VALUES(?,?,?,?,?,'PROCESSING',?)",[$groupId,$request,$actor,$operation,$hash,$input['handoff_id']??null]);
                else $this->query("UPDATE uc130_owner_checkout_request SET state='PROCESSING' WHERE group_id=? AND request_id=?",[$groupId,$request]);
            });
            try {
                $result=$run($group);$result['request_id']=$request;
                $this->repository->transaction(function()use($groupId,$request,$actor,$operation,$result,$version):void {
                    $this->query("UPDATE uc130_owner_checkout_request SET state='COMMITTED',result_json=? WHERE group_id=? AND request_id=?",[CommercialValue::json($result),$groupId,$request]);
                    $this->repository->audit($groupId,$actor,strtoupper($operation),$version,
                        ['handoff_id'=>$result['handoff_id']??null,'consent_uuid'=>$result['consent_uuid']??null],$request);
                });return $result;
            }catch(\Throwable $error){
                try{$this->query("UPDATE uc130_owner_checkout_request SET state='REVIEW' WHERE group_id=? AND request_id=?",[$groupId,$request]);}catch(\Throwable){}
                throw $error;
            }
        });
    }

    private function verifyReceipt(array $result,array $group): array
    {
        $q=$this->query('SELECT snapshot_json,payload_hash,state FROM uc130_payment_handoff WHERE group_id=? AND handoff_id=?',[$group['group_id'],$result['handoff_id']]);
        $row=$q->fetch(\PDO::FETCH_ASSOC);
        if(!$row||!hash_equals($row['payload_hash'],$result['payload_hash'])||$result['commercial_version']!==$group['commercial_version'])throw new Uc130Error('UC130_OWNER_RECEIPT_MISMATCH',409);
        // Historical owner intents stay visible, but a REVIEW handoff cannot
        // be presented as an actionable, freshly prepared checkout.
        $handoffReview=!in_array($row['state']??null,['QUEUED','ACKNOWLEDGED'],true);
        $snapshot=json_decode($row['snapshot_json'],true,64,JSON_THROW_ON_ERROR);
        if(!hash_equals(CommercialValue::hash($snapshot),$row['payload_hash']))throw new Uc130Error('UC130_OWNER_RECEIPT_MISMATCH',503);
        // A different reviewed handoff may overlap this historical receipt.
        // A read is not an authorization; payment entrypoints lock and recheck.
        $handoffReview=$handoffReview||$this->hasReviewedOverlap($group['group_id'],$snapshot['enrollment_ids']);
        $receipts=[];$uuids=$result['owner_uuids']??[];
        foreach($snapshot['lines'] as $line){$id=$line['id_insc'];$uuid=$uuids[$id]??null;
            if(!is_string($uuid))throw new Uc130Error('UC130_OWNER_RECEIPT_MISMATCH',409);
            $slice=$snapshot;$slice['enrollment_ids']=[$id];$slice['lines']=[$line];$slice['total_cents']=$line['commercial_cents'];
            $q=$this->sif->prepare('SELECT * FROM redsys_payment_intent WHERE UUID_INTENT=?');$q->execute([$uuid]);
            $intent=$q->fetch(\PDO::FETCH_ASSOC);
            if(!$intent)throw new Uc130Error('UC130_OWNER_RECEIPT_MISMATCH',409);
            $proof=CommercialPaymentSnapshot::verifyOwnerIntent($slice,$intent);
            if(($intent['TERMINAL']??null)!==$this->terminal)throw new Uc130Error('UC130_OWNER_RECEIPT_MISMATCH',409);
            if(isset($result['owner_intents'])) {
                $expected=null;foreach($result['owner_intents'] as $previous)if(($previous['id_insc']??null)===$id&&($previous['uuid_intent']??null)===$uuid) {
                    if($expected!==null)throw new Uc130Error('UC130_OWNER_RECEIPT_MISMATCH',409);$expected=$previous;
                }
                if(!is_array($expected)||!is_string($expected['owner_snapshot_hash']??null)
                    ||!hash_equals($expected['owner_snapshot_hash'],$proof['owner_snapshot_hash'])
                    ||!is_string($expected['owner_order_hash']??null)||!hash_equals($expected['owner_order_hash'],$proof['owner_order_hash'])
                    ||($expected['requested_cents']??null)!==$proof['owner_requested_cents'])throw new Uc130Error('UC130_OWNER_RECEIPT_MISMATCH',409);
            }
            $owner=json_decode($intent['SNAPSHOT_JSON'],true,64,JSON_THROW_ON_ERROR);
            if(($owner['uc130_handoff']['handoff_id']??null)!==$result['handoff_id']||($owner['uc130_handoff']['payload_hash']??null)!==$row['payload_hash']
                ||($owner['uc130_handoff']['enrollment_ids']??null)!==$snapshot['enrollment_ids'])throw new Uc130Error('UC130_OWNER_RECEIPT_MISMATCH',409);
            if(($owner['uc130_checkout']['request_id']??null)!==($result['request_id']??null))throw new Uc130Error('UC130_OWNER_RECEIPT_MISMATCH',409);
            $receipts[]=['id_insc'=>$id,'uuid_intent'=>$uuid,'commercial_cents'=>$proof['owner_contract_cents'],
                'requested_cents'=>$proof['owner_requested_cents'],'status'=>$proof['owner_status'],
                'owner_order_hash'=>$proof['owner_order_hash'],'owner_snapshot_hash'=>$proof['owner_snapshot_hash']];
        }
        if(count($uuids)!==count($receipts))throw new Uc130Error('UC130_OWNER_RECEIPT_MISMATCH',409);
        $launchReview=$handoffReview;
        if(!$handoffReview && $this->launcher!==null) {
            try {
                $scope=$this->scope($group,$snapshot['enrollment_ids']);
                $bindings=$this->consents->resolveBindings($this->sif,$this->intranet,$scope);
                CommercialPaymentSnapshot::assertFreshRecipient($snapshot,$bindings);
                $consents=array_unique(array_column($bindings,'consent_uuid'));
                if(count($consents)!==1)throw new Uc130Error('UC130_OWNER_CONSENT_SCOPE',409);
                $grant=\Prisma\Sif\Service\Uc130CourseCheckoutContext::signGrant($scope+[
                    'contract'=>'UC130-OWNER-GRANT-V1','handoff_id'=>$result['handoff_id'],
                    'payload_hash'=>$row['payload_hash'],'consent_uuid'=>reset($consents),
                    'checkout_request_id'=>$result['request_id'],'company_cif_hash'=>$this->companyCifHash($group['company_reference']),
                    'actor'=>$this->identity['actor'],
                    'terminal'=>$this->terminal,'expires_at'=>time()+120],$this->secret);
                $urls=[];foreach($this->launcher->mint($this->sif,$this->intranet,$grant) as $launch)$urls[$launch['uuid_intent']]=$launch;
                foreach($receipts as &$receipt)if(isset($urls[$receipt['uuid_intent']])) {
                    $receipt['launch_url']=$urls[$receipt['uuid_intent']]['launch_url'];
                    $receipt['launch_expires_at']=$urls[$receipt['uuid_intent']]['expires_at'];
                }unset($receipt);
            }catch(\Throwable){$launchReview=true;}
        }
        $receipt=['handoff_id'=>$result['handoff_id'],'group_id'=>$group['group_id'],'commercial_version'=>$group['commercial_version'],
            'payload_hash'=>$row['payload_hash'],'owner_uuids'=>$uuids,'owner_intents'=>$receipts,
            'state'=>$handoffReview?'REVIEW':'OWNER_PREPARED','owner_snapshot_consumed'=>true,'launch_review_required'=>$launchReview,'payment_authorized'=>false];
        if(isset($result['request_id']))$receipt['request_id']=$result['request_id'];return $receipt;
    }
    /** Read-only incident indicator; the SIF owner and PAY enforce locking
     * REVIEW guards separately before any economic operation. */
    private function hasReviewedOverlap(string $groupId,array $ids): bool
    {
        $rows=$this->query("SELECT group_id,commercial_version,payload_hash,snapshot_json FROM uc130_payment_handoff WHERE group_id=? AND state='REVIEW'",[$groupId])->fetchAll(\PDO::FETCH_ASSOC);
        foreach($rows as $review) {
            try {$snapshot=json_decode($review['snapshot_json'],true,64,JSON_THROW_ON_ERROR);}
            catch(\Throwable) { return true; }
            $selected=is_array($snapshot)?($snapshot['enrollment_ids']??null):null;
            if(!is_array($snapshot)||($snapshot['group_id']??null)!==$groupId
                ||($snapshot['commercial_version']??null)!==(int)($review['commercial_version']??0)
                ||!is_string($review['payload_hash']??null)
                ||!hash_equals($review['payload_hash'],CommercialValue::hash($snapshot))
                ||!is_array($selected)||!array_is_list($selected)||$selected===[]||count($selected)>200) return true;
            foreach($selected as $id) if(!is_int($id)||$id<1) return true;
            $ordered=$selected;sort($ordered,SORT_NUMERIC);
            if($ordered!==$selected||count(array_unique($selected))!==count($selected))return true;
            if(array_intersect($ids,$selected)!==[])return true;
        }
        return false;
    }
    private function scope(array $group,array $ids):array
    {return ['group_id'=>$group['group_id'],'commercial_version'=>$group['commercial_version'],'company_reference'=>$group['company_reference'],'enrollment_ids'=>$ids];}
    private function companyCifHash(string $company):string
    {
        $rows=$this->query('SELECT CIF FROM entitats WHERE ID=? LIMIT 2',[$company])->fetchAll(\PDO::FETCH_COLUMN);
        if(count($rows)!==1||!is_string($rows[0]))throw new Uc130Error('UC130_COMPANY_UNVERIFIED',503);
        $cif=strtoupper((string)preg_replace('/[\s.\-]+/u','',$rows[0]));
        if($cif==='')throw new Uc130Error('UC130_COMPANY_UNVERIFIED',503);return hash('sha256',$cif);
    }
    private function authorized(string $actor,string $groupId):array
    {$g=$this->repository->group($groupId);$this->sources->assertCompanyAccess($actor,$g['company_reference']);return $g;}
    private function assertEconomicAccess(string $actor):void
    {
        if(($this->identity['authorized']??false)!==true||($this->identity['actor']??null)!==$actor)throw new Uc130Error('UC130_ECONOMIC_FORBIDDEN',403);
        $users=$this->query('SELECT ROLS FROM usuaris WHERE USUARI=? LIMIT 2',[$actor])->fetchAll(\PDO::FETCH_COLUMN);
        $acl=$this->query('SELECT ROLS_VISUALITZAR,ROLS_EDITAR FROM apartats WHERE URL=? LIMIT 2',['/alumnes/pagaments/'])->fetchAll(\PDO::FETCH_ASSOC);
        if(count($users)!==1||count($acl)!==1)throw new Uc130Error('UC130_ECONOMIC_FORBIDDEN',403);
        $roles=explode('|',(string)$users[0]);
        foreach(['ROLS_VISUALITZAR','ROLS_EDITAR'] as $field)if(!is_string($acl[0][$field])||trim($acl[0][$field])===''||array_intersect($roles,explode('|',$acl[0][$field]))===[])throw new Uc130Error('UC130_ECONOMIC_FORBIDDEN',403);
    }
    private function request(string $group,string $request):array|false
    {return $this->query('SELECT * FROM uc130_owner_checkout_request WHERE group_id=? AND request_id=?',[$group,$request])->fetch(\PDO::FETCH_ASSOC);}
    private function assertRequest(array $row,string $actor,string $operation,?string $hash):void
    {if(!hash_equals($row['actor'],$actor)||!hash_equals($row['operation'],$operation)||($hash!==null&&!hash_equals($row['command_hash'],$hash)))throw new Uc130Error('UC130_REQUEST_PAYLOAD_CONFLICT',409);}
    private function locked(string $group,callable $operation):mixed
    {
        $name='uc130:owner:'.hash('sha256',$group);
        // MySQL lock names have a 64-byte limit.
        $name=substr($name,0,64);
        if((int)$this->query('SELECT GET_LOCK(?,8)',[$name])->fetchColumn()!==1)throw new Uc130Error('UC130_OWNER_BUSY',503);
        $result=null;$error=null;
        try{$result=$operation();}catch(\Throwable $caught){$error=$caught;}
        try{if((int)$this->query('SELECT RELEASE_LOCK(?)',[$name])->fetchColumn()!==1)throw new \RuntimeException('release');}
        catch(\Throwable){if($error===null)throw new Uc130Error('UC130_OWNER_COMMIT_UNKNOWN',503);}
        if($error!==null)throw $error;return $result;
    }
    private function query(string $sql,array $args=[]):\PDOStatement
    {$q=$this->intranet->prepare($sql);$q->execute($args);return $q;}
}
