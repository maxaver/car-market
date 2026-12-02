import { test } from 'node:test';
import assert from 'node:assert/strict';
import { isPageNavigation } from '../../resources/js/lib/navigationFocus.js';

const visit = {
    method: 'get',
    cancelled: false,
    interrupted: false,
    prefetch: false,
    async: false,
    preserveState: false,
    preserveScroll: false,
    only: [],
    except: [],
    reset: [],
};
const catalogue = { component: 'Car/Index', url: '/car' };

void test('ordinary visits to a different page context are eligible', () => {
    assert.equal(
        isPageNavigation(visit, catalogue, {
            component: 'Car/Show',
            url: '/car/1',
        }),
        true,
    );
    assert.equal(
        isPageNavigation(
            visit,
            { component: 'Car/Show', url: '/car/1' },
            { component: 'Car/Show', url: '/car/2' },
        ),
        true,
    );
});

void test('filter, pagination and fragment changes do not change page context', () => {
    for (const url of ['/car?priceFrom=50000', '/car?page=2', '/car#results']) {
        assert.equal(
            isPageNavigation(visit, catalogue, { ...catalogue, url }),
            false,
        );
    }
});

void test('form, cancelled, partial, async and preserved visits are excluded', () => {
    const detail = { component: 'Car/Show', url: '/car/1' };
    for (const override of [
        { method: 'post' },
        { cancelled: true },
        { interrupted: true },
        { prefetch: true },
        { async: true },
        { preserveState: true },
        { preserveScroll: true },
        { only: ['cars'] },
        { except: ['cars'] },
        { reset: ['cars'] },
    ]) {
        assert.equal(
            isPageNavigation({ ...visit, ...override }, catalogue, detail),
            false,
        );
    }
});
