import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    calculatePayment,
    paymentBasis,
    validOfferAmount,
} from '../../resources/js/composables/paymentCalculations.js';
import { formatPrice } from '../../resources/js/composables/formatPrice.js';

void test('CAD display is unambiguous and rounds whole-dollar values including negatives', () => {
    assert.equal(formatPrice(45000), 'CA$45,000');
    assert.equal(formatPrice(986.13), 'CA$986');
    assert.equal(formatPrice(-1500), '-CA$1,500');
});

void test('offer basis accepts server-supported whole dollars without coercing invalid text', () => {
    for (const value of ['1', '+1', '20000000', ' 40000 '])
        assert.equal(validOfferAmount(value), true);
    for (const value of [
        '',
        '0',
        '20000001',
        '-1',
        '1.5',
        '0001',
        '1e3',
        'Infinity',
        NaN,
        null,
    ])
        assert.equal(validOfferAmount(value), false);
});

void test('basis uses valid eligible drafts and otherwise the asking price', () => {
    assert.deepEqual(paymentBasis(45000, '40000', true), {
        principal: 40000,
        isDraft: true,
    });
    for (const draft of ['', '0', '1.5', '20000001', 'Infinity']) {
        assert.deepEqual(paymentBasis(45000, draft, true), {
            principal: 45000,
            isDraft: false,
        });
    }
    assert.deepEqual(paymentBasis(45000, '40000', false), {
        principal: 45000,
        isDraft: false,
    });
    for (const price of ['', null, undefined, 'invalid']) {
        assert.equal(
            Number.isNaN(paymentBasis(price, '', false).principal),
            true,
        );
    }
});

void test('monthly amortization uses months, preserves precision and supports zero interest', () => {
    const payment = calculatePayment(45000, 2.5, 48);
    assert.ok(Math.abs(payment.monthly - 986.1315313233) < 0.00001);
    assert.ok(Math.abs(payment.total - 47334.31350352) < 0.00001);
    assert.deepEqual(calculatePayment(12000, 0, 12), {
        monthly: 1000,
        total: 12000,
        interest: 0,
    });
    for (const months of [12, 24, 36, 48, 60, 72, 84])
        assert.ok(
            Number.isFinite(calculatePayment(40000, 2.5, months).monthly),
        );
    for (const args of [
        [-1, 2.5, 48],
        [NaN, 2.5, 48],
        [45000, Infinity, 48],
        [45000, 2.5, 0],
    ])
        assert.equal(calculatePayment(...args), null);
});
