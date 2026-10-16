<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Builds mail ONLY from committed SIF outbox identities and re-resolved legacy
 * addresses. The outbox intentionally stores hashes instead of plaintext PII.
 * Supports PACK, REGAL purchase and GRUP receipt-only (no fiscal PDFs).
 * Never consumes COURSE (owned by main's existing worker) or gift redeem/reserve
 * (owned by WEB's signed endpoints).
 */
final class NotificationMailComposer
{
    public function prepare(\PDO $sif, \PDO $legacy, array $row, string $documentRoot): array
    {
        $code = (string) ($row['TEMPLATE_CODE'] ?? '');
        $version = (string) ($row['TEMPLATE_VERSION'] ?? '');
        if (!in_array($version, ['1', 'v1'], true)) {
            throw new \RuntimeException('Unsupported notification template version');
        }
        $payload = json_decode((string) ($row['PAYLOAD_JSON'] ?? ''), true);
        if (!is_array($payload)) {
            throw new \RuntimeException('Invalid notification payload');
        }

        $kind = '';
        $recipient = '';
        $lines = [];
        $invoiceIds = [];
        if ($code === 'GROUP_RECEIPT_CONFIRMED') {
            $mail = (new GroupReceiptMailPolicy())->prepare($sif, $legacy, $row, $payload);
            $kind = 'Confirmació del rebut del grup';
            $recipient = $mail['recipient'];
            $lines = $mail['lines'];
            // Invoice documents belong only to verified fiscal recipients.
            // Never populate invoiceIds for a group-wide receipt notice.
        } elseif (in_array($code, ['PACK_PAYMENT_CONFIRMED', 'PACK_RECEIPT_CONFIRMED'], true)) {
            if (($row['RECIPIENT_TYPE'] ?? '') !== 'ALUMNE') {
                throw new \RuntimeException('PACK notification recipient type mismatch');
            }
            $kind = 'Confirmació del rebut del pack';
            $idpag = $this->id($payload['idpag'] ?? null);
            $ids = $payload['inscription_ids'] ?? [];
            if (!is_array($ids) || $ids === []) {
                throw new \RuntimeException('Pack mail inscription list missing');
            }
            foreach ($ids as $idValue) {
                $record = $this->find(
                    $legacy, 'SELECT CORREU, IDPAG FROM inscripcions WHERE ID = ?',
                    [$this->id($idValue)]
                );
                if (!$record || (int) $record['IDPAG'] !== $idpag) {
                    throw new \RuntimeException('Pack mail receipt identity changed');
                }
                $email = strtolower(trim((string) $record['CORREU']));
                if ($recipient !== '' && $recipient !== $email) {
                    // One outbox message cannot silently become several payers.
                    throw new \RuntimeException('Pack receipt has multiple distinct mail recipients');
                }
                $recipient = $email;
            }
            $lines = [
                'Hem registrat un rebut del pack: ' . (string) ($payload['pack_title'] ?? ''),
                'Referència del cobrament: ' . (string) ($payload['ds_order'] ?? ''),
                'Aquesta confirmació acredita el rebut, no necessàriament la liquidació de tot el deute.',
            ];
            if ($code === 'PACK_PAYMENT_CONFIRMED') {
                if (!empty($row['UUID_FACTURA'])) {
                    $invoiceIds[] = (string) $row['UUID_FACTURA'];
                }
            } else {
                $allocations = $payload['invoice_allocations'] ?? null;
                if (!is_array($allocations) || $allocations === []) {
                    throw new \RuntimeException('Pack mail lacks invoice allocations');
                }
                $lines[] = 'Import del rebut: ' . (string) ($payload['receipt_amount'] ?? '') . ' EUR.';
                foreach ($allocations as $allocation) {
                    if (!is_array($allocation) || empty($allocation['uuid_factura'])) {
                        throw new \RuntimeException('Invalid invoice allocation in mail');
                    }
                    $invoiceIds[] = (string) $allocation['uuid_factura'];
                    $lines[] = 'Factura ' . (string) ($allocation['num_visible'] ?? '')
                        . ': ' . (string) ($allocation['amount'] ?? '') . ' EUR.';
                }
            }
        } elseif ($code === 'GIFT_PAYMENT_CONFIRMED') {
            if (($row['RECIPIENT_TYPE'] ?? '') !== 'COMPRADOR') {
                throw new \RuntimeException('Gift payment recipient type mismatch');
            }
            $kind = 'Confirmació de compra del regal';
            $giftId = $this->id($payload['gift_id'] ?? null);
            $record = $this->find($legacy, 'SELECT MAILC FROM regal WHERE ID = ?', [$giftId]);
            if (!$record) {
                throw new \RuntimeException('Gift purchase buyer not found');
            }
            $recipient = (string) $record['MAILC'];
            $lines = [
                'Hem confirmat la compra del regal.',
                'Factura: ' . (string) ($payload['num_visible'] ?? ''),
                'La compra no equival al bescanvi ni a la inscripció de la persona destinatària.',
            ];
        } else {
            // Dedicated COURSE/WEB/UC-012/UC-111 mailers have separate ownership.
            throw new \RuntimeException('Notification template not approved for private SMTP');
        }

        $recipient = strtolower(trim($recipient));
        if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)
            || !hash_equals(
                strtolower((string) ($row['RECIPIENT_HASH'] ?? '')),
                hash('sha256', $recipient)
            )
        ) {
            throw new \RuntimeException('Recipient no longer matches committed outbox hash');
        }
        $uuidPayment = trim((string) ($row['UUID_PAYMENT'] ?? ''));
        $dsOrder = trim((string) ($payload['ds_order'] ?? ''));
        if ($uuidPayment === '' || $dsOrder === '') {
            throw new \RuntimeException('Notification has no confirmed payment identity');
        }
        $payment = $this->find(
            $sif,
            'SELECT TIPUS_MOVIMENT, ESTAT, DS_ORDER FROM payment_transaction
             WHERE UUID_PAYMENT = ?',
            [$uuidPayment]
        );
        if (!is_array($payment)
            || (string) $payment['TIPUS_MOVIMENT'] !== 'CHARGE'
            || (string) $payment['ESTAT'] !== 'CONFIRMED'
            || (string) $payment['DS_ORDER'] !== $dsOrder
        ) {
            throw new \RuntimeException('Notification cannot prove a confirmed receipt');
        }

        $uuidFactura = trim((string) ($row['UUID_FACTURA'] ?? ''));
        if ($code === 'GIFT_PAYMENT_CONFIRMED' && $uuidFactura === '') {
            throw new \RuntimeException('Gift purchase notification missing fiscal invoice');
        }
        if ($uuidFactura !== '') {
            $invoiceIds[] = $uuidFactura;
        }
        $invoiceIds = array_values(array_unique(array_filter($invoiceIds)));
        if (count($invoiceIds) > 10) {
            throw new \RuntimeException('Too many invoice attachments for notification');
        }

        $attachments = [];
        foreach ($invoiceIds as $uuid) {
            $attachment = $this->readyInvoicePdf($sif, $uuid, $documentRoot);
            if ($attachment === null) {
                return ['ready' => false, 'reason' => 'WAIT_DOCUMENT', 'uuid_notification' => $row['UUID_NOTIFICATION']];
            }
            $attachments[] = $attachment;
        }

        $text = implode("\n", $lines) . "\n\nEquip PrisMa";
        $html = '<!doctype html><html lang="ca"><body><h2>'
            . $this->escape($kind) . '</h2>';
        foreach ($lines as $line) {
            $html .= '<p>' . $this->escape($line) . '</p>';
        }
        $html .= '<p>Equip PrisMa</p></body></html>';

        return [
            'ready' => true, 'to' => $recipient, 'subject' => $kind,
            'html' => $html, 'text' => $text, 'attachments' => $attachments,
        ];
    }

    private function readyInvoicePdf(\PDO $sif, string $uuid, string $root): ?array
    {
        $doc = $this->find(
            $sif,
            "SELECT PATH_FITXER, HASH_FITXER FROM factura_documents
             WHERE UUID_FACTURA = ? AND TIPUS = 'PDF' AND ESTAT = 'READY'
             ORDER BY ID DESC LIMIT 1",
            [$uuid]
        );
        if ($doc === null) {
            return null;
        }
        $canonicalRoot = realpath($root);
        if ($canonicalRoot === false || !is_dir($canonicalRoot)) {
            throw new \RuntimeException('Private invoice document root unavailable');
        }
        $key = str_replace('\\', '/', (string) $doc['PATH_FITXER']);
        if ($key === '' || str_starts_with($key, '/') || str_contains($key, '..')
            || preg_match('~^[A-Za-z0-9._/-]+$~D', $key) !== 1) {
            throw new \RuntimeException('Unsafe fiscal PDF storage key');
        }
        $file = realpath(rtrim($canonicalRoot, DIRECTORY_SEPARATOR) . '/' . $key);
        if ($file === false || !str_starts_with($file, rtrim($canonicalRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)
            || !is_file($file)) {
            throw new \RuntimeException('Fiscal PDF escapes custody or is missing');
        }
        $bytes = file_get_contents($file);
        if (!is_string($bytes) || strlen($bytes) < 1 || strlen($bytes) > 20971520
            || !hash_equals(strtolower((string) $doc['HASH_FITXER']), hash('sha256', $bytes))) {
            throw new \RuntimeException('Fiscal PDF checksum verification failed');
        }

        return ['name' => 'factura-' . preg_replace('/[^0-9a-z-]/i', '', $uuid) . '.pdf', 'bytes' => $bytes];
    }

    private function find(\PDO $db, string $sql, array $params): ?array
    {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function id(mixed $value): int
    {
        if (!ctype_digit((string) $value) || (int) $value < 1) {
            throw new \RuntimeException('Invalid notification business reference');
        }
        return (int) $value;
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
