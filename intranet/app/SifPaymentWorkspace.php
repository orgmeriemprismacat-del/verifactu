<?php

require_once __DIR__ . '/Uc002PaymentInputFields.php';

final class SifPaymentWorkspace
{
    public static function projectInvoiceView(array $view): array
    {
        $invoice = $view['invoice'] ?? null;
        if (!is_array($invoice)) {
            throw new InvalidArgumentException('Resposta SIF sense factura');
        }

        // A missing/partial query result must never be interpreted as an
        // invoice with no previous money. Keep a readable chronology but mark
        // it untrusted for every financial mutation.
        // These four fields are JSON arrays of rows. An associative map,
        // sparse numeric keys or an object-shaped JSON value is not a complete
        // SIF snapshot even when foreach() can read its values.
        $readIntegrity = is_array($view['payments'] ?? null)
            && array_is_list($view['payments'])
            && is_array($view['lines'] ?? null)
            && array_is_list($view['lines'])
            && is_array($view['relations'] ?? null)
            && array_is_list($view['relations'])
            && (!array_key_exists('resolved_relations', $view)
                || (is_array($view['resolved_relations'])
                    && array_is_list($view['resolved_relations'])))
            && is_array($invoice['totals'] ?? null)
            && array_key_exists('total', $invoice['totals']);
        $payments = is_array($view['payments'] ?? null) ? $view['payments'] : [];
        $relations = is_array($view['relations'] ?? null) ? $view['relations'] : [];
        $resolvedRelations = is_array($view['resolved_relations'] ?? null)
            ? $view['resolved_relations']
            : $relations;

        $total = self::money($invoice['totals']['total'] ?? '0.00');
        $paidCents = 0;

        foreach ($payments as $payment) {
            if (!is_array($payment)) {
                $readIntegrity = false;
                continue;
            }
            // Preserve non-confirmed chronology, but never allow a malformed
            // ledger row to turn into a fictitious zero-payment invoice.
            $status = $payment['ESTAT'] ?? null;
            if (!is_string($status) || trim($status) === '') {
                $readIntegrity = false;
                continue;
            }
            $status = strtoupper(trim($status));
            // VARCHAR(30) in the current SIF schema is not an ENUM.
            // An unknown payment state must never look like a harmless
            // non-confirmed movement that permits another CHARGE.
            if (!in_array($status, ['CONFIRMED', 'PENDING'], true)) {
                $readIntegrity = false;
                continue;
            }
            $type = strtoupper(trim((string) ($payment['TIPUS_MOVIMENT'] ?? '')));
            if (!in_array($type, ['CHARGE', 'COMPENSATION', 'REFUND'], true)
                || !array_key_exists('IMPORT_ASSIGNAT', $payment)
            ) {
                $readIntegrity = false;
                continue;
            }
            // Even a pending entry needs a recognizable amount/type to count
            // as a complete read. It never contributes to the paid balance.
            try {
                $amount = self::cents(self::money($payment['IMPORT_ASSIGNAT']));
            } catch (InvalidArgumentException) {
                $readIntegrity = false;
                continue;
            }
            if ($amount <= 0) {
                $readIntegrity = false;
                continue;
            }
            if ($status !== 'CONFIRMED') {
                continue;
            }
            if (in_array($type, ['CHARGE', 'COMPENSATION'], true)) {
                $paidCents += $amount;
            } elseif ($type === 'REFUND') {
                $paidCents -= $amount;
            }
        }

        $totalCents = self::cents($total);
        if ($totalCents < 0 || $paidCents < 0) {
            // Negative rectifications and negative net cash are not ordinary
            // positive-payable invoices. Overpaid invoices remain readable,
            // but the subsequent pending-balance preflight blocks new CHARGEs.
            $readIntegrity = false;
        }
        $outstandingCents = max(0, $totalCents - $paidCents);

        $enrollmentIds = self::enrollmentIds(
            $resolvedRelations,
            is_array($view['lines'] ?? null) ? $view['lines'] : []
        );

        return [
            'invoice' => $invoice,
            'lines' => is_array($view['lines'] ?? null) ? $view['lines'] : [],
            'relations' => $relations,
            'resolved_relations' => $resolvedRelations,
            'enrollment_ids' => $enrollmentIds,
            // PaymentRepository::assertInstallmentAllocationsAllowed checks
            // a direct fact_rels ORIGIN, not merely a linked invoice line.
            'installment_enrollment_ids' => self::installmentEnrollmentIds(
                $relations,
                trim((string) ($invoice['uuid_factura'] ?? ''))
            ),
            'rectifications' => is_array($view['rectifications'] ?? null)
                ? $view['rectifications']
                : [],
            'payments' => $payments,
            'read_integrity' => $readIntegrity,
            'documents' => is_array($view['documents'] ?? null) ? $view['documents'] : [],
            'document_jobs' => is_array($view['document_jobs'] ?? null)
                ? $view['document_jobs']
                : [],
            'fiscal_record' => $view['fiscal_record'] ?? null,
            'financial' => [
                'total' => $total,
                'paid' => self::amount($paidCents),
                'outstanding' => self::amount($outstandingCents),
                'status' => (string) ($invoice['estat_cobrament'] ?? ''),
            ],
            'invoice_before_payment' =>
                (int) ($invoice['emesa_abans_cobrament'] ?? 0) === 1,
            // Direct claims must never disappear behind an incomplete resolved graph.
            'flow_variant' => self::flowVariant(array_merge($relations, $resolvedRelations)),
        ];
    }

