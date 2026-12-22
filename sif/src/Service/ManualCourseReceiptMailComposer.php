<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;

/**
 * Builds a manual receipt email only after re-reading the committed SIF receipt
 * and WEB enrollment. Outbox contains a hash, never a browser-supplied address.
 */
final class ManualCourseReceiptMailComposer
{
    public function prepare(PDO $sif, PDO $web, array $row): array
    {
        if ($sif->inTransaction() || $web->inTransaction()) {
            throw new \LogicException('Committed receipt required');
        }
        if (!in_array($row['TEMPLATE_CODE'] ?? null,
            ['MANUAL_COURSE_RECEIPT', 'MANUAL_INSTALLMENT_RECEIPT'], true)
            || ($row['TEMPLATE_VERSION'] ?? null) !== 'v1'
            || ($row['RECIPIENT_TYPE'] ?? null) !== 'ALUMNE'
            || !in_array($row['STATUS'] ?? null, ['PENDING', 'SENDING'], true)
        ) {
            throw SifException::conflict('Not an approved manual course receipt message');
        }

        $paymentId = $row['UUID_PAYMENT'] ?? null;
        if (!is_string($paymentId)) {
            throw SifException::conflict('Manual notice missing persisted payment UUID');
        }
        $plan = (new ManualCourseReceiptNoticeService(
            new NotificationOutboxRepository(new UuidGenerator())
        ))->previewMessage($sif, $web, $paymentId);
        $storedPayload = json_decode((string) ($row['PAYLOAD_JSON'] ?? ''), true);
        if (!is_array($storedPayload)) {
            throw SifException::conflict('Manual notice payload is corrupt');
        }
        foreach ([
            'idempotency_key' => 'IDEMPOTENCY_KEY',
            'template_code' => 'TEMPLATE_CODE',
            'template_version' => 'TEMPLATE_VERSION',
            'recipient_type' => 'RECIPIENT_TYPE',
            'recipient_hash' => 'RECIPIENT_HASH',
            'uuid_payment' => 'UUID_PAYMENT',
            'uuid_factura' => 'UUID_FACTURA',
            'correlation_id' => 'CORRELATION_ID',
        ] as $key => $column) {
            if (($plan[$key] ?? null) !== ($row[$column] ?? null)) {
                throw SifException::conflict('Manual notice changed since SIF commitment');
            }
        }
        // JSON object member order is not part of receipt identity. Native
        // JSON storage may return keys in a different order from insertion.
        // This payload is a flat schema: sort keys only, then retain strict
        // PHP value/type equality. Missing, extra or altered fields still fail.
        $expectedPayload = $plan['payload'];
        ksort($storedPayload, SORT_STRING);
        ksort($expectedPayload, SORT_STRING);
        if ($storedPayload !== $expectedPayload) {
            throw SifException::conflict('Manual notice receipt amounts or enrollment changed');
        }

        $stmt = $web->prepare('SELECT CORREU FROM inscripcions WHERE ID = ?');
        $stmt->execute([$plan['payload']['id_insc']]);
        $emails = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if (!is_array($emails) || count($emails) !== 1 || !is_string($emails[0])) {
            throw SifException::conflict('Manual receipt recipient cannot be resolved uniquely');
        }
        $email = strtolower(trim($emails[0]));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)
            || !hash_equals((string) $row['RECIPIENT_HASH'], hash('sha256', $email))) {
            throw SifException::conflict('Manual receipt recipient has changed');
        }

        $invoice = (string) $plan['payload']['num_visible'];
        $amount = (string) $plan['payload']['receipt_amount'];
        $method = $plan['payload']['method']==='TRANSFERENCIA'?'Transferència bancària':'Registre manual';
        $concept = $plan['presentation']['concept'];
        $date = $plan['presentation']['date'];
        $isInstallment = ($row['TEMPLATE_CODE'] ?? null) === 'MANUAL_INSTALLMENT_RECEIPT';
        $receiptDescription = $isInstallment ? 'una fracció de pagament de ' : 'un rebut de ';
        $text = "Bon dia,\n\nUs confirmem que hem registrat " . $receiptDescription
            . $amount . " EUR corresponent a la factura " . $invoice . ".\n"
            . "Concepte de la factura: " . $concept . ".\n"
            . "Data del pagament registrat: " . $date . ".\n"
            . "Mètode: " . $method . ".\n"
            . "Aquesta confirmació acredita el rebut indicat, no necessàriament "
            . "el pagament complet de la inscripció.\n"
            . "La factura fiscal original no s'ha modificat.\n\nSecretaria de PrisMa";
        $html = '<p>Bon dia,</p><p>Us confirmem que hem registrat ' . self::esc($receiptDescription) . '<strong>'
            . self::esc($amount) . ' EUR</strong> corresponent a la factura <strong>'
            . self::esc($invoice) . '</strong>.</p>'
            . '<p>Concepte de la factura: ' . self::esc($concept) . '.<br>'
            . 'Data del pagament registrat: ' . self::esc($date) . '.<br>'
            . 'Mètode: ' . self::esc($method) . '.</p>'
            . '<p>Aquesta confirmació acredita només el rebut indicat, '
            . 'no necessàriament el pagament complet de la inscripció.</p>'
            . '<p>La factura fiscal original no s’ha modificat.</p><p>Secretaria de PrisMa</p>';

        return [
            'ready' => true,
            'to' => $email,
            'subject' => ($isInstallment ? 'Confirmació de fracció · ' : 'Confirmació de rebut · ') . $invoice,
            'html' => $html,
            'text' => $text,
            'attachments' => [],
        ];
    }

    private static function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
