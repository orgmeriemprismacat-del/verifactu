<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\LegacyUsocSnapshotRepository;
use Prisma\Sif\Repository\UsocFinancingCaseRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

final class RedsysUsocInvoiceService implements RedsysIntentHandler
{
    public function __construct(
        private RedsysNotificationRepository $notifications,
        private LegacyUsocSnapshotRepository $legacySnapshots,
        private LegacyUsocInvoicePayloadBuilder $legacyPayloads,
        private RedsysInvoicePayloadBuilder $redsysPayloads,
        private InvoiceService $invoices,
        ?UsocFinancingCaseRepository $cases = null,
        ?UsocCommercialStager $commercialStager = null,
        ?RedsysPaymentIntentRepository $intents = null,
        private ?NovicePromotionUsocPostcommit $novicePostcommit = null
    ) {
        $this->cases = $cases ?? new UsocFinancingCaseRepository(new UuidGenerator());
        $this->commercialStager = $commercialStager
            ?? new UsocCommercialStager(new UuidGenerator());
        $this->intents = $intents ?? new RedsysPaymentIntentRepository();
    }

    private UsocFinancingCaseRepository $cases;
    private UsocCommercialStager $commercialStager;
    private RedsysPaymentIntentRepository $intents;

    public function sourceType(): string
    {
        return 'USOC_ALUMNE';
    }

    public function issueFromIntentSnapshot(\PDO $sifDb, string $dsOrder, array $snapshot): array
    {
        if(isset($snapshot['payment']['uc004_student_collection']))
            return $this->collectMultilineStudent($sifDb,$dsOrder,$snapshot);
        if(array_key_exists('student_installment',$snapshot)){
            $result=$this->invoices->issueRedsysUsocStudentInstallment($sifDb,$dsOrder,$snapshot,$this->redsysPayloads);
            if(($result['student_ledger']['pending']??null)==='0.00'){
                $case=$this->cases->findByInscriptionAndIdpag($sifDb,(int)$snapshot['inscription']['ID'],(int)$snapshot['payment']['idpag']);
                if(!$case)throw SifException::conflict('Fully paid USOC installment lacks financing case');
                $result['usoc_case']=$case;
                return $this->afterCommittedStudentInvoice($sifDb,$result);
            }
            return $result;
        }
        // Never allow an older, whole-share order to sidestep an established
        // partial owner (including a manual-first mixed ledger).
        if(ManualUsocStudentInstallment::familyExists($sifDb,(int)($snapshot['inscription']['ID']??0),(int)($snapshot['payment']['idpag']??0)))
            throw SifException::conflict('USOC student installment owner already established');
        $entityAmount = $this->positiveMoney(
            $snapshot['usoc']['entity_amount'] ?? null,
            'Invalid Redsys USOC entity amount snapshot'
        );

        // The worker must not accept an old or tampered funded-course intent.
        // Check before the first commercial/fiscal write, not only at checkout.
        (new UsocIntentSnapshotValidator())->validateFrozenForEmission($snapshot);
        $basePayload = $this->legacyPayloads->buildStudentPayload($snapshot);
        $basePayload = $this->stageStudentPayload(
            $sifDb,
            $dsOrder,
            $snapshot,
            $basePayload
        );
        $payload = $this->redsysPayloads->buildFromValidatedNotification(
            $sifDb,
            $dsOrder,
            $basePayload
        );
        $result = $this->invoices->issueInvoice($payload);
        $inscriptionId = (int) ($snapshot['inscription']['ID'] ?? 0);
        $studentAmount = $this->positiveMoney(
            $payload['payment']['amount'] ?? null,
            'Invalid Redsys USOC student payment amount'
        );
        $case = $this->cases->recordStudentInvoice(
            $sifDb,
            $inscriptionId,
            (int) ($payload['payment']['idpag'] ?? 0),
            (string) $result['uuid_factura'],
            $studentAmount,
            $entityAmount,
            $dsOrder
        );
        $result['usoc_case'] = $case;
        $result['entity_invoice_pending'] = [
            'source_type' => 'USOC_ENTITAT',
            'requires_explicit_billing' => true,
            'entity_amount' => $entityAmount,
            'student_invoice_uuid' => $result['uuid_factura'],
            'idpag' => $payload['payment']['idpag'] ?? null,
            'id_insc' => (int) ($snapshot['inscription']['ID'] ?? 0),
        ];

        return $this->afterCommittedStudentInvoice($sifDb, $result);
    }

