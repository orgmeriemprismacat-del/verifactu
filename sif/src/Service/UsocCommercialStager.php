<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\CommercialOperationPartyDocumentCapacityGuard;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialOperationLineRepository;
use Prisma\Sif\Repository\CommercialOperationPartyRepository;
use Prisma\Sif\Repository\CommercialOperationRepository;

final class UsocCommercialStager
{
    private CommercialOperationRepository $operations;
    private CommercialOperationPartyRepository $parties;
    private CommercialOperationLineRepository $lines;

    public function __construct(
        private UuidGenerator $uuids,
        ?CommercialOperationRepository $operations = null,
        ?CommercialOperationPartyRepository $parties = null,
        ?CommercialOperationLineRepository $lines = null
    ) {
        $this->operations = $operations ?? new CommercialOperationRepository();
        $this->parties = $parties ?? new CommercialOperationPartyRepository();
        $this->lines = $lines ?? new CommercialOperationLineRepository();
    }

    public function stageStudent(
        \PDO $db,
        array $snapshot,
        array $invoicePayload
    ): array {
        $inscription = $this->validatedInscription($snapshot);
        $course = $this->requiredArray($snapshot, 'course');
        $inscriptionId = $this->positiveInt($inscription['ID'] ?? null, 'USOC inscription.ID');
        $idpag = $this->positiveInt(
            $snapshot['payment']['idpag'] ?? $inscription['IDPAG'] ?? null,
            'USOC IDPAG'
        );

        $sourceId = 'ID_INSC:' . $inscriptionId . '|IDPAG:' . $idpag;
        $operationKey = 'UC019A|USOC_STUDENT|' . $sourceId;

        return $this->stage(
            $db,
            $invoicePayload,
            $inscription,
            $course,
            [
                'approved_usoc' => $this->requiredArray($snapshot, 'usoc'),
                'operation_key' => $operationKey,
                'operation_type' => 'USOC_STUDENT_INVOICE',
                'source_type' => 'USOC_ALUMNE',
                'source_id' => $sourceId,
                'source_channel' => 'REDSYS',
                'classification_reason' => 'USOC_STUDENT_SHARE',
                'price_rule_version' => 'usoc-student-v1',
                'payer' => $this->billingParty($invoicePayload),
                'payer_key' => 'legacy-inscription:' . $inscriptionId,
                'participant' => $this->inscriptionParty($inscription),
                'participant_key' => 'legacy-inscription:' . $inscriptionId,
                'student_invoice_uuid' => null,
                'idpag' => $idpag,
                'inscription_id' => $inscriptionId,
            ]
        );
    }

    public function stageManualStudentInstallment(\PDO $db,array $snapshot,array $payload,int $before,int $attempt=0):array
    {
        return $this->stageStudentInstallment($db,$snapshot,$payload,$before,'INTRANET',$attempt);
    }

    public function stageCardStudentInstallment(\PDO $db,array $snapshot,array $payload,int $before,int $attempt=0):array
    {
        return $this->stageStudentInstallment($db,$snapshot,$payload,$before,'REDSYS',$attempt);
    }

    private function stageStudentInstallment(\PDO $db,array $snapshot,array $payload,int $before,string $channel,int $attempt):array
    {
        if(!$db->inTransaction())throw SifException::conflict('USOC installment staging requires fiscal transaction');
        $inscription=$this->validatedInscription($snapshot);
        $id=$this->positiveInt($inscription['ID']??null,'USOC inscription');
        $idpag=$this->positiveInt($snapshot['payment']['idpag']??null,'USOC IDPAG');
        $source=ManualUsocStudentInstallment::fractionSource($id,$idpag,$before,$attempt);
        return $this->stage($db,$payload,$inscription,$this->requiredArray($snapshot,'course'),[
            'approved_usoc'=>$this->requiredArray($snapshot,'usoc'),
            'operation_key'=>'UC019A|USOC_STUDENT_INSTALLMENT|'.$source,
            'operation_type'=>'USOC_STUDENT_INVOICE','source_type'=>'USOC_ALUMNE','source_id'=>$source,
            'source_channel'=>$channel,'classification_reason'=>'USOC_STUDENT_INSTALLMENT','price_rule_version'=>'usoc-student-installment-v1',
            'payer'=>$this->billingParty($payload),'payer_key'=>'legacy-inscription:'.$id,
            'participant'=>$this->inscriptionParty($inscription),'participant_key'=>'legacy-inscription:'.$id,
            'student_invoice_uuid'=>null,'idpag'=>$idpag,'inscription_id'=>$id,'student_installment_before'=>$before,
        ]);
    }

