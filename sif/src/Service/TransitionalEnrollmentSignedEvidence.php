<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use DomainException;
use PDO;

/**
 * DEV only. Independent attestations for one cancellation. The trusted
 * caller supplies the current documents, never a key or an HTTP approval.
 * #2113 retains the authorization, fiscal checks, locks and idempotency.
 */
final class TransitionalEnrollmentSignedEvidence
{
    private function __construct(
        private readonly array $context,
        private readonly array $quote,
        private readonly array $lots,
        private readonly int $expires,
        private readonly string $digest
    ) {}

    private static function guard(bool $valid): void
    {
        if (!$valid) {
            throw new DomainException('REVIEW: missing or invalid signed enrollment evidence');
        }
    }

    private static function key(string $role): array
    {
        $pem = getenv('SIF_DEV_ENROLLMENT_'.$role.'_PUBLIC_KEY');
        // FTP/private INI rejects embedded newlines. Accept a single-line
        // base64 DER SubjectPublicKeyInfo as well as an injected PEM.
        if (is_string($pem) && str_starts_with($pem, 'base64:')) {
            $der = base64_decode(substr($pem, 7), true);
            self::guard(is_string($der) && strlen($der) > 0 && strlen($der) <= 8192);
            $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n";
        }
        self::guard(is_string($pem) && strlen($pem) <= 16384 && str_starts_with($pem, '-----BEGIN PUBLIC KEY-----'));
        $key = @openssl_pkey_get_public($pem);
        self::guard($key !== false);
        $details = openssl_pkey_get_details($key);
        self::guard($details && $details['type'] === OPENSSL_KEYTYPE_RSA && $details['bits'] >= 2048);
        return [$key, $details['rsa']['n']];
    }

    private static function read(string $role, \OpenSSLAsymmetricKey $key, string $json, string $signature): array
    {
        self::guard(strlen($signature) <= 16384);
        $bytes = base64_decode($signature, true);
        self::guard(strlen($json) <= 1048576 && $bytes !== false
            && openssl_verify("SIF/DEV/CANCELLATION/1/$role\n".$json, $bytes, $key, OPENSSL_ALGO_SHA256) === 1);
        $data = json_decode($json, true, 16);
        self::guard(is_array($data) && is_array($data['context'] ?? null)
            && is_array($data['proof'] ?? null) && is_int($data['issued'] ?? null)
            && is_int($data['expires'] ?? null) && $data['issued'] <= time()
            && $data['expires'] > time() && $data['expires'] - $data['issued'] <= 900);
        return $data;
    }

    public static function forCancellation(
        string $quoteJson, string $quoteSignature, string $ownersJson, string $ownersSignature
    ): self {
        self::guard(getenv('SIF_ENV') === 'development' && extension_loaded('openssl'));
        [$commercial, $n] = self::key('OBLIGATION');
        $quote = self::read('OBLIGATION', $commercial, $quoteJson, $quoteSignature);
        $receiptOnly=$ownersJson===''&&$ownersSignature==='';
        if($receiptOnly){
            // No ownership statement is issued. A separately signed approval
            // must identify the exact receipt scope and PAY re-reads it under FLOW.
            self::guard(is_int($quote['context']['payment_cents']??null)&&$quote['context']['payment_cents']>0);
            $owners=['context'=>$quote['context'],'proof'=>[],'expires'=>$quote['expires']];
        }else{
            [$accounting, $other] = self::key('OWNERSHIP');
            self::guard($n !== $other);
            $owners = self::read('OWNERSHIP', $accounting, $ownersJson, $ownersSignature);
        }
        $context = $quote['context'];
        foreach (['request_id','actor_id','input_hash','source_hash','snapshot_hash'] as $field) {
            self::guard(is_string($context[$field] ?? null) && $context[$field] !== ''
                && ($owners['context'][$field] ?? null) === $context[$field]);
        }
        foreach (['input_hash','source_hash','snapshot_hash'] as $field) {
            self::guard(preg_match('/^[a-f0-9]{64}$/D', $context[$field]) === 1);
        }
        foreach (['enrollment_id','idpag','state','price_cents','payment_cents'] as $field) {
            self::guard(isset($context[$field]) && ($owners['context'][$field] ?? null) === $context[$field]);
        }
        self::guard($receiptOnly||$owners['proof'] !== []);
        return new self($context, $quote['proof'], $owners['proof'], min($quote['expires'], $owners['expires']),
            hash('sha256', $quoteJson."\0".$ownersJson));
    }

    /** Read-only handoff to the cancellation approval producer. Both
     * independent attestations have already been authenticated. No signing
     * authority is conveyed by this method. */
    public function approvalInputs(array $expected): array
    {
        self::guard(time() < $this->expires && count($expected) === count($this->context));
        foreach ($this->context as $field => $value) {
            self::guard(array_key_exists($field,$expected) && $expected[$field] === $value);
        }
        return ['quote'=>$this->quote,'owners'=>$this->lots,'expires'=>$this->expires,
            'evidence_pair_sha256'=>$this->digest];
    }

