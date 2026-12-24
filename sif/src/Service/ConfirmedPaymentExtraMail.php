<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;

/**
 * Separate, role-specific original WEB notices for a newly settled PACK/GRUP
 * receipt. Fiscal-recipient PDFs remain owned by the existing receipt outbox.
 *
 * Optional roll-out: no backfill, no SMTP, and no effects on an old replay.
 * All staged notices share the original settlement COMMIT and DS_ORDER.
 */
final class ConfirmedPaymentExtraMail
{
    public const GESTIO = 'TPV_PAYMENT_GESTIO_CONFIRMED';
    public const SECRETARIA = 'TPV_DEBT_SECRETARIA_CONFIRMED';
    public const CONTACT = 'TPV_ORIGINAL_CONTACT_CONFIRMED';

    private const GESTIO_ADDRESS = 'gestio@prisma.cat';
    private const SECRETARIA_ADDRESS = 'secretaria@prisma.cat';

    public static function codes(): array
    {
        return [self::GESTIO, self::SECRETARIA, self::CONTACT];
    }

    /**
     * Optional additional mail must NEVER roll back an already approved bank
     * payment. Stage all supplemental roles atomically in a SAVEPOINT, then
     * let the fiscal transaction commit even if the notice data needs review.
     * On an uncertain SAVEPOINT rollback, fail closed: transaction integrity
     * is more important than an apparently successful checkout.
     */
    public function enqueueSafely(
        PDO $db,
        string $source,
        string $dsOrder,
        array $snapshot,
        array $settled,
        bool $recipientScoped = false
    ): array {
        if ((!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
                && !TransitionalCronEnvironment::productionMailReady('RECEIPT', false))
            || getenv('SIF_POSTPAYMENT_POSITIVE_EXTRA_NOTICES_ENABLED') !== '1'
            || ($settled['idempotency_reused'] ?? null) !== false) {
            return [];
        }
        if (!$db->inTransaction()) {
            error_log('UC058_EXTRA_NOTICE_SKIPPED_NO_TRANSACTION');
            return [];
        }
        $savepoint = 'uc058_positive_extra';
        $started = false;
        try {
            if ($db->exec('SAVEPOINT ' . $savepoint) === false) {
                throw new \RuntimeException('Cannot set optional mail savepoint');
            }
            $started = true;
            $messages = $this->enqueue($db, $source, $dsOrder, $snapshot, $settled, $recipientScoped);
            if ($db->exec('RELEASE SAVEPOINT ' . $savepoint) === false) {
                throw new \RuntimeException('Cannot release optional mail savepoint');
            }
            return $messages;
        } catch (\Throwable $error) {
            if ($started) {
                try {
                    if ($db->exec('ROLLBACK TO SAVEPOINT ' . $savepoint) === false
                        || $db->exec('RELEASE SAVEPOINT ' . $savepoint) === false) {
                        throw new \RuntimeException('Optional mail savepoint recovery failed');
                    }
                } catch (\Throwable) {
                    // Never continue an economic transaction whose rollback
                    // of supplemental rows cannot be confirmed.
                    throw new \RuntimeException('UC058_EXTRA_NOTICE_TRANSACTION_UNCERTAIN');
                }
            }
            // An SMTP problem cannot arise here: only DB staging occurs.
            // No exception message, addresses, DS_ORDER or snapshot in logs.
            error_log('UC058_EXTRA_NOTICE_STAGING_REVIEW ' . get_class($error));
            return [];
        }
    }

