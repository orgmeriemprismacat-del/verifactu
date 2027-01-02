<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

final class RedsysPaymentIntentService
{
    private const SOURCE_TYPES = ['CURS', 'PACK', 'GRUP', 'REGAL', 'USOC_ALUMNE', 'WITHDRAWN_COURSE_DEBT'];

    public function __construct(
        private RedsysPaymentIntentRepository $intents,
        private UuidGenerator $uuidGenerator,
        private ?CourseIntentSnapshotValidator $courseSnapshots = null
    ) {
        $this->courseSnapshots ??= new CourseIntentSnapshotValidator();
    }

    /**
     * UC-112: the specialized CURS/USOC checkout cannot bypass the generic
     * signed-bank-evidence gate when returning an already-created intent.
     * Caller holds the SIF transaction; reread the current bank order under
     * lock to close the gap between its prior query and signed callback.
     */
    public function assertNoBankEvidenceForCourseReuse(\PDO $db, array $existing): void
    {
        $this->assertSpecializedBankEvidenceForStatus($db, $existing, 'PENDING');
    }

    /**
     * UC-112: after a verified unpaid retirement, the former CANCELLED
     * Redsys order must STILL be clear of late signed callbacks or charges.
     */
    public function assertNoBankEvidenceForRetiredCourseOrder(\PDO $db, array $existing, bool $lock = true): void
    {
        $this->assertSpecializedBankEvidenceForStatus($db, $existing, 'CANCELLED', $lock);
    }

    /** Shared UC112 retirement in the historical fiscal workspace. Use the
     * canonical no-bank-evidence guard; signed denial remains individual-only.
     * No status update, retirement creation or new attempt is permitted here. */
    public function assertVerifiedSharedHistoricalRetirement(\PDO $db,array $intent,array $proof,array $scope):void
    {
        if (!$db->inTransaction()) throw SifException::conflict('Shared retirement requires a locked payment obligation');
        self::assertSharedRetirementProof($intent,$proof,$scope);
        $locked=$this->intents->findByUuid($db,$intent['UUID_INTENT'],true);
        if(!$locked||$locked!==$intent)throw SifException::conflict('Shared retired intent changed');
        $this->assertNoBankEvidenceForReuse($db,$locked);
    }

