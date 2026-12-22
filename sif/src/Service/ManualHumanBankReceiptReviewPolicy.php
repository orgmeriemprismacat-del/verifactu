<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * An auditable OPERATOR declaration that an incoming transfer was checked
 * visually at BBVA/Caixa. It is neither an electronic bank signature nor a
 * confirmation from an acquiring bank, and CANNOT be fed to the signed
 * external-attestation reader of UC023 #929 as BANK_RECONCILIATION.
 *
 * Authenticated operator and commercial scope MUST come from the server,
 * never from browser-provided verified_by, role or timestamps.
 */
final class ManualHumanBankReceiptReviewPolicy
{
    public function prepare(array $formResult, array $trustedScope): array
    {
        $receipt = $formResult['receipt'] ?? null;
        $review = $formResult['review'] ?? null;
        if (($formResult['route'] ?? null) !== 'RECORD_HUMAN_BANK_REVIEW'
            || ($formResult['creates_payment'] ?? null) !== false
            || ($formResult['creates_invoice'] ?? null) !== false
            || !is_array($receipt) || !is_array($review)
            || !in_array($receipt['bank'] ?? null, ['BBVA', 'CAIXA'], true)
            || ($receipt['origin'] ?? null) !== $receipt['bank']
            || ($receipt['method'] ?? null) !== 'TRANSFERENCIA'
            || ($receipt['ds_order'] ?? null) !== null
            || ($receipt['bank_reference'] ?? null) !== ($receipt['reference'] ?? null)
            || ($review['kind'] ?? null) !== 'HUMAN_BANK_CHECK_ASSERTED_NOT_PROVIDER_ATTESTED'
            || ($review['requires_durable_server_record'] ?? null) !== true
            || ($trustedScope['authenticated_internal'] ?? null) !== true
            || ($trustedScope['can_verify_bank_payment'] ?? null) !== true
            || !self::safe($trustedScope['actor_id'] ?? null, 120)
            || !self::safe($trustedScope['actor_role'] ?? null, 80)
            || ($review['actor_id'] ?? null) !== $trustedScope['actor_id']
            || ($review['actor_role'] ?? null) !== $trustedScope['actor_role']) {
            throw SifException::forbidden('UC023 human bank review lacks authenticated receipt and operator');
        }
        $id = self::positiveInt($trustedScope['inscription_id'] ?? null);
        $idpag = self::positiveInt($trustedScope['idpag'] ?? null);
        $operation = $trustedScope['uuid_operation'] ?? null;
        $command = $trustedScope['command_id'] ?? null;
        $bankAccount = $trustedScope['bank_account_code'] ?? null;
        $documentHash = $trustedScope['document_sha256'] ?? null;
        if ($id === null || $idpag === null
            || !self::uuid($operation) || !self::uuid($command)
            || ($bankAccount !== null && !self::safe($bankAccount, 40))
            || ($documentHash !== null
                && (!is_string($documentHash)
                    || preg_match('/^[a-f0-9]{64}$/D', $documentHash) !== 1))
            || !self::safe($receipt['reference'] ?? null, 120)
            || !is_string($receipt['amount'] ?? null)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $receipt['amount']) !== 1
            || $receipt['amount'] === '0.00'
            || !self::date($receipt['movement_date'] ?? null)) {
            throw SifException::validation('UC023 human bank review lacks original movement identity or scope');
        }
        $base = [
            'version' => 'UC023-HUMAN-BANK-REVIEW-v1',
            'source' => 'OPERATOR_BANK_VIEWED',
            'bank' => $receipt['bank'],
            'bank_account_code' => $bankAccount,
            'reference' => $receipt['reference'],
            'amount' => $receipt['amount'],
            'movement_date' => $receipt['movement_date'],
            'uuid_operation' => $operation,
            'inscription_id' => $id,
            'idpag' => $idpag,
            'command_id' => $command,
            'actor_id' => $trustedScope['actor_id'],
            'actor_role' => $trustedScope['actor_role'],
            'document_sha256' => $documentHash,
        ];
        $identity = hash('sha256', $receipt['bank'] . "\n"
            . ($bankAccount ?? '') . "\n" . $receipt['reference']);
        return [
            'review_key' => 'HUMAN_BANK_REVIEW|' . $identity,
            'facts' => $base,
            'facts_sha256' => self::digestFacts($base),
            'reviewed_at' => (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid')))
                ->format('Y-m-d H:i:s.u'),
            'creates_payment' => false,
            'creates_invoice' => false,
            'bank_provider_signed' => false,
        ];
    }

    /** MySQL JSON storage is not order preserving. Rebuild the ORIGINAL
     * v1 ordered schema before hashing, retaining historical digests and
     * rejecting added/missing fields rather than silently dropping them. */
    public static function digestFacts(array $facts): string
    {
        $keys=['version','source','bank','bank_account_code','reference','amount','movement_date',
            'uuid_operation','inscription_id','idpag','command_id','actor_id','actor_role','document_sha256'];
        if(count($facts)!==count($keys)||array_diff($keys,array_keys($facts))!==[]
            ||($facts['version']??null)!=='UC023-HUMAN-BANK-REVIEW-v1')
            throw SifException::conflict('UC023 bank review facts schema mismatch');
        $ordered=[];
        foreach($keys as $key)$ordered[$key]=$facts[$key];
        return hash('sha256',json_encode($ordered,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
    }

    private static function safe(mixed $value, int $max): bool
    {
        return is_string($value) && $value !== '' && $value === trim($value)
            && strlen($value) <= $max && preg_match('/[\x00-\x1F\x7F]/', $value) !== 1;
    }

    private static function positiveInt(mixed $value): ?int
    {
        if (is_int($value)) return $value > 0 ? $value : null;
        if (!is_string($value) || preg_match('/^[1-9][0-9]*$/D', $value) !== 1) return null;
        $max = (string) PHP_INT_MAX;
        if (strlen($value) > strlen($max)
            || (strlen($value) === strlen($max) && strcmp($value, $max) > 0)) return null;
        return (int) $value;
    }

    private static function uuid(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di', $value) === 1;
    }

    private static function date(mixed $value): bool
    {
        if (!is_string($value)) return false;
        $date = \DateTimeImmutable::createFromFormat(
            '!Y-m-d', $value, new \DateTimeZone('Europe/Madrid')
        );
        return $date instanceof \DateTimeImmutable && $date->format('Y-m-d') === $value;
    }
}

