<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Repository\SharedRecipientPaymentRequestRepository;
use Prisma\Sif\Repository\SharedRecipientScopeRepository;

/**
 * The UC-088 command owner: one confirmed recipient, independent bank order.
 * The snapshot argument MUST be rebuilt by the authenticated source adapter;
 * this service never accepts a browser's price, family or fiscal-party map.
 */
final class SharedRecipientPaymentIntentService
{
    private RedsysPaymentIntentService $intents;
    private SharedRecipientScopeRepository $scopes;
    private SharedRecipientPartyBindingService $bindings;
    private SharedRecipientPaymentRequestRepository $requests;
    private SharedRecipientCommercialStager $stager;
    private RedsysDsOrderGenerator $orders;

    public function __construct(
        ?RedsysPaymentIntentService $intents = null,
        ?SharedRecipientScopeRepository $scopes = null,
        ?SharedRecipientPartyBindingService $bindings = null,
        ?SharedRecipientPaymentRequestRepository $requests = null,
        ?SharedRecipientCommercialStager $stager = null,
        ?RedsysDsOrderGenerator $orders = null
    ) {
        $this->intents = $intents ?? new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(), new UuidGenerator()
        );
        $this->scopes = $scopes ?? new SharedRecipientScopeRepository();
        $this->bindings = $bindings ?? new SharedRecipientPartyBindingService();
        $this->requests = $requests ?? new SharedRecipientPaymentRequestRepository();
        $this->stager = $stager ?? new SharedRecipientCommercialStager();
        $this->orders = $orders ?? new RedsysDsOrderGenerator();
    }

    /** Stage the complete source contract and expose only reconciled SIF cents. */
    public function preview(PDO $db, array $input, array $authoritativeSnapshot): array
    {
        $type = self::source($input['source_type'] ?? null);
        $idpag = self::positiveId($input['idpag'] ?? null);
        $actor = self::actor($input['created_by'] ?? 'pay-recipient-checkout');
        return $this->transaction($db, function () use ($db, $type, $idpag, $actor, $authoritativeSnapshot): array {
            SensitiveDiscountPaymentFence::beforeIntent($db,['source_type'=>$type,'idpag'=>$idpag,'snapshot'=>$authoritativeSnapshot]);
            (new PaymentLinkSourceBlockGuard())->assertSharedLinkUsable($db,$idpag,$authoritativeSnapshot);
            $snapshot = $this->stager->stage($db, $authoritativeSnapshot, $type, $idpag, $actor);
            $operation = self::operationUuid($snapshot);
            $scope = $this->scopes->lockScope($db, $operation, $idpag,null,true);
            return $this->publicScope($scope, $snapshot, $type, $idpag, $operation);
        });
    }

    /**
     * Reserve one immutable intent. An equivalent request reuses its original
     * order; after settlement it returns the committed result, never a new TPV.
     */
    public function create(PDO $db, array $input, array $authoritativeSnapshot): array
    {
        $type = self::source($input['source_type'] ?? null);
        $idpag = self::positiveId($input['idpag'] ?? null);
        $amount = self::positiveAmount($input['requested_amount'] ?? $input['expected_amount'] ?? null);
        $selected = self::selectedIds($input['selected_inscription_ids'] ?? null);
        $key = self::requestKey($input['request_key'] ?? null);
        $terminal = $input['terminal'] ?? null;
        if (!is_string($terminal) || preg_match('/^[0-9]{1,3}$/D', $terminal) !== 1) {
            throw SifException::validation('Invalid recipient payment terminal');
        }
        $actor = self::actor($input['created_by'] ?? 'pay-recipient-checkout');
        $requestedExpiry = $input['expires_at'] ?? null;
        $expiresAt = self::expiry($requestedExpiry);
        $raw = $input['billing_confirmation'] ?? null;
        $confirmed = CourseBillingConfirmationPolicy::normalize($raw);
        FiscalRecipientIdentificationBoundary::assertReadyToIssue($confirmed['billing']);
        $identifier = FiscalRecipientIdentificationBoundary::toAeatIdentifier($confirmed['billing']);
        if (!isset($identifier['NIF'])) {
            throw SifException::conflict('Recipient-scoped checkout requires a classified domestic NIF');
        }
        $recipient = 'NIF:' . $identifier['NIF'];
        $confirmationScope = is_array($raw) ? ($raw['recipient_payment_scope'] ?? null) : null;
        $scopeHash = is_array($confirmationScope) ? ($confirmationScope['snapshot_sha256'] ?? null) : null;
        if (!is_string($scopeHash) || preg_match('/^[a-f0-9]{64}$/D', $scopeHash) !== 1
            || (array_key_exists('scope_sha256', $input) && $input['scope_sha256'] !== $scopeHash)) {
            throw SifException::validation('Recipient payment requires a canonical SIF preview commitment');
        }
        $expectedScope = [
            'source_type' => $type, 'idpag' => $idpag, 'recipient_key' => $recipient,
            'receipt_amount' => $amount, 'inscription_ids' => $selected,
            'snapshot_sha256' => $scopeHash,
        ];
        if (!is_array($confirmationScope)
            || self::hash($confirmationScope) !== self::hash($expectedScope)) {
            throw SifException::conflict('Recipient confirmation does not cover this exact payment selection');
        }
        // A consent timestamp may be refreshed during an equivalent retry;
        // the first committed timestamp remains the immutable bank snapshot.
        $requestHash = self::hash([
            'source_type' => $type, 'idpag' => $idpag, 'amount' => $amount,
            'terminal' => $terminal, 'billing' => $confirmed['billing'],
            'payer' => $confirmed['payer'], 'scope' => $expectedScope,
            'requested_expires_at' => $requestedExpiry,
        ]);
        return $this->transaction($db, function () use (
            $db, $input, $authoritativeSnapshot, $type, $idpag, $amount, $selected,
            $key, $terminal, $actor, $confirmed, $recipient, $expectedScope, $scopeHash, $requestHash,
            $requestedExpiry, $expiresAt
        ): array {
            // The complete commercial operation is the shared lock owner.
            // Request replay is checked before comparing the preview with the
            // ledger: this request's own persistent binding changes that ledger.
            SensitiveDiscountPaymentFence::beforeIntent($db,['source_type'=>$type,'idpag'=>$idpag,'snapshot'=>$authoritativeSnapshot]);
            (new PaymentLinkSourceBlockGuard())->assertSharedLinkUsable($db,$idpag,$authoritativeSnapshot);
            $snapshot = $this->stager->stage($db, $authoritativeSnapshot, $type, $idpag, $actor);
            $operation = self::operationUuid($snapshot);
            $existing = $this->requests->findByRequestKey($db, $key);
            if ($existing !== null) {
                return $this->reuse($db, $existing, $requestHash, $operation, $type, $idpag);
            }
            // A distinct recipient request_key is a new confirmed attempt. Same key replays above.
            RedsysLocalCheckoutRetry::scope($db,$type,$idpag,null,$operation,true);
            $scope = $this->scopes->lockScope($db, $operation, $idpag);
            if (!hash_equals(self::scopeHash($scope), $scopeHash)) {
                throw SifException::conflict('Recipient payment preview changed; review the current SIF balance');
            }
            $scope = $this->bindings->bindLocked(
                $db, $operation, $idpag, $selected, $confirmed['billing'], $requestHash
            );
            $plan = $this->scopes->selectLockedPayment($scope, $recipient, $selected, $amount);
            $snapshot['recipient_scoped_protocol'] = 'UC088_V1';
            $snapshot['confirmed_billing'] = $confirmed['billing'];
            $snapshot['declared_payer'] = $confirmed['payer'];
            $snapshot['billing_confirmed_at'] = $confirmed['confirmed_at'];
            $snapshot['recipient_payment_scope'] = $expectedScope;
            $snapshot['payment'] = ['idpag' => $idpag, 'amount' => $amount];
            $snapshot['scoped_receipt'] = [
                'version' => 1, 'request_key' => $key, 'recipient_key' => $recipient,
                'selected_inscription_ids' => $selected,
                'allocations' => $plan['allocations'], 'scope_sha256' => self::scopeHash($scope),
                'expires_at' => $expiresAt, 'requested_expires_at' => $requestedExpiry,
            ];
            $order = $this->orders->generate();
            $selectedSet = array_fill_keys($selected, true);
            $scope['selected_lines'] = [];
            foreach ($scope['lines'] as $line) {
                if (!isset($selectedSet[$line['id_insc']])) continue;
                $line['ordinal'] = count($scope['selected_lines']) + 1;
                $scope['selected_lines'][] = $line;
            }
            // Repeat the exact settlement builder/mapper before opening the
            // TPV. A tax, discount provenance or linkage error must not first
            // be discovered after the buyer has already paid the bank.
            (new RecipientScopedReceiptRoutePlanner())->preflight([
                'source_type' => $type, 'idpag' => $idpag, 'uuid_operation' => $operation,
                'ds_order' => $order, 'recipient_key' => $recipient, 'receipt_amount' => $amount,
                'selected_inscription_ids' => $selected, 'allocations' => $plan['allocations'],
                'billing' => $confirmed['billing'], 'snapshot' => $snapshot,
            ], $scope);
            $command = [
                'ds_order' => $order, 'idpag' => $idpag,
                'source_type' => $type, 'source_id' => self::sourceId($snapshot, $type, $idpag),
                'expected_amount' => $amount, 'currency' => 'EUR', 'terminal' => $terminal,
                'snapshot' => $snapshot, 'created_by' => $actor,
                'expires_at' => $expiresAt,
            ];
            $intent = $this->intents->createRecipientScoped($db, $command);
            $this->requests->insert($db, [
                'request_key' => $key, 'request_sha256' => $requestHash,
                'uuid_operation' => $operation, 'uuid_intent' => $intent['uuid_intent'],
                'ds_order' => $intent['ds_order'], 'idpag' => $idpag, 'source_type' => $type,
                'recipient_key' => $recipient, 'amount' => $amount,
                'snapshot_sha256' => self::hash($snapshot),
            ]);
            (new RecipientScopedReceiptEvidence())->frozen($db, (string) $intent['ds_order'], true);
            return $intent + [
                'uuid_operation' => $operation, 'request_key' => $key,
                'recipient_key' => $recipient, 'selected_inscription_ids' => $selected,
            ];
        });
    }

    private function reuse(PDO $db, array $request, string $hash, string $operation, string $type, int $idpag): array
    {
        if (!hash_equals((string) ($request['REQUEST_SHA256'] ?? ''), $hash)
            || ($request['UUID_OPERATION'] ?? null) !== $operation
            || ($request['SOURCE_TYPE'] ?? null) !== $type
            || (string) ($request['IDPAG'] ?? '') !== (string) $idpag) {
            throw SifException::conflict('Recipient request key is already bound to different payment data');
        }
        $stored = (new RedsysPaymentIntentRepository())->findByUuid(
            $db, (string) ($request['UUID_INTENT'] ?? ''), true
        );
        if ($stored === null) throw SifException::conflict('Recipient request has no frozen bank intent');
        try { $snapshot = json_decode((string) $stored['SNAPSHOT_JSON'], true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw SifException::conflict('Recipient request bank snapshot is malformed'); }
        if (!is_array($snapshot) || !hash_equals((string) $request['SNAPSHOT_SHA256'], self::hash($snapshot))
            || ($snapshot['recipient_scoped_protocol'] ?? null) !== 'UC088_V1'
            || ($snapshot['operation']['uuid'] ?? null) !== $operation
            || ($snapshot['scoped_receipt']['request_key'] ?? null) !== $request['REQUEST_KEY']
            || ($snapshot['scoped_receipt']['recipient_key'] ?? null) !== ($request['RECIPIENT_KEY'] ?? null)
            || ($stored['DS_ORDER'] ?? null) !== ($request['DS_ORDER'] ?? null)
            || (string) ($stored['IDPAG'] ?? '') !== (string) $idpag
            || ($stored['SOURCE_TYPE'] ?? null) !== $type
            || ($stored['EXPECTED_AMOUNT'] ?? null) !== ($request['AMOUNT'] ?? null)) {
            throw SifException::conflict('Recipient request differs from its immutable bank intent');
        }
        $extra = [
            'uuid_operation' => $operation, 'request_key' => $request['REQUEST_KEY'],
            'recipient_key' => $request['RECIPIENT_KEY'],
            'selected_inscription_ids' => $snapshot['scoped_receipt']['selected_inscription_ids'],
        ];
        if (($request['STATUS'] ?? null) === 'SETTLED') {
            // A completed command never grants permission to launch Redsys.
            // Query/status revalidates the committed fiscal result separately.
            if (!is_string($request['UUID_PAYMENT'] ?? null) || $request['UUID_PAYMENT'] === '') {
                throw SifException::conflict('Settled recipient request lacks its committed payment');
            }
            (new RecipientScopedReceiptEvidence())->receipt($db, (string) $stored['DS_ORDER'], true);
            return $extra + [
                'uuid_intent' => $stored['UUID_INTENT'], 'ds_order' => $stored['DS_ORDER'],
                'idpag' => $idpag, 'source_type' => $type, 'source_id' => $stored['SOURCE_ID'],
                'expected_amount' => $stored['EXPECTED_AMOUNT'], 'currency' => $stored['CURRENCY'],
                'terminal' => $stored['TERMINAL'], 'status' => 'SETTLED',
                'uuid_payment' => $request['UUID_PAYMENT'], 'idempotency_reused' => true,
            ];
        }
        if (($request['STATUS'] ?? null) !== 'PENDING') {
            throw SifException::conflict('Recipient request requires payment reconciliation');
        }
        (new RecipientScopedReceiptEvidence())->frozen($db, (string) $stored['DS_ORDER'], true);
        // Reuse the central five-source bank-custody gate, including queued
        // callbacks and late signed evidence. Do not duplicate its SQL policy.
        try {
            return $this->intents->createRecipientScoped($db, [
                'ds_order' => $stored['DS_ORDER'], 'idpag' => $idpag, 'source_type' => $type,
                'source_id' => $stored['SOURCE_ID'], 'expected_amount' => $stored['EXPECTED_AMOUNT'],
                'currency' => $stored['CURRENCY'], 'terminal' => $stored['TERMINAL'],
                'snapshot' => $snapshot, 'created_by' => $stored['CREATED_BY'],
                'expires_at' => $stored['EXPIRES_AT'],
            ]) + $extra;
        } catch (SifException $error) {
            if ($error->getCode() !== 409) throw $error;
            // The authenticated request and every immutable identity have
            // matched already. Bank custody/expiry may now prevent another
            // launch, but must not strand the buyer after a lost response.
            // A REVIEW tuple grants status recovery only, never a new TPV.
            return $extra + [
                'uuid_intent' => $stored['UUID_INTENT'], 'ds_order' => $stored['DS_ORDER'],
                'idpag' => $idpag, 'source_type' => $type, 'source_id' => $stored['SOURCE_ID'],
                'expected_amount' => $stored['EXPECTED_AMOUNT'], 'currency' => $stored['CURRENCY'],
                'terminal' => $stored['TERMINAL'], 'status' => 'REVIEW',
                'recovery_required' => true, 'idempotency_reused' => true,
            ];
        }
    }

    private function publicScope(array $scope, array $snapshot, string $type, int $idpag, string $operation): array
    {
        $titles = []; $participants = [];
        foreach ($snapshot['items'] ?? [] as $item) {
            $id = (int) ($item['inscription']['ID'] ?? 0);
            $title = $item['course']['NOM_CURS'] ?? $item['course']['TITOL'] ?? $item['course']['title'] ?? '';
            if (is_string($title)) $titles[$id] = $title;
            $person = $item['inscription'] ?? [];
            if (is_string($person['NOM'] ?? null) && is_string($person['COGNOMS'] ?? '')) {
                $participants[$id] = trim($person['NOM'] . ' ' . ($person['COGNOMS'] ?? ''));
            }
        }
        $billingProposals = self::billingProposals($snapshot, $type);
        // The legacy pack snapshot is read by SIF from info_pack.TITOL.
        // This label is display-only and is never accepted from the browser.
        $purchaseTitle = $type === 'PACK' && is_string($snapshot['pack']['TITOL'] ?? null)
            ? trim($snapshot['pack']['TITOL']) : '';
        $lines = []; $total = $paid = $pending = 0;
        foreach ($scope['lines'] as $line) {
            $net = self::cents($line['net_amount'] ?? $line['commercial_net_amount'] ?? null);
            $remaining = self::cents($line['pending_amount'] ?? null);
            $prior = self::cents($line['paid_before'] ?? $line['paid_amount'] ?? self::money($net - $remaining));
            $total += $net; $paid += $prior; $pending += $remaining;
            $title = $line['title'] ?? $line['description'] ?? $titles[$line['id_insc']] ?? '';
            $participant = $participants[$line['id_insc']] ?? '';
            // A group may contain identical courses/prices. The authenticated
            // family holder must be able to distinguish its academic members;
            // this label never includes their fiscal identifier or email.
            if ($participant !== '' && !str_contains($title, $participant)) $title .= ' — ' . $participant;
            $lines[] = [
                'id_insc' => $line['id_insc'], 'uuid_line' => $line['uuid_line'],
                'title' => $title,
                'gross_amount' => $line['gross_amount'], 'discount_amount' => $line['discount_amount'],
                'net_amount' => self::money($net), 'pending_amount' => self::money($remaining),
                'recipient_key' => $line['recipient_key'] ?? null,
            ];
        }
        return [
            'uuid_operation' => $operation, 'source_type' => $type, 'idpag' => $idpag,
            'scope_sha256' => self::scopeHash($scope), 'snapshot_sha256' => self::scopeHash($scope),
            'total_amount' => self::money($total), 'paid_before' => self::money($paid),
            'pending_before' => self::money($pending), 'lines' => $lines,
            'purchase_title' => $purchaseTitle,
            'billing_proposals' => $billingProposals,
        ];
    }

    /**
     * Proposals for the mandatory fiscal-choice screen only. These are legacy
     * enrollment details, NOT a verified invoice recipient or a payment intent.
     * A GROUP leader must never receive the participants' DNI/address here:
     * only the authorised group's responsible contact is proposed.
     */
    private static function billingProposals(array $snapshot, string $type): array
    {
        $persons = [];
        if ($type === 'GRUP') {
            $responsible = $snapshot['responsible'] ?? null;
            if (is_array($responsible)) {
                $persons[] = ['choice' => 'responsible', 'label' => 'Dades del responsable del grup',
                    'person' => $responsible];
            }
        } else {
            foreach ($snapshot['items'] ?? [] as $item) {
                if (!is_array($item) || !is_array($item['inscription'] ?? null)) continue;
                $person = $item['inscription'];
                $id = (int) ($person['ID'] ?? 0);
                if ($id <= 0) continue;
                $fullName = trim((string) ($person['NOM'] ?? '') . ' ' . (string) ($person['COGNOMS'] ?? ''));
                $persons[] = ['choice' => 'inscription:' . $id,
                    'label' => $fullName !== '' ? 'Inscripció de ' . $fullName : 'Inscripció ' . $id,
                    'person' => $person];
            }
        }

        $out = []; $seen = [];
        foreach ($persons as $item) {
            $p = $item['person'];
            $billing = [
                'name' => trim((string) ($p['NOM'] ?? '') . ' ' . (string) ($p['COGNOMS'] ?? '')),
                'nif' => strtoupper(trim((string) ($p['DNI'] ?? ''))),
                'address' => trim((string) ($p['ADRECA'] ?? '')),
                'cp' => trim((string) ($p['Codi_Postal'] ?? '')),
                'city' => trim((string) ($p['Poblacio'] ?? '')),
                // The legacy inscription snapshot does not contain a verified
                // province; the buyer must enter/confirm it before continuing.
                'province' => '',
                'country' => 'ES',
                'email' => trim((string) ($p['CORREU'] ?? '')),
                'id_type' => 'NIF',
                'id_country' => '',
            ];
            $fingerprint = implode("\x1f", $billing);
            if (isset($seen[$fingerprint])) continue;
            $seen[$fingerprint] = true;
            $out[] = ['choice' => $item['choice'], 'label' => $item['label'], 'billing' => $billing];
        }
        return $out;
    }

    private function transaction(PDO $db, callable $action): array
    {
        $runtime = new RecipientScopedPaymentRuntimePolicy();
        $runtime->assertEnabled();
        $runtime->assertDatabase($db);
        $owns = !$db->inTransaction();
        $savepoint = 'uc088_recipient_' . bin2hex(random_bytes(8));
        if ($owns) $db->beginTransaction();
        else $db->exec('SAVEPOINT ' . $savepoint);
        try {
            $result = $action();
            if ($owns) $db->commit();
            else $db->exec('RELEASE SAVEPOINT ' . $savepoint);
            return $result;
        } catch (\Throwable $error) {
            if ($owns && $db->inTransaction()) $db->rollBack();
            elseif (!$owns && $db->inTransaction()) {
                $db->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
                $db->exec('RELEASE SAVEPOINT ' . $savepoint);
            }
            if ($error instanceof \PDOException && (string) $error->getCode() === '23000'
                && (int) ($error->errorInfo[1] ?? 0) === 1062) {
                throw SifException::conflict('Recipient request or bank identity is already reserved');
            }
            throw $error;
        }
    }

    private static function source(mixed $value): string
    {
        if (!is_string($value) || !in_array($value, ['PACK', 'GRUP'], true)) {
            throw SifException::validation('Recipient checkout source must be PACK or GRUP');
        }
        return $value;
    }

    private static function positiveId(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value))
            || preg_match('/^[1-9][0-9]{0,9}$/D', (string) $value) !== 1
            || (int) $value <= 0 || (string) (int) $value !== (string) $value) {
            throw SifException::validation('Recipient checkout requires a canonical IDPAG');
        }
        return (int) $value;
    }

    private static function selectedIds(mixed $ids): array
    {
        if (!is_array($ids) || !array_is_list($ids) || $ids === [] || count($ids) > 500) {
            throw SifException::validation('Recipient checkout requires selected inscriptions');
        }
        $seen = [];
        foreach ($ids as $id) {
            if (!is_int($id) || $id <= 0 || isset($seen[$id])) {
                throw SifException::validation('Recipient checkout has an invalid or repeated inscription');
            }
            $seen[$id] = true;
        }
        $canonical = array_keys($seen); sort($canonical, SORT_NUMERIC);
        if ($canonical !== $ids) throw SifException::validation('Recipient selection must be canonically ordered');
        return $canonical;
    }

    private static function requestKey(mixed $key): string
    {
        if (!is_string($key) || preg_match('/^[A-Za-z0-9:_|.\-]{16,120}$/D', $key) !== 1) {
            throw SifException::validation('Recipient checkout requires a stable request key');
        }
        return $key;
    }

    private static function positiveAmount(mixed $amount): string
    {
        if (self::cents($amount) <= 0) throw SifException::validation('Recipient payment amount must be positive');
        return $amount;
    }

    private static function cents(mixed $amount): int
    {
        if (!is_string($amount) || preg_match('/^(?:0|[1-9][0-9]{0,6})\.[0-9]{2}$/D', $amount) !== 1) {
            throw SifException::validation('Recipient payment money requires exact EUR cents');
        }
        [$whole, $fraction] = explode('.', $amount, 2);
        return (int) $whole * 100 + (int) $fraction;
    }

    private static function money(int $amount): string
    {
        if ($amount < 0) throw SifException::conflict('Recipient commercial balance cannot be negative');
        return intdiv($amount, 100) . '.' . str_pad((string) ($amount % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function actor(mixed $actor): string
    {
        if (!is_string($actor) || trim($actor) !== $actor || $actor === '' || strlen($actor) > 100) {
            throw SifException::validation('Recipient checkout actor is required');
        }
        return $actor;
    }

    private static function expiry(mixed $value): string
    {
        if ($value === null) return gmdate('Y-m-d H:i:s', time() + 900);
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $value) !== 1) {
            throw SifException::validation('Recipient checkout expiry is malformed');
        }
        return $value;
    }

    private static function operationUuid(array $snapshot): string
    {
        $uuid = $snapshot['operation']['uuid'] ?? null;
        if (!is_string($uuid) || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuid) !== 1) {
            throw SifException::conflict('Recipient checkout lacks its staged SIF operation');
        }
        return $uuid;
    }

    private static function sourceId(array $snapshot, string $type, int $idpag): string
    {
        return $type === 'PACK' ? (string) self::positiveId($snapshot['pack']['ID_PACK'] ?? null) : (string) $idpag;
    }

    private static function scopeHash(array $scope): string
    {
        $hash = $scope['scope_sha256'] ?? $scope['snapshot_sha256'] ?? null;
        if (!is_string($hash) || preg_match('/^[a-f0-9]{64}$/D', $hash) !== 1) {
            throw SifException::conflict('Recipient checkout ledger commitment is unavailable');
        }
        return $hash;
    }

    private static function hash(array $value): string
    {
        return (new PayloadIdempotencyValidator())->calculateHash($value);
    }
}