    public function stageEntity(
        \PDO $db,
        array $snapshot,
        array $invoicePayload,
        array $entityInput
    ): array {
        $inscription = $this->validatedInscription($snapshot);
        $course = $this->requiredArray($snapshot, 'course');
        $inscriptionId = $this->positiveInt($inscription['ID'] ?? null, 'USOC inscription.ID');
        $idpag = $this->positiveInt(
            $entityInput['idpag'] ?? $snapshot['payment']['idpag'] ?? $inscription['IDPAG'] ?? null,
            'USOC IDPAG'
        );
        $studentInvoiceUuid = $this->requiredString(
            $entityInput['student_invoice_uuid'] ?? null,
            'USOC student invoice UUID'
        );

        $sourceId = 'ID_INSC:' . $inscriptionId
            . '|IDPAG:' . $idpag
            . '|FACT_ALUMNE:' . $studentInvoiceUuid;
        $operationKey = 'UC019B|USOC_ENTITY|' . $sourceId;

        return $this->stage(
            $db,
            $invoicePayload,
            $inscription,
            $course,
            [
                'approved_usoc' => $this->requiredArray($snapshot, 'usoc'),
                'operation_key' => $operationKey,
                'operation_type' => 'USOC_ENTITY_INVOICE',
                'source_type' => 'USOC_ENTITAT',
                'source_id' => $sourceId,
                'source_channel' => 'INTRANET',
                'classification_reason' => 'USOC_ENTITY_SHARE',
                'price_rule_version' => 'usoc-entity-v1',
                'payer' => $this->billingParty($invoicePayload),
                'payer_key' => 'entity-nif-sha256:'
                    . hash(
                        'sha256',
                        $this->canonicalNif(
                            (string) ($invoicePayload['billing']['nif'] ?? '')
                        )
                    ),
                'participant' => $this->inscriptionParty($inscription),
                'participant_key' => 'legacy-inscription:' . $inscriptionId,
                'student_invoice_uuid' => $studentInvoiceUuid,
                'idpag' => $idpag,
                'inscription_id' => $inscriptionId,
            ]
        );
    }

    public function attachIntent(
        \PDO $db,
        string $uuidOperation,
        string $uuidIntent
    ): void {
        $operation = $this->operations->findByUuid($db, $uuidOperation, true);
        if ($operation === null) {
            throw SifException::notFound('USOC commercial operation not found');
        }

        $current = trim((string) ($operation['UUID_INTENT'] ?? ''));
        if ($current !== '' && $current !== $uuidIntent) {
            throw SifException::conflict(
                'USOC commercial operation already references another Redsys intent'
            );
        }

        if ($current === '') {
            $this->operations->linkIntent($db, $uuidOperation, $uuidIntent);
        }
        if (trim((string) ($operation['UUID_FACTURA'] ?? '')) === '') {
            $this->operations->updateStatus($db, $uuidOperation, 'INTENT_CREATED');
        }
    }

