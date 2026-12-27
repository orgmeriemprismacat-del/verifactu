<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;

final class BankReceiptPaymentService
{
    public function __construct(
        private ManualPaymentInvoiceRepository $invoices,
        private PaymentService $payments
    ) {
    }

    /** Resolve the exact native bank allocation selectors without writing.
     * The edition adapter uses the original fiscal UUIDs, not client IDPAG. */
    public function invoiceScope(\PDO $db,array $input):array
    {
        $raw=$input['allocations']??null;
        if(!is_array($raw)||$raw===[]||count($raw)>200)
            throw SifException::validation('Bank receipt requires bounded invoice allocations');
        $scope=[];
        foreach($raw as $index=>$allocation) {
            if(!is_array($allocation)) throw SifException::validation('Invalid bank receipt allocation');
            $invoice=$this->resolveInvoice($db,$allocation);
            $scope[$index]=strtolower((string)($invoice['UUID_FACTURA']??''));
            if($scope[$index]==='') throw SifException::conflict('Resolved bank receipt invoice has no UUID');
        }
        return $scope;
    }

    public function register(\PDO $db, array $input, ?array $frozenScope=null,?\PDO $web=null): array
    {
        $type = $this->receiptType($input['external_receipt_type'] ?? null);
        $receiptId = $this->requiredString(
            $input,
            ['external_receipt_id', 'receipt_id'],
            'external receipt id'
        );
        // This is a persisted external fact, not only an idempotency key.
        // The global claim table stores RECEIPT_VALUE as VARCHAR(120).
        if (mb_strlen($receiptId, 'UTF-8') > 120) {
            throw SifException::validation(
                'External receipt id exceeds the persisted global claim limit'
            );
        }
        $amount = $this->money(
            $input['amount'] ?? $input['import'] ?? null,
            'bank receipt amount'
        );
        $movementDate = $this->requiredString(
            $input,
            ['movement_date', 'data_pag', 'dataPag'],
            'movement_date'
        );
        $bank = $this->optionalString($input, ['bank', 'banc']);
        $createdBy = $this->requiredString(
            $input,
            ['created_by', 'user', 'usuari'],
            'created_by'
        );

        $rawAllocations = $input['allocations'] ?? null;
        if (!is_array($rawAllocations) || $rawAllocations === []) {
            throw SifException::validation(
                'Bank receipt requires at least one invoice allocation'
            );
        }

        $allocations = [];
        $invoiceNumbers = [];
        $seenInvoices = [];
        $multiline=[];

        foreach ($rawAllocations as $index => $allocation) {
            if (!is_array($allocation)) {
                throw SifException::validation(
                    'Invalid bank receipt allocation ' . $index
                );
            }

            $invoice = $this->resolveInvoice($db, $allocation,$frozenScope!==null);
            $uuidFactura = trim((string) ($invoice['UUID_FACTURA'] ?? ''));
            if ($uuidFactura === '') {
                throw SifException::conflict(
                    'Resolved bank receipt invoice has no UUID'
                );
            }
            if ($frozenScope!==null && ($frozenScope[$index]??null)!==strtolower($uuidFactura))
                throw SifException::conflict('Original bank receipt invoice selection changed');
            // Generic bank posting has no per-enrollment ownership ledger.
            if(\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($db,$uuidFactura)!==null)$multiline[]=$uuidFactura;
            else (new SharedManualPaymentAttributionGuard())->assertGenericRouteAllowed($db, $uuidFactura);
            if (isset($seenInvoices[$uuidFactura])) {
                throw SifException::validation(
                    'Bank receipt invoice may appear only once'
                );
            }
            $seenInvoices[$uuidFactura] = true;

            $allocationAmount = $this->money(
                $allocation['amount'] ?? $allocation['import'] ?? null,
                'bank receipt allocation amount'
            );
            $allocations[] = [
                'uuid_factura' => $uuidFactura,
                'amount' => $allocationAmount,
                'allocation_type' => 'INVOICE_PAYMENT',
            ];
            $invoiceNumbers[] = (string) ($invoice['NUM_VISIBLE'] ?? '');
        }

        if ($frozenScope!==null && count($frozenScope)!==count($allocations))
            throw SifException::conflict('Original bank receipt invoice allocation count changed');
        $payload = [
            'idempotency_key' => $this->idempotencyKey($type, $receiptId),
            'movement_type' => 'CHARGE',
            'method' => 'TRANSFERENCIA',
            'source_channel' => 'INTRANET',
            'amount' => $amount,
            'movement_date' => $movementDate,
            'created_by' => $createdBy,
            'allocations' => $allocations,
        ];

        if ($bank !== null) {
            $payload['bank'] = $bank;
        }
        if ($type === 'BANK_REFERENCE') {
            $payload['reference'] = $receiptId;
        } else {
            $payload['provider_ref'] = $receiptId;
        }

        $notes = $this->optionalString($input, ['notes', 'obs', 'observations']);
        if ($notes !== null) {
            $payload['notes'] = $notes;
        }

        if($multiline!==[]){
            if(count($allocations)!==count($multiline)||$frozenScope===null||$web===null)
                throw SifException::conflict('UC004 receipt requires its exclusively authorized bank allocations');
            sort($multiline,SORT_STRING);
            $result=count($multiline)===1
                ? Uc004MultilinePaymentOwner::charge($db,$this->payments,$payload,null,$web)
                : Uc004MultilinePaymentOwner::registerBankCharge($db,$this->payments,$payload,$web);
            $result['uc004_multiline_projection']=count($multiline)===1?$multiline[0]:$multiline;
        }else $result = $db->inTransaction()
            ? $this->payments->registerPaymentInTransaction($db, $payload)
            : $this->payments->registerPayment($payload);
        $result['payment_idempotency_key'] = $payload['idempotency_key'];
        $result['external_receipt_type'] = $type;
        $result['external_receipt_id'] = $receiptId;
        $result['allocation_count'] = count($allocations);
        $result['invoice_numbers'] = $invoiceNumbers;

        return $result;
    }

