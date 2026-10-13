<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Builds mail ONLY from committed SIF outbox identities and re-resolved legacy
 * addresses. The outbox intentionally stores hashes instead of plaintext PII.
 * No browser-supplied address or gift redemption code can enter this path.
 */
final class NotificationMailComposer
{
    private const REDEMPTION_INTERNAL = [
        'GIFT_REDEEM_INTERNAL_DETAIL_PRIMARY' => 'inscripcions@prisma.cat',
        'GIFT_REDEEM_RESGUARD_PRIMARY' => 'resguard.secretaria@prisma.cat',
        'GIFT_REDEEM_SECRETARY_CONFIRMATION' => 'inscripcions@prisma.cat',
        'GIFT_REDEEM_INTERNAL_DETAIL_GMAIL' => 'inscripcions.prisma@gmail.com',
        'GIFT_REDEEM_RESGUARD_SECONDARY' => 'resguard.secretaria@prisma.cat',
    ];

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
        if ($code === 'COURSE_PAYMENT_CONFIRMED') {
            $kind = 'Confirmació de cobrament del curs';
            $id = $this->id($payload['inscription_id'] ?? null);
            $idpag = $this->id($payload['idpag'] ?? null);
            $record = $this->find($legacy, 'SELECT CORREU, IDPAG FROM inscripcions WHERE ID = ?', [$id]);
            if (!$record || (int) $record['IDPAG'] !== $idpag) {
                throw new \RuntimeException('Course mail recipient identity changed');
            }
            $recipient = (string) $record['CORREU'];
            $lines = [
                'Hem registrat el cobrament del curs: ' . (string) ($payload['course_title'] ?? ''),
                'Import cobrat: ' . (string) ($payload['payment_amount'] ?? '') . ' EUR.',
                'Estat del cobrament: ' . (string) ($payload['payment_status'] ?? ''),
                'Import pendent: ' . (string) ($payload['remaining_after'] ?? '') . ' EUR.',
                'Factura: ' . (string) ($payload['num_visible'] ?? ''),
            ];
        } elseif (in_array($code, ['PACK_PAYMENT_CONFIRMED', 'PACK_RECEIPT_CONFIRMED'], true)) {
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
        } elseif (in_array($code, [
            'GIFT_RESERVATION_BUYER_CONFIRMATION',
            'GIFT_RESERVATION_INTERNAL_CONFIRMATION',
        ], true)) {
            $kind = $code === 'GIFT_RESERVATION_BUYER_CONFIRMATION'
                ? 'Confirmació de reserva de regal'
                : 'Avís intern de reserva de regal';
            $giftId = $this->id($payload['gift_id'] ?? null);
            $record = $this->find($legacy, 'SELECT MAILC FROM regal WHERE ID = ?', [$giftId]);
            if (!$record) {
                throw new \RuntimeException('Gift reservation source not found');
            }
            $recipient = $code === 'GIFT_RESERVATION_BUYER_CONFIRMATION'
                ? (string) $record['MAILC'] : 'gestio@prisma.cat';
            $lines = [
                'Reserva de regal: ' . (string) ($payload['course_title'] ?? ''),
                'Identificador de reserva: ' . $giftId,
                'Això no confirma cap pagament ni cap bescanvi.',
            ];
        } elseif (isset(self::REDEMPTION_INTERNAL[$code]) || $code === 'GIFT_REDEEM_STUDENT_CONFIRMATION') {
            $kind = 'Confirmació de bescanvi del regal';
            $enrollmentId = $this->id($payload['enrollment_id'] ?? null);
            $record = $this->find($legacy, 'SELECT CORREU FROM inscripcions WHERE ID = ?', [$enrollmentId]);
            if (!$record) {
                throw new \RuntimeException('Gift redemption enrollment not found');
            }
            $recipient = $code === 'GIFT_REDEEM_STUDENT_CONFIRMATION'
                ? (string) $record['CORREU']
                : self::REDEMPTION_INTERNAL[$code];
            $lines = [
                'El bescanvi del regal s\'ha registrat per a la inscripció ' . $enrollmentId . '.',
                'Aquest bescanvi no comporta cap cobrament nou.',
            ];
            if ($code !== 'GIFT_REDEEM_STUDENT_CONFIRMATION') {
                $lines[] = 'Referència interna: ' . (string) ($payload['uuid_entitlement'] ?? '');
            }
        } else {
            // UC-012 and UC-111 require their own human/recipient gates. Never
            // route unknown notices through a generic SMTP fallback.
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
        $uuidFactura = trim((string) ($row['UUID_FACTURA'] ?? ''));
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