    public static function decide(array $context, array $input): array
    {
        foreach (['is_claim', 'is_installment'] as $flag) {
            if (array_key_exists($flag, $input) && !is_bool($input[$flag])) {
                throw new InvalidArgumentException('La marca ' . $flag . ' ha de ser booleana');
            }
        }

        $invoice = is_array($context['invoice'] ?? null) ? $context['invoice'] : [];
        if (($invoice['is_rectified_original'] ?? false) === true
            || ($invoice['is_rectificative'] ?? false) === true
        ) {
            return [
                'action' => 'ROUTE_FISCAL_FAMILY',
                'route' => 'UC-05',
                'mutation_allowed' => false,
                'reason' => 'La factura forma part d’una família fiscal rectificada; el cobrament s’ha de resoldre sobre la situació econòmica consolidada.',
            ];
        }

        // The input is not authority to reinterpret an unknown operation as PAY.
        // Only the ordinary charge and the explicitly governed UC-105 routes
        // are recognized here; refunds/claims use their dedicated endpoints.
        $rawOperation = array_key_exists('operation', $input) ? $input['operation'] : 'PAY';
        if (!is_string($rawOperation)) {
            throw new InvalidArgumentException('Operació de cobrament no vàlida', 422);
        }
        $operation = strtoupper(trim($rawOperation));
        if (!in_array($operation, ['PAY', 'REALLOCATE', 'SPLIT', 'UNALLOCATE'], true)) {
            throw new InvalidArgumentException('Operació de cobrament no admesa a UC-002', 422);
        }
        if (in_array($operation, ['REALLOCATE', 'SPLIT', 'UNALLOCATE'], true)) {
            return [
                'action' => 'ROUTE_UC105',
                'route' => 'UC-105',
                'mutation_allowed' => false,
                'reason' => 'La reassignació o repartiment conserva el mateix UUID_PAYMENT i requereix el ledger específic.',
            ];
        }

        $sourceChannel = strtoupper(trim((string) ($input['source_channel'] ?? 'INTRANET')));
        $method = strtoupper(trim((string) ($input['method'] ?? 'TRANSFERENCIA')));
        if (in_array($sourceChannel, ['TPV', 'REDSYS', 'REDSYS_CALLBACK'], true)
            || $method === 'REDSYS'
        ) {
            return [
                'action' => 'RECONCILIATION_REQUIRED',
                'route' => 'UC-25',
                'mutation_allowed' => false,
                'reason' => 'Els moviments TPV/REDSYS s’han de conciliar abans de crear o assignar cap moviment.',
            ];
        }

        $amount = self::positiveMoney($input['amount'] ?? null);
        if (self::hasConflictingVisibleReceipt($context, $input, $amount)) {
            return [
                'action' => 'REVIEW_RECEIPT_CONFLICT',
                'route' => 'UC-002/UC-025',
                'mutation_allowed' => false,
                'reason' => 'La referència externa ja consta amb dades econòmiques o estat incompatibles; cal conciliació abans de continuar.',
            ];
        }
        if (($context['read_integrity'] ?? false) !== true) {
            return [
                'action' => 'REVIEW_SIF_SNAPSHOT',
                'route' => 'UC-002/UC-025',
                'mutation_allowed' => false,
                'reason' => 'La lectura SIF és incompleta o econòmicament incoherent; cal rellegir i conciliar abans de cobrar.',
            ];
        }
        // Fiscal source takes precedence over generic invoice collection:
        // the ordinary UC-002 writer must never assign PACK/GRUP/REGAL/USOC
        // or responsible-company money without its dedicated payer contract.
        $variant = strtoupper(trim((string) ($context['flow_variant'] ?? '')));
        if (($input['is_claim'] ?? false) === true || $variant === 'RECLAMACIO') {
            return [
                'action' => 'ROUTE_CLAIM_PAYMENT',
                'route' => 'UC-24',
                'mutation_allowed' => false,
                'reason' => 'El cobrament de reclamació requereix el circuit autoritzat UC-024.',
                'amount' => $amount,
            ];
        }
        if (in_array($variant, [
            'PACK', 'GRUP', 'REGAL', 'USOC', 'EMPRESA_RESPONSABLE',
        ], true)) {
            return [
                'action' => 'ROUTE_SPECIAL_PAYMENT',
                'route' => self::routeForVariant($variant, false, false),
                'mutation_allowed' => false,
                'reason' => 'La família fiscal té un pagador i una atribució propis; el cobrament genèric UC-002 està bloquejat.',
                'amount' => $amount,
            ];
        }
        if ($variant !== 'CURS') {
            return [
                'action' => 'REVIEW_FISCAL_SOURCE',
                'route' => 'UC-002/UC-022',
                'mutation_allowed' => false,
                'reason' => 'Origen de factura desconegut: cal acreditar el circuit abans de registrar diners.',
                'amount' => $amount,
            ];
        }

        $outstanding = self::money(
            $context['financial']['outstanding'] ?? '0.00'
        );
        $overOutstanding = self::cents($amount) > self::cents($outstanding);
        // The same receipt may be retried after the first SIF COMMIT and a
        // lost HTTP response. Only a unique CONFIRMED receipt already visible
        // on this invoice can pass the local overpayment preflight; the SIF
        // still compares idempotency/external receipt and refuses new excess.
        $replayCandidate = $overOutstanding
            && self::isVerifiedReceiptReplayCandidate($context, $input, $amount);
        if ($overOutstanding && !$replayCandidate) {
            return [
                'action' => 'ROUTE_UC104',
                'route' => 'UC-104',
                'mutation_allowed' => false,
                'reason' => 'L’import supera el pendent de la factura; no es pot imputar l’excés a la factura.',
                'amount' => $amount,
                'outstanding' => $outstanding,
                'excess' => self::amount(self::cents($amount) - self::cents($outstanding)),
            ];
        }

        if ($method === 'COMPENSACIO') {
            return [
                'action' => 'APPLY_CREDIT',
                'route' => 'UC-06',
                'mutation_allowed' => true,
                'amount' => $amount,
            ];
        }

        // Only a single SIF-resolved enrollment line with exact net coverage
        // can be attributed without an operator-supplied distribution plan.
        // The SIF rechecks the plan and the remaining capacity under locks.
        $plan = [];
        $deriveOrder = false;
        if (($input['is_installment'] ?? false) !== true) {
            $attribution = self::ordinaryEnrollmentAttribution($context, $amount, $replayCandidate);
            if (($attribution['requires_review'] ?? false) === true) {
                return [
                    'action' => 'REVIEW_ENROLLMENT_ATTRIBUTION',
                    'route' => 'UC-002/UC-023',
                    'mutation_allowed' => false,
                    'reason' => $attribution['reason'],
                    'amount' => $amount,
                ];
            }
            $plan = $attribution['plan'];
            $deriveOrder = ($attribution['derive_enrollment_order'] ?? false) === true;
        }

        return [
            'action' => 'REGISTER_PAYMENT',
            'route' => self::routeForVariant(
                (string) ($context['flow_variant'] ?? 'CURS'),
                ($input['is_installment'] ?? false) === true,
                ($input['is_claim'] ?? false) === true
            ),
            'mutation_allowed' => true,
            'amount' => $amount,
            'enrollment_allocations' => $plan,
            'derive_enrollment_order' => $deriveOrder,
            'replay_candidate' => $replayCandidate,
        ];
    }

