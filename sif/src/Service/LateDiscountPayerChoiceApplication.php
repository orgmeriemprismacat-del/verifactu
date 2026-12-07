<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/** Payer-authenticated choice, consent and postcommit notification intent, one SIF transaction. */
final class LateDiscountPayerChoiceApplication
{
    public function __construct(private \PDO $db,private LateDiscountPayerAuthority $authority,
        private LateDiscountPostFiscalReconciliation $reconciliation,
        private LateDiscountPayerConsentStore $consents) {}

    public function view(string $case):array {return $this->run($case,null);}
    public function choose(string $case,string $request,string $choice,
        string $expectedFingerprint,string $termsVersion,string $transportRequest):array
    {
        LateDiscountPayerContext::uuid($request);
        LateDiscountPayerContext::uuid($transportRequest);
        if (!in_array($choice,['REFUND','CREDIT_BALANCE'],true)
            || !LateDiscountPayerContext::sha($expectedFingerprint)
            || $termsVersion!==LateDiscountPayerConsentStore::TERMS_VERSION) {
            throw new \InvalidArgumentException('UC090 requires explicit option, consent terms and live preview.');
        }
        return $this->run($case,compact('request','choice','expectedFingerprint','termsVersion','transportRequest'));
    }
    private function run(string $case,?array $command):array
    {
        if ($this->db->inTransaction()) throw new \LogicException('UC090 payer choice owns its transaction.');
        $located=(new LateDiscountPayerContext())->locate($this->db,$case);
        try {
            if (!$this->db->beginTransaction() || !$this->db->inTransaction()) {
                throw new \RuntimeException('UC090 payer choice BEGIN unknown.');
            }
            (new EnrollmentPaymentFlowLockRepository())->lockInscription($this->db,$located['id_insc']);
            $context=(new LateDiscountPayerContext())->locked($this->db,$case);
            if ($context!==$located) throw new \DomainException('UC090 immutable payer context changed.');
            $identity=$this->authority->identity();
            $mandate=$this->authority->current($this->db,$context);
            $row=LateDiscountPayerContext::one($this->db,
                'SELECT * FROM uc090_late_discount_choice WHERE CASE_ID=? LIMIT 2 FOR UPDATE',[$case]);
            LateDiscountPayerContext::boundChoice($context,$row);
            $fingerprint=self::viewFingerprint($context);
            if ($command!==null && !hash_equals($fingerprint,$command['expectedFingerprint'])) {
                throw new \DomainException('UC090 displayed choice is stale.');
            }
            $result=['case_id'=>$case,'amount_cents'=>$context['amount_cents'],'currency'=>'EUR',
                'terms_version'=>LateDiscountPayerConsentStore::TERMS_VERSION,
                'terms'=>LateDiscountPayerConsentStore::TERMS,
                'view_fingerprint'=>$fingerprint,
                'financial_effect_authorized'=>false,'notification_dispatched_by_this_call'=>false];

            if ($row['STATUS']==='CHOICE_RECORDED_PENDING_SETTLEMENT') {
                // A posted credit/refund can consume the original surplus. On a
                // replay inspect the immutable consent, NOT a new entitlement.
                $request=$command['request']??$row['CHOICE_REQUEST_ID'];
                $choice=$command['choice']??$row['CHOICE_OPTION'];
                $proof=$this->consents->proof($this->db,$context,$identity,$request,$choice);
                if (($row['CHOICE_ACTOR_ID']??null)!==$identity->actorId()
                    || ($row['CHOICE_EVIDENCE_REF']??null)!==$proof['evidence_ref']
                    || ($row['CHOICE_EVIDENCE_HASH']??null)!==$proof['evidence_hash']) {
                    throw new \DomainException('UC090 chosen money option lacks its original private consent.');
                }
                $this->assertNotice($case,$row);
                $result+=['status'=>'CHOICE_RECORDED_PENDING_SETTLEMENT',
                    'choice'=>$choice,'reused'=>true];
            } else {
                if ($this->consents->row($this->db,$case)!==null) {
                    throw new \DomainException('UC090 private consent without canonical choice requires review.');
                }
                $live=$this->reconciliation->inspect($case,$context['invoice_uuid']);
                self::assertLive($live,$context);
                if ($command===null) {
                    $result+=['status'=>'AWAITING_CHOICE','choice'=>null,'reused'=>false];
                } else {
                    $this->consents->record($this->db,$context,$identity,$mandate,
                        $command['request'],$command['choice'],$command['transportRequest']);
                    $reader=$this->reconciliation; $store=$this->consents;
                    $journal=new LateDiscountChoiceJournal(
                        static function(\PDO $db,string $id,string $source,string $payer)use($reader,$context):array {
                            if ($id!==$context['case_id'] || $source!==$context['source_ref']
                                || $payer!==$context['payer_party_key']) {
                                throw new \DomainException('UC090 canonical source changed before consent.');
                            }
                            $live=$reader->inspect($id,$context['invoice_uuid']);
                            self::assertLive($live,$context);
                            return $live;
                        },
                        static function(\PDO $db,string $id,string $actor,string $payer)use($store,$identity,$context,$command):array {
                            if ($id!==$context['case_id'] || $actor!==$identity->actorId()
                                || $payer!==$context['payer_party_key']) {
                                throw new \DomainException('UC090 responding payer cannot be impersonated.');
                            }
                            return $store->proof($db,$context,$identity,$command['request'],$command['choice']);
                        },new LateDiscountCustomerChoicePolicy(),new LateDiscountPayerConsentProofPolicy()
                    );
                    $ack=$journal->choose($this->db,$case,$command['request'],
                        $identity->actorId(),$context['payer_party_key'],$command['choice']);
                    if (($ack['status']??null)!=='CHOICE_RECORDED_PENDING_SETTLEMENT'
                        || ($ack['choice']??null)!==$command['choice']
                        || ($ack['financial_effect_authorized']??null)!==false) {
                        throw new \DomainException('UC090 payer decision was not persisted.');
                    }
                    (new LateDiscountNotificationOutbox())->enqueue($this->db,$case,'CHOICE_RECORDED');
                    $result+=['status'=>$ack['status'],'choice'=>$ack['choice'],
                        'reused'=>$ack['reused']];
                }
            }
            if ($command===null) {
                if (!$this->db->rollBack() || $this->db->inTransaction()) {
                    throw new \RuntimeException('UC090 choice preview transaction release unknown.');
                }
            } elseif (!$this->db->commit() || $this->db->inTransaction()) {
                throw new \RuntimeException('UC090 payer choice commit ACK unknown; retry the SAME request ID.');
            }
            return $result;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()
                && (!$this->db->rollBack() || $this->db->inTransaction())) {
                throw new \RuntimeException('UC090 payer choice rollback ACK unknown.',0,$e);
            }
            throw $e;
        }
    }
    public static function viewFingerprint(array $context):string
    {
        return hash('sha256',LateDiscountPayerContext::json([
            'case'=>$context['case_id'],'source'=>$context['source_fingerprint'],
            'payer'=>$context['payer_party_key'],'amount_cents'=>$context['amount_cents'],
            'terms_version'=>LateDiscountPayerConsentStore::TERMS_VERSION,
            'terms_hash'=>hash('sha256',LateDiscountPayerConsentStore::TERMS),
            'options'=>['REFUND','CREDIT_BALANCE']]));
    }
    private static function assertLive(array $live,array $context):void
    {
        if (($live['status']??null)!=='POST_FISCAL_RECONCILED'
            || ($live['reconciliation_complete']??null)!==true
            || ($live['payer_ownership_verified']??null)!==true
            || ($live['case_id']??null)!==$context['case_id']
            || ($live['source_ref']??null)!==$context['source_ref']
            || ($live['source_fingerprint']??null)!==$context['source_fingerprint']
            || ($live['payer_party_key']??null)!==$context['payer_party_key']
            || ($live['available_surplus_cents']??null)!==$context['amount_cents']) {
            throw new \DomainException('UC090 original available payer surplus has changed.');
        }
    }
    private function assertNotice(string $case,array $choice):void
    {
        $key=hash('sha256','UC090|NOTIFY|'.$case.'|CHOICE_RECORDED');
        $row=LateDiscountPayerContext::one($this->db,
            'SELECT EVENT_KEY,CASE_ID,EVENT_TYPE,EVIDENCE_HASH FROM uc090_notification_outbox '
            .'WHERE EVENT_KEY=? LIMIT 2 FOR UPDATE',[$key]);
        if ($row===null || ($row['CASE_ID']??null)!==$case
            || ($row['EVENT_TYPE']??null)!=='CHOICE_RECORDED'
            || ($row['EVIDENCE_HASH']??null)!==($choice['CHOICE_PAYLOAD_HASH']??null)) {
            throw new \DomainException('UC090 payer consent has no matching durable notification.');
        }
    }
}