    private function stage(
        \PDO $db,
        array $invoicePayload,
        array $inscription,
        array $course,
        array $context
    ): array {
        $lines = $invoicePayload['lines'] ?? null;
        if (!is_array($lines) || count($lines) !== 1 || !is_array($lines[0])) {
            throw SifException::conflict(
                'USOC commercial staging requires exactly one invoice line'
            );
        }
        $line = $lines[0];

        $sourceInscriptionId = $this->positiveInt(
            $line['source_id'] ?? null,
            'USOC invoice line source_id'
        );
        if (strtoupper(trim((string) ($line['source_type'] ?? ''))) !== 'INSCRIPCIO'
            || $sourceInscriptionId !== (int) $context['inscription_id']
        ) {
            throw SifException::conflict(
                'USOC invoice line does not match the authoritative inscription'
            );
        }

        $totals = $this->requiredArray($invoicePayload, 'totals');
        $gross = $this->money(
            $totals['import_base'] ?? null,
            'USOC invoice gross amount'
        );
        $discount = $this->money(
            $totals['discount'] ?? '0.00',
            'USOC invoice discount amount'
        );
        $net = $this->positiveMoney(
            $totals['total'] ?? null,
            'USOC invoice net amount'
        );
        if ($this->toCents($gross) - $this->toCents($discount) !== $this->toCents($net)) {
            throw SifException::conflict('USOC invoice totals do not reconcile');
        }

        // Before touching any commercial table, compare this leg to the
        // immutable original course quotation: a discount is not a payment
        // from USOC and must never be billed twice.
        $quote = $this->requiredArray($context, 'approved_usoc');
        foreach (['base_amount', 'discount_amount', 'contract_amount',
                    'student_amount', 'entity_amount'] as $field) {
            if (!is_string($quote[$field] ?? null)) {
                throw SifException::conflict('USOC staging lacks approved contract amount ' . $field);
            }
        }
        try {
            $approved = UsocFundedCourseAmounts::split(
                $quote['base_amount'],
                $quote['discount_amount'],
                $quote['student_amount']
            );
        } catch (\InvalidArgumentException $exception) {
            throw SifException::conflict('USOC commercial staging has invalid course discount');
        }
        foreach ($approved as $field => $value) {
            if (($quote[$field] ?? null) !== $value) {
                throw SifException::conflict('USOC commercial amounts differ from frozen quote: ' . $field);
            }
        }
        $contractRef = trim((string) ($quote['contract_ref'] ?? ''));
        $approvalRef = trim((string) ($quote['approval_ref'] ?? ''));
        if ($contractRef === '' || $approvalRef === '') {
            throw SifException::conflict('USOC staging lacks contractual approval evidence');
        }
        $leg = (string) ($context['source_type'] ?? '');
        $expectedLeg = match ($leg) {
            'USOC_ALUMNE' => $approved['student_amount'],
            'USOC_ENTITAT' => $approved['entity_amount'],
            default => throw SifException::conflict('Invalid USOC commercial leg'),
        };
        if (isset($context['student_installment_before'])) {
            $before=$context['student_installment_before'];
            if($leg!=='USOC_ALUMNE'||!is_int($before)||$before<0
                ||$before+$this->toCents($net)>$this->toCents($expectedLeg))
                throw SifException::conflict('USOC installment exceeds student obligation');
            $expectedLeg=$net;
        }
        if ($net !== $expectedLeg || $gross !== $net || $discount !== '0.00') {
            throw SifException::conflict('USOC fiscal leg differs from its approved financing share');
        }
        if ((int) ($quote['price_id'] ?? 0) !== (int) ($course['ID_PREU'] ?? 0)
            || (int) ($quote['price_id'] ?? 0) <= 0
        ) {
            throw SifException::conflict('USOC quote and course price identifiers differ');
        }

        $courseCode = $this->requiredString(
            $inscription['CURS'] ?? null,
            'USOC course code'
        );
        $year = $this->positiveInt($inscription['ANY'] ?? null, 'USOC inscription.ANY');
        $month = $this->requiredString($inscription['MES'] ?? null, 'USOC inscription.MES');
        $edition = $year . '/' . str_pad($month, 2, '0', STR_PAD_LEFT);
        $courseTitle = $this->requiredString(
            $course['NOM_CURS'] ?? $course['TITOL'] ?? null,
            'USOC course title'
        );

        $priceSnapshot = $this->json([
            'source' => 'usoc_authoritative_invoice_payload',
            'leg' => (string) $context['source_type'],
            'id_insc' => (int) $context['inscription_id'],
            'idpag' => (int) $context['idpag'],
            'student_invoice_uuid' => $context['student_invoice_uuid'],
            'course_code' => $courseCode,
            'course_edition' => $edition,
            'gross_amount' => $gross,
            'discount_amount' => $discount,
            'net_amount' => $net,
            ...(isset($context['student_installment_before'])?['student_installment_before'=>$context['student_installment_before']]:[]),
            'approved_contract' => [
                'contract_ref' => $contractRef,
                'approval_ref' => $approvalRef,
                'price_id' => (int) $quote['price_id'],
                'base_amount' => $approved['base_amount'],
                'discount_amount' => $approved['discount_amount'],
                'contract_amount' => $approved['contract_amount'],
                'student_amount' => $approved['student_amount'],
                'entity_amount' => $approved['entity_amount'],
            ],
        ]);
        $taxSnapshot = $this->json([
            'regime' => 'EXEMPT',
            'rate' => '0.00',
            'tax_amount' => '0.00',
            'exemption_reason' => 'E1',
        ]);

        $operation = $this->operations->findByIdempotencyKey(
            $db,
            (string) $context['operation_key'],
            true
        );

        if ($operation === null) {
            CommercialOperationPartyDocumentCapacityGuard::assertParticipantFits(
                $db,
                $this->requiredString($context['participant']['nif'] ?? null, 'participant nif')
            );
            $uuidOperation = $this->uuids->generate();
            try {
                $this->operations->insert($db, [
                    'uuid_operation' => $uuidOperation,
                    'idempotency_key' => (string) $context['operation_key'],
                    'operation_type' => (string) $context['operation_type'],
                    'source_channel' => (string) $context['source_channel'],
                    'source_type' => (string) $context['source_type'],
                    'source_id' => (string) $context['source_id'],
                    'product_type' => 'CURS',
                    'product_code' => $courseCode,
                    'product_edition' => $edition,
                    'classification' => 'BILLABLE',
                    'classification_reason' => (string) $context['classification_reason'],
                    'status' => 'READY_FOR_INVOICE',
                    'currency' => 'EUR',
                    'gross_amount' => $gross,
                    'discount_amount' => $discount,
                    'net_amount' => $net,
                    'price_snapshot_json' => $priceSnapshot,
                    'capacity_snapshot_json' => null,
                    'tax_snapshot_json' => $taxSnapshot,
                    'expires_at' => null,
                    'created_by' => trim((string) ($invoicePayload['created_by'] ?? 'usoc')),
                ]);
                $operation = $this->operations->findByUuid($db, $uuidOperation, true);
            } catch (\PDOException $exception) {
                if ((string) $exception->getCode() !== '23000') {
                    throw $exception;
                }
                $operation = $this->operations->findByIdempotencyKey(
                    $db,
                    (string) $context['operation_key'],
                    true
                );
                if ($operation === null) {
                    throw $exception;
                }
            }
        }

        if ($operation === null) {
            throw new \RuntimeException('USOC commercial operation could not be staged');
        }

        $this->assertOperationMatches(
            $operation,
            $context,
            $courseCode,
            $edition,
            $gross,
            $discount,
            $net,
            $priceSnapshot
        );

        $uuidOperation = (string) $operation['UUID_OPERATION'];
        $this->ensureParty(
            $db,
            $uuidOperation,
            (string) $context['payer_key'],
            'PAYER',
            (array) $context['payer'],
            $courseCode,
            $edition,
            $net,
            $context
        );
        $this->ensureParty(
            $db,
            $uuidOperation,
            (string) $context['participant_key'],
            'PARTICIPANT',
            (array) $context['participant'],
            $courseCode,
            $edition,
            $net,
            $context,
            $inscription
        );

        $uuidLine = $this->ensureLine(
            $db,
            $uuidOperation,
            (string) $context['participant_key'],
            $courseCode,
            $edition,
            $courseTitle,
            $line,
            $context
        );

        $invoicePayload['uuid_operation'] = $uuidOperation;
        $invoicePayload['lines'][0]['uuid_operation_line'] = $uuidLine;

        return $invoicePayload;
    }