    private function checkSource(PDO $sif, PDO $web, array $source): void
    {
        self::guard(getenv('SIF_ENV') === 'development' && time() < $this->expires
            && $sif !== $web && $sif->inTransaction() && $web->inTransaction());
        foreach (['enrollment_id','idpag','state','price_cents','payment_cents'] as $field) {
            self::guard(($source[$field] ?? null) === $this->context[$field]);
        }
    }

    /**
     * The private publisher must hold LOCK_EX on the stable .lock file
     * for replacement or withdrawal. Keep LOCK_SH through SIF commit.
     * Always reopen the current pair, even for retries.
     */
    private static function dispatch(?self $expected,
        EnrollmentCancellationExecutionService $executor, string $request, string $actor,
        string $actorName, PDO $web, int $enrollment, ?\Closure $approval, bool $signedApproval = false, ?\Closure $currentAuthority = null
    ): array {
        self::guard(getenv('SIF_ENV') === 'development' && getenv('SIF_CANCELLATION_2008_PAID') === '1'
            && $enrollment > 0 && $request !== '' && $actor !== '');
        if ($signedApproval) self::guard(getenv('SIF_CANCELLATION_2008_SIGNED_APPROVAL') === '1' && $currentAuthority !== null);
        $dir = dirname(__DIR__, 2).'/private/cancellation-evidence';
        return (new EnrollmentCancellationEvidenceCustody($dir))->consume($request,
            static function (string $raw) use ($expected,$executor,$request,$actor,$actorName,$web,$enrollment,$approval,$signedApproval,$currentAuthority): array {
            $pair = json_decode($raw, true, 4);
            self::guard(is_array($pair) && count($pair) === ($signedApproval ? 6 : 4));
            foreach (['quote','quote_signature','owners','owners_signature'] as $field) {
                self::guard(is_string($pair[$field] ?? null));
            }
            $current = self::forCancellation($pair['quote'], $pair['quote_signature'],
                $pair['owners'], $pair['owners_signature']);
            self::guard($expected === null || hash_equals($expected->digest, $current->digest));
            if (!$signedApproval) {
                self::guard($approval instanceof \Closure);
                return $current->executeLocked($executor, $request, $actor, $actorName, $web, $enrollment, $approval);
            }
            // One stable file lock covers all three attestations through the
            // SIF commit. The actor/decision/grants are never read from CLI
            // arguments or from the WEB draft as authorization.
            self::guard(getenv('SIF_CANCELLATION_2008_SIGNED_APPROVAL') === '1'
                && is_string($pair['approval'] ?? null) && is_string($pair['approval_signature'] ?? null));
            $approved = $current->readApproval($pair['approval'], $pair['approval_signature']);
            return $current->executeLocked($executor, $request, $actor, $approved['actor_name'], $web, $enrollment,
                static function (PDO $sif, string $id, int $number, string $operator) use ($approved,$currentAuthority): array {
                    self::guard(time() < $approved['expires']
                        && $id === $approved['plan']['decision']['request_id']
                        && $number === $approved['plan']['decision']['enrollment_id']
                        && $operator === $approved['plan']['actor_id']);
                    self::guard($currentAuthority($approved['plan']) === true);
                    return $approved['plan'];
                }, $approved['expires']);
            });
    }

    /** A separate authorization authority approves the exact persisted plan.
     * Commercial and accounting keys cannot authorize the administrative act.
     * No signers or keys are created by PAY. */
    public function readApproval(string $json, string $signature): array
    {
        self::guard(getenv('SIF_ENV') === 'development' && extension_loaded('openssl'));
        [$key, $modulus] = self::key('APPROVAL');
        [, $commercial] = self::key('OBLIGATION');
        self::guard($modulus !== $commercial);
        if($this->lots!==[]){[, $accounting]=self::key('OWNERSHIP');self::guard($modulus!==$accounting);}
        $data = self::read('APPROVAL', $key, $json, $signature);
        $context = $data['context'];
        self::guard(count($context) === count($this->context));
        foreach ($this->context as $field => $value) {
            self::guard(array_key_exists($field, $context) && $context[$field] === $value);
        }
        $plan = $data['proof']['plan'] ?? null;
        $name = $data['proof']['actor_name'] ?? null;
        self::guard(is_string($data['proof']['evidence_pair_sha256'] ?? null)
            && hash_equals($this->digest, $data['proof']['evidence_pair_sha256'])
            && is_array($plan) && ($plan['approved'] ?? null) === true
            && is_string($name) && trim($name) !== '' && strlen($name) <= 160
            && preg_match('/[\\x00-\\x1f\\x7f]/', $name) !== 1
            && ($plan['actor_id'] ?? null) === $context['actor_id']
            && EnrollmentCancellationRouteAuthority::requiredRoutes($plan) !== null
            && is_array($plan['decision'] ?? null));
        foreach (['request_id','enrollment_id','input_hash','source_hash','snapshot_hash'] as $field) {
            self::guard(($plan['decision'][$field] ?? null) === $context[$field]);
        }
        foreach (['idpag','state','price_cents'] as $field) {
            self::guard(($plan[$field] ?? null) === $context[$field]);
        }
        self::guard(($plan['decision']['paid'] ?? null) === $context['payment_cents']);
        if($this->lots===[]){
            $scope=$plan['direct_receipt_scope']??null;
            self::guard(is_array($scope)&&Fac044OriginalTpvReturn::validScope($scope)
                &&($scope['enrollment_id']??null)===$context['enrollment_id']&&($plan['owner_key']??null)===null);
        }else self::guard(!isset($plan['direct_receipt_scope']));
        if ($context['payment_cents']===0) {
            self::guard(count($this->lots)===2 && ($this->lots['no_funds']??null)===true
                && is_string($this->lots['evidence_ref']??null) && trim($this->lots['evidence_ref'])!==''
                && ($plan['no_funds_ref']??null)===$this->lots['evidence_ref']);
        }
        return ['plan'=>$plan, 'actor_name'=>$name, 'expires'=>$data['expires']];
    }

