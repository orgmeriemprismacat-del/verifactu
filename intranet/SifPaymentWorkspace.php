<?php

final class SifPaymentWorkspace
{
    public static function projectInvoiceView(array $view): array
    {
        $invoice = $view['invoice'] ?? null;
        if (!is_array($invoice)) {
            throw new InvalidArgumentException('Resposta SIF sense factura');
        }

        $payments = is_array($view['payments'] ?? null) ? $view['payments'] : [];
        $relations = is_array($view['relations'] ?? null) ? $view['relations'] : [];
        $resolvedRelations = is_array($view['resolved_relations'] ?? null)
            ? $view['resolved_relations']
            : $relations;

        $total = self::money($invoice['totals']['total'] ?? '0.00');
        $paidCents = 0;

        foreach ($payments as $payment) {
            if (!is_array($payment)) {
                continue;
            }
            // The invoice query includes PENDING and FAILED rows for chronology.
            // Only CONFIRMED movements affect the effective balance; all rows
            // remain in 'payments' for read-only inspection and reconciliation.
            $status = $payment['ESTAT'] ?? null;
            if (!is_string($status) || strtoupper(trim($status)) !== 'CONFIRMED') {
                continue;
            }
            $amount = self::cents(self::money($payment['IMPORT_ASSIGNAT'] ?? '0.00'));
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
            $context['financial']['outstanding'] ?? '0.00'
        );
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

        // Claims have their own UC-024 authenticated registration contract.
        // Never send CLAIM_PAYMENT through the generic UC-002 writer.
        if (($input['is_claim'] ?? false) === true
            || strtoupper(trim((string) ($context['flow_variant'] ?? ''))) === 'RECLAMACIO'
        ) {
            return [
                'action' => 'ROUTE_CLAIM_PAYMENT',
                'route' => 'UC-24',
                'mutation_allowed' => false,
                'reason' => 'Cal tramitar el cobrament de reclamació pel circuit específic UC-024.',
                'amount' => $amount,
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

        return [
            'action' => 'REGISTER_PAYMENT',
            'route' => self::routeForVariant(
                (string) ($context['flow_variant'] ?? 'CURS'),
                (bool) ($input['is_installment'] ?? false),
                (bool) ($input['is_claim'] ?? false)
            ),
            'mutation_allowed' => true,
            'amount' => $amount,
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
            $inscriptionId = (int) ($input['inscription_id'] ?? 0);
            if ($inscriptionId <= 0) {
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
            'allocations' => [[
                'uuid_factura' => $uuidFactura,
                'amount' => $decision['amount'],
                'allocation_type' => $allocationType,
            ]],
        ];

        if ($isInstallment) {
            $payload['inscription_id'] = $inscriptionId;
        }

        foreach ([
            'reference' => 'reference',
            'bank' => 'bank',
            'notes' => 'notes',
            'correlation_id' => 'correlation_id',
        ] as $target => $source) {
            $value = trim((string) ($input[$source] ?? ''));
            if ($value !== '') {
                $payload[$target] = $value;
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
        $bank = trim((string) ($input['bank'] ?? ''));
        $reference = trim((string) ($input['reference'] ?? ''));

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
