<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC090 per-owner verified mandate and authenticated customer choice.
 * It never authorizes a financial effect or infers one from an F1/receipt.
 * Caller owns the SIF transaction and enrollment FLOW mutex.
 */
final class LateDiscountFamilyPayerChoiceJournal
{
    private const TERMS_VERSION = 'UC090_PAYER_CHOICE_V1';

    public static function caseId(string $request, string $payer): string
    {
        LateDiscountFamilyData::uuid($request);
        self::payer($payer);
        return 'UC090.FAMILY.'.hash('sha256', $request.'|'.$payer);
    }

    /** Staff only, after a case grant and immutable family owner capture. */
    public function open(\PDO $db, array $intake, string $approvalId, array $slice,
        LateDiscountPayerIdentity $identity, DiscountEvidencePrivateStorage $storage,
        array $evidence, string $staffActor): array
    {
        LateDiscountFamilyData::transaction($db);
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || getenv('SIF_UC090_FAMILY_PAYER_CONSENT_DEV_ENABLED') !== '1'
            || ($slice['status'] ?? null) !== 'FAMILY_PAYER_SCOPE_PRIVATE_REVIEW_REQUIRED'
            || ($slice['case_id'] ?? null) !== $approvalId
            || ($slice['owner_legal_review_confirmed'] ?? null) !== false
            || ($slice['payer_consent_verified'] ?? null) !== false
            || ($slice['financial_effect_authorized'] ?? null) !== false
            || ($slice['settlement_ready'] ?? null) !== false
            || !is_int($slice['candidate_cents'] ?? null)
            || $slice['candidate_cents'] < 1
            || !is_string($staffActor)
            || preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D', $staffActor) !== 1) {
            throw new \DomainException('UC090 family consent grant requires a reviewed, non-executable payer slice.');
        }
        $request = LateDiscountFamilyData::uuid($intake['request_id'] ?? null);
        LateDiscountPayerContext::token($approvalId,100);
        $payer = self::payer($slice['payer_party_key'] ?? null);
        $case = self::caseId($request,$payer);
        $identity->lockCurrent($db);
        $identity->assertControlsPayerKey($payer);
        $ref = $evidence['evidence_ref'] ?? null;
        $hash = $evidence['evidence_hash'] ?? null;
        $size = $evidence['evidence_size'] ?? null;
        $ttl = $evidence['ttl_seconds'] ?? null;
        $statement = $evidence['review_statement'] ?? null;
        if (!is_string($ref) || strlen($ref) > 200
            || !preg_match('~^discount-evidence/[a-f0-9-]{36}\.bin$~D',$ref)
            || !is_int($size) || $size < 1 || $size > 2097152
            || !is_int($ttl) || $ttl < 60 || $ttl > 604800
            || !is_string($statement) || strlen(trim($statement)) < 30
            || strlen($statement)>2000) {
            throw new \InvalidArgumentException('UC090 family payer requires reviewed private mandate and bounded TTL.');
        }
        LateDiscountFamilyData::hash($hash);
        $storage->verifyPrivate($ref,$hash,$size);
        $old = $this->row($db,$case);
        if ($old !== null) {
            $snapshot = $this->checked($db,$old,$storage);
            $this->assertFamily($db,$snapshot,($old['STATUS']??null)==='AWAITING_CHOICE');
            if (($old['STATUS'] ?? null) !== 'AWAITING_CHOICE'
                && ($old['STATUS'] ?? null) !== 'CHOICE_RECORDED_PENDING_SETTLEMENT') {
                throw new \DomainException('UC090 family consent case has an invalid replay state.');
            }
            foreach ([
                'request_id'=>$request,'approval_id'=>$approvalId,'payer_party_key'=>$payer,
                'payer_slice_fingerprint'=>$slice['payer_slice_fingerprint'],
                'identity_binding_id'=>$identity->bindingId(),
                'identity_fingerprint'=>$identity->fingerprint(),
                'mandate_ref'=>$ref,'mandate_hash'=>$hash,'mandate_size'=>$size,
                'reviewed_by'=>$staffActor,'review_statement'=>trim($statement)
            ] as $key=>$value) {
                if (($snapshot[$key] ?? null) !== $value) {
                    throw new \DomainException('UC090 family mandate replay cannot replace its original owner/proof.');
                }
            }
            // A database status bit is not evidence that the customer's
            // original private consent still exists and is byte-identical.
            $this->checkRecordedChoice($db,$old,$snapshot,$identity);
            return self::result($snapshot,$old['STATUS'],true);
        }
        $clock = LateDiscountFamilyData::one($db,'SELECT UTC_TIMESTAMP(6) AS NOW_UTC',[]);
        $now = \DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i:s.u',(string)($clock['NOW_UTC'] ?? ''),
            new \DateTimeZone('UTC')
        );
        if (!$now || $now->format('Y-m-d H:i:s.u') !== $clock['NOW_UTC']) {
            throw new \RuntimeException('UC090 family consent database clock unavailable.');
        }
        $expires = $now->modify('+'.$ttl.' seconds')->format('Y-m-d H:i:s.u');
        // Snapshot the locked, original receipt graph as an immutable source
        // prerequisite. It is not a payout or a credit.
        $verifiedFunds=(new LateDiscountFamilyPayerLiveSourceGuard())
            ->inspect($db,LateDiscountFamilyData::id($intake['id_insc']??null),$slice);
        if(($verifiedFunds['status']??null)!=='FAMILY_ORIGINAL_PAYER_LOTS_LOCKED_VERIFIED'
            ||($verifiedFunds['candidate_cents']??null)!==$slice['candidate_cents']
            ||($verifiedFunds['financial_effect_authorized']??null)!==false
            ||($verifiedFunds['settlement_ready']??null)!==false){
            throw new \DomainException('UC090 family mandate has no frozen original fund certificate.');
        }
        $snapshot=[
            'version'=>'UC090_FAMILY_PAYER_MANDATE_V1',
            'case_id'=>$case,'request_id'=>$request,'approval_id'=>$approvalId,
            'id_insc'=>LateDiscountFamilyData::id($intake['id_insc'] ?? null),
            'payer_party_key'=>$payer,
            'candidate_cents'=>$slice['candidate_cents'],
            'source_fingerprint'=>LateDiscountFamilyData::hash($slice['source_fingerprint'] ?? null),
            'parent_allocation_fingerprint'=>LateDiscountFamilyData::hash($slice['parent_allocation_fingerprint'] ?? null),
            'payer_slice_fingerprint'=>LateDiscountFamilyData::hash($slice['payer_slice_fingerprint'] ?? null),
            'locked_fund_scope_hash'=>LateDiscountFamilyData::hash(
                $verifiedFunds['source_scope_fingerprint']??null),
            'identity_binding_id'=>$identity->bindingId(),
            'identity_fingerprint'=>$identity->fingerprint(),
            'mandate_ref'=>$ref,'mandate_hash'=>$hash,'mandate_size'=>$size,
            'reviewed_by'=>$staffActor,'review_statement'=>trim($statement),
            'authorized_at'=>$now->format('Y-m-d H:i:s.u'),
            'expires_at'=>$expires
        ];
        // Re-read immutable family source and reserved original lots now,
        // before authorizing any campus invitation or case row.
        $this->assertFamily($db,$snapshot,true);
        $json=LateDiscountFamilyData::json($snapshot);
        LateDiscountFamilyData::write($db,
            "INSERT INTO uc090_family_payer_case (CASE_ID,REQUEST_ID,APPROVAL_ID,ID_INSC,"
            ."PAYER_PARTY_KEY,IDENTITY_BINDING_ID,SOURCE_FINGERPRINT,PARENT_ALLOCATION_HASH,"
            ."PAYER_SLICE_HASH,AMOUNT_CENTS,SNAPSHOT_JSON,SNAPSHOT_HASH,EXPIRES_AT,STATUS) "
            ."VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,'AWAITING_CHOICE')",
            [$case,$request,$approvalId,$snapshot['id_insc'],$payer,$snapshot['identity_binding_id'],
                $snapshot['source_fingerprint'],$snapshot['parent_allocation_fingerprint'],
                $snapshot['payer_slice_fingerprint'],$snapshot['candidate_cents'],$json,
                hash('sha256',$json),$expires]
        );
        return self::result($snapshot,'AWAITING_CHOICE',false);
    }


    /** Staff recovery: status is NEVER financial authorization or proof of live consent. */
    public function staffStatus(\PDO $db,array $intake,string $approvalId,
        string $payer,DiscountEvidencePrivateStorage $storage):array
    {
        LateDiscountFamilyData::transaction($db);
        $request=LateDiscountFamilyData::uuid($intake['request_id']??null);
        $case=self::caseId($request,$payer);
        $row=$this->row($db,$case);
        if($row===null)return ['case_id'=>$case,'status'=>'NOT_RECORDED',
            'financial_effect_authorized'=>false,'payer_consent_verified'=>false];
        $p=$this->checked($db,$row,$storage);
        if($p['approval_id']!==$approvalId
            ||$p['id_insc']!==($intake['id_insc']??null)) {
            throw new \DomainException('UC090 family payer status belongs to another case.');
        }
        $this->assertFamily($db,$p,false);
        $result=self::result($p,$row['STATUS'],true);
        $result['payer_consent_verified']=false; // live portal verification required
        $result['current_identity_reverified']=false;
        return $result;
    }

    /** Called only from the separately HMAC-authenticated CAMPUS channel. */
    public function view(\PDO $db,string $case,LateDiscountPayerIdentity $identity,
        DiscountEvidencePrivateStorage $storage): array
    {
        $snapshot=$this->authenticated($db,$case,$identity,$storage);
        $row=$this->row($db,$case);
        if ($row === null) throw new \DomainException('UC090 payer choice disappeared under lock.');
        $this->checkRecordedChoice($db,$row,$snapshot,$identity);
        $view=self::result($snapshot,$row['STATUS'],true);
        $view['view_fingerprint']=self::viewFingerprint($snapshot);
        $view['choice']=$row['STATUS']==='CHOICE_RECORDED_PENDING_SETTLEMENT'
            ? $this->consent($db,$case)['CHOICE_OPTION'] : null;
        $view['terms_version']=self::TERMS_VERSION;
        $view['terms']=LateDiscountPayerConsentStore::TERMS;
        return $view;
    }

    /** Immutable choice: one payer, one request, and one independently verified mandate. */
    public function choose(\PDO $db,string $case,LateDiscountPayerIdentity $identity,
        DiscountEvidencePrivateStorage $storage,string $request,string $option,
        string $expectedFingerprint,string $termsVersion,string $transportRequest): array
    {
        LateDiscountPayerContext::uuid($request);
        LateDiscountPayerContext::uuid($transportRequest);
        LateDiscountFamilyData::hash($expectedFingerprint);
        if (!in_array($option,['REFUND','CREDIT_BALANCE'],true)
            || $termsVersion!==self::TERMS_VERSION) {
            throw new \InvalidArgumentException('UC090 family payer must choose explicitly under current terms.');
        }
        $snapshot=$this->authenticated($db,$case,$identity,$storage);
        if (!hash_equals(self::viewFingerprint($snapshot),$expectedFingerprint)) {
            throw new \DomainException('UC090 frozen per-payer offer changed.');
        }
        $row=$this->row($db,$case);
        if ($row===null) throw new \DomainException('UC090 per-payer choice case unavailable.');
        $this->checkRecordedChoice($db,$row,$snapshot,$identity);
        if ($row['STATUS']==='CHOICE_RECORDED_PENDING_SETTLEMENT') {
            $prior=$this->consent($db,$case);
            if (($prior['REQUEST_ID']??null)!==$request
                || ($prior['CHOICE_OPTION']??null)!==$option
                || ($prior['ACTOR_ID']??null)!==$identity->actorId()) {
                throw new \DomainException('UC090 per-payer choice cannot be silently replaced.');
            }
            return self::result($snapshot,$row['STATUS'],true)+[
                'choice'=>$option,'financial_effect_authorized'=>false];
        }
        if ($row['STATUS']!=='AWAITING_CHOICE' || $this->consent($db,$case)!==null) {
            throw new \DomainException('UC090 per-payer consent history inconsistent.');
        }
        $clock=LateDiscountFamilyData::one($db,'SELECT UTC_TIMESTAMP(6) AS NOW_UTC',[]);
        $time=$clock['NOW_UTC']??null;
        if (!is_string($time) || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\.\d{6}$/D',$time)!==1
            || strcmp($time,$snapshot['authorized_at'])<0
            || strcmp($time,$snapshot['expires_at'])>=0) {
            throw new \DomainException('UC090 private mandate is no longer valid at consent time.');
        }
        $proof=[
            'version'=>'UC090_FAMILY_PAYER_PRIVATE_CONSENT_V1','case_id'=>$case,
            'request_id'=>$request,'transport_request_id'=>$transportRequest,
            'actor_id'=>$identity->actorId(),'identity_binding_id'=>$identity->bindingId(),
            'identity_fingerprint'=>$identity->fingerprint(),
            'mandate_snapshot_hash'=>hash('sha256',LateDiscountFamilyData::json($snapshot)),
            'payer_party_key'=>$snapshot['payer_party_key'],
            'payer_slice_fingerprint'=>$snapshot['payer_slice_fingerprint'],
            'locked_fund_scope_hash'=>$snapshot['locked_fund_scope_hash'],
            'amount_cents'=>$snapshot['candidate_cents'],'currency'=>'EUR',
            'option'=>$option,'terms_version'=>self::TERMS_VERSION,
            'terms_hash'=>hash('sha256',LateDiscountPayerConsentStore::TERMS),
            'captured_at'=>$time
        ];
        $evidence=LateDiscountFamilyData::json($proof);
        if (strlen($evidence)>16384)throw new \DomainException('UC090 private consent exceeds storage limit.');
        $proofHash=hash('sha256',$evidence);
        LateDiscountFamilyData::write($db,
            'INSERT INTO uc090_family_payer_consent '
            .'(CASE_ID,REQUEST_ID,ACTOR_ID,IDENTITY_BINDING_ID,CHOICE_OPTION,'
            .'SOURCE_FINGERPRINT,AMOUNT_CENTS,EVIDENCE_JSON,EVIDENCE_HASH) '
            .'VALUES (?,?,?,?,?,?,?,?,?)',
            [$case,$request,$identity->actorId(),$identity->bindingId(),$option,
                $snapshot['source_fingerprint'],$snapshot['candidate_cents'],
                $evidence,$proofHash]);
        LateDiscountFamilyData::write($db,
            "UPDATE uc090_family_payer_case SET STATUS='CHOICE_RECORDED_PENDING_SETTLEMENT' "
            ."WHERE CASE_ID=? AND STATUS='AWAITING_CHOICE' AND SNAPSHOT_HASH=?",
            [$case,hash('sha256',LateDiscountFamilyData::json($snapshot))]);
        return self::result($snapshot,'CHOICE_RECORDED_PENDING_SETTLEMENT',false)+[
            'choice'=>$option,'private_consent_hash'=>$proofHash,
            'financial_effect_authorized'=>false];
    }

    public static function viewFingerprint(array $snapshot): string
    {
        return LateDiscountFamilyData::digest([
            'version'=>'UC090_FAMILY_PAYER_VIEW_V1','case_id'=>$snapshot['case_id'],
            'mandate_snapshot_hash'=>hash('sha256',LateDiscountFamilyData::json($snapshot)),
            'payer_slice_fingerprint'=>$snapshot['payer_slice_fingerprint'],
            'amount_cents'=>$snapshot['candidate_cents'],
            'terms_version'=>self::TERMS_VERSION,
            'terms_hash'=>hash('sha256',LateDiscountPayerConsentStore::TERMS),
        ]);
    }

    private function authenticated(\PDO $db,string $case,LateDiscountPayerIdentity $identity,
        DiscountEvidencePrivateStorage $storage):array
    {
        LateDiscountFamilyData::transaction($db);
        LateDiscountPayerContext::token($case,100);
        $identity->lockCurrent($db);
        $row=$this->row($db,$case);
        if ($row===null)throw new \DomainException('UC090 payer case is not available.');
        $snapshot=$this->checked($db,$row,$storage);
        $identity->assertControlsPayerKey($snapshot['payer_party_key']);
        if ($identity->bindingId()!==$snapshot['identity_binding_id']
            || !hash_equals($identity->fingerprint(),$snapshot['identity_fingerprint'])) {
            throw new \DomainException('UC090 authenticated principal does not own this frozen payer case.');
        }
        $clock=LateDiscountFamilyData::one($db,'SELECT UTC_TIMESTAMP(6) AS NOW_UTC',[]);
        // Expiry prevents creating a NEW choice; it must not erase or hide an
        // already recorded immutable consent. Authenticated history and
        // idempotent replays still verify identity and private proof.
        if (!is_string($clock['NOW_UTC']??null)
            || (($row['STATUS']??null)==='AWAITING_CHOICE'
                && strcmp($clock['NOW_UTC'],$snapshot['expires_at'])>=0)) {
            throw new \DomainException('UC090 per-payer mandate expired; no new customer choice permitted.');
        }
        $this->assertFamily($db,$snapshot,($row['STATUS']??null)==='AWAITING_CHOICE');
        return $snapshot;
    }

    private function checked(\PDO $db,array $row,DiscountEvidencePrivateStorage $storage):array
    {
        $json=$row['SNAPSHOT_JSON']??null;
        $hash=$row['SNAPSHOT_HASH']??null;
        if (!is_string($json) || strlen($json)>65536
            || !is_string($hash) || !hash_equals($hash,hash('sha256',$json))) {
            throw new \DomainException('UC090 per-payer mandate hash missing or changed.');
        }
        $p=LateDiscountFamilyData::decode($json,65536);
        if (($p['version']??null)!=='UC090_FAMILY_PAYER_MANDATE_V1'
            || ($p['case_id']??null)!==($row['CASE_ID']??null)
            || ($p['request_id']??null)!==($row['REQUEST_ID']??null)
            || ($p['approval_id']??null)!==($row['APPROVAL_ID']??null)
            || (string)($p['id_insc']??'')!==(string)($row['ID_INSC']??null)
            || ($p['payer_party_key']??null)!==($row['PAYER_PARTY_KEY']??null)
            || ($p['identity_binding_id']??null)!==($row['IDENTITY_BINDING_ID']??null)
            || ($p['source_fingerprint']??null)!==($row['SOURCE_FINGERPRINT']??null)
            || ($p['parent_allocation_fingerprint']??null)!==($row['PARENT_ALLOCATION_HASH']??null)
            || ($p['payer_slice_fingerprint']??null)!==($row['PAYER_SLICE_HASH']??null)
            || (string)($p['candidate_cents']??'')!==(string)($row['AMOUNT_CENTS']??null)
            || ($p['expires_at']??null)!==($row['EXPIRES_AT']??null)
            || self::caseId($p['request_id'],$p['payer_party_key'])!==$p['case_id']
            || !in_array($row['STATUS']??null,['AWAITING_CHOICE','CHOICE_RECORDED_PENDING_SETTLEMENT'],true)) {
            throw new \DomainException('UC090 payer case row is not bound to immutable family source.');
        }
        LateDiscountFamilyData::hash($p['payer_slice_fingerprint']);
        LateDiscountFamilyData::hash($p['locked_fund_scope_hash']??null);
        LateDiscountFamilyData::hash($p['identity_fingerprint']);
        $storage->verifyPrivate($p['mandate_ref'],LateDiscountFamilyData::hash($p['mandate_hash']),
            LateDiscountFamilyData::integer($p['mandate_size'],2097152));
        return $p;
    }

    private function assertFamily(\PDO $db,array $snapshot,bool $requireLive): void
    {
        $parent=LateDiscountFamilyData::one($db,
            'SELECT REQUEST_ID,APPROVAL_ID,ID_INSC,STATUS,ALLOCATION_JSON,ALLOCATION_HASH,CUSTODY_HASH '
            .'FROM uc090_family_payer_allocation WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE',
            [$snapshot['request_id']]);
        if ($parent===null || ($parent['APPROVAL_ID']??null)!==$snapshot['approval_id']
            || (string)($parent['ID_INSC']??'')!==(string)$snapshot['id_insc']
            || ($parent['STATUS']??null)!=='FAMILY_OWNER_REVIEW_REQUIRED'
            || !is_string($parent['ALLOCATION_JSON']??null)
            || !hash_equals((string)$parent['CUSTODY_HASH'],hash('sha256',$parent['ALLOCATION_JSON']))) {
            throw new \DomainException('UC090 original family payer source changed after mandate.');
        }
        $allocation=LateDiscountFamilyData::decode($parent['ALLOCATION_JSON']);
        if (($allocation['allocation_fingerprint']??null)!==$snapshot['parent_allocation_fingerprint']
            || ($allocation['allocation_fingerprint']??null)!==$parent['ALLOCATION_HASH']) {
            throw new \DomainException('UC090 original payer allocation no longer matches mandate.');
        }
        (new LateDiscountFamilyPayerLotReservationJournal())->verify(
            $db,['request_id'=>$snapshot['request_id']],$snapshot['approval_id'],$allocation);
        $slice=(new LateDiscountFamilyPayerSlicePolicy())
            ->preview($allocation,$snapshot['payer_party_key']);
        if ($slice['payer_slice_fingerprint']!==$snapshot['payer_slice_fingerprint']
            || $slice['candidate_cents']!==$snapshot['candidate_cents']
            || $slice['source_fingerprint']!==$snapshot['source_fingerprint']) {
            throw new \DomainException('UC090 frozen payer lots no longer match authorization.');
        }
        if($requireLive){
            $live=(new LateDiscountFamilyPayerLiveSourceGuard())
                ->inspect($db,$snapshot['id_insc'],$slice);
            if(($live['status']??null)!=='FAMILY_ORIGINAL_PAYER_LOTS_LOCKED_VERIFIED'
                ||($live['source_scope_fingerprint']??null)!==
                    $snapshot['locked_fund_scope_hash']){
                throw new \DomainException('UC090 family receipt certificate changed after mandate.');
            }
        }
    }

    private function checkRecordedChoice(\PDO $db,array $row,array $snapshot,
        LateDiscountPayerIdentity $identity):void
    {
        $consent=$this->consent($db,$snapshot['case_id']);
        if ($row['STATUS']==='AWAITING_CHOICE') {
            if ($consent!==null) throw new \DomainException('UC090 orphan per-payer consent.');
            return;
        }
        if ($row['STATUS']!=='CHOICE_RECORDED_PENDING_SETTLEMENT' || $consent===null
            || $consent['CASE_ID']!==$snapshot['case_id']
            || $consent['IDENTITY_BINDING_ID']!==$identity->bindingId()
            || $consent['ACTOR_ID']!==$identity->actorId()
            || $consent['SOURCE_FINGERPRINT']!==$snapshot['source_fingerprint']
            || (string)$consent['AMOUNT_CENTS']!==(string)$snapshot['candidate_cents']
            || !in_array($consent['CHOICE_OPTION'],['REFUND','CREDIT_BALANCE'],true)
            || !hash_equals((string)$consent['EVIDENCE_HASH'],
                hash('sha256',(string)$consent['EVIDENCE_JSON']))) {
            throw new \DomainException('UC090 recorded customer choice is not immutable or complete.');
        }
        $document=LateDiscountFamilyData::decode($consent['EVIDENCE_JSON'],16384);
        // A signed transport request belongs to the immutable private proof;
        // a replay may inspect it but never replace it or the original nonce.
        LateDiscountPayerContext::uuid($document['transport_request_id']??null);
        LateDiscountPayerContext::uuid($document['request_id']??null);
        if (($document['version']??null)!=='UC090_FAMILY_PAYER_PRIVATE_CONSENT_V1'
            || ($document['case_id']??null)!==$snapshot['case_id']
            || ($document['request_id']??null)!==$consent['REQUEST_ID']
            || ($document['actor_id']??null)!==$identity->actorId()
            || ($document['identity_binding_id']??null)!==$identity->bindingId()
            || ($document['mandate_snapshot_hash']??null)!==
                hash('sha256',LateDiscountFamilyData::json($snapshot))
            || ($document['currency']??null)!=='EUR'
            || ($document['payer_party_key']??null)!==$snapshot['payer_party_key']
            || ($document['identity_fingerprint']??null)!==$identity->fingerprint()
            || ($document['payer_slice_fingerprint']??null)!==$snapshot['payer_slice_fingerprint']
            || ($document['locked_fund_scope_hash']??null)!==$snapshot['locked_fund_scope_hash']
            || ($document['option']??null)!==$consent['CHOICE_OPTION']
            || ($document['amount_cents']??null)!==$snapshot['candidate_cents']
            || ($document['terms_hash']??null)!==hash('sha256',LateDiscountPayerConsentStore::TERMS)
            || ($document['terms_version']??null)!==self::TERMS_VERSION) {
            throw new \DomainException('UC090 private customer consent bytes altered.');
        }
    }

    private function row(\PDO $db,string $case):?array
    {
        return LateDiscountFamilyData::one($db,
            'SELECT * FROM uc090_family_payer_case WHERE CASE_ID=? LIMIT 2 FOR UPDATE',[$case]);
    }
    private function consent(\PDO $db,string $case):?array
    {
        return LateDiscountFamilyData::one($db,
            'SELECT * FROM uc090_family_payer_consent WHERE CASE_ID=? LIMIT 2 FOR UPDATE',[$case]);
    }
    private static function payer(mixed $key):string
    {
        if(!is_string($key)||preg_match('/^verified-receipt-[a-f0-9]{64}$/D',$key)!==1)
            throw new \DomainException('UC090 verified payer key invalid.');
        return $key;
    }
    private static function result(array $snapshot,string $status,bool $reused):array
    {
        return ['case_id'=>$snapshot['case_id'],'approval_id'=>$snapshot['approval_id'],
            'payer_party_key'=>$snapshot['payer_party_key'],
            'candidate_cents'=>$snapshot['candidate_cents'],
            'payer_slice_fingerprint'=>$snapshot['payer_slice_fingerprint'],
            'status'=>$status,'reused'=>$reused,
            'payer_consent_verified'=>$status==='CHOICE_RECORDED_PENDING_SETTLEMENT',
            'settlement_ready'=>false,'financial_effect_authorized'=>false];
    }
}
