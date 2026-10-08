<?php

final class SifPaymentWorkspace
{
    public static function projectInvoiceView(array $view): array
    {
        $invoice = $view['invoice'] ?? null;
        if (!is_array($invoice)) {
            throw new InvalidArgumentException('Resposta SIF sense factura');
        }

        $totals = $invoice['totals'] ?? null;
        if (!is_array($totals)
            || !array_key_exists('total', $totals)
        ) {
            throw new RuntimeException(
                'La pantalla de cobraments requereix projecció econòmica FULL del SIF',
                403
            );
        }

        $payments = is_array($view['payments'] ?? null) ? $view['payments'] : [];
        $relations = is_array($view['relations'] ?? null) ? $view['relations'] : [];
        $resolvedRelations = is_array($view['resolved_relations'] ?? null)
            ? $view['resolved_relations']
            : $relations;

        $total = self::money((string) (($invoice['totals']['total'] ?? '0.00')));
        $paidCents = 0;

        foreach ($payments as $payment) {
            if (!is_array($payment)) {
                continue;
            }
            $amount = self::cents((string) ($payment['IMPORT_ASSIGNAT'] ?? '0'));
            $type = strtoupper(trim((string) ($payment['TIPUS_MOVIMENT'] ?? '')));
            if (in_array($type, ['CHARGE', 'COMPENSATION'], true)) {
                $paidCents += $amount;
            } elseif ($type === 'REFUND') {
                $paidCents -= $amount;
            }
        }

        $totalCents = self::cents($total);
        $outstandingCents = max(0, $totalCents - $paidCents);

        $enrollmentIds = self::enrollmentIds($resolvedRelations);

        return [
            'invoice' => $invoice,
            'lines' => is_array($view['lines'] ?? null) ? $view['lines'] : [],
            'relations' => $relations,
            'resolved_relations' => $resolvedRelations,
            'enrollment_ids' => $enrollmentIds,
            'rectifications' => is_array($view['rectifications'] ?? null)
                ? $view['rectifications']
                : [],
            'payments' => $payments,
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
            'flow_variant' => self::flowVariant($resolvedRelations),
        ];
    }