    /**
     * Explicit approved PACK/GRUP multi-invoice entrypoint, not the generic
     * back-office form. Caller must supply an authenticated accounting
     * resolver; receipt fields alone do not prove fund ownership.
     *
     * Requires feature gate in ManualSharedExistingInvoicePaymentService.
     * The original register() remains unchanged for legacy single receipts.
     */
    public function registerVerifiedShared(
        \PDO $db,
        array $verifiedReceipt,
        callable $approvedAccountingDistribution
    ): array {
        return (new ManualSharedExistingInvoicePaymentService($this->payments))
            ->register($db, $verifiedReceipt, $approvedAccountingDistribution);
    }

    /**
     * Transfer/manual receipt distributed by fiscal enrollment ID.
     * Payer resolver reads the existing authenticated receipt source;
     * it is not a new per-receipt accounting approval step.
     */
    public function registerOrderedShared(
        \PDO $db, array $receipt, callable $receiptPayerSource
    ): array {
        return (new ManualSharedExistingInvoicePaymentService($this->payments))
            ->registerInEnrollmentOrder($db, $receipt, $receiptPayerSource);
    }

    private function resolveInvoice(\PDO $db, array $allocation,bool $forUpdate=false): array
    {
        $uuid = trim((string) ($allocation['uuid_factura'] ?? ''));
        $number = trim((string) (
            $allocation['num_visible']
            ?? $allocation['invoice_number']
            ?? $allocation['num_fact']
            ?? ''
        ));

        if (($uuid === '') === ($number === '')) {
            throw SifException::validation(
                'Bank receipt allocation requires exactly one invoice identifier'
            );
        }

        $invoice = $uuid !== ''
            ? $this->invoices->findByUuid($db, $uuid,$forUpdate)
            : $this->invoices->findByNumVisible($db, $number,$forUpdate);

        if ($invoice === null) {
            throw SifException::validation(
                'SIF invoice not found for bank receipt allocation'
            );
        }

        return $invoice;
    }

    private function receiptType(mixed $value): string
    {
        $type = strtoupper(trim((string) $value));
        if (!in_array($type, ['BANK_REFERENCE', 'PROVIDER_REF'], true)) {
            throw SifException::validation(
                'Bank receipt type must be BANK_REFERENCE or PROVIDER_REF'
            );
        }

        return $type;
    }

    private function idempotencyKey(string $type, string $receiptId): string
    {
        $key = 'BANK_RECEIPT|' . $type . ':' . trim($receiptId);
        if (mb_strlen($key, 'UTF-8') <= 120) {
            return $key;
        }

        return 'BANK_RECEIPT|HASH:' . hash('sha256', $key);
    }

    private function money(mixed $value, string $label): string
    {
        if (!is_int($value) && !is_float($value) && !is_string($value)) {
            throw SifException::validation('Invalid ' . $label);
        }

        $raw = trim(str_replace(',', '.', (string) $value));
        if (preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw) !== 1) {
            throw SifException::validation('Invalid ' . $label);
        }

        [$euros, $decimals] = array_pad(explode('.', $raw, 2), 2, '');
        $cents = (int) $euros * 100 + (int) str_pad($decimals, 2, '0');
        if ($cents <= 0) {
            throw SifException::validation('Invalid ' . $label);
        }

        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function requiredString(
        array $input,
        array $keys,
        string $label
    ): string {
        $value = $this->optionalString($input, $keys);
        if ($value === null) {
            throw SifException::validation('Missing ' . $label);
        }

        return $value;
    }

    private function optionalString(array $input, array $keys): ?string
    {
        foreach ($keys as $key) {
            if (!array_key_exists($key, $input)) {
                continue;
            }
            $value = trim((string) $input[$key]);
            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }
}