    private function ensureParty(
        \PDO $db,
        string $uuidOperation,
        string $partyKey,
        string $role,
        array $party,
        string $courseCode,
        string $edition,
        string $lineAmount,
        array $context,
        ?array $participantSource = null
    ): void {
        $name = $this->requiredString($party['name'] ?? null, 'USOC party name');
        $nif = $this->requiredString($party['nif'] ?? null, 'USOC party NIF');
        $email = trim((string) ($party['email'] ?? ''));
        $partySnapshot = [
            'source' => 'usoc_commercial_staging',
            'leg' => (string) $context['source_type'],
            'id_insc' => (int) $context['inscription_id'],
            'idpag' => (int) $context['idpag'],
            'role' => $role,
        ];
        if ($role === 'PARTICIPANT') {
            if ($participantSource === null) {
                throw SifException::conflict('USOC participant source is missing');
            }
            $partySnapshot = CommercialParticipantDocumentEvidence::freeze(
                $partySnapshot, $participantSource, (int) $context['inscription_id']
            );
        }

        $existing = $this->parties->find($db, $uuidOperation, $partyKey, $role, true);
        if ($existing !== null) {
            if ($role === 'PARTICIPANT') {
                CommercialParticipantDocumentEvidence::assertMatches($existing['SNAPSHOT_JSON'] ?? null, $partySnapshot);
            }
            $existingNif = (string) ($existing['NIF_CIF'] ?? '');
            $documentMatches = $role === 'PARTICIPANT'
                ? $existingNif === $nif
                : $this->canonicalNif($existingNif) === $this->canonicalNif($nif);
            if (!$documentMatches
                || trim((string) ($existing['NOM_RAO'] ?? '')) !== $name
                || trim((string) ($existing['PRODUCT_CODE'] ?? '')) !== $courseCode
                || trim((string) ($existing['PRODUCT_EDITION'] ?? '')) !== $edition
                || !$this->moneyEquals($existing['LINE_AMOUNT'] ?? null, $lineAmount)
            ) {
                throw SifException::conflict(
                    'USOC commercial party conflicts with authoritative payload'
                );
            }
            return;
        }

        $this->parties->insert($db, [
            'uuid_operation' => $uuidOperation,
            'party_key' => $partyKey,
            'party_role' => $role,
            'legacy_person_id' => null,
            'nif_cif' => $nif,
            'nom_rao' => $name,
            'email' => $email === '' ? null : $email,
            'product_code' => $courseCode,
            'product_edition' => $edition,
            'line_amount' => $lineAmount,
            'snapshot_json' => $this->json($partySnapshot),
        ]);
    }

