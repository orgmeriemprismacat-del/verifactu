<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DocumentAccessRepository;
use Prisma\Sif\Repository\FiscalDocumentAccessRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;

/**
 * UC-049 fixed invoice templates. Always revalidate the committed
 * fiscal document and its stored hash before UC-058 claims and before SMTP.
 * The default is the historic DEV QA variant. The explicit fiscal variant
 * revalidates the confirmed invoice contact before any private PDF bytes.
 */
final class Uc049DevQaInvoiceMailComposer
{
    public function __construct(private string $scope = Uc049InvoiceMailScope::QA)
    {
    }

    public function prepare(\PDO $db, array $row, string $documentRoot): array
    {
        $definition = Uc049InvoiceMailScope::definition($this->scope);
        Uc049InvoiceMailScope::assertEnvironment($this->scope, true);
        $qa = getenv('SIF_DEV_SMTP_TEST_RECIPIENT');
        if (($row['TEMPLATE_CODE'] ?? null) !== $definition['template_code']
            || ($row['TEMPLATE_VERSION'] ?? null) !== 'v1'
            || ($row['RECIPIENT_TYPE'] ?? null) !== $definition['recipient_type']
            || !in_array($row['STATUS'] ?? null, ['PENDING', 'SENDING'], true)
            || !empty($row['UUID_PAYMENT'])
        ) {
            throw SifException::conflict('UC049 notification is not a DEV QA fiscal invoice');
        }
        try {
            $payload = json_decode((string) ($row['PAYLOAD_JSON'] ?? ''), true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('UC049 committed QA payload is not valid JSON');
        }
        if (!is_array($payload) || array_is_list($payload)) {
            throw SifException::conflict('UC049 QA payload must be a JSON object');
        }
        $required = [
            'purpose', 'command_id', 'document_id', 'invoice_uuid',
            'document_sha256', 'relation_scope', 'fiscal_contact_evidence',
            'actor_sha256',
        ];
        $present = array_keys($payload);
        sort($present);
        sort($required);
        $commandId = $payload['command_id'] ?? null;
        $invoiceUuid = $payload['invoice_uuid'] ?? null;
        $storedSha = $payload['document_sha256'] ?? null;
        $actorSha = $payload['actor_sha256'] ?? null;
        if ($present !== $required
            || ($payload['purpose'] ?? null) !== $this->scope
            || !is_string($commandId)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $commandId) !== 1
            || !is_int($payload['document_id'] ?? null)
            || $payload['document_id'] < 1 || $payload['document_id'] > 2147483647
            || !is_string($invoiceUuid)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $invoiceUuid) !== 1
            || !is_string($storedSha) || preg_match('/^[a-f0-9]{64}$/D', $storedSha) !== 1
            || !is_string($actorSha) || preg_match('/^[a-f0-9]{64}$/D', $actorSha) !== 1
            || !is_string($payload['relation_scope'] ?? null)
            || !is_string($payload['fiscal_contact_evidence'] ?? null)
            || !is_string($row['RECIPIENT_HASH'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $row['RECIPIENT_HASH']) !== 1
            || ($row['UUID_FACTURA'] ?? null) !== $invoiceUuid
            || ($row['IDEMPOTENCY_KEY'] ?? null) !== $definition['key_prefix'] . $commandId
            || ($row['CORRELATION_ID'] ?? null) !== $definition['key_prefix'] . $commandId
        ) {
            throw SifException::conflict('UC049 QA outbox identity is not frozen');
        }
        if ($db->inTransaction() || $db->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION) {
            throw SifException::conflict('UC049 QA composition requires autocommit');
        }
        if ($this->scope === Uc049InvoiceMailScope::FISCAL) {
            $aeat = (new AeatInvoiceDeliveryGate())->inspect($db, $invoiceUuid);
            if ($aeat['ready'] !== true) {
                return [
                    'ready' => false,
                    'reason' => $aeat['reason'] === 'AEAT_PENDING' ? 'WAIT_AEAT' : $aeat['reason'],
                    'uuid_notification' => $row['UUID_NOTIFICATION'] ?? null,
                ];
            }
        }
        $documents = new DocumentAccessRepository();
        $document = $documents->findById($db, $payload['document_id']);
        if (!is_array($document) || ($document['UUID_FACTURA'] ?? null) !== $invoiceUuid) {
            throw SifException::conflict('UC049 QA document no longer belongs to the invoice');
        }

        // Append-only access log BEFORE private custody. Repeated worker
        // preparations (before/after claim) each get their own audit pair.
        $event = [
            'document_id' => $payload['document_id'],
            'uuid_factura' => $invoiceUuid,
            'action' => 'MAIL_PREPARE',
            'actor_type' => 'SYSTEM',
            'actor_id' => 'UC049_INVOICE_MAIL_WORKER',
            'actor_role' => 'UC049_INVOICE_MAIL',
            'source_channel' => 'WORKER',
            'request_id' => $commandId,
            'correlation_id' => $definition['key_prefix'] . $commandId,
        ];
        $access = new FiscalDocumentAccessRepository(new UuidGenerator());
        $this->audit($access, $db, $event, 'REQUESTED', 'BEFORE_CUSTODY');
        try {
            if ($this->scope === Uc049InvoiceMailScope::FISCAL) {
                $recipient = (new Uc049FiscalMailRecipientResolver())->revalidate(
                    $db, $invoiceUuid, $row['RECIPIENT_HASH']
                );
                if ($recipient['fiscal_contact_evidence'] !== $payload['fiscal_contact_evidence']) {
                    throw SifException::conflict('UC049 invoice contact confirmation changed since enqueue');
                }
            }
            // Worker is a system component. This synthetic read-scope verifies
            // document integrity ONLY, not an end-user authorization grant.
            $actor = [
                'actor_id' => 'uc049-dev-qa-worker',
                'roles' => ['UC049_DEV_QA_WORKER'],
                'invoice_scope_source' => 'INTERNAL_ROLE',
                'invoice_scope_role' => 'UC049_DEV_QA_WORKER',
                'invoice_scope' => ['all' => true, 'projection' => 'FULL'],
            ];
            $inspector = new Uc049InvoiceMailInspectionService(
                $db,
                $documents,
                new InvoiceReadRepository(),
                new PrivateDocumentStore($documentRoot),
                new Uc049InvoiceEmailPreflight(),
                null,
                new Uc049FiscalContactEvidenceReader()
            );
            $review = $inspector->inspect($actor, $payload['document_id']);
            Uc049PreviewSummaryPolicy::assertSafe($review);
            if (($review['invoice_uuid'] ?? null) !== $invoiceUuid
                || ($review['document_sha256'] ?? null) !== $storedSha
                || ($review['recipient_hash'] ?? null) !== ($row['RECIPIENT_HASH'] ?? null)
                || ($review['relation_scope'] ?? null) !== $payload['relation_scope']
                || ($review['fiscal_contact_evidence'] ?? null) !== $payload['fiscal_contact_evidence']
            ) {
                throw SifException::conflict('UC049 QA fiscal document has changed since enqueue');
            }
            $stmt = $db->prepare('SELECT BILLING_EMAIL, NUM_VISIBLE FROM factura WHERE UUID_FACTURA = ?');
            if (!$stmt instanceof \PDOStatement || !$stmt->execute([$invoiceUuid])) {
                throw SifException::unavailable('UC049 QA billing contact read failed');
            }
            $invoice = $stmt->fetch(\PDO::FETCH_ASSOC);
            $state = $stmt->errorCode();
            if ($state !== null && $state !== ''
                && !in_array($state, ['00000', '02000'], true)) {
                throw SifException::unavailable('UC049 QA billing contact fetch failed');
            }
            $email = is_array($invoice) && is_string($invoice['BILLING_EMAIL'] ?? null)
                ? strtolower(trim($invoice['BILLING_EMAIL'])) : '';
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)
                || !hash_equals((string) $row['RECIPIENT_HASH'], hash('sha256', $email))
            ) {
                throw SifException::conflict('UC049 QA fiscal contact differs from outbox');
            }
            $ref = $document['STORAGE_REF'] ?? null;
            if (!is_string($ref) || trim($ref) === '') {
                $ref = $document['PATH_FITXER'] ?? null;
            }
            if (!is_string($ref) || trim($ref) === '') {
                throw SifException::conflict('UC049 QA private document reference is missing');
            }
            $bytes = (new PrivateDocumentStore($documentRoot))->readVerified($ref, $storedSha);
            $content = $this->scope === Uc049InvoiceMailScope::QA
                ? Uc049DevQaInvoiceMailTemplate::render($review)
                : Uc049FiscalInvoiceMailTemplate::render($review);
            $this->audit($access, $db, $event, 'ALLOWED', $this->scope);
            // DEV has two independent redirects: this composed destination
            // and the existing transport. PRE/PROD use only the revalidated
            // frozen fiscal contact under UC058's existing activation gates.
            $destination = getenv('SIF_ENV') === 'development' ? $qa : $email;
            return [
                'ready' => true,
                // In DEV the composer and transport independently redirect to
                // QA. PRE/PROD use the confirmed contact under existing gates.
                'to' => $destination,
                'subject' => $content['subject'],
                'text' => $content['text'],
                'html' => $content['html'],
                'attachments' => [[
                    'name' => $content['attachment_name'],
                    'bytes' => $bytes,
                ]],
            ];
        } catch (\Throwable $error) {
            $this->audit($access, $db, $event, 'FAILED', 'PRE_SEND_DENIED');
            throw $error;
        }
    }

    private function audit(
        FiscalDocumentAccessRepository $access, \PDO $db,
        array $event, string $result, string $reason
    ): void {
        try {
            $id = $access->append($db, $event + [
                'result' => $result, 'reason_code' => $reason,
            ]);
            if (!is_string($id)
                || preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/iD', $id) !== 1
            ) {
                throw new \RuntimeException('Unconfirmed fiscal mail access audit');
            }
        } catch (\Throwable) {
            throw SifException::unavailable('UC049 QA PDF access audit unavailable');
        }
    }
}