    /** Original signed student bank leg settles the existing native F1,
     * without issuing a second student invoice or touching an entity line. */
    private function collectMultilineStudent(\PDO $db,string $order,array $snapshot):array
    {
        (new UsocIntentSnapshotValidator())->validateFrozenForEmission($snapshot);
        $p=$snapshot['payment'];$id=(int)$snapshot['inscription']['ID'];$idpag=(int)$p['idpag'];
        $invoice=$p['before_payment_invoice_uuid'];
        $notification=$this->validatedNotification($db,$order);
        if($this->idpag($notification)!==$idpag||$this->amount($notification)!==$p['amount'])
            throw SifException::conflict('UC004 USOC notification differs from frozen student charge');
        $runner=new \Prisma\Sif\Database\TransactionRunner($db);
        $payments=new PaymentService($runner,new PaymentPayloadValidator(),
            new \Prisma\Sif\Repository\PaymentRepository(new UuidGenerator(),new \Prisma\Sif\Domain\PaymentStatusCalculator()));
        $result=$payments->registerMultilineCourseCharge([
            'idempotency_key'=>'PAYMENT|REDSYS|ORDER:'.$order,'movement_type'=>'CHARGE','method'=>'REDSYS',
            'source_channel'=>'REDSYS','amount'=>$p['amount'],'movement_date'=>(new ConfirmedRedsysReceiptDate())->fromNotification($notification)
                ??(string)$notification['CREATED_AT'],'provider_ref'=>$order,'ds_order'=>$order,'idpag'=>$idpag,'inscription_id'=>$id,
            'allocations'=>[['uuid_factura'=>$invoice,'amount'=>$p['amount'],'allocation_type'=>'INVOICE_PAYMENT']]
        ],static function(\PDO $tx)use($invoice,$id,$snapshot):void{
            $account=(new \Prisma\Sif\Repository\Uc004MultilineEconomicJournal())->account($tx,$invoice);
            $proof=Uc004MultilineUsocQuota::assertCardBinding($tx,$account,$id,$snapshot);
            Uc004MultilineUsocQuota::reconcileApproved($tx,$account,$proof);
        });
        $header=InvoicePaymentLinkService::one($db,'SELECT NUM_VISIBLE FROM factura WHERE UUID_FACTURA=?',[$invoice]);
        $result+=['uuid_factura'=>$invoice,'num_visible'=>$header['NUM_VISIBLE'],'fiscal_payment_type'=>'INVOICE_COLLECTION',
            'invoice_allocations'=>[['uuid_factura'=>$invoice,'amount'=>$p['amount'],'fiscal_type'=>'INVOICE_COLLECTION']]];
        $case=$this->cases->findByInscriptionAndIdpag($db,$id,$idpag);
        if($case!==null){
            $result['usoc_case']=$case;
            $result['entity_invoice_pending']=['source_type'=>'USOC_ENTITAT','requires_explicit_billing'=>true,
                'entity_amount'=>$snapshot['usoc']['entity_amount'],'student_invoice_uuid'=>$invoice,'idpag'=>$idpag,'id_insc'=>$id];
            return $this->afterCommittedStudentInvoice($db,$result);
        }
        return $result;
    }

    public function issueStudentFromValidatedNotification(
        \PDO $sifDb,
        \PDO $legacyDb,
        string $dsOrder,
        mixed $usocAmount,
        int $inscriptionId
    ): array {
        $usocAmount = $this->usocAmount($usocAmount);
        $notification = $this->validatedNotification($sifDb, $dsOrder);
        $idpag = $this->idpag($notification);
        $studentAmount = $this->amount($notification);

        $snapshot = $this->legacySnapshots->loadByIdpag(
            $legacyDb,
            $idpag,
            $studentAmount,
            $usocAmount,
            $inscriptionId
        );
        // The worker must not accept an old or tampered funded-course intent.
        // Check before the first commercial/fiscal write, not only at checkout.
        (new UsocIntentSnapshotValidator())->validateFrozenForEmission($snapshot);
        $basePayload = $this->legacyPayloads->buildStudentPayload($snapshot);
        $basePayload = $this->stageStudentPayload(
            $sifDb,
            $dsOrder,
            $snapshot,
            $basePayload
        );
        $payload = $this->redsysPayloads->buildFromValidatedNotification(
            $sifDb,
            $dsOrder,
            $basePayload
        );
        $result = $this->invoices->issueInvoice($payload);
        $case = $this->cases->recordStudentInvoice(
            $sifDb,
            (int) $snapshot['inscription']['ID'],
            $idpag,
            (string) $result['uuid_factura'],
            $studentAmount,
            (string) ($snapshot['usoc']['entity_amount'] ?? $usocAmount),
            $dsOrder
        );
        $result['usoc_case'] = $case;
        $result['legacy_sync'] = [
            'relations' => $payload['relations'] ?? [],
            'estat_cobrament' => isset($payload['payment']) ? 'PAID' : 'PENDING',
        ];
        $result['entity_invoice_pending'] = [
            'source_type' => 'USOC_ENTITAT',
            'requires_explicit_billing' => true,
            'entity_amount' => $snapshot['usoc']['entity_amount'] ?? $usocAmount,
            'student_invoice_uuid' => $result['uuid_factura'],
            'idpag' => $idpag,
            'id_insc' => (int) $snapshot['inscription']['ID'],
        ];

        return $this->afterCommittedStudentInvoice($sifDb, $result);
    }