    public static function buildPaymentPayload(
        array $context,
        array $input,
        string $actorId
    ): array {
        $invoice = $context['invoice'] ?? null;
        if (!is_array($invoice)) {
            throw new InvalidArgumentException('Cal una factura SIF existent');
        }

        $uuidFactura = trim((string) ($invoice['uuid_factura'] ?? ''));
        if ($uuidFactura === '') {
            throw new InvalidArgumentException('Falta UUID de factura SIF');
        }

        $decision = self::decide($context, $input);
        if (($decision['action'] ?? '') !== 'REGISTER_PAYMENT') {
            throw new LogicException('El flux no correspon a registerPayment()');
        }

        $commandId = strtolower(trim((string) ($input['command_id'] ?? '')));
        if (preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
            $commandId
        ) !== 1) {
            throw new InvalidArgumentException('command_id ha de ser UUIDv4');
        }

        $method = strtoupper(trim((string) ($input['method'] ?? 'TRANSFERENCIA')));
        if (!in_array($method, ['TRANSFERENCIA', 'MANUAL'], true)) {
            throw new InvalidArgumentException('Mètode de cobrament manual no admès');
        }

        self::assertManualReceiptMetadata($method, $input);

        $movementDate = self::movementDate((string) ($input['movement_date'] ?? ''));
        $isInstallment = ($input['is_installment'] ?? false) === true;
        $isClaim = ($input['is_claim'] ?? false) === true;
        $variant = (string) ($context['flow_variant'] ?? 'CURS');

        $allocationType = self::allocationType(
            $variant,
            $isInstallment,
            $isClaim
        );

        $inscriptionId = 0;
        if ($isInstallment) {
            $chosen = $input['inscription_id'] ?? null;
            $inscriptionId = self::positiveId($chosen) ?? 0;
            $enrollmentIds = (array) ($context['installment_enrollment_ids'] ?? []);
            $resolvedEnrollmentIds = (array) ($context['enrollment_ids'] ?? []);
            if ($chosen !== null && $inscriptionId === 0) {
                throw new InvalidArgumentException('Inscripció del pagament fraccionat no vàlida');
            }
            if ($inscriptionId === 0 && count($enrollmentIds) === 1) {
                $inscriptionId = self::positiveId($enrollmentIds[0]) ?? 0;
            }
            // A missing enrollment snapshot is not permission to choose an
            // arbitrary target. SIF still rechecks under lock after this guard.
            if ($inscriptionId <= 0 || $enrollmentIds === []
                || !in_array($inscriptionId, $enrollmentIds, true)
                || !in_array($inscriptionId, $resolvedEnrollmentIds, true)
            ) {
                throw new InvalidArgumentException(
                    'Cal seleccionar una inscripció de la factura per al pagament fraccionat'
                );
            }
        }

        $payload = [
            'idempotency_key' => 'INTRANET|PAGAMENT|COMMAND:' . $commandId,
            'movement_type' => 'CHARGE',
            'method' => $method,
            'source_channel' => 'INTRANET',
            'amount' => $decision['amount'],
            'movement_date' => $movementDate,
            'created_by' => trim($actorId),
            'flow_variant' => $variant,
            'allocations' => [[
                'uuid_factura' => $uuidFactura,
                'amount' => $decision['amount'],
                'allocation_type' => $allocationType,
            ]],
        ];

        if ($isInstallment) {
            $payload['inscription_id'] = $inscriptionId;
        } elseif (($decision['enrollment_allocations'] ?? []) !== []) {
            // Derived from SIF invoice/line/relations, never from browser input.
            $payload['enrollment_allocations'] = $decision['enrollment_allocations'];
        }
        if (($decision['derive_enrollment_order'] ?? false) === true) {
            $payload['derive_enrollment_order'] = true;
        }

        foreach (Uc002PaymentInputFields::extract(
            $input,
            ['reference', 'bank', 'notes', 'correlation_id']
        ) as $field => $value) {
            $payload[$field] = $value;
        }
        if (array_key_exists('bank_reviewed', $input)) {
            if ($input['bank_reviewed'] !== true) {
                throw new InvalidArgumentException('Confirmació de revisió bancària invàlida',422);
            }
            // Server HMAC signs the authenticated human declaration.
            // The SIF decides from a locked F1 audit whether it is required.
            $payload['bank_reviewed'] = true;
        }

