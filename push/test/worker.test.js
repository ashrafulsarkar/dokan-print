import assert from 'node:assert/strict';
import { createHmac } from 'node:crypto';
import { after, before, test } from 'node:test';
import { unstable_startWorker } from 'wrangler';

const SECRET = 'test-secret';
const A = 'a'.repeat(32);
const B = 'b'.repeat(32);
const sign = (token) => createHmac('sha256', SECRET).update(`ws:${token}`).digest('hex');
let worker;
let base;

before(async () => {
    worker = await unstable_startWorker({
        config: new URL('../wrangler.jsonc', import.meta.url).pathname,
        bindings: { PUSH_SECRET: { type: 'plain_text', value: SECRET } },
        dev: { server: { port: 0 }, inspector: false, logLevel: 'error', persist: false },
    });
    base = (await worker.url).origin;
});
after(() => worker?.dispose());

const socket = async (token, k = sign(token)) => {
    const ws = new WebSocket(`${base.replace('http', 'ws')}/ws/${token}?k=${k}`);
    ws.got = [];
    ws.onmessage = (e) => ws.got.push(e.data);
    await new Promise((ok, fail) => {
        ws.onopen = ok;
        ws.onerror = () => fail(new Error('refused'));
    });

    return ws;
};
const bump = (body, secret = SECRET) =>
    fetch(`${base}/bump`, { method: 'POST', headers: { Authorization: `Bearer ${secret}` }, body: JSON.stringify(body) });
const until = async (check) => {
    for (let i = 0; i < 100 && !check(); i++) {
        await new Promise((r) => setTimeout(r, 20));
    }
    assert.ok(check());
};

test('a bump wakes every screen of that shop and nobody else', async () => {
    const [one, two, other] = await Promise.all([socket(A), socket(A), socket(B)]);
    assert.equal((await bump({ tokens: [A] })).status, 204);
    await until(() => one.got.length === 1 && two.got.length === 1);
    assert.deepEqual(one.got, ['changed']);
    other.send('ping');
    await until(() => other.got.length === 1);
    assert.deepEqual(other.got, ['pong']);
    [one, two, other].forEach((ws) => ws.close());
});

test('wrong keys and wrong secrets are refused', async () => {
    await assert.rejects(socket(A, sign(B)));
    await assert.rejects(socket(A, ''));
    assert.equal((await bump({ tokens: [A] }, 'guess')).status, 403);
    assert.equal((await fetch(`${base}/ws/${A}?k=${sign(A)}`)).status, 426);
});

test('a malformed bump is refused', async () => {
    assert.equal((await bump({ tokens: ['../x'] })).status, 400);
    assert.equal((await bump({})).status, 400);
    assert.equal((await bump({ tokens: Array(101).fill(A) })).status, 400);
});

test('the oldest connection goes when a shop has too many', async () => {
    const C = 'c'.repeat(32);
    const all = [];
    for (let i = 0; i < 31; i++) {
        all.push(await socket(C));
    }
    await until(() => all[0].readyState >= WebSocket.CLOSING);
    assert.equal(all.filter((ws) => ws.readyState === WebSocket.OPEN).length, 30);
    all.forEach((ws) => ws.close());
});