    private function afterCommittedStudentInvoice(\PDO $db, array $result): array
    {
        if ($this->novicePostcommit === null) return $result;
        // Both the fiscal result and financing case are already durable.
        // A promotion failure is reported separately and never retries cash.
        return $result + $this->novicePostcommit->afterCommit($db, $result['usoc_case'] ?? []);
    }

    private function stageStudentPayload(
        \PDO $sifDb,
        string $dsOrder,
        array $snapshot,
        array $payload
    ): array {
        $ownsTransaction = !$sifDb->inTransaction();
        if ($ownsTransaction) {
            $sifDb->beginTransaction();
        }

        try {
            $payload = $this->commercialStager->stageStudent(
                $sifDb,
                $snapshot,
                $payload
            );

            $intent = $this->intents->findByDsOrder($sifDb, $dsOrder, true);
            if ($intent !== null) {
                if (strtoupper(trim((string) ($intent['SOURCE_TYPE'] ?? ''))) !== 'USOC_ALUMNE') {
                    throw SifException::conflict(
                        'Redsys intent does not belong to the USOC student leg'
                    );
                }

                $intentIdpag = $intent['IDPAG'] === null
                    ? null
                    : (int) $intent['IDPAG'];
                $payloadIdpag = (int) (
                    $snapshot['payment']['idpag']
                        ?? $snapshot['inscription']['IDPAG']
                        ?? 0
                );
                if ($intentIdpag !== $payloadIdpag) {
                    throw SifException::conflict(
                        'Redsys USOC intent IDPAG does not match authoritative snapshot'
                    );
                }

                // Binding an unrelated intent would let a validated callback
                // pay a different fiscal amount while reusing this USOC
                // commercial obligation. Compare server-derived totals before
                // linking the intent to the operation.
                $invoiceAmount = $payload['totals']['total'] ?? null;
                $expectedAmount = $intent['EXPECTED_AMOUNT'] ?? null;
                $this->assertMatchingIntentMoney(
                    $invoiceAmount,
                    $expectedAmount,
                    (string) ($intent['CURRENCY'] ?? '')
                );

                $this->commercialStager->attachIntent(
                    $sifDb,
                    (string) $payload['uuid_operation'],
                    (string) $intent['UUID_INTENT']
                );
            }

            if ($ownsTransaction) {
                $sifDb->commit();
            }

            return $payload;
        } catch (\Throwable $exception) {
            if ($ownsTransaction && $sifDb->inTransaction()) {
                $sifDb->rollBack();
            }
            throw $exception;
        }
    }

    private function validatedNotification(\PDO $sifDb, string $dsOrder): array
    {
        $notification = $this->notifications->findByDsOrder($sifDb, $dsOrder);
        if ($notification === null) {
            throw SifException::validation('Redsys notification not found');
        }

        if ((string) $notification['STATUS'] !== 'VALIDATED') {
            throw SifException::conflict('Redsys notification is not validated');
        }

        return $notification;
    }

    private function idpag(array $notification): int
    {
        if (!array_key_exists('IDPAG', $notification) || $notification['IDPAG'] === null || $notification['IDPAG'] === '') {
            throw SifException::validation('Validated Redsys USOC notification requires IDPAG');
        }

        $idpag = (int) $notification['IDPAG'];
        if ($idpag <= 0) {
            throw SifException::validation('Invalid Redsys USOC IDPAG');
        }

        return $idpag;
    }

    private function amount(array $notification): string
    {
        return $this->positiveMoney(
            $notification['IMPORT'] ?? null,
            'Invalid Redsys USOC student amount'
        );
    }

    private function usocAmount(mixed $value): string
    {
        return $this->positiveMoney($value, 'Invalid USOC entity amount');
    }

    /** Exact student fiscal total must match the signed intent amount. */
    private function assertMatchingIntentMoney(
        mixed $invoiceAmount,
        mixed $expectedAmount,
        string $currency
    ): void {
        $conflict = 'Redsys USOC intent amount/currency does not match student invoice';
        if ((!is_string($invoiceAmount) && !is_int($invoiceAmount))
            || (!is_string($expectedAmount) && !is_int($expectedAmount))) {
            throw SifException::conflict($conflict);
        }
        try {
            $invoiceCents = DecimalAmount::cents($invoiceAmount);
            $expectedCents = DecimalAmount::cents($expectedAmount);
        } catch (\InvalidArgumentException $exception) {
            throw SifException::conflict($conflict);
        }
        if ($invoiceCents <= 0 || $invoiceCents !== $expectedCents
            || strtoupper(trim($currency)) !== 'EUR') {
            throw SifException::conflict($conflict);
        }
    }

    private function positiveMoney(mixed $value, string $message): string
    {
        if (!is_string($value) && !is_int($value)) {
            throw SifException::validation($message . ': exact cents required');
        }
        try {
            $cents = DecimalAmount::cents($value);
        } catch (\InvalidArgumentException $exception) {
            throw SifException::validation($message . ': exact cents required');
        }
        if ($cents <= 0) {
            throw SifException::validation($message);
        }
        return DecimalAmount::format($cents);
    }
}