        return $payload;
    }

    public static function buildInitialPayment(
        array $input,
        string $actorId,
        string $allocationType = 'INVOICE_PAYMENT'
    ): array {
        $commandId = strtolower(trim((string) ($input['command_id'] ?? '')));
        if (preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
            $commandId
        ) !== 1) {
            throw new InvalidArgumentException('command_id ha de ser UUIDv4');
        }

        $method = strtoupper(trim((string) ($input['method'] ?? 'TRANSFERENCIA')));
        if (!in_array($method, ['TRANSFERENCIA', 'MANUAL'], true)) {
            throw new InvalidArgumentException('Mètode de cobrament manual no admès');
        }

        self::assertManualReceiptMetadata($method, $input);

        $payment = [
            'idempotency_key' => 'INTRANET|ISSUE_AND_PAY|COMMAND:' . $commandId,
            'movement_type' => 'CHARGE',
            'method' => $method,
            'source_channel' => 'INTRANET',
            'amount' => self::positiveMoney($input['amount'] ?? null),
            'movement_date' => self::movementDate(
                (string) ($input['movement_date'] ?? '')
            ),
            'allocation_type' => $allocationType,
            'created_by' => trim($actorId),
        ];

        foreach (Uc002PaymentInputFields::extract(
            $input,
            ['reference', 'bank', 'notes']
        ) as $field => $value) {
            $payment[$field] = $value;
        }

        return $payment;
    }

    private static function assertManualReceiptMetadata(string $method, array $input): void
    {
        $fields = Uc002PaymentInputFields::extract($input, ['bank', 'reference']);
        $bank = $fields['bank'] ?? '';
        $reference = $fields['reference'] ?? '';

        if (mb_strlen($bank, 'UTF-8') > 120) {
            throw new InvalidArgumentException('El banc supera la longitud admesa');
        }
        if (mb_strlen($reference, 'UTF-8') > 120) {
            throw new InvalidArgumentException('La referència supera la longitud admesa');
        }

        if ($method === 'TRANSFERENCIA' && $bank === '') {
            throw new InvalidArgumentException('Cal indicar el banc de la transferència');
        }

        if (in_array($method, ['TRANSFERENCIA', 'MANUAL'], true)
            && $reference === ''
        ) {
            throw new InvalidArgumentException(
                'Cal indicar una referència externa estable per evitar cobraments duplicats'
            );
        }
    }

    /**
     * A previously observed receipt with the same identity must not be
     * reinterpreted as a new CHARGE, even when it is still PENDING or its
     * allocation, bank or type differs. The SIF performs the final check.
     */
    private static function hasConflictingVisibleReceipt(
        array $context,
        array $input,
        string $amount
    ): bool {
        $reference = $input['reference'] ?? null;
        if (!is_string($reference) || trim($reference) === '') {
            return false;
        }
        $reference = trim($reference);
        $method = strtoupper(trim((string) ($input['method'] ?? '')));
        $matching = 0;
        foreach ((array) ($context['payments'] ?? []) as $row) {
            if (!is_array($row)
                || !is_string($row['REFERENCIA_BANCARIA'] ?? null)
                || !hash_equals(trim($row['REFERENCIA_BANCARIA']), $reference)
            ) {
                continue;
            }
            ++$matching;
            if ($matching > 1
                || !is_string($row['ESTAT'] ?? null)
                || strtoupper(trim($row['ESTAT'])) !== 'CONFIRMED'
                || strtoupper(trim((string) ($row['TIPUS_MOVIMENT'] ?? ''))) !== 'CHARGE'
                || strtoupper(trim((string) ($row['METODE'] ?? ''))) !== $method
                || trim((string) ($row['UUID_PAYMENT'] ?? '')) === ''
                || !array_key_exists('IMPORT_ASSIGNAT', $row)
            ) {
                return true;
            }
            if ($method === 'TRANSFERENCIA'
                && (!is_string($input['bank'] ?? null)
                    || trim($input['bank']) === ''
                    || trim((string) ($row['BANK_NAME'] ?? '')) !== trim($input['bank']))
            ) {
                return true;
            }
            try {
                if (self::cents(self::money($row['IMPORT_ASSIGNAT'])) !== self::cents($amount)) {
                    return true;
                }
            } catch (InvalidArgumentException) {
                return true;
            }
        }
        return false;
    }

    /**
     * Eligibility hint only, not authorization to insert another CHARGE.
     * The SIF remains the sole authority for actual receipt reuse, and
     * PaymentRepository rejects any unbacked overpayment under locks.
     */
    private static function isVerifiedReceiptReplayCandidate(
        array $context,
        array $input,
        string $amount
    ): bool {
        $reference = $input['reference'] ?? null;
        $method = $input['method'] ?? null;
        if (!is_string($reference) || trim($reference) === ''
            || !is_string($method)
        ) {
            return false;
        }
        $reference = trim($reference);
        $method = strtoupper(trim($method));
        if (!in_array($method, ['MANUAL', 'TRANSFERENCIA'], true)) {
            return false;
        }
        try {
            if (self::cents($amount) > self::cents(self::money(
                $context['financial']['total'] ?? null
            ))) {
                return false;
            }
        } catch (InvalidArgumentException) {
            return false;
        }

        $matches = 0;
        foreach ((array) ($context['payments'] ?? []) as $row) {
            if (!is_array($row)
                || !is_string($row['ESTAT'] ?? null)
                || strtoupper(trim($row['ESTAT'])) !== 'CONFIRMED'
                || strtoupper(trim((string) ($row['TIPUS_MOVIMENT'] ?? ''))) !== 'CHARGE'
            ) {
                continue;
            }
            if (!is_string($row['REFERENCIA_BANCARIA'] ?? null)
                || !hash_equals(trim($row['REFERENCIA_BANCARIA']), $reference)
            ) {
                continue;
            }
            // A reused external reference with different invoice/payment
            // semantics must not be presented as a verified retry candidate.
            if (strtoupper(trim((string) ($row['METODE'] ?? ''))) !== $method
                || trim((string) ($row['UUID_PAYMENT'] ?? '')) === ''
                || !array_key_exists('IMPORT_ASSIGNAT', $row)
            ) {
                return false;
            }
            if ($method === 'TRANSFERENCIA') {
                $bank = $input['bank'] ?? null;
                if (!is_string($bank) || trim($bank) === ''
                    || trim((string) ($row['BANK_NAME'] ?? '')) !== trim($bank)
                ) {
                    return false;
                }
            }
            try {
                if (self::cents(self::money($row['IMPORT_ASSIGNAT'])) !== self::cents($amount)) {
                    return false;
                }
            } catch (InvalidArgumentException) {
                return false;
            }
            ++$matches;
            if ($matches !== 1) {
                return false;
            }
        }
        return $matches === 1;
    }

    /**
     * Pure projection-side preview of the governed UC-002 enrollment contract.
     * The definitive authority remains PaymentEnrollmentFundAllocationService,
     * which compares persisted invoice lines/assignments under an SIF transaction.
     *
     * @return array{requires_review: bool, plan: array, reason?: string}
     */
    private static function ordinaryEnrollmentAttribution(
        array $context,
        string $amount,
        bool $replayCandidate = false
    ): array
    {
        $relations = $context['resolved_relations'] ?? ($context['relations'] ?? []);
        $lines = $context['lines'] ?? [];
        if (!is_array($relations) || !is_array($lines)) {
            return self::attributionReview();
        }

        $sourceIds = [];
        $linkedLineIds = [];
        foreach ($relations as $relation) {
            if (!is_array($relation)) {
                return self::attributionReview();
            }
            if (strtoupper(trim((string) ($relation['SOURCE_TYPE'] ?? ''))) !== 'INSCRIPCIO') {
                continue;
            }
            $relationType = strtoupper(trim((string) ($relation['RELATION_TYPE'] ?? '')));
            if (!in_array($relationType, ['', 'ORIGIN'], true)) {
                continue;
            }
            $id = self::positiveId($relation['SOURCE_ID'] ?? null);
            if ($id === null) {
                return self::attributionReview();
            }
            $sourceIds[$id] = true;
            $lineId = self::positiveId($relation['ID_FACTURA_LINIA'] ?? null);
            if ($lineId !== null) {
                $linkedLineIds[$lineId][$id] = true;
            }
        }

        foreach ($lines as $line) {
            if (!is_array($line)) {
                return self::attributionReview();
            }
            if (strtoupper(trim((string) ($line['SOURCE_TYPE'] ?? ''))) === 'INSCRIPCIO') {
                $id = self::positiveId($line['SOURCE_ID'] ?? null);
                if ($id === null) {
                    return self::attributionReview();
                }
                $sourceIds[$id] = true;
            }
        }

        // An ordinary invoice without any enrollment association uses the
        // existing payment writer contract; SQL still checks enrollment coverage.
        if ($sourceIds === []) {
            return ['requires_review' => false, 'plan' => []];
        }
        if (strtoupper(trim((string) ($context['flow_variant'] ?? 'CURS'))) !== 'CURS') {
            return self::attributionReview();
        }

        // An untouched invoice with several independent, positive enrollment
        // lines has one unique full-payment plan: each line's exact amount.
        // Partial receipts, discounts and historical fund movements still
        // require an operator-approved, SIF-verified distribution instead.
        if (count($sourceIds) > 1 && count($lines) > 1) {
            $complete = self::completeMultiEnrollmentAttribution(
                $context, $amount, $sourceIds, $replayCandidate
            );
            if (($complete['requires_review'] ?? true) === false) return $complete;
            // Validate immutable line topology without inventing a partial
            // split from invoice-wide payments. SIF derives the shares using
            // locked per-enrollment funds and preserves original replay shares.
            foreach ((array) ($context['payments'] ?? []) as $payment) {
                if (!is_array($payment) || ($payment['ESTAT'] ?? null) !== 'CONFIRMED'
                    || !is_string($payment['UUID_PAYMENT'] ?? null)
                    || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di', $payment['UUID_PAYMENT']) !== 1
                ) return self::attributionReview();
            }
            $shape = $context;
            $shape = self::netEnrollmentShape($shape, $sourceIds);
            if ($shape === null) return self::attributionReview();
            $shape['payments'] = [];
            $shape['financial']['paid'] = '0.00';
            $shape['financial']['outstanding'] = $shape['financial']['total'];
            $valid = self::completeMultiEnrollmentAttribution($shape, self::money($shape['financial']['total']), $sourceIds);
            if (($valid['requires_review'] ?? true) !== false) return self::attributionReview();
            return ['requires_review' => false, 'plan' => [], 'derive_enrollment_order' => true];
        }
        if (count($sourceIds) !== 1) {
            return self::attributionReview();
        }

        $idInsc = (int) array_key_first($sourceIds);
        $line = $lines[0] ?? [];
        if (count($lines) > 1) {
            // A frozen gross price and explicit discounts may share the same
            // enrollment. Never infer ownership for a generic DESCOMPTE line.
            $anchor = null;
            $net = 0;
            $seen = [];
            try {
                foreach ($lines as $candidate) {
                    $id = self::positiveId($candidate['ID'] ?? null);
                    if ($id === null || isset($seen[$id])
                        || ($candidate['SOURCE_TYPE'] ?? null) !== 'INSCRIPCIO'
                        || self::positiveId($candidate['SOURCE_ID'] ?? null) !== $idInsc
                    ) return self::attributionReview();
                    $seen[$id] = true;
                    $cents = self::cents(self::money($candidate['TOTAL'] ?? null));
                    if ($cents > 0) {
                        if ($anchor !== null) return self::attributionReview();
                        $anchor = $candidate;
                    } elseif ($cents === 0) return self::attributionReview();
                    $net += $cents;
                }
            } catch (InvalidArgumentException) { return self::attributionReview(); }
            if ($anchor === null || $net <= 0) return self::attributionReview();
            $line = $anchor;
            $line['TOTAL'] = self::amount($net);
        }
        $lineId = self::positiveId($line['ID'] ?? null);
        $uuid = trim((string) ($context['invoice']['uuid_factura'] ?? ''));
        if ($lineId === null || $uuid === '' || self::cents($amount) <= 0) {
            return self::attributionReview();
        }
        $type = strtoupper(trim((string) ($line['SOURCE_TYPE'] ?? '')));
        $lineIdInsc = self::positiveId($line['SOURCE_ID'] ?? null);
        $direct = $type === 'INSCRIPCIO' && $lineIdInsc === $idInsc;
        $linked = isset($linkedLineIds[$lineId][$idInsc]);
        if (!$direct && !$linked) {
            return self::attributionReview();
        }

        // A separate discount, tax adjustment or second product line cannot
        // be assigned to one enrollment by guessing its fiscal ownership.
        $total = $context['financial']['total'] ?? null;
        if ($total === null || !array_key_exists('TOTAL', $line)) {
            return self::attributionReview();
        }
        try {
            $lineTotalCents = self::cents(self::money($line['TOTAL']));
            $invoiceTotalCents = self::cents(self::money($total));
        } catch (InvalidArgumentException) {
            return self::attributionReview();
        }
        if ($lineTotalCents <= 0 || $lineTotalCents !== $invoiceTotalCents) {
            return self::attributionReview();
        }

        return [
            'requires_review' => false,
            'plan' => [[
                'uuid_factura' => $uuid,
                'inscription_id' => $idInsc,
                'amount' => $amount,
                'order' => 1,
            ]],
        ];
    }

    /** Projection only: one positive line and explicit same-enrollment discounts. */
    private static function netEnrollmentShape(array $context, array $sourceIds): ?array
    {
        $groups = $lineOwners = $seenOrder = [];
        $uuid = $context['invoice']['uuid_factura'] ?? '';
        try {
            foreach ($context['lines'] as $line) {
                $id = self::positiveId($line['SOURCE_ID'] ?? null);
                $lineId = self::positiveId($line['ID'] ?? null);
                $order = self::positiveId($line['ORDRE'] ?? null);
                if (($line['SOURCE_TYPE'] ?? null) !== 'INSCRIPCIO' || $id === null || !isset($sourceIds[$id])
                    || $lineId === null || isset($lineOwners[$lineId]) || $order === null || isset($seenOrder[$order])
                    || (isset($line['UUID_FACTURA']) && $line['UUID_FACTURA'] !== $uuid)
                ) return null;
                $seenOrder[$order] = true;
                $lineOwners[$lineId] = $id;
                $value = self::cents(self::money($line['TOTAL'] ?? null));
                if ($value === 0) return null;
                $groups[$id]['net'] = ($groups[$id]['net'] ?? 0) + $value;
                if ($value > 0) {
                    if (isset($groups[$id]['anchor'])) return null;
                    $groups[$id]['anchor'] = $line;
                }
            }
        } catch (InvalidArgumentException) { return null; }
        $context['lines'] = [];
        foreach ($groups as $id => $group) {
            if (!isset($group['anchor']) || $group['net'] <= 0) return null;
            $line = $group['anchor'];
            $line['TOTAL'] = self::amount($group['net']);
            $context['lines'][] = $line;
        }
        // Validate every explicit relation against the original line owner,
        // then point the temporary topology check at the stable gross anchor.
        $key = array_key_exists('resolved_relations', $context) ? 'resolved_relations' : 'relations';
        foreach ($context[$key] as &$relation) {
            if (($relation['SOURCE_TYPE'] ?? null) !== 'INSCRIPCIO' || !isset($relation['ID_FACTURA_LINIA'])) continue;
            $lineId = self::positiveId($relation['ID_FACTURA_LINIA']);
            $id = self::positiveId($relation['SOURCE_ID'] ?? null);
            if ($lineId === null || $id === null || ($lineOwners[$lineId] ?? null) !== $id || !isset($groups[$id]['anchor'])) return null;
            $relation['ID_FACTURA_LINIA'] = $groups[$id]['anchor']['ID'];
        }
        unset($relation);
        return $context;
    }

    /**
     * The only multi-enrollment allocation that needs no discretionary split:
     * a full receipt for an untouched, single-recipient CURS invoice where
     * every positive invoice line names a distinct enrollment and the sum of
     * line totals equals the invoice's payable total cent-for-cent.
     *
     * The actual ledger writer rechecks line identity, capacity and payment
     * allocations with database locks; this client-side projection never
     * authorizes itself or accepts a browser-supplied funding plan.
     */
    private static function completeMultiEnrollmentAttribution(
        array $context,
        string $amount,
        array $sourceIds,
        bool $replayCandidate = false
    ): array {
        $invoice = $context['invoice'] ?? null;
        $financial = $context['financial'] ?? null;
        $lines = $context['lines'] ?? null;
        $relations = $context['resolved_relations'] ?? ($context['relations'] ?? []);
        $payments = $context['payments'] ?? null;
        if (!is_array($invoice) || !is_array($financial)
            || !is_array($lines) || !is_array($relations)
            || !is_array($payments)
        ) {
            return self::attributionReview();
        }
        $uuidFactura = trim((string) ($invoice['uuid_factura'] ?? ''));
        if ($uuidFactura === '' || count($lines) !== count($sourceIds)) {
            return self::attributionReview();
        }
        try {
            $amountCents = self::cents($amount);
            $totalCents = self::cents(self::money($financial['total'] ?? null));
            $outstandingCents = self::cents(self::money($financial['outstanding'] ?? null));
            $paidCents = self::cents(self::money($financial['paid'] ?? null));
        } catch (InvalidArgumentException) {
            return self::attributionReview();
        }
        if ($totalCents <= 0 || $amountCents !== $totalCents) {
            return self::attributionReview();
        }
        $untouched = $payments === []
            && $outstandingCents === $totalCents && $paidCents === 0;
        // Lost HTTP response after COMMIT: re-submit only the exact verified
        // one-receipt full settlement. No other historical allocations,
        // pending rows, refunds or mixed receipts may be inferred here.
        $sameFullReceipt = $replayCandidate && count($payments) === 1
            && $outstandingCents === 0 && $paidCents === $totalCents;
        if (!$untouched && !$sameFullReceipt) {
            return self::attributionReview();
        }

        $seenInsc = [];
        $seenLine = [];
        $seenOrder = [];
        $lineById = [];
        $plan = [];
        $sumCents = 0;
        foreach ($lines as $line) {
            if (!is_array($line)
                || strtoupper(trim((string) ($line['SOURCE_TYPE'] ?? ''))) !== 'INSCRIPCIO'
            ) {
                return self::attributionReview();
            }
            $idInsc = self::positiveId($line['SOURCE_ID'] ?? null);
            $lineId = self::positiveId($line['ID'] ?? null);
            $order = self::positiveId($line['ORDRE'] ?? null);
            if ($idInsc === null || $lineId === null || $order === null
                || !isset($sourceIds[$idInsc]) || isset($seenInsc[$idInsc])
                || isset($seenLine[$lineId]) || isset($seenOrder[$order])
                || (isset($line['UUID_FACTURA'])
                    && (string) $line['UUID_FACTURA'] !== $uuidFactura)
            ) {
                return self::attributionReview();
            }
            try {
                $lineCents = self::cents(self::money($line['TOTAL'] ?? null));
            } catch (InvalidArgumentException) {
                return self::attributionReview();
            }
            if ($lineCents <= 0 || $sumCents > PHP_INT_MAX - $lineCents) {
                return self::attributionReview();
            }
            $sumCents += $lineCents;
            $seenInsc[$idInsc] = true;
            $seenLine[$lineId] = true;
            $seenOrder[$order] = true;
            $lineById[$lineId] = $idInsc;
            $plan[] = [
                'uuid_factura' => $uuidFactura,
                'inscription_id' => $idInsc,
                'amount' => self::amount($lineCents),
                'order' => $order,
            ];
        }

        if ($sumCents !== $totalCents || count($seenInsc) !== count($sourceIds)) {
            return self::attributionReview();
        }
        foreach ($relations as $relation) {
            if (!is_array($relation)) {
                return self::attributionReview();
            }
            if (strtoupper(trim((string) ($relation['SOURCE_TYPE'] ?? ''))) !== 'INSCRIPCIO'
                || !in_array(strtoupper(trim((string) ($relation['RELATION_TYPE'] ?? ''))), ['', 'ORIGIN'], true)
            ) {
                continue;
            }
            $id = self::positiveId($relation['SOURCE_ID'] ?? null);
            if ($id === null || !isset($seenInsc[$id])) {
                return self::attributionReview();
            }
            $rawLinkedLine = $relation['ID_FACTURA_LINIA'] ?? null;
            if ($rawLinkedLine !== null && $rawLinkedLine !== '') {
                $linkedLineId = self::positiveId($rawLinkedLine);
                if ($linkedLineId === null
                    || ($lineById[$linkedLineId] ?? null) !== $id
                ) {
                    return self::attributionReview();
                }
            }
        }
        usort($plan, static fn (array $left, array $right): int =>
            ($left['order'] <=> $right['order'])
            ?: ($left['inscription_id'] <=> $right['inscription_id']));

        return ['requires_review' => false, 'plan' => $plan];
    }

    private static function attributionReview(): array
    {
        return [
            'requires_review' => true,
            'plan' => [],
            'reason' => 'La factura té atribució per inscripció ambigua o no verificada; cal una distribució autoritativa abans de cobrar.',
        ];
    }

    private static function positiveId(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (!is_string($value) || preg_match('/^[1-9]\d*$/D', $value) !== 1) {
            return null;
        }
        $maximum = (string) PHP_INT_MAX;
        if (strlen($value) > strlen($maximum)
            || (strlen($value) === strlen($maximum) && strcmp($value, $maximum) > 0)
        ) {
            return null;
        }
        return (int) $value;
    }

    /**
     * Exact match for PaymentRepository::assertInstallmentAllocationsAllowed:
     * only direct SIF fact_rels(SOURCE_TYPE=INSCRIPCIO, RELATION_TYPE=ORIGIN)
     * qualify for installments. A direct invoice line alone is insufficient.
     */
    private static function installmentEnrollmentIds(
        array $relations,
        string $uuidFactura
    ): array {
        if ($uuidFactura === '') {
            return [];
        }
        $ids = [];
        foreach ($relations as $relation) {
            if (!is_array($relation)) {
                return [];
            }
            if (strtoupper(trim((string) ($relation['SOURCE_TYPE'] ?? ''))) !== 'INSCRIPCIO'
                || strtoupper(trim((string) ($relation['RELATION_TYPE'] ?? ''))) !== 'ORIGIN'
            ) {
                continue;
            }
            if (array_key_exists('UUID_FACTURA', $relation)
                && (string) $relation['UUID_FACTURA'] !== $uuidFactura
            ) {
                return [];
            }
            $id = self::positiveId($relation['SOURCE_ID'] ?? null);
            if ($id === null) {
                return [];
            }
            $ids[$id] = true;
        }
        $result = array_keys($ids);
        sort($result, SORT_NUMERIC);
        return $result;
    }

    private static function enrollmentIds(array $relations, array $lines): array
    {
        // A direct invoice-line attribution is as authoritative as ORIGIN
        // relations for the installment selector. Never cast malformed source
        // identifiers (for example "10foo") to a valid enrollment ID.
        $ids = [];
        foreach ($relations as $relation) {
            if (!is_array($relation)) {
                return [];
            }
            $sourceType = strtoupper(trim((string) ($relation['SOURCE_TYPE'] ?? '')));
            $relationType = strtoupper(trim((string) ($relation['RELATION_TYPE'] ?? '')));
            if ($sourceType !== 'INSCRIPCIO'
                || !in_array($relationType, ['', 'ORIGIN'], true)
            ) {
                continue;
            }
            $id = self::positiveId($relation['SOURCE_ID'] ?? null);
            if ($id === null) {
                return [];
            }
            $ids[$id] = true;
        }
        foreach ($lines as $line) {
            if (!is_array($line)) {
                return [];
            }
            if (strtoupper(trim((string) ($line['SOURCE_TYPE'] ?? ''))) !== 'INSCRIPCIO') {
                continue;
            }
            $id = self::positiveId($line['SOURCE_ID'] ?? null);
            if ($id === null) {
                return [];
            }
            $ids[$id] = true;
        }

        $result = array_keys($ids);
        sort($result, SORT_NUMERIC);
        return $result;
    }

    private static function flowVariant(array $relations): string
    {
        $types = [];
        foreach ($relations as $relation) {
            if (!is_array($relation)) {
                continue;
            }
            $type = strtoupper(trim((string) ($relation['SOURCE_TYPE'] ?? '')));
            if ($type !== '') {
                $types[$type] = true;
            }
        }

        $joined = implode('|', array_keys($types));
        // Claim origin takes precedence over incidental PACK/GRUP/COMPANY
        // relations. UC-024 owns claim settlement, never generic UC-002.
        foreach ([
            'RECLAMACIO' => ['RECLAMACIO', 'CLAIM'],
            'GRUP' => ['GRUP', 'GROUP'],
            'PACK' => ['PACK'],
            'REGAL' => ['REGAL', 'GIFT'],
            'USOC' => ['USOC'],
            'EMPRESA_RESPONSABLE' => ['EMPRESA', 'COMPANY', 'RESPONSABLE', 'ENTITY'],
        ] as $variant => $needles) {
            foreach ($needles as $needle) {
                if (str_contains($joined, $needle)) {
                    return $variant;
                }
            }
        }

        return 'CURS';
    }

    private static function routeForVariant(
        string $variant,
        bool $isInstallment,
        bool $isClaim
    ): string {
        if ($isClaim || $variant === 'RECLAMACIO') {
            return 'UC-24';
        }
        if ($isInstallment) {
            return 'UC-23';
        }

        return match ($variant) {
            'PACK' => 'UC-15',
            'REGAL' => 'UC-17',
            'USOC' => 'UC-13/UC-111',
            'GRUP' => 'UC-20',
            'EMPRESA_RESPONSABLE' => 'UC-22/UC-50',
            default => 'UC-02/UC-22',
        };
    }

    private static function allocationType(
        string $variant,
        bool $isInstallment,
        bool $isClaim
    ): string {
        if ($isClaim || $variant === 'RECLAMACIO') {
            return 'CLAIM_PAYMENT';
        }
        if ($isInstallment) {
            return 'INSTALLMENT_PAYMENT';
        }

        return match ($variant) {
            'PACK' => 'PACK_PAYMENT',
            'REGAL' => 'GIFT_PAYMENT',
            'USOC' => 'USOC_PAYMENT',
            'GRUP' => 'GROUP_PAYMENT',
            'EMPRESA_RESPONSABLE' => 'COMPANY_PAYMENT',
            default => 'INVOICE_PAYMENT',
        };
    }

    private static function movementDate(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            throw new InvalidArgumentException('Falta la data del cobrament');
        }

        $timezoneName = trim((string) (getenv('SIF_BUSINESS_TIMEZONE') ?: 'Europe/Madrid'));
        try {
            $timezone = new DateTimeZone($timezoneName);
        } catch (Throwable) {
            throw new RuntimeException('Zona horària de negoci SIF no vàlida');
        }

        $formats = ['Y-m-d H:i:s', 'Y-m-d'];
        foreach ($formats as $format) {
            $date = DateTimeImmutable::createFromFormat('!' . $format, $value, $timezone);
            if ($date instanceof DateTimeImmutable
                && $date->format($format) === $value
            ) {
                $normalized = $format === 'Y-m-d'
                    ? $date->format('Y-m-d 00:00:00')
                    : $date->format('Y-m-d H:i:s');
                $movement = new DateTimeImmutable($normalized, $timezone);
                $today = new DateTimeImmutable('today', $timezone);

                if ($movement > $today->setTime(23, 59, 59)) {
                    throw new InvalidArgumentException(
                        'La data del cobrament no pot ser futura'
                    );
                }

                return $normalized;
            }
        }

        throw new InvalidArgumentException('Data de cobrament no vàlida');
    }

    private static function positiveMoney(mixed $value): string
    {
        if (!is_int($value) && !is_string($value)) {
            throw new InvalidArgumentException('Import no vàlid');
        }

        $raw = str_replace(',', '.', trim((string) $value));
        if (preg_match('/^\d+(?:\.\d{1,2})?$/D', $raw) !== 1) {
            throw new InvalidArgumentException('Import no vàlid');
        }

        $cents = self::cents($raw);
        if ($cents <= 0) {
            throw new InvalidArgumentException('L’import ha de ser superior a zero');
        }

        return self::amount($cents);
    }

    private static function money(mixed $value): string
    {
        if (!is_int($value) && !is_string($value)) {
            throw new InvalidArgumentException('Import monetari SIF no vàlid');
        }
        $raw = str_replace(',', '.', trim((string) $value));
        // An unparseable ledger/total must never silently become zero.
        return self::amount(self::cents($raw));
    }

    private static function cents(string $amount): int
    {
        $raw = trim($amount);
        if (preg_match('/^-?\d{1,10}(?:\.\d{1,2})?$/D', $raw) !== 1) {
            throw new InvalidArgumentException('Import monetari SIF no vàlid');
        }

        $negative = str_starts_with($raw, '-');
        $parts = explode('.', $negative ? substr($raw, 1) : $raw, 2);
        $whole = (int) $parts[0];
        $fraction = str_pad($parts[1] ?? '', 2, '0', STR_PAD_RIGHT);
        $cents = ($whole * 100) + (int) $fraction;
        return $negative ? -$cents : $cents;
    }

    private static function amount(int $cents): string
    {
        $negative = $cents < 0;
        $magnitude = abs($cents);
        return ($negative && $magnitude > 0 ? '-' : '')
            . intdiv($magnitude, 100)
            . '.'
            . str_pad((string) ($magnitude % 100), 2, '0', STR_PAD_LEFT);
    }
}
