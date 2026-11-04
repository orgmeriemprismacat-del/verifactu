/* UC-012: inert classifier for a future authoritative, same-origin JSON receipt. */
(function (root, factory) {
    'use strict';
    var api = factory();
    if (typeof module === 'object' && module.exports) {
        module.exports = api;
    } else {
        root.Uc012ClaimHttpContract = api;
    }
})(typeof window !== 'undefined' ? window : this, function () {
    'use strict';

    var SCHEMA = 'uc012.claim-result.v1';
    var STAGES = ['FIRST', 'COURSE_END', 'FINAL', 'DEFAULTER'];
    var UUID_V4 = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;

    function plainObject(value) {
        return value !== null && typeof value === 'object' &&
            (Object.getPrototypeOf(value) === Object.prototype || Object.getPrototypeOf(value) === null);
    }

    function hasExactKeys(value, names) {
        return plainObject(value) &&
            Object.keys(value).sort().join('|') === names.slice().sort().join('|');
    }

    function normalizeId(value) {
        if (typeof value !== 'number' && typeof value !== 'string') {
            return null;
        }
        var result = String(value);
        return /^[1-9][0-9]*$/.test(result) && Number.isSafeInteger(Number(result)) ? result : null;
    }

    function validUuid(value) {
        return typeof value === 'string' && UUID_V4.test(value);
    }

    function validExpectation(value) {
        return hasExactKeys(value, ['stage', 'inscriptionId', 'requestId']) &&
            STAGES.indexOf(value.stage) !== -1 &&
            normalizeId(value.inscriptionId) !== null &&
            validUuid(value.requestId);
    }

    function classify(http, expected) {
        // No network request is performed here. Caller supplies a response
        // from the authenticated same-origin writer and a trusted expectation.
        if (!validExpectation(expected) || !hasExactKeys(http, ['status', 'contentType', 'body']) ||
            http.status !== 200 || typeof http.contentType !== 'string' ||
            !/^application\/json(?:\s*;\s*charset\s*=\s*utf-8)?\s*$/i.test(http.contentType)) {
            return 'ambiguous';
        }
        var body = http.body;
        if (!plainObject(body) || body.schema !== SCHEMA ||
            body.stage !== expected.stage ||
            body.inscription_id !== normalizeId(expected.inscriptionId) ||
            body.request_id !== expected.requestId) {
            return 'ambiguous';
        }

        if (body.result === 'CONFIRMED' &&
            hasExactKeys(body, ['schema', 'stage', 'inscription_id', 'request_id', 'result', 'evidence']) &&
            hasExactKeys(body.evidence, [
                'uuid_case', 'uuid_event', 'uuid_notification', 'uuid_delivery_attempt',
                'event_result', 'delivery_status'
            ]) &&
            ['uuid_case', 'uuid_event', 'uuid_notification', 'uuid_delivery_attempt']
                .every(function (key) { return validUuid(body.evidence[key]); }) &&
            body.evidence.event_result === 'APPLIED' &&
            body.evidence.delivery_status === 'SENT') {
            return 'confirmed';
        }

        // This outcome may be emitted ONLY by a server handler that can prove
        // no writer, outbox, SMTP or case mutation was attempted.
        if (body.result === 'NO_ACTION' &&
            hasExactKeys(body, [
                'schema', 'stage', 'inscription_id', 'request_id',
                'result', 'reason', 'no_side_effects'
            ]) && body.no_side_effects === true &&
            body.reason === 'BLOCKED_BEFORE_MUTATION') {
            return 'rejected';
        }
        // A timeout, lost ACK, unsupported HTML legacy response, 409/5xx,
        // extra fields or unknown outcome needs server-side reconciliation.
        return 'ambiguous';
    }

    function settleFromHttp(batch, id, http, expected) {
        if (!batch || typeof batch.settle !== 'function') {
            throw new TypeError('Expected UC-012 batch tracker');
        }
        if (!validExpectation(expected) || normalizeId(id) !== normalizeId(expected.inscriptionId)) {
            throw new TypeError('Untrusted batch expectation');
        }
        return batch.settle(id, classify(http, expected));
    }

    return Object.freeze({ classify: classify, settleFromHttp: settleFromHttp });
});