    /** Pure validation also used in the read-only status endpoint; never grants a payment. */
    public static function assertSharedRetirementProof(array $intent,array $proof,array $scope):void
    {
        $snapshot=json_decode((string)($intent['SNAPSHOT_JSON']??''),true);
        $operation=is_array($snapshot)?($snapshot['operation']['uuid']??null):null;
        if(!is_string($operation)||!preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$operation)
            ||($proof['UUID_OPERATION']??null)!==$operation
            ||!in_array($scope['kind']??null,['PACK','GRUP'],true)
            ||($intent['STATUS']??null)!=='CANCELLED'||($intent['SOURCE_TYPE']??null)!==$scope['kind']
            ||($proof['SOURCE_TYPE']??null)!==$scope['kind']
            ||($proof['UUID_INTENT']??null)!==$intent['UUID_INTENT']||($proof['DS_ORDER']??null)!==$intent['DS_ORDER']
            ||(string)$proof['SOURCE_ID']!==(string)$intent['SOURCE_ID']
            ||(string)$proof['IDPAG']!==(string)$scope['idpag']||(string)$intent['IDPAG']!==(string)$scope['idpag']
            ||!is_string($proof['SNAPSHOT_SHA256']??null)||!hash_equals($proof['SNAPSHOT_SHA256'],hash('sha256',$intent['SNAPSHOT_JSON']))
            ||!preg_match('/^[a-f0-9]{64}$/D',(string)($proof['BANK_EVIDENCE_SHA256']??''))
            ||trim((string)($proof['BANK_REFERENCE']??''))===''||trim((string)($proof['VERIFIED_BY']??''))===''
            ||SignedDeniedCourseIntentProof::isSignedRetirement($proof))
            throw SifException::conflict('Original verified shared TPV retirement differs');
        $utc=new \DateTimeZone('UTC');
        $verified=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',(string)($proof['BANK_VERIFIED_AT']??''),$utc);
        $expiry=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',(string)($intent['EXPIRES_AT']??''),$utc);
        if(!$verified||!$expiry||$verified->format('Y-m-d H:i:s')!==$proof['BANK_VERIFIED_AT']
            ||$expiry->format('Y-m-d H:i:s')!==$intent['EXPIRES_AT']||$verified<$expiry||$verified>new \DateTimeImmutable('now',$utc))
            throw SifException::conflict('Shared retirement bank proof time invalid');
    }

    /** Administrative UC088 retirement only: requires the canonical locked, expired attempt.
     * This is a local absence check, not bank clearance; the caller must independently verify closure. */
    public function assertNoBankEvidenceForPendingSharedRetirement(\PDO $db,array $intent):void
    {
        $rawExpiry=$intent['EXPIRES_AT']??null;
        $utc=new \DateTimeZone('UTC');
        $expiry=is_string($rawExpiry)?\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$rawExpiry,$utc):false;
        if (!$db->inTransaction() || ($intent['STATUS']??null)!=='PENDING'
            || ($intent['SOURCE_TYPE']??null)!=='PACK'
            || !$expiry || $expiry->format('Y-m-d H:i:s')!==$rawExpiry || $expiry>new \DateTimeImmutable('now',$utc))
            throw SifException::conflict('Scoped PACK retirement requires a locked expired pending order');
        $locked=$this->intents->findByUuid($db,$intent['UUID_INTENT'],true);
        if(!$locked||$locked!==$intent)throw SifException::conflict('Scoped PACK retirement intent changed');
        $this->assertNoBankEvidenceForReuse($db,$locked);
    }

    /**
     * A retirement is an audit record, not a permanent guarantee of no charge.
     * Recheck every cancelled shared attempt across the IDPAG before offering
     * another order, including attempts at an earlier paid-before balance.
     * No retirement table is needed for receipts with no cancelled attempts.
     */
    public function assertRetiredSharedOrdersStillUnpaid(
        \PDO $db, string $kind, int $idpag
    ): void {
        if (!$db->inTransaction() || $idpag <= 0 || !in_array($kind, ['PACK', 'GRUP'], true)) {
            throw SifException::conflict('Shared retirement check requires a locked payment obligation');
        }
        $cancelled = $this->readVerifiedRetirementRows(
            $db,
            "SELECT i.* FROM redsys_payment_intent i
             WHERE i.SOURCE_TYPE = ? AND i.IDPAG = ? AND i.STATUS = 'CANCELLED'
             ORDER BY i.UUID_INTENT FOR UPDATE",
            [$kind, (string) $idpag], true, true
        );
        foreach ($cancelled as $intent) {
            $uuid = $intent['UUID_INTENT'] ?? null;
            if (!is_string($uuid) || $uuid === '') {
                throw SifException::conflict('Shared cancelled intent has no immutable identity');
            }
            $rows = $this->readVerifiedRetirementRows(
                $db,
                'SELECT * FROM redsys_verified_intent_retirement WHERE UUID_INTENT = ? FOR UPDATE',
                [$uuid], true, true
            );
            $proof = $rows[0] ?? [];
            $snapshot = json_decode((string) ($intent['SNAPSHOT_JSON'] ?? ''), true);
            $operation = $snapshot['operation']['uuid'] ?? null;
            if (count($rows) !== 1 || !is_string($operation) || $operation === ''
                || ($proof['UUID_OPERATION'] ?? null) !== $operation) {
                throw SifException::conflict('Cancelled shared order requires verified retirement reconciliation');
            }
            $this->assertVerifiedSharedHistoricalRetirement(
                $db, $intent, $proof, ['kind' => $kind, 'idpag' => $idpag]
            );
        }
    }

    private function assertSpecializedBankEvidenceForStatus(
        \PDO $db,
        array $existing,
        string $expectedStatus, bool $lock = true
    ): void {
        if ($lock&&!$db->inTransaction()) {
            throw SifException::conflict('Course bank intent requires a locked transaction');
        }
        $order = $existing['DS_ORDER'] ?? null;
        $uuid = $existing['UUID_INTENT'] ?? null;
        if (!is_string($order)
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1
            || !is_string($uuid) || $uuid === '') {
            throw SifException::conflict('Course bank order identity is unavailable');
        }
        $locked = $this->intents->findByDsOrder($db, $order, $lock);
        if ($locked === null) {
            throw SifException::conflict('Course bank order disappeared before reuse');
        }
        // Do not convert an altered order/snapshot/payer into a new payment.
        foreach ([
            'UUID_INTENT', 'DS_ORDER', 'IDPAG', 'SOURCE_TYPE', 'SOURCE_ID',
            'EXPECTED_AMOUNT', 'CURRENCY', 'TERMINAL', 'SNAPSHOT_JSON',
            'EXPIRES_AT', 'STATUS',
        ] as $field) {
            if (!array_key_exists($field, $existing)
                || !array_key_exists($field, $locked)
                || $locked[$field] !== $existing[$field]) {
                throw SifException::conflict(
                    'Course bank intent changed before evidence verification'
                );
            }
        }
        if ($locked['STATUS'] !== $expectedStatus
            || !in_array($locked['SOURCE_TYPE'], ['CURS', 'USOC_ALUMNE'], true)) {
            throw SifException::conflict('Course bank intent is not eligible for reuse');
        }
        // Reuse the *same* five-table guard as generic idempotency (including
        // SQL errors, claims and queued callbacks), not another SQL copy.
        $this->assertNoBankEvidenceForReuse($db, $locked, $lock);
    }

    /**
     * UC-112: shared CURS/USOC/AP bank custody, only inside the caller's
     * enrollment-locked SIF transaction. All retired orders remain immutable.
     * A bank callback arriving after retirement must block new checkout.
     */
    public function assertNoCompetingUnnotifiedCourseIntent(
        \PDO $db,
        int $idpag,
        int $inscriptionId,
        string $expectedSourceType,
        ?string $linkedIntentUuid
    ): void {
        if (!$db->inTransaction() || $idpag <= 0 || $inscriptionId <= 0
            || !in_array($expectedSourceType, ['CURS', 'USOC_ALUMNE'], true)
            || ($linkedIntentUuid !== null && trim($linkedIntentUuid) === '')) {
            throw SifException::conflict('Course bank retry requires a locked enrollment and intent');
        }

        $sourceId = (string) $inscriptionId;
        $outstanding = array_merge(
            $this->intents->findUnnotifiedBySource(
                $db, 'CURS', $sourceId, true, null, true, true
            ),
            $this->intents->findUnnotifiedBySource(
                $db, 'USOC_ALUMNE', $sourceId, true, null, true, true
            )
        );
        if (count($outstanding) > 1) {
            throw SifException::conflict('Multiple unresolved enrollment bank attempts require reconciliation');
        }
        foreach ($outstanding as $intent) {
            if ($linkedIntentUuid === null
                || !is_string($intent['UUID_INTENT'] ?? null)
                || !hash_equals($linkedIntentUuid, $intent['UUID_INTENT'])
                || (string) ($intent['IDPAG'] ?? '') !== (string) $idpag
                || ($intent['SOURCE_TYPE'] ?? null) !== $expectedSourceType
                || (string) ($intent['SOURCE_ID'] ?? '') !== $sourceId
                || ($intent['STATUS'] ?? null) !== 'PENDING') {
                throw SifException::conflict(
                    'Another unresolved course bank attempt must be reconciled before checkout'
                );
            }
        }
    }


    /**
     * Keep silent PDO failures from turning bank evidence into an empty ledger.
     * The caller already owns the canonical enrollment SIF transaction/lock.
     *
     * @param array<int, string> $parameters
     * @return array<int, array<string, mixed>>
     */
    private function readVerifiedRetirementRows(\PDO $db, string $sql, array $parameters, bool $lock = true, bool $verifyFetchState = false): array
    {
        if ($lock&&!$db->inTransaction()) {
            throw SifException::conflict('Verified bank retirement read requires enrollment transaction');
        }
        try {
            $statement = $db->prepare($sql);
            if ($statement === false || $statement->execute($parameters) !== true) {
                throw SifException::unavailable('Verified bank retirement ledger unavailable');
            }
            $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($rows) || ($verifyFetchState && !in_array($statement->errorCode(), ['00000', '02000'], true))) {
                throw SifException::unavailable('Verified bank retirement ledger unavailable');
            }
            return $rows;
        } catch (\PDOException $exception) {
            // A database exception is never evidence that an order was unpaid.
            // No SQL text, credential or customer data is exposed by the API.
            throw SifException::unavailable('Verified bank retirement ledger unavailable');
        }
    }

    public function assertRetiredEnrollmentOrdersStillUnpaid(
        \PDO $db,
        int $idpag,
        int $inscriptionId
    ): void {
        if (!$db->inTransaction() || $idpag <= 0 || $inscriptionId <= 0) {
            throw SifException::conflict(
                'Retired course bank scope requires a locked enrollment transaction'
            );
        }
        $retired = $this->readVerifiedRetirementRows(
            $db,
            "SELECT r.UUID_OPERATION, r.SOURCE_TYPE,
                    i.SOURCE_TYPE AS INTENT_SOURCE_TYPE
             FROM redsys_payment_intent i
             INNER JOIN redsys_verified_intent_retirement r
                 ON r.UUID_INTENT = i.UUID_INTENT
             WHERE i.SOURCE_TYPE IN ('CURS', 'USOC_ALUMNE')
               AND i.SOURCE_ID = ?
             ORDER BY r.UUID_OPERATION, r.UUID_INTENT FOR UPDATE",
            [(string) $inscriptionId]
        );
        $checked = [];
        foreach ($retired as $item) {
            $operationUuid = $item['UUID_OPERATION'] ?? null;
            $sourceType = $item['SOURCE_TYPE'] ?? null;
            if (!is_string($operationUuid) || $operationUuid === ''
                || !is_string($sourceType)
                || !in_array($sourceType, ['CURS', 'USOC_ALUMNE'], true)
                || $sourceType !== ($item['INTENT_SOURCE_TYPE'] ?? null)) {
                throw SifException::conflict('Retired course bank source has inconsistent ownership');
            }
            $key = $sourceType . '|' . $operationUuid;
            if (isset($checked[$key])) {
                continue;
            }
            $checked[$key] = true;
            $this->assertVerifiedIndividualRetirementStillUnpaid(
                $db, ['UUID_OPERATION' => $operationUuid],
                $idpag, $inscriptionId, $sourceType
            );
        }
    }


    public function assertVerifiedIndividualRetirementStillUnpaid(
        \PDO $db,
        array $operation,
        int $idpag,
        int $inscriptionId,
        string $sourceType, bool $lock = true
    ): void {
        if (!in_array($sourceType, ['CURS', 'USOC_ALUMNE'], true)) {
            throw SifException::conflict('Unsupported individual retirement channel');
        }
        if ($lock&&!$db->inTransaction()) {
            throw SifException::conflict('USOC renewal requires an active transaction');
        }
        $operationUuid = trim((string) ($operation['UUID_OPERATION'] ?? ''));
        if ($operationUuid === '' || $idpag <= 0 || $inscriptionId <= 0) {
            throw SifException::conflict('USOC renewal has no verified commercial identity');
        }
        $retired = $this->readVerifiedRetirementRows(
            $db,
            "SELECT UUID_INTENT, DS_ORDER, IDPAG, SOURCE_ID, SOURCE_TYPE,
                    SNAPSHOT_SHA256, BANK_REFERENCE, BANK_EVIDENCE_SHA256,
                    BANK_VERIFIED_AT, VERIFIED_BY
             FROM redsys_verified_intent_retirement
             WHERE UUID_OPERATION = ? AND SOURCE_TYPE = ?
             ORDER BY UUID_INTENT".($lock?" FOR UPDATE":""),
            [$operationUuid, $sourceType], $lock
        );
        if ($retired === []) {
            throw SifException::conflict(
                'Individual READY_FOR_PAYMENT requires verified unpaid bank retirement'
            );
        }

        foreach ($retired as $proof) {
            $oldUuid = $proof['UUID_INTENT'] ?? null;
            $oldOrder = $proof['DS_ORDER'] ?? null;
            if (!is_string($oldUuid) || $oldUuid === ''
                || !is_string($oldOrder) || $oldOrder === ''
                || (string) ($proof['IDPAG'] ?? '') !== (string) $idpag
                || (string) ($proof['SOURCE_ID'] ?? '') !== (string) $inscriptionId
                || ($proof['SOURCE_TYPE'] ?? null) !== $sourceType) {
                throw SifException::conflict('Individual verified retirement identity is inconsistent');
            }
            $oldIntent = $this->intents->findByUuid($db, $oldUuid, $lock);
            if ($oldIntent === null
                || (string) ($oldIntent['DS_ORDER'] ?? '') !== $oldOrder
                || (string) ($oldIntent['IDPAG'] ?? '') !== (string) $idpag
                || (string) ($oldIntent['SOURCE_ID'] ?? '') !== (string) $inscriptionId
                || ($oldIntent['SOURCE_TYPE'] ?? null) !== $sourceType
                || ($oldIntent['STATUS'] ?? null) !== 'CANCELLED') {
                throw SifException::conflict(
                    'Individual retired order changed or is no longer terminal'
                );
            }
            // A matching DS_ORDER alone is not an auditable bank clearance.
            // Revalidate the immutable proof fields written by the approved
            // retirement CLI and bind the digest to the original snapshot.
            $snapshotHash = $proof['SNAPSHOT_SHA256'] ?? null;
            $bankDigest = $proof['BANK_EVIDENCE_SHA256'] ?? null;
            $bankReference = $proof['BANK_REFERENCE'] ?? null;
            $verifiedBy = $proof['VERIFIED_BY'] ?? null;
            $verifiedRaw = $proof['BANK_VERIFIED_AT'] ?? null;
            $expiryRaw = $oldIntent['EXPIRES_AT'] ?? null;
            $utc = new \DateTimeZone('UTC');
            $verifiedAt = is_string($verifiedRaw)
                ? \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $verifiedRaw, $utc)
                : false;
            $expiresAt = is_string($expiryRaw)
                ? \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $expiryRaw, $utc)
                : false;
            $signedDenial = SignedDeniedCourseIntentProof::isSignedRetirement($proof);
            if (!is_string($snapshotHash)
                || preg_match('/^[a-f0-9]{64}$/D', $snapshotHash) !== 1
                || !hash_equals($snapshotHash, hash('sha256', (string) ($oldIntent['SNAPSHOT_JSON'] ?? '')))
                || !is_string($bankDigest)
                || preg_match('/^[a-f0-9]{64}$/D', $bankDigest) !== 1
                || !is_string($bankReference) || trim($bankReference) === ''
                || !is_string($verifiedBy) || trim($verifiedBy) === ''
                || !$verifiedAt || $verifiedAt->format('Y-m-d H:i:s') !== $verifiedRaw
                || !$expiresAt || $expiresAt->format('Y-m-d H:i:s') !== $expiryRaw
                // Manual, no-callback retirements require expiry FIRST.
                // An already signed bank refusal is definitive before TTL.
                || (!$signedDenial && $verifiedAt < $expiresAt)
                || $verifiedAt > new \DateTimeImmutable('now', $utc)) {
                throw SifException::conflict(
                    'Individual bank retirement lacks valid immutable verification evidence'
                );
            }

            if ($signedDenial) {
                // A final Redsys refusal is an affirmative signed non-payment
                // proof, NOT the no-callback proof used by UC112's CLI.
                // Recheck the same bank journal/claims/queue after every
                // further refusal, before each new DS_ORDER.
                (new SignedDeniedCourseIntentProof())->verifyRetired(
                    $db, $oldIntent, $proof, $lock
                );
            } else {
                // Old UC112 bank-verification path stays strictly empty of
                // all callbacks, payments, claims and queue records.
                $this->assertNoBankEvidenceForRetiredCourseOrder($db, $oldIntent, $lock);
            }
        }
    }

    public function create(\PDO $db, array $input): array
    {
        $snapshot = $input['snapshot'] ?? null;
        if (is_array($snapshot) && array_key_exists('recipient_scoped_protocol', $snapshot)) {
            throw SifException::conflict('Recipient-scoped bank intent requires its dedicated SIF command owner');
        }
        return $this->createInternal($db, $input, false);
    }

    /** The dedicated UC-088 owner already holds the full commercial lock. */
    public function createRecipientScoped(\PDO $db, array $input): array
    {
        $runtime = new RecipientScopedPaymentRuntimePolicy();
        $runtime->assertEnabled();
        $runtime->assertDatabase($db);
        if (!$db->inTransaction()
            || ($input['snapshot']['recipient_scoped_protocol'] ?? null) !== 'UC088_V1'
            || !in_array($input['source_type'] ?? null, ['PACK', 'GRUP'], true)) {
            throw SifException::conflict('Recipient bank intent requires a locked canonical UC-088 command');
        }
        return $this->createInternal($db, $input, true);
    }

    private function createInternal(\PDO $db, array $input, bool $recipientScoped): array
    {
        $snapshot = $input['snapshot'] ?? [];
        if (!is_array($snapshot) || $snapshot === []) {
            throw SifException::validation('Redsys payment intent snapshot is required');
        }

        $idpag = $this->optionalPositiveInt($input['idpag'] ?? null);
        $sourceType = $this->sourceType($input['source_type'] ?? null);
        $sourceId = $this->sourceId($input['source_id'] ?? null);
        $expectedAmount = $this->amount($input['expected_amount'] ?? null);

        if ($sourceType === 'WITHDRAWN_COURSE_DEBT'
            && (getenv('SIF_WITHDRAWAL_DEBT_REDSYS_SETTLEMENT_ENABLED') !== '1'
                || !in_array(strtolower((string) getenv('SIF_ENV')), ['dev', 'development', 'test'], true))
        ) {
            throw SifException::conflict('Withdrawn-course payment intent is disabled');
        }

        // Validate signed bank identity before any channel-specific snapshot
        // resolver, especially REGAL which reads the commercial ledger.
        // Malformed orders/currency/terminal must not reach SQL.
        $dsOrder = $this->dsOrder($input['ds_order'] ?? null);
        $currency = $this->currency($input['currency'] ?? 'EUR');
        $terminal = $this->terminal($input['terminal'] ?? null);

        // Durable F-03 guard, checked after signed bank identity and before
        // any channel-specific snapshot or school SQL read.
        if (in_array($sourceType, ['CURS', 'USOC_ALUMNE'], true)) {
            if ($idpag === null
                || preg_match('/^[1-9][0-9]*$/D', $sourceId) !== 1
                || (string) (int) $sourceId !== $sourceId) {
                throw SifException::validation('Individual school-group intent needs an enrollment and IDPAG');
            }
            (new GroupSchoolPayerTakeoverGuard())
                ->assertOriginalIndividualCheckoutAllowed($db, (int) $sourceId, $idpag);
        } elseif ($sourceType === 'GRUP') {
            (new GroupSchoolPayerTakeoverGuard())
                ->assertOriginalGroupCheckoutAllowed($db, $idpag ?? 0);
        }

        if ($sourceType === 'CURS') {
            $this->courseSnapshots->validate($snapshot, $idpag, $sourceId, $expectedAmount);
        } elseif ($sourceType === 'PACK') {
            $this->validatePackSnapshot($snapshot, $idpag, $sourceId, $expectedAmount, $recipientScoped);
        } elseif ($sourceType === 'REGAL') {
            $this->validateGiftSnapshot($db, $snapshot, $sourceId, $expectedAmount);
        }

        $snapshotJson = json_encode(
            $snapshot,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
        );
        if ($snapshotJson === false) {
            throw SifException::validation('Redsys payment intent snapshot is not serializable');
        }

        $intent = [
            'uuid_intent' => $this->uuidGenerator->generate(),
            'ds_order' => $dsOrder,
            'idpag' => $idpag,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'expected_amount' => $expectedAmount,
            'currency' => $currency,
            'terminal' => $terminal,
            'snapshot_json' => $snapshotJson,
            'status' => 'PENDING',
            'created_by' => isset($input['created_by']) ? trim((string) $input['created_by']) : null,
            'expires_at' => isset($input['expires_at']) ? trim((string) $input['expires_at']) : null,
        ];
        if ($recipientScoped) {
            // Validate the exact downstream worker/status/document contract
            // with the real generated bank identity BEFORE its first INSERT.
            RecipientScopedReceiptEvidence::frozenScope([
                'UUID_INTENT' => $intent['uuid_intent'], 'DS_ORDER' => $intent['ds_order'],
                'SOURCE_TYPE' => $sourceType, 'SOURCE_ID' => $sourceId, 'IDPAG' => $idpag,
                'EXPECTED_AMOUNT' => $expectedAmount, 'CURRENCY' => $currency,
                'TERMINAL' => $terminal, 'EXPIRES_AT' => $intent['expires_at'],
            ], $snapshot);
        }
        if ($intent['source_type'] === 'REGAL' && !ctype_digit($intent['source_id'])) {
            throw SifException::validation('Redsys gift payment intent source ID must be numeric');
        }

        // Response contract is server-validated and intentionally excludes
        // fiscal billing/PII or the full frozen snapshot. A web checkout may
        // compare these fields fail-closed before creating Redsys merchant data.
        $responseContract = [
            'idpag' => $intent['idpag'],
            'source_type' => $intent['source_type'],
            'source_id' => $intent['source_id'],
            'expected_amount' => $intent['expected_amount'],
            'currency' => $intent['currency'],
            'terminal' => $intent['terminal'],
        ];

        $ownsTransaction=!$db->inTransaction();
        if($ownsTransaction&&$db->beginTransaction()!==true)throw SifException::unavailable('Bank intent transaction unavailable.');
        try{
            SensitiveDiscountPaymentFence::beforeIntent($db,[
                'source_type'=>$sourceType,'source_id'=>$sourceId,'idpag'=>$idpag,'snapshot'=>$snapshot]);
            if(in_array($sourceType,['PACK','GRUP'],true))(new PaymentLinkSourceBlockGuard())->assertSharedLinkUsable($db,$idpag??0,$snapshot);
            $environment=getenv('SIF_ENV');
            if (in_array($sourceType,['CURS','USOC_ALUMNE'],true)
                && (in_array($environment,['development','dev','test'],true)
                    || ($environment==='preproduction' && TransitionalBusinessRuntime::individualCancellation())
                    || ($environment==='production' && ManualLinkedRuntime::fenceEnabled()))) {
                (new \Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository())->lockInscription($db,(int)$sourceId);
                if ($environment!=='test') Uc023HistoricalCommercialReconciliation::assertCheckoutUnreserved($db,(int)$sourceId);
                (new PaymentLinkSourceBlockGuard())->assertNoUsocCancellation($db,(int)$sourceId,$idpag,true);
            }
            if($sourceType==='CURS'&&(getenv('SIF_ENV')==='development'
                ||(getenv('SIF_ENV')==='production'&&ManualLinkedRuntime::fenceEnabled()))
                &&ManualUsocStudentInstallment::familyExists($db,(int)$sourceId,$idpag))
                throw SifException::conflict('USOC installment owner must be reconciled before another payment channel');
            if($sourceType==='USOC_ALUMNE'){
                if(isset($snapshot['payment']['uc004_student_collection'])){
                    if($ownsTransaction||getenv('SIF_ENV')!=='development'||!ManualLinkedRuntime::fenceEnabled())
                        throw SifException::conflict('UC004 USOC collection requires canonical checkout');
                    (new UsocIntentSnapshotValidator())->validate($snapshot,$idpag,$sourceId,$expectedAmount);
                    $invoice=$snapshot['payment']['before_payment_invoice_uuid'];
                    $a=(new \Prisma\Sif\Repository\Uc004MultilineEconomicJournal())->account($db,$invoice);
                    if(!in_array((int)$sourceId,Uc004MultilinePaymentOwner::memberIds($a['targets']),true))
                        throw SifException::conflict('UC004 USOC native scope changed');
                    Uc004MultilineUsocQuota::assertCardBinding($db,$a,(int)$sourceId,$snapshot);
                    Uc004MultilineWebProjection::assertAcknowledged($db,$a,(int)$sourceId,$idpag,1000,
                        Uc004MultilineEconomicPlan::cents($snapshot['payment']['paid_before']),$dsOrder,$snapshot);
                }
                $partial=array_key_exists('student_installment',$snapshot);
                if($partial){
                    if(!ManualUsocStudentInstallment::cardEnabled()||$ownsTransaction)
                        throw SifException::conflict('USOC installment requires canonical staged checkout');
                    (new UsocIntentSnapshotValidator())->validate($snapshot,$idpag,$sourceId,$expectedAmount);
                    $op=(new \Prisma\Sif\Repository\CommercialOperationRepository())->findByUuid($db,(string)($snapshot['operation']['uuid']??''),true);
                    $before=$snapshot['student_installment']['before_cents'];
                    $base=ManualUsocStudentInstallment::fractionSource((int)$sourceId,$idpag,$before);
                    if(!$op||$op['SOURCE_TYPE']!=='USOC_ALUMNE'||$op['SOURCE_CHANNEL']!=='REDSYS'||!in_array($op['STATUS'],['READY_FOR_INVOICE','READY_FOR_PAYMENT'],true)
                        ||$op['UUID_INTENT']!==null||$op['UUID_FACTURA']!==null||$op['UUID_PAYMENT']!==null
                        ||!preg_match('/^'.preg_quote($base,'/').'(?:\|RETRY:([1-9][0-9]{0,3}))?$/D',$op['SOURCE_ID'],$match)||$op['NET_AMOUNT']!==$expectedAmount)
                        throw SifException::conflict('USOC installment commercial staging is missing');
                    $attempt=(int)($match[1]??0);
                    if($attempt>1000)throw SifException::conflict('USOC installment renewal limit');
                    if($attempt>0){
                        $previous=(new \Prisma\Sif\Repository\CommercialOperationRepository())->findByIdempotencyKey($db,'UC019A|USOC_STUDENT_INSTALLMENT|'.ManualUsocStudentInstallment::fractionSource((int)$sourceId,$idpag,$before,$attempt-1),true);
                        if(!$previous||$previous['STATUS']!=='READY_FOR_PAYMENT'||$previous['UUID_INTENT']!==null||$previous['UUID_FACTURA']!==null||$previous['UUID_PAYMENT']!==null)
                            throw SifException::conflict('Previous student interval must have verified retirement');
                        $this->assertIndividualCheckoutRenewal($db,$previous,$idpag,(int)$sourceId,'USOC_ALUMNE');
                    }
                    if($op['STATUS']==='READY_FOR_PAYMENT')
                        $this->assertIndividualCheckoutRenewal($db,$op,$idpag,(int)$sourceId,'USOC_ALUMNE');
                }elseif(ManualUsocStudentInstallment::familyExists($db,(int)$sourceId,$idpag)){
                    throw SifException::conflict('USOC student installment owner already established');
                }
            }
            // Preserve UC090's older-enrollment review gate as well as the
            // canonical UC020b price-projection fence. Both cover replays.
            $persist = fn(): array => $this->persistFencedIntent($db,$intent,$responseContract);
            $result = in_array($sourceType, ['CURS','USOC_ALUMNE'], true)
                ? (new LateDiscountCourseIntentReviewBoundary())->issue($db,(int)$sourceId,$persist)
                : $persist();
            if($ownsTransaction)SensitiveDiscountCommitAcknowledgement::commit($db,'Bank intent commit requires reconciliation.');
            return $result;
        }catch(\Throwable $error){
            if($ownsTransaction)SensitiveDiscountCommitAcknowledgement::rollbackBestEffort($db);
            throw $error;
        }
    }

    private function persistFencedIntent(\PDO $db,array $intent,array $responseContract):array
    {
        $existing = $this->intents->findByDsOrder($db, $intent['ds_order']);
        if ($intent['source_type'] === 'REGAL') {
            $giftSnapshot = json_decode($intent['snapshot_json'], true, 512, JSON_THROW_ON_ERROR);
            foreach (['confirmed_billing', 'declared_payer', 'confirmed_gift_scope'] as $field) {
                if (!is_array($giftSnapshot[$field] ?? null) || $giftSnapshot[$field] === []) {
                    throw SifException::conflict('REGAL bank authorization requires frozen fiscal confirmation');
                }
            }
            if (!is_string($giftSnapshot['billing_confirmed_at'] ?? null)) {
                throw SifException::conflict('REGAL bank authorization lacks fiscal confirmation time');
            }
            // Returning an existing order is also a bank authorization.
            // Revalidate the actual frozen declaration and its time; never
            // synthesize a fresh confirmation for a historic order.
            $confirmation = GiftBillingConfirmationPolicy::normalize([
                'billing' => $giftSnapshot['confirmed_billing'],
                'payer' => $giftSnapshot['declared_payer'],
                'confirmed_at' => $giftSnapshot['billing_confirmed_at'],
                'gift_scope' => $giftSnapshot['confirmed_gift_scope'],
            ], $giftSnapshot);
            GiftBillingConfirmationPolicy::assertSameFrozen($giftSnapshot, $confirmation);
            \Prisma\Sif\Database\CommercialOperationPartyDocumentCapacityGuard::assertRoleValue(
                'PAYER', $confirmation['payer']['document']
            );
        }
        if ($existing !== null) {
            // A plain first read may precede a newly archived signed Redsys
            // callback. Replay must always reread the intent under a lock.
            return $this->reuseExistingIntent($db, $intent, $responseContract);
        }

        // Do not persist a new bank authorization whose supplied deadline has
        // already passed; null/empty is retained for explicit legacy callers.
        $this->assertValidNewExpiry($intent['expires_at']);

        try {
            return $this->intents->insert($db, $intent) + $responseContract;
        } catch (\PDOException $exception) {
            // Two concurrent requests can both miss the initial SELECT.
            // Recover only MySQL's duplicate-key result (not all SQL errors).
            if (!$this->isDuplicateKeyViolation($exception)) {
                throw $exception;
            }

            // A duplicate-key recovery has the SAME bank-custody gate as
            // normal idempotent replay. Never turn a concurrent callback
            // into a fresh PAY authorization by recovering the winning row.
            return $this->reuseExistingIntent($db, $intent, $responseContract, $exception);
        }
    }

    /**
     * Replays are not safe merely because the intent remains PENDING in SIF.
     * The signed callback journal may commit before legacy notifications.
     * Always compare the locked/current row and five durable bank sources
     * before returning a payment intent to PAY.
     */
    private function reuseExistingIntent(
        \PDO $db,
        array $expected,
        array $responseContract,
        ?\PDOException $duplicateKey = null
    ): array {
        $ownsTransaction = !$db->inTransaction();
        if ($ownsTransaction) {
            $db->beginTransaction();
        }

        try {
            $saved = $this->intents->findByDsOrder($db, $expected['ds_order'], true);
            if ($saved === null) {
                // Duplicate key could be UUID_INTENT, not the Redsys order.
                if ($duplicateKey !== null) {
                    throw $duplicateKey;
                }
                throw SifException::conflict('Existing Redsys intent disappeared before replay');
            }
            if ((string) ($saved['STATUS'] ?? '') !== 'PENDING') {
                throw SifException::conflict(
                    'Redsys payment intent is not pending; reconcile before retry'
                );
            }
            $this->assertUnexpiredExistingIntent($saved);
            if (!$this->sameIntent($saved, $expected)) {
                throw SifException::conflict(
                    'Redsys payment intent DS_ORDER already exists with different data'
                );
            }

            $this->assertNoBankEvidenceForReuse($db, $saved);
            $result = [
                'uuid_intent' => $saved['UUID_INTENT'],
                'ds_order' => $saved['DS_ORDER'],
                'status' => $saved['STATUS'],
                'idempotency_reused' => true,
            ] + $responseContract;
            if ($ownsTransaction) {
                $db->commit();
            }
            return $result;
        } catch (\Throwable $error) {
            if ($ownsTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
    }

    /** No callback, money, claim or queue may exist for an offered order. */
    /** Local checkout retry checks existing SIF custody only. Not bank closure. */
    public function assertLocalRetryEvidenceEmpty(\PDO $db,array $saved,bool $lock=true):void
    {
        $this->assertNoBankEvidenceForReuse($db,$saved,$lock);
    }

    /** Checkout-only replacement authority. Existing administrative proof APIs remain unchanged. */
    public function assertIndividualCheckoutRenewal(\PDO $db,array $operation,int $idpag,int $id,string $type,bool $lock=true):void
    {
        $this->assertRetiredEnrollmentOrdersStillUnpaid($db,$idpag,$id);
        if(RedsysLocalCheckoutRetry::operationHistory($db,(string)$operation['UUID_OPERATION'],$type,$id,$idpag,$lock)!==[])return;
        $this->assertVerifiedIndividualRetirementStillUnpaid($db,$operation,$idpag,$id,$type,$lock);
    }

    private function assertNoBankEvidenceForReuse(\PDO $db, array $saved, bool $lock = true): void
    {
        $order = $saved['DS_ORDER'] ?? null;
        $uuid = $saved['UUID_INTENT'] ?? null;
        if (($lock&&!$db->inTransaction())
            || !is_string($order)
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1
            || !is_string($uuid) || $uuid === '') {
            throw SifException::conflict('Bank intent is not locked for safe replay');
        }

        $suffix=$lock?' FOR UPDATE':'';
        // Five authoritative bank sources, none optional. Never infer no
        // payment from a failed SQL query under PDO::ERRMODE_SILENT.
        foreach ([
            'redsys_signed_callback_evidence',
            'redsys_notifications',
            'payment_transaction',
        ] as $table) {
            $this->assertBankEvidenceSourceEmpty(
                $db,
                'SELECT 1 FROM ' . $table
                    . ' WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ? LIMIT 1'.$suffix,
                [$order, $order],
                'Signed Redsys evidence or payment requires reconciliation'
            );
        }

        $this->assertBankEvidenceSourceEmpty(
            $db,
            'SELECT 1 FROM payment_external_receipt_claim'
                . ' WHERE RECEIPT_KEY = ? LIMIT 1'.$suffix,
            ['DS_ORDER|' . $order],
            'Bank receipt claim prevents idempotent intent replay'
        );
        $this->assertBankEvidenceSourceEmpty(
            $db,
            'SELECT 1 FROM redsys_callback_queue WHERE UUID_INTENT = ? LIMIT 1'.$suffix,
            [$uuid],
            'Queued Redsys callback requires reconciliation before retry'
        );
    }

    /**
     * A failed bank-evidence query can never be interpreted as no receipt.
     * On real PDO an empty successful SELECT has SQLSTATE 00000/02000.
     */
    private function assertBankEvidenceSourceEmpty(
        \PDO $db,
        string $sql,
        array $params,
        string $conflictMessage
    ): void {
        try {
            $stmt = $db->prepare($sql);
            if ($stmt === false || $stmt->execute($params) !== true) {
                throw SifException::unavailable('Redsys bank evidence cannot be verified');
            }
            $evidence = $stmt->fetchColumn();
            if ($evidence === false) {
                if (!in_array($stmt->errorCode(), ['00000', '02000'], true)) {
                    throw SifException::unavailable('Redsys bank evidence cannot be verified');
                }
                return;
            }
            if ($evidence === null) {
                throw SifException::unavailable('Redsys bank evidence cannot be verified');
            }
        } catch (\PDOException $error) {
            // Never leak raw SQL / private receipt details to the HTTP caller.
            throw SifException::unavailable('Redsys bank evidence cannot be verified');
        }
        throw SifException::conflict($conflictMessage);
    }

    /** An unchanged PENDING status does not extend an expired bank intent. */
    private function assertUnexpiredExistingIntent(array $existing): void
    {
        if (!array_key_exists('EXPIRES_AT', $existing)) {
            throw SifException::conflict('Existing Redsys intent has no expiry field');
        }
        $raw = $existing['EXPIRES_AT'];
        if ($raw === null) {
            // Historical SQL NULL remains valid. Explicit empty/malformed
            // values do not inherit that compatibility.
            return;
        }
        if (!is_string($raw) || !$this->futureUtcExpiry($raw)) {
            throw SifException::conflict(
                'Redsys payment intent expired and requires reconciliation before retry'
            );
        }
    }

    private function assertValidNewExpiry(?string $raw): void
    {
        if ($raw === null || $raw === '') {
            return; // Historical callers that do not establish a TTL.
        }
        if (!$this->futureUtcExpiry($raw)) {
            throw SifException::validation(
                'Redsys payment intent expiry must be a future UTC timestamp'
            );
        }
    }

    private function futureUtcExpiry(string $raw): bool
    {
        $utc = new \DateTimeZone('UTC');
        $expiry = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $raw, $utc);
        return $expiry instanceof \DateTimeImmutable
            && $expiry->format('Y-m-d H:i:s') === $raw
            && $expiry > new \DateTimeImmutable('now', $utc);
    }

    private function isDuplicateKeyViolation(\PDOException $exception): bool
    {
        $details = $exception->errorInfo;
        return is_array($details)
            && (string) ($details[0] ?? '') === '23000'
            && (int) ($details[1] ?? 0) === 1062;
    }

    private function validatePackSnapshot(
        array $snapshot,
        ?int $idpag,
        string $sourceId,
        string $expectedAmount,
        bool $recipientScoped = false
    ): void {
        if ($idpag === null) {
            throw SifException::validation('Redsys pack payment intent requires IDPAG');
        }

        $pack = $snapshot['pack'] ?? null;
        $items = $snapshot['items'] ?? null;
        if (!is_array($pack) || !is_array($items) || count($items) < 2) {
            throw SifException::validation('Redsys pack snapshot requires pack and at least two items');
        }

        $packId = $pack['ID_PACK'] ?? $pack['id_pack'] ?? $pack['id'] ?? null;
        if (!is_numeric($packId) || (int) $packId <= 0 || (string) (int) $packId !== ltrim($sourceId, '0')) {
            throw SifException::validation('Redsys pack snapshot source does not match pack ID');
        }

        $ordinals = [];
        $sumCents = 0;
        foreach ($items as $index => $item) {
            if (!is_array($item)) {
                throw SifException::validation('Invalid Redsys pack snapshot item ' . $index);
            }

            $ordinal = $item['ordinal'] ?? null;
            if (!is_int($ordinal) && !(is_string($ordinal) && ctype_digit($ordinal))) {
                throw SifException::validation('Redsys pack snapshot item ordinal is required');
            }
            $ordinal = (int) $ordinal;
            if ($ordinal <= 0 || isset($ordinals[$ordinal])) {
                throw SifException::validation('Redsys pack snapshot item ordinal must be unique and positive');
            }
            $ordinals[$ordinal] = true;

            $inscription = $item['inscription'] ?? null;
            $course = $item['course'] ?? null;
            if (!is_array($inscription) || !is_array($course)) {
                throw SifException::validation('Redsys pack snapshot item requires inscription and course');
            }

            foreach (['ID', 'ANY', 'MES', 'NOM', 'DNI'] as $field) {
                if (!array_key_exists($field, $inscription) || $inscription[$field] === '' || $inscription[$field] === null) {
                    throw SifException::validation('Missing Redsys pack inscription field ' . $field);
                }
            }

            $itemIdpag = $inscription['IDPAG'] ?? $inscription['idpag'] ?? $idpag;
            if (!is_numeric($itemIdpag) || (int) $itemIdpag !== $idpag) {
                throw SifException::validation('Redsys pack snapshot item IDPAG mismatch');
            }

            $courseTitle = $course['NOM_CURS'] ?? $course['TITOL'] ?? $course['title'] ?? null;
            if (!is_string($courseTitle) || trim($courseTitle) === '') {
                throw SifException::validation('Redsys pack snapshot course title is required');
            }

            $lineTotal = $inscription['TOTAL'] ?? $inscription['total'] ?? $inscription['A_PAGAR'] ?? $inscription['a_pagar'] ?? null;
            // The frozen commercial line must already be representable in
            // exact cents. Reject sub-cent prices rather than round them.
            if (!is_string($lineTotal) && !is_int($lineTotal) && !is_float($lineTotal)) {
                throw SifException::validation('Invalid Redsys pack snapshot line total');
            }
            $rawTotal = trim(str_replace(',', '.', (string) $lineTotal));
            if (preg_match('/^\\d{1,10}(?:\\.\\d{1,2})?$/D', $rawTotal) !== 1) {
                throw SifException::validation('Invalid Redsys pack snapshot line total');
            }
            [$whole, $fraction] = array_pad(explode('.', $rawTotal, 2), 2, '');
            $lineCents = (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
            if ($lineCents > PHP_INT_MAX - $sumCents) {
                throw SifException::validation('Redsys pack snapshot sum exceeds supported range');
            }
            $sumCents += $lineCents;
        }

        ksort($ordinals);
        $expectedOrdinal = 1;
        foreach (array_keys($ordinals) as $ordinal) {
            if ($ordinal !== $expectedOrdinal) {
                throw SifException::validation('Redsys pack snapshot ordinals must be contiguous from 1');
            }
            $expectedOrdinal++;
        }

        $sumAmount = intdiv($sumCents, 100)
            . '.'
            . str_pad((string) ($sumCents % 100), 2, '0', STR_PAD_LEFT);
        if ($recipientScoped || (new SharedReceiptRuntimePolicy())->enabled()) {
            if ($this->amount($expectedAmount) !== $expectedAmount
                || $this->centsExact($expectedAmount) > $sumCents) {
                throw SifException::conflict('PACK fractional receipt exceeds frozen full contract');
            }
        } elseif ($sumAmount !== $expectedAmount) {
            throw SifException::conflict('Redsys pack snapshot total does not match expected amount');
        }
    }

    private function validateGiftSnapshot(
        \PDO $db,
        array $snapshot,
        string $sourceId,
        string $expectedAmount
    ): void {
        $gift = $snapshot['gift'] ?? null;
        if (!is_array($gift)) {
            throw SifException::validation('Redsys gift snapshot requires gift');
        }

        $giftId = $gift['ID'] ?? $gift['id'] ?? null;
        if (!is_numeric($giftId) || (int) $giftId <= 0 || (int) $giftId !== (int) $sourceId) {
            throw SifException::validation('Redsys gift snapshot source does not match gift ID');
        }

        $giftAmount = $gift['IMPORT'] ?? $gift['import'] ?? $gift['amount'] ?? null;
        if (array_key_exists('gift_first_charge', $snapshot)) {
            if (!GiftFirstCardInstallment::enabled() || !$db->inTransaction()
                || GiftFirstCardInstallment::amount($snapshot) !== $expectedAmount
                || !is_array($snapshot['fiscal_checkout_evidence'] ?? null)) {
                throw SifException::conflict('REGAL first installment is not authorized');
            }
            SignedDeniedGiftIntentRetirement::assertSourceLock($db,(int)$giftId);
            GiftCheckoutFiscalEvidence::assertLinked($db,$snapshot,$snapshot['fiscal_checkout_evidence']);
            $owner=InvoicePaymentLinkService::one($db,"SELECT SOURCE_TYPE,SOURCE_ID,NET_AMOUNT,STATUS,UUID_FACTURA,UUID_PAYMENT FROM commercial_operation WHERE UUID_OPERATION=? FOR UPDATE",[$snapshot['operation']['uuid']??null]);
            if(!$owner||$owner['SOURCE_TYPE']!=='REGAL'||$owner['SOURCE_ID']!==(string)$giftId
                ||$owner['NET_AMOUNT']!==$this->amount($giftAmount)||$owner['UUID_FACTURA']!==null||$owner['UUID_PAYMENT']!==null
                ||!in_array($owner['STATUS'],['READY_FOR_PAYMENT','INTENT_CREATED'],true))
                throw SifException::conflict('REGAL first installment commercial owner unavailable');
        } elseif ($this->amount($giftAmount) !== $expectedAmount) {
            throw SifException::conflict('Redsys gift snapshot amount does not match expected amount');
        }

        $giftCode = trim((string) ($gift['CODI'] ?? $gift['code'] ?? $gift['codi'] ?? ''));
        if ($giftCode === '') {
            throw SifException::validation('Redsys gift snapshot code is required');
        }

        $factRel = $gift['FACT_REL'] ?? $gift['fact_rel'] ?? null;
        if ($factRel !== null && $factRel !== '' && is_numeric($factRel) && (int) $factRel > 0) {
            throw SifException::conflict('Redsys gift snapshot is already invoiced');
        }

        $observations = (string) ($gift['OBSERVACIONS'] ?? $gift['observations'] ?? '');
        if (preg_match(
            '/(?:^|\\R)SIF\\s+\\S+\\s+PAID\\s+[0-9a-f-]{36}/i',
            $observations
        ) === 1) {
            throw SifException::conflict('Redsys gift snapshot is already paid by SIF projection');
        }

        $statement = $db->prepare(
            "SELECT COUNT(*)
             FROM commercial_operation
             WHERE OPERATION_TYPE = 'GIFT_PURCHASE'
               AND SOURCE_TYPE = 'REGAL'
               AND SOURCE_ID = ?
               AND STATUS IN ('PAID', 'INVOICED', 'COMPLETED')"
        );
        $statement->execute([(string) (int) $giftId]);
        if ((int) $statement->fetchColumn() > 0) {
            throw SifException::conflict('Redsys gift is already paid in SIF');
        }
    }

    private function sameIntent(array $existing, array $intent): bool
    {
        $existingSnapshot = json_decode((string) $existing['SNAPSHOT_JSON'], true);
        $candidateSnapshot = json_decode($intent['snapshot_json'], true);
        if (!is_array($existingSnapshot) || !is_array($candidateSnapshot)) {
            return false;
        }

        // The DB collation can match distinct Redsys identifiers by case.
        // A successful index lookup is not sufficient for idempotent replay.
        return (string) $existing['DS_ORDER'] === $intent['ds_order']
            && $this->nullableInt($existing['IDPAG']) === $intent['idpag']
            && (string) $existing['SOURCE_TYPE'] === $intent['source_type']
            && $this->nullableString($existing['SOURCE_ID']) === $intent['source_id']
            && $this->amount($existing['EXPECTED_AMOUNT']) === $intent['expected_amount']
            && (string) $existing['CURRENCY'] === $intent['currency']
            && $this->nullableString($existing['TERMINAL']) === $intent['terminal']
            && $this->canonicalJson($existingSnapshot) === $this->canonicalJson($candidateSnapshot)
            && $this->nullableString($existing['CREATED_BY']) === $intent['created_by']
            && $this->nullableString($existing['EXPIRES_AT']) === $intent['expires_at'];
    }

    private function canonicalJson(array $value): string
    {
        $json = json_encode(
            $this->canonicalize($value),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
        );

        return $json === false ? '' : $json;
    }

    private function canonicalize(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map(fn (mixed $item): mixed => $this->canonicalize($item), $value);
        }

        ksort($value);
        foreach ($value as $key => $item) {
            $value[$key] = $this->canonicalize($item);
        }

        return $value;
    }

    private function nullableInt(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }

    private function nullableString(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }

    private function sourceType(mixed $value): string
    {
        $sourceType = strtoupper(trim((string) $value));
        if (!in_array($sourceType, self::SOURCE_TYPES, true)) {
            throw SifException::validation('Unsupported Redsys payment intent source type');
        }

        return $sourceType;
    }

    private function amount(mixed $value): string
    {
        $raw = trim(str_replace(',', '.', (string) $value));
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw)) {
            throw SifException::validation('Redsys payment intent amount must be positive');
        }

        [$euros, $decimals] = array_pad(explode('.', $raw, 2), 2, '');
        $cents = (int) $euros * 100 + (int) str_pad($decimals, 2, '0');
        if ($cents <= 0) {
            throw SifException::validation('Redsys payment intent amount must be positive');
        }

        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function centsExact(string $amount): int
    {
        if (preg_match('/^(?:0|[1-9][0-9]{0,8})(?:\\.[0-9]{1,2})?$/D', $amount) !== 1) {
            throw SifException::validation('PACK receipt must use exact EUR cents');
        }
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }

    private function dsOrder(mixed $value): string
    {
        // Never silently normalize an externally supplied bank identifier:
        // the merchant signature and the persisted order must use exact bytes.
        if (!is_string($value) || $value === '') {
            throw SifException::validation('Redsys payment intent DS_ORDER must be a literal string');
        }
        $dsOrder = $value;
        // The signed Redsys ingress journal accepts only 4-12 alphanumeric
        // characters with four leading digits. Enforce the same contract
        // before persisting a new intent, not after the customer has paid.
        // Existing historical rows remain untouched by this input guard.
        if (preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $dsOrder) !== 1) {
            throw SifException::validation(
                'Redsys payment intent DS_ORDER must be 4-12 alphanumeric characters and start with four digits'
            );
        }

        return $dsOrder;
    }

    private function optionalPositiveInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        // Bank enrollment identity is exact, not a quantity to trim/cast.
        // Reject floats, booleans, leading zeroes and decimal overflow before SQL.
        if (is_int($value)) {
            if ($value > 0) {
                return $value;
            }
            throw SifException::validation('Redsys payment intent IDPAG must be positive');
        }
        if (!is_string($value) || preg_match('/^[1-9][0-9]*$/D', $value) !== 1) {
            throw SifException::validation('Redsys payment intent IDPAG must be a canonical positive integer');
        }
        $max = (string) PHP_INT_MAX;
        if (strlen($value) > strlen($max)
            || (strlen($value) === strlen($max) && strcmp($value, $max) > 0)) {
            throw SifException::validation('Redsys payment intent IDPAG exceeds integer range');
        }
        return (int) $value;
    }

    private function currency(mixed $value): string
    {
        // The signed Redsys callback boundary only accepts EUR (978).
        // Do not create an intent the fiscal consumer cannot correlate.
        $currency = strtoupper((string) $value);
        if ($currency !== 'EUR') {
            throw SifException::validation('Redsys payment intent currency must be EUR');
        }

        return $currency;
    }

    private function sourceId(mixed $value): string
    {
        $sourceId = trim((string) $value);
        if ($sourceId === '') {
            throw SifException::validation('Redsys payment intent source ID is required');
        }
        if (strlen($sourceId) > 64) {
            throw SifException::validation('Redsys payment intent source ID is too long');
        }

        return $sourceId;
    }

    private function terminal(mixed $value): string
    {
        // The merchant terminal is a 1-3 digit bank identifier; do not
        // normalize signed terminal bytes from a generic API caller.
        $terminal = (string) $value;
        if (trim($terminal) === '') {
            throw SifException::validation('Redsys payment intent terminal is required');
        }
        if (preg_match('/^[0-9]{1,3}$/D', $terminal) !== 1) {
            throw SifException::validation('Redsys payment intent terminal must be 1-3 digits');
        }

        return $terminal;
    }
}




