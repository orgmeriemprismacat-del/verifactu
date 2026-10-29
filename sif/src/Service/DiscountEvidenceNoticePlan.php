<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;
use Prisma\Sif\Exception\SifException;

/** Privacy-restricted notice of an already projected UC-116 secretary decision. */
final class DiscountEvidenceNoticePlan
{
    /** @return array<string,mixed> Never contains evidence category, medical condition, name, file or reason. */
    public function build(array $sif, array $enrollment, array $projection): array
    {
        $id = (int)($sif['SOURCE_ID'] ?? 0);
        $idpag = (int)($sif['IDPAG'] ?? 0);
        $review = (string)($sif['REQUEST_ID'] ?? '');
        $state = (string)($sif['WORK_STATUS'] ?? '');
        $decision = (string)($sif['DECISION_STATUS'] ?? '');
        $projectState = (string)($projection['STATE'] ?? '');
        $kind = (string)($enrollment['TIPUS_DESC'] ?? '');
        $original = (string)($projection['ORIGINAL_TYPE'] ?? '');
        if ($id < 1 || $idpag < 1 || !preg_match('/^[A-Za-z0-9._:-]{8,120}$/D', $review)
            || (string)($enrollment['ID'] ?? '') !== (string)$id
            || (string)($enrollment['IDPAG'] ?? '') !== (string)$idpag
            || (string)($projection['ID_INSC'] ?? '') !== (string)$id
            || (string)($projection['IDPAG'] ?? '') !== (string)$idpag
            || (string)($projection['REQUEST_ID'] ?? '') !== $review
            || (string)($sif['SOURCE_TYPE'] ?? '') !== 'UC116_DOC'
            || (string)($sif['CLASSIFICATION'] ?? '') !== 'NON_BILLABLE'
            || !in_array($original, ['5','6','7','8'], true)
            || ($sif['UUID_INTENT'] ?? null) !== null || ($sif['UUID_FACTURA'] ?? null) !== null
            || !in_array((string)($enrollment['INSC CURS'] ?? ''), ['0','1'], true)
            || (string)($enrollment['PAGAMENT'] ?? '') !== '0.00') {
            throw SifException::conflict('UC116 notice case no longer matches enrollment and projection.');
        }
        $approved = $decision === 'APPROVED' && $state === 'PROJECTED'
            && $projectState === 'APPLIED' && $kind === $original
            && (string)($enrollment['VALID_DESC'] ?? '') === '1';
        $rejected = $decision === 'REJECTED' && (
            ($state==='PROJECTED'&&$projectState==='APPLIED'&&in_array($kind,['0','1'],true)
                &&(string)($enrollment['VALID_DESC']??'')==='1')
            ||($state==='AWAITING_RECONFIRMATION'&&$projectState==='AWAITING_RECONFIRMATION'
                &&$kind===$original&&(string)($enrollment['VALID_DESC']??'')==='0')
        );
        if (!$approved && !$rejected) {
            throw SifException::conflict('UC116 notice requires a finalized matching commercial projection.');
        }
        $email = strtolower(trim((string)($enrollment['CORREU'] ?? '')));
        if (!filter_var($email,FILTER_VALIDATE_EMAIL) || strpbrk($email,"\r\n") !== false) {
            throw SifException::conflict('UC116 recipient is unavailable or invalid.');
        }
        return [
            'idempotency_key' => 'NOTIFY|UC116|REVIEW|ID_INSC:' . $id,
            'template_code' => 'UC116_REVIEW_COMPLETED_ALUMNE',
            'template_version' => 'v1',
            'recipient_type' => 'ALUMNE',
            'recipient_hash' => hash('sha256',$email),
            'correlation_id' => 'UC116|REVIEW|ID_INSC:' . $id,
            'payload' => [
                'source_type' => 'UC116_DOCUMENTARY_REVIEW',
                'id_insc' => $id,
                'idpag' => $idpag,
                'review_request_id' => $review,
                'status' => 'REVIEW_COMPLETED',
                'recipient_resolution' => 'WEB_INSCRIPCIO_EMAIL_HASH',
                'contains_sensitive_document' => false,
                'contains_payment_link' => false,
            ],
        ];
    }
}