    /** Operational DEV entry: no untrusted callback or actor name argument. */
    public static function applyCurrentApprovedCancellation(
        EnrollmentCancellationExecutionService $executor, string $request, string $actor,
        PDO $web, int $enrollment, \Closure $currentAuthority
    ): array {
        return self::dispatch(null, $executor, $request, $actor, '', $web, $enrollment, null, true, $currentAuthority);
    }

    public static function applyCurrentCancellation(
        EnrollmentCancellationExecutionService $executor, string $request, string $actor,
        string $actorName, PDO $web, int $enrollment, \Closure $approval
    ): array {
        return self::dispatch(null, $executor, $request, $actor, $actorName, $web, $enrollment, $approval);
    }

    /** Previously parsed evidence may only execute while the same pair remains current. */
    public function applyCancellation(
        EnrollmentCancellationExecutionService $executor, string $request, string $actor,
        string $actorName, PDO $web, int $enrollment, \Closure $approval
    ): array {
        return self::dispatch($this, $executor, $request, $actor, $actorName, $web, $enrollment, $approval);
    }

    private function executeLocked(
        EnrollmentCancellationExecutionService $executor, string $request, string $actor,
        string $actorName, PDO $web, int $enrollment, \Closure $approval, ?int $approvalExpires = null
    ): array {
        self::guard(getenv('SIF_ENV') === 'development' && time() < $this->expires
            && $request === $this->context['request_id'] && $actor === $this->context['actor_id']
            && $enrollment === $this->context['enrollment_id']);
        return $executor->applyTransitional($request, $actor, $actorName, $web, $enrollment,
            function (PDO $sif, string $id, int $number, string $operator) use ($approval, $approvalExpires): array {
                self::guard($approvalExpires === null || time() < $approvalExpires);
                $plan = $approval($sif, $id, $number, $operator);
                if($this->lots===[])self::guard($approvalExpires!==null&&is_array($plan['direct_receipt_scope']??null));
                if ($this->context['payment_cents']===0) self::guard($approvalExpires!==null
                    && count($this->lots)===2 && ($this->lots['no_funds']??null)===true
                    && is_string($this->lots['evidence_ref']??null)
                    && ($plan['no_funds_ref']??null)===$this->lots['evidence_ref']);
                foreach (['input_hash','source_hash','snapshot_hash'] as $field) {
                    self::guard(($plan['decision'][$field] ?? null) === $this->context[$field]);
                }
                return $plan;
            },
            function (PDO $sif, PDO $web, array $source) use ($approvalExpires): array {
                self::guard($approvalExpires === null || time() < $approvalExpires);
                $this->checkSource($sif, $web, $source);
                self::guard(TransitionalEnrollmentCommercialEvidence::protectedAmount($source, $this->quote) !== null);
                return $this->quote;
            },
            function (PDO $sif, PDO $web, string $lot, array $root, array $source, ?array $target) use ($approvalExpires): array {
                self::guard($approvalExpires === null || time() < $approvalExpires);
                $this->checkSource($sif, $web, $source);
                $proof = $this->lots[$lot] ?? null;
                self::guard($target === null && is_array($proof) && isset($root['remaining_cents'])
                    && ($proof['remaining_cents'] ?? null) === $root['remaining_cents']
                    && TransitionalEnrollmentCommercialEvidence::verifiedOwner($lot, $root, $source, null, $proof) !== null);
                if ($approvalExpires === null) return $proof;
                // The signature does not make an expired/revoked certificate
                // current. Re-read the canonical receipt/allocations under the
                // real SIF and WEB locks and match all signed receipt anchors.
                $reader = CourseTermsFundEvidence::verifiedReceiptReader(
                    static function (PDO $sif, PDO $web, array $scope) use ($proof, $approvalExpires): bool {
                        if (time() >= $approvalExpires) return false;
                        foreach ($scope as $field => $value) {
                            if (!array_key_exists($field, $proof) || $proof[$field] !== $value) return false;
                        }
                        return true;
                    }
                );
                $live = $reader($sif, $web, $lot, $root, $source);
                self::guard($live !== [] && time() < $approvalExpires
                    && TransitionalEnrollmentCommercialEvidence::verifiedOwner($lot, $root, $source, null, $live)
                        === $proof['owner_key']);
                return $live;
            }
        );
    }
}