    public function enqueue(
        PDO $db,
        string $source,
        string $dsOrder,
        array $snapshot,
        array $settled,
        bool $recipientScoped = false
    ): array {
        // Enabling delivery is separate from enabling new outbox producers.
        // A replay of a pre-cutover order cannot silently send old staff mail.
        if ((!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
                && !TransitionalCronEnvironment::productionMailReady('RECEIPT', false))
            || getenv('SIF_POSTPAYMENT_POSITIVE_EXTRA_NOTICES_ENABLED') !== '1'
            || ($settled['idempotency_reused'] ?? null) !== false) {
            return [];
        }
        if (!$db->inTransaction() || !in_array($source, ['PACK', 'GRUP'], true)) {
            throw new \LogicException('Original payment notices require an atomic PACK/GRUP settlement');
        }
        $uuid = (string) ($settled['uuid_payment'] ?? '');
        $evidence = self::evidence($db, $dsOrder, $uuid, $source);
        if (!hash_equals(self::snapshotHash($evidence['snapshot']), self::snapshotHash($snapshot))) {
            throw new \RuntimeException('Staff notice source differs from the original signed intent');
        }
        $outbox = new NotificationOutboxRepository(new UuidGenerator());
        $messages = [];
        $messages[] = $outbox->enqueue($db, self::message(
            self::GESTIO, $source, $dsOrder, $uuid, $snapshot, self::GESTIO_ADDRESS
        ));
        if (self::fullyClearedLegacyDebt($snapshot, (string) $evidence['payment']['IMPORT'])) {
            $messages[] = $outbox->enqueue($db, self::message(
                self::SECRETARIA, $source, $dsOrder, $uuid, $snapshot, self::SECRETARIA_ADDRESS
            ));
        }
        if ($recipientScoped) {
            $contact = self::originalContact($snapshot, $source);
            $fiscalEmail = strtolower(trim((string) ($snapshot['confirmed_billing']['email'] ?? '')));
            if ($contact !== null && $contact['email'] !== $fiscalEmail) {
                // The original academic contact receives a receipt, NEVER the
                // fiscal recipient's individual invoice(s).
                $messages[] = $outbox->enqueue($db, self::message(
                    self::CONTACT, $source, $dsOrder, $uuid, $snapshot, $contact['email']
                ));
            }
        }
        return $messages;
    }

