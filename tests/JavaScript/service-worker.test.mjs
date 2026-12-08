import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const worker = readFileSync(new URL('../../public/sw.js', import.meta.url), 'utf8');
const origin = 'https://store.example';

function loadWorker({ fetch, offline, cacheFailure } = {}) {
    const listeners = new Map();
    const deleted = [];
    const added = [];
    const cacheLookups = [];
    let waitingSkipped = false;
    let clientsClaimed = false;
    vm.runInNewContext(worker, {
        URL,
        Response,
        fetch,
        caches: {
            open: async (cacheName) => ({
                addAll: async (files) => { added.push([cacheName, ...files]); },
            }),
            match: async (path, { cacheName }) => {
                cacheLookups.push([path, cacheName]);
                if (cacheFailure) throw new Error('storage unavailable');
                return offline;
            },
            delete: async (name) => deleted.push(name),
        },
        self: {
            location: { origin },
            addEventListener: (type, fn) => listeners.set(type, fn),
            skipWaiting: async () => { waitingSkipped = true; },
            clients: { claim: async () => { clientsClaimed = true; } },
        },
    });

    return {
        listeners, deleted, added, cacheLookups,
        waitingSkipped: () => waitingSkipped,
        clientsClaimed: () => clientsClaimed,
        respond(request) {
            let response;
            listeners.get('fetch')({ request, respondWith: (promise) => { response = promise; } });
            return response;
        },
        async lifecycle(type) {
            let completion;
            listeners.get(type)({ waitUntil: (promise) => { completion = promise; } });
            await completion;
        },
    };
}

const navigation = { mode: 'navigate', method: 'GET', url: `${origin}/login` };
const networkFailure = async () => { throw new TypeError('Failed to fetch'); };

test('worker leaves assets, GET API calls, cross-origin requests and POST forms to the browser', () => {
    let fetches = 0;
    const worker = loadWorker({ fetch: () => { fetches++; } });
    for (const request of [
        { ...navigation, mode: 'cors', url: `${origin}/build/assets/app.js` },
        { ...navigation, url: `${origin}/api/packages` },
        { ...navigation, mode: 'cors', url: 'https://push.example/register' },
        { ...navigation, method: 'POST', url: `${origin}/login` },
    ]) {
        assert.equal(worker.respond(request), undefined);
    }
    assert.equal(fetches, 0);
    assert.deepEqual(worker.cacheLookups, []);
});

test('worker passes online navigation responses through without masking HTTP errors', async () => {
    for (const status of [200, 404, 502]) {
        const networkResponse = new Response('server response', { status });
        const worker = loadWorker({ fetch: async () => networkResponse });
        assert.equal(await worker.respond(navigation), networkResponse);
        assert.deepEqual(worker.cacheLookups, []);
    }
});

test('worker uses only its own offline document after a navigation network failure', async () => {
    const offline = new Response('offline page');
    const worker = loadWorker({ fetch: networkFailure, offline });
    assert.equal(await worker.respond(navigation), offline);
    assert.deepEqual(worker.cacheLookups, [['/offline.html', 'indirimgo-offline-v4']]);
});

test('worker returns a valid fallback even when the cache is empty or unavailable', async () => {
    for (const cacheFailure of [false, true]) {
        const worker = loadWorker({ fetch: networkFailure, cacheFailure });
        const response = await worker.respond(navigation);
        assert.equal(response.status, 503);
        assert.equal(await response.text(), 'Check your internet connection.');
    }
});

test('upgrade preserves push handlers and removes only the known legacy cache', async () => {
    const worker = loadWorker();
    assert.equal(typeof worker.listeners.get('push'), 'function');
    assert.equal(typeof worker.listeners.get('notificationclick'), 'function');
    await worker.lifecycle('install');
    assert.deepEqual(worker.added, [['indirimgo-offline-v4', '/offline.html']]);
    assert.ok(worker.waitingSkipped());
    await worker.lifecycle('activate');
    assert.ok(worker.clientsClaimed());
    assert.deepEqual(worker.deleted, ['offline-cache-v3']);
});

test('PWA icons resolve and match their advertised dimensions', () => {
    const fromPublic = (name) => new URL(`../../public/${name}`, import.meta.url);
    const manifest = JSON.parse(readFileSync(fromPublic('manifest.json'), 'utf8'));
    for (const icon of manifest.icons) {
        const png = readFileSync(fromPublic(icon.src));
        assert.equal(`${png.readUInt32BE(16)}x${png.readUInt32BE(20)}`, icon.sizes);
    }
    assert.deepEqual(readFileSync(fromPublic('logo.png')), readFileSync(fromPublic('logo_sm.png')));
});
