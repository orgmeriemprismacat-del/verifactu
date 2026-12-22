<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Bridge from the authenticated INTRANET transfer capture to the existing
 * ordered SIF settlement. The actor records who the transfer says paid.
 * This is an operator declaration, NOT certified bank ownership.
 *
 * The audit gateway must start the transaction: capture and CHARGE commit
 * together, or both roll back. Neither allocation nor ownership comes from UI.
 */
final class ManualSharedIntranetReceiptAdapter
{
    public function __construct(private BankReceiptPaymentService $bank)
    {
    }

    public function register(\PDO $db, array $receipt, array $actor): array
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('Shared intranet receipt requires an audited transaction');
        }
        $allowedFields = [
            'action', 'source_type', 'uuid_operation', 'idpag',
            'external_receipt_type', 'external_receipt_id',
            'amount', 'movement_date', 'invoice_uuids', 'recorded_payer', 'bank',
        ];
        if (array_diff(array_keys($receipt), $allowedFields) !== []) {
            throw SifException::validation('Unrecognized or browser-controlled shared receipt field');
        }
        $invoiceUuids = $receipt['invoice_uuids'] ?? null;
        if (!is_array($invoiceUuids) || $invoiceUuids === []
            || count($invoiceUuids) > 50
            || array_keys($invoiceUuids) !== range(0, count($invoiceUuids) - 1)) {
            throw SifException::validation('Shared receipt must select 1 to 50 fiscal invoices');
        }
        $source = $this->string($receipt, 'source_type', 8);
        $operation = strtolower($this->string($receipt, 'uuid_operation', 36));
        $idpag = $receipt['idpag'] ?? null;
        $receiptType = $this->string($receipt, 'external_receipt_type', 16);
        $receiptId = $this->string($receipt, 'external_receipt_id', 120);
        $actorId = $this->string($actor, 'actor_id', 120);
        $recorded = $receipt['recorded_payer'] ?? null;
        if (!is_array($recorded)
            || array_diff(array_keys($recorded), ['type', 'ref']) !== []
            || !array_key_exists('type', $recorded)
            || !array_key_exists('ref', $recorded)) {
            throw SifException::validation('Missing or untrusted recorded transfer payer');
        }
        $payerType = $this->string($recorded, 'type', 10);
        $payerRef = $this->string($recorded, 'ref', 120);
        if (!in_array($source, ['PACK', 'GRUP'], true)
            || !in_array($receiptType, ['BANK_REFERENCE', 'PROVIDER_REF'], true)
            || !in_array($payerType, ['PERSON', 'ENTITY'], true)
            || !is_int($idpag) || $idpag <= 0
            || preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $operation) !== 1) {
            throw SifException::validation('Invalid authenticated transfer scope or payer');
        }
        // First lock and reuse an existing declaration, never silently change
        // the payer, family, operation or receipt origin on replay.
        $query = $db->prepare(
            'SELECT RECEIPT_TYPE, RECEIPT_ID, SOURCE_TYPE, UUID_OPERATION,
                    IDPAG, PAYER_TYPE, PAYER_REF, RECORDED_BY
             FROM manual_shared_receipt_payer_source
             WHERE RECEIPT_TYPE = ? AND RECEIPT_ID = ? FOR UPDATE'
        );
        $query->execute([$receiptType, $receiptId]);
        $stored = $query->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($stored)) {
            $insert = $db->prepare(
                'INSERT INTO manual_shared_receipt_payer_source
                 (RECEIPT_TYPE, RECEIPT_ID, SOURCE_TYPE, UUID_OPERATION, IDPAG,
                  PAYER_TYPE, PAYER_REF, RECORDED_BY)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $insert->execute([
                $receiptType, $receiptId, $source, $operation, $idpag,
                $payerType, $payerRef, $actorId,
            ]);
        } else {
            // MySQL's default utf8mb4 collation may compare reference keys
            // case-insensitively; idempotent receipt identity is byte-exact.
            if ((string) $stored['RECEIPT_TYPE'] !== $receiptType
                || (string) $stored['RECEIPT_ID'] !== $receiptId
                || (string) $stored['SOURCE_TYPE'] !== $source
                || strtolower((string) $stored['UUID_OPERATION']) !== $operation
                || (int) $stored['IDPAG'] !== $idpag
                || (string) $stored['PAYER_TYPE'] !== $payerType
                || (string) $stored['PAYER_REF'] !== $payerRef
                || trim((string) $stored['RECORDED_BY']) === '') {
                throw SifException::conflict('Recorded transfer payer or fiscal identity changed on replay');
            }
        }

        // A newly captured transfer must retain the bank and actor as
        // immutable payment metadata, not confuse the fiscal PAYER with
        // independent evidence supplied by the recording operator.
        if(array_key_exists('bank',$receipt)){
            if($receiptType!=='BANK_REFERENCE'||!in_array($receipt['bank'],['BBVA','CAIXA'],true))
                throw SifException::validation('Invalid shared bank metadata');
            $receipt['created_by']=$actorId;
            // Financial capture has day precision, while canonical
            // settlement stores DATETIME. Preserve the declared day.
            if(is_string($receipt['movement_date']??null)&&preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',$receipt['movement_date']))
                $receipt['movement_date'].=' 00:00:00';
        }
        // The resolver reads the persisted source under the SAME transaction.
        // It does not bless values received from an arbitrary public POST.
        return $this->bank->registerOrderedShared(
            $db,
            $this->withoutRecordedPayer($receipt),
            static function (\PDO $tx, array $locked) use ($query, $receiptType, $receiptId): array {
                $query->execute([$receiptType, $receiptId]);
                $row = $query->fetch(\PDO::FETCH_ASSOC);
                if (!is_array($row)
                    || (string) $row['RECEIPT_TYPE'] !== (string) $locked['external_receipt_type']
                    || (string) $row['RECEIPT_ID'] !== (string) $locked['external_receipt_id']) {
                    throw SifException::conflict('Receipt payer source has no matching immutable record');
                }
                return [
                    'external_receipt_type' => (string) $row['RECEIPT_TYPE'],
                    'external_receipt_id' => (string) $row['RECEIPT_ID'],
                    'type' => (string) $row['PAYER_TYPE'],
                    'ref' => (string) $row['PAYER_REF'],
                ];
            }
        );
    }

    private function withoutRecordedPayer(array $receipt): array
    {
        unset($receipt['recorded_payer'], $receipt['action']);
        return $receipt;
    }

    private function string(array $input, string $field, int $max): string
    {
        $value = $input[$field] ?? null;
        if (!is_string($value) || trim($value) === ''
            || mb_strlen(trim($value), 'UTF-8') > $max) {
            throw SifException::validation('Invalid shared transfer field: ' . $field);
        }
        return trim($value);
    }
}

