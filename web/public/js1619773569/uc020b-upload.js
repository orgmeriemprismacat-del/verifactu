/**
 * UC020b proof of documentary discount (types 5-8 only).
 * Never write bytes to local/session storage, a public WEB directory or a URL.
 * Call only after the server has acknowledged the original WEB enrollment.
 */
export async function submitUc020bEvidence(idInsc, requestToken, file) {
    if (!Number.isSafeInteger(idInsc) || idInsc < 1
        || typeof requestToken !== 'string'
        || !/^[a-f0-9]{64}$/.test(requestToken)
        || !(file instanceof File)
        || file.size < 1 || file.size > 2097152
        || !['application/pdf','image/jpeg','image/png'].includes(file.type)) {
        throw new Error('UC020B_EVIDENCE_INVALID');
    }
    const body = new FormData();
    body.append('id_insc', String(idInsc));
    body.append('request_token', requestToken);
    body.append('file', file);
    const response = await fetch(
        new URL('/ajax/uc020b-submeter-justificant.php', window.location.origin),
        {
            method: 'POST',
            credentials: 'same-origin',
            cache: 'no-store',
            referrerPolicy: 'no-referrer',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body,
        }
    );
    if (!response.ok || !response.headers.get('content-type')?.includes('application/json')) {
        throw new Error('UC020B_EVIDENCE_NOT_CONFIRMED');
    }
    const result = await response.json();
    if (result?.ok !== true
        || result.status !== 'PENDING_REVIEW'
        || result.documentStored !== true
        || result.reviewCaseCreated !== true
        || result.paymentEnabled !== false
        || result.placeReserved !== false) {
        throw new Error('UC020B_EVIDENCE_NOT_CONFIRMED');
    }
    return result;
}
