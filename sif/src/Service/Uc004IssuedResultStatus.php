<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\NotificationOutboxRepository;

/** Read-only status projection for an already authorized UC004 invoice.
 * No fiscal issuance, mail reservation, token publication or retries. */
final class Uc004IssuedResultStatus
{
    public function read(PDO $db, array $invoice): array
    {
        $uuid = (string) $invoice['UUID_FACTURA'];
        $result = [
            'invoice_status' => (string) ($invoice['ESTAT_FACTURA'] ?? ''),
            'payment_status' => (string) ($invoice['ESTAT_COBRAMENT'] ?? ''),
            'total' => (string) ($invoice['TOTAL'] ?? ''),
            'aeat_status' => (string) ($invoice['ESTAT_AEAT'] ?? ''),
            'aeat_transmission_enabled' => false, // The UC004 DEV gate requires AEAT OFF.
        ];
        try {
            $result['mail_delivery'] = $this->mail($db, $uuid);
        } catch (\Throwable $failure) {
            error_log('SIF_UC004_RESULT_MAIL_REVIEW kind='.get_class($failure));
            $result['mail_delivery'] = ['status'=>'REVIEW_REQUIRED'];
        }
        try {
            $row = InvoicePaymentLinkService::one($db,
                'SELECT STATE, EXPIRES_AT FROM invoice_payment_link WHERE UUID_FACTURA=?', [$uuid]);
            $state = $row['STATE'] ?? 'NOT_CREATED';
            if ($state === 'ACTIVE') {
                $expiry = strtotime((string) ($row['EXPIRES_AT'] ?? '').' UTC');
                $state = $expiry === false ? 'REVIEW_REQUIRED' : ($expiry <= time() ? 'EXPIRED' : 'ACTIVE');
            }
            $result['invoice_payment_link'] = ['state'=>in_array($state, ['ACTIVE','EXPIRED','PENDING','SETTLED','REVOKED','NOT_CREATED'], true)
                ? $state : 'REVIEW_REQUIRED'];
        } catch (\Throwable $failure) {
            error_log('SIF_UC004_RESULT_LINK_REVIEW kind='.get_class($failure));
            $result['invoice_payment_link'] = ['state'=>'REVIEW_REQUIRED'];
        }
        return $result;
    }

    private function mail(PDO $db, string $uuid): array
    {
        $rows = InvoicePaymentLinkService::rows($db, "SELECT CHANGESET_JSON FROM sif_audit_event
            WHERE RESOURCE_TYPE='FACTURA' AND RESOURCE_ID=? AND ACTION='UC004_DIRECT_MAIL_DECISION'
            AND RESULT='SUCCEEDED' AND SOURCE_CHANNEL='INTRANET' AND SOURCE_ENVIRONMENT=? LIMIT 2",
            [$uuid, ManualLinkedRuntime::auditEnvironment()]);
        if (count($rows) !== 1) return ['status'=>'REVIEW_REQUIRED'];
        $decision = json_decode((string) $rows[0]['CHANGESET_JSON'], true, 32, JSON_THROW_ON_ERROR);
        $destination = $decision['destination'] ?? null;
        if (($decision['mode'] ?? null) !== 'UC004_DIRECT'
            || ($decision['choice']['destination'] ?? null) !== $destination
            || !in_array($destination, ['CONTACT','GESTIO','NONE'], true)) return ['status'=>'REVIEW_REQUIRED'];
        if ($destination === 'NONE') {
            return ($decision['primary'] ?? null) === null && ($decision['copy'] ?? null) === null
                ? ['status'=>'NOT_REQUESTED','destination'=>'NONE'] : ['status'=>'REVIEW_REQUIRED'];
        }
        $repo = new NotificationOutboxRepository(new UuidGenerator());
        $states = [];
        foreach (['primary'=>ManualWorkspaceInvoiceMail::DIRECT_PRIMARY,'copy'=>ManualWorkspaceInvoiceMail::DIRECT_COPY] as $key=>$template) {
            $row = $repo->findByIdempotencyKey($db, 'MANUAL_LINKED_MAIL|'.$uuid.'|'.strtoupper($key));
            $state = $row['STATUS'] ?? null;
            $states[$key.'_status'] = $row !== null
                && is_string($decision[$key] ?? null) && $row['UUID_NOTIFICATION'] === $decision[$key]
                && $row['UUID_FACTURA'] === $uuid && $row['TEMPLATE_CODE'] === $template
                && in_array($state, ['PENDING','SENDING','SENT','FAILED','CANCELLED'], true)
                ? $state : 'REVIEW_REQUIRED';
        }
        return ['status'=>'QUEUED','destination'=>$destination]+$states;
    }
}
