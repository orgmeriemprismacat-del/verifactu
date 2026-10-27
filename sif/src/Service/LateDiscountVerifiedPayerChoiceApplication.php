<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC090 choice application: an internal authenticated principal may record
 * their own payer decision only after a private, case-bound consent reader
 * has verified the person/representation. The caller supplies ONLY the
 * authenticated principal and the selected option, never financial evidence.
 *
 * No HTTP surface, email or money is executed here.
 */
final class LateDiscountVerifiedPayerChoiceApplication
{
    /**
     * @param \Closure(\PDO,array):array $readPrivateConsent Trusted provider. Must
     *   validate a fresh private signed consent artifact and real payer authority.
     */
    public function __construct(
        private \PDO $db,
        private LateDiscountPostFiscalReconciliation $reconciliation,
        private \Closure $readPrivateConsent
    ) {}

    public function record(string $caseId, string $invoiceUuid, string $requestId,
        array $authenticatedPrincipal, string $selectedOption): array
    {
        if ($this->db->inTransaction()) {
            throw new \LogicException('UC090 payer decision owns its SIF transaction.');
        }
        if (!in_array($selectedOption, ['REFUND', 'CREDIT_BALANCE'], true)
            || !self::token($caseId,100) || !self::token($requestId,120)
            || !self::uuid($invoiceUuid) || !self::token($authenticatedPrincipal['actor_id'] ?? null,100)
            || ($authenticatedPrincipal['authenticated'] ?? null) !== true
            || !in_array($authenticatedPrincipal['principal_type'] ?? null,
                ['PERSON', 'VERIFIED_REPRESENTATIVE'], true)) {
            throw new \DomainException('UC090 customer principal or decision is not verified.');
        }
        try {
            if ($this->db->beginTransaction() !== true || !$this->db->inTransaction()) {
                throw new \RuntimeException('UC090 payer decision transaction could not start.');
            }
            $locked = $this->reconciliation->inspect($caseId, $invoiceUuid);
            self::verifyReconciliation($locked, $caseId);
            $actor = $authenticatedPrincipal['actor_id'];
            $payer = $locked['payer_party_key'];
            $sourceRef = $locked['source_ref'];
            // A locked preflight of the immutable invited case precedes any
            // consent read, and prevents a staff-selected or stale payer.
            $stmt = $this->db->prepare('SELECT CASE_ID,SOURCE_REF,PAYER_PARTY_KEY,STATUS,'
                . 'SOURCE_FINGERPRINT,AVAILABLE_SURPLUS_CENTS '
                . 'FROM uc090_late_discount_choice WHERE CASE_ID=? LIMIT 2 FOR UPDATE');
            if (!$stmt instanceof \PDOStatement || !$stmt->execute([$caseId])) {
                throw new \RuntimeException('UC090 invited choice unavailable.');
            }
            $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($rows) || count($rows)!==1
                || ($rows[0]['CASE_ID']??null)!==$caseId
                || ($rows[0]['SOURCE_REF']??null)!==$sourceRef
                || ($rows[0]['PAYER_PARTY_KEY']??null)!==$payer
                || ($rows[0]['SOURCE_FINGERPRINT']??null)!==$locked['source_fingerprint']
                || (string)($rows[0]['AVAILABLE_SURPLUS_CENTS']??'')!==(string)$locked['available_surplus_cents']
                || !in_array($rows[0]['STATUS']??null,
                    ['AWAITING_CHOICE','CHOICE_RECORDED_PENDING_SETTLEMENT'],true)) {
                throw new \DomainException('UC090 no current verified payer invitation exists.');
            }
            $privateReader=$this->readPrivateConsent;
            $principal=$authenticatedPrincipal;
            $choiceJournal=new LateDiscountChoiceJournal(
                function(\PDO $db,string $case,string $source,string $owner)use($caseId,$invoiceUuid):array {
                    if ($case!==$caseId) throw new \DomainException('UC090 choice case changed.');
                    $current=$this->reconciliation->inspect($caseId,$invoiceUuid);
                    self::verifyReconciliation($current,$caseId);
                    if ($current['source_ref']!==$source || $current['payer_party_key']!==$owner) {
                        throw new \DomainException('UC090 choice financial source changed.');
                    }
                    return $current;
                },
                function(\PDO $db,string $case,string $actualActor,string $owner)use(
                    $privateReader,$principal,$caseId,$requestId,$selectedOption,$locked
                ):array {
                    if ($case!==$caseId || $actualActor!==$principal['actor_id']
                        || $owner!==$locked['payer_party_key']) {
                        throw new \DomainException('UC090 customer authentication binding changed.');
                    }
                    $proof=$privateReader($db,[
                        'case_id'=>$caseId,'request_id'=>$requestId,
                        'actor_id'=>$actualActor,'payer_party_key'=>$owner,
                        'principal_type'=>$principal['principal_type'],
                        'choice'=>$selectedOption,
                        'source_fingerprint'=>$locked['source_fingerprint'],
                        'available_surplus_cents'=>$locked['available_surplus_cents'],
                    ]);
                    // The private reader MUST attest the matching authenticated
                    // principal. A generic "verified" flag alone is insufficient.
                    if (!is_array($proof) || ($proof['authenticated_principal_id']??null)!==$actualActor
                        || ($proof['principal_type']??null)!==$principal['principal_type']
                        || ($proof['principal_authorized_for_payer']??null)!==true) {
                        throw new \DomainException('UC090 authenticated payer mandate not verified.');
                    }
                    return $proof;
                },
                new LateDiscountCustomerChoicePolicy(),
                new LateDiscountPayerConsentProofPolicy()
            );
            $ack=(new LateDiscountNotificationCoordinator($choiceJournal,
                // Canonical completion is another, independently authorized phase.
                // This object must never be invoked from this command.
                $this->unusedTerminal(),
                new LateDiscountNotificationOutbox()
            ))->chooseAndQueue($this->db,$caseId,$requestId,$actor,$payer,$selectedOption);
            if (($ack['journal']['status']??null)!=='CHOICE_RECORDED_PENDING_SETTLEMENT'
                || ($ack['journal']['choice']??null)!==$selectedOption
                || ($ack['notification']['event_type']??null)!=='CHOICE_RECORDED'
                || ($ack['notification_dispatched_by_this_call']??null)!==false
                || ($ack['financial_effect_authorized']??null)!==false) {
                throw new \DomainException('UC090 choice/outbox atomic acknowledgement is incomplete.');
            }
            if ($this->db->commit()!==true || $this->db->inTransaction()) {
                throw new \RuntimeException('UC090 customer decision commit outcome unknown.');
            }
            return ['case_id'=>$caseId,'status'=>'CHOICE_RECORDED_PENDING_SETTLEMENT',
                'choice'=>$selectedOption,'reused'=>$ack['journal']['reused']??false,
                'notification_status'=>$ack['notification']['status']??'UNKNOWN',
                'financial_effect_authorized'=>false,'notification_dispatched'=>false];
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()
                && ($this->db->rollBack()!==true || $this->db->inTransaction())) {
                throw new \RuntimeException('UC090 payer choice rollback not confirmed.',0,$error);
            }
            throw $error;
        }
    }

    private function unusedTerminal(): LateDiscountCanonicalOutcomeJournal
    {
        $reject=static function():never {
            throw new \LogicException('UC090 choice phase cannot settle money.');
        };
        return new LateDiscountCanonicalOutcomeJournal(
            $reject,$reject,$reject,new LateDiscountCanonicalOutcomePolicy()
        );
    }

    private static function verifyReconciliation(array $row,string $case):void
    {
        if (($row['case_id']??null)!==$case
            || ($row['status']??null)!=='POST_FISCAL_RECONCILED'
            || ($row['reconciliation_complete']??null)!==true
            || ($row['payer_ownership_verified']??null)!==true
            || ($row['financial_effect_authorized']??null)!==false
            || !is_int($row['available_surplus_cents']??null)
            || $row['available_surplus_cents']<=0
            || !self::token($row['payer_party_key']??null,100)
            || !self::token($row['source_ref']??null,120)
            || !is_string($row['source_fingerprint']??null)
            || preg_match('/^[a-f0-9]{64}$/D',$row['source_fingerprint'])!==1) {
            throw new \DomainException('UC090 customer decision requires positive verified postfiscal surplus.');
        }
    }
    private static function token(mixed $value,int $max):bool
    {
        return is_string($value) && strlen($value)>=8 && strlen($value)<=$max
            && preg_match('/^[A-Za-z0-9._:-]+$/D',$value)===1;
    }
    private static function uuid(mixed $value):bool
    {
        return is_string($value)
            && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di',$value)===1;
    }
}
