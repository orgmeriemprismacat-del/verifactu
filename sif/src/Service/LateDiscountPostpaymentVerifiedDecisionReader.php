<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

/** Trusted callback for the existing postpayment commercial approval journal. */
final class LateDiscountPostpaymentVerifiedDecisionReader
{
    /**
     * Every callback must query authenticated, privileged, server-side sources
     * under the caller-owned SIF transaction. Never accept browser-supplied
     * rule, price, proof or actor authorization.
     */
    public function __construct(
        private string $intakeRequestId,
        private array $reviewer,
        private LateDiscountPostpaymentCommercialDecisionPolicy $policy,
        private \Closure $readLockedIntake,
        private \Closure $readLockedRule,
        private \Closure $readLockedQuote,
        private \Closure $verifyPrivateProof,
        private \Closure $authorizeCaseScope
    ) {}
    public static function withCanonicalIntakeReader(
        string $intakeRequestId, array $reviewer,
        LateDiscountPostpaymentCommercialDecisionPolicy $policy,
        \Closure $readLockedRule,\Closure $readLockedQuote,
        \Closure $verifyPrivateProof,\Closure $authorizeCaseScope
    ):self {
        return new self($intakeRequestId,$reviewer,$policy,
            static fn(\PDO $db,string $id,int $insc,string $payment):array =>
                (new LateDiscountPostpaymentRequestEvidenceReader())->inspect($db,$id,$insc,$payment),
            $readLockedRule,$readLockedQuote,$verifyPrivateProof,$authorizeCaseScope);
    }
    public function __invoke(\PDO $db,string $approvalId,string $approvalRequestId,
        string $sourceRef,int $idInsc,string $uuidPayment):array
    {
        if(!$db->inTransaction())
            throw new \LogicException('UC090 verified decision requires SIF transaction.');
        $intake=($this->readLockedIntake)($db,$this->intakeRequestId,$idInsc,$uuidPayment);
        if(!is_array($intake)||($intake['request_id']??null)!==$this->intakeRequestId
            ||($intake['source_ref']??null)!==$sourceRef
            ||($intake['id_insc']??null)!==$idInsc
            ||($intake['uuid_payment']??null)!==$uuidPayment)
            throw new \DomainException('UC090 approved scope mismatches source intake.');
        $actor=$this->reviewer['actor_id']??null;
        if(!is_string($actor)||$actor===''||
            ($this->authorizeCaseScope)($db,$actor,$intake)!==true)
            throw new \DomainException('UC090 reviewer lacks current per-case permission.');
        $reviewer=$this->reviewer;
        $reviewer['case_scope_verified']=true;
        $rule=($this->readLockedRule)($db,$intake);
        if(!is_array($rule))throw new \DomainException('UC090 commercial rule unavailable.');
        $quote=($this->readLockedQuote)($db,$intake,$rule);
        if(!is_array($quote))throw new \DomainException('UC090 trusted quote unavailable.');
        $proof=($this->verifyPrivateProof)($db,$intake,$rule,$quote);
        if(!is_array($proof))throw new \DomainException('UC090 private proof unavailable.');
        // A replay MUST derive the approval time from immutable evidence.
        // Reading the current wall clock each time changed the grant digest
        // and made a valid business-idempotent retry fail after one second.
        $approvedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        if (array_key_exists('approved_price_fingerprint', $quote)) {
            $priceRaw = $quote['approved_at'] ?? null;
            $reviewRaw = $proof['reviewed_at'] ?? null;
            $priceAt = self::frozenUtc($priceRaw);
            $reviewAt = self::frozenUtc($reviewRaw);
            $approvedAt = $priceAt > $reviewAt ? $priceAt : $reviewAt;
            if ($approvedAt > new \DateTimeImmutable('now', new \DateTimeZone('UTC'))) {
                throw new \DomainException('UC090 future commercial approval cannot be replayed.');
            }
        }
        return $this->policy->decide($intake,$rule,$quote,$proof,$reviewer,
            $approvalId,$approvalRequestId,$approvedAt);
    }

    private static function frozenUtc(mixed $value): \DateTimeImmutable
    {
        if (!is_string($value)
            || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $value) !== 1) {
            throw new \DomainException('UC090 canonical human approval timestamp missing.');
        }
        $datetime = \DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i:s', $value, new \DateTimeZone('UTC')
        );
        if (!$datetime || $datetime->format('Y-m-d H:i:s') !== $value) {
            throw new \DomainException('UC090 invalid frozen human approval timestamp.');
        }
        return $datetime;
    }
}
