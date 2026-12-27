'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const { create } = require('../public/js/uc012-claim-batch-result.js');

const good = ids => create(ids);

test('no empty selection', () => assert.throws(() => good([]), /non-empty/));
test('rejects non-arrays', () => assert.throws(() => good('1'), /non-empty/));
test('rejects zero', () => assert.throws(() => good([0]), /Invalid/));
test('rejects negative ID', () => assert.throws(() => good(['-1']), /Invalid/));
test('rejects leading zero', () => assert.throws(() => good(['01']), /Invalid/));
test('rejects fractional ID', () => assert.throws(() => good([1.5]), /Invalid/));
test('rejects unsafe numeric ID', () => assert.throws(() => good(['9007199254740992']), /Invalid/));
test('rejects non-scalar ID', () => assert.throws(() => good([{}]), /Expected/));
test('rejects same ID string/number duplicates', () => assert.throws(() => good([1, '1']), /Duplicate/));
test('freezes snapshot of selection despite input changes', () => {
    const ids = [1, 2];
    const batch = good(ids);
    ids.pop(); ids.push(3);
    assert.deepEqual(batch.snapshot().pending, ['1', '2']);
});
test('initial state cannot report success', () => {
    assert.deepEqual(good([1, 2]).snapshot(), {
        total: 2, settled: 0, pending: ['1', '2'],
        confirmed: [], rejected: [], ambiguous: [], allConfirmed: false
    });
});
test('last indexed response arriving first cannot declare global success', () => {
    const batch = good([101, 102]);
    const early = batch.settle(102, 'confirmed');
    assert.equal(early.allConfirmed, false);
    assert.deepEqual(early.pending, ['101']);
    assert.equal(batch.settle(101, 'confirmed').allConfirmed, true);
});
test('earlier error after later success is retained', () => {
    const batch = good([1, 2]);
    batch.settle(2, 'confirmed');
    const result = batch.settle(1, 'rejected');
    assert.equal(result.allConfirmed, false);
    assert.deepEqual(result.rejected, ['1']);
    assert.deepEqual(result.confirmed, ['2']);
});
test('timeout classified as ambiguous does not become success', () => {
    const batch = good([1, 2]);
    batch.settle(1, 'ambiguous');
    const result = batch.settle(2, 'confirmed');
    assert.equal(result.allConfirmed, false);
    assert.deepEqual(result.ambiguous, ['1']);
});
test('rejects HTTP status masquerading as classification', () => {
    assert.throws(() => good([1]).settle(1, 200), /Unsupported/);
});
test('rejects success HTML masquerading as classification', () => {
    assert.throws(() => good([1]).settle(1, '<p>ok</p>'), /Unsupported/);
});
test('rejects missing classification', () => {
    assert.throws(() => good([1]).settle(1), /Unsupported/);
});
test('invalid status does not mutate pending result', () => {
    const batch = good([1]);
    assert.throws(() => batch.settle(1, 'success'), /Unsupported/);
    assert.deepEqual(batch.snapshot().pending, ['1']);
});
test('rejects unknown inscription', () => {
    assert.throws(() => good([1]).settle(2, 'confirmed'), /Unselected/);
});
test('rejects duplicate settlement', () => {
    const batch = good([1]); batch.settle(1, 'confirmed');
    assert.throws(() => batch.settle(1, 'rejected'), /already settled/);
});
test('snapshot cannot mutate internal state', () => {
    const batch = good([1, 2]);
    batch.snapshot().pending.pop();
    assert.deepEqual(batch.snapshot().pending, ['1', '2']);
});
test('all confirmed only after final resolution', () => {
    const batch = good([1, 2, 3]);
    batch.settle(3, 'confirmed'); batch.settle(1, 'confirmed');
    assert.equal(batch.snapshot().allConfirmed, false);
    assert.equal(batch.settle(2, 'confirmed').allConfirmed, true);
});
test('one rejected and one ambiguous are both preserved', () => {
    const batch = good([1, 2, 3]);
    batch.settle(3, 'ambiguous'); batch.settle(1, 'rejected');
    const result = batch.settle(2, 'confirmed');
    assert.equal(result.settled, 3);
    assert.equal(result.allConfirmed, false);
    assert.deepEqual(result.rejected, ['1']);
    assert.deepEqual(result.ambiguous, ['3']);
});
test('all numeric IDs stored as stable canonical strings', () => {
    const batch = good([1, '2']);
    batch.settle('1', 'confirmed');
    assert.deepEqual(batch.snapshot().confirmed, ['1']);
});
