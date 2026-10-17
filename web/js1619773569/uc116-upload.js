import { rememberDocumentReceipt } from './uc116-capability-store.js';
/** UC-116 browser adapter. Call only after an authenticated UC-107 CURS receipt. */
export async function submitDocumentaryEvidence(receiptToken, enrollmentRequestToken, file) {
    if (!/^uc107v2\.[A-Za-z0-9_-]{39,240}$/.test(receiptToken)
        || !/^[a-f0-9]{64}$/.test(enrollmentRequestToken)
        || !(file instanceof File) || file.size < 1 || file.size > 2097152
        || !['image/jpeg','image/png','application/pdf'].includes(file.type)) {
        throw new Error('UC116_DOCUMENTARY_EVIDENCE_INVALID');
    }
    const body = new FormData();
    body.append('receipt_token', receiptToken);
    body.append('request_token', enrollmentRequestToken);
    body.append('file', file);
    const result = await fetch(new URL('/ajax/uc116-submeter-justificant.php', window.location.origin), {
        method: 'POST', credentials: 'same-origin', redirect: 'error',
        cache: 'no-store', headers: { 'X-Requested-With': 'XMLHttpRequest' }, body,
    });
    if (!result.ok || !result.headers.get('content-type')?.includes('application/json')) {
        throw new Error('UC116_DOCUMENTARY_EVIDENCE_NOT_CONFIRMED');
    }
    const response = await result.json();
    if (response?.ok !== true || response?.document_stored !== true
        || response?.status !== 'PENDING_REVIEW') {
        throw new Error('UC116_DOCUMENTARY_EVIDENCE_NOT_CONFIRMED');
    }
    // Preserve the original UC-107 browser capability for later reconfirmation.
    // No PII or document bytes enter sessionStorage.
    await rememberDocumentReceipt(receiptToken, enrollmentRequestToken);
    return { status: 'PENDING_REVIEW' };
}