    private function ensureLine(
        \PDO $db,
        string $uuidOperation,
        string $participantKey,
        string $courseCode,
        string $edition,
        string $courseTitle,
        array $invoiceLine,
        array $context
    ): string {
        $gross = $this->money(
            $invoiceLine['import_base'] ?? $invoiceLine['base'] ?? null,
            'USOC line gross amount'
        );
        $discount = $this->money(
            $invoiceLine['discount_amount'] ?? '0.00',
            'USOC line discount amount'
        );
        $net = $this->positiveMoney(
            $invoiceLine['total'] ?? null,
            'USOC line net amount'
        );
        if ($this->toCents($gross) - $this->toCents($discount) !== $this->toCents($net)) {
            throw SifException::conflict('USOC commercial line amounts do not reconcile');
        }

        $existing = $this->lines->findByOperationAndOrder($db, $uuidOperation, 1, true);
        if ($existing !== null) {
            if ((string) ($existing['PRODUCT_TYPE'] ?? '') !== 'CURS'
                || (string) ($existing['PRODUCT_CODE'] ?? '') !== $courseCode
                || (string) ($existing['PRODUCT_EDITION'] ?? '') !== $edition
                || (string) ($existing['PARTICIPANT_PARTY_KEY'] ?? '') !== $participantKey
                || !$this->moneyEquals($existing['GROSS_AMOUNT'] ?? null, $gross)
                || !$this->moneyEquals($existing['DISCOUNT_AMOUNT'] ?? null, $discount)
                || !$this->moneyEquals($existing['NET_AMOUNT'] ?? null, $net)
                || (string) ($existing['PRICE_RULE_VERSION'] ?? '')
                    !== (string) $context['price_rule_version']
            ) {
                throw SifException::conflict(
                    'USOC commercial line conflicts with authoritative payload'
                );
            }
            return (string) $existing['UUID_LINE'];
        }

        $uuidLine = $this->uuids->generate();
        $this->lines->insert($db, [
            'uuid_line' => $uuidLine,
            'uuid_operation' => $uuidOperation,
            'parent_uuid_line' => null,
            'line_type' => 'PRODUCT',
            'order' => 1,
            'product_type' => 'CURS',
            'product_code' => $courseCode,
            'product_edition' => $edition,
            'participant_party_key' => $participantKey,
            'description' => trim((string) ($invoiceLine['concept'] ?? $courseTitle)),
            'quantity' => (string) ($invoiceLine['quantity'] ?? '1.00'),
            'unit_price' => (string) ($invoiceLine['unit_price'] ?? $gross),
            'gross_amount' => $gross,
            'discount_amount' => $discount,
            'net_amount' => $net,
            'tax_regime' => strtoupper(trim((string) ($invoiceLine['iva_regim'] ?? 'EXEMPT'))),
            'tax_rate' => (string) ($invoiceLine['iva_pct'] ?? '0.00'),
            'tax_amount' => (string) ($invoiceLine['iva_import'] ?? '0.00'),
            'exemption_reason' => strtoupper(
                trim((string) ($invoiceLine['exemption_reason'] ?? 'E1'))
            ),
            'price_rule_version' => (string) $context['price_rule_version'],
            'snapshot_json' => $this->json([
                'source_type' => 'INSCRIPCIO',
                'source_id' => (int) $context['inscription_id'],
                'leg' => (string) $context['source_type'],
                'idpag' => (int) $context['idpag'],
                'student_invoice_uuid' => $context['student_invoice_uuid'],
            ]),
            'status' => 'READY_FOR_INVOICE',
        ]);

        return $uuidLine;
    }

