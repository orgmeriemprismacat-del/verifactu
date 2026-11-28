<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\NotificationOutboxRepository;

/**
 * An internal receipt is NOT a copy of the buyer's MIME message. The latter
 * contains a bearer credential in the card PDF. Never read or render that PDF
 * here, nor copy arbitrary buyer snapshot fields into the internal message.
 */
final class GiftPaymentResguard
{
    public const CODE = 'GIFT_PAYMENT_RESGUARD';
    public const ROLE = 'RESGUARD';

    public static function key(string $order): string
    {
        if (preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1) {
            throw new \RuntimeException('Invalid gift receipt order');
        }
        return 'NOTIFY|' . self::CODE . '|ORDER:' . $order;
    }

    /** DEV sends only to QA; PRE must explicitly authorize the internal copy. */
    public static function smtpAllowed(): bool
    {
        return getenv('SIF_ENV') === 'development'
            || (getenv('SIF_ENV') === 'preproduction'
                && PaymentResguardCopyPolicy::shouldArchive('preproduction', true));
    }

    public static function command(string $order, int $giftId, string $invoice, string $payment): array
    {
        if ($giftId <= 0 || !self::uuid($invoice) || !self::uuid($payment)) {
            throw new \RuntimeException('Invalid gift receipt identity');
        }
        return [
            'idempotency_key' => self::key($order),
            'template_code' => self::CODE,
            'template_version' => 'v1',
            'recipient_type' => self::ROLE,
            'recipient_hash' => hash('sha256', PaymentResguardCopyPolicy::RECIPIENT),
            'uuid_factura' => $invoice,
            'uuid_payment' => $payment,
            'correlation_id' => 'REDSYS|' . $order,
            'payload' => ['source_type' => 'REGAL', 'gift_id' => $giftId, 'ds_order' => $order],
        ];
    }

    public function prepare(\PDO $sif, array $row): array
    {
        $p = json_decode((string) ($row['PAYLOAD_JSON'] ?? ''), true);
        if (!is_array($p) || count($p) !== 3 || ($p['source_type'] ?? null) !== 'REGAL'
            || !is_int($p['gift_id'] ?? null) || !is_string($p['ds_order'] ?? null)) {
            throw new \RuntimeException('Invalid gift receipt payload');
        }
        $order = $p['ds_order'];
        $invoice = (string) ($row['UUID_FACTURA'] ?? '');
        $payment = (string) ($row['UUID_PAYMENT'] ?? '');
        $command = self::command($order, $p['gift_id'], $invoice, $payment);
        foreach (['idempotency_key', 'template_code', 'template_version', 'recipient_type',
            'recipient_hash', 'uuid_factura', 'uuid_payment', 'correlation_id'] as $field) {
            if (($row[strtoupper($field)] ?? null) !== $command[$field]) {
                throw new \RuntimeException('Gift receipt envelope mismatch');
            }
        }

        // Reconcile the independent internal role with the immutable buyer
        // command produced in the same purchase transaction, not live WEB.
        $buyer = (new NotificationOutboxRepository(new UuidGenerator()))
            ->findByIdempotencyKey($sif, 'NOTIFY|GIFT_PAYMENT_CONFIRMED|ORDER:' . $order);
        $bp = json_decode((string) ($buyer['PAYLOAD_JSON'] ?? ''), true);
        if (!is_array($buyer) || !is_array($bp)
            || ($buyer['TEMPLATE_CODE'] ?? null) !== 'GIFT_PAYMENT_CONFIRMED'
            || ($buyer['TEMPLATE_VERSION'] ?? null) !== 'v1'
            || ($buyer['RECIPIENT_TYPE'] ?? null) !== 'COMPRADOR'
            || ($buyer['UUID_FACTURA'] ?? null) !== $invoice
            || ($buyer['UUID_PAYMENT'] ?? null) !== $payment
            || ($buyer['CORRELATION_ID'] ?? null) !== $command['correlation_id']
            || ($bp['source_type'] ?? null) !== 'REGAL'
            || ($bp['gift_id'] ?? null) !== $p['gift_id']
            || ($bp['ds_order'] ?? null) !== $order
            || !self::uuid((string) ($bp['uuid_entitlement'] ?? ''))) {
            throw new \RuntimeException('Gift receipt purchase identity mismatch');
        }

        $stmt = $sif->prepare('SELECT TIPUS_MOVIMENT, ESTAT, DS_ORDER, IMPORT
            FROM payment_transaction WHERE UUID_PAYMENT = ?');
        if (!$stmt instanceof \PDOStatement || !$stmt->execute([$payment])) {
            throw new \RuntimeException('Gift receipt payment lookup failed');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        $state = $stmt->errorCode();
        if (!is_array($rows) || count($rows) !== 1
            || ($state !== null && $state !== '' && !in_array($state, ['00000', '02000'], true))
            || ($rows[0]['TIPUS_MOVIMENT'] ?? null) !== 'CHARGE'
            || ($rows[0]['ESTAT'] ?? null) !== 'CONFIRMED'
            || ($rows[0]['DS_ORDER'] ?? null) !== $order) {
            throw new \RuntimeException('Gift receipt lacks confirmed bank charge');
        }
        return self::render($order, $p['gift_id'], (string) ($rows[0]['IMPORT'] ?? ''));
    }

    /** Strict allowlist: never pass through snapshot titles, names or links. */
    public static function render(string $order, int $giftId, string $amount): array
    {
        self::key($order);
        if ($giftId <= 0 || preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $amount) !== 1
            || $amount === '0.00') {
            throw new \RuntimeException('Invalid gift receipt amount or ID');
        }
        $subject = 'REGAL · Resguard intern de pagament confirmat';
        $lines = [
            'S’ha registrat un cobrament confirmat de REGAL.',
            'Referència Redsys: ' . $order,
            'Identificador intern del regal: ' . $giftId,
            'Import: ' . $amount . ' EUR',
            'Resguard intern de gestió. No és una targeta regal ni una factura.',
        ];
        $html = '<!doctype html><html lang="ca"><body><h2>' . $subject . '</h2>';
        foreach ($lines as $line) {
            $html .= '<p>' . htmlspecialchars($line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>';
        }
        return [
            'ready' => true,
            'to' => PaymentResguardCopyPolicy::RECIPIENT,
            'subject' => $subject,
            'html' => $html . '</body></html>',
            'text' => implode("\n", $lines),
            'attachments' => [],
            'archive_payment_copy' => false,
            'dev_qa_banner' => 'ORIGINAL_PAYMENT',
        ];
    }

    private static function uuid(string $value): bool
    {
        return preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD', $value) === 1;
    }
}
