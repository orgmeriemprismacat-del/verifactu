<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** A neutral financial receipt; no fiscal document or third-party identities. */
final class RefundRegistrationNotificationComposer
{
    public function __construct(private array $config)
    {
    }

    public function prepare(\PDO $db, array $row): array
    {
        if ($db->inTransaction()) throw new \LogicException('Refund notification preparation requires committed business state');
        // Release all read locks before the delivery owner claims or contacts SMTP.
        // An unconfirmed read-transaction COMMIT cannot authorize transmission.
        return (new \Prisma\Sif\Database\TransactionRunner($db))->run(
            fn (\PDO $connection): array => $this->prepareLocked($connection, $row)
        );
    }

    private function prepareLocked(\PDO $db, array $row): array
    {
        if (($row['TEMPLATE_CODE'] ?? null) !== RefundRegistrationNotificationService::TEMPLATE
            || ($row['TEMPLATE_VERSION'] ?? null) !== RefundRegistrationNotificationService::VERSION) {
            throw SifException::conflict('Unsupported refund notification template');
        }
        try {
            $payload = json_decode((string) ($row['PAYLOAD_JSON'] ?? ''), true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('Invalid refund notification payload');
        }
        $caseId = $payload['case_id'] ?? null;
        if (!is_array($payload) || !is_string($caseId) || !preg_match('/^[a-f0-9]{64}$/D', $caseId)) {
            throw SifException::conflict('Refund notification case is invalid');
        }
        $case = (new RefundRegistrationJournal())->load($db, $caseId);
        if ($case === null) throw SifException::conflict('Refund notification case is unavailable');
        $message = (new RefundRegistrationNotificationService($this->config))->plan($db, $case, true);
        if ($message === null) throw SifException::conflict('Refund contact requires verification');
        // Reuse the same receipt/allocations/claims/provenance verification as
        // status and replay, rather than maintaining a weaker sender contract.
        (new RefundRegistrationWorkflow($db, $this->config))->verifyCompletedResult($case);
        foreach ([
            'IDEMPOTENCY_KEY' => 'idempotency_key', 'TEMPLATE_CODE' => 'template_code',
            'TEMPLATE_VERSION' => 'template_version', 'RECIPIENT_TYPE' => 'recipient_type',
            'RECIPIENT_HASH' => 'recipient_hash', 'UUID_FACTURA' => 'uuid_factura',
            'UUID_PAYMENT' => 'uuid_payment', 'CORRELATION_ID' => 'correlation_id',
        ] as $column => $field) {
            if (($row[$column] ?? null) !== $message[$field]) {
                throw SifException::conflict('Refund notification binding changed');
            }
        }
        $hash = new PayloadIdempotencyValidator();
        if (!hash_equals($hash->calculateHash($message['payload']), $hash->calculateHash($payload))) {
            throw SifException::conflict('Refund notification source or contact changed');
        }
        return self::render($message['payload']);
    }

    /** Pure, independently testable template. Only these whitelisted fields render. */
    public static function render(array $payload): array
    {
        $email = RefundRegistrationNotificationContactSource::email($payload['contact']['email'] ?? null);
        if (!is_string($payload['amount']??null) && !is_int($payload['amount']??null)) {
            throw SifException::conflict('Invalid refund amount');
        }
        $cents = \Prisma\Sif\Domain\StrictMoneyCents::parse((string) $payload['amount']);
        $date = $payload['settled_at'] ?? null;
        $payment = $payload['uuid_payment'] ?? null;
        if ($cents <= 0 || ($payload['currency'] ?? null) !== 'EUR'
            || !RefundRegistrationNotificationService::validUuid($payment)
            || !RefundRegistrationNotificationService::validSettlementDate($date)) {
            throw SifException::conflict('Invalid refund message facts');
        }
        $amount = intdiv($cents, 100) . ',' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT) . ' EUR';
        $dateText = substr($date, 8, 2) . '/' . substr($date, 5, 2) . '/' . substr($date, 0, 4);
        $text = "Hola,\n\nPrisMa ha registrat una devolució de {$amount} amb data {$dateText}, d’acord amb el justificant verificat.\n\n"
            . "Referència del registre: {$payment}.\n\n"
            . "Aquest missatge confirma el registre de la devolució. No és una factura ni una factura rectificativa. "
            . "Per consultar aquesta gestió, contacta amb Secretaria de PrisMa i indica la referència del registre.\n\nPrisMa";
        $html = '<!doctype html><html lang="ca"><body><p>'
            . nl2br(htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) . '</p></body></html>';
        return ['ready' => true, 'to' => $email, 'subject' => 'PrisMa · Registre de devolució',
            'text' => $text, 'html' => $html, 'attachments' => []];
    }
}

