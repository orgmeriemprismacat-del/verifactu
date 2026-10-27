<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository;

/**
 * Resolve the established manual invoice-delivery route to its confirmed
 * fiscal contact. The address comes from the hash-verified ALTA, never input.
 *
 * Sources: documentacio/04-casos-us/UC-049/
 * 08-reconciliacio-main-receptors-correus-2026-10-24.md, sections 2 and 5.4;
 * documentacio-pendent-validacio/03-canvis-pendents/
 * 08-correus-i-plantilles.md, sections 5 and 6.1;
 * documentacio-pendent-validacio/05-governanca-operacio/
 * 21-seguretat-permisos-accessos.md, section 5.2; and
 * 00-control/01-governanca/DEC-UC069-CONFIRM-2026-10-16-01.md, rules 3-5.
 * Those sources establish invoice delivery to the fiscal recipient or its
 * declared contact and confirmation of the invoice-bound fiscal snapshot.
 * They do not introduce mailbox-ownership checks or approval per message.
 * This typed route grants no arbitrary recipient/representative override.
 *
 * The caller owns PDF custody/hash checks, access audit and durable enqueue;
 * UC-058 owns transport/environment controls. This resolver only reads data.
 */
final class Uc049FiscalMailRecipientResolver
{
    public const POLICY_CODE = 'UC049_CONFIRMED_FISCAL_CONTACT_V1';
    public const EVIDENCE_CODE = 'UC069_OPERATOR_SNAPSHOT_CONFIRMED';
    public const CONFIRMATION_REQUIRED = 'UC049_FISCAL_CONTACT_CONFIRMATION_REQUIRED';

    public function __construct(
        private ?InvoiceDocumentSnapshotRepository $snapshots = null,
        private ?Uc049FiscalContactEvidenceReader $evidence = null
    ) {
        $this->snapshots ??= new InvoiceDocumentSnapshotRepository();
        $this->evidence ??= new Uc049FiscalContactEvidenceReader();
    }

    /**
     * Authorize recipient resolution for a new signed internal command.
     * The email in the result is private composer data, not an API response.
     *
     * @return array{invoice_uuid:string,recipient_email:string,recipient_hash:string,policy_code:string,fiscal_contact_evidence:string}
     */
    public function resolve(
        \PDO $db,
        array $actor,
        string $invoiceUuid,
        ?string $expectedRecipientHash = null
    ): array {
        Uc049InvoiceEmailPreflight::assertInternalFullReader($actor);
        if (($actor['source_channel'] ?? null) !== 'INTERNAL_API'
            || !is_string($actor['request_id'] ?? null)
            || preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $actor['request_id']) !== 1
        ) {
            throw SifException::forbidden('UC049 fiscal mail command requires an authenticated HMAC request');
        }

        return $this->readConfirmedContact($db, $invoiceUuid, $expectedRecipientHash);
    }

    /**
     * Recheck the contact of an already authorized durable worker command.
     * This does not authorize a new command or reconstruct its original actor.
     * The worker must first validate the outbox purpose/policy/document hashes.
     *
     * @return array{invoice_uuid:string,recipient_email:string,recipient_hash:string,policy_code:string,fiscal_contact_evidence:string}
     */
    public function revalidate(\PDO $db, string $invoiceUuid, string $expectedRecipientHash): array
    {
        return $this->readConfirmedContact($db, $invoiceUuid, $expectedRecipientHash);
    }

    private function readConfirmedContact(
        \PDO $db,
        string $invoiceUuid,
        ?string $expectedRecipientHash
    ): array {
        $uuid = strtolower(trim($invoiceUuid));
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $uuid) !== 1) {
            throw SifException::validation('UC049 fiscal mail invoice UUID invalid');
        }
        if ($expectedRecipientHash !== null
            && preg_match('/^[0-9a-f]{64}$/D', $expectedRecipientHash) !== 1
        ) {
            throw SifException::conflict('UC049 fiscal mail expected recipient hash invalid');
        }

        try {
            if ($db->inTransaction() || $db->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION) {
                throw SifException::conflict('UC049 fiscal contact resolution requires confirmed autocommit reads');
            }
            $stmt = $db->prepare(
                'SELECT UUID_FACTURA, ESTAT_FACTURA, BILLING_NOM_RAO, BILLING_NIF_CIF, BILLING_EMAIL
                 FROM factura WHERE UUID_FACTURA = ? LIMIT 2'
            );
            if (!$stmt || $stmt->execute([$uuid]) !== true || $stmt->errorCode() !== '00000') {
                throw SifException::unavailable('UC049 fiscal contact invoice read unavailable');
            }
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            if ($stmt->errorCode() !== '00000') {
                throw SifException::unavailable('UC049 fiscal contact invoice read unavailable');
            }
            if ($rows === []) {
                throw SifException::notFound('UC049 fiscal mail invoice not found');
            }
            if (count($rows) !== 1 || !is_array($rows[0])) {
                throw SifException::conflict('UC049 fiscal mail invoice identity is ambiguous');
            }
            $invoice = $rows[0];
            $frozen = $this->snapshots->loadFrozen($db, $uuid);
            $billing = $frozen['payload']['billing'] ?? null;
            $frozenEmail = is_array($billing) ? ($billing['email'] ?? null) : null;
            $email = is_string($frozenEmail) ? strtolower(trim($frozenEmail)) : '';

            // Reuse the established immutable fiscal-attachment predicate.
            // It checks ISSUED, ALTA identity, current name/NIF and both emails.
            Uc049FiscalAttachmentRecipientGuard::assertMatches($invoice, $frozen, $uuid, $email);
            $recipientHash = hash('sha256', $email);
            if ($expectedRecipientHash !== null && !hash_equals($expectedRecipientHash, $recipientHash)) {
                throw SifException::conflict('UC049 fiscal mail recipient changed since command creation');
            }

            $evidence = $this->evidence->inspect($db, $uuid, $email, $billing);
            if (($evidence['state'] ?? null) !== self::EVIDENCE_CODE) {
                throw SifException::conflict(
                    self::CONFIRMATION_REQUIRED . ': invoice-bound fiscal confirmation is missing'
                );
            }

            // The evidence reader intentionally makes no general mail grant.
            // This result applies only to this invoice's confirmed contact.
            return [
                'invoice_uuid' => $uuid,
                'recipient_email' => $email,
                'recipient_hash' => $recipientHash,
                'policy_code' => self::POLICY_CODE,
                'fiscal_contact_evidence' => self::EVIDENCE_CODE,
            ];
        } catch (SifException $error) {
            throw $error;
        } catch (\Throwable) {
            throw SifException::unavailable('UC049 fiscal contact resolution unavailable');
        }
    }
}
