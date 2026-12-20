import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    canAcceptOffer,
    offerStatusLabel,
} from '../../resources/js/lib/offerPresentation.js';

void test('only a current outstanding offer can be accepted', () => {
    assert.equal(canAcceptOffer('outstanding', false), true);
    for (const state of [
        'outstanding',
        'suspended',
        'invalidated',
        'accepted',
        'rejected',
        undefined,
    ]) {
        assert.equal(canAcceptOffer(state, true), false);
        if (state !== 'outstanding')
            assert.equal(canAcceptOffer(state, false), false);
    }
});

void test('offer states have distinct labels and unknown states fail closed', () => {
    const labels = [
        'outstanding',
        'suspended',
        'invalidated',
        'accepted',
        'rejected',
    ].map(offerStatusLabel);
    assert.equal(new Set(labels).size, 5);
    assert.equal(offerStatusLabel('unknown'), 'Unavailable');
});
