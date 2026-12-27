<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class UsocIntentSnapshotValidator
{
    public function validateFrozenForEmission(array $snapshot): void
    {
        $payment = $snapshot['payment'] ?? null;
        $inscription = $snapshot['inscription'] ?? null;
        $usoc = $snapshot['usoc'] ?? null;
        if (!is_array($payment) || !is_array($inscription) || !is_array($usoc)) {
            throw SifException::conflict('USOC invoice requires frozen trusted intent components');
        }
        $idpag = $this->positiveInt($payment['idpag'] ?? null, 'payment.idpag');
        $source = $this->positiveInt($inscription['ID'] ?? null, 'inscription.ID');
        if (!is_string($usoc['student_amount'] ?? null)) {
            throw SifException::conflict('USOC frozen student amount is missing');
        }
        $this->validate($snapshot, $idpag, (string) $source, (array_key_exists('student_installment',$snapshot)||isset($payment['uc004_student_collection']))?$this->positiveMoney($payment['amount']??null,'Invalid USOC fraction'):$usoc['student_amount']);
    }

    public function validate(array $snapshot, ?int $idpag, string $sourceId, string $expectedAmount): void
    {
        if ($idpag === null) {
            throw SifException::validation('Redsys USOC payment intent requires IDPAG');
        }

        $inscription = $snapshot['inscription'] ?? null;
        $course = $snapshot['course'] ?? null;
        $payment = $snapshot['payment'] ?? null;
        $usoc = $snapshot['usoc'] ?? null;

        if (!is_array($inscription) || !is_array($course) || !is_array($payment) || !is_array($usoc)) {
            throw SifException::validation(
                'Redsys USOC snapshot requires inscription, course, payment and usoc'
            );
        }

        $inscriptionId = $this->positiveInt(
            $inscription['ID'] ?? $inscription['id'] ?? null,
            'inscription.ID'
        );
        if ((string) $inscriptionId !== ltrim($sourceId, '0')) {
            throw SifException::conflict(
                'Redsys USOC snapshot source does not match inscription ID'
            );
        }

        $inscriptionIdpag = $this->positiveInt(
            $inscription['IDPAG'] ?? $inscription['idpag'] ?? null,
            'inscription.IDPAG'
        );
        $paymentIdpag = $this->positiveInt(
            $payment['idpag'] ?? $payment['IDPAG'] ?? null,
            'payment.idpag'
        );
        if ($inscriptionIdpag !== $idpag || $paymentIdpag !== $idpag) {
            throw SifException::conflict(
                'Redsys USOC snapshot IDPAG does not match payment intent'
            );
        }

        foreach (['ANY', 'MES', 'CURS', 'NOM', 'DNI'] as $field) {
            if (!array_key_exists($field, $inscription)
                || $inscription[$field] === ''
                || $inscription[$field] === null
            ) {
                throw SifException::validation(
                    'Missing Redsys USOC inscription field ' . $field
                );
            }
        }

        if ((int) ($inscription['TIPUS_DESC'] ?? 0) !== 4
            || (int) ($inscription['VALID_DESC'] ?? 0) !== 1
        ) {
            throw SifException::conflict(
                'Redsys USOC snapshot requires validated TIPUS_DESC=4 and VALID_DESC=1'
            );
        }

        if ((int) ($usoc['tipus_desc'] ?? 0) !== 4
            || (int) ($usoc['valid_desc'] ?? 0) !== 1
        ) {
            throw SifException::conflict(
                'Redsys USOC metadata does not match validated inscription state'
            );
        }

        $courseTitle = $course['NOM_CURS'] ?? $course['TITOL'] ?? $course['title'] ?? null;
        if (!is_string($courseTitle) || trim($courseTitle) === '') {
            throw SifException::validation('Redsys USOC snapshot course title is required');
        }

        $paymentAmount = $this->positiveMoney(
            $payment['amount'] ?? $payment['IMPORT'] ?? null,
            'Invalid Redsys USOC snapshot payment amount'
        );
        $studentAmount = $this->positiveMoney(
            $usoc['student_amount'] ?? $usoc['STUDENT_AMOUNT'] ?? null,
            'Invalid Redsys USOC student amount'
        );
        $this->positiveMoney(
            $usoc['entity_amount'] ?? $usoc['ENTITY_AMOUNT'] ?? null,
            'Invalid Redsys USOC entity amount'
        );
        $legacyAmount = $this->positiveMoney(
            $inscription['A_PAGAR'] ?? $inscription['a_pagar'] ?? null,
            'Invalid Redsys USOC legacy A_PAGAR'
        );

        $native=$payment['uc004_student_collection']??null;
        $installment=array_key_exists('student_installment',$snapshot);
        if($native!==null){
            $before=$payment['paid_before']??null;
            $invoice=$payment['before_payment_invoice_uuid']??null;
            if($installment||$native!=='V7'||!is_string($invoice)||!preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$invoice)
                ||$studentAmount!=='10.00'||$legacyAmount!==$studentAmount||($payment['contract_total']??null)!==$studentAmount
                ||!is_string($before)||!preg_match('/^(?:0|[1-9][0-9]*)\.[0-9]{2}$/D',$before)
                ||\Prisma\Sif\Domain\DecimalAmount::cents($before)!==\Prisma\Sif\Domain\DecimalAmount::cents($inscription['PAGAMENT']??'0.00')
                ||\Prisma\Sif\Domain\DecimalAmount::cents($before)+\Prisma\Sif\Domain\DecimalAmount::cents($paymentAmount)>1000
                ||!is_array($snapshot['confirmed_billing']??null)
                ||strtoupper(trim($snapshot['confirmed_billing']['nif']??''))!==strtoupper(trim($inscription['DNI'])))
                throw SifException::conflict('Invalid frozen UC004 USOC collection');
        }
        if($installment){
            $marker=$snapshot['student_installment'];
            $before=$marker['before_cents']??null;
            $amount=\Prisma\Sif\Domain\DecimalAmount::cents($paymentAmount);
            if(!is_array($marker)||($marker['version']??null)!=='UC019A_V1'||!is_int($before)||$before<0
                ||$studentAmount!=='10.00'||$legacyAmount!==$studentAmount||$before+$amount>1000
                ||\Prisma\Sif\Domain\DecimalAmount::cents($inscription['PAGAMENT']??'0.00')!==$before
                ||!is_string($marker['ledger_hash']??null)||!preg_match('/^[a-f0-9]{64}$/D',$marker['ledger_hash'])
                ||!is_array($snapshot['confirmed_billing']??null)
                ||strtoupper(trim($snapshot['confirmed_billing']['nif']??''))!==strtoupper(trim($inscription['DNI'])))
                throw SifException::conflict('Invalid frozen USOC student installment');
        }
        if ($paymentAmount !== $expectedAmount
            || (!$installment&&$native===null&&($studentAmount !== $expectedAmount || $legacyAmount !== $expectedAmount))
        ) {
            throw SifException::conflict(
                'Redsys USOC student amount does not match expected amount'
            );
        }

        // Both a normal USOC affiliate and an entity-financed enrollment
        // may carry TIPUS_DESC=4. Only the explicit WEB classification may
        // authorize a second payer on a frozen bank intent.
        if (($snapshot['usoc_checkout_model'] ?? null) !== UsocCheckoutModelPolicy::ENTITY_FINANCING
            || ($inscription['USOC_PAYMENT_MODEL'] ?? null) !== UsocCheckoutModelPolicy::ENTITY_FINANCING
        ) {
            throw SifException::conflict('USOC funded intent lacks explicit entity-financing classification');
        }

        $contractRef = $usoc['contract_ref'] ?? null;
        if (!is_string($contractRef) || trim($contractRef) === ''
            || strlen($contractRef) > 180
        ) {
            throw SifException::conflict('USOC funded intent lacks a contractual pricing reference');
        }
        $approvalRef = $usoc['approval_ref'] ?? null;
        if (!is_string($approvalRef) || trim($approvalRef) === ''
            || strlen($approvalRef) > 180
        ) {
            throw SifException::conflict('USOC funded intent has no approved commercial price evidence');
        }
        $priceId = $this->positiveInt($course['ID_PREU'] ?? null, 'course.ID_PREU');
        if ($priceId !== $this->positiveInt($usoc['price_id'] ?? null, 'usoc.price_id')) {
            throw SifException::conflict('USOC frozen pricing belongs to another course price');
        }

        foreach (['base_amount', 'discount_amount', 'contract_amount',
                    'student_amount', 'entity_amount'] as $field) {
            if (!is_string($usoc[$field] ?? null)) {
                throw SifException::conflict('USOC funded intent lacks exact frozen amount ' . $field);
            }
        }
        try {
            $approved = UsocFundedCourseAmounts::split(
                $usoc['base_amount'],
                $usoc['discount_amount'],
                $usoc['student_amount']
            );
        } catch (\InvalidArgumentException $exception) {
            throw SifException::conflict('USOC funded intent has invalid contractual amounts');
        }
        foreach (['base_amount', 'discount_amount', 'contract_amount',
                    'student_amount', 'entity_amount'] as $field) {
            if ($approved[$field] !== $usoc[$field]) {
                throw SifException::conflict('USOC frozen pricing does not reconcile: ' . $field);
            }
        }
    }

    private function positiveInt(mixed $value, string $field): int
    {
        if (!is_int($value) && !is_string($value)) {
            throw SifException::validation('Invalid Redsys USOC ' . $field);
        }
        $normalized = trim((string) $value);
        $digits = ltrim($normalized, '0');
        $maximum = (string) PHP_INT_MAX;
        // Check the decimal text before casting: PHP saturates overflowing
        // strings, which could make distinct enrollment/payment IDs compare equal.
        if ($normalized === '' || !ctype_digit($normalized) || $digits === ''
            || strlen($digits) > strlen($maximum)
            || (strlen($digits) === strlen($maximum) && strcmp($digits, $maximum) > 0)) {
            throw SifException::validation('Invalid Redsys USOC ' . $field);
        }

        return (int) $normalized;
    }

    private function positiveMoney(mixed $value, string $message): string
    {
        $raw = trim(str_replace(',', '.', (string) $value));
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw)) {
            throw SifException::validation($message);
        }

        [$euros, $decimals] = array_pad(explode('.', $raw, 2), 2, '');
        $cents = (int) $euros * 100 + (int) str_pad($decimals, 2, '0');
        if ($cents <= 0) {
            throw SifException::validation($message);
        }

        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}