    public static function decide(array $context, array $input): array
    {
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

        $operation = strtoupper(trim((string) ($input['operation'] ?? 'PAY')));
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
        $outstanding = self::money(
            (string) (($context['financial']['outstanding'] ?? '0.00'))
        );
        $isInstallment = (bool) ($input['is_installment'] ?? false);
        $isClaim = (bool) ($input['is_claim'] ?? false);
        $variant = strtoupper(trim((string) ($context['flow_variant'] ?? 'CURS')));

        if ($method === 'COMPENSACIO') {
            return [
                'action' => 'APPLY_CREDIT',
                'route' => 'UC-06',
                'mutation_allowed' => true,
                'amount' => $amount,
            ];
        }

        if ($isClaim || $variant === 'RECLAMACIO') {
            return [
                'action' => 'ROUTE_CLAIM_PAYMENT',
                'route' => 'UC-24',
                'mutation_allowed' => false,
                'reason' => 'Els cobraments de reclamació requereixen el flux UC-024 amb identitat de cas, evidència externa, balance guard i sincronització específica.',
            ];
        }
        if (self::cents($amount) > self::cents($outstanding)) {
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

        $enrollmentDecision = self::enrollmentAllocationDecision(
            $context,
            $amount,
            $isInstallment,
            $isClaim
        );
        if (($enrollmentDecision['mutation_allowed'] ?? true) !== true) {
            return $enrollmentDecision;
        }

        return [
            'action' => 'REGISTER_PAYMENT',
            'route' => self::routeForVariant(
                (string) ($context['flow_variant'] ?? 'CURS'),
                (bool) ($input['is_installment'] ?? false),
                (bool) ($input['is_claim'] ?? false)
            ),
            'mutation_allowed' => true,
            'amount' => $amount,
            'enrollment_allocations' =>
                $enrollmentDecision['enrollment_allocations'] ?? [],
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
        $isInstallment = (bool) ($input['is_installment'] ?? false);
        $isClaim = (bool) ($input['is_claim'] ?? false);
        $variant = (string) ($context['flow_variant'] ?? 'CURS');

        $allocationType = self::allocationType(
            $variant,
            $isInstallment,
            $isClaim
        );

        $inscriptionId = 0;
        if ($isInstallment) {
            $rawInscriptionId = $input['inscription_id'] ?? null;
            if ($rawInscriptionId !== null && $rawInscriptionId !== '') {
                $inscriptionId = self::positiveInteger(
                    $rawInscriptionId,
                    'Inscripció de fraccionament no vàlida'
                );
            } else {
                $enrollmentIds = array_values(array_filter(array_map(
                    'intval',
                    (array) ($context['enrollment_ids'] ?? [])
                )));
                if (count($enrollmentIds) === 1) {
                    $inscriptionId = $enrollmentIds[0];
                }
            }
            if ($inscriptionId <= 0) {
                throw new InvalidArgumentException(
                    'Cal seleccionar la inscripció associada al pagament fraccionat'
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
            'correlation_id' => $commandId,
            'allocations' => [[
                'uuid_factura' => $uuidFactura,
                'amount' => $decision['amount'],
                'allocation_type' => $allocationType,
            ]],
        ];

        if ($isInstallment) {
            $payload['inscription_id'] = $inscriptionId;
        } elseif (isset($decision['enrollment_allocations'])
            && is_array($decision['enrollment_allocations'])
            && $decision['enrollment_allocations'] !== []
        ) {
            $payload['enrollment_allocations'] = $decision['enrollment_allocations'];
        }

        foreach ([
            'reference' => ['max' => 120, 'message' => 'Referència externa no vàlida'],
            'bank' => ['max' => 120, 'message' => 'Banc no vàlid'],
            'notes' => ['max' => 0, 'message' => 'Observacions no vàlides'],
        ] as $field => $rule) {
            $value = self::optionalInputString(
                $input,
                $field,
                $rule['max'],
                $rule['message']
            );
            if ($value !== null) {
                $payload[$field] = $value;
            }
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
            'correlation_id' => $commandId,
        ];

        foreach ([
            'reference' => 'reference',
            'bank' => 'bank',
            'notes' => 'notes',
        ] as $target => $source) {
            $value = trim((string) ($input[$source] ?? ''));
            if ($value !== '') {
                $payment[$target] = $value;
            }
        }

        return $payment;
    }

    private static function assertManualReceiptMetadata(string $method, array $input): void
    {
        $bank = self::optionalInputString(
            $input,
            'bank',
            120,
            'Banc no vàlid'
        );
        $reference = self::optionalInputString(
            $input,
            'reference',
            120,
            'Referència externa no vàlida'
        );

        if ($method === 'TRANSFERENCIA' && $bank === null) {
            throw new InvalidArgumentException('Cal indicar el banc de la transferència');
        }

        if (in_array($method, ['TRANSFERENCIA', 'MANUAL'], true)
            && $reference === null
        ) {
            throw new InvalidArgumentException(
                'Cal indicar una referència externa estable per evitar cobraments duplicats'
            );
        }
    }

    private static function enrollmentIds(array $relations): array
    {
        $ids = [];
        foreach ($relations as $relation) {
            if (!is_array($relation)) {
                continue;
            }

            $sourceType = strtoupper(trim((string) ($relation['SOURCE_TYPE'] ?? '')));
            $relationType = strtoupper(trim((string) ($relation['RELATION_TYPE'] ?? '')));
            $sourceId = (int) ($relation['SOURCE_ID'] ?? 0);
            if ($sourceType === 'INSCRIPCIO'
                && $sourceId > 0
                && ($relationType === '' || $relationType === 'ORIGIN')
            ) {
                $ids[$sourceId] = true;
            }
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
        foreach ([
            'GRUP' => ['GRUP', 'GROUP'],
            'PACK' => ['PACK'],
            'REGAL' => ['REGAL', 'GIFT'],
            'USOC' => ['USOC'],
            'EMPRESA_RESPONSABLE' => ['EMPRESA', 'COMPANY', 'RESPONSABLE', 'ENTITY'],
            'RECLAMACIO' => ['RECLAMACIO', 'CLAIM'],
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

    private static function enrollmentAllocationDecision(
        array $context,
        string $amount,
        bool $isInstallment,
        bool $isClaim
    ): array {
        if ($isInstallment || $isClaim) {
            return ['mutation_allowed' => true];
        }

        $enrollmentIds = array_values(array_unique(array_filter(array_map(
            'intval',
            (array) ($context['enrollment_ids'] ?? [])
        ), static fn (int $id): bool => $id > 0)));
        sort($enrollmentIds, SORT_NUMERIC);

        if ($enrollmentIds === []) {
            return ['mutation_allowed' => true];
        }

        $paid = self::money((string) (($context['financial']['paid'] ?? '0.00')));
        $outstanding = self::money(
            (string) (($context['financial']['outstanding'] ?? '0.00'))
        );
        $total = self::money(
            (string) (($context['financial']['total'] ?? $outstanding))
        );

        if (self::cents($paid) !== 0
            || self::cents($amount) !== self::cents($outstanding)
            || self::cents($outstanding) !== self::cents($total)
        ) {
            return [
                'action' => 'ROUTE_ENROLLMENT_ALLOCATION',
                'route' => count($enrollmentIds) === 1 ? 'UC-23' : 'UC-105',
                'mutation_allowed' => false,
                'reason' => count($enrollmentIds) === 1
                    ? 'Un cobrament parcial sobre una inscripció s’ha de registrar com a fracció explícita.'
                    : 'Un cobrament parcial o posterior sobre diverses inscripcions requereix un repartiment explícit; no es dedueix automàticament.',
            ];
        }

        $uuidFactura = trim((string) (($context['invoice']['uuid_factura'] ?? '')));
        if ($uuidFactura === '') {
            return [
                'action' => 'ROUTE_ENROLLMENT_ALLOCATION',
                'route' => 'UC-105',
                'mutation_allowed' => false,
                'reason' => 'No es pot construir una atribució per inscripció sense UUID de factura.',
            ];
        }

        $lines = is_array($context['lines'] ?? null) ? $context['lines'] : [];
        $plan = [];
        $seenIds = [];
        $sumCents = 0;

        foreach ($lines as $index => $line) {
            if (!is_array($line)) {
                continue;
            }

            $sourceType = strtoupper(trim((string) (
                $line['SOURCE_TYPE'] ?? $line['source_type'] ?? ''
            )));
            $sourceId = (int) ($line['SOURCE_ID'] ?? $line['source_id'] ?? 0);
            if ($sourceType !== 'INSCRIPCIO' || $sourceId <= 0) {
                return [
                    'action' => 'ROUTE_ENROLLMENT_ALLOCATION',
                    'route' => 'UC-105',
                    'mutation_allowed' => false,
                    'reason' => 'La factura conté línies que no es poden atribuir inequívocament a una inscripció.',
                ];
            }
            if (isset($seenIds[$sourceId])) {
                return [
                    'action' => 'ROUTE_ENROLLMENT_ALLOCATION',
                    'route' => 'UC-105',
                    'mutation_allowed' => false,
                    'reason' => 'Una inscripció apareix en més d’una línia fiscal; cal repartiment explícit.',
                ];
            }

            $lineAmount = self::money((string) (
                $line['TOTAL'] ?? $line['total'] ?? '0.00'
            ));
            $lineCents = self::cents($lineAmount);
            if ($lineCents <= 0) {
                return [
                    'action' => 'ROUTE_ENROLLMENT_ALLOCATION',
                    'route' => 'UC-105',
                    'mutation_allowed' => false,
                    'reason' => 'La línia fiscal d’inscripció no té un import positiu atribuïble.',
                ];
            }

            $seenIds[$sourceId] = true;
            $sumCents += $lineCents;
            $plan[] = [
                'uuid_factura' => $uuidFactura,
                'inscription_id' => $sourceId,
                'amount' => self::amount($lineCents),
                'order' => (int) ($line['ORDRE'] ?? $line['ordre'] ?? ($index + 1)),
            ];
        }

        $lineEnrollmentIds = array_keys($seenIds);
        sort($lineEnrollmentIds, SORT_NUMERIC);
        if ($lineEnrollmentIds !== $enrollmentIds
            || $sumCents !== self::cents($amount)
        ) {
            return [
                'action' => 'ROUTE_ENROLLMENT_ALLOCATION',
                'route' => 'UC-105',
                'mutation_allowed' => false,
                'reason' => 'Les línies fiscals no permeten reconstruir exactament el repartiment del cobrament.',
            ];
        }

        return [
            'mutation_allowed' => true,
            'enrollment_allocations' => $plan,
        ];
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

    private static function optionalInputString(
        array $input,
        string $field,
        int $maxLength,
        string $message
    ): ?string {
        if (!array_key_exists($field, $input)
            || $input[$field] === null
            || $input[$field] === ''
        ) {
            return null;
        }

        if (!is_string($input[$field])) {
            throw new InvalidArgumentException($message);
        }

        $value = trim($input[$field]);
        if ($value === ''
            || ($maxLength > 0 && mb_strlen($value, 'UTF-8') > $maxLength)
        ) {
            throw new InvalidArgumentException($message);
        }

        return $value;
    }

    private static function positiveInteger(
        mixed $value,
        string $message
    ): int {
        if (is_int($value)) {
            if ($value > 0) {
                return $value;
            }

            throw new InvalidArgumentException($message);
        }

        if (!is_string($value)) {
            throw new InvalidArgumentException($message);
        }

        $raw = trim($value);
        if (preg_match('/^[1-9]\d*$/D', $raw) !== 1) {
            throw new InvalidArgumentException($message);
        }

        $max = (string) PHP_INT_MAX;
        if (strlen($raw) > strlen($max)
            || (strlen($raw) === strlen($max) && strcmp($raw, $max) > 0)
        ) {
            throw new InvalidArgumentException($message);
        }

        return (int) $raw;
    }

    private static function positiveMoney(mixed $value): string
    {
        if (!is_int($value) && !is_float($value) && !is_string($value)) {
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

    private static function money(string $value): string
    {
        $raw = str_replace(',', '.', trim($value));
        if (preg_match('/^-?\d+(?:\.\d{1,2})?$/D', $raw) !== 1) {
            return '0.00';
        }

        return self::amount(self::cents($raw));
    }

    private static function cents(string $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    private static function amount(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