    private function assertOperationMatches(
        array $operation,
        array $context,
        string $courseCode,
        string $edition,
        string $gross,
        string $discount,
        string $net,
        string $priceSnapshot
    ): void {
        if ((string) ($operation['IDEMPOTENCY_KEY'] ?? '') !== (string) $context['operation_key']
            || (string) ($operation['OPERATION_TYPE'] ?? '') !== (string) $context['operation_type']
            || (string) ($operation['SOURCE_TYPE'] ?? '') !== (string) $context['source_type']
            || (string) ($operation['SOURCE_ID'] ?? '') !== (string) $context['source_id']
            || (isset($context['student_installment_before'])&&($operation['SOURCE_CHANNEL']??null)!==$context['source_channel'])
            || (string) ($operation['PRODUCT_TYPE'] ?? '') !== 'CURS'
            || (string) ($operation['PRODUCT_CODE'] ?? '') !== $courseCode
            || (string) ($operation['PRODUCT_EDITION'] ?? '') !== $edition
            || (string) ($operation['CURRENCY'] ?? '') !== 'EUR'
            || !$this->moneyEquals($operation['GROSS_AMOUNT'] ?? null, $gross)
            || !$this->moneyEquals($operation['DISCOUNT_AMOUNT'] ?? null, $discount)
            || !$this->moneyEquals($operation['NET_AMOUNT'] ?? null, $net)
            || $this->canonicalJson((string) ($operation['PRICE_SNAPSHOT_JSON'] ?? ''))
                !== $this->canonicalJson($priceSnapshot)
        ) {
            throw SifException::conflict(
                'USOC commercial operation conflicts with authoritative payload'
            );
        }
    }