    public function prepare(PDO $sif, array $row): array
    {
        $code = (string) ($row['TEMPLATE_CODE'] ?? '');
        if (!in_array($code, self::codes(), true) || ($row['TEMPLATE_VERSION'] ?? '') !== 'v1') {
            throw new \RuntimeException('Unsupported original payment staff template');
        }
        try {
            $payload = json_decode((string) ($row['PAYLOAD_JSON'] ?? ''), true, 128, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new \RuntimeException('Malformed original payment staff notice');
        }
        if (!is_array($payload) || !is_string($payload['ds_order'] ?? null)
            || !is_string($payload['source_type'] ?? null)
            || !is_string($payload['uuid_payment'] ?? null)) {
            throw new \RuntimeException('Original payment staff notice lacks original identity');
        }
        $source = $payload['source_type'];
        $order = $payload['ds_order'];
        $uuid = $payload['uuid_payment'];
        $evidence = self::evidence($sif, $order, $uuid, $source);
        $snapshot = $evidence['snapshot'];
        $contact = self::originalContact($snapshot, $source);
        $address = match ($code) {
            self::GESTIO => self::GESTIO_ADDRESS,
            self::SECRETARIA => self::SECRETARIA_ADDRESS,
            self::CONTACT => $contact['email'] ?? '',
        };
        if (!filter_var($address, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('Original payment contact no longer has an authorized address');
        }
        if ($code === self::CONTACT) {
            // Never deliver a fiscal email twice to the same contact.
            if (!array_key_exists('recipient_scoped_protocol', $snapshot)
                || strtolower(trim((string) ($snapshot['confirmed_billing']['email'] ?? ''))) === $address) {
                throw new \RuntimeException('Original contact message has no separate approved owner');
            }
            if (($evidence['scope_is_settled'] ?? false) !== true) {
                throw new \RuntimeException('Original contact receipt is not settled');
            }
        }
        if ($code === self::SECRETARIA
            && !self::fullyClearedLegacyDebt($snapshot, (string) $evidence['payment']['IMPORT'])) {
            throw new \RuntimeException('Secretary debt-clearance condition is not proven');
        }
        $expected = self::message($code, $source, $order, $uuid, $snapshot, $address);
        foreach ([
            'IDEMPOTENCY_KEY' => 'idempotency_key',
            'TEMPLATE_CODE' => 'template_code',
            'RECIPIENT_TYPE' => 'recipient_type',
            'RECIPIENT_HASH' => 'recipient_hash',
            'CORRELATION_ID' => 'correlation_id',
            'UUID_PAYMENT' => 'uuid_payment',
        ] as $dbKey => $messageKey) {
            if ((string) ($row[$dbKey] ?? '') !== (string) $expected[$messageKey]) {
                throw new \RuntimeException('Original payment notice changed after settlement');
            }
        }
        if (!empty($row['UUID_FACTURA'])
            || !hash_equals(self::snapshotHash($expected['payload']), self::snapshotHash($payload))) {
            throw new \RuntimeException('Original payment notice payload is not immutable');
        }
        $amount = (string) $evidence['payment']['IMPORT'];
        $context = self::transientPresentation($sif, $source, $snapshot, $order, $address, $amount);
        $contactPerson = self::originalContact($snapshot, $source);
        if ($code === self::CONTACT) {
            $rendered = $source === 'PACK'
                ? OriginalPaymentMailTemplate::pack($context, $contactPerson['name'] ?? '', $amount, [])
                : OriginalPaymentMailTemplate::group($context, $contactPerson['name'] ?? '');
        } else {
            $rendered = self::staffMessage($code, $source, $snapshot, $context, $amount, $address);
        }
        return [
            'ready' => true, 'to' => $address,
            'subject' => $rendered['subject'],
            'html' => $rendered['html'], 'text' => $rendered['text'],
            'attachments' => [], 'archive_payment_copy' => false,
            'dev_qa_banner' => 'ORIGINAL_PAYMENT',
        ];
    }

    /**
     * Ephemeral presentation fields are derived from the frozen intent and
     * signed bank callback, never from mutable WEB rows or a newly edited outbox.
     */
    public static function transientPresentation(
        PDO $sif, string $source, array $snapshot, string $order, string $email, string $amount
    ): array {
        $note = (new RedsysNotificationRepository())->findByDsOrder($sif, $order);
        if (!is_array($note) || ($note['STATUS'] ?? null) !== 'VALIDATED'
            || (int) ($note['SIGNATURE_VALID'] ?? 0) !== 1
            || ($note['DS_ORDER'] ?? null) !== $order) {
            throw new \RuntimeException('Original payment mail requires a verified bank confirmation');
        }
        $when = (new ConfirmedRedsysReceiptDate())->fromNotification($note);
        $payer = is_array($snapshot['declared_payer'] ?? null) ? $snapshot['declared_payer'] : [];
        $academic = $source === 'PACK'
            ? OriginalPaymentMailSnapshot::packPresentation($snapshot['items'] ?? [])
            : OriginalPaymentMailSnapshot::group($snapshot['items'] ?? []);
        $firstCourse = $snapshot['items'][0]['course'] ?? null;
        $firstInsc = $snapshot['items'][0]['inscription'] ?? null;
        $title = $source === 'PACK'
            ? (string) ($snapshot['pack']['TITOL'] ?? '')
            : (is_array($firstCourse) ? (string) ($firstCourse['NOM_CURS'] ?? '') : '');
        if ($source === 'PACK' && trim($title) === '') {
            $id = $snapshot['pack']['ID_PACK'] ?? null;
            $title = is_numeric($id) && (int) $id > 0 ? 'Pack P' . (int) $id : 'Pack';
        }
        $context = [
            'source_type' => $source, 'ds_order' => $order,
            'receipt_amount' => $amount, 'pack_title' => $title,
            'mail_details' => $academic, 'mail_contact_email' => $email,
            'mail_payer_document' => (string) ($payer['document'] ?? ''),
            'payment_datetime' => $when,
            'course_code' => is_array($firstInsc) ? (string) ($firstInsc['CURS'] ?? '') : '',
            'bank_response_code' => (string) ($note['RESPONSE_CODE'] ?? ''),
        ];
        $balance = self::frozenBalance($snapshot, $amount);
        if ($balance !== null) $context += $balance;
        $contact = self::originalContact($snapshot, $source);
        if ($contact !== null && $contact['email'] === strtolower(trim($email))
            && $contact['name'] !== '') {
            $context['mail_contact_name'] = $contact['name'];
        }
        return $context;
    }

    /** @return array{snapshot:array,payment:array,scope_is_settled:bool} */
    private static function evidence(PDO $db, string $order, string $uuid, string $source): array
    {
        if (!in_array($source, ['PACK', 'GRUP'], true)
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/iD', $uuid) !== 1) {
            throw new \RuntimeException('Original receipt has invalid bank identity');
        }
        $intentStmt = $db->prepare('SELECT SOURCE_TYPE, SNAPSHOT_JSON, IDPAG FROM redsys_payment_intent WHERE DS_ORDER = ?');
        $paymentStmt = $db->prepare('SELECT UUID_PAYMENT, DS_ORDER, IDPAG, IMPORT, ESTAT, TIPUS_MOVIMENT, METODE FROM payment_transaction WHERE UUID_PAYMENT = ?');
        if (!$intentStmt || !$paymentStmt || !$intentStmt->execute([$order]) || !$paymentStmt->execute([$uuid])) {
            throw new \RuntimeException('Original staff notice source cannot be read');
        }
        $intent = $intentStmt->fetch(PDO::FETCH_ASSOC);
        $payment = $paymentStmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($intent) || !is_array($payment)
            || $intent['SOURCE_TYPE'] !== $source
            || $payment['UUID_PAYMENT'] !== $uuid
            || $payment['DS_ORDER'] !== $order
            || (int) $payment['IDPAG'] !== (int) $intent['IDPAG']
            || $payment['ESTAT'] !== 'CONFIRMED'
            || $payment['TIPUS_MOVIMENT'] !== 'CHARGE'
            || $payment['METODE'] !== 'REDSYS') {
            throw new \RuntimeException('Original payment staff notice has no confirmed charge');
        }
        try { $snapshot = json_decode((string) $intent['SNAPSHOT_JSON'], true, 128, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new \RuntimeException('Invalid frozen original payment notice'); }
        if (!is_array($snapshot)) throw new \RuntimeException('Original payment notice lacks snapshot');
        $isScoped = array_key_exists('recipient_scoped_protocol', $snapshot);
        if ($isScoped) {
            $verified = (new RecipientScopedReceiptEvidence())->receipt($db, $order);
            if (($verified['request']['STATUS'] ?? null) !== 'SETTLED'
                || ($verified['scope']['uuid_payment'] ?? null) !== $uuid
                || ($verified['scope']['source_type'] ?? null) !== $source) {
                throw new \RuntimeException('Original receipt source is not settled');
            }
        }
        return ['snapshot' => $snapshot, 'payment' => $payment, 'scope_is_settled' => $isScoped];
    }

    private static function message(
        string $code, string $source, string $order, string $uuid, array $snapshot, string $address
    ): array {
        $type = match ($code) {
            self::GESTIO => 'GESTIO',
            self::SECRETARIA => 'SECRETARIA',
            self::CONTACT => 'ORIGINAL_CONTACT',
            default => throw new \LogicException('Unapproved original notice role'),
        };
        return [
            'idempotency_key' => 'NOTIFY|' . $code . '|ORDER:' . $order,
            'template_code' => $code, 'template_version' => 'v1',
            'recipient_type' => $type, 'recipient_hash' => hash('sha256', strtolower($address)),
            'uuid_factura' => null, 'uuid_payment' => $uuid,
            'correlation_id' => 'REDSYS|' . $order,
            'payload' => [
                'source_type' => $source, 'ds_order' => $order,
                'uuid_payment' => $uuid,
                'snapshot_sha256' => self::snapshotHash($snapshot),
                'notice_role' => $type,
            ],
        ];
    }

    /** Frozen WEB amounts must be complete to assert a debt was cleared. */
    private static function frozenBalance(array $snapshot, string $amount): ?array
    {
        $items = $snapshot['items'] ?? null;
        if (!is_array($items) || $items === [] || count($items) > 500) return null;
        $total = 0; $before = 0;
        foreach ($items as $item) {
            $insc = is_array($item) ? ($item['inscription'] ?? null) : null;
            if (!is_array($insc)) return null;
            $a = self::cents($insc['A_PAGAR'] ?? null);
            $b = self::cents($insc['PAGAMENT'] ?? null);
            if ($a === null || $b === null || $b > $a) return null;
            $total += $a; $before += $b;
        }
        $charged = self::cents($amount);
        if ($charged === null || $before + $charged > $total || $total === 0) return null;
        return [
            'contract_total' => self::money($total),
            'paid_after' => self::money($before + $charged),
            'remaining_after' => self::money($total - $before - $charged),
        ];
    }

    private static function fullyClearedLegacyDebt(array $snapshot, string $amount): bool
    {
        $balance = self::frozenBalance($snapshot, $amount);
        if ($balance === null || $balance['remaining_after'] !== '0.00') return false;
        foreach ($snapshot['items'] as $item) {
            $insc = is_array($item) ? ($item['inscription'] ?? null) : null;
            if (is_array($insc) && ($insc['INSC CURS'] ?? null) === 'M') return true;
        }
        return false;
    }

    private static function cents(mixed $value): ?int
    {
        if (is_int($value)) $value = (string) $value;
        if (!is_string($value) || preg_match('/^(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,2})?$/D', $value) !== 1) {
            return null;
        }
        [$whole, $dec] = array_pad(explode('.', $value, 2), 2, '0');
        return (int) $whole * 100 + (int) str_pad($dec, 2, '0');
    }

    private static function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    /** @return array{email:string,name:string}|null */
    private static function originalContact(array $snapshot, string $source): ?array
    {
        if ($source === 'GRUP') {
            $responsible = $snapshot['responsible'] ?? null;
            if (!is_array($responsible)) return null;
            $email = strtolower(trim((string) ($responsible['CORREU'] ?? '')));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return null;
            return ['email' => $email, 'name' => trim((string) ($responsible['NOM'] ?? '') . ' ' . (string) ($responsible['COGNOMS'] ?? ''))];
        }
        $items = $snapshot['items'] ?? [];
        if (!is_array($items) || $items === []) return null;
        $email = '';
        $name = '';
        foreach ($items as $item) {
            $insc = is_array($item) ? ($item['inscription'] ?? null) : null;
            if (!is_array($insc)) return null;
            $next = strtolower(trim((string) ($insc['CORREU'] ?? '')));
            if (!filter_var($next, FILTER_VALIDATE_EMAIL) || ($email !== '' && $email !== $next)) {
                return null;
            }
            $email = $next;
            if ($name === '') $name = trim((string) ($insc['NOM'] ?? '') . ' ' . (string) ($insc['COGNOMS'] ?? ''));
        }
        return ['email' => $email, 'name' => $name];
    }

    private static function staffMessage(
        string $code, string $source, array $snapshot, array $context, string $amount, string $address
    ): array {
        $clean = static function (mixed $raw): string {
            if (!is_string($raw) && !is_int($raw)) return '';
            $value = trim((string) $raw);
            if (strlen($value) > 500 || preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
                throw new \RuntimeException('Unverified original staff mail field');
            }
            return $value;
        };
        $h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $contact = self::originalContact($snapshot, $source);
        $student = $snapshot['items'][0]['inscription'] ?? null;
        $responsible = $snapshot['responsible'] ?? null;
        $identity = $source === 'GRUP' && is_array($responsible)
            ? $responsible : (is_array($student) ? $student : []);
        $name = trim($clean($identity['NOM'] ?? '') . ' ' . $clean($identity['COGNOMS'] ?? ''));
        if ($name === '') $name = $clean($snapshot['declared_payer']['name'] ?? '');
        $personDni = $clean($identity['DNI'] ?? '');
        $email = $clean($contact['email'] ?? ($identity['CORREU'] ?? ''));
        $order = $clean($context['ds_order'] ?? '');
        $title = $clean($context['pack_title'] ?? '');
        $ref = $source === 'PACK'
            ? 'P' . $clean($snapshot['pack']['ID_PACK'] ?? '')
            : $clean($context['course_code'] ?? '');
        $payerDocument = $clean($context['mail_payer_document'] ?? '');
        $paidAt = $context['payment_datetime'] ?? null;
        $date = is_string($paidAt) && $paidAt !== ''
            ? (new \DateTimeImmutable($paidAt, new \DateTimeZone('Europe/Madrid')))->format('Y-m-d')
            : '';
        $when = is_string($paidAt) && $paidAt !== ''
            ? (new \DateTimeImmutable($paidAt, new \DateTimeZone('Europe/Madrid')))->format('d/m/Y H:i:s')
            : '';
        $isDebt = $code === self::SECRETARIA;
        // Exact original PACK Gestió subject uses the STUDENT document; the
        // original GRUP and debt notices use the declared paying document.
        $subjectIdentity = !$isDebt && $source === 'PACK' && $personDni !== ''
            ? $personDni : $payerDocument;
        $subject = $isDebt
            ? 'Pagament deutor ' . $payerDocument . ' | ' . $title . ' | ' . $order
            : 'Pagament TPV: ' . $subjectIdentity . ' | ' . $ref . ' | ' . $order;
        if ($date !== '') $subject .= ' | ' . $date;

        $response = $clean($context['bank_response_code'] ?? '');
        $details = [
            ($source === 'PACK' ? 'Nom Alumne' : 'Nom') => $name,
            'DNI' => $personDni,
            'Correu electrònic' => $email,
            'N. de comanda' => $order,
            'Data i hora' => $when,
            'Concepte' => trim($payerDocument . ' | ' . $title, ' |'),
            'Import' => $clean($amount) . ' €',
            'Resultat' => $response !== '' ? $response : 'Acceptat',
        ];
        if (isset($context['remaining_after'])) {
            $details['Pendent de pagar'] = $clean($context['remaining_after']) . ' €';
        }
        $heading = $isDebt
            ? 'Pagament deutor liquidat:'
            : ($source === 'GRUP' ? 'Dades del pagament de la persona responsable del grup:' : 'Dades del pagament:');
        $html = '<!doctype html><html lang="ca"><body><div style="font:15px/1.6 Arial,Helvetica,sans-serif;color:#30343b;">'
            . '<p>' . $h($heading) . '</p>'
            . '<div style="background:#e8ecf5;border:1px solid #D7DEEE;border-radius:2px;padding:25px;margin-bottom:20px;">';
        $text = $heading . "\n";
        foreach ($details as $label => $value) {
            if ($value === '' || $value === ' €') continue;
            $html .= '<p><strong>' . $h($label) . ':</strong> ' . $h($value) . '</p>';
            $text .= $label . ': ' . $value . "\n";
        }
        if ($isDebt && $source === 'PACK' && isset($context['mail_details']['courses'])
            && is_array($context['mail_details']['courses'])) {
            $html .= '<p><strong>Dates dels cursos del pack:</strong></p><ul>';
            $text .= "Dates dels cursos del pack:\n";
            foreach ($context['mail_details']['courses'] as $course) {
                if (!is_array($course)) continue;
                $name = $clean($course['title'] ?? '');
                $from = $clean($course['start_date'] ?? '');
                $to = $clean($course['end_date'] ?? '');
                if ($name === '') continue;
                $html .= '<li>' . $h($name) . ($from === '' || $to === '' ? ''
                    : ' (' . $h($from) . ' - ' . $h($to) . ')') . '</li>';
                $text .= $name . ' ' . $from . ' - ' . $to . "\n";
            }
            $html .= '</ul>';
        }
        $html .= '</div>' . OriginalPaymentMailTemplate::corporateSignatureHtml() . '</div></body></html>';
        $text .= "\n" . OriginalPaymentMailTemplate::corporateSignatureText();
        return ['subject' => $subject, 'html' => $html, 'text' => $text];
    }

    private static function snapshotHash(array $value): string
    {
        return (new PayloadIdempotencyValidator())->calculateHash($value);
    }
}
