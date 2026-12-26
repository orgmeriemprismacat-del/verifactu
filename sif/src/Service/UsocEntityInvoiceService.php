<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyUsocSnapshotRepository;
use Prisma\Sif\Repository\UsocStudentInvoiceLinkRepository;
use Prisma\Sif\Repository\UsocFinancingCaseRepository;

final class UsocEntityInvoiceService
{
    public function __construct(
        private LegacyUsocSnapshotRepository $legacySnapshots,
        private LegacyUsocInvoicePayloadBuilder $payloads,
        private InvoiceService $invoices,
        private UsocStudentInvoiceLinkRepository $studentInvoices,
        ?UsocFinancingCaseRepository $cases = null,
        ?UsocCommercialStager $commercialStager = null
    ) {
        $this->cases = $cases ?? new UsocFinancingCaseRepository(new UuidGenerator());
        $this->commercialStager = $commercialStager
            ?? new UsocCommercialStager(new UuidGenerator());
    }

    private UsocFinancingCaseRepository $cases;
    private UsocCommercialStager $commercialStager;

    public function issueEntityFromExplicitInput(\PDO $sifDb, \PDO $legacyDb, array $input, ?callable $beforeCommit = null): array
    {
        $this->assertExplicitEntityInput($input);
        $idpag = $this->positiveInt($input['idpag'], 'Invalid USOC IDPAG');
        $inscriptionId = $this->positiveInt($input['id_insc'], 'Invalid USOC inscription ID');
        $result=CourseCancellationIngressFence::withCurrentEnrollment($sifDb,$legacyDb,$inscriptionId,$idpag,
            fn():array=>$this->issueOwned($sifDb,$legacyDb,$input,$inscriptionId,$idpag,$beforeCommit));
        // Fiscal issuance/case binding already committed and the original
        // edition exclusion released. Never report issuance failed if
        // invitation publication is not yet possible.
        if(InvoicePaymentLinkRuntime::enabled()&&!$sifDb->inTransaction()){
            try{$result['invoice_payment_link']=(new InvoicePaymentLinkService())->publishAfterIssue($sifDb,$legacyDb,(string)$result['uuid_factura'],(string)($input['created_by']??'USOC_ENTITY'));}
            catch(\Throwable $e){$result['invoice_payment_link']=['state'=>'REVIEW_REQUIRED'];error_log('USOC entity link postcommit review '.get_class($e));}
        }
        return $result;
    }

    private function issueOwned(\PDO $sifDb,\PDO $legacyDb,array $input,int $inscriptionId,int $idpag,?callable $beforeCommit):array
    {
        $studentAmount = $this->positiveMoney($input['student_amount'], 'Invalid USOC student amount');
        $entityAmount = $this->positiveMoney($input['amount'], 'Invalid USOC entity amount');

        $this->cases->requireForEntityInvoice(
            $sifDb,
            $inscriptionId,
            $idpag,
            (string) $input['student_invoice_uuid'],
            $studentAmount,
            $entityAmount
        );

        $snapshot = $this->legacySnapshots->loadByIdpag($legacyDb, $idpag, $studentAmount, $entityAmount, $inscriptionId);
        $this->studentInvoices->assertMatches(
            $sifDb,
            (string) $input['student_invoice_uuid'],
            $inscriptionId,
            $idpag,
            $studentAmount
        );
        $payload = $this->payloads->buildEntityPayload($snapshot, $input);
        $payload = $this->stageEntityPayload(
            $sifDb,
            $snapshot,
            $payload,
            $input
        );
        // Bind the case and the optional authenticated workspace acknowledgement
        // inside the issuer's transaction, including an exact idempotent replay.
        // A failed binding must never leave a new unowned fiscal document.
        $case = null;
        $result = $this->invoices->issueInvoice($payload,
            function (\PDO $tx, array $issued) use ($input,$inscriptionId,$idpag,$studentAmount,$entityAmount,$beforeCommit,&$case): void {
                $this->cases->requireForEntityInvoice($tx,$inscriptionId,$idpag,
                    (string)$input['student_invoice_uuid'],$studentAmount,$entityAmount);
                $this->studentInvoices->assertMatches($tx,(string)$input['student_invoice_uuid'],
                    $inscriptionId,$idpag,$studentAmount);
                $case = $this->cases->recordEntityInvoice($tx,$inscriptionId,$idpag,
                    (string)$input['student_invoice_uuid'],(string)$issued['uuid_factura'],
                    $studentAmount,$entityAmount,
                    (string)($input['correlation_id'] ?? ('USOC|ID_INSC:' . $inscriptionId)));
                if($beforeCommit!==null)$beforeCommit($tx,$issued,$case);
            });
        if($case===null)throw SifException::conflict('USOC entity invoice has no committed case binding');
        $result['usoc_case'] = $case;
        $result['payment_registered'] = false;
        $result['student_invoice_uuid'] = (string) $input['student_invoice_uuid'];

        return $result;
    }

    private function stageEntityPayload(
        \PDO $sifDb,
        array $snapshot,
        array $payload,
        array $input
    ): array {
        $ownsTransaction = !$sifDb->inTransaction();
        if ($ownsTransaction) {
            $sifDb->beginTransaction();
        }

        try {
            $payload = $this->commercialStager->stageEntity(
                $sifDb,
                $snapshot,
                $payload,
                $input
            );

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

    private function assertExplicitEntityInput(array $input): void
    {
        foreach (['idpag', 'id_insc', 'student_amount', 'amount', 'student_invoice_uuid', 'billing'] as $field) {
            if (!array_key_exists($field, $input) || $input[$field] === '') {
                throw SifException::validation("Missing USOC entity field {$field}");
            }
        }

        if (!is_array($input['billing'])) {
            throw SifException::validation('Missing USOC entity field billing');
        }

        foreach (['name', 'nif'] as $field) {
            if (!array_key_exists($field, $input['billing']) || trim((string) $input['billing'][$field]) === '') {
                throw SifException::validation("Missing USOC billing.{$field}");
            }
        }

        if (trim((string) $input['student_invoice_uuid']) === '') {
            throw SifException::validation('Missing USOC entity field student_invoice_uuid');
        }
    }

    private function positiveInt(mixed $value, string $message): int
    {
        if (!is_int($value) && !is_string($value)) {
            throw SifException::validation($message);
        }

        $text = trim((string) $value);
        if (preg_match('/^[1-9][0-9]*$/D', $text) !== 1
            || (string) (int) $text !== $text) {
            throw SifException::validation($message);
        }

        return (int) $text;
    }

    private function positiveMoney(mixed $value, string $message): string
    {
        // DEC-SIF-2026-10-12: reject lossy inputs before staging or issuing.
        // DecimalAmount also supports historical floats; this boundary does not.
        if (!is_int($value) && !is_string($value)) {
            throw SifException::validation($message);
        }

        try {
            $cents = DecimalAmount::cents($value);
        } catch (\InvalidArgumentException) {
            throw SifException::validation($message);
        }
        if ($cents <= 0) {
            throw SifException::validation($message);
        }

        return DecimalAmount::format($cents);
    }
}