    private function validatedInscription(array $snapshot): array
    {
        $inscription = $this->requiredArray($snapshot, 'inscription');
        if ((int) ($inscription['TIPUS_DESC'] ?? 0) !== 4
            || (int) ($inscription['VALID_DESC'] ?? 0) !== 1
        ) {
            throw SifException::conflict(
                'USOC commercial staging requires a validated USOC inscription'
            );
        }

        return $inscription;
    }

    private function billingParty(array $invoicePayload): array
    {
        $billing = $this->requiredArray($invoicePayload, 'billing');

        return [
            'name' => $this->requiredString($billing['name'] ?? null, 'USOC billing name'),
            'nif' => $this->requiredString($billing['nif'] ?? null, 'USOC billing NIF'),
            'email' => trim((string) ($billing['email'] ?? '')),
        ];
    }

    private function inscriptionParty(array $inscription): array
    {
        $name = trim(
            (string) ($inscription['NOM'] ?? '')
            . ' '
            . (string) ($inscription['COGNOMS'] ?? '')
        );

        return [
            'name' => $this->requiredString($name, 'USOC participant name'),
            'nif' => $this->requiredString(
                $inscription['DNI'] ?? $inscription['NIF'] ?? null,
                'USOC participant NIF'
            ),
            'email' => trim((string) ($inscription['CORREU'] ?? '')),
        ];
    }

    private function requiredArray(array $data, string $key): array
    {
        $value = $data[$key] ?? null;
        if (!is_array($value)) {
            throw SifException::validation('Missing USOC ' . $key);
        }

        return $value;
    }

    private function positiveInt(mixed $value, string $label): int
    {
        $raw = trim((string) $value);
        if ($raw === '' || !ctype_digit($raw) || (int) $raw <= 0) {
            throw SifException::validation('Invalid ' . $label);
        }

        return (int) $raw;
    }

    private function requiredString(mixed $value, string $label): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            throw SifException::validation('Missing ' . $label);
        }

        return $value;
    }

    private function positiveMoney(mixed $value, string $label): string
    {
        $amount = $this->money($value, $label);
        if ($this->toCents($amount) <= 0) {
            throw SifException::validation('Invalid ' . $label);
        }

        return $amount;
    }

    private function money(mixed $value, string $label): string
    {
        $raw = trim(str_replace(',', '.', (string) $value));
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw)) {
            throw SifException::validation('Invalid ' . $label);
        }

        [$euros, $decimals] = array_pad(explode('.', $raw, 2), 2, '');
        $cents = (int) $euros * 100 + (int) str_pad($decimals, 2, '0');

        return $this->amount($cents);
    }

    private function toCents(string $value): int
    {
        [$euros, $decimals] = array_pad(explode('.', $value, 2), 2, '');

        return (int) $euros * 100 + (int) str_pad($decimals, 2, '0');
    }

    private function amount(int $cents): string
    {
        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function moneyEquals(mixed $left, mixed $right): bool
    {
        try {
            return $this->toCents($this->money($left, 'USOC stored amount'))
                === $this->toCents($this->money($right, 'USOC expected amount'));
        } catch (SifException $exception) {
            return false;
        }
    }

    private function canonicalNif(string $value): string
    {
        return strtoupper((string) preg_replace('/[\s.\-]+/u', '', trim($value)));
    }

    private function json(array $value): string
    {
        return json_encode(
            $value,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    }

    private function canonicalJson(string $json): string
    {
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return $json;
        }

        return json_encode(
            $this->canonicalize($decoded),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    }

    private function canonicalize(array $value): array
    {
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->canonicalize($item);
            }
        }
        if (!$this->isList($value)) {
            ksort($value);
        }

        return $value;
    }

    private function isList(array $value): bool
    {
        $expected = 0;
        foreach (array_keys($value) as $key) {
            if ($key !== $expected) {
                return false;
            }
            $expected++;
        }

        return true;
    }
}


